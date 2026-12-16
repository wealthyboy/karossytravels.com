import {test} from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
const source = readFileSync(new URL('../../public/js/karossy-softphone.js', import.meta.url), 'utf8').replace(/^import .*;\n/, '');
function node() { return {hidden:false,textContent:'',setAttribute(k,v){this[k]=v;},dataset:{},handlers:{},addEventListener(k,f){this.handlers[k]=f;},querySelector(s){return this.children?.[s] || null;}}; }
function setup(child = false, AudioContext, declineRequest, departmentRequest) {
  const toast=node(); toast.children=Object.fromEntries(['heading','caller','global-answer','global-hold','global-end','global-transfer','transfer-panel','transfer-status','transfer-agent','transfer-direct','transfer-consult','transfer-complete','transfer-cancel','transfer-department','transfer-department-call'].map(k=>[(k.startsWith('global')||k.startsWith('transfer'))?`[data-${k}]`:`[data-phone-${k}]`,node()]));
  toast.matches=()=>!!toast.open; toast.showPopover=()=>{toast.open=true;}; toast.hidePopover=()=>{toast.open=false;};
  const status=node(); const config={textContent:JSON.stringify({username:'1002',password:'secret',server:'wss://example.test/ws',domain:'example.test',declineUrl:declineRequest && '/calls/decline',agentsUrl:departmentRequest && '/calls/transfer-agents'})};
  const document={getElementById:()=>config,querySelector:s=>s==='[data-phone-toast]'?toast:toast.children[s],querySelectorAll:()=>[status]};
  const events={}; const window={AudioContext,location:{href:'https://example.test/'},addEventListener:(k,f)=>events[k]=f,dispatchEvent:e=>events[e.type]?.()}; window.self=window; window.top=child?{}:window;
  const agents=[];
  class Signal{listeners=[];addListener(f){this.listeners.push(f);}removeListener(f){this.listeners=this.listeners.filter(x=>x!==f);}emit(s){this.listeners.slice().forEach(f=>f(s));}}
  class UserAgent{static makeURI(x){return x;} constructor(options){this.options=options;agents.push(this);}async start(){} async stop(){}}
  class Registerer{stateChange=new Signal();async register(){this.stateChange.emit('Registered');}}
  class Invitation{state='Initial';stateChange=new Signal();remoteIdentity={displayName:'Test caller'};track={kind:'audio',enabled:true};sessionDescriptionHandler={peerConnection:{getSenders:()=>[{track:this.track}],getReceivers:()=>[]}};async invite(options){this.lastInvite=options;this.sessionDescriptionHandlerOptionsReInvite=options.sessionDescriptionHandlerOptions;if(this.rejectHold)options.requestDelegate.onReject();else options.requestDelegate.onAccept();}async accept(){this.state='Established';this.stateChange.emit(this.state);}async bye(){this.state='Terminated';this.stateChange.emit(this.state);}async reject(){this.state='Terminated';this.stateChange.emit(this.state);}}
  const inviters=[];
  class Inviter extends Invitation {constructor(agent,target){super();this.target=target;inviters.push(this);} async invite(){this.state='Establishing';} async cancel(){this.state='Terminated';this.stateChange.emit(this.state);}}
  Invitation.prototype.refer=async function(target,options){this.referredTo=target;this.referOptions=options;};
  const SIP={UserAgent,Registerer,Invitation,Inviter,RegistererState:{Registered:'Registered'},SessionState:{Initial:'Initial',Establishing:'Establishing',Established:'Established',Terminated:'Terminated'}};
  vm.runInNewContext(source,{window,document,SIP,URL,fetch:declineRequest || departmentRequest,MediaStream:class {getTracks(){return [];}},console,setTimeout,clearTimeout,setInterval:()=>1,clearInterval:()=>{}});
  return {window,events,agents,toast,Invitation,status,inviters};
}
test('incoming call can be answered, retained across workspace navigation, and ended',async()=>{
 const x=setup(); await new Promise(resolve=>setImmediate(resolve));
 assert.equal(x.agents.length,1);
 const invite=new x.Invitation(); x.agents[0].options.delegate.onInvite(invite);
 assert.equal(x.toast.hidden,false);assert.equal(x.toast.open,true);assert.equal(x.toast.children['[data-global-answer]'].hidden,false);
 await x.toast.children['[data-global-answer]'].handlers.click();assert.equal(invite.state,'Established');
 const childStatus=node();x.window.karossyWorkspaceFrame={contentDocument:{querySelector:()=>null,querySelectorAll:()=>[childStatus]}};
 x.events['karossy:workspace-loaded']();assert.equal(childStatus.textContent,'Call connected');assert.equal(x.agents.length,1);
 await x.toast.children['[data-global-end]'].handlers.click();assert.equal(invite.state,'Terminated');assert.equal(x.toast.hidden,true);assert.equal(x.toast.open,false);
});
test('decline rejects the invitation and a second caller cannot replace a current call',async()=>{
 const x=setup();await new Promise(resolve=>setImmediate(resolve));
 const a=new x.Invitation(),b=new x.Invitation();x.agents[0].options.delegate.onInvite(a);x.agents[0].options.delegate.onInvite(b);
 assert.equal(b.state,'Terminated');assert.equal(a.state,'Initial');
 await x.toast.children['[data-global-end]'].handlers.click();assert.equal(a.state,'Terminated');assert.equal(x.toast.hidden,true);
});

