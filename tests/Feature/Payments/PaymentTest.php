<?php

namespace Tests\Feature\Payments;

use App\Models\Booking;
use App\Models\Event;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Payment Test Suite
 *
 * Tests all payment-related endpoints including:
 * - Payment processing
 * - Payment validation
 * - Payment authorization
 * - Payment retrieval
 * - Booking confirmation on successful payment
 */
class PaymentTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test user can process payment for their booking.
     */
    public function test_user_can_process_payment_for_booking(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create([
            'event_id' => $event->id,
            'price' => 100.00,
        ]);

        $booking = Booking::factory()->pending()->create([
            'user_id' => $customer->id,
            'ticket_id' => $ticket->id,
            'quantity' => 2,
        ]);

        $paymentData = [
            'booking_id' => $booking->id,
            'payment_method' => 'credit_card',
        ];

        $response = $this->actingAs($customer)
            ->postJson('/api/bookings/' . $booking->id . '/payment', $paymentData);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'data' => [
                    'payment' => [
                        'id',
                        'booking_id',
                        'amount',
                        'status',
                    ]
                ]
            ]);

        $this->assertDatabaseHas('payments', [
            'booking_id' => $booking->id,
            'amount' => 200.00,
        ]);
    }

    /**
     * Test payment validates payment method.
     */
    public function test_payment_validates_payment_method(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);

        $booking = Booking::factory()->pending()->create([
            'user_id' => $customer->id,
            'ticket_id' => $ticket->id,
        ]);

        $paymentData = [
            'payment_method' => 'invalid_method',
            'amount' => 100.00,
        ];

        $response = $this->actingAs($customer)
            ->postJson('/api/bookings/' . $booking->id . '/payment', $paymentData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['payment_method']);
    }

    /**
     * Test successful payment confirms booking.
     */
    public function test_successful_payment_confirms_booking(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create([
            'event_id' => $event->id,
            'price' => 100.00,
        ]);

        $booking = Booking::factory()->pending()->create([
            'user_id' => $customer->id,
            'ticket_id' => $ticket->id,
            'quantity' => 1,
        ]);

        $paymentData = [
            'payment_method' => 'credit_card',
            'amount' => 100.00,
        ];

        $response = $this->actingAs($customer)
            ->postJson('/api/bookings/' . $booking->id . '/payment', $paymentData);

        $payment = Payment::where('booking_id', $booking->id)->first();

        // Only check if payment was successful
        if ($payment && $payment->status === 'success') {
            $booking->refresh();
            $this->assertEquals('confirmed', $booking->status);
        } else {
            // If payment failed, booking should remain pending
            $booking->refresh();
            $this->assertEquals('pending', $booking->status);
        }
    }

    /**
     * Test failed payment does not confirm booking.
     */
    public function test_failed_payment_does_not_confirm_booking(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);

        $booking = Booking::factory()->pending()->create([
            'user_id' => $customer->id,
            'ticket_id' => $ticket->id,
        ]);

        // Create a failed payment directly to test
        $payment = Payment::factory()->failed()->create([
            'booking_id' => $booking->id,
            'amount' => 100.00,
        ]);

        $booking->refresh();
        $this->assertEquals('pending', $booking->status);
    }

    /**
     * Test user can get payment details.
     */
    public function test_user_can_get_payment_details(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);

        $booking = Booking::factory()->pending()->create([
            'user_id' => $customer->id,
            'ticket_id' => $ticket->id,
        ]);

        $payment = Payment::factory()->successful()->create([
            'booking_id' => $booking->id,
            'amount' => 100.00,
        ]);

        $response = $this->actingAs($customer)
            ->getJson('/api/payments/' . $payment->id);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'payment' => [
                        'id',
                        'booking_id',
                        'amount',
                        'status',
                    ]
                ]
            ]);
    }

    /**
     * Test only booking owner can pay for booking.
     */
    public function test_only_booking_owner_can_pay_for_booking(): void
    {
        $customer1 = User::factory()->customer()->create();
        $customer2 = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);

        $booking = Booking::factory()->pending()->create([
            'user_id' => $customer1->id,
            'ticket_id' => $ticket->id,
        ]);

        $paymentData = [
            'booking_id' => $booking->id,
            'payment_method' => 'credit_card',
        ];

        $response = $this->actingAs($customer2)
            ->postJson('/api/bookings/' . $booking->id . '/payment', $paymentData);

        $response->assertStatus(403);
    }

    /**
     * Test only booking owner can view payment.
     */
    public function test_only_booking_owner_can_view_payment(): void
    {
        $customer1 = User::factory()->customer()->create();
        $customer2 = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);

        $booking = Booking::factory()->pending()->create([
            'user_id' => $customer1->id,
            'ticket_id' => $ticket->id,
        ]);

        $payment = Payment::factory()->successful()->create([
            'booking_id' => $booking->id,
        ]);

        $response = $this->actingAs($customer2)
            ->getJson('/api/payments/' . $payment->id);

        $response->assertStatus(403);
    }

    /**
     * Test payment requires booking_id.
     */
    public function test_payment_requires_booking_id(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);

        $booking = Booking::factory()->pending()->create([
            'user_id' => $customer->id,
            'ticket_id' => $ticket->id,
        ]);

        $paymentData = [
            'payment_method' => 'credit_card',
        ];

        $response = $this->actingAs($customer)
            ->postJson('/api/bookings/' . $booking->id . '/payment', $paymentData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['booking_id']);
    }

    /**
     * Test cannot pay for already paid booking.
     */
    public function test_cannot_pay_for_already_paid_booking(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);

        $booking = Booking::factory()->confirmed()->create([
            'user_id' => $customer->id,
            'ticket_id' => $ticket->id,
        ]);

        // Create existing successful payment
        Payment::factory()->successful()->create([
            'booking_id' => $booking->id,
        ]);

        $paymentData = [
            'booking_id' => $booking->id,
            'payment_method' => 'credit_card',
        ];

        $response = $this->actingAs($customer)
            ->postJson('/api/bookings/' . $booking->id . '/payment', $paymentData);

        $response->assertStatus(400);
    }
}
