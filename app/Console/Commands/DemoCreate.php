<?php

namespace App\Console\Commands;

use App\Support\DemoAccounts;
use Illuminate\Console\Command;

class DemoCreate extends Command
{
    protected $signature = 'pos:demo {--domain= : Email domain for the demo logins (default: the APP_URL host)}';

    protected $description = 'Create (or refresh the passwords of) the two client demo accounts: one admin, one view-only user';

    public function handle(): int
    {
        try {
            $accounts = DemoAccounts::create($this->option('domain') ?: null);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Demo accounts ready. Send these to the client (passwords are shown only now):');
        $this->newLine();
        foreach ($accounts as $a) {
            $this->line($a['role'] === 'admin' ? '<comment>DEMO ADMIN</comment> (can edit everything)' : '<comment>DEMO USER</comment> (view only)');
            $this->line('  Sign in:  '.route('login'));
            if ($a['role'] === 'admin') {
                $this->line('  Admin panel (opens after sign-in): '.url(config('portal.admin_path')));
            }
            if ($a['link']) {
                $this->line('  Private link: '.$a['link']);
            }
            $this->line('  Email:    '.$a['email']);
            $this->line('  Password: '.$a['password']);
            $this->newLine();
        }
        $this->line('Anything the demo admin creates is also marked as demo. Remove it all later with: php artisan pos:demo-remove');

        return self::SUCCESS;
    }
}
