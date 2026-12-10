{{-- | KB @CerberRus00 - Nexus Invest Team --}}
<x-guest-layout :title="__('aml.verify_email')">
    <div class="mb-4 text-sm text-muted">
        {{ __('Thanks for signing up! Before getting started, could you verify your email address by clicking on the link we just emailed to you? If you didn\'t receive the email, we will gladly send you another.') }}
    </div>

    @if (session('status') == 'verification-link-sent')
        <div class="mb-4 font-medium text-sm text-teal">
            {{ __('A new verification link has been sent to the email address you provided during registration.') }}
        </div>
    @endif

    <div class="mt-6 flex items-center justify-between">
        @if (Route::has('verification.send'))
            <form method="POST" action="{{ route('verification.send') }}">
                @csrf
                <button class="button button-primary" type="submit">
                    {{ __('Resend Verification Email') }}
                </button>
            </form>
        @endif

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="auth-link">
                {{ __('Log Out') }}
            </button>
        </form>
    </div>
</x-guest-layout>