test('department transfer tries the next free agent while keeping the customer on hold', async () => {
  const x = setup(false, undefined, undefined, async url => {
    assert.equal(url.searchParams.get('department'), 'sales');
    return {ok: true, json: async () => [
      {extension: '1003', name: 'Sales agent one', available: true},
      {extension: '1004', name: 'Sales agent two', available: true},
    ]};
  });
  await new Promise(resolve => setImmediate(resolve));
  const customer = new x.Invitation();
  x.agents[0].options.delegate.onInvite(customer);
  const controls = x.toast.children;
  await controls['[data-global-answer]'].handlers.click();
  controls['[data-transfer-department]'].value = 'sales';
  await controls['[data-transfer-department-call]'].handlers.click();
  assert.equal(customer.lastInvite.sessionDescriptionHandlerOptions.hold, true);
  assert.equal(x.inviters[0].target, 'sip:1003@example.test');
  await x.inviters[0].reject();
  const colleague = x.inviters[1];
  assert.equal(colleague.target, 'sip:1004@example.test');
  assert.equal(customer.state, 'Established');
  await colleague.accept();
  assert.equal(controls['[data-transfer-complete]'].hidden, false);
  controls['[data-transfer-complete]'].handlers.click();
  assert.equal(customer.referredTo, colleague);
  customer.referOptions.onNotify({request: {body: 'SIP/2.0 200 OK'}, accept: async () => {}});
  assert.equal(customer.state, 'Terminated');
});

test('empty department leaves the customer connected without putting them on hold', async () => {
  const x = setup(false, undefined, undefined, async () => ({ok: true, json: async () => []}));
  await new Promise(resolve => setImmediate(resolve));
  const customer = new x.Invitation();
  x.agents[0].options.delegate.onInvite(customer);
  const controls = x.toast.children;
  await controls['[data-global-answer]'].handlers.click();
  controls['[data-transfer-department]'].value = 'support';
  await controls['[data-transfer-department-call]'].handlers.click();
  assert.equal(customer.state, 'Established');
  assert.equal(customer.lastInvite, undefined);
  assert.equal(x.inviters.length, 0);
  assert.match(controls['[data-transfer-status]'].textContent, /still connected/);
});
test('workspace child never registers a second phone',()=>assert.equal(setup(true).agents.length,0));

