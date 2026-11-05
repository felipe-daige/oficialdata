import test from'node:test';import assert from'node:assert/strict';import{interpretarDiagnosticoSp}from'../src/sefaz-sp/diagnostico-resultado.mjs';
test('SP login200/cookies enviados/scopeoffline não viram recuperação ou refresh concedido',()=>{
 const r=interpretarDiagnosticoSp({estado:'AGUARDANDO_HUMANO',login:true,http_entrada:200},{pedidos:[{host:'idp.sp.gov.br',rota:'/auth',autenticacao:{prompt:'none',max_age:0,escopos:['openid','offline_access']}}],cookies_enviados:[{host:'www4.fazenda.sp.gov.br',cookies:[{nome:'FedAuth',enviado:true}]}],respostas:[{host:'sso.acesso.gov.br',rota:'/login',http:200}]});
 assert.equal(r.estado,'LOGIN_REQUER_AUTENTICACAO_OFICIAL');assert.equal(r.autenticacao_recuperada,false);assert.equal(r.autonomia_comprovada,false);assert.equal(r.ttl,'NAO_MEDIDO');
 assert.equal(r.sinais_autenticacao[0].pedido_silencioso,true);assert.equal(r.sinais_autenticacao[0].max_age,0);assert.match(r.refresh_concedido,/NAO_DETERMINADO/);
});
test('SP formulário autenticado não encerra validação funcional nem demonstra necessidade humana',()=>{
 const r=interpretarDiagnosticoSp({http_entrada:200,emissor:true,autenticado:true,formulario:true,login:false},{});
 assert.equal(r.estado,'FORMULARIO_REQUER_VALIDACAO_INTERATIVA');assert.equal(r.autonomia_comprovada,false);assert.equal(r.necessidade_humana_demonstrada,false);
 assert.equal(interpretarDiagnosticoSp({http_entrada:500},{}).estado,'RESULTADO_INDETERMINADO');
 assert.equal(interpretarDiagnosticoSp({http_entrada:200,emissor:true,autenticado:true,formulario:true,login:false,erroSessao:true},{}).autenticacao_recuperada,false);
});
