/** Consulta pela aba oficial. Sessão e tokens ficam no Chrome preservado. */
import {readFile, mkdir, writeFile, chown} from 'node:fs/promises';
import {join} from 'node:path';
import {conectar} from '../../ferramentas/cdp-cru.mjs';
import {classificar} from './classificador.mjs';
import {tipoDesafio, capturarZona, clicarNoQuadro, capturarReferencia} from './desafio.mjs';
import {interpretarSnapshot} from './relacao.mjs';
import {UUID,validarEntrada} from './pedido.mjs';
import {SCRIPT_DETALHES,interpretarDetalhes,interpretarPesquisaDetalhes} from './detalhes.mjs';
import {observarValidacao} from './validacao.mjs';

const ORIGEM = 'https://sigef.incra.gov.br';
export const campoPorRotulo = rotulo => `(()=>{const l=[...document.querySelectorAll('label')].find(l=>l.innerText.trim().startsWith(${JSON.stringify(rotulo)}));return l?document.getElementById(l.htmlFor):null;})()`;
const CAMPO = campoPorRotulo('CPF/CNPJ do(a) Detentor');
const dormir = ms => new Promise(r => setTimeout(r, ms));
const avaliar = async (s, expression) => {
  const r = await s.cmd('Runtime.evaluate', {expression, returnByValue:true, awaitPromise:true});
  if (r.exceptionDetails) throw Error('DOM_INDISPONIVEL');
  return r.result?.value;
};
const abrirFrame = async url => {
  const ws = new WebSocket(url), pendentes = new Map(); let seq = 0;
  await new Promise((resolve, reject) => {
    const timer = setTimeout(() => {ws.close(); reject(Error('FRAME_TIMEOUT'));}, 10000);
    ws.onopen = () => {clearTimeout(timer); resolve();};
    ws.onerror = () => {clearTimeout(timer); reject(Error('FRAME_INDISPONIVEL'));};
  });
  ws.onmessage = e => {const d=JSON.parse(e.data), p=pendentes.get(d.id);if(p){pendentes.delete(d.id);clearTimeout(p.timer);d.error?p.reject(Error('FRAME_INDISPONIVEL')):p.resolve(d.result);}};
  return {ws, cmd:(method,params={})=>new Promise((resolve,reject)=>{
    const id=++seq, timer=setTimeout(()=>{pendentes.delete(id);reject(Error('FRAME_TIMEOUT'));},15000);
    pendentes.set(id,{resolve,reject,timer});ws.send(JSON.stringify({id,method,params}));
  })};
};

/** Uma reabertura gratuita somente se a borda rejeitou ANTES do captcha. */
export async function abrirFormularioComRecuperacao(abrir, registrar) {
  for (let tentativa = 0; tentativa < 2; tentativa++) {
    try { return await abrir(); }
    catch (e) {
      if (e.message !== 'F5_REJEITOU' || tentativa === 1) throw e;
      await registrar({evento:'reabrindo-formulario',codigo:'F5_REJEITOU'});
    }
  }
}

/** Snapshot sem cookies, CSRF ou nomes de campos embaralhados. Também usado nas fixtures. */
export const SCRIPT_RELACAO = `(()=>{
  const input=${CAMPO};
  const texto=document.body.innerText;
  const numero=(tag,prefixo)=>{const e=[...document.querySelectorAll(tag)].find(e=>e.innerText.trim().startsWith(prefixo));const m=e?.innerText.match(/:\\s*([\\d.]+)/);return m?Number(m[1].replace(/\\./g,'')):null;};
  return {paginaAtual:Number(document.querySelector('.pagination .active')?.innerText.trim()??1),caminho:location.pathname,documento:(input?.value??'').replace(/\\D/g,''),texto,
    codigoParcela:(${campoPorRotulo('Código da Parcela')})?.value??null,
    resultados:numero('h3','Resultados:'),total:numero('h4','Total:'),
    ausenciaExplicita:!![...document.querySelectorAll('.alert-info')].find(e=>e.innerText.includes('Não foram encontradas parcelas.')),
    tabelas:[...document.querySelectorAll('table')].map(t=>({headers:[...t.querySelectorAll('thead th')].map(e=>e.innerText.trim()),
      linhas:[...t.querySelectorAll('tbody tr')].map(tr=>({celulas:[...tr.querySelectorAll('td')].map(e=>e.innerText.trim()),links:[...tr.querySelectorAll('a[href]')].map(a=>({texto:a.innerText.trim(),path:new URL(a.href).pathname}))}))})),
    paginacao:[...document.querySelectorAll('.pagination a[href],.pagination .active')].map(a=>({texto:a.innerText.trim(),pagina:new URL(a.href??location.href,location.href).searchParams.get('page')}))};
})()`;

