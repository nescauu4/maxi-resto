<?php

namespace Tests\Feature;

use App\Actions\Identity\ManageAccess;
use App\Models\Establishment;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AuthorizationTest extends FoundationTestCase
{
    public function test_cashier_cannot_access_adm_or_change_permissions_by_direct_url(): void
    {
        $cashier = $this->user();
        $this->signedIn($cashier)->get('/adm')->assertForbidden();
        $this->putJson("/adm/users/$cashier->id/permissions", ['roles' => ['manager'], 'permissions' => [], 'version' => 1, 'current_password' => $this->password, 'reason' => 'Tentar elevar acesso'])->assertForbidden();
        $this->assertFalse($cashier->fresh()->hasPermission('cash.authorize'));
        $this->assertSame(1, $cashier->fresh()->access_version);
        $this->assertDatabaseHas('audit_events', ['action' => 'authorization.denied', 'actor_id' => $cashier->id]);
    }

    public function test_individual_deny_overrides_multiple_roles_and_unknown_permission_denied(): void
    {
        $user = $this->user('cashier');
        $this->grantRole($user, 'manager');
        $this->assertTrue($user->hasPermission('cash.authorize'));
        DB::table('permission_user')->insert(['user_id' => $user->id, 'establishment_id' => $user->establishment_id, 'permission_id' => DB::table('permissions')->where('code', 'cash.authorize')->value('id'), 'effect' => 'deny']);
        $this->assertFalse($user->fresh()->hasPermission('cash.authorize'));
        $this->assertFalse($user->hasPermission('unknown.action'));
    }

    public function test_admin_does_not_implicitly_receive_manager_permissions(): void
    {
        $this->assertFalse($this->user('admin')->hasPermission('cash.authorize'));
        $this->assertTrue($this->user('manager')->hasPermission('cash.authorize'));
    }

    public function test_permission_change_is_atomic_audited_and_revokes_old_session(): void
    {
        $admin = $this->user('admin');
        $user = $this->user();
        $this->signedIn($admin)->putJson("/adm/users/$user->id/permissions", [
            'roles' => ['cashier'], 'permissions' => ['payments.verify' => 'deny'], 'version' => 1, 'current_password' => $this->password, 'reason' => 'Separação de funções',
        ])->assertOk();
        $this->assertFalse($user->fresh()->hasPermission('payments.verify'));
        $this->assertSame(2, $user->fresh()->access_version);
        $this->assertDatabaseHas('audit_events', ['action' => 'identity.permissions_changed', 'target_id' => $user->id]);
        $this->actingAs($user->fresh())->withSession(['access_version' => 1])->get('/')->assertRedirect('/login');
    }

    public function test_suspension_revokes_existing_sessions(): void
    {
        $admin = $this->user('admin');
        $user = $this->user('waiter');
        app(ManageAccess::class)->active($admin, $user, false, 'Fim de contrato');
        $this->signedIn($user)->get('/')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_last_admin_cannot_be_disabled(): void
    {
        $admin = $this->user('admin');
        $this->signedIn($admin)->putJson("/adm/users/$admin->id/active", [
            'active' => false, 'version' => 1, 'current_password' => $this->password, 'reason' => 'Teste de proteção',
        ])->assertUnprocessable();
        $this->assertTrue($admin->fresh()->active);
        $this->assertSame(1, $admin->fresh()->access_version);
        $this->assertDatabaseHas('audit_events', ['action' => 'identity.status_denied']);
    }

    public function test_admin_cannot_change_own_roles(): void
    {
        $admin = $this->user('admin');
        $this->signedIn($admin)->putJson("/adm/users/$admin->id/permissions", [
            'roles' => ['admin', 'manager'], 'permissions' => [], 'version' => 1, 'current_password' => $this->password, 'reason' => 'Autoelevação proibida',
        ])->assertUnprocessable();
        $this->assertFalse($admin->fresh()->hasPermission('cash.authorize'));
        $this->assertDatabaseHas('audit_events', ['action' => 'identity.self_change_denied']);
    }

    public function test_admin_cannot_modify_user_of_another_establishment(): void
    {
        $admin = $this->user('admin');
        $other = Establishment::create(['code' => 'OTHER', 'name' => 'Outro estabelecimento']);
        $target = $this->user('cashier', $other);
        $this->signedIn($admin)->putJson("/adm/users/$target->id/active", [
            'active' => false, 'version' => 1, 'current_password' => $this->password, 'reason' => 'Outro âmbito',
        ])->assertForbidden();
        $this->assertTrue($target->fresh()->active);
        $this->assertFalse($admin->hasPermission('identity.users.manage', $other->id));
        $this->getJson('/adm/users')->assertOk()->assertJsonMissing(['username' => $target->username]);
    }

    public function test_wrong_reauthentication_password_prevents_changes(): void
    {
        $admin = $this->user('admin');
        $user = $this->user();
        $this->signedIn($admin)->putJson("/adm/users/$user->id/active", [
            'active' => false, 'version' => 1, 'current_password' => 'wrong', 'reason' => 'Teste de reautenticação',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->assertTrue($user->fresh()->active);
    }

    public function test_invalid_permission_rolls_back_role_changes(): void
    {
        $admin = $this->user('admin');
        $user = $this->user();
        try {
            app(ManageAccess::class)->permissions($admin, $user, ['manager'], ['unknown' => 'allow'], 'Teste atómico');
            $this->fail('Era esperada validação.');
        } catch (ValidationException) {
            $this->assertTrue($user->fresh()->hasPermission('payments.record'));
            $this->assertFalse($user->fresh()->hasPermission('cash.authorize'));
            $this->assertSame(1, $user->fresh()->access_version);
            $this->assertDatabaseMissing('audit_events', ['action' => 'identity.permissions_changed']);
        }
    }

    public function test_inactive_membership_revokes_access(): void
    {
        $user = $this->user('admin');
        DB::table('user_establishment')->where('user_id', $user->id)->update(['active' => false]);
        $this->assertFalse($user->hasPermission('identity.users.manage'));
        $this->signedIn($user)->get('/')->assertRedirect('/login');
    }

    public function test_audit_whitelist_excludes_all_credential_fields(): void
    {
        $user = $this->user('admin');
        Audit::record($user, 'test.audit', $user, ['password' => 'secret1', 'secret' => 'secret2', 'token' => 'secret3', 'reason' => 'Teste']);
        $context = json_decode(DB::table('audit_events')->where('action', 'test.audit')->value('context'), true);
        $this->assertSame(['reason' => 'Teste'], $context);
    }
}
