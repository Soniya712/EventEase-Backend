<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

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
            'role' => 'required|in:customer,owner', // User selects role
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'password' => Hash::make($request->password),
        ]);

        // Assign Spatie Role
        $user->assignRole($request->role);

        // Create Token
        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'User registered successfully',
            'user' => $user,
            'role' => $user->getRoleNames()->first(),
            'token' => $token,
        ], 201);
    }

   // LOGIN (Email OR Phone)
   public function login(Request $request)
   {
       $request->validate([
           'login' => 'required', // Can be email or phone
           'password' => 'required',
       ]);

       // Check if input is Email or Phone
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
           'role' => $user->getRoleNames()->first(), // Returns 'admin', 'owner', or 'customer'
           'token' => $token,
       ]);
   }
    // LOGOUT
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Logged out successfully']);
    }
    
    // GET USER PROFILE
    public function user(Request $request)
    {
        return response()->json([
             'user' => $request->user(),
             'roles' => $request->user()->getRoleNames() 
        ]);
    }
}