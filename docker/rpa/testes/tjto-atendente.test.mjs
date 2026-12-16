import {test} from 'node:test';import assert from 'node:assert/strict';import{validar,criarDono,conectar,fecharAba,grausQueAtendem,buscarComReentrada,tarefasDoCiclo}from'../ferramentas/tjto-atendente.mjs';
import {spawn,spawnSync} from 'node:child_process';import http from 'node:http';import {mkdtemp,readFile,writeFile} from 'node:fs/promises';
import {join} from 'node:path';import {tmpdir} from 'node:os';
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

// ---------------------------------------------------------------------------------------------
// Transporte CONSENTIDO (porte de 04/11/2026). Socket simulado, e não Chrome real, por um motivo
// de desenho: no canal consentido CADA conexão espera um clique humano em "Permitir", então um
// teste automático contra Chrome de verdade ficaria pendurado até o teto. O que estes testes
// fixam é o contrato de propriedade de aba — a parte que o incidente de 09/10/2026 cobrou.
// ---------------------------------------------------------------------------------------------
const perfilFalso=async(nome)=>{
 const dir=await mkdtemp(join(tmpdir(),nome));
 await writeFile(join(dir,'DevToolsActivePort'),'9222\n/devtools/browser/teste\n');
 return dir;
};
/** Chrome de mentira pelo websocket do browser. `alvos` é mutável: o teste encena o Chrome. */
const comSocketFalso=async(alvos,corpo)=>{
 const enviados=[];let criadas=0;
 const original=globalThis.WebSocket;
 globalThis.WebSocket=class{
  constructor(url){this.url=url;this.readyState=1;queueMicrotask(()=>this.onopen?.());}
  send(json){
   const m=JSON.parse(json);enviados.push(m);let result={};
   if(m.method==='Target.getTargets')result={targetInfos:alvos.map(a=>({...a}))};
   if(m.method==='Target.createTarget'){const id='propria-'+(++criadas);alvos.push({type:'page',targetId:id,url:'about:blank'});result={targetId:id};}
   if(m.method==='Target.closeTarget'){const i=alvos.findIndex(a=>a.targetId===m.params.targetId);if(i>=0)alvos.splice(i,1);}
   if(m.method==='Target.attachToTarget')result={sessionId:'sessao-'+m.params.targetId};
   if(m.method==='Runtime.evaluate')result={result:{value:42}};
   queueMicrotask(()=>this.onmessage?.({data:JSON.stringify({id:m.id,result})}));
  }
  close(){this.readyState=3;this.onclose?.();}
 };
 try{return await corpo({enviados,alvos});}finally{globalThis.WebSocket=original;}
};
const idsFechados=enviados=>enviados.filter(m=>m.method==='Target.closeTarget').map(m=>m.params.targetId);
const idsAnexados=enviados=>enviados.filter(m=>m.method==='Target.attachToTarget').map(m=>m.params.targetId);

test('conecta pelo PERFIL, nunca pela porta: a API HTTP é 404 em Chrome sem a flag',async()=>{
 const perfil=await perfilFalso('tjto-conn-');
 await comSocketFalso([{type:'page',targetId:'humana',url:'https://eproc1.tjto.jus.br/'}],async()=>{
  const b=await conectar(perfil,{protocolTimeout:5000});
  assert.equal(b.isConnected(),true);
  // O endpoint veio do DevToolsActivePort do perfil, não de /json/version.
  await b.disconnect();
 });
});

test('aba própria: registrada ao abrir, fechada no fim, alheia intocada e NUNCA anexada',async()=>{
 const perfil=await perfilFalso('tjto-propria-');
 const registro=join(perfil,'abas.json');
 await comSocketFalso([{type:'page',targetId:'humana',url:'https://eproc1.tjto.jus.br/'}],async({enviados,alvos})=>{
  const dono=await criarDono(registro);
  const b=await conectar(perfil,{protocolTimeout:5000});
  const q=await dono.abrir(b);
  assert.deepEqual(JSON.parse(await readFile(registro,'utf8')),[q.targetId]);
  assert.ok(alvos.some(a=>a.targetId===q.targetId),'aba própria não entrou no Chrome');
  assert.equal(await dono.fechar(b,q),true);
  assert.deepEqual(idsFechados(enviados),[q.targetId]);
  assert.ok(alvos.some(a=>a.targetId==='humana'),'fechou aba alheia');
  assert.deepEqual(JSON.parse(await readFile(registro,'utf8')),[]);
  // A proteção do incidente de 09/10 passou a ser estrutural: só o alvo que abrimos é anexado.
  assert.deepEqual(idsAnexados(enviados),[q.targetId]);
  await b.disconnect();
 });
});

