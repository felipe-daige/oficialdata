import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';
import test from 'node:test';
const sandbox = {window: {}, document: {getElementById: () => null}, Intl};
vm.runInNewContext(readFileSync(new URL('../../public/js/regimes-tributarios.js', import.meta.url), 'utf8'), sandbox);
const {calcular, parse, atividades} = sandbox.window.SimuladorRegimesTributarios;
const base = {fat:3000000,luc:450000,folha:600000,comp:500000,ativ:'servFR',ano:2026,aloc:5,cbs:8.8,ibs:17.7,enc:27.8,cpp4:22};
const calc = extra => calcular({...base,...extra}).out;
const item = (reg, tipo) => reg.items.find(i=>i[0]===tipo)?.[2] ?? 0;
const near = (a,b) => assert.ok(Math.abs(a-b)<.00001, `${a} != ${b}`);
test('cenário anual de serviços conferido manualmente',()=>{
 const r=calc({}); near(r.find(x=>x.id==='real').total,677050); near(r.find(x=>x.id==='pres').total,728700); near(r.find(x=>x.id==='sn').total,627900);
});
test('Fator R muda no limite de 28%',()=>{
 near(item(calc({folha:840000}).find(x=>x.id==='sn'),'das'),504360);
 near(item(calc({folha:839999}).find(x=>x.id==='sn'),'das'),627900);
});
test('limites de opção e sublimite',()=>{
 assert.ok(calc({fat:4800000}).find(x=>x.id==='sn').elig);
 assert.equal(calc({fat:4800001}).find(x=>x.id==='sn').elig,false);
 assert.ok(calc({fat:78000000}).find(x=>x.id==='pres').elig);
 assert.equal(calc({fat:78000001}).find(x=>x.id==='real').status,'must');
 assert.equal(item(calc({fat:3600000}).find(x=>x.id==='sn'),'loc'),0);
 assert.ok(item(calc({fat:3600001}).find(x=>x.id==='sn'),'loc')>0);
});
test('prejuízo e crédito superior à receita não geram imposto negativo',()=>{
 const real=calc({luc:-1000,comp:5000000}).find(x=>x.id==='real');
 for(const nome of ['irpj','csll','pis']) near(item(real,nome),0);
});
test('Anexo IV recolhe CPP separadamente',()=>near(item(calc({ativ:'servIV'}).find(x=>x.id==='sn'),'folha'),132000));
test('restrições retiram regimes da comparação; setor financeiro sem valor genérico',()=>{
 for(const flag of ['fSocioPJ','fExt','fGrupo','fDeb','fVed']) assert.equal(calc({[flag]:true}).find(x=>x.id==='sn').elig,false);
 for(const flag of ['fLExt','fBen']) assert.equal(calc({[flag]:true}).find(x=>x.id==='pres').elig,false);
 assert.ok(calc({fFin:true}).every(x=>x.none&&x.items.length===0));
});
test('transição extingue PIS/Cofins e depois ICMS/ISS',()=>{
 const r=calc({ano:2027}).find(x=>x.id==='real'); near(item(r,'cbs'),.087*2350000);near(item(r,'ibs'),2350);near(item(r,'pis'),0);
 near(item(calc({ano:2033}).find(x=>x.id==='real'),'loc'),0);
 assert.ok(calc({ano:2027}).some(x=>x.id==='snh'));
});
test('CSLL 2026 tem acréscimo em três trimestres, receita uniforme',()=>{
 near(item(calc({fat:6000000}).find(x=>x.id==='pres'),'csll'),174960);
 near(item(calc({fat:6000000,ano:2027}).find(x=>x.id==='pres'),'csll'),175680);
});
test('formatos brasileiros e rejeição de entradas parciais',()=>{
 near(parse('3.000.000'),3000000);near(parse('1.234,56'),1234.56);near(parse('-1.234,56'),-1234.56);near(parse('8,8'),8.8);
 for(const v of ['', 'abc','1abc','Infinity','1,2,3','1.23.456']) assert.ok(Number.isNaN(parse(v)));
});
test('todas as atividades, anos e fronteiras produzem totais finitos não negativos',()=>{
 for(const ativ of Object.keys(atividades)) for(let ano=2026;ano<=2033;ano++) for(const fat of [1,180000,180001,360000,360001,720000,720001,1800000,1800001,3600000,3600001,4800000,4800001,5000000,5000001,78000000,78000001]) {
  for(const r of calc({ativ,ano,fat})) assert.ok(Number.isFinite(r.total)&&r.total>=0,`${ativ} ${ano} ${fat}`);
 }
});
