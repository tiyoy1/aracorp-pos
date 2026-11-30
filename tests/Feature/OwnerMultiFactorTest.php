<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OwnerMultiFactorTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'JBSWY3DPEHPK3PXP';

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['owner', 'manager', 'cashier'] as $role) {
            Role::create(['name' => $role]);
        }
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_owner_without_mfa_is_sent_to_setup(): void
    {
        $this->actingAs($this->userWithRole('owner'))
            ->get('/admin/products')
            ->assertRedirect(Filament::getPanel('admin')->getSetUpRequiredMultiFactorAuthenticationUrl());
    }

    public function test_owner_with_mfa_gets_in(): void
    {
        $owner = $this->userWithRole('owner');
        $owner->saveAppAuthenticationSecret(self::SECRET);

        $this->actingAs($owner)->get('/admin/products')->assertOk();
    }

    public function test_cashier_without_mfa_is_not_forced(): void
    {
        $this->actingAs($this->userWithRole('cashier'))->get('/admin/cashier')->assertOk();
    }

    public function test_secret_is_encrypted_at_rest(): void
    {
        $owner = $this->userWithRole('owner');
        $owner->saveAppAuthenticationSecret(self::SECRET);

        $raw = DB::table('users')->where('id', $owner->id)->value('app_authentication_secret');

        $this->assertNotSame(self::SECRET, $raw);
        $this->assertSame(self::SECRET, $owner->fresh()->getAppAuthenticationSecret());
    }
}
