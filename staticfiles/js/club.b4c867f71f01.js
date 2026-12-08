(() => {
 const root=document.querySelector('.support-widget'); if(!root)return;
 const en=root.dataset.language==='en';
 const copy=en?{
  welcome:'Marev Stars Help Desk',
  welcomeText:'Ask anything about training, your first free trial, fees, U15 fixtures or club news — or tap a quick topic below:',
  you:'You',
  staff:'Coach / Admin',
  bot:'Marev Stars FC',
  closed:'This conversation is closed. Tap “New chat”.',
  placeholder:'Write your question...',
  error:'Something went wrong.',
  history:'Conversation history',
  noHistory:'No saved conversations on this device yet.',
  connect:'Connect me with a consultant',
  connecting:'Connecting…',
  notificationFailed:'The consultant notification could not be sent.',
  requestFailed:'We could not send the request. Please try again.',
  chips:[
   {label:'Schedule & groups',q:'What is the training schedule and age groups?'},
   {label:'Free first trial',q:'Is the first training session free?'},
   {label:'Fees & card pay',q:'How do I pay the monthly fee online by card?'},
   {label:'U15 matches',q:'Where can I see the U15 match results?'},
   {label:'Club news',q:'Where do you post club news and photos?'},
  ]
 }:{
  welcome:'ФК Марев Старс · Бърз чат',
  welcomeText:'Питайте ни за тренировки, първа безплатна пробна, такси, мачовете на U15 или новините — или изберете тема:',
  you:'Вие',
  staff:'Екип · Консултант',
  bot:'ФК Марев Старс',
  closed:'Този разговор е затворен. Натиснете „Нов чат“.',
  placeholder:'Напишете въпроса си...',
  error:'Възникна проблем.',
  history:'История на разговорите',
  noHistory:'Няма запазени разговори на това устройство.',
  connect:'Свържи ме с консултант',
  connecting:'Свързване…',
  notificationFailed:'Известието до консултанта не беше изпратено.',
  requestFailed:'Не успяхме да изпратим заявката. Опитайте отново.',
  chips:[
   {label:'График и групи',q:'Какъв е графикът и какви са възрастовите групи?'},
   {label:'Безплатна пробна',q:'Първата тренировка безплатна ли е?'},
   {label:'Такса и карта',q:'Как се плаща месечната такса онлайн с карта?'},
   {label:'Мачове U15',q:'Къде са резултатите и програмата на U15?'},
   {label:'Новини',q:'Къде качвате новини и снимки?'},
  ]
 };
 const panel=root.querySelector('.support-panel'), list=root.querySelector('.support-messages'), form=root.querySelector('.support-form'), input=form.querySelector('textarea'), escalate=root.querySelector('.support-escalate'), closeTicket=root.querySelector('.support-close-ticket'), meta=root.querySelector('.support-ticket-meta'), historyBox=root.querySelector('.support-history-list');
 let ticket=localStorage.getItem('marev_support_ticket'), timer, messageFingerprint='';
 const blank='00000000-0000-0000-0000-000000000000', csrf=()=>document.cookie.split('; ').find(x=>x.startsWith('csrftoken='))?.split('=')[1]||'', url=end=>root.dataset.threadUrl.replace(blank,ticket)+end, closeUrl=()=>root.dataset.closeUrl.replace(blank,ticket);
 const api=(u,o={})=>fetch(u,{...o,headers:{'Content-Type':'application/json','X-CSRFToken':csrf()}}).then(async r=>{const raw=await r.text();let d={};try{d=JSON.parse(raw)}catch{}if(!r.ok){const err=Error(d.error||copy.error);err.status=r.status;throw err}return d});
 const save=id=>{const old=JSON.parse(localStorage.getItem('marev_support_history')||'[]');localStorage.setItem('marev_support_history',JSON.stringify([...new Set([id,...old])].slice(0,20)));};
 const fingerprint=rows=>rows.map(x=>`${x.author}|${x.text}|${x.created_at}`).join('\u001f');
 const chatIcon='<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>';
 const draw=rows=>{
  list.innerHTML='';
  if(!rows.length){
   const empty=document.createElement('div');
   empty.className='support-empty';
   empty.innerHTML=`<span>${chatIcon}</span><strong>${copy.welcome}</strong><p>${copy.welcomeText}</p><div class="support-chips"></div>`;
   const chipsWrap=empty.querySelector('.support-chips');
   copy.chips.forEach(c=>{
    const btn=document.createElement('button');
    btn.type='button';
    btn.className='support-chip';
    btn.textContent=c.label;
    btn.onclick=()=>{input.value=c.q;form.requestSubmit()};
    chipsWrap.append(btn);
   });
   list.append(empty);
  }else{
   rows.forEach(x=>{
    const e=document.createElement('article');
    e.className=`support-message support-message-${x.author}`;
    e.innerHTML=`<strong>${x.author==='visitor'?copy.you:x.author==='staff'?copy.staff:copy.bot}</strong><p></p><small>${x.created_at}</small>`;
    e.querySelector('p').textContent=x.text;
    list.append(e);
   });
  }
  list.scrollTop=list.scrollHeight;
  messageFingerprint=fingerprint(rows);
 };
 const state=d=>{const closed=d.status==='archived';if(d.number){meta.textContent=`Ticket #${d.number}`;meta.hidden=false}escalate.hidden=d.escalated||closed;closeTicket.hidden=Boolean(d.escalated)||closed;input.disabled=closed;form.querySelector('button').disabled=closed;input.placeholder=closed?copy.closed:copy.placeholder};
 const clearOld=()=>{const old=JSON.parse(localStorage.getItem('marev_support_history')||'[]').filter(id=>id!==ticket);localStorage.setItem('marev_support_history',JSON.stringify(old));ticket='';localStorage.removeItem('marev_support_ticket');draw([]);messageFingerprint='';escalate.hidden=true;closeTicket.hidden=true;meta.hidden=true;input.disabled=false;form.querySelector('button').disabled=false;input.placeholder=copy.placeholder};
 const load=()=>ticket&&api(url('')).then(d=>{save(ticket);if(fingerprint(d.messages)!==messageFingerprint)draw(d.messages);state(d)}).catch(err=>{if(err.status===404)clearOld();});
 const launcher=root.querySelector('.support-launcher');
 const open=()=>{panel.hidden=false;launcher.hidden=true;launcher.setAttribute('aria-expanded','true');if(!ticket)draw([]);load();clearInterval(timer);timer=setInterval(load,3000)};
 const close=()=>{panel.hidden=true;launcher.hidden=false;launcher.setAttribute('aria-expanded','false');clearInterval(timer)};
 launcher.onclick=open;document.querySelectorAll('.support-open').forEach(x=>x.onclick=open);root.querySelector('.support-close').onclick=close;
 root.querySelector('.support-new').onclick=()=>{ticket='';localStorage.removeItem('marev_support_ticket');draw([]);messageFingerprint='';historyBox.hidden=true;escalate.hidden=true;closeTicket.hidden=true;meta.hidden=true;input.disabled=false;form.querySelector('button').disabled=false;input.placeholder=copy.placeholder;input.focus()};
 root.querySelector('.support-history').onclick=async()=>{const ids=JSON.parse(localStorage.getItem('marev_support_history')||'[]');historyBox.hidden=!historyBox.hidden;if(historyBox.hidden)return;historyBox.innerHTML=`<strong>${copy.history}</strong>`;for(const id of ids){try{const d=await api(root.dataset.threadUrl.replace(blank,id));const b=document.createElement('button');b.textContent=`#${d.number} · ${d.title}`;b.onclick=()=>{ticket=id;localStorage.setItem('marev_support_ticket',id);historyBox.hidden=true;draw(d.messages);state(d);clearInterval(timer);timer=setInterval(load,3000)};historyBox.append(b)}catch(err){if(err.status===404){const old=JSON.parse(localStorage.getItem('marev_support_history')||'[]').filter(saved=>saved!==id);localStorage.setItem('marev_support_history',JSON.stringify(old));}}}if(!historyBox.querySelector('button'))historyBox.insertAdjacentHTML('beforeend',`<p class="small">${copy.noHistory}</p>`);};
 input.onkeydown=e=>{if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();form.requestSubmit()}};
 form.onsubmit=async e=>{e.preventDefault();const text=input.value.trim();if(!text)return;input.disabled=true;try{const d=ticket?await api(url('message/'),{method:'POST',body:JSON.stringify({text})}):await api(root.dataset.startUrl,{method:'POST',body:JSON.stringify({text})});if(!ticket){ticket=d.ticket;localStorage.setItem('marev_support_ticket',ticket);save(ticket)}const hasBot=d.messages.at(-1)?.author==='bot';draw(hasBot?d.messages.slice(0,-1):d.messages);state(d);if(hasBot){list.insertAdjacentHTML('beforeend','<article class="support-message support-typing"><span></span><span></span><span></span></article>');setTimeout(()=>draw(d.messages),650)}input.value=''}catch(err){alert(err.message||copy.error)}input.disabled=false;input.focus()};
 escalate.onclick=async()=>{if(escalate.disabled)return;escalate.disabled=true;escalate.textContent=copy.connecting;try{const d=await api(url('escalate/'),{method:'POST',body:'{}'});draw(d.messages);state(d);if(d.notification&&!d.notification.sent)alert(d.notification.detail||copy.notificationFailed)}catch(err){alert(err.message||copy.requestFailed)}finally{escalate.disabled=false;escalate.textContent=copy.connect}};
 closeTicket.onclick=async()=>{try{const d=await api(closeUrl(),{method:'POST',body:'{}'});draw(d.messages);state(d)}catch(err){alert(err.message||'Възникна проблем.')}};
})();
