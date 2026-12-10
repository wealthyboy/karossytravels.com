import * as SIP from 'https://cdn.jsdelivr.net/npm/sip.js@0.21.2/lib/index.js';
(() => {
  if (window.top !== window.self) return;
  const configNode = document.getElementById('karossy-softphone-config');
  if (!configNode) return;
  const config = JSON.parse(configNode.textContent || '{}');
  const pageDocument = () => window.karossyWorkspaceFrame?.contentDocument || document;
  let currentLabel = 'Connecting phone…';
  let currentTone = 'loading';
  const toast = document.querySelector('[data-phone-toast]');
  const updateToast = () => {
    if (!toast) return;
    const ringing = isRinging();
    const transferBusy = transferPending || holdPending || !!departmentLookup;
    document.querySelector('[data-transfer-direct]')?.toggleAttribute?.('disabled', transferBusy || !!consultation);
    document.querySelector('[data-transfer-consult]')?.toggleAttribute?.('disabled', transferBusy || !!consultation);
    document.querySelector('[data-transfer-department-call]')?.toggleAttribute?.('disabled', transferBusy || !!consultation || !departmentSelect?.value);
    document.querySelector('[data-transfer-cancel]')?.toggleAttribute?.('disabled', transferBusy);
    document.querySelector('[data-transfer-complete]')?.toggleAttribute?.('disabled', transferPending);
    const visible = !!session || !connected;
    toast.hidden = !visible;
    // The call controls belong to the persistent outer document. Use the
    // browser top layer so workspace frames and dialogs cannot cover them.
    if (toast.showPopover) {
      try {
        if (visible && !toast.matches(':popover-open')) toast.showPopover();
        else if (!visible && toast.matches(':popover-open')) toast.hidePopover();
      } catch (_) { /* Fixed-position fallback remains usable. */ }
    }
    toast.querySelector('[data-phone-heading]').textContent = !session ? 'Phone connection' : (ringing ? 'Incoming call' : (held ? 'Customer on hold' : 'Call in progress'));
    const transferButton = toast.querySelector('[data-global-transfer]');
    if (transferButton) { transferButton.hidden = session?.state !== SIP.SessionState.Established; transferButton.disabled = transferBusy || !!consultation; }
    const holdButton = toast.querySelector('[data-global-hold]');
    holdButton.hidden = session?.state !== SIP.SessionState.Established;
    holdButton.disabled = transferBusy || !!consultation;
    holdButton.textContent = holdPending ? (held ? 'Resuming…' : 'Holding…') : (held ? 'Resume' : 'Hold');
    holdButton.setAttribute('aria-pressed', String(held));
    toast.querySelector('[data-global-answer]').hidden = !ringing;
    toast.querySelector('[data-global-answer]').disabled = !!decliningSession;
    toast.querySelector('[data-global-end]').disabled = !!decliningSession;
    toast.querySelector('[data-global-end]').hidden = !session;
    toast.querySelector('[data-global-end]').textContent = ringing ? 'Decline' : 'End call';
  };
  let userAgent;
  let registerer;
  let session;
  let decliningSession;
  const isRinging = () => session instanceof SIP.Invitation && session.state === SIP.SessionState.Initial;
  const declinedCalls = new Map();
  const callIdentity = (invitation) => invitation.request?.getHeader?.('X-Karossy-Call-ID');

  let held = false;
  let holdPending = false;
  let connected = false;
  let connecting = false;
  let retryTimer;
  const retryPhone = () => {
    clearTimeout(retryTimer);
    retryTimer = setTimeout(() => { if (!connected && !session) startPhone(); }, 15000);
  };
  let remoteAudio;
  let consultation;
  let transferPending = false;
  let departmentLookup;
  let transferTimer;
  let identityChanged = false;
  const transferPanel = document.querySelector('[data-transfer-panel]');
  const departmentSelect = document.querySelector('[data-transfer-department]');
  const transferStatus = (text) => { const node = document.querySelector('[data-transfer-status]'); if (node) node.textContent = text; };
  const heartbeat = async () => {
    if (!config.heartbeatUrl || identityChanged) return;
    try {
      const response = await fetch(config.heartbeatUrl, {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':config.csrf}, body:JSON.stringify({extension:String(config.username),connected,busy:!!session || !!consultation})});
      if (response.status === 409 || response.status === 401 || response.status === 419) {
        identityChanged = true; connected = false; clearTimeout(retryTimer);
        if (!session) await userAgent?.stop().catch(() => {});
        setStatus('Login changed or expired — reload to reconnect phone', 'error');
      }
    } catch (_) {}
  };
  if (config.heartbeatUrl) setInterval(heartbeat, 25000);

  let ringContext;
  let ringTimer;
  let ringGain;
  let ringOscillators = [];
  let ringingSession;
  const stopRing = () => {
    ringingSession = undefined;
    clearInterval(ringTimer);
    ringTimer = undefined;
    if (ringGain && ringContext) {
      ringGain.gain.cancelScheduledValues(ringContext.currentTime);
      ringGain.gain.setValueAtTime(0, ringContext.currentTime);
    }
    ringOscillators.forEach((oscillator) => { try { oscillator.stop(); } catch (_) {} });
    ringOscillators = [];
  };
  const ringPulse = () => {
    if (!ringContext || ringContext.state !== 'running' || !ringingSession || session !== ringingSession) return;
    const at = ringContext.currentTime;
    ringGain.gain.cancelScheduledValues(at);
    ringGain.gain.setValueAtTime(0, at);
    // Two gentle telephone rings, followed by a pause.
    [0, 0.65].forEach((offset) => {
      ringGain.gain.linearRampToValueAtTime(0, at + offset);
      ringGain.gain.linearRampToValueAtTime(0.07, at + offset + 0.02);
      ringGain.gain.setValueAtTime(0.07, at + offset + 0.4);
      ringGain.gain.linearRampToValueAtTime(0, at + offset + 0.44);
    });
  };
  const enableRingAudio = () => {
    try {
      const AudioContext = window.AudioContext || window.webkitAudioContext;
      if (!AudioContext) return;
      ringContext = ringContext || new AudioContext();
      if (!ringGain) {
        ringGain = ringContext.createGain();
        ringGain.gain.value = 0;
        ringGain.connect(ringContext.destination);
      }
      if (ringContext.state === 'suspended') ringContext.resume().then(ringPulse).catch(() => {});
      if (ringingSession && !ringOscillators.length) {
        ringOscillators = [440, 480].map((frequency) => {
          const oscillator = ringContext.createOscillator();
          oscillator.frequency.value = frequency;
          oscillator.connect(ringGain);
          oscillator.start();
          return oscillator;
        });
        ringPulse();
      }
    } catch (_) { /* Audio restrictions must never stop the incoming-call popup. */ }
  };
  const startRing = (invitation) => {
    stopRing();
    ringingSession = invitation;
    enableRingAudio();
    ringTimer = setInterval(ringPulse, 3500);
  };
  const bindAudioUnlock = (doc) => {
    ['pointerdown', 'keydown', 'touchstart'].forEach((event) => doc.addEventListener?.(event, enableRingAudio, { passive: true }));
  };
  bindAudioUnlock(document);

  const setStatus = (label, tone) => {
    currentLabel = label;
    currentTone = tone || 'neutral';
    updateToast();
    const doc = pageDocument();
    const ringing = isRinging();
    const active = !!session && !ringing;
    const panel = doc.querySelector('[data-softphone-panel]');
    if (panel) {
      panel.dataset.callState = ringing ? 'ringing' : (active ? 'active' : 'ready');
      doc.querySelector('[data-softphone-title]').textContent = ringing ? 'Incoming call' : (active ? (held ? 'Customer on hold' : 'Call in progress') : (connected ? 'Your line is ready' : label));
      doc.querySelector('[data-softphone-description]').textContent = session ? 'Use the call controls here or in the top-right popup. You can keep working on other CRM pages.' : 'Set Available to receive calls on any CRM page.';
      doc.querySelector('[data-softphone-caller-wrap]').hidden = !session;
      doc.querySelector('[data-softphone-caller]').textContent = toast?.querySelector('[data-phone-caller]').textContent || 'Unknown caller';
      doc.querySelector('[data-softphone-actions]').hidden = !session;
      doc.querySelector('[data-softphone-answer]').hidden = !ringing;
      doc.querySelector('[data-softphone-answer]').disabled = !!decliningSession;
      doc.querySelector('[data-softphone-decline]').disabled = !!decliningSession;
      doc.querySelector('[data-softphone-decline]').textContent = ringing ? 'Decline' : 'End call';
    }
    [...document.querySelectorAll('[data-softphone-status]'), ...pageDocument().querySelectorAll('[data-softphone-status]')].forEach((node) => {
      node.textContent = label;
      node.dataset.tone = currentTone;
    });
  };

  const setButton = (label, icon) => {
    const button = pageDocument().querySelector('[data-call-start]');
    if (!button) return;
    button.innerHTML = '<i class="bi ' + icon + '"></i><span>' + label + '</span>';
  };

  const normalizedNumber = () => (pageDocument().querySelector('[data-call-number]')?.value || '').trim().replace(/[^0-9+*#]/g, '');

  const releaseSession = () => {
    stopRing();
    const consult = consultation; consultation = undefined;
    if (consult) { if (consult.state === SIP.SessionState.Established) consult.bye().catch(() => {}); else if (consult.state !== SIP.SessionState.Terminated) consult.cancel().catch(() => {}); }
    transferPending = false; departmentLookup = undefined; clearTimeout(transferTimer);
    if (transferPanel) transferPanel.hidden = true;
    const complete = document.querySelector('[data-transfer-complete]');
    if (complete) complete.hidden = true;
    session = undefined;
    decliningSession = undefined;
    held = false;
    holdPending = false;
    heartbeat();
    setButton('Call', 'bi-telephone-fill');
    setStatus(connected ? 'Phone ready' : 'Phone offline', connected ? 'ready' : 'neutral');
  };

  const connectAudio = (activeSession) => {
    const handler = activeSession.sessionDescriptionHandler;
    const peerConnection = handler && handler.peerConnection;
    if (!peerConnection) return;
    const stream = new MediaStream();
    peerConnection.getReceivers().forEach((receiver) => {
      if (receiver.track && receiver.track.kind === 'audio') stream.addTrack(receiver.track);
    });
    if (stream.getTracks().length) {
      remoteAudio = remoteAudio || Object.assign(document.createElement('audio'), { autoplay: true });
      remoteAudio.srcObject = stream;
      if (!remoteAudio.isConnected) document.body.appendChild(remoteAudio);
      remoteAudio.play().catch(() => {});
    }
  };

  const watchSession = (activeSession, incoming) => {
    activeSession.stateChange.addListener((state) => {
      if (state === SIP.SessionState.Established) {
        stopRing();
        connectAudio(activeSession);
        heartbeat();
        setStatus('Call connected', 'active');
        setButton('End call', 'bi-telephone-x-fill');
      }
      if (state === SIP.SessionState.Terminated && session === activeSession) releaseSession();
    });
    if (incoming) {
      startRing(activeSession);
      setStatus('Incoming call', 'ringing');
      setButton('Answer call', 'bi-telephone-inbound-fill');
    }
  };

  const startPhone = async () => {
    if (identityChanged) return false;
    if (connected) return true;
    if (connecting) return false;
    if (!SIP || !config.username || !config.password || !config.server) {
      setStatus('Phone setup unavailable', 'error');
      return false;
    }
    connecting = true;
    try {
      if (userAgent) await userAgent.stop().catch(() => {});
      setStatus('Connecting phone…', 'loading');
      const uri = SIP.UserAgent.makeURI('sip:' + config.username + '@' + config.domain);
      userAgent = new SIP.UserAgent({
        uri,
        authorizationUsername: config.username,
        authorizationPassword: config.password,
        transportOptions: { server: config.server },
        delegate: {
          onDisconnect: () => { connected = false; heartbeat(); if (!session) setStatus('Phone reconnecting…', 'loading'); retryPhone(); },
          onInvite: (invitation) => {
            const now = Date.now();
            for (const [id, expires] of declinedCalls) if (expires < now) declinedCalls.delete(id);
            if (declinedCalls.has(callIdentity(invitation))) {
              invitation.reject({statusCode: 486}).catch(() => {}); return;
            }
            if (session) { invitation.reject({ statusCode: 486 }).catch(() => {}); return; }
            session = invitation; heartbeat();
            const identity = invitation.remoteIdentity;
            if (toast) toast.querySelector('[data-phone-caller]').textContent = identity?.displayName || identity?.uri?.user || 'Unknown caller';
            watchSession(invitation, true);
          }
        }
      });
      registerer = new SIP.Registerer(userAgent);
      await userAgent.start();
      await new Promise((resolve, reject) => {
        const timeout = setTimeout(() => reject(new Error('Phone registration timed out')), 12000);
        const changed = (state) => {
          if (state === SIP.RegistererState.Registered) {
            clearTimeout(timeout);
            registerer.stateChange.removeListener(changed);
            resolve();
          }
        };
        registerer.stateChange.addListener(changed);
        registerer.register().catch((error) => { clearTimeout(timeout); registerer.stateChange.removeListener(changed); reject(error); });
      });
      connected = true; heartbeat();
      clearTimeout(retryTimer);
      registerer.stateChange.addListener((state) => {
        if (state === SIP.RegistererState.Unregistered || state === SIP.RegistererState.Terminated) {
          connected = false; heartbeat();
          if (!session) setStatus('Phone reconnecting…', 'loading');
          retryPhone();
        }
      });
      setStatus('Phone ready', 'ready');
      return true;
    } catch (error) {
      console.error('Karossy softphone connection failed', error);
      setStatus('Phone connection failed', 'error');
      connected = false; heartbeat();
      retryPhone();
      return false;
    } finally {
      connecting = false;
    }
  };

  const answerOrEnd = async () => {
    if (!session || decliningSession) return false;
    try {
      if (session.state === SIP.SessionState.Initial || session.state === SIP.SessionState.Establishing) {
        stopRing();
        await session.accept({ sessionDescriptionHandlerOptions: { constraints: { audio: true, video: false } } });
      } else {
        await session.bye();
      }
      return true;
    } catch (error) {
      console.error('Karossy call action failed', error);
      if (session instanceof SIP.Invitation && session.state === SIP.SessionState.Initial) startRing(session);
      setStatus('Call action failed', 'error');
      return false;
    }
  };

  const call = async () => {
    if (session) return isRinging() ? answerOrEnd() : endCall();
    if (!(await startPhone())) return;
    const number = normalizedNumber();
    if (!number) {
      setStatus('Enter a number to call', 'error');
      pageDocument().querySelector('[data-call-number]')?.focus();
      return;
    }
    const target = SIP.UserAgent.makeURI('sip:' + number + '@' + config.domain);
    if (!target) {
      setStatus('Enter a valid phone number', 'error');
      return;
    }
    try {
      session = new SIP.Inviter(userAgent, target, { sessionDescriptionHandlerOptions: { constraints: { audio: true, video: false } } });
      if (toast) toast.querySelector('[data-phone-caller]').textContent = number;
      watchSession(session, false);
      setStatus('Calling ' + number + '…', 'loading');
      setButton('End call', 'bi-telephone-x-fill');
      await session.invite();
    } catch (error) {
      console.error('Karossy outbound call failed', error);
      releaseSession();
      setStatus('Call could not connect', 'error');
    }
  };

  const toggleHold = async () => {
    const activeSession = session;
    if (!activeSession || activeSession.state !== SIP.SessionState.Established || holdPending) return;
    const nextHeld = !held;
    const previousOptions = { ...(activeSession.sessionDescriptionHandlerOptionsReInvite || {}) };
    const setMedia = (enabled) => {
      const pc = activeSession.sessionDescriptionHandler?.peerConnection;
      [...(pc?.getSenders() || []), ...(pc?.getReceivers() || [])].forEach(({ track }) => {
        if (track?.kind === 'audio') track.enabled = enabled;
      });
    };
    holdPending = true;
    // Stop microphone transmission immediately; Asterisk supplies the hold music.
    if (nextHeld) setMedia(false);
    updateToast();
    let resolveHold;
    const result = new Promise(resolve => { resolveHold = resolve; });
    const finish = (accepted) => {
      resolveHold(accepted);
      if (session !== activeSession) return;
      holdPending = false;
      if (accepted) held = nextHeld;
      else activeSession.sessionDescriptionHandlerOptionsReInvite = previousOptions;
      setMedia(!held);
      setStatus(accepted ? (held ? 'Customer on hold' : 'Call connected') : (held ? 'Resume failed — try again' : 'Hold failed — try again'), accepted ? 'active' : 'error');
    };
    try {
      // SIP.js generates a hold/resume SDP offer and waits for Asterisk's response.
      await activeSession.invite({
        sessionDescriptionHandlerOptions: { ...previousOptions, hold: nextHeld },
        requestDelegate: { onAccept: () => finish(true), onReject: () => finish(false) }
      });
    } catch (error) {
      console.error('Karossy hold action failed', error);
      finish(false);
    }
    return result;
  };
  const endCall = async () => {
    const target = session;
    if (!target || decliningSession) return;
    const declining = isRinging();
    try {
      if (target.state === SIP.SessionState.Established) {
        await target.bye();
      } else if (declining) {
        decliningSession = target;
        setStatus('Declining call…', 'loading');
        const id = callIdentity(target);
        // Direct staff calls do not have the queue's call identity header.
        if (id && config.declineUrl) {
          const response = await fetch(config.declineUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type':'application/json', Accept:'application/json', 'X-CSRF-TOKEN':config.csrf},
            body: JSON.stringify({call_id:id}),
          });
          if (!response.ok) throw new Error('Caller could not be disconnected.');
        }
        if (id) declinedCalls.set(id, Date.now() + 10 * 60 * 1000);
        // Asterisk may cancel this invitation while the request is in flight.
        if (session === target && target.state === SIP.SessionState.Initial) {
          await target.reject({statusCode:486});
        }
      } else if (target instanceof SIP.Inviter) {
        await target.cancel();
      }
    } catch (error) {
      if (session === target) setStatus(declining ? 'Could not decline call. Try again.' : 'Could not end call. Try again.', 'error');
    } finally {
      if (decliningSession === target) {
        decliningSession = undefined;
        setStatus(currentLabel, currentTone);
      }
    }
  };
  const cancelConsult = async () => {
    if (transferPending || holdPending || departmentLookup) return;
    const active = consultation; consultation = undefined;
    if (active) {
      try { if (active.state === SIP.SessionState.Established) await active.bye(); else if (active.state !== SIP.SessionState.Terminated) await active.cancel(); } catch (_) {}
    }
    if (session && held) await toggleHold();
    if (session) connectAudio(session);
    if (transferPanel) transferPanel.hidden = true;
    updateToast(); heartbeat();
  };
  const sendTransfer = async (target) => {
    const customer = session;
    if (!customer || customer.state !== SIP.SessionState.Established || transferPending) return;
    transferPending = true; updateToast(); transferStatus('Transferring… Keep this page open.');
    const failed = (message) => {
      if (session !== customer) return;
      clearTimeout(transferTimer); transferPending = false; updateToast();
      transferStatus(message || 'Transfer failed. Your customer call is still connected.');
    };
    transferTimer = setTimeout(() => failed('Transfer result not confirmed. Check with the receiving agent before ending the call.'), 45000);
    try {
      await customer.refer(target, {
        requestDelegate: {onReject: () => failed()},
        onNotify: (notification) => {
          notification.accept().catch(() => {});
          if (session !== customer) return;
          const code = Number((notification.request.body || '').match(/SIP\/2\.0\s+(\d{3})/)?.[1]);
          if (code >= 200 && code < 300) {
            clearTimeout(transferTimer); transferStatus('Transfer completed.');
            const consult = consultation; consultation = undefined;
            if (consult?.state === SIP.SessionState.Established) consult.bye().catch(() => {});
            if (customer.state === SIP.SessionState.Established) customer.bye().catch(() => {});
          } else if (code >= 300) failed('The receiving agent could not take the call. You can retry or return to the customer.');
        }
      });
    } catch (_) { failed(); }
  };
  const selectedAgent = () => document.querySelector('[data-transfer-agent]')?.value;
  const loadAgents = async () => {
    if (!transferPanel || !config.agentsUrl) return;
    const customer = session;
    transferPanel.hidden = false; transferStatus('Loading connected staff…');
    const select = document.querySelector('[data-transfer-agent]');
    select.replaceChildren();
    departmentSelect?.replaceChildren();
    updateToast();
    try {
      const url = new URL(config.agentsUrl, window.location.href);
      url.searchParams.set('include_departments', '1');
      const response = await fetch(url, {credentials:'same-origin', headers:{Accept:'application/json'}});
      if (!response.ok) throw new Error();
      const { agents, departments } = await response.json();
      if (session !== customer || transferPanel.hidden) return;
      agents.forEach(agent => { const option = document.createElement('option'); option.value = agent.extension; option.textContent = agent.name+' · '+agent.extension+' · '+agent.state; option.disabled = !agent.available; select.append(option); });
      const first = [...select.options].find(option => !option.disabled); select.value = first?.value || '';
      if (departmentSelect) {
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = 'Choose a department';
        departmentSelect.append(placeholder);
        for (const department of departments) {
          const option = document.createElement('option');
          option.value = department.id;
          option.textContent = department.department;
          departmentSelect.append(option);
        }
      }
      updateToast();
      transferStatus(first ? '' : 'No other connected, available staff.');
    } catch (_) { transferStatus('Could not load staff. Try again.'); }
  };
  document.querySelector('[data-global-transfer]')?.addEventListener('click', loadAgents);
  document.querySelector('[data-transfer-cancel]')?.addEventListener('click', cancelConsult);
  document.querySelector('[data-transfer-direct]')?.addEventListener('click', () => {
    const extension = selectedAgent();
    if (!extension || consultation || holdPending || departmentLookup || !/^[0-9]{4,6}$/.test(extension)) return;
    sendTransfer(SIP.UserAgent.makeURI('sip:'+extension+'@'+config.domain));
  });
  const consultStaff = async (staff, customer) => {
    if (session !== customer || customer?.state !== SIP.SessionState.Established || consultation || holdPending || transferPending || departmentLookup) return;
    if (!held && !(await toggleHold())) { transferStatus('Could not hold the customer. Consultation was not started.'); return; }
    if (session !== customer) return;
    const [colleague, ...remaining] = staff;
    const { extension, name } = colleague;
    const consult = new SIP.Inviter(userAgent, SIP.UserAgent.makeURI('sip:'+extension+'@'+config.domain), {sessionDescriptionHandlerOptions:{constraints:{audio:true,video:false}}});
    const complete = document.querySelector('[data-transfer-complete]');
    let answered = false;
    consultation = consult;
    complete.hidden = true;
    updateToast();
    heartbeat();
    transferStatus(`Calling ${name}… Customer is on hold with music.`);
    const disconnected = () => {
      if (consultation !== consult) return;
      consultation = undefined;
      complete.hidden = true;
      if (!answered && remaining.length && !transferPending) {
        consultStaff(remaining, customer);
        return;
      }
      transferStatus(answered ? 'Colleague call ended. Return to the customer or try another transfer.' : 'No answer. Return to the customer or try another transfer.');
      updateToast();
      heartbeat();
    };
    consult.stateChange.addListener(state => {
      if (consultation !== consult) return;
      if (state === SIP.SessionState.Established) {
        answered = true;
        connectAudio(consult);
        transferStatus('Speak to your colleague, then complete transfer or return to the customer.');
        complete.hidden = false;
      }
      if (state === SIP.SessionState.Terminated) disconnected();
    });
    try { await consult.invite(); } catch (_) { disconnected(); }
  };
  document.querySelector('[data-transfer-consult]')?.addEventListener('click', () => {
    const extension = selectedAgent();
    if (!extension || !/^[0-9]{4,6}$/.test(extension)) return;
    return consultStaff([{ extension, name: 'your colleague' }], session);
  });
  departmentSelect?.addEventListener('change', updateToast);
  document.querySelector('[data-transfer-department-call]')?.addEventListener('click', async () => {
    const customer = session, department = departmentSelect?.value;
    if (!department || customer?.state !== SIP.SessionState.Established || consultation || holdPending || transferPending || departmentLookup) return;
    departmentLookup = customer;
    updateToast();
    transferStatus('Checking department availability…');
    let staff;
    try {
      const url = new URL(config.agentsUrl, window.location.href);
      url.searchParams.set('department', department);
      const response = await fetch(url, {credentials:'same-origin', headers:{Accept:'application/json'}});
      if (!response.ok) throw new Error();
      staff = (await response.json()).filter(person => person.available && /^[0-9]{4,6}$/.test(person.extension));
    } catch (_) {
      if (session === customer) transferStatus('Could not check department availability. Try again.');
      return;
    } finally {
      if (departmentLookup === customer) {
        departmentLookup = undefined;
        updateToast();
      }
    }
    if (session !== customer) return;
    if (staff.length) return consultStaff(staff, customer);
    transferStatus(held ? 'Nobody is available in this department. Resume to return to the customer.' : 'Nobody is available in this department. You are still connected to the customer.');
  });
  document.querySelector('[data-transfer-complete]')?.addEventListener('click', () => {
    if (consultation?.state === SIP.SessionState.Established) sendTransfer(consultation);
  });
  document.querySelector('[data-global-hold]')?.addEventListener('click', toggleHold);
  document.querySelector('[data-global-answer]')?.addEventListener('click', answerOrEnd);
  document.querySelector('[data-global-end]')?.addEventListener('click', endCall);
  const bindPage = () => {
    const doc = pageDocument();
    bindAudioUnlock(doc);
    doc.querySelector('[data-call-start]')?.addEventListener('click', call);
    doc.querySelector('[data-softphone-answer]')?.addEventListener('click', answerOrEnd);
    doc.querySelector('[data-softphone-decline]')?.addEventListener('click', endCall);
    setStatus(currentLabel, currentTone);
    setButton(session ? (currentLabel === 'Incoming call' ? 'Answer call' : 'End call') : 'Call', session ? 'bi-telephone-inbound-fill' : 'bi-telephone-fill');
  };
  window.addEventListener('karossy:workspace-loaded', bindPage);
  window.addEventListener('beforeunload', (event) => { if (session) { event.preventDefault(); event.returnValue = ''; } });
  window.addEventListener('online', () => { if (!connected) startPhone(); });
  startPhone();
  if (!window.karossyWorkspaceFrame) bindPage();
})();