test('hold and resume negotiate with SIP and preserve held state across navigation',async()=>{
 const x=setup();await new Promise(resolve=>setImmediate(resolve));const a=new x.Invitation();x.agents[0].options.delegate.onInvite(a);
 await x.toast.children['[data-global-answer]'].handlers.click();
 const hold=x.toast.children['[data-global-hold]'];assert.equal(hold.hidden,false);
 await hold.handlers.click();assert.equal(a.lastInvite.sessionDescriptionHandlerOptions.hold,true);assert.equal(a.track.enabled,false);assert.equal(hold.textContent,'Resume');
 x.window.karossyWorkspaceFrame={contentDocument:{querySelector:()=>null,querySelectorAll:()=>[]}};x.events['karossy:workspace-loaded']();assert.equal(hold.textContent,'Resume');
 await hold.handlers.click();assert.equal(a.lastInvite.sessionDescriptionHandlerOptions.hold,false);assert.equal(a.track.enabled,true);assert.equal(hold.textContent,'Hold');
 await hold.handlers.click();await x.toast.children['[data-global-end]'].handlers.click();assert.equal(a.state,'Terminated');assert.equal(x.toast.hidden,true);
});
test('rejected hold restores microphone and rejected resume keeps it private',async()=>{
 const x=setup();await new Promise(resolve=>setImmediate(resolve));const a=new x.Invitation();x.agents[0].options.delegate.onInvite(a);await x.toast.children['[data-global-answer]'].handlers.click();
 const hold=x.toast.children['[data-global-hold]'];a.rejectHold=true;await hold.handlers.click();assert.equal(a.track.enabled,true);assert.equal(hold.textContent,'Hold');
 a.rejectHold=false;await hold.handlers.click();a.rejectHold=true;await hold.handlers.click();assert.equal(a.track.enabled,false);assert.equal(hold.textContent,'Resume');
});


test('ringtone starts on invitation and stops when declined or answered',async()=>{
 const oscillators=[];
 class AudioContext {
  state='running';currentTime=0;destination={};
  createGain(){return {gain:{value:0,cancelScheduledValues(){},setValueAtTime(){},linearRampToValueAtTime(){}},connect(){}};}
  createOscillator(){const o={frequency:{value:0},connect(){},start(){this.started=true;},stop(){this.stopped=true;}};oscillators.push(o);return o;}
 }
 const x=setup(false,AudioContext);await new Promise(resolve=>setImmediate(resolve));
 const a=new x.Invitation();x.agents[0].options.delegate.onInvite(a);
 assert.equal(oscillators.length,2);assert.ok(oscillators.every(o=>o.started));
 await x.toast.children['[data-global-end]'].handlers.click();assert.ok(oscillators.every(o=>o.stopped));
 const b=new x.Invitation();x.agents[0].options.delegate.onInvite(b);assert.equal(oscillators.length,4);
 await x.toast.children['[data-global-answer]'].handlers.click();assert.ok(oscillators.every(o=>o.stopped));
});

