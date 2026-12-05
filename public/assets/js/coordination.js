(() => {
 'use strict';
 const all=document.getElementById('select-work'), choices=[...document.querySelectorAll('.work-select:not(:disabled)')];
 const count=()=>{const n=choices.filter(c=>c.checked).length;const badge=document.getElementById('selection-count');if(badge)badge.textContent=n;if(all){all.checked=n>0&&n===choices.length;all.indeterminate=n>0&&n<choices.length;}};
 all?.addEventListener('change',()=>{choices.forEach(c=>c.checked=all.checked);count();});choices.forEach(c=>c.addEventListener('change',count));count();
 const department=document.getElementById('team-dept'), supervisor=document.getElementById('team-supervisor');
 const filterSupervisors=()=>{if(!supervisor)return;[...supervisor.options].forEach(o=>{if(o.value){o.hidden=o.dataset.department!==department.value;o.disabled=o.hidden;}});if(supervisor.selectedOptions[0]?.disabled)supervisor.value='';};department?.addEventListener('change',filterSupervisors);filterSupervisors();
 const team=document.getElementById('assignment-team');const people=()=>[...document.querySelectorAll('#assignment-members .coord-person')];
 const showCrew=()=>{let n=0;people().forEach(p=>{p.hidden=p.dataset.team!==team.value;if(!p.hidden)n++;p.querySelectorAll('input').forEach(i=>{const record=p.querySelector('.crew-check');if(i.dataset.initialDisabled===undefined)i.dataset.initialDisabled=i.disabled?'1':'0';i.disabled=p.hidden||i.dataset.initialDisabled==='1';if(p.hidden)i.checked=false;});});const empty=document.getElementById('crew-empty');if(empty){empty.hidden=n>0;empty.textContent=team.value?'This team has no active members. Add an operator through Manage team.':'Choose a team to see its members.';}};team?.addEventListener('change',showCrew);if(team)showCrew();
 document.querySelectorAll('.crew-primary').forEach(r=>r.addEventListener('change',()=>{r.closest('.coord-person').querySelector('.crew-check').checked=true;}));
 document.querySelectorAll('.crew-check').forEach(c=>c.addEventListener('change',()=>{if(!c.checked){const r=c.closest('.coord-person').querySelector('.crew-primary');if(r)r.checked=false;}}));
 const form=document.getElementById('coord-assignment'),check=document.getElementById('check-availability'),status=document.getElementById('availability-status');let generation=0;
 const invalidate=()=>{generation++;if(status)status.textContent='Schedule or crew changed. Check availability again.';document.querySelectorAll('.availability-label').forEach(l=>l.textContent='');};form?.addEventListener('change',invalidate);
 check?.addEventListener('click',async()=>{if(!team.value){status.textContent='Choose a team first.';return;}const version=++generation;check.disabled=true;status.textContent='Checking schedule…';try{const data=new FormData(form),params=new URLSearchParams();for(const [k,v]of data)if(k!=='_token'&&k!=='reason'&&k!=='request_key')params.append(k,v);const response=await fetch(form.dataset.availabilityUrl+'?'+params,{headers:{Accept:'application/json'},credentials:'same-origin'});const result=await response.json();if(version!==generation)return;if(!response.ok)throw Error(result.message||'Unable to check this schedule.');result.people.forEach(p=>document.querySelectorAll('.availability-label').forEach(l=>{if(l.dataset.user===String(p.id)){l.textContent=p.available?'No scheduled conflict':'Busy during selected interval';l.classList.toggle('text-warning',!p.available);l.classList.toggle('text-info',p.available);}}));status.textContent=result.people.every(p=>p.available)?'No scheduled conflicts found. Availability is checked again when saving.':'Some team members are busy. Choose another crew or schedule.';}catch(e){if(version===generation)status.textContent=e.message;}finally{check.disabled=false;}});

 document.addEventListener('quick-option:created',event=>{
  if(event.target!==team)return;const host=document.getElementById('assignment-members');
  for(const option of event.detail.options){
   for(const member of option.meta.members||[]){
    const card=document.createElement('div');card.className='coord-person';card.dataset.team=option.id;
    const label=document.createElement('label');label.className='form-check';const input=document.createElement('input');input.type='checkbox';input.className='form-check-input crew-check';input.name='member_ids[]';input.value=member.id;input.disabled=!member.record;
    const name=document.createElement('strong');name.textContent=member.name;label.append(input,' ',name);const job=document.createElement('p');job.className='small text-body-secondary';job.textContent=member.job.replaceAll('_',' ');card.append(label,job);
    if(member.job==='operator'){const primary=document.createElement('label');primary.className='form-check';const radio=document.createElement('input');radio.type='radio';radio.className='form-check-input crew-primary';radio.name='primary_operator_id';radio.value=member.id;radio.disabled=!member.record;radio.addEventListener('change',()=>input.checked=true);input.addEventListener('change',()=>{if(!input.checked)radio.checked=false;});primary.append(radio,' Primary operator');card.append(primary);}
    const availability=document.createElement('small');availability.className='availability-label d-block mt-2';availability.dataset.user=member.id;card.append(availability);host.append(card);
   }
  }showCrew();
 });
 const mode=document.getElementById('member-mode');if(mode){const toggle=()=>document.querySelectorAll('[data-account-mode]').forEach(p=>{p.hidden=p.dataset.accountMode!==mode.value;p.querySelectorAll('input,select').forEach(i=>i.disabled=p.hidden);});mode.addEventListener('change',toggle);toggle();}
})();
