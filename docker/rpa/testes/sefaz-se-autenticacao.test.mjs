import test from 'node:test';import assert from 'node:assert/strict';
import { pedidoAutenticacaoSe, retornoCertificadoSe, criarAutenticadorSe, telemetriaOpcionalSe, contextoRenovadoSe, lerRetornoAutenticacaoSe, confirmacaoVinculoSeDom, aguardarDelegacaoCertificadoSe, iconeCertificadoSe } from '../src/sefaz-se/autenticacao.mjs';
const portal='https://portal.apps.sefaz.se.gov.br/auth/realms/fazendario/';
test('SE favicon medido é descartável, sem aceitar nova navegação/documento ou destino de certificado',()=>{
 const u='https://portal-cert.apps.sefaz.se.gov.br/favicon.ico';assert(iconeCertificadoSe(u,'GET','other'));
 for(const [url,m,t]of[[u,'POST','other'],[u,'GET','document'],[u+'?state=nativo','GET','other'],[u.replace('favicon.ico','auth/realms/fazendario/protocol/openid-connect/auth'),'GET','other'],[u.replace('portal-cert','portal'),'GET','other']])assert(!iconeCertificadoSe(url,m,t));
});
test('SE delegação mTLS mantém página local de espera, sem rede de certificado ou erro de navegação',async()=>{
 let resposta;const q={method:()=> 'GET',isNavigationRequest:()=>true,resourceType:()=> 'document',respond:async r=>{resposta=r;},abort:()=>assert.fail(),continue:()=>assert.fail()};
 await aguardarDelegacaoCertificadoSe(q);assert.equal(resposta.status,200);assert.equal(resposta.headers['Cache-Control'],'no-store');
 assert(!resposta.body.includes('token'));for(const extra of[{method:()=> 'POST'},{isNavigationRequest:()=>false},{resourceType:()=> 'xhr'}])await assert.rejects(aguardarDelegacaoCertificadoSe({...q,...extra,respond:()=>assert.fail()}));
});
test('SE confirmação respeita modal/identidade/visibilidade e aceita select readonly do vínculo único',()=>{
 const antigoD=globalThis.document,antigoW=globalThis.window;let cliques=0;
 const dialog={},rect={left:10,top:10,width:100,height:30};
 const b={disabled:false,getBoundingClientRect:()=>rect,closest:s=>s==='[role="dialog"]'?dialog:null,contains:()=>false,click:()=>cliques++};
 let cnpj='63.112.970/0001-07',hit=b;
 const sel={getBoundingClientRect:()=>rect,getAttribute:k=>k==='aria-label'?cnpj:k==='aria-disabled'?'true':null,closest:()=>dialog};
 globalThis.window={innerWidth:1440,innerHeight:1000};globalThis.document={querySelectorAll:s=>s.includes('select-vinculo')?[sel]:[b],elementFromPoint:()=>hit};
 try{
  assert.equal(confirmacaoVinculoSeDom(false).seletor_readonly,true);assert.equal(cliques,0);
  assert.equal(confirmacaoVinculoSeDom(true).acionado,true);assert.equal(cliques,1);
  b.disabled=true;assert.equal(confirmacaoVinculoSeDom(true).pronto,false);assert.equal(cliques,1);b.disabled=false;
  hit={};assert.equal(confirmacaoVinculoSeDom(true).motivo,'CONFIRMACAO_OBSTRUIDA');hit=b;
  rect.left=1500;assert.equal(confirmacaoVinculoSeDom(true).motivo,'CONFIRMACAO_FORA_VIEWPORT');rect.left=10;
  cnpj='44.230.464/0001-60';assert.equal(confirmacaoVinculoSeDom(true).motivo,'VINCULO_DIVERGENTE');assert.equal(cliques,1);
 }finally{globalThis.document=antigoD;globalThis.window=antigoW}
});
test('SE 204 não lê corpo ausente e OPTIONS nunca se torna confirmação funcional',async()=>{
 const r={url:()=>portal+'mudar-vinculo',request:()=>({method:()=> 'POST'}),status:()=>204,buffer:()=>assert.fail('204 não possui corpo')};
 assert.deepEqual(await lerRetornoAutenticacaoSe(r),{url:r.url(),http:204,bytes_base64:''});
 assert.equal(await lerRetornoAutenticacaoSe({...r,request:()=>({method:()=> 'OPTIONS'})}),null);
});
test('SE RUM medido é descartável sem confundir qualquer outro POST com telemetria',()=>{
 assert(telemetriaOpcionalSe('https://elastic.apps.sefaz.se.gov.br/intake/v2/rum/events','POST'));
 for(const url of ['https://elastic.apps.sefaz.se.gov.br/outro','https://externo.example/intake/v2/rum/events','https://sic.apps.sefaz.se.gov.br/api/v1/certidaoNegativa/emitirCertidaoNegativa'])assert(!telemetriaOpcionalSe(url,'POST'));
});
test('SE token anterior ao vínculo não comprova a renovação do contexto selecionado',()=>{
 const token={rota:'/auth/realms/fazendario/protocol/openid-connect/token',http:200},ctx={rota:'/auth/realms/fazendario/mudar-vinculo',http:204};
 assert(!contextoRenovadoSe([token,ctx]));assert(!contextoRenovadoSe([ctx,{...token,http:401}]));
 assert(contextoRenovadoSe([token,ctx,token]));
});
test('SE autenticação permite grants nativos e contexto apenas após conferir identidade, jamais emissor',()=>{
 assert(pedidoAutenticacaoSe(portal+'protocol/openid-connect/token','POST','grant_type=authorization_code&code=teste'));
 assert(pedidoAutenticacaoSe(portal+'protocol/openid-connect/token','POST','grant_type=refresh_token&refresh_token=teste'));
 const corpo='uuid=identificador-nativo&tpVinculo=Empresa+N%C3%A3o+Inscrita';
 assert(pedidoAutenticacaoSe(portal+'mudar-vinculo','POST',corpo,true));
 for(const [url,metodo,body,confirmado] of [[portal+'mudar-vinculo','POST',corpo,false],[portal+'mudar-vinculo','POST',corpo+'&uuid=outro',true],['https://sic.apps.sefaz.se.gov.br/api/v1/certidaoNegativa/emitirCertidaoNegativa','POST','{}',true],[portal+'protocol/openid-connect/token','POST','grant_type=password',true],[portal+'protocol/openid-connect/token','POST','grant_type=refresh_token&grant_type=password',true]])assert.equal(pedidoAutenticacaoSe(url,metodo,body,confirmado),false);
});
test('SE callback nativo permanece no broker oficial e recusa erro ou outro destino',()=>{
 const destino=portal+'broker/login-certificado/endpoint?code=nativo&state=nativo';
 assert.equal(retornoCertificadoSe(302,destino,portal),destino);
 for(const [http,url] of [[200,destino],[403,destino],[302,'https://externo.example/callback'],[302,portal+'outro']])assert.throws(()=>retornoCertificadoSe(http,url,portal));
});
test('SE sem checkpoint ou outro alvo para antes de iniciar o navegador ou enviar certificado',async()=>{
 assert.throws(()=>criarAutenticadorSe(),/SEM_CHECKPOINT/);
 const auth=criarAutenticadorSe({registrar:async()=>{},clienteCertificado:()=>assert.fail()});
 await assert.rejects(()=>auth({setRequestInterception:()=>assert.fail()},{documento:'44230464000160'}),/FORA_ESCOPO/);
});
