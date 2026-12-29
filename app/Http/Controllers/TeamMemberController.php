<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesEditWindow;
use App\Models\Team;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Laravel\Jetstream\Jetstream;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class TeamMemberController extends Controller
{
    use AuthorizesEditWindow;
    /**
     * Display the team members and roles management page.
     */
    public function index(Request $request, ?Team $team = null)
    {
        $user = $request->user();

        // Resolve active team
        $activeTeam = null;
        if ($team && $team->exists) {
            $activeTeam = $team;
        } elseif ($user->currentTeam) {
            $activeTeam = $user->currentTeam;
        } else {
            $activeTeam = Team::first();
        }

        if (!$activeTeam) {
            abort(404, 'No active tenant workspace found.');
        }

        // Authorize viewing the team
        if (!$user->belongsToTeam($activeTeam)) {
            abort(403, 'Unauthorized access to this workspace.');
        }

        $activeTeam->load(['owner', 'users']);

        // Load active team branches / warehouses
        $warehouses = Warehouse::where('team_id', $activeTeam->id)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'type', 'is_default']);

        // Format members list
        $members = collect();

        // 1. Add Owner first
        if ($activeTeam->owner) {
            $ownerWh = $activeTeam->owner->warehouse_id ? $warehouses->firstWhere('id', $activeTeam->owner->warehouse_id) : null;

            $members->push([
                'id' => $activeTeam->owner->id,
                'name' => $activeTeam->owner->name,
                'email' => $activeTeam->owner->email,
                'role' => 'Owner',
                'role_key' => 'owner',
                'is_owner' => true,
                'warehouse_id' => $activeTeam->owner->warehouse_id,
                'warehouse_name' => $ownerWh?->name ?? 'All Branches (Company-wide)',
                'warehouse_type' => $ownerWh?->type ?? null,
                'joined_at' => $activeTeam->created_at ? $activeTeam->created_at->format('M d, Y') : 'Original Owner',
            ]);
        }

        $pivotWindows = \Illuminate\Support\Facades\DB::table('team_user')
            ->where('team_id', $activeTeam->id)
            ->pluck('edit_windows', 'user_id');

        // 2. Add other team members (skip owner so they are never listed twice)
        foreach ($activeTeam->users as $member) {
            if ($activeTeam->owner && $member->id === $activeTeam->owner->id) {
                continue;
            }
            $roleKey = $member->membership->role ?? 'editor';
            $roleTitle = $roleKey === 'admin' ? 'Administrator' : 'Editor / Staff';
            $assignedWhId = $member->membership->warehouse_id;
            $assignedWh = $assignedWhId ? $warehouses->firstWhere('id', $assignedWhId) : null;
            $rawWin = $pivotWindows->get($member->id);
            $decodedWin = $rawWin ? (is_array($rawWin) ? $rawWin : json_decode((string) $rawWin, true)) : null;

            $members->push([
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'role' => $roleTitle,
                'role_key' => $roleKey,
                'is_owner' => false,
                'warehouse_id' => $assignedWhId,
                'warehouse_name' => $assignedWh?->name ?? 'All Branches (Default)',
                'warehouse_type' => $assignedWh?->type ?? null,
                'edit_windows' => is_array($decodedWin) ? $decodedWin : [],
                'joined_at' => $member->membership->created_at ? $member->membership->created_at->format('M d, Y') : 'N/A',
            ]);
        }

        $canManage = $user->ownsTeam($activeTeam);

        // Defined system roles & permission descriptions
        $availableRoles = [
            [
                'key' => 'admin',
                'name' => 'Administrator',
                'badge' => 'Full Access',
                'description' => 'Can manage inventory, sales, purchases, services, accounting, and add other staff members.',
                'permissions' => [
                    'Manage Products & Inventory',
                    'Process Sales & Invoicing',
                    'Manage Purchase Orders & Vendors',
                    'Double-Entry Accounting & Ledger',
                    'HR, Payroll & Expenses',
                    'Invite & Manage Team Staff',
                ],
            ],
            [
                'key' => 'editor',
                'name' => 'Editor / Staff',
                'badge' => 'Operational',
                'description' => 'Day-to-day operations: creating orders, issuing challans, receiving stock, and tickets.',
                'permissions' => [
                    'Create Sales Orders & Challans',
                    'Receive Stock & Warranties',
                    'Handle Workshop Service Tickets',
                    'Record Customer Collections',
                    'Restricted from Company Settings',
                    'Restricted from Chart of Accounts',
                ],
            ],
        ];

        $rolesList = Role::where('team_id', $activeTeam->id)
            ->with('permissions:id,name')
            ->orderBy('id')
            ->get()
            ->map(fn (Role $r) => [
                'id' => $r->id,
                'name' => $r->name,
                'permissions' => $r->permissions->pluck('name')->values()->toArray(),
                'is_system' => in_array($r->name, ['owner', 'admin', 'editor'], true),
            ]);

        $allPermissions = Permission::orderBy('name')->pluck('name')->values()->toArray();

        return Inertia::render('Settings/Team', [
            'team' => [
                'id' => $activeTeam->id,
                'name' => $activeTeam->name,
                'owner_name' => $activeTeam->owner?->name ?? 'System',
                'owner_email' => $activeTeam->owner?->email ?? '',
                'total_members' => $members->count(),
                'created_at' => $activeTeam->created_at ? $activeTeam->created_at->format('M d, Y') : '',
            ],
            'members' => $members,
            'warehouses' => $warehouses,
            'availableRoles' => $availableRoles,
            'rolesList' => $rolesList,
            'allPermissions' => $allPermissions,
            'canManage' => $canManage,
            'currentUserId' => $user->id,
            'defaultEditWindows' => $this->defaultEditWindowSettings(),
        ]);
    }

    /**
     * Add a new member to the current team.
     */
    public function addMember(Request $request)
    {
        $user = $request->user();
        $team = $user->currentTeam ?? Team::firstOrFail();

        if (!$user->ownsTeam($team)) {
            abort(403, 'Only the organization owner can add team members.');
        }

        $validated = $request->validate([
            'email' => 'required|email|max:255',
            'role' => ['required', 'string', Rule::notIn(['owner']), Rule::exists('roles', 'name')->where('team_id', $team->id)],
            'name' => 'nullable|string|max:255',
            'warehouse_id' => ['nullable', Rule::exists('warehouses', 'id')->where('team_id', $team->id)],
        ]);

        $email = strtolower(trim($validated['email']));

        // Check if user is already on the team
        if ($team->owner && strtolower($team->owner->email) === $email) {
            return back()->with('error', 'This user is already the owner of this organization.');
        }

        if ($team->users()->where('email', $email)->exists()) {
            return back()->with('error', 'This user is already a member of this team.');
        }

        // Find or create user
        $memberUser = User::where('email', $email)->first();

        $tempPassword = null;

        if (!$memberUser) {
            $name = $validated['name'] ?: explode('@', $email)[0];
            $tempPassword = Str::random(10);
            $memberUser = User::create([
                'name' => ucwords(str_replace(['.', '_', '-'], ' ', $name)),
                'email' => $email,
                'password' => Hash::make($tempPassword),
                'current_team_id' => $team->id,
                'warehouse_id' => $validated['warehouse_id'] ?? null,
            ]);
        }

        // Attach to team with role & branch assignment
        $team->users()->attach($memberUser->id, [
            'role' => $validated['role'],
            'warehouse_id' => $validated['warehouse_id'] ?? null,
        ]);

        if (function_exists('setPermissionsTeamId')) {
            setPermissionsTeamId($team->id);
        }
        $memberUser->syncRoles([$validated['role']]);

        if ($memberUser->current_team_id === null) {
            $memberUser->forceFill(['current_team_id' => $team->id])->save();
        }

        if ($tempPassword) {
            return back()
                ->with('success', "New user {$memberUser->name} added to {$team->name}.")
                ->with('generated_credentials', [
                    'title' => 'New Staff Login Credentials',
                    'name' => $memberUser->name,
                    'email' => $memberUser->email,
                    'password' => $tempPassword,
                ]);
        }

        return back()->with('success', "Member {$memberUser->name} successfully added to {$team->name}.");
    }

    /**
     * Reset or change a team member's password (organization owner only).
     */
    public function updatePassword(Request $request, User $user)
    {
        $currentUser = $request->user();
        $team = $currentUser->currentTeam ?? Team::firstOrFail();

        if (!$currentUser->ownsTeam($team)) {
            abort(403, 'Only the organization owner can change member passwords.');
        }

        $isOwner = $team->owner && $team->owner->id === $user->id;
        $isMember = $team->users()->where('users.id', $user->id)->exists();

        if (!$isOwner && !$isMember) {
            return back()->with('error', 'This user is not a member of this team.');
        }

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:6', 'max:255'],
        ]);

        $plainPassword = $validated['password'];
        $user->forceFill([
            'password' => Hash::make($plainPassword),
        ])->save();

        return back()
            ->with('success', "Password updated for {$user->name}.")
            ->with('generated_credentials', [
                'title' => 'Updated Staff Login Credentials',
                'name' => $user->name,
                'email' => $user->email,
                'password' => $plainPassword,
            ]);
    }

    /**
     * Update a team member's role and branch assignment.
     */
    public function updateRole(Request $request, User $user)
    {
        $currentUser = $request->user();
        $team = $currentUser->currentTeam ?? Team::firstOrFail();

        if (!$currentUser->ownsTeam($team)) {
            abort(403, 'Only the organization owner or super admin can update roles.');
        }

        $validated = $request->validate([
            'role' => ['required', 'string', Rule::notIn(['owner']), Rule::exists('roles', 'name')->where('team_id', $team->id)],
            'warehouse_id' => ['nullable', Rule::exists('warehouses', 'id')->where('team_id', $team->id)],
        ]);

        // If updating the organization owner's assigned branch
        if ($team->owner && $team->owner->id === $user->id) {
            $user->update(['warehouse_id' => $validated['warehouse_id'] ?? null]);
            return back()->with('success', "Updated branch assignment for {$user->name}.");
        }

        if (!$team->users()->where('users.id', $user->id)->exists()) {
            return back()->with('error', 'This user is not a member of this team.');
        }

        $team->users()->updateExistingPivot($user->id, [
            'role' => $validated['role'],
            'warehouse_id' => $validated['warehouse_id'] ?? null,
        ]);

        $roleTitle = $validated['role'] === 'admin' ? 'Administrator' : 'Editor / Staff';
        return back()->with('success', "Updated role and branch assignment for {$user->name}.");
    }

    /**
     * Update a team member's per-module edit window overrides (organization owner only).
     */
    public function updateEditWindows(Request $request, User $user)
    {
        $currentUser = $request->user();
        $team = $currentUser->currentTeam ?? Team::firstOrFail();

        if (!$currentUser->ownsTeam($team)) {
            abort(403, 'Only the organization owner can configure edit time windows.');
        }

        if ($team->owner && $team->owner->id === $user->id) {
            return back()->with('error', 'The organization owner always has unlimited edit access.');
        }

        if (!$team->users()->where('users.id', $user->id)->exists()) {
            return back()->with('error', 'This user is not a member of this team.');
        }

        $validated = $request->validate([
            'edit_windows' => 'nullable|array',
            'edit_windows.sales' => 'nullable|array',
            'edit_windows.sales.mode' => 'nullable|in:unlimited,same_day,days,until_date',
            'edit_windows.sales.days' => 'nullable|integer|min:0|max:365',
            'edit_windows.sales.until' => 'nullable|date',
            'edit_windows.purchases' => 'nullable|array',
            'edit_windows.purchases.mode' => 'nullable|in:unlimited,same_day,days,until_date',
            'edit_windows.purchases.days' => 'nullable|integer|min:0|max:365',
            'edit_windows.purchases.until' => 'nullable|date',
            'edit_windows.expenses' => 'nullable|array',
            'edit_windows.expenses.mode' => 'nullable|in:unlimited,same_day,days,until_date',
            'edit_windows.expenses.days' => 'nullable|integer|min:0|max:365',
            'edit_windows.expenses.until' => 'nullable|date',
        ]);

        $clean = [];
        foreach (['sales', 'purchases', 'expenses'] as $mod) {
            $cfg = $validated['edit_windows'][$mod] ?? null;
            if (is_array($cfg) && !empty($cfg['mode'])) {
                $mode = $this->normalizeEditWindowMode($cfg['mode']);
                $clean[$mod] = [
                    'mode' => $mode,
                    'days' => $mode === 'days' ? max(0, (int) ($cfg['days'] ?? 3)) : null,
                    'until' => $mode === 'until_date' && !empty($cfg['until']) ? (string) $cfg['until'] : null,
                ];
            }
        }

        \Illuminate\Support\Facades\DB::table('team_user')
            ->where('team_id', $team->id)
            ->where('user_id', $user->id)
            ->update([
                'edit_windows' => empty($clean) ? null : json_encode($clean),
                'updated_at' => now(),
            ]);

        return back()->with('success', "Updated edit time windows for {$user->name}.");
    }

    /**
     * Remove a member from the team.
     */
    public function removeMember(Request $request, User $user)
    {
        $currentUser = $request->user();
        $team = $currentUser->currentTeam ?? Team::firstOrFail();

        $canRemove = $currentUser->ownsTeam($team) || $currentUser->id === $user->id;

        if (!$canRemove) {
            abort(403, 'Unauthorized to remove this member.');
        }

        if ($team->owner && $team->owner->id === $user->id) {
            return back()->with('error', 'The team owner cannot be removed.');
        }

        if (!$team->users()->where('users.id', $user->id)->exists()) {
            return back()->with('error', 'This user is not a member of this team.');
        }

        $team->users()->detach($user->id);

        if ($user->current_team_id === $team->id) {
            $user->forceFill(['current_team_id' => $user->personalTeam()?->id])->save();
        }

        return back()->with('success', "{$user->name} was removed from the team.");
    }

    /**
     * Create a new custom role with permissions for the company.
     */
    public function storeRole(Request $request)
    {
        $user = $request->user();
        $team = $user->currentTeam ?? Team::firstOrFail();

        if (!$user->ownsTeam($team)) {
            abort(403, 'Only the organization owner can manage roles.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('roles', 'name')->where('team_id', $team->id)],
            'permissions' => ['array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ]);

        if (function_exists('setPermissionsTeamId')) {
            setPermissionsTeamId($team->id);
        }

        $role = Role::create([
            'name' => Str::slug($validated['name'], '-'),
            'guard_name' => 'web',
            'team_id' => $team->id,
        ]);

        $role->syncPermissions($validated['permissions'] ?? []);

        return back()->with('success', "Role '{$role->name}' created.");
    }

    /**
     * Update an existing role's name and permissions.
     */
    public function updateCustomRole(Request $request, Role $role)
    {
        $user = $request->user();
        $team = $user->currentTeam ?? Team::firstOrFail();

        if (!$user->ownsTeam($team) || (int) $role->team_id !== (int) $team->id) {
            abort(403, 'Unauthorized.');
        }

        if ($role->name === 'owner') {
            return back()->with('error', 'The owner role cannot be modified.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('roles', 'name')->where('team_id', $team->id)->ignore($role->id)],
            'permissions' => ['array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ]);

        if (!in_array($role->name, ['admin', 'editor'], true)) {
            $role->name = Str::slug($validated['name'], '-');
            $role->save();
        }

        $role->syncPermissions($validated['permissions'] ?? []);

        return back()->with('success', "Role '{$role->name}' updated.");
    }

    /**
     * Delete a custom role.
     */
    public function destroyRole(Request $request, Role $role)
    {
        $user = $request->user();
        $team = $user->currentTeam ?? Team::firstOrFail();

        if (!$user->ownsTeam($team) || (int) $role->team_id !== (int) $team->id) {
            abort(403, 'Unauthorized.');
        }

        if (in_array($role->name, ['owner', 'admin', 'editor'], true)) {
            return back()->with('error', 'System roles (owner, admin, editor) cannot be deleted.');
        }

        $role->delete();

        return back()->with('success', "Role '{$role->name}' deleted.");
    }
}
