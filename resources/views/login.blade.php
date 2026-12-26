<x-page title="Sign in">
<h1>Sign in</h1>
<form class="narrow" method="post" action="{{ route('login') }}">
    @csrf
    <label for="email">Email</label>
    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
    <label for="password">Password</label>
    <input id="password" name="password" type="password" autocomplete="current-password" required>
    @error('email') <p class="error" role="alert">{{ $message }}</p> @enderror
    <button>Sign in</button>
</form>
</x-page>
