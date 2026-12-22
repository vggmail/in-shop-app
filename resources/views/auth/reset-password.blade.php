<x-guest-layout title="Set a new password">
    <form method="POST" action="{{ route('password.store') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <x-auth-field name="email" type="email" label="Email" :value="old('email', $request->email)" required autofocus autocomplete="username" />
        <x-auth-field name="password" type="password" label="New password" required autocomplete="new-password" />
        <x-auth-field name="password_confirmation" type="password" label="New password again" required autocomplete="new-password" />

        <button type="submit" class="gate-button">Save password</button>
    </form>
</x-guest-layout>
