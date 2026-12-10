{{-- | KB @CerberRus00 - Nexus Invest Team --}}
<x-guest-layout :title="__('aml.confirm_password')">
    <div class="mb-4 text-sm text-muted">
        {{ __('This is a secure area of the application. Please confirm your password before continuing.') }}
    </div>

    <form method="POST" action="{{ route('password.confirm') }}" class="auth-form">
        @csrf

        <div class="field">
            <label for="password">{{ __('Password') }}</label>
            <input id="password" name="password" type="password" required autocomplete="current-password" class="w-full">
            <x-input-error :messages="$errors->get('password')" />
        </div>

        <button class="button button-primary button-wide" type="submit">
            {{ __('Confirm') }}
        </button>
    </form>
</x-guest-layout>
