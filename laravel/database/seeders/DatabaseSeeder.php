<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Creates the first super admin login.   php artisan migrate --seed
 * Safe to run again: an existing super admin is never changed.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (User::where('role', 'super_admin')->exists()) {
            $this->command->info('Super admin already exists — not changed.');
            return;
        }

        $password = 'Admin@' . random_int(100000, 999999);
        User::create(['role' => 'super_admin', 'name' => 'Super Admin', 'email' => 'admin@giftkoo.com', 'password_hash' => Hash::make($password)]);

        $this->command->warn('Super admin login created:');
        $this->command->warn('  Email:    admin@giftkoo.com');
        $this->command->warn("  Password: $password");
        $this->command->warn('  (note it down now — it is not shown again)');
    }
}
