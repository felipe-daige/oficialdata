/** TJTO: sessão gov.br existente. Nunca encerra o Chrome; cookies ficam no navegador.
 *
 * 🔴 Portado para o CDP CONSENTIDO em 04/11/2026. Antes falava com o Chrome por
 * `puppeteer.connect({browserURL})` + `/json/*`, e as duas coisas exigem
 * `--remote-debugging-port` aberta — que é exatamente o que o gov.br recusa no login humano
 * (medido por contraste: `:92` e `:90` com a porta falhavam, `:93` e `:94` sem ela passavam).
 * Com a porta, a sessão do `:92` não podia ser renovada por ninguém; o atendente era o motivo
 * de a porta continuar lá. Agora conecta por `cdp-cru` → `browserWsPerfil`, lendo o endpoint
 * WebSocket do `DevToolsActivePort` do perfil. Ver docs/plataforma/rpa/README.md.
 *
 * Só toca abas PRÓPRIAS (incidente de 2026-10-09). Uma ficha presa em "carregando" manteve o GPU
 * process do Chrome confiável em 2 núcleos por 9 h; quando o renderer parou de responder, um iframe
 * derrubou o atendente com `Network.enable timed out` — rejeição sem dono dentro do puppeteer — e as
 * abas dele ficaram órfãs. Daí:
 * - **o filtro de alvos deixou de ser necessário**: o canal cru só anexa ao `targetId` que ele
 *   abriu, então não anexar em aba alheia (nem no iframe dela) passou a ser estrutural;
 * - toda aba aberta aqui fecha no `finally` (sucesso, erro, teto); a reservada pelo PREPARAR fecha
 *   no BUSCAR ou ao vencer a reserva;
 * - fechamento por `Target.closeTarget`, comando de BROWSER — funciona com o renderer congelado,
 *   que era a propriedade pela qual o `/json/close` havia sido escolhido — e nunca da última aba,
 *   que fecharia o Chrome do login confiável;
 * - ids das abas vão para um registro em disco: a partida seguinte fecha as órfãs de um processo
 *   morto, que não têm handle de página;
 * - rejeição sem dono não mata o processo: a conexão vira suspeita e o laço reconecta limpando as abas.
 *
 * 🔴 Custo novo do caminho consentido: CADA conexão pede um clique humano em "Permitir". Por isso a
 * reconexão por falha de consentimento espera 5 min, não 30 s — reconectar em laço curto viraria uma
 * fila de diálogos na tela do operador, e nenhum deles seria clicado. */
import {mkdir,readFile,readdir,writeFile,rename,rm,stat} from 'node:fs/promises';
import {join} from 'node:path';
import {conectar as conectarCru} from './cdp-cru.mjs';
import {avaliarFuncao,buscarNaPagina,esperarCondicao,esperarSeletor,existeSeletor,iframesSrc} from './cdp-espera.mjs';
const raiz='/dados/app/private/rpa/tjto';
/** Perfil do Chrome por ambiente. Existe para o TJTO poder ter navegador PRÓPRIO, sem a porta de
 * automação, sem reescrever código: o `:92` precisa manter a flag enquanto o `sigef-atendente`
 * depender da API HTTP. Vazio ou relativo é erro, não default silencioso — o atendente lê o
 * `DevToolsActivePort` de dentro desse diretório, e errar o caminho viraria `SEM_CHROME` sem causa
 * visível. Preferir um caminho no volume `/estado`: perfil em `/tmp` não sobrevive a restart. */
