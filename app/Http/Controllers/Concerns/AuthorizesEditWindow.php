<?php

namespace App\Http\Controllers\Concerns;

use App\Models\SiteSetting;
use App\Models\Team;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

trait AuthorizesEditWindow
{
    /**
     * Supported modules: 'sales', 'purchases', 'expenses'.
     * Supported modes: 'unlimited', 'same_day', 'days', 'until_date'.
     */
    protected function resolveEditWindowRule(string $module, ?User $user = null): array
    {
        $user = $user ?? Auth::user();
        $team = $user?->currentTeam;

        if ($user && $team && $user->ownsTeam($team)) {
            return [
                'mode' => 'unlimited',
                'days' => null,
                'until' => null,
                'is_owner' => true,
                'is_override' => false,
                'label' => 'Owner (Unlimited)',
            ];
        }

        // Check per-user override stored on team_user.edit_windows JSON
        $override = null;
        if ($user && $team) {
            $raw = \Illuminate\Support\Facades\DB::table('team_user')
                ->where('team_id', $team->id)
                ->where('user_id', $user->id)
                ->value('edit_windows');
            if (!empty($raw)) {
                $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
                if (is_array($decoded) && isset($decoded[$module]) && is_array($decoded[$module])) {
                    $override = $decoded[$module];
                }
            }
        }

        if ($override && !empty($override['mode'])) {
            $mode = $this->normalizeEditWindowMode($override['mode']);
            $days = $mode === 'days' ? max(0, (int) ($override['days'] ?? 0)) : null;
            $until = $mode === 'until_date' && !empty($override['until']) ? (string) $override['until'] : null;

            return [
                'mode' => $mode,
                'days' => $days,
                'until' => $until,
                'is_owner' => false,
                'is_override' => true,
                'label' => $this->formatEditWindowLabel($mode, $days, $until),
            ];
        }

        // Fallback to global company setting (default: same_day)
        $mode = $this->normalizeEditWindowMode((string) SiteSetting::get("edit_window_{$module}_mode", 'same_day'));
        $days = $mode === 'days' ? max(0, (int) SiteSetting::get("edit_window_{$module}_days", '3')) : null;
        $untilRaw = SiteSetting::get("edit_window_{$module}_until");
        $until = $mode === 'until_date' && !empty($untilRaw) ? (string) $untilRaw : null;

        return [
            'mode' => $mode,
            'days' => $days,
            'until' => $until,
            'is_owner' => false,
            'is_override' => false,
            'label' => $this->formatEditWindowLabel($mode, $days, $until),
        ];
    }

    protected function canEditRecord(Model $record, string $module, ?User $user = null): bool
    {
        $rule = $this->resolveEditWindowRule($module, $user);

        if ($rule['mode'] === 'unlimited') {
            return true;
        }

        $createdAt = $record->created_at ? Carbon::parse($record->created_at) : Carbon::now();
        $today = Carbon::today();
        $createdDay = $createdAt->copy()->startOfDay();

        return match ($rule['mode']) {
            'same_day' => $createdDay->equalTo($today),
            'days' => $createdDay->diffInDays($today, false) <= (int) $rule['days'],
            'until_date' => !empty($rule['until']) && $today->lte(Carbon::parse($rule['until'])->endOfDay()),
            default => $createdDay->equalTo($today),
        };
    }

    protected function editWindowErrorMessage(string $module, ?User $user = null): string
    {
        $rule = $this->resolveEditWindowRule($module, $user);
        $name = match ($module) {
            'sales' => 'sale',
            'purchases' => 'purchase order',
            'expenses' => 'expense',
            default => 'record',
        };

        return "Edit window expired for this {$name} ({$rule['label']}). Contact the owner to modify older records.";
    }

    protected function normalizeEditWindowMode(string $mode): string
    {
        return in_array($mode, ['unlimited', 'same_day', 'days', 'until_date'], true)
            ? $mode
            : 'same_day';
    }

    protected function formatEditWindowLabel(string $mode, ?int $days, ?string $until): string
    {
        return match ($mode) {
            'unlimited' => 'Unlimited',
            'same_day' => 'Same day only',
            'days' => "Within {$days} " . ($days === 1 ? 'day' : 'days'),
            'until_date' => $until ? "Until {$until}" : 'Same day only',
            default => 'Same day only',
        };
    }

    protected function defaultEditWindowSettings(): array
    {
        $modules = ['sales', 'purchases', 'expenses'];
        $result = [];

        foreach ($modules as $m) {
            $result[$m] = [
                'mode' => $this->normalizeEditWindowMode((string) SiteSetting::get("edit_window_{$m}_mode", 'same_day')),
                'days' => (int) SiteSetting::get("edit_window_{$m}_days", '3'),
                'until' => SiteSetting::get("edit_window_{$m}_until") ?: '',
            ];
        }

        return $result;
    }
}
