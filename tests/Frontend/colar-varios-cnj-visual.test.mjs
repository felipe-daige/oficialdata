// Validação visual headless do "colar vários CNJ" (Task 9b): drawer, entradas, modal de um número e
// gavetas do acervo, em claro/escuro, 1440 px e 390 px. Sem rede real: toda XHR é mockada.
// As capturas vão para assets-privados (binário nunca entra em git/docs).
// Revisão final (2026-10-23): também foco (texto e Confirmar), hover (Confirmar e "Colar uma lista"),
// Confirmar desabilitado por saldo e o estado final com "Abrir a gaveta". `CNJ_DB` escolhe o banco de
// teste do fixture (padrão `oficialdata_test`; outra sessão pode estar usando esse).
import {chromium} from '../../video/node_modules/playwright/index.mjs';
import {readFileSync,mkdirSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import assert from 'node:assert/strict';
const fx=JSON.parse(process.env.CNJ_FIXTURE?readFileSync(process.env.CNJ_FIXTURE):execFileSync('docker',['exec','-i','-e','APP_ENV=testing','-e','DB_DATABASE='+(process.env.CNJ_DB||'oficialdata_test'),'-e','CACHE_STORE=array','-e','QUEUE_CONNECTION=sync','-e','SESSION_DRIVER=array','oficialdata-app-test-1','php'],{input:readFileSync(new URL('./fixtures/colar-varios-cnj.php',import.meta.url)),maxBuffer:32*1024*1024}));
const out=process.env.CNJ_EVIDENCIAS||'/var/www/html/assets-privados/colar-varios-cnj-20261021';mkdirSync(out,{recursive:true});
const browser=await chromium.launch({args:['--no-sandbox']});
const mime=p=>p.endsWith('.js')?'application/javascript':p.endsWith('.css')?'text/css':p.endsWith('.woff2')?'font/woff2':p.endsWith('.png')?'image/png':'image/svg+xml';
const LISTA='1000744-04.2026.8.26.0022\n5001234-56.2026.8.13.0024\n0000001-02.2026.8.26.0100\n9999999-99.2026.8.26.0001\n1234567-89.2026.8.99.0001\nabc-lixo\n0001111-22.2026.8.13.0024';
const it=(g,n,extra={})=>({grupo:g,numero:n.replace(/\D/g,''),numero_formatado:n,...extra});
const conferencia=saldo=>({ok:true,itens:[it('buscar','1000744-04.2026.8.26.0022',{tribunal:'TJSP'}),it('buscar','5001234-56.2026.8.13.0024',{tribunal:'TJMG'}),it('religar','0000001-02.2026.8.26.0100',{tribunal:'TJSP',preco:0.4}),it('monitorado','0001111-22.2026.8.13.0024',{tribunal:'TJMG'}),it('nao_atendido','1234567-89.2026.8.99.0001',{motivo:'Tribunal sem consulta pública disponível'}),it('invalido','9999999-99.2026.8.26.0001',{motivo:'Dígito verificador não confere'})],contagem:{buscar:2,no_acervo:2,nao_atendido:1,invalido:1},custo_agora:saldo?1.2:48.9,custo_mensal_estimado:saldo?4.8:195.6,saldo_suficiente:saldo,saldo_motivo:saldo?null:'saldo',saldo_mensagem:saldo?null:'O saldo da conta não cobre este total.'});
const confirmacao={ok:true,cobrado:1.2,pausados_saldo:0,processo_ids:[1,2,3,4],falhas:[{numero:'5009999-11.2026.8.13.0024',erro:'Tribunal sem consulta'}],gaveta_url:'/app/processos/acervo?gaveta=6&modo=lista'};
const statusDe=terminal=>({processos:[
 {id:1,numero_formatado:'1000744-04.2026.8.26.0022',progresso:terminal?{estado:'concluido'}:{etapa:2,pct:45,estado:'andamento',etapa_label:'Consultando o tribunal'}},
 {id:2,numero_formatado:'5001234-56.2026.8.13.0024',progresso:{estado:'concluido'}},
 {id:3,numero_formatado:'0000001-02.2026.8.26.0100',progresso:{estado:'nao_localizado'}},
 {id:4,numero_formatado:'0001111-22.2026.8.13.0024',progresso:{estado:'erro',mensagem:'Erro na busca'}}]});
async function open(width,theme,key){
 const page=await browser.newPage({viewport:{width,height:width<640?844:980},reducedMotion:'reduce'});const errors=[],calls=[];const st={saldo:true,terminal:false};
 await page.addInitScript(t=>localStorage.setItem('oficialdata-theme',t),theme);
 page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',async route=>{const u=new URL(route.request().url()),p=u.pathname,m=route.request().method();calls.push([m,p]);
  if(/^\/(build|js|css|images|binary_files)\//.test(p)){try{return route.fulfill({body:readFileSync('/var/www/html/public'+p),contentType:mime(p)});}catch{return route.fulfill({status:404,body:''});}}
  if(p==='/app/processos/lote-cnj/conferir')return route.fulfill({json:conferencia(st.saldo)});
  if(p==='/app/processos/lote-cnj')return route.fulfill({json:confirmacao});
  if(p==='/app/processos/status')return route.fulfill({json:statusDe(st.terminal)});
  if(p.startsWith('/app/processos/gavetas'))return route.fulfill({json:{ok:true,nome:'Novo nome'}});
  if(p==='/app/processos/verificar-cobertura'||p.endsWith('/verificar-cobertura'))return route.fulfill({json:{coberto:true,numero_formatado:'1000744-04.2026.8.26.0022'}});
  if(p.endsWith('/alvo/resolver'))return route.fulfill({json:{success:true,status:'existente',nome:'Aurora Comércio e Participações Ltda.',tipo:'cliente',id:1}});
  if(p.endsWith('/fontes/calcular-custo'))return route.fulfill({json:{success:true,custo_total_reais:0,franquia_celulas_cobertas:3,preco_estimado:false}});
  if(p.endsWith('/nova/clientes')||p.endsWith('/nova/participantes'))return route.fulfill({json:{data:[],clientes:[],participantes:[]}});
  const ajax=route.request().headers()['x-requested-with'];
  if(p==='/app/processos')return route.fulfill({body:fx.home,contentType:'text/html'});
  if(p==='/app/processos/acervo'&&!ajax)return route.fulfill({body:u.searchParams.get('gaveta')?fx.gaveta:fx.acervo,contentType:'text/html'});
  return route.fulfill({json:{}});});
 const url={home:'/app/processos',acervo:'/app/processos/acervo',gaveta:`/app/processos/acervo?gaveta=${fx.g1}&modo=lista`}[key];
 await page.goto('https://processos.test'+url);await page.evaluate(()=>document.fonts.ready);await page.waitForTimeout(300);
 return {page,errors,calls,st};}
