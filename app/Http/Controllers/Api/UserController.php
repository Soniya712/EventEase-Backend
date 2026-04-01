<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    /**
     * DISPLAY ALL USERS (Read - List)
     * Useful for Admin Dashboard User Table
     */
    public function index()
    {
        // Load users with their Spatie roles
        $users = User::with('roles')->latest()->get();
        
        return response()->json($users);
    }

    /**
     * CREATE A NEW USER (Create)
     * Used by Admin to manually add an Owner or Staff
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8',
            'phone' => 'nullable|string',
            'role' => 'required|exists:roles,name' // Ensures the role exists in Spatie
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'password' => Hash::make($request->password),
        ]);

        // Assign Role via Spatie
        $user->assignRole($request->role);

        return response()->json([
            'message' => 'User created successfully',
            'user' => $user->load('roles')
        ], 201);
    }

    /**
     * SHOW SPECIFIC USER (Read - Single)
     */
    public function show($id)
    {
        $user = User::with('roles')->findOrFail($id);
        return response()->json($user);
    }

    /**
     * UPDATE USER DETAILS (Update)
     */
    public function update(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => 'string|max:255',
            'email' => 'email|unique:users,email,' . $user->id,
            'phone' => 'nullable|string',
            'role' => 'nullable|exists:roles,name'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Update basic info
        $user->update($request->only('name', 'email', 'phone'));

        // If a password is provided, hash and update it
        if ($request->filled('password')) {
            $user->update(['password' => Hash::make($request->password)]);
        }

        // Sync Roles (Spatie syncRoles removes old roles and adds the new one)
        if ($request->role) {
            $user->syncRoles($request->role);
        }

        return response()->json([
            'message' => 'User updated successfully',
            'user' => $user->load('roles')
        ]);
    }

    /**
     * DELETE USER (Delete)
     */
    public function destroy($id)
    {
        $user = User::findOrFail($id);
        
        // Safety: Prevent Admin from deleting themselves
        if (auth()->id() == $user->id) {
            return response()->json(['message' => 'You cannot delete your own admin account'], 403);
        }

        $user->delete();

        return response()->json(['message' => 'User deleted successfully']);
    }
}