@if(auth()->user()?->status === 'active')
@php
    $phoneExtension = auth()->user()->callExtension;
    $phoneUsername = $phoneExtension?->sip_password ? $phoneExtension->extension : (auth()->user()->isOwner() ? config('telephony.owner_username') : null);
    $phonePassword = $phoneExtension?->sip_password ?: (auth()->user()->isOwner() ? config('telephony.owner_password') : null);
@endphp
@if($phoneUsername && $phonePassword)
<script id="karossy-softphone-config" type="application/json">{!! json_encode(['username'=>$phoneUsername,'password'=>$phonePassword,'server'=>'wss://crm.karossytravels.online/ws','domain'=>'crm.karossytravels.online','heartbeatUrl'=>route('crm.calls.phone-heartbeat'),'declineUrl'=>route('crm.calls.decline'),'agentsUrl'=>route('crm.calls.transfer-agents'),'csrf'=>csrf_token()], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
<aside class="crm-phone-toast" data-phone-toast popover="manual" hidden aria-live="assertive" aria-label="Customer call">
<strong data-phone-heading>Incoming call</strong><p data-phone-caller>Customer</p><span data-softphone-status>Connecting phone…</span>
<div><button type="button" data-global-answer>Answer</button><button type="button" data-global-hold hidden aria-pressed="false">Hold</button><button type="button" data-global-transfer hidden>Transfer</button><button type="button" data-global-end>Decline</button></div>
<section data-transfer-panel hidden>
    <label for="transfer-agent">Transfer to staff</label>
    <select id="transfer-agent" data-transfer-agent></select>
    <div>
        <button type="button" data-transfer-direct>Transfer now</button>
        <button type="button" data-transfer-consult>Consult first</button>
    </div>
    <label for="transfer-department">Transfer to department</label>
    <select id="transfer-department" data-transfer-department></select>
    <button type="button" data-transfer-department-call>Call department</button>
    <p data-transfer-status role="status"></p>
    <div>
        <button type="button" data-transfer-complete hidden>Complete transfer</button>
        <button type="button" data-transfer-cancel>Back to customer</button>
    </div>
</section>
</aside>
<style>
.crm-phone-toast{max-height:calc(100dvh - 40px);overflow-y:auto}
.crm-phone-toast{position:fixed;inset:20px 20px auto auto;margin:0;z-index:2147483647;width:320px;max-width:calc(100vw - 40px);padding:20px;background:#fff;border:1px solid #d9e3f4;border-radius:14px;box-shadow:0 10px 40px #15244230;font-size:14px}.crm-phone-toast[hidden]{display:none!important}.crm-phone-toast::backdrop{background:transparent;pointer-events:none}.crm-phone-toast strong{font-size:18px}.crm-phone-toast p{margin:8px 0;overflow-wrap:anywhere}.crm-phone-toast>span{display:block;margin-bottom:12px;color:#66758b}.crm-phone-toast button{border:0;border-radius:8px;padding:10px 18px;background:var(--crm-blue,#1275a6);color:#fff;font-weight:600;margin-right:8px}.crm-phone-toast button:disabled{opacity:.6;cursor:wait}.crm-phone-toast [data-global-end]{background:#c93535}.crm-phone-toast select{width:100%;padding:9px;margin:8px 0;border:1px solid #ccd5df;border-radius:7px}.crm-phone-toast [data-transfer-panel]{border-top:1px solid #dde4ed;margin-top:12px;padding-top:12px}.crm-phone-toast [data-transfer-panel][hidden]{display:none}.crm-phone-toast button{margin-bottom:8px}.crm-workspace-frame{position:fixed;inset:0;width:100%;height:100%;border:0;z-index:1000;background:#f4f6fb}
</style>
<script src="{{ asset('js/karossy-call-workspace.js').'?v='.filemtime(public_path('js/karossy-call-workspace.js')) }}"></script>
<script type="module" src="{{ asset('js/karossy-softphone.js').'?v='.filemtime(public_path('js/karossy-softphone.js')) }}"></script>
@endif
@endif
