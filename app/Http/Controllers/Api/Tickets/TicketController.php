<?php

namespace App\Http\Controllers\Api\Tickets;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Handle ticket-related operations
 */
class TicketController extends Controller
{
    /**
     * Store a newly created ticket for an event (organizer/admin only)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        // Check authorization
        if (!in_array($request->user()->role, ['organizer', 'admin'])) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Only organizers and admins can create tickets.',
            ], 403);
        }

        // Validate the request
        $validator = Validator::make($request->all(), [
            'event_id' => ['required', 'integer', 'exists:events,id'],
            'type' => ['required', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0'],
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
            // Check if the event exists
            $event = Event::find($request->event_id);

            if (!$event) {
                return response()->json([
                    'success' => false,
                    'message' => 'Event not found',
                ], 404);
            }

            // Check if the user owns the event or is an admin
            if ($event->created_by !== $request->user()->id && $request->user()->role !== 'admin') {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized. You can only create tickets for your own events.',
                ], 403);
            }

            // Create the ticket
            $ticket = Ticket::create([
                'event_id' => $request->event_id,
                'type' => $request->type,
                'price' => $request->price,
                'quantity' => $request->quantity,
                'available' => $request->quantity,
            ]);

            // Load relationships
            $ticket->load('event');

            return response()->json([
                'success' => true,
                'message' => 'Ticket created successfully',
                'data' => [
                    'ticket' => $ticket,
                ],
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create ticket',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update the specified ticket
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function update(Request $request, int $id): JsonResponse
    {
        // Check authorization
        if (!in_array($request->user()->role, ['organizer', 'admin'])) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Only organizers and admins can update tickets.',
            ], 403);
        }

        try {
            $ticket = Ticket::with('event')->find($id);

            if (!$ticket) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ticket not found',
                ], 404);
            }

            // Check if the user owns the event or is an admin
            if ($ticket->event->created_by !== $request->user()->id && $request->user()->role !== 'admin') {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized. You can only update tickets for your own events.',
                ], 403);
            }

            // Validate the request
            $validator = Validator::make($request->all(), [
                'type' => ['sometimes', 'string', 'max:255'],
                'price' => ['sometimes', 'numeric', 'min:0'],
                'quantity' => ['sometimes', 'integer', 'min:1'],
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            // If quantity is being updated, adjust available tickets
            if ($request->has('quantity')) {
                $difference = $request->quantity - $ticket->quantity;
                $ticket->available = max(0, $ticket->available + $difference);
            }

            // Update the ticket
            $ticket->update($request->only(['type', 'price', 'quantity']));

            // Load relationships
            $ticket->load('event');

            return response()->json([
                'success' => true,
                'message' => 'Ticket updated successfully',
                'data' => [
                    'ticket' => $ticket,
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update ticket',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified ticket
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        // Check authorization
        if (!in_array($request->user()->role, ['organizer', 'admin'])) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Only organizers and admins can delete tickets.',
            ], 403);
        }

        try {
            $ticket = Ticket::with('event')->find($id);

            if (!$ticket) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ticket not found',
                ], 404);
            }

            // Check if the user owns the event or is an admin
            if ($ticket->event->created_by !== $request->user()->id && $request->user()->role !== 'admin') {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized. You can only delete tickets for your own events.',
                ], 403);
            }

            // Check if there are any bookings for this ticket
            if ($ticket->bookings()->count() > 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete ticket with existing bookings',
                ], 400);
            }

            // Delete the ticket
            $ticket->delete();

            return response()->json([
                'success' => true,
                'message' => 'Ticket deleted successfully',
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete ticket',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
