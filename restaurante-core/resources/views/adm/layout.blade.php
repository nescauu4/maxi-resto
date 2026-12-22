@extends('layouts.backoffice')
@section('stage')
<div class="heading"><div><h1 id="page-title">@yield('heading')</h1>@hasSection('description')<p>@yield('description')</p>@endif</div><div class="headActions">@yield('actions')</div></div>
@yield('adm-content')
@endsection
