/* Shared Bootstrap 5 behaviors. Runs on each document, including upload responses. */
(() => {
 'use strict';
 const doc=document;
 let fieldSequence=0;
 function enhance(root=doc) {
  const all=selector=>[...(root.matches?.(selector)?[root]:[]),...root.querySelectorAll(selector)];
  for(const [selector,name] of [['[data-bs-toggle="tooltip"]','Tooltip'],['[data-bs-toggle="popover"]','Popover']]) {
   all(selector).forEach(el=>window.bootstrap?.[name]?.getOrCreateInstance(el,{container:doc.body}));
  }
  all('label:not([for])').forEach(label=>{
   if(label.querySelector('input,select,textarea'))return;
   const controls=label.parentElement?.querySelectorAll('input:not([type="hidden"]),select,textarea');
   if(controls?.length!==1)return;
   const control=controls[0];
   if(!control.id){do{fieldSequence++;control.id='app-field-'+fieldSequence;}while(doc.querySelectorAll('#'+control.id).length>1);}
   label.htmlFor=control.id;
  });
  all('.input-group-append,.input-group-prepend').forEach(el=>el.replaceWith(...el.childNodes));
  if(window.jQuery?.fn.select2) all('select.js-example-basic-single').forEach(el=>{
   if(window.SmartSelects){window.SmartSelects.enhance(el);return;}
   if(!window.jQuery(el).data('select2')) window.jQuery(el).select2({width:'100%',dropdownParent:window.jQuery(el.closest('.modal')||doc.body)});
  });
  all('.btn-close').forEach(el=>{if(!el.hasAttribute('aria-label'))el.setAttribute('aria-label','Close');});
  all('.modal').forEach(el=>{if(!el.hasAttribute('tabindex'))el.tabIndex=-1;});
 }
 const approved=new WeakSet();
 let pending=null;
 doc.addEventListener('submit',event=>{
  const form=event.target;
  if(!form.matches('form[data-confirm]'))return;
  if(approved.has(form)){approved.delete(form);return;}
  const dialog=doc.getElementById('app-confirm-dialog');
  if(!dialog||!window.bootstrap?.Modal)return;
  event.preventDefault();
  pending={form,submitter:event.submitter,focus:doc.activeElement};
  dialog.querySelector('#app-confirm-message').textContent=form.dataset.confirm||'Continue with this action?';
  window.bootstrap.Modal.getOrCreateInstance(dialog).show();
 },true);
 doc.addEventListener('click',event=>{
  if(!event.target.closest('[data-confirm-accept]')||!pending)return;
  const current=pending;pending=null;
  window.bootstrap.Modal.getOrCreateInstance(doc.getElementById('app-confirm-dialog')).hide();
  approved.add(current.form);
  try{current.form.requestSubmit(current.submitter||undefined);}finally{approved.delete(current.form);}
 });
 doc.addEventListener('hidden.bs.modal',event=>{
  if(event.target.id==='app-confirm-dialog'&&pending){pending.focus?.focus();pending=null;}
 });
 doc.addEventListener('shown.bs.modal',event=>enhance(event.target));
 const start=()=>{
  const loader=doc.getElementById("global-loader");if(loader)loader.hidden=true;
  enhance();
  const invalid=doc.querySelector('.is-invalid,[aria-invalid="true"]');
  if(invalid&&!doc.querySelector('.modal.show')) invalid.focus({preventScroll:false});
  let scheduled=false;
  new MutationObserver(records=>{
   if(!scheduled&&records.some(r=>[...r.addedNodes].some(n=>n.nodeType===1))){scheduled=true;queueMicrotask(()=>{scheduled=false;enhance();});}
  }).observe(doc.body,{childList:true,subtree:true});
 };
 window.AppUI={enhance};
 if(doc.readyState==='loading')doc.addEventListener('DOMContentLoaded',start,{once:true});else start();
})();
