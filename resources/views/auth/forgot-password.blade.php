<x-guest-layout title="Forgot password" hint="Enter your email. We will send you a link to set a new password.">
    <form method="POST" action="{{ route('password.email') }}">
        @csrf
        <x-auth-field name="email" type="email" label="Email" :value="old('email')" required autofocus autocomplete="username" />
        <button type="submit" class="gate-button">Send link</button>
    </form>
    <p class="gate-foot"><a class="gate-link" href="{{ route('login') }}">Back to login</a></p>
</x-guest-layout>
