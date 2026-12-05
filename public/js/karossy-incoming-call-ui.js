(() => {
  const panel = document.querySelector('[data-softphone-panel]');
  const status = document.querySelector('[data-softphone-status]');
  const title = document.querySelector('[data-softphone-title]');
  const description = document.querySelector('[data-softphone-description]');
  const caller = document.querySelector('[data-softphone-caller-wrap]');
  const actions = document.querySelector('[data-softphone-actions]');
  const answer = document.querySelector('[data-softphone-answer]');
  const decline = document.querySelector('[data-softphone-decline]');
  const dial = document.querySelector('[data-call-start]');
  if (!panel || !status) return;
  const render = () => {
    const label = status.textContent.trim().toLowerCase();
    const ringing = label === 'incoming call';
    const active = label === 'call connected';
    panel.dataset.callState = ringing ? 'ringing' : (active ? 'active' : 'ready');
    if (title) title.textContent = ringing ? 'Incoming call' : (active ? 'Call in progress' : 'Your line is ready');
    if (description) description.textContent = ringing ? 'A caller is waiting. Answer or decline the call below.' : (active ? 'You are connected to the caller.' : 'Open your softphone to receive calls from your assigned queues.');
    if (caller) caller.hidden = !ringing && !active;
    if (actions) actions.hidden = !ringing && !active;
    if (answer) answer.hidden = !ringing;
    if (decline) decline.textContent = active ? "End call" : "Decline";
  };
  answer && answer.addEventListener('click', () => dial && dial.click());
  new MutationObserver(render).observe(status, {childList:true, characterData:true, subtree:true});
  render();
})();
