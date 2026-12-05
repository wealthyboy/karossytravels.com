import * as SIP from 'https://cdn.jsdelivr.net/npm/sip.js@0.21.2/lib/index.js';
(() => {
  const configNode = document.getElementById('karossy-softphone-config');
  if (!configNode) return;
  const config = JSON.parse(configNode.textContent || '{}');
  const statusNodes = document.querySelectorAll('[data-softphone-status]');
  const openButtons = document.querySelectorAll('[data-softphone-open]');
  const dialButton = document.querySelector('[data-call-start]');
  const numberInput = document.querySelector('[data-call-number]');
  let userAgent;
  let registerer;
  let session;
  let connected = false;
  let remoteAudio;

  const setStatus = (label, tone) => {
    statusNodes.forEach((node) => {
      node.textContent = label;
      node.dataset.tone = tone || 'neutral';
    });
  };

  const setButton = (label, icon) => {
    if (!dialButton) return;
    dialButton.innerHTML = '<i class="bi ' + icon + '"></i><span>' + label + '</span>';
  };

  const normalizedNumber = () => (numberInput ? numberInput.value.trim().replace(/[^0-9+*#]/g, '') : '');

  const releaseSession = () => {
    session = undefined;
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
        connectAudio(activeSession);
        setStatus('Call connected', 'active');
        setButton('End call', 'bi-telephone-x-fill');
      }
      if (state === SIP.SessionState.Terminated) releaseSession();
    });
    if (incoming) {
      setStatus('Incoming call', 'ringing');
      setButton('Answer call', 'bi-telephone-inbound-fill');
    }
  };

  const startPhone = async () => {
    if (connected) return true;
    if (!SIP || !config.username || !config.password || !config.server) {
      setStatus('Phone setup unavailable', 'error');
      return false;
    }
    try {
      setStatus('Connecting phone&', 'loading');
      const uri = SIP.UserAgent.makeURI('sip:' + config.username + '@' + config.domain);
      userAgent = new SIP.UserAgent({
        uri,
        authorizationUsername: config.username,
        authorizationPassword: config.password,
        transportOptions: { server: config.server },
        delegate: {
          onInvite: (invitation) => { if (session) { invitation.reject({ statusCode: 486 }).catch(() => {}); return; }
            session = invitation;
            watchSession(invitation, true);
          }
        }
      });
      registerer = new SIP.Registerer(userAgent);
      await userAgent.start();
      await registerer.register();
      connected = true;
      setStatus('Phone ready', 'ready');
      openButtons.forEach((button) => {
        const text = button.querySelector('span');
        if (text) text.textContent = 'Phone ready';
      });
      return true;
    } catch (error) {
      console.error('Karossy softphone connection failed', error);
      setStatus('Phone connection failed', 'error');
      connected = false;
      return false;
    }
  };

  const answerOrEnd = async () => {
    if (!session) return false;
    try {
      if (session.state === SIP.SessionState.Initial || session.state === SIP.SessionState.Establishing) {
        await session.accept({ sessionDescriptionHandlerOptions: { constraints: { audio: true, video: false } } });
      } else {
        await session.bye();
      }
      return true;
    } catch (error) {
      console.error('Karossy call action failed', error);
      setStatus('Call action failed', 'error');
      return false;
    }
  };

  const call = async () => {
    if (session) return answerOrEnd();
    if (!(await startPhone())) return;
    const number = normalizedNumber();
    if (!number) {
      setStatus('Enter a number to call', 'error');
      numberInput && numberInput.focus();
      return;
    }
    const target = SIP.UserAgent.makeURI('sip:' + number + '@' + config.domain);
    if (!target) {
      setStatus('Enter a valid phone number', 'error');
      return;
    }
    try {
      session = new SIP.Inviter(userAgent, target, { sessionDescriptionHandlerOptions: { constraints: { audio: true, video: false } } });
      watchSession(session, false);
      setStatus('Calling ' + number + '&', 'loading');
      setButton('End call', 'bi-telephone-x-fill');
      await session.invite();
    } catch (error) {
      console.error('Karossy outbound call failed', error);
      releaseSession();
      setStatus('Call could not connect', 'error');
    }
  };

  const declineButton = document.querySelector('[data-softphone-decline]');
  declineButton?.addEventListener('click', async () => {
    if (!session) return;
    try {
      if (session.state === SIP.SessionState.Established) await session.bye();
      else if (session instanceof SIP.Invitation) await session.reject({ statusCode: 486 });
      else if (session instanceof SIP.Inviter) await session.cancel();
    } catch (error) { setStatus('Could not end call; please retry', 'error'); }
  });
  openButtons.forEach((button) => button.addEventListener('click', startPhone));
  dialButton && dialButton.addEventListener('click', call);
})();
