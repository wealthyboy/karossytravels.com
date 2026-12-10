# Karossy CRM calling software — handover

Updated 7 December 2026 (Africa/Lagos). Read this first when continuing in another ChatGPT session. Older TELEPHONY_HANDOFF.md is a chronological recovery log; its early statements that queues are not enabled are obsolete.

## Purpose and current state

Browser-based staff call centre inside the existing Laravel CRM. Incoming customer calls should reach separate available staff, one active customer call per browser. Staff can answer, decline, end, hold with music, resume, and transfer directly or consult a colleague before transferring. Calls persist while navigating CRM pages.

The owner has reported that two simultaneous callers did not reach two devices, despite both displaying Available. Phone registration tracking and queue eligibility were improved; do not claim the two-caller scenario is proven until tested with real callers. Owner phone 1001 showed Phone ready after refresh. User then reported ringing without visible Answer/Decline notification. Latest change promotes the persistent popup to the browser top layer with a fixed-position fallback. Automated tests pass; real incoming-call visual verification remains necessary.

## Server and source

- CRM: https://crm.karossytravels.online
- Application: /home/forge/karossytravels.online
- Server: DigitalOcean droplet 597627016, 139.59.168.63, Ubuntu, existing Asterisk 20. Do not reinstall Asterisk.
- Browser console: https://cloud.digitalocean.com/droplets/597627016/terminal/ui/?os_user=root
- GitHub: wealthyboy/karossytravels.com, main branch.
- Local working checkout used: /Users/welathyboyjacob/Documents/Codex/2026-12-01/no/karossy-push
- Prior deployed routing/transfer commit: 99fde24. Check git log for subsequent notification changes.
- Runtime Asterisk configuration is outside Git. Back it up before changing it; committing Laravel code alone does not deploy dialplan changes.

## Accounts and readiness

Owner login is jacob.atam@gmail.com (note the spelling), extension 1001. Test staff are jacob1@gmail.com /1002, jacob2@gmail.com /1003, jacob3@gmail.com /1004. Ask the owner for existing login passwords; do not copy credentials into this document. SIP passwords are separate encrypted application data and must never be printed or committed.

Use one distinct staff account on each computer or separate browser profile. Tabs in a shared profile share login cookies; signing in as someone else can silently change another tab's identity. The new phone heartbeat detects extension/login mismatch and requests reload.

Available means the agent has chosen to receive calls. Phone ready means SIP registration succeeded. Both, an active login, permission to receive calls, and a fresh heartbeat are needed. A busy line must not receive a second customer. Browser must stay open with network and microphone permission; background throttling or sleep can make it unavailable. This is an in-CRM popup, not a promise of desktop notifications when the browser is closed.

## Incoming routing process

1. Provider SIP trunk sends the call to Asterisk's karossy-inbound context.
2. Approved approximately 8-second greeting custom/karossy-welcome plays. Separate custom/karossy-holding exists. Do not replace the approved greeting without listening and backing up both WAV and A-law files.
3. Inbound uses Queue(karossy-staff,tT,,,120), then owner PJSIP/1001 fallback for 25 seconds. Inspect the live dialplan to confirm exact greeting/wait priorities before edits.
4. karossy-queue-sync.timer runs every five seconds. deploy/asterisk/sync-crm-queue.sh renders CRM availability to /etc/asterisk/queues_karossy_staff.conf and updates the queue.
5. Eligible staff: active admin account, customer-agent or operations role, open StaffSession seen within 90 seconds, extension status available, can_receive_calls true, SIP password present, phone_connected true and phone_seen_at within 90 seconds.
6. Queue uses rrmemory (round robin remembering the last agent), autofill=yes, ringinuse=no, timeout=20, retry=2, wrapuptime=5. Multiple waiting callers can be offered to separate free agents; this is not ring-all. Actual concurrent capacity also depends on provider channel allowance.
7. SIP.js receives INVITE over WSS, starts ringtone and displays top-right Answer/Decline controls. Answer establishes WebRTC media; End sends BYE, Decline rejects, outgoing cancellation sends CANCEL.
8. AMI listener records call states in CRM. Avoid duplicate records for separate Asterisk legs of the same linked call.

