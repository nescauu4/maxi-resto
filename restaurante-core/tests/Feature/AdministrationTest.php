<?php

namespace Tests\Feature;

use App\Http\Controllers\Mvl\StaffController;
use App\Models\Establishment;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class AdministrationTest extends FoundationTestCase
{
    public function test_admin_pages_render_and_actions_are_authorized(): void
    {
        $admin = $this->user('admin');
        $this->signedIn($admin);
        foreach (['/adm', '/adm/users', '/adm/users/create', "/adm/users/$admin->id", '/adm/settings', '/adm/diagnosis', '/adm/audit'] as $url) {
            $this->get($url)->assertOk()->assertSee('Administração');
        }
        $this->actingAs($this->user())->withSession(['access_version' => 1])->get('/adm/users/create')->assertForbidden();
        $this->post('/adm/users', ['name' => 'Proibido'])->assertForbidden();
    }

    public function test_create_staff_issues_single_use_access_with_no_public_registration(): void
    {
        $admin = $this->user('admin');
        $response = $this->signedIn($admin)->postJson('/adm/users', [
            'name' => 'Operador de ensaio', 'username' => 'OPERADOR.01', 'roles' => ['cashier'],
            'reason' => 'Admissão de ensaio', 'current_password' => $this->password,
        ])->assertOk()->assertJsonStructure(['secret']);
        $user = User::where('username', 'operador.01')->firstOrFail();
        $this->assertTrue($user->must_change_password);
        $this->assertTrue($user->hasPermission('payments.record'));
        $this->assertFalse($user->hasPermission('cash.authorize'));
        $secret = $response->json('secret');
        $this->assertStringNotContainsString($secret, DB::table('audit_events')->get()->toJson());
        $this->assertNotEquals($secret, DB::table('recovery_secrets')->where('user_id', $user->id)->value('secret_hash'));
        $this->post('/logout');
        $this->post('/login', ['username' => $user->username, 'password' => $secret])->assertRedirect('/palavra-passe');
    }

    public function test_html_creation_shows_secret_once_without_flashing_it(): void
    {
        $admin = $this->user('admin');
        $this->signedIn($admin)->post('/adm/users', [
            'name' => 'Funcionário de ensaio', 'username' => 'funcionario', 'roles' => ['waiter'],
            'reason' => 'Configuração inicial', 'current_password' => $this->password,
        ])->assertOk()->assertSee('Segredo emitido')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertNull(session('secret'));
        $user = User::where('username', 'funcionario')->firstOrFail();
        $this->get("/adm/users/$user->id")->assertOk()->assertDontSee('secret_hash');
    }

    public function test_missing_or_duplicate_username_is_validation_error_and_not_partial_account(): void
    {
        $admin = $this->user('admin');
        $this->signedIn($admin);
        $this->postJson('/adm/users', ['current_password' => $this->password, 'reason' => 'Ensaio'])->assertUnprocessable()->assertJsonValidationErrors(['name', 'username']);
        $this->postJson('/adm/users', ['name' => 'Duplicado', 'username' => strtoupper($admin->username), 'roles' => [], 'reason' => 'Ensaio', 'current_password' => $this->password])->assertUnprocessable();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_creation_without_permission_to_assign_roles_rolls_back(): void
    {
        $operator = $this->user();
        DB::table('permission_user')->insert(['user_id' => $operator->id, 'establishment_id' => $operator->establishment_id,
            'permission_id' => DB::table('permissions')->where('code', 'identity.users.manage')->value('id'), 'effect' => 'allow']);
        $this->signedIn($operator)->postJson('/adm/users', ['name' => 'Tentativa', 'username' => 'tentativa', 'roles' => ['admin'], 'current_password' => $this->password, 'reason' => 'Ensaio'])->assertForbidden();
        $this->assertDatabaseMissing('users', ['username' => 'tentativa']);
    }

    public function test_edit_staff_audits_before_after_and_rejects_stale_form(): void
    {
        $admin = $this->user('admin');
        $user = $this->user();
        $data = ['name' => 'Nome alterado', 'username' => $user->username, 'version' => 1, 'reason' => 'Correção do cadastro', 'current_password' => $this->password];
        $this->signedIn($admin)->put("/adm/users/$user->id", $data)->assertRedirect("/adm/users/$user->id");
        $this->assertSame('Nome alterado', $user->fresh()->name);
        $this->assertSame(2, $user->fresh()->access_version);
        $this->putJson("/adm/users/$user->id", $data + ['extra' => 'ignored'])->assertUnprocessable()->assertJsonValidationErrors('version');
        $event = DB::table('audit_events')->where('action', 'identity.user_updated')->first();
        $this->assertStringContainsString('Nome alterado', $event->context);
        $this->assertStringNotContainsString($this->password, $event->context);
    }

    public function test_account_scope_search_and_permission_sources(): void
    {
        $admin = $this->user('admin');
        $other = Establishment::create(['code' => 'OTHER', 'name' => 'Outro']);
        $foreign = $this->user('cashier', $other);
        $this->signedIn($admin)->get("/adm/users/$foreign->id")->assertForbidden();
        $this->get('/adm/users?q='.urlencode($foreign->username))->assertOk()->assertViewHas('users', fn ($users) => $users->total() === 0);
        $this->get("/adm/users/$admin->id")->assertOk()->assertSee('Gerir utilizadores')->assertSee('Administrador');
    }

    public function test_stale_permissions_and_recovery_do_not_change_account(): void
    {
        $admin = $this->user('admin');
        $user = $this->user();
        $this->signedIn($admin)->putJson("/adm/users/$user->id/permissions", [
            'roles' => ['manager'], 'permissions' => [], 'version' => 2, 'reason' => 'Ensaio concorrente', 'current_password' => $this->password,
        ])->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->postJson("/adm/users/$user->id/recovery", ['version' => 2, 'reason' => 'Ensaio concorrente', 'current_password' => $this->password])->assertUnprocessable();
        $this->assertFalse($user->fresh()->hasPermission('cash.authorize'));
        $this->assertDatabaseCount('recovery_secrets', 0);
    }

    public function test_audit_is_scoped_filterable_read_only_and_export_is_separately_authorized(): void
    {
        $admin = $this->user('admin');
        $manager = $this->user('manager');
        $other = Establishment::create(['code' => 'OTHER', 'name' => 'Outro']);
        $foreign = $this->user('admin', $other);
        Audit::record($admin, 'identity.status_changed', $admin, ['reason' => 'Evento local']);
        Audit::record($foreign, 'identity.status_changed', $foreign, ['reason' => 'Evento confidencial externo']);
        $foreignId = DB::table('audit_events')->where('actor_id', $foreign->id)->value('id');
        $this->signedIn($admin)->get('/adm/audit?action=identity.status_changed')->assertOk();
        $this->get("/adm/audit/$foreignId")->assertNotFound();
        $response = $this->post('/adm/audit/export', ['current_password' => $this->password, 'reason' => 'Revisão interna', 'action' => 'identity.status_changed'])->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('Evento local', $csv);
        $this->assertStringNotContainsString('Evento confidencial externo', $csv);
        $this->assertStringNotContainsString($this->password, $csv);
        $this->assertDatabaseHas('audit_events', ['action' => 'audit.exported', 'actor_id' => $admin->id]);
        $this->delete("/adm/audit/$foreignId")->assertStatus(405);
        $this->signedIn($manager)->get('/adm')->assertOk();
        $this->post('/adm/audit/export', ['current_password' => $this->password, 'reason' => 'Sem direito próprio'])->assertForbidden();
    }

    public function test_audit_date_filter_uses_maputo_day_and_supports_end_date_only(): void
    {
        $admin = $this->user('admin');
        Audit::record($admin, 'identity.user_created', $admin, ['reason' => 'No limite do dia']);
        DB::table('audit_events')->update(['created_at' => '2026-12-10 22:30:00']);
        $this->signedIn($admin)->get('/adm/audit?from=2026-12-11&to=2026-12-11')->assertOk()->assertSee('11/12/2026 00:30:00');
        $this->get('/adm/audit?to=2026-12-10')->assertOk()->assertDontSee('11/12/2026 00:30:00');
    }

    /** New operations must bring their name to lang/pt/audit.php, or the list shows the internal code. */
    public function test_every_action_the_application_records_has_a_name_on_the_audit_pages(): void
    {
        $recorded = [];
        foreach (File::allFiles(app_path()) as $file) {
            preg_match_all("/(?:->run|->transition|->decide|->change|->audit|->auditCall|Audit::record|Audit::entity)\\(.*?'((?:auth|authorization|identity|audit|report|operations|invoicing|invoices|print|printers|tables|devices|pos|kds|mvl|erp|tv)\\.[a-z0-9_.]+)'(?=,|\\))/", $file->getContents(), $calls);
            preg_match_all("/return \\[(?:\\$\\S+, )?'(tv\\.[a-z_.]+)'/", $file->getContents(), $signage);
            $recorded = array_merge($recorded, $calls[1], $signage[1]);
        }
        $this->assertGreaterThan(100, count(array_unique($recorded)));
        $this->assertSame([], array_values(array_diff(array_unique($recorded), array_keys(__('audit')))));

        $operations = ['mvl' => (new \ReflectionClassConstant(StaffController::class, 'OPERATIONS'))->getValue()];
        foreach (['pos' => 'Pos/CounterController', 'kds' => 'Kds/KitchenController', 'erp' => 'Erp/CommandController'] as $module => $controller) {
            preg_match_all('/\'([a-z0-9-]+)\' => \[\$\w+, \'\w+\'\]/', File::get(app_path("Http/Controllers/$controller.php")), $table);
            $operations[$module] = $table[1];
        }
        foreach ($operations as $module => $names) {
            $this->assertEqualsCanonicalizing($names, array_keys(__('audit_operations')[$module]));
        }

        $admin = $this->user('admin');
        Audit::record($admin, 'erp.operation.denied', null, ['source' => 'customer-credit']);
        $this->signedIn($admin)->get('/adm/audit/'.DB::table('audit_events')->where('action', 'erp.operation.denied')->value('id'))->assertOk()->assertSee('Operação pedida')->assertSee('Alterar condições de crédito');
        DB::table('audit_events')->insert(['establishment_id' => $admin->establishment_id, 'actor_id' => $admin->id, 'action' => 'erp.purchase.approved',
            'target_type' => 'purchase_order', 'target_id' => 7, 'created_at' => now(), 'context' => json_encode(['after' => ['revision' => 2, 'state' => 'approved']])]);
        $this->get('/adm/audit?target_type=purchase_order')->assertOk()->assertSee('<td>Compra aprovada</td>', false)->assertDontSee('<td>Operação do ERP recusada</td>', false);
        $this->get('/adm/audit/'.DB::table('audit_events')->where('action', 'erp.purchase.approved')->value('id'))->assertOk()->assertSee('Compra 7')->assertSee('Revisão')->assertSee('Aprovado');
        $this->get('/adm/audit?target_type=desconhecido')->assertRedirect();
    }
}