export async function consultarNoChrome(pedido, {registrar, confirmarAtivo=async()=>{}, pasta='/dados/app/rpa/sigef',
  porta, chave=process.env.TWOCAPTCHA_KEY, maxTarefas=4, snapshot}={}) {
  let nav,observador;
  const detalhes=pedido.operacao==='detalhes';
  const campo=detalhes?campoPorRotulo('Código da Parcela'):CAMPO;
  const valor=detalhes?pedido.codigo_parcela?.toLowerCase():pedido.documento;
  const prazo=pedido.prazo??Date.now()+160000;
  const verificar=async()=>{if(Date.now()>=prazo)throw Error('TIMEOUT');await confirmarAtivo();};
  try {
    if(!UUID.test(pedido.id)||!validarEntrada(pedido,pedido.operacao??'parcelas'))throw Error('PARAMETRO_INVALIDO');
    if(!registrar)throw Error('LEDGER_AUSENTE');
    porta??=Number((await readFile('/estado/chromes/eproc-processos/perfil/DevToolsActivePort','utf8')).split('\n')[0]);
    nav=await conectar({porta,tetoMs:15000});await registrar({evento:'navegador-conectado'});
    const page=(await nav.pages()).find(p=>p.url().startsWith(ORIGEM+'/'))??await nav.newPage();
    const s=page.sessao, ev=expression=>avaliar(s,expression);
    const comprovar=async resposta=>{
      await verificar();await mkdir(pasta,{recursive:true,mode:0o750});
      if(process.getuid?.()===0)await chown(pasta,33,33);
      const arquivo=`rpa/sigef/${pedido.id}.pdf`;
      if(detalhes)await ev(`(()=>{const st=document.createElement('style');st.textContent='@media print{body{font-size:11pt!important}table,th,td{font-size:10pt!important}small{font-size:9pt!important}.panel-content{display:block!important}tr{break-inside:avoid}}';document.head.append(st);})()`);
      const pdf=await s.cmd('Page.printToPDF',{printBackground:true,paperWidth:8.27,paperHeight:11.69,marginTop:0.4,marginBottom:0.4,marginLeft:0.35,marginRight:0.35});
      const bytes=Buffer.from(pdf.data,'base64');if(bytes.subarray(0,5).toString()!=='%PDF-')throw Error('COMPROVANTE_INVALIDO');
      await verificar();
      await writeFile(join(pasta,pedido.id+'.pdf'),bytes,{mode:0o640});
      if(process.getuid?.()===0)await chown(join(pasta,pedido.id+'.pdf'),33,33);
      await verificar();
      return {...resposta,arquivo};
    };
    const esperar=async(expression,ms=20000)=>{const fim=Math.min(prazo,Date.now()+ms);while(Date.now()<fim){await verificar();try{const r=await ev(expression);if(r)return r;}catch(e){if(e.message!=='DOM_INDISPONIVEL')throw e;}await dormir(400);}return null;};
    const clicar=async(x,y)=>{await verificar();for(const type of ['mouseMoved','mousePressed','mouseReleased']){await s.cmd('Input.dispatchMouseEvent',{type,x,y,...(type!=='mouseMoved'?{button:'left',clickCount:1}:{})});await dormir(70);}};
    await page.bringToFront();await s.cmd('Emulation.clearDeviceMetricsOverride');await s.cmd('Emulation.setFocusEmulationEnabled',{enabled:true});
    const abrirFicha=async caminho=>{
      await verificar();
      const clicou=await ev(`(()=>{const a=[...document.querySelectorAll('a[href]')].find(a=>new URL(a.href).origin===${JSON.stringify(ORIGEM)}&&new URL(a.href).pathname===${JSON.stringify(caminho)});if(!a)return false;window.__sigefFichaPartida=${JSON.stringify(pedido.id)};a.click();return true;})()`);
      if(!clicou)throw Error('UUID_EXATO_NAO_ENCONTRADO');
      if(!await esperar(`window.__sigefFichaPartida!==${JSON.stringify(pedido.id)}&&location.origin===${JSON.stringify(ORIGEM)}&&document.readyState!=='loading'`,20000))throw Error('FICHA_NAO_ABRIU');
      const ficha=await ev(SCRIPT_DETALHES);
      return {ficha,resposta:interpretarDetalhes(ficha,pedido)};
    };
    if(detalhes){
      const caminho=`/geo/parcela/detalhe/${valor}/`;
      const recente=await ev(`['/consultar/parcelas','/consultar/parcelas/'].includes(location.pathname)&&[...document.querySelectorAll('a[href]')].some(a=>new URL(a.href).pathname===${JSON.stringify(caminho)})`);
      if(recente){
        const {ficha,resposta}=await abrirFicha(caminho);
        if(resposta.estado==='SUCESSO'){await registrar({evento:'ficha-aberta-pesquisa-recente'});if(snapshot)await snapshot(ficha);return await comprovar(resposta);}
        if(!['/consultar/parcelas','/consultar/parcelas/'].includes(ficha.caminho))return resposta;
        await registrar({evento:'ficha-exige-nova-pesquisa'});
      }
    }
    // Aguardar o documento de retorno do SSO, não a home antiga ainda visível.
    await abrirFormularioComRecuperacao(async()=>{
      await verificar();
      await page.goto(ORIGEM+'/');
      if(!await esperar(`!!document.querySelector('button[data-trigger="login"]')`,12000))throw Error('SESSAO_EXPIRADA');
      const marca=pedido.id;
      await ev(`window.__sigefLoginPartida=${JSON.stringify(marca)};document.querySelector('button[data-trigger="login"]').click();true`);
      if(!await esperar(`location.origin===${JSON.stringify(ORIGEM)}&&window.__sigefLoginPartida!==${JSON.stringify(marca)}&&!!document.querySelector('a[href="/consultar/parcelas"]')`,30000))throw Error('SESSAO_EXPIRADA');
      await dormir(2000);
      await ev(`document.querySelector('a[href="/consultar/parcelas"]').click();true`);
      // O F5 pode mudar name ao focar/submeter. Exigir widget e campo, localizar sempre pelo rótulo.
      const pronto=await esperar(`(()=>{const i=${campo};return Boolean(i&&window.hcaptcha&&document.querySelector('iframe[src*="frame=checkbox"]')&&document.getElementById('pesquisaForm'));})()`,25000);
      if(!pronto){if(await ev('/Request Rejected|requested URL was rejected/i.test(document.body.innerText)'))throw Error('F5_REJEITOU');throw Error('FORMULARIO_NAO_PRONTO');}
    },registrar);
    await registrar({evento:'formulario-pronto'});
    if(detalhes)await ev(`(()=>{for(const l of document.querySelectorAll('#pesquisaForm label')){const i=document.getElementById(l.htmlFor);if(i&&i.tagName==='INPUT'&&i.type==='text'&&i!==${campo}){i.value='';i.dispatchEvent(new Event('input',{bubbles:true}));i.dispatchEvent(new Event('change',{bubbles:true}));}}})()`);
    const box=await ev(`(()=>{const i=${campo};i.scrollIntoView({block:'center'});const r=i.getBoundingClientRect();return {x:r.x+r.width/2,y:r.y+r.height/2};})()`);
    await clicar(box.x,box.y);await ev(`(${campo}).select()`);
    for(const key of valor){await s.cmd('Input.dispatchKeyEvent',{type:'keyDown',key,text:key,unmodifiedText:key,windowsVirtualKeyCode:detalhes?(key==='-'?189:key.toUpperCase().charCodeAt(0)):48+Number(key)});await s.cmd('Input.dispatchKeyEvent',{type:'keyUp',key,windowsVirtualKeyCode:detalhes?(key==='-'?189:key.toUpperCase().charCodeAt(0)):48+Number(key)});await dormir(45);}
    if(!await ev(`(${campo}).value${detalhes?'':".replace(/\\D/g,'')"}===${JSON.stringify(valor)}`))throw Error('ALVO_NAO_PREENCHIDO');
    const abrirCheckbox=async()=>{
      const checkbox=await ev(`(()=>{const i=document.querySelector('iframe[src*="frame=checkbox"]');i.scrollIntoView({block:'center'});const r=i.getBoundingClientRect();return {x:r.x+28,y:r.y+r.height/2};})()`);
      await clicar(checkbox.x,checkbox.y);await registrar({evento:'checkbox-clicado'});
    };
    await abrirCheckbox();
    let reabriuWidget=false;
    for(let rodada=0;rodada<maxTarefas;rodada++){
      if(await esperar('Boolean(hcaptcha.getResponse(window.recaptchaWidgetId))',1800))break;
      let frame,off,geo;
      try {
        const fim=Math.min(prazo,Date.now()+18000);
        while(Date.now()<fim){
          await verificar();
          off=await ev(`(()=>{const el=[...document.querySelectorAll('iframe')].find(e=>e.src.includes('frame=challenge'));if(!el)return null;const r=el.getBoundingClientRect();return getComputedStyle(el.parentElement).visibility==='hidden'||r.width<100?null:{url:el.src,x:r.x,y:r.y,sx:scrollX,sy:scrollY};})()`);
          if(off){const targets=await(await fetch('http://127.0.0.1:'+porta+'/json/list',{signal:AbortSignal.timeout(5000)})).json();const id=new URLSearchParams(new URL(off.url).hash.slice(1)).get('id');const t=targets.find(t=>t.type==='iframe'&&t.url.includes('frame=challenge')&&new URLSearchParams(new URL(t.url).hash.slice(1)).get('id')===id);
            if(t){frame=await abrirFrame(t.webSocketDebuggerUrl);geo=await avaliar(frame,`(()=>{const R=e=>{if(!e)return null;const r=e.getBoundingClientRect();return {x:r.x,y:r.y,width:r.width,height:r.height};};return {instrucao:document.querySelector('.prompt-text')?.innerText,grade:R(document.querySelector('.task-grid')??document.querySelector('.challenge-view canvas')),tiles:[...document.querySelectorAll('.task-image')].map(R),submit:R(document.querySelector('.button-submit')),ref:R(document.querySelector('.challenge-example .image-wrapper'))};})()`);if(tipoDesafio(geo))break;frame.ws.close();frame=null;}}
          await dormir(500);
        }
        if(await ev('Boolean(hcaptcha.getResponse(window.recaptchaWidgetId))'))break;
        if(!frame){
          // Uma recuperação gratuita apenas ANTES da primeira classificação paga.
          if(rodada===0&&!reabriuWidget&&!geo?.instrucao){
            reabriuWidget=true;await verificar();
            await registrar({evento:'reabrindo-widget',codigo:'DESAFIO_NAO_CARREGOU'});
            await ev('hcaptcha.reset(window.recaptchaWidgetId)');await dormir(1000);
            await abrirCheckbox();rodada--;continue;
          }
          await registrar({evento:'desafio-recusado',instrucao:geo?.instrucao?.slice(0,200)??null,tiles:geo?.tiles?.length??null,canvas:Boolean(geo?.grade)});
          throw Error(geo?.instrucao?'DESAFIO_NAO_SUPORTADO':'DESAFIO_NAO_CARREGOU');
        }
        const lerQuadro=async()=>{
          await verificar();
          // Outros atendentes compartilham o Chrome e podem mudar a aba ativa
          // enquanto o classificador responde. Focus emulation não torna a aba visível.
          await s.cmd('Page.bringToFront');
          const atual=await ev(`(()=>{const el=[...document.querySelectorAll('iframe')].find(e=>e.src===${JSON.stringify(off.url)});if(!el)return null;const r=el.getBoundingClientRect();return getComputedStyle(el.parentElement).visibility==='hidden'||r.width<100?null:{x:r.x,y:r.y,sx:scrollX,sy:scrollY,largura:innerWidth,altura:innerHeight};})()`);
          if(!atual)throw Error('DESAFIO_EXPIRADO');return atual;
        };
        const captura=r=>capturarZona(r,{lerQuadro,cmd:(m,p)=>s.cmd(m,p)});
        const clicarLocal=(x,y)=>clicarNoQuadro({x,y},{lerQuadro,clicar});
        const type=tipoDesafio(geo);
        await registrar({evento:'desafio-reconhecido',tipo:type,instrucao:geo.instrucao.slice(0,200)});
        const task={type,...(type==='GridTask'?{rows:3,columns:3}:{}),body:await captura(geo.grade),comment:geo.instrucao};
        const referencia=await capturarReferencia(geo.ref,captura);
        if(referencia)task.imgInstructions=referencia;
        await verificar();if(prazo-Date.now()<15000)throw Error('TIMEOUT');
        let solucao;
        try{solucao=await classificar(task,{chave,prazo,registrar,fetchApi:async(...args)=>{await verificar();return fetch(...args);}});}
        catch(e){
          // 15/12/2026: "sem solução" na 1ª rodada encerrava a consulta com 3 rodadas sobrando. Outro
          // desafio cabe no mesmo teto de `maxTarefas`; na última rodada o erro sobe como antes.
          if(e.message!=='CLASSIFICADOR_SEM_SOLUCAO'||rodada>=maxTarefas-1)throw e;
          await registrar({evento:'pedindo-outro-desafio',codigo:e.message});
          await ev('hcaptcha.reset(window.recaptchaWidgetId)');await dormir(1000);await abrirCheckbox();
          continue;
        }
        await registrar({evento:'cliques-classificados',tipo:type,...solucao});
        for(const index of solucao.click??[]){const tile=geo.tiles[index-1];await clicarLocal(tile.x+tile.width/2,tile.y+tile.height/2);await dormir(150);}
        for(const c of solucao.coordinates??[]){
          if(c.x>=geo.grade.width||c.y>=geo.grade.height)throw Error('CLASSIFICACAO_ILEGIVEL');
          await clicarLocal(geo.grade.x+c.x,geo.grade.y+c.y);await dormir(150);
        }
        await clicarLocal(geo.submit.x+geo.submit.width/2,geo.submit.y+geo.submit.height/2);
        await dormir(1200);
      }finally{frame?.ws.close();}
    }
    if(!await esperar('Boolean(hcaptcha.getResponse(window.recaptchaWidgetId))',2500))throw Error('CAPTCHA_NAO_RESOLVIDO');
    await registrar({evento:'captcha-resolvido'});
    // Verificar corpo, não só HTTP: a borda também responde 200 quando rejeita.
    observador=await observarValidacao(s,ORIGEM,registrar);
    const pesquisar=await ev(`(()=>{const b=[...document.querySelectorAll('button')].find(b=>b.innerText.trim()==='Pesquisar');b.scrollIntoView({block:'center'});const r=b.getBoundingClientRect();return {x:r.x+r.width/2,y:r.y+r.height/2};})()`);
    // Preservar integralmente o submit adaptado pelo F5 e o handler de validação do portal.
    await clicar(pesquisar.x,pesquisar.y);
    let tela;
    while(Date.now()<prazo){await verificar();await dormir(400);const {validacao,navegou}=observador.ler();if(validacao&&!validacao.valida)throw Error('VALIDACAO_RECUSADA');if(!navegou||!validacao?.valida)continue;
      try{tela=await ev(SCRIPT_RELACAO);}catch{continue;}
      if(/Request Rejected|requested URL was rejected/i.test(tela.texto))throw Error('F5_REJEITOU');
      if(tela.resultados!==null)break;
    }
    if(!tela||tela.resultados===null)throw Error('RELACAO_ILEGIVEL');
    const validacao=observador.ler().validacao;
    if(detalhes){
      const pesquisa=interpretarPesquisaDetalhes(tela,pedido,validacao.http);
      if(pesquisa.estado==='VAZIO')return await comprovar(pesquisa);
      if(pesquisa.estado==='FALHA')return pesquisa;
      const {ficha,resposta}=await abrirFicha(pesquisa.caminho);
      if(snapshot)await snapshot(ficha);
      return resposta.estado==='SUCESSO'?await comprovar(resposta):resposta;
    }
    while((tela.paginaAtual || 1)<pedido.pagina){
      await verificar();
      if(tela.documento!==pedido.documento)throw Error('ALVO_NAO_COMPROVADO');
      const anterior=tela.paginaAtual || 1;
      const destino=await ev(`(()=>{const links=[...document.querySelectorAll('.pagination a[href]')].map(a=>({a,p:Number(new URL(a.href).searchParams.get('page'))})).filter(x=>x.p>${anterior}&&x.p<=${pedido.pagina}).sort((a,b)=>b.p-a.p);if(!links.length)return null;links[0].a.click();return links[0].p;})()`);
      if(!destino)throw Error('PAGINA_INDISPONIVEL');
      if(!await esperar(`Number(document.querySelector('.pagination .active')?.innerText.trim())===${destino}`,20000))throw Error('PAGINA_NAO_CONFIRMADA');
      tela=await ev(SCRIPT_RELACAO);
    }
    if(snapshot)await snapshot(tela);
    const resposta=interpretarSnapshot(tela,pedido,validacao.http);
    if(resposta.estado==='FALHA')return resposta;
    return await comprovar(resposta);
  }catch(e){await Promise.resolve(registrar?.({evento:'falha-driver',detalhe:String(e.message).replace(/https?:\/\/\S+/g,'[url]').slice(0,300)})).catch(()=>{});return {estado:'FALHA',codigo:/^[A-Z_]+$/.test(e.message)?e.message:'NAVEGADOR_INDISPONIVEL'};}
  finally{observador?.fechar();await nav?.disconnect();}
}
