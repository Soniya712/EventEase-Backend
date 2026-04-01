<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        // Create Admin
        $admin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin@eventease.com',
            'phone' => '9800000000',
            'password' => Hash::make('eventease'), // Default password
        ]);
        $admin->assignRole('admin');

        // Create a Dummy Owner for testing
        $owner = User::create([
            'name' => 'Ram Bahadur (Owner)',
            'email' => 'owner@test.com',
            'phone' => '9811111111',
            'password' => Hash::make('eventease'),
        ]);
        $owner->assignRole('owner');
    }
}