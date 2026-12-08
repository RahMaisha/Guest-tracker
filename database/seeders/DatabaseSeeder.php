<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Create default admin — CHANGE PASSWORD AFTER FIRST LOGIN
        User::firstOrCreate(
            ['email' => 'admin@example.com'],
            [
                'name'      => 'Admin',
                'password'  => Hash::make(env('ADMIN_PASSWORD') ?: 'admin1234'),
                'role'      => 'admin',
                'is_active' => true,
            ]
        );

        $this->call(EmployeeSeeder::class);
    }
}
