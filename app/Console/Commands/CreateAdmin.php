<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateAdmin extends Command
{
    protected $signature = 'pso:admin {email : Email of the live admin} {--name=Admin : Display name}';

    protected $description = 'Create a real (live) admin account, or give an existing one a new password';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $name = trim((string) $this->option('name')) ?: 'Admin';
        if (Validator::make(['email' => $email], ['email' => 'required|email|max:190'])->fails()) {
            $this->error('That is not a valid email address.');

            return self::FAILURE;
        }

        $user = User::where('email', $email)->first();
        if ($user?->is_demo) {
            $this->error('That address belongs to a demo account. Use a real email.');

            return self::FAILURE;
        }
        $existed = (bool) $user;
        $password = Str::password(16, symbols: false);

        $user ??= new User;
        $user->fill(['name' => $existed ? $user->name : $name, 'email' => $email, 'password' => $password]);
        $user->role = User::ROLE_ADMIN;
        $user->is_active = true;
        $user->is_demo = false;
        $user->save();
        AuditLog::record($existed ? 'user.updated' : 'user.created', $email, ['role' => 'admin', 'via' => 'console']);

        $this->info($existed ? 'Existing account is now an active admin with a new password:' : 'Live admin created:');
        $this->line('  Sign in:  '.route('login'));
        $this->line('  Admin panel (opens after sign-in): '.url(config('portal.admin_path')));
        $this->line('  Email:    '.$email);
        $this->line('  Password: '.$password.'   (shown only now; change it after the first sign-in)');

        return self::SUCCESS;
    }
}
