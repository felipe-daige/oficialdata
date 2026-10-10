import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

import { CODIGO, FalhaRpa } from '../src/erros.js';
import { baixarAnexo } from '../src/onr/ridigital/download.js';
import { ehPdf, provaDoTexto } from '../src/onr/ridigital/prova.js';

/**
 * Textos reais, redigidos, dos dois PDFs do pedido #85 (1º RI de Dourados/MS, protocolo
 * P26100250427D): o recibo do cartório (anexo 52444573) e a certidão (anexo 52444574).
 * Só a CERTIDÃO DE INTEIRO TEOR prova pelo nó — a visualização de matrícula é de outro robô.
 */
const CERTIDAO = 'Valide aqui\nValide este documento clicando no link a seguir: https://assinador-web.onr.org.br/docs/86X33-P6XAX-ADGT5-VLF95\neste documento';
const RECIBO = '1º Registro de Imóveis de Dourados\nVisite nosso site\nPedido de Certidão\nVerifique a situação do seu pedido';

test('certidão prova pelo link do validador do ONR', () => {
  assert.deepEqual(provaDoTexto('certidao', CERTIDAO), { achado: true, tipo: 'validador_onr', codigo: '86X33-P6XAX-ADGT5-VLF95' });
});

test('o recibo do cartório não prova certidão (pedido #85)', () => {
  assert.deepEqual(provaDoTexto('certidao', RECIBO), { achado: false, tipo: 'recibo_cartorio', codigo: null });
});

test('texto vazio não prova nada', () => {
  assert.deepEqual(provaDoTexto('certidao', ''), { achado: false, tipo: 'desconhecido', codigo: null });
  assert.deepEqual(provaDoTexto('certidao', null), { achado: false, tipo: 'desconhecido', codigo: null });
  assert.deepEqual(provaDoTexto('certidao', undefined), { achado: false, tipo: 'desconhecido', codigo: null });
});

test('o validador só prova certidão: em outro serviço o mesmo texto não vale', () => {
  assert.deepEqual(provaDoTexto('vm', CERTIDAO), { achado: false, tipo: 'desconhecido', codigo: null });
  assert.deepEqual(provaDoTexto('vm', RECIBO), { achado: false, tipo: 'desconhecido', codigo: null });
  assert.deepEqual(provaDoTexto(undefined, CERTIDAO), { achado: false, tipo: 'desconhecido', codigo: null });
});

test('o código sai em maiúsculas, como na RegistradoresCertidaoFonte', () => {
  const prova = provaDoTexto('certidao', 'https://assinador-web.onr.org.br/docs/86x33-p6xax-adgt5-vlf95');
  assert.deepEqual(prova, { achado: true, tipo: 'validador_onr', codigo: '86X33-P6XAX-ADGT5-VLF95' });
});

test('o validador vence a classificação de recibo quando os dois aparecem', () => {
  const prova = provaDoTexto('certidao', `${RECIBO}\n${CERTIDAO}`);
  assert.deepEqual(prova, { achado: true, tipo: 'validador_onr', codigo: '86X33-P6XAX-ADGT5-VLF95' });
});

test('só PDF de verdade passa — HTML de sessão caída no lugar do arquivo não', () => {
  assert.equal(ehPdf(Buffer.from('%PDF-1.4 x')), true);
  assert.equal(ehPdf(Buffer.from('<!DOCTYPE html><html>login</html>')), false);
  assert.equal(ehPdf(null), false);
});

test('bytes de verdade: vazio e texto solto não são PDF', () => {
  assert.equal(ehPdf(Buffer.alloc(0)), false);
  assert.equal(ehPdf(Buffer.from('%PD')), false);
  assert.equal(ehPdf('%PDF-1.4 x'), false);
  assert.equal(ehPdf(undefined), false);
});

/**
 * `anexo_id` e `protocolo` viram caminho de arquivo (`rpa/ridigital/certidao/{protocolo}/{anexo}.pdf`)
 * e vêm do corpo da requisição. A recusa tem de vir ANTES de qualquer toque na página: a página
 * armadilha abaixo derruba o teste se `baixarAnexo` navegar, clicar ou até só olhar para ela.
 */
test('anexo_id e protocolo fora do formato do portal são recusados antes de abrir a página', async () => {
  const pagina = new Proxy({}, {
    get(_alvo, prop) {
      if (typeof prop === 'symbol' || prop === 'then') return undefined;
      throw new Error(`baixarAnexo tocou em page.${String(prop)} antes de validar a entrada`);
    },
  });
  const recusada = (e) => e instanceof FalhaRpa && e.codigo === CODIGO.FORMA_INESPERADA;
  const entradas = [
    { protocolo: 'P26100250427D', anexoId: '123' },
    { protocolo: 'P26100250427D', anexoId: '5244457!' },
    { protocolo: 'P26100250427D', anexoId: '../../52444574' },
    { protocolo: 'P26100250427D', anexoId: '' },
    { protocolo: '../../etc/passwd', anexoId: '52444574' },
    { protocolo: 'P26100250427D/../x', anexoId: '52444574' },
    { protocolo: '', anexoId: '52444574' },
  ];

  for (const entrada of entradas) {
    await assert.rejects(baixarAnexo(pagina, { servico: 'certidao', ...entrada }), recusada, JSON.stringify(entrada));
  }
});

test('a rota do documento da certidão restaura a sessão guardada, não passa pelo login e pode ser abandonada', async () => {
  const fonte = await readFile(new URL('../src/servidor.js', import.meta.url), 'utf8');
  const rota = fonte.match(/'POST \/onr\/certidao\/documento': async \(corpo, req\) => \{[\s\S]*?\n {2}\},\n/);
  assert.ok(rota, 'a rota de documento da certidão não foi encontrada em servidor.js');

  const codigo = rota[0]
    .split('\n')
    .filter((linha) => !linha.trim().startsWith('//'))
    .join('\n');

  assert.match(codigo, /await restaurarSessao\(page\)/);
  assert.doesNotMatch(codigo, /garantirSessao|importarSessao|manterSessao|conferirSessao/);
  assert.match(codigo, /seNaoAbandonada\(req, 'ri-documento'/);
  assert.match(codigo, /baixarAnexo\(page, \{ servico: 'certidao'/);
  assert.match(fonte, /import \{ baixarAnexo \} from '\.\/onr\/ridigital\/download\.js';/);
});
