<?php

namespace Tests\Feature;

use App\Actions\Mvl\Customer;
use App\Models\Hall;
use App\Models\RestaurantTable;
use App\Models\User;

class MvlPwaTest extends FoundationTestCase
{
    private User $admin;

    private User $waiter;

    private RestaurantTable $table;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('admin');
        $this->waiter = $this->user('waiter');
        $hall = Hall::create(['establishment_id' => $this->establishment->id, 'code' => 'S01', 'name' => 'Salão principal']);
        $this->table = RestaurantTable::create(['establishment_id' => $this->establishment->id, 'hall_id' => $hall->id, 'code' => 'M01', 'name' => 'Mesa 1', 'capacity' => 4]);
    }

    private function issueQr(): string
    {
        $this->signedIn($this->admin)->post(route('adm.qr.change', [$this->table->id, 'emitir']), ['current_password' => $this->password,
            'reason' => 'Primeira emissão do QR da mesa', 'version' => $this->table->fresh()->version])->assertRedirect(route('adm.qr.index'));
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        return $this->table->fresh()->qr_token;
    }

    private function fromIp(string $ip): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    public function test_the_service_worker_keeps_only_layout_files_and_the_manifest_is_public(): void
    {
        $response = $this->get(route('pwa.sw'))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringStartsWith('text/javascript', $response->headers->get('Content-Type'));
        $script = $response->getContent();
        $this->assertStringContainsString('Sem ligação ao servidor do restaurante', $script);
        $this->assertStringContainsString('Nada do que fizer agora fica registado', $script);
        $this->assertStringContainsString('icons\/equipa-192.png', $script);
        $this->assertStringContainsString("request.method !== 'GET'", $script);
        // Pages and data are never put in the cache: the only cache writes are the build files at install.
        $this->assertSame(1, substr_count($script, 'cache.addAll('));
        $this->assertStringNotContainsString('cache.put(', $script);

        $manifest = $this->get(route('pwa.manifest'))->assertOk()->assertHeader('Content-Type', 'application/manifest+json');
        $data = json_decode($manifest->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('/mvl', $data['start_url']);
        $this->assertSame('/mvl', $data['scope']);
        foreach ($data['icons'] as $icon) {
            $this->assertFileExists(public_path(parse_url($icon['src'], PHP_URL_PATH)));
        }

        // Staff pages link the manifest, are never stored by the browser, and logout asks the browser to drop caches.
        $this->signedIn($this->waiter)->get(route('mvl.index'))->assertOk()->assertSee(route('pwa.manifest'), false)
            ->assertSee('name="pwa-scope" content="/mvl"', false)->assertHeader('Cache-Control', 'no-store, private');
        $this->post(route('logout'))->assertRedirect(route('login'))->assertHeader('Clear-Site-Data', '"cache", "storage"');
    }

    public function test_the_customer_wifi_only_reaches_the_table_menu(): void
    {
        $qr = $this->issueQr();
        config(['restaurant.customer_networks' => '10.20.0.0/16, 2001:db8::/32']);

        foreach (['/login', '/', '/mvl', '/adm', '/pos', '/erp', '/device/POS/identity', '/up', '/nao-existe'] as $path) {
            $this->fromIp('10.20.3.7')->get($path)->assertNotFound();
        }
        $this->fromIp('10.20.3.7')->post('/login', ['username' => 'x', 'password' => 'y'])->assertNotFound();
        $this->fromIp('2001:db8::5')->get('/login')->assertNotFound();

        $cookie = $this->fromIp('10.20.3.7')->get(route('cliente.scan', $qr))->assertRedirect(route('cliente.index'))->getCookie(Customer::COOKIE)->getValue();
        $this->fromIp('10.20.3.7')->withCookie(Customer::COOKIE, $cookie)->get(route('cliente.index'))->assertOk()->assertSee('Mesa 1')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->fromIp('10.20.3.7')->get(route('pwa.sw'))->assertOk();

        // Staff network: unchanged.
        $this->fromIp('10.30.0.9')->get('/login')->assertOk();

        // Not configured: no separation.
        config(['restaurant.customer_networks' => '']);
        $this->fromIp('10.20.3.7')->get('/login')->assertOk();
    }

    public function test_the_table_cookie_is_https_only_when_opened_by_https(): void
    {
        $qr = $this->issueQr();
        $path = route('cliente.scan', $qr, absolute: false);

        $this->assertFalse($this->get('http://localhost'.$path)->getCookie(Customer::COOKIE)->isSecure());
        $this->flushSession();
        $this->assertTrue($this->get('https://localhost'.$path)->getCookie(Customer::COOKIE)->isSecure());
    }

    public function test_with_https_by_domain_the_qr_must_use_the_configured_address(): void
    {
        $this->issueQr();
        config(['app.url' => 'https://mesa.exemplo.co.mz']);
        $this->signedIn($this->admin)->get(route('adm.qr.print', ['endereco' => 'http://192.168.1.10:8000']))->assertOk()
            ->assertSee('O sistema está configurado para <strong>https://mesa.exemplo.co.mz</strong> (HTTPS)', false);
        $this->get(route('adm.qr.print', ['endereco' => 'https://mesa.exemplo.co.mz']))->assertOk()
            ->assertDontSee('O sistema está configurado para', false)->assertSee('Endereço nos códigos: <strong>https://mesa.exemplo.co.mz</strong>', false);
    }

    public function test_the_connection_diagnostics_are_for_staff_only(): void
    {
        $this->get(route('mvl.diagnostics'))->assertRedirect(route('login'));
        $this->get(route('mvl.diagnostics.ping'))->assertRedirect(route('login'));

        config(['restaurant.customer_networks' => '192.168.20.0/24,banana']);
        $this->signedIn($this->waiter)->get(route('mvl.diagnostics'))->assertOk()->assertSee('Diagnóstico da ligação')
            ->assertSee('192.168.20.0/24')->assertSee('Endereços inválidos e ignorados: banana')->assertSee('data-ping', false);
        $ping = $this->getJson(route('mvl.diagnostics.ping'))->assertOk()->json('server_time');
        $this->assertEqualsWithDelta(now()->getTimestampMs(), $ping, 5000);

        $cook = $this->user('kitchen');
        $this->flushSession();
        $this->signedIn($cook)->get(route('mvl.diagnostics'))->assertForbidden();
    }
}