test('direct transfer keeps customer until successful final SIP notification',async()=>{
 const x=setup();await new Promise(resolve=>setImmediate(resolve));const a=new x.Invitation();x.agents[0].options.delegate.onInvite(a);await x.toast.children['[data-global-answer]'].handlers.click();
 x.toast.children['[data-transfer-agent]'].value='1003';
 await x.toast.children['[data-transfer-direct]'].handlers.click();
 assert.equal(a.referredTo,'sip:1003@example.test');assert.equal(a.state,'Established');
 a.referOptions.onNotify({accept:async()=>{},request:{body:'SIP/2.0 486 Busy Here'}});
 assert.equal(a.state,'Established');
 await x.toast.children['[data-transfer-direct]'].handlers.click();
 a.referOptions.onNotify({accept:async()=>{},request:{body:'SIP/2.0 200 OK'}});
 assert.equal(a.state,'Terminated');
});
test('consult first holds customer and returns safely without transferring',async()=>{
 const x=setup();await new Promise(resolve=>setImmediate(resolve));const a=new x.Invitation();x.agents[0].options.delegate.onInvite(a);await x.toast.children['[data-global-answer]'].handlers.click();
 x.toast.children['[data-transfer-agent]'].value='1003';
 await x.toast.children['[data-transfer-consult]'].handlers.click();
 assert.equal(a.track.enabled,false);assert.equal(x.inviters.length,1);
 const colleague=x.inviters[0];await colleague.accept();
 assert.equal(x.toast.children['[data-transfer-complete]'].hidden,false);
 await x.toast.children['[data-transfer-cancel]'].handlers.click();
 assert.equal(colleague.state,'Terminated');assert.equal(a.state,'Established');assert.equal(a.track.enabled,true);
});
test('attended transfer refers the established consultation session',async()=>{
 const x=setup();await new Promise(resolve=>setImmediate(resolve));const a=new x.Invitation();x.agents[0].options.delegate.onInvite(a);await x.toast.children['[data-global-answer]'].handlers.click();
 x.toast.children['[data-transfer-agent]'].value='1003';await x.toast.children['[data-transfer-consult]'].handlers.click();const colleague=x.inviters[0];await colleague.accept();
 await x.toast.children['[data-transfer-complete]'].handlers.click();assert.equal(a.referredTo,colleague);
 a.referOptions.onNotify({accept:async()=>{},request:{body:'SIP/2.0 200 OK'}});assert.equal(a.state,'Terminated');assert.equal(colleague.state,'Terminated');
});

test('declined queued caller cannot ring again but a new caller can',async()=>{
 const x=setup();await new Promise(resolve=>setImmediate(resolve));
 const make=(id)=>{const call=new x.Invitation();call.request={getHeader:()=>id};return call;};
 const first=make('linked-1');x.agents[0].options.delegate.onInvite(first);
 await x.toast.children['[data-global-end]'].handlers.click();
 const retry=make('linked-1');x.agents[0].options.delegate.onInvite(retry);
 assert.equal(retry.state,'Terminated');assert.equal(x.toast.hidden,true);
 const next=make('linked-2');x.agents[0].options.delegate.onInvite(next);
 assert.equal(x.toast.hidden,false);assert.equal(next.state,'Initial');
});

test('decline retries a failed server hangup without losing the incoming controls', async () => {
  const requests = [];
  const x = setup(false, undefined, async (url, options) => {
    requests.push([url, JSON.parse(options.body)]);
    return {ok: requests.length === 2};
  });
  await new Promise(resolve => setImmediate(resolve));
  const incoming = new x.Invitation();
  incoming.request = {getHeader: () => '12345.67'};
  x.agents[0].options.delegate.onInvite(incoming);
  const answer = x.toast.children['[data-global-answer]'];
  const decline = x.toast.children['[data-global-end]'];

  await decline.handlers.click();
  assert.equal(incoming.state, 'Initial');
  assert.equal(decline.textContent, 'Decline');
  assert.equal(decline.disabled, false);
  assert.equal(answer.hidden, false);
  assert.match(x.status.textContent, /Could not decline call/);

  await decline.handlers.click();
  assert.equal(incoming.state, 'Terminated');
  assert.equal(x.toast.hidden, true);
  assert.deepEqual(requests, Array(2).fill(['/calls/decline', {call_id: '12345.67'}]));
});

test('an asynchronous decline cannot reject the next caller', async () => {
  let resolveRequest;
  const x = setup(false, undefined, () => new Promise(resolve => { resolveRequest = resolve; }));
  await new Promise(resolve => setImmediate(resolve));
  const first = new x.Invitation();
  first.request = {getHeader: () => '12345.67'};
  x.agents[0].options.delegate.onInvite(first);
  const decline = x.toast.children['[data-global-end]'].handlers.click();
  await first.reject();
  const second = new x.Invitation();
  second.request = {getHeader: () => '12345.68'};
  x.agents[0].options.delegate.onInvite(second);
  resolveRequest({ok: true});
  await decline;
  assert.equal(second.state, 'Initial');
  assert.equal(x.toast.hidden, false);
});
