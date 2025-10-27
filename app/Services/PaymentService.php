<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Support\Str;

class PaymentService
{
    /**
     * Process payment for a booking.
     *
     * @param Booking $booking
     * @param float $amount
     * @param string $paymentMethod
     * @param array $additionalData
     * @return Payment|null
     */
    public function processPayment(
        Booking $booking,
        float $amount,
        string $paymentMethod = 'credit_card',
        array $additionalData = []
    ): ?Payment {
        // Mock payment processing - 90% success rate
        $isSuccessful = rand(1, 100) <= 90;

        // Generate transaction ID
        $transactionId = 'TXN_' . strtoupper(Str::random(16));

        // Create payment record
        $payment = Payment::create([
            'booking_id' => $booking->id,
            'amount' => $amount,
            'status' => $isSuccessful ? 'success' : 'failed',
            'transaction_id' => $transactionId,
        ]);

        // If payment successful, confirm the booking
        if ($isSuccessful) {
            $booking->confirm();
        }

        return $payment;
    }

    /**
     * Refund a payment.
     *
     * @param Payment $payment
     * @return bool
     */
    public function refund(Payment $payment): bool
    {
        if (!$payment->isSuccessful()) {
            return false;
        }

        $payment->update(['status' => 'refunded']);
        return true;
    }

    /**
     * Retry a failed payment.
     *
     * @param Payment $payment
     * @return bool
     */
    public function retryPayment(Payment $payment): bool
    {
        if (!$payment->isFailed()) {
            return false;
        }

        $booking = $payment->booking;

        // Mock retry - different result
        $isSuccessful = rand(1, 100) <= 85;

        $payment->update([
            'status' => $isSuccessful ? 'success' : 'failed',
            'transaction_id' => 'TXN_' . strtoupper(Str::random(16)),
        ]);

        // If successful, confirm the booking
        if ($isSuccessful) {
            $booking->confirm();
        }

        return $isSuccessful;
    }

    /**
     * Get payment status.
     *
     * @param Payment $payment
     * @return array
     */
    public function getPaymentStatus(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'booking_id' => $payment->booking_id,
            'amount' => $payment->amount,
            'status' => $payment->status,
            'transaction_id' => $payment->transaction_id,
            'is_successful' => $payment->isSuccessful(),
            'is_failed' => $payment->isFailed(),
            'is_refunded' => $payment->isRefunded(),
            'created_at' => $payment->created_at,
        ];
    }

    /**
     * Validate payment method.
     *
     * @param string $paymentMethod
     * @return bool
     */
    public function isValidPaymentMethod(string $paymentMethod): bool
    {
        $validMethods = ['credit_card', 'debit_card', 'paypal', 'bank_transfer'];
        return in_array($paymentMethod, $validMethods);
    }

    /**
     * Calculate payment amount from booking.
     *
     * @param Booking $booking
     * @return float
     */
    public function calculatePaymentAmount(Booking $booking): float
    {
        return $booking->ticket->price * $booking->quantity;
    }
}
