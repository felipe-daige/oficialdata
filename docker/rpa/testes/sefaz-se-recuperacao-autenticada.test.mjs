import test from 'node:test';import assert from 'node:assert/strict';
import { recuperarReportA1Se } from '../src/sefaz-se/recuperacao-autenticada.mjs';
const p={documento:'63112970000107',responsavel_id:'9390000000001',pedido_id:'12345678-1234-4234-8234-123456789012'};
const retornoEmissao={dados:{templateCertidao:'SIC_CertidaoNegativaPNCNaoCad',nrCertidao:719570,anoCertidao:2026}};
test('SE recuperação A1 exige401 e intenção válida, não transforma403/timeout em nova autenticação',async()=>{
 for(const httpAnterior of[403,500,0,undefined])await assert.rejects(()=>recuperarReportA1Se({p,retornoEmissao,httpAnterior,reservar:()=>assert.fail(),registrar:()=>assert.fail(),comChrome:()=>assert.fail(),baixar:()=>assert.fail()}),/FORA_ESCOPO/);
 await assert.rejects(()=>recuperarReportA1Se({p:{...p,documento:'44230464000160'},httpAnterior:401,reservar:()=>assert.fail()}),/INVALIDA/);
});
test('SE sem reserva durável de recuperação não abre Chrome nem envia A1/GET',async()=>{
 await assert.rejects(()=>recuperarReportA1Se({p,retornoEmissao,httpAnterior:401,reservar:async()=>{throw Error('DISCO');},registrar:()=>assert.fail(),comChrome:()=>assert.fail(),baixar:()=>assert.fail()}),/DISCO/);
});
