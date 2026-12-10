(function (root) {
    'use strict';
    root.WellTestLive = {mount:function (config) {
        const $=id=>document.getElementById(id), parser=root.WellTestPaste;
        const records=new Map(), wells=new Map(config.wells.map(w=>[Number(w.id),w]));
        let cursor=null, timer=null, polling=false, pending=null, saving=false, source='manual', hasEarlier=false, stopped=false, idlePolls=0;
        let restoring=true,stepTouched=false,refreshSteps=()=>{},draftStorage=null;try{draftStorage=root.localStorage;}catch(_){}
        function persistDraft(){
            if(restoring||!config.canRecord||!config.userId||!root.WellTestDrafts)return;
            const rows=Array.from($('draft-rows').children).filter(tr=>!untouched(tr)).map(rawRow);
            root.WellTestDrafts.save(draftStorage,config.userId,config.requestId,{rows:rows,pending:pending,well:$('entry-well').value,step:$('entry-step')?.value||'',paste:$('excel-paste').value,source:source});
        }
        function node(tag,text,className) {const el=document.createElement(tag);if(text!=null)el.textContent=text;if(className)el.className=className;return el;}
        function displayTime(value) {return new Intl.DateTimeFormat('en-GB',{timeZone:config.timezone,hour:'2-digit',minute:'2-digit',second:'2-digit'}).format(new Date(value));}
        function nowInput() {
            const parts=new Intl.DateTimeFormat('en-GB',{timeZone:config.timezone,year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',second:'2-digit',hourCycle:'h23'}).formatToParts(new Date());
            const d={};parts.forEach(p=>d[p.type]=p.value);
            return d.year+'-'+d.month+'-'+d.day+'T'+d.hour+':'+d.minute+':'+d.second;
        }
        function message(text,error) {const el=$('save-message');if(!el)return;el.hidden=false;el.className=error?'asset-error live-error':'asset-success';el.textContent=text;}
        function countDraft() {if($('draft-count'))$('draft-count').textContent=$('draft-rows').children.length+' unsaved row(s)';persistDraft();}
        function addRow(values) {
            if($('draft-rows').children.length>=500) {message('Save at most 500 readings per batch.',true);return;}
            const tr=node('tr');
            parser.columns.forEach(key=>{
                const td=node('td'),input=node('input');td.dataset.label=({recorded_at:'Measured at',oil_rate:'Oil rate · B/D',gas_rate:'Gas rate · MMscf/d',water_cut:'Water cut · %',pressure:'Pressure · psia',temperature:'Temperature · °F',gor:'GOR · scf/STB',notes:'Notes',api_gravity:'API gravity',bsw:'BS&W · %',gas_sg:'Gas SG',water_sg:'Water SG'})[key];td.dataset.optional=String(['api_gravity','bsw','gas_sg','water_sg'].includes(key));input.dataset.key=key;input.setAttribute('aria-label',key.replace(/_/g,' '));
                input.type=key==='recorded_at'?'datetime-local':key==='notes'?'text':'number';
                input.value=values && values[key]!=null?String(values[key]).replace(key==='recorded_at'?' ':'\0','T'):key==='recorded_at'?nowInput():'';
                if(key==='recorded_at')input.step='1';
                else if(key==='notes')input.maxLength=2000;
                else {input.step=['api_gravity','bsw','gas_sg','water_sg'].includes(key)?'0.0001':'0.01';input.min=parser.limits[key]?.[0]??0;input.max=parser.limits[key]?.[1]??({api_gravity:100,bsw:100,gas_sg:10,water_sg:5}[key]);}
                input.required=!['gor','notes','api_gravity','bsw','gas_sg','water_sg'].includes(key);td.append(input);tr.append(td);
            });
            const td=node('td'),remove=node('button','Remove','abtn');remove.type='button';remove.addEventListener('click',()=>{tr.remove();countDraft();});td.append(remove);tr.append(td);$('draft-rows').append(tr);if(values&&['api_gravity','bsw','gas_sg','water_sg'].some(k=>values[k]!==null&&values[k]!==undefined&&values[k]!=='')){$('show-fluid-properties').checked=true;document.querySelector('.live-editor').classList.add('show-fluid');}countDraft();
        }
        function rawRow(tr) {const row={};tr.querySelectorAll('input').forEach(el=>row[el.dataset.key]=el.value);return row;}
        function untouched(tr) {return Array.from(tr.querySelectorAll('input')).filter(el=>el.dataset.key!=='recorded_at').every(el=>el.value==='');}
        function trimRecords(keepEarlier=false){if(records.size<=2000)return;const ids=Array.from(records.keys()).sort((a,b)=>a-b);(keepEarlier?ids.reverse():ids).slice(0,records.size-2000).forEach(id=>records.delete(id));hasEarlier=true;}
        function renderRecords(highlight) {
            const selected=[...$('filter-well').selectedOptions].map(o=>o.value).filter(Boolean),body=$('saved-rows');body.replaceChildren();
            const rows=Array.from(records.values()).filter(r=>!selected.length || selected.includes(String(r.well_id))).sort((a,b)=>b.id-a.id);
            const fragment=document.createDocumentFragment();
            rows.forEach(r=>{
                const tr=node('tr');tr.dataset.id=r.id;if(highlight && highlight.has(r.id))tr.classList.add('reading-new');
                const well=node('td',r.well);well.append(node('small','#'+r.id+' · '+r.source+(r.excluded?' · EXCLUDED: '+r.quality_reason:'')));tr.append(well,node('td',r.recorded_at));
                ['oil_rate','gas_rate','water_cut','pressure','temperature','gor','api_gravity','bsw','gas_sg','water_sg'].forEach(k=>tr.append(node('td',r[k]==null?'—':Number(r[k]).toLocaleString('en-US',{maximumFractionDigits:2}),'live-number')));
                const operator=node('td',r.operator);operator.append(node('small',new Intl.DateTimeFormat('en-GB',{timeZone:config.timezone,dateStyle:'short',timeStyle:'medium'}).format(new Date(r.saved_at))));tr.append(operator,node('td',r.notes || '—'));fragment.append(tr);
            });
            if(!rows.length){const tr=node('tr'),td=node('td','No saved readings for this selection yet.','asset-empty');td.colSpan=14;tr.append(td);fragment.append(tr);}
            body.append(fragment);$('load-earlier').hidden=!hasEarlier;const analysisEarlier=$('analysis-load-earlier');if(analysisEarlier)analysisEarlier.hidden=!hasEarlier;
            $('history-description').textContent=rows.length+' loaded reading(s) shown · newest saves first · measurement time: '+config.timezone;
        }
        async function json(url,options) {
            const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),15000);
            try {
                const response=await fetch(url,Object.assign({credentials:'same-origin',cache:'no-store'},options,{signal:controller.signal,headers:Object.assign({'Accept':'application/json'},options&&options.headers)}));
                let body;try{body=await response.json();}catch(e){throw Error('The server did not return a valid response. Check your connection or sign-in.');}
                if(!response.ok){const error=Error(body.message || 'Request failed.');error.status=response.status;error.body=body;throw error;}
                return body;
            } finally {clearTimeout(timeout);}
        }
        function feedUrl(extra={}) {const url=new URL(config.feedUrl,location.href);url.searchParams.set('well',$('entry-well')?.value||config.selectedWell);Object.entries(extra).forEach(([key,value])=>url.searchParams.set(key,value));return url;}
        function updateSummary(data) {
            if(data.workspace){config.steps=data.workspace.steps;refreshSteps();}
            document.dispatchEvent(new CustomEvent('well-test:feed',{detail:{workspace:data.workspace,readings:Array.from(records.values())}}));
            $('total-readings').textContent=data.total;$('request-status').textContent=data.status.replace(/_/g,' ');$('last-sync').textContent=displayTime(data.server_time);
            const statuses=$('well-statuses');statuses.replaceChildren();
            data.wells.forEach(w=>{const original=wells.get(Number(w.id));if(original){original.status=w.status;if(w.can_record!==undefined)original.can_record=w.can_record;}statuses.append(node('span',(original?original.name:'Well')+' · '+w.status.replace(/_/g,' ')+' · '+w.count+' readings'));});
            if(config.canRecord && !pending){
                const current=wells.get(Number($('entry-well').value));
                const editable=['open','in_progress'].includes(data.status) && current && current.can_record!==false && ['pending','in_progress','rejected'].includes(current.status);
                $('save-readings').disabled=!editable;if(!saving)$('entry-fields').disabled=!editable;$('save-help').textContent=editable?'Saved readings appear automatically to authorized viewers.':'This well is closed or under review. Select an open well to add readings.';
            }
        }
        async function poll() {
            clearTimeout(timer);if(polling || stopped || document.hidden)return;polling=true;let delay=3000;
            try {
                const first=cursor===null,data=await json(feedUrl(first?{}:{after:cursor}));
                if(first)hasEarlier=data.has_more;
                const added=new Set();data.readings.forEach(r=>{if(!records.has(r.id))added.add(r.id);records.set(r.id,r);});
                trimRecords();idlePolls=added.size?0:idlePolls+1;delay=Math.min(5000,3000+idlePolls*1000);cursor=Math.max(cursor || 0,data.cursor);updateSummary(data);
                if(first || added.size)renderRecords(first?null:added);
                $('feed-error').hidden=true;$('connection-status').className='live-status';$('connection-status').textContent='Live · synchronized '+displayTime(data.server_time);
                if(!first && data.has_more)delay=100;
            } catch(error) {
                $('connection-status').className='live-status offline';$('connection-status').textContent='Disconnected · showing last saved data';
                $('feed-error').hidden=false;$('feed-error').textContent=error.status===403?'Your access has changed. Live updates have stopped.':error.status===401?'Your session expired. Sign in again to resume.':'Connection interrupted. Retrying automatically; saved readings and your unsaved entry stay on screen.';
                if(error.status===401 || error.status===403){stopped=true;if($('entry-fields'))$('entry-fields').disabled=true;if($('save-readings'))$('save-readings').disabled=true;}
                delay=6000;
            } finally {polling=false;if(!stopped)timer=setTimeout(poll,delay);}
        }
        $('refresh-feed').addEventListener('click',()=>{if(!stopped){cursor=null;records.clear();poll();}});
        document.addEventListener('well-test:refresh',()=>poll());
        $('filter-well').addEventListener('change',()=>renderRecords());
        document.addEventListener('visibilitychange',()=>{if(document.hidden)clearTimeout(timer);else poll();});
        $('load-earlier').addEventListener('click',async()=>{
            const button=$('load-earlier');button.disabled=true;
            try{const before=Math.min(...records.keys()),data=await json(feedUrl({before}));data.readings.forEach(r=>records.set(r.id,r));hasEarlier=data.has_more;trimRecords(true);renderRecords();updateSummary(data);}
            catch(error){$('feed-error').hidden=false;$('feed-error').textContent='Could not load earlier readings. Please retry.';}
            finally{button.disabled=false;}
        });
        if(config.canRecord){
            addRow();
            $('show-fluid-properties')?.addEventListener('change',e=>document.querySelector('.live-editor').classList.toggle('show-fluid',e.target.checked));
            $('add-row').addEventListener('click',()=>addRow());
            function updateSteps(){const select=$('entry-step');if(!select)return;const previous=select.value;select.replaceChildren(new Option('No choke step',''));(config.steps||[]).filter(s=>String(s.well_id)===$('entry-well').value).forEach(s=>select.add(new Option(s.label+' · '+s.choke_64ths+'/64'+(s.ended_at?' (finished)':''),s.id)));if((previous||stepTouched)&&[...select.options].some(o=>o.value===previous))select.value=previous;else select.value=String((config.steps||[]).find(s=>String(s.well_id)===$('entry-well').value&&!s.ended_at)?.id||'');}refreshSteps=updateSteps;updateSteps();$('entry-step').addEventListener('change',()=>{stepTouched=true;});$('entry-well').addEventListener('change',()=>{stepTouched=false;updateSteps();document.dispatchEvent(new CustomEvent('well-test:well-change'));poll();});
            $('clear-rows').addEventListener('click',()=>{if(confirm('Clear unsaved readings? Saved readings will remain.')){$('draft-rows').replaceChildren();source='manual';addRow();}});
            $('copy-headers').addEventListener('click',async()=>{
                try{await navigator.clipboard.writeText(parser.columns.join('\t'));message('Column headers copied. Paste them into Excel as your header row.',false);}
                catch(error){$('excel-paste').value=parser.columns.join('\t');$('excel-paste').focus();$('excel-paste').select();message('Column headers selected in the paste box. Press Ctrl+C to copy.',false);}
            });
            $('preview-paste').addEventListener('click',()=>{
                try {
                    const rows=parser.parse($('excel-paste').value),existing=Array.from($('draft-rows').children).filter(tr=>!untouched(tr));
                    if(rows.length+existing.length>500)throw Error('Combined batch exceeds 500 readings. Save the current rows first.');
                    Array.from($('draft-rows').children).filter(untouched).forEach(tr=>tr.remove());rows.forEach(addRow);source='excel';$('excel-paste').value='';persistDraft();message(rows.length+' pasted row(s) ready. Review them below, then Save readings.',false);
                } catch(error){message(error.message,true);}
            });
            $('save-readings').addEventListener('click',async()=>{
                if(saving || stopped)return;
                if(!pending){
                    try {
                        if(!$('entry-well').value)throw Error('Select a well first.');
                        const rows=Array.from($('draft-rows').children);if(!rows.length)throw Error('Add at least one reading.');
                        const readings=rows.map((tr,i)=>{try{return parser.normalize(rawRow(tr));}catch(error){throw Error('Row '+(i+1)+': '+error.message);}});
                        pending={url:config.storeBase+'/'+$('entry-well').value+'/readings',body:{batch_id:crypto.randomUUID(),source:source,choke_step_id:$('entry-step')?.value || null,readings:readings}};
                    } catch(error){message(error.message,true);return;}
                }
                persistDraft();
                saving=true;$('entry-fields').disabled=true;$('save-readings').disabled=true;$('save-readings').textContent='Saving…';
                try {
                    const result=await json(pending.url,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':config.csrf},body:JSON.stringify(pending.body)});
                    pending=null;$('draft-rows').replaceChildren();source='manual';addRow();document.dispatchEvent(new CustomEvent('well-test:saved'));message(result.saved+' reading(s) saved. Available to office viewers now.',false);poll();
                } catch(error) {
                    if([422,409,403,401,419].includes(error.status)){
                        pending=null;const details=error.body && error.body.errors?Object.values(error.body.errors).flat().join(' '):error.message;
                        message('Nothing added by this attempt. '+details,true);
                    } else message('Save not confirmed. Your batch is kept unchanged. Click Retry save to safely check or resend the same batch without duplicates.',true);
                } finally {
                    persistDraft();saving=false;$('entry-fields').disabled=!!pending || stopped;$('save-readings').disabled=stopped;$('save-readings').textContent=pending?'Retry save':'Save readings';
                }
            });
            window.addEventListener('beforeunload',event=>{if(pending || $('excel-paste').value.trim() || Array.from($('draft-rows').children).some(tr=>!untouched(tr))){event.preventDefault();event.returnValue='';}});
        }
        if(config.canRecord){
            const draft=root.WellTestDrafts&&config.userId?root.WellTestDrafts.load(draftStorage,config.userId,config.requestId):null;
            if(draft&&wells.has(Number(draft.well))){
                $('entry-well').value=draft.well;refreshSteps();if($('entry-step'))$('entry-step').value=draft.step||'';
                if(draft.rows.length){$('draft-rows').replaceChildren();draft.rows.forEach(addRow);}
                $('excel-paste').value=draft.paste||'';source=draft.source||'manual';
                const expected=config.storeBase+'/'+draft.well+'/readings';
                if(draft.pending&&draft.pending.url===expected&&draft.pending.body?.batch_id){pending=draft.pending;$('entry-fields').disabled=true;$('save-readings').textContent='Retry save';}
                message('Recovered your unsaved draft from this device. Review the selected well before saving.',false);
            }
            $('entry-panel').addEventListener('input',persistDraft);$('entry-panel').addEventListener('change',persistDraft);
            window.addEventListener('pagehide',persistDraft);
            window.addEventListener('online',()=>{if(!stopped)poll();});
        }
        restoring=false;
        poll();
    }};
})(window);
