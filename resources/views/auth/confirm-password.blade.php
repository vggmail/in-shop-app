<x-guest-layout title="Confirm password" hint="Enter your password once more to continue.">
    <form method="POST" action="{{ route('password.confirm') }}">
        @csrf
        <x-auth-field name="password" type="password" label="Password" required autofocus autocomplete="current-password" />
        <button type="submit" class="gate-button">Continue</button>
    </form>
</x-guest-layout>
