<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Support\Facades\Auth;

trait AuthorizesEcommerce
{
    protected function authorizeEcommerce(?string $permission = null): void
    {
        $user = Auth::user();
        $allowed = $user->ownsTeam($user->currentTeam)
            || $user->hasRole(['owner', 'admin'])
            || ($permission !== null && $user->can($permission));

        abort_unless($allowed, 403);
    }
}
