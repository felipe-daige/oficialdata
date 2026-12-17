import assert from 'node:assert/strict';
import test from 'node:test';

import { lerTelaMobiliaria, alvoMobiliario, conferirDocumento, preencherMobiliaria, classificarDialogo, prazoVencido, recusaPorDebito, resumoTela, sqlDigitos } from '../src/sp-iptu/leitura.js';

/**
 * Certidão de IPTU de SP (certidão anônima do DUC), contra o que foi MEDIDO em 27/11/2026.
 *
 * O campo do SQL aceita os 11 dígitos e aplica a máscara sozinho; o captcha errado do formulário
 * volta como diálogo "Código da imagem inválido." e é recuperável (imagem nova na mesma aba).
 *
 *   docker exec oficialdata-rpa-1 sh -c 'cd /tmp/sp-iptu-teste && node --test testes/sp-iptu.test.js'
 */

test('SQL com pontuação vira os 11 dígitos do campo', () => {
  assert.equal(sqlDigitos('001.071.0393-1'), '00107103931');
  assert.equal(sqlDigitos('00107103931'), '00107103931');
});

test('SQL de outro tamanho é recusado antes de abrir o navegador', () => {
  assert.throws(() => sqlDigitos('123'), (e) => e.codigo === 'FORMA_INESPERADA');
  assert.throws(() => sqlDigitos(''), (e) => e.codigo === 'FORMA_INESPERADA');
});

test('diálogo do captcha do formulário é reconhecido', () => {
  assert.equal(classificarDialogo('Código da imagem inválido.'), 'CAPTCHA_FORM');
  assert.equal(classificarDialogo('Codigo da imagem invalido'), 'CAPTCHA_FORM');
});

test('outro diálogo segue para o Laravel decidir', () => {
  assert.equal(classificarDialogo('SQL inexistente'), 'OUTRO');
  assert.equal(classificarDialogo(''), 'OUTRO');
});

test('pedido que esperou na fila além do prazo do Laravel não abre navegador', () => {
  assert.equal(prazoVencido(1000, 2000), true);
  assert.equal(prazoVencido(3000, 2000), false);
  assert.equal(prazoVencido(undefined, 2000), false);
  assert.equal(prazoVencido('abc', 2000), false);
});

test('trecho da tela que vai no erro: espaços colapsados e tamanho limitado', () => {
  assert.equal(resumoTela('  SQL\n\n  inexistente  '), 'SQL inexistente');
  assert.equal(resumoTela('x'.repeat(500)).length, 300);
  assert.equal(resumoTela(null), '');
});

// Medido em 28/11/2026 com SQL de imóvel em leilão por dívida de IPTU: depois do captcha e da F5, a
// aba vai para `frmListaInconsistenciasImob.aspx`, sem PDF nem diálogo.
const TELA_DEBITO = 'Prefeitura da Cidade de São Paulo Secretaria Municipal da Fazenda Emissão de Certidão de '
  + 'Tributos Imobiliários SQL: 000.000.0000-0 Não foi possivel emitir a certidão para SQL informado . '
  + 'O débito pode estar no SQL informado ou no SQL ascendente. Para solicitar a certidão, o contribuinte '
  + 'deverá verificar eventuais pendências nos Sistemas de Levantamento de Débitos abaixo: - Extrato de '
  + 'débitos fiscais por meio do DUC. (Clique aqui) - Extrato de Dívida Ativa. (Clique aqui)';

test('tela de recusa por débito vira a frase da prefeitura, sem o rodapé', () => {
  const url = 'https://duc.prefeitura.sp.gov.br/certidoes/forms_anonimo/frmListaInconsistenciasImob.aspx';
  assert.equal(
    recusaPorDebito(url, TELA_DEBITO),
    'Não foi possivel emitir a certidão para SQL informado. O débito pode estar no SQL informado ou no SQL ascendente.',
  );
});

