import test from 'node:test';import assert from 'node:assert/strict';
import { admissaoMonitorDedicadoSp, rodadaMonitorDedicadoSp, lerAbaMonitorSp, esperaLoginMonitorSp } from '../src/sefaz-sp/monitor-dedicado.mjs';
import { mkdtemp, rm } from 'node:fs/promises';import { tmpdir } from 'node:os';import { join } from 'node:path';import { spawnSync } from 'node:child_process';
const agora = new Date('2026-11-05T20:10:00Z');
const r = { estado: 'APLICACAO_ATIVA', conteudo_autenticado: { mesma_rota: true, formulario: true, sair: true, erro: false } };
test('prazo dentro do executor encerra o grupo e libera flock após conexão que nunca termina',async()=>{
 const dir=await mkdtemp(join(tmpdir(),'sp-monitor-timeout-')),lock=join(dir,'executor.lock');
 try{
  const modulo=new URL('../src/sefaz-al/trava.mjs',import.meta.url).href;
  const fonte=`import{adquirirTravaAl}from ${JSON.stringify(modulo)};await adquirirTravaAl(process.argv[1]);setInterval(()=>{},1000);`;
  const r=spawnSync('timeout',['--signal=TERM','--kill-after=1s','1s',process.execPath,'--input-type=module','-e',fonte,lock],{timeout:4000});
  assert.equal(r.status,124);assert.equal(spawnSync('flock',['--nonblock',lock,'true'],{timeout:2000}).status,0);
 }finally{await rm(dir,{recursive:true,force:true})}
});
test('monitor SP inspeciona só páginas de origem e libera a conexão mesmo em falha, sem aguardar iframe', async () => {
  const calls=[];
  const cdp={send:async(m,p,s)=>{calls.push(m);
    if(m==='Target.getTargets')return{targetInfos:[{type:'iframe',url:'https://newassets.hcaptcha.com/widget',targetId:'iframe'},{type:'page',url:'https://sso.acesso.gov.br/login?state=SEGREDO',targetId:'login'}]};
    if(m==='Target.attachToTarget'){assert.equal(p.targetId,'login');return{sessionId:'s'};}
    if(m==='Runtime.evaluate'){assert.equal(s,'s');return{result:{value:{formulario:false,erros:['ERL0000900','CPF_OMITIDO']}}};}
    assert.equal(m,'Target.detachFromTarget');
  }};
  const aba=await lerAbaMonitorSp(cdp);assert.deepEqual(aba,{formulario:false,erros_govbr:['ERL0000900']});
  const estado=esperaLoginMonitorSp(aba,agora);assert.equal(estado.estado,'LOGIN_GOVBR_RECUSADO');
  assert.equal(estado.rede_nesta_rodada,false);assert.equal(estado.admissao,false);assert(!JSON.stringify(estado).includes('SEGREDO'));
  assert.equal(calls.at(-1),'Target.detachFromTarget');assert(!calls.includes('Page.navigate'));
});
test('monitor SP erro de leitura local não deixa a sessão CDP anexada',async()=>{
  let soltou=false;
  await assert.rejects(()=>lerAbaMonitorSp({send:async m=>{
    if(m==='Target.getTargets')return{targetInfos:[{type:'page',url:'https://sso.acesso.gov.br/login',targetId:'login'}]};
    if(m==='Target.attachToTarget')return{sessionId:'s'};
    if(m==='Runtime.evaluate')throw Error('SEM_RESPOSTA');
    if(m==='Target.detachFromTarget')soltou=true;
  }}),/SEM_RESPOSTA/);assert(soltou);
});
test('monitor SP exige leitura recente do servidor; cookies/processo/HTTP200 não admitem sozinhos', async () => {
  const s = await rodadaMonitorDedicadoSp({ agora, verificar: async () => r });
  assert(admissaoMonitorDedicadoSp(s, agora));assert(!admissaoMonitorDedicadoSp(s, new Date(+agora + 361000)));
  assert(!admissaoMonitorDedicadoSp(s, new Date(+agora - 1)));
  assert(!admissaoMonitorDedicadoSp({ ...s, servidor_confirmado: false }, agora));
  const ruim = await rodadaMonitorDedicadoSp({ agora, verificar: async () => ({ ...r, conteudo_autenticado: { formulario: false } }) });
  assert.equal(ruim.admissao, false);assert.equal(ruim.pausado, true);
});
test('monitor SP pausa perda de sessão e não faz login repetido; fora da janela aguarda sem rede', async () => {
  const s = await rodadaMonitorDedicadoSp({ agora, verificar: async () => ({ estado: 'AGUARDANDO_INTERVENCAO_HUMANA' }) });
  assert.equal(s.pausado, true);
  assert.equal((await rodadaMonitorDedicadoSp({ anterior: s, agora, verificar: () => assert.fail() })).rede_nesta_rodada, false);
  const fora = await rodadaMonitorDedicadoSp({ agora: new Date('2026-11-06T02:00:00Z'), verificar: () => assert.fail() });
  assert.equal(fora.estado, 'AGUARDANDO_JANELA_BRT');assert.equal(fora.admissao, false);
});
test('falha da leitura invalida a sessão imediatamente e não expõe erro privado', async () => {
  const s = await rodadaMonitorDedicadoSp({ agora, verificar: async () => { throw Error('url-com-token-privado'); } });
  assert.equal(s.admissao, false);assert.equal(s.pausado, true);assert.equal(s.estado, 'VERIFICACAO_INDETERMINADA');
  assert(!JSON.stringify(s).includes('token-privado'));
});
