<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\Event;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Create specific test users with known credentials
        User::create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'password' => Hash::make('password'),
            'phone' => '+1234567890',
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $testOrganizer = User::create([
            'name' => 'Organizer User',
            'email' => 'organizer@example.com',
            'password' => Hash::make('password'),
            'phone' => '+1234567891',
            'role' => 'organizer',
            'email_verified_at' => now(),
        ]);

        $testCustomer = User::create([
            'name' => 'Customer User',
            'email' => 'customer@example.com',
            'password' => Hash::make('password'),
            'phone' => '+1234567892',
            'role' => 'customer',
            'email_verified_at' => now(),
        ]);

        // Create additional random users
        User::factory(1)->admin()->create();
        $organizers = collect([$testOrganizer])->merge(User::factory(2)->organizer()->create());
        $customers = collect([$testCustomer])->merge(User::factory(9)->customer()->create());

        // Create 5 events (created by organizers)
        $events = [];
        for ($i = 0; $i < 5; $i++) {
            $events[] = Event::factory()->create([
                'created_by' => $organizers[$i % 3]->id,
            ]);
        }

        // Create 15 tickets (3 per event)
        $tickets = [];
        foreach ($events as $event) {
            for ($i = 0; $i < 3; $i++) {
                $tickets[] = Ticket::factory()->create([
                    'event_id' => $event->id,
                ]);
            }
        }

        // Create 20 bookings with customers
        for ($i = 0; $i < 20; $i++) {
            $ticket = $tickets[$i % count($tickets)];
            $customer = $customers[$i % count($customers)];

            // Only create booking if ticket is available
            if ($ticket->isAvailable(1)) {
                $booking = Booking::factory()->confirmed()->create([
                    'user_id' => $customer->id,
                    'ticket_id' => $ticket->id,
                    'quantity' => 1,
                ]);

                // Reserve the ticket
                $ticket->reserve(1);

                // Create a successful payment for each booking
                Payment::factory()->successful()->create([
                    'booking_id' => $booking->id,
                    'amount' => $ticket->price,
                ]);
            }
        }
    }
}
