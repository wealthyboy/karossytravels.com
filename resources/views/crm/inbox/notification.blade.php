<aside class="crm-mail-alert" data-crm-mail-alert
    data-url="{{ route('crm.inbox.notifications', absolute: false) }}" data-user="{{ auth()->id() }}"
    aria-label="New inbox mail" hidden>
    <i class="bi bi-envelope-fill crm-mail-alert-icon" aria-hidden="true"></i>
    <div>
        <p class="crm-mail-alert-title" role="status" data-mail-title></p>
        <p class="crm-mail-alert-subject" data-mail-subject></p>
        <a href="{{ route('crm.inbox.index', absolute: false) }}" data-mail-link>Open conversation</a>
    </div>
    <button type="button" data-mail-dismiss aria-label="Dismiss email notification"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
</aside>
<script defer src="{{ asset('js/karossy-crm-mail-alert.js').'?v='.filemtime(public_path('js/karossy-crm-mail-alert.js')) }}"></script>
