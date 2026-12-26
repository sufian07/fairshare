@props(['title' => null])
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
@unless (config('fairshare.demo'))
<meta name="robots" content="noindex">
@endunless
<title>{{ $title ? "$title · " : '' }}Fairshare</title>
<link rel="icon" href="/icon.svg" type="image/svg+xml">
<link rel="stylesheet" href="/style.css?v={{ filemtime(public_path('style.css')) }}">
</head>
<body>
<x-tools/>
<header class="top">
    <a class="name" href="/">Fairshare</a>
    @if (auth()->check() || config('fairshare.demo'))
    <nav>
        <a href="/">Board</a>
        @auth
        <a href="{{ route('technicians') }}">Technicians</a>
        <form method="post" action="{{ route('logout') }}">@csrf<button class="plain">Sign out</button></form>
        @else
        <a href="{{ route('login') }}">Sign in</a>
        @endauth
    </nav>
    @endif
</header>
<main>
{{ $slot }}
</main>
</body>
</html>
