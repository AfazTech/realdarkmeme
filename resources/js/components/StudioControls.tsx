import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
export type Value=string|number|boolean;
export type Schema=Record<string,[string,string,string,(string[]|number)?,number?]>;
export type PageData<T>={data:T[];total:number;prev_page_url:string|null;next_page_url:string|null;current_page:number;last_page:number};
export function localUrl(url:string){const u=new URL(url,window.location.origin);return u.pathname+u.search+u.hash;}
export function Pagination<T>({page}:{page:PageData<T>}){
 return <div className="pagination"><nav aria-label="Pagination">{page.prev_page_url&&<Link className="btn btn-subtle" href={localUrl(page.prev_page_url)}>Previous</Link>} <span>Page {page.current_page} / {page.last_page}</span> {page.next_page_url&&<Link className="btn btn-subtle" href={localUrl(page.next_page_url)}>Next</Link>}</nav></div>;
}
export function Status({value}:{value:string}){const classes:Record<string,string>={ready:'success',sent:'success',failed:'danger',uncertain:'warn',processing:'info',sending:'info',downloading:'info',queued:'muted'};return <span className={'status '+(classes[value]??'muted')}><i/>{value==='sent'?'Published':value.charAt(0).toUpperCase()+value.slice(1)}</span>;}
export function Intro({title,section,description,children}:{title:string;section:string;description:string;children?:ReactNode}){return <div className="page-intro"><div><span className="eyebrow">{section}</span><h1>{title} <span className="soft-dot">.</span></h1><p>{description}</p></div>{children}</div>;}
export function SettingFields({schema,values,onChange}:{schema:Schema;values:Record<string,Value>;onChange:(k:string,v:Value)=>void}){
 return <div className="setting-fields">{Object.entries(schema).map(([key,s])=><div className="setting-item" key={key}><label htmlFor={'s_'+key}>{s[0]}</label>{s[1]==='boolean'?<label className="toggle-label"><input id={'s_'+key} type="checkbox" checked={values[key]===true||values[key]===1||values[key]==='1'} onChange={e=>onChange(key,e.target.checked)}/><span/>Enabled</label>:s[1]==='select'?<select className="field" id={'s_'+key} value={String(values[key]??'')} onChange={e=>onChange(key,e.target.value)}>{(s[3] as string[]).map(option=><option key={option} value={option}>{option}</option>)}</select>:<input className="field" id={'s_'+key} type={s[1]==='integer'||s[1]==='number'?'number':s[1]==='color'?'color':'text'} step={s[1]==='number'?'any':s[1]==='integer'?1:undefined} min={typeof s[3]==='number'?s[3]:undefined} max={s[4]} value={String(values[key]??'')} onChange={e=>onChange(key,e.target.value)}/>}</div>)}</div>;
}
