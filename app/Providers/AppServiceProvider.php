<?php

namespace App\Providers;

use App\Models\GeneralSetting;
use App\Support\SocialLinks;
use App\Travel\Contracts\FlightProvider;
use App\Travel\Contracts\HotelProvider;
use App\Travel\Providers\AmadeusHotelProvider;
use App\Travel\Providers\FakeFlightProvider;
use App\Travel\Providers\FakeHotelProvider;
use App\Travel\Providers\TravelApiFlightProvider;
use App\Travel\Providers\TravelApiHotelProvider;
use App\Travel\TravelApi\TravelApiClient;
use App\Travel\TravelApi\TravelApiFlightRevalidationRequestBuilder;
use App\Travel\TravelApi\TravelApiFlightSearchRequestBuilder;
use App\Travel\TravelApi\TravelApiHotelBookingRequestBuilder;
use App\Travel\TravelApi\TravelApiHotelSearchRequestBuilder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(\App\Travel\Amadeus\SandboxClient::class, fn () => new \App\Travel\Amadeus\SandboxClient((array) config('amadeus')));
        $this->app->singleton(\App\Travel\Amadeus\EnterpriseClient::class, fn () => new \App\Travel\Amadeus\EnterpriseClient((array) config('amadeus.production')));
        $this->app->singleton(TravelApiClient::class, fn (): TravelApiClient => new TravelApiClient(
            (array) config('services.travel.travel_api')
        ));
        $this->app->singleton(TravelApiFlightSearchRequestBuilder::class, fn (): TravelApiFlightSearchRequestBuilder => new TravelApiFlightSearchRequestBuilder(
            (array) config('services.travel.travel_api')
        ));
        $this->app->singleton(TravelApiFlightRevalidationRequestBuilder::class, fn (): TravelApiFlightRevalidationRequestBuilder => new TravelApiFlightRevalidationRequestBuilder(
            (array) config('services.travel.travel_api')
        ));
        $this->app->singleton(TravelApiHotelSearchRequestBuilder::class, fn (): TravelApiHotelSearchRequestBuilder => new TravelApiHotelSearchRequestBuilder(
            (array) config('services.travel.travel_api')
        ));
        $this->app->singleton(TravelApiHotelBookingRequestBuilder::class, fn (): TravelApiHotelBookingRequestBuilder => new TravelApiHotelBookingRequestBuilder(
            (array) config('services.travel.travel_api')
        ));

        $this->app->bind(FlightProvider::class, function (): FlightProvider {
            $provider = config('services.travel.flight_provider') ?: config('services.travel.provider');
            if (request()->routeIs('api.v1.flights.search')) {
                $provider = config('services.travel.mobile_flight_provider') ?: $provider;
            }

            // Synthetic inventory exists only for local UI development. Failing
            // loudly in production is safer than presenting fabricated schedules
            // or prices to a customer when deployment configuration is incomplete.
            if ($this->app->environment('production') && in_array($provider, ['fake', 'amadeus_sandbox'], true)) {
                throw new \LogicException('The fake travel provider cannot be used in production.');
            }

            return match ($provider) {
                'fake' => new FakeFlightProvider,
                'amadeus_sandbox' => $this->app->makeWith(\App\Travel\Providers\AmadeusFlightProvider::class, [
                    'client' => $this->app->make(\App\Travel\Amadeus\SandboxClient::class),
                    'provider' => 'amadeus_sandbox',
                ]),
                'amadeus' => $this->app->make(\App\Travel\Providers\AmadeusFlightProvider::class),
                'travel_api' => $this->app->make(TravelApiFlightProvider::class),
                default => throw new \InvalidArgumentException('Unsupported travel integration configured.'),
            };
        });
        $this->app->bind(HotelProvider::class, function (): HotelProvider {
            $provider = config('services.travel.hotel_provider') ?: config('services.travel.provider');

            if ($this->app->environment('production') && $provider === 'fake') {
                throw new \LogicException('The fake travel provider cannot be used in production.');
            }

            return match ($provider) {
                'fake' => new FakeHotelProvider,
                'amadeus' => $this->app->make(AmadeusHotelProvider::class),
                'travel_api' => $this->app->make(TravelApiHotelProvider::class),
                default => throw new \InvalidArgumentException('Unsupported travel integration configured.'),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('layouts.public', function (\Illuminate\View\View $view): void {
            $settings = GeneralSetting::current();
            $view->with('generalSettings', $settings)->with('footerSocialLinks', SocialLinks::forFooter($settings->social_links ?? []));
        });
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip()));
        RateLimiter::for('registration', fn (Request $request) => Limit::perMinute(3)->by($request->ip()));
        RateLimiter::for('visitor-chat', fn (Request $request) => [
            Limit::perMinute(60)->by('session:'.$request->session()->getId()),
            Limit::perMinute(600)->by('ip:'.$request->ip()),
        ]);
        RateLimiter::for('visitor-chat-start', fn (Request $request) => [
            Limit::perMinute(6)->by('session:'.$request->session()->getId()),
            Limit::perMinute(60)->by('ip:'.$request->ip()),
        ]);
        RateLimiter::for('visitor-chat-send', fn (Request $request) => Limit::perMinute(30)->by($request->session()->getId()));
        Paginator::useBootstrapFive();
    }
}
