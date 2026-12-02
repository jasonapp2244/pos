<?php

namespace Database\Seeders;

use App\Calculators\Definitions;
use App\Models\Calculator;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Safe to run more than once: existing calculators and users are never overwritten.
     */
    public function run(): void
    {
        foreach (Definitions::titles() as $key => $title) {
            $calc = Calculator::where('key', $key)->first();
            if (! $calc) {
                $calc = new Calculator;
                $calc->key = $key;
                $calc->title = $title;
                $calc->is_active = true;
                $calc->config = Definitions::defaults($key);
                $calc->save();
                $calc->snapshot(null, 'Initial values from the original calculator');
            }
        }

        $email = config('portal.admin_email');
        if ($email && ! User::where('email', $email)->exists()) {
            $password = config('portal.admin_password') ?: Str::password(16, symbols: false);
            $admin = new User(['name' => 'Portal Admin', 'email' => $email, 'password' => $password]);
            $admin->role = User::ROLE_ADMIN;
            $admin->is_active = true;
            $admin->save();
            $this->command?->info("Admin created: {$email}".(config('portal.admin_password') ? ' (password from ADMIN_PASSWORD)' : " / password: {$password}"));
        }

        if (app()->environment('local') && $email && str_contains($email, '@')) {
            [$local, $domain] = explode('@', $email, 2);
            $demoEmail = config('portal.demo_user_email') ?: "{$local}+user@{$domain}";
            if (! User::where('email', $demoEmail)->exists()) {
                $password = config('portal.demo_user_password') ?: Str::password(14, symbols: false);
                $demo = new User(['name' => 'Demo Closer', 'email' => $demoEmail, 'password' => $password, 'designation_key' => 'closer']);
                $demo->save();
                $demo->calculators()->sync(Calculator::pluck('id'));
                $this->command?->info("Demo user created: {$demoEmail} / password: {$password}");
                $this->command?->info('Demo user private link: '.url('/c/'.$demo->access_slug));
            }
        }
    }
}
