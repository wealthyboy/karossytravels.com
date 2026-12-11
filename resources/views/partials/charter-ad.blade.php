<aside class="charter-ad {{ $class }}" aria-label="Charter flights" @if($mobile ?? false) data-hotel-mobile-ad @endif>
    <a href="mailto:{{ config('travel.charter.email') }}">
        <img src="{{ asset('images/ads/charter-private-jet-traveller.jpg') }}" alt="" width="2006" height="784" loading="lazy">
        <h3>Do you want to charter a flight?</h3>
        <span class="charter-ad-contact">Contact us</span>
        <span class="charter-ad-email">{{ config('travel.charter.email') }}</span>
    </a>
</aside>
