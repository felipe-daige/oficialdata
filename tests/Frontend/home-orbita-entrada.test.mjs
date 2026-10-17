import {chromium} from '../../video/node_modules/playwright/index.mjs';
import assert from 'node:assert/strict';import {writeFileSync} from 'node:fs';
const out=new URL('../../assets-privados/criativos/landing-home-2026-10/orbita-qa/',import.meta.url).pathname;
const b=await chromium.launch({args:['--no-sandbox']});const report=[];
try{for(const width of [320,390,1440,1920])for(const theme of ['light','dark']){
 const ctx=await b.newContext({viewport:{width,height:900},isMobile:width<500,hasTouch:width<500});await ctx.addInitScript(t=>{localStorage.setItem('oficialdata-theme',t);localStorage.setItem('od_cookie_consent','rejected');},theme);
 await ctx.addInitScript(()=>{
  new MutationObserver(records=>{for(const r of records)if(r.type==='attributes'&&r.attributeName==='data-ready'&&r.target.matches('[data-home-orbita]'))window.orbitaFirstOpacity=Number(getComputedStyle(r.target).opacity);}).observe(document,{subtree:true,attributes:true,attributeFilter:['data-ready']});
 });
 const p=await ctx.newPage(),errors=[];p.on('pageerror',e=>errors.push(e.message));
 for(let reload=0;reload<2;reload++){
  let release;const gate=new Promise(r=>release=r);await p.route('**/js/home-orbita.js?*',async route=>{await gate;await route.continue();});
  if(reload)await p.reload({waitUntil:'commit'});else await p.goto('https://oficialdata.com.br/',{waitUntil:'commit'});
  await p.waitForSelector('[data-home-orbita]',{state:'attached'});await p.waitForTimeout(250);
  const initial=await p.locator('[data-home-orbita]').evaluate(e=>({ready:e.hasAttribute('data-ready'),opacity:getComputedStyle(e).opacity,visibility:getComputedStyle(e).visibility}));assert.deepEqual(initial,{ready:false,opacity:'0',visibility:'hidden'});
  release();await p.waitForSelector('[data-home-orbita][data-ready]',{state:'attached'});
  const start=await p.locator('[data-home-orbita]').evaluate(e=>({opacity:Number(getComputedStyle(e).opacity),animation:getComputedStyle(e).animationName,positioned:[...e.querySelectorAll('.cartao')].filter(c=>!c.hidden).every(c=>c.style.transform.includes('translate3d'))}));assert.ok(start.positioned);assert.equal(start.animation,'od-orbita-entrada');assert.ok(await p.evaluate(()=>window.orbitaFirstOpacity)<1);
  await p.waitForTimeout(1000);assert.equal(await p.locator('[data-home-orbita]').evaluate(e=>getComputedStyle(e).opacity),'1');
  if(reload)await p.screenshot({path:`${out}entrada-${width}-${theme}.png`});
  await p.unroute('**/js/home-orbita.js?*');report.push({width,theme,reload:Boolean(reload),initial,start});
 }
 await p.emulateMedia({reducedMotion:'reduce'});await p.reload({waitUntil:'networkidle'});assert.equal(await p.locator('[data-home-orbita]').evaluate(e=>getComputedStyle(e).animationName),'none');assert.deepEqual(errors,[]);console.log('Entrada/F5 OK',width,theme);await ctx.close();
}}finally{await b.close();writeFileSync(out+'entrance.json',JSON.stringify(report,null,2));}
