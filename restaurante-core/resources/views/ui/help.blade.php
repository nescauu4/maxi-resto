<x-drawer id="ajuda" title="Ajuda">
    <div class="kMenu">@rehearsal<p>O sistema está em <strong>modo ensaio</strong>: use dados de teste. As faturas saem marcadas «ENSAIO» e não têm valor fiscal. Para começar a sério, o administrador corre no servidor o programa da base limpa.</p>@endrehearsal
    <p>Para vender ou abrir uma mesa, entre no <strong>POS</strong>. A cozinha recebe os pedidos no seu próprio ecrã.</p>
    <p>Se faltar um menu ou uma operação for recusada, a sua conta não tem essa permissão: fale com o gerente ou com o administrador.</p>
    @can('cash.read')<a class="btn" href="{{ route('pos.index') }}">@include('ui.icon', ['name' => 'Monitor'])Ponto de venda</a>@endcan
    @can('kitchen.prepare')<a class="btn" href="{{ route('kds.index') }}">@include('ui.icon', ['name' => 'ChefHat'])Pedidos da cozinha</a>@endcan
    @can('settings.manage')<a class="btn" href="{{ route('adm.diagnosis') }}">@include('ui.icon', ['name' => 'ListChecks'])Diagnóstico do sistema</a>@endcan
    <a class="btn" href="{{ route('password.edit') }}">@include('ui.icon', ['name' => 'LockKeyhole'])Alterar a palavra-passe</a></div>
</x-drawer>
