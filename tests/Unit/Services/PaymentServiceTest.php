<?php

namespace Tests\Unit\Services;

use App\Models\Booking;
use App\Models\Event;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\User;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Payment Service Unit Test Suite
 *
 * Tests the PaymentService class methods including:
 * - Payment processing
 * - Payment refunds
 * - Payment validation
 * - Payment amount calculation
 */
class PaymentServiceTest extends TestCase
{
    use RefreshDatabase;

    protected PaymentService $paymentService;

    /**
     * Setup the test environment.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->paymentService = new PaymentService();
    }

    /**
     * Test processPayment creates payment record.
     */
    public function test_process_payment_creates_payment_record(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);

        $booking = Booking::factory()->pending()->create([
            'user_id' => $customer->id,
            'ticket_id' => $ticket->id,
        ]);

        $payment = $this->paymentService->processPayment($booking, 100.00, 'credit_card');

        $this->assertInstanceOf(Payment::class, $payment);
        $this->assertEquals($booking->id, $payment->booking_id);
        $this->assertEquals(100.00, $payment->amount);
        $this->assertNotNull($payment->transaction_id);
        $this->assertContains($payment->status, ['success', 'failed']);
    }

    /**
     * Test successful payment has success status.
     */
    public function test_successful_payment_has_success_status(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);

        $booking = Booking::factory()->pending()->create([
            'user_id' => $customer->id,
            'ticket_id' => $ticket->id,
        ]);

        // Process multiple times to get at least one success (90% success rate)
        $successFound = false;
        for ($i = 0; $i < 20; $i++) {
            $payment = $this->paymentService->processPayment($booking, 100.00, 'credit_card');
            if ($payment->status === 'success') {
                $successFound = true;
                $this->assertTrue($payment->isSuccessful());
                break;
            }
        }

        $this->assertTrue($successFound, 'No successful payment was found after 20 attempts');
    }

    /**
     * Test failed payment has failed status.
     */
    public function test_failed_payment_has_failed_status(): void
    {
        $payment = Payment::factory()->failed()->create();

        $this->assertTrue($payment->isFailed());
        $this->assertFalse($payment->isSuccessful());
    }

    /**
     * Test refund marks payment as refunded.
     */
    public function test_refund_marks_payment_as_refunded(): void
    {
        $payment = Payment::factory()->successful()->create();

        $result = $this->paymentService->refund($payment);

        $this->assertTrue($result);
        $payment->refresh();
        $this->assertEquals('refunded', $payment->status);
        $this->assertTrue($payment->isRefunded());
    }

    /**
     * Test refund fails for failed payments.
     */
    public function test_refund_fails_for_failed_payments(): void
    {
        $payment = Payment::factory()->failed()->create();

        $result = $this->paymentService->refund($payment);

        $this->assertFalse($result);
        $payment->refresh();
        $this->assertEquals('failed', $payment->status);
    }

    /**
     * Test refund fails for already refunded payments.
     */
    public function test_refund_fails_for_already_refunded_payments(): void
    {
        $payment = Payment::factory()->refunded()->create();

        $result = $this->paymentService->refund($payment);

        $this->assertFalse($result);
    }

    /**
     * Test calculatePaymentAmount returns correct total.
     */
    public function test_calculate_payment_amount_returns_correct_total(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create([
            'event_id' => $event->id,
            'price' => 50.00,
        ]);

        $booking = Booking::factory()->pending()->create([
            'user_id' => $customer->id,
            'ticket_id' => $ticket->id,
            'quantity' => 3,
        ]);

        $amount = $this->paymentService->calculatePaymentAmount($booking);

        $this->assertEquals(150.00, $amount);
    }

    /**
     * Test calculatePaymentAmount with different quantities.
     */
    public function test_calculate_payment_amount_with_different_quantities(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create([
            'event_id' => $event->id,
            'price' => 75.50,
        ]);

        $booking = Booking::factory()->pending()->create([
            'user_id' => $customer->id,
            'ticket_id' => $ticket->id,
            'quantity' => 5,
        ]);

        $amount = $this->paymentService->calculatePaymentAmount($booking);

        $this->assertEquals(377.50, $amount);
    }

    /**
     * Test isValidPaymentMethod validates correct methods.
     */
    public function test_is_valid_payment_method_validates_correct_methods(): void
    {
        $this->assertTrue($this->paymentService->isValidPaymentMethod('credit_card'));
        $this->assertTrue($this->paymentService->isValidPaymentMethod('debit_card'));
        $this->assertTrue($this->paymentService->isValidPaymentMethod('paypal'));
        $this->assertTrue($this->paymentService->isValidPaymentMethod('bank_transfer'));
    }

    /**
     * Test isValidPaymentMethod rejects invalid methods.
     */
    public function test_is_valid_payment_method_rejects_invalid_methods(): void
    {
        $this->assertFalse($this->paymentService->isValidPaymentMethod('bitcoin'));
        $this->assertFalse($this->paymentService->isValidPaymentMethod('cash'));
        $this->assertFalse($this->paymentService->isValidPaymentMethod('invalid_method'));
        $this->assertFalse($this->paymentService->isValidPaymentMethod(''));
    }

    /**
     * Test getPaymentStatus returns correct data structure.
     */
    public function test_get_payment_status_returns_correct_data_structure(): void
    {
        $payment = Payment::factory()->successful()->create([
            'amount' => 100.00,
        ]);

        $status = $this->paymentService->getPaymentStatus($payment);

        $this->assertIsArray($status);
        $this->assertArrayHasKey('id', $status);
        $this->assertArrayHasKey('booking_id', $status);
        $this->assertArrayHasKey('amount', $status);
        $this->assertArrayHasKey('status', $status);
        $this->assertArrayHasKey('transaction_id', $status);
        $this->assertArrayHasKey('is_successful', $status);
        $this->assertArrayHasKey('is_failed', $status);
        $this->assertArrayHasKey('is_refunded', $status);
        $this->assertArrayHasKey('created_at', $status);
    }

    /**
     * Test getPaymentStatus returns correct values.
     */
    public function test_get_payment_status_returns_correct_values(): void
    {
        $payment = Payment::factory()->successful()->create([
            'amount' => 150.00,
        ]);

        $status = $this->paymentService->getPaymentStatus($payment);

        $this->assertEquals($payment->id, $status['id']);
        $this->assertEquals($payment->booking_id, $status['booking_id']);
        $this->assertEquals(150.00, $status['amount']);
        $this->assertEquals('success', $status['status']);
        $this->assertTrue($status['is_successful']);
        $this->assertFalse($status['is_failed']);
        $this->assertFalse($status['is_refunded']);
    }

    /**
     * Test processPayment generates unique transaction IDs.
     */
    public function test_process_payment_generates_unique_transaction_ids(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket1 = Ticket::factory()->create(['event_id' => $event->id]);
        $ticket2 = Ticket::factory()->create(['event_id' => $event->id]);

        $booking1 = Booking::factory()->pending()->create([
            'user_id' => $customer->id,
            'ticket_id' => $ticket1->id,
        ]);

        $booking2 = Booking::factory()->pending()->create([
            'user_id' => $customer->id,
            'ticket_id' => $ticket2->id,
        ]);

        $payment1 = $this->paymentService->processPayment($booking1, 100.00, 'credit_card');
        $payment2 = $this->paymentService->processPayment($booking2, 100.00, 'credit_card');

        $this->assertNotEquals($payment1->transaction_id, $payment2->transaction_id);
    }

    /**
     * Test successful payment confirms booking.
     */
    public function test_successful_payment_confirms_booking(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);

        // Try multiple times to get a successful payment (90% success rate)
        for ($i = 0; $i < 20; $i++) {
            $ticket = Ticket::factory()->create(['event_id' => $event->id]);
            $testBooking = Booking::factory()->pending()->create([
                'user_id' => $customer->id,
                'ticket_id' => $ticket->id,
            ]);

            $payment = $this->paymentService->processPayment($testBooking, 100.00, 'credit_card');

            if ($payment->status === 'success') {
                $testBooking->refresh();
                $this->assertEquals('confirmed', $testBooking->status);
                $this->assertTrue($testBooking->isConfirmed());
                break;
            }
        }
    }
}
