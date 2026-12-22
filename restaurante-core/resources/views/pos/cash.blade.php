@extends('pos.layout')
@section('heading', 'Caixa')
@section('subheading', 'Terminal '.$terminal->code.' · '.auth()->user()->name.' · '.now('Africa/Maputo')->format('d/m/Y H:i'))
@section('page-actions')
    @if(!$session)<span class="flag grey">Sessão fechada</span>
    @elseif($session->state === 'open')<span class="flag good">Sessão aberta</span>
    @else<span class="flag wait">Em contagem</span>@endif
@endsection
@section('pos-content')
<div class="payLayout">
<div class="column">
@if(!$session)
    <section class="panel">
        <div class="panelTop"><h2>Abrir sessão</h2>@rehearsal<span class="flag wait">Modo ensaio</span>@endrehearsal</div>
        <div class="detailList"><div class="keyline"><span>Operador</span><strong>{{ auth()->user()->name }}</strong></div><div class="keyline"><span>Terminal</span><strong>{{ $terminal->name }} ({{ $terminal->code }})</strong></div></div>
        <div class="pad">
            @can('cash.open.request')
            <form class="editForm" method="post" action="{{ route('pos.command','open') }}">@include('pos.key')
                <label class="cashGiven" for="opening">Fundo inicial (MZN)<input class="form-control" type="text" inputmode="decimal" id="opening" name="opening" placeholder="0,00" required></label>
                @include('pos.approval',['prefix'=>'open'])
                <button class="btn mainBtn">Autorizar e abrir caixa</button>
            </form>
            @else
            <p class="none">O seu acesso não permite abrir sessões.</p>
            @endcan
        </div>
    </section>
@elseif($session->state === 'open')
    @php($incoming = $transfers->filter(fn ($transfer) => $transfer->target_session_id === $session->id && $transfer->state === 'pending')->count())
    <section class="panel">
        <div class="panelTop"><h2>{{ $terminal->name }}</h2>@rehearsal<span class="flag wait">Modo ensaio</span>@endrehearsal</div>
        <div class="detailList">
            <div class="keyline"><span>Operador</span><strong>{{ auth()->user()->name }}</strong></div>
            <div class="keyline"><span>Sessão</span><strong>#{{ $session->id }}</strong></div>
            <div class="keyline"><span>Abertura</span><strong>{{ $session->opened_at->timezone('Africa/Maputo')->format('d/m/Y · H:i') }}</strong></div>
            <div class="keyline"><span>Fundo inicial</span><strong>{{ \App\Support\Money::display($session->opening_cents) }}</strong></div>
            <div class="keyline"><span>Transferências por aceitar</span><strong>{{ $incoming }}</strong></div>
        </div>
        <div class="pad inline">@if($drawer)<button type="button" class="btn basic" data-open="gaveta">@include('ui.icon', ['name' => 'Wallet'])Abrir gaveta</button>@endif<button type="button" class="btn basic" data-open="contagem">@include('ui.icon', ['name' => 'Calculator'])Fecho da sessão</button></div>
    </section>
    <section class="panel">
        <div class="panelTop"><h2>Sangria ou suprimento</h2></div>
        <div class="pad">
            <form class="editForm" method="post" action="{{ route('pos.command','move') }}">@include('pos.key',['version'=>$session->version,'sessionId'=>$session->id])
                <div class="pair"><label for="kind">Tipo de movimento<select class="form-select" name="kind" id="kind"><option value="supply">Suprimento · entrada</option><option value="withdrawal">Sangria · saída</option></select></label>
                <label for="amount">Montante (MZN)<input class="form-control" type="text" inputmode="decimal" name="amount" id="amount" required></label></div>
                @include('pos.approval',['prefix'=>'move'])
                <button class="btn mainBtn">Autorizar movimento</button>
            </form>
        </div>
    </section>
@elseif($session->counted_cents === null)
    <section class="panel">
        <div class="panelTop"><h2>Contagem cega · sessão #{{ $session->id }}</h2></div>
        <div class="pad">
            <form class="editForm" method="post" action="{{ route('pos.command','submit-count') }}">@include('pos.key',['version'=>$session->version,'sessionId'=>$session->id])
                <p>Conte o dinheiro físico. O valor calculado pelo sistema só aparece depois de submeter.</p>
                <label class="cashGiven" for="counted">Total contado (MZN)<input class="form-control" inputmode="decimal" id="counted" name="counted" required></label>
                <button class="btn mainBtn">Submeter contagem</button>
            </form>
        </div>
    </section>
