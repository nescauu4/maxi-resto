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
<tr><td>Backup e restauro</td><td>Sem evidência de ensaio registada nesta versão</td></tr>
<tr><td>Equipamentos físicos</td><td>Validação no restaurante pendente</td></tr>
</tbody></table></div><p class="text-secondary small mt-3">Este diagnóstico não confirma prontidão para vendas, emissão fiscal ou funcionamento de impressoras e TVs.</p>
@endsection