## Persistence, hold and transfer

public/js/karossy-call-workspace.js creates an iframe for CRM navigation. The OUTER document owns SIP, audio and popup. The child returns immediately from softphone initialization, preventing duplicate registrations. Never move SIP ownership into every child page: that would break active calls during navigation.

Hold uses SIP re-INVITE, waits for server acceptance, mutes microphone appropriately and resumes only on accepted negotiation. Asterisk supplies music on hold. A failed resume keeps the customer private.

Transfer > select an available colleague > Transfer now sends SIP REFER. Original caller remains until final successful NOTIFY; REFER acceptance alone is not success. Consult first holds the customer and creates a separate staff call. Complete transfer uses an attended REFER with Replaces. Back to customer ends consultation and resumes original customer. Failed transfer must keep the original call usable.

For department transfers, a manager assigns staff under Calls → Manage departments. During a call, choose Transfer → Transfer to department → Call department. The CRM checks for signed-in members with an available, connected phone. It holds the caller with music, tries eligible members in order if a colleague does not answer, and enables Complete transfer once a colleague picks up. With no available members, the customer remains on the original call. These assignments apply to transfers. The main inbound Asterisk queue still draws from all eligible staff.

Live change outside Git on 7 December: both [karossy-from-agent] and [karossy-inbound] have the following pattern before generic outbound rules:

    exten => _100[1-4],1,NoOp(Karossy internal staff call)
     same => n,Dial(PJSIP/${EXTEN},25,tT)
     same => n,Hangup()

Backup: /etc/asterisk/extensions.conf.before-staff-transfer. Dialplan reloaded successfully. Internal staff numbers must not go through the external carrier. Endpoint 1002 had allow_transfer=true and device_state_busy_at=1; confirm other endpoints when diagnosing.

## Important files

- public/js/karossy-softphone.js — registration, incoming popup, ringtone, hold, transfer, phone heartbeat.
- public/js/karossy-call-workspace.js — persistent outer phone and child navigation.
- resources/views/crm/partials-persistent-phone.blade.php — authenticated per-user SIP configuration and popup. Do not expose SIP credentials publicly.
- resources/views/layouts/crm.blade.php — persistent phone inclusion and staff presence.
- app/Http/Controllers/Crm/CallCenterController.php — phoneHeartbeat, transferAgents and call desk.
- routes/web.php — POST /calls/phone-heartbeat, GET /calls/transfer-agents under CRM authentication.
- app/Services/Crm/AvailableStaff.php — shared availability rules; do not accidentally break chat/task assignment when changing calls.
- app/Console/Commands/RenderCallQueue.php — queue generation and actual phone-readiness filter.
- app/Console/Commands/MonitorAsteriskEvents.php — AMI event listener.
- deploy/asterisk/, deploy/karossy-queue-sync.* — queue synchronization.
- /etc/asterisk/extensions.conf — live dialplan.
- /etc/asterisk/pjsip_karossy_staff.conf — generated SECRET endpoint configuration; never print it.
- /etc/asterisk/queues_karossy_staff.conf — generated queue membership, no passwords.
- karossy-crm-telephony.service — AMI listener; AMI stays loopback-only.
- tests/js/persistent-phone.test.mjs and tests/Feature/CrmStaffRoutingTest.php — relevant automated checks.

## Safe investigation commands

Run in the application folder where applicable. Do not dump .env or endpoint password files.

    git status --short
    git log -5 --oneline
    systemctl status asterisk karossy-crm-telephony.service karossy-queue-sync.timer --no-pager
    journalctl -u karossy-queue-sync.service -n 30 --no-pager
    asterisk -rx 'core show channels count'
    asterisk -rx 'queue show karossy-staff'
    asterisk -rx 'pjsip show contacts'
    asterisk -rx 'pjsip show endpoint 1002'
    asterisk -rx 'dialplan show karossy-inbound'
    asterisk -rx 'dialplan show 1003@karossy-from-agent'
    node --test tests/js/persistent-phone.test.mjs
    php artisan test --filter=CrmStaffRoutingTest

