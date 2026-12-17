{{-- | KB @CerberRus00 - Nexus Invest Team --}}
<nav x-data="{ open: false }" class="nav-ink sticky top-0 z-30 border-b border-line bg-ink/80 backdrop-blur-md">
    <div class="page">
        <div class="flex justify-between h-16">
            <div class="flex min-w-0">
                <div class="shrink-0 flex items-center">
                    <a href="{{ route('dashboard') }}" class="flex items-center" aria-label="GANIMED AML">
                        <x-application-logo inverse />
                    </a>
                </div>
                <div class="hidden sm:flex sm:items-stretch sm:ms-8 gap-6">
                    <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                        {{ __('aml.dashboard') }}
                    </x-nav-link>
                    <x-nav-link :href="route('checks.index')" :active="request()->routeIs('checks.index', 'checks.export')">
                        {{ __('aml.history') }}
                    </x-nav-link>
                    <x-nav-link :href="route('cases.index')" :active="request()->routeIs('cases.*')">
                        {{ __('aml.cases') }}
                    </x-nav-link>
                    <x-nav-link :href="route('watch.index')" :active="request()->routeIs('watch.*')">
                        {{ __('aml.watchlist') }}
                    </x-nav-link>
                    <x-nav-link :href="route('tokens.index')" :active="request()->routeIs('tokens.*')">
                        {{ __('aml.api') }}
                    </x-nav-link>
                    <x-nav-link :href="route('guide')" :active="request()->routeIs('guide')">
                        {{ __('aml.guide') }}
                    </x-nav-link>
                    @if (auth()->user()->is_admin)
                        <x-nav-link :href="route('users.index')" :active="request()->routeIs('users.*')">
                            {{ __('aml.users') }}
                        </x-nav-link>
                    @endif
                </div>
            </div>

            <div class="hidden sm:flex sm:items-center sm:ms-6 gap-3">
                <a href="{{ route('checks.create') }}" class="inline-flex items-center rounded-md bg-lime px-3 py-1.5 text-sm font-semibold text-ink transition hover:bg-lime-hover {{ request()->routeIs('checks.create') ? 'ring-1 ring-lime' : '' }}">
                    {{ __('aml.new_check') }}
                </a>
                <div class="locale-switch" role="group" aria-label="{{ __('aml.language') }}">
                    <a href="{{ route('locale.switch', 'ru') }}" @aria-current="app()->getLocale() === 'ru' ? 'true' : 'false'">RU</a>
                    <a href="{{ route('locale.switch', 'en') }}" @aria-current="app()->getLocale() === 'en' ? 'true' : 'false'">EN</a>
                </div>
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        @php
                            $navName = Auth::user()->name;
                            $navInitials = collect(explode(' ', trim($navName)))
                                ->filter()
                                ->map(fn ($part) => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($part, 0, 1)))
                                ->take(2)
                                ->implode('');
                        @endphp
                        <button type="button" class="inline-flex items-center gap-2 rounded-full border border-line bg-white/5 py-1 ps-1 pe-3 text-sm font-semibold text-mist transition hover:border-line2 hover:bg-white/10">
                            <span class="flex h-8 w-8 items-center justify-center rounded-full bg-gradient-to-br from-teal to-purple text-xs font-bold text-white" aria-hidden="true">{{ $navInitials }}</span>
                            <span class="hidden text-left sm:block">
                                <span class="block max-w-[9rem] truncate">{{ $navName }}</span>
                                <span class="block text-[11px] font-medium text-muted">{{ Auth::user()->is_admin ? __('aml.admin') : __('aml.operator') }}</span>
                            </span>
                            <svg class="h-4 w-4 fill-current text-muted" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" aria-hidden="true">
                                <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                            </svg>
                        </button>
                    </x-slot>
                    <x-slot name="content">
                        <x-dropdown-link :href="route('profile.edit')">{{ __('aml.profile') }}</x-dropdown-link>
                        <x-dropdown-link :href="route('activity.index')">{{ __('aml.activity') }}</x-dropdown-link>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">
                                {{ __('aml.log_out') }}
                            </x-dropdown-link>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>

            <div class="-me-2 flex items-center gap-2 sm:hidden">
                <a href="{{ route('checks.create') }}" class="inline-flex items-center rounded-md bg-lime px-2.5 py-1 text-xs font-semibold text-ink">{{ __('aml.new_check_short') }}</a>
                <button type="button" @click="open = ! open" class="inline-flex items-center justify-center p-2 text-white/70 hover:text-white" :aria-expanded="open.toString()">
                    <span class="sr-only">{{ __('aml.menu') }}</span>
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <div :class="{'block': open, 'hidden': ! open}" class="hidden border-t border-line bg-charcoal sm:hidden">
        <div class="space-y-1 px-2 py-2">
            <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">{{ __('aml.dashboard') }}</x-responsive-nav-link>
            <x-responsive-nav-link :href="route('checks.index')" :active="request()->routeIs('checks.index')">{{ __('aml.history') }}</x-responsive-nav-link>
            <x-responsive-nav-link :href="route('cases.index')" :active="request()->routeIs('cases.*')">{{ __('aml.cases') }}</x-responsive-nav-link>
            <x-responsive-nav-link :href="route('watch.index')" :active="request()->routeIs('watch.*')">{{ __('aml.watchlist') }}</x-responsive-nav-link>
            <x-responsive-nav-link :href="route('profile.edit')" :active="request()->routeIs('profile.*')">{{ __('aml.profile') }}</x-responsive-nav-link>
            <x-responsive-nav-link :href="route('activity.index')" :active="request()->routeIs('activity.*')">{{ __('aml.activity') }}</x-responsive-nav-link>
            <x-responsive-nav-link :href="route('tokens.index')" :active="request()->routeIs('tokens.*')">{{ __('aml.api') }}</x-responsive-nav-link>
            <x-responsive-nav-link :href="route('guide')" :active="request()->routeIs('guide')">{{ __('aml.guide') }}</x-responsive-nav-link>
            @if (auth()->user()->is_admin)
                <x-responsive-nav-link :href="route('users.index')" :active="request()->routeIs('users.*')">{{ __('aml.users') }}</x-responsive-nav-link>
            @endif
            <div class="px-3 py-2 flex items-center justify-between">
                <div class="locale-switch">
                    <a href="{{ route('locale.switch', 'ru') }}" @aria-current="app()->getLocale() === 'ru' ? 'true' : 'false'">RU</a>
                    <a href="{{ route('locale.switch', 'en') }}" @aria-current="app()->getLocale() === 'en' ? 'true' : 'false'">EN</a>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="text-sm font-semibold text-muted3 hover:text-mist">{{ __('aml.log_out') }}</button>
                </form>
            </div>
        </div>
    </div>
</nav>
