{{-- Result of the last operation and validation errors, the same on every screen. --}}
@if(session('status'))<div class="notice good" role="status">@include('ui.icon', ['name' => 'CircleCheck'])<div>{{ session('status') }}</div></div>@endif
@if($errors->any())<div class="notice bad" role="alert">@include('ui.icon', ['name' => 'CircleAlert'])<div><strong>{{ $heading ?? 'Verifique os dados.' }}</strong>@foreach($errors->all() as $error)<span class="d-block">{{ $error }}</span>@endforeach</div></div>@endif
