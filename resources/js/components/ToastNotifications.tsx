import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import './toast.css';

type Toast = {id:string; kind:'success'|'error'|'info'; messages:string[]};
type NotificationProps = {
  flash?:{ok?:string|null;notice_id?:string|null};
  errors?:Record<string,string>;
  operation?:{id?:string;busy:boolean;ok?:boolean;message?:string}|null;
};
const seenKey='rdm.toast.seen.v1';
const seen=new Set<string>();
function remember(id:string):boolean {
  if(seen.has(id))return false;
  try {
    const stored=JSON.parse(sessionStorage.getItem(seenKey)??'[]') as string[];
    if(Array.isArray(stored)&&stored.includes(id))return false;
    sessionStorage.setItem(seenKey,JSON.stringify([...(Array.isArray(stored)?stored:[]).slice(-99),id]));
  }catch{}
  seen.add(id);
  if(seen.size>100)seen.delete(seen.values().next().value!);
  return true;
}
function ToastItem({toast,dismiss}:{toast:Toast;dismiss:(id:string)=>void}){
  const [paused,setPaused]=useState(false);
  useEffect(()=>{
    if(paused)return;
    const timeout=window.setTimeout(()=>dismiss(toast.id),toast.kind==='error'?8500:4500);
    return ()=>window.clearTimeout(timeout);
  },[toast.id,toast.kind,paused,dismiss]);
  const title=toast.kind==='error'?'Action failed':toast.kind==='info'?'In progress':'Success';
  return <div className={'studio-toast studio-toast--'+toast.kind}
    role={toast.kind==='error'?'alert':'status'} onMouseEnter={()=>setPaused(true)} onMouseLeave={()=>setPaused(false)}
    onFocusCapture={()=>setPaused(true)} onBlurCapture={e=>{if(!e.currentTarget.contains(e.relatedTarget))setPaused(false);}}>
    <span className="studio-toast-symbol" aria-hidden="true">
      {toast.kind==='success'?<svg viewBox="0 0 24 24"><path d="m5 12 4 4L19 6"/></svg>:toast.kind==='error'?<svg viewBox="0 0 24 24"><path d="M12 6v7m0 4h.01"/></svg>:<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8"/><path d="M12 8v4l3 2"/></svg>}
    </span>
    <div className="studio-toast-copy"><strong>{title}</strong>{toast.messages.map((message,i)=><div key={i}>{message}</div>)}</div>
    <button className="studio-toast-close" aria-label="Dismiss notification" onClick={()=>dismiss(toast.id)}><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button>
  </div>;
}
export function ToastNotifications(){
  const {props,url}=usePage<NotificationProps>();
  const [items,setItems]=useState<Toast[]>([]);
  const dismiss=useCallback((id:string)=>setItems(current=>current.filter(t=>t.id!==id)),[]);
  const add=useCallback((toast:Toast)=>{
    if(!remember(toast.id))return;
    setItems(current=>[...current.slice(-3),toast]);
  },[]);
  const flash=props.flash;
  const errors=(Object.values(props.errors??{}) as unknown[]).filter((value):value is string=>typeof value==='string'&&value.length>0);
  const errorText=JSON.stringify(errors);
  useEffect(()=>{
    if(!flash?.notice_id)return;
    const messages=JSON.parse(errorText) as string[];
    if(messages.length)add({id:'error:'+flash.notice_id,kind:'error',messages});
    if(flash.ok)add({id:'flash:'+flash.notice_id,kind:/\bqueued\b/i.test(flash.ok)?'info':'success',messages:[flash.ok]});
  },[flash?.notice_id,flash?.ok,errorText,add]);
  const operation=url.split('?')[0]==='/channels'?props.operation:null;
  useEffect(()=>{
    if(!operation?.id||operation.busy)return;
    if(operation.message)add({id:'channel:'+operation.id,kind:operation.ok?'success':'error',messages:[operation.message]});
  },[operation?.id,operation?.busy,operation?.message,operation?.ok,add]);
  if(!items.length)return null;
  return createPortal(<div className="studio-toast-stack" aria-label="Notifications">{items.map(toast=><ToastItem key={toast.id} toast={toast} dismiss={dismiss}/>)}</div>,document.body);
}
