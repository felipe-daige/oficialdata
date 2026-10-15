import assert from 'node:assert/strict';
import test from 'node:test';
import { executarAtoVm } from '../src/onr/ridigital/vm-ato.js';
const alvo={uf:'SP',municipio:'Piraju',cartorio:'1',matricula:'8991',finalidade:'2',chave_idempotencia:'00000000-0000-4000-8000-000000000001',emolumento:23.08};
function fake(){
 const registros=new Map();let cliques=0;
 return {registros,get cliques(){return cliques;},permitir:true,teto:30,
  ler:async k=>registros.get(k), reservar:async(k,v)=>{if(registros.has(k))return false;registros.set(k,v);return true;},gravar:async(k,v)=>registros.set(k,v),
  listar:async()=>[],preparar:async()=>({saldo:47.46,emolumento:23.08}),
  protocolar:async()=>{cliques++;return 'VM031239929';},saldo:async()=>24.38,
 };
}
test('portão fechado não lê sessão nem reserva ou clica',async()=>{
 const d=fake();d.permitir=false;
 assert.equal((await executarAtoVm(alvo,d)).estado,'PROTOCOLO_DESLIGADO');assert.equal(d.cliques,0);assert.equal(d.registros.size,0);
});
test('protocolo é durável e repetição não protocola',async()=>{
 const d=fake();assert.equal((await executarAtoVm(alvo,d)).estado,'PROTOCOLADO');
 assert.equal((await executarAtoVm(alvo,d)).estado,'JA_EXISTE');assert.equal(d.cliques,1);
});
test('timeout após clique conserva intenção e nunca repete o ato',async()=>{
 const d=fake();d.protocolar=async()=>{throw new Error('timeout depois do débito');};
 assert.equal((await executarAtoVm(alvo,d)).estado,'AMBIGUO');
 assert.equal((await executarAtoVm(alvo,d)).estado,'AMBIGUO');
 assert.equal(d.registros.size,1);
});
test('falha ao ler saldo depois de protocolar não perde protocolo nem reemite',async()=>{
 const d=fake();d.saldo=async()=>{throw new Error('sessão');};
 assert.equal((await executarAtoVm(alvo,d)).protocolo,'VM031239929');
 assert.equal((await executarAtoVm(alvo,d)).estado,'JA_EXISTE');assert.equal(d.cliques,1);
});
test('concorrência na mesma chave tem somente um ato',async()=>{
 const d=fake();await Promise.all([executarAtoVm(alvo,d),executarAtoVm(alvo,d)]);assert.equal(d.cliques,1);
});
test('mesma chave em imóvel diferente nunca reaproveita protocolo',async()=>{
 const d=fake();await executarAtoVm(alvo,d);
 assert.equal((await executarAtoVm({...alvo,matricula:'9999'},d)).estado,'CHAVE_DIVERGENTE');assert.equal(d.cliques,1);
});
test('saldo, teto e cotação divergente recusam antes de registrar intenção',async()=>{
 for(const c of [{saldo:10,emolumento:23.08},{saldo:47,emolumento:24},{saldo:47,emolumento:40}]){
 const d=fake();d.preparar=async()=>c;const r=await executarAtoVm(alvo,d);
 assert.ok(['SEM_SALDO','COTACAO_DIVERGENTE','TETO_EXCEDIDO'].includes(r.estado));assert.equal(d.cliques,0);assert.equal(d.registros.size,0);
 }
});
test('pedido preexistente na origem só retorna candidatos, sem ato',async()=>{
 const d=fake();d.listar=async()=>['VM031239928'];
 assert.equal((await executarAtoVm(alvo,d)).estado,'JA_EXISTE_NA_ORIGEM');assert.equal(d.cliques,0);
});
test('captcha faltando e delta de saldo divergente não inventam débito',async()=>{
 const d=fake();d.preparar=async()=>({saldo:47.46,emolumento:23.08,captcha:'sitekey'});
 assert.equal((await executarAtoVm(alvo,d)).estado,'CAPTCHA_NECESSARIO');assert.equal(d.cliques,0);
 const f=fake();f.saldo=async()=>40;const r=await executarAtoVm(alvo,f);
 assert.equal(r.protocolo,'VM031239929');assert.equal(r.emolumento_debitado,null);assert.equal(r.debito_divergente,true);
});
test('resposta paga sem protocolo reconcilia pela lista e salva antes de ler saldo',async()=>{
 const d=fake();let atos=0;
 d.protocolar=async()=>{atos++;return null;};
 d.reconciliar=async()=>['VM031262861'];
 d.saldo=async()=>{assert.equal(d.registros.get(alvo.chave_idempotencia).protocolo,'VM031262861');return 24.38;};
 assert.equal((await executarAtoVm(alvo,d)).protocolo,'VM031262861');
 assert.equal((await executarAtoVm(alvo,d)).estado,'JA_EXISTE');assert.equal(atos,1);
});
test('reconciliação após ato ausente, ambígua ou transitória nunca repete',async()=>{
 for(const lista of [[],['VM031262861','VM031262862'],['invalido'],null]){
  const d=fake();let atos=0;d.protocolar=async()=>{atos++;throw new Error('HTTP perdido');};
  d.reconciliar=async()=>{if(lista===null)throw new Error('sessão');return lista;};
  assert.equal((await executarAtoVm(alvo,d)).estado,'AMBIGUO');
  assert.equal((await executarAtoVm(alvo,d)).estado,'AMBIGUO');assert.equal(atos,1);
 }
});

