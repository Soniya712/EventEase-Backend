<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Storage;
use Laravel\Socialite\Facades\Socialite;
use Illuminate\Support\Facades\Log;

class AuthController extends Controller
{
    // REGISTER
    public function register(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
            'phone' => 'nullable|string|max:15',
            'role' => 'required|in:customer,owner',
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'password' => Hash::make($request->password),
        ]);

        $user->assignRole($request->role);
        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'User registered successfully',
            'user' => $user,
            'role' => $user->getRoleNames()->first(),
            'token' => $token,
        ], 201);
    }

    // LOGIN (Email or Phone)
    public function login(Request $request)
    {
        $request->validate([
            'login' => 'required',
            'password' => 'required',
        ]);

        $login_type = filter_var($request->login, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';

        if (!Auth::attempt([$login_type => $request->login, 'password' => $request->password])) {
            throw ValidationException::withMessages([
                'login' => ['Invalid credentials provided.'],
            ]);
        }

        $user = User::where($login_type, $request->login)->first();
        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'Login success',
            'user' => $user,
            'role' => $user->getRoleNames()->first(),
            'token' => $token,
        ]);
    }

    // LOGOUT
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Logged out successfully']);
    }

    // GET AUTHENTICATED USER (minimal)
    public function user(Request $request)
    {
        return response()->json([
            'user' => $request->user(),
            'roles' => $request->user()->getRoleNames()
        ]);
    }

    // GET FULL PROFILE (for profile page)
    public function profile(Request $request)
    {
        $user = $request->user();
        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->getRoleNames()->first(),
            'avatar' => $user->avatar,
            'created_at' => $user->created_at,
        ]);
    }

    // UPDATE PROFILE (name, email, phone, avatar)
    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $rules = [
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'phone' => 'nullable|string|max:20',
            'avatar' => 'nullable|image|max:2048',
        ];

        $validated = $request->validate($rules);

        $user->name = $validated['name'];
        $user->email = $validated['email'];
        $user->phone = $validated['phone'] ?? $user->phone;

        if ($request->hasFile('avatar')) {
            if ($user->avatar && Storage::disk('public')->exists($user->avatar)) {
                Storage::disk('public')->delete($user->avatar);
            }
            $path = $request->file('avatar')->store('avatars', 'public');
            $user->avatar = $path;
        }

        $user->save();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar' => $user->avatar,
                'role' => $user->getRoleNames()->first(),
                'created_at' => $user->created_at,
            ],
            'message' => 'Profile updated successfully'
        ]);
    }

    // GOOGLE LOGIN
    public function googleLogin(Request $request)
    {
        // Validate either code or access_token is present
        $request->validate([
            'access_token' => 'sometimes|required_without:code|string',
            'code'         => 'sometimes|required_without:access_token|string',
        ]);

        try {
            if ($request->has('access_token')) {
                $googleUser = Socialite::driver('google')->userFromToken($request->access_token);
            } else {
                $googleUser = Socialite::driver('google')->stateless()->user();
            }
        } catch (\Exception $e) {
            Log::error('Google login error', ['message' => $e->getMessage()]);
            return response()->json([
                'error' => 'Google authentication failed',
                'details' => $e->getMessage()
            ], 401);
        }

        // First, try to find user by email (existing local account)
        $user = User::where('email', $googleUser->getEmail())->first();

        if ($user) {
            // User exists by email – link Google account if not already linked
            if (!$user->provider_id) {
                $user->provider_id = $googleUser->getId();
                $user->provider_name = 'google';
                $user->avatar = $googleUser->getAvatar() ?? $user->avatar;
                $user->save();
            }
        } else {
            // No user with this email – create new one
            $user = User::create([
                'name'          => $googleUser->getName(),
                'email'         => $googleUser->getEmail(),
                'avatar'        => $googleUser->getAvatar(),
                'provider_id'   => $googleUser->getId(),
                'provider_name' => 'google',
                'password'      => null,
            ]);

            // Assign default role
            $user->assignRole('customer');
        }

        // Ensure user has at least one role (safety fallback)
        if (!$user->hasAnyRole(['admin', 'owner', 'customer'])) {
            $user->assignRole('customer');
        }

        // Generate Sanctum token
        $token = $user->createToken('google-auth')->plainTextToken;
        $role = $user->getRoleNames()->first();

        $redirectTo = match ($role) {
            'admin' => '/admin/dashboard',
            'owner' => '/owner/dashboard',
            default => '/dashboard',
        };

        return response()->json([
            'token'       => $token,
            'user'        => $user,
            'role'        => $role,
            'redirect_to' => $redirectTo,
            'message'     => 'Google login successful',
        ]);
    }
}