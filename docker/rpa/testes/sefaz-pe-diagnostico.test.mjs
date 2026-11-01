import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, writeFile, rm, realpath, readFile } from 'node:fs/promises';
import { createHash } from 'node:crypto';
import { join } from 'node:path';
import { observarPe, classificarPe } from '../src/sefaz-pe/diagnostico.mjs';
import { inspecionarPe, executar } from '../ferramentas/sefaz-pe-inspecionar.mjs';

function pagina(texto, { url = 'https://atendimento.sefaz.pe.gov.br/portalsefaz', frames = [],
  forms = [], status = 200, pronto = 'complete', spans = [], recursos = [] } = {}) {
  return {
    location: { href: url }, getComputedStyle: () => ({ visibility: 'visible' }),
    performance: { getEntriesByType: t => t === 'navigation' ? [{ responseStatus: status }] : recursos },
    document: { body: { innerText: texto }, readyState: pronto, forms,
      querySelectorAll: s => s === 'iframe,frame' ? frames : spans },
  };
}
const campo = tipo => ({ type: tipo, name: tipo, id: tipo, required: false, disabled: false,
  getClientRects: () => [1], get value() { assert.fail('Valor pessoal/token não pode ser lido'); } });

test('iframe carregado com pré-cadastro não vira portal vazio ou pedido de outro login', () => {
  const child = pagina('Este é seu primeiro acesso\nCadastro de Novo Contribuinte\nOlá, NOME PRIVADO', {
    url: 'https://atendimento.sefaz.pe.gov.br/lowcode/form/cadastro/default?token=SEGREDO',
    forms: [{ name: 'cadastro', method: 'post', action: 'https://atendimento.sefaz.pe.gov.br/salvar?state=SEGREDO',
      elements: [campo('text'), campo('hidden')] }],
  });
  const top = pagina('', { frames: [{ src: child.location.href, contentWindow: child }] });
  const r = observarPe(top);
  assert.equal(r.documentos.length, 2);
  assert.equal(r.documentos[0].frames[0].acessivel, true);
  assert.equal(classificarPe(r)[1].estado, 'AGUARDANDO_CADASTRO_HUMANO');
  assert.doesNotMatch(JSON.stringify(r), /SEGREDO|NOME PRIVADO|token=|state=/);
  assert.deepEqual(r.documentos[1].formularios[0].campos.map(c => c.tipo), ['text', 'hidden']);
});

test('erro antigo gov.br não invalida conta reconhecida em outra aba do portal', () => {
  const antigo = observarPe(pagina('Erro: 403 Forbidden', { url: 'https://sso.acesso.gov.br/login', status: 403 }));
  const atual = observarPe(pagina('Olá, NOME PRIVADO', { spans: [
    { innerText: 'Olá, NOME PRIVADO', getClientRects: () => [1] },
  ] }));
  const r = classificarPe({ documentos: [...antigo.documentos, ...atual.documentos] });
  assert.deepEqual(r.map(d => d.estado), ['ERRO_AUTENTICACAO', 'CONTA_RECONHECIDA']);
  assert.ok(r.every(d => d.repetirLogin === false && d.emitir === false));
});

test('HTTP200 com erro de aplicação não comprova formulário ou certidão', () => {
  const r = observarPe(pagina('Não foi possível concluir a operação com sucesso. 20261101054346332756471-Producao', {
    url: 'https://efisco.sefaz.pe.gov.br/sfi_trb_gpf/PREmitirCertidaoNegativaNarrativaDebitoFiscal',
  }));
  assert.equal(classificarPe(r)[0].estado, 'ERRO_APLICACAO');
  assert.equal(r.documentos[0].ocorrencia, '20261101054346332756471-Producao');
});

test('erro de logout sem id_token_hint não vira prova de login/cadastro ou pedido de token', () => {
  const r = observarPe(pagina('Parâmetros ausentes: id_token_hint', {
    url: 'https://sso.transdigital.ati.pe.gov.br/auth/realms/sefaz-prd/protocol/openid-connect/logout?state=SEGREDO',
  }));
  const estado = classificarPe(r)[0];
  assert.equal(estado.estado, 'ERRO_RETORNO_LOGOUT');
  assert.equal(estado.emitir, false);
  assert.equal(estado.repetirLogin, false);
  assert.doesNotMatch(JSON.stringify(r), /SEGREDO/);
});

test('frame cross-origin, tela incompleta e GCC conservam seus limites', () => {
  const frame = { src: 'https://outro.example/?token=SEGREDO',
    get contentWindow() { throw Error('SecurityError'); } };
  const r = observarPe(pagina('', { frames: [frame], pronto: 'loading' }));
  assert.equal(classificarPe(r)[0].estado, 'CARREGANDO');
  assert.deepEqual(r.documentos[0].frames, [{ url: null, acessivel: false }]);
  assert.equal(classificarPe(observarPe(pagina('Emitir Certidão de Regularidade Fiscal')))[0].estado,
    'GCC_NAO_EQUIVALE_GPF');
});

test('coleta solta todas as abas inclusive alheias/falhas, sem fechar ou navegar', async () => {
  let soltadas = 0, lidas = 0;
  const paginas = ['https://atendimento.sefaz.pe.gov.br/', 'https://alheia.example/',
    'https://sso.acesso.gov.br/login'].map((url, i) => ({
    url: () => url,
    avaliar: async () => { lidas++; if (i === 2) throw Error('indisponível'); return observarPe(pagina('')); },
    soltar: async () => { soltadas++; },
    close: () => assert.fail('Não fechar aba'), goto: () => assert.fail('Não navegar'),
    clicar: () => assert.fail('Não clicar'),
  }));
  const r = await inspecionarPe({ pages: async () => paginas });
  assert.equal(soltadas, 3);
  assert.equal(lidas, 2);
  assert.equal(r.somenteLeitura, true);
  assert.equal(r.estados[1].estado, 'SEM_PROVA_FUNCIONAL');
});

test('duplicação é recusada antes do consentimento e preserva a trava existente', async () => {
  const perfil = await mkdtemp('/tmp/pe-diagnostico-teste-');
  const hash = createHash('sha256').update(await realpath(perfil)).digest('hex');
  const trava = join('/tmp', `sefaz-pe-inspecao-${hash}.lock`);
  await writeFile(trava, 'outra inspeção autorizada', { mode: 0o600 });
  try {
    await assert.rejects(executar(['--perfil', perfil, '--saida', join(perfil, 'evidencias')]),
      { code: 'EEXIST' });
    assert.equal(await readFile(trava, 'utf8'), 'outra inspeção autorizada');
  } finally {
    await rm(trava);
    await rm(perfil, { recursive: true });
  }
});
