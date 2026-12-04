import {chromium} from '../../video/node_modules/playwright/index.mjs';
import {writeFileSync,mkdirSync} from 'node:fs';import assert from 'node:assert/strict';
const out = new URL('../../assets-privados/criativos/landing-home-2026-10/pos-orbita-enxuta-qa', import.meta.url).pathname;
mkdirSync(out, {recursive: true});
const browser=await chromium.launch({args:['--no-sandbox']});const report=[];
try {
for(const width of [1920,1440,1024,768,390,320])for(const theme of ['light','dark']){
 const context=await browser.newContext({viewport:{width,height:width<760?844:1000},isMobile:width<=390,hasTouch:width<=768,ignoreHTTPSErrors:true,locale:'pt-BR'});
 await context.addInitScript(t=>localStorage.setItem('oficialdata-theme',t),theme);
 const page=await context.newPage(),errors=[],bad=[];page.on('pageerror',e=>errors.push(e.message));
 page.on('response',r=>{if(r.url().includes('oficialdata.com.br')&&r.status()>=400)bad.push([r.status(),r.url()]);});
 const response=await page.goto('https://oficialdata.com.br/',{waitUntil:'networkidle'});assert.equal(response.status(),200);
 await page.evaluate(()=>document.fonts.ready);await page.waitForTimeout(900);
 const reject=page.locator('#cookie-consent-reject');if(await reject.isVisible())await reject.click();
 await page.screenshot({path:`${out}/${width}-${theme}-hero.png`});
 assert.equal(await page.locator('[data-home-live]').count(),1);assert.equal(await page.locator('[data-home-orbita] .cartao').count(),6);
 const overflow=await page.evaluate(()=>({page:document.documentElement.scrollWidth,window:innerWidth,offenders:[...document.querySelectorAll('[data-home-live] *')].filter(e=>{const r=e.getBoundingClientRect(),s=getComputedStyle(e);return r.width&&s.position!=='absolute'&&r.right>innerWidth+2&&s.display!=='none';}).slice(0,10).map(e=>e.className)}));
 assert.ok(overflow.page<=overflow.window+1,JSON.stringify({width,theme,overflow}));
 // "Você poderá consultar": índice + painel a partir de 900 px, acordeão abaixo; sempre um aberto ao carregar.
 const assuntos=page.locator('[data-assunto]');assert.equal(await assuntos.count(),6);
 assert.equal(await page.locator('.assuntos__painel:visible').count(),1);
 assert.ok((await page.locator('.assuntos__painel').evaluateAll(ps=>ps.map(p=>p.querySelectorAll('li').length))).every(n=>n>0));
 const lado=await page.evaluate(()=>matchMedia('(min-width: 900px)').matches);
 const alturaAssuntos=()=>page.locator('.assuntos').evaluate(e=>e.offsetHeight);const altura0=await alturaAssuntos();
 await page.locator('#assunto-veiculos-botao').click();assert.equal(await page.locator('#assunto-veiculos-botao').getAttribute('aria-expanded'),'true');
 assert.equal(await page.locator('.assuntos__painel:visible').count(),1);
 if(lado)assert.equal(await alturaAssuntos(),altura0,'a seção não muda de altura ao trocar de assunto');
 else{await page.locator('#assunto-veiculos-botao').click();assert.equal(await page.locator('.assuntos__painel:visible').count(),0);}
 await page.locator('#assunto-pessoa-fisica-botao').click();
 const metrics=await page.evaluate(()=>Object.fromEntries(['.home-live','.od-demo','.od-tarefas','.sec--catalog','.sec--who','.sec--prices','.sec--faq','.od-fecho'].map(s=>[s,Math.round(document.querySelector(s).getBoundingClientRect().height)])));
 if([1440,390].includes(width))await page.screenshot({path:`${out}/${width}-${theme}-pagina.png`,fullPage:true});
 assert.equal(await page.locator('#demo-comprovante:visible').count(),1);
 assert.equal(await page.locator('#ferramentas li a:visible').count(),8);
 await page.locator('.od-tarefas').screenshot({path:`${out}/${width}-${theme}-tarefas.png`,style:'.lp-header { visibility: hidden !important; }'});
 await page.locator('.od-fecho').screenshot({path:`${out}/${width}-${theme}-fecho.png`});
 assert.equal(await page.locator('.od-fecho a').count(),1);
 await page.locator('.sec--catalog').screenshot({path:`${out}/${width}-${theme}-catalogo-categorias.png`,style:'.lp-header { visibility: hidden !important; }'});
 await page.locator('#cat2-busca').scrollIntoViewIfNeeded();await page.locator('[data-termo="TJSP"]').click();
 assert.ok(await page.locator('[data-cat2-res] .cat2__item').count()>0);await page.screenshot({path:`${out}/${width}-${theme}-catalogo.png`});
 await page.locator('.catalog-tools [data-abrir]').click();await page.locator('#modal-catalogo[open]').waitFor();
 const modalMetrics=await page.locator('#modal-catalogo').evaluate(dialog=>{
  const filters=dialog.querySelector('.od-cat-filtros'),card=dialog.querySelector('.od-cat-card'),heading=card.querySelector('h3');
  const rgb=color=>color.match(/[\d.]+/g).slice(0,3).map(Number).map(v=>{v/=255;return v<=.04045?v/12.92:((v+.055)/1.055)**2.4;});
  const luminance=color=>rgb(color).reduce((a,c,i)=>a+c*[.2126,.7152,.0722][i],0);
  const a=luminance(getComputedStyle(heading).color),b=luminance(getComputedStyle(card).backgroundColor);
  return {contrast:(Math.max(a,b)+.05)/(Math.min(a,b)+.05),overflow:filters.scrollWidth-filters.clientWidth};
 });assert.ok(modalMetrics.contrast>=4.5);assert.ok(modalMetrics.overflow<=1);

 await page.screenshot({path:`${out}/${width}-${theme}-modal.png`});await page.keyboard.press('Escape');
 await page.locator('#consultar').scrollIntoViewIfNeeded();await page.screenshot({path:`${out}/${width}-${theme}-consultar.png`});
 const input=page.locator('#busca-final'),button=page.locator('#demo-consultar form[data-busca] button');
 for(const [value,type,disabled] of [['11.222.333/0001-81','cnpj',false],['529.982.247-25','cpf',false],['1012345-98.2025.8.26.0100','processo',false],['SP 123456','oab',false],['Marina Lima','nome',false],['00000000E08G12','cnpj',false],['11.222.333/0001-82','cnpj',true],['529.982.247-26','cpf',true]]){
  await input.fill(value);assert.equal(await page.locator('#demo-consultar form[data-busca]').getAttribute('data-tipo'),type,`${width} ${value}`);assert.equal(await button.isDisabled(),disabled,`${width} ${value}`);
 }
 assert.deepEqual(errors,[]);assert.deepEqual(bad,[]);
 report.push({width,theme,status:response.status(),overflow,metrics,errors,bad});console.log('OK',width,theme);await context.close();
}
}finally{await browser.close();writeFileSync(out+'/report.json',JSON.stringify(report,null,2));}
