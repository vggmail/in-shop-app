<x-guest-layout title="Login" hint="Enter your email and password.">
    <form method="POST" action="{{ route('login') }}">
        @csrf
        <div style="display:none !important;">
            <input type="text" name="honey_pot_field" tabindex="-1" autocomplete="off">
        </div>

        <x-auth-field name="email" type="email" label="Email" :value="old('email')" required autofocus autocomplete="username" />
        <x-auth-field name="password" type="password" label="Password" required autocomplete="current-password" />

        <div class="gate-row">
            <label class="gate-check" for="remember_me">
                <input id="remember_me" type="checkbox" name="remember">
                <span>Stay logged in</span>
            </label>
            <a class="gate-link" href="{{ route('password.request') }}">Forgot password?</a>
        </div>

        <button type="submit" class="gate-button">Log in</button>
    </form>
</x-guest-layout>
