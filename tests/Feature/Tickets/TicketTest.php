<?php

namespace Tests\Feature\Tickets;

use App\Models\Booking;
use App\Models\Event;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ticket Test Suite
 *
 * Tests all ticket-related endpoints including:
 * - Ticket creation with authorization
 * - Ticket validation
 * - Ticket update and deletion
 * - Ticket-booking constraints
 */
class TicketTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test organizer can create ticket for their event.
     */
    public function test_organizer_can_create_ticket_for_event(): void
    {
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);

        $ticketData = [
            'event_id' => $event->id,
            'type' => 'VIP',
            'price' => 150.00,
            'quantity' => 50,
        ];

        $response = $this->actingAs($organizer)
            ->postJson('/api/events/' . $event->id . '/tickets', $ticketData);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'ticket' => [
                        'id',
                        'type',
                        'price',
                        'quantity',
                        'available',
                        'event_id',
                    ]
                ]
            ]);

        $this->assertDatabaseHas('tickets', [
            'type' => 'VIP',
            'event_id' => $event->id,
            'quantity' => 50,
        ]);
    }

    /**
     * Test customer cannot create ticket.
     */
    public function test_customer_cannot_create_ticket(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);

        $ticketData = [
            'event_id' => $event->id,
            'type' => 'VIP',
            'price' => 150.00,
            'quantity' => 50,
        ];

        $response = $this->actingAs($customer)
            ->postJson('/api/events/' . $event->id . '/tickets', $ticketData);

        $response->assertStatus(403);
    }

    /**
     * Test organizer cannot create ticket for another organizer's event.
     */
    public function test_organizer_cannot_create_ticket_for_another_event(): void
    {
        $organizer1 = User::factory()->organizer()->create();
        $organizer2 = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer1->id]);

        $ticketData = [
            'event_id' => $event->id,
            'type' => 'VIP',
            'price' => 150.00,
            'quantity' => 50,
        ];

        $response = $this->actingAs($organizer2)
            ->postJson('/api/events/' . $event->id . '/tickets', $ticketData);

        $response->assertStatus(403);
    }

    /**
     * Test ticket creation validates required fields.
     */
    public function test_ticket_creation_validates_required_fields(): void
    {
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);

        // Missing type
        $response = $this->actingAs($organizer)
            ->postJson('/api/events/' . $event->id . '/tickets', [
                'event_id' => $event->id,
                'price' => 150.00,
                'quantity' => 50,
            ]);
        $response->assertStatus(422)->assertJsonValidationErrors(['type']);

        // Missing price
        $response = $this->actingAs($organizer)
            ->postJson('/api/events/' . $event->id . '/tickets', [
                'event_id' => $event->id,
                'type' => 'VIP',
                'quantity' => 50,
            ]);
        $response->assertStatus(422)->assertJsonValidationErrors(['price']);

        // Missing quantity
        $response = $this->actingAs($organizer)
            ->postJson('/api/events/' . $event->id . '/tickets', [
                'event_id' => $event->id,
                'type' => 'VIP',
                'price' => 150.00,
            ]);
        $response->assertStatus(422)->assertJsonValidationErrors(['quantity']);
    }

    /**
     * Test ticket creation validates price is positive.
     */
    public function test_ticket_creation_validates_positive_price(): void
    {
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);

        $ticketData = [
            'event_id' => $event->id,
            'type' => 'VIP',
            'price' => -50.00,
            'quantity' => 50,
        ];

        $response = $this->actingAs($organizer)
            ->postJson('/api/events/' . $event->id . '/tickets', $ticketData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['price']);
    }

    /**
     * Test ticket creation validates quantity is positive.
     */
    public function test_ticket_creation_validates_positive_quantity(): void
    {
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);

        $ticketData = [
            'event_id' => $event->id,
            'type' => 'VIP',
            'price' => 150.00,
            'quantity' => -10,
        ];

        $response = $this->actingAs($organizer)
            ->postJson('/api/events/' . $event->id . '/tickets', $ticketData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['quantity']);
    }

    /**
     * Test organizer can update their ticket.
     */
    public function test_organizer_can_update_ticket(): void
    {
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);

        $updateData = [
            'type' => 'Premium VIP',
            'price' => 200.00,
            'quantity' => 100,
        ];

        $response = $this->actingAs($organizer)
            ->putJson('/api/tickets/' . $ticket->id, $updateData);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'ticket' => [
                        'id',
                        'type',
                        'price',
                        'quantity',
                    ]
                ]
            ]);

        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
            'type' => 'Premium VIP',
            'price' => 200.00,
        ]);
    }

    /**
     * Test non-owner cannot update ticket.
     */
    public function test_non_owner_cannot_update_ticket(): void
    {
        $organizer1 = User::factory()->organizer()->create();
        $organizer2 = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer1->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);

        $updateData = [
            'type' => 'Premium VIP',
            'price' => 200.00,
            'quantity' => 100,
        ];

        $response = $this->actingAs($organizer2)
            ->putJson('/api/tickets/' . $ticket->id, $updateData);

        $response->assertStatus(403);
    }

    /**
     * Test organizer can delete their ticket.
     */
    public function test_organizer_can_delete_ticket(): void
    {
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);

        $response = $this->actingAs($organizer)
            ->deleteJson('/api/tickets/' . $ticket->id);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);

        $this->assertDatabaseMissing('tickets', [
            'id' => $ticket->id,
        ]);
    }

    /**
     * Test non-owner cannot delete ticket.
     */
    public function test_non_owner_cannot_delete_ticket(): void
    {
        $organizer1 = User::factory()->organizer()->create();
        $organizer2 = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer1->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);

        $response = $this->actingAs($organizer2)
            ->deleteJson('/api/tickets/' . $ticket->id);

        $response->assertStatus(403);

        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
        ]);
    }

    /**
     * Test ticket deletion fails if bookings exist.
     */
    public function test_ticket_deletion_fails_if_bookings_exist(): void
    {
        $organizer = User::factory()->organizer()->create();
        $customer = User::factory()->customer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);

        // Create a booking for the ticket
        Booking::factory()->pending()->create([
            'user_id' => $customer->id,
            'ticket_id' => $ticket->id,
        ]);

        $response = $this->actingAs($organizer)
            ->deleteJson('/api/tickets/' . $ticket->id);

        $response->assertStatus(400)
            ->assertJson([
                'message' => 'Cannot delete ticket with existing bookings',
            ]);

        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
        ]);
    }

    /**
     * Test ticket deletion fails even if only cancelled bookings exist.
     */
    public function test_ticket_deletion_fails_with_cancelled_bookings(): void
    {
        $organizer = User::factory()->organizer()->create();
        $customer = User::factory()->customer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);

        // Create a cancelled booking
        Booking::factory()->cancelled()->create([
            'user_id' => $customer->id,
            'ticket_id' => $ticket->id,
        ]);

        $response = $this->actingAs($organizer)
            ->deleteJson('/api/tickets/' . $ticket->id);

        $response->assertStatus(400)
            ->assertJson([
                'success' => false,
            ]);

        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
        ]);
    }

    /**
     * Test customer cannot update ticket.
     */
    public function test_customer_cannot_update_ticket(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);

        $updateData = [
            'type' => 'Premium VIP',
            'price' => 200.00,
            'quantity' => 100,
        ];

        $response = $this->actingAs($customer)
            ->putJson('/api/tickets/' . $ticket->id, $updateData);

        $response->assertStatus(403);
    }

    /**
     * Test customer cannot delete ticket.
     */
    public function test_customer_cannot_delete_ticket(): void
    {
        $customer = User::factory()->customer()->create();
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $ticket = Ticket::factory()->create(['event_id' => $event->id]);

        $response = $this->actingAs($customer)
            ->deleteJson('/api/tickets/' . $ticket->id);

        $response->assertStatus(403);

        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
        ]);
    }
}
