import { Head, router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Intro, Status } from '../components/StudioControls';
type Props={bot:{configured:boolean;enabled:boolean;username?:string};admin:{telegram_user_id:number;notifications:boolean}|null;admins:{id:number;username:string;telegram_user_id:number;notifications:boolean}[];pairLink:string|null;service:string;notifyService:string};
export default function ManagementBot({bot,admin,admins,pairLink,service,notifyService}:Props){
 const form=useForm({token:'',enabled:bot.enabled||!bot.configured});
 const link=useForm({});
 const unlink=useForm({});
 const [invitation,setInvitation]=useState(pairLink);
 const connect=()=>{
   const tab=window.open('about:blank','_blank');
   if(tab)tab.opener=null;
   let opened=false;
   link.post('/bot/link',{preserveScroll:true,onSuccess:page=>{
     const url=page.props.pairLink;
     if(typeof url==='string'&&url.startsWith('https://t.me/')){
       setInvitation(url);
       if(tab){tab.location.replace(url);opened=true;}
     }
   },onFinish:()=>{if(tab&&!opened)tab.close();}});
 };

 useEffect(()=>{if(pairLink)setInvitation(pairLink);},[pairLink]);
 useEffect(()=>{if(!invitation)return;const t=window.setInterval(()=>router.reload({only:['admin','admins','service','notifyService'],showProgress:false}),4000);const expiry=window.setTimeout(()=>setInvitation(null),300000);return()=>{clearInterval(t);clearTimeout(expiry);};},[invitation]);
 return <><Head title="Management Bot"/><Intro title="Management Bot" section="TELEGRAM / ADMINISTRATION" description="Manage videos and receive notifications through your private Telegram bot."/><div className="two-col"><section className="surface"><h3>Bot configuration</h3><p className="subparagraph">Use a BotFather token. You may reuse the same bot for publishing and management.</p><div className="info-row"><span>Bot</span><strong>{bot.username?'@'+bot.username:'Not configured'}</strong></div><div className="info-row"><span>Bot service</span><Status value={bot.enabled?service:'waiting for configuration'}/></div><div className="info-row"><span>Notification service</span><Status value={bot.enabled?notifyService:'waiting for configuration'}/></div><form onSubmit={e=>{e.preventDefault();form.post('/bot/config',{preserveScroll:true,onFinish:()=>form.reset('token')});}}><label className="field-label" htmlFor="management-token">Bot token</label><input id="management-token" type="password" autoComplete="new-password" className="field" value={form.data.token} onChange={e=>form.setData('token',e.target.value.trim())} placeholder={bot.configured?'Saved · leave empty to keep':'BotFather token'}/><small className="input-hint">Encrypted at rest; never displayed.</small><label className="confirm-row"><input type="checkbox" checked={form.data.enabled} onChange={e=>form.setData('enabled',e.target.checked)}/> Enable management bot</label><button className="btn btn-dark wide" disabled={form.processing}>{form.processing?'Verifying...':'Save bot'}</button></form><div className="helper-note">Changing to a different bot revokes existing linked accounts.</div></section><section className="surface"><h3>My Telegram administrator</h3>{admin?<><div className="info-row"><span>Linked Telegram ID</span><strong>{String(admin.telegram_user_id)}</strong></div><label className="confirm-row"><input type="checkbox" checked={!!admin.notifications} onChange={e=>router.post('/bot/notifications',{notifications:e.target.checked},{preserveScroll:true})}/> Receive notifications</label><button className="btn btn-outline" disabled={unlink.processing} onClick={()=>{if(confirm('Revoke your Telegram administrator access?')){setInvitation(null);unlink.post('/bot/unlink',{preserveScroll:true});}}}>Unlink Telegram</button></>:<p className="subparagraph">Link your Telegram account to receive notifications and manage videos. Only authenticated panel users can create an invitation.</p>}
 <button className="btn btn-dark wide" disabled={!bot.enabled||link.processing} onClick={connect}>{admin?'Generate replacement link':'Connect my Telegram'}</button>{invitation&&<div className="helper-note"><p>One-time link expires in 5 minutes. Do not share it.</p><a className="btn btn-dark wide" href={invitation} target="_blank" rel="noopener noreferrer">Open Telegram and Start</a></div>}<div className="box-heading"><h3>Linked administrators</h3><span className="small-counter">{admins.length}</span></div>{admins.length?admins.map(a=><div className="info-row" key={a.id}><span>{a.username}</span><strong>{String(a.telegram_user_id)} · {a.notifications?'Notifications on':'Muted'}</strong></div>):<p className="dim">No administrators linked.</p>}</section></div></>;
}
