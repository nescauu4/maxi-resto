<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Establishment;
use App\Models\Hall;
use App\Models\RestaurantTable;
use Illuminate\Support\Facades\DB;

class InstallationTest extends FoundationTestCase
{
    private function hall(array $extra = []): Hall
    {
        return Hall::create(array_merge(['establishment_id' => $this->establishment->id, 'code' => 'S01', 'name' => 'Salão principal'], $extra))->fresh();
    }

    public function test_installation_forms_render_and_empty_lists_are_clear(): void
    {
        $this->signedIn($this->user('admin'));
        foreach (['halls', 'tables', 'devices'] as $kind) {
            $this->get("/adm/installation/$kind")->assertOk()->assertSee('Nenhum registo encontrado');
            $this->get("/adm/installation/$kind/create")->assertOk()->assertSee('Guardar registo');
        }
        $this->get('/adm/installation/unknown')->assertNotFound();
    }

    public function test_create_and_edit_hall_is_audited_and_duplicate_code_rejected(): void
    {
        $admin = $this->user('admin');
        $this->signedIn($admin);
        $data = ['code' => 's01', 'name' => 'Salão', 'active' => 1, 'reason' => 'Instalação inicial', 'current_password' => $this->password];
        $this->post('/adm/installation/halls', $data)->assertRedirect('/adm/installation/halls');
        $hall = Hall::where('code', 'S01')->firstOrFail();
        $this->assertDatabaseHas('audit_events', ['action' => 'halls.created', 'target_id' => $hall->id]);
        $this->get('/adm/installation/halls')->assertOk()->assertSee('href="'.route('adm.installation.edit', ['kind' => 'halls', 'id' => $hall->id]).'"', false);
        $this->postJson('/adm/installation/halls', $data)->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->put("/adm/installation/halls/$hall->id", array_merge($data, ['name' => 'Sala principal', 'version' => 1]))->assertRedirect();
        $this->putJson("/adm/installation/halls/$hall->id", $data + ['version' => 1])->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->assertSame('Sala principal', $hall->fresh()->name);
    }

    public function test_tables_require_same_establishment_hall_and_valid_capacity(): void
    {
        $admin = $this->user('admin');
        $this->signedIn($admin);
        $hall = $this->hall();
        $data = ['code' => 'M01', 'name' => 'Mesa 1', 'active' => 1, 'hall_id' => $hall->id, 'capacity' => 4, 'reason' => 'Instalação inicial', 'current_password' => $this->password];
        $this->post('/adm/installation/tables', $data)->assertRedirect();
        $this->assertDatabaseHas('restaurant_tables', ['code' => 'M01', 'hall_id' => $hall->id]);
        $this->postJson('/adm/installation/tables', array_merge($data, ['code' => 'M02', 'capacity' => 0]))->assertUnprocessable();
        $other = Establishment::create(['code' => 'OTHER', 'name' => 'Outro']);
        $foreign = $this->hall(['establishment_id' => $other->id, 'code' => 'S02']);
        $this->postJson('/adm/installation/tables', array_merge($data, ['code' => 'M02', 'hall_id' => $foreign->id]))->assertUnprocessable();
    }

    public function test_active_tables_block_hall_suspension_and_inactive_hall_blocks_active_table(): void
    {
        $this->signedIn($this->user('admin'));
        $hall = $this->hall();
        RestaurantTable::create(['establishment_id' => $this->establishment->id, 'hall_id' => $hall->id, 'code' => 'M01', 'name' => 'Mesa']);
        $data = ['code' => 'S01', 'name' => 'Salão', 'active' => 0, 'version' => 1, 'reason' => 'Alteração do espaço', 'current_password' => $this->password];
        $this->putJson("/adm/installation/halls/$hall->id", $data)->assertUnprocessable()->assertJsonValidationErrors('active');
        RestaurantTable::query()->update(['active' => false]);
        $this->put("/adm/installation/halls/$hall->id", $data)->assertRedirect();
        $this->postJson('/adm/installation/tables', ['code' => 'M02', 'name' => 'Mesa 2', 'active' => 1, 'hall_id' => $hall->id, 'reason' => 'Instalação', 'current_password' => $this->password])->assertUnprocessable()->assertJsonValidationErrors('hall_id');
    }

