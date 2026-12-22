<?php

namespace Tests\Feature;

use App\Actions\Operations\Backups;
use App\Models\BackupRun;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Establishment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;
use RuntimeException;

/** DEC-026: the rehearsal data goes only after a verified copy, the administrator's password and a typed word. */
class CleanBaseTest extends FoundationTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['backup.path' => sys_get_temp_dir().DIRECTORY_SEPARATOR.'copias-limpeza']);
        $this->admin = $this->user('admin');
        $manager = $this->user('manager');
        DB::table('user_establishment')->insertOrIgnore([['user_id' => $this->admin->id, 'establishment_id' => $this->establishment->id, 'active' => true],
            ['user_id' => $manager->id, 'establishment_id' => $this->establishment->id, 'active' => true]]);
        $category = Category::create(['establishment_id' => $this->establishment->id, 'code' => 'CAT', 'name' => 'Ensaio']);
        Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => 'P01', 'name' => 'Prato inventado', 'base_unit' => 'un', 'version' => 1]);
        Customer::create(['establishment_id' => $this->establishment->id, 'code' => 'C01', 'kind' => 'person', 'name' => 'Cliente inventado', 'version' => 1]);
        $this->establishment->update(['stock_started_at' => now()]);
        Storage::disk('local')->put('tv/imagem.png', 'x');
        BackupRun::create(['kind' => 'full', 'state' => 'verified', 'folder' => '20261201-040000-completa', 'started_at' => now()]);
    }

    /** @param ?callable(): BackupRun $copy */
    private function clean(string $username, string $password, ?string $word = 'LIMPAR', ?callable $copy = null): PendingCommand
    {
        $this->mock(Backups::class, function ($mock) use ($copy) {
            $mock->shouldReceive('path')->andReturnUsing(fn (string ...$parts) => implode('/', $parts));
            $copy ? $mock->shouldReceive('full')->once()->andReturnUsing($copy) : $mock->shouldNotReceive('full');
        });
        $command = $this->artisan('base:limpar')->expectsQuestion('Utilizador administrador', $username)->expectsQuestion('Palavra-passe', $password);

        return $word === null ? $command : $command->expectsQuestion('Para continuar, escreva LIMPAR', $word);
    }

    private function copy(): BackupRun
    {
        $this->assertSame(1, Product::count(), 'A cópia é feita antes de apagar.');

        return BackupRun::create(['kind' => 'full', 'state' => 'verified', 'folder' => 'copia-do-ensaio', 'started_at' => now()]);
    }

    public function test_it_refuses_without_the_administrator_the_word_or_the_copy(): void
    {
        $manager = User::whereKeyNot($this->admin->id)->sole();
        $this->clean($manager->username, $this->password, null)->expectsOutputToContain('Acesso recusado')->assertFailed()->run();
        $this->clean($this->admin->username, 'errada', null)->assertFailed()->run();
        $this->clean($this->admin->username, $this->password, 'limpar já')->expectsOutputToContain('Cancelado')->assertFailed()->run();
        $this->clean($this->admin->username, $this->password, 'LIMPAR', fn () => throw new RuntimeException('disco cheio'))
            ->expectsOutputToContain('A cópia de segurança falhou, por isso nada foi apagado.')->assertFailed()->run();
        $this->assertSame([1, 1, 2], [Product::count(), Customer::count(), User::count()]);
        $this->assertNull($this->establishment->fresh()->live_at);
        Storage::disk('local')->assertExists('tv/imagem.png');
    }

    public function test_it_leaves_only_the_restaurant_the_administrator_and_the_copies(): void
    {
        $this->clean($this->admin->username, $this->password, 'LIMPAR', $this->copy(...))->expectsOutputToContain('produtos: 1')->expectsOutputToContain('Base limpa')->assertSuccessful()->run();

        $kept = ['migrations', 'permissions', 'roles', 'permission_role', 'establishments', 'backup_runs', 'users', 'user_establishment', 'role_user', 'audit_events'];
        foreach (array_diff(Schema::getTableListing(DB::getDatabaseName(), false), $kept) as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
        $this->assertSame($this->admin->id, User::sole()->id);
        $this->assertTrue(User::sole()->hasPermission('settings.manage'));
        $this->assertSame(2, BackupRun::count());
        $event = DB::table('audit_events')->sole();
        $this->assertSame(['operations.base_cleaned', 'copia-do-ensaio'], [$event->action, json_decode($event->context)->source]);
        $establishment = Establishment::sole();
        $this->assertSame('Restaurante de teste', $establishment->name);
        $this->assertNotNull($establishment->live_at);
        $this->assertNull($establishment->stock_started_at);
        Storage::disk('local')->assertMissing('tv/imagem.png');
        $this->assertSame(1, (int) DB::selectOne('SELECT @@FOREIGN_KEY_CHECKS AS checks')->checks);

        // The screens stop saying «Modo ensaio» and the same administrator still gets in.
        $this->get(route('login'))->assertOk()->assertDontSee('Modo ensaio');
        $this->post(route('login.store'), ['username' => $this->admin->username, 'password' => $this->password])->assertRedirect();
        $this->assertAuthenticatedAs(User::sole());
    }

    public function test_a_base_with_real_sales_is_never_cleaned(): void
    {
        $this->establishment->update(['live_at' => now()]);
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        Sale::create(['establishment_id' => $this->establishment->id, 'cash_session_id' => 1, 'operator_id' => $this->admin->id, 'total_cents' => 100, 'version' => 1, 'confirmed_at' => now()]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        $this->clean($this->admin->username, $this->password, null)->expectsOutputToContain('já tem vendas reais')->assertFailed()->run();
        $this->assertSame([1, 1], [Sale::count(), Product::count()]);
    }
}
