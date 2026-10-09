import {test} from 'node:test';import assert from 'node:assert/strict';import{validar,criarDono,conectar,fecharAba}from'../ferramentas/tjto-atendente.mjs';
import puppeteer from 'puppeteer-core';import {spawn,spawnSync} from 'node:child_process';import http from 'node:http';import {mkdtemp,readFile,readdir,writeFile} from 'node:fs/promises';
const base={id:'01234567-89ab-cdef-0123-456789abcdef',grau:1,acao:'BUSCAR',documento:'29979036000140',pagina:1};
test('recusa graus ações documentos e páginas fora do contrato',()=>{for(const p of[{grau:3},{acao:'URL'},{documento:'http://localhost'},{pagina:0},{pagina:10001}])assert.throws(()=>validar({...base,...p}));assert.equal(validar(base).grau,1);});
const {ALVOS,classificar,linkBroker}=await import('../ferramentas/govbr-encadear.mjs');
test('TJTO reconhece sessão e broker medidos sem reconhecer login como autenticado',()=>{
 const url='https://eproc1.tjto.jus.br/eprocV2_prod_1grau/externo_controlador.php';
 assert.equal(classificar(ALVOS.tjto1,{url,html:'<input id="cpf"><p>Responsável Pela Consulta</p>'}),'AUTENTICADO');
 const html='<a href="https://idp.tjto.jus.br/connect/authorize?client_id=22766">ENTRAR</a>';
 assert.equal(classificar(ALVOS.tjto1,{url,html}),'BROKER');
 assert.equal(linkBroker(html,url),'https://idp.tjto.jus.br/connect/authorize?client_id=22766');
 assert.equal(linkBroker(html,'https://exemplo.invalid/'),null);
});

// Incidente de 2026-10-09 em Chrome descartável: aba alheia com iframe de outro site (OOPIF) cujo
// renderer está parado (SIGSTOP). Rodar na imagem do RPA (tem google-chrome); fora dela, pula.
const semChrome=spawnSync('google-chrome',['--version']).status!==0&&'sem google-chrome';
const dormir=ms=>new Promise(r=>setTimeout(r,ms));
const renderers=async()=>{const s=new Set();for(const p of await readdir('/proc')){if(!/^\d+$/.test(p))continue;try{const c=await readFile(`/proc/${p}/cmdline`,'utf8');if(c.includes('--type=renderer')&&!c.includes('--extension-process'))s.add(p);}catch{}}return s;};
async function chromeComAbaCongelada(){
 // O iframe nasce 1 s depois da página: o renderer que aparece nesse intervalo é o dele.
 // `/propria` traz iframe de um terceiro site (127.0.0.2), para não cair no renderer congelado.
 const srv=http.createServer((q,r)=>r.end(q.url==='/filho'?'<p>filho</p>':q.url==='/propria'?`<iframe src="http://127.0.0.2:${srv.address().port}/filho"></iframe>`:`<title>alheia</title><script>setTimeout(()=>{const f=document.createElement('iframe');f.src='http://localhost:${srv.address().port}/filho';document.body.append(f);},1000)</script>`));
 await new Promise(r=>srv.listen(0,'0.0.0.0',r));
 const dir=await mkdtemp('/tmp/tjto-teste-');
 const c=spawn('google-chrome',['--headless=new','--no-sandbox','--disable-dev-shm-usage','--no-first-run','--no-default-browser-check','--disable-features=SpareRendererForSitePerProcess','--remote-debugging-port=0',`--user-data-dir=${dir}`,'about:blank'],{stdio:'ignore'});
 let porta;for(let i=0;i<75&&!porta;i++){await dormir(200);try{porta=(await readFile(dir+'/DevToolsActivePort','utf8')).split('\n')[0];}catch{}}
 const json=async(c,m='GET')=>(await fetch(`http://127.0.0.1:${porta}${c}`,{method:m,signal:AbortSignal.timeout(5000)})).json();
 const alheia=await json(`/json/new?http://127.0.0.1:${srv.address().port}/alheia`,'PUT');
 await dormir(600);const antes=await renderers();await dormir(1800);
 const parados=[...await renderers()].filter(p=>!antes.has(p));for(const p of parados)process.kill(Number(p),'SIGSTOP');
 return{porta,dir,alheia,json,propria:`http://127.0.0.1:${srv.address().port}/propria`,
  vivo:async()=>{try{return (await fetch(`http://127.0.0.1:${porta}/json/version`,{signal:AbortSignal.timeout(3000)})).ok;}catch{return false;}},
  encerrar(){for(const p of parados){try{process.kill(Number(p),'SIGCONT');}catch{}}c.kill('SIGKILL');srv.close();}};
}
const rejeicoes=()=>{const l=[];const f=e=>l.push(String(e?.message??e));process.on('unhandledRejection',f);return{l,soltar:()=>process.off('unhandledRejection',f)};};

