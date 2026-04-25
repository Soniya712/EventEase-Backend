<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'venue_id',
        'event_date',
        'guest_count',
        'event_type',
        'confirmation_date',
        'advance_payment_date',
        'advance_paid_at',
        'total_amount',
        'advance_paid',
        'remaining_due',
        'payment_status',
        'special_requests',
        'status',
    ];

    protected $casts = [
        'event_date' => 'date',
        'confirmation_date' => 'date',
        'advance_payment_date' => 'date',
        'total_price' => 'decimal:2',
        'advance_paid' => 'decimal:2',
        'remaining_due' => 'decimal:2',
    ];

    /**
     * Relationships
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function venue()
    {
        return $this->belongsTo(Venue::class);
    }

    /**
     * Helper Methods (Optional but Recommended)
     */

    public function calculateRemaining()
    {
        $this->remaining_due = $this->total_price - $this->advance_paid;
    }

    public function updatePaymentStatus()
    {
        if ($this->advance_paid == 0) {
            $this->payment_status = 'unpaid';
        } elseif ($this->advance_paid < $this->total_price) {
            $this->payment_status = 'partial';
        } else {
            $this->payment_status = 'paid';
        }
    }
    
}