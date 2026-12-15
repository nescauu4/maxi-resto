<form class="filter-bar d-flex flex-wrap gap-2 align-items-end mb-3" method="get" action="{{ $action }}">
<div><label class="form-label small mb-1" for="p-from">De</label><input class="form-control form-control-sm" type="date" id="p-from" name="de" value="{{ $from->toDateString() }}"></div>
<div><label class="form-label small mb-1" for="p-to">Até (inclusive)</label><input class="form-control form-control-sm" type="date" id="p-to" name="ate" value="{{ $to->toDateString() }}"></div>
<button class="btn btn-outline-dark btn-sm">Ver período</button><span class="small text-secondary">Datas em Maputo; o dia final conta por inteiro.</span>
@error('ate')<div class="text-danger small w-100">{{ $message }}</div>@enderror</form>
