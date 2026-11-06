import test from 'node:test';import assert from 'node:assert/strict';
import { planoRecuperacaoExecutorSp, recuperarExecutorOficialSp } from '../src/sefaz-sp/recuperacao-executor.mjs';
test('reinício admite uma única reentrada oficial na janela, reserva antes da rede e sem loop',async()=>{
 let rede=0,reservado=false;const plano={reinicio_observado:true};
 const reservar=async()=>{if(reservado)throw Object.assign(Error('existente'),{code:'EEXIST'});reservado=true};
 assert.equal((await recuperarExecutorOficialSp({plano,janela:false,reservar,verificar:()=>assert.fail()})).rede_nesta_rodada,false);assert(!reservado);
 const pendente=planoRecuperacaoExecutorSp({chrome,anterior:{chrome,recuperacao_pendente:true},cookieGovbrPresente:true});
 assert.equal(pendente.reinicio_observado,false);assert.equal(pendente.recuperacao_pendente,true);
 const verificar=async()=>{assert(reservado);rede++;return{estado:'LOGIN_NECESSARIO',admissao:false}};
 await recuperarExecutorOficialSp({plano,janela:true,reservar,verificar});
 await recuperarExecutorOficialSp({plano,janela:true,reservar,verificar});assert.equal(rede,1);
 await assert.rejects(recuperarExecutorOficialSp({plano,janela:true,reservar:async()=>{throw Error('DISCO')},verificar:()=>assert.fail()}),/DISCO/);
});
const chrome={pid:10,inicio:'100'};
test('reinício ou perda do cookie exige recuperação oficial sem autorizar atendimento ou importar cookies',()=>{
 const r=planoRecuperacaoExecutorSp({chrome:{pid:11,inicio:'200'},anterior:{chrome,cookie_govbr_presente:true},cookieGovbrPresente:false,servidorConfirmado:true});
 assert.equal(r.estado,'RECUPERACAO_OFICIAL_NECESSARIA');assert(r.reinicio_observado);assert(r.perda_cookie_observada);
 assert.equal(r.admissao,false);assert.equal(r.reinjetar_cookies_antigos,false);assert.equal(r.autenticar_automaticamente,false);assert.equal(r.repetir_login,false);
});
test('cookie presente e processo igual não substituem confirmação nova do servidor e autenticador homologado',()=>{
 const r=planoRecuperacaoExecutorSp({chrome,anterior:{chrome,cookie_govbr_presente:true},cookieGovbrPresente:true});
 assert.equal(r.estado,'AUTENTICACAO_NAO_COMPROVADA');assert.equal(r.admissao,false);assert.equal(r.autenticador_autonomo_homologado,false);
 const s=planoRecuperacaoExecutorSp({chrome,cookieGovbrPresente:true,servidorConfirmado:true});assert.equal(s.admissao,false);
});