const shot=async(page,name,full=false)=>{await page.waitForTimeout(150);await page.screenshot({path:`${out}/${name}.png`,fullPage:full});};
const noOverflow=async(page,w,tag)=>assert.equal(await page.evaluate(()=>document.scrollingElement.scrollWidth<=innerWidth),true,'overflow horizontal em '+tag+' '+w);
const expandir=page=>page.evaluate(()=>document.querySelectorAll('#lote-cnj-resumo details').forEach(d=>d.open=true));
const drawer=async(page,w,tag,theme)=>{
 const d=page.locator('#modal-lote-cnj');await d.waitFor({state:'visible'});
 await shot(page,`${tag}-drawer-vazio-${w}-${theme}`);
 await page.locator('#lote-cnj-texto').fill(LISTA);assert.ok((await page.locator('#lote-cnj-contagem').innerText()).includes('6 números'));
 // foco no campo do texto (o fill deixa o foco nele)
 assert.equal(await page.evaluate(()=>document.activeElement.id),'lote-cnj-texto');await shot(page,`${tag}-drawer-foco-texto-${w}-${theme}`);
 assert.equal(await page.locator('#lote-cnj-confirmar').isVisible(),false);
 await page.locator('#lote-cnj-conferir').click();await page.locator('#lote-cnj-confirmar').waitFor({state:'visible'});await expandir(page);
 const label=await page.locator('#lote-cnj-confirmar').innerText();assert.match(label,/Buscar e monitorar 3 processos · R\$ 1,20/);
 assert.equal(await page.locator('#lote-cnj-confirmar').isEnabled(),true);
 await shot(page,`${tag}-drawer-conferido-${w}-${theme}`);
 // foco por teclado no Confirmar (Tab a partir do Conferir) e hover
 await page.locator('#lote-cnj-conferir').focus();await page.keyboard.press('Tab');assert.equal(await page.evaluate(()=>document.activeElement.id),'lote-cnj-confirmar');
 await shot(page,`${tag}-drawer-foco-confirmar-${w}-${theme}`);
 await page.evaluate(()=>document.activeElement&&document.activeElement.blur());await page.locator('#lote-cnj-confirmar').hover();await shot(page,`${tag}-drawer-hover-confirmar-${w}-${theme}`);await page.mouse.move(2,2);
 // saldo insuficiente
 await page.locator('#lote-cnj-texto').fill(LISTA+' ');await page.locator('#lote-cnj-conferir').click();
 return d;};
