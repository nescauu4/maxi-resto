<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Ativar TV</title>
<style>
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#14110d;color:#f5f1e8;font-family:"Segoe UI",Roboto,Arial,sans-serif}
main{max-width:640px;padding:32px}
h1{font-size:34px;margin:0 0 12px}
p{font-size:20px;line-height:1.5;color:#d9d0bf}
label{display:block;font-size:20px;margin:24px 0 8px}
input{box-sizing:border-box;width:100%;font-size:22px;padding:14px;border-radius:6px;border:2px solid #6b6050;background:#000;color:#fff}
input:focus{outline:3px solid #f2c14e}
button{margin-top:20px;font-size:22px;padding:14px 28px;border:0;border-radius:6px;background:#f2c14e;color:#14110d;font-weight:700}
.alert{background:#5a1f17;border-left:6px solid #e0644f;padding:12px 16px;font-size:19px}
</style>
</head>
<body>
<main>
<h1>Ativar esta TV</h1>
@if($revoked)<p class="alert" role="alert">A credencial desta TV deixou de ser válida. Introduza a nova credencial emitida no ADM.</p>@endif
@error('tv_secret')<p class="alert" role="alert">{{ $message }}</p>@enderror
<p>Introduza a credencial da TV, emitida em ADM › Dispositivos. Faz-se uma vez: a TV passa a abrir sozinha o seu conteúdo e não dá acesso a mais nada do sistema.</p>
<form method="post" action="{{ route('tv.activate') }}">@csrf
<label for="tv-secret">Credencial da TV</label>
<input type="password" id="tv-secret" name="tv_secret" autocomplete="off" minlength="64" maxlength="64" required>
<button>Ativar</button>
</form>
</main>
</body>
</html>