export function perfilDoAmbiente(env=process.env){
 if(!Object.hasOwn(env,'TJTO_PERFIL')||env.TJTO_PERFIL===undefined)return '/estado/chromes/eproc-processos/perfil';
 const p=env.TJTO_PERFIL;
 if(typeof p!=='string'||!p.startsWith('/'))throw Error('TJTO_PERFIL precisa ser caminho absoluto');
 return p;
}
const perfil=perfilDoAmbiente();
const REGISTRO='/tmp/tjto-atendente-abas.json';
// O BUSCAR roda um fetch de até 60 s dentro do `avaliar`: o teto do protocolo fica acima dele.
export const PROTOCOLO=75000;
// O Laravel (`TjtoTransporte`) desiste da resposta em 90 s: pedido que passa disso não serve a ninguém.
const TETO=90000,RESERVA=300000;
// Reconexão comum: a desconexão solta rejeições e não pode virar laço. Consentimento: 5 min,
// porque cada tentativa custa um diálogo na tela de um humano.
const ESPERA_RECONEXAO=30000,ESPERA_CONSENTIMENTO=300000;
const atomico=async(p,d)=>{await writeFile(p+'.tmp',JSON.stringify(d),{mode:0o600});await rename(p+'.tmp',p);};
// Fechar a aba no teto derruba o `goto`/`avaliar` em voo; o `race` já segura a rejeição tardia.
const comTeto=(promessa,ms,motivo)=>Promise.race([promessa,new Promise((_,n)=>{setTimeout(()=>n(Error(motivo)),ms).unref?.();})]);
const dormir=ms=>new Promise(r=>setTimeout(r,ms));
/** PAGINA (23/11/2026): o emissor de certidões `acao=cj_online` passou a exigir login gov.br, e a
 * aba logada busca a página para o `TjtoCertidoesProvider`. A allowlist é o contrato inteiro: só
 * o emissor, a consulta local, o verificador e o PDF, relativos à base do grau, sem host nem `#`.
 * Fora dela a ação viraria um navegador genérico dentro da sessão do tribunal. */
export const CAMINHO_CERTIDAO=/^externo_controlador\.php\?acao=(?:cj_online|cj_online_off|cj|visualizar_pdf_certidao_judicial)(?:&[A-Za-z_]+=[A-Za-z0-9_]*)*$/;
/** Relogin só sob demanda (15/12/2026): manter o gov.br vivo o dia todo gastava o limite diário do
 * freio sem nenhum pedido. `graus` publica quem ATENDE agora: sessão viva, ou caída com o relogin
 * liberado. No intervalo mínimo o pedido vira pendência e tenta depois, então ainda atende; no limite
 * diário e no teto de gasto, não. A sessão em si sai em `sessoes`. */
export const grausQueAtendem=(sessoes,freio)=>{
 const demanda=!!freio&&(freio.pode===true||freio.motivo==='INTERVALO_MINIMO');
 return Object.fromEntries([1,2].map(g=>[g,sessoes[g]===true||demanda]));
};
/** Quem garante a sessão é o pedido (GARANTIR) e o ping não estende o gov.br: conferir os dois graus sem
 * pedido só informa `sessoes`. O batimento vai à parte, dentro dos 180 s que o Laravel exige. */
export const tarefasDoCiclo=({agora,conferidoEm,batidoEm})=>{
 const conferir=agora-conferidoEm>30*60000;
 return{conferir,bater:conferir||agora-batidoEm>60000};
};
/** Cair na tela de login quer dizer que o tribunal NÃO processou o pedido: reentrar e reenviar é seguro.
 * Qualquer outra resposta, erro inclusive, volta como veio: o envio pode ter emitido. */
