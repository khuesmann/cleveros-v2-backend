<!DOCTYPE html>
<html><head><title>Admin Login</title></head>
<body>
<form method="POST" action="/admin/login">@csrf
    <input name="email" type="email">
    <input name="password" type="password">
    <button type="submit">Login</button>
</form>
</body></html>
