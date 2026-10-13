/** Nó delta SIGEF. Troca só pedidos/resultados com o atendente; não recebe sessão. */
import {createServer} from 'node:http';
import {randomUUID,timingSafeEqual} from 'node:crypto';
import {mkdir,readFile,writeFile,rename,rm} from 'node:fs/promises';
import {join} from 'node:path';
import {pathToFileURL} from 'node:url';
import {validarEntrada} from './pedido.mjs';

export function validarPedido(p, operacao = 'parcelas') {
  return validarEntrada(p, operacao);
}
export async function criarServidor({pasta='/dados/app/rpa/sigef/fila',token=process.env.RPA_TOKEN,
  timeout=170000,heartbeatMax=45000}={}) {
  if (!token) throw Error('RPA_TOKEN ausente');
  const esperado=Buffer.from(`Bearer ${token}`);
  for(const sub of ['pedidos','respostas','cancelados'])await mkdir(join(pasta,sub),{recursive:true,mode:0o750});
  let ocupado=false;
  const json=(res,http,d)=>{if(!res.destroyed){res.writeHead(http,{'content-type':'application/json'});res.end(JSON.stringify(d));}};
  return createServer(async(req,res)=>{
    if(req.method==='GET'&&req.url==='/vivo')return json(res,200,{vivo:true});
    const recebido=Buffer.from(req.headers.authorization??'');
    if(recebido.length!==esperado.length||!timingSafeEqual(recebido,esperado))return json(res,401,{estado:'FALHA',codigo:'NAO_AUTORIZADO'});
    const operacao = {'/sigef/parcelas/consultar':'parcelas','/sigef/parcelas/detalhes':'detalhes'}[req.url];
    if(req.method!=='POST'||!operacao)return json(res,404,{estado:'FALHA',codigo:'ROTA_INEXISTENTE'});
    if(ocupado)return json(res,409,{estado:'FALHA',codigo:'SIGEF_OCUPADO'});
    ocupado=true;
    let id,pedidoArquivo,respostaArquivo,cancelado=false;
    const cancelar=async()=>{if(!id||cancelado)return;cancelado=true;await writeFile(join(pasta,'cancelados',id+'.json'),JSON.stringify({id}),{mode:0o640});await rm(pedidoArquivo,{force:true});};
    res.on('close',()=>{if(!res.writableEnded)cancelar().catch(()=>{});});
    try {
      let body='';for await(const parte of req){body+=parte;if(Buffer.byteLength(body)>4096)throw Error('CORPO_EXCESSIVO');}
      let p;try{p=validarPedido(JSON.parse(body),operacao);}catch{}
      if(!p)return json(res,422,{estado:'FALHA',codigo:'PARAMETRO_INVALIDO'});
      const hb=JSON.parse(await readFile(join(pasta,'status.json'),'utf8').catch(()=>'{}'));
      if(!Number.isFinite(hb.ts)||Date.now()-hb.ts>heartbeatMax||hb.ts>Date.now()+5000)return json(res,503,{estado:'FALHA',codigo:'ATENDENTE_INDISPONIVEL'});
      if(res.destroyed)return;
      id=randomUUID();pedidoArquivo=join(pasta,'pedidos',id+'.json');respostaArquivo=join(pasta,'respostas',id+'.json');
      const prazo=Date.now()+timeout;
      await writeFile(pedidoArquivo+'.tmp',JSON.stringify({id,...p,prazo}),{mode:0o640});await rename(pedidoArquivo+'.tmp',pedidoArquivo);
      if(cancelado||res.destroyed){await cancelar();await rm(pedidoArquivo,{force:true});return;}
      while(Date.now()<prazo&&!cancelado){
        const raw=await readFile(respostaArquivo,'utf8').catch(()=>null);
        if(raw){const r=JSON.parse(raw);if(r.id!==id)throw Error('RESPOSTA_ILEGIVEL');return json(res,200,r);}
        await new Promise(r=>setTimeout(r,250));
      }
      await cancelar();return json(res,504,{estado:'FALHA',codigo:'TIMEOUT'});
    } catch(e) {
      await cancelar();return json(res,503,{estado:'FALHA',codigo:e.message==='CORPO_EXCESSIVO'?e.message:'ATENDENTE_INDISPONIVEL'});
    } finally {
      if(id){await rm(pedidoArquivo,{force:true});await rm(respostaArquivo,{force:true});}
      ocupado=false;
    }
  });
}
if(process.argv[1]&&import.meta.url===pathToFileURL(process.argv[1]).href){
 const server=await criarServidor();server.listen(Number(process.env.RPA_PORTA??3000),'0.0.0.0');
}
