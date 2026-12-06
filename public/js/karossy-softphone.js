import * as SIP from 'https://cdn.jsdelivr.net/npm/sip.js@0.21.2/lib/index.js';
(() => {
  if (window.top !== window.self) return;
  const configNode = document.getElementById('karossy-softphone-config');
  if (!configNode) return;
  const config = JSON.parse(configNode.textContent || '{}');
  const pageDocument = () => window.karossyWorkspaceFrame?.contentDocument || document;
  let currentLabel = 'Connecting phone…';
  const toast = document.querySelector('[data-phone-toast]');
  const updateToast = () => {
    if (!toast) return;
    const ringing = currentLabel === 'Incoming call';
    toast.hidden = !session;
    toast.querySelector('[data-phone-heading]').textContent = ringing ? 'Incoming call' : (held ? 'Customer on hold' : 'Call in progress');
    const holdButton = toast.querySelector('[data-global-hold]');
    holdButton.hidden = session?.state !== SIP.SessionState.Established;
    holdButton.disabled = holdPending;
    holdButton.textContent = holdPending ? (held ? 'Resuming…' : 'Holding…') : (held ? 'Resume' : 'Hold');
    holdButton.setAttribute('aria-pressed', String(held));
    toast.querySelector('[data-global-answer]').hidden = !ringing;
    toast.querySelector('[data-global-end]').textContent = ringing ? 'Decline' : 'End call';
  };
  let userAgent;
  let registerer;
  let session;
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
    updateToast();
    const doc = pageDocument();
    const ringing = label === 'Incoming call';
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
      doc.querySelector('[data-softphone-decline]').textContent = ringing ? 'Decline' : 'End call';
    }
    [...document.querySelectorAll('[data-softphone-status]'), ...pageDocument().querySelectorAll('[data-softphone-status]')].forEach((node) => {
      node.textContent = label;
      node.dataset.tone = tone || 'neutral';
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
    session = undefined;
    held = false;
    holdPending = false;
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
        setStatus('Call connected', 'active');
        setButton('End call', 'bi-telephone-x-fill');
      }
      if (state === SIP.SessionState.Terminated) releaseSession();
    });
    if (incoming) {
      startRing(activeSession);
      setStatus('Incoming call', 'ringing');
      setButton('Answer call', 'bi-telephone-inbound-fill');
    }
  };

  const startPhone = async () => {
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
          onDisconnect: () => { connected = false; if (!session) setStatus('Phone reconnecting…', 'loading'); retryPhone(); },
          onInvite: (invitation) => { if (session) { invitation.reject({ statusCode: 486 }).catch(() => {}); return; }
            session = invitation;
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
      connected = true;
      clearTimeout(retryTimer);
      registerer.stateChange.addListener((state) => {
        if (state === SIP.RegistererState.Unregistered || state === SIP.RegistererState.Terminated) {
          connected = false;
          if (!session) setStatus('Phone reconnecting…', 'loading');
          retryPhone();
        }
      });
      setStatus('Phone ready', 'ready');
      return true;
    } catch (error) {
      console.error('Karossy softphone connection failed', error);
      setStatus('Phone connection failed', 'error');
      connected = false;
      retryPhone();
      return false;
    } finally {
      connecting = false;
    }
  };

  const answerOrEnd = async () => {
    if (!session) return false;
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
    if (session) return currentLabel === 'Incoming call' ? answerOrEnd() : endCall();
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
    const finish = (accepted) => {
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
  };
  const endCall = async () => {
    if (!session) return;
    try {
      if (session.state === SIP.SessionState.Established) await session.bye();
      else if (session instanceof SIP.Invitation) await session.reject({ statusCode: 486 });
      else if (session instanceof SIP.Inviter) await session.cancel();
    } catch (error) { setStatus('Could not end call; please retry', 'error'); }
  };
  document.querySelector('[data-global-hold]')?.addEventListener('click', toggleHold);
  document.querySelector('[data-global-answer]')?.addEventListener('click', answerOrEnd);
  document.querySelector('[data-global-end]')?.addEventListener('click', endCall);
  const bindPage = () => {
    const doc = pageDocument();
    bindAudioUnlock(doc);
    doc.querySelector('[data-call-start]')?.addEventListener('click', call);
    doc.querySelector('[data-softphone-answer]')?.addEventListener('click', answerOrEnd);
    doc.querySelector('[data-softphone-decline]')?.addEventListener('click', endCall);
    setStatus(currentLabel);
    setButton(session ? (currentLabel === 'Incoming call' ? 'Answer call' : 'End call') : 'Call', session ? 'bi-telephone-inbound-fill' : 'bi-telephone-fill');
  };
  window.addEventListener('karossy:workspace-loaded', bindPage);
  window.addEventListener('beforeunload', (event) => { if (session) { event.preventDefault(); event.returnValue = ''; } });
  window.addEventListener('online', () => { if (!connected) startPhone(); });
  startPhone();
  if (!window.karossyWorkspaceFrame) bindPage();
})();
