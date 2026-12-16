@php
    $displayCurrency = app(\App\Travel\Pricing\DisplayCurrencyResolver::class)->resolve(request());
    $displayCurrencyMeta = \App\Support\CurrencyMetadata::for($displayCurrency);
    $supportedCurrencies = config('travel.currency.supported', ['NGN', 'USD']);
@endphp
<div class="dropdown">
    <button class="admin-currency-control" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Switch display currency">
        <span>{{ $displayCurrencyMeta['flag'] }}</span><strong>{{ $displayCurrency }}</strong><i class="bi bi-chevron-down"></i>
    </button>
    <div class="dropdown-menu dropdown-menu-end currency-switcher-menu p-2">
        <div class="currency-switcher-heading"><strong>Display currency</strong><small>Used for searches and customer prices</small></div>
        @foreach($supportedCurrencies as $currencyCode)
            @php($currencyMeta = \App\Support\CurrencyMetadata::for($currencyCode))
            <form method="POST" action="{{ route('currency.update') }}">
                @csrf
                <input type="hidden" name="currency" value="{{ $currencyCode }}">
                <button class="dropdown-item currency-switcher-option {{ $displayCurrency === $currencyCode ? 'active' : '' }}" type="submit">
                    <span>{{ $currencyMeta['flag'] }}</span><span><strong>{{ $currencyCode }}</strong><small>{{ $currencyMeta['country'] }}</small></span>@if($displayCurrency === $currencyCode)<i class="bi bi-check2"></i>@endif
                </button>
            </form>
        @endforeach
    </div>
</div>