@else
    <section class="panel">
        <div class="panelTop"><h2>Conferência do gerente · sessão #{{ $session->id }}</h2></div>
        <div class="detailList">
            <div class="keyline"><span>Contado</span><strong>{{ \App\Support\Money::display($session->counted_cents) }}</strong></div>
            <div class="keyline"><span>Esperado</span><strong>{{ \App\Support\Money::display($session->expected_cents) }}</strong></div>
        </div>
        <div class="due"><div class="keyline"><span>Diferença</span><strong>{{ \App\Support\Money::display($session->difference_cents) }}</strong></div></div>
        <div class="pad">
            <h3>Digitais pendentes ou em divergência</h3>
            @forelse($pending as $payment)<p><a href="{{ route('pos.sales.show',$payment->sale_id) }}">Venda #{{ $payment->sale_id }}</a> · {{ \App\Support\Money::display($payment->amount_cents) }} · {{ __('pos.'.$payment->state) }}</p>@empty @if($deposits->isEmpty())<p class="none">Sem pendências.</p>@endif @endforelse
            @foreach($deposits as $deposit)<p><a href="{{ route('pos.b2b.show',$deposit->b2b_order_id) }}">Sinal B2B ENC-{{ $deposit->b2b_order_id }}</a> · {{ __('pos.'.$deposit->method) }} · {{ \App\Support\Money::display($deposit->amount_cents) }} · por confirmar</p>@endforeach
            <form class="editForm" method="post" action="{{ route('pos.command','close') }}">@include('pos.key',['version'=>$session->version,'sessionId'=>$session->id])
                @foreach($refunds as $refund)<p>Reembolso #{{ $refund->id }} pendente · {{ \App\Support\Money::display($refund->amount_cents) }} · <a href="{{ route('pos.sales.show',$refund->sale_id) }}">Venda #{{ $refund->sale_id }}</a></p>@endforeach
                @if($pending->isNotEmpty() || $refunds->isNotEmpty() || $deposits->isNotEmpty())<label class="toggleField"><input class="form-check-input" type="checkbox" name="accept_pending" value="1" required>O gerente aceita estas pendências e reembolsos para reconciliação posterior.</label>@endif
                @include('pos.approval',['prefix'=>'close'])
                <button class="btn mainBtn">Autorizar fecho definitivo</button>
            </form>
            <details class="fold"><summary>@include('ui.icon', ['name' => 'RotateCcw'])Rejeitar esta contagem e contar novamente</summary><form class="editForm" method="post" action="{{ route('pos.command','recount') }}">@include('pos.key',['version'=>$session->version,'sessionId'=>$session->id])@include('pos.approval',['prefix'=>'recount'])<button class="btn basic">Autorizar recontagem</button></form></details>
        </div>
    </section>
@endif
</div>
{{-- Hidden while the count is blind: the sales list would hint at the expected amount. --}}
@if(! $session || $session->state === 'open' || $session->counted_cents !== null)
<div class="column">
    <section class="panel">
        <div class="panelTop"><h2>Últimas vendas</h2><a class="next" href="{{ route('pos.index') }}">@include('ui.icon', ['name' => 'ArrowRight'])<span>Ver todas</span></a></div>
        <div class="tableBox"><table class="table gridTable">
            <thead><tr><th scope="col">Venda</th><th scope="col">Hora</th><th scope="col">Total</th><th scope="col">Estado</th></tr></thead>
            <tbody>
            @forelse($sales as $sale)
            <tr><td><a href="{{ route('pos.sales.show',$sale) }}">#{{ $sale->id }}</a></td><td>{{ $sale->confirmed_at?->timezone('Africa/Maputo')->format('H:i') }}</td><td><strong>{{ \App\Support\Money::display($sale->netTotal()) }}</strong></td>
                <td>@if($sale->credit() > 0)<span class="flag blue">Crédito a devolver</span>@elseif($sale->balance() === 0)<span class="flag good">Liquidada</span>@else<span class="flag wait">Por liquidar</span>@endif</td></tr>
            @empty
            <tr><td colspan="4" class="text-center text-secondary py-5">Ainda não há vendas.</td></tr>
            @endforelse
            </tbody></table></div>
    </section>
    @if($session?->state === 'open')@include('pos.cash-transfers')@endif
</div>
@endif
</div>
@if($session?->state === 'open')
@if($drawer)<x-drawer id="gaveta" title="Abrir gaveta">
    <form class="editForm" method="post" action="{{ route('pos.command','drawer') }}">@include('pos.key',['version'=>$session->version,'sessionId'=>$session->id])
        <p>A gaveta já abre sozinha quando recebe ou entrega dinheiro. Use isto só para dar troco ou conferir notas: não muda o saldo e fica registado.</p>
        @include('pos.approval',['prefix'=>'drawer','reasonLabel'=>'Motivo'])
        <button class="btn mainBtn">Autorizar e abrir</button>
    </form>
</x-drawer>@endif
<x-drawer id="contagem" title="Fecho da sessão">
    <form class="editForm" method="post" action="{{ route('pos.command','count') }}">@include('pos.key',['version'=>$session->version,'sessionId'=>$session->id])
        <p>A contagem bloqueia novos movimentos em dinheiro nesta sessão. Conte o dinheiro físico antes de consultar o valor calculado pelo sistema.</p>
        <button class="btn mainBtn">@include('ui.icon', ['name' => 'Calculator'])Iniciar contagem cega</button>
    </form>
</x-drawer>
@endif
@endsection
