<aside class="charter-ad {{ $class }}" aria-label="Charter flights in Nigeria" @if($mobile ?? false) data-hotel-mobile-ad @endif>
    <a href="tel:{{ config('travel.charter.phone') }}">
        <img src="{{ asset('images/ads/charter-private-jet-traveller.jpg') }}" alt="" width="2006" height="784" loading="lazy">
        <h3>Do you want to charter a flight in Nigeria?</h3>
        <span class="charter-ad-contact">Contact us</span>
        <span class="charter-ad-phone">{{ config('travel.charter.phone_label') }}</span>
    </a>
</aside>
