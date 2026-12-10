{{-- | KB @CerberRus00 - Nexus Invest Team --}}
<x-guest-layout :title="__('aml.register')">
    <form method="POST" action="{{ route('register') }}" class="auth-form">
        @csrf

        <div class="field">
            <label for="name">{{ __('Name') }}</label>
            <input id="name" name="name" type="text" value="{{ old('name') }}" required autofocus autocomplete="name" class="w-full">
            <x-input-error :messages="$errors->get('name')" />
        </div>

        <div class="field">
            <label for="email">{{ __('Email') }}</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="username" class="w-full">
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

        <div class="mt-6 flex items-center justify-between">
            <a class="auth-link" href="{{ route('login') }}">
                {{ __('Already registered?') }}
            </a>
            <button class="button button-primary" type="submit">
                {{ __('Register') }}
            </button>
        </div>
    </form>
</x-guest-layout>