// Formulário devolvido sem protocolo (2026-10-15, José/Barra do Garças): com a lista vazia E o saldo
// intacto, está PROVADO que não houve ato — a reserva do imóvel é solta e o motivo vai ao Laravel.
const recusado=(aviso)=>({protocolo:null,formularioDeVolta:true,aviso});
function fakeRecusa(resposta,{lista=[],saldoDepois=47.46}={}){
 const d=fake();const liberados=[];
 d.protocolar=async()=>resposta;d.reconciliar=async()=>lista;d.saldo=async()=>saldoDepois;
 d.liberar=async(k,v)=>{liberados.push([k,v]);d.registros.set(k,v);};
 return Object.assign(d,{liberados});
}
test('captcha recusado com lista vazia e saldo intacto solta a reserva',async()=>{
 const d=fakeRecusa(recusado('Por favor, confirme que você não é um robô.'));
 const r=await executarAtoVm(alvo,d);
 assert.equal(r.estado,'CAPTCHA_RECUSADO');assert.equal(d.liberados.length,1);
 assert.equal(d.liberados[0][1].estado,'CAPTCHA_RECUSADO');
});
test('aviso da origem vira RECUSADO_ORIGEM com a mensagem',async()=>{
 const d=fakeRecusa(recusado('Matrícula não disponível para visualização.'));
 const r=await executarAtoVm(alvo,d);
 assert.equal(r.estado,'RECUSADO_ORIGEM');assert.equal(r.mensagem,'Matrícula não disponível para visualização.');
 assert.equal(d.liberados.length,1);
});
test('formulário de volta sem aviso é NAO_PROTOCOLADO e solta a reserva',async()=>{
 const d=fakeRecusa(recusado(null));
 assert.equal((await executarAtoVm(alvo,d)).estado,'NAO_PROTOCOLADO');assert.equal(d.liberados.length,1);
});
test('sem prova completa continua AMBIGUO e não solta nada',async()=>{
 const casos=[
  fakeRecusa(recusado('erro'),{saldoDepois:24.38}),                         // saldo caiu
  fakeRecusa({protocolo:null,formularioDeVolta:false,aviso:'erro'}),        // outra página
  fakeRecusa(recusado('erro'),{saldoDepois:null}),                          // saldo ilegível
 ];
 const semLista=fakeRecusa(recusado('erro'));semLista.reconciliar=async()=>{throw new Error('sessão');};
 for(const d of [...casos,semLista]){
  assert.equal((await executarAtoVm(alvo,d)).estado,'AMBIGUO');assert.equal(d.liberados.length,0);
 }
});
test('aviso não vence protocolo achado na reconciliação',async()=>{
 const d=fakeRecusa(recusado('erro'),{lista:['VM031262861']});
 assert.equal((await executarAtoVm(alvo,d)).protocolo,'VM031262861');assert.equal(d.liberados.length,0);
});
