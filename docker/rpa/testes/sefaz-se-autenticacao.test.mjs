import test from 'node:test';import assert from 'node:assert/strict';
import { pedidoAutenticacaoSe, retornoCertificadoSe, criarAutenticadorSe, telemetriaOpcionalSe, contextoRenovadoSe, lerRetornoAutenticacaoSe } from '../src/sefaz-se/autenticacao.mjs';
const portal='https://portal.apps.sefaz.se.gov.br/auth/realms/fazendario/';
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
