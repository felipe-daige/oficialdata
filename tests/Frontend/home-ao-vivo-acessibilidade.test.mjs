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
// Inspect only the navigation destination; serve the original home HTML to avoid executing a consultation.
const navigations=[];await page.route('**/*',route=>{const request=route.request();if(request.isNavigationRequest()&&request.frame()===page.mainFrame()){navigations.push(request.url());return route.fulfill({status:200,contentType:'text/html',body:originalHTML});}return route.continue();});
for(const [value,type] of [['529.982.247-25','cpf'],['1012345-98.2025.8.26.0100','processo'],['SP 123456','oab'],['Marina Lima','nome']]){
 await page.locator('#busca-final').fill(value);await page.locator('form[data-busca] button').click();await page.waitForLoadState('networkidle');
 const destination=new URL(navigations.at(-1));assert.equal(destination.pathname,'/cadastro');assert.equal(destination.search,'?origem=home-'+type);
}
await page.locator('#busca-final').fill('00000000E08G12');await page.locator('form[data-busca] button').click();await page.waitForLoadState('networkidle');assert.equal(new URL(navigations.at(-1)).searchParams.get('cnpj'),'00000000E08G12');
assert.deepEqual(errors,[]);console.log('theme, keyboard, idempotence, PII routes OK',width);await ctx.close();
}
for(const width of [1440,390,320]){
const page=await browser.newPage({viewport:{width,height:900},javaScriptEnabled:false,ignoreHTTPSErrors:true});await page.goto('https://oficialdata.com.br/');
assert.equal(await page.locator('form[data-busca]').getAttribute('method'),'GET');assert.equal(await page.locator('form[data-busca] input').getAttribute('name'),'cnpj');assert.equal(await page.locator('form[data-busca] button').isDisabled(),false);
assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));console.log('no JS OK',width);await page.close();
}
}finally{await browser.close();}
