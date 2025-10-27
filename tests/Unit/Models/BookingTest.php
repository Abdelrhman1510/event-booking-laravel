<?php

namespace Tests\Unit\Models;

use App\Models\Booking;
use App\Models\Event;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Booking Model Unit Test Suite
 *
 * Tests the Booking model methods and relationships including:
 * - Status checking methods
 * - Confirmation and cancellation
 * - Relationships
 * - Business logic
 */
class BookingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test isConfirmed returns true for confirmed booking.
     */
    public function test_is_confirmed_returns_true_for_confirmed_booking(): void
    {
        $booking = Booking::factory()->confirmed()->create();

        $this->assertTrue($booking->isConfirmed());
        $this->assertFalse($booking->isPending());
    }

    /**
     * Test isConfirmed returns false for non-confirmed booking.
     */
    public function test_is_confirmed_returns_false_for_non_confirmed_booking(): void
    {
        $booking = Booking::factory()->pending()->create();

        $this->assertFalse($booking->isConfirmed());
    }

    /**
     * Test isPending returns true for pending booking.
     */
    public function test_is_pending_returns_true_for_pending_booking(): void
    {
        $booking = Booking::factory()->pending()->create();

        $this->assertTrue($booking->isPending());
        $this->assertFalse($booking->isConfirmed());
    }

    /**
     * Test isPending returns false for non-pending booking.
     */
    public function test_is_pending_returns_false_for_non_pending_booking(): void
    {
        $booking = Booking::factory()->confirmed()->create();

        $this->assertFalse($booking->isPending());
    }

    /**
     * Test confirm updates status to confirmed.
     */
    public function test_confirm_updates_status_to_confirmed(): void
    {
        $booking = Booking::factory()->pending()->create();

        $result = $booking->confirm();

        $this->assertTrue($result);
        $booking->refresh();
        $this->assertEquals('confirmed', $booking->status);
        $this->assertTrue($booking->isConfirmed());
    }

    /**
     * Test confirm fails for non-pending booking.
     */
    public function test_confirm_fails_for_non_pending_booking(): void
    {
        $booking = Booking::factory()->confirmed()->create();

        $result = $booking->confirm();

        $this->assertFalse($result);
    }

    /**
     * Test confirm fails for cancelled booking.
     */
    public function test_confirm_fails_for_cancelled_booking(): void
    {
        $booking = Booking::factory()->cancelled()->create();

        $result = $booking->confirm();

        $this->assertFalse($result);
        $booking->refresh();
        $this->assertEquals('cancelled', $booking->status);
    }

    /**
     * Test cancel releases tickets.
     */
    public function test_cancel_releases_tickets(): void
    {
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create([
            'event_id' => $event->id,
            'available' => 5,
            'quantity' => 10,
        ]);

        $booking = Booking::factory()->pending()->create([
            'ticket_id' => $ticket->id,
            'quantity' => 3,
        ]);

        $booking->cancel();

        $ticket->refresh();
        $this->assertEquals(8, $ticket->available); // 5 + 3
    }

    /**
     * Test cancel refunds successful payment.
     */
    public function test_cancel_refunds_successful_payment(): void
    {
        $booking = Booking::factory()->confirmed()->create();
        $payment = Payment::factory()->successful()->create([
            'booking_id' => $booking->id,
        ]);

        $booking->cancel();

        $payment->refresh();
        $this->assertEquals('refunded', $payment->status);
        $this->assertTrue($payment->isRefunded());
    }

    /**
     * Test cancel does not refund failed payment.
     */
    public function test_cancel_does_not_refund_failed_payment(): void
    {
        $booking = Booking::factory()->pending()->create();
        $payment = Payment::factory()->failed()->create([
            'booking_id' => $booking->id,
        ]);

        $booking->cancel();

        $payment->refresh();
        $this->assertEquals('failed', $payment->status);
    }

    /**
     * Test cancel updates booking status to cancelled.
     */
    public function test_cancel_updates_booking_status_to_cancelled(): void
    {
        $booking = Booking::factory()->pending()->create();

        $result = $booking->cancel();

        $this->assertTrue($result);
        $booking->refresh();
        $this->assertEquals('cancelled', $booking->status);
    }

    /**
     * Test cancel fails for already cancelled booking.
     */
    public function test_cancel_fails_for_already_cancelled_booking(): void
    {
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create([
            'event_id' => $event->id,
            'available' => 5,
        ]);

        $booking = Booking::factory()->cancelled()->create([
            'ticket_id' => $ticket->id,
            'quantity' => 2,
        ]);

        $result = $booking->cancel();

        $this->assertFalse($result);
        $ticket->refresh();
        $this->assertEquals(5, $ticket->available); // Unchanged
    }

    /**
     * Test booking belongs to user relationship.
     */
    public function test_booking_belongs_to_user(): void
    {
        $user = User::factory()->customer()->create();
        $booking = Booking::factory()->create(['user_id' => $user->id]);

        $this->assertInstanceOf(User::class, $booking->user);
        $this->assertEquals($user->id, $booking->user->id);
        $this->assertEquals($user->email, $booking->user->email);
    }

    /**
     * Test booking belongs to ticket relationship.
     */
    public function test_booking_belongs_to_ticket(): void
    {
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);
        $booking = Booking::factory()->create(['ticket_id' => $ticket->id]);

        $this->assertInstanceOf(Ticket::class, $booking->ticket);
        $this->assertEquals($ticket->id, $booking->ticket->id);
        $this->assertEquals($ticket->type, $booking->ticket->type);
    }

    /**
     * Test booking has one payment relationship.
     */
    public function test_booking_has_one_payment(): void
    {
        $booking = Booking::factory()->create();
        $payment = Payment::factory()->successful()->create(['booking_id' => $booking->id]);

        $this->assertInstanceOf(Payment::class, $booking->payment);
        $this->assertEquals($payment->id, $booking->payment->id);
        $this->assertEquals($payment->amount, $booking->payment->amount);
    }

    /**
     * Test booking without payment returns null.
     */
    public function test_booking_without_payment_returns_null(): void
    {
        $booking = Booking::factory()->pending()->create();

        $this->assertNull($booking->payment);
    }

    /**
     * Test multiple bookings can exist for same user.
     */
    public function test_multiple_bookings_can_exist_for_same_user(): void
    {
        $user = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket1 = Ticket::factory()->create(['event_id' => $event->id]);
        $ticket2 = Ticket::factory()->create(['event_id' => $event->id]);

        $booking1 = Booking::factory()->create([
            'user_id' => $user->id,
            'ticket_id' => $ticket1->id,
        ]);

        $booking2 = Booking::factory()->create([
            'user_id' => $user->id,
            'ticket_id' => $ticket2->id,
        ]);

        $userBookings = $user->bookings;
        $this->assertCount(2, $userBookings);
        $this->assertTrue($userBookings->contains($booking1));
        $this->assertTrue($userBookings->contains($booking2));
    }

    /**
     * Test confirmed booking can be cancelled.
     */
    public function test_confirmed_booking_can_be_cancelled(): void
    {
        $booking = Booking::factory()->confirmed()->create();

        $result = $booking->cancel();

        $this->assertTrue($result);
        $booking->refresh();
        $this->assertEquals('cancelled', $booking->status);
    }

    /**
     * Test booking quantity is stored as integer.
     */
    public function test_booking_quantity_is_stored_as_integer(): void
    {
        $booking = Booking::factory()->create(['quantity' => 5]);

        $this->assertIsInt($booking->quantity);
        $this->assertEquals(5, $booking->quantity);
    }

    /**
     * Test booking can access ticket event.
     */
    public function test_booking_can_access_ticket_event(): void
    {
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);
        $booking = Booking::factory()->create(['ticket_id' => $ticket->id]);

        $bookingEvent = $booking->ticket->event;

        $this->assertInstanceOf(Event::class, $bookingEvent);
        $this->assertEquals($event->id, $bookingEvent->id);
        $this->assertEquals($event->title, $bookingEvent->title);
    }
}
