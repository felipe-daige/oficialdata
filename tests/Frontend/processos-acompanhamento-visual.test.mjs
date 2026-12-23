import { evidencias, phpTeste, publico } from './support/caminhos.mjs';
import { alternarTema } from './support/tema.mjs';
import {chromium} from '../Browser/Admin/playwright.mjs';
import {readFileSync,writeFileSync} from 'node:fs';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
// HTML real, dados sintéticos e rede integralmente interceptada. Nenhuma escrita/chamada real.
// CANONICO_DB deve apontar para um banco de teste já migrado; não aceita banco de produção.
const db=process.env.CANONICO_DB || 'oficialdata_test';
if(!/^oficialdata_test(?:_[a-z0-9_]+)?$/.test(db))throw new Error('Exige banco isolado de teste');
const arquivos={busca:'processos-redesign.php',colagem:'colagem-acompanhamento.php',vigilancia:'vigilancia.php',oab:'processos-acompanhamento-oab.php'};
const fx=Object.fromEntries(Object.entries(arquivos).map(([nome,arquivo])=>{
 const entrada=readFileSync(new URL('./fixtures/'+arquivo,import.meta.url),'utf8').replaceAll("'oficialdata_test'","'"+db+"'");
 const bruto=process.env.CANONICO_FIXTURES?readFileSync(process.env.CANONICO_FIXTURES+'/processos-canonico-'+nome+'.json','utf8'):
  execFileSync('docker',['exec','-i','-e','APP_ENV=testing','-e','DB_DATABASE='+db,'-e','CACHE_STORE=array','-e','QUEUE_CONNECTION=sync','-e','SESSION_DRIVER=array',...phpTeste],{input:entrada,maxBuffer:64*1024*1024}).toString();
 return [nome,JSON.parse(bruto)];
}));
const out=evidencias('processos-canonico-20261025', process.env.CANONICO_EVIDENCIAS);const report=[];
const browser=await chromium.launch({args:['--no-sandbox']});
try{
for(const width of (process.env.CANONICO_LARGURAS||'1440,1024,390,320').split(',').map(Number))for(const theme of ['light','dark'])for(const scene of (process.env.CANONICO_CENARIOS||'busca,cnj,colagem,oab,vigilancia').split(',')){
 const page=await browser.newPage({viewport:{width,height:width<640?844:1050},reducedMotion:'reduce'});const errors=[],calls=[];let status=structuredClone(fx.busca.status);let vigEstado='processando';
 if(scene==='busca')await page.clock.install();
 await page.addInitScript(t=>localStorage.setItem('oficialdata-theme',t),theme);page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',async route=>{
  const req=route.request(),u=new URL(req.url()),p=u.pathname;calls.push([req.method(),p]);
  if(p==='/js/processos-acompanhamento.js')return route.fulfill({body:publico(p),contentType:'application/javascript'});
  if(/^\/(build|js|css|images|binary_files)\//.test(p)){try{return route.fulfill({body:publico(p),contentType:p.endsWith('.js')?'application/javascript':p.endsWith('.css')?'text/css':p.endsWith('.woff2')?'font/woff2':p.endsWith('.png')?'image/png':'image/svg+xml'});}catch{return route.fulfill({status:404,body:''});}}
  if(p.includes('/busca/')&&p.endsWith('/status'))return route.fulfill({json:status});
  if(u.searchParams.get('fragmento')==='processos')return route.fulfill({json:fx.busca.fragmento});
  if(p==='/app/processos/status')return route.fulfill({json:{etapas:['Assinatura confirmada','Consultando tribunal','Registrando movimentos'],processos:[{id:1,numero_formatado:'1000744-04.2026.8.26.0022',tribunal_rotulo:'TJSP · 1º grau',coletado:false,progresso:{estado:'andamento',etapa:2,pct:45,idade_segundos:42,etapa_label:'Consultando TJSP',mensagem:'Lendo a ficha pública',concluido:false}}]}});
  if(p.endsWith('/progresso')&&p.startsWith('/app/oab/'))return route.fulfill({json:fx.oab.status});
  if(p.includes('/listas/')&&p.endsWith('/status'))return route.fulfill({json:fx.colagem.andando.status});
  if(p==='/app/vigilancia/previa')return route.fulfill({json:fx.vigilancia.previa});
  if(p==='/app/vigilancia/lote')return route.fulfill({json:{criadas:2,ja_ativas:0,mensal_novo:2,falhas:[],tab_id:'canonico-visual'}});
  if(p==='/app/vigilancia/status')return route.fulfill({json:{estado:vigEstado,feitos:1,total:2,unidade:'partes',mensagem:'Lendo as partes',progresso:50,achados:1,decorrido:42}});
  if(p==='/app/canonico-saida')return route.fulfill({contentType:'text/html',body:'<h1 data-canonico-saida>Outra tela</h1>'});
  if(p==='/app/processos/busca/'+fx.busca.id)return route.fulfill({contentType:'text/html',body:req.resourceType()==='document'?fx.busca.busca:fx.busca.busca_fragment});
  if(req.resourceType()==='document')return route.fulfill({contentType:'text/html',body:scene==='busca'?fx.busca.busca:scene==='cnj'?fx.busca.cnj:scene==='colagem'?fx.colagem.andando.html:scene==='oab'?fx.oab.html:fx.vigilancia.cheia});
  return route.fulfill({json:{}});
 });
 const path=scene==='busca'?'/app/processos/busca/'+fx.busca.id:scene==='cnj'?'/app/processos/1':scene==='colagem'?'/app/processos/listas/'+fx.colagem.andando.id:scene==='oab'?'/app/oab':'/app/vigilancia';
 await page.goto('https://processos.test'+path);await page.mouse.move(width-4,60);assert.equal(await page.locator('script[src*="/js/processos-acompanhamento.js"]').count(),1,'renderer carregado uma única vez');
 if(scene==='vigilancia'){
  await page.locator('.vig-cabecalho [data-vig-nova]').click();
  await page.locator('[data-vig-parte-opcao]').nth(12).check();
  await page.locator('[data-vig-avancar]').click();await page.locator('[data-vig-destino-opcao][value="8.26|1"]').check();
  await page.locator('[data-vig-avancar]').click();await page.locator('[data-vig-etapa=revisao]').waitFor({state:'visible'});await page.locator('[data-vig-aceite]').check();
  await page.locator('[data-vig-avancar]').click();await page.locator('[data-vig-etapa=resultado]').waitFor({state:'visible'});
 }
 const root=page.locator('[data-processos-acompanhamento]').first();await root.locator('.rede-node').first().waitFor();await page.evaluate(()=>document.fonts.ready);
 assert.deepEqual(errors,[],`${scene} ${width} ${theme}`);
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,`overflow ${scene} ${width} ${theme}`);
 const overlaps=await root.evaluate(r=>{const box=r.querySelector('.rede-alvo').getBoundingClientRect();return [...r.querySelectorAll('.rede-node')].filter(n=>{const b=n.getBoundingClientRect();return Math.min(box.right,b.right)-Math.max(box.left,b.left)>2&&Math.min(box.bottom,b.bottom)-Math.max(box.top,b.top)>2}).length});assert.equal(overlaps,0,`map overlap ${scene} ${width}`);
 const node=root.locator('.rede-node').first();await node.click();assert.equal(await root.locator('[data-acomp-inspecao]').isVisible(),true);await page.keyboard.press('Tab');
 if(width===1440||width===390){await page.evaluate(()=>scrollTo(0,0));await page.screenshot({path:`${out}/${scene}-${width}-${theme}.png`,fullPage:true});}
 const proximoStatus=()=>page.waitForResponse(r=>/\/busca\/\d+\/status$/.test(new URL(r.url()).pathname));
 if(scene==='busca'){
  const checks=page.locator('[data-selecionar-processo]');
  if(await checks.count()){
   await checks.first().check();await checks.first().focus();
   await proximoStatus();
   assert.equal(await checks.first().isChecked(),true);
   assert.equal(await checks.first().evaluate(e=>e===document.activeElement),true);
  }
  status={...status,concluido:true,erro:false,fontes:status.fontes.map((f,i)=>({...f,estado:i===1?'erro':'concluida',rotulo:i===1?'Sem resposta':'Resposta recebida'}))};
  await page.waitForFunction(()=>document.querySelector('[data-processos-acompanhamento]')?.dataset.acompFinal==='true');
  assert.equal(await root.locator('.rede-node[data-estado=erro]').count(),1);
  // Avançar além do ciclo de 1500 ms também prova a ausência de nova leitura.
  const n=calls.filter(([,p])=>p.endsWith('/status')).length;await page.clock.fastForward(1600);assert.equal(calls.filter(([,p])=>p.endsWith('/status')).length,n,'poll terminal parou');
 }
 if(scene==='vigilancia'){
  vigEstado=width===320?'erro':'concluido';await page.waitForFunction(()=>document.querySelector('[data-processos-acompanhamento]')?.dataset.acompFinal==='true');
  if(width===320)assert.equal(await root.getAttribute('data-acomp-atencao'),'true');
 }
 const toggles=page.locator('[data-theme-toggle]:visible');
 if(await toggles.count()){
  const outro=await alternarTema(page,toggles.first(),theme);
  await alternarTema(page,toggles.first(),outro);
 }
 const tiny=await root.evaluate(r=>[...r.querySelectorAll('p,small,strong,h2,h3,button,a')].filter(e=>e.getBoundingClientRect().width>0&&parseFloat(getComputedStyle(e).fontSize)<14).length);assert.equal(tiny,0,'piso de 14 px');
 if(scene==='busca'&&[1440,390].includes(width)){
  const before=calls.filter(([,p])=>p.endsWith('/status')).length;
  await root.evaluate(r=>window.__canonicoCardAntigo=r);
  await page.evaluate(()=>window.navigateTo('/app/canonico-saida'));
  await page.locator('[data-canonico-saida]').waitFor();await page.clock.fastForward(1600);
  assert.equal(calls.filter(([,p])=>p.endsWith('/status')).length,before,'saída do SPA não mantém poll');
  assert.equal(await page.evaluate(()=>!!window.__canonicoCardAntigo.__processosAcompanhamento),false,'renderer antigo descartado');
  status=structuredClone(fx.busca.status);
  const retomada=proximoStatus();
  await page.evaluate(()=>history.back());await page.locator('[data-processos-acompanhamento] .rede-node').first().waitFor();
  await retomada;assert.ok(calls.filter(([,p])=>p.endsWith('/status')).length>before,'Back retoma o acompanhamento');
  await page.locator('[data-processos-acompanhamento] .rede-node').first().click();
  assert.equal(await page.locator('[data-acomp-inspecao]').isVisible(),true);
 }
 const contraste=await root.evaluate(r=>{
  const ctx=document.createElement('canvas').getContext('2d',{willReadFrequently:true});
  const rgba=v=>{ctx.clearRect(0,0,1,1);ctx.fillStyle=v;ctx.fillRect(0,0,1,1);return [...ctx.getImageData(0,0,1,1).data].map((v,i)=>i===3?v/255:v)};
  const mix=(a,b)=>a.slice(0,3).map((v,i)=>v*a[3]+b[i]*(1-a[3])).concat(1);
  const lum=c=>c.slice(0,3).map(v=>v/255).map(v=>v<=.04045?v/12.92:((v+.055)/1.055)**2.4).reduce((n,v,i)=>n+v*[.2126,.7152,.0722][i],0);
  const ruins=[];
  for(const e of r.querySelectorAll('p,small,strong,h2,h3,button,a,span')){
   if(!e.getBoundingClientRect().width||e.closest(':disabled')||![...e.childNodes].some(n=>n.nodeType===3&&n.textContent.trim()))continue;
   const c=getComputedStyle(e);if(c.visibility==='hidden'||Number(c.opacity)<1)continue;
   const ancestrais=[];for(let a=e;a;a=a.parentElement)ancestrais.unshift(a);
   let bg=[255,255,255,1];for(const a of ancestrais)bg=mix(rgba(getComputedStyle(a).backgroundColor),bg);
   const fg=mix(rgba(c.color),bg),l=[lum(fg),lum(bg)].sort((a,b)=>b-a),ratio=(l[0]+.05)/(l[1]+.05);
   const grande=parseFloat(c.fontSize)>=24||(parseFloat(c.fontSize)>=18.66&&parseInt(c.fontWeight)>=700);
   if(ratio+.03<(grande?3:4.5))ruins.push({texto:e.textContent.trim().slice(0,50),ratio});
  }
  return ruins;
 });assert.deepEqual(contraste,[],`contraste ${scene} ${width} ${theme}`);
 if(scene==='oab'){
  const sequencias=await root.evaluate(r=>{
   const card=window.ProcessosAcompanhamento.ligar(r);
   const fonte=chave=>({chave,sigla:'TJBA-1',nome:chave});
   const iniciais=['militancia','eproc','saj1','saj2','projudi'].map(fonte);
   card.atualizar({unidades:iniciais});
   // Os dois graus do PJe entram quando a Militância identifica o advogado.
   const fontes=[...iniciais];
   fontes.splice(1,0,fonte('pje1'),fonte('pje2'));
   card.atualizar({unidades:fontes});
   const ordem=()=>Array.from(r.querySelectorAll('.rede-node'),n=>n.dataset.fonte);
   const primeira=ordem();
   r.querySelector('[data-rede-proxima]').click();
   const segunda=ordem();
   r.querySelector('[data-rede-anterior]').click();
   return [primeira,segunda,ordem()];
  });
  const primeira=['militancia','pje1','pje2','eproc','saj1','saj2'];
  assert.deepEqual(sequencias,[primeira,['projudi'],primeira],'Ordem de navegação da OAB na Bahia ao incluir o PJe e trocar de página');
 }
 // Fonte nova não vira HTML; links de ação só navegam em /app da mesma origem.
 await root.evaluate(r=>window.ProcessosAcompanhamento.ligar(r).atualizar({fontes:[{chave:'xss',nome:'<img src=x onerror=alert(1)>',estado:'erro'}],acoes:[{rotulo:'ruim',href:'javascript:alert(1)'},{rotulo:'externo',href:'https://example.com/'},{rotulo:'Ver acervo',href:'/app/processos/acervo'}]}));
 assert.equal(await root.locator('.rede-node img').count(),0);assert.equal(await root.locator('[data-acomp-acoes] a').count(),1);
 await page.evaluate(()=>{for(const h of document.querySelectorAll('[data-processos-acompanhamento]'))window.ProcessosAcompanhamento.ligar(h).desligar()});
 report.push({scene,width,theme,errors,overflow:false});await page.close();
 console.log(scene,width,theme,'OK');
}
writeFileSync(out+'/validacao.json',JSON.stringify(report,null,2));
}finally{await browser.close()}
