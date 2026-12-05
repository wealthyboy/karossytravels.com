# Karossy telephony recovery — 4 December 2026

Live repository: /home/forge/karossytravels.online. Local desktop checkout is older: preserve server edits.

## Verified
- Asterisk 20 is running; existing SIP trunk is registered.
- Owner browser softphone registers as extension 1001 over the existing WSS endpoint.
- Repaired MonitorAsteriskEvents.php: an interrupted paste had appended shell commands after the PHP class. Original is in /root/karossy-recovery.
- Corrected file ownership so forge can discover the Artisan command.
- karossy-crm-telephony.service is active and enabled. AMI remains on loopback; no credentials or firewall settings changed.
- Listener uses linked call identity to avoid duplicate call legs, ignores holding bridges for answer status, and marks unanswered incoming calls missed. Five transactional checks passed and rolled back.
- Decline now sends SIP rejection; active calls hang up, pending outgoing calls cancel. Additional incoming calls reject while busy.
- Versioned script URLs avoid serving the earlier cached UI-only decline handler.
- Internal Local/0@karossy-inbound call reached the CRM. Clicking Decline restored Phone ready; Asterisk reported zero channels/calls.

## Existing live routing — unchanged
karossy-inbound plays custom/karossy-welcome, waits for a key or timeout, then dials PJSIP/1001 through extension 0. Keys 1, 2, 3 and timeout go to 0. No Asterisk queues currently loaded. The three CRM queue cards are database records, not live PBX queues. Availability is currently CRM-only; it does not pause an Asterisk queue.

## Pending
- Generate/record separate warm British-English clips. No usable speech API key was found in this app env or root Codex auth. Never print SIP/AMI credentials or env backups.
- Existing custom/karossy-welcome.wav and .alaw are about 13.4 seconds; content has not been listened to or verified. Do not overwrite without backing up both formats.
- queues-karossy.conf.pending is a draft only. Queue routing is not activated. Do not offer callback until a real callback workflow exists. Queue position remains off until matching clips/numbers are ready.
- Test human-answer audio both ways with a real caller and microphone permission; then test missed call, queue waiting and recorded outcome.
- Live edits are uncommitted and some pre-existing changes are staged. Do not reset or publish staged files: the existing owner-only Blade configuration contains SIP credentials and needs migration to protected configuration before committing.

## Requested scripts
Welcome: Thank you for calling Karossy Travels. This call may be recorded for quality and training. Please hold while we connect you to an adviser.
Holding: Thank you for holding. Our advisers are helping other callers. We'll be with you as soon as we can.
Queue position (only when supported): You're currently number [position] in the queue.
Callback (only once implemented): If you'd prefer us to call you back, please press one.
Voice: warm, natural British English, unhurried, brief pause after Karossy Travels; welcome about 12 seconds.

Convert each approved clip separately to mono PCM WAV, 8kHz/16-bit, plus 8kHz A-law. Validate before installing. Keep callback disabled.

References: https://docs.asterisk.org/Latest_API/API_Documentation/Dialplan_Applications/Queue/ and installed /etc/asterisk/queues.conf sample.

## Voice update completed
Approved 7.99-second Joanna greeting installed as custom/karossy-welcome.wav and .alaw; SHA-256 verified against staged files. Previous versions: /root/karossy-recovery/voice-20261204/previous-20261204210435. Separate karossy-holding WAV/A-law installed but queue routing remains pending. No dialplan changes or Asterisk restart. Queue-position and callback remain disabled. Human caller test still required.

Correction: active custom sounds resolve through /usr/share/asterisk/sounds/custom to /usr/local/share/asterisk/sounds. Approved greeting now installed there; previous recordings-only installation was not on the live custom path. Active files hash-verified.

User approved inbound UDP 10000-20000 for browser RTP. Added labelled UFW rule; verified active IPv4/IPv6 rules. SIP 5060 remains provider-only. Two-way human call test pending.

## Audio repair 2026-12-04
RTP socket was loopback-only. Endpoint 1001 now uses media_address=139.59.168.63 and bind_rtp_to_media_address=yes in pjsip_karossy_agents.conf. Backup agents-before-media-bind-* under /root/karossy-recovery. PJSIP reloaded. Echo verified ICE/DTLS connected and RTP RX517/TX517. Test ended, zero active calls. Human incoming audio test pending.

## End call control 2026-12-04
Incoming card hid all actions after connection. Updated karossy-incoming-call-ui.js to retain actions during active calls, hide Answer and relabel Decline to End call, reusing the existing SIP BYE handler. node --check passed. Browser test answered internal Wait120 call then clicked card End call: Phone ready restored and microphone stopped.

## Staff queue and monitoring (5 December 2026)

- Staff accounts Jacob 1–3 use separate endpoints 1002–1004; passwords remain outside source control.
- `/team` is restricted to `team.manage`, including super administrators. Presence checks run every 30 seconds; online expires after 90 seconds and away after five minutes without visible interaction. Connected minutes are an estimate, not attendance or productivity evidence.
- `/tasks` assigns to available, active customer-service/operations staff with a recent check-in, choosing the smallest open workload. Staff see their own tasks; managers see all. Assignment and progress are recorded in CRM activities.
- `/etc/asterisk/pjsip_karossy_staff.conf` is generated privately by `telephony:staff-endpoints`, owned by asterisk with mode 640. Never commit it.
- `karossy-queue-sync.timer` runs every five seconds to update queue membership from CRM availability. Inbound routing uses `Queue(karossy-staff,tT,,,120)` followed by the existing owner extension 1001 as fallback.
- Backups before the queue change are in `/root/karossy-recovery/staff-routing`. No Asterisk reinstall or restart was needed.
- Live verification: Jacob 1 signed in, registered extension 1002, joined the queue, received and answered an internal test call, then ended it in the CRM. A task created by the owner automatically assigned to Jacob 1 and was completed from that staff account. External caller audio and multi-agent rotation still need a real-call test with multiple staff online.
