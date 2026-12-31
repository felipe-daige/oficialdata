import { evidenciasAdmin } from '../../Frontend/support/caminhos.mjs';
import {chromium} from './playwright.mjs';
import {readFile,writeFile} from 'node:fs/promises';
import assert from 'node:assert/strict';
import {login} from './auth.mjs';
const base=process.env.ADMIN_E2E_URL,out=evidenciasAdmin();
if(!/^http:\/\/(127\.0\.0\.1|172\.\d+\.\d+\.\d+):8918$/.test(base||''))throw Error('Ambiente isolado obrigatório');
const credentials=JSON.parse(await readFile(out+'/credentials.json','utf8')),fixture=JSON.parse(await readFile(out+'/fixture-manifest.json','utf8'));
const browser=await chromium.launch({headless:true,args:['--no-sandbox']}),report=[];
for(const theme of ['light','dark']){
 const ctx=await browser.newContext({viewport:{width:1440,height:900},colorScheme:theme});await ctx.route('**/*',r=>r.request().url().startsWith(base)||/^(data:|blob:)/.test(r.request().url())?r.continue():r.abort());const page=await ctx.newPage();await login(page,credentials,base);
 for(const path of ['/app/admin','/app/admin/usuarios?conta='+fixture.conta,'/app/admin/qualificacoes?pedido='+fixture.cases['390-dark'].trial,'/app/admin/fontes?q=cnd_federal&fonte=cnd_federal','/app/admin/sistema','/app/marketing','/app/whatsapp?conversa='+fixture.conversa]){
  await page.goto(base+path);await page.locator('#app h1').first().waitFor();await page.evaluate(()=>document.fonts.ready);
  const result={theme,path};
  result.contrast=await page.evaluate(()=>{
   const canvas=document.createElement('canvas'),c=canvas.getContext('2d',{willReadFrequently:true});canvas.width=canvas.height=1;
   const rgb=color=>{c.clearRect(0,0,1,1);c.fillStyle=color;c.fillRect(0,0,1,1);return [...c.getImageData(0,0,1,1).data].map((v,i)=>i===3?v/255:v)};
   const blend=(a,b)=>[0,1,2].map(i=>a[i]*a[3]+b[i]*(1-a[3])).concat(1);
   const lum=v=>v.slice(0,3).map(x=>{x/=255;return x<=.04045?x/12.92:((x+.055)/1.055)**2.4}).reduce((s,x,i)=>s+x*[.2126,.7152,.0722][i],0);
   const walker=document.createTreeWalker(document.querySelector('#app'),NodeFilter.SHOW_TEXT),bad=[];let node,checked=0;
   while(node=walker.nextNode()){
    const el=node.parentElement,text=node.textContent.trim();if(!text||!el.checkVisibility({checkOpacity:true,checkVisibilityCSS:true})||el.closest('script,style,[disabled],[aria-disabled=true],[aria-hidden=true]'))continue;
    const style=getComputedStyle(el);if(parseFloat(style.opacity)<1)continue;
    let bg=[255,255,255,1],chain=[];for(let p=el;p;p=p.parentElement)chain.push(p);for(const p of chain.reverse())bg=blend(rgb(getComputedStyle(p).backgroundColor),bg);
    const fg=blend(rgb(style.color),bg),ratio=(Math.max(lum(fg),lum(bg))+.05)/(Math.min(lum(fg),lum(bg))+.05);const large=parseFloat(style.fontSize)>=24||(parseFloat(style.fontSize)>=18.66&&parseInt(style.fontWeight)>=700),minimum=large?3:4.5;checked++;
    if(ratio+.03<minimum)bad.push({text:text.slice(0,90),ratio:Math.round(ratio*100)/100,minimum,color:style.color,background:bg,classes:el.className});
   }
   return {checked,bad};
  });
  await page.setViewportSize({width:720,height:900});result.reflow=await page.evaluate(()=>({body:document.body.scrollWidth,viewport:innerWidth}));assert.ok(result.reflow.body<=721);await page.setViewportSize({width:1440,height:900});
  report.push(result);console.log(JSON.stringify({theme,path,checked:result.contrast.checked,contrastFailures:result.contrast.bad.length,reflow:result.reflow}));
 }
 await page.goto(base+'/app/admin');await page.evaluate(()=>scrollTo(0,document.body.scrollHeight));await page.waitForFunction(()=>{const r=document.querySelector('.sidebar__panel').getBoundingClientRect();return r.top>=-1&&r.bottom<=innerHeight+1;});await page.evaluate(()=>scrollTo(0,0));
 await page.goto(base+'/app/admin');const before=await page.locator('html').getAttribute('data-theme');await page.locator('.ac-search:visible').first().click();await page.locator('.palette__input').waitFor();await page.keyboard.press('Tab');assert.equal(await page.locator('.palette__overlay--open').count(),1);await page.keyboard.press('Escape');const sidebar=page.locator('.sidebar');await sidebar.hover();assert.equal(await page.evaluate(()=>matchMedia('(hover:hover) and (pointer:fine)').matches),true);await page.screenshot({path:out+'/sidebar-hover-'+theme+'.png',animations:'disabled'});await page.locator('[data-theme-toggle]:visible').first().click();await page.reload();assert.notEqual(await page.locator('html').getAttribute('data-theme'),before);await ctx.close();
}
await writeFile(out+'/accessibility.json',JSON.stringify(report,null,2));await browser.close();if(report.some(r=>r.contrast.bad.length))process.exitCode=1;
