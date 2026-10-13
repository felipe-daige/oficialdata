/** O corpo de validação precisa sobreviver à navegação disparada pelo handler oficial. */
export async function observarValidacao(s, origem, registrar) {
 let validacao=null,navegou=false;
 const validacoes=new Map();
 await s.cmd('Network.enable',{maxTotalBufferSize:1048576,maxResourceBufferSize:262144,enableDurableMessages:true});
 const listener=async e=>{
  const d=JSON.parse(e.data);
  if(d.method==='Network.responseReceived'){
   const r=d.params.response,u=new URL(r.url);
   if(u.origin===origem&&u.pathname==='/recaptcha/validacao')validacoes.set(d.params.requestId,r.status);
   if(u.origin===origem&&/^\/consultar\/parcelas\/?$/.test(u.pathname)&&d.params.type==='Document')navegou=true;
  }
  if(d.method==='Network.loadingFinished'&&validacoes.has(d.params.requestId)){
   const http=validacoes.get(d.params.requestId);
   try{
    const r=await s.cmd('Network.getResponseBody',{requestId:d.params.requestId});
    const body=r.base64Encoded?Buffer.from(r.body,'base64').toString():r.body;
    validacao={http,valida:http===200&&body.trim()===''};
    await registrar({evento:'validacao-oficial',http,corpo_vazio:body.trim()===''});
   }catch{
    // Corpo perdido é leitura desconhecida, não validação recusada. Nunca habilita sucesso.
    await registrar({evento:'validacao-corpo-indisponivel',http});
   }
  }
 };
 s.ws.addEventListener('message',listener);
 return {ler:()=>({validacao,navegou}),fechar:()=>s.ws.removeEventListener('message',listener)};
}
