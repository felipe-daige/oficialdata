import test from'node:test';import assert from'node:assert/strict';
import{conferirPedidoCertificadoGovbrSp,criarClienteCertificadoGovbrSp,retomarAntesDoCertificadoSp,intervencaoCaptchaCertificadoSp,classificarDesafioCertificadoSp}from'../src/sefaz-sp/certificado-govbr.mjs';
test('SP não compra classificação nem pede resolução de imagem ausente ou recusa do widget',()=>{
 assert.equal(classificarDesafioCertificadoSp({visivel:true,erro:true}), 'RECUSA_VISUAL_SEM_IMAGEM');
 assert.equal(classificarDesafioCertificadoSp({visivel:true}), 'DESAFIO_SEM_IMAGEM_CLASSIFICAVEL');
 assert.equal(classificarDesafioCertificadoSp({visivel:false,erro:true}), 'SEM_DESAFIO_VISIVEL');
 assert.equal(classificarDesafioCertificadoSp({visivel:true,ladrilhos:9}), 'IMAGEM_REQUER_CONFERENCIA');
 assert.equal(classificarDesafioCertificadoSp({visivel:true,canvas:1}), 'IMAGEM_REQUER_CONFERENCIA');
 assert(!intervencaoCaptchaCertificadoSp({estado:'CAPTCHA_RECUSADO_SEM_POST_CERTIFICADO',post_certificado:0,emissao:false},false));
});
test('SP intervenção visual só é aberta após desafio concreto e sem POST anterior',()=>{
 const r={estado:'DESAFIO_VISUAL_IDENTIFICADO_SEM_RESOLVER',post_certificado:0,emissao:false};
 assert(intervencaoCaptchaCertificadoSp(r,false));assert(!intervencaoCaptchaCertificadoSp(r,true));
 assert(!intervencaoCaptchaCertificadoSp({...r,post_certificado:1},false));
 assert(!intervencaoCaptchaCertificadoSp({...r,estado:'INDETERMINADO_SEM_REPETICAO'},false));
});
test('SP só retoma uma saída anterior comprovadamente antes do POST, sem captura de envio',()=>{
 const r={estado:'INDETERMINADO_SEM_REPETICAO',post_certificado:0,emissao:false};
 assert(retomarAntesDoCertificadoSp(r,['ERRO_EXPERIMENTO'],'LOGIN_NATIVO_NAO_ENCONTRADO'));
 assert(!retomarAntesDoCertificadoSp({...r,post_certificado:1},['ERRO_EXPERIMENTO'],'LOGIN_NATIVO_NAO_ENCONTRADO'));
 assert(!retomarAntesDoCertificadoSp(r,['CERTIFICADO_POST_RESERVADO','ERRO_EXPERIMENTO'],'LOGIN_NATIVO_NAO_ENCONTRADO'));
 assert(!retomarAntesDoCertificadoSp(r,['ERRO_EXPERIMENTO'],'OUTRA_FALHA'));
});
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
