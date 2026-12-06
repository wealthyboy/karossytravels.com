@if(auth()->user()?->status === 'active')
@php
    $phoneExtension = auth()->user()->callExtension;
    $phoneUsername = $phoneExtension?->sip_password ? $phoneExtension->extension : (auth()->user()->isOwner() ? config('telephony.owner_username') : null);
    $phonePassword = $phoneExtension?->sip_password ?: (auth()->user()->isOwner() ? config('telephony.owner_password') : null);
@endphp
@if($phoneUsername && $phonePassword)
<script id="karossy-softphone-config" type="application/json">{!! json_encode(['username'=>$phoneUsername,'password'=>$phonePassword,'server'=>'wss://crm.karossytravels.online/ws','domain'=>'crm.karossytravels.online'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
<aside class="crm-phone-toast" data-phone-toast hidden aria-live="polite" aria-label="Customer call">
<strong data-phone-heading>Incoming call</strong><p data-phone-caller>Customer</p><span data-softphone-status>Connecting phone…</span>
<div><button type="button" data-global-answer>Answer</button><button type="button" data-global-hold hidden aria-pressed="false">Hold</button><button type="button" data-global-end>Decline</button></div>
</aside>
<style>
.crm-phone-toast{position:fixed;top:20px;right:20px;z-index:10000;width:320px;max-width:calc(100vw - 40px);padding:20px;background:#fff;border:1px solid #d9e3f4;border-radius:14px;box-shadow:0 10px 40px #15244230;font-size:14px}.crm-phone-toast[hidden]{display:none}.crm-phone-toast strong{font-size:18px}.crm-phone-toast p{margin:8px 0;overflow-wrap:anywhere}.crm-phone-toast>span{display:block;margin-bottom:12px;color:#66758b}.crm-phone-toast button{border:0;border-radius:8px;padding:10px 18px;background:var(--crm-blue,#1275a6);color:#fff;font-weight:600;margin-right:8px}.crm-phone-toast button:disabled{opacity:.6;cursor:wait}.crm-phone-toast [data-global-end]{background:#c93535}.crm-workspace-frame{position:fixed;inset:0;width:100%;height:100%;border:0;z-index:1000;background:#f4f6fb}
</style>
<script src="{{ asset('js/karossy-call-workspace.js').'?v='.filemtime(public_path('js/karossy-call-workspace.js')) }}"></script>
<script type="module" src="{{ asset('js/karossy-softphone.js').'?v='.filemtime(public_path('js/karossy-softphone.js')) }}"></script>
@endif
@endif
