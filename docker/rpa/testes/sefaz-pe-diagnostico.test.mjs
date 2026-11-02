import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, writeFile, rm, realpath, readFile, readdir, stat } from 'node:fs/promises';
import { createHash } from 'node:crypto';
import { join } from 'node:path';
import { observarPe, classificarPe } from '../src/sefaz-pe/diagnostico.mjs';
import { fontesPortal } from '../src/sefaz-pe/fontes-portal.mjs';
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

test('enum público do GPF não lê selected/value e elimina códigos ou links com segredo', () => {
  const select = Object.assign(campo('select-one'), { tagName: 'SELECT', options: [
    { textContent: 'CNPJ', getAttribute: () => '2' },
    { textContent: 'Outra', getAttribute: () => 'TOKEN_PRIVADO_MUITO_LONGO_QUE_NAO_PODE_SAIR' },
  ] });
  const r = observarPe(pagina('Emitir Certidão Negativa/Narrativa de Débitos Fiscais', {
    url: 'https://efisco.sefaz.pe.gov.br/sfi_trb_gpf/PREmitirCertidaoNegativaNarrativaDebitoFiscal',
    forms: [{ name: 'frm', method: 'post', action: 'https://efisco.sefaz.pe.gov.br/sfi_trb_gpf/emitir?state=SEGREDO', elements: [select] }],
  }));
  assert.deepEqual(r.documentos[0].formularios[0].campos[0].opcoes,
    [{ rotulo: 'CNPJ', codigo: '2' }, { rotulo: 'Outra', codigo: '[REMOVIDO]' }]);
  assert.doesNotMatch(JSON.stringify(r), /SEGREDO|TOKEN_PRIVADO/);
});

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

test('rota pública longa GPF é preservada e formulário novo do portal tem classificação própria', () => {
  const url = 'https://efisco.sefaz.pe.gov.br/sfi_trb_gpf/PREmitirCertidaoNegativaNarrativaDebitoFiscal';
  assert.equal(observarPe(pagina('', { url })).documentos[0].url, url);
  const r = classificarPe({ documentos: [{ url: 'https://atendimento.sefaz.pe.gov.br/lowcode/form/home/default',
    pronto: 'complete', marcadores: { portalNegativa: true, contaReconhecida: true },
    formularios: [{ campos: [{ visivel: true, tipo: 'text' }] }] }] });
  assert.equal(r[0].estado, 'FORMULARIO_PORTAL_NEGATIVA');
  assert.equal(r[0].emitir, false);
});

test('portal sem título ou form exige handlers específicos, sem ler valores nem executá-los', () => {
  let chamadas = 0;
  const input = campo('text');
  const botao = { type: 'button', getClientRects: () => [1] };
  const scope = new Proxy({
    certidaoNegativa() { chamadas++; return 'IntegracaoSefazCertidao'; },
    filtrar() { chamadas++; return this.certidaoNegativa(); },
  }, { get(alvo, chave) {
    assert.ok(['certidaoNegativa', 'filtrar'].includes(chave), 'Não ler modelo ou sessão');
    return alvo[chave];
  } });
  const w = pagina('');
  w.location.hostname = 'atendimento.sefaz.pe.gov.br';
  w.document.querySelector = () => botao;
  w.document.querySelectorAll = s => s === 'input[ng-model="filtro"]' ? [input] : [];
  w.angular = { element: () => ({ scope: () => scope }) };
  assert.equal(classificarPe(observarPe(w))[0].estado, 'FORMULARIO_PORTAL_NEGATIVA');
  assert.equal(chamadas, 0);
  w.angular = { element: () => ({ scope: () => ({ filtrar() {}, certidaoNegativa() {} }) }) };
  assert.equal(classificarPe(observarPe(w))[0].estado, 'SEM_PROVA_FUNCIONAL');
  w.location.hostname = 'efisco.sefaz.pe.gov.br';
  w.angular = { element: () => assert.fail('Não adotar contrato do portal em outra origem') };
  assert.equal(classificarPe(observarPe(w))[0].estado, 'SEM_PROVA_FUNCIONAL');
});

test('leitura de fontes só faz GET em JavaScript referenciado da mesma origem e exclui query', async () => {
  const chamadas = [];
  const root = { location: { hostname: 'atendimento.sefaz.pe.gov.br' }, AbortSignal,
    document: { querySelectorAll: s => s === 'script[src]' ? [
      { src: 'https://atendimento.sefaz.pe.gov.br/lowcode/forms/FrmFormController.js?state=SEGREDO' },
      { src: 'https://externa.example/FrmFormController.js' },
      { src: 'https://atendimento.sefaz.pe.gov.br/emitir' },
    ] : [] },
    fetch: async (url, options) => {
      chamadas.push({ url, options });
      return { ok: true, status: 200, headers: { get: () => 'application/javascript' },
        text: async () => 'function pesquisar(){return api.get("https://atendimento.sefaz.pe.gov.br/rest?token=SEGREDO");}' };
    },
  };
  const r = await fontesPortal(root);
  assert.equal(chamadas.length, 1);
  assert.equal(chamadas[0].options.method, 'GET');
  assert.equal(chamadas[0].options.redirect, 'error');
  assert.equal(chamadas[0].url, 'https://atendimento.sefaz.pe.gov.br/lowcode/forms/FrmFormController.js');
  assert.doesNotMatch(JSON.stringify(r), /SEGREDO|token=/);
});

test('definições Angular são lidas sem executar pesquisa nem acessar valores do modelo', async () => {
  let chamadas = 0;
  const scope = new Proxy({}, { get: (_, nome) => {
    if (nome === 'formatarCpnjCpfIe') return function pesquisar() { chamadas++; throw Error('Não executar'); };
    if (['filtrar', 'onRadioButtonChange', 'aplicarMascaraDocumento'].includes(nome)) return undefined;
    assert.fail('Não ler modelo ou credenciais');
  } });
  const root = { location: { hostname: 'atendimento.sefaz.pe.gov.br' },
    angular: { element: () => ({ scope: () => scope }) },
    document: { querySelector: () => ({}), querySelectorAll: () => [] },
  };
  const r = await fontesPortal(root);
  assert.equal(chamadas, 0);
  assert.equal(r.handlers.length, 1);
  assert.match(r.handlers[0].codigo, /function pesquisar/);
});

test('execução única salva DOM e contrato antes de desconectar sem depender de stdin', async () => {
  const perfil = await mkdtemp('/tmp/pe-leitura-unica-');
  const saida = join(perfil, 'evidencias');
  let conexoes = 0, leituras = 0, desconexoes = 0;
  const browser = {
    pages: async () => [{ url: () => 'https://atendimento.sefaz.pe.gov.br/portalsefaz',
      avaliar: async expr => { leituras++; return expr.includes('async function fontesPortal')
        ? { fontes: [], handlers: [] } : { documentos: [] }; }, soltar: async () => {} }],
    disconnect: async () => { desconexoes++; },
  };
  try {
    await executar(['--perfil', perfil, '--saida', saida, '--uma-leitura'], {
      conectar: async () => { conexoes++; return browser; },
    });
    assert.equal(conexoes, 1);
    assert.equal(leituras, 2);
    assert.equal(desconexoes, 1);
    const nomes = await readdir(saida);
    assert.equal(nomes.length, 2);
    for (const nome of nomes) assert.equal((await stat(join(saida, nome))).mode & 0o777, 0o600);
  } finally { await rm(perfil, { recursive: true }); }
});
