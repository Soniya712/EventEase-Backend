<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SavedVenue;
use App\Models\Venue;
use App\Models\User; 
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use App\Helpers\NotificationHelper;
use App\Models\Notification;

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

        $documentPaths = [];
        if ($request->hasFile('new_documents')) {
            foreach ($request->file('new_documents') as $doc) {
                $documentPaths[] = $doc->store('venues/documents', 'public');
            }
        }

        $venue = Venue::create([
            'user_id' => Auth::id(),
            'owner_id' => Auth::id(),
            'name' => $request->name,
            'slug' => Str::slug($request->name) . '-' . uniqid(),
            'city' => $request->city,
            'state' => $request->state,
            'address' => $request->address,
            'contact_phone' => $request->contact_phone,
            'email' => $request->email,
            'hall_cost' => (float) $request->hall_cost,
            'capacity' => (int) $request->capacity,
            'price_per_plate' => (float) $request->price_per_plate,
            'description' => $request->description,
            'amenities' => $this->parseJsonField($request->amenities),
            'event_types' => $this->parseJsonField($request->event_types),
            'images' => $imagePaths,
            'documents' => $documentPaths,
            'primary_image' => $imagePaths[0] ?? null,
            'status' => 'pending',
        ]);

        $admins = User::role('admin')->get();
        foreach ($admins as $admin) {
            Notification::create([
                'user_id' => $admin->id,
                'type' => 'venue_pending',
                'title' => 'New Venue Pending Approval',
                'message' => "{$venue->name} has been submitted for approval by {$venue->user->name}.",
                'data' => json_encode([
                    'venue_id' => $venue->id,
                    'venue_name' => $venue->name,
                ]),
                'is_read' => false,
            ]);
        }

        return response()->json($this->formatVenue($venue), 201);
    } catch (\Exception $e) {
        return response()->json(['message' => $e->getMessage()], 500);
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
 * Convert a full URL to a relative storage path.
 */
private function normalizePath(?string $path): ?string
{
    if (!$path) return null;

    // If it's already relative and starts with 'venues/' or 'storage/', keep it.
    if (preg_match('#^(venues/|storage/)#', $path)) {
        return $path;
    }

    // If it's a full URL, extract everything after '/storage/'
    if (preg_match('#/storage/(.*)$#', $path, $matches)) {
        return $matches[1];
    }

    // Fallback: keep as is (but log a warning)
    Log::warning('Unexpected image path format', ['path' => $path]);
    return $path;
}

/**
 * OWNER: Update venue
 */
public function update(Request $request, $id)
{
    $venue = Venue::where('user_id', Auth::id())->findOrFail($id);
    try {
        // Normalize existing images from request (they may be absolute URLs)
        $existingImages = collect($this->parseJsonField($request->images))
            ->map(fn($img) => $this->normalizePath($img))
            ->filter()
            ->values()
            ->toArray();

        if ($request->hasFile('new_images')) {
            foreach ($request->file('new_images') as $image) {
                $existingImages[] = $image->store('venues', 'public');
            }
        }

        // Normalize existing documents similarly
        $existingDocuments = collect($this->parseJsonField($request->documents))
            ->map(fn($doc) => $this->normalizePath($doc))
            ->filter()
            ->values()
            ->toArray();

        if ($request->hasFile('new_documents')) {
            foreach ($request->file('new_documents') as $doc) {
                $existingDocuments[] = $doc->store('venues/documents', 'public');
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
            'documents' => $existingDocuments,
            'hall_cost' => $request->hall_cost ?? $venue->hall_cost,
            'primary_image' => $existingImages[0] ?? null,
            'status' => 'pending',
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
        if ($venue->status !== 'active') {
            $user = Auth::guard('sanctum')->user();
            if (!$user || ($user->id !== $venue->user_id && $user->role !== 'admin')) {
                return response()->json(['message' => 'Venue not yet approved'], 404);
            }
        }

        $data = $this->formatVenue($venue);
        $user = Auth::guard('sanctum')->user();
        $data['saved'] = false;
        if ($user) {
            $data['saved'] = SavedVenue::where('user_id', $user->id)
                ->where('venue_id', $venue->id)
                ->exists();
        }
        return response()->json($data);
    }

    public function approve($id)
    {
        $venue = Venue::findOrFail($id);
        $venue->update(['status' => 'active']);

        // 🔔 Notify the owner that the venue is approved
        NotificationHelper::venueApproved($venue->user_id, $venue->name);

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
        
        $data['documents'] = collect($venue->documents ?? [])
        ->map(fn ($path) => url(Storage::url($path)))
        ->values();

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
        $data['hall_cost'] = $venue->hall_cost;   // ensure it's present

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

    /**
     * PUBLIC: Search venues with filters (location, guests)
     * GET /api/venues/search?location=Kathmandu&guests=300
     */
    public function publicSearch(Request $request)
    {
        $query = Venue::where('status', 'active');
        
        // Filter by location (city)
        if ($request->filled('location')) {
            $query->where('city', 'like', '%' . $request->location . '%');
        }
        
        // Filter by guest capacity (minimum capacity)
        if ($request->filled('guests')) {
            $guestCount = (int) $request->guests;
            $query->where('capacity', '>=', $guestCount);
        }
        
        // Filter by guest range (alternative: 100-300, 300-500)
        if ($request->filled('guest_range')) {
            $range = explode('-', $request->guest_range);
            if (count($range) == 2) {
                $min = (int) $range[0];
                $max = (int) $range[1];
                $query->whereBetween('capacity', [$min, $max]);
            }
        }
        
        // Sort by recommendation (most popular: views or bookings)
        // If you have a 'views' column, use it; otherwise fallback to capacity desc
        $sortBy = $request->get('sort', 'recommended');
        if ($sortBy === 'recommended') {
            // If you added 'views' column, use: $query->orderBy('views', 'desc');
            $query->orderBy('capacity', 'desc')->orderBy('id', 'desc');
        } elseif ($sortBy === 'price_low') {
            $query->orderBy('price_per_plate', 'asc');
        } elseif ($sortBy === 'price_high') {
            $query->orderBy('price_per_plate', 'desc');
        } else {
            $query->latest();
        }
        
        $venues = $query->paginate($request->get('per_page', 12));
        
        return response()->json([
            'success' => true,
            'data' => $venues->through(fn($v) => $this->formatVenue($v)),
            'meta' => [
                'current_page' => $venues->currentPage(),
                'total' => $venues->total(),
                'per_page' => $venues->perPage(),
            ]
        ]);
    }
    
    /**
     * PUBLIC: Get popular locations with venue counts (for home page)
     * GET /api/popular-locations
     */
    public function popularLocations()
    {
        // Get cities with active venue counts
        $cityStats = Venue::where('status', 'active')
            ->select('city', DB::raw('count(*) as venue_count'))
            ->groupBy('city')
            ->orderBy('venue_count', 'desc')
            ->limit(6)
            ->get();
    
        $result = [];
        foreach ($cityStats as $stat) {
            // Find the best venue in this city:
            // 1. Most confirmed bookings
            // 2. If tie, highest capacity
            $bestVenue = Venue::where('status', 'active')
                ->where('city', $stat->city)
                ->withCount(['bookings as total_bookings' => function($query) {
                    $query->where('status', 'confirmed'); // adjust status if needed
                }])
                ->orderBy('total_bookings', 'desc')
                ->orderBy('capacity', 'desc')
                ->first();
    
            // Use the primary_image of the best venue, or fallback to a default
            $representativeImage = $bestVenue && $bestVenue->primary_image
                ? $bestVenue->primary_image
                : 'images/cities/default.jpg'; // you can store a default image in storage
    
            $result[] = [
                'city'         => $stat->city,
                'venue_count'  => $stat->venue_count,
                'image'        => $representativeImage,
                'best_venue'   => $bestVenue ? $bestVenue->name : null,
                'best_bookings'=> $bestVenue ? ($bestVenue->total_bookings ?? 0) : 0,
            ];
        }
    
        return response()->json([
            'best_location' => $result[0] ?? null,
            'locations'     => $result,
        ]);
    }
    
    /**
     * PUBLIC: Get hero slides (featured venues for homepage)
     * GET /api/hero-slides
     */
    public function heroSlides()
    {
        // Get featured venues (you can add 'is_featured' column to venues table)
        // For now, get latest 3 active venues with images
        $venues = Venue::where('status', 'active')
            ->whereNotNull('primary_image')
            ->latest()
            ->limit(3)
            ->get();
        
        // Fallback slides if no venues exist
        if ($venues->isEmpty()) {
            return response()->json([
                'slides' => [
                    [
                        'id' => 1,
                        'image' => 'https://images.unsplash.com/photo-1519167758481-83f550bb49b3?q=80&w=2069&auto=format&fit=crop',
                        'title' => 'Find the Perfect Wedding Hall',
                        'subtitle' => 'Discover the most elegant party palaces in Nepal for your special day.',
                    ],
                    [
                        'id' => 2,
                        'image' => 'https://images.unsplash.com/photo-1505236858274-0959ac156d0f?q=80&w=2070&auto=format&fit=crop',
                        'title' => 'Celebrate in Style',
                        'subtitle' => 'Book spacious venues with premium amenities and catering.',
                    ],
                ]
            ]);
        }
        
        $slides = $venues->map(function($venue, $index) {
            return [
                'id' => $venue->id,
                'image' => $venue->primary_image ?? $venue->images[0] ?? null,
                'title' => $venue->name,
                'subtitle' => "Located in {$venue->city} • Capacity: {$venue->capacity} guests • Starting from NPR {$venue->price_per_plate}/plate",
                'venue_id' => $venue->id,
            ];
        });
        
        return response()->json(['slides' => $slides]);
    }
    
    /**
     * PUBLIC: Get venue statistics summary for homepage
     * GET /api/stats-summary
     */
    public function statsSummary()
    {
        return response()->json([
            'total_venues' => Venue::where('status', 'active')->count(),
            'total_cities' => Venue::where('status', 'active')->distinct('city')->count('city'),
            'total_capacity' => Venue::where('status', 'active')->sum('capacity'),
            'avg_price' => round(Venue::where('status', 'active')->avg('price_per_plate'), 0),
        ]);
    }
    /**
 * ADMIN: Get all venues with optional status filter
 * GET /api/admin/venues?status=pending|active|rejected
 */
public function adminVenues(Request $request)
{
    $query = Venue::with('user')->latest();

    if ($request->has('status') && in_array($request->status, ['pending', 'active', 'rejected'])) {
        $query->where('status', $request->status);
    }

    $venues = $query->get();

    // Also return counts for each status (for summary cards)
    $counts = [
        'total' => Venue::count(),
        'pending' => Venue::where('status', 'pending')->count(),
        'active' => Venue::where('status', 'active')->count(),
        'rejected' => Venue::where('status', 'rejected')->count(),
    ];

    return response()->json([
        'success' => true,
        'data' => $venues->map(fn($venue) => $this->formatAdminVenue($venue)),
        'counts' => $counts,
    ]);
}
}