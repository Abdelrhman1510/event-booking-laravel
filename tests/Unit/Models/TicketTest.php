<?php

namespace Tests\Unit\Models;

use App\Models\Booking;
use App\Models\Event;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ticket Model Unit Test Suite
 *
 * Tests the Ticket model methods and relationships including:
 * - Availability checking
 * - Ticket reservation
 * - Ticket release
 * - Relationships
 * - Business logic
 */
class TicketTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test isAvailable returns true when tickets available.
     */
    public function test_is_available_returns_true_when_tickets_available(): void
    {
        $ticket = Ticket::factory()->create([
            'available' => 10,
            'quantity' => 10,
        ]);

        $this->assertTrue($ticket->isAvailable());
        $this->assertTrue($ticket->isAvailable(5));
        $this->assertTrue($ticket->isAvailable(10));
    }

    /**
     * Test isAvailable returns false when tickets not available.
     */
    public function test_is_available_returns_false_when_tickets_not_available(): void
    {
        $ticket = Ticket::factory()->create([
            'available' => 5,
            'quantity' => 10,
        ]);

        $this->assertFalse($ticket->isAvailable(6));
        $this->assertFalse($ticket->isAvailable(10));
    }

    /**
     * Test isAvailable returns false when no tickets available.
     */
    public function test_is_available_returns_false_when_no_tickets_available(): void
    {
        $ticket = Ticket::factory()->create([
            'available' => 0,
            'quantity' => 10,
        ]);

        $this->assertFalse($ticket->isAvailable());
        $this->assertFalse($ticket->isAvailable(1));
    }

    /**
     * Test reserve decrements available tickets.
     */
    public function test_reserve_decrements_available_tickets(): void
    {
        $ticket = Ticket::factory()->create([
            'available' => 10,
            'quantity' => 10,
        ]);

        $result = $ticket->reserve(3);

        $this->assertTrue($result);
        $ticket->refresh();
        $this->assertEquals(7, $ticket->available);
    }

    /**
     * Test reserve fails if not enough tickets available.
     */
    public function test_reserve_fails_if_not_enough_tickets_available(): void
    {
        $ticket = Ticket::factory()->create([
            'available' => 5,
            'quantity' => 10,
        ]);

        $result = $ticket->reserve(6);

        $this->assertFalse($result);
        $ticket->refresh();
        $this->assertEquals(5, $ticket->available);
    }

    /**
     * Test reserve fails if requesting more than available.
     */
    public function test_reserve_fails_if_requesting_more_than_available(): void
    {
        $ticket = Ticket::factory()->create([
            'available' => 2,
            'quantity' => 10,
        ]);

        $result = $ticket->reserve(5);

        $this->assertFalse($result);
    }

    /**
     * Test reserve all available tickets.
     */
    public function test_reserve_all_available_tickets(): void
    {
        $ticket = Ticket::factory()->create([
            'available' => 10,
            'quantity' => 10,
        ]);

        $result = $ticket->reserve(10);

        $this->assertTrue($result);
        $ticket->refresh();
        $this->assertEquals(0, $ticket->available);
        $this->assertFalse($ticket->isAvailable());
    }

    /**
     * Test release increments available tickets.
     */
    public function test_release_increments_available_tickets(): void
    {
        $ticket = Ticket::factory()->create([
            'available' => 5,
            'quantity' => 10,
        ]);

        $ticket->release(3);

        $ticket->refresh();
        $this->assertEquals(8, $ticket->available);
    }

    /**
     * Test release can restore all tickets.
     */
    public function test_release_can_restore_all_tickets(): void
    {
        $ticket = Ticket::factory()->create([
            'available' => 0,
            'quantity' => 10,
        ]);

        $ticket->release(10);

        $ticket->refresh();
        $this->assertEquals(10, $ticket->available);
    }

    /**
     * Test multiple reserve operations.
     */
    public function test_multiple_reserve_operations(): void
    {
        $ticket = Ticket::factory()->create([
            'available' => 10,
            'quantity' => 10,
        ]);

        $ticket->reserve(2);
        $ticket->refresh();
        $this->assertEquals(8, $ticket->available);

        $ticket->reserve(3);
        $ticket->refresh();
        $this->assertEquals(5, $ticket->available);

        $ticket->reserve(5);
        $ticket->refresh();
        $this->assertEquals(0, $ticket->available);
    }

    /**
     * Test ticket belongs to event relationship.
     */
    public function test_ticket_belongs_to_event(): void
    {
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);

        $this->assertInstanceOf(Event::class, $ticket->event);
        $this->assertEquals($event->id, $ticket->event->id);
        $this->assertEquals($event->title, $ticket->event->title);
    }

    /**
     * Test ticket has many bookings relationship.
     */
    public function test_ticket_has_many_bookings(): void
    {
        $customer1 = User::factory()->customer()->create();
        $customer2 = User::factory()->customer()->create();
        $ticket = Ticket::factory()->create();

        $booking1 = Booking::factory()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $customer1->id,
        ]);

        $booking2 = Booking::factory()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $customer2->id,
        ]);

        $ticketBookings = $ticket->bookings;

        $this->assertCount(2, $ticketBookings);
        $this->assertTrue($ticketBookings->contains($booking1));
        $this->assertTrue($ticketBookings->contains($booking2));
    }

    /**
     * Test ticket without bookings returns empty collection.
     */
    public function test_ticket_without_bookings_returns_empty_collection(): void
    {
        $ticket = Ticket::factory()->create();

        $this->assertCount(0, $ticket->bookings);
    }

    /**
     * Test price is cast to decimal.
     */
    public function test_price_is_cast_to_decimal(): void
    {
        $ticket = Ticket::factory()->create(['price' => 99.99]);

        $this->assertEquals('99.99', $ticket->price);
    }

    /**
     * Test quantity is cast to integer.
     */
    public function test_quantity_is_cast_to_integer(): void
    {
        $ticket = Ticket::factory()->create(['quantity' => 100]);

        $this->assertIsInt($ticket->quantity);
        $this->assertEquals(100, $ticket->quantity);
    }

    /**
     * Test available is cast to integer.
     */
    public function test_available_is_cast_to_integer(): void
    {
        $ticket = Ticket::factory()->create(['available' => 50]);

        $this->assertIsInt($ticket->available);
        $this->assertEquals(50, $ticket->available);
    }

    /**
     * Test reserve and release cycle.
     */
    public function test_reserve_and_release_cycle(): void
    {
        $ticket = Ticket::factory()->create([
            'available' => 10,
            'quantity' => 10,
        ]);

        // Reserve 5 tickets
        $ticket->reserve(5);
        $ticket->refresh();
        $this->assertEquals(5, $ticket->available);

        // Release 3 tickets
        $ticket->release(3);
        $ticket->refresh();
        $this->assertEquals(8, $ticket->available);

        // Reserve 2 more
        $ticket->reserve(2);
        $ticket->refresh();
        $this->assertEquals(6, $ticket->available);
    }

    /**
     * Test isAvailable with exact match.
     */
    public function test_is_available_with_exact_match(): void
    {
        $ticket = Ticket::factory()->create([
            'available' => 5,
            'quantity' => 10,
        ]);

        $this->assertTrue($ticket->isAvailable(5));
        $this->assertFalse($ticket->isAvailable(6));
    }

    /**
     * Test reserve returns boolean.
     */
    public function test_reserve_returns_boolean(): void
    {
        $ticket = Ticket::factory()->create([
            'available' => 10,
            'quantity' => 10,
        ]);

        $result = $ticket->reserve(5);
        $this->assertIsBool($result);
        $this->assertTrue($result);

        $ticket->refresh();
        $result = $ticket->reserve(10);
        $this->assertIsBool($result);
        $this->assertFalse($result);
    }

    /**
     * Test ticket can access event creator.
     */
    public function test_ticket_can_access_event_creator(): void
    {
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);

        $creator = $ticket->event->creator;

        $this->assertInstanceOf(User::class, $creator);
        $this->assertEquals($organizer->id, $creator->id);
        $this->assertEquals('organizer', $creator->role);
    }

    /**
     * Test multiple tickets can belong to same event.
     */
    public function test_multiple_tickets_can_belong_to_same_event(): void
    {
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);

        $ticket1 = Ticket::factory()->create([
            'event_id' => $event->id,
            'type' => 'VIP',
        ]);

        $ticket2 = Ticket::factory()->create([
            'event_id' => $event->id,
            'type' => 'Standard',
        ]);

        $eventTickets = $event->tickets;

        $this->assertCount(2, $eventTickets);
        $this->assertTrue($eventTickets->contains($ticket1));
        $this->assertTrue($eventTickets->contains($ticket2));
    }

    /**
     * Test reserve single ticket.
     */
    public function test_reserve_single_ticket(): void
    {
        $ticket = Ticket::factory()->create([
            'available' => 10,
            'quantity' => 10,
        ]);

        $result = $ticket->reserve(1);

        $this->assertTrue($result);
        $ticket->refresh();
        $this->assertEquals(9, $ticket->available);
    }

    /**
     * Test release single ticket.
     */
    public function test_release_single_ticket(): void
    {
        $ticket = Ticket::factory()->create([
            'available' => 5,
            'quantity' => 10,
        ]);

        $ticket->release(1);

        $ticket->refresh();
        $this->assertEquals(6, $ticket->available);
    }
}