Avoid restarting Asterisk during calls. Check active channel count before reloads or changes. Preserve existing uncommitted work, approved audio, provider routing, RTP/ICE/DTLS settings and firewall protections. Do not reset the repository or overwrite server files blindly. The owner previously verified two-way audio and hold music; treat those as regression-sensitive.

## Ringing but no popup — investigation

Confirm which device/account is ringing. In the OUTER document inspect data-phone-toast: it should be visible during an INVITE and its Answer/Decline buttons present. Child copies intentionally have no SIP instance. Check for stale JS, thrown errors, page overlays, a different browser window, or another CRM tab owning the call. Latest popup uses popover=manual to enter the browser top layer with fixed fallback. It must remain non-modal so staff can continue working. Refresh only after ending active calls.

## Required live acceptance test

1. Log two different staff accounts into separate computers; refresh, choose Available, confirm Phone ready on each.
2. Caller A rings and staff A answers; verify audio both ways and popup controls.
3. Keep A connected. Caller B calls; staff B must ring, see popup and answer with independent audio. Check queue members/contact states if it fails; also verify provider allows two concurrent inbound channels.
4. Navigate staff A to another CRM page; keep audio and controls. Hold, hear music as customer, resume.
5. End B, then test A direct transfer to free B. Repeat consult-first, cancel consultation, then complete attended transfer. Assign B to a department and repeat using Call department. Verify B can speak to the original caller after the transfer.
6. Check caller hangup, agent hangup, decline, busy/offline exclusion and queue waiting. Ensure zero orphan channels afterward and sensible CRM call records.

## Instructions for the next ChatGPT

Read this file, current Git state and live Asterisk status before editing. Continue from observed evidence. The user wants stable multi-agent routing, visible controls on every CRM page and safe transfer. Do not change the public website UI. Report exactly which automated and real-call tests passed; never equate a successful deploy or mock test with a completed human call test. Use browser access to the existing DigitalOcean console if SSH is unavailable. The owner can supply caller devices and microphone interactions; do not make unsolicited external calls.

## Owner queue correction — 7 December

Live diagnosis found only 1002 in karossy-staff, despite owner 1001 being connected, Available and allowed to receive calls. Shared AvailableStaff query excluded the super-admin role, so the owner was fallback-only. Queue rendering now explicitly includes super-admin alongside customer-agent/operations, preserving task-assignment defaults. A regression test verifies an available connected owner joins the queue and an offline owner does not. The extra Jacob 1 test window on the owner's computer was signed out; this was an actual registered phone, not evidence that another computer was powered on. Owner popup was verified by an internal call: Answer connected, navigation preserved controls, End cleared it. Staff popup was visually verified after refresh; staff answer/audio still needs a human test.

Owner 1001 also uses the legacy protected telephony.owner_username/owner_password configuration rather than a database SIP password. Queue credential eligibility now accepts that source only for a super-admin whose extension exactly matches owner_username. No credentials changed or exposed.

## Decline retry protection

Queue rejection (486) can be offered to the same agent again. SIP offers now carry X-Karossy-Call-ID from CHANNEL(linkedid), installed with deploy/asterisk/install-call-identity.py (root, no active calls, then dialplan reload). Queue and owner fallback Dial use the pre-dial handler karossy-call-identity. Browser remembers explicitly declined identities for ten minutes and silently rejects retries; separate calls remain eligible. This declines for this agent, not for the whole team. If no colleague can answer, caller remains subject to existing queue timeout. Browser navigation preserves this memory; a full reload clears it. Do not claim this disconnects the external customer immediately.

## Decline now ends the whole customer call (supersedes retry-only semantics)

Owner explicitly requested complete caller disconnection. POST /calls/decline uses an authenticated agent's own extension and X-Karossy-Call-ID. DisconnectCaller logs into the existing loopback AMI, obtains CoreShowChannels, verifies a ringing PJSIP leg belongs to that extension and linked ID, resolves the actual root caller by Uniqueid, then sends Hangup cause 21. Client never supplies an arbitrary channel name. Failed verification returns an error and preserves the live call rather than pretending it ended. Other agents lose the offer when the caller hangs up. Existing AMI credentials now map through config/services.php for config-cache compatibility. No AMI public exposure or credential change.
