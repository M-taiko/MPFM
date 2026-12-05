const {test}=require('node:test');
const assert=require('node:assert/strict');
const {JSDOM}=require('jsdom');
const fs=require('node:fs'),vm=require('node:vm');
const sandbox={module:{exports:{}},Date};vm.runInNewContext(fs.readFileSync('public/assets/js/workspace-live.js','utf8'),sandbox);const {start}=sandbox.module.exports;

function setup(){
 const dom=new JSDOM('<div id="workspace-notifications" data-user-id="7" data-feed-url="http://localhost/workspace/updates" data-version="old"><span data-unread-count hidden style="display:none">0</span><div class="notification-dropdown">Old list</div></div><span data-live-message>Auto-updating</span><div id="my-work-live" data-version="0" data-fingerprint="old"><form><input name="q" value="Filter"></form><p>Original work</p></div>',{url:'http://localhost/my-work?scope=mine&q=Filter&work_page=2',pretendToBeVisual:true});
 const w=dom.window,d=w.document,calls=[],replies=[],timers=new Map();let sequence=0,enhanced=0;
 w.AbortController=AbortController;w.scrollTo=()=>{};w.AppUI={enhance(){enhanced++;}};
 w.setTimeout=(fn,ms)=>{const id=++sequence;timers.set(id,{fn,ms});return id;};w.clearTimeout=id=>timers.delete(id);
 w.fetch=async(url,options)=>{calls.push({url,options});const result=replies.shift();if(result instanceof Error)throw result;if(typeof result==='function')return result();if(!result)throw Error('Unexpected request');return {ok:result.status?result.status<400:true,status:result.status||200,json:async()=>result.payload||result};};
 const api=start(w);return {w,d,calls,replies,timers,api,enhanced:()=>enhanced,close(){api.stop();w.close();}};
}
function feed(extra={}){return {viewer_id:7,work_version:1,notifications_version:'new',unread_count:1,notifications_html:'<p>New assignment notification</p>',...extra};}
function fragment(extra={}){return {viewer_id:7,html:'<form><input name="q" value="Filter"></form><p>Updated work</p>',fingerprint:'new',work_version:1,...extra};}

test('assignment updates notifications and current filtered work without navigation',async()=>{
 const x=setup();try{x.replies.push(feed(),fragment());await x.api.refresh();
 assert.equal(x.calls.length,2);assert.equal(x.calls[1].url,'http://localhost/my-work?scope=mine&q=Filter&work_page=2');assert.equal(x.calls[1].options.headers['X-My-Work-Refresh'],'1');
 assert.match(x.d.getElementById('my-work-live').textContent,/Updated work/);assert.equal(x.enhanced(),1);assert.equal(x.d.querySelector('[data-unread-count]').hidden,false);assert.equal(x.d.querySelector('[data-unread-count]').style.display,'');assert.match(x.d.querySelector('.notification-dropdown').textContent,/New assignment/);assert.equal(x.w.location.search,'?scope=mine&q=Filter&work_page=2');
 }finally{x.close();}
});
test('unchanged work revisions avoid rebuilding the work page and polling never marks messages read',async()=>{
 const x=setup();try{x.replies.push(feed({work_version:0}));await x.api.refresh();assert.equal(x.calls.length,1);assert.equal(x.calls[0].options.headers.Accept,'application/json');assert.equal(x.calls[0].options.method,undefined);assert.match(x.d.getElementById('my-work-live').textContent,/Original work/);}finally{x.close();}
});
test('typing filters before or during a response is preserved',async()=>{
 const x=setup();try{const input=x.d.querySelector('input');input.value='Unsaved search';input.dispatchEvent(new x.w.Event('input',{bubbles:true}));x.replies.push(feed());await x.api.refresh();assert.equal(x.calls.length,1);assert.equal(input.value,'Unsaved search');assert.match(x.d.querySelector('[data-live-message]').textContent,/Updates waiting/);}finally{x.close();}
 const y=setup();try{let finish;const ready=new Promise(resolve=>finish=resolve);y.replies.push(feed(),()=>ready);const tick=y.api.refresh();await new Promise(resolve=>setImmediate(resolve));const input=y.d.querySelector('input');input.value='Typing while loading';input.dispatchEvent(new y.w.Event('input',{bubbles:true}));finish({ok:true,status:200,json:async()=>fragment()});await tick;assert.equal(y.d.querySelector('input').value,'Typing while loading');assert.match(y.d.getElementById('my-work-live').textContent,/Original work/);}finally{y.close();}
});
test('open notification menus keep their contents until closed',async()=>{
 const x=setup();try{const menu=x.d.querySelector('.notification-dropdown');menu.classList.add('show');x.replies.push(feed({work_version:0}));await x.api.refresh();assert.equal(menu.textContent,'Old list');menu.classList.remove('show');x.d.getElementById('workspace-notifications').dispatchEvent(new x.w.Event('hidden.bs.dropdown',{bubbles:true}));assert.match(menu.textContent,/New assignment/);}finally{x.close();}
});
test('hidden pages and fullscreen parent documents do not poll behind the active page',async()=>{
 const x=setup();try{Object.defineProperty(x.d,'hidden',{configurable:true,value:true});await x.api.refresh();assert.equal(x.calls.length,0);Object.defineProperty(x.d,'hidden',{value:false});const host=x.d.createElement('div');host.id='app-fullscreen-host';x.d.body.append(host);await x.api.refresh();assert.equal(x.calls.length,0);}finally{x.close();}
});
test('network errors retry with backoff while expired access clears stale work and stops polling',async()=>{
 const x=setup();try{x.replies.push(Error('offline'));await x.api.refresh();assert.match(x.d.querySelector('[data-live-message]').textContent,/retrying/);assert.ok([...x.timers.values()].some(t=>t.ms===20000));assert.match(x.d.getElementById('my-work-live').textContent,/Original work/);}finally{x.close();}
 const y=setup();try{y.replies.push({status:401});await y.api.refresh();assert.equal(y.d.getElementById('my-work-live').textContent,'');assert.match(y.d.querySelector('[data-live-message]').textContent,/Session expired/);assert.equal(y.timers.size,0);await y.api.refresh();assert.equal(y.calls.length,1);}finally{y.close();}
});
test('overlapping timer and manual triggers create only one in-flight request',async()=>{
 const x=setup();try{let finish;x.replies.push(()=>new Promise(resolve=>finish=resolve));const first=x.api.refresh();await x.api.refresh();assert.equal(x.calls.length,1);finish({ok:true,status:200,json:async()=>feed({work_version:0})});await first;}finally{x.close();}
});

test('shared header inline notification and navigation scripts parse after Blade JSON is rendered',()=>{
 const template=fs.readFileSync('resources/views/layouts/main-header.blade.php','utf8').replace('@json($jump)','[]');
 const scripts=[...template.matchAll(/<script[^>]*>([\s\S]*?)<\/script>/g)];assert.ok(scripts.length>0);
 for(const script of scripts)assert.doesNotThrow(()=>new vm.Script(script[1]));
});

test('switching accounts cannot mix the previous user work with the new session',async()=>{
 const x=setup();try{x.replies.push(feed({viewer_id:8}));await x.api.refresh();assert.equal(x.d.getElementById('my-work-live').textContent,'');assert.equal(x.d.querySelector('.notification-dropdown').textContent,'');assert.match(x.d.querySelector('[data-live-message]').textContent,/Account changed/);assert.equal(x.timers.size,0);}finally{x.close();}
});
