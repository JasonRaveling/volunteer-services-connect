<?php

namespace Database\Seeders;

use App\Models\EmailTemplate;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('ivs.first_admin.email', 'admin@example.com');

        if (User::where('email', $email)->exists()) {
            $this->command?->warn("Admin user {$email} already exists — skipping.");

            return;
        }

        // Random password by default (decision: shown once on first seed);
        // ADMIN_PASSWORD in .env can override for automated provisioning. Read through
        // config (ivs.first_admin) so it also works with cached config (T-090).
        $password = config('ivs.first_admin.password') ?: Str::password(16);

        $admin = User::create([
            'name' => config('ivs.first_admin.name', 'Administrator'),
            'email' => $email,
            'password' => Hash::make($password),
            'is_admin' => true,
            'email_verified_at' => now(),
        ]);

        $this->seedDefaultTemplates($admin);

        $this->command?->newLine();
        $this->command?->info('First admin account created:');
        $this->command?->line("  Email:    {$email}");
        $this->command?->line("  Password: {$password}");
        $this->command?->warn('  Save this password now — it will not be shown again.');
        $this->command?->newLine();
    }

    /**
     * Seed the BOE + overseer email templates for a user from config defaults.
     */
    protected function seedDefaultTemplates(User $user): void
    {
        foreach (config('ivs.default_templates') as $type => $template) {
            EmailTemplate::create([
                'user_id' => $user->id,
                'type' => $type,
                'subject' => $template['subject'],
                'body_html' => $template['body_html'],
            ]);
        }
    }
}
