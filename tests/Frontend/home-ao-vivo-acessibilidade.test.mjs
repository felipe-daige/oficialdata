import {chromium} from '../../video/node_modules/playwright/index.mjs';import assert from 'node:assert/strict';
const browser=await chromium.launch({args:['--no-sandbox']});
try{
for(const width of [1440,390]){
const ctx=await browser.newContext({viewport:{width,height:900},isMobile:width===390,hasTouch:width===390,ignoreHTTPSErrors:true});const page=await ctx.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
const initialResponse=await page.goto('https://oficialdata.com.br/',{waitUntil:'networkidle'});const originalHTML=await initialResponse.text();if(await page.locator('#cookie-consent-reject').isVisible())await page.locator('#cookie-consent-reject').click();
const initial=await page.locator('html').getAttribute('data-theme');
if(width===390)await page.locator('#mobile-menu-btn').click();
await page.locator('[data-theme-toggle]:visible').click();assert.notEqual(await page.locator('html').getAttribute('data-theme'),initial);
await page.locator('[data-theme-toggle]:visible').click();assert.equal(await page.locator('html').getAttribute('data-theme'),initial);
if(width===390)await page.locator('#mobile-menu-btn').click();
await page.locator('.od-orbita #cta').focus();await page.keyboard.press('Tab');assert.equal(await page.locator('.od-orbita .cartao').first().evaluate(e=>e.matches(':focus-visible')),true);
await page.locator('.faq summary').first().focus();await page.keyboard.press('Space');assert.equal(await page.locator('.faq details').first().getAttribute('open'),'');
await page.evaluate(()=>{window.initInicio();document.dispatchEvent(new Event('contentLoaded'));window.initInicio();});assert.equal(await page.locator('[data-home-orbita]').count(),1);assert.equal(await page.locator('.od-orbita #pausar').count(),0);
// Manual demonstration: roving keyboard focus, deep links and the existing catalog dialog.
await page.locator('[data-demo-proxima="3"]').click();assert.equal(await page.locator('#demo-comprovante').isVisible(),true);
await page.locator('[data-demo-aba="2"]').click();
await page.locator('[data-demo-aba="2"]').focus();await page.keyboard.press('ArrowRight');
assert.equal(await page.locator('[data-demo-aba="3"]').getAttribute('aria-selected'),'true');
assert.equal(await page.locator('#demo-comprovante').isVisible(),true);
await page.keyboard.press('Home');assert.equal(await page.locator('#demo-consultar').isVisible(),true);
await page.keyboard.press('End');assert.equal(await page.locator('#demo-comprovante').isVisible(),true);
await page.locator('#demo-comprovante a[target="_blank"]').focus();assert.equal(await page.locator('#demo-comprovante a[target="_blank"]').evaluate(e=>e.matches(':focus-visible')),true);
const [documentPage]=await Promise.all([ctx.waitForEvent('page'),page.locator('#demo-comprovante a[target="_blank"]').click()]);await documentPage.waitForLoadState();assert.match(documentPage.url(),/comprovante-demo-.*\.jpg$/);await documentPage.close();
await page.evaluate(()=>{location.hash='consultar';});await page.waitForFunction(()=>!document.querySelector('#demo-consultar').hidden);
await page.locator('#demo-consultar [data-abrir]').click();await page.locator('#modal-catalogo[open]').waitFor();await page.keyboard.press('Escape');
for(const theme of ['light','dark']){
 await page.evaluate(t=>window.OficialDataTheme.set(t),theme);
 const cta=page.locator('.od-fecho__cta');await cta.focus();assert.equal(await cta.evaluate(e=>e.matches(':focus-visible')),true);await cta.hover();
 const contrast=await cta.evaluate(el=>{const c=getComputedStyle(el),lum=s=>{const rgb=s.match(/[\d.]+/g).slice(0,3).map(Number).map(v=>{v/=255;return v<=.04045?v/12.92:((v+.055)/1.055)**2.4;});return rgb.reduce((a,v,i)=>a+v*[.2126,.7152,.0722][i],0);};const a=lum(c.color),b=lum(c.backgroundColor);return (Math.max(a,b)+.05)/(Math.min(a,b)+.05);});assert.ok(contrast>=4.5,`${theme} closing CTA contrast ${contrast}`);
 assert.match(await cta.getAttribute('href'),/\/cadastro$/);
}
const plan=page.locator('[data-home-plano] a[href*="plano="]').first();assert.ok(await plan.count());assert.equal((await ctx.request.get(await plan.getAttribute('href'))).status(),200);
assert.equal((await ctx.request.get(await page.locator('.prices-foot a').getAttribute('href'))).status(),200);
for(const link of await page.locator('.od-tarefas a[href*="/solucoes/"]').evaluateAll(es=>[...new Set(es.map(e=>e.href))]))assert.equal((await ctx.request.get(link)).status(),200,link);
// Inspect only the navigation destination; serve the original home HTML to avoid executing a consultation.
const navigations=[];await page.route('**/*',route=>{const request=route.request();if(request.isNavigationRequest()&&request.frame()===page.mainFrame()){navigations.push(request.url());return route.fulfill({status:200,contentType:'text/html',body:originalHTML});}return route.continue();});
for(const [value,type] of [['529.982.247-25','cpf'],['1012345-98.2025.8.26.0100','processo'],['SP 123456','oab'],['Marina Lima','nome']]){
 await page.locator('[data-demo-aba="1"]').click();
 await page.locator('#busca-final').fill(value);await page.locator('form[data-busca] button').click();await page.waitForLoadState('networkidle');
 const destination=new URL(navigations.at(-1));assert.equal(destination.pathname,'/cadastro');assert.equal(destination.search,'?origem=home-'+type);
}
await page.locator('[data-demo-aba="1"]').click();await page.locator('#busca-final').fill('00000000E08G12');await page.locator('form[data-busca] button').click();await page.waitForLoadState('networkidle');assert.equal(new URL(navigations.at(-1)).searchParams.get('cnpj'),'00000000E08G12');
assert.deepEqual(errors,[]);console.log('theme, keyboard, idempotence, PII routes OK',width);await ctx.close();
}
for(const width of [1440,390,320]){
const page=await browser.newPage({viewport:{width,height:900},javaScriptEnabled:false,ignoreHTTPSErrors:true});await page.goto('https://oficialdata.com.br/');
assert.equal(await page.locator('form[data-busca]').getAttribute('method'),'GET');assert.equal(await page.locator('form[data-busca] input').getAttribute('name'),'cnpj');assert.equal(await page.locator('form[data-busca] button').isDisabled(),false);
assert.equal(await page.locator('[data-demo-etapa]:visible').count(),3);
assert.equal(await page.locator('.od-categorias summary').count(),0);assert.ok(await page.locator('.od-categorias .group:visible').count()>0);
assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));console.log('no JS OK',width);await page.close();
}
}finally{await browser.close();}
