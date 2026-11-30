<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\User;
use App\Support\Settings;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InstallAndStaffTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        foreach (['owner', 'manager', 'cashier'] as $role) {
            Role::create(['name' => $role]);
        }
    }

    private function userWithRole(string $role, array $attrs = []): User
    {
        return tap(User::factory()->create($attrs))->assignRole($role);
    }

    public function test_install_creates_a_working_owner_and_refuses_a_second_run(): void
    {
        $args = ['--store' => 'Toko Maju', '--name' => 'Sari', '--email' => 'sari@example.com', '--password' => 'secret123'];

        $this->artisan('pos:install', $args)->assertExitCode(0);

        $owner = User::where('email', 'sari@example.com')->sole();
        $this->assertTrue($owner->hasRole('owner'));
        $this->assertTrue($owner->is_active);
        $this->assertNotNull($owner->email_verified_at);
        $this->assertTrue($owner->canAccessPanel(Filament::getPanel('admin')));
        $this->assertSame('Toko Maju', Settings::get('store_name'));

        $this->artisan('pos:install', [...$args, '--email' => 'other@example.com'])->assertExitCode(1);
        $this->assertSame(1, User::count());
    }

    public function test_install_rejects_a_short_password(): void
    {
        $this->artisan('pos:install', ['--store' => 'X', '--name' => 'A', '--email' => 'a@example.com', '--password' => 'short'])
            ->assertExitCode(1);
        $this->assertSame(0, User::count());
    }

    public function test_database_seeder_creates_roles_and_demo_seeder_creates_an_owner(): void
    {
        Role::query()->delete();

        $this->seed(DatabaseSeeder::class);
        $this->assertSame(['cashier', 'manager', 'owner'], Role::orderBy('name')->pluck('name')->all());
        $this->assertSame(0, User::count());

        $this->seed(DemoSeeder::class);
        $this->assertTrue(User::where('email', 'user@gmail.com')->sole()->hasRole('owner'));
    }

    public function test_only_owner_can_open_staff_page(): void
    {
        $this->actingAs($this->userWithRole('manager'))->get('/admin/users')->assertForbidden();
        $owner = $this->userWithRole('owner');
        $owner->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP'); // owners must have MFA to reach any page
        $this->actingAs($owner)->get('/admin/users')->assertOk();
    }

    public function test_inactive_user_cannot_access_panel(): void
    {
        $user = $this->userWithRole('cashier', ['is_active' => false]);

        $this->assertFalse($user->canAccessPanel(Filament::getPanel('admin')));
    }

    public function test_deactivating_a_logged_in_user_takes_effect_on_the_next_request(): void
    {
        $cashier = $this->userWithRole('cashier');
        $this->actingAs($cashier)->get('/admin/cashier')->assertOk();

        // Deactivated by an owner elsewhere; the cashier's session is still live.
        User::whereKey($cashier->id)->update(['is_active' => false]);

        $this->actingAs($cashier->fresh())->get('/admin/cashier')->assertForbidden();
    }

    public function test_owner_cannot_deactivate_self(): void
    {
        $owner = $this->userWithRole('owner');
        $this->userWithRole('owner');
        $this->actingAs($owner);

        $this->expectException(RuntimeException::class);
        $owner->update(['is_active' => false]);
    }

    public function test_last_active_owner_cannot_be_deactivated_deleted_or_demoted(): void
    {
        $owner = $this->userWithRole('owner');
        $this->actingAs($this->userWithRole('manager'));

        foreach ([
            fn () => $owner->update(['is_active' => false]),
            fn () => $owner->delete(),
            fn () => $owner->assertCanChangeRoleTo('manager'),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected RuntimeException');
            } catch (RuntimeException) {
                $this->assertTrue(true);
            }
        }

        $this->assertTrue($owner->fresh()->is_active);
    }

    public function test_with_two_owners_one_can_be_demoted(): void
    {
        $a = $this->userWithRole('owner');
        $b = $this->userWithRole('owner');
        $this->actingAs($a);

        $b->assertCanChangeRoleTo('cashier');
        $b->syncRoles(['cashier']);
        $this->assertTrue($b->fresh()->hasRole('cashier'));

        // Now `a` is the only owner left.
        $this->assertTrue($a->isLastActiveOwner());
    }

    public function test_inactive_owner_does_not_count_as_another_owner(): void
    {
        $a = $this->userWithRole('owner');
        $this->userWithRole('owner', ['is_active' => false]);

        $this->assertTrue($a->isLastActiveOwner());
    }

    public function test_create_cashier_through_the_page_and_edit_keeps_password(): void
    {
        $this->actingAs($this->userWithRole('owner'));

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Budi', 'email' => 'budi@example.com', 'role' => 'cashier', 'password' => 'password123', 'is_active' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $budi = User::where('email', 'budi@example.com')->sole();
        $this->assertTrue($budi->hasRole('cashier'));
        $this->assertTrue($budi->is_active);
        $hash = $budi->password;

        Livewire::test(EditUser::class, ['record' => $budi->getRouteKey()])
            ->assertSchemaStateSet(['role' => 'cashier'])
            ->fillForm(['name' => 'Budi S', 'role' => 'manager', 'password' => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        $budi->refresh();
        $this->assertSame('Budi S', $budi->name);
        $this->assertSame($hash, $budi->password);
        $this->assertTrue($budi->hasRole('manager'));
        $this->assertFalse($budi->hasRole('cashier'));
    }

    public function test_edit_page_notifies_instead_of_demoting_last_owner(): void
    {
        $owner = $this->userWithRole('owner');
        $this->actingAs($owner);

        Livewire::test(EditUser::class, ['record' => $owner->getRouteKey()])
            ->fillForm(['role' => 'cashier'])
            ->call('save')
            ->assertNotified();

        $this->assertTrue($owner->fresh()->hasRole('owner'));
    }
}
