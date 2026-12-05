/* Bounded polling for database notifications and the user's current My Work filters. */
(() => {
 'use strict';
 function start(win) {
  const doc=win.document,feed=doc.getElementById('workspace-notifications'),work=doc.getElementById('my-work-live');
  if(!feed)return null;
  const status=doc.querySelector('[data-live-message]');
  let timer=null,stopped=false,inFlight=false,failures=0,lastWorkCheck=Date.now(),dirty=false,pending=false,pendingNotifications=null;
  let workVersion=work?.dataset.version||'0',fingerprint=work?.dataset.fingerprint||'',notificationVersion=feed.dataset.version||'';
  let controller=null;
  const say=message=>{if(status)status.textContent=message;};
  const active=()=>!doc.hidden&&!doc.getElementById('app-fullscreen-host');
  const editing=()=>!!doc.querySelector('[data-smart-popup]:not([hidden]),.modal.show')||dirty||!!work?.contains(doc.activeElement)&&doc.activeElement.matches('input,select,textarea,[contenteditable="true"]');
  const schedule=(ms=10000)=>{win.clearTimeout(timer);if(!stopped)timer=win.setTimeout(tick,ms);};
  function applyNotifications(payload){
   const badge=feed.querySelector('[data-unread-count]');
   if(badge){badge.style.removeProperty('display');badge.hidden=payload.unread_count===0;badge.textContent=payload.unread_count>99?'99+':String(payload.unread_count);}
   const menu=feed.querySelector('.notification-dropdown');
   if(typeof payload.notifications_html==='string'){
    if(menu?.classList.contains('show')){pendingNotifications=payload;return;}
    if(menu)menu.innerHTML=payload.notifications_html;
   }
   notificationVersion=payload.notifications_version;feed.dataset.version=notificationVersion;pendingNotifications=null;
  }
  function verifyViewer(payload){
   if(payload.viewer_id!==Number(feed.dataset.userId)){
    stopped=true;win.clearTimeout(timer);if(work)work.replaceChildren();feed.querySelector('.notification-dropdown')?.replaceChildren();const badge=feed.querySelector('[data-unread-count]');if(badge)badge.hidden=true;say('Account changed. Reload to open your workspace.');throw Error('access');
   }
  }
  async function checked(response){
   if(response.status===401||response.status===403){
    stopped=true;win.clearTimeout(timer);if(work)work.replaceChildren();
    say(response.status===401?'Session expired. Sign in again to see your work.':'Your access changed. Open My work again.');
    const badge=feed.querySelector('[data-unread-count]');if(badge)badge.hidden=true;
    feed.querySelector('.notification-dropdown')?.replaceChildren();
    throw Error('access');
   }
   if(!response.ok)throw Error('network');return response.json();
  }
  async function refreshWork(version,signal){
   if(!work)return;
   if(String(version)===workVersion&&Date.now()-lastWorkCheck<60000&&!pending)return;
   if(editing()){pending=true;say('Updates waiting · finish your filter changes, then apply or refresh.');return;}
   const payload=await checked(await win.fetch(win.location.href,{credentials:'same-origin',cache:'no-store',signal,headers:{Accept:'application/json','X-My-Work-Refresh':'1'}}));
   verifyViewer(payload);
   if(typeof payload.html!=='string'||typeof payload.fingerprint!=='string'||!Number.isSafeInteger(payload.work_version))throw Error('payload');
   // User may have started typing while the request was in flight.
   if(editing()){pending=true;say('Updates waiting · finish your filter changes, then apply or refresh.');return;}
   if(payload.fingerprint!==fingerprint){
    const top=win.scrollY;work.innerHTML=payload.html;win.AppUI?.enhance(work);win.scrollTo(0,top);
    fingerprint=payload.fingerprint;work.dataset.fingerprint=fingerprint;
   }
   workVersion=String(payload.work_version);work.dataset.version=workVersion;lastWorkCheck=Date.now();pending=false;
   say('Up to date · '+new win.Date().toLocaleTimeString([], {hour:'2-digit',minute:'2-digit',second:'2-digit'}));
  }
  async function tick(){
   win.clearTimeout(timer);if(stopped||inFlight)return;
   if(!active()){schedule();return;}
   inFlight=true;controller=new win.AbortController();const timeout=win.setTimeout(()=>controller?.abort(),20000);
   try{
    const url=new win.URL(feed.dataset.feedUrl,win.location.href);if(notificationVersion)url.searchParams.set('notifications_version',notificationVersion);
    const payload=await checked(await win.fetch(url.href,{credentials:'same-origin',cache:'no-store',signal:controller.signal,headers:{Accept:'application/json'}}));
    if(!Number.isSafeInteger(payload.work_version)||!Number.isSafeInteger(payload.unread_count)||payload.unread_count<0||typeof payload.notifications_version!=='string')throw Error('payload');
    verifyViewer(payload);applyNotifications(payload);await refreshWork(payload.work_version,controller.signal);failures=0;
    if(work&&!pending&&status?.textContent.startsWith('Connection'))say('Connected · automatic updates resumed');
   }catch(error){if(!stopped){failures++;say('Connection interrupted · retrying automatically.');}}
   finally{win.clearTimeout(timeout);inFlight=false;controller=null;schedule(Math.min(60000,10000*Math.pow(2,Math.min(failures,3))));}
  }
  work?.addEventListener('input',event=>{if(event.target.closest('form'))dirty=true;});
  work?.addEventListener('change',event=>{if(event.target.closest('form'))dirty=true;});
  work?.addEventListener('focusout',()=>{if(pending&&!dirty)schedule(0);});
  feed.addEventListener('hidden.bs.dropdown',()=>{if(pendingNotifications)applyNotifications(pendingNotifications);});
  doc.addEventListener('visibilitychange',()=>{if(!doc.hidden)schedule(0);else controller?.abort();});
  doc.addEventListener('workspace:refresh',()=>schedule(0));win.addEventListener('online',()=>schedule(0));
  function stop(){stopped=true;win.clearTimeout(timer);controller?.abort();}
  win.addEventListener('pagehide',stop,{once:true});win.addEventListener('pageshow',event=>{if(event.persisted){stopped=false;schedule(0);}});
  schedule(1000);return {refresh:tick,stop};
 }
 if(typeof module==='object'&&module.exports)module.exports={start};else start(window);
})();
