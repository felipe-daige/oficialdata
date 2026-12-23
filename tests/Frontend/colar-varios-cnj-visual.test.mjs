// Validação visual headless do "colar vários CNJ" (Task 9b): drawer, entradas, modal de um número e
// pastas do acervo, em claro/escuro, 1440 px e 390 px. Sem rede real: toda XHR é mockada.
// Revisão final (2026-10-23): também foco (texto e Confirmar), hover (Confirmar e Adicionar processos),
// Confirmar desabilitado por saldo e, desde 24/10/2026, o Confirmar que fecha o drawer e navega para a
// tela da colagem (/app/processos/listas/{id}; validada em colagem-acompanhamento-visual.test.mjs). `CNJ_DB` escolhe o banco de
// teste do fixture (padrão `oficialdata_test`; outra sessão pode estar usando esse).
// Conferência ao vivo (24/10/2026, colar-varios-cnj-conferencia.md): colar confere sozinho, a lista ganha
// etiquetas, o número com erro se corrige na linha, as opções ficam recolhidas, a pasta busca entre as
// existentes, o saldo curto diz quanto falta e a lista fica guardada (rascunho).
import { evidencias, phpTeste, publico } from './support/caminhos.mjs';
import {chromium} from '../Browser/Admin/playwright.mjs';
import {readFileSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import assert from 'node:assert/strict';
const fx=JSON.parse(process.env.CNJ_FIXTURE?readFileSync(process.env.CNJ_FIXTURE):execFileSync('docker',['exec','-i','-e','APP_ENV=testing','-e','DB_DATABASE='+(process.env.CNJ_DB||'oficialdata_test'),'-e','CACHE_STORE=array','-e','QUEUE_CONNECTION=sync','-e','SESSION_DRIVER=array',...phpTeste],{input:readFileSync(new URL('./fixtures/colar-varios-cnj.php',import.meta.url)),maxBuffer:32*1024*1024}));
const out=evidencias('colar-varios-cnj-20261021', process.env.CNJ_EVIDENCIAS);
const browser=await chromium.launch({args:['--no-sandbox']});
const mime=p=>p.endsWith('.js')?'application/javascript':p.endsWith('.css')?'text/css':p.endsWith('.woff2')?'font/woff2':p.endsWith('.png')?'image/png':'image/svg+xml';
const LISTA='1000744-04.2026.8.26.0022\n5001234-56.2026.8.13.0024\n0000001-02.2026.8.26.0100\n9999999-99.2026.8.26.0001\n1234567-89.2026.8.99.0001\nabc-lixo\n0001111-22.2026.8.13.0024';
const it=(g,n,extra={})=>({grupo:g,numero:n.replace(/\D/g,''),numero_formatado:n,...extra});
const conferencia=saldo=>({ok:true,itens:[it('buscar','1000744-04.2026.8.26.0022',{tribunal:'TJSP',preco:0.4}),it('buscar','5001234-56.2026.8.13.0024',{tribunal:'TJMG',preco:0.4}),it('religar','0000001-02.2026.8.26.0100',{tribunal:'TJSP',preco:0.4,le_agora:true}),it('monitorado','0001111-22.2026.8.13.0024',{tribunal:'TJMG'}),it('nao_atendido','1234567-89.2026.8.99.0001',{tribunal:'TJPR',motivo:'Neste tribunal conseguimos encontrar o processo, mas ainda não lemos as movimentações.'}),{grupo:'invalido',numero:'9999999-99.2026.8.26.0001',numero_formatado:'9999999-99.2026.8.26.0001',motivo:'Número fora do padrão CNJ ou com dígito verificador errado.',preco:0}],contagem:{buscar:2,no_acervo:2,nao_atendido:1,invalido:1},custo_agora:saldo?1.2:48.9,custo_mensal_estimado:saldo?4.8:195.6,saldo_suficiente:saldo,saldo_motivo:saldo?null:'saldo',saldo_mensagem:saldo?null:'O saldo da conta não cobre este total.',...(saldo?{}:{saldo_falta:46.6,saldo_atual:2.3,recarga_minima:100})});
const confirmacao={ok:true,cobrado:1.2,pausados_saldo:0,processo_ids:[1,2,3,4],falhas:[{numero:'5009999-11.2026.8.13.0024',erro:'Tribunal sem consulta'}],acompanhamento_url:'/app/processos/listas/42',pasta_url:'/app/processos/acervo?pasta=6&modo=lista'};
async function open(width,theme,key){
 const page=await browser.newPage({viewport:{width,height:width<640?844:980},reducedMotion:'reduce'});const errors=[],calls=[];const st={saldo:true,terminal:false};
 await page.addInitScript(t=>localStorage.setItem('oficialdata-theme',t),theme);
 page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',async route=>{const u=new URL(route.request().url()),p=u.pathname,m=route.request().method();calls.push([m,p]);
  if(/^\/(build|js|css|images|binary_files)\//.test(p)){try{return route.fulfill({body:publico(p),contentType:mime(p)});}catch{return route.fulfill({status:404,body:''});}}
  if(p==='/app/processos/lote-cnj/conferir')return route.fulfill({json:conferencia(st.saldo)});
  if(p==='/app/processos/lote-cnj')return route.fulfill({json:confirmacao});
  if(p===fx.lista && route.request().resourceType()==='document')return route.fulfill({body:fx.colagem,contentType:'text/html'});
  if(p==='/app/processos/listas/42')return route.fulfill({body:'<div id="colagem-ok">Acompanhamento</div>',contentType:'text/html'});
  if(p.startsWith('/app/processos/pastas'))return route.fulfill({json:{ok:true,nome:'Novo nome'}});
  if(p==='/app/processos/verificar-cobertura'||p.endsWith('/verificar-cobertura'))return route.fulfill({json:{coberto:true,numero_formatado:'1000744-04.2026.8.26.0022'}});
  if(p.endsWith('/alvo/resolver'))return route.fulfill({json:{success:true,status:'existente',nome:'Aurora Comércio e Participações Ltda.',tipo:'cliente',id:1}});
  if(p.endsWith('/fontes/calcular-custo'))return route.fulfill({json:{success:true,custo_total_reais:0,franquia_celulas_cobertas:3,preco_estimado:false}});
  if(p.endsWith('/nova/clientes')||p.endsWith('/nova/participantes'))return route.fulfill({json:{data:[],clientes:[],participantes:[]}});
  const ajax=route.request().headers()['x-requested-with'];
  if(p==='/app/processos')return route.fulfill({body:fx.home,contentType:'text/html'});
  if(p==='/app/processos/acervo'&&!ajax)return route.fulfill({body:u.searchParams.get('pasta')?fx.pasta:fx.acervo,contentType:'text/html'});
  return route.fulfill({json:{}});});
 const url={home:'/app/processos',acervo:'/app/processos/acervo',pasta:`/app/processos/acervo?pasta=${fx.g1}&modo=lista`}[key];
 await page.goto('https://processos.test'+url);await page.evaluate(()=>document.fonts.ready);await page.waitForTimeout(300);
 return {page,errors,calls,st};}
