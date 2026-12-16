# CRM function endpoints

Public website templates, styles, search and checkout are unchanged. These are JSON endpoints using the existing authenticated Laravel session and CSRF token. Send `Accept: application/json`. Production CRM paths start at `/functions`; local paths start at `/crm/functions`.

## Collaboration

- `GET/POST /functions/chat/rooms`: list accessible rooms / create a staff channel. Input: `name`, `is_private`, optional `members` (active staff user IDs). Private rooms are visible only to members.
- `GET /functions/chat/rooms/{room}`: members, assigned handler and room details.
- `GET/POST /functions/chat/rooms/{room}/messages`: paginated history / send. Input: a fresh UUID `client_id`, `body`, optional `parent_id`, optional `files[]` (up to five, 10 MB each). A retry with the same client ID returns the original message. Parent messages must belong to the same room.
- History supports `after` (inclusive timestamp, deduplicate by message ID), `parent_id`, `q`, and ordinary `page`. Clients must consume all pages before advancing their timestamp; poll every 3–5 seconds. This release provides polling, not a WebSocket service.
- `POST /functions/chat/rooms/{room}/read`: update the current member's read timestamp.
- `POST /functions/chat/rooms/{room}/members`: creator or team manager adds staff to an accessible staff room.
- `PATCH /functions/chat/rooms/{room}`: creator, assigned handler or team manager sets `status` to `open` or `closed`.
- `PUT /functions/chat/rooms/{room}/assignment`: team manager assigns an open customer room to an available `assigned_user_id`. Handler changes are recorded in CRM activity.
- `GET /functions/chat/files/{file}`: authorized attachment download. Files are on the private local disk, with randomized paths; no public storage URL is exposed.
- `GET /functions/chat/presence`: staff-only names, online and available flags. Existing CRM presence heartbeats supply this data.

Customers use `/support/chat/rooms`, `/support/chat/rooms/{room}`, `/support/chat/rooms/{room}/messages`, `/support/chat/rooms/{room}/read`, and `/support/chat/files/{file}` with their existing website session. Customer room creation takes `name`; customer membership is fixed by the authenticated identity. Customers cannot create staff channels or read anyone else's support room.

Waiting Zoho email conversations are also assigned by the minute routing command when an agent becomes available.

Routing chooses active customer-agent/operations staff with a live session (seen within 90 seconds and active within five minutes), respecting an existing Available/Away/DND/Offline setting. A SIP extension is not required for messaging. Lowest current open chat workload wins; unassigned chats wait for `crm:route-chats` every minute. Only the assigned handler and team managers see a customer chat in the staff workspace. This does not change telephone routing.

## Zoho Mail

1. In the Zoho API Console, register a **Server-based Application** with the redirect URI shown in CRM → Communications → Mailboxes. On a dedicated CRM hostname the path is `/mailboxes/zoho/callback`. Local installations with the `/crm` prefix use `/crm/mailboxes/zoho/callback`.
2. Set `ZOHO_REGION`, `ZOHO_CLIENT_ID` and `ZOHO_CLIENT_SECRET` in the server environment. The region must match the Zoho OAuth app and the mailboxes it authorizes.
3. In **Mailboxes**, select **Connect Zoho** for `bookings@achusystems.com` and `support@avenuemontaigne.com`. Sign in as the corresponding primary Zoho Mail account and grant access to discover the account and its Inbox, read messages and send replies. Each mailbox has an encrypted refresh token. The page requires `integrations.manage`.
4. Add more mailboxes on the same page. Edit a mailbox's display name or pause it to stop sync and replies while keeping its history. When moving to the live domain, add and connect the new addresses, then pause the temporary mailboxes when they stop receiving mail.

**Communications → Inbox** lets active CRM staff filter by mailbox, read conversations, send threaded replies from the receiving account and manage conversation status. The CRM records outbound replies and displays cases where Zoho could not confirm the send. Existing legacy account and folder configuration still works through `ZOHO_MAIL_REFRESH_TOKEN` and `ZOHO_MAIL_ACCOUNTS`. Legacy tokens need the message-create scope for replies.

