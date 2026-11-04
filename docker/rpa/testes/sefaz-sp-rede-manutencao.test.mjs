import test from 'node:test';import assert from 'node:assert/strict';
import {cookiesRecebidosSp,rotaPublicaSp,observarRedeManutencaoSp}from'../src/sefaz-sp/rede-manutencao.mjs';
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