    public function test_device_credential_rotation_revocation_and_type_scope(): void
    {
        $admin = $this->user('admin');
        $this->signedIn($admin);
        $this->post('/adm/installation/devices', ['code' => 'POS01', 'name' => 'Caixa 1', 'kind' => 'POS', 'active' => 0, 'reason' => 'Instalação inicial', 'current_password' => $this->password])->assertRedirect();
        $device = Device::firstOrFail();
        $data = ['reason' => 'Credenciar dispositivo', 'current_password' => $this->password, 'version' => 1];
        $first = $this->postJson("/adm/devices/$device->id/credential/issue", $data)->assertOk()->json('secret');
        $this->assertNotSame($first, $device->fresh()->credential_hash);
        $this->get("/adm/installation/devices/$device->id/edit")->assertOk()->assertDontSee($first);
        $this->withHeader('Authorization', 'Bearer '.$first)->getJson('/device/POS/identity')->assertOk()->assertJson(['code' => 'POS01'])->assertJsonMissingPath('credential_hash');
        $this->getJson('/device/TV/identity')->assertUnauthorized();
        $this->post('/logout');
        $this->get('/adm')->assertRedirect('/login');
        $this->signedIn($admin);
        $second = $this->postJson("/adm/devices/$device->id/credential/issue", array_merge($data, ['version' => 2]))->assertOk()->json('secret');
        $this->withHeader('Authorization', 'Bearer '.$first)->getJson('/device/POS/identity')->assertUnauthorized();
        $this->withHeader('Authorization', 'Bearer '.$second)->getJson('/device/POS/identity')->assertOk();
        $this->post("/adm/devices/$device->id/credential/revoke", array_merge($data, ['version' => 3]))->assertRedirect();
        $this->getJson('/device/POS/identity')->assertUnauthorized();
        $this->assertFalse((bool) $device->fresh()->active);
        $audit = DB::table('audit_events')->get()->toJson();
        $this->assertStringNotContainsString($first, $audit);
        $this->assertStringNotContainsString($second, $audit);
    }

    public function test_device_cannot_be_enabled_without_credential_or_manage_other_scope(): void
    {
        $this->signedIn($this->user('admin'));
        $this->postJson('/adm/installation/devices', ['code' => 'TV01', 'name' => 'TV', 'kind' => 'TV', 'active' => 1, 'reason' => 'Instalação', 'current_password' => $this->password])->assertUnprocessable();
        $other = Establishment::create(['code' => 'OTHER', 'name' => 'Outro']);
        $device = Device::create(['establishment_id' => $other->id, 'code' => 'TV01', 'name' => 'Outra TV', 'kind' => 'TV'])->fresh();
        $this->get("/adm/installation/devices/$device->id/edit")->assertNotFound();
        $this->postJson("/adm/devices/$device->id/credential/issue", ['version' => 1, 'reason' => 'Ensaio', 'current_password' => $this->password])->assertNotFound();
    }

    public function test_cashier_cannot_mutate_installation_by_direct_requests(): void
    {
        $this->signedIn($this->user());
        foreach (['halls', 'tables', 'devices'] as $kind) {
            $this->get("/adm/installation/$kind")->assertForbidden();
            $this->postJson("/adm/installation/$kind", [])->assertForbidden();
        }
    }

    public function test_settings_changes_are_validated_versioned_and_audited(): void
    {
        $admin = $this->user('admin');
        $this->signedIn($admin);
        $this->establishment->refresh();
        $data = ['name' => 'Novo nome', 'contact' => 'Contacto de ensaio', 'currency' => 'MZN', 'timezone' => 'Africa/Maputo', 'version' => 1, 'reason' => 'Atualização de dados', 'current_password' => $this->password];
        $this->put('/adm/settings', $data)->assertRedirect('/adm/settings');
        $this->assertSame('Novo nome', $this->establishment->fresh()->name);
        $this->assertDatabaseHas('audit_events', ['action' => 'settings.updated', 'actor_id' => $admin->id]);
        $this->putJson('/adm/settings', $data)->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->putJson('/adm/settings', array_merge($data, ['version' => 2, 'currency' => 'USD']))->assertUnprocessable()->assertJsonValidationErrors('currency');
        $this->assertSame('MZN', $this->establishment->fresh()->currency);
    }
}