const shot=async(page,name,full=false)=>{await page.waitForTimeout(150);await page.screenshot({path:`${out}/${name}.png`,fullPage:full});};
const noOverflow=async(page,w,tag)=>assert.equal(await page.evaluate(()=>document.scrollingElement.scrollWidth<=innerWidth),true,'overflow horizontal em '+tag+' '+w);
// A caixa única entrega a lista ao drawer antes que o input descarte as quebras de linha.
const entrada=page=>page.locator('[data-caixa-adicionar]').getByRole('textbox',{name:'Adicionar processos'});
async function colarNaCaixa(page){
 const campo=entrada(page);
 assert.equal(await campo.isVisible(),true);
 assert.match(await campo.getAttribute('placeholder'),/cole vários números/);
 await campo.focus();
 const interceptou=await campo.evaluate((el,texto)=>{
  const dados=new DataTransfer();
  dados.setData('text/plain',texto);
  const evento=new ClipboardEvent('paste',{clipboardData:dados,bubbles:true,cancelable:true});
  el.dispatchEvent(evento);
  return evento.defaultPrevented;
 },LISTA);
 assert.equal(interceptou,true,'a caixa deve reconhecer uma lista colada');
 assert.equal(await campo.inputValue(),'');
 await page.locator('#modal-lote-cnj').waitFor();
 assert.equal(await page.locator('#lote-cnj-texto').inputValue(),LISTA);
 await page.locator('#lote-cnj-linhas .lc-linha').first().waitFor();
 assert.equal(await page.locator('#lote-cnj-linhas .lc-linha').count(),6);
}
// Colar de verdade: o `fill` do Playwright dispara um input de digitação; a colagem é `insertFromPaste`.
const colar=async(page,texto)=>{await page.locator('#lote-cnj-texto').fill(texto);await page.locator('#lote-cnj-texto').evaluate(el=>el.dispatchEvent(new InputEvent('input',{inputType:'insertFromPaste',bubbles:true})));
 await page.waitForFunction(()=>!document.getElementById('lote-cnj-linhas').hidden&&document.querySelectorAll('#lote-cnj-linhas .lc-linha').length>0);await page.waitForTimeout(100);};
