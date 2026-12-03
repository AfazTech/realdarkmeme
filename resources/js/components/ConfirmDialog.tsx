import { useEffect, useId, useRef, type ReactNode } from 'react';
import { createPortal } from 'react-dom';

export function ConfirmDialog({title,children,busy=false,onCancel,onConfirm,confirmLabel='Confirm',busyLabel='Publishing…',disabled=false}:{
 title:string;children:ReactNode;busy?:boolean;onCancel:()=>void;onConfirm:()=>void;confirmLabel?:string;busyLabel?:string;disabled?:boolean;
}){
 const ref=useRef<HTMLDialogElement>(null);
 const titleId=useId();
 const cancel=useRef<HTMLButtonElement>(null);
 useEffect(()=>{
   const dialog=ref.current;
   const previous=document.activeElement instanceof HTMLElement?document.activeElement:null;
   dialog?.showModal();
   cancel.current?.focus();
   return ()=>{dialog?.close();previous?.focus();};
 },[]);
 return createPortal(<dialog ref={ref} className="studio-confirm-dialog" aria-labelledby={titleId} onCancel={e=>{e.preventDefault();if(!busy)onCancel();}}>
   <div className="studio-confirm-heading"><span className="studio-confirm-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round"><path d="m22 2-7 20-4-9-9-4 20-7ZM22 2 11 13"/></svg></span><button type="button" className="studio-confirm-close" aria-label="Close confirmation" disabled={busy} onClick={onCancel}>×</button></div>
   <h2 id={titleId}>{title}</h2><div className="studio-confirm-content">{children}</div>
   <div className="studio-confirm-actions"><button ref={cancel} type="button" className="btn btn-subtle" disabled={busy} onClick={onCancel}>Cancel</button><button type="button" className="btn btn-accent" disabled={busy||disabled} onClick={onConfirm}>{busy?busyLabel:confirmLabel}</button></div>
 </dialog>,document.body);
}