export const buscarComReentrada=async({buscar,reentrar,tentativas=3})=>{
 for(let i=1;;i++){const r=await buscar();if(!/logar_com_govbr/.test(r?.url??'')||i>=tentativas)return r;await reentrar(i);}
};
export function validar(p){
 if(!/^[a-f0-9-]{36}$/.test(p?.id??'')||![1,2].includes(p.grau)||!['PREPARAR','BUSCAR','FICHA','PAGINA','GARANTIR'].includes(p.acao))throw Error('pedido inválido');
 if(p.acao==='PAGINA'){
  if(!['GET','POST'].includes(p.metodo)||!CAMINHO_CERTIDAO.test(p.caminho??''))throw Error('página fora do emissor de certidões');
  const c=p.campos??{};
  if(typeof c!=='object'||c===null||(Array.isArray(c)&&c.length)||Object.keys(c).length>20||Object.values(c).some(v=>typeof v!=='string'||v.length>300))throw Error('campos inválidos');

  if(p.teto_s!==undefined&&(!Number.isInteger(p.teto_s)||p.teto_s<30||p.teto_s>170))throw Error('teto inválido');
 }
 if(p.acao==='BUSCAR'&&(!Number.isInteger(p.pagina)||p.pagina<1||p.pagina>10000))throw Error('página inválida');
 if(p.acao==='BUSCAR'&&!/^(\d{11}|\d{14})$/.test(p.documento??''))throw Error('documento inválido');
 if(p.acao==='FICHA'&&!/^\d{20}$/.test(p.processo??''))throw Error('processo inválido');
 return p;
}
/** Fecha uma aba pelo id sem passar pelo renderer, e nunca a última página — `fecharAlvo` recusa
 * essa com `ULTIMA_PAGINA`, porque fechá-la encerraria o Chrome. Alvo que já sumiu conta como
 * fechado: entre listar e fechar, a órfã pode ter ido embora sozinha. */
export async function fecharAba(browser,id){
 try{return await browser.fecharAlvo(id);}
 catch(e){
  if(e?.code!=='ULTIMA_PAGINA')return false;
  // Nossa aba é a última: fechá-la encerraria o Chrome do login confiável. Abrir `about:blank`
  // antes devolve o Chrome de pé e ainda nos livra da aba — era o que o `/json/new` fazia.
  try{const nova=await browser.newPage();await nova.soltar();return await browser.fecharAlvo(id);}
  catch{return false;}
 }
}
/** Dono das abas. O registro em disco existe para as órfãs de um processo morto: sem ele, uma aba
 * aberta por uma execução anterior ficaria no Chrome do humano para sempre, sem handle. */
export async function criarDono(registro=REGISTRO){
 const ids=new Set();
 try{for(const id of JSON.parse(await readFile(registro,'utf8')))ids.add(id);}catch{}
 const gravar=()=>atomico(registro,[...ids]);
 return{ids,
  async abrir(b,opcoes){const q=await b.newPage(opcoes);ids.add(q.targetId);await gravar();return q;},
  async fechar(b,q){const id=q?.targetId;if(!id||!ids.has(id))return true;if(!await fecharAba(b,id))return false;ids.delete(id);await gravar();return true;},
  async fecharTodas(b){for(const id of[...ids])if(await fecharAba(b,id))ids.delete(id);await gravar();return ids.size===0;},
 };
}
/** Uma conexão consentida por processo: o clique humano vale para ela, não para cada aba. */
export const conectar=(perfilChrome=perfil,{protocolTimeout=PROTOCOLO}={})=>
 comTeto(conectarCru({browserWsPerfil:perfilChrome,tetoMs:protocolTimeout}),ESPERA_CONSENTIMENTO+30000,'conexão travou');