try{
for(const w of [1440,390])for(const theme of ['light','dark']){
 // painel
 let c=await open(w,theme,'home');let {page,errors}=c;
 await noOverflow(page,w,'painel');assert.equal(await page.locator('#link-lote-cnj').isVisible(),true);await shot(page,`painel-${w}-${theme}`,true);
 await page.locator('#link-lote-cnj').scrollIntoViewIfNeeded();await page.locator('#link-lote-cnj').hover();await shot(page,`painel-hover-link-${w}-${theme}`);
 await page.locator('#link-lote-cnj').click();
 await drawer(page,w,'painel',theme);
 c.st.saldo=false;
 await page.locator('#lote-cnj-texto').fill(LISTA);await page.locator('#lote-cnj-conferir').click();await page.locator('#lote-cnj-confirmar').waitFor({state:'visible'});await expandir(page);
 assert.equal(await page.locator('#lote-cnj-confirmar').isDisabled(),true);assert.ok(await page.locator('#lote-cnj-custo a[href="/app/saldo"]').count()>0);
 await shot(page,`painel-drawer-saldo-insuficiente-${w}-${theme}`);
 // progresso
 c.st.saldo=true;await page.locator('#lote-cnj-texto').fill(LISTA+'\n');await page.locator('#lote-cnj-conferir').click();await page.waitForFunction(()=>!document.getElementById('lote-cnj-confirmar').hidden&&!document.getElementById('lote-cnj-confirmar').disabled);
 await page.locator('#lote-cnj-confirmar').click();await page.locator('#lote-cnj-progresso p').first().waitFor();await page.locator('#lote-cnj-abrir-gaveta').waitFor({state:'visible'}).catch(()=>{});
 await page.waitForTimeout(300);assert.ok(await page.locator('#lote-cnj-progresso p').count()>=5);
 await shot(page,`painel-drawer-progresso-${w}-${theme}`);
 // estado final: todos terminais no próximo poll -> "Abrir a gaveta" e "Colar outra lista"
 c.st.terminal=true;await page.locator('#lote-cnj-abrir-gaveta').waitFor({state:'visible',timeout:10000});
 assert.equal((await page.locator('#lote-cnj-conferir').innerText()).trim(),'Colar outra lista');assert.equal(await page.locator('#lote-cnj-gaveta').isDisabled(),true);assert.equal(await page.locator('#lote-cnj-conferir').isEnabled(),true);
 await page.locator('#lote-cnj-abrir-gaveta').scrollIntoViewIfNeeded();await shot(page,`painel-drawer-final-${w}-${theme}`);
 await page.locator('#lote-cnj-abrir-gaveta').hover();await shot(page,`painel-drawer-final-hover-${w}-${theme}`);await page.mouse.move(2,2);
 await noOverflow(page,w,'drawer');assert.deepEqual(errors,[]);await page.close();
 // modal de um número
 c=await open(w,theme,'home');await c.page.locator('#input-buscar-processos').fill('10007440420268260022');await c.page.locator('#btn-continuar-buscar-processos').click();
 await c.page.locator('#modal-novo-processo').waitFor({state:'visible'});await c.page.waitForTimeout(500);
 await shot(c.page,`modal-um-numero-${w}-${theme}`);assert.deepEqual(c.errors,[]);await c.page.close();
 // acervo
 c=await open(w,theme,'acervo');({page,errors}=c);
 await noOverflow(page,w,'acervo');assert.equal(await page.locator('#btn-lote-cnj').isVisible(),true);
 await page.evaluate(()=>scrollTo(0,0));await shot(page,`acervo-${w}-${theme}`,true);
 await page.locator('#btn-buscar-processos').click();await page.locator('#modal-buscar-processos').waitFor({state:'visible'});assert.equal(await page.locator('#modal-buscar-processos #link-lote-cnj').isVisible(),true);
 await shot(page,`acervo-modal-buscar-${w}-${theme}`);
 await page.locator('#modal-buscar-processos #link-lote-cnj').click();await page.locator('#modal-lote-cnj').waitFor({state:'visible'});await page.waitForTimeout(300);
 assert.equal(await page.locator('#modal-buscar-processos').isVisible(),false);await shot(page,`acervo-drawer-via-modal-${w}-${theme}`);
 await page.keyboard.press('Escape');assert.deepEqual(errors,[]);await page.close();
 // gaveta ativa
 c=await open(w,theme,'gaveta');({page,errors}=c);
 await noOverflow(page,w,'gaveta');assert.equal(await page.locator('[data-faixa-gavetas] a').count(),2);
 assert.match(await page.locator('[data-gaveta-titulo]').innerText(),/^Gaveta: Lista de 21\/10\/2026 09:15 · 2 processos$/);
 await shot(page,`gaveta-ativa-${w}-${theme}`,true);
 await page.locator('#btn-renomear-gaveta').click();await page.waitForTimeout(200);assert.ok(await page.locator('[data-gaveta-cabecalho] input').count()>0);
 await page.locator('[data-gaveta-cabecalho]').scrollIntoViewIfNeeded();await shot(page,`gaveta-renomear-${w}-${theme}`);
 await noOverflow(page,w,'gaveta renomear');
 const sel=page.locator('#acervo-gaveta');
 if(!(await sel.isVisible())){const t=page.locator('text=/^\\s*Filtros/').first();if(await t.count())await t.click().catch(()=>{});}
 await sel.scrollIntoViewIfNeeded().catch(()=>{});await shot(page,`gaveta-filtro-${w}-${theme}`);
 assert.deepEqual(errors,[]);await page.close();
}
console.log('ok',out);
}finally{await browser.close();}
