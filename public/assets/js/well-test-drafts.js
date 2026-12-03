(function(root,factory){const api=factory();if(typeof module==='object'&&module.exports)module.exports=api;if(root)root.WellTestDrafts=api;})(typeof window==='undefined'?null:window,function(){
 'use strict';
 const prefix='ofs-well-draft:v1:';
 function key(user,request){return prefix+user+':'+request;}
 function load(storage,user,request,now){try{const d=JSON.parse(storage.getItem(key(user,request))||'null');if(!d||d.expires<(now||Date.now())){storage.removeItem(key(user,request));return null;}if(!Array.isArray(d.rows)||d.rows.length>500)return null;return d;}catch(_){return null;}}
 function save(storage,user,request,data,now){try{if(!data.pending&&!data.paste&&(!data.rows||!data.rows.length)){storage.removeItem(key(user,request));return true;}storage.setItem(key(user,request),JSON.stringify(Object.assign({},data,{expires:(now||Date.now())+24*60*60*1000})));return true;}catch(_){return false;}}
 function clear(storage,user,request){try{storage.removeItem(key(user,request));}catch(_){}}
 return {load,save,clear};
});
