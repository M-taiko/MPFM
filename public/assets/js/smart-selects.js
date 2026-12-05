/* Native form values remain authoritative; enhancement sends one real change event. */
(() => {
 'use strict';
 function start(win){
  const doc=win.document,configNode=doc.getElementById('quick-options-config');if(!configNode)return null;
  const config=JSON.parse(configNode.textContent),widgets=new WeakMap(),liveWidgets=new Set();let sequence=0,active=null;
  const modal=doc.getElementById('quick-option-modal'),body=modal?.querySelector('[data-quick-body]'),title=modal?.querySelector('#quick-option-title'),back=modal?.querySelector('[data-quick-back]');
  let parentModal=null,target=null,frames=[],busy=false,loadVersion=0;
  const element=(tag,cls,text)=>{const e=doc.createElement(tag);if(cls)e.className=cls;if(text!==undefined)e.textContent=text;return e;};
  async function request(url,options={}){const controller=new win.AbortController(),timer=win.setTimeout(()=>controller.abort(),20000);try{return await win.fetch(url,{...options,signal:controller.signal});}finally{win.clearTimeout(timer);}}
  const baseName=s=>(s.name||'').replace(/\[\]$/,'');
  const kinds={oil_field_id:'field',oil_field_ids:'field',tower_id:'tower',tower_ids:'tower',oil_string_id:'well',oil_string_ids:'well',test_vessel_id:'unit',test_vessel_ids:'unit',department_id:'department',department_ids:'department',department:'department',supervisor_id:'supervisor',team_id:'team',user_id:'user',user_ids:'user',roles:'role',role_id:'role',permissions:'permission',permission_id:'permission'};
  const kindOf=s=>s.dataset.quickKind||kinds[baseName(s)]||({oilFieldFilter:'field',towerFilter:'tower',userFilter:'user',testVesselFilter:'unit',vesselFilter:'unit',oilStringFilter:'well'})[s.id];
  function contextOf(s){
   const form=s.closest('form'),context={};
   for(const e of [form,s]){try{Object.assign(context,JSON.parse(e?.dataset.quickContext||'{}'));}catch{}}
   for(const key of ['department_id','oil_field_id','tower_id','team_id']){
    const input=form?.querySelector('[name="'+key+'"],[name="'+key+'[]"]');
    if(input&&input!==s){const values=input.tagName==='SELECT'?[...input.selectedOptions].filter(o=>o.value).map(o=>o.value):[input.value];if(values.length===1&&/^\d+$/.test(values[0]))context[key]=values[0];}
   }
   return context;
  }
  function labelOf(s){return s.getAttribute('aria-label')||s.labels?.[0]?.textContent.trim()||baseName(s).replaceAll('_',' ')||'Choose an option';}
  function emit(s){s.dispatchEvent(new win.Event('change',{bubbles:true}));}
  function sync(w){
   if(!w.select.isConnected)return;
   const s=w.select,chosen=[...s.selectedOptions].filter(o=>o.value&&!o.hidden);
   w.button.textContent=chosen.length?(s.multiple?chosen.length+' selected · '+chosen.slice(0,2).map(o=>o.textContent.trim()).join(', '):chosen[0].textContent.trim()):(s.multiple&&!s.dataset.multiFilter?'Choose one or more…':s.options[0]?.textContent||'Choose…');
   w.button.disabled=s.disabled;w.button.setAttribute('aria-label',labelOf(s)+': '+w.button.textContent);
   if(w.add)w.add.disabled=s.disabled;
   if(active===w)render(w);
  }
  function close(focus=false){if(!active)return;const previous=active;active=null;previous.popup.hidden=true;previous.button.setAttribute('aria-expanded','false');if(focus&&previous.button.isConnected)previous.button.focus();}
  function position(w){const rect=w.button.getBoundingClientRect(),space=win.innerHeight-rect.bottom;
   Object.assign(w.popup.style,{left:Math.max(8,Math.min(rect.left,win.innerWidth-Math.min(rect.width,win.innerWidth-16)-8))+'px',width:Math.min(Math.max(rect.width,250),win.innerWidth-16)+'px',maxHeight:Math.max(160,Math.min(380,space>200?space-12:rect.top-12))+'px',top:(space>200?rect.bottom+4:Math.max(8,rect.top-Math.min(380,rect.top-12)))+'px'});
  }
  function optionsFor(w){const q=w.search.value.trim().toLocaleLowerCase();return [...w.select.options].filter(o=>o.value&&!o.hidden&&!o.disabled&&(!o.parentElement.disabled)&&o.textContent.toLocaleLowerCase().includes(q));}
  function render(w){
   w.list.replaceChildren();const options=optionsFor(w),shown=options.slice(0,100);
   for(const option of shown){const b=element('button','smart-select-option',option.textContent.trim());b.type='button';b.tabIndex=-1;b.setAttribute('role','option');b.setAttribute('aria-selected',String(option.selected));b.dataset.value=option.value;
    b.addEventListener('click',()=>{if(!w.select.multiple){for(const o of w.select.options)o.selected=false;}option.selected=w.select.multiple?!option.selected:true;emit(w.select);sync(w);if(!w.select.multiple)close(true);});w.list.append(b);
   }
   if(!shown.length)w.list.append(element('p','small text-body-secondary p-2','No matching options.'));
   w.hint.textContent=w.loading?'Searching…':options.length>100?'Showing 100 matches. Narrow your search.':w.more?'More results available. Type a more specific name.':(w.select.multiple?'Select multiple options, then choose Done.':'Choose one option.');
   w.all.hidden=!w.select.multiple;w.done.hidden=!w.select.multiple;w.clear.hidden=w.select.required&&!w.select.multiple;
  }
  async function remote(w,q='',initial=false){
   if(!w.select.dataset.remoteOptions)return;const version=++w.remoteVersion;w.loading=true;render(w);
   const url=new win.URL(config.base+'/'+kindOf(w.select)+'/options',win.location.href);const context=contextOf(w.select);for(const[k,v]of Object.entries(context))url.searchParams.set(k,v);
   if(q)url.searchParams.set('q',q);if(initial&&context[baseName(w.select)])url.searchParams.set('selected',context[baseName(w.select)]);
   try{const response=await request(url,{credentials:'same-origin',headers:{Accept:'application/json'}});if(!response.ok)throw Error();const data=await response.json();if(version!==w.remoteVersion||!w.select.isConnected)return;
    const selected=new Set([...w.select.selectedOptions].map(o=>o.value));const previous=initial?(context[baseName(w.select)]||''):'';
    [...w.select.options].forEach(o=>{if(o.value&&!o.selected)o.remove();});
    for(const item of data.options){let option=[...w.select.options].find(o=>o.value===String(item.id));if(!option){option=new win.Option(item.text,String(item.id));w.select.add(option);}for(const[k,v]of Object.entries(item.meta||{})){if(typeof v!=='object')option.dataset[k.replace(/_([a-z])/g,(_,c)=>c.toUpperCase())]=v;}if(item.meta?.department_id)option.dataset.department=item.meta.department_id;option.selected=selected.has(option.value)||String(previous)===option.value;}
    w.more=data.more;if(previous)emit(w.select);sync(w);
   }catch{if(version===w.remoteVersion){w.hint.textContent='Unable to load choices. Search again to retry.';}}
   finally{if(version===w.remoteVersion){w.loading=false;if(active===w)render(w);}}
  }
  function open(w){if(w.select.disabled)return;close();active=w;w.popup.hidden=false;w.button.setAttribute('aria-expanded','true');w.search.value='';position(w);render(w);w.search.focus();}
  function enhance(root=doc){
   const selects=[...(root.tagName==='SELECT'?[root]:[]),...root.querySelectorAll('select')];
   for(const s of selects){
    if(widgets.has(s)||s.dataset.nativeSelect==='1'||s.closest('[hidden]'))continue;
    if(win.jQuery?.(s).data('select2'))win.jQuery(s).select2('destroy');
    const box=element('div','smart-select-control'),button=element('button','form-select smart-select-toggle'),popup=element('div','smart-select-popup');button.type='button';button.id='smart-select-toggle-'+(++sequence);popup.hidden=true;popup.dataset.smartPopup='';popup.id='smart-select-popup-'+sequence;
    button.setAttribute('role','combobox');button.setAttribute('aria-expanded','false');button.setAttribute('aria-haspopup','listbox');button.setAttribute('aria-controls',popup.id);
    const search=element('input','form-control smart-select-search');search.type='search';search.placeholder='Search choices…';search.setAttribute('aria-label','Search '+labelOf(s));
    const list=element('div','smart-select-results');list.setAttribute('role','listbox');list.id=popup.id+'-list';list.setAttribute('aria-label',labelOf(s));list.setAttribute('aria-multiselectable',String(s.multiple));
    const tools=element('div','smart-select-tools'),all=element('button','btn btn-sm btn-outline-info','Select matching'),clear=element('button','btn btn-sm btn-outline-secondary','Clear'),done=element('button','btn btn-sm btn-primary','Done'),hint=element('p','small text-body-secondary smart-select-hint');
    for(const b of[all,clear,done])b.type='button';tools.append(all,clear,done);popup.append(search,list,hint,tools);box.append(button);s.after(box);(s.closest('.modal')||doc.body).append(popup);
    const w={select:s,box,button,popup,search,list,hint,all,clear,done,remoteVersion:0};widgets.set(s,w);liveWidgets.add(w);s.classList.add('smart-select-original');s.tabIndex=-1;s.setAttribute('aria-hidden','true');
    button.addEventListener('click',()=>active===w?close():open(w));button.addEventListener('keydown',e=>{if(['ArrowDown','ArrowUp'].includes(e.key)){e.preventDefault();open(w);}});
    popup.addEventListener('keydown',e=>{const choices=[...list.querySelectorAll('[role=option]')];if(e.key==='Escape'){e.preventDefault();close(true);}else if(['ArrowDown','ArrowUp'].includes(e.key)){e.preventDefault();const current=choices.indexOf(doc.activeElement),next=current+(e.key==='ArrowDown'?1:-1);choices[(next+choices.length)%choices.length]?.focus();}else if(e.key==='Enter'&&doc.activeElement===search){e.preventDefault();choices[0]?.click();}});
    let searchTimer;search.addEventListener('input',()=>{render(w);win.clearTimeout(searchTimer);searchTimer=win.setTimeout(()=>remote(w,search.value),250);});
    all.addEventListener('click',()=>{for(const o of optionsFor(w))o.selected=true;emit(s);sync(w);});clear.addEventListener('click',()=>{for(const o of s.options)o.selected=false;if(!s.multiple&&s.options.length)s.selectedIndex=0;emit(s);sync(w);});done.addEventListener('click',()=>close(true));
    s.addEventListener('change',()=>{button.removeAttribute('aria-invalid');sync(w);});s.addEventListener('invalid',e=>{e.preventDefault();if(active?.button.getAttribute('aria-invalid')==='true')return;button.setAttribute('aria-invalid','true');open(w);w.hint.textContent='Choose a value for '+labelOf(s)+'.';});
    win.jQuery?.(s).on('change.smartNative',()=>sync(w));
    const observer=new win.MutationObserver(()=>sync(w));w.observer=observer;observer.observe(s,{childList:true,subtree:true,attributes:true,attributeFilter:['disabled','hidden','selected','label']});
    const kind=kindOf(s);if(kind&&config.capabilities[kind]?.allowed&&s.dataset.noQuickAdd!=='1'){
     const add=element('button','btn btn-sm btn-outline-info smart-select-add','＋ Add new');add.type='button';add.setAttribute('aria-label','Add new '+config.capabilities[kind].label);add.addEventListener('click',()=>launch(s));box.append(add);w.add=add;
    }
    sync(w);if(s.dataset.remoteOptions)remote(w,'',true);
   }
  }
  function applyOptions(s,items){
   const key=s.dataset.quickValue||(baseName(s)==='department'?'code':(['roles','permissions'].includes(baseName(s))?'name':'id'));
   if(!s.multiple)for(const o of s.options)o.selected=false;
   items.forEach((item,index)=>{const value=String(key==='code'?item.meta.code:key==='name'?item.name:item.id);let option=[...s.options].find(o=>o.value===value&&(!item.meta?.department_id||!o.dataset.department||String(o.dataset.department)===String(item.meta.department_id)));if(!option){option=new win.Option(item.text,value);s.add(option);}option.textContent=item.text;if(item.meta?.department_id)option.dataset.department=item.meta.department_id;option.disabled=false;option.hidden=false;option.selected=s.multiple||index===0;});
   emit(s);s.dispatchEvent(new win.CustomEvent('quick-option:created',{bubbles:true,detail:{kind:kindOf(s),options:items}}));const widget=widgets.get(s);if(widget)sync(widget);
  }
  function showError(message){const alert=body.querySelector('[data-quick-errors]')||element('div','alert alert-danger');if(!alert.parentNode)body.prepend(alert);alert.hidden=false;alert.textContent=message;alert.setAttribute('role','alert');}
  function restore(){const frame=frames.pop();if(!frame)return;body.replaceChildren(...frame.nodes);target=frame.target;title.textContent=frame.title;back.hidden=frames.length===0;enhance(body);}
  async function load(s){
   target=s;const kind=kindOf(s),version=++loadVersion;title.textContent='Add '+config.capabilities[kind].label;body.replaceChildren(element('p','text-body-secondary','Loading form…'));back.hidden=frames.length===0;
   const context=contextOf(s),url=new win.URL(config.base+'/'+kind+'/create',win.location.href);for(const[k,v]of Object.entries(context))url.searchParams.set(k,v);
   try{const r=await request(url,{credentials:'same-origin',headers:{Accept:'text/html'}});if(!r.ok)throw Error(r.status===403?'You do not have permission to add this item.':'Could not load the form.');const html=await r.text();if(version!==loadVersion)return;body.innerHTML=html;if(!body.querySelector('#quick-option-form'))throw Error('Session expired or the form could not be loaded. Reload and try again.');enhance(body);win.AppUI?.enhance(body);body.querySelector('input:not([type=hidden]),button')?.focus();}catch(e){if(version===loadVersion)showError(e.message);}
  }
  function launch(s){
   close();if(!modal||busy)return;
   if(modal.classList.contains('show')){frames.push({nodes:[...body.childNodes],target,title:title.textContent});load(s);return;}
   frames=[];parentModal=s.closest('.modal.show');
   const show=()=>{load(s);win.bootstrap.Modal.getOrCreateInstance(modal).show();};
   if(parentModal){parentModal.addEventListener('hidden.bs.modal',show,{once:true});win.bootstrap.Modal.getOrCreateInstance(parentModal).hide();}else show();
  }
  modal?.addEventListener('submit',async e=>{
   const form=e.target.closest('#quick-option-form');if(!form)return;e.preventDefault();if(busy)return;busy=true;
   const controls=[...modal.querySelectorAll('button')];controls.forEach(b=>b.disabled=true);
   try{const response=await request(form.action,{method:'POST',credentials:'same-origin',headers:{Accept:'application/json','X-Quick-Option':form.dataset.quickKind,'X-CSRF-TOKEN':doc.querySelector('meta[name=csrf-token]')?.content||''},body:new win.FormData(form)});const payload=await response.json();if(!response.ok){showError(payload.errors?Object.values(payload.errors).flat().join(' '):payload.message||'Could not save this item.');return;}
    const items=payload.options||[payload.option];if(!items.length||items.some(i=>!i?.id||!i.text))throw Error('The save could not be confirmed. Search the choices before retrying.');
    const destination=target;busy=false;
    if(frames.length){restore();applyOptions(destination,items);const w=widgets.get(destination);w?.button.focus();}else{applyOptions(destination,items);win.bootstrap.Modal.getOrCreateInstance(modal).hide();}
   }catch(error){showError(error.name==='AbortError'?'The save could not be confirmed. Search the choices before retrying.':error.message||'The save could not be confirmed. Search the choices before retrying.');}
   finally{busy=false;controls.forEach(b=>b.disabled=false);}
  });
  modal?.addEventListener('click',e=>{if(e.target.closest('[data-quick-back]')&&!busy){loadVersion++;restore();}if(e.target.closest('[data-quick-cancel]')&&!busy){if(frames.length){loadVersion++;restore();}else win.bootstrap.Modal.getOrCreateInstance(modal).hide();}});
  modal?.addEventListener('hide.bs.modal',e=>{if(busy)e.preventDefault();else close();});
  modal?.addEventListener('hidden.bs.modal',()=>{loadVersion++;body.replaceChildren();frames=[];const previous=parentModal;parentModal=null;if(previous?.isConnected){previous.addEventListener('shown.bs.modal',()=>widgets.get(target)?.button.focus(),{once:true});win.bootstrap.Modal.getOrCreateInstance(previous).show();}else widgets.get(target)?.button.focus();});
  doc.addEventListener('pointerdown',e=>{if(active&&!active.box.contains(e.target)&&!active.popup.contains(e.target))close();});
  doc.addEventListener('click',e=>{const label=e.target.closest('label[for]');if(label){const s=doc.getElementById(label.htmlFor),w=widgets.get(s);if(w){e.preventDefault();w.button.focus();}}});
  doc.addEventListener('change',e=>{const s=e.target;if(s.tagName!=='SELECT')return;const form=s.closest('#quick-option-form');if(!form)return;if(['department_id','oil_field_id','tower_id'].includes(baseName(s)))for(const child of form.querySelectorAll('select[data-remote-options]'))if(child!==s){const depends=kindOf(child);if((baseName(s)==='department_id'&&['supervisor','account'].includes(depends))||(baseName(s)==='oil_field_id'&&depends==='tower')||(baseName(s)==='tower_id'&&depends==='well')){for(const o of child.options)o.selected=false;remote(widgets.get(child),'',false);}}});
  doc.addEventListener('reset',()=>win.setTimeout(()=>doc.querySelectorAll('select').forEach(s=>{const w=widgets.get(s);if(w)sync(w);}),0));
  win.addEventListener('resize',()=>{if(active)position(active);});doc.addEventListener('scroll',()=>{if(active)position(active);},true);
  let queued=false;new win.MutationObserver(()=>{if(!queued){queued=true;win.queueMicrotask(()=>{queued=false;if(active&&!active.select.isConnected)close();for(const w of liveWidgets)if(!w.select.isConnected&&!frames.some(f=>f.nodes.some(n=>n===w.select||n.contains?.(w.select)))){w.observer.disconnect();w.popup.remove();w.box.remove();liveWidgets.delete(w);widgets.delete(w.select);}enhance(doc);});}}).observe(doc.body,{childList:true,subtree:true});
  const init=()=>enhance(doc);if(doc.readyState==='loading')doc.addEventListener('DOMContentLoaded',()=>win.setTimeout(init,0),{once:true});else win.setTimeout(init,0);
  win.SmartSelects={enhance,contextOf,launch,refresh(root=doc){root.querySelectorAll('select').forEach(s=>{const w=widgets.get(s);if(w)sync(w);});}};return {enhance,widgets,contextOf,launch,applyOptions,close};
 }
 if(typeof module==='object'&&module.exports)module.exports={start};else start(window);
})();