test('a frase basta mesmo se a prefeitura trocar o endereço da tela', () => {
  assert.match(recusaPorDebito('https://duc.prefeitura.sp.gov.br/certidoes/outra.aspx', TELA_DEBITO), /SQL ascendente\.$/);
});

test('formulário e certidão não são recusa por débito', () => {
  const form = 'https://duc.prefeitura.sp.gov.br/certidoes/forms_anonimo/frmConsultaEmissaoCertificado.aspx';
  assert.equal(recusaPorDebito(form, 'Emissão de Certidão Conjunta de Tributos Municipais Informe o número do SQL'), null);
  assert.equal(recusaPorDebito(form, ''), null);
});

test('CTM troca o tipo antes de digitar e confere a máscara antes da emissão', async () => {
  assert.throws(() => alvoMobiliario('123'));
  for (const mascara of ['123.456.789-01', '12.345.678/0001-90']) {
    const alvo = alvoMobiliario(mascara.replace(/\D/g, ''));
    let tipo = 'CNPJ', valor = '';
    const page = {
      waitForSelector() {}, click() {},
      select(_, novo) { tipo = novo; valor = ''; },
      $eval(sel, fn) { return fn({ value: sel === alvo.campo ? valor : tipo }); },
      keyboard: { press() {}, type(d) { assert.equal(d, alvo.documento); valor = mascara; } },
    };
    await preencherMobiliaria(page, alvo);
    assert.equal(tipo, mascara.includes('/') ? 'CNPJ' : 'CPF');
    await conferirDocumento(page, alvo);
    valor = '';
    await assert.rejects(conferirDocumento(page, alvo));
  }
});

test('CTM só reconhece avisos específicos, sem inferir dívida', () => {
  const avisoMobiliario = innerText => lerTelaMobiliaria('12345678000190', { body: { innerText } })?.mensagem ?? null;
  assert.equal(avisoMobiliario('Solicitação de análise de débitos aberta.'), 'Solicitação de análise de débitos aberta');
  assert.equal(avisoMobiliario('Contribuinte sem cadastro'), 'Contribuinte sem cadastro');
  assert.equal(avisoMobiliario('Não foi possível emitir a certidão.'), null);
});

test('recusa CTM confere raiz e conta apenas células das colunas de pendências', () => {
  const tabela = linhas => ({ rows: linhas.map(valores => ({ cells: valores.map(innerText => ({ innerText })) })) });
  const pagina = {
    body: { innerText: 'CNPJ raiz: 12.345.678/ \n Não foi possivel emitir a certidão para o CNPJ informado. Para solicitar a certidão, o contribuinte deverá verificar eventuais pendências...' },
    querySelectorAll: () => [
      tabela([['CCM', 'Endereço', 'Pendências'], ['1', 'Rua Fictícia', ' S '], ['2', 'S', 'N']]),
      tabela([['Débitos ligados ao CPF/CNPJ'], ['Débitos', 'Pendentes'], ['ITBI', ' '], ['PAT/PPI/PISN/PRD/TDM', '1'], ['AII', '2']]),
    ],
  };
  const r = lerTelaMobiliaria('12345678000190', pagina);
  assert.equal(r.motivo, 'RECUSA_CTM');
  assert.deepEqual(r.contagens, { ccm_pendentes: 1, debitos_pendentes: 2 });
  assert.ok(!JSON.stringify(r).includes('Rua Fictícia'));
  assert.equal(lerTelaMobiliaria('99999999000190', pagina).motivo, 'TITULAR_NAO_CONFIRMADO');
  pagina.querySelectorAll = () => [tabela([['CCM', 'Endereço', 'Pendências'], ['1', 'S', 'N']]), tabela([['Débitos', 'Pendentes'], ['ITBI', '']])];
  assert.deepEqual(lerTelaMobiliaria('12345678000190', pagina).contagens, { ccm_pendentes: 0, debitos_pendentes: 0 });
});