const entrada=g=>`https://eproc${g}.tjto.jus.br/eprocV2_prod_${g}grau/externo_controlador.php?acao=tjto@md_tjto_consulta_publica/listar`;
const ficha=(g,n,s)=>`https://eproc${g}.tjto.jus.br/consulta_publica/${g}G/processo/${n}/${s}`;
const baseCertidao=g=>`https://eproc${g}.tjto.jus.br/eprocV2_prod_${g}grau/`;
const desligar=async b=>{try{await b?.disconnect();}catch{}};
const registrar=(tipo,e,p)=>console.error(JSON.stringify({ts:new Date().toISOString(),acao:p?.acao,grau:p?.grau,tipo,etapa:String(e?.message??e).replace(/https?:[^ ]+/g,'[url]').slice(0,160)}));
/** Falha de consentimento se parece com falha de conexão, mas o conserto é humano e lento. */
const pedeConsentimento=e=>/consentimento|CDP indispon/i.test(String(e?.message??e));
export async function executar(){
 for(const d of ['pedidos','respostas'])await mkdir(join(raiz,d),{recursive:true,mode:0o700});
 const dono=await criarDono();const reservas=new Map();
 let b,suspeita=false,parar=false,conferidoEm=0,batidoEm=0,reconexao=0,esperaReconexao=ESPERA_RECONEXAO;
 process.once('SIGTERM',()=>{parar=true;});process.once('SIGINT',()=>{parar=true;});
 process.on('unhandledRejection',e=>{registrar('rejeicao_sem_dono',e);suspeita=true;});
 const ocupado=g=>{const r=reservas.get(g);return !!r&&Date.now()-r.ts<RESERVA;};
 // Chrome que não deixa fechar a aba está em apuros: o id fica no registro e a conexão é refeita.
 const fechar=async q=>{if(!await dono.fechar(b,q)){registrar('aba_nao_fechou','CDP do Chrome sem resposta');suspeita=true;}};
 const liberar=async g=>{const r=reservas.get(g);reservas.delete(g);if(r)await fechar(r.q);};
 const comAba=async(fn,motivo,opcoes)=>{const q=await dono.abrir(b,opcoes);try{return await comTeto(fn(q),TETO,motivo);}finally{await fechar(q);}};
 // Manutenção de sessão em aba de FUNDO: o Chrome não desenha, e no Xvfb desenho é CPU (22/11/2026,
 // 12% de 1 núcleo na frente). Consulta e relogin seguem na frente (o desafio do relogin exige aba visível).
 const manter=g=>comAba(q=>preparar(q,g),'keep-alive travou',{segundoPlano:true});
 const preparar=async(q,g)=>{
 await q.goto(entrada(g),{timeout:45000});
 // A aplicação pode expirar apesar de ping. Reentrada somente pelo broker TJTO medido.
 if(!await existeSeletor(q,'#cpf')){
  const href=await q.avaliar('document.querySelector(\'a[href^="https://idp.tjto.jus.br/connect/authorize"]\')?.href ?? null');
  if(href)await q.goto(String(href),{timeout:45000});
 }
 if(new URL(q.url()).hostname!==`eproc${g}.tjto.jus.br`)throw Error('login humano necessário');
 await esperarSeletor(q,'#cpf',{timeout:10000});
 };
 // Relogin sem humano (Felipe, 17/11/2026), ligado por RPA_RELOGIN_AUTOMATICO=1: quando o grau cai
 // em "login humano necessário", segue o broker do tribunal até o Login Único e entra pelo
 // certificado, com o desafio resolvido na aba (`govbr-relogar-certificado.mjs`; freio e teto de
 // gasto no livro compartilhado). Fora do teto de 90 s dos pedidos: pode levar minutos.
 // Desde 15/12/2026 só um pedido (GARANTIR) reloga; o keep-alive segue, sem captcha.
 let relogin=null,lerFreio=async()=>null;const sessoes={1:false,2:false};
 if(process.env.RPA_RELOGIN_AUTOMATICO==='1'&&process.env.TWOCAPTCHA_KEY){
  const{criarReloginComFreio,freioRelogin,TETO_MENSAL_BRL}=await import('./govbr-relogar-certificado.mjs');
  relogin=criarReloginComFreio({dir:'/estado/govbr-manter',chave2c:process.env.TWOCAPTCHA_KEY,grupo:'tjto'});
  lerFreio=async()=>{const t=await readFile('/estado/govbr-manter/relogin-livro.jsonl','utf8').catch(()=>'');
   return freioRelogin(t.split('\n').filter(Boolean).map(l=>JSON.parse(l)),Date.now(),{tetoBrl:Number(process.env.RPA_RELOGIN_TETO_BRL)||TETO_MENSAL_BRL,grupo:'tjto'});};
 }
 const publicar=async()=>atomico(join(raiz,'status.json'),{ts:new Date().toISOString(),graus:grausQueAtendem(sessoes,await lerFreio().catch(()=>null)),sessoes});
 const relogarGrau=async g=>{const q=await dono.abrir(b);try{return await comTeto((async()=>{
  const host=async()=>{try{return new URL(String(await q.avaliar('location.href'))).hostname;}catch{return '';}};
  await q.goto(entrada(g),{timeout:45000});
  if(await existeSeletor(q,'#cpf'))return{ok:true,motivo:'grau já autenticado'};
  const href=await q.avaliar('document.querySelector(\'a[href^="https://idp.tjto.jus.br/connect/authorize"]\')?.href ?? null');
  if(href)await q.goto(String(href),{timeout:45000});
  let h='';
  for(let i=0;i<15;i++){
   await dormir(2000);h=await host();
   if(h===`eproc${g}.tjto.jus.br`)return{ok:true,motivo:'SSO do tribunal ainda vivo'};
   if(h==='sso.acesso.gov.br')break;
   // O IdP do tribunal pode parar numa tela própria com a opção gov.br (não medido até 17/11/2026).
   if(h==='idp.tjto.jus.br'&&i%3===2)await q.avaliar("(()=>{const e=[...document.querySelectorAll('a,button')].find(e=>/gov\\.br/i.test((e.href||'')+' '+(e.innerText||'')));if(e)e.click();return !!e})()").catch(()=>undefined);
  }
  if(h!=='sso.acesso.gov.br')return{ok:false,motivo:`não chegou ao Login Único (parou em ${h||'?'})`};
  const r=await relogin(q,`tjto-${g}`,b);
  if(!r.ok)return r;
  for(let i=0;i<20&&(h=await host())!==`eproc${g}.tjto.jus.br`;i++)await dormir(1500);
  return{...r,ok:h===`eproc${g}.tjto.jus.br`,motivo:h===`eproc${g}.tjto.jus.br`?r.motivo:`gov.br aceitou, mas a cadeia parou em ${h||'?'}`};
 })(),600000,'relogin travou');}finally{await fechar(q);}};
 // Batimento só enquanto o relogin roda (até 10 min, limite do `relogarGrau`): sem ele o Laravel dá
 // o atendente por morto no meio do próprio pedido.
 const garantir=async g=>{
  if(ocupado(g))return{sessao:true,relogin:false};
  try{await manter(g);sessoes[g]=true;return{sessao:true,relogin:false};}
  catch(e){sessoes[g]=false;if(!relogin||!/login humano/.test(String(e?.message)))throw e;}
  const bate=setInterval(()=>{publicar().catch(()=>undefined);},30000);
  try{
   const r=await relogarGrau(g);
   console.error(JSON.stringify({ts:new Date().toISOString(),grau:g,tipo:'relogin',ok:r.ok,rodadas:r.rodadas??0,custoBrl:r.custoEstimadoBrl??0,etapa:String(r.motivo??'').slice(0,160)}));
   if(!r.ok)throw Error('relogin não concluiu');
   await manter(g);sessoes[g]=true;return{sessao:true,relogin:true};
  }finally{clearInterval(bate);await publicar();}
 };
 const atender=async p=>{
 if(p.acao==='GARANTIR')return garantir(p.grau);
 if(p.acao==='PREPARAR'){
 if(ocupado(p.grau))throw Error('grau ocupado');
 await liberar(p.grau);const q=await dono.abrir(b);
 try{await comTeto((async()=>{
 await preparar(q,p.grau);
 await esperarCondicao(q,()=>document.readyState==='complete'&&typeof window.jQuery==='function',{timeout:20000,rotulo:'jQuery pronto'});
 await dormir(500);
 await q.avaliar("(()=>{document.querySelector('#aba_ativa').value='3';return eproc.ajax.load('ajax-tab-panel-3',document.querySelector('#urlTab').value+'&tabId=3');})()");
 await esperarSeletor(q,'#txtCpfCnpj',{timeout:20000});
 await esperarCondicao(q,()=>[...document.querySelectorAll('iframe')].some(f=>f.src.includes('/recaptcha/api2/anchor')),{timeout:20000,rotulo:'iframe do captcha'});
 })(),TETO,'preparar travou');}catch(e){await fechar(q);throw e;}
 // A aba fica aberta só até o BUSCAR deste pedido ou o vencimento da reserva.
 reservas.set(p.grau,{id:p.id,ts:Date.now(),q});
 // O canal cru não lista frames; o sitekey mora no `src` do iframe, que o DOM entrega.
 const sitekey=(await iframesSrc(q)).map(s=>{try{return new URL(s).searchParams.get('k');}catch{return null;}}).find(Boolean);
 return{sessao:p.id,sitekey,url:entrada(p.grau)};
 }
 if(p.acao==='BUSCAR'){
 const res=reservas.get(p.grau);
 // Reserva de outro pedido não é tocada aqui.
 if(res?.id!==p.sessao)throw Error('reserva inválida');
 try{
 if(Date.now()-res.ts>RESERVA)throw Error('reserva vencida');
 return await comTeto((async()=>{
 if(!await existeSeletor(res.q,'#txtCpfCnpj'))throw Error('sessão indisponível');
 return avaliarFuncao(res.q,async ({documento,token,pagina})=>{
 document.querySelector('#txtCpfCnpj').value=documento;document.querySelector('#tokenReCaptchaV2').value=token;document.querySelector('#bolConsultar').value='true';
 const dt=$('#tblProcessosPorCpfCnpj').DataTable();const data=new URLSearchParams($('#frmConsultaP').serialize());data.set('draw','2');data.set('start',String((pagina-1)*100));data.set('length','100');data.set('columns[0][data]','NumProcesso');data.set('order[0][column]','0');data.set('order[0][dir]','asc');
 const resp=await fetch(dt.ajax.url(),{method:'POST',body:data,signal:AbortSignal.timeout(60000)});return{http:resp.status,corpo:await resp.text()};
 },{documento:p.documento,token:p.token,pagina:p.pagina});
 })(),TETO,'busca travou');
 }finally{await liberar(p.grau);}
 }
 if(ocupado(p.grau))throw Error('grau ocupado');
 // PAGINA: a aba entra pelo `preparar` (logada no eproc do grau, ou erro "login humano") e busca a
 // página do emissor de certidões DENTRO dela, com o cookie da sessão. O navegador segue o
 // redirecionamento; a `url` final volta para o PHP reconhecer a página de login.
 // 🔴 O emissor é lento: em 23/11/2026 o envio do 2º grau e o PDF do 1º passaram de 75 s, que é o
 // teto do CDP para TODA a conexão. Por isso a busca roda SOLTA na aba e o atendente só consulta o
 // resultado, com avaliações curtas, até o teto do pedido (`teto_s`, 30 a 170 s, padrão 85).
 // Enquanto isso o laço não atende outros pedidos: certidão é rara, mas fica fora das janelas de
 // campanha. Bytes crus SEMPRE, HTML inclusive: o eproc serve Windows-1252 e `r.text()` decodificava
 // como UTF-8 ("Certid�o"), apagando as frases que o PHP procura; quem decodifica é o PHP.
 if(p.acao==='PAGINA'){const teto=(p.teto_s??85)*1000,chave='__pagina_'+p.id.replace(/-/g,'');const q=await dono.abrir(b);try{return await comTeto((async()=>{
  await preparar(q,p.grau);
  const buscar=async()=>{
  await avaliarFuncao(q,({url,metodo,campos,chave,ms})=>{window[chave]={fim:false};
   fetch(url,{method:metodo,credentials:'same-origin',redirect:'follow',signal:AbortSignal.timeout(ms),
    ...(metodo==='POST'?{headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams(campos).toString()}:{})})
   .then(async r=>{const tipo=r.headers.get('content-type')||'';const b=new Uint8Array(await r.arrayBuffer());let s='';
    for(let i=0;i<b.length;i+=0x8000)s+=String.fromCharCode(...b.subarray(i,i+0x8000));
    window[chave]={fim:true,res:{http:r.status,url:r.url,tipo,corpo_base64:btoa(s)}};})
   .catch(e=>{window[chave]={fim:true,erro:String(e?.message??e)};});return true;
  },{url:baseCertidao(p.grau)+p.caminho,metodo:p.metodo,campos:p.campos??{},chave,ms:Math.max(20000,teto-15000)});
  for(;;){await dormir(1000);const st=await avaliarFuncao(q,({chave})=>window[chave]?.fim?window[chave]:null,{chave});if(st){if(st.erro)throw Error('emissor: '+st.erro);return st.res;}}
  };
  return buscarComReentrada({buscar,reentrar:async i=>{registrar('pagina_no_login',`reentrada ${i}`,p);await dormir(1500);await preparar(q,p.grau);}});
 })(),teto,'página do emissor travou');}finally{await fechar(q);}}
 // FICHA busca DENTRO da página: o `goto` do canal cru não devolve status, e a ficha depende do 200.
 // Mesma origem do `preparar`, então o cookie da sessão vai no pedido.
 return comAba(async q=>{await preparar(q,p.grau);const r={};for(const s of['informacoes_adicionais','partes','eventos']){const resp=await buscarNaPagina(q,ficha(p.grau,p.processo,s),{timeout:45000});if(resp?.http!==200)throw Error('ficha recusada');r[s]=resp.corpo;}return r;},'ficha travou');
 };
 try{while(!parar){
 try{
 if(suspeita||!b?.isConnected()){
 // Reconexão sempre limpa: abas da conexão anterior (e órfãs de um processo morto) fecham antes.
 const espera=reconexao+esperaReconexao-Date.now();if(espera>0)await dormir(espera);reconexao=Date.now();
 suspeita=false;reservas.clear();await desligar(b);b=null;
 try{b=await conectar();esperaReconexao=ESPERA_RECONEXAO;}
 catch(e){
  // Sem clique humano não há conexão. Insistir de 30 em 30 s só empilharia diálogos.
  if(pedeConsentimento(e)){esperaReconexao=ESPERA_CONSENTIMENTO;registrar('consentimento_pendente',e);}
  throw e;
 }
 if(!await dono.fecharTodas(b))registrar('abas_proprias_abertas',`${dono.ids.size} sem fechar`);
 }
 for(const g of[...reservas.keys()])if(!ocupado(g))await liberar(g);
 const ciclo=tarefasDoCiclo({agora:Date.now(),conferidoEm,batidoEm});
 if(ciclo.conferir){for(const g of[1,2]){const antes=sessoes[g];try{const res=reservas.get(g);if(res){sessoes[g]=!!await comTeto(existeSeletor(res.q,'#cpf'),15000,'aba reservada não respondeu');continue;}await manter(g);sessoes[g]=true;}
  catch(e){sessoes[g]=false;if(antes||!/login humano/.test(String(e?.message)))registrar('keep_alive',e,{grau:g});}
 }conferidoEm=Date.now();}
 if(ciclo.bater){await publicar();batidoEm=Date.now();}
 for(const nome of(await readdir(join(raiz,'pedidos'))).filter(n=>n.endsWith('.json')).sort()){
 const arq=join(raiz,'pedidos',nome),em=arq+'.atendendo';let p;
 try{await rename(arq,em);}catch{continue;}
 try{
 p=validar(JSON.parse(await readFile(em,'utf8')));if(p.id+'.json'!==nome||Math.abs(Date.now()/1000-p.criado_em)>(p.acao==='GARANTIR'?240:100))throw Error('vencido');
 await atomico(join(raiz,'respostas',nome),await atender(p));
 }catch(e){registrar(e.name,e,p);await atomico(join(raiz,'respostas',nome),{erro:'TJTO indisponível ou sessão expirada.'});}
 finally{await rm(em,{force:true});}
 }
 for(const nome of await readdir(join(raiz,'respostas'))){const p=join(raiz,'respostas',nome);if(Date.now()-(await stat(p)).mtimeMs>180000)await rm(p,{force:true});}
 }catch(e){registrar('laco',e);await rm(join(raiz,'status.json'),{force:true});suspeita=true;await dormir(5000);}
 await dormir(500);
 }}finally{reservas.clear();if(b)await dono.fecharTodas(b);await desligar(b);await rm(join(raiz,'status.json'),{force:true});}
}
if(process.argv.includes('--executar'))await executar();
