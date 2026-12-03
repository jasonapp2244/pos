<?php

namespace App\Support;

use App\Calculators\Definitions;
use App\Models\AuditLog;
use App\Models\Calculator;
use App\Models\MonthlyRecord;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Client-testing accounts. Demo accounts (and every user a demo admin creates)
 * carry is_demo = true, so one call removes all of them before going live.
 */
class DemoAccounts
{
    /**
     * Create the demo admin and demo user, or give existing ones new passwords.
     *
     * @return list<array{role:string,name:string,email:string,password:string,link:?string}>
     */
    public static function create(?string $domain = null): array
    {
        $domain = $domain ?: self::defaultDomain();
        $accounts = [
            ['role' => User::ROLE_ADMIN, 'name' => 'Demo Admin', 'email' => "demo.admin@{$domain}"],
            ['role' => User::ROLE_USER, 'name' => 'Demo User', 'email' => "demo.user@{$domain}"],
        ];

        $out = [];
        foreach ($accounts as $a) {
            $user = User::where('email', $a['email'])->first();
            if ($user && ! $user->is_demo) {
                throw new \RuntimeException("{$a['email']} already exists as a real account. Use a different --domain.");
            }
            $password = Str::password(14, symbols: false);
            $user ??= new User;
            $user->fill(['name' => $a['name'], 'email' => $a['email'], 'password' => $password]);
            if ($a['role'] === User::ROLE_USER) {
                $user->designation_key = $user->designation_key ?: 'closer';
            }
            $user->role = $a['role'];
            $user->is_active = true;
            $user->is_demo = true;
            $user->save();
            if ($a['role'] === User::ROLE_USER) {
                $user->calculators()->sync(Calculator::pluck('id'));
            }
            self::endSessions($user);
            AuditLog::record('demo.created', $user->email, ['role' => $user->role]);

            $out[] = $a + ['password' => $password, 'link' => $a['role'] === User::ROLE_USER ? $user->accessUrl() : null];
        }

        return $out;
    }

    /**
     * Delete every demo account. With $resetData the calculators and branding go
     * back to the original values too (the previous state stays in the history).
     *
     * @return array{users:int,calculators:int}
     */
    public static function remove(bool $resetData = false, ?User $by = null): array
    {
        if (User::activeAdmins()->where('is_demo', false)->doesntExist()) {
            throw new \RuntimeException('Create a real admin account first (php artisan pos:admin you@company.com), otherwise nobody could sign in afterwards.');
        }

        $removed = 0;
        $resetCount = 0;
        DB::transaction(function () use ($resetData, $by, &$removed, &$resetCount) {
            foreach (User::where('is_demo', true)->get() as $user) {
                self::endSessions($user);
                $user->delete();
                $removed++;
            }
            // Months saved by demo accounts are test data too.
            MonthlyRecord::where('is_demo', true)->delete();

            if ($resetData) {
                foreach (Calculator::all() as $calc) {
                    $calc->title = Definitions::titles()[$calc->key];
                    $calc->is_active = true;
                    $calc->config = Definitions::defaults($calc->key);
                    $calc->updated_by = $by?->id;
                    $calc->save();
                    $calc->snapshot($by, 'Reset to original values after demo testing');
                    $resetCount++;
                }
                Setting::putBranding(Setting::BRANDING_DEFAULTS);
            }
        });

        AuditLog::record('demo.removed', null, ['users' => $removed, 'reset_data' => $resetData], $by);

        return ['users' => $removed, 'calculators' => $resetCount];
    }

    public static function count(): int
    {
        return User::where('is_demo', true)->count();
    }

    private static function defaultDomain(): string
    {
        $host = (string) parse_url((string) config('app.url'), PHP_URL_HOST);

        return str_contains($host, '.') && ! filter_var($host, FILTER_VALIDATE_IP) ? $host : 'example.com';
    }

    private static function endSessions(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
        if ($user->exists) {
            $user->forceFill(['remember_token' => null])->saveQuietly();
        }
    }
}
