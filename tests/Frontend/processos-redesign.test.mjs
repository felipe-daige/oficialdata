import { evidencias, phpTeste, publico } from './support/caminhos.mjs';
import { conferirFontes } from './support/fontes-processos.mjs';
import {chromium} from '../Browser/Admin/playwright.mjs';
import {readFileSync,writeFileSync} from 'node:fs';
import { test } from 'node:test';
import {execFileSync} from 'node:child_process';
import assert from 'node:assert/strict';
const fixture=JSON.parse(process.env.PROCESSOS_FIXTURE?readFileSync(process.env.PROCESSOS_FIXTURE):execFileSync('docker',['exec','-i','-e','APP_ENV=testing','-e','DB_DATABASE=oficialdata_test','-e','CACHE_STORE=array','-e','QUEUE_CONNECTION=sync','-e','SESSION_DRIVER=array',...phpTeste],{input:readFileSync(new URL('./fixtures/processos-redesign.php',import.meta.url)),maxBuffer:12*1024*1024}));
const out=evidencias('processos-redesign-20261015/refinamento', process.env.PROCESSOS_EVIDENCIAS);
const browser=await chromium.launch({args:['--no-sandbox']});const report=[];
const mime=p=>p.endsWith('.js')?'application/javascript':p.endsWith('.css')?'text/css':p.endsWith('.woff2')?'font/woff2':p.endsWith('.png')?'image/png':'image/svg+xml';
async function open(width,theme,key='home'){
 const page=await browser.newPage({viewport:{width,height:width<640?844:980},reducedMotion:'reduce'});const errors=[],calls=[];let status=structuredClone(fixture.status),version=1;
 await page.addInitScript(theme=>localStorage.setItem('oficialdata-theme',theme),theme);page.on('pageerror',e=>errors.push(e.message));page.on('console',m=>{if(m.type()==='error'&&m.text().includes('reinicializar'))errors.push(m.text());});
 await page.route('**/*',async route=>{const u=new URL(route.request().url()),p=u.pathname;calls.push([route.request().method(),p,u.search,route.request().postData()]);
 if(/^\/(build|js|css|images|binary_files)\//.test(p)){try{return route.fulfill({body:publico(p),contentType:mime(p)});}catch{return route.fulfill({status:404,body:''});}}
 if(p.endsWith('/verificar-cobertura'))return route.fulfill({json:{coberto:true,numero_formatado:'1000744-04.2026.8.26.0022'}});
 if(p.endsWith('/alvo/resolver'))return route.fulfill({json:{success:true,status:'existente',nome:'Aurora Comércio e Participações Ltda.',tipo:'cliente',id:fixture.cliente}});
 if(p.endsWith('/fontes/calcular-custo'))return route.fulfill({json:{success:true,custo_total_reais:0,franquia_celulas_cobertas:3,preco_estimado:false}});
 if(p.endsWith('/nova/clientes')||p.endsWith('/nova/participantes'))return route.fulfill({json:{data:[],clientes:[],participantes:[]}});
 if(p.endsWith('/status')&&p.includes('/busca/'))return route.fulfill({json:status});
 if(p==='/app/processos/status')return route.fulfill({json:{etapas:['Preparando consulta','Consultando o tribunal','Registrando movimentações'],processos:[{id:1,coletado:false,progresso:{etapa:2,pct:45,estado:'andamento',concluido:false,idade_segundos:8}}]}});
 if(u.searchParams.get('fragmento')==='processos')return route.fulfill({json:fixture.fragmento});
 if(p==='/app/processos')return route.fulfill({body:route.request().headers()['x-requested-with']?fixture.home_fragment:fixture.home,contentType:'text/html'});
 if(p==='/app/processos/busca/'+fixture.id||key==='cnj'&&/^\/app\/processos\/\d+$/.test(p))return route.fulfill({body:route.request().headers()['x-requested-with']&&key==='busca'?fixture.busca_fragment:fixture[key],contentType:'text/html'});
 return route.fulfill({json:{}});
 });
 await page.goto('https://processos.test'+(key==='home'?'/app/processos':key==='cnj'?'/app/processos/1':'/app/processos/busca/'+fixture.id));
 await page.locator('#processos-page').waitFor();await page.evaluate(()=>document.fonts.ready);await page.mouse.move(width-20,100);await page.waitForTimeout(150);
 return {page,errors,calls,setStatus:s=>{status={...status,...s,versao_resultados:'visual-'+(++version)};}};
}
const larguras=process.env.PROCESSOS_LARGURAS?.split(',').map(Number)||[1440,1024,390,320];
try{
if(!process.env.PROCESSOS_SOMENTE_TELAS)
for(const width of larguras)for(const theme of ['light','dark']){
 await test(`Sessão expirada visível após 401 · ${width}px ${theme}`,async t=>{
  const {page,errors}=await open(width,theme,'busca');
  t.after(()=>page.close());
  await page.route('**/busca/*/status*',r=>r.fulfill({status:401,json:{message:'Unauthenticated'}}));
  const andamento=page.locator('[data-processos-timeline]');
  const aviso=andamento.locator('[data-acomp-detalhe]').filter({hasText:'sessão expirou'});
  await aviso.waitFor({state:'attached'});
  assert.equal(await aviso.innerText(),'Sua sessão expirou. Entre novamente para retomar esta busca.');
  assert.equal(await andamento.getAttribute('data-acomp-atencao'),'true');
  assert.equal(await andamento.getAttribute('data-acomp-final'),'true');
  assert.equal(await aviso.isVisible(),true,'a orientação para entrar de novo deve ficar visível');
  assert.ok(await aviso.evaluate(el=>el.scrollWidth<=el.clientWidth && el.scrollHeight<=el.clientHeight &&
   el.getBoundingClientRect().left>=0 && el.getBoundingClientRect().right<=innerWidth),'o texto inteiro deve caber no aviso');
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'sem rolagem horizontal');
  assert.deepEqual(errors,[]);
  await page.evaluate(()=>scrollTo(0,0));
  await page.screenshot({path:`${out}/sessao-expirada-${width}-${theme}.png`,fullPage:true});
  report.push({width,theme,scene:'sessão expirada',checks:'401 com orientação completa e sem rolagem horizontal'});
 });
}
if(!process.env.PROCESSOS_SOMENTE_CICLO)
for(const width of larguras)for(const theme of ['light','dark']){
 const {page,errors,calls}=await open(width,theme);
 assert.equal(await page.locator('#input-buscar-processos').count(),1);assert.equal(await page.locator('#modal-buscar-processos').count(),0);
 assert.equal(await page.evaluate(()=>document.activeElement.id),'');
 assert.equal(await page.locator('.painel-numero').count(),3);
 assert.ok(await page.locator('#processos-monitoramentos').evaluate(e=>!!(e.compareDocumentPosition(document.getElementById('processos-recentes'))&Node.DOCUMENT_POSITION_FOLLOWING)));
 const mask=page.locator('#input-buscar-processos');await mask.pressSequentially('10007440420268260022');assert.equal(await mask.inputValue(),'1000744-04.2026.8.26.0022');await mask.fill('12abc34501de35');assert.equal(await mask.inputValue(),'12.ABC.345/01DE-35');await mask.fill('OAB/SP 0017177');assert.equal(await mask.inputValue(),'SP 0017177');await mask.fill('');
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 await page.evaluate(()=>scrollTo(0,0));await page.screenshot({path:`${out}/inicio-${width}-${theme}.png`,fullPage:true});
 const coverage=page.locator('#modal-cobertura-busca-processos'),trigger=page.locator('.processos-caixa__cobertura');
 await trigger.click();await coverage.waitFor({state:'visible'});
 const cobranca=await coverage.locator('.cobertura-cobranca').innerText();
 assert.match(cobranca,/10 de 10 consultas disponíveis hoje\./);
 assert.match(cobranca,/1 consulta a cada 5 tribunais por documento\./);
 assert.equal(await coverage.locator('.cobertura-preco').filter({hasText:'R$'}).count(),0);
 assert.equal(await coverage.locator('input[type=search]').evaluate(e=>e===document.activeElement),true);
 await coverage.getByRole('button',{name:'Fechar cobertura',exact:true}).focus();await page.keyboard.press('Shift+Tab');assert.equal(await coverage.getByRole('button',{name:'Entendi',exact:true}).evaluate(e=>e===document.activeElement),true);
 await coverage.locator('input[type=search]').fill('São Paulo');assert.equal(await coverage.locator('[data-tribunal]:visible').count()>0,true);
 await coverage.locator('input[type=search]').fill('sem coincidencia');assert.equal(await coverage.locator('[data-cobertura-resultados]').innerText(),'0 tribunais');
 await coverage.locator('input[type=search]').fill('');await page.screenshot({path:`${out}/cobertura-busca-${width}-${theme}.png`});
 await coverage.getByRole('button',{name:'Ver cobertura e valores do monitoramento'}).click();const monitor=page.locator('#modal-cobertura-processos');await monitor.waitFor({state:'visible'});assert.ok((await monitor.innerText()).includes('acompanhamento por processo'));await page.screenshot({path:`${out}/cobertura-monitoramento-${width}-${theme}.png`});
 await page.keyboard.press('Escape');await trigger.click();await page.keyboard.press('Escape');assert.equal(await trigger.evaluate(e=>e===document.activeElement),true);
 const field=page.locator('#input-buscar-processos'),go=page.locator('#btn-continuar-buscar-processos');await field.fill('00000000000191');await go.click();
 const drawer=page.locator('#modal-busca-documento');await drawer.waitFor({state:'visible'});await page.waitForTimeout(500);
 assert.equal(await page.locator('#custo-busca').innerText(),'R$ 0,00');assert.ok((await page.locator('#cota-busca').innerText()).includes('3 fontes cobertas pela cota'));assert.equal(await page.locator('#btn-confirmar-busca').isEnabled(),true);
 const box=await drawer.locator('.mp-rico').boundingBox();assert.ok(Math.abs(box.width-Math.min(width,580))<2,JSON.stringify(box));
 assert.ok(Math.abs(box.x+box.width-width)<2);assert.equal(await page.locator('#input-documento-busca').inputValue(),'00.000.000/0001-91');
 assert.ok((await page.locator('#btn-confirmar-busca').boundingBox()).y<(width<640?844:980));
 const selected=await drawer.locator('[data-fonte-busca]:checked').count();const before=await page.locator('#custo-busca').innerText();
 await page.locator('#filtro-tribunais-busca').fill('Nada coincide');assert.equal(await drawer.locator('[data-fonte-busca]:checked').count(),selected);assert.equal(await page.locator('#custo-busca').innerText(),before);
 await page.locator('#filtro-tribunais-busca').fill('');
 await page.locator('#btn-fechar-busca').focus();await page.keyboard.press('Shift+Tab');assert.equal(await page.evaluate(()=>document.activeElement.closest('[data-processos-drawer]')?.id),'modal-busca-documento');
 await page.evaluate(()=>scrollTo(0,0));await page.screenshot({path:`${out}/revisao-cnpj-${width}-${theme}.png`,fullPage:true});
 await page.keyboard.press('Escape');assert.equal(await drawer.isVisible(),false);assert.equal(await go.evaluate(e=>e===document.activeElement),true);
 await field.fill('10007440420268260022');await go.click();const cnj=page.locator('#modal-novo-processo');await cnj.waitFor({state:'visible'});await page.waitForTimeout(500);
 assert.equal(await page.locator('#btn-confirmar-processo').isEnabled(),true);
 const cliente=page.locator('#select-cliente-processo');
 assert.equal(await cliente.inputValue(),'');
 assert.equal(await cliente.locator('option:checked').innerText(),'Sem cliente');
 await cliente.selectOption(String(fixture.cliente));
 assert.equal(await cliente.inputValue(),String(fixture.cliente));
 assert.equal(await page.locator('#btn-confirmar-processo').innerText(),'Buscar e monitorar');
 assert.equal(calls.filter(([m,p])=>m==='POST'&&p==='/app/processos/monitorar').length,0);
 await page.evaluate(()=>scrollTo(0,0));await page.screenshot({path:`${out}/revisao-cnj-${width}-${theme}.png`,fullPage:true});await page.keyboard.press('Escape');
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);await page.locator('[data-theme-toggle]:visible').first().click();assert.equal(await page.evaluate(()=>document.documentElement.dataset.theme),theme==='light'?'dark':'light');await page.locator('[data-theme-toggle]:visible').first().click();assert.deepEqual(errors,[]);
 report.push({width,theme,scene:'entrada e drawers',checks:'sem autofocus/duplicação/overflow, filtro preserva cobrança, foco/Tab/Escape, pasta e aceite explícito'});await page.close();
 const b=await open(width,theme,'busca');await b.page.waitForTimeout(300);
 await conferirFontes(b.page,fixture.status.fontes);
 assert.equal(await b.page.locator('.acervo-linha').count(),1);assert.ok((await b.page.locator('.acervo-linha__classe').first().innerText()).includes('Ação de cobrança'));await b.page.evaluate(()=>scrollTo(0,0));await b.page.screenshot({path:`${out}/processamento-${width}-${theme}.png`,fullPage:true});assert.equal(await b.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);assert.deepEqual(b.errors,[]);await b.page.close();
 const f=await open(width,theme,'final');assert.equal(await f.page.locator('.acervo-linha').count(),1);await f.page.evaluate(()=>scrollTo(0,0));await f.page.screenshot({path:`${out}/resultado-${width}-${theme}.png`,fullPage:true});assert.equal(await f.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);assert.deepEqual(f.errors,[]);await f.page.close();
 report.push({width,theme,scene:'processamento e final',checks:'lista parcial real, estados por fonte, sem overflow/erro JS'});
}
if(!process.env.PROCESSOS_SOMENTE_TELAS)
for(const width of [1440,390])for(const theme of ['light','dark']){
 const budget=await open(width,theme),pending=[];
 await budget.page.route('**/fontes/calcular-custo',r=>{pending.push(r);});
 const received=async n=>{for(let i=0;i<200&&pending.length<n;i++)await new Promise(r=>setTimeout(r,20));assert.equal(pending.length,n);};
 await budget.page.locator('#input-buscar-processos').fill('00000000000191');await budget.page.locator('#btn-continuar-buscar-processos').click();await received(1);
 const submit=budget.page.locator('#btn-confirmar-busca'),source=budget.page.locator('[data-fonte-busca]').first();assert.equal(await submit.isEnabled(),false);
 await source.uncheck();await received(2);await pending[1].fulfill({json:{success:true,custo_total_reais:1.2,franquia_celulas_cobertas:0,preco_estimado:false}});
 await budget.page.waitForFunction(()=>document.getElementById('custo-busca').textContent==='R$ 1,20');assert.equal(await submit.isEnabled(),true);
 await pending[0].fulfill({json:{success:true,custo_total_reais:0,franquia_celulas_cobertas:3,preco_estimado:false}});await budget.page.waitForTimeout(150);assert.equal(await budget.page.locator('#custo-busca').innerText(),'R$ 1,20');
 await source.check();await received(3);await pending[2].fulfill({status:503,json:{success:false,error:'Não foi possível calcular agora.'}});
 await budget.page.locator('#recalcular-custo-busca').waitFor({state:'visible'});assert.equal(await submit.isEnabled(),false);assert.equal(await budget.page.locator('#custo-busca').innerText(),'-');
 assert.equal(await budget.page.locator('#cota-busca').innerText(),'Não foi possível calcular agora.');
 await budget.page.screenshot({path:`${out}/falha-orcamento-${width}-${theme}.png`});await budget.page.locator('#recalcular-custo-busca').click();await received(4);
 await pending[3].fulfill({json:{success:true,custo_total_reais:0.4,franquia_celulas_cobertas:1,preco_estimado:false}});await budget.page.waitForFunction(()=>document.getElementById('custo-busca').textContent==='R$ 0,40');assert.equal(await submit.isEnabled(),true);assert.ok((await budget.page.locator('#cota-busca').innerText()).includes('1 fonte coberta pela cota'));
 await budget.page.screenshot({path:`${out}/cota-parcial-${width}-${theme}.png`});assert.equal(budget.calls.filter(([m,p])=>m==='POST'&&p.endsWith('/fontes/executar')).length,0);assert.deepEqual(budget.errors,[]);await budget.page.close();
 report.push({width,theme,scene:'orçamento com cota',checks:'resposta antiga ignorada, cota parcial e sem cota, erro bloqueia confirmação, recuperação sem executar fontes'});
 const t=await open(width,theme,'busca');await t.page.waitForTimeout(250);
 const checks=t.page.locator('[data-selecionar-processo]');await checks.first().check();await checks.first().focus();
 const fragments=()=>t.calls.filter(([,p,q])=>q.includes('fragmento=processos')).length;
 const initial=fragments();await t.page.waitForTimeout(1650);assert.equal(fragments(),initial,'versão idêntica não deve recriar a lista');
 const fontes=structuredClone(fixture.status.fontes);fontes[1]={...fontes[1],estado:'erro',rotulo:'Falha na consulta',quantidade:null};fontes[2]={...fontes[2],estado:'indisponivel',rotulo:'Indisponível',quantidade:null};
 t.setStatus({fontes});await t.page.waitForTimeout(1650);assert.equal(await checks.first().isChecked(),true);assert.equal(await checks.first().evaluate(e=>e===document.activeElement),true);
 assert.equal(await t.page.locator('#barra-lote').isVisible(),true);await t.page.evaluate(()=>scrollTo(0,0));await t.page.screenshot({path:`${out}/falha-parcial-${width}-${theme}.png`,fullPage:true});
 t.setStatus({concluido:true,erro:true,fontes});try{await t.page.waitForFunction(()=>document.querySelector('#processos-page header h1')?.textContent.trim()==='Resultados da busca',{},{timeout:10000});}catch(e){throw new Error(JSON.stringify({title:await t.page.locator('header h1').first().innerText(),errors:t.errors,calls:t.calls.slice(-8),message:await t.page.locator('[data-processos-timeline] [data-acomp-detalhe]').innerText()}));}
 const ticks=t.calls.filter(([,p])=>p.endsWith('/status')).length;await t.page.waitForTimeout(1650);assert.equal(t.calls.filter(([,p])=>p.endsWith('/status')).length,ticks);assert.deepEqual(t.errors,[]);await t.page.close();
 const spa=await open(width,theme,'busca');await spa.page.waitForTimeout(150);await spa.page.evaluate(()=>window.navigateTo('/app/processos'));await spa.page.locator('.processos-entrada').waitFor();
 const old=spa.calls.filter(([,p])=>p.includes('/busca/')&&p.endsWith('/status')).length;await spa.page.waitForTimeout(1700);assert.equal(spa.calls.filter(([,p])=>p.includes('/busca/')&&p.endsWith('/status')).length,old,'poll antigo cancelado ao sair via SPA');
 await spa.page.evaluate(id=>window.navigateTo('/app/processos/busca/'+id),fixture.id);await spa.page.locator('[data-processos-timeline] .rede-node').first().waitFor();await spa.page.waitForTimeout(200);assert.ok(spa.calls.filter(([,p])=>p.includes('/busca/')&&p.endsWith('/status')).length>old,JSON.stringify({calls:spa.calls,errors:spa.errors,dom:await spa.page.evaluate(()=>({app:document.querySelectorAll('#app').length,bound:document.getElementById('processos-page')?.__processosBound,timeline:document.querySelector('[data-processos-timeline]')?.dataset,init:typeof window.initProcessosPage}))}));assert.deepEqual(spa.errors,[]);await spa.page.close();
 for(const key of ['vazio','erro']){const empty=await open(width,theme,key);assert.equal(await empty.page.locator('.acervo-linha').count(),0);assert.deepEqual(empty.errors,[]);await empty.page.evaluate(()=>scrollTo(0,0));await empty.page.screenshot({path:`${out}/${key}-${width}-${theme}.png`,fullPage:true});await empty.page.close();}
 const many=await open(width,theme);await many.page.locator('#input-buscar-processos').fill('00000000000191');await many.page.locator('#btn-continuar-buscar-processos').click();await many.page.waitForTimeout(500);
 await many.page.evaluate(()=>{const row=document.querySelector('[data-fonte-linha]');if(!row)throw Error('fonte ausente');for(let i=0;i<24;i++){const clone=row.cloneNode(true);clone.dataset.fonteLinha='visual-'+i;const cb=clone.querySelector('[data-fonte-busca]');cb.dataset.fonteBusca='visual-'+i;row.parentNode.appendChild(clone);}document.getElementById('check-todas-fontes').dispatchEvent(new Event('change',{bubbles:true}));});
 const footer=await many.page.locator('#btn-confirmar-busca').boundingBox();assert.ok(footer.y+footer.height<=(width<640?844:980));assert.equal(await many.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);await many.page.evaluate(()=>scrollTo(0,0));await many.page.screenshot({path:`${out}/muitas-fontes-${width}-${theme}.png`,fullPage:true});await many.page.close();
 const cnj=await open(width,theme,'cnj');await cnj.page.waitForTimeout(150);await cnj.page.evaluate(()=>scrollTo(0,0));await cnj.page.screenshot({path:`${out}/linha-base-cnj-${width}-${theme}.png`,fullPage:true});assert.deepEqual(cnj.errors,[]);assert.equal(await cnj.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);await cnj.page.close();
 report.push({width,theme,scene:'ciclo e falhas',checks:'versão, seleção/foco preservados, erro parcial, parada terminal, saída/reentrada SPA, vazio/erro, lista longa, linha de base CNJ'});
}
writeFileSync(`${out}/validacao.json`,JSON.stringify(report,null,2));console.log(JSON.stringify(report,null,2));
}finally{await browser.close();}
