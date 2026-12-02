<?php

namespace App\Console\Commands;

use App\Support\DemoAccounts;
use Illuminate\Console\Command;

class DemoRemove extends Command
{
    protected $signature = 'pso:demo-remove
        {--reset-data : Also put both calculators and the branding back to the original values}
        {--force : Do not ask for confirmation}';

    protected $description = 'Delete every demo account (and the users the demo admin created) before going live';

    public function handle(): int
    {
        $count = DemoAccounts::count();
        if ($count === 0 && ! $this->option('reset-data')) {
            $this->info('No demo accounts to remove.');

            return self::SUCCESS;
        }

        $question = "Delete {$count} demo account(s)".($this->option('reset-data') ? ' and reset calculators + branding to the original values' : '').'?';
        if (! $this->option('force') && ! $this->confirm($question)) {
            $this->line('Nothing changed.');

            return self::SUCCESS;
        }

        try {
            $result = DemoAccounts::remove((bool) $this->option('reset-data'));
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Removed {$result['users']} demo account(s).".($result['calculators'] ? " Reset {$result['calculators']} calculator(s) and the branding." : ''));

        return self::SUCCESS;
    }
}
