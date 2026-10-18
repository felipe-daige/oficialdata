import {chromium} from '../../video/node_modules/playwright/index.mjs';
import assert from 'node:assert/strict';
import {mkdirSync,writeFileSync} from 'node:fs';
const out=new URL('../../assets-privados/criativos/landing-home-2026-10/ferramentas-home-20261018/',import.meta.url).pathname;
mkdirSync(out,{recursive:true});const browser=await chromium.launch({args:['--no-sandbox']});const report=[];
try{
 for(const width of [1440,1280,1101,1024,768,640,390,320])for(const theme of ['light','dark']){
  const context=await browser.newContext({viewport:{width,height:1100},reducedMotion:'reduce',locale:'pt-BR'});
  await context.addInitScript(t=>localStorage.setItem('oficialdata-theme',t),theme);
  const page=await context.newPage(),errors=[],bad=[];page.on('pageerror',e=>errors.push(e.message));page.on('response',r=>{if(r.status()>=400&&/home-ferramentas|landing\/tarefas/.test(r.url()))bad.push([r.status(),r.url()]);});
  const response=await page.goto('https://oficialdata.com.br/',{waitUntil:'networkidle'});assert.equal(response.status(),200);await page.evaluate(()=>document.fonts.ready);
  const reject=page.locator('#cookie-consent-reject');if(await reject.isVisible())await reject.click();
  const root=page.locator('[data-home-tools]');await root.waitFor();assert.equal(await root.getAttribute('data-tools-ready'),'true');
  assert.equal(await page.locator('.od-tarefas').count(),1);assert.equal(await page.locator('.od-tarefas__grid').count(),0);assert.equal(await page.getByRole('heading',{name:'O que você precisa fazer?',exact:true}).count(),1);
  assert.deepEqual(await root.locator('.tools .tool-title').allTextContents(),['Consultar','Investigar','Acompanhar processos','Calculadoras','Organizar o escritório','Gerar relatórios','Integrar via API']);
  assert.equal(await page.locator('html').getAttribute('data-theme'),theme);
  const heights=[];
  for(let i=0;i<7;i++){
   await root.locator('.tools button').nth(i).click();await page.evaluate(()=>new Promise(requestAnimationFrame));heights.push(await root.locator('.detail>.visual').evaluate(e=>e.clientHeight));
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),`${width}/${theme}/${i} horizontal overflow`);
   const images=await root.locator('.detail img').evaluateAll(es=>es.map(e=>({src:e.src,ok:e.complete&&e.naturalWidth>0})));for(const im of images)assert.ok(im.ok,`image ${im.src}`);
   if(i===1){assert.equal(await root.locator('.rg-card').count(),6);assert.match(await root.locator('.rg-income').innerText(),/8.500/);}
   if(i===3){
    const rects=[];for(const mode of ['sentenca','atualizacao','custo','regimes']){await root.locator(`.detail [data-calculator=${mode}]`).click();assert.equal(await root.locator('.detail .calculator-body table').count(),0);rects.push(await root.locator('.detail .calculator-body').evaluate(e=>({width:e.clientWidth,height:e.clientHeight})));}
    for(const rect of rects)assert.deepEqual(rect,rects[0]);
    await root.locator('.detail [data-tax-compare]').selectOption('pres');
    await root.locator('.expand').click();assert.equal(await root.locator('.zoom .calculator-scene').getAttribute('data-calculator-mode'),'regimes');assert.equal(await root.locator('.zoom [data-tax-compare]').inputValue(),'pres');await page.keyboard.press('Escape');await root.locator('.zoom').waitFor({state:'hidden'});
   }
   if(i===6){const result=await root.locator('.detail .ra-code').evaluate(e=>{const pre=e.querySelector('pre'),r=pre.getBoundingClientRect(),p=e.getBoundingClientRect(),data=JSON.parse(pre.textContent);return{lines:pre.textContent.split('\n').length,url:data.documento.url,fits:r.bottom<=p.bottom+1,scroll:e.scrollHeight<=e.clientHeight+1};});assert.ok(result.lines>=22&&result.fits&&result.scroll);assert.ok(result.url);}
   if([1440,390,320].includes(width))await root.locator('.detail').screenshot({path:`${out}${width}-${theme}-${i}.png`,style:'.lp-header{visibility:hidden!important}'});
  }
  assert.equal(new Set(heights).size,1,`uniform stage ${width}/${theme}`);
  await root.locator('.expand').click();assert.equal(await root.locator('.zoom[open]').count(),1);await page.keyboard.press('Escape');await root.locator('.zoom').waitFor({state:'hidden'});assert.equal(await root.locator('.expand').evaluate(e=>e===document.activeElement),true);
  await root.locator('.tools button').first().press('End');assert.equal(await root.locator('.detail>.visual').getAttribute('data-scene'),'api');await root.locator('.tools button').last().press('Home');assert.equal(await root.locator('.detail>.visual').getAttribute('data-scene'),'consultar');
  assert.equal(await page.locator('[data-cat2] .chip').count(),5);assert.equal(await page.locator('[data-demonstracao]').count(),1);
  assert.deepEqual(errors,[]);assert.deepEqual(bad,[]);report.push({width,theme,heights,errors,bad});await context.close();
 }
 const context=await browser.newContext({javaScriptEnabled:false,viewport:{width:390,height:1100}});const page=await context.newPage();await page.goto('https://oficialdata.com.br/');assert.equal(await page.locator('[data-home-tools] .tools a').count(),7);assert.equal(await page.locator('[data-home-tools] .home-tools-fallback').isVisible(),true);await context.close();
 writeFileSync(out+'validacao.json',JSON.stringify(report,null,2));console.log(JSON.stringify({scenarios:report.length,passed:true}));
}finally{await browser.close();}
