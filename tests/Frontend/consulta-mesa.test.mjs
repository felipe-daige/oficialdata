import { evidencias, phpTeste, publico } from './support/caminhos.mjs';
import {chromium} from '../Browser/Admin/playwright.mjs';
import {existsSync,readFileSync,writeFileSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import assert from 'node:assert/strict';
// Banco isolado e transação revertida; a fixture recusa execução em produção.
const fixture=JSON.parse(execFileSync('docker',['exec','-i','-e','APP_ENV=testing','-e','DB_DATABASE=oficialdata_test','-e','CACHE_STORE=array','-e','QUEUE_CONNECTION=sync','-e','SESSION_DRIVER=array',...phpTeste],{input:readFileSync(new URL('./fixtures/consulta-mesa.php',import.meta.url)),maxBuffer:16*1024*1024}));
const signalsOnly=process.env.MESA_SOMENTE_SINALIZACOES==='1';
const actionsOnly=process.env.MESA_SOMENTE_ACOES==='1';
const previewsOnly=process.env.MESA_SOMENTE_PREVIAS==='1';
const menusOnly=process.env.MESA_SOMENTE_MENUS==='1';
const out=evidencias(previewsOnly||menusOnly?'consulta-previas-relatorios-20261014':actionsOnly?'consulta-barra-agrupada-20261014':signalsOnly?'consulta-sinalizacoes-toggle-20261014':'consulta-status-revisao-20261014');
const browser=await chromium.launch({args:['--no-sandbox']});
const report=[];
const focused=process.env.MESA_FOCO_DESKTOP==='1';
const historyOnly=process.env.MESA_SOMENTE_HISTORICO==='1';
async function open(width,theme,key='editorial',query='') {
 const page=await browser.newPage({viewport:{width,height:1000},reducedMotion:'reduce'});const errors=[];const calls=[];page.on('pageerror',e=>errors.push(e.message));
 await page.addInitScript(theme=>localStorage.setItem('oficialdata-theme',theme),theme);
 await page.route('**/*',route=>{const url=new URL(route.request().url());const path=url.pathname;calls.push([route.request().method(),path,url.search]);
 if(url.searchParams.has('miniatura'))return route.fulfill(path.includes('/99003/')?{status:404,body:''}:{body:Buffer.from(fixture.miniatura,'base64'),contentType:'image/jpeg'});
 if(/^\/(build|js|css|images|binary_files)\//.test(path)){try {return route.fulfill({body:publico(path),contentType:path.endsWith('.js')?'application/javascript':path.endsWith('.css')?'text/css':path.endsWith('.woff2')?'font/woff2':path.endsWith('.png')?'image/png':path.endsWith('.webp')?'image/webp':path.endsWith('.jpg')?'image/jpeg':'image/svg+xml'});}catch{return route.fulfill({status:404,body:''});}}
 if(path==='/app/consulta/lote/1')return route.fulfill({body:fixture[key],contentType:'text/html'});
 return route.fulfill({body:'{}',contentType:'application/json'});
 });
 await page.goto('https://mesa.test/app/consulta/lote/1'+query);await page.locator(key.startsWith('relatorios_')?'[data-export-menu]':key==='historico_estados'?'.hc-resultado':'.consulta-mesa').first().waitFor({state:key.startsWith('relatorios_')?'attached':'visible'});await page.evaluate(()=>scrollTo(0,0));await page.evaluate(()=>document.fonts.ready);await page.mouse.move(width-50,150);await page.waitForTimeout(250);
 return {page,errors,calls};
}
try {
if(menusOnly){
 for(const key of ['relatorios_clientes','relatorios_cliente'])for(const width of [1440,390])for(const theme of ['light','dark']){
 const {page,errors}=await open(width,theme,key);const button=page.locator('[data-export-menu]');
 if(key==='relatorios_clientes')await page.locator('.cliente-checkbox:visible').first().check();await button.waitFor();
 assert.equal(await button.innerText(),'Gerar relatório');assert.equal(await page.getByRole('button',{name:'Exportar',exact:true}).count(),0);
 const box=await button.boundingBox();assert.ok(box.x>=0&&box.x+box.width<=width);await page.keyboard.press('Tab');await button.focus();assert.equal(await button.evaluate(e=>e.matches(':focus-visible')&&(getComputedStyle(e).outlineStyle!=='none'||getComputedStyle(e).boxShadow!=='none')),true);await button.hover();
 await page.evaluate(()=>scrollTo(0,0));await page.screenshot({path:`${out}/${key}-${width}-${theme}.png`,fullPage:true});await button.click();const id=await button.getAttribute('data-export-menu');const modal=page.locator('#'+id);assert.equal(await modal.isVisible(),true);assert.equal(await modal.locator('[data-export-option=pdf]').count(),1);
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);assert.deepEqual(errors,[]);await page.screenshot({path:`${out}/${key}-modal-${width}-${theme}.png`,fullPage:true});report.push({key,width,theme,checks:'botão compartilhado, modal PDF/planilhas, foco/hover, sem overflow'});await page.close();
 }
}
if(previewsOnly){
 for(const width of [1440,1024,390,320])for(const theme of ['light','dark']){
 const {page,errors,calls}=await open(width,theme,'previas','?fonte=cadastro');
 const mesa=page.locator('.consulta-mesa').first();
 const thumbnails=()=>calls.filter(([,path,query])=>path.includes('/comprovante/')&&query.includes('miniatura=1'));
 assert.equal(await mesa.getAttribute('data-selected'),'cadastro');assert.equal(thumbnails().length,0);
 await mesa.scrollIntoViewIfNeeded();await mesa.locator('[data-mode=panorama]').click();await page.waitForTimeout(150);assert.equal(thumbnails().length,0);
 await mesa.locator('[data-fonte-chave=cnd_estadual] > div > button').click();
 const cover=mesa.locator('[data-fonte-chave=cnd_estadual] .consulta-mesa__preview-open');await cover.scrollIntoViewIfNeeded();await cover.locator('img').waitFor();await cover.locator('img').evaluate(img=>img.decode());
 assert.equal(thumbnails().length,1);assert.equal(await cover.getAttribute('aria-busy'),null);
 const imageSize=await cover.locator('img').evaluate(e=>[e.naturalWidth,e.naturalHeight]);assert.ok(Math.max(...imageSize)<=640);
 assert.equal(calls.filter(([,path,query])=>path.includes('/comprovante/')&&!query.includes('miniatura=1')).length,0);
 if(width===1440){await cover.click();assert.equal(await page.locator('#preview-arquivo-modal').isVisible(),true);await page.locator('#preview-arquivo-modal button[aria-label="Fechar visualização"]').click();}
 await page.evaluate(()=>scrollTo(0,0));await page.screenshot({path:`${out}/previa-${width}-${theme}.png`,fullPage:true});
 await mesa.locator('[data-mode=panorama]').click();await mesa.locator('[data-fonte-chave=cnd_federal] > div > button').click();
 await mesa.locator('[data-fonte-chave=cnd_federal] .consulta-mesa__preview-open').scrollIntoViewIfNeeded();await mesa.locator('[data-fonte-chave=cnd_federal] .consulta-mesa__preview-open img').waitFor();assert.equal(thumbnails().length,2);
 await mesa.locator('[data-mode=panorama]').click();await mesa.locator('[data-fonte-chave=cnd_estadual] > div > button').click();await cover.scrollIntoViewIfNeeded();assert.equal(thumbnails().length,2);
 await mesa.evaluate(e=>e.closest('.consulta-ficha').replaceWith(e.closest('.consulta-ficha').cloneNode(true)));await page.waitForTimeout(100);
 assert.equal(await page.locator('.consulta-mesa__preview-open:visible img').count(),1);assert.equal(thumbnails().length,2);
 await page.locator('.consulta-mesa [data-mode=panorama]').click();await page.locator('[data-fonte-chave=cndt] > div > button').click();
 const fallback=page.locator('[data-fonte-chave=cndt] .consulta-mesa__preview-open');await fallback.scrollIntoViewIfNeeded();await fallback.getByText('Prévia indisponível. Abra o documento.').waitFor();assert.equal(thumbnails().length,3);assert.equal(await page.locator('[data-fonte-chave=cndt] .consulta-mesa__evidence [data-preview-url]').count(),1);
 const generate=page.getByRole('button',{name:'Gerar relatório',exact:true});await generate.click();const modal=page.locator('#modal-export-lote');assert.equal(await modal.isVisible(),true);assert.equal(await modal.locator('select').count(),0);await page.screenshot({path:`${out}/relatorio-${width}-${theme}.png`,fullPage:true});
 await page.evaluate(()=>{window.Downloads.download=url=>{window.__download=url;return true;};});await modal.locator('[data-xm-principal]').click();assert.ok(!(await page.evaluate(()=>window.__download)).includes('preset='));
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);const color=await mesa.evaluate(e=>getComputedStyle(e).color);await page.locator('[data-theme-toggle]:visible').first().click();await page.waitForFunction(old=>getComputedStyle(document.querySelector('.consulta-mesa')).color!==old,color);assert.notEqual(await mesa.evaluate(e=>getComputedStyle(e).color),color);
 assert.deepEqual(errors,[]);assert.equal(calls.filter(([method])=>method!=='GET').length,0);report.push({width,theme,checks:'prévia real 1ª página, carga sob seleção/visibilidade, cache, SPA, falha com abertura preservada, relatório automático, temas, sem overflow/POST'});await page.close();
 }
}
if(actionsOnly){
 for(const key of ['editorial','acoes_processos','acoes_sem_equipe','acoes_legado'])for(const width of (key==='editorial'?[1440,1024,390,320]:[1440,390]))for(const theme of ['light','dark']){
 const {page,errors,calls}=await open(width,theme,key);
 const toolbar=page.locator('[data-consulta-acoes]');const generate=page.getByRole('button',{name:'Gerar relatório',exact:true});
 assert.equal(await generate.isVisible(),true);assert.equal(await generate.locator('svg').count(),1);
 assert.equal(await toolbar.isVisible(),true);assert.equal(await toolbar.locator('.consulta-resultado__reconsultar').innerText(),'Consultar novamente');
 for(const control of [generate,toolbar.locator('.consulta-resultado__reconsultar')]){
 const box=await control.boundingBox();assert.ok(box.height>=43.9,JSON.stringify({key,width,theme,label:await control.innerText(),box,style:await control.evaluate(e=>({height:getComputedStyle(e).height,minHeight:getComputedStyle(e).minHeight,display:getComputedStyle(e).display}))}));await control.hover();await control.focus();
 assert.notEqual(await control.evaluate(e=>getComputedStyle(e).outlineStyle),'none');
 }
 const reconsult=toolbar.locator('.consulta-resultado__reconsultar');
 if(key==='acoes_legado'){
 assert.equal(await reconsult.evaluate(e=>e.tagName),'BUTTON');await reconsult.click();assert.equal(await page.locator('div[id^=modal-reconsulta-][role=dialog]').isVisible(),true);await page.locator('div[id^=modal-reconsulta-][role=dialog] [aria-label=Fechar]').click();
 }else{
 assert.equal(await reconsult.getAttribute('data-link'),'');assert.ok((await reconsult.getAttribute('href')).includes('reconsulta='));
 assert.ok((await toolbar.locator('.consulta-resultado__monitorar').getAttribute('href')).startsWith('/app/monitoramento/contratar?'));
 }
 assert.equal(await toolbar.locator('.consulta-resultado__processos').count(),key==='acoes_processos'?1:0);
 const organize=toolbar.locator('.consulta-resultado__organizar');
 if(key==='acoes_sem_equipe')assert.equal(await organize.count(),0);
 else{
 await organize.locator('summary').click();assert.equal(await organize.getAttribute('open'),'');assert.equal(await organize.getByText('Criar tarefa',{exact:true}).isVisible(),true);
 if(key!=='acoes_legado'){
 const teamBox=await organize.locator('summary').boundingBox(),monitorBox=await toolbar.locator('.consulta-resultado__monitorar').boundingBox();
 assert.ok(teamBox.x+teamBox.width<=monitorBox.x+1,`ações sobrepostas: ${key} ${width} ${theme}`);
 }
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 await page.evaluate(()=>scrollTo(0,0));await page.screenshot({path:`${out}/equipe-${key}-${width}-${theme}.png`,fullPage:true});
 await organize.locator('summary').click();assert.equal(await organize.getAttribute('open'),null);
 }
 await generate.click();const modal=page.locator('#modal-export-lote');assert.equal(await modal.isVisible(),true);assert.equal(await modal.getByText('Resultado da consulta',{exact:true}).isVisible(),true);
 assert.equal(await modal.locator('select').count(),0);
 const checkbox=modal.locator('[role=switch]');if(await checkbox.count())await checkbox.click();
 await page.screenshot({path:`${out}/relatorio-${key}-${width}-${theme}.png`,fullPage:true});
 await page.evaluate(()=>{window.Downloads.download=(url,o)=>{window.__download=url;o?.onDone?.();return true;};});await modal.locator('[data-xm-principal]').click();
 const url=await page.evaluate(()=>window.__download);assert.ok(url.includes('/baixar?'));assert.ok(url.includes('formato=pdf'));assert.ok(!url.includes('preset='));if(await checkbox.count())assert.ok(url.includes('senha=1'));await modal.waitFor({state:'hidden'});assert.equal(await modal.isVisible(),false);
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 await page.evaluate(()=>scrollTo(0,0));await page.mouse.move(width-50,150);await page.waitForTimeout(250);await page.screenshot({path:`${out}/${key}-${width}-${theme}.png`,fullPage:true});
 const old=await toolbar.evaluate(e=>getComputedStyle(e).backgroundColor);await page.locator('[data-theme-toggle]:visible').first().click();await page.waitForFunction(old=>getComputedStyle(document.querySelector('[data-consulta-acoes]')).backgroundColor!==old,old);assert.notEqual(await toolbar.evaluate(e=>getComputedStyle(e).backgroundColor),old);
 assert.deepEqual(errors,[]);assert.equal(calls.filter(([method])=>method!=='GET').length,0);
 report.push({key,width,theme,checks:'barra, equipe, reconsulta, monitoramento, relatório automático/senha, foco/hover, tema, nenhum POST, sem overflow'});await page.close();
 }
}
for(const width of (historyOnly || signalsOnly || actionsOnly || previewsOnly || menusOnly ? [] : focused ? [1440,390] : [1440,1200,390,320]))for(const theme of ['light','dark']) {
 const {page,errors,calls}=await open(width,theme);const mesa=page.locator('.consulta-mesa').first();
 assert.equal(await mesa.getAttribute('data-mode'),'analise');assert.equal(await mesa.getAttribute('data-selected'),'cnd_estadual');
 assert.equal(await mesa.locator('[data-fonte-chave]:visible').count(),1);assert.equal(await mesa.locator('.consulta-mesa__evidence').filter({visible:true}).count(),1);
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,`overflow ${width} ${theme}`);
 await page.screenshot({path:`${out}/${width}-${theme}-mesa.png`,fullPage:true});
 if(width===1440){await mesa.locator('[data-fonte-chave=cnd_estadual] [data-preview-url]').click();assert.equal(await page.locator('#preview-arquivo-modal').isVisible(),true);assert.equal(await page.locator('#preview-arquivo-abrir').getAttribute('href'),'/app/consulta/resultado/99001/comprovante/cnd_estadual?preview=1');await page.locator('#preview-arquivo-modal button[aria-label="Fechar visualização"]').click();}
 await mesa.locator('.consulta-mesa__parametros:visible summary').click();assert.equal(await mesa.locator('.consulta-mesa__parametros:visible').getAttribute('open'),'');
 await mesa.locator('.consulta-mesa__parametros:visible summary').click();
 await mesa.locator('[data-mode=panorama]').click();assert.equal(await mesa.locator('[data-fonte-chave]:visible').count(),6);
 assert.equal(await mesa.locator('.consulta-mesa__panorama-result:visible').count(),6);assert.equal(await mesa.locator('.consulta-mesa__evidence:visible').count(),0);
 await page.evaluate(()=>scrollTo(0,0));await page.mouse.move(width-50,150);await page.waitForTimeout(250);await page.screenshot({path:`${out}/${width}-${theme}-panorama.png`,fullPage:true});
 await mesa.locator('[data-fonte-chave=cnd_federal] > div > button').click();assert.equal(await mesa.getAttribute('data-selected'),'cnd_federal');
 await mesa.locator('[data-mode=panorama]').click();await mesa.locator('[data-mode=analise]').click();assert.equal(await mesa.getAttribute('data-selected'),'cnd_federal');
 const busca = mesa.getByRole('searchbox', {name:/Buscar fonte/});
 await busca.fill('nada123');assert.equal(await mesa.locator('[role=status]').isVisible(),true);await busca.fill('');
 if(width>767){await mesa.locator('nav button').first().focus();await page.keyboard.press('ArrowDown');assert.equal(await mesa.locator('nav button').nth(1).getAttribute('aria-current'),'true');}
 else {await mesa.locator('select').selectOption('5');assert.equal(await mesa.getAttribute('data-selected'),'cnd_municipal');}
 // O cabeçalho da fonte não recolhe a resposta dentro da mesa.
 await mesa.locator('[data-fonte-chave]:visible > div > button').click();assert.equal(await mesa.locator('[data-fonte-chave]:visible .consulta-mesa__reading').isVisible(),true);
 const oldColor=await mesa.evaluate(e=>getComputedStyle(e).color);await page.locator('[data-theme-toggle]:visible').first().click();await page.waitForTimeout(300);assert.notEqual(await mesa.evaluate(e=>getComputedStyle(e).color),oldColor);
 // Restauração de snapshot SPA: sem mesas ou documentos duplicados e seleção preservada.
 const selected=await mesa.getAttribute('data-selected');await mesa.evaluate(e=>{const ficha=e.closest('.consulta-ficha');ficha.replaceWith(ficha.cloneNode(true));});await page.waitForTimeout(50);
 const restored=page.locator('.consulta-mesa').first();assert.equal(await restored.getAttribute('data-selected'),selected);assert.equal(await restored.locator('.consulta-mesa').count(),0);
 await restored.locator('[data-mode=panorama]').click();await restored.locator('[data-fonte-chave=cnd_estadual] > div > button').click();assert.equal(await restored.locator('[data-preview-url]').count(),1);
 assert.deepEqual(errors,[]);assert.equal(calls.filter(([m])=>m!=='GET').length,0);
 report.push({width,theme,checks:'mesa, panorama, parâmetros, busca, teclado, seleção, tema, SPA, nenhum POST, sem overflow'});await page.close();
}
for(const key of (historyOnly || actionsOnly || previewsOnly || menusOnly ? [] : signalsOnly ? ['sinalizacoes'] : focused ? ['estados','mobile_realista','sinalizacoes'] : ['mobile_realista','processos','cadastro','multiplos','comprovante_pendente','comprovante_excluido','comprovante_indisponivel','sinalizacoes']))for(const width of [1440,390])for(const theme of ['light','dark']) {
 const {page,errors}=await open(width,theme,key);assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,`overflow ${key} ${width} ${theme}`);
 if(key==='estados'){
 const mesa=page.locator('.consulta-mesa').first();
 for(const [source,state] of [['cnd_federal','atencao'],['cndt','irregular'],['cnd_estadual','regular'],['sintegra','nao_encontrado'],['cnd_municipal','atencao'],['certidao_tcu','regular'],['certidao_tst','atencao']]){
 await mesa.locator('[data-mode=panorama]').click();await mesa.locator('[data-fonte-chave='+source+'] > div > button').click();
 assert.equal(await mesa.locator('[data-fonte-chave='+source+']').getAttribute('data-estado-visual'),state);
 const status=mesa.locator('[data-fonte-chave='+source+'] '+(width===390?'.consulta-mesa__mobile-status':'.consulta-fonte-leitura__resultado'));
 assert.equal(await status.isVisible(),true);if(state!=='regular')assert.equal(await status.evaluate(e=>getComputedStyle(e,'::before').content),state==='nao_encontrado'?'"−"':'"!"');
 const color=await status.evaluate(e=>getComputedStyle(e).color);
 const indexLabel=mesa.locator('nav button[data-estado-visual='+state+'] .consulta-mesa__index-status').filter({hasText:await status.innerText()}).first();
 assert.equal(await indexLabel.evaluate(e=>getComputedStyle(e).color),color);
 if(source==='certidao_tst')assert.equal(await status.innerText(),'Consulta não concluída');
 if(source==='certidao_tcu')assert.equal(await status.innerText(),'Positiva com efeitos de negativa');
 await page.screenshot({path:`${out}/estado-${source}-${width}-${theme}.png`,fullPage:true});
 await mesa.locator('[data-mode=panorama]').click();
 assert.equal(await mesa.locator('[data-fonte-chave='+source+'] .consulta-mesa__panorama-result').evaluate(e=>getComputedStyle(e).color),color);
 }
 await page.evaluate(()=>scrollTo(0,0));await page.screenshot({path:`${out}/estados-panorama-${width}-${theme}.png`,fullPage:true});
 await mesa.locator('[data-fonte-chave=cnd_federal] > div > button').click();
 if(width>767){await mesa.locator('nav button[aria-current=true]').hover();await mesa.locator('nav button[aria-current=true]').focus();assert.equal(await page.evaluate(()=>document.activeElement.matches('nav button[aria-current=true]')),true);}
 }
 if(key==='mobile_realista'){
 const message=page.locator('.consulta-ficha__mensagem');assert.equal(await message.isVisible(),false);
 await page.locator('.consulta-ficha__ver-sinalizacoes').click();assert.equal(await message.isVisible(),true);
 await page.locator('.consulta-ficha__sinalizacoes summary').click();
 assert.equal(await page.locator('[data-ressalvas]:visible').count(),1);
 if(width===1440){
 const seal=page.locator('.consulta-mesa__document-result:visible');assert.equal(await seal.innerText(),'Regular');
 assert.equal(await seal.evaluate(e=>getComputedStyle(e,'::before').content),'"✓"');
 }
 if(width===390){
 const evidence=await page.locator('.consulta-mesa__evidence:visible').boundingBox();const reading=await page.locator('.consulta-mesa__reading:visible').boundingBox();assert.ok(evidence.y<reading.y);
 assert.equal(await page.locator('.mobile-auth-topbar').evaluate(e=>getComputedStyle(e).position),'relative');
 await page.locator('.consulta-mesa').getByRole('searchbox', {name:/Buscar fonte/}).fill('CND Federal');assert.equal(await page.locator('.consulta-mesa__index button:visible').count(),1);
 await page.locator('.consulta-mesa__index button:visible').click();assert.equal(await page.locator('.consulta-mesa').getAttribute('data-selected'),'cnd_federal');
 await page.locator('.consulta-mesa select').selectOption('4');
 }
 }
 if(key==='sinalizacoes'){
 const button=page.locator('.consulta-ficha__ver-sinalizacoes').first();
 const details=page.locator('.consulta-ficha__sinalizacoes').first();
 const message=page.getByText('Revise a certidão federal antes de concluir a análise.');
 await button.click();assert.equal(await button.getAttribute('aria-expanded'),'true');assert.equal(await details.getAttribute('open'),'');assert.equal(await message.isVisible(),true);
 await page.screenshot({path:`${out}/sinalizacoes-abertas-${width}-${theme}.png`,fullPage:true});
 await button.click();assert.equal(await button.getAttribute('aria-expanded'),'false');assert.equal(await details.getAttribute('open'),null);assert.equal(await message.isVisible(),false);
 await button.focus();await page.keyboard.press('Space');assert.equal(await button.getAttribute('aria-expanded'),'true');assert.equal(await message.isVisible(),true);
 await details.locator('summary').click();await page.waitForFunction(()=>document.querySelector('.consulta-ficha__ver-sinalizacoes').getAttribute('aria-expanded')==='false');assert.equal(await button.getAttribute('aria-expanded'),'false');
 await page.locator('[data-theme-toggle]:visible').first().click();await button.click();assert.equal(await message.isVisible(),true);await button.click();assert.equal(await message.isVisible(),false);
 await page.locator('[data-theme-toggle]:visible').first().click();
 }
 if(key==='multiplos'){
 const second=page.locator('.consulta-mesa').nth(1);const first=page.locator('.consulta-mesa').first();const state=await first.getAttribute('data-selected');
 const ids=await page.locator('[data-lista-alvo]').evaluateAll(buttons=>buttons.map(button=>button.dataset.listaAlvo));assert.equal(new Set(ids).size,ids.length);
 await second.locator('[data-lista-alvo]').click();assert.equal(await second.locator('#'+ids[1]).isVisible(),true);assert.equal(await first.locator('#'+ids[0]).isVisible(),false);
 await second.locator('[data-mode=panorama]').click();assert.equal(await first.getAttribute('data-selected'),state);
}
 if(key.startsWith('comprovante_'))assert.equal(await page.locator('.consulta-mesa__evidence:visible [data-preview-url]').count(),0);
 if(key==='cadastro')assert.equal(await page.locator('.consulta-mesa__evidence:visible').count(),0);
 if(key==='processos'){await page.locator('[data-lista-alvo]').first().click();assert.equal(await page.locator('.consulta-mesa__reading').getByText('1000001-00.2026.8.26.0001', {exact:false}).count(),1);}
 await page.evaluate(()=>scrollTo(0,0));await page.mouse.move(width-50,150);await page.waitForTimeout(250);await page.screenshot({path:`${out}/${key}-${width}-${theme}.png`,fullPage:true});assert.deepEqual(errors,[]);report.push({key,width,theme,checks:'conteúdo, estado e sem overflow'});await page.close();
}
for(const width of (signalsOnly || actionsOnly || previewsOnly || menusOnly?[]:[1440,390]))for(const theme of ['light','dark']){
 const {page,errors}=await open(width,theme,'historico_estados');
 const result=page.locator('.hc-resultado').first();await result.getByText('6 fontes analisadas').waitFor();
 for(const label of ['3 regulares','1 irregular','1 indeterminada','1 não encontrado'])assert.equal(await result.getByText(label,{exact:true}).isVisible(),true);
 assert.equal(await result.getByText('6 disponíveis',{exact:true}).count(),0);
 for(const label of ['3 regulares','1 irregular','1 indeterminada','1 não encontrado']){
 const contrast=await result.getByText(label,{exact:true}).evaluate(e=>{
 const rgb=s=>s.match(/[\d.]+/g).slice(0,3).map(Number);
 const luminance=s=>rgb(s).map(v=>{v/=255;return v<=.04045?v/12.92:((v+.055)/1.055)**2.4;}).reduce((n,v,i)=>n+v*[.2126,.7152,.0722][i],0);
 let parent=e;while(parent&&getComputedStyle(parent).backgroundColor==='rgba(0, 0, 0, 0)')parent=parent.parentElement;
 const fg=luminance(getComputedStyle(e).color),bg=luminance(getComputedStyle(parent||document.body).backgroundColor);
 return (Math.max(fg,bg)+.05)/(Math.min(fg,bg)+.05);
 });assert.ok(contrast>=4.5,`contraste ${label}: ${contrast} ${width} ${theme}`);
 }
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);assert.deepEqual(errors,[]);
 await page.screenshot({path:`${out}/historico-${width}-${theme}.png`,fullPage:true});await page.close();report.push({key:'historico',width,theme});
}
if(!signalsOnly && !actionsOnly && !previewsOnly && !menusOnly){
const {page}=await open(1440,'light','editorial','?fonte=cnd_municipal');assert.equal(await page.locator('.consulta-mesa').first().getAttribute('data-selected'),'cnd_municipal');await page.close();
const comparison = await browser.newPage({viewport:{width:2100,height:1100}});
// A referência externa é opcional. Sem ela, compare os dois temas da mesma rodada.
const referencia = process.env.MESA_REFERENCIA || new URL('./fixtures/01-mesa-editorial.png', import.meta.url);
const usarReferencia = Boolean(process.env.MESA_REFERENCIA) || existsSync(referencia);
const esquerda = usarReferencia ? referencia : out+'/1440-dark-mesa.png';
await comparison.setContent(`<html><head><style>body{margin:0;padding:24px;background:#eef2f7;font-family:Arial,sans-serif;color:#0f172a}main{display:grid;grid-template-columns:1fr 1fr;gap:24px}h2{font-size:24px;margin:0 0 18px}img{display:block;width:100%;height:auto;border:1px solid #cbd5e1}</style></head><body><main><section><h2>${usarReferencia ? 'Referência aprovada · Mesa Editorial' : 'Implementação · tema escuro'}</h2><img src="data:image/png;base64,${readFileSync(esquerda).toString('base64')}"></section><section><h2>Implementação · tema claro</h2><img src="data:image/png;base64,${readFileSync(out+'/1440-light-mesa.png').toString('base64')}"></section></main></body></html>`);
await comparison.screenshot({path:out+'/comparacao-desktop.png',fullPage:true});await comparison.close();
}
writeFileSync(out+(historyOnly?'/validacao-historico.json':menusOnly?'/validacao-menus.json':'/validacao.json'),JSON.stringify(report,null,2));
console.log(JSON.stringify(report,null,2));
}finally{await browser.close();}

