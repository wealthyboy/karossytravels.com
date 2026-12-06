import {test} from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
const source = readFileSync(new URL('../../public/js/karossy-softphone.js', import.meta.url), 'utf8').replace(/^import .*;\n/, '');
function node() { return {hidden:false,textContent:'',setAttribute(k,v){this[k]=v;},dataset:{},handlers:{},addEventListener(k,f){this.handlers[k]=f;},querySelector(s){return this.children?.[s] || null;}}; }
function setup(child = false, AudioContext) {
  const toast=node(); toast.children=Object.fromEntries(['heading','caller','global-answer','global-hold','global-end'].map(k=>[k.startsWith('global')?`[data-${k}]`:`[data-phone-${k}]`,node()]));
  const status=node(); const config={textContent:JSON.stringify({username:'1002',password:'secret',server:'wss://example.test/ws',domain:'example.test'})};
  const document={getElementById:()=>config,querySelector:s=>s==='[data-phone-toast]'?toast:toast.children[s],querySelectorAll:()=>[status]};
  const events={}; const window={AudioContext,addEventListener:(k,f)=>events[k]=f,dispatchEvent:e=>events[e.type]?.()}; window.self=window; window.top=child?{}:window;
  const agents=[];
  class Signal{listeners=[];addListener(f){this.listeners.push(f);}removeListener(f){this.listeners=this.listeners.filter(x=>x!==f);}emit(s){this.listeners.slice().forEach(f=>f(s));}}
  class UserAgent{static makeURI(x){return x;} constructor(options){this.options=options;agents.push(this);}async start(){} async stop(){}}
  class Registerer{stateChange=new Signal();async register(){this.stateChange.emit('Registered');}}
  class Invitation{state='Initial';stateChange=new Signal();remoteIdentity={displayName:'Test caller'};track={kind:'audio',enabled:true};sessionDescriptionHandler={peerConnection:{getSenders:()=>[{track:this.track}],getReceivers:()=>[]}};async invite(options){this.lastInvite=options;this.sessionDescriptionHandlerOptionsReInvite=options.sessionDescriptionHandlerOptions;if(this.rejectHold)options.requestDelegate.onReject();else options.requestDelegate.onAccept();}async accept(){this.state='Established';this.stateChange.emit(this.state);}async bye(){this.state='Terminated';this.stateChange.emit(this.state);}async reject(){this.state='Terminated';this.stateChange.emit(this.state);}}
  const SIP={UserAgent,Registerer,Invitation,RegistererState:{Registered:'Registered'},SessionState:{Initial:'Initial',Establishing:'Establishing',Established:'Established',Terminated:'Terminated'}};
  vm.runInNewContext(source,{window,document,SIP,MediaStream:class {getTracks(){return [];}},console,setTimeout,clearTimeout,setInterval:()=>1,clearInterval:()=>{}});
  return {window,events,agents,toast,Invitation,status};
}
test('incoming call can be answered, retained across workspace navigation, and ended',async()=>{
 const x=setup(); await new Promise(resolve=>setImmediate(resolve));
 assert.equal(x.agents.length,1);
 const invite=new x.Invitation(); x.agents[0].options.delegate.onInvite(invite);
 assert.equal(x.toast.hidden,false);assert.equal(x.toast.children['[data-global-answer]'].hidden,false);
 await x.toast.children['[data-global-answer]'].handlers.click();assert.equal(invite.state,'Established');
 const childStatus=node();x.window.karossyWorkspaceFrame={contentDocument:{querySelector:()=>null,querySelectorAll:()=>[childStatus]}};
 x.events['karossy:workspace-loaded']();assert.equal(childStatus.textContent,'Call connected');assert.equal(x.agents.length,1);
 await x.toast.children['[data-global-end]'].handlers.click();assert.equal(invite.state,'Terminated');assert.equal(x.toast.hidden,true);
});
test('decline rejects the invitation and a second caller cannot replace a current call',async()=>{
 const x=setup();await new Promise(resolve=>setImmediate(resolve));
 const a=new x.Invitation(),b=new x.Invitation();x.agents[0].options.delegate.onInvite(a);x.agents[0].options.delegate.onInvite(b);
 assert.equal(b.state,'Terminated');assert.equal(a.state,'Initial');
 await x.toast.children['[data-global-end]'].handlers.click();assert.equal(a.state,'Terminated');assert.equal(x.toast.hidden,true);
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