test('aba de manutenção de sessão nasce em segundo plano; a de consulta continua na frente',async()=>{
 // 22/11/2026: a manutenção abria aba na FRENTE a cada 2 min, por grau, e no Xvfb sem placa o
 // desenho da página é CPU do processo de vídeo do Chrome (12% de 1 núcleo, pico 92%). Aba de
 // fundo não é desenhada. A de consulta e a de relogin seguem na frente: o desafio do relogin
 // pelo certificado exige a aba visível.
 const perfil=await perfilFalso('tjto-fundo-');
 const registro=join(perfil,'abas.json');
 await comSocketFalso([{type:'page',targetId:'humana',url:'https://eproc1.tjto.jus.br/'}],async({enviados})=>{
  const dono=await criarDono(registro);
  const b=await conectar(perfil,{protocolTimeout:5000});
  const consulta=await dono.abrir(b);
  const manutencao=await dono.abrir(b,{segundoPlano:true});
  const criacoes=enviados.filter(m=>m.method==='Target.createTarget').map(m=>m.params);
  assert.equal(criacoes.length,2);
  assert.equal(criacoes[0].background,undefined,'aba de consulta foi para o fundo');
  assert.equal(criacoes[1].background,true,'aba de manutenção nasceu na frente');
  assert.equal(await dono.fechar(b,consulta),true);
  assert.equal(await dono.fechar(b,manutencao),true);
  await b.disconnect();
 });
});

test('nunca fecha a última aba: abre about:blank antes, e o Chrome continua de pé',async()=>{
 const perfil=await perfilFalso('tjto-ultima-');
 const registro=join(perfil,'abas.json');
 await comSocketFalso([],async({enviados,alvos})=>{
  const dono=await criarDono(registro);
  const b=await conectar(perfil,{protocolTimeout:5000});
  const q=await dono.abrir(b);
  assert.deepEqual(alvos.map(a=>a.targetId),[q.targetId],'nossa aba precisa ser a única');
  assert.equal(await dono.fechar(b,q),true);
  // Sobrou uma página (a em branco) e o Chrome nunca recebeu Browser.close.
  assert.equal(alvos.filter(a=>a.type==='page').length,1);
  assert.notEqual(alvos[0].targetId,q.targetId,'nossa aba ficou aberta');
  assert.equal(enviados.some(m=>m.method==='Browser.close'),false);
  assert.deepEqual(JSON.parse(await readFile(registro,'utf8')),[]);
  await b.disconnect();
 });
});

test('partida fecha as órfãs do registro e só elas; id que já sumiu conta como fechado',async()=>{
 const perfil=await perfilFalso('tjto-orfas-');
 const registro=join(perfil,'abas.json');
 await writeFile(registro,JSON.stringify(['orfa','ID-QUE-NAO-EXISTE']));
 await comSocketFalso([
  {type:'page',targetId:'humana',url:'https://eproc1.tjto.jus.br/'},
  {type:'page',targetId:'orfa',url:'about:blank'},
 ],async({enviados,alvos})=>{
  const dono=await criarDono(registro);
  const b=await conectar(perfil,{protocolTimeout:5000});
  assert.equal(await dono.fecharTodas(b),true);
  assert.deepEqual(idsFechados(enviados),['orfa']);
  assert.ok(alvos.some(a=>a.targetId==='humana'),'fechou aba alheia');
  assert.deepEqual(JSON.parse(await readFile(registro,'utf8')),[]);
  await b.disconnect();
 });
});

test('fecharAba devolve false sem derrubar o laço quando o CDP recusa',async()=>{
 const b={async fecharAlvo(){throw Object.assign(Error('Conexão CDP encerrada.'),{code:'CDP_FECHADA'});},async newPage(){throw Error('nao deveria abrir aba');}};
 assert.equal(await fecharAba(b,'qualquer'),false);
});

