<?php

namespace App\Http\Controllers\Adm;

use App\Actions\Restaurant\ManageInstallation;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\Establishment;
use App\Models\Hall;
use Illuminate\Http\Request;

class InstallationController extends Controller
{
    public function index(Request $request, string $kind, ManageInstallation $installation): mixed
    {
        abort_unless(isset(ManageInstallation::TYPES[$kind]), 404);
        abort_unless($request->user()->hasPermission($installation->permission($kind)), 403);
        $request->validate(['q' => ['nullable', 'string', 'max:120'], 'active' => ['nullable', 'in:0,1']]);
        $class = ManageInstallation::TYPES[$kind];
        $query = $class::where('establishment_id', $request->user()->establishment_id);
        if ($request->filled('q')) {
            $query->where(fn ($q) => $q->where('name', 'like', '%'.$request->q.'%')->orWhere('code', 'like', '%'.$request->q.'%'));
        }
        if ($request->filled('active')) {
            $query->where('active', $request->active);
        }
        if ($kind === 'tables') {
            $query->with('hall');
        }
        $records = $query->orderBy('code')->paginate(20)->withQueryString();

        return view('adm.installation.index', compact('records', 'kind'));
    }

    public function form(Request $request, string $kind, ManageInstallation $installation, ?int $id = null): mixed
    {
        abort_unless(isset(ManageInstallation::TYPES[$kind]), 404);
        abort_unless($request->user()->hasPermission($installation->permission($kind)), 403);
        $record = $id ? $installation->find($request->user(), $kind, $id) : null;
        $halls = $kind === 'tables' ? Hall::where('establishment_id', $request->user()->establishment_id)->orderBy('name')->get() : collect();

        return view('adm.installation.form', compact('record', 'kind', 'halls'));
    }

    public function save(Request $request, string $kind, ManageInstallation $installation, ?int $id = null): mixed
    {
        abort_unless($request->user()->hasPermission($installation->permission($kind)), 403);
        $request->validate(['current_password' => ['required', 'current_password']]);
        $installation->save($request->user(), $kind, $id, $request->all());

        return redirect()->route('adm.installation.index', $kind)->with('status', 'Registo guardado.');
    }

    public function credential(Request $request, int $id, string $operation, ManageInstallation $installation): mixed
    {
        $data = $request->validate(['current_password' => ['required', 'current_password'], 'reason' => ['required', 'string', 'min:5', 'max:500'], 'version' => ['required', 'integer', 'min:1']]);
        $result = $installation->credential($request->user(), $id, $operation, $data);
        $returnUrl = route('adm.installation.edit', ['kind' => 'devices', 'id' => $id]);
        if (! $result['secret']) {
            return redirect($returnUrl)->with('status', 'Credencial revogada. O dispositivo foi desativado.');
        }
        if ($request->expectsJson()) {
            return response()->json(['secret' => $result['secret']])->header('Cache-Control', 'no-store');
        }

        return response()->view('adm.secret', ['secret' => $result['secret'], 'title' => 'Credencial de '.$result['device']->name, 'returnUrl' => $returnUrl, 'help' => 'Guarde a credencial no dispositivo autorizado. Uma nova emissão invalida a anterior. Não é uma conta de funcionário.'])->header('Cache-Control', 'no-store');
    }

    public function settings(Request $request): mixed
    {
        return view('adm.settings', ['establishment' => $request->user()->establishment]);
    }

    public function updateSettings(Request $request, ManageInstallation $installation): mixed
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        $installation->settings($request->user(), $request->all());

        return redirect()->route('adm.settings')->with('status', 'Configurações atualizadas.');
    }

    public function deviceIdentity(Request $request, string $kind): mixed
    {
        $token = $request->bearerToken();
        abort_unless($token && strlen($token) === 64, 401);
        $device = Device::where('credential_hash', hash('sha256', $token))->where('kind', $kind)->where('active', true)
            ->whereIn('establishment_id', Establishment::where('active', true)->select('id'))->first();
        abort_unless($device, 401);

        return response()->json($device->only(['code', 'name', 'kind']))->header('Cache-Control', 'no-store');
    }
}
