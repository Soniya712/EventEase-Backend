<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SavedVenue;
use App\Models\Venue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SavedVenueController extends Controller
{
    public function index()
    {
        $saved = SavedVenue::with('venue')
            ->where('user_id', Auth::id())
            ->get()
            ->map(function ($item) {
                $venue = $item->venue;
                return [
                    'id' => $item->id,
                    'venue_id' => $venue->id,
                    'name' => $venue->name,
                    'description' => $venue->description,
                    'city' => $venue->city,
                    'address' => $venue->address,
                    'capacity' => $venue->capacity,
                    'price_per_plate' => $venue->price_per_plate,
                    'rating' => $venue->rating ?? 4.5,
                    'review_count' => 0,
                    'primary_image' => $venue->primary_image,
                    'amenities' => is_array($venue->amenities) ? $venue->amenities : [],
                    'saved_at' => $item->created_at->toISOString(),
                    'venue' => [
                        'id' => $venue->id,
                        'name' => $venue->name,
                        'city' => $venue->city,
                        'price_per_plate' => $venue->price_per_plate,
                        'capacity' => $venue->capacity,
                        'rating' => $venue->rating ?? 4.5,
                    ],
                ];
            });
        return response()->json($saved);
    }

    public function save($venueId)
    {
        $venue = Venue::findOrFail($venueId);
        $userId = Auth::id();

        $exists = SavedVenue::where('user_id', $userId)->where('venue_id', $venueId)->exists();
        if ($exists) {
            return response()->json(['message' => 'Already saved'], 409);
        }

        $saved = SavedVenue::create([
            'user_id' => $userId,
            'venue_id' => $venueId,
        ]);

        return response()->json(['message' => 'Venue saved', 'saved' => true], 201);
    }

    public function unsave($venueId)
    {
        $userId = Auth::id();
        $deleted = SavedVenue::where('user_id', $userId)->where('venue_id', $venueId)->delete();

        if ($deleted) {
            return response()->json(['message' => 'Venue removed', 'saved' => false]);
        }
        return response()->json(['message' => 'Not found'], 404);
    }
    
}