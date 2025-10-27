<?php

namespace App\Http\Controllers\Api\Payments;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Handle payment-related operations
 */
class PaymentController extends Controller
{
    /**
     * Process a payment for a booking (mock implementation)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        // Validate the request
        $validator = Validator::make($request->all(), [
            'booking_id' => ['required', 'integer', 'exists:bookings,id'],
            'payment_method' => ['required', 'string', 'in:credit_card,debit_card,paypal,bank_transfer'],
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
                $booking = Booking::with(['ticket', 'payment'])->lockForUpdate()->find($request->booking_id);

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
                        'message' => 'Unauthorized. You can only pay for your own bookings.',
                    ], 403);
                }

                // Check if booking is pending
                if (!$booking->isPending()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Payment can only be made for pending bookings',
                    ], 400);
                }

                // Check if payment already exists
                if ($booking->payment) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Payment already exists for this booking',
                    ], 400);
                }

                // Calculate payment amount
                $amount = $booking->ticket->price * $booking->quantity;

                // Mock payment processing
                // In a real application, this would integrate with a payment gateway
                $paymentStatus = $this->mockPaymentProcessing($request->payment_method);

                // Create the payment record
                $payment = Payment::create([
                    'booking_id' => $booking->id,
                    'amount' => $amount,
                    'status' => $paymentStatus,
                    'transaction_id' => $this->generateTransactionId(),
                ]);

                // If payment is successful, confirm the booking
                if ($paymentStatus === 'success') {
                    $booking->confirm();
                }

                // Load relationships
                $payment->load('booking.ticket.event');

                return response()->json([
                    'success' => true,
                    'message' => 'Payment processed successfully',
                    'data' => [
                        'payment' => $payment,
                        'booking' => $booking->fresh(),
                    ],
                ], 201);
            });
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to process payment',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified payment
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $payment = Payment::with(['booking.ticket.event', 'booking.user'])->find($id);

            if (!$payment) {
                return response()->json([
                    'success' => false,
                    'message' => 'Payment not found',
                ], 404);
            }

            // Check if the payment belongs to the authenticated user
            if ($payment->booking->user_id !== $request->user()->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized. You can only view your own payments.',
                ], 403);
            }

            return response()->json([
                'success' => true,
                'message' => 'Payment retrieved successfully',
                'data' => [
                    'payment' => $payment,
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve payment',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Mock payment processing (simulates payment gateway)
     *
     * @param string $paymentMethod
     * @return string
     */
    private function mockPaymentProcessing(string $paymentMethod): string
    {
        // Simulate payment processing
        // In a real application, this would call a payment gateway API

        // Randomly succeed or fail for demo purposes (90% success rate)
        $random = rand(1, 100);

        if ($random <= 90) {
            return 'success';
        } else {
            return 'failed';
        }
    }

    /**
     * Generate a unique transaction ID
     *
     * @return string
     */
    private function generateTransactionId(): string
    {
        return 'TXN-' . strtoupper(Str::random(10)) . '-' . time();
    }
}
