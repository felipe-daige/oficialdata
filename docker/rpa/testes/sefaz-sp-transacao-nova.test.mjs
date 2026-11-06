import test from 'node:test';import assert from 'node:assert/strict';
import { criarLimitesTransacaoSp, operadorVncConectadoSp, cookiesTransacaoSp, autorizarEtapaTransacaoSp, observarFormularioNativoSp, padroesIntercepcaoPassivaSp, podeContinuarCertificadoSp, classificarPedidoGovbrSp, interpretarRetornoQrSp } from '../src/sefaz-sp/transacao-nova.mjs';
test('401 auxiliarQR não é falha de login quando cliente publica espera; token nunca entra no resumo',()=>{
 assert.equal(interpretarRetornoQrSp(401,'{"status":"AUTHORIZATION_PENDING"}').estado,'ESPERA_PREVISTA_PELO_CLIENTE_NATIVO');
 assert.equal(interpretarRetornoQrSp(401,'{"status":"SLOW_DOWN"}').estado,'ESPERA_PREVISTA_PELO_CLIENTE_NATIVO');
 assert.equal(interpretarRetornoQrSp(401,'semjson').estado,'INDETERMINADO');
 const r=interpretarRetornoQrSp(200,'{"token":"SEGREDO_QR","status":"PRIVADO"}');assert(r.token_presente);assert(!JSON.stringify(r).includes('SEGREDO_QR'));assert(!JSON.stringify(r).includes('PRIVADO'));
});
test('POSTs JSON nativos de QR não se confundem com identificaçãoCPF ou entregaQR',()=>{
 const u='https://sso.acesso.gov.br/login';
 for(const op of['generate-qrcode','verify-qrcode-status'])assert.equal(classificarPedidoGovbrSp(u+'?operation='+op,'POST','{}'),'QR_AUXILIAR');
 assert.equal(classificarPedidoGovbrSp(u,'POST','operation=enter-account-id&_csrf=ficticio'),'IDENTIFICACAO_CPF');
 assert.equal(classificarPedidoGovbrSp(u,'POST','operation=qrcode-login'),'LOGIN_QR');
 assert.equal(classificarPedidoGovbrSp(u,'POST',undefined),'OPERACAO_NAO_CLASSIFICADA');
});
test('modo passivo só continua certificado após uma identificaçãoCPF comprovada e oferta nativa',()=>{
 const r={senha:true,certificado:true,operacao:'enter-account-id',envios:1,jaClicou:false};assert(podeContinuarCertificadoSp(r));
 for(const e of[{senha:false},{certificado:false},{operacao:'qrcode-login'},{operacao:undefined},{envios:0},{envios:2},{jaClicou:true}])assert(!podeContinuarCertificadoSp({...r,...e}));
});
test('modo passivo não intercepta govbr/login/authorize ou hCaptcha, preservando guardas emissor/A1',()=>{
 const p=padroesIntercepcaoPassivaSp(), intercepta=u=>p.some(x=>u.startsWith(x.urlPattern.slice(0,-1)));
 for(const u of['https://sso.acesso.gov.br/login','https://sso.acesso.gov.br/authorize','https://api.hcaptcha.com/checkcaptcha/teste','https://newassets.hcaptcha.com/widget'])assert(!intercepta(u));
 assert(intercepta('https://certificado.sso.acesso.gov.br/login'));
 assert(intercepta('https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/EmitirECND/BaixarCertidao'));
});
import { createHash } from 'node:crypto';
test('observação do formulário é síncrona e pareia CSRF sem consulta ao renderer pausado', () => {
  const segredo='CSRF_SECRETO_TESTE',snap={csrf_sha256:createHash('sha256').update(segredo).digest('hex')};
  const r=observarFormularioNativoSp('https://sso.acesso.gov.br/login','operation=enter-account-id&_csrf='+segredo+'&accountId=CPF_OMITIDO&h-captcha-response=TOKEN_TESTE',snap);
  assert.equal(r.csrf_igual_ao_dom,true);assert.equal(r.sem_consulta_dom_no_interceptor,true);assert.equal(typeof r.then,'undefined');
  const s=JSON.stringify(r);for(const v of[segredo,'CPF_OMITIDO','TOKEN_TESTE'])assert(!s.includes(v));
  assert.equal(observarFormularioNativoSp('https://sso.acesso.gov.br/login','operation=qrcode-login',snap).operacao_nativa,'qrcode-login');
  assert.equal(observarFormularioNativoSp('https://sso.acesso.gov.br/login',undefined,snap).corpo_disponivel,false);
});
test('diagnóstico govbr fora da janela não autoriza conferência do emissor SIDEB', () => {
  assert.deepEqual(autorizarEtapaTransacaoSp(false, true),{autenticar:true,conferirSideb:false});
  assert.deepEqual(autorizarEtapaTransacaoSp(false, false),{autenticar:false,conferirSideb:false});
  assert.deepEqual(autorizarEtapaTransacaoSp(true, true),{autenticar:true,conferirSideb:true});
});
test('cookies entre camadas retêm atributos/bloqueio e igualdade por hash, nunca valor bruto', () => {
  const cookie={name:'SESSAO',domain:'idp.sp.gov.br',path:'/',value:'SEGREDO_NAO_PUBLICAR'};
  const r=cookiesTransacaoSp([{cookie,blockedReasons:[]},{cookie,blockedReasons:['SecureOnly']},{cookie}]);
  assert.deepEqual(r.map(x=>x.enviado),[true,false,null]);assert.equal(r[0].valor_sha256,r[1].valor_sha256);
  assert(!JSON.stringify(r).includes(cookie.value));
});
test('transação só inicia após conexão VNC estabelecida, não por listener ou outra porta', () => {
  const linha = '0: 130012AC:1718 00000000:0000 01 00000000:00000000';
  assert(operadorVncConectadoSp(linha));assert(!operadorVncConectadoSp(linha.replace(' 01 ', ' 0A ')));
  assert(!operadorVncConectadoSp(linha.replace(':1718', ':1719')));assert(!operadorVncConectadoSp(''));
});
test('transação comparável limita identificação nativa e não permite envio de senha', () => {
  const l = criarLimitesTransacaoSp(), u = 'https://sso.acesso.gov.br/login';
  assert.equal(l.permitir(u, 'POST', 'operation=enter-account-id&accountId=teste'), 'CONTINUAR');
  assert.throws(() => l.permitir(u, 'POST', 'operation=enter-account-id'));
  assert.throws(() => criarLimitesTransacaoSp().permitir(u, 'POST', 'operation=enter-password'));
});
test('captcha e certificado únicos não abrem permissão de emitir ou baixar', () => {
  const l = criarLimitesTransacaoSp(), u = 'https://api.hcaptcha.com/checkcaptcha/chave/desafio';
  assert.equal(l.permitir(u, 'POST', ''), 'CONTINUAR');assert.throws(() => l.permitir(u, 'POST', ''));
  assert.equal(l.permitir('https://certificado.sso.acesso.gov.br/login', 'POST', ''), 'CERTIFICADO');
  assert.throws(() => l.permitir('https://certificado.sso.acesso.gov.br/login', 'POST', ''));
  assert.equal(l.permitir('https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/Emitir', 'POST', ''), 'BLOQUEAR');
  assert.equal(l.permitir('https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/EmitirECND/BaixarCertidao', 'GET'), 'BLOQUEAR');
});
