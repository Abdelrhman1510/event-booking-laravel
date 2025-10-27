<?php

namespace Tests\Feature\Events;

use App\Models\Event;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Event Test Suite
 *
 * Tests all event-related endpoints including:
 * - Event listing with pagination
 * - Event search and filtering
 * - Event creation, update, and deletion
 * - Authorization and permissions
 * - Cache invalidation
 */
class EventTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test getting paginated list of events.
     */
    public function test_can_get_paginated_event_list(): void
    {
        $user = User::factory()->organizer()->create();
        Event::factory()->count(15)->create(['created_by' => $user->id]);

        $response = $this->actingAs($user)->getJson('/api/events');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'current_page',
                    'data' => [
                        '*' => [
                            'id',
                            'title',
                            'description',
                            'date',
                            'location',
                            'created_by',
                            'created_at',
                            'updated_at',
                        ],
                    ],
                    'first_page_url',
                    'from',
                    'last_page',
                    'last_page_url',
                    'links',
                    'next_page_url',
                    'path',
                    'per_page',
                    'prev_page_url',
                    'to',
                    'total',
                ],
            ]);

        $this->assertCount(15, $response->json('data.data'));
    }

    /**
     * Test searching events by title.
     */
    public function test_can_search_events_by_title(): void
    {
        $user = User::factory()->organizer()->create();
        Event::factory()->create([
            'title' => 'Laravel Conference 2024',
            'created_by' => $user->id,
        ]);
        Event::factory()->create([
            'title' => 'Vue.js Meetup',
            'created_by' => $user->id,
        ]);

        $response = $this->actingAs($user)->getJson('/api/events?search=Laravel');

        $response->assertStatus(200);
        $data = $response->json('data.data');
        $this->assertNotEmpty($data);
        $this->assertStringContainsString('Laravel', $data[0]['title']);
    }

    /**
     * Test filtering events by location.
     */
    public function test_can_filter_events_by_location(): void
    {
        $user = User::factory()->organizer()->create();
        Event::factory()->create([
            'location' => 'New York',
            'created_by' => $user->id,
        ]);
        Event::factory()->create([
            'location' => 'San Francisco',
            'created_by' => $user->id,
        ]);

        $response = $this->actingAs($user)->getJson('/api/events?location=New York');

        $response->assertStatus(200);
        $data = $response->json('data.data');
        $this->assertNotEmpty($data);
        foreach ($data as $event) {
            $this->assertStringContainsString('New York', $event['location']);
        }
    }

    /**
     * Test filtering events by date.
     */
    public function test_can_filter_events_by_date(): void
    {
        $user = User::factory()->organizer()->create();
        $futureDate = now()->addMonth()->format('Y-m-d');

        Event::factory()->create([
            'date' => $futureDate,
            'created_by' => $user->id,
        ]);
        Event::factory()->create([
            'date' => now()->subMonth(),
            'created_by' => $user->id,
        ]);

        $response = $this->actingAs($user)->getJson('/api/events?date=' . $futureDate);

        $response->assertStatus(200);
        $data = $response->json('data.data');
        $this->assertNotEmpty($data);
    }

    /**
     * Test getting single event with tickets.
     */
    public function test_can_get_single_event_with_tickets(): void
    {
        $user = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $user->id]);
        Ticket::factory()->count(3)->create(['event_id' => $event->id]);

        $response = $this->actingAs($user)->getJson('/api/events/' . $event->id);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'event' => [
                        'id',
                        'title',
                        'description',
                        'date',
                        'location',
                        'created_by',
                        'tickets' => [
                            '*' => [
                                'id',
                                'type',
                                'price',
                                'quantity',
                                'available',
                                'event_id',
                            ],
                        ],
                        'created_at',
                        'updated_at',
                    ],
                ],
            ])
            ->assertJson([
                'success' => true,
                'data' => [
                    'event' => [
                        'id' => $event->id,
                    ],
                ],
            ]);

        $this->assertCount(3, $response->json('data.event.tickets'));
    }

    /**
     * Test getting non-existent event returns 404.
     */
    public function test_getting_non_existent_event_returns_404(): void
    {
        $user = User::factory()->organizer()->create();

        $response = $this->actingAs($user)->getJson('/api/events/99999');

        $response->assertStatus(404);
    }

    /**
     * Test organizer can create event.
     */
    public function test_organizer_can_create_event(): void
    {
        $organizer = User::factory()->organizer()->create();

        $eventData = [
            'title' => 'New Conference',
            'description' => 'A great conference',
            'date' => now()->addMonth()->format('Y-m-d H:i:s'),
            'location' => 'Convention Center',
        ];

        $response = $this->actingAs($organizer)->postJson('/api/events', $eventData);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'event' => [
                        'id',
                        'title',
                        'description',
                        'date',
                        'location',
                        'created_by',
                        'created_at',
                        'updated_at',
                    ],
                ],
            ])
            ->assertJson([
                'success' => true,
                'data' => [
                    'event' => [
                        'title' => 'New Conference',
                        'location' => 'Convention Center',
                    ],
                ],
            ]);

        $this->assertDatabaseHas('events', [
            'title' => 'New Conference',
            'created_by' => $organizer->id,
        ]);
    }

    /**
     * Test customer cannot create event.
     */
    public function test_customer_cannot_create_event(): void
    {
        $customer = User::factory()->customer()->create();

        $eventData = [
            'title' => 'New Conference',
            'description' => 'A great conference',
            'date' => now()->addMonth()->format('Y-m-d H:i:s'),
            'location' => 'Convention Center',
        ];

        $response = $this->actingAs($customer)->postJson('/api/events', $eventData);

        $response->assertStatus(403);
    }

    /**
     * Test event creation validates required fields.
     */
    public function test_event_creation_validates_required_fields(): void
    {
        $organizer = User::factory()->organizer()->create();

        // Missing title
        $response = $this->actingAs($organizer)->postJson('/api/events', [
            'description' => 'A great conference',
            'date' => now()->addMonth()->format('Y-m-d H:i:s'),
            'location' => 'Convention Center',
        ]);
        $response->assertStatus(422)->assertJsonValidationErrors(['title']);

        // Missing date
        $response = $this->actingAs($organizer)->postJson('/api/events', [
            'title' => 'New Conference',
            'description' => 'A great conference',
            'location' => 'Convention Center',
        ]);
        $response->assertStatus(422)->assertJsonValidationErrors(['date']);

        // Missing location
        $response = $this->actingAs($organizer)->postJson('/api/events', [
            'title' => 'New Conference',
            'description' => 'A great conference',
            'date' => now()->addMonth()->format('Y-m-d H:i:s'),
        ]);
        $response->assertStatus(422)->assertJsonValidationErrors(['location']);
    }

    /**
     * Test event owner can update their event.
     */
    public function test_event_owner_can_update_event(): void
    {
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);

        $updateData = [
            'title' => 'Updated Conference',
            'description' => 'Updated description',
            'date' => now()->addMonths(2)->format('Y-m-d H:i:s'),
            'location' => 'New Location',
        ];

        $response = $this->actingAs($organizer)->putJson('/api/events/' . $event->id, $updateData);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'event' => [
                        'id' => $event->id,
                        'title' => 'Updated Conference',
                        'location' => 'New Location',
                    ],
                ],
            ]);

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'title' => 'Updated Conference',
        ]);
    }

    /**
     * Test non-owner cannot update event.
     */
    public function test_non_owner_cannot_update_event(): void
    {
        $organizer1 = User::factory()->organizer()->create();
        $organizer2 = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer1->id]);

        $updateData = [
            'title' => 'Updated Conference',
            'description' => 'Updated description',
            'date' => now()->addMonths(2)->format('Y-m-d H:i:s'),
            'location' => 'New Location',
        ];

        $response = $this->actingAs($organizer2)->putJson('/api/events/' . $event->id, $updateData);

        $response->assertStatus(403);
    }

    /**
     * Test event owner can delete their event.
     */
    public function test_event_owner_can_delete_event(): void
    {
        $organizer = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);

        $response = $this->actingAs($organizer)->deleteJson('/api/events/' . $event->id);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Event deleted successfully',
            ]);

        $this->assertDatabaseMissing('events', [
            'id' => $event->id,
        ]);
    }

    /**
     * Test non-owner cannot delete event.
     */
    public function test_non_owner_cannot_delete_event(): void
    {
        $organizer1 = User::factory()->organizer()->create();
        $organizer2 = User::factory()->organizer()->create();
        $event = Event::factory()->create(['created_by' => $organizer1->id]);

        $response = $this->actingAs($organizer2)->deleteJson('/api/events/' . $event->id);

        $response->assertStatus(403);

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
        ]);
    }

}
