<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Login Operator PDA — PT Kent</title>
<style>*{box-sizing:border-box}body{margin:0;background:#e9edef;color:#203735;font:16px/1.5 Inter,Arial,sans-serif;min-height:100vh;display:grid;place-items:center;padding:20px}main{width:100%;max-width:420px;background:#fafbfc;border-radius:22px;padding:28px}h1{font-size:26px;margin:0 0 8px}p{color:#607674}label{display:block;margin:18px 0 8px}input,button{font:inherit;width:100%;min-height:48px;border-radius:18px;padding:12px 16px}input{border:1px solid #cddad6;background:white}button{border:0;background:#07513d;color:white;margin:24px 0 16px;cursor:pointer}a{color:#07513d}.error{color:#a83c3c}input:focus-visible,button:focus-visible,a:focus-visible{outline:2px solid #07513d;outline-offset:3px}</style>
@include('components.compact-plain-forms')</head>
<body class="kent-plain-forms"><main><h1>Login Operator PDA</h1><p>Gunakan akun pribadi dan PIN 6 digit. PIN diatur oleh Supervisor melalui Users.</p>
@if($errors->any())<p class="error" role="alert">{{ $errors->first() }}</p>@endif
<form method="POST" action="{{ url('cold-storage/pda/login') }}">@csrf
<label for="username">Username</label><input id="username" name="username" autocomplete="username" value="{{ old('username') }}" required autofocus maxlength="255">
<label for="pin">PIN PDA (6 digit)</label><input id="pin" name="pin" type="password" inputmode="numeric" autocomplete="off" pattern="[0-9]{6}" minlength="6" maxlength="6" required>
<button type="submit">Masuk dengan PIN</button></form>
<a href="{{ url('cold-storage/pda/password') }}">Gunakan password</a>
<p>Antrean tersimpan tetap milik operator yang mencatatnya. Login kembali dengan akun yang sama untuk mengirimnya.</p></main></body></html>
