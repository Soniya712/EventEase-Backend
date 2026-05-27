<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Venue extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'slug',
        'address',
        'city',
        'state',
        'zip_code',
        'contact_phone',
        'email',
        'website_url',
        'capacity',
        'price_per_plate',
        'description',
        'start_time',
        'end_time',
        'amenities',
        'event_types',
        'images',
        'primary_image',
        'status',
        'owner_id',
        'documents',
        'hall_cost',
    ];

    protected $casts = [
        'amenities' => 'array',
        'event_types' => 'array',
        'images' => 'array',
        'documents' => 'array',
        'capacity' => 'integer',
        'price_per_plate' => 'float',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the owner of the venue
     */
    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * Get the inquiries for the venue
     */
    public function inquiries()
    {
        return $this->hasMany(VenueInquiry::class);
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Accessor to get total number of bookings for this venue.
     * Usage: $venue->total_bookings
     * (Make sure to load the 'bookings' relationship first or use withCount.)
     */
    public function getTotalBookingsAttribute()
    {
        return $this->bookings()->count();
    }
}