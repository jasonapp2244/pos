<?php

namespace Tests;

use App\Calculators\Definitions;
use App\Models\Calculator;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function adminPath(string $path = ''): string
    {
        return '/'.config('portal.admin_path').$path;
    }

    protected function seedCalculators(): void
    {
        foreach (Definitions::titles() as $key => $title) {
            $c = new Calculator;
            $c->key = $key;
            $c->title = $title;
            $c->is_active = true;
            $c->config = Definitions::defaults($key);
            $c->save();
        }
    }

    protected function calc(string $key): Calculator
    {
        return Calculator::where('key', $key)->firstOrFail();
    }

    protected function admin(): User
    {
        return User::factory()->admin()->create();
    }

    protected function userWith(string ...$keys): User
    {
        $user = User::factory()->create();
        $user->calculators()->sync(Calculator::whereIn('key', $keys)->pluck('id'));

        return $user;
    }

    /** Form payload exactly as the admin editor would post the current config. */
    protected function editorPayload(Calculator $calc, array $overrides = []): array
    {
        return array_replace_recursive([
            'title' => $calc->title,
            'is_active' => $calc->is_active ? '1' : '0',
            'config' => $calc->config,
        ], $overrides);
    }
}
