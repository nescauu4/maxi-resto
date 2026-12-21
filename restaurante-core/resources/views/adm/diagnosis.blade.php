@extends('adm.layout')
@section('heading','Diagnóstico')
@section('description','Verificação atual do servidor local.')
@section('actions')<a class="btn btn-outline-dark" href="{{ route('adm.diagnosis') }}">Verificar novamente</a>@endsection
@section('adm-content')
<p class="text-secondary small">Verificado em {{ $diagnosis['checked_at'] }} · Africa/Maputo</p>
<div class="list-panel table-responsive"><table class="table mb-0"><thead><tr><th>Verificação</th><th>Resultado observado</th></tr></thead><tbody>
<tr><td>Ligação à base de dados</td><td>Disponível · consulta em {{ $diagnosis['mysql_ms'] }} ms</td></tr>
<tr><td>Escrita na pasta de dados</td><td>{{ $diagnosis['storage_writable']?'Permitida':'Sem permissão' }}</td></tr>
<tr><td>Recursos visuais locais</td><td>{{ $diagnosis['assets_built']?'Compilados':'Compilação em falta' }}</td></tr>
<tr><td>Espaço livre no volume</td><td>{{ number_format($diagnosis['free_gb'],1,',',' ') }} GB</td></tr>
<tr><td>Equipamentos físicos</td><td>Validação no restaurante pendente</td></tr>
</tbody></table></div>
@php($zone = config('restaurant.timezone'))
<h2 class="h5 mt-4" id="copias">Cópias de segurança e restauro</h2>
<p class="text-secondary small">As cópias são feitas no servidor pela tarefa agendada (a cada 15 minutos) e os ensaios de restauro por um administrador no servidor, com <code>php artisan copia:ensaiar</code>. Esta página só mostra o que foi verificado.</p>
@foreach($backup['alerts'] as [$level, $message])<div class="alert alert-{{ $level }} small py-2 mb-2" role="status">{{ $message }}</div>@endforeach
<div class="list-panel table-responsive"><table class="table mb-0"><thead><tr><th>Evidência</th><th>Resultado observado</th></tr></thead><tbody>
<tr><td>Última cópia completa verificada</td><td>@if($backup['full']){{ $backup['full']->started_at->timezone($zone)->format('d/m/Y H:i') }} · há {{ $backup['full']->started_at->diffForHumans(null, true) }} · {{ number_format($backup['full']->bytes / 1024 ** 2, 1, ',', ' ') }} MB · {{ $backup['full']->folder }}@if($backup['full']->state === 'removed') (já removida pela rotação)@endif @else Nenhuma @endif</td></tr>
<tr><td>Última cópia incremental</td><td>@if($backup['incremental']){{ $backup['incremental']->started_at->timezone($zone)->format('d/m/Y H:i') }} · há {{ $backup['incremental']->started_at->diffForHumans(null, true) }}@elseif($backup['binlog']) Nenhuma ainda @else Não configurada: só cópias completas diárias @endif</td></tr>
@foreach($backup['failures'] as $failure)<tr><td>Tentativa falhada ({{ $failure->kind === 'full' ? 'completa' : 'incremental' }})</td><td>{{ $failure->started_at->timezone($zone)->format('d/m/Y H:i') }} · {{ \Illuminate\Support\Str::limit((string) $failure->error, 200) }}</td></tr>@endforeach
<tr><td>Último ensaio de restauro</td><td>@if($backup['rehearsal'])@php($rehearsal = $backup['rehearsal']){{ $rehearsal->state === 'passed' ? 'Aprovado' : 'Falhou' }} · {{ $rehearsal->started_at->timezone($zone)->format('d/m/Y H:i') }} · {{ $rehearsal->user?->name ?? 'utilizador removido' }} · cópia {{ $rehearsal->backup_folder }}@if($rehearsal->target_at) até {{ $rehearsal->target_at->timezone($zone)->format('d/m/Y H:i') }}@endif
@if($rehearsal->duration_seconds !== null)<br><span class="small">Restauro em {{ gmdate('H:i:s', $rehearsal->duration_seconds) }} (objetivo {{ config('backup.rto_minutes') }} min)@if($rehearsal->data_loss_seconds !== null) · dados que se perderiam: {{ gmdate('H:i:s', $rehearsal->data_loss_seconds) }} (objetivo {{ config('backup.rpo_minutes') }} min)@endif</span>@endif
@foreach(collect($rehearsal->checks)->whereIn('level', ['failed', 'warning']) as $check)<br><span class="small {{ $check['level'] === 'failed' ? 'text-danger' : 'text-warning-emphasis' }}">{{ $check['label'] }}: {{ $check['detail'] }}</span>@endforeach
@else Nenhum: a cópia ainda não está provada @endif</td></tr>
<tr><td>Pasta de cópias</td><td>{{ $backup['path'] }}@if($backup['free_gb'] !== null) · {{ number_format($backup['free_gb'], 1, ',', ' ') }} GB livres @endif @if($backup['same_disk'])· mesmo disco do servidor @endif</td></tr>
</tbody></table></div>
<p class="text-secondary small mt-2">Guarde a APP_KEY do ficheiro .env num local seguro separado das cópias: sem ela, os códigos QR das mesas restaurados ficam ilegíveis.</p>
<p class="text-secondary small mt-3">Este diagnóstico não confirma prontidão para vendas, emissão fiscal ou funcionamento de impressoras e TVs.</p>
@endsection

