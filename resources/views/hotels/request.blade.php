@extends('layouts.public')
@section('title', 'Request a room at '.$offer->name)
@section('content')
<section class="booking-page hotel-checkout-page">
    <div class="container public-container">
        <div class="booking-heading">
            <h1>Request a room</h1>
            <p>Our hotel team will confirm availability, price, and payment terms with you.</p>
        </div>
        <div class="row g-4">
            <div class="col-lg-7">
                @if($confirmation = session('hotel_booking_request'))
                    <div class="alert alert-success" role="status">
                        <strong>Request received. Reference {{ $confirmation['reference'] }}</strong>
                        <p class="mb-0">{{ $confirmation['message'] }}</p>
                    </div>
                @else
                    <form class="booking-card" method="POST" action="{{ route('hotels.request', $offer) }}">
                        @csrf
                        <h2 class="h5 mb-3">Lead guest</h2>
                        @if($errors->any())
                            <ul class="alert alert-danger list-unstyled" role="alert">
                                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                            </ul>
                        @endif
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="hotel-request-name">Full name</label>
                                <input class="form-control" id="hotel-request-name" name="full_name" value="{{ old('full_name') }}" maxlength="160" autocomplete="name" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="hotel-request-email">Email</label>
                                <input class="form-control" id="hotel-request-email" name="email" value="{{ old('email') }}" type="email" maxlength="190" autocomplete="email" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="hotel-request-phone">Phone</label>
                                <x-phone-input id="hotel-request-phone" />
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="hotel-request-notes">Special requests <span class="text-muted">(optional)</span></label>
                                <textarea class="form-control" id="hotel-request-notes" name="special_requests" rows="3" maxlength="1000">{{ old('special_requests') }}</textarea>
                            </div>
                        </div>
                        <button class="btn btn-karossy mt-4" type="submit">Send booking request</button>
                    </form>
                @endif
                <a class="btn btn-outline-dark mt-3" href="{{ route('hotels.rooms', $offer) }}">Back to rooms</a>
            </div>
            <aside class="col-lg-5">
                <div class="booking-card">
                    <h2 class="h5">{{ $offer->name }}</h2>
                    <p>{{ $offer->room_name }} · {{ $offer->search->rooms }} {{ str('room')->plural($offer->search->rooms) }}</p>
                    <p>{{ $offer->search->check_in->format('j M Y') }} – {{ $offer->search->check_out->format('j M Y') }}</p>
                    <small class="d-block text-muted">Quoted stay total</small>
                    <strong>{{ \App\Support\CurrencyMetadata::format($total['amount_minor'], $total['currency']) }}</strong>
                </div>
            </aside>
        </div>
    </div>
</section>
@endsection
