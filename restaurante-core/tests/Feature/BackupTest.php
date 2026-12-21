<?php

namespace Tests\Feature;

use App\Actions\Operations\Backups;
use App\Actions\Operations\MysqlTools;
use App\Models\BackupRun;
use App\Models\RestoreRehearsal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** OPS-A (doc 16, TS-56, ADM-06) without the MySQL tools: access, refusals, damaged copies, rotation and evidence. */
class BackupTest extends FoundationTestCase
{
    private User $admin;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('admin');
        $this->folder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'copias-teste-'.Str::random(8);
        config(['backup.path' => $this->folder]);
        Storage::fake('local');
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        app(MysqlTools::class)->disconnect();
        parent::tearDown();
    }

    public function test_a_rehearsal_needs_reauthentication_and_the_recovery_permission(): void
    {
        $cashier = $this->user('cashier');
        $this->artisan('copia:ensaiar', ['--utilizador' => $cashier->username])->expectsQuestion('Palavra-passe de '.$cashier->username, $this->password)->assertFailed();
        $this->artisan('copia:ensaiar', ['--utilizador' => $this->admin->username])->expectsQuestion('Palavra-passe de '.$this->admin->username, 'errada')->assertFailed();
        $this->artisan('copia:ensaiar')->assertFailed();
        $this->assertSame(0, RestoreRehearsal::count());
        $this->assertSame(2, DB::table('audit_events')->where('action', 'operations.restore_rehearsal_denied')->count());
    }

    public function test_the_operational_database_is_never_the_target_and_a_damaged_copy_fails(): void
    {
        $this->rehearse()->assertFailed();
        $this->assertSame(0, RestoreRehearsal::count(), 'Sem cópias não há ensaio.');

        config(['backup.rehearsal_database' => config('database.connections.mysql.database')]);
        $this->rehearse()->assertFailed();
        config(['backup.rehearsal_database' => 'restaurante_test_ensaio']);

        $directory = $this->fakeCopy('20261216-040000-completa', '2026-12-16T02:00:00Z');
        file_put_contents($directory.'/base.sql.gz', gzencode("-- adulterada\n-- Dump completed\n"));
        $this->rehearse()->assertFailed();
        $rehearsal = RestoreRehearsal::sole();
        $this->assertSame('failed', $rehearsal->state);
        $this->assertStringContainsString('não corresponde ao manifesto', $rehearsal->error);
    }

    public function test_rotation_keeps_seven_days_and_four_weeks_and_what_they_need(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-16 12:30', 'Africa/Maputo'));
        $backups = app(Backups::class);
        $old = time() - 7200;
        for ($day = 0; $day <= 40; $day++) {
            $date = CarbonImmutable::parse('2026-12-16 04:00', 'Africa/Maputo')->subDays($day);
            $this->fakeCopy($date->format('Ymd-His').'-completa', $date->utc()->toIso8601String(), 1000 - $day, $old);
        }
        foreach (['10:00', '12:00'] as $time) {
            $date = CarbonImmutable::parse("2026-12-16 $time", 'Africa/Maputo');
            $this->fakeCopy($date->format('Ymd-His').'-completa', $date->utc()->toIso8601String(), 1000, $old);
        }
        File::ensureDirectoryExists($this->folder.'/20261210-030000-completa');
        touch($this->folder.'/20261210-030000-completa', time() - 2 * 86400);
        File::ensureDirectoryExists($this->folder.'/20261216-120500-completa');
        $removed = BackupRun::create(['kind' => 'full', 'state' => 'verified', 'folder' => '20261106-040000-completa', 'started_at' => now()->subDays(40)]);

        $backups->rotate();

        $kept = array_column($backups->copies(), 'folder');
        $this->assertSame(['20261129-040000-completa', '20261206-040000-completa', '20261210-040000-completa', '20261211-040000-completa',
            '20261212-040000-completa', '20261213-040000-completa', '20261214-040000-completa', '20261215-040000-completa', '20261216-120000-completa'], $kept);
        $this->assertDirectoryDoesNotExist($this->folder.'/20261210-030000-completa', 'Uma cópia que nunca terminou sai ao fim de um dia.');
        $this->assertDirectoryExists($this->folder.'/20261216-120500-completa', 'Uma cópia em curso fica.');
        $this->assertSame('removed', $removed->fresh()->state);
        $this->assertFileDoesNotExist($backups->blob(hash('sha256', '20261106-040000-completa')));
        $this->assertFileExists($backups->blob(hash('sha256', '20261129-040000-completa')));
        $numbers = array_map(fn (array $log) => Backups::number($log['name']), $backups->binlogs());
        $this->assertSame(1000 - 17, min($numbers), 'Ficam os registos binários desde a cópia mais antiga mantida.');
    }

    public function test_the_adm_diagnosis_shows_only_verified_evidence(): void
    {
        $page = fn () => $this->signedIn($this->admin)->get(route('adm.diagnosis'))->assertOk();
        $page()->assertSee('Ainda não existe nenhuma cópia completa verificada.')->assertSee('Ainda não houve ensaio de restauro');

        BackupRun::create(['kind' => 'full', 'state' => 'verified', 'folder' => '20261216-040000-completa', 'bytes' => 5 * 1024 ** 2,
            'started_at' => now()->subHours(30), 'finished_at' => now()->subHours(30)]);
        BackupRun::create(['kind' => 'full', 'state' => 'failed', 'error' => 'Espaço livre insuficiente na pasta de cópias (12 MB).', 'started_at' => now()->subHours(2)]);
        RestoreRehearsal::create(['backup_folder' => '20261216-040000-completa', 'user_id' => $this->admin->id, 'state' => 'passed', 'duration_seconds' => 95,
            'data_loss_seconds' => 300, 'started_at' => now()->subDay(), 'finished_at' => now()->subDay(),
            'checks' => [['key' => 'perda', 'label' => 'Dados que se perderiam (RPO)', 'level' => 'warning', 'detail' => 'Acima do objetivo']]]);

        $page()->assertSee('20261216-040000-completa')->assertSee('A última cópia completa verificada tem mais de 26 horas.')
            ->assertSee('Espaço livre insuficiente na pasta de cópias (12 MB).')->assertSee('Aprovado')->assertSee('00:01:35')
            ->assertSee('Dados que se perderiam (RPO): Acima do objetivo')->assertDontSee('Ainda não houve ensaio de restauro');
    }

    /** @param  array<string, mixed>  $options */
    private function rehearse(array $options = [])
    {
        return $this->artisan('copia:ensaiar', ['--utilizador' => $this->admin->username] + $options)
            ->expectsQuestion('Palavra-passe de '.$this->admin->username, $this->password);
    }

    private function fakeCopy(string $folder, string $snapshot, int $binlog = 1, ?int $mtime = null): string
    {
        $backups = app(Backups::class);
        $directory = $this->folder.DIRECTORY_SEPARATOR.$folder;
        File::ensureDirectoryExists($directory);
        $dump = gzencode("-- Dump completed\n");
        file_put_contents($directory.'/base.sql.gz', $dump);
        $sha = hash('sha256', $folder);
        File::ensureDirectoryExists(dirname($backups->blob($sha)));
        file_put_contents($backups->blob($sha), $folder);
        touch($backups->blob($sha), $mtime ?? time());
        File::ensureDirectoryExists($this->folder.'/binlogs');
        $name = sprintf('binlog.%06d', $binlog);
        file_put_contents($this->folder.'/binlogs/'.$name, 'x');
        $backups->writeJson($this->folder.'/binlogs/'.$name.'.json', ['name' => $name, 'size' => 1, 'sha256' => hash('sha256', 'x'), 'copied_at' => $snapshot]);
        $backups->writeJson($directory.'/manifesto.json', ['format' => Backups::FORMAT, 'kind' => 'full', 'created_at' => $snapshot, 'snapshot_at' => $snapshot,
            'database' => 'restaurante_test', 'mysql_version' => '8.4', 'binlog' => ['file' => $name, 'position' => 4], 'migrations' => [],
            'app_key_fingerprint' => Backups::keyFingerprint(), 'dump' => ['file' => 'base.sql.gz', 'bytes' => strlen($dump), 'sha256' => hash('sha256', 'outro')],
            'files' => [['path' => 'local/'.$folder.'.txt', 'bytes' => strlen($folder), 'sha256' => $sha]]]);

        return $directory;
    }
}
