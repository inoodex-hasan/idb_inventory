<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TeamMemberPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_add_member_flashes_persistent_generated_credentials(): void
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $team = $owner->currentTeam;

        \Spatie\Permission\Models\Role::firstOrCreate([
            'name' => 'editor',
            'guard_name' => 'web',
            'team_id' => $team->id,
        ]);

        $response = $this->actingAs($owner)->post(route('settings.team.members.add'), [
            'name' => 'POS Staff',
            'email' => 'pos-staff@example.com',
            'role' => 'editor',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('generated_credentials', function ($creds) {
            return is_array($creds)
                && $creds['email'] === 'pos-staff@example.com'
                && strlen($creds['password']) >= 10;
        });

        $success = session('success');
        $creds = session('generated_credentials');
        $this->assertStringNotContainsString($creds['password'], (string) $success);
    }

    public function test_owner_can_change_team_member_password(): void
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $team = $owner->currentTeam;
        $staff = User::factory()->create();
        $team->users()->attach($staff->id, ['role' => 'editor']);

        $response = $this->actingAs($owner)->put(route('settings.team.members.password', $staff->id), [
            'password' => 'NewPass123',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('generated_credentials', function ($creds) {
            return is_array($creds) && $creds['password'] === 'NewPass123';
        });

        $this->assertTrue(Hash::check('NewPass123', $staff->fresh()->password));
    }
}
