import { evidencias } from './support/caminhos.mjs';
import {chromium} from '../Browser/Admin/playwright.mjs';
import assert from 'node:assert/strict';import {writeFileSync} from 'node:fs';
const browser=await chromium.launch({args:['--no-sandbox']});const report=[];
const positions=p=>p.locator('.od-orbita .cartao:visible').evaluateAll(es=>es.map(e=>e.style.transform));
try{for(const width of [390,1440]){
 const ctx=await browser.newContext({viewport:{width,height:900},isMobile:width===390,hasTouch:width===390});await ctx.addInitScript(()=>localStorage.setItem('od_cookie_consent','rejected'));
 const p=await ctx.newPage(),errors=[];p.on('pageerror',e=>errors.push(e.message));await p.goto('https://oficialdata.com.br/',{waitUntil:'networkidle'});await p.waitForTimeout(2200);
 const cards=p.locator('.od-orbita .cartao:visible');
 await p.emulateMedia({reducedMotion:'reduce'});await p.waitForFunction(()=>document.querySelector('[data-home-orbita]').dataset.reducedMotion==='true');let before=await positions(p);await p.waitForTimeout(250);assert.deepEqual(await positions(p),before);
 await p.locator('.od-orbita #cta').focus();await p.keyboard.press('Tab');assert.equal(await cards.first().evaluate(e=>e.matches(':focus-visible')),true);await p.keyboard.press('Enter');assert.equal(await cards.first().evaluate(e=>e.classList.contains('foco')),true);
 await p.locator('.od-orbita #cta').focus();
 // Touch chooses a card, then cancellation keeps the stable caption unchanged.
 if(width===390){
  await cards.first().tap();const caption=await p.locator('#legenda').textContent();assert.match(caption,/Certidões/);await p.waitForTimeout(350);assert.equal(await p.locator('#legenda').textContent(),caption);
  await p.locator('#palco').dispatchEvent('pointerdown',{pointerId:1,pointerType:'touch',button:0,clientX:50,clientY:400});await p.locator('#palco').dispatchEvent('pointercancel',{pointerId:1,pointerType:'touch',clientX:50,clientY:400});assert.equal(await p.locator('#legenda').textContent(),caption);
  const cdp=await ctx.newCDPSession(p);const stage=await p.locator('#palco').boundingBox();const y=Math.min(stage.y+stage.height/2,750),x=width/2;
  const scroll=await p.evaluate(()=>scrollY);
  await cdp.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[{x,y}]});await cdp.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[{x,y:y-100}]});await cdp.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[{x,y:y-200}]});await cdp.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});await p.waitForTimeout(400);assert.ok(await p.evaluate(()=>scrollY)>scroll);assert.equal(await p.locator('#legenda').textContent(),caption);
 }
 await p.locator('#palco').scrollIntoViewIfNeeded();await p.mouse.move(1,1);before=await positions(p);const r=await p.locator('#palco').boundingBox();await p.mouse.move(r.x+r.width/2,r.y+r.height/2);await p.mouse.down();await p.mouse.move(r.x+r.width/2+70,r.y+r.height/2,{steps:8});await p.mouse.up();assert.notDeepEqual(await positions(p),before);
 // Running animation sleeps outside the viewport and when the document is hidden.
 await p.emulateMedia({reducedMotion:'no-preference'});await p.waitForTimeout(100);await p.locator('#cat2-busca').scrollIntoViewIfNeeded();await p.waitForTimeout(150);before=await positions(p);await p.waitForTimeout(250);assert.deepEqual(await positions(p),before);
 await p.locator('#palco').scrollIntoViewIfNeeded();await p.waitForTimeout(200);await p.evaluate(()=>{Object.defineProperty(document,'hidden',{configurable:true,get:()=>true});document.dispatchEvent(new Event('visibilitychange'));});await p.waitForTimeout(100);before=await positions(p);await p.waitForTimeout(250);assert.deepEqual(await positions(p),before);await p.evaluate(()=>{delete document.hidden;document.dispatchEvent(new Event('visibilitychange'));});
 await p.evaluate(()=>window.scrollTo(0,0));if(width===390)await p.locator('#mobile-menu-btn').click();const theme=await p.locator('html').getAttribute('data-theme');await p.locator('[data-theme-toggle]:visible').click();assert.notEqual(await p.locator('html').getAttribute('data-theme'),theme);if(width===390)await p.locator('#mobile-menu-btn').click();
 await p.locator('.od-orbita #cta').click();await p.waitForURL('**/cadastro');assert.equal((await p.locator('#signup-form').count()),1);
 assert.deepEqual(errors,[]);report.push({width,reducedMotion:true,keyboard:true,drag:true,touch:width===390,offscreen:true,hiddenDocument:'simulated visibilitychange',theme:true,signup:true,errors});console.log('Interactions OK',width);await ctx.close();
}}finally{await browser.close();writeFileSync(evidencias('criativos/landing-home-2026-10/orbita-qa') + '/interactions.json',JSON.stringify(report,null,2));}
