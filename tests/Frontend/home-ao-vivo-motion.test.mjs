import {chromium} from '../../video/node_modules/playwright/index.mjs';import assert from 'node:assert/strict';import {writeFileSync,mkdirSync} from 'node:fs';
const out = new URL('../../assets-privados/criativos/landing-home-2026-10/entrega/qa', import.meta.url).pathname;
mkdirSync(out, {recursive: true});
const browser=await chromium.launch({args:['--no-sandbox']});const report=[];
try{
for(const width of [390,320])for(const theme of ['light','dark']){
const ctx=await browser.newContext({viewport:{width,height:844},isMobile:true,hasTouch:true,ignoreHTTPSErrors:true});
await ctx.addInitScript(t=>localStorage.setItem('oficialdata-theme',t),theme);const page=await ctx.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
await page.goto('https://oficialdata.com.br/',{waitUntil:'networkidle'});if(await page.locator('#cookie-consent-reject').isVisible())await page.locator('#cookie-consent-reject').click();
await page.locator('.cons-story__stage').scrollIntoViewIfNeeded();await page.mouse.move(1,1);await page.waitForTimeout(800);
const initial=await page.locator('.cons-story__stage').boundingBox();
await page.screenshot({path:`${out}/${width}-${theme}-animacao.png`});
await page.locator('.live__pause').click();const stopped=await page.locator('[data-pos]').textContent();
const progress=()=>page.locator('.cons-story__seg .is-current b').evaluate(e=>getComputedStyle(e).transform);
const pausedProgress=await progress();await page.waitForTimeout(2700);assert.equal(await page.locator('[data-pos]').textContent(),stopped);assert.equal(await progress(),pausedProgress);
await page.locator('[data-prox]').click();assert.notEqual(await page.locator('[data-pos]').textContent(),stopped);assert.equal((await page.locator('.cons-story__stage').boundingBox()).height,initial.height);
await page.locator('[data-ant]').click();assert.equal(await page.locator('[data-pos]').textContent(),stopped);
// Pointer gestures use the browser's touch input path.
const cdp=await ctx.newCDPSession(page),r=await page.locator('.cons-story__stage').boundingBox();
await cdp.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[{x:r.x+r.width-30,y:r.y+80}]});
await cdp.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[{x:r.x+35,y:r.y+80}]});
await cdp.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});
await page.waitForTimeout(450);assert.notEqual(await page.locator('[data-pos]').textContent(),stopped);
await page.locator('.live__pause').click();
// Leaving the viewport must pause the progress and timer.
await page.locator('#cat2-busca').scrollIntoViewIfNeeded();await page.waitForTimeout(250);
const offscreen=await page.locator('[data-pos]').textContent();await page.waitForTimeout(2700);assert.equal(await page.locator('[data-pos]').textContent(),offscreen);
await page.locator('.cons-story__stage').scrollIntoViewIfNeeded();await page.mouse.move(1,1);
await page.waitForFunction(()=>document.querySelector('[data-pos]').textContent==='Resumo',null,{timeout:23000});
assert.equal(await page.locator('.cons-story__stage').boundingBox().then(b=>b.height),initial.height);
const summary=page.locator('.cons-story__fim .live__dossie');assert.equal(await summary.evaluate(e=>getComputedStyle(e).opacity),'1');
await page.waitForTimeout(500);await page.screenshot({path:`${out}/${width}-${theme}-resumo.png`});
await page.locator('[data-prox]').click();assert.equal(await page.locator('[data-pos]').textContent(),'1 de 8');
// Measure rAF cadence in Chromium while the animation is visible.
const frames=await page.evaluate(()=>new Promise(resolve=>{const times=[];let last=performance.now();function sample(now){times.push(now-last);last=now;if(times.length<150)requestAnimationFrame(sample);else resolve({median:times.sort((a,b)=>a-b)[75],slow:times.filter(t=>t>25).length,frames:times.length});}requestAnimationFrame(sample);}));
assert.deepEqual(errors,[]);report.push({width,theme,height:initial.height,frames,errors});console.log('motion OK',width,theme,frames);await ctx.close();
}
for(const width of [1440,390]){
const page=await browser.newPage({viewport:{width,height:900},isMobile:width===390,hasTouch:width===390,reducedMotion:'reduce',ignoreHTTPSErrors:true});await page.goto('https://oficialdata.com.br/',{waitUntil:'networkidle'});
if(width===390){await page.locator('.cons-story__stage').scrollIntoViewIfNeeded();assert.equal(await page.locator('[data-pos]').textContent(),'Resumo');await page.waitForTimeout(2800);assert.equal(await page.locator('[data-pos]').textContent(),'Resumo');await page.locator('[data-ant]').click();assert.equal(await page.locator('[data-pos]').textContent(),'8 de 8');await page.waitForTimeout(2600);assert.equal(await page.locator('[data-pos]').textContent(),'8 de 8');}
else assert.equal(await page.locator('.live__fontes li[data-estado="pronto"]').count(),8);
console.log('reduced OK',width);await page.close();}
}finally{await browser.close();writeFileSync(out+'/motion-report.json',JSON.stringify(report,null,2));}
