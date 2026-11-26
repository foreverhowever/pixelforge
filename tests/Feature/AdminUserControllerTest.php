<?php

namespace Tests\Feature;

use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AdminUserControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('admin.users.index'))->assertRedirectToRoute('login');
    }

    public function test_regular_users_cannot_access_user_management_routes(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->get(route('admin.users.index'))->assertForbidden();
        $this->get(route('admin.users.create'))->assertForbidden();
        $this->post(route('admin.users.store'))->assertForbidden();
        $this->get(route('admin.users.edit', $user))->assertForbidden();
        $this->put(route('admin.users.update', $user))->assertForbidden();
        $this->delete(route('admin.users.destroy', $user))->assertForbidden();
    }

    public function test_admins_can_list_users(): void
    {
        $admin = User::factory()->create(['name' => 'Admin', 'is_admin' => true]);
        $user = User::factory()->create(['name' => 'Member']);

        $this->withoutVite()->actingAs($admin)->get(route('admin.users.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Admin/Users/Index')
                ->has('users.data', 2)
                ->where('users.data.1.email', $user->email)
                ->missing('users.data.1.password'));
    }

    public function test_admins_can_create_users_with_hashed_passwords(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'New Member',
            'email' => 'member@example.com',
            'password' => 'example-password',
            'password_confirmation' => 'example-password',
            'is_admin' => false,
        ])->assertRedirectToRoute('admin.users.index');

        $user = User::whereEmail('member@example.com')->sole();
        $this->assertFalse($user->is_admin);
        $this->assertTrue(Hash::check('example-password', $user->password));
    }

    public function test_admins_can_edit_users_without_resetting_the_password(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create();

        $this->actingAs($admin)->put(route('admin.users.update', $user), [
            'name' => 'Updated Member',
            'email' => 'updated@example.com',
            'is_admin' => true,
        ])->assertRedirectToRoute('admin.users.index');

        $updatedUser = $user->fresh();
        $this->assertSame('Updated Member', $updatedUser->name);
        $this->assertSame('updated@example.com', $updatedUser->email);
        $this->assertNull($updatedUser->email_verified_at);
        $this->assertTrue($updatedUser->is_admin);
        $this->assertSame($user->password, $updatedUser->password);
    }

    public function test_admins_can_delete_users_without_history(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create();

        $this->actingAs($admin)->delete(route('admin.users.destroy', $user))
            ->assertRedirectToRoute('admin.users.index');

        $this->assertModelMissing($user);
    }

    public function test_users_with_billing_history_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create();
        LedgerEntry::factory()->for($user)->create();

        $this->actingAs($admin)->delete(route('admin.users.destroy', $user))
            ->assertSessionHasErrors('user');

        $this->assertModelExists($user);
    }

    public function test_admins_cannot_remove_their_own_admin_access(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->put(route('admin.users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'is_admin' => false,
        ])->assertSessionHasErrors('is_admin');

        $this->assertTrue($admin->fresh()->is_admin);
    }
}
