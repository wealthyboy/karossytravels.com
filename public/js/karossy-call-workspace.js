(() => {
  if (window.top !== window.self || !document.getElementById('karossy-softphone-config')) return;
  // The outer document owns SIP and audio. Navigation happens in the workspace
  // frame, so server-rendered pages and forms cannot destroy an active call.
  const frame = document.createElement('iframe');
  frame.className = 'crm-workspace-frame';
  frame.title = 'Karossy CRM workspace';
  frame.allow = 'microphone; autoplay';
  frame.src = location.href;
  const originalShell = document.querySelector('.crm-shell');
  if (originalShell) originalShell.style.display = 'none';
  document.body.appendChild(frame);
  window.karossyWorkspaceFrame = frame;
  frame.addEventListener('load', () => {
    try {
      const url = frame.contentWindow.location;
      if (url.origin !== location.origin) return;
      if (!frame.contentDocument.querySelector('.crm-shell') && frame.contentDocument.querySelector('form input[type="password"]')) {
        location.replace(url.href); return;
      }
      history.replaceState(null, '', url.href);
      document.title = frame.contentDocument.title;
      window.dispatchEvent(new Event('karossy:workspace-loaded'));
    } catch (_) { /* A downloaded document or external page does not alter SIP. */ }
  });
})();
