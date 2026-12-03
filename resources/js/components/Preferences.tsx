import { useSyncExternalStore } from 'react';
type Theme='system'|'light'|'dark';
type Preferences={get:(key:'theme')=>Theme;set:(key:'theme',value:Theme)=>void};
declare global { interface Window { RDMPreferences?:Preferences } }
function subscribe(callback:()=>void){
 window.addEventListener('rdm:preferences',callback);
 return ()=>window.removeEventListener('rdm:preferences',callback);
}
function getTheme():Theme{return window.RDMPreferences?.get('theme')??'system';}
export function ThemeSelect({className=''}:{className?:string}){
 const theme=useSyncExternalStore(subscribe,getTheme,()=> 'system' as Theme);
 return <label className={'theme-choice '+className}><span>Theme</span><select aria-label="Color theme preference" value={theme} onChange={event=>window.RDMPreferences?.set('theme',event.target.value as Theme)}><option value="system">System</option><option value="light">Light</option><option value="dark">Dark</option></select></label>;
}
