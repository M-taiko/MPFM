/* Package assignments are previewed here and always resolved again by the server. */
(function (root) {
 'use strict';
 function start(doc,win) {
  const form=doc.getElementById('package-test-form');if(!form)return;
  const get=id=>doc.getElementById(id),date=get('test-date'),time=get('test-time'),pkg=get('testing-package'),supervisor=get('assigned-supervisor'),department=get('package-department'),status=get('package-status'),submit=get('create-test'),retry=get('retry-packages'),equipment=get('package-equipment'),list=get('equipment-list');
  let options=[],version=0,controller,desired=pkg.dataset.previous;
  function render() {
   const selected=options.find(p=>String(p.id)===pkg.value);
   supervisor.value=selected?.supervisor||'';department.value=selected?.department||'Well Testing';
   status.textContent=selected?.message||(options.length?'Choose a package to see its assigned supervisor.':'No assigned testing packages are available to you at this time. Change the schedule or contact your department admin.');
   submit.disabled=!selected?.ready;equipment.hidden=!selected;list.replaceChildren();
   if(selected){const rows=selected.equipment.length?selected.equipment:[{name:'No equipment items have been registered for this package at this time.'}];for(const row of rows){const li=doc.createElement('li');li.textContent=row.name+(row.code?' · '+row.code:'');list.append(li);}}
  }
  async function refresh() {
   const own=++version;controller?.abort();controller=new win.AbortController();
   desired=pkg.value||desired;options=[];pkg.disabled=true;submit.disabled=true;supervisor.value='';equipment.hidden=true;retry.hidden=true;
   pkg.replaceChildren(new win.Option('Checking assignments…',''));
   if(!date.value||!time.value){status.textContent='Choose a date and time to load package assignments.';return;}
   status.textContent='Checking package assignments…';
   const url=new win.URL(form.dataset.contextUrl,win.location.href);url.searchParams.set('test_date',date.value);url.searchParams.set('test_time',time.value);
   const currentController=controller;const timeout=win.setTimeout(()=>currentController.abort(),15000);
   try {
    const response=await win.fetch(url,{headers:{Accept:'application/json'},signal:controller.signal,cache:'no-store'});
    if(!response.ok)throw new Error('load');const data=await response.json();if(own!==version)return;
    options=data.packages;pkg.replaceChildren(new win.Option(options.length?'Select testing package':'No assigned packages',''));
    options.forEach(p=>pkg.add(new win.Option(p.code+' · '+p.name,p.id)));
    pkg.value=options.some(p=>String(p.id)===String(desired))?String(desired):options.length===1?String(options[0].id):'';
    pkg.disabled=!options.length;desired=pkg.value;render();pkg.dispatchEvent(new win.Event('change',{bubbles:true}));
   } catch(error){if(own!==version)return;status.textContent='Unable to load assignments. Retry before creating the test.';retry.hidden=false;}
   finally{win.clearTimeout(timeout);}
  }
  pkg.addEventListener('change',()=>{desired=pkg.value;render();});date.addEventListener('change',refresh);time.addEventListener('change',refresh);retry.addEventListener('click',refresh);
  form.addEventListener('submit',e=>{if(submit.disabled){e.preventDefault();return;}submit.disabled=true;submit.textContent='Creating test…';});
  const fields=JSON.parse(get('test-field-options').textContent),field=get('field'),tower=get('tower'),well=get('well');
  function fill(el,rows,selected,label){el.replaceChildren(new win.Option(label,''));rows.forEach(r=>el.add(new win.Option(r.name,r.id,false,String(r.id)===String(selected))));el.disabled=!rows.length;}
  function wells(selected){const f=fields.find(r=>r.id==field.value),t=f?.towers.find(r=>r.id==tower.value);fill(well,t?.wells||[],selected,t?'Select well':'Select a tower / site first');}
  function towers(selected,selectedWell){const f=fields.find(r=>r.id==field.value);fill(tower,f?.towers||[],selected,f?'Select tower / site':'Select a field first');wells(selectedWell);}
  field.addEventListener('change',()=>towers(null,null));tower.addEventListener('change',()=>wells(null));towers(tower.dataset.previous,well.dataset.previous);refresh();
 }
 if(typeof module!=='undefined')module.exports={start};else start(root.document,root);
})(typeof window!=='undefined'?window:globalThis);