const drawer=async(page,w,tag,theme)=>{
 const d=page.locator('#modal-lote-cnj');await d.waitFor({state:'visible'});
 await shot(page,`${tag}-drawer-vazio-${w}-${theme}`);
 await page.locator('#lote-cnj-texto').fill(LISTA);assert.ok((await page.locator('#lote-cnj-contagem').innerText()).includes('6 números'));
 // foco no campo do texto (o fill deixa o foco nele); digitando, nada é conferido antes da pausa
 assert.equal(await page.evaluate(()=>document.activeElement.id),'lote-cnj-texto');await shot(page,`${tag}-drawer-foco-texto-${w}-${theme}`);
 assert.equal(await page.locator('#lote-cnj-confirmar').isDisabled(),true);
 await colar(page,LISTA);
 const label=await page.locator('#lote-cnj-confirmar').evaluate(b=>[...b.children].map(c=>c.textContent).join(' '));assert.match(label.replace(/\s+/g,' '),/Buscar e monitorar 3 processos R\$ 1,20/);
 assert.equal(await page.locator('#lote-cnj-confirmar').isEnabled(),true);
 assert.deepEqual(await page.locator('#lote-cnj-linhas .lc-linha').evaluateAll(ls=>ls.map(l=>l.dataset.grupo)),['invalido','nao_atendido','buscar','buscar','religar','monitorado']);
 assert.equal(await page.locator('#lote-cnj-opcoes').isVisible(),false,'opções recolhidas');
 await shot(page,`${tag}-drawer-conferido-${w}-${theme}`);
 // filtro "Com erro" e correção na linha
 await page.locator('#lote-cnj-resumo .lc-chip',{hasText:'Com erro'}).click();assert.equal(await page.locator('#lote-cnj-linhas .lc-linha').count(),1);
 await page.locator('#lote-cnj-linhas button',{hasText:'Corrigir'}).click();await page.locator('#lote-cnj-linhas input').waitFor();
 await shot(page,`${tag}-drawer-corrigir-${w}-${theme}`);
 await page.locator('#lote-cnj-linhas button',{hasText:'Cancelar'}).click();await page.locator('#lote-cnj-resumo .lc-chip',{hasText:'Com erro'}).click();
 // foco por teclado no Confirmar (Tab a partir do Fechar) e hover
 await page.locator('#btn-cancelar-lote-cnj').focus();await page.keyboard.press('Tab');assert.equal(await page.evaluate(()=>document.activeElement.id),'lote-cnj-confirmar');
 await shot(page,`${tag}-drawer-foco-confirmar-${w}-${theme}`);
 await page.evaluate(()=>document.activeElement&&document.activeElement.blur());await page.locator('#lote-cnj-confirmar').hover();await shot(page,`${tag}-drawer-hover-confirmar-${w}-${theme}`);await page.mouse.move(2,2);
 // opções: pasta como busca entre as existentes
 await page.locator('#lote-cnj-alterar').click();await page.locator('#lote-cnj-pasta').fill('Carteira');
 await page.locator('#lote-cnj-pastas .lc-op').first().waitFor();assert.equal(await page.locator('#lote-cnj-pasta-dica').innerText(),'Pasta nova.');
 await shot(page,`${tag}-drawer-pasta-${w}-${theme}`);
 await page.locator('#lote-cnj-pastas .lc-op').first().click();assert.match(await page.locator('#lote-cnj-pasta-dica').innerText(),/^Já existe, com 1 processo/);
 await shot(page,`${tag}-drawer-pasta-existente-${w}-${theme}`);
 // rascunho: fechar e abrir de novo oferece a lista
 await page.keyboard.press('Escape');
 await d.waitFor({state:'hidden'});
 await page.goto('https://processos.test'+fx.lista);
 await page.getByRole('button',{name:'Colar outra lista'}).click();
 await page.locator('#lote-cnj-rascunho').waitFor({state:'visible'});await shot(page,`${tag}-drawer-rascunho-${w}-${theme}`);
 await page.locator('#lote-cnj-rascunho-continuar').click();await page.waitForFunction(()=>!document.getElementById('lote-cnj-linhas').hidden);
 assert.equal(await page.locator('#lote-cnj-texto').inputValue(),LISTA);
 assert.equal(await page.locator('#lote-cnj-pasta').inputValue(),'Carteira Aurora');
 return d;};
