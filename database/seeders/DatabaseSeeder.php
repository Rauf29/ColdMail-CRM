<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $adminEmail = env('ADMIN_EMAIL', 'contact@techpeakssolutions.com');
        $adminPassword = env('ADMIN_PASSWORD', 'TechPeaksSolutins#@$');

        $admin = User::firstOrCreate(
            ['email' => $adminEmail],
            [
                'name' => env('ADMIN_NAME', 'Agency Owner'),
                'password' => Hash::make($adminPassword),
                'timezone' => env('ADMIN_TIMEZONE', 'Asia/Dhaka'),
                'role' => 'admin',
            ]
        );

        if ($this->command) {
            $this->command->info("Admin user ready: {$adminEmail}");
        }

        SystemSetting::firstOrCreate(
            ['key' => 'kill_switch_active'],
            ['value' => '0', 'type' => 'boolean', 'description' => 'Emergency Global Kill Switch']
        );

        SystemSetting::firstOrCreate(
            ['key' => 'bounce_threshold_percent'],
            ['value' => '4.0', 'type' => 'string', 'description' => 'Auto-pause bounce threshold %']
        );
    }
}
