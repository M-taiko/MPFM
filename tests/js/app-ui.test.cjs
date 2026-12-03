const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const {JSDOM}=require('jsdom');
const source=fs.readFileSync('public/assets/js/app-ui.js','utf8');
function setup(){
 const dom=new JSDOM('<form data-confirm="Delete record?" method="post"><input name="_token" value="csrf"><input name="_method" value="DELETE"><button name="action" value="delete">Delete</button></form><div id="app-confirm-dialog" class="modal"><p id="app-confirm-message"></p><button data-confirm-accept>Confirm</button><button data-bs-dismiss="modal">Cancel</button></div>',{runScripts:'outside-only'});
 const w=dom.window,d=w.document;let shows=0,hides=0,submits=0,lastSubmitter;
 w.bootstrap={Modal:{getOrCreateInstance:()=>({show(){shows++},hide(){hides++}})}};
 w.eval(source);
 const form=d.querySelector('form'),button=form.querySelector('button');
 form.addEventListener('submit',e=>{if(!e.defaultPrevented){submits++;lastSubmitter=e.submitter;}e.preventDefault()});
 return {w,d,form,button,counts:()=>({shows,hides,submits,lastSubmitter}),close:()=>w.close()};
}
test('confirmation cancel leaves form, CSRF and method untouched',()=>{
 const x=setup();x.form.requestSubmit(x.button);assert.equal(x.counts().shows,1);assert.equal(x.counts().submits,0);
 x.d.getElementById('app-confirm-dialog').dispatchEvent(new x.w.Event('hidden.bs.modal',{bubbles:true}));
 x.d.querySelector('[data-confirm-accept]').click();assert.equal(x.counts().submits,0);assert.equal(x.form.elements._token.value,'csrf');assert.equal(x.form.elements._method.value,'DELETE');x.close();
});
test('confirmation submits once with original named submit button',()=>{
 const x=setup();x.form.requestSubmit(x.button);assert.equal(x.d.getElementById('app-confirm-message').textContent,'Delete record?');
 x.d.querySelector('[data-confirm-accept]').click();x.d.querySelector('[data-confirm-accept]').click();
 assert.equal(x.counts().submits,1);assert.equal(x.counts().lastSubmitter,x.button);assert.equal(x.counts().lastSubmitter.name,'action');assert.equal(x.counts().hides,1);x.close();
});
test('dynamic input group conversion preserves the actual button and its listener',()=>{
 const x=setup();const group=x.d.createElement('div');group.innerHTML='<div class="input-group-append"><button>Go</button></div>';x.d.body.append(group);
 let clicked=0;const button=group.querySelector('button');button.addEventListener('click',()=>clicked++);
 x.w.AppUI.enhance(group);assert.equal(group.firstElementChild,button);button.click();assert.equal(clicked,1);x.w.AppUI.enhance(group);assert.equal(group.children.length,1);x.close();
});
test('native enhancement uses current document after upload document replacement',()=>{
 const x=setup();x.d.open();x.d.write('<div class="modal" id="new"></div>');x.d.close();x.w.eval(source);x.w.AppUI.enhance();assert.equal(x.d.getElementById('new').tabIndex,-1);x.close();
});

test('unambiguous form labels are associated without relabeling grouped controls',()=>{
 const x=setup();const parent=x.d.createElement('div');parent.innerHTML='<label>Scheduled date</label><input type="date">';x.d.body.append(parent);x.w.AppUI.enhance(parent);const input=parent.querySelector('input');assert.equal(parent.querySelector('label').htmlFor,input.id);assert.ok(input.id);x.close();
});

function nativePage(html){
 const dom=new JSDOM(html,{runScripts:'outside-only',pretendToBeVisual:true,url:'http://localhost/'});
 dom.window.eval(fs.readFileSync('public/assets/plugins/bootstrap/js/bootstrap.bundle.min.js','utf8'));
 dom.window.eval(source);
 dom.window.document.dispatchEvent(new dom.window.Event('DOMContentLoaded'));
 return dom;
}
test('real Bootstrap 5 switches tabs, selected ARIA state and panels without jQuery',()=>{
 const dom=nativePage('<ul class="nav nav-tabs" role="tablist"><li><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#first">First</button></li><li><button class="nav-link" data-bs-toggle="tab" data-bs-target="#second">Second</button></li></ul><div class="tab-content"><div id="first" class="tab-pane active">A</div><div id="second" class="tab-pane">B</div></div>');
 const d=dom.window.document;d.querySelector('[data-bs-target="#second"]').click();
 assert.equal(d.querySelector('[data-bs-target="#second"]').getAttribute('aria-selected'),'true');assert.ok(d.getElementById('second').classList.contains('active'));assert.ok(!d.getElementById('first').classList.contains('active'));dom.window.close();
});
test('real Bootstrap 5 confirmation closes on cancel and restores a usable page',()=>{
 const dom=nativePage('<form data-confirm="Remove record?"><button type="submit">Delete</button></form><div id="app-confirm-dialog" class="modal" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><div id="app-confirm-message"></div><button type="button" data-bs-dismiss="modal">Cancel</button><button type="button" data-confirm-accept>Confirm</button></div></div></div>');
 const d=dom.window.document;let submitted=0;const form=d.querySelector('form');form.addEventListener('submit',e=>{if(!e.defaultPrevented)submitted++;e.preventDefault()});form.requestSubmit(form.querySelector('button'));
 assert.ok(d.getElementById('app-confirm-dialog').classList.contains('show'));assert.ok(d.body.classList.contains('modal-open'));
 d.querySelector('[data-bs-dismiss="modal"]').click();assert.equal(submitted,0);assert.ok(!d.getElementById('app-confirm-dialog').classList.contains('show'));assert.ok(!d.body.classList.contains('modal-open'));assert.equal(d.querySelectorAll('.modal-backdrop').length,0);dom.window.close();
});
