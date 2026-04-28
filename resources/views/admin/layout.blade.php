<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>CleverOS Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.9/dist/cdn.min.js"></script>
</head>
<body class="bg-slate-100 min-h-screen">
    <nav class="bg-slate-800 h-10 flex items-center px-4 gap-4">
        <span class="text-white font-bold text-sm">⚡ CleverOS Admin</span>
        <a href="/admin" class="text-slate-400 hover:text-white text-sm transition-colors ml-4">Tenants</a>
        <div class="ml-auto flex items-center gap-4">
            <span class="text-slate-400 text-xs">{{ Auth::guard('admin')->user()?->email }}</span>
            <form method="POST" action="/admin/logout" class="inline">
                @csrf
                <button type="submit"
                    class="text-slate-400 hover:text-white text-xs transition-colors">
                    Logout
                </button>
            </form>
        </div>
    </nav>

    <main class="p-6">
        @yield('content')
    </main>
</body>
</html>
