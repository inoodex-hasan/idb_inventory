<?php

namespace App\Http\Controllers\Concerns;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\Auth;

trait AuthorizesApprovals
{
    protected function purchaseApprovalRequired(): bool
    {
        return SiteSetting::get('require_purchase_approval', '1') === '1';
    }

    protected function expenseApprovalRequired(): bool
    {
        return SiteSetting::get('require_expense_approval', '1') === '1';
    }

    protected function canApprovePurchases(): bool
    {
        $user = Auth::user();
        if (!$user) {
            return false;
        }
        $team = $user->currentTeam;

        return ($team && $user->ownsTeam($team)) || $user->can('approve-purchases');
    }

    protected function canApproveExpenses(): bool
    {
        $user = Auth::user();
        if (!$user) {
            return false;
        }
        $team = $user->currentTeam;

        return ($team && $user->ownsTeam($team)) || $user->can('approve-expenses');
    }
}