test('controle: connect sem filtro anexa à aba alheia e o iframe congelado MATA o processo',{skip:semChrome},async()=>{
 // Em processo filho: é a morte do atendente de 2026-10-09, mesma pilha (FrameManager → Network.enable).
 const ch=await chromeComAbaCongelada();
 try{
  const codigo=`import puppeteer from 'puppeteer-core';const b=await puppeteer.connect({browserURL:'http://127.0.0.1:${ch.porta}',defaultViewport:null,protocolTimeout:3000});await b.pages();await new Promise(r=>setTimeout(r,6000));console.log('sobreviveu');`;
  const filho=spawn(process.execPath,['--input-type=module','-e',codigo],{cwd:new URL('..',import.meta.url).pathname});
  let saida='';filho.stdout.on('data',d=>saida+=d);filho.stderr.on('data',d=>saida+=d);
  const status=await new Promise(r=>filho.on('exit',r));
  assert.notEqual(status,0);assert.match(saida,/Network\.enable timed out/);assert.doesNotMatch(saida,/sobreviveu/);
 }finally{ch.encerrar();}
});

test('conectar não anexa à aba alheia congelada e não deixa rejeição sem dono',{skip:semChrome},async()=>{
 const ch=await chromeComAbaCongelada();const r=rejeicoes();
 try{
  const dono=await criarDono(ch.dir+'/abas.json');
  const b=await conectar(ch.porta,dono,{protocolTimeout:3000});
  await b.pages();await dormir(4500);
  assert.ok(!b.targets().some(t=>/alheia|filho/.test(t.url())),'anexou a alvo alheio');
  assert.deepEqual(r.l,[]);
  b.disconnect();
 }finally{r.soltar();ch.encerrar();}
});

test('aba própria: registrada ao abrir, enxerga o próprio iframe, fechada por HTTP no fim, alheia intocada',{skip:semChrome},async()=>{
 const ch=await chromeComAbaCongelada();
 try{
  const registro=ch.dir+'/abas.json';const dono=await criarDono(registro);
  const b=await conectar(ch.porta,dono,{protocolTimeout:3000});
  const q=await dono.abrir(b);const id=q.target()._targetId;
  assert.deepEqual(JSON.parse(await readFile(registro,'utf8')),[id]);
  assert.ok((await ch.json('/json/list')).some(t=>t.id===id));
  // O sitekey do PREPARAR sai de `q.frames()`: o iframe (OOPIF) da aba própria precisa passar no filtro.
  await q.goto(ch.propria,{waitUntil:'load',timeout:10000});
  for(let i=0;i<20&&!q.frames().some(f=>f.url().includes('127.0.0.2'));i++)await dormir(250);
  assert.ok(q.frames().some(f=>f.url().includes('127.0.0.2')),'iframe da aba própria sumiu');
  assert.equal(await dono.fechar(ch.porta,q),true);
  const lista=await ch.json('/json/list');
  assert.ok(!lista.some(t=>t.id===id),'aba própria ficou aberta');
  assert.ok(lista.some(t=>t.id===ch.alheia.id),'fechou aba alheia');
  assert.deepEqual(JSON.parse(await readFile(registro,'utf8')),[]);
  b.disconnect();
 }finally{ch.encerrar();}
});

test('nunca fecha a última aba: abre about:blank antes, e o Chrome continua de pé',{skip:semChrome},async()=>{
 const ch=await chromeComAbaCongelada();
 try{
  const dono=await criarDono(ch.dir+'/abas.json');const b=await conectar(ch.porta,dono,{protocolTimeout:3000});
  const q=await dono.abrir(b);const id=q.target()._targetId;
  for(const t of await ch.json('/json/list'))if(t.type==='page'&&t.id!==id)assert.equal(await fecharAba(ch.porta,t.id),true);
  await dormir(500);assert.deepEqual((await ch.json('/json/list')).filter(t=>t.type==='page').map(t=>t.id),[id]);
  assert.equal(await dono.fechar(ch.porta,q),true);await dormir(1000);
  assert.ok(await ch.vivo(),'Chrome encerrou ao fechar a última aba');
  const paginas=(await ch.json('/json/list')).filter(t=>t.type==='page');
  assert.deepEqual(paginas.map(t=>t.url),['about:blank']);
  b.disconnect();
 }finally{ch.encerrar();}
});

test('partida fecha as órfãs do registro e só elas',{skip:semChrome},async()=>{
 const ch=await chromeComAbaCongelada();
 try{
  const orfa=await ch.json('/json/new?about:blank','PUT');const registro=ch.dir+'/abas.json';
  await writeFile(registro,JSON.stringify([orfa.id,'ID-QUE-NAO-EXISTE']));
  const dono=await criarDono(registro);
  assert.equal(await dono.fecharTodas(ch.porta),true);
  const lista=await ch.json('/json/list');
  assert.ok(!lista.some(t=>t.id===orfa.id),'órfã ficou aberta');
  assert.ok(lista.some(t=>t.id===ch.alheia.id),'fechou aba alheia');
  assert.deepEqual(JSON.parse(await readFile(registro,'utf8')),[]);
 }finally{ch.encerrar();}
});
