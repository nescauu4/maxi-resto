<?php

namespace App\Http\Controllers\Adm;

use App\Actions\Operations\Backups;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request): mixed
    {
        $user = $request->user();
        $scope = $user->establishment_id;
        $counts = [];
        foreach (['users' => 'identity.users.manage', 'halls' => 'settings.manage', 'restaurant_tables' => 'settings.manage', 'devices' => 'devices.manage'] as $table => $permission) {
            if ($user->hasPermission($permission)) {
                $counts[$table] = DB::table($table)->where('establishment_id', $scope)->count();
            }
        }

        return view('adm.index', compact('counts'));
    }

    public function diagnosis(Backups $backups): mixed
    {
        $start = microtime(true);
        DB::select('SELECT 1');
        $diagnosis = ['mysql_ms' => round((microtime(true) - $start) * 1000, 1),
            'storage_writable' => is_writable(storage_path('app')),
            'assets_built' => is_file(public_path('build/manifest.json')),
            'free_gb' => round(disk_free_space(storage_path()) / 1024 ** 3, 1),
            'checked_at' => now()->timezone('Africa/Maputo')->format('d/m/Y H:i:s')];

        // ADM-06: evidence of the last verified copy and rehearsal; the panel never starts a copy or a restore.
        $backup = $backups->status();

        return view('adm.diagnosis', compact('diagnosis', 'backup'));
    }
}
