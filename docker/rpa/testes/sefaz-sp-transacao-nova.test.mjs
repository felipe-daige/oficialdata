import test from 'node:test';import assert from 'node:assert/strict';
import { criarLimitesTransacaoSp, operadorVncConectadoSp, cookiesTransacaoSp } from '../src/sefaz-sp/transacao-nova.mjs';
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
