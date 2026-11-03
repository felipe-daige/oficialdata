import test from 'node:test';import assert from 'node:assert/strict';
import {identificarHtmlCertidaoAm} from '../src/sefaz-am/documento.mjs';
const tipo='text/html;charset=ISO-8859-1',doc='63112970000107';
const html=()=>Buffer.from('<b>Certidão Nº:</b> 12345678 <b>Data:</b> 03/11/2026 <b>Válida até:</b> 03/12/2026 <h1>CERTIDÃO NEGATIVA DE DÉBITOS</h1><b>CNPJ:</b> 63.112.970/0001-07 - EMPRESA TESTE LTDA <p>SEFAZ e Dívida Ativa do Estado PGE: não foram identificados débitos fiscais em atraso</p>','latin1');
test('AM reconhece original HTML latino e confere CNPJ, datas e escopo sem chamar impressão de original',()=>{
 const r=identificarHtmlCertidaoAm(html(),tipo,doc);assert.equal(r.certidao_codigo,'12345678');assert.equal(r.emissao_data,'2026-11-03');assert.equal(r.data_validade,'2026-12-03');assert.equal(r.formato_original,'HTML');assert.equal(r.pdf_original,false);assert.equal(r.homologacao_api,false);
});
test('AM não confunde formulário, erro ou encoding desconhecido com certidão',()=>{
 assert.equal(identificarHtmlCertidaoAm(Buffer.from('<form>Certidão</form>'),tipo,doc),null);assert.equal(identificarHtmlCertidaoAm(html(),'text/html;charset=UTF-8',doc),null);
});
test('AM recusa identidade errada, escopo incompleto e data impossível',()=>{
 assert.throws(()=>identificarHtmlCertidaoAm(html(),tipo,'44230464000160'),/IDENTIDADE/);
 assert.throws(()=>identificarHtmlCertidaoAm(Buffer.from(html().toString('latin1').replace('PGE','OUTRO'),'latin1'),tipo,doc),/ESCOPO/);
 assert.throws(()=>identificarHtmlCertidaoAm(Buffer.from(html().toString('latin1').replace('03/11/2026','31/11/2026'),'latin1'),tipo,doc),/DATA/);
});
