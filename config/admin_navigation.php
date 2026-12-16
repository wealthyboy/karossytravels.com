<?php

return [
    ['label' => 'Dashboard', 'slug' => 'dashboard', 'icon' => 'bi-speedometer2', 'permission' => 'dashboard.view', 'route' => 'admin.dashboard'],
    ['label' => 'Holiday Packages', 'slug' => 'holidays', 'icon' => 'bi-sun-fill', 'permission' => 'services.manage', 'route' => 'admin.holidays.index', 'active' => 'admin.holidays.*'],
    ['label' => 'Customers', 'slug' => 'customers', 'icon' => 'bi-people-fill', 'permission' => 'customers.view', 'route' => 'admin.customers.index', 'active' => 'admin.customers.*'],
    ['label' => 'Bookings', 'slug' => 'bookings', 'icon' => 'bi-receipt-cutoff', 'permission' => 'bookings.view', 'description' => 'A unified view of every booking.', 'items' => [
        ['label' => 'All Bookings', 'slug' => 'all', 'route' => 'admin.bookings.index'],
        ['label' => 'Flight Bookings', 'slug' => 'flights', 'route' => 'admin.bookings.flights'],
        ['label' => 'Hotel Bookings', 'slug' => 'hotels', 'route' => 'admin.bookings.hotels'],
        ['label' => 'Visa Bookings', 'slug' => 'visas', 'route' => 'admin.bookings.visas'],
        ['label' => 'Source Attribution', 'slug' => 'sources'],
    ]],
    ['label' => 'B2B & B2C', 'slug' => 'channels', 'icon' => 'bi-briefcase', 'permission' => 'offers.view', 'items' => [
        ['label' => 'B2B Offers', 'slug' => 'b2b', 'route' => 'admin.offers.b2b'],
        ['label' => 'B2C Offers', 'slug' => 'b2c', 'route' => 'admin.offers.b2c'],
    ]],
    ['label' => 'Analytics', 'slug' => 'analytics', 'icon' => 'bi-graph-up-arrow', 'permission' => 'analytics.view', 'items' => [
        ['label' => 'Executive Overview', 'slug' => 'overview', 'route' => 'admin.analytics.index'],
        ['label' => 'Revenue & Profit', 'slug' => 'revenue-profit'],
        ['label' => 'Booking Performance', 'slug' => 'bookings'],
        ['label' => 'Search & Conversion', 'slug' => 'search-conversion'],
        ['label' => 'Routes & Destinations', 'slug' => 'routes-destinations'],
        ['label' => 'Airline Performance', 'slug' => 'airlines'],
        ['label' => 'Hotel Performance', 'slug' => 'hotels'],
        ['label' => 'Customer Retention', 'slug' => 'customers'],
        ['label' => 'Channel Attribution', 'slug' => 'channels'],
        ['label' => 'API Health', 'slug' => 'api-health'],
        ['label' => 'Ticketing Operations', 'slug' => 'ticketing'],
        ['label' => 'Event Stream', 'slug' => 'events', 'route' => 'admin.analytics.events.index', 'active' => 'admin.analytics.events.*'],
    ]],
    ['label' => 'Providers', 'slug' => 'providers', 'icon' => 'bi-globe2', 'permission' => 'integrations.view', 'items' => [
        ['label' => 'Travel supplier', 'slug' => 'sabre', 'route' => 'admin.providers.sabre', 'active' => 'admin.providers.*'],
    ]],
    ['label' => 'Pricing', 'slug' => 'pricing', 'icon' => 'bi-cash-coin', 'permission' => 'offers.manage', 'items' => [
        ['label' => 'Flight Pricing', 'slug' => 'airline-markups', 'route' => 'admin.pricing.edit', 'route_parameters' => ['product' => 'airline']], ['label' => 'Flight Deals', 'slug' => 'flight-deals', 'route' => 'admin.flight-deals.index', 'active' => 'admin.flight-deals.*'], ['label' => 'Hotel Pricing', 'slug' => 'hotel-markups', 'route' => 'admin.pricing.edit', 'route_parameters' => ['product' => 'hotel']],
    ]],
    ['label' => 'Content', 'slug' => 'content', 'icon' => 'bi-layout-text-window-reverse', 'permission' => 'services.manage', 'items' => [
        ['label' => 'Homepage', 'slug' => 'homepage'], ['label' => 'Destinations', 'slug' => 'destinations'], ['label' => 'Travel Guides', 'slug' => 'travel-guides'], ['label' => 'Blog', 'slug' => 'blog'], ['label' => 'Banners', 'slug' => 'banners'], ['label' => 'FAQs', 'slug' => 'faqs'], ['label' => 'Testimonials', 'slug' => 'testimonials'],
    ]],
    ['label' => 'Marketing', 'slug' => 'marketing', 'icon' => 'bi-megaphone-fill', 'permission' => 'offers.manage', 'items' => [
        ['label' => 'Coupons', 'slug' => 'coupons'], ['label' => 'Push Notifications', 'slug' => 'push-notifications'], ['label' => 'Abandoned Bookings', 'slug' => 'abandoned-bookings'],
    ]],
    ['label' => 'Users', 'slug' => 'users', 'icon' => 'bi-person-badge-fill', 'permission' => 'team.manage', 'items' => [
        ['label' => 'Accounts', 'slug' => 'accounts', 'route' => 'admin.users.index', 'active' => 'admin.users.*'], ['label' => 'Roles', 'slug' => 'roles', 'route' => 'admin.roles.index', 'active' => 'admin.roles.*'], ['label' => 'Permissions', 'slug' => 'permissions', 'route' => 'admin.permissions.index', 'active' => 'admin.permissions.*'], ['label' => 'Audit Logs', 'slug' => 'audit-logs'],
    ]],
    ['label' => 'Settings', 'slug' => 'settings', 'icon' => 'bi-gear-fill', 'permission' => 'settings.manage', 'items' => [
        ['label' => 'General Settings', 'slug' => 'general', 'route' => 'admin.settings.general.edit', 'active' => 'admin.settings.general.*'],
        ['label' => 'Currency', 'slug' => 'currency', 'route' => 'admin.settings.currency.edit'], ['label' => 'Book on Hold', 'slug' => 'booking-hold', 'route' => 'admin.settings.booking-hold.edit'], ['label' => 'Hotel Settings', 'slug' => 'hotel-settings', 'route' => 'admin.settings.hotel-booking.edit'], ['label' => 'Email', 'slug' => 'email'],
    ]],
    // Logs removed per recent decision
];
