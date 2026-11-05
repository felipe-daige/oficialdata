import test from 'node:test';import assert from 'node:assert/strict';
import { conferirDestinoCertificadoSe, conferirTitularSe, criarClienteCertificadoSe, conferirTlsCertificadoSe } from '../src/sefaz-se/certificado.mjs';
const url = new URL('https://portal-cert.apps.sefaz.se.gov.br/auth/realms/fazendario/protocol/openid-connect/auth');
for (const [k,v] of Object.entries({ scope:'openid',state:'estado-teste',response_type:'code',client_id:'broker',redirect_uri:'https://portal.apps.sefaz.se.gov.br/auth/realms/fazendario/broker/login-certificado/endpoint',nonce:'nonce-teste' })) url.searchParams.set(k,v);
const certificado = { subject:'O=ICP-Brasil\nCN=F D D SERVICOS LTDA:63112970000107', validFrom:'2026-01-01',validTo:'2027-12-01' };
test('SE preflight TLS recusa PFX ausente antes da rede, sem expor caminho ou senha', async () => {
 await assert.rejects(conferirTlsCertificadoSe('/tmp/a1-se-ausente-nao-usar','SEGREDO_SE_TESTE'),e=>e.message==='A1_SE_TLS_LOCAL_INDISPONIVEL');
});
test('SE certificado só aceita destino oficial, callback correto e parâmetros únicos', () => {
 assert.equal(conferirDestinoCertificadoSe(url.href).hostname,url.hostname);
 for(const u of [url.href.replace('portal-cert.apps.sefaz.se.gov.br','outro.gov.br'),url.href+'&state=repetido',url.href.replace('https:','http:'),url.href+'#x']) assert.throws(()=>conferirDestinoCertificadoSe(u));
 const x=new URL(url);x.searchParams.set('redirect_uri','https://outro.gov.br/callback');assert.throws(()=>conferirDestinoCertificadoSe(x));
});
test('SE confere CNPJ no titular e validade, não no emissor ou outro campo', () => {
 assert(conferirTitularSe(certificado.subject,certificado.validFrom,certificado.validTo,Date.parse('2026-11-04')));
 for(const s of ['O=63112970000107\nCN=Outro:44230464000160','CN=Pessoa:12345678901','O=63112970000107']) assert.equal(conferirTitularSe(s,certificado.validFrom,certificado.validTo),false);
 assert.equal(conferirTitularSe(certificado.subject,'2027-01-01','2027-12-01',Date.parse('2026-11-04')),false);
 assert.equal(conferirTitularSe(certificado.subject,'2025-01-01','2026-01-01',Date.parse('2026-11-04')),false);
});
test('SE reserva antes do único GET e não segue redirect nem transmite chave à captura', async () => {
 let n=0;const eventos=[];const f=criarClienteCertificadoSe({certificado,senha:'SEGREDO_LOCAL_TESTE',registrar:async(t,d)=>eventos.push([t,d]),transporte:async()=>{assert.equal(eventos[0][0],'CERTIFICADO_GET_RESERVADO');n++;return{http:302,headers:{location:'https://portal.apps.sefaz.se.gov.br/callback'},bytes:Buffer.from('')};}});
 assert.equal((await f(url)).http,302);await assert.rejects(f(url));assert.equal(n,1);assert(!JSON.stringify(eventos).includes('SEGREDO_LOCAL_TESTE'));
 const g=criarClienteCertificadoSe({certificado,registrar:async()=>{throw Error('disco');},transporte:async()=>assert.fail()});await assert.rejects(g(url));
});