// ---------------------------------------------------------------------------------------------
// Controle do incidente de 2026-10-09, e a razão do porte: em Chrome descartável COM a porta de
// automação, aba alheia com iframe de outro site (OOPIF) cujo renderer está parado (SIGSTOP)
// mata o puppeteer. É por isso que o atendente saiu do `puppeteer.connect`.
// Rodar na imagem do RPA (tem google-chrome); fora dela, pula.
// ---------------------------------------------------------------------------------------------
const semChrome=spawnSync('google-chrome',['--version']).status!==0&&'sem google-chrome';
const dormir=ms=>new Promise(r=>setTimeout(r,ms));
const renderers=async()=>{const s=new Set();const {readdir}=await import('node:fs/promises');for(const p of await readdir('/proc')){if(!/^\d+$/.test(p))continue;try{const c=await readFile(`/proc/${p}/cmdline`,'utf8');if(c.includes('--type=renderer')&&!c.includes('--extension-process'))s.add(p);}catch{}}return s;};
async function chromeComAbaCongelada(){
 // O iframe nasce 1 s depois da página: o renderer que aparece nesse intervalo é o dele.
 const srv=http.createServer((q,r)=>r.end(q.url==='/filho'?'<p>filho</p>':`<title>alheia</title><script>setTimeout(()=>{const f=document.createElement('iframe');f.src='http://localhost:${srv.address().port}/filho';document.body.append(f);},1000)</script>`));
 await new Promise(r=>srv.listen(0,'0.0.0.0',r));
 const dir=await mkdtemp('/tmp/tjto-teste-');
 const c=spawn('google-chrome',['--headless=new','--no-sandbox','--disable-dev-shm-usage','--no-first-run','--no-default-browser-check','--disable-features=SpareRendererForSitePerProcess','--remote-debugging-port=0',`--user-data-dir=${dir}`,'about:blank'],{stdio:'ignore'});
 let porta;for(let i=0;i<75&&!porta;i++){await dormir(200);try{porta=(await readFile(dir+'/DevToolsActivePort','utf8')).split('\n')[0];}catch{}}
 const json=async(c,m='GET')=>(await fetch(`http://127.0.0.1:${porta}${c}`,{method:m,signal:AbortSignal.timeout(5000)})).json();
 await json(`/json/new?http://127.0.0.1:${srv.address().port}/alheia`,'PUT');
 await dormir(600);const antes=await renderers();await dormir(1800);
 const parados=[...await renderers()].filter(p=>!antes.has(p));for(const p of parados)process.kill(Number(p),'SIGSTOP');
 return{porta,dir,encerrar(){for(const p of parados){try{process.kill(Number(p),'SIGCONT');}catch{}}c.kill('SIGKILL');srv.close();}};
}

test('controle: puppeteer.connect anexa à aba alheia e o iframe congelado MATA o processo',{skip:semChrome},async()=>{
 const ch=await chromeComAbaCongelada();
 try{
  const codigo=`import puppeteer from 'puppeteer-core';const b=await puppeteer.connect({browserURL:'http://127.0.0.1:${ch.porta}',defaultViewport:null,protocolTimeout:3000});await b.pages();await new Promise(r=>setTimeout(r,6000));console.log('sobreviveu');`;
  const filho=spawn(process.execPath,['--input-type=module','-e',codigo],{cwd:new URL('..',import.meta.url).pathname});
  let saida='';filho.stdout.on('data',d=>saida+=d);filho.stderr.on('data',d=>saida+=d);
  const status=await new Promise(r=>filho.on('exit',r));
  assert.notEqual(status,0);assert.match(saida,/Network\.enable timed out/);assert.doesNotMatch(saida,/sobreviveu/);
 }finally{ch.encerrar();}
});

test('perfil do Chrome vem do ambiente, com o caminho atual como padrão',async()=>{
 // Dar ao TJTO um Chrome próprio (sem a porta de automação) exige trocar o perfil sem reescrever
 // código. Caminho relativo é recusado: o atendente lê DevToolsActivePort de dentro dele.
 const {perfilDoAmbiente}=await import('../ferramentas/tjto-atendente.mjs');
 assert.equal(perfilDoAmbiente({}),'/estado/chromes/eproc-processos/perfil');
 assert.equal(perfilDoAmbiente({TJTO_PERFIL:'/estado/chromes/tjto-humano/perfil'}),'/estado/chromes/tjto-humano/perfil');
 assert.throws(()=>perfilDoAmbiente({TJTO_PERFIL:'relativo/perfil'}),/TJTO_PERFIL/);
 assert.throws(()=>perfilDoAmbiente({TJTO_PERFIL:''}),/TJTO_PERFIL/);
});

test('PAGINA (certidões, 23/11/2026) aceita só caminhos do emissor, GET/POST e campos de texto',()=>{
 // O emissor `acao=cj_online` passou a exigir login gov.br; a aba logada busca a página, e a
 // allowlist impede que a ação vire um navegador genérico dentro da sessão do tribunal.
 const id='0123abcd-0123-0123-0123-0123456789ab';
 const pagina=(caminho,extra={})=>validar({id,grau:1,acao:'PAGINA',metodo:'GET',caminho,campos:{},...extra});
 for(const c of['externo_controlador.php?acao=cj_online','externo_controlador.php?acao=cj_online&acao_origem=&acao_retorno=cj_online',
  'externo_controlador.php?acao=cj_online_off&acao_origem=&acao_retorno=cj_online_off','externo_controlador.php?acao=cj&acao_origem=&acao_retorno=cj',
  'externo_controlador.php?acao=visualizar_pdf_certidao_judicial&idCertidao=965df408&hash=0123456789abcdef0123456789abcdef'])assert.doesNotThrow(()=>pagina(c),c);
 for(const c of['https://eproc1.tjto.jus.br/eprocV2_prod_1grau/externo_controlador.php?acao=cj_online','externo_controlador.php?acao=usuario_logar',
  '../externo_controlador.php?acao=cj_online','externo_controlador.php?acao=cj_online#x','externo_controlador.php?acao=cj_onlinex',
  'externo_controlador.php?acao=cj_online&x=http://evil'])assert.throws(()=>pagina(c),undefined,c);
 assert.throws(()=>pagina('externo_controlador.php?acao=cj_online',{metodo:'DELETE'}));
 assert.throws(()=>pagina('externo_controlador.php?acao=cj_online',{metodo:'POST',campos:{txtCpfCnpj:{x:1}}}));
 assert.doesNotThrow(()=>pagina('externo_controlador.php?acao=cj_online',{metodo:'POST',campos:{txtCpfCnpj:'63112970000107',competencia:'2'}}));
});

