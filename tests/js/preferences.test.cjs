const {test}=require('node:test');
const assert=require('node:assert/strict');
const vm=require('node:vm');
const fs=require('node:fs');
const source=fs.readFileSync(require('node:path').join(__dirname,'../../public/assets/preferences.js'),'utf8');
function boot(store, dark=false, blocked=false){
 const callbacks={}; const media={matches:dark,addEventListener:(event,fn)=>callbacks.media=fn};
 const window={matchMedia:()=>media,addEventListener:(name,fn)=>callbacks[name]=fn,dispatchEvent(){}};
 const html={dataset:{},style:{}};
 const localStorage={getItem(k){if(blocked)throw Error('blocked');return store[k]??null;},setItem(k,v){if(blocked)throw Error('blocked');store[k]=v;}};
 vm.runInNewContext(source,{window,document:{documentElement:html,addEventListener(){},querySelectorAll:()=>[]},localStorage,CustomEvent:class{}});
 return {html,media,callbacks,prefs:window.RDMPreferences};
}
test('restores explicit theme across documents and ignores OS theme changes',()=>{
 const storage={};const first=boot(storage);
 first.prefs.set('theme','dark');assert.equal(storage['rdm.theme'],'dark');
 const second=boot(storage);assert.equal(second.html.dataset.theme,'dark');assert.equal(second.html.style.colorScheme,'dark');
 second.media.matches=false;second.callbacks.media();assert.equal(second.html.dataset.theme,'dark');
 assert.equal(storage['rdm.language'],'en');assert.equal(second.html.lang,'en');
});
test('system mode follows OS changes and other tabs synchronize',()=>{
 const storage={'rdm.theme':'system'};const a=boot(storage),b=boot(storage);
 a.media.matches=true;a.callbacks.media();assert.equal(a.html.dataset.theme,'dark');
 b.prefs.set('theme','light');a.callbacks.storage({key:'rdm.theme'});
 assert.equal(a.html.dataset.theme,'light');assert.equal(a.prefs.get('theme'),'light');
});
test('invalid preferences and unavailable storage are safe',()=>{
 const a=boot({'rdm.theme':'invalid','rdm.language':'fa'},true);
 assert.equal(a.html.dataset.theme,'dark');assert.equal(a.html.lang,'en');
 a.prefs.set('language','fa');assert.equal(a.html.lang,'en');
 const b=boot({},false,true);b.prefs.set('theme','dark');assert.equal(b.html.dataset.theme,'dark');b.callbacks.pageshow();assert.equal(b.html.dataset.theme,'dark');
});
