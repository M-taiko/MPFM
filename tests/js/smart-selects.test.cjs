const {test}=require('node:test');const assert=require('node:assert/strict');const fs=require('node:fs'),vm=require('node:vm');const {JSDOM}=require('jsdom');
const moduleBox={module:{exports:{}}};vm.runInNewContext(fs.readFileSync('public/assets/js/smart-selects.js','utf8'),moduleBox);const {start}=moduleBox.module.exports;
function setup(html){
 const modal='<div id="quick-option-modal" class="modal"><h2 id="quick-option-title"></h2><button data-quick-back hidden>Back</button><button data-quick-cancel>Close</button><div data-quick-body></div></div>';
 const cfg={base:'http://localhost/quick-options',capabilities:{field:{allowed:true,label:'Oil field'},tower:{allowed:true,label:'Site'},department:{allowed:false,label:'Department'},supervisor:{allowed:false,label:'Supervisor'}}};
 const dom=new JSDOM('<meta name="csrf-token" content="token">'+html+modal+'<script id="quick-options-config" type="application/json">'+JSON.stringify(cfg)+'</script>',{url:'http://localhost/form',pretendToBeVisual:true});const w=dom.window,d=w.document,requests=[],responses=[];
 w.AbortController=AbortController;w.fetch=async(url,options)=>{requests.push({url,options});const payload=responses.shift();if(!payload)throw Error('Unexpected request');return {ok:(payload.status||200)<400,status:payload.status||200,text:async()=>payload.html,json:async()=>payload.json};};
 w.bootstrap={Modal:{getOrCreateInstance(el){return {show(){el.classList.add('show');el.dispatchEvent(new w.Event('shown.bs.modal',{bubbles:true}));},hide(){const e=new w.Event('hide.bs.modal',{bubbles:true,cancelable:true});el.dispatchEvent(e);if(!e.defaultPrevented){el.classList.remove('show');el.dispatchEvent(new w.Event('hidden.bs.modal',{bubbles:true}));}}};}}};
 const api=start(w);api.enhance();return {w,d,api,requests,responses,close(){w.close();}};
}
const flush=()=>new Promise(resolve=>setImmediate(resolve));
test('single links remain single; choosing emits one native change for existing business handlers',()=>{
 const x=setup('<label for="s">Site</label><select id="s" name="tower_id"><option value="">Choose</option><option value="1">A</option><option value="2">B</option></select>');try{const s=x.d.getElementById('s');let count=0;s.addEventListener('change',()=>count++);const widget=x.api.widgets.get(s);widget.button.click();widget.list.querySelector('[data-value="2"]').click();assert.equal(s.multiple,false);assert.equal(s.value,'2');assert.equal(count,1);assert.match(widget.button.textContent,/B/);assert.equal(widget.popup.hidden,true);}finally{x.close();}
});
test('multiple selections keep real form arrays and can be searched and cleared',()=>{
 const x=setup('<form><select id="s" name="people[]" multiple><option value="1">Ahmed</option><option value="2">Mona</option><option value="3">Omar</option></select></form>');try{const s=x.d.getElementById('s'),widget=x.api.widgets.get(s);widget.button.click();for(const value of ['1','2'])widget.list.querySelector('[data-value="'+value+'"]').click();assert.deepEqual(new x.w.FormData(x.d.querySelector('form')).getAll('people[]'),['1','2']);widget.search.value='Omar';widget.search.dispatchEvent(new x.w.Event('input'));assert.equal(widget.list.querySelectorAll('[role=option]').length,1);widget.all.click();assert.equal(s.selectedOptions.length,3);widget.clear.click();assert.equal(s.selectedOptions.length,0);}finally{x.close();}
});
test('permissions hide create actions and returned labels are inserted as text',()=>{
 const x=setup('<select id="dept" name="department_id"><option value="1">A</option></select><select id="field" name="oil_field_id"><option value="">Choose</option></select>');try{assert.equal(x.api.widgets.get(x.d.getElementById('dept')).add,undefined);const s=x.d.getElementById('field');assert.ok(x.api.widgets.get(s).add);x.api.applyOptions(s,[{id:'9',text:'<img src=x onerror=alert(1)>',name:'Safe',meta:{}}]);assert.equal(s.value,'9');assert.equal(x.d.querySelectorAll('img').length,0);}finally{x.close();}
});
test('required and disabled selects keep validation and dynamic replacement works once',async()=>{
 const x=setup('<form><select id="s" required disabled><option value="">Choose</option><option value="1">One</option></select></form>');try{const s=x.d.getElementById('s'),widget=x.api.widgets.get(s);assert.equal(widget.button.disabled,true);s.disabled=false;await flush();s.dispatchEvent(new x.w.Event('invalid',{cancelable:true}));assert.equal(widget.button.getAttribute('aria-invalid'),'true');widget.list.querySelector('[data-value="1"]').click();assert.equal(s.checkValidity(),true);s.add(new x.w.Option('New','2'));s.value='2';s.dispatchEvent(new x.w.Event('change'));x.api.enhance();assert.equal(x.d.querySelectorAll('.smart-select-control').length,1);assert.match(widget.button.textContent,/New/);}finally{x.close();}
});
test('quick save selects the new record without navigating or erasing the parent draft',async()=>{
 const x=setup('<form><input name="draft" value="Keep this"><select id="s" name="oil_field_id"><option value="">Choose</option></select></form>');try{
  x.responses.push({html:'<form id="quick-option-form" action="/oil-fields" data-quick-kind="field"><input name="name" value="New field"><div data-quick-errors hidden></div></form>'});x.api.launch(x.d.getElementById('s'));await flush();
  x.responses.push({json:{option:{id:'44',text:'New field',name:'New field',meta:{}}}});x.d.getElementById('quick-option-form').dispatchEvent(new x.w.Event('submit',{bubbles:true,cancelable:true}));await flush();
  assert.equal(x.d.getElementById('s').value,'44');assert.equal(x.d.querySelector('[name=draft]').value,'Keep this');assert.equal(x.w.location.pathname,'/form');assert.equal(x.requests[1].options.headers['X-Quick-Option'],'field');
 }finally{x.close();}
});
test('validation errors remain in the quick modal and do not change the selection',async()=>{
 const x=setup('<select id="s" name="oil_field_id"><option value="">Choose</option></select>');try{x.responses.push({html:'<form id="quick-option-form" action="/oil-fields" data-quick-kind="field"><input name="code" value="Duplicate"><div data-quick-errors hidden></div></form>'});x.api.launch(x.d.getElementById('s'));await flush();x.responses.push({status:422,json:{errors:{code:['Code already exists.']}}});x.d.getElementById('quick-option-form').dispatchEvent(new x.w.Event('submit',{bubbles:true,cancelable:true}));await flush();assert.match(x.d.querySelector('[data-quick-errors]').textContent,/already exists/);assert.equal(x.d.querySelector('[name=code]').value,'Duplicate');assert.equal(x.d.getElementById('s').value,'');assert.ok(x.d.getElementById('quick-option-modal').classList.contains('show'));}finally{x.close();}
});
test('nested additions return to the unsaved form and cancelling restores its original modal',async()=>{
 const x=setup('<div class="modal show" id="parent"><input name="original" value="Original draft"><select id="s" name="tower_id"><option value="">Choose</option></select></div>');try{
  x.responses.push({html:'<form id="quick-option-form" action="/towers" data-quick-kind="tower"><input name="name" value="Unsaved site"><select id="child" name="oil_field_id"><option value="">Choose</option></select></form>'});x.api.launch(x.d.getElementById('s'));await flush();assert.equal(x.d.getElementById('parent').classList.contains('show'),false);
  x.responses.push({html:'<form id="quick-option-form" action="/oil-fields" data-quick-kind="field"><input name="name" value="Nested field"></form>'});x.api.launch(x.d.getElementById('child'));await flush();
  x.responses.push({json:{option:{id:'8',name:'Nested field',text:'Nested field',meta:{}}}});x.d.getElementById('quick-option-form').dispatchEvent(new x.w.Event('submit',{bubbles:true,cancelable:true}));await flush();assert.equal(x.d.querySelector('[name=name]').value,'Unsaved site');assert.equal(x.d.getElementById('child').value,'8');
  x.d.querySelector('[data-quick-cancel]').click();await flush();assert.ok(x.d.getElementById('parent').classList.contains('show'));assert.equal(x.d.querySelector('[name=original]').value,'Original draft');
 }finally{x.close();}
});
test('dependent contexts are derived from the current form and detached popup widgets are cleaned',async()=>{
 const x=setup('<form id="f"><select name="oil_field_id"><option value="7">Field</option></select><select id="s" name="tower_id"><option value="">Choose</option></select></form>');try{assert.equal(x.api.contextOf(x.d.getElementById('s')).oil_field_id,'7');x.d.getElementById('f').remove();await flush();assert.equal(x.d.querySelectorAll('[data-smart-popup]').length,0);}finally{x.close();}
});
