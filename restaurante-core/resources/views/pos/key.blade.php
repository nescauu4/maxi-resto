@csrf
<input type="hidden" name="command_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
@if(isset($version))<input type="hidden" name="version" value="{{ $version }}">@endif
@if(isset($sessionId))<input type="hidden" name="session_id" value="{{ $sessionId }}">@endif

