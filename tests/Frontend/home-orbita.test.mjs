import {chromium} from '../../video/node_modules/playwright/index.mjs';
import assert from 'node:assert/strict';
import {mkdirSync,writeFileSync} from 'node:fs';
const out=new URL('../../assets-privados/criativos/landing-home-2026-10/orbita-qa/',import.meta.url).pathname;
mkdirSync(out,{recursive:true});
const browser=await chromium.launch({args:['--no-sandbox']});const report=[];
const positions=p=>p.locator('.od-orbita .cartao:visible').evaluateAll(es=>es.map(e=>e.style.transform));
try{
for(const width of [320,360,390,430,768,860,861,900,1024,1440,1920])for(const theme of ['light','dark']){
 const ctx=await browser.newContext({viewport:{width,height:width<861?900:1080},isMobile:width<861,hasTouch:width<861});
 await ctx.addInitScript(t=>{localStorage.setItem('oficialdata-theme',t);localStorage.setItem('od_cookie_consent','rejected');},theme);
 const p=await ctx.newPage(),errors=[],bad=[];p.on('pageerror',e=>errors.push(e.message));p.on('response',r=>{if(r.url().startsWith('https://oficialdata.com.br/')&&r.status()>=400)bad.push([r.status(),r.url()]);});
 assert.equal((await p.goto('https://oficialdata.com.br/',{waitUntil:'networkidle'})).status(),200);
 await p.evaluate(()=>document.fonts.ready);await p.waitForTimeout(2000);
 assert.equal(await p.locator('h1').count(),1);assert.equal(await p.locator('.od-orbita #pausar').count(),0);
 assert.equal(await p.locator('script[src*="/js/theme.js"]').count(),1);
 assert.equal(await p.locator('.od-orbita').getByText('Conceito visual').count(),0);
 const metrics=await p.evaluate(()=>{const r=e=>{const b=e.getBoundingClientRect();return {x:b.x,y:b.y,right:b.right,bottom:b.bottom,width:b.width,height:b.height};};return {overflow:document.documentElement.scrollWidth-innerWidth,cta:r(document.querySelector('.od-orbita .cta')),text:r(document.querySelector('.od-orbita .texto')),stage:r(document.querySelector('.od-orbita .palco')),font:getComputedStyle(document.querySelector('.od-orbita h1')).fontFamily};});
 assert.ok(metrics.overflow<=1,JSON.stringify(metrics));
 if(width>860)assert.ok(metrics.stage.x>=metrics.text.right+30);else assert.ok(metrics.stage.y>=metrics.cta.bottom+17);
 await p.screenshot({path:`${out}${width}-${theme}.png`});
 // Dynamic OS preference, including repeated transitions in the same session.
 await p.emulateMedia({reducedMotion:'reduce'});await p.waitForFunction(()=>document.querySelector('[data-home-orbita]').dataset.reducedMotion==='true');

 let pos=await positions(p);await p.waitForTimeout(250);assert.deepEqual(await positions(p),pos);

 await p.emulateMedia({reducedMotion:'no-preference'});await p.waitForFunction(()=>document.querySelector('[data-home-orbita]').dataset.reducedMotion==='false');await p.emulateMedia({reducedMotion:'reduce'});await p.waitForFunction(()=>document.querySelector('[data-home-orbita]').dataset.reducedMotion==='true');
pos=await positions(p);await p.waitForTimeout(200);assert.deepEqual(await positions(p),pos);
 assert.match(await p.locator('.od-orbita #cta').getAttribute('href'),/\/cadastro$/);
 assert.deepEqual(errors,[]);assert.deepEqual(bad,[]);report.push({width,theme,metrics,errors,bad,dynamicReducedMotion:true});console.log('OK',width,theme);await ctx.close();
}
}finally{await browser.close();writeFileSync(out+'matrix.json',JSON.stringify(report,null,2));}
