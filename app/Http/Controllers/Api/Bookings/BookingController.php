<?php

namespace App\Http\Controllers\Api\Bookings;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Handle booking-related operations
 */
class BookingController extends Controller
{
    /**
     * Get all bookings for the authenticated user
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $bookings = Booking::with(['ticket.event', 'payment'])
                ->where('user_id', $request->user()->id)
                ->orderBy('created_at', 'desc')
                ->get();

            return response()->json([
                'success' => true,
                'message' => 'Bookings retrieved successfully',
                'data' => [
                    'bookings' => $bookings,
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve bookings',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Create a new booking (customer only, prevent double bookings)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        // Check authorization - only customers can make bookings
        if ($request->user()->role !== 'customer') {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Only customers can create bookings.',
            ], 403);
        }

        // Validate the request
        $validator = Validator::make($request->all(), [
            'ticket_id' => ['required', 'integer', 'exists:tickets,id'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            // Use database transaction for atomic operations
            return DB::transaction(function () use ($request) {
                $ticket = Ticket::with('event')->lockForUpdate()->find($request->ticket_id);

                if (!$ticket) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Ticket not found',
                    ], 404);
                }

                // Check if user already has a booking for this ticket
                $existingBooking = Booking::where('user_id', $request->user()->id)
                    ->where('ticket_id', $request->ticket_id)
                    ->whereIn('status', ['pending', 'confirmed'])
                    ->first();

                if ($existingBooking) {
                    return response()->json([
                        'success' => false,
                        'message' => 'You already have a booking for this ticket',
                    ], 400);
                }

                // Check if requested quantity is available
                if (!$ticket->isAvailable($request->quantity)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Requested quantity not available. Available tickets: ' . $ticket->available,
                    ], 400);
                }

                // Reserve the tickets
                if (!$ticket->reserve($request->quantity)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Failed to reserve tickets',
                    ], 500);
                }

                // Create the booking
                $booking = Booking::create([
                    'user_id' => $request->user()->id,
                    'ticket_id' => $request->ticket_id,
                    'quantity' => $request->quantity,
                    'status' => 'pending',
                ]);

                // Load relationships
                $booking->load(['ticket.event', 'user']);

                return response()->json([
                    'success' => true,
                    'message' => 'Booking created successfully',
                    'data' => [
                        'booking' => $booking,
                    ],
                ], 201);
            });
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create booking',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Cancel a booking and refund payment
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function cancel(Request $request, int $id): JsonResponse
    {
        try {
            $booking = Booking::with(['ticket', 'payment'])->find($id);

            if (!$booking) {
                return response()->json([
                    'success' => false,
                    'message' => 'Booking not found',
                ], 404);
            }

            // Check if the booking belongs to the authenticated user
            if ($booking->user_id !== $request->user()->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized. You can only cancel your own bookings.',
                ], 403);
            }

            // Check if booking is already cancelled
            if ($booking->status === 'cancelled') {
                return response()->json([
                    'success' => false,
                    'message' => 'Booking is already cancelled',
                ], 400);
            }

            // Cancel the booking (this will also handle ticket release and payment refund)
            if ($booking->cancel()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Booking cancelled successfully',
                    'data' => [
                        'booking' => $booking->fresh(['ticket', 'payment']),
                    ],
                ], 200);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to cancel booking',
                ], 500);
            }
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to cancel booking',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
