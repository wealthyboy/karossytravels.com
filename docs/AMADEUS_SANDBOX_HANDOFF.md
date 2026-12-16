# Amadeus sandbox integration

Verified 5 December 2026 from the isolated working copy. Live website is unchanged.

- Enterprise sandbox OAuth: successful (HTTP 200).
- LOS–LHR, 20 January 2027, one adult, NGN: three offers returned.
- Flight Offers Price: one offer validated.
- Flight Create Orders: synthetic passenger PNR created after adding required contact address. Test order response is private under storage/app/amadeus-sandbox/create-response.json.
- Flight Order Issue: HTTP 400, error 9112, ENTRY NOT AUTHORISED. No ticket issued. Office/user ticketing authority must be resolved with Amadeus; do not retry issuance blindly.
- Laravel SandboxClient independently verified search (3 offers) and price (1 offer).
- Targeted tests: 9 tests, 29 assertions passed.

Book on hold is a local request only, with no supplier PNR, inventory reservation or ticket. LocalFlightHoldService creates a Karossy reference and CRM assignment/activity. Reminder cadence, wording and expiry remain unconfigured pending business rules. These services are not yet wired to checkout.

SandboxClient is hard-limited to the Enterprise test host. It does not retry booking/issuance writes or expose response bodies in errors. Credentials are private in .env.amadeus-sandbox (mode 0600), ignored by Git. API responses are ignored. Never copy them to source control.

Remaining: map Enterprise search offers to the existing normalized itinerary and pricing pipeline; retain raw offers privately for revalidation; integrate payment-confirmed PNR creation and recovery; connect local holds to checkout and reprice before payment; reconcile ticket responses; resolve ticketing authority; verify CRM/UI end to end before deployment.

Official references: Enterprise REST implementation guide https://developers.amadeus.com/enterprise/technical-doc/read/10049 ; Search https://developers.amadeus.com/functional-doc-rest/62/v/1.0 ; Price https://developers.amadeus.com/functional-doc-rest/49/v/1.17 ; Create https://developers.amadeus.com/functional-doc-rest/54/v/1.19 ; Issue https://developers.amadeus.com/functional-doc-rest/89/v/1.10 . Downloaded schemas are stored under app/Travel/Amadeus.

## Search and local checkout integration
AmadeusSandboxFlightProvider and SearchRequestBuilder now feed the existing FlightSearchService. OfferMapper converts two-decimal supported currencies exactly, maps segments/fare classes and preserves raw supplier offers. A new nullable encrypted provider_payload column is hidden from serialized models. FlightRevalidationService routes sandbox offers to Amadeus Price and retains Karossy adjustments. Sandbox provider is rejected in production.

Web/mobile sandbox hold paths create local CRM requests without supplier reservations or reminder emails. Web confirmation explicitly states no reservation or ticket. Real payment initialization is blocked for sandbox offers, and AirOrderService blocks accidental routing to the old supplier. Existing Sabre paths are unchanged. Local hold add-ons are not enabled.

Targeted checks: 11 tests, 69 assertions passed, including markup and markdown, encrypted raw-offer persistence, revalidation, local checkout, payment blocking and handler recording. Broader existing frontend/invoice checks: 32 tests, one passenger-name display assertion failed (FrontendBookingFlowTest::test_customer_can_create_a_live_provider_booking_and_see_the_pnr); investigate before release. Test key/build artifacts were required in the isolated copy.

Not deployed or pushed. Production Amadeus client, paid booking/reconciliation, ticket authority, reminder rules and visual QA remain outstanding.

## Mobile booking and ticketing, 10 December 2026

Set `FLIGHT_PROVIDER=amadeus` to select Enterprise Amadeus for new flight searches on the website, CRM and mobile API. `MOBILE_FLIGHT_PROVIDER` can override the mobile API for a staged rollout. `travel_api` selects the existing Sabre channel. If no flight-specific setting is present, flight search inherits `TRAVEL_PROVIDER`, which still controls hotel search. A saved offer keeps its original supplier for repricing, reservations and ticketing.

- `POST /api/v1/flights/search` uses the existing IP-based default currency and shared pricing adjustments. The app can still submit its chosen currency.
- `GET /api/v1/flights/offers/{offer}` reprices with the offer's supplier. For Amadeus online checkout, send this displayed total as `expected_total_minor`.
- `POST /api/v1/flights/offers/{offer}/checkout` with `payment_method=hold` records a CRM request and Karossy reference, with `seat_reserved: false` and no supplier order. Reminder timing and payment links for these requests require separate business rules.
- For online payment, confirmed Paystack payment claims the booking once through the webhook worker or app status check. It creates a PNR and assigns a CRM handler. The status endpoint uses `X-Checkout-Token` and returns `provider_locator`, `ticket_status` and issued `tickets`.
- For an incomplete or uncertain issuance response, use the stored supplier order ID to check Amadeus for existing documents. The app does not automatically issue twice. An explicit authority denial keeps the paid booking and records the ticketing failure.

Configure the production host, credentials, issuing office and booking contact address in the server environment. Keep `AMADEUS_PRODUCTION_SALES_ENABLED=false` until Amadeus confirms Flight Order Issue permission and approves the agency settlement method. The current request uses the supplier's CASH settlement option. The mobile payment webhook uses the Laravel queue worker, with the existing app payment status endpoint also able to complete the verified payment.

The website uses its existing Paystack checkout. Both channels prepare the supplier-priced payload before starting payment and create the reservation after verification. Rebuild the Laravel config cache and restart the queue worker after changing the production environment. Verify search and reprice with the production office before switching traffic.

Live Enterprise sandbox check on 10 December returned three search offers, repriced one, and retrieved the existing test order. One issuance request returned 9112 again. Automated checkout coverage verifies successful simulated ticket documents, preservation of the PNR after a ticketing rejection and no repeat issuance after an ambiguous failure. A real ticket and production office access still require supplier confirmation.
