<?php

namespace Tests\Feature;

use App\Actions\Operations\Backups;
use App\Actions\Operations\MysqlTools;
use App\Models\BackupRun;
use App\Models\Establishment;
use App\Models\RestoreRehearsal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use Throwable;

/**
 * OPS-A / TS-56 with the real MySQL tools. They run outside the test transaction, so this class commits for real
 * (DatabaseMigrations) and writes copies to a temporary folder. Skipped where the test MySQL user cannot copy
 * binary logs (scripts\preparar-copias.ps1 -Testes grants it).
 */
class BackupRestoreTest extends TestCase
{
    use DatabaseMigrations;

    private User $admin;

    private string $password;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessSeeder::class);
        $establishment = Establishment::create(['code' => 'TEST', 'name' => 'Restaurante de teste']);
        $this->password = Str::random(24);
        $this->admin = User::factory()->create(['establishment_id' => $establishment->id, 'password' => $this->password]);
        DB::table('role_user')->insert(['user_id' => $this->admin->id, 'role_id' => DB::table('roles')->where('code', 'admin')->value('id'), 'establishment_id' => $establishment->id]);
        $this->folder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'copias-teste-'.Str::random(8);
        config(['backup.path' => $this->folder]);
        Storage::fake('local');
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        rescue(fn () => app(MysqlTools::class)->connection()->statement('DROP DATABASE IF EXISTS `'.config('backup.rehearsal_database').'`'), report: false);
        app(MysqlTools::class)->disconnect();
        parent::tearDown();
    }

    public function test_copies_restore_in_isolation_up_to_the_chosen_moment_and_prove_it(): void
    {
        $this->requireTools();
        Storage::disk('local')->put('tv/promo.jpg', 'imagem da promoção');

        $this->artisan('copia:criar')->assertSuccessful();
        $full = BackupRun::where('kind', 'full')->sole();
        $this->assertSame('verified', $full->state);
        $copy = app(Backups::class)->copies()[0];
        $this->assertSame($full->binlog_file, $copy['manifest']['binlog']['file']);
        $this->assertSame('local/tv/promo.jpg', $copy['manifest']['files'][0]['path']);
        $this->assertFileExists(app(Backups::class)->blob($copy['manifest']['files'][0]['sha256']));

        $before = $this->audit('ensaio.antes');
        sleep(1);
        $moment = CarbonImmutable::now();
        $after = $this->audit('ensaio.depois');
        $this->artisan('copia:automatica')->assertSuccessful();
        $this->assertSame('verified', BackupRun::where('kind', 'incremental')->sole()->state);
        $this->assertSame(1, BackupRun::where('kind', 'full')->count(), 'A cópia completa do dia não se repete.');

        $this->rehearse(['--ate' => $moment->timezone('Africa/Maputo')->format('Y-m-d H:i:s'), '--manter' => true])->assertSuccessful();
        $rehearsal = RestoreRehearsal::latest('id')->first();
        $this->assertSame('passed', $rehearsal->state, json_encode($rehearsal->checks));
        $levels = collect($rehearsal->checks)->pluck('level', 'key');
        foreach (['ficheiros', 'migracoes', 'chaves', 'vendas', 'stock', 'comparacao', 'chave', 'tempo', 'perda'] as $key) {
            $this->assertSame('ok', $levels[$key], $key);
        }
        $restored = app(MysqlTools::class)->connection(config('backup.rehearsal_database'));
        $this->assertTrue($restored->table('audit_events')->where('id', $before)->exists(), 'O registo anterior ao ponto escolhido é restaurado.');
        $this->assertFalse($restored->table('audit_events')->where('id', $after)->exists(), 'O registo posterior ao ponto escolhido não é restaurado.');
        $this->assertSame(0, $rehearsal->data_loss_seconds);
        $this->assertFileExists($this->folder.'/ensaios/ficheiros-'.$rehearsal->id.'/local/tv/promo.jpg');
        $this->assertFileExists($this->folder.'/'.$rehearsal->report_path);

        $this->rehearse()->assertSuccessful();
        $restoredAll = RestoreRehearsal::latest('id')->first();
        $this->assertSame('passed', $restoredAll->state);
        $this->assertSame(0, DB::table('information_schema.SCHEMATA')->where('SCHEMA_NAME', config('backup.rehearsal_database'))->count(), 'Sem --manter, a base de ensaio é removida.');

        DB::table('audit_events')->where('id', $before)->delete();
        $this->rehearse()->assertFailed();
        $broken = RestoreRehearsal::latest('id')->first();
        $this->assertSame('failed', $broken->state);
        $this->assertSame('failed', collect($broken->checks)->firstWhere('key', 'comparacao')['level']);
        $this->assertSame(3, DB::table('audit_events')->where('action', 'operations.restore_rehearsal')->count());
    }

    private function requireTools(): void
    {
        try {
            $tools = app(MysqlTools::class);
            $tools->run('mysqldump', ['--version'], connects: false);
            $ready = $tools->canCopyBinlogs() && $tools->canApplyBinlogs() && $tools->canSkipBinlog();
        } catch (Throwable) {
            $ready = false;
        }
        if (! $ready) {
            $this->markTestSkipped('Ferramentas MySQL ou privilégios de cópia em falta: execute scripts\preparar-copias.ps1 -Testes.');
        }
    }

    /** @param  array<string, mixed>  $options */
    private function rehearse(array $options = [])
    {
        return $this->artisan('copia:ensaiar', ['--utilizador' => $this->admin->username] + $options)
            ->expectsQuestion('Palavra-passe de '.$this->admin->username, $this->password);
    }

    private function audit(string $action): int
    {
        return DB::table('audit_events')->insertGetId(['action' => $action, 'context' => '{}', 'created_at' => now()]);
    }
}
