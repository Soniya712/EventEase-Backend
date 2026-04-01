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
        'event_type', 
        'shift',        // morning, day, evening
        'guest_count', 
        'total_amount', 
        'advance_payment_date',
        'confirmation_date',
        'payment_status',
        'status'        // pending, confirmed, cancelled
    ];

    // Relationship: A booking belongs to a Customer (User)
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // Relationship: A booking belongs to a Venue
    public function venue()
    {
        return $this->belongsTo(Venue::class);
    }
}