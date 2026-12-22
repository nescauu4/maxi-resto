@extends('adm.layout')
@section('heading','Visão geral')
@section('description','Organize a equipa, os espaços e os acessos do restaurante.')
@section('adm-content')
<div class="row g-3">
    @foreach(['users'=>['Utilizadores','adm.users.index',null],'halls'=>['Salões','adm.installation.index','halls'],'restaurant_tables'=>['Mesas','adm.installation.index','tables'],'devices'=>['Dispositivos','adm.installation.index','devices']] as $key=>$card)
    @if(array_key_exists($key,$counts))
    <div class="col-sm-6 col-xl-3"><a class="metric-card" href="{{ route($card[1],$card[2]) }}"><span>{{ $card[0] }}</span><strong>{{ $counts[$key] }}</strong><small>Consultar e gerir →</small></a></div>
    @endif
    @endforeach
</div>
<section class="panel pad mt-4">
    <h2 class="h5">Preparação da instalação</h2>
    <p class="text-secondary">Comece pelos dados do restaurante, configure os salões e mesas e depois organize os acessos da equipa.</p>
    @can('settings.manage')
    <p class="small mb-3">Instalação prevista: 20 mesas, quatro POS, um KDS e duas TVs. Os números acima correspondem aos registos existentes.</p>
    <a href="{{ route('adm.settings') }}" class="btn mainBtn">Configurar restaurante</a>
    @endcan
    @can('audit.read')<a href="{{ route('adm.audit.index') }}" class="btn basic">Consultar auditoria</a>@endcan
</section>
<p class="small text-secondary mt-4">@rehearsal POS, ERP, acesso móvel e TVs funcionam em modo de ensaio. @endrehearsal Impressoras, TVs, rede dos telemóveis e cópias de segurança ainda precisam do ensaio físico no restaurante.</p>
@endsection

