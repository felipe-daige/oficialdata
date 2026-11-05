import test from'node:test';import assert from'node:assert/strict';
import{conferirPedidoCertificadoGovbrSp,criarClienteCertificadoGovbrSp}from'../src/sefaz-sp/certificado-govbr.mjs';
const p={url:'https://certificado.sso.acesso.gov.br/login?client_id=idp-sp&authorization_id=identificador-nativo',metodo:'POST',corpo:'operation=login-certificate&_csrf=csrf-nativo&h-captcha-response=token-nativo'};
const certificado={subject:'CN=F D D SERVICOS LTDA:63112970000107',validFrom:'2026-01-01',validTo:'2027-01-01'};
test('SP mTLS só aceita POST nativo do destino oficial, sem trocar identidade ou OAuth',()=>{
 assert.equal(conferirPedidoCertificadoGovbrSp(p).hostname,'certificado.sso.acesso.gov.br');
 for(const q of[{...p,url:p.url.replace('certificado.sso.acesso.gov.br','externo.example')},{...p,metodo:'GET'},{...p,corpo:p.corpo+'&operation=outra'},{...p,corpo:p.corpo+'&accountId=123'},{...p,url:p.url+'&prompt=none'}])assert.throws(()=>conferirPedidoCertificadoGovbrSp(q));
});
test('SP reserva cifrada precede um único POST e preserva resposta 2FA/recusa sem seguir redirect',async()=>{
 const passos=[],post=criarClienteCertificadoGovbrSp({certificado,registrar:async(t,v)=>passos.push(t),transporte:async q=>{assert.equal(q.corpo,p.corpo);passos.push('POST');return{http:302,headers:{location:'https://sso.acesso.gov.br/2fa'},bytes:Buffer.alloc(0)};}});
 const r=await post(p);assert.equal(r.http,302);assert.deepEqual(passos,['CERTIFICADO_POST_RESERVADO','POST','CERTIFICADO_RETORNO']);
 await assert.rejects(()=>post(p),/SEM_REPETICAO/);
});
test('SP sem checkpoint durável ou certificado de outro titular não autentica',async()=>{
 const post=criarClienteCertificadoGovbrSp({certificado,registrar:async()=>{throw Error('DISCO');},transporte:()=>assert.fail()});await assert.rejects(()=>post(p),/DISCO/);
 assert.throws(()=>criarClienteCertificadoGovbrSp({certificado:{...certificado,subject:'CN=OUTRO:44230464000200'},registrar:async()=>{}}),/TITULAR/);
});
