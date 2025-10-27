<?php

namespace Tests\Feature\Bookings;

use App\Models\Booking;
use App\Models\Event;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Booking Test Suite
 *
 * Tests all booking-related endpoints including:
 * - Booking creation with authorization
 * - Booking validation and constraints
 * - Booking listing
 * - Booking cancellation
 * - Ticket reservation and release
 */
class BookingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test customer can create booking.
     */
    public function test_customer_can_create_booking(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create([
            'event_id' => $event->id,
            'available' => 10,
            'quantity' => 10,
        ]);

        $bookingData = [
            'ticket_id' => $ticket->id,
            'quantity' => 2,
        ];

        $response = $this->actingAs($customer)
            ->postJson('/api/tickets/' . $ticket->id . '/bookings', $bookingData);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'data' => [
                    'booking' => [
                        'id',
                        'user_id',
                        'ticket_id',
                        'quantity',
                        'status',
                    ]
                ]
            ]);

        $this->assertDatabaseHas('bookings', [
            'user_id' => $customer->id,
            'ticket_id' => $ticket->id,
            'quantity' => 2,
        ]);
    }

    /**
     * Test organizer cannot create booking.
     */
    public function test_organizer_cannot_create_booking(): void
    {
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create([
            'event_id' => $event->id,
            'available' => 10,
        ]);

        $bookingData = [
            'quantity' => 2,
        ];

        $response = $this->actingAs($organizer)
            ->postJson('/api/tickets/' . $ticket->id . '/bookings', $bookingData);

        $response->assertStatus(403);
    }

    /**
     * Test booking fails if ticket not available.
     */
    public function test_booking_fails_if_ticket_not_available(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create([
            'event_id' => $event->id,
            'available' => 2,
            'quantity' => 10,
        ]);

        $bookingData = [
            'ticket_id' => $ticket->id,
            'quantity' => 5, // More than available
        ];

        $response = $this->actingAs($customer)
            ->postJson('/api/tickets/' . $ticket->id . '/bookings', $bookingData);

        $response->assertStatus(400)
            ->assertJson([
                'success' => false,
            ]);
    }

    /**
     * Test booking fails if user already has booking for same ticket.
     */
    public function test_booking_fails_if_user_already_has_booking_for_ticket(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create([
            'event_id' => $event->id,
            'available' => 10,
        ]);

        // Create existing booking
        Booking::factory()->create([
            'user_id' => $customer->id,
            'ticket_id' => $ticket->id,
            'status' => 'pending',
        ]);

        $bookingData = [
            'ticket_id' => $ticket->id,
            'quantity' => 2,
        ];

        $response = $this->actingAs($customer)
            ->postJson('/api/tickets/' . $ticket->id . '/bookings', $bookingData);

        $response->assertStatus(400)
            ->assertJson([
                'success' => false,
            ]);
    }

    /**
     * Test booking reserves ticket quantity.
     */
    public function test_booking_reserves_ticket_quantity(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create([
            'event_id' => $event->id,
            'available' => 10,
            'quantity' => 10,
        ]);

        $bookingData = [
            'ticket_id' => $ticket->id,
            'quantity' => 3,
        ];

        $this->actingAs($customer)
            ->postJson('/api/tickets/' . $ticket->id . '/bookings', $bookingData);

        $ticket->refresh();
        $this->assertEquals(7, $ticket->available);
    }

    /**
     * Test user can get their bookings.
     */
    public function test_user_can_get_their_bookings(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);

        // Create different tickets for each booking
        $tickets = Ticket::factory()->count(3)->create(['event_id' => $event->id]);

        // Create bookings for the customer (one per ticket)
        foreach ($tickets as $ticket) {
            Booking::factory()->create([
                'user_id' => $customer->id,
                'ticket_id' => $ticket->id,
            ]);
        }

        // Create booking for another user
        $anotherCustomer = User::factory()->customer()->create();
        Booking::factory()->create([
            'user_id' => $anotherCustomer->id,
            'ticket_id' => $tickets[0]->id,
        ]);

        $response = $this->actingAs($customer)->getJson('/api/bookings');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'bookings' => [
                        '*' => [
                            'id',
                            'user_id',
                            'ticket_id',
                            'quantity',
                            'status',
                        ],
                    ]
                ]
            ]);

        $bookings = $response->json('data.bookings');
        $this->assertCount(3, $bookings);

        // Verify all bookings belong to the customer
        foreach ($bookings as $booking) {
            $this->assertEquals($customer->id, $booking['user_id']);
        }
    }

    /**
     * Test user can cancel their booking.
     */
    public function test_user_can_cancel_booking(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create([
            'event_id' => $event->id,
            'available' => 5,
            'quantity' => 10,
        ]);

        $booking = Booking::factory()->pending()->create([
            'user_id' => $customer->id,
            'ticket_id' => $ticket->id,
            'quantity' => 2,
        ]);

        $response = $this->actingAs($customer)
            ->putJson('/api/bookings/' . $booking->id . '/cancel');

        $response->assertStatus(200)
            ->assertJson([
                'message' => 'Booking cancelled successfully',
            ]);

        $booking->refresh();
        $this->assertEquals('cancelled', $booking->status);
    }

    /**
     * Test cancellation releases tickets.
     */
    public function test_cancellation_releases_tickets(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create([
            'event_id' => $event->id,
            'available' => 5,
            'quantity' => 10,
        ]);

        $booking = Booking::factory()->pending()->create([
            'user_id' => $customer->id,
            'ticket_id' => $ticket->id,
            'quantity' => 2,
        ]);

        $this->actingAs($customer)
            ->putJson('/api/bookings/' . $booking->id . '/cancel');

        $ticket->refresh();
        $this->assertEquals(7, $ticket->available); // 5 + 2
    }

    /**
     * Test cancellation processes refund.
     */
    public function test_cancellation_processes_refund(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create([
            'event_id' => $event->id,
            'available' => 5,
        ]);

        $booking = Booking::factory()->confirmed()->create([
            'user_id' => $customer->id,
            'ticket_id' => $ticket->id,
            'quantity' => 2,
        ]);

        // Create successful payment for the booking
        $payment = Payment::factory()->successful()->create([
            'booking_id' => $booking->id,
            'amount' => $ticket->price * $booking->quantity,
        ]);

        $this->actingAs($customer)
            ->putJson('/api/bookings/' . $booking->id . '/cancel');

        $payment->refresh();
        $this->assertEquals('refunded', $payment->status);
    }

    /**
     * Test user cannot cancel another user's booking.
     */
    public function test_user_cannot_cancel_another_users_booking(): void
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

        $response = $this->actingAs($customer2)
            ->putJson('/api/bookings/' . $booking->id . '/cancel');

        $response->assertStatus(403);

        $booking->refresh();
        $this->assertEquals('pending', $booking->status);
    }

    /**
     * Test cancelled booking cannot be cancelled again.
     */
    public function test_cancelled_booking_cannot_be_cancelled_again(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);

        $booking = Booking::factory()->cancelled()->create([
            'user_id' => $customer->id,
            'ticket_id' => $ticket->id,
        ]);

        $response = $this->actingAs($customer)
            ->putJson('/api/bookings/' . $booking->id . '/cancel');

        $response->assertStatus(400)
            ->assertJson([
                'message' => 'Booking is already cancelled',
            ]);
    }
}
