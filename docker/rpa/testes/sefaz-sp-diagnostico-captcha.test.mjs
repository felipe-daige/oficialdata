import test from 'node:test';import assert from 'node:assert/strict';
import { etapaCaptchaSp, metadadosPedidoCaptchaSp, respostaCaptchaSp, conclusaoCaptchaSp } from '../src/sefaz-sp/diagnostico-captcha.mjs';
test('SP diagnóstico descarta identidade/senha/CSRF/valor do token antes de persistir pedido gov.br',()=>{
  const p=metadadosPedidoCaptchaSp('accountId=CPF-SECRETO&password=SENHA-SECRETA&_csrf=CSRF-SECRETO&h-captcha-response=TOKEN-NATIVO&operation=enter-account-id');
  for(const s of ['CPF-SECRETO','SENHA-SECRETA','CSRF-SECRETO','TOKEN-NATIVO'])assert(!JSON.stringify(p).includes(s));
  assert(p.captcha_presente);assert(p.identidade_presente);assert.equal(p.captcha_tamanho,12);
});
test('SP diferencia recusa do widget de consumo do token pelo gov.br sem atribuir causa ao código ERL',()=>{
  const h=respostaCaptchaSp('VALIDACAO_HCAPTCHA',200,JSON.stringify({pass:true,generated_pass_UUID:'token-nativo',expiration:120}));
  const g={...respostaCaptchaSp('CONSUMO_GOVBR',200,'Captcha inválido. ERL0000900'),pedido:metadadosPedidoCaptchaSp('h-captcha-response=token-nativo')};
  assert.equal(conclusaoCaptchaSp([h,g]),'GOVBR_RECUSOU_TOKEN_PAREADO_DO_HCAPTCHA');
  assert.equal(conclusaoCaptchaSp([{...h,aprovado:false},g]),'HCAPTCHA_NAO_APROVOU_A_CONFIRMACAO');
  assert.equal(conclusaoCaptchaSp([g]),'INDETERMINADO_FALTA_PAREAMENTO');
  assert.equal(conclusaoCaptchaSp([h,{...g,pedido:metadadosPedidoCaptchaSp('_csrf=presente')}]),'GOVBR_RECEBEU_PEDIDO_SEM_TOKEN_APOS_HCAPTCHA_APROVADO');
  assert.equal(conclusaoCaptchaSp([h,{...g,pedido:metadadosPedidoCaptchaSp('h-captcha-response=outro')}]),'TOKEN_ENVIADO_DIFERE_DA_CAPTURA_DO_WIDGET');
});
test('SP captura só os dois destinos medidos e resposta parcial não prova recusa remota',()=>{
  assert.equal(etapaCaptchaSp('https://sso.acesso.gov.br/login?state=secreto'),'CONSUMO_GOVBR');
  assert.equal(etapaCaptchaSp('https://api.hcaptcha.com/checkcaptcha/chave/id'),'VALIDACAO_HCAPTCHA');
  for(const u of ['http://sso.acesso.gov.br/login','https://externo.example/login','https://api.hcaptcha.com/getcaptcha/chave'])assert.equal(etapaCaptchaSp(u),null);
  assert.equal(respostaCaptchaSp('VALIDACAO_HCAPTCHA',200,'html').json_conferido,false);
  assert.equal(conclusaoCaptchaSp([respostaCaptchaSp('VALIDACAO_HCAPTCHA',200,'html')]),'INDETERMINADO_FALTA_PAREAMENTO');
});
