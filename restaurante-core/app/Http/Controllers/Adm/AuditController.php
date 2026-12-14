<?php

namespace App\Http\Controllers\Adm;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AuditController extends Controller
{
    private function query(Request $request): Builder
    {
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => array_merge(['nullable', 'date_format:Y-m-d'], $request->filled('from') ? ['after_or_equal:from'] : []),
            'actor' => ['nullable', 'integer'], 'action' => ['nullable', 'string', 'max:100'], 'target_type' => ['nullable', 'in:user,halls,tables,devices,establishment,category,product,receiving_account,cash_session,pos_order,sale'], 'target_id' => ['nullable', 'integer', 'min:1']]);
        $query = DB::table('audit_events')->where('establishment_id', $request->user()->establishment_id);
        if (! empty($data['from'])) {
            $query->where('created_at', '>=', Carbon::parse($data['from'], 'Africa/Maputo')->startOfDay()->utc());
        }
        if (! empty($data['to'])) {
            $query->where('created_at', '<', Carbon::parse($data['to'], 'Africa/Maputo')->addDay()->startOfDay()->utc());
        }
        foreach (['actor' => 'actor_id', 'action' => 'action', 'target_type' => 'target_type', 'target_id' => 'target_id'] as $key => $column) {
            if (isset($data[$key])) {
                $query->where($column, $data[$key]);
            }
        }

        return $query->orderByDesc('id');
    }

    public function index(Request $request): mixed
    {
        $events = $this->query($request)->paginate(25)->withQueryString();
        $actors = DB::table('users')->where('establishment_id', $request->user()->establishment_id)->orderBy('name')->pluck('name', 'id');
        $actions = DB::table('audit_events')->where('establishment_id', $request->user()->establishment_id)->distinct()->orderBy('action')->pluck('action');

        return view('adm.audit.index', compact('events', 'actors', 'actions'));
    }

    public function show(Request $request, int $id): mixed
    {
        $event = DB::table('audit_events')->where('establishment_id', $request->user()->establishment_id)->where('id', $id)->first();
        abort_unless($event, 404);
        $actor = DB::table('users')->where('establishment_id', $request->user()->establishment_id)->where('id', $event->actor_id)->value('name');
        $context = $this->safeContext($event->context);
        foreach (['roles_before', 'roles_after'] as $key) {
            if (isset($context[$key])) {
                $context[$key] = ['Perfis' => DB::table('roles')->whereIn('id', $context[$key])->pluck('name')->implode(', ') ?: 'Sem perfis'];
            }
        }
        foreach (['permissions_before', 'permissions_after'] as $key) {
            if (isset($context[$key])) {
                $readable = [];
                foreach ($context[$key] as $code => $effect) {
                    if (is_array($effect)) {
                        $code = DB::table('permissions')->where('id', $effect['permission_id'])->value('code');
                        $effect = $effect['effect'];
                    }
                    $readable[config('permissions')[$code] ?? $code] = $effect === 'deny' ? 'Negado' : 'Concedido';
                }
                $context[$key] = $readable;
            }
        }

        return view('adm.audit.show', compact('event', 'actor', 'context'));
    }

    private function safeContext(string $json): array
    {
        $context = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        return array_intersect_key($context, array_flip(['reason', 'source', 'before', 'after', 'roles_before', 'roles_after', 'permissions_before', 'permissions_after', 'active_before', 'active_after', 'command_id', 'terminal_id']));
    }

    public function export(Request $request): mixed
    {
        $request->validate(['current_password' => ['required', 'current_password'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $query = $this->query($request);
        $maxId = DB::table('audit_events')->where('establishment_id', $request->user()->establishment_id)->max('id') ?? 0;
        $query->where('id', '<=', $maxId);
        abort_if((clone $query)->count() > 10000, 422, 'Reduza o intervalo para exportar até 10 000 eventos.');
        Audit::record($request->user(), 'audit.exported', null, ['reason' => $request->reason, 'source' => http_build_query($request->only(['from', 'to', 'actor', 'action', 'target_type', 'target_id']))]);

        return response()->streamDownload(function () use ($query) {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['ID', 'Data (Africa/Maputo)', 'Ator ID', 'Ação', 'Alvo', 'Alvo ID', 'Contexto'], ';', '"', '');
            foreach ($query->cursor() as $event) {
                $values = [$event->id, Carbon::parse($event->created_at, 'UTC')->timezone('Africa/Maputo')->format('Y-m-d H:i:s'), $event->actor_id, $event->action, $event->target_type, $event->target_id, json_encode($this->safeContext($event->context), JSON_UNESCAPED_UNICODE)];
                $values = array_map(fn ($value) => preg_match('/^[\s]*[=+\-@]/u', (string) $value) ? "'".$value : $value, $values);
                fputcsv($stream, $values, ';', '"', '');
            }
            fclose($stream);
        }, 'auditoria-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}
