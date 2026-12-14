<?php

namespace Tests\Feature;

use App\Actions\Identity\CreateFirstAdministrator;
use App\Actions\Identity\RecoverAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthenticationTest extends FoundationTestCase
{
    public function test_login_is_portuguese_and_assets_are_local(): void
    {
        $this->get('/login')->assertOk()->assertSee('Palavra-passe')->assertDontSee('cdn.');
        $this->get('/register')->assertNotFound();
        $this->post('/register', [])->assertNotFound();
    }

    public function test_anonymous_cannot_read_administration(): void
    {
        $this->get('/adm')->assertRedirect('/login');
        $this->getJson('/adm/users')->assertUnauthorized();
    }

    public function test_valid_login_normalizes_username_and_logout_revokes_session(): void
    {
        $user = $this->user();
        $this->withSession(['_token' => 'previous-token']);
        $this->post('/login', ['username' => strtoupper($user->username), 'password' => $this->password])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertNotEquals('previous-token', session()->token());
        $this->get('/')->assertOk();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertNull(session('access_version'));
        $this->get('/')->assertRedirect('/login');
        $this->assertDatabaseHas('audit_events', ['action' => 'auth.login', 'actor_id' => $user->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'auth.logout', 'actor_id' => $user->id]);
    }

    public function test_invalid_login_is_generic_and_throttled_with_temporary_expiry(): void
    {
        $user = $this->user();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['username' => $user->username, 'password' => 'incorrect'])->assertSessionHasErrors('username');
        }
        $this->post('/login', ['username' => $user->username, 'password' => $this->password])->assertStatus(429);
        $this->assertGuest();
        $this->assertDatabaseCount('audit_events', 1);
        $this->travel(61)->seconds();
        $this->post('/login', ['username' => $user->username, 'password' => $this->password])->assertRedirect('/');
    }

    public function test_disabled_account_cannot_login(): void
    {
        $user = $this->user();
        $user->active = false;
        $user->save();
        $this->post('/login', ['username' => $user->username, 'password' => $this->password])->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_secret_recovery_is_single_use_and_forces_password_change(): void
    {
        $admin = $this->user('admin');
        $user = $this->user();
        DB::table('sessions')->insert(['id' => 'old-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $secret = app(RecoverAccount::class)->execute($admin, $user, 'Recuperação de teste');
        $this->assertDatabaseMissing('sessions', ['id' => 'old-session']);
        $this->post('/login', ['username' => $user->username, 'password' => $this->password])->assertSessionHasErrors('username');
        $this->post('/login', ['username' => $user->username, 'password' => $secret])->assertRedirect('/palavra-passe');
        $this->get('/')->assertRedirect('/palavra-passe');
        $this->getJson('/adm/users')->assertForbidden();
        $newPassword = Str::random(32);
        $this->put('/palavra-passe', ['password' => $newPassword, 'password_confirmation' => $newPassword])->assertRedirect('/');
        $this->assertFalse($user->fresh()->must_change_password);
        $this->post('/logout');
        $this->post('/login', ['username' => $user->username, 'password' => $secret])->assertSessionHasErrors('username');
        $this->post('/login', ['username' => $user->username, 'password' => $newPassword])->assertRedirect('/');
        $audit = DB::table('audit_events')->get()->toJson();
        $this->assertStringNotContainsString($secret, $audit);
        $this->assertStringNotContainsString($newPassword, $audit);
        $this->assertStringNotContainsString($this->password, $audit);
    }

    public function test_recovery_secret_is_rejected_on_second_login_even_before_change(): void
    {
        $user = $this->user();
        $secret = app(RecoverAccount::class)->execute(null, $user, 'Manutenção local', true);
        $this->post('/login', ['username' => $user->username, 'password' => $secret])->assertRedirect('/palavra-passe');
        $this->post('/logout');
        $this->post('/login', ['username' => $user->username, 'password' => $secret])->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_expired_recovery_secret_is_rejected(): void
    {
        $user = $this->user();
        $secret = app(RecoverAccount::class)->execute(null, $user, 'Manutenção local', true);
        $this->travel(31)->minutes();
        $this->post('/login', ['username' => $user->username, 'password' => $secret])->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_password_change_requires_current_password_and_confirmation(): void
    {
        $user = $this->user();
        $this->signedIn($user);
        $this->put('/palavra-passe', ['password' => 'short', 'password_confirmation' => 'different'])->assertSessionHasErrors(['current_password', 'password']);
        $this->assertTrue(Hash::check($this->password, $user->fresh()->password));
    }

    public function test_csrf_is_enforced_outside_test_bypass(): void
    {
        $this->app['env'] = 'local';
        $this->post('/login', ['username' => 'unknown', 'password' => 'anything'])->assertStatus(419);
    }

    public function test_first_administrator_has_no_implicit_manager_powers_and_cannot_be_created_twice(): void
    {
        $create = app(CreateFirstAdministrator::class);
        $user = $create->execute('Admin.Local', 'Administrador de teste', $this->password, 'TEST', 'Restaurante de teste');
        $this->assertSame('admin.local', $user->username);
        $this->assertTrue(Hash::check($this->password, $user->password));
        $this->assertTrue($user->hasPermission('identity.users.manage'));
        $this->assertFalse($user->hasPermission('cash.authorize'));
        $this->assertDatabaseHas('audit_events', ['action' => 'identity.first_administrator_created']);
        $this->expectException(ValidationException::class);
        $create->execute('second.admin', 'Outro administrador', $this->password, 'TEST', 'Restaurante de teste');
    }

    public function test_secret_fields_are_not_flashed_back_to_session(): void
    {
        $user = $this->user();
        $this->signedIn($user);
        $this->put('/palavra-passe', ['current_password' => 'sensitive', 'password' => 'short', 'password_confirmation' => 'short']);
        $this->assertArrayNotHasKey('current_password', session()->getOldInput());
        $this->assertArrayNotHasKey('password', session()->getOldInput());
    }
}