try{
for(const w of [1440,390])for(const theme of ['light','dark']){
 // painel
 let c=await open(w,theme,'home');let {page,errors}=c;
 await noOverflow(page,w,'painel');assert.equal(await entrada(page).isVisible(),true);await shot(page,`painel-${w}-${theme}`,true);
 await entrada(page).hover();await shot(page,`painel-hover-caixa-${w}-${theme}`);
 await colarNaCaixa(page);
 await page.locator('#lote-cnj-editar').click();
 await page.locator('#lote-cnj-texto').fill('');
 await drawer(page,w,'painel',theme);
 c.st.saldo=false;
 await page.locator('#lote-cnj-editar').click();await colar(page,LISTA+' ');
 assert.equal(await page.locator('#lote-cnj-confirmar').isDisabled(),true);assert.ok(await page.locator('#lote-cnj-custo a[href="/app/saldo"]').count()>0);
 assert.match(await page.locator('#lote-cnj-custo').innerText(),/Faltam R\$ 46,60/);
 await shot(page,`painel-drawer-saldo-insuficiente-${w}-${theme}`);
 // confirmar: o drawer fecha e navega para a tela da colagem (o acompanhamento mora lá)
 c.st.saldo=true;await page.locator('#lote-cnj-editar').click();await colar(page,LISTA+'\n');await page.waitForFunction(()=>!document.getElementById('lote-cnj-confirmar').disabled);
 await page.locator('#lote-cnj-confirmar').click();
 await page.waitForFunction(()=>document.getElementById('modal-lote-cnj')?.classList.contains('hidden')??true);await page.waitForTimeout(400);
 assert.ok(c.calls.some(([,p])=>p==='/app/processos/listas/42'),'navegou para o acompanhamento');
 assert.equal(await page.locator('#lote-cnj-progresso').count(),0,'o drawer não desenha mais progresso');
 await noOverflow(page,w,'drawer');assert.deepEqual(errors,[]);await page.close();
 // modal de um número
 c=await open(w,theme,'home');await c.page.locator('#input-buscar-processos').fill('10007440420268260022');await c.page.locator('#btn-continuar-buscar-processos').click();
 await c.page.locator('#modal-novo-processo').waitFor({state:'visible'});await c.page.waitForTimeout(500);
 await shot(c.page,`modal-um-numero-${w}-${theme}`);assert.deepEqual(c.errors,[]);await c.page.close();
 // acervo
 c=await open(w,theme,'acervo');({page,errors}=c);
 await noOverflow(page,w,'acervo');assert.equal(await entrada(page).isVisible(),true);
 await page.evaluate(()=>scrollTo(0,0));await shot(page,`acervo-${w}-${theme}`,true);
 await entrada(page).fill('10007440420268260022');
 assert.equal(await page.locator('#btn-continuar-buscar-processos').isEnabled(),true);
 assert.match(await page.locator('#reconhecido-buscar-processos').innerText(),/CNJ/);
 await shot(page,`acervo-numero-${w}-${theme}`);
 await entrada(page).clear();
 await colarNaCaixa(page);
 assert.equal(await page.locator('#modal-buscar-processos').isVisible(),false);await shot(page,`acervo-drawer-via-caixa-${w}-${theme}`);
 await page.keyboard.press('Escape');assert.deepEqual(errors,[]);await page.close();
 // pasta ativa
 c=await open(w,theme,'pasta');({page,errors}=c);
 await noOverflow(page,w,'pasta');
 const pasta=page.locator('[data-faixa-pastas] [data-pasta-cabecalho]');
 assert.equal(await page.locator('[data-faixa-pastas] a[aria-current]').count(),2);
 assert.equal(await pasta.getAttribute('data-pasta-id'),String(fx.g1));
 assert.equal(await pasta.locator('[data-pasta-titulo]').getAttribute('aria-current'),'true');
 assert.equal(await pasta.locator('[data-pasta-titulo] strong').innerText(),'Lista de 21/10/2026 09:15');
 assert.equal(await pasta.locator('[data-pasta-titulo] span').innerText(),'2');
 await shot(page,`pasta-ativa-${w}-${theme}`,true);
 await pasta.locator('summary[aria-label="Ações da pasta"]').click();
 const ultima=pasta.getByRole('link',{name:'Ver última busca'});
 assert.equal(new URL(await ultima.getAttribute('href'),page.url()).pathname,fx.lista);
 await pasta.getByRole('button',{name:'Renomear'}).click();
 assert.equal(await pasta.locator('input').inputValue(),'Lista de 21/10/2026 09:15');
 await page.locator('[data-pasta-cabecalho]').scrollIntoViewIfNeeded();await shot(page,`pasta-renomear-${w}-${theme}`);
 await noOverflow(page,w,'pasta renomear');
 const sel=page.locator('#acervo-pasta');
 if(!await sel.isVisible()){
  const filtros=page.locator('form[data-mobile-filters] .mobile-filter-toggle');
  await filtros.click();
  assert.equal(await filtros.getAttribute('aria-expanded'),'true');
 }
 await sel.scrollIntoViewIfNeeded();
 assert.equal(await sel.inputValue(),String(fx.g1));
 await shot(page,`pasta-filtro-${w}-${theme}`);
 assert.deepEqual(errors,[]);await page.close();
}
console.log('ok',out);
}finally{await browser.close();}
