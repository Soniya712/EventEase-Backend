<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasApiTokens, HasRoles;

    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'address', // Add address if needed
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Check if user has admin role (using Spatie)
     */
    public function isAdmin(): bool
    {
        return $this->hasRole('admin');
    }

    /**
     * Check if user has owner role (using Spatie)
     */
    public function isOwner(): bool
    {
        return $this->hasRole('owner');
    }

    /**
     * Check if user has user role (using Spatie)
     */
    public function isUser(): bool
    {
        return $this->hasRole('user');
    }

    /**
     * Get the venues owned by this user (if owner)
     */
    public function venues()
    {
        return $this->hasMany(Venue::class, 'owner_id');
    }

    /**
     * Get the inquiries made by this user
     */
    public function inquiries()
    {
        return $this->hasMany(VenueInquiry::class);
    }

    /**
     * Get the bookings made by this user
     */
    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Get user's full name (alias for name)
     */
    public function getFullNameAttribute()
    {
        return $this->name;
    }

    /**
     * Scope for admin users
     */
    public function scopeAdmins($query)
    {
        return $query->role('admin');
    }

    /**
     * Scope for owner users
     */
    public function scopeOwners($query)
    {
        return $query->role('owner');
    }

    /**
     * Scope for regular users
     */
    public function scopeUsers($query)
    {
        return $query->role('user');
    }
}