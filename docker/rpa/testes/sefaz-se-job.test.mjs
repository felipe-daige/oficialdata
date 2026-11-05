import test from 'node:test';import assert from 'node:assert/strict';
import { mkdtemp, readFile, writeFile } from 'node:fs/promises';import{tmpdir}from'node:os';import{join}from'node:path';
import { criarAtendimentoSe } from '../src/sefaz-se/certidao.mjs';
import { abrirSe, gravarSe, registrarSe } from '../src/sefaz-se/arquivos.mjs';
import { EMISSOR_SE, REPORT_SE, pedidoEmissorSe, reportDoRetornoSe } from '../src/sefaz-se/contrato.mjs';
const p={documento:'63112970000107',pedido_id:'12345678-1234-4234-8234-123456789012',responsavel_id:'9390000000001'},token='segredo-de-teste-se-comprido';
test('SE contrato recusa outro alvo/campos e report externo ou travessia',()=>{
 assert(pedidoEmissorSe(EMISSOR_SE,'POST',JSON.stringify({cdPessoa:p.documento,tpPessoa:'PJN'}),p.documento));
 assert(!pedidoEmissorSe(EMISSOR_SE,'POST',JSON.stringify({cdPessoa:p.documento,tpPessoa:'PJN',extra:true}),p.documento));
 assert(!pedidoEmissorSe(EMISSOR_SE,'POST',JSON.stringify({cdPessoa:'44230464000200',tpPessoa:'PJN'}),p.documento));
 assert.equal(reportDoRetornoSe({dados:{templateCertidao:'certidao_negativa',nrCertidao:1,anoCertidao:2026}}),REPORT_SE+'certidao_negativa?nrCertidao=1&anoCertidao=2026');
 assert.throws(()=>reportDoRetornoSe({dados:{templateCertidao:'../../fora'}}));
});
test('SE sem autorização não cria emissão ou abre Chrome',async()=>{
 const base=await mkdtemp(join(tmpdir(),'se-nao-'));
 const a=criarAtendimentoSe({base,token,comChrome:()=>assert.fail()});
 assert.equal((await a.consultar(p)).codigo,'SE_EMISSAO_NAO_AUTORIZADA');
});
test('SE queda após resposta recupera só GET e replay não usa origem, Chrome ou POST',async()=>{
 const base=await mkdtemp(join(tmpdir(),'se-rec-')),{dir}=await abrirSe(base,p,true),privado=registrarSe(dir,token);let gets=0;
 await gravarSe(dir,'emissao.json',JSON.stringify(p));
 await privado('CHECKPOINT_PRE_EMISSAO',{url:EMISSOR_SE,headers:{Authorization:'Bearer segredo-sintetico'}});
 await privado('EMISSAO_RETORNO',{http:201,bytes:Buffer.from(JSON.stringify({cdRetorno:201,dados:{templateCertidao:'certidao_negativa',nrCertidao:1,anoCertidao:2026}}))});
 const a=criarAtendimentoSe({base,token,emitir:true,autorizacao:{...p,max_emissoes:1},comChrome:()=>assert.fail(),preparar:()=>assert.fail(),baixar:async(url,headers)=>{
  gets++;assert.equal(url,REPORT_SE+'certidao_negativa?nrCertidao=1&anoCertidao=2026');assert.equal(headers.Authorization,'Bearer segredo-sintetico');return{http:200,bytes:Buffer.from('%PDF-1.7\nPDF sintético de teste')};
 }});
 const r=await a.consultar(p);assert.equal(r.estado,'SUCESSO');assert.equal(r.emissao_nova,false);assert.equal(gets,1);
 const replay=await a.consultar(p);assert.equal(replay.sha256,r.sha256);assert.equal(gets,1);
 assert.equal((await a.consultar({...p,responsavel_id:'9390000000002'})).codigo,'INTENCAO_SE_CONFLITANTE');assert.equal(gets,1);
 await writeFile(join(dir,'original.pdf'),'%PDF-alterado');assert.equal((await a.consultar(p)).estado,'FALHA');assert.equal(gets,1);
 const reserva=await readFile(join(dir,'emissao.json'),'utf8');assert(!reserva.includes('segredo'));
});
test('SE intenção indeterminada sem resposta nunca reenvia emissão',async()=>{
 const base=await mkdtemp(join(tmpdir(),'se-inc-')),{dir}=await abrirSe(base,p,true);await gravarSe(dir,'emissao.json',JSON.stringify(p));
 const a=criarAtendimentoSe({base,token,emitir:true,autorizacao:{...p,max_emissoes:1},comChrome:()=>assert.fail(),preparar:()=>assert.fail(),baixar:()=>assert.fail()});
 assert.equal((await a.consultar(p)).codigo,'SE_CHECKPOINT_INDETERMINADO_SEM_REEMISSAO');
});
test('SE report401 permite uma recuperação A1 nominal, preserva intenção e replay não autentica de novo',async()=>{
 const base=await mkdtemp(join(tmpdir(),'se-a1-')),{dir}=await abrirSe(base,p,true),reg=registrarSe(dir,token);let n=0;
 await gravarSe(dir,'emissao.json',JSON.stringify(p));await reg('EMISSAO_RETORNO',{http:201,bytes:Buffer.from(JSON.stringify({dados:{templateCertidao:'SIC_CertidaoNegativaPNCNaoCad',nrCertidao:719570,anoCertidao:2026}}))});
 await reg('DOWNLOAD_RETORNO',{http:401,bytes:Buffer.alloc(0)});
 const a=criarAtendimentoSe({base,token,comChrome:()=>assert.fail(),baixar:()=>assert.fail(),recuperarComA1:async o=>{
  assert.equal(o.httpAnterior,401);await o.reservar();n++;
  assert.equal(JSON.parse(await readFile(join(dir,'recuperacao-report-a1.json'),'utf8')).max_emissoes,0);
  const r={http:200,bytes:Buffer.from('%PDF-1.7 recuperação teste')};await o.registrar('DOWNLOAD_REAUTENTICADO_RETORNO',r);return r;
 }});
 const r=await a.recuperar(p);assert.equal(r.estado,'SUCESSO');assert.equal(r.emissao_nova,false);
 assert.equal(r.recuperacao,'DOWNLOAD_ORIGEM_SEM_REEMISSAO');assert(r.reautenticacao_nesta_execucao);
 const replay=await a.recuperar(p);assert.equal(replay.sha256,r.sha256);assert.equal(replay.recuperacao,'CHECKPOINT_SEM_REEMISSAO');
 assert.equal(replay.origem_consultada_nesta_execucao,false);assert.equal(replay.reautenticacao_nesta_execucao,false);assert.equal(n,1);
 assert.equal((await a.recuperar({...p,responsavel_id:'9390000000002'})).estado,'FALHA');assert.equal(n,1);
});
test('SE queda após reserva de recuperação A1 ou403 não repete autenticação nem emissão',async()=>{
 for(const http of[401,403]){
  const base=await mkdtemp(join(tmpdir(),'se-a1-falha-')),{dir}=await abrirSe(base,p,true),reg=registrarSe(dir,token);let n=0;
  await gravarSe(dir,'emissao.json',JSON.stringify(p));await reg('EMISSAO_RETORNO',{http:201,bytes:Buffer.from('{"dados":{}}')});await reg('DOWNLOAD_RETORNO',{http,bytes:Buffer.alloc(0)});
  const a=criarAtendimentoSe({base,token,recuperarComA1:async o=>{await o.reservar();n++;throw Error('QUEDA_APOS_RESERVA');}});
  assert.equal((await a.recuperar(p)).estado,'FALHA');assert.equal((await a.recuperar(p)).estado,'FALHA');assert.equal(n,http===401?1:0);
 }
});
test('SE retomada pré-envio exige prova post0 e autorização nominal, nunca remove reserva anterior',async()=>{
 const base=await mkdtemp(join(tmpdir(),'se-pre-')),{dir}=await abrirSe(base,p,true),reg=registrarSe(dir,token);let chromes=0;
 await reg('ESTADO_FINAL',{post:0,get:0,falhou:true});await reg('GUARDA_FALHOU',{post:0,get:0,codigo:'PEDIDO_SE_DIVERGENTE'});
 const a=criarAtendimentoSe({base,token,retomarPreEnvio:true,emitir:true,autorizacao:{...p,max_emissoes:1},
  comChrome:async()=>{chromes++;throw Error('TESTE_ANTES_POST');},preparar:()=>assert.fail()});
 assert.equal((await a.consultar(p)).estado,'FALHA');assert.equal(chromes,1);
 assert.equal(JSON.parse(await readFile(join(dir,'reserva.json'),'utf8')).pedido_id,p.pedido_id);
 assert.equal(JSON.parse(await readFile(join(dir,'retomada-pre-envio.json'),'utf8')).post_anterior,0);
 assert.equal((await a.consultar(p)).codigo,'SE_CHECKPOINT_INDETERMINADO_SEM_REEMISSAO');assert.equal(chromes,1);
});
test('SE corrige apenas report com erro explícito de parâmetro, sem retransmitir emissão ou repetir GET corrigido',async()=>{
 const base=await mkdtemp(join(tmpdir(),'se-report-')),{dir}=await abrirSe(base,p,true),reg=registrarSe(dir,token);let gets=0;
 await gravarSe(dir,'emissao.json',JSON.stringify(p));await reg('CHECKPOINT_PRE_EMISSAO',{headers:{Authorization:'Bearer sintético'}});
 await reg('EMISSAO_RETORNO',{http:201,bytes:Buffer.from(JSON.stringify({dados:{templateCertidao:'SIC_CertidaoNegativaPNCNaoCad',nrCertidao:719570,anoCertidao:2026,cdPessoa:p.documento}}))});
 await reg('DOWNLOAD_RETORNO',{http:500,bytes:Buffer.from('rsUnknownReportParameter cdPessoa')});
 const a=criarAtendimentoSe({base,token,corrigirReport:true,comChrome:()=>assert.fail(),baixar:async url=>{gets++;const u=new URL(url);assert.deepEqual([...u.searchParams.keys()],['nrCertidao','anoCertidao']);return{http:200,bytes:Buffer.from('%PDF-1.7 sintético')};}});
 assert.equal((await a.recuperar(p)).estado,'SUCESSO');assert.equal(gets,1);assert.equal((await a.recuperar(p)).estado,'SUCESSO');assert.equal(gets,1);
});
