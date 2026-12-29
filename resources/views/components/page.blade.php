<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>{{ $title }} · Patungan</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-dvh flex-col">
    <header class="brand"><a href="/" class="inline-flex items-center gap-2">
        <svg width="32" height="32" viewBox="0 0 32 32" fill="none" aria-hidden="true">
            <rect width="32" height="32" rx="10" fill="#00634c"/>
            <path d="M10 24V8h8a6 6 0 010 12h-3" stroke="#daff92" stroke-width="3.5" stroke-linejoin="round"/>
            <circle cx="17" cy="14" r="2" fill="#daff92"/>
        </svg>patungan</a></header>
    {{ $slot }}
    <footer class="mt-auto px-4 py-6 text-center text-sm text-[var(--muted)]">
        © {{ now('Asia/Jakarta')->year }} Obi Pranata
    </footer>
</body>
</html>
