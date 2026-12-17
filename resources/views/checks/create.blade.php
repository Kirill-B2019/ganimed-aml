{{-- | KB @CerberRus00 - Nexus Invest Team --}}
<x-app-layout :title="__('aml.new_check')">
    <x-slot name="header">
        <h1 class="text-2xl font-semibold tracking-tight text-mist">{{ __('aml.new_check') }}</h1>
    </x-slot>

    @php
        $tabs = [
            'address' => ['label' => 'aml.tab_address', 'hint' => 'aml.tab_hint_address'],
            'token' => ['label' => 'aml.tab_token', 'hint' => 'aml.tab_hint_token'],
            'phishing' => ['label' => 'aml.tab_phishing', 'hint' => 'aml.tab_hint_phishing'],
            'dapp' => ['label' => 'aml.tab_dapp', 'hint' => 'aml.tab_hint_dapp'],
        ];
        $cases = $cases ?? collect();
    @endphp

    <div class="py-8">
        <div class="page">
            <div class="max-w-3xl">
            <div class="flex border-b border-line overflow-x-auto" role="tablist">
                @foreach ($tabs as $key => $meta)
                    <a href="{{ route('checks.create', ['tab' => $key]) }}"
                       role="tab"
                       aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                       class="px-4 py-3 text-sm font-semibold whitespace-nowrap transition {{ $tab === $key ? 'border-b-2 border-lime text-lime' : 'text-muted hover:text-mist' }}">
                        {{ __($meta['label']) }}
                    </a>
                @endforeach
            </div>

            <p class="mt-4 text-sm leading-6 text-muted">{{ __($tabs[$tab]['hint'] ?? $tabs['address']['hint']) }}</p>
            <p class="mt-2 text-xs leading-5 text-muted">{{ __('aml.duplicate_check_hint') }}</p>

            <div class="mt-5 max-w-xl ui-panel">
                @if ($tab === 'address')
                    <form
                        method="POST"
                        action="{{ route('checks.address') }}"
                        class="space-y-4"
                        data-processing
                        x-data="{ deep: false }"
                        :action="deep ? @js(route('checks.scan')) : @js(route('checks.address'))"
                    >
                        @csrf
                        <div>
                            <x-input-label for="address" :value="__('aml.address')" />
                            <x-text-input id="address" name="address" class="mt-1 block w-full font-mono" :value="old('address', request('address'))" :placeholder="__('aml.address_placeholder')" required autofocus autocomplete="off" spellcheck="false" />
                            <x-input-error class="mt-2" :messages="$errors->get('address')" />
                        </div>
                        <div>
                            <x-input-label for="addresses" :value="__('aml.batch_addresses')" />
                            <textarea id="addresses" name="addresses" rows="4" class="ui-input mt-1 font-mono" placeholder="T…">{{ old('addresses') }}</textarea>
                            <p class="mt-1 text-xs text-muted">{{ __('aml.batch_hint') }}</p>
                        </div>
                        <div>
                            <label class="flex items-start gap-2 text-sm">
                                <input type="checkbox" name="deep" value="1" class="mt-0.5 h-4 w-4 accent-lime" x-model="deep">
                                <span>{{ __('aml.deep_window') }}</span>
                            </label>
                            <p class="mt-1 text-xs text-muted">{{ __('aml.deep_window_hint') }}</p>
                        </div>
                        @include('checks.partials.case-select')
                        <div>
                            <x-input-label for="chain_id" :value="__('aml.chain')" />
                            <select id="chain_id" name="chain_id" class="ui-select mt-1 block w-full">
                                @foreach (config('goplus.chains') as $chainKey => $chainLabel)
                                    <option value="{{ $chainKey }}" @selected(old('chain_id', request('chain_id', 'tron')) === $chainKey)>{{ $chainLabel }}</option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-muted">{{ __('aml.chain_hint') }}</p>
                        </div>
                        <x-primary-button data-processing-label="{{ __('aml.processing_submitted') }}">{{ __('aml.run_check') }}</x-primary-button>
                    </form>
                @elseif ($tab === 'token')
                    <form method="POST" action="{{ route('checks.token') }}" class="space-y-4" data-processing>
                        @csrf
                        <div>
                            <x-input-label for="contract" :value="__('aml.contract')" />
                            <x-text-input id="contract" name="contract" class="mt-1 block w-full font-mono" :value="old('contract')" :placeholder="__('aml.contract_placeholder')" required autofocus autocomplete="off" spellcheck="false" />
                            <x-input-error class="mt-2" :messages="$errors->get('contract')" />
                        </div>
                        @include('checks.partials.case-select')
                        <div>
                            <x-input-label for="token_chain_id" :value="__('aml.chain')" />
                            <select id="token_chain_id" name="chain_id" class="ui-select mt-1 block w-full">
                                @foreach (array_diff(array_keys(config('goplus.chains')), (array) config('goplus.unsupported_chains', [])) as $chainKey)
                                    <option value="{{ $chainKey }}" @selected(old('chain_id', request('chain_id', 'tron')) === $chainKey)>{{ config('goplus.chains.'.$chainKey) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <x-primary-button data-processing-label="{{ __('aml.processing_submitted') }}">{{ __('aml.run_check') }}</x-primary-button>
                    </form>
                @else
                    <form method="POST" action="{{ $tab === 'phishing' ? route('checks.phishing') : route('checks.dapp') }}" class="space-y-4" data-processing>
                        @csrf
                        <div>
                            <x-input-label for="url" :value="__('aml.url')" />
                            <x-text-input id="url" name="url" class="mt-1 block w-full" :value="old('url')" :placeholder="__('aml.url_placeholder')" required autofocus autocomplete="off" spellcheck="false" />
                            <x-input-error class="mt-2" :messages="$errors->get('url')" />
                        </div>
                        @include('checks.partials.case-select')
                        <x-primary-button data-processing-label="{{ __('aml.processing_submitted') }}">{{ __('aml.run_check') }}</x-primary-button>
                    </form>
                @endif
            </div>
            </div>
        </div>
    </div>
</x-app-layout>
