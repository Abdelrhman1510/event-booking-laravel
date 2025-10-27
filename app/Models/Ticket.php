<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ticket extends Model
{
    use HasFactory;

    protected $fillable = [
        'type',
        'price',
        'quantity',
        'available',
        'event_id',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'quantity' => 'integer',
            'available' => 'integer',
        ];
    }

    /**
     * Get the event this ticket belongs to.
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Get all bookings for this ticket.
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Check if ticket is available for booking.
     */
    public function isAvailable(int $quantity = 1): bool
    {
        return $this->available >= $quantity;
    }

    /**
     * Reserve tickets.
     */
    public function reserve(int $quantity): bool
    {
        if (!$this->isAvailable($quantity)) {
            return false;
        }

        $this->decrement('available', $quantity);
        return true;
    }

    /**
     * Release reserved tickets.
     */
    public function release(int $quantity): void
    {
        $this->increment('available', $quantity);
    }
}
