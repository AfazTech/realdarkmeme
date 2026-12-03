'use strict';
(function(){
  const keys={theme:'rdm.theme',language:'rdm.language'};
  const valid={theme:['system','light','dark'],language:['en']};
  const defaults={theme:'system',language:'en'};
  const media=window.matchMedia('(prefers-color-scheme: dark)');
  const state={...defaults};
  function read(key){
    try{const value=localStorage.getItem(keys[key]);if(valid[key].includes(value))return value;return defaults[key];}
    catch{return state[key];}
  }
  function apply(){
    const theme=state.theme==='system'?(media.matches?'dark':'light'):state.theme;
    document.documentElement.dataset.theme=theme;
    document.documentElement.style.colorScheme=theme;
    document.documentElement.lang=state.language;
    document.documentElement.dir='ltr';
    window.dispatchEvent(new CustomEvent('rdm:preferences',{detail:{...state}}));
  }
  function set(key,value){
    if(!Object.hasOwn(valid,key)||!valid[key].includes(value))return;
    state[key]=value;
    try{localStorage.setItem(keys[key],value);}catch{}
    apply();
  }
  function restore(){
    for(const key of Object.keys(keys))state[key]=read(key);
    apply();
  }
  window.RDMPreferences={get:key=>state[key],set};
  restore();
  // Persist the currently supported UI language without implying untranslated locales exist.
  try{if(localStorage.getItem(keys.language)!==state.language)localStorage.setItem(keys.language,state.language);}catch{}
  media.addEventListener('change',apply);
  window.addEventListener('storage',event=>{
    if(event.key===null||Object.values(keys).includes(event.key))restore();
  });
  window.addEventListener('pageshow',restore);
  document.addEventListener('DOMContentLoaded',()=>{
    document.querySelectorAll('[data-theme-preference]').forEach(input=>{
      input.value=state.theme;
      input.addEventListener('change',()=>set('theme',input.value));
      window.addEventListener('rdm:preferences',()=>{input.value=state.theme;});
    });
  });
})();
