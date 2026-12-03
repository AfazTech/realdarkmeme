import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import type { ComponentType, ReactNode } from 'react';
import { StudioLayout } from './components/StudioLayout';
type PageComponent = ComponentType<any> & { layout?: (page: ReactNode)=>ReactNode };
const pages=import.meta.glob<{default:PageComponent}>('./pages/*.tsx',{eager:true});
createInertiaApp({
  title: title=>title ? title+' | RealDarkMeme' : 'RealDarkMeme',
  resolve: name=>{
    const page=pages['./pages/'+name+'.tsx']?.default;
    if(!page) throw new Error('Unknown page: '+name);
    page.layout ??= content=><StudioLayout>{content}</StudioLayout>;
    return page;
  },
  setup({el,App,props}) { createRoot(el).render(<App {...props}/>); },
});
