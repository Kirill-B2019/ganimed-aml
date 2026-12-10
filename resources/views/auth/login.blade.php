{{-- | KB @CerberRus00 - Nexus Invest Team --}}
<x-guest-layout :title="__('aml.log_in')">
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="auth-form">
        @csrf

        <div class="field">
            <label for="email">{{ __('aml.email') }}</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}"
                   autocomplete="username" required autofocus
                   @class(['is-invalid' => $errors->has('email')])>
            <x-input-error :messages="$errors->get('email')" />
        </div>

        <div class="field">
            <label for="password">{{ __('aml.password') }}</label>
            <input id="password" name="password" type="password"
                   autocomplete="current-password" required
                   @class(['is-invalid' => $errors->has('password')])>
            <x-input-error :messages="$errors->get('password')" />
        </div>

        <label for="remember_me" class="remember-row">
            <input id="remember_me" type="checkbox" name="remember" class="remember-check">
            <span class="remember-text">{{ __('aml.remember_me') }}</span>
        </label>

        <button class="button button-primary button-wide" type="submit">
            {{ __('aml.log_in') }} <span aria-hidden="true">→</span>
        </button>
    </form>
</x-guest-layout>
