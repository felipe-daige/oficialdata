import assert from 'node:assert/strict';
import test from 'node:test';
import { provaVm, ehPdfVm } from '../src/onr/ridigital/vm-prova.js';
test('prova exige o carimbo e rejeita print e recibo',()=>{
 assert.equal(provaVm('SOLICITADO POR: empresa DATA: hoje').achado,true);
 assert.equal(provaVm('Visualização disponibilizada pelo RI Digital').achado,true);
 assert.equal(provaVm('VISUALIZAR PEDIDOS Pedido de Certidão').achado,false);
 assert.equal(provaVm('').achado,false);
 assert.equal(ehPdfVm(Buffer.from('<html>login</html>')),false);
 assert.equal(ehPdfVm(Buffer.from('%PDF-1.7\n')),true);
});
