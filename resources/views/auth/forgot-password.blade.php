{{-- | KB @CerberRus00 - Nexus Invest Team --}}
<x-guest-layout :title="__('aml.password_reset_link')">
    <div class="mb-4 text-sm text-muted">
        {{ __('Forgot your password? No problem. Just let us know your email address and we will email you a password reset link that will allow you to choose a new one.') }}
    </div>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}" class="auth-form">
        @csrf

        <div class="field">
            <label for="email">{{ __('Email') }}</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                   class="w-full">
            <x-input-error :messages="$errors->get('email')" />
        </div>

        <button class="button button-primary button-wide" type="submit">
            {{ __('Email Password Reset Link') }}
        </button>
    </form>
</x-guest-layout>
