<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Ativar TV</title>
<style>
body{margin:0;min-height:100vh;background:#ebf1f6;color:#333;font-family:Roboto,"Segoe UI",Arial,sans-serif}
.cashHeader{height:64px;line-height:64px;background:#06687c;color:#fff;font-size:26px;padding:0 32px}
main{max-width:720px;margin:8vh auto 0;background:#fff;border:1px solid #d9e2eb;border-radius:3px}
h1{font-size:26px;margin:0;padding:20px 32px;border-bottom:1px solid #e7edf3}
.pad{padding:12px 32px 32px}
p{font-size:20px;line-height:1.5;color:#5c6f83}
label{display:block;font-size:19px;margin:24px 0 8px;color:#40566b}
input{box-sizing:border-box;width:100%;font-size:22px;padding:14px;border-radius:3px;border:1px solid #ccd7e2;background:#fff;color:#333}
input:focus{outline:3px solid #54adff}
button{margin-top:20px;font-size:21px;padding:14px 34px;border:0;border-radius:3px;background:#1199f3;color:#fff}
button:focus{outline:4px solid #0e203b}
.alert{background:#ffefef;border:1px solid #eec3c3;color:#a22a2a;border-radius:3px;padding:12px 16px;font-size:19px}
</style>
</head>
<body>
<div class="cashHeader">Menu na TV</div>
<main>
<h1>Ativar esta TV</h1>
<div class="pad">
@if($revoked)<p class="alert" role="alert">A credencial desta TV deixou de ser válida. Introduza a nova credencial emitida na administração.</p>@endif
@error('tv_secret')<p class="alert" role="alert">{{ $message }}</p>@enderror
<p>Introduza a credencial da TV, emitida em Administração › Dispositivos. Faz-se uma vez: a TV passa a abrir sozinha o seu conteúdo e não dá acesso a mais nada do sistema.</p>
<form method="post" action="{{ route('tv.activate') }}">@csrf
<label for="tv-secret">Credencial da TV</label>
<input type="password" id="tv-secret" name="tv_secret" autocomplete="off" minlength="64" maxlength="64" required>
<button>Ativar</button>
</form>
</div>
</main>
</body>
</html>
