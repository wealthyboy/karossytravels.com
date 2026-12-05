@extends('layouts.public')

@section('title', data_get($booking->details, 'fulfilment') === 'local_request' ? 'Flight request saved' : 'Booking confirmed')

@section('content')
@if(data_get($booking->details, 'fulfilment') === 'local_request')
    <section class="container py-5">
        <h1>Flight request saved</h1>
        <p>Your Karossy reference: <strong>{{ $order->reference }}</strong></p>
        <p>No seat is reserved and no airline PNR or ticket has been issued. Fare and availability must be checked again before payment.</p>
        <p>Our team will review your request and help with the next steps.</p>
    </section>
@else
    @include('checkout._confirmation', ['order' => $order, 'booking' => $booking])
@endif
@endsection

@push('scripts')
<script>
document.querySelector('[data-copy-reference]')?.addEventListener('click', async event => {
    const value = document.querySelector('[data-copy-value]')?.textContent.trim();
    if (!value) return;
    await navigator.clipboard.writeText(value);
    event.currentTarget.innerHTML = '<i class="bi bi-check-lg"></i><span>Copied</span>';
});
</script>
@endpush
