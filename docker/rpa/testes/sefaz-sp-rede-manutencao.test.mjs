import test from 'node:test';import assert from 'node:assert/strict';
import {cookiesRecebidosSp,rotaPublicaSp,observarRedeManutencaoSp,parametrosAutenticacaoSp,metadadosFederacaoSp}from'../src/sefaz-sp/rede-manutencao.mjs';
test('SP prompt vazio é distinto de login forçado e parâmetros livres continuam omitidos',()=>{
 const r=parametrosAutenticacaoSp('https://idp.sp.gov.br/auth?prompt=&max_age=3600&state=SEGREDO');
 assert.equal(r.prompt,'');assert.equal(r.prompt_vazio,true);assert.equal(r.max_age,3600);assert(!JSON.stringify(r).includes('SEGREDO'));
});
test('SP preserva só prazos SAML anunciados e nunca conteúdo da assertion',()=>{
 const xml='<Assertion segredo="SEGREDO"><NameID>CPF_PRIVADO</NameID><Conditions NotBefore="2026-11-05T10:00:00Z" NotOnOrAfter="2026-11-05T11:00:00Z"/><AuthnStatement AuthnInstant="2026-11-05T09:59:00Z" SessionNotOnOrAfter="SEGREDO"/></Assertion>';
 const corpo=new URLSearchParams({wresult:xml,wctx:'SEGREDO'}).toString(),r=metadadosFederacaoSp(corpo);
 assert.deepEqual(r.prazos.NotOnOrAfter,['2026-11-05T11:00:00.000Z']);assert.equal(r.assinatura_validada,false);
 assert(!JSON.stringify(r).includes('SEGREDO'));assert(!JSON.stringify(r).includes('CPF_PRIVADO'));assert(!r.prazos.SessionNotOnOrAfter);
 assert.equal(metadadosFederacaoSp(corpo+'&wresult=OUTRO'),null);assert.equal(metadadosFederacaoSp('x'.repeat(1024*1024+1)),null);
});
test('SP distingue pedido de autenticação nova e silenciosa sem vazar parâmetros livres',()=>{
 const u='https://idp.sp.gov.br/auth/realms/idpsp/protocol/openid-connect/auth?prompt=none&max_age=0&wfresh=0&scope=openid%20offline_access%20SEGREDO&client_id=SEGREDO&state=SEGREDO&redirect_uri='+encodeURIComponent('https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/signin-wsfed?code=SEGREDO');
 const r=rotaPublicaSp(u);assert.equal(r.autenticacao.prompt,'none');assert.equal(r.autenticacao.max_age,0);assert.equal(r.autenticacao.wfresh,0);
 assert.deepEqual(r.autenticacao.escopos,['openid','offline_access']);assert.equal(r.autenticacao.retorno.rota,'/SIDEB/CertidaoNegativaDebitos/signin-wsfed');assert(!JSON.stringify(r).includes('SEGREDO'));
 const ruim=parametrosAutenticacaoSp('https://sso.acesso.gov.br/authorize?prompt=CPF_PRIVADO&max_age=CPF_PRIVADO&wa=CPF_PRIVADO');
 assert(!JSON.stringify(ruim).includes('CPF_PRIVADO'));assert.equal(ruim.prompt,'VALOR_OMITIDO');
});
test('SP atributos de renovação não expõem cookies tokens ou query do SSO',()=>{
 const r=cookiesRecebidosSp({'Set-Cookie':'FedAuth=SEGREDO; Path=/; Expires=Wed, 04 Nov 2026 00:00:00 GMT; HttpOnly; Secure\nKEYCLOAK_SESSION=SEGREDO; Max-Age=3600; Secure\nCPF_PRIVADO=SEGREDO'});
 assert.equal(r.length,2);assert.equal(r[0].expires,'2026-11-04T00:00:00.000Z');assert.equal(r[1].max_age,3600);assert.equal(JSON.stringify(r).includes('SEGREDO'),false);
 const u=rotaPublicaSp('https://idp.sp.gov.br/auth/realms/idpsp/broker/govbr/endpoint?code=SEGREDO&state=SEGREDO');assert.equal(u.rota,'/auth/realms/idpsp/broker/govbr/endpoint');assert.equal(JSON.stringify(u).includes('SEGREDO'),false);
 assert.equal(rotaPublicaSp('https://nao-autorizado.example/token'),null);
});
test('SP captura cadeia e bloqueios sem converter Set-Cookie em prova de prazo renovado',()=>{
 let ouvinte;const c={ouvir:f=>{ouvinte=f;return()=>{};}};const r=observarRedeManutencaoSp(c,'s');
 ouvinte({sessionId:'s',method:'Network.requestWillBeSent',params:{requestId:'1',request:{url:'https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/EmitirECND'}}});
 ouvinte({sessionId:'s',method:'Network.responseReceivedExtraInfo',params:{requestId:'1',statusCode:302,headers:{'Set-Cookie':'FedAuth=PRIVADO; HttpOnly; Secure'}}});
 r.registrarBloqueio('https://challenges.example/SEGREDO?token=SEGREDO','POST');const d=r.resumo();
 assert.equal(d.respostas[0].http,302);assert.match(d.renovacao_servidor,/NAO_PROVA/);assert.equal(JSON.stringify(d).includes('PRIVADO'),false);assert.equal(JSON.stringify(d).includes('SEGREDO'),false);r.fechar();
});

test('SP captura destino sanitizado e distingue cookie não enviado de cookie rejeitado pelo servidor',()=>{
 let ouvir;const r=observarRedeManutencaoSp({ouvir:f=>{ouvir=f;return()=>{};}},'s');
 const evento=(method,params)=>ouvir({sessionId:'s',method,params});
 evento('Network.requestWillBeSent',{requestId:'1',request:{url:'https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/EmitirECND?token=SEGREDO',method:'GET'},initiator:{type:'other'}});
 evento('Network.requestWillBeSentExtraInfo',{requestId:'1',associatedCookies:[{cookie:{name:'FedAuth',value:'SEGREDO'},blockedReasons:[]},{cookie:{name:'AUTH_SESSION_ID',value:'SEGREDO'},blockedReasons:['SecureOnly']}]});
 evento('Network.responseReceivedExtraInfo',{requestId:'1',statusCode:302,headers:{Location:'https://idp.sp.gov.br/auth/realms/idpsp/protocol/openid-connect/auth?code=SEGREDO'}});
 r.registrarBloqueio('https://api.hcaptcha.com/checksiteconfig?token=SEGREDO','POST');const s=r.resumo();
 assert.equal(s.respostas[0].destino_redirecionamento.host,'idp.sp.gov.br');assert.equal(s.cookies_enviados[0].cookies[0].enviado,true);
 assert.equal(s.cookies_enviados[0].cookies[1].enviado,false);assert.equal(s.bloqueados[0].host,'api.hcaptcha.com');assert.equal(JSON.stringify(s).includes('SEGREDO'),false);r.fechar();
});
