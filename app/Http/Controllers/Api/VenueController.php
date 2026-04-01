<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Venue;
use App\Models\User; 
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

class VenueController extends Controller
{
    /**
     * 1. DASHBOARD STATS (For Owner)
     */
    public function dashboardStats()
    {
        try {
            $userId = Auth::id();
            return response()->json([
                'total_venues' => Venue::where('user_id', $userId)->count(),
                'total_bookings' => 0,
                'active_venues' => Venue::where('user_id', $userId)->where('status', 'active')->count(),
                'pending_venues' => Venue::where('user_id', $userId)->where('status', 'pending')->count(),
                'recent_venues' => Venue::where('user_id', $userId)
                    ->latest()
                    ->take(5)
                    ->get()
                    ->map(fn ($v) => $this->formatVenue($v)),
            ]);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Dashboard error'], 500);
        }
    }

    /**
     * ADMIN: Dashboard Stats
     */
    public function adminDashboardStats()
    {
        try {
            return response()->json([
                'stats' => [
                    'totalUsers' => User::count(),
                    'totalVenues' => Venue::count(),
                    'activeBookings' => 0, 
                    'totalRevenue' => Venue::where('status', 'active')->sum('price_per_plate'),
                    'systemHealth' => 100,
                    'pendingApprovals' => Venue::where('status', 'pending')->count(),
                ],
                'recent_activities' => Venue::with('user')->latest()->take(5)->get()->map(function($v) {
                    return [
                        'action' => "New Venue: " . $v->name,
                        'user' => $v->user->name ?? 'Unknown',
                        'time' => $v->created_at->diffForHumans(),
                        'type' => $v->status === 'pending' ? 'warning' : 'success'
                    ];
                }),
                'metrics' => [
                    'serverLoad' => rand(5, 15),
                    'dbUsage' => rand(20, 40),
                    'responseTime' => 110
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Admin stats error'], 500);
        }
    }

    /**
     * OWNER: List venues
     */
    public function index()
    {
        return response()->json(
            Venue::where('user_id', Auth::id())
                ->latest()
                ->get()
                ->map(fn ($v) => $this->formatVenue($v))
        );
    }

    /**
     * ADMIN: Get all venues for approval
     */
    public function adminApprovals()
    {
        $venues = Venue::with('user')
            ->where('status', 'pending')
            ->latest()
            ->get();

        return response()->json($venues->map(fn($venue) => $this->formatAdminVenue($venue)));
    }

    /**
     * OWNER: Create venue
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string',
            'city' => 'required|string',
            'contact_phone' => 'required|string',
        ]);

        try {
            $imagePaths = [];
            if ($request->hasFile('new_images')) {
                foreach ($request->file('new_images') as $image) {
                    $imagePaths[] = $image->store('venues', 'public');
                }
            }

            $venue = Venue::create([
                'user_id' => Auth::id(),
                'name' => $request->name,
                'slug' => Str::slug($request->name) . '-' . uniqid(),
                'city' => $request->city,
                'state' => $request->state,
                'address' => $request->address,
                'contact_phone' => $request->contact_phone,
                'email' => $request->email,
                'capacity' => (int) $request->capacity,
                'price_per_plate' => (float) $request->price_per_plate,
                'description' => $request->description,
                'amenities' => $this->parseJsonField($request->amenities),
                'event_types' => $this->parseJsonField($request->event_types),
                'images' => $imagePaths,
                'primary_image' => $imagePaths[0] ?? null,
                'status' => 'pending',
            ]);

            return response()->json($this->formatVenue($venue), 201);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Create failed'], 500);
        }
    }

    /**
     * OWNER: Show specific venue
     */
    public function show($id)
    {
        $venue = Venue::where('user_id', Auth::id())->findOrFail($id);
        return response()->json($this->formatVenue($venue));
    }

    /**
     * OWNER: Update venue
     */
    public function update(Request $request, $id)
    {
        $venue = Venue::where('user_id', Auth::id())->findOrFail($id);
        try {
            $existingImages = $this->parseJsonField($request->images);

            if ($request->hasFile('new_images')) {
                foreach ($request->file('new_images') as $image) {
                    $existingImages[] = $image->store('venues', 'public');
                }
            }

            $venue->update([
                'name' => $request->name ?? $venue->name,
                'city' => $request->city ?? $venue->city,
                'capacity' => $request->capacity ?? $venue->capacity,
                'price_per_plate' => $request->price_per_plate ?? $venue->price_per_plate,
                'description' => $request->description ?? $venue->description,
                'amenities' => $request->has('amenities') ? $this->parseJsonField($request->amenities) : $venue->amenities,
                'event_types' => $request->has('event_types') ? $this->parseJsonField($request->event_types) : $venue->event_types,
                'images' => $existingImages,
                'primary_image' => $existingImages[0] ?? null,
                'status' => 'pending', // Re-verify on edit
            ]);

            return response()->json($this->formatVenue($venue));
        } catch (\Exception $e) {
            return response()->json(['message' => 'Update failed'], 500);
        }
    }

    /**
     * PUBLIC: Browse all venues
     */
    public function publicIndex()
    {
        return response()->json(
            Venue::where('status', 'active')
                ->latest()
                ->get()
                ->map(fn ($v) => $this->formatVenue($v))
        );
    }

    /**
     * PUBLIC: Show specific venue detail
     * FIXED: This now allows the OWNER to see their own venue even if PENDING
     */
    public function publicShow($id)
    {
        $venue = Venue::with('user')->findOrFail($id);

        // Logic: Only show if Active OR if requester is the Owner/Admin
        if ($venue->status !== 'active') {
            $user = Auth::guard('sanctum')->user();
            if (!$user || ($user->id !== $venue->user_id && $user->role !== 'admin')) {
                return response()->json(['message' => 'Venue not yet approved'], 404);
            }
        }

        return response()->json($this->formatVenue($venue));
    }

    public function approve($id)
    {
        $venue = Venue::findOrFail($id);
        $venue->update(['status' => 'active']); 
        return response()->json(['message' => 'Venue approved!']);
    }

    public function reject(Request $request, $id)
    {
        $venue = Venue::findOrFail($id);
        $venue->update(['status' => 'rejected']);
        return response()->json(['message' => 'Venue rejected']);
    }

    /**
     * HELPERS
     */
    private function formatVenue(Venue $venue)
    {
        $data = $venue->toArray();

        // 1. Format Images to full URLs
        $data['images'] = collect($venue->images ?? [])
            ->map(fn ($path) => url(Storage::url($path)))
            ->values();

        $data['primary_image'] = $venue->primary_image
            ? url(Storage::url($venue->primary_image))
            : null;

        // 2. Format Owner Info for the Frontend Detail Page
        $data['owner'] = [
            'name' => $venue->user->name ?? 'Venue Owner',
            'email' => $venue->user->email ?? 'Not available',
            'phone' => $venue->contact_phone ?? 'Not available',
            'verified' => true,
            'response_time' => 'Within 24 hours'
        ];

        // 3. Ensure JSON fields are returned as arrays
        $data['amenities'] = $this->parseJsonField($venue->amenities);
        $data['event_types'] = $this->parseJsonField($venue->event_types);

        return $data;
    }

    private function formatAdminVenue(Venue $venue)
    {
        $data = $this->formatVenue($venue); 
        $data['owner_name'] = $venue->user->name ?? 'Unknown';
        return $data;
    }

    private function parseJsonField($field)
    {
        if (is_array($field)) return $field;
        if (!$field) return [];
        // Handle cases where double encoding might have happened
        $decoded = json_decode($field, true);
        if (is_string($decoded)) {
            $decoded = json_decode($decoded, true);
        }
        return is_array($decoded) ? $decoded : [];
    }
    public function sendInquiry(Request $request, $id) {
        $validator = Validator::make($request->all(), [
            'full_name' => 'required|string|max:255',
            'contact' => 'required|string|max:20',
            'email' => 'required|email|max:255',
            'message' => 'required|string|min:10'
        ]);
    
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
    
        // Create inquiry record
        $inquiry = Inquiry::create([
            'venue_id' => $id,
            'full_name' => $request->full_name,
            'contact' => $request->contact,
            'email' => $request->email,
            'message' => $request->message,
            'user_id' => auth()->id() // if logged in
        ]);
    
        // Send email notification to venue owner
        // You can use Mail::send() or create a notification
        
        return response()->json(['message' => 'Inquiry sent successfully']);
    }
}