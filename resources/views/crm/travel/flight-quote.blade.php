@extends('layouts.crm')

@section('title', 'Prepare flight invoice')
@section('topbar-title', 'Prepare flight invoice')

@section('content')
<div class="crm-page-heading">
    <div><p class="crm-eyebrow">Flight desk · Pending payment</p><h1>Prepare customer invoice</h1><p>Save the customer’s request and assign it to an agent for payment follow-up.</p></div>
    <div class="crm-heading-actions">
        <a class="crm-button crm-button-quiet" href="{{ route('crm.travel.flights.index') }}"><i class="bi bi-arrow-left"></i> Flight desk</a>
        <a class="crm-button crm-button-quiet" href="{{ route('crm.flights.orders.create', $offer) }}">Book directly</a>
    </div>
</div>

<form method="POST" action="{{ route('crm.travel.flights.quote.store', $offer) }}" class="crm-flight-quote-form">@csrf
    <section class="crm-card crm-quote-summary"><div><span class="crm-card-kicker">Validated fare</span><h2>{{ data_get($offer->itinerary, '0.origin') }} → {{ data_get($offer->itinerary, (count($offer->itinerary) - 1).'.destination') }}</h2><p>{{ count($offer->itinerary) }} flight segment(s) · {{ strtoupper(data_get($offer->fare_summary, 'validating_airline', $offer->provider)) }}</p></div><strong>{{ \App\Support\CurrencyMetadata::format($offer->selling_total_minor, $offer->currency) }}</strong></section>
    <section class="crm-card crm-quote-panel"><h2>Customer</h2><label>Invoice customer<select name="customer_id" required><option value="">Select an active customer</option>@foreach($customers as $customer)<option value="{{ $customer->id }}" @selected(old('customer_id') === $customer->id)>{{ $customer->full_name }} · {{ $customer->email }}</option>@endforeach</select></label>@error('customer_id')<p class="crm-field-error">{{ $message }}</p>@enderror</section>
    <section class="crm-card crm-quote-panel"><h2>Passenger details</h2><p>Use the passport spelling. These details are stored for payment follow-up; the supplier is not contacted yet.</p><div class="crm-passenger-grid">@foreach($types as $index => $type)<fieldset><legend>Passenger {{ $index + 1 }} · {{ $type === 'ADT' ? 'Adult' : ($type === 'CNN' ? 'Child' : 'Infant') }}</legend><input type="hidden" name="travellers[{{ $index }}][type]" value="{{ $type }}"><label>Title<select name="travellers[{{ $index }}][title]" required>@foreach(['Mr','Mrs','Ms','Miss','Dr'] as $title)<option value="{{ $title }}" @selected(old("travellers.$index.title") === $title)>{{ $title }}</option>@endforeach</select></label><label>First name<input name="travellers[{{ $index }}][first_name]" value="{{ old("travellers.$index.first_name") }}" required></label><label>Last name<input name="travellers[{{ $index }}][last_name]" value="{{ old("travellers.$index.last_name") }}" required></label><label>Date of birth<input type="date" name="travellers[{{ $index }}][date_of_birth]" value="{{ old("travellers.$index.date_of_birth") }}" required></label><label>Gender<select name="travellers[{{ $index }}][gender]" required><option value="male">Male</option><option value="female">Female</option><option value="unspecified">Unspecified</option></select></label><label>Nationality (2 letters)<input maxlength="2" name="travellers[{{ $index }}][nationality]" value="{{ old("travellers.$index.nationality", 'NG') }}" required></label><label>Passport number<input name="travellers[{{ $index }}][passport_number]" value="{{ old("travellers.$index.passport_number") }}" required></label><label>Passport country<input maxlength="2" name="travellers[{{ $index }}][passport_country]" value="{{ old("travellers.$index.passport_country", 'NG') }}" required></label><label>Passport expiry<input type="date" name="travellers[{{ $index }}][passport_expiry]" value="{{ old("travellers.$index.passport_expiry") }}" required></label></fieldset>@endforeach</div></section>
    <section class="crm-card crm-travel-note"><i class="bi bi-shield-check"></i><div><strong>Safe payment-first workflow</strong><p>Saving creates a pending payment record, assigns an agent and schedules a 30-minute follow-up. Supplier booking begins only after payment is confirmed.</p></div></section>
    <button class="crm-button" type="submit"><i class="bi bi-file-earmark-text"></i> Create pending invoice</button>
</form>
@endsection
