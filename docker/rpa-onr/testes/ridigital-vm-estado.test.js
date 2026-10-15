import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, rm, readFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { estadoPedidosVm } from '../src/onr/ridigital/vm-estado.js';

test('reserva durável sobrevive a outro processo e impede chave diferente no mesmo imóvel', async () => {
 const raiz=await mkdtemp(join(tmpdir(),'vm-estado-'));
 try {
 const a=estadoPedidosVm(raiz), b=estadoPedidosVm(raiz);
 const registro={identidade:'a'.repeat(64),criado_em:'2026-10-09T10:00:00Z',estado:'AMBIGUO'};
 const k='00000000-0000-4000-8000-000000000001', k2='00000000-0000-4000-8000-000000000002';
 const r=await Promise.all([a.reservar(k,registro), b.reservar(k2,registro)]);
 assert.equal(r.filter(Boolean).length,1);
 const aceito=r[0]?k:k2;
 assert.equal((await b.ler(aceito)).estado,'AMBIGUO');
 await a.gravar(aceito,{...registro,protocolo:'VM031239929'});
 assert.equal((await b.ler(aceito)).protocolo,'VM031239929');
 assert.equal(await b.reservar('00000000-0000-4000-8000-000000000003',{...registro,criado_em:'2026-10-11T10:00:00Z'}),false);
 await assert.rejects(a.ler('../fora'));
 } finally {await rm(raiz,{recursive:true,force:true});}
});

test('liberar solta só a reserva da própria chave e o imóvel volta a aceitar pedido', async () => {
 const raiz=await mkdtemp(join(tmpdir(),'vm-estado-'));
 try {
 const e=estadoPedidosVm(raiz);
 const registro={identidade:'b'.repeat(64),imovel:'c'.repeat(64),estado:'AMBIGUO'};
 const k='00000000-0000-4000-8000-000000000011', outra='00000000-0000-4000-8000-000000000012';
 assert.equal(await e.reservar(k,registro),true);
 await e.liberar(outra,{...registro,estado:'NAO_PROTOCOLADO'});           // chave alheia: reserva fica
 assert.equal(await e.reservar('00000000-0000-4000-8000-000000000013',registro),false);
 await e.liberar(k,{...registro,estado:'CAPTCHA_RECUSADO'});
 assert.equal((await e.ler(k)).estado,'CAPTCHA_RECUSADO');
 assert.equal(await e.reservar('00000000-0000-4000-8000-000000000014',registro),true);
 } finally {await rm(raiz,{recursive:true,force:true});}
});
