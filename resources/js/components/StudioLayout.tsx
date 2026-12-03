import { Link, usePage, router } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
export type StudioProps = {auth:{username:string|null};flash:{ok?:string|null};errors:Record<string,string>};
const migrated = new Set(['/','/channels','/telegram','/bot','/videos','/queues','/senders','/settings','/settings/media','/app-settings','/app-settings/captions','/app-settings/security']);
export function NavLink({href,children,className}:{href:string;children:ReactNode;className?:string}){
  const path=href.split(/[?#]/)[0];
  return (migrated.has(path)||/^\/videos\/\d+$/.test(path)||/^\/settings\/rendering\/[a-z]+$/.test(path))?<Link href={href} className={className}>{children}</Link>:<a href={href} className={className}>{children}</a>;
}
export function Icon({name}:{name:string}){return <svg className="ico" aria-hidden="true"><use href={'#i-'+name}/></svg>;}
const groups=[
  {label:'WORKSPACE',items:[['/','Dashboard','grid'],['/videos','Video Library','play'],['/channels','Source Channels','layers'],['/queues','Queue Monitor','clock']]},
  {label:'CONNECTIONS & DELIVERY',items:[['/telegram','Telegram Account','telegram'],['/bot','Management Bot','telegram'],['/senders','Senders','upload']]},
  {label:'SETTINGS',items:[['/settings','Studio Settings','spark'],['/app-settings','App Settings','settings'],['/app-settings/security','Admin Security','check']]},
];
type Theme='system'|'light'|'dark';
function readTheme():Theme {try{const v=localStorage.getItem('rdm.theme');return v==='light'||v==='dark'?v:'system';}catch{return 'system';}}
export function StudioLayout({children}:{children:ReactNode}){
  const {url,props}=usePage<StudioProps>();
  const path=url.split('?')[0];
  const [menu,setMenu]=useState(false);
  const [theme,setTheme]=useState<Theme>(readTheme);
  useEffect(()=>{
    const media=window.matchMedia('(prefers-color-scheme: dark)');
    const apply=()=>{const actual=theme==='system'?(media.matches?'dark':'light'):theme;document.documentElement.dataset.theme=actual;document.documentElement.style.colorScheme=actual;};
    apply();
    try{localStorage.setItem('rdm.theme',theme);}catch{}
    media.addEventListener('change',apply);
    return ()=>media.removeEventListener('change',apply);
  },[theme]);
  useEffect(()=>{setMenu(false);},[path]);
  useEffect(()=>{document.body.classList.toggle('menu-open',menu);return ()=>document.body.classList.remove('menu-open');},[menu]);
  const activePath=path.startsWith('/videos/')?'/videos':path.startsWith('/settings/')?'/settings':path==='/app-settings/captions'?'/app-settings':path;
  const title=groups.flatMap(g=>g.items).find(([href])=>href===activePath)?.[1]??'Studio';
  const username=props.auth?.username??'Admin';
  const errors=Object.values(props.errors??{});
  return <div className="shell">
    <aside className={'sidebar'+(menu?' opened':'')}>
      <div className="brand"><span className="brand-mark"><span>R</span><i/></span><span className="brand-copy"><b>REALDARKMEME</b><small>CONTENT STUDIO <span className="ver">/ 3.0</span></small></span></div>
      <div className="sidebar-sep"/>
      {groups.map((group,i)=><div key={group.label}><div className={'nav-heading'+(i?' second':'')}>{group.label}</div><nav className="side-nav" aria-label={group.label}>{group.items.map(([href,label,icon])=><NavLink key={href} href={href} className={'nav-link'+(activePath===href?' current':'')}><Icon name={icon}/>{label}</NavLink>)}</nav></div>)}
      <div className="sidebar-bottom"><div className="sidebar-note"><span className="alive-dot"/><b>Studio engine</b><small>Laravel / FFmpeg / OCR</small></div>
      <div className="account-info"><div className="avatar">{username.slice(0,1).toUpperCase()}</div><div><strong>{username}</strong><small>Administrator</small></div><button className="icon-button logout" title="Sign out" aria-label="Sign out" onClick={()=>router.post('/logout')}><Icon name="logout"/></button></div></div>
    </aside>
    <div className="workarea"><header className="topbar"><div className="topbar-start"><button className="icon-button hamburger" aria-label="Open navigation" onClick={()=>setMenu(!menu)}><Icon name="menu"/></button><div className="breadcrumb">Studio <span>/</span> <strong>{title}</strong></div></div><div className="top-actions"><label className="theme-choice"><span>Theme</span><select aria-label="Color theme preference" value={theme} onChange={e=>setTheme(e.target.value as Theme)}><option value="system">System</option><option value="light">Light</option><option value="dark">Dark</option></select></label><span className="top-date">{new Date().toLocaleDateString('en-US',{month:'short',day:'2-digit',year:'numeric'})}</span><span className="top-chip"><i/> REALDARKMEME</span></div></header>
    <main className="content">{props.flash?.ok&&<div className="notice success" role="status"><Icon name="check"/>{props.flash.ok}</div>}{errors.length>0&&<div className="notice error" role="alert"><strong>Could not complete the request:</strong><ul>{errors.map((error,i)=><li key={i}>{error}</li>)}</ul></div>}{children}</main>
    <footer className="footer"><span>RealDarkMeme Content Studio</span><span>Laravel / Inertia / React</span></footer></div>
    <div className={'backdrop'+(menu?' visible':'')} onClick={()=>setMenu(false)}/>
  </div>;
}
