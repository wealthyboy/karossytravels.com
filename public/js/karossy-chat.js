(() => {
 const root=document.querySelector('[data-chat-workspace]');if(!root)return;
 const base=root.dataset.base, csrf=document.querySelector('meta[name="csrf-token"]').content;
 const $=s=>document.querySelector(s);let rooms=[],filter=new URLSearchParams(location.search).get('tab')==='customers'?'customer':'staff',room=null,messages=[],reply=null,polling=false,stopped=false;
 const error=message=>{const e=$('[data-chat-error]');e.textContent=message;e.hidden=!message;};
 const api=async(path,options={})=>{const response=await fetch(base+path,{credentials:'same-origin',...options,headers:{Accept:'application/json','X-CSRF-TOKEN':csrf,...options.headers}});const data=response.status===204?null:await response.json().catch(()=>({}));if(!response.ok)throw new Error(Object.values(data?.errors||{}).flat().join(' ')||data?.message||'Could not load chat. Please retry.');return data;};
 const json=(method,data)=>({method,headers:{'Content-Type':'application/json'},body:JSON.stringify(data)});
 const el=(tag,text)=>{const node=document.createElement(tag);if(text!==undefined)node.textContent=text;return node;};
 let attachments=[];
 const list=$('[data-room-list]'), area=$('[data-chat-messages]'), form=$('[data-chat-compose]');
 function renderRooms(){list.replaceChildren();rooms.filter(r=>r.kind===filter).forEach(r=>{const b=el('button',(r.is_private?'🔒 ':'# ')+r.name);b.type='button';b.className='chat-room';b.setAttribute('aria-current',String(room?.id===r.id));b.append(el('small',r.kind==='customer'?(r.assignee?.name||'Waiting for an agent'):r.messages_count+' messages'));b.onclick=()=>open(r);list.append(b);});if(!list.children.length)list.append(el('p',filter==='staff'?'No channels yet. Create one to start.':'No customer conversations assigned.'));}
 const senderName=m=>m.sender?.name||(room?.kind==='customer'?room.name:'Staff');
 function renderMessages(){const bottom=area.scrollHeight-area.scrollTop-area.clientHeight<80;area.replaceChildren();messages.forEach(m=>{const item=el('article');item.className='chat-message'+(m.parent_id?' chat-thread':'');item.append(el('strong',senderName(m)));const time=el('time',new Date(m.created_at).toLocaleString('en-GB',{timeZone:'Africa/Lagos',dateStyle:'medium',timeStyle:'short'}));time.dateTime=m.created_at;item.append(time);if(m.parent_id){const parent=messages.find(x=>x.id===m.parent_id);item.append(el('small','Reply to '+(parent?senderName(parent):'message')));}if(m.body)item.append(el('p',m.body));(m.files||[]).forEach(f=>{const a=el('a','↓ '+f.name);a.href=base+'/files/'+encodeURIComponent(f.id);item.append(a);});const b=el('button','Reply');b.type='button';b.onclick=()=>{reply=m.id;$('[data-reply-preview]').hidden=false;$('[data-reply-preview] span').textContent='Replying to '+(senderName(m));$('#chat-message').focus();};item.append(b);area.append(item);});if(!messages.length)area.append(el('p','No messages yet. Start the conversation.'));if(bottom)area.scrollTop=area.scrollHeight;}
 async function loadMessages(id){let page=1,all=[],data;do{data=await api('/rooms/'+id+'/messages?page='+page++);all.push(...data.data);}while(data.next_page_url&&!stopped&&room?.id===id);if(room?.id!==id||stopped)return;const changed=JSON.stringify(messages)!==JSON.stringify(all);messages=all;if(changed){renderMessages();if(room.kind==='customer'&&!document.hidden)await api('/rooms/'+id+'/read',json('POST',{visitor_messages:all.filter(message=>message.sender_user_id===null).length}));}}
 async function open(r){room=r;messages=[];reply=null;delete form.dataset.retryId;$('#chat-message').value='';clearAttachments();$('[data-reply-preview]').hidden=true;error('');renderRooms();$('[data-room-name]').textContent=r.name;$('[data-room-info]').textContent=r.kind==='customer'?(r.assignee?.name?'Handled by '+r.assignee.name:'Waiting for an available agent'):(r.is_private?'Private staff channel':'Public staff channel');form.hidden=r.status==='closed';$('[data-room-close]').hidden=r.kind!=='customer';$('[data-room-close]').textContent=r.status==='closed'?'Reopen chat':'Close chat';area.replaceChildren(el('p','Loading messages…'));
  const contact=$('[data-room-contact]');
  contact.hidden=true;contact.replaceChildren();
  try{
   if(r.kind==='customer'){
    const details=await api('/rooms/'+r.id);
    if(room?.id!==r.id)return;
    if(details.guest_phone){
     const phone=el('a',details.guest_phone);
     phone.href='tel:'+details.guest_phone;
     contact.append('Phone: ',phone);contact.hidden=false;
    }
   }
   await loadMessages(r.id);
   if(room?.id===r.id)await api('/rooms/'+r.id+'/read',{method:'POST'});
  }catch(e){error(e.message);}}
 async function loadRooms(){let data,page=1,all=[];do{data=await api('/rooms?page='+page++);all.push(...data.data);}while(data.next_page_url&&!stopped);rooms=all;
  const openChats=rooms.filter(r=>r.kind==='customer'&&r.status==='open').length;
  $('[data-filter="customer"]').textContent=openChats?'Customers ('+openChats+')':'Customers';
  if(room?.kind==='customer'){
   const current=rooms.find(r=>r.id===room.id);
   if(!current){room=null;messages=[];form.hidden=true;$('[data-room-close]').hidden=true;$('[data-room-contact]').hidden=true;$('[data-room-name]').textContent='Select a conversation';$('[data-room-info]').textContent='This chat has been reassigned.';area.replaceChildren();}
   else if(current.status!==room.status){room=current;form.hidden=room.status==='closed';$('[data-room-close]').textContent=form.hidden?'Reopen chat':'Close chat';}
  }
  renderRooms();}
 form.onsubmit=async e=>{e.preventDefault();if(!room)return;const id=room.id,body=$('#chat-message'),files=attachments.map(a=>a.file);if(!body.value.trim()&&!files.length)return;if(files.length>5||files.some(f=>f.size>10*1024*1024)){error('Attach up to five files, no more than 10 MB each.');return;}const data=new FormData();data.set('client_id',form.dataset.retryId||(form.dataset.retryId=crypto.randomUUID()));data.set('body',body.value);if(reply)data.set('parent_id',reply);files.forEach(f=>data.append('files[]',f));const button=form.querySelector('[type=submit]');button.disabled=true;try{await api('/rooms/'+id+'/messages',{method:'POST',body:data});delete form.dataset.retryId;body.value='';clearAttachments();reply=null;$('[data-reply-preview]').hidden=true;error('');await loadMessages(id);area.scrollTop=area.scrollHeight;}catch(e){error(e.message);}finally{button.disabled=false;}};
 $('#chat-message').oninput=()=>delete form.dataset.retryId;
 const picker=$('[data-chat-files]'),zone=$('[data-drop-zone]'),previews=$('[data-attachments]');
 function renderAttachments(){previews.replaceChildren();previews.hidden=!attachments.length;attachments.forEach((a,index)=>{const card=el('div');card.className='chat-attachment';if(a.url){const image=el('img');image.src=a.url;image.alt=a.file.name;card.append(image);}const name=el('span',a.file.name);name.append(el('small',(a.file.size/1024/1024>=1?(a.file.size/1024/1024).toFixed(1)+' MB':Math.ceil(a.file.size/1024)+' KB')));card.append(name);const remove=el('button','×');remove.type='button';remove.setAttribute('aria-label','Remove '+a.file.name);remove.onclick=()=>{if(a.url)URL.revokeObjectURL(a.url);attachments.splice(index,1);delete form.dataset.retryId;renderAttachments();};card.append(remove);previews.append(card);});}
 function clearAttachments(){attachments.forEach(a=>{if(a.url)URL.revokeObjectURL(a.url);});attachments=[];picker.value='';renderAttachments();}
 function addFiles(files){const incoming=[...files];if(attachments.length+incoming.length>5){error('Attach up to five files.');return;}if(incoming.some(f=>f.size>10*1024*1024)){error('Each attachment must be no more than 10 MB.');return;}if(incoming.some(f=>!/\.(pdf|jpe?g|png|webp|txt|csv|docx|xlsx)$/i.test(f.name))){error('Use PDF, images, text, CSV, Word or Excel files.');return;}incoming.forEach(file=>attachments.push({file,url:/^image\/(jpeg|png|webp)$/.test(file.type)?URL.createObjectURL(file):null}));delete form.dataset.retryId;error('');renderAttachments();}
 $('[data-add-files]').onclick=()=>picker.click();picker.onchange=()=>{addFiles(picker.files);picker.value='';};
 let dragDepth=0;zone.addEventListener('dragenter',e=>{if(![...e.dataTransfer.types].includes('Files'))return;e.preventDefault();dragDepth++;zone.classList.add('is-dragging');});zone.addEventListener('dragover',e=>{if([...e.dataTransfer.types].includes('Files')){e.preventDefault();e.dataTransfer.dropEffect='copy';}});zone.addEventListener('dragleave',()=>{if(--dragDepth<=0){dragDepth=0;zone.classList.remove('is-dragging');}});zone.addEventListener('drop',e=>{e.preventDefault();dragDepth=0;zone.classList.remove('is-dragging');addFiles(e.dataTransfer.files);});
 $('#chat-message').addEventListener('paste',e=>{if(e.clipboardData.files.length){e.preventDefault();addFiles(e.clipboardData.files);}});
 $('[data-cancel-reply]').onclick=()=>{reply=null;$('[data-reply-preview]').hidden=true;delete form.dataset.retryId;};
 const tabs=document.querySelectorAll('[data-filter]');
 const selectTab=kind=>{filter=kind;tabs.forEach(tab=>tab.setAttribute('aria-pressed',String(tab.dataset.filter===filter)));renderRooms();};
 tabs.forEach(tab=>tab.onclick=()=>selectTab(tab.dataset.filter));
 selectTab(filter);
 const dialog=$('[data-channel-dialog]');
 $('[data-new-channel]').onclick=()=>dialog.showModal();$('[data-channel-cancel]').onclick=()=>dialog.close();
 $('[data-channel-form]').onsubmit=async e=>{e.preventDefault();const f=e.currentTarget,button=f.querySelector('[type=submit]');button.disabled=true;try{const r=await api('/rooms',json('POST',{name:f.elements.name.value,is_private:f.elements.is_private.checked,members:[...f.elements.members.selectedOptions].map(o=>Number(o.value))}));dialog.close();f.reset();filter='staff';await loadRooms();await open(r);}catch(e){dialog.close();error(e.message);}finally{button.disabled=false;}};
 $('[data-room-close]').onclick=async()=>{if(!room)return;try{const updated=await api('/rooms/'+room.id,json('PATCH',{status:room.status==='closed'?'open':'closed'}));await loadRooms();await open(rooms.find(r=>r.id===updated.id)||updated);}catch(e){error(e.message);}};
 async function presence(){const users=await api('/presence'),node=$('[data-chat-presence]'),select=$('[data-channel-members]');node.replaceChildren();users.forEach(u=>node.append(el('div',(u.available?'🟢 ':u.online?'🟡 ':'⚪ ')+u.name)));if(!dialog.open){select.replaceChildren();users.forEach(u=>{const o=el('option',u.name);o.value=u.id;select.append(o);});}}
 async function poll(){if(polling||stopped||document.hidden)return;polling=true;try{await loadRooms();if(room)await loadMessages(room.id);await presence();}catch(e){error(e.message);}finally{polling=false;}}
 const timer=setInterval(poll,5000);window.addEventListener('pagehide',()=>{stopped=true;clearInterval(timer);});poll();
})();
