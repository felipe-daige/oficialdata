import test from 'node:test';import assert from 'node:assert/strict';
import { etapaCaptchaSp, metadadosPedidoCaptchaSp, respostaCaptchaSp, conclusaoCaptchaSp, snapshotSessaoGovSp, metadadosHeadersGovSp, metadadosRetornoGovSp, compararContinuidadeGovSp } from '../src/sefaz-sp/diagnostico-captcha.mjs';
test('SP sem captura de cookie/CSRF não declara quebra de continuidade',()=>{
 assert.deepEqual(compararContinuidadeGovSp(null,{},{}),{csrf_igual_ao_dom:null,cookie_sessao_igual_ao_snapshot:null});
 const snapshot={csrf_sha256:'a',sessao_sha256:'c'},p={csrf_sha256:'b'},headers={cookies:[{nome:'Session_Gov_Br_Prod',enviado:true,sessao_sha256:'c'}]};
 assert.deepEqual(compararContinuidadeGovSp(snapshot,p,headers),{csrf_igual_ao_dom:false,cookie_sessao_igual_ao_snapshot:true});
 assert.equal(compararContinuidadeGovSp(snapshot,p,{cookies:[{...headers.cookies[0],enviado:null}]}).cookie_sessao_igual_ao_snapshot,null);
});
test('SP retorno de sessão preserva prazo/Date sem cookie em claro; ausência de captura é distinta de bloqueio',()=>{
 const r=metadadosRetornoGovSp({'Date':'Thu, 05 Nov 2026 20:48:24 GMT','Set-Cookie':'Session_Gov_Br_Prod=SEGREDO; Max-Age=0; Secure; HttpOnly\nINGRESSCOOKIE=OUTRO-SEGREDO; Path=/'});
 assert.equal(r.date_servidor,'2026-11-05T20:48:24.000Z');assert.equal(r.cookies[0].max_age,0);assert(!JSON.stringify(r).includes('SEGREDO'));
 assert.equal(metadadosHeadersGovSp('https://sso.acesso.gov.br/login',{},[{cookie:{domain:'.sso.acesso.gov.br'}}]).cookies[0].enviado,null);
 assert.equal(metadadosHeadersGovSp('https://sso.acesso.gov.br/login').cookie_header_presente,null);
});
test('SP continuidade compara CSRF/cookie/authorization sem persistir seus valores ou confundir cookie com autenticação',()=>{
 const url='https://sso.acesso.gov.br/login?client_id=CLIENTE&authorization_id=AUTORIZACAO-SECRETA';
 const cookie={name:'Session_Gov_Br_Prod',value:'COOKIE-SECRETO',domain:'.sso.acesso.gov.br',secure:true,httpOnly:true,session:true};
 const s=snapshotSessaoGovSp({url,csrf:'CSRF-SECRETO',cookies:[cookie]});
 const p=metadadosPedidoCaptchaSp('_csrf=CSRF-SECRETO');assert.equal(s.csrf_sha256,p.csrf_sha256);assert.equal(s.autenticacao_servidor_comprovada,false);
 const h=metadadosHeadersGovSp(url,{Origin:'https://sso.acesso.gov.br',Referer:url,'Content-Type':'application/x-www-form-urlencoded',Cookie:'Session_Gov_Br_Prod=COOKIE-SECRETO'},[{cookie,blockedReasons:[]}]);
 assert(h.origin_confere);assert(h.referer_authorization_confere);assert(h.cookie_header_presente);assert.equal(h.cookies[0].sessao_sha256,s.sessao_sha256);assert(h.cookies[0].enviado);
 assert.equal(metadadosHeadersGovSp(url,{Referer:url.replace('AUTORIZACAO-SECRETA','OUTRA')},[{cookie,blockedReasons:['DomainMismatch']}]).referer_authorization_confere,false);
 for(const segredo of ['COOKIE-SECRETO','CSRF-SECRETO','AUTORIZACAO-SECRETA'])assert(!JSON.stringify({s,h,p}).includes(segredo));
});
test('SP diagnóstico descarta identidade/senha/CSRF/valor do token antes de persistir pedido gov.br',()=>{
  const p=metadadosPedidoCaptchaSp('accountId=CPF-SECRETO&password=SENHA-SECRETA&_csrf=CSRF-SECRETO&h-captcha-response=TOKEN-NATIVO&operation=enter-account-id');
  for(const s of ['CPF-SECRETO','SENHA-SECRETA','CSRF-SECRETO','TOKEN-NATIVO'])assert(!JSON.stringify(p).includes(s));
  assert(p.captcha_presente);assert(p.identidade_presente);assert.equal(p.captcha_tamanho,12);
});
test('SP diferencia recusa do widget de consumo do token pelo gov.br sem atribuir causa ao código ERL',()=>{
  const h=respostaCaptchaSp('VALIDACAO_HCAPTCHA',200,JSON.stringify({pass:true,generated_pass_UUID:'token-nativo',expiration:120}));
  const g={...respostaCaptchaSp('CONSUMO_GOVBR',200,'Captcha inválido. ERL0000900'),pedido:metadadosPedidoCaptchaSp('h-captcha-response=token-nativo')};
  assert.equal(g.atribuicao_http,'RESPOSTA_FINAL_DA_CADEIA_CAPTURADA');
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
