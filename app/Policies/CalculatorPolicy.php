<?php

namespace App\Policies;

use App\Models\Calculator;
use App\Models\User;

class CalculatorPolicy
{
    /** Admins see every calculator; users only active ones assigned to them. */
    public function view(User $user, Calculator $calculator): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $calculator->is_active
            && $user->calculators()->whereKey($calculator->getKey())->exists();
    }

    public function update(User $user): bool
    {
        return $user->isAdmin();
    }
}
