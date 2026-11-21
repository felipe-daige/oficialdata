/** Atendente SIGEF no nó do Chrome; nenhuma rota nova ou restart nesse nó. */
import {mkdir,open,readFile,readdir,rename,rm,writeFile,appendFile} from 'node:fs/promises';
import {join} from 'node:path';
import {pathToFileURL} from 'node:url';
import {consultarNoChrome} from './navegador.mjs';
import {UUID,validarEntrada} from './pedido.mjs';
const dormir=ms=>new Promise(r=>setTimeout(r,ms));
const atomico=async(p,d)=>{await writeFile(p+'.tmp',JSON.stringify(d),{mode:0o640});await rename(p+'.tmp',p);};

export function validarEnvelope(p,id,agora=Date.now()){
  return UUID.test(id)&&p?.id===id&&validarEntrada(p,p.operacao??'parcelas')!==null&&Number.isFinite(p.prazo)
    &&p.prazo>agora&&p.prazo<=agora+180000;
}
/**
 * Relogin sob demanda (21/11/2026): a sessão gov.br do SIGEF dura 1 h, e caída só voltava com login
 * humano no VNC. Roda `sigef-relogar.mjs --uma` numa aba própria do mesmo Chrome; o solver e o freio
 * são os do relogin único. Sem o arquivo (relogin não instalado), não faz nada.
 */
export const relogarPadrao=async()=>{
  const script='/estado/sigef-relogin/sigef-relogar.mjs';
  try{await readFile(script);}catch{return false;}
  const {execFile}=await import('node:child_process');
  return new Promise(r=>execFile('node',[script,'--uma'],{timeout:240000,env:{...process.env,RPA_RELOGIN_AUTOMATICO:'1',RPA_CONSENTIMENTO_AUTOMATICO:'1'}},e=>r(!e)));
};
export async function executarAtendente({pasta='/dados/app/rpa/sigef/fila',consultar=consultarNoChrome,signal,relogar=relogarPadrao,margemRefazerMs=90000}={}){
  for(const dir of ['pedidos','respostas','cancelados'])await mkdir(join(pasta,dir),{recursive:true,mode:0o750});
  const lock=join(pasta,'atendente.lock');
  try{const h=await open(lock,'wx',0o640);await h.writeFile(String(process.pid));await h.close();}
  catch(e){if(e.code!=='EEXIST')throw e;const pid=Number(await readFile(lock,'utf8'));try{process.kill(pid,0);throw Error('ATENDENTE_JA_ATIVO');}catch(err){if(err.code!=='ESRCH')throw err;}await rm(lock);return executarAtendente({pasta,consultar,signal});}
  let atendidos=0,ocupado=null;
  let batimento=Promise.resolve();
  const heartbeat=()=>{batimento=batimento.catch(()=>{}).then(()=>atomico(join(pasta,'status.json'),{ts:Date.now(),pid:process.pid,atendidos,ocupado}));return batimento;};
  await heartbeat();const timer=setInterval(()=>heartbeat().catch(()=>{}),10000);
  try{
    while(!signal?.aborted){
      for(const arquivo of (await readdir(join(pasta,'pedidos'))).filter(n=>UUID.test(n.replace(/\.json$/,''))&&n.endsWith('.json')).sort()){
        if(signal?.aborted)break;
        const id=arquivo.slice(0,-5),path=join(pasta,'pedidos',arquivo);
        let p;try{p=JSON.parse(await readFile(path,'utf8'));}catch{continue;}
        const confirmarAtivo=async()=>{if(signal?.aborted||Date.now()>=p.prazo)throw Error('TIMEOUT');if(await readFile(join(pasta,'cancelados',arquivo),'utf8').catch(()=>null))throw Error('CANCELADO');};
        let resposta;
        try{
          if(!validarEnvelope(p,id))throw Error('PEDIDO_EXPIRADO_OU_INVALIDO');
          await confirmarAtivo();ocupado=id;await heartbeat();
          const registrar=d=>appendFile(join(pasta,'smokes.jsonl'),JSON.stringify({ts:new Date().toISOString(),id,...d})+'\n',{mode:0o640});
          await registrar({evento:'consulta-iniciada',operacao:p.operacao??'parcelas',max_tarefas:4});
          resposta=await consultar(p,{confirmarAtivo,registrar});
          await registrar({evento:'consulta-encerrada',estado:resposta.estado,codigo:resposta.codigo??null});
          await confirmarAtivo();
        }catch(e){resposta={estado:'FALHA',codigo:/^[A-Z_]+$/.test(e.message)?e.message:'ATENDENTE_FALHOU'};}
        // Sessão gov.br caída: reloga; com prazo sobrando, refaz este pedido uma vez. Sem prazo, ele volta
        // como falha (sem cobrança no Laravel) e o próximo já encontra a sessão nova.
        if(resposta?.codigo==='SESSAO_EXPIRADA'&&!signal?.aborted&&await relogar().catch(()=>false)
          &&Date.now()+margemRefazerMs<p?.prazo){
          try{await confirmarAtivo();resposta=await consultar(p,{confirmarAtivo,registrar:d=>appendFile(join(pasta,'smokes.jsonl'),JSON.stringify({ts:new Date().toISOString(),id,refeito:true,...d})+'\n',{mode:0o640})});await confirmarAtivo();}
          catch(e){resposta={estado:'FALHA',codigo:/^[A-Z_]+$/.test(e.message)?e.message:'ATENDENTE_FALHOU'};}
        }
        if(Date.now()<p?.prazo&&!await readFile(join(pasta,'cancelados',arquivo),'utf8').catch(()=>null))await atomico(join(pasta,'respostas',arquivo),{id,...resposta});
        await rm(path,{force:true});ocupado=null;atendidos++;await heartbeat();
      }
      await dormir(250);
    }
  }finally{clearInterval(timer);await batimento.catch(()=>{});await rm(join(pasta,'status.json'),{force:true});await rm(lock,{force:true});}
}
if(process.argv[1]&&import.meta.url===pathToFileURL(process.argv[1]).href){
  const controller=new AbortController();process.once('SIGTERM',()=>controller.abort());process.once('SIGINT',()=>controller.abort());
  await executarAtendente({signal:controller.signal});
}
