{{-- | KB @CerberRus00 - Nexus Invest Team --}}
<x-guest-layout :title="__('aml.reset_password')">
    <form method="POST" action="{{ route('password.store') }}" class="auth-form">
        @csrf

        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <div class="field">
            <label for="email">{{ __('Email') }}</label>
            <input id="email" name="email" type="email" value="{{ old('email', $request->email) }}" required autofocus autocomplete="username" class="w-full">
            <x-input-error :messages="$errors->get('email')" />
        </div>

        <div class="field">
            <label for="password">{{ __('Password') }}</label>
            <input id="password" name="password" type="password" required autocomplete="new-password" class="w-full">
            <x-input-error :messages="$errors->get('password')" />
        </div>

        <div class="field">
            <label for="password_confirmation">{{ __('Confirm Password') }}</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="w-full">
            <x-input-error :messages="$errors->get('password_confirmation')" />
        </div>

        <button class="button button-primary button-wide mt-4" type="submit">
            {{ __('Reset Password') }}
        </button>
    </form>
</x-guest-layout>