Website flight and hotel confirmations blind-copy `ZOHO_BOOKING_COPY_TO`, which defaults to `bookings@achusystems.com`. Set this to the new bookings address when switching domains or leave it empty to pause copies. The CRM shows a top-right alert for newly imported emails with a link to the conversation or inbox.

The first time a staff member opens an incoming email in a conversation, the CRM records the staff member and time in **Team activity** and under **Opened by** on the email. Opening a later page of a conversation records the incoming emails on that page.

`php artisan crm:sync-zoho-mail` also runs each minute through the Laravel scheduler. The command keeps the HTML for the email viewer alongside the plain text used in inbox previews. Previously imported emails fetch their HTML from Zoho when viewed. The viewer displays the email in an isolated frame and loads remote images when a staff member selects **Show remote images**.

The sync groups messages by account and thread, reports status per mailbox, and scans up to 10,000 messages per configured folder. Repeat imports preserve existing messages. Attachments remain available in Zoho Mail.

## Marketing

`GET/POST /functions/campaigns`, `GET/PUT/PATCH/DELETE /functions/campaigns/{campaign}` provide local draft CRUD. Fields: `name`, `channel` (`email`, `sms`, `whatsapp`), `subject` (required for email), `body`, optional `audience.description`. Requires `marketing.manage`; owners already have every permission. Assign that permission to other authorized staff through roles.

`POST /functions/campaigns/{campaign}/sync` creates an **unsent email draft** in Zoho Campaigns. Requires a configured Campaigns refresh token, a verified `from_email`, optional `from_name`, `topic_id`, `list_keys[]`, and an approved HTTPS `content_url`. Zoho imports its content from that URL; it does not use the CRM `body` for this operation. Confirm the content URL matches the reviewed draft. No automatic public-content endpoint is added. No recipient subscription, campaign-send call, WhatsApp message or SMS is sent by these endpoints.

A provider timeout leaves `reconcile_required`; inspect Zoho before changing that state. Writes are not automatically retried, so repeated clicks cannot duplicate an uncertain campaign. Synced drafts are maintained in Zoho, not silently edited locally. SMS and WhatsApp drafts can be prepared locally; their channel-specific Zoho setup, approved sender/templates and delivery adapters remain pending connection.

## Pricing and ticket records

`GET /functions/pricing` and `PUT /functions/pricing/{airline|hotel}` use the same `PricingSetting` records and percentage validation as `/admin`. Fields: `adjustment_type` (`markup`/`markdown`), `markup_value`, `enabled`. Existing pricing services immediately use these settings. `GET/PUT /functions/currencies` similarly expose existing currency adjustment settings and validation. Requires `offers.manage`; all changes are audited. Existing admin controls remain compatible with those same records.

`GET/POST /functions/ticket-records` and `GET/PUT/PATCH/DELETE /functions/ticket-records/{id}` provide manual airline ticket and hotel-voucher record CRUD. Fields: `booking_id`, `reference`, optional `traveller_name`, `status` (`recorded`, `verified`, `cancelled`, `refunded`), optional `internal_notes`. Product type comes from the linked booking, not untrusted input. Records cannot be moved between bookings. Deletes are reversible database soft deletes. Requires `bookings.manage`; actions are audited.

Supplier-issued tickets are available read-only at `GET /functions/supplier-tickets` (`bookings.view`). Manual CRUD is stored separately so editing or archiving a CRM record cannot trigger reissuance, void an actual ticket, refund money or cancel a hotel booking. Supplier operations remain with existing booking lifecycle/ticketing services and their payment/authority checks.

## Deployment and verification

1. Deploy code, run `php artisan migrate --force`, then refresh config/route caches normally.
2. Verify `php artisan crm:route-chats` and the existing scheduler cron. The chat command checks for the migration before routing.
3. Connect Zoho and run `php artisan crm:sync-zoho-mail` twice; the second import should add no duplicates.
4. `GET /functions/integrations` is restricted to team managers and reports connection readiness without returning secrets.
5. Tests: `CrmFunctionsTest`, existing CRM activity/routing/workspace tests, pricing tests, and ticketing lifecycle tests. Chat files are tested using a private fake disk.

This is the function layer. No new public chat widget or Slack-style interface is introduced by this change; those clients can consume the endpoints after the workflows are agreed.
