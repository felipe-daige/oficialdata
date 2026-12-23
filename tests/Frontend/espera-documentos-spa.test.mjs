import { evidencias, phpTeste, publico } from './support/caminhos.mjs';
import {chromium} from '../Browser/Admin/playwright.mjs';
import {readFileSync,writeFileSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import assert from 'node:assert/strict';

const fixture=JSON.parse(execFileSync('docker',['exec','-i','-e','APP_ENV=testing','-e','DB_DATABASE=oficialdata_test','-e','CACHE_STORE=array','-e','QUEUE_CONNECTION=sync','-e','SESSION_DRIVER=array',...phpTeste],{input:readFileSync(new URL('./fixtures/espera-documentos.php',import.meta.url)),maxBuffer:32*1024*1024}));
const out=evidencias('espera-documentos-dark-spa');
const browser=await chromium.launch({args:['--no-sandbox']});
const reports=[];
async function open(width,theme) {
 const page=await browser.newPage({viewport:{width,height:1000},reducedMotion:'reduce'});page.setDefaultTimeout(7000);
 const errors=[],calls=[],documents=[];let delivered=false,hold=null,leitura=0;
 page.on('pageerror',e=>errors.push(e.message));page.on('console',m=>{if(m.type()==='error'&&!m.text().includes('Failed to load resource'))errors.push(m.text());});page.on('request',r=>{if(r.resourceType()==='document')documents.push(r.url());});
 await page.addInitScript(theme=>localStorage.setItem('oficialdata-theme',theme),theme);
 await page.route('**/*',async route=>{
  const req=route.request(),url=new URL(req.url()),path=url.pathname;
  // Desliga só o coletor. Toda escrita iniciada pela tela continua sob verificação.
  if (req.method() === 'GET' && path === '/js/analista-eventos.js') return route.fulfill({ contentType: 'application/javascript', body: '' });
  calls.push({path,query:url.search,method:req.method()});
  const fulfill=o=>route.fulfill(o).catch(()=>{});
  if(path.endsWith('/status')&&url.searchParams.has('espera_documentos')){
   if(hold){const wait=hold;hold=null;await wait;}
   const dados=structuredClone(delivered?fixture.entregue:fixture.status);
   // Uma assinatura inédita permite esperar o consumo do JSON, inclusive ao voltar pelo histórico.
   if(!delivered)dados.espera_documentos.assinatura='leitura-'+(++leitura);
   return fulfill({json:dados});
  }
  if(path==='/api/csrf-token')return fulfill({body:'{"csrf_token":"test"}',contentType:'application/json'});
  if(/^\/(build|js|css|images|binary_files)\//.test(path)){
   try{return fulfill({body:publico(path),contentType:path.endsWith('.js')?'application/javascript':path.endsWith('.css')?'text/css':path.endsWith('.woff2')?'font/woff2':path.endsWith('.svg')?'image/svg+xml':path.endsWith('.png')?'image/png':'image/jpeg'});}catch{return fulfill({status:404,body:''});}
  }
  if(path==='/app/consultas')return fulfill({body:`<h1 data-consultas>Consultas</h1><a data-link href="${fixture.url}">Acompanhar pedido</a>`,contentType:'text/html'});
  if(path===new URL(fixture.url).pathname){
   if(req.resourceType()==='document')return fulfill({body:fixture.unico,contentType:'text/html'});
   return fulfill({body:delivered?'<h1 data-entregue>Documento entregue</h1><a data-link href="/app/consultas">Voltar às consultas</a>':await page.evaluate(html=>new DOMParser().parseFromString(html,'text/html').querySelector('#app').innerHTML,fixture.unico),contentType:'text/html'});
  }
  return fulfill({body:'{}',contentType:'application/json'});
 });
 async function entrar(abrir){
  const proxima=leitura+1;
  await abrir();
  await page.locator('.espera-foco').waitFor();
  await page.locator('#espera-documentos[data-assinatura="leitura-'+proxima+'"]').waitFor({state:'attached'});
 }
 await entrar(()=>page.goto(fixture.url));
 await page.waitForFunction(()=>typeof window.navigateTo==='function');
 return {page,errors,calls,documents,entrar,deliver:()=>{delivered=true;},hold:promise=>{hold=promise;},polls:()=>calls.filter(c=>c.query.includes('espera_documentos=1')).length};
}
async function refresh(page) {
 const response=page.waitForResponse(r=>r.url().includes('espera_documentos=1'),{timeout:3000});
 await page.evaluate(()=>document.dispatchEvent(new Event('visibilitychange')));
 const dados=await (await response).json();
 if(dados.espera_documentos?.assinatura?.startsWith('leitura-')){
  await page.waitForFunction(a=>document.getElementById('espera-documentos')?.dataset.assinatura===a,dados.espera_documentos.assinatura,{timeout:3000});
 }
}
try {
 for(const width of [1440,390])for(const theme of ['light','dark']){
  const {page,errors,documents,calls,polls,deliver,entrar}=await open(width,theme);
  // Um snapshot de conteúdo atualizado pode já ter removido scripts e guardar a marca de init.
  await page.evaluate(()=>{document.querySelectorAll('#app script').forEach(s=>s.remove());document.dispatchEvent(new CustomEvent('spa:conteudo-atualizado',{detail:{prefixo:'/app/consulta'}}));});
  await page.locator('.espera-foco__voltar').click();await page.locator('[data-consultas]').waitFor();
  await entrar(()=>page.goBack());
  await refresh(page); // Regressão: snapshot preserva data-initialized, mas perdeu o listener.
  const first=polls();await page.evaluate(()=>window.initEsperaDocumentos());await refresh(page);assert.equal(polls(),first+1,'um único polling por visita');
  await page.goForward();await page.locator('[data-consultas]').waitFor();
  const away=polls();await page.evaluate(()=>document.dispatchEvent(new Event('visibilitychange')));await page.waitForTimeout(80);assert.equal(polls(),away);
  await entrar(()=>page.getByText('Acompanhar pedido',{exact:true}).click());await refresh(page);
  // BFCache: pagehide encerra o recurso; pageshow deve religá-lo na mesma árvore.
  await entrar(()=>page.evaluate(()=>{window.dispatchEvent(new Event('pagehide'));const e=new Event('pageshow');Object.defineProperty(e,'persisted',{value:true});window.dispatchEvent(e);}));
  await refresh(page);
  // Prepara uma cópia antiga da mesma URL por hover: a entrega deve invalidar esse prefetch.
  const prefetched=page.waitForResponse(r=>r.request().headers()['x-spa-prefetch']&&new URL(r.url()).pathname===new URL(fixture.url).pathname);
  await page.evaluate(url=>{const a=document.createElement('a');a.href=url;a.dataset.link='';a.textContent='Abrir consulta';document.querySelector('#app').append(a);a.dispatchEvent(new MouseEvent('mouseover',{bubbles:true}));},fixture.url);
  await prefetched;
  // A página pronta deve substituir a entrada atual, sem repetir uma tela em cache.
  deliver();await refresh(page);await page.locator('[data-entregue]').waitFor();
  assert.equal(documents.length,1,'todas as transições permanecem no SPA');assert.deepEqual(errors,[]);assert.ok(calls.every(c=>c.method==='GET'));
  reports.push({width,theme,checks:'Back/Forward, cache, reentrada, init idempotente, cleanup, BFCache, entrega sem reload'});await page.close();
 }
 {
  const {page,errors,documents,deliver,hold}=await open(390,'dark');
  let release;hold(new Promise(resolve=>{release=resolve;}));
  const requested=page.waitForRequest(r=>r.url().includes('espera_documentos=1'));
  await page.evaluate(()=>document.dispatchEvent(new Event('visibilitychange')));await requested;
  await page.locator('.espera-foco__voltar').click();await page.locator('[data-consultas]').waitFor();deliver();release();await page.waitForTimeout(250);
  assert.equal(await page.locator('[data-entregue]').count(),0);assert.equal(await page.locator('[data-consultas]').count(),1);assert.equal(documents.length,1);assert.deepEqual(errors,[]);
  reports.push({width:390,theme:'dark',checks:'resposta atrasada após sair não toma a navegação'});await page.close();
 }
 writeFileSync(`${out}/spa.json`,JSON.stringify(reports,null,2));console.log(JSON.stringify({status:'ok',cenarios:reports.length,evidencias:out}));
} finally {await browser.close();}
