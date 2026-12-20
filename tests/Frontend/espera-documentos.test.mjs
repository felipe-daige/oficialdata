import {chromium} from '../../video/node_modules/playwright/index.mjs';
import {readFileSync,mkdirSync,writeFileSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import assert from 'node:assert/strict';

const fixture=JSON.parse(execFileSync('docker',['exec','-i','-e','APP_ENV=testing','-e','DB_DATABASE=oficialdata_test','-e','CACHE_STORE=array','-e','QUEUE_CONNECTION=sync','-e','SESSION_DRIVER=array','oficialdata-app-test-1','php'],{input:readFileSync(new URL('./fixtures/espera-documentos.php',import.meta.url)),maxBuffer:32*1024*1024}));
const out='/tmp/espera-documentos-evidencias';mkdirSync(out,{recursive:true});
const browser=await chromium.launch({args:['--no-sandbox']});
const reports=[];
function ratio(a,b) {
 const lum=s=>s.match(/[\d.]+/g).slice(0,3).map(Number).map(v=>{v/=255;return v<=.04045?v/12.92:((v+.055)/1.055)**2.4;}).reduce((s,v,i)=>s+v*[.2126,.7152,.0722][i],0);
 a=lum(a);b=lum(b);return (Math.max(a,b)+.05)/(Math.min(a,b)+.05);
}
async function useClock(page) {
 await page.clock.install();
 await page.evaluate(()=>{window._cleanupFunctions.esperaDocumentos();window.initEsperaDocumentos();});
}
async function nextPoll(page, milliseconds) {
 const response=page.waitForResponse(r=>r.url().includes('espera_documentos=1'));
 await page.clock.fastForward(milliseconds);await response;await page.waitForTimeout(150);
}
async function open(width,theme,key='unico',options={}) {
 const page=await browser.newPage({viewport:{width,height:1000},reducedMotion:'reduce'});const errors=[];const calls=[];let polls=0,delivered=false;
 page.on('pageerror',e=>errors.push(e.message));
 await page.addInitScript(theme=>localStorage.setItem('oficialdata-theme',theme),theme);
 await page.route('**/*',async route=>{
  const url=new URL(route.request().url()),path=url.pathname;calls.push([route.request().method(),path]);
  if(path.endsWith('/status')&&url.searchParams.has('espera_documentos')){
   polls++;
   if(options.failure&&polls===1)return route.fulfill({status:503,body:'{}',contentType:'application/json'});
   if(options.unauthorized)return route.fulfill({status:403,body:'{}',contentType:'application/json'});
   const data=delivered?fixture.entregue:(fixture[key+'Status']??fixture.status);
   return route.fulfill({body:JSON.stringify(data),contentType:'application/json'});
  }
  if(/^\/(build|js|css|images|binary_files)\//.test(path)){
   try{return route.fulfill({body:readFileSync('/var/www/html/oficialdata/public'+path),contentType:path.endsWith('.js')?'application/javascript':path.endsWith('.css')?'text/css':path.endsWith('.woff2')?'font/woff2':path.endsWith('.svg')?'image/svg+xml':path.endsWith('.png')?'image/png':'image/jpeg'});}catch{return route.fulfill({status:404,body:''});}
  }
  if(path===new URL(fixture.url).pathname)return route.fulfill({body:fixture[key],contentType:'text/html'});
  return route.fulfill({body:'{}',contentType:'application/json'});
 });
 await page.goto(fixture.url);await page.locator(key==='compacta'?'.espera-faixa':'.espera-foco').waitFor();await page.evaluate(()=>document.fonts.ready);
 await page.waitForTimeout(100);return {page,errors,calls,polls:()=>polls,deliver:()=>{delivered=true;}};
}
try {
 for(const width of [1440,390,320])for(const theme of ['light','dark']){
  const {page,errors,calls}=await open(width,theme);
  const wait=page.locator('.espera-foco');
  assert.equal(await wait.count(),1);assert.ok((await wait.innerText()).includes('4 horas úteis'));
  assert.ok((await wait.innerText()).includes('19/10/2026 às 13h00'));
  assert.equal(await wait.locator('[role=progressbar]').count(),0);
  assert.equal(await wait.locator('[aria-current=step]').innerText(),'Emissão pela origem');
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
  assert.ok(await page.evaluate(()=>scrollY<10),'abertura não pode saltar a espera');
  const c=await wait.locator('a').boundingBox();assert.ok(c.height>=48);
  const contrast=await wait.evaluate(root=>{
   const rgb=s=>s.match(/[\d.]+/g).slice(0,3).map(Number);
   const lum=c=>c.map(v=>{v/=255;return v<=.04045?v/12.92:((v+.055)/1.055)**2.4;}).reduce((s,v,i)=>s+v*[.2126,.7152,.0722][i],0);
   const ratio=(a,b)=>{a=lum(rgb(a));b=lum(rgb(b));return (Math.max(a,b)+.05)/(Math.min(a,b)+.05);};
   const result=[];
   for(const el of root.querySelectorAll('a,p,summary,li,.espera-foco__status')){
    if(!el.getClientRects().length)continue;
    const fg=getComputedStyle(el).color;let node=el,bg='';
    while(node){const color=getComputedStyle(node).backgroundColor;if(color!=='rgba(0, 0, 0, 0)'&&color!=='transparent'){bg=color;break;}node=node.parentElement;}
    if(bg)result.push({text:el.textContent.trim().slice(0,50),ratio:ratio(fg,bg)});
   }
   return result;
  });
  assert.ok(contrast.every(c=>c.ratio>=4.5),JSON.stringify(contrast.filter(c=>c.ratio<4.5)));
  await wait.locator('a').hover();await wait.locator('a').focus();assert.notEqual(await wait.locator('a').evaluate(e=>getComputedStyle(e).outlineStyle),'none');
  const hover=await wait.locator('a').evaluate(e=>({fg:getComputedStyle(e).color,bg:getComputedStyle(e).backgroundColor}));assert.ok(ratio(hover.fg,hover.bg)>=4.5);
  if(theme==='dark'){
   const marker=await wait.locator('ol li:last-child > span').evaluate(e=>({border:getComputedStyle(e).borderColor,bg:getComputedStyle(e).backgroundColor}));assert.ok(ratio(marker.border,marker.bg)>=3);
  }
  const summary=wait.locator('summary');await summary.focus();await page.keyboard.press('Enter');assert.equal(await wait.locator('details').getAttribute('open'),'');
  assert.ok((await wait.locator('dl').innerText()).includes('não é o prazo de entrega'));
  const sizes=await wait.locator('p,a,summary,dd,dt,li').evaluateAll(els=>els.filter(e=>e.getClientRects().length).map(e=>parseFloat(getComputedStyle(e).fontSize)));assert.ok(sizes.every(s=>s>=14));
  await wait.locator('summary').click();await page.evaluate(()=>scrollTo(0,0));
  await page.screenshot({path:`${out}/${width}-${theme}.png`,fullPage:true});
  const color=await wait.evaluate(e=>getComputedStyle(e).backgroundColor);await page.locator('[data-theme-toggle]:visible').first().click();await page.waitForFunction(old=>getComputedStyle(document.querySelector('.espera-foco')).backgroundColor!==old,color);
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);assert.deepEqual(errors,[]);assert.ok(calls.every(([method])=>method==='GET'));
  reports.push({width,theme,checks:'prazo útil, abertura correta, detalhes/teclado, foco/hover, alternância, 14px, sem overflow/erros/POST'});await page.close();
 }
 for(const width of [1440,390,320])for(const theme of ['light','dark']){
  const {page,errors,calls,polls}=await open(width,theme,'compacta');
  const faixa=page.locator('.espera-faixa');
  await page.waitForFunction(()=>getComputedStyle(document.querySelector('.espera-faixa')).borderLeftWidth==='3px');
  assert.equal(await page.locator('.espera-foco').count(),0);assert.equal(await page.locator('.espera-foco__resultados').count(),0);
  assert.ok((await faixa.innerText()).includes('1 documento em emissão'));assert.ok((await faixa.innerText()).includes('19/10/2026 às 13h00'));
  assert.ok(await page.locator('#consulta-lote-resultados').isVisible(),'mesa precisa nascer aberta');
  assert.ok((await page.locator('.consulta-mesa__index').innerText()).includes('CNDT'),'outras fontes visíveis na mesa');
  const altura=(await faixa.boundingBox()).height;assert.ok(altura<=(width>640?160:300),`faixa alta demais em ${width}px: ${altura}px`);
  const summary=faixa.locator('summary');assert.ok((await summary.boundingBox()).height>=44);
  await summary.focus();assert.notEqual(await summary.evaluate(e=>getComputedStyle(e).outlineStyle),'none');
  await page.keyboard.press('Enter');assert.equal(await faixa.locator('details').getAttribute('open'),'');
  assert.ok((await faixa.locator('dl').innerText()).includes('não é o prazo de entrega'));assert.ok((await faixa.locator('dl').innerText()).includes('P26100527194D'));
  const contrast=await faixa.evaluate(root=>{
   const rgb=s=>s.match(/[\d.]+/g).slice(0,3).map(Number);
   const lum=c=>c.map(v=>{v/=255;return v<=.04045?v/12.92:((v+.055)/1.055)**2.4;}).reduce((s,v,i)=>s+v*[.2126,.7152,.0722][i],0);
   const ratio=(a,b)=>{a=lum(rgb(a));b=lum(rgb(b));return (Math.max(a,b)+.05)/(Math.min(a,b)+.05);};
   const result=[];
   for(const el of root.querySelectorAll('h2,p,strong,span,dt,dd')){
    if(!el.getClientRects().length||!el.textContent.trim())continue;
    const fg=getComputedStyle(el).color;let node=el,bg='';
    while(node){const color=getComputedStyle(node).backgroundColor;if(color!=='rgba(0, 0, 0, 0)'&&color!=='transparent'){bg=color;break;}node=node.parentElement;}
    if(bg)result.push({text:el.textContent.trim().slice(0,50),ratio:ratio(fg,bg)});
   }
   return result;
  });
  assert.ok(contrast.every(c=>c.ratio>=4.5),JSON.stringify(contrast.filter(c=>c.ratio<4.5)));
  const sizes=await faixa.locator('h2,p,summary,dd,dt').evaluateAll(els=>els.filter(e=>e.getClientRects().length).map(e=>parseFloat(getComputedStyle(e).fontSize)));assert.ok(sizes.every(s=>s>=14));
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
  await page.mouse.move(width-2,990);await page.screenshot({path:`${out}/compacta-${width}-${theme}-aberta.png`,fullPage:true});
  await useClock(page);await nextPoll(page,31000);assert.ok(polls()>=1);
  assert.equal(await faixa.locator('details').getAttribute('open'),'','polling não pode fechar os detalhes');
  assert.equal(await page.evaluate(()=>window.__entregaNavegacao||0),0);
  await page.keyboard.press('Enter');await page.evaluate(()=>scrollTo(0,0));
  await page.mouse.move(width-2,990);await page.screenshot({path:`${out}/compacta-${width}-${theme}.png`,fullPage:true});
  assert.deepEqual(errors,[]);assert.ok(calls.every(([method])=>method==='GET'));
  reports.push({width,theme,checks:'faixa compacta, mesa aberta, altura, detalhes/teclado, foco, contraste, 14px, polling preserva aberto, sem overflow/erros/POST'});await page.close();
 }
 for(const key of ['tjms','email','atrasado','finalizando']){
  const {page,errors}=await open(390,'dark',key);const text=await page.locator('.espera-foco').innerText();
  if(['tjms','email'].includes(key)){assert.ok(text.includes('Prazo de emissão não informado'));assert.ok(!text.includes('4 horas'));}
  if(key==='atrasado')assert.ok(text.includes('Prazo da origem ultrapassado'));
  if(key==='finalizando')assert.ok(text.includes('Preparando entrega'));
  await page.screenshot({path:`${out}/${key}.png`,fullPage:true});assert.deepEqual(errors,[]);await page.close();
 }
 {
  const {page,errors,polls,deliver}=await open(1440,'light');
  await useClock(page);await page.locator('.espera-foco summary').click();
  await nextPoll(page,31000);assert.ok(polls()>=1);
  assert.equal(await page.locator('.espera-foco details').getAttribute('open'),'');
  await page.evaluate(()=>{window.navigateTo=(url)=>{window.__entregaNavegacao=(window.__entregaNavegacao||0)+1;window.__entregaUrl=url;};});
  deliver();
  await nextPoll(page,31000);assert.equal(await page.evaluate(()=>window.__entregaNavegacao),1);
  await page.clock.fastForward(180000);assert.equal(await page.evaluate(()=>window.__entregaNavegacao),1);assert.deepEqual(errors,[]);await page.close();
 }
 {
  const {page,polls}=await open(390,'dark','unico',{failure:true});
  assert.ok((await page.locator('[data-espera-conexao]').innerText()).includes('Não foi possível atualizar'));
  const retry=page.waitForResponse(r=>r.url().includes('espera_documentos=1'));
  await useClock(page);await retry;await page.waitForTimeout(150);assert.ok(polls()>=2);assert.equal(await page.locator('[data-espera-conexao]').innerText(),'');
  await page.evaluate(()=>window._cleanupFunctions.esperaDocumentos());const before=polls();await page.clock.fastForward(180000);assert.equal(polls(),before);await page.close();
 }
 {
  const {page,polls}=await open(390,'light','unico',{unauthorized:true});await page.clock.install();
  assert.ok((await page.locator('[data-espera-conexao]').innerText()).includes('sessão ou o acesso'));const before=polls();await page.clock.fastForward(180000);assert.equal(polls(),before);await page.close();
 }
 writeFileSync(`${out}/relatorio.json`,JSON.stringify(reports,null,2));console.log(JSON.stringify({cenarios:reports.length+7,evidencias:out,status:'ok'}));
} finally {await browser.close();}