test('PAGINA aceita teto próprio entre 30 e 170 s, e só inteiro',()=>{
 // O emissor é lento (envio do 2º grau e PDF do 1º passaram de 75 s em 23/11/2026); o teto da ação é
 // do pedido, e não pode virar um bloqueio sem fim do laço do atendente.
 const id='0123abcd-0123-0123-0123-0123456789ab';
 const p=teto_s=>validar({id,grau:2,acao:'PAGINA',metodo:'GET',caminho:'externo_controlador.php?acao=cj_online',campos:{},teto_s});
 for(const t of[undefined,30,85,170])assert.doesNotThrow(()=>p(t),String(t));
 for(const t of[29,171,600,1.5,'90'])assert.throws(()=>p(t),undefined,String(t));
});
test('GARANTIR pede só id e grau válidos',()=>{
 const id='11111111-1111-4111-8111-111111111111';
 assert.equal(validar({id,grau:2,acao:'GARANTIR'}).grau,2);
 assert.throws(()=>validar({id,grau:3,acao:'GARANTIR'}));
});
test('sessão caída ainda atende quando o relogin sob demanda pode rodar',()=>{
 // 15/12/2026: manter a sessão o dia todo gastava o limite diário sem nenhum pedido.
 const caidas={1:false,2:false};
 assert.deepEqual(grausQueAtendem(caidas,{pode:true}),{1:true,2:true});
 assert.deepEqual(grausQueAtendem(caidas,{pode:false,motivo:'INTERVALO_MINIMO'}),{1:true,2:true});
 assert.deepEqual(grausQueAtendem(caidas,{pode:false,motivo:'LIMITE_DIARIO'}),{1:false,2:false});
 assert.deepEqual(grausQueAtendem({1:true,2:false},{pode:false,motivo:'TETO_DE_GASTO'}),{1:true,2:false});
 assert.deepEqual(grausQueAtendem(caidas,null),{1:false,2:false});
});
test('envio que cai no login reentra e reenvia; resposta do emissor nunca é repetida',async()=>{
 // 16/12/2026: o formulário abria logado e o POST seguinte voltava na tela de login, 2 de 4 vezes.
 const login={http:200,url:'https://eproc1.tjto.jus.br/x/externo_controlador.php?acao=tjto@md_tjto_logar_com_govbr/paginaLogin'};
 const bom={http:200,url:'https://eproc1.tjto.jus.br/x/externo_controlador.php?acao=cj_online_off'};
 const rodar=async fila=>{let buscas=0,reentradas=0;const r=await buscarComReentrada({buscar:async()=>{buscas++;return fila.shift();},reentrar:async()=>{reentradas++;}});return{r,buscas,reentradas};};
 assert.deepEqual(await rodar([login,bom]),{r:bom,buscas:2,reentradas:1});
 assert.deepEqual(await rodar([bom,login]),{r:bom,buscas:1,reentradas:0});
 assert.deepEqual(await rodar([login,login,login,bom]),{r:login,buscas:3,reentradas:2});
 const erro={http:500,url:bom.url};assert.deepEqual(await rodar([erro,bom]),{r:erro,buscas:1,reentradas:0});
});
test('sessão é conferida a cada 30 min e o batimento a cada minuto',()=>{
 // 16/12/2026: recarregar os dois graus a cada 2 min custava picos de 45 s de CPU sem pedido nenhum.
 const t0=10_000_000;
 assert.deepEqual(tarefasDoCiclo({agora:t0,conferidoEm:0,batidoEm:0}),{conferir:true,bater:true});
 assert.deepEqual(tarefasDoCiclo({agora:t0+59_000,conferidoEm:t0,batidoEm:t0}),{conferir:false,bater:false});
 assert.deepEqual(tarefasDoCiclo({agora:t0+61_000,conferidoEm:t0,batidoEm:t0}),{conferir:false,bater:true});
 assert.deepEqual(tarefasDoCiclo({agora:t0+1_801_000,conferidoEm:t0,batidoEm:t0+1_800_000}),{conferir:true,bater:true});
});
