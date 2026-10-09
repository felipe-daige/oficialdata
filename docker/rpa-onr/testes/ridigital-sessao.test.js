import assert from 'node:assert/strict';
import { mkdtemp, readdir, readFile, rm, stat, utimes } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { after, before, beforeEach, describe, test } from 'node:test';

/**
 * Sessão das rotas de LEITURA do RI Digital: restaura o jar que já existe e NUNCA loga.
 * docs/provedores/onr/robos-matricula-certidao.md §3.3
 *
 * O jar mora em RPA_ESTADO_DIR e a conta vem de RPA_ONR_*, e o `config.js` lê as duas coisas ao ser
 * carregado. Por isso o diretório temporário e a conta de teste são fixados ANTES dos imports
 * dinâmicos: nenhum teste aqui toca `/estado` nem a sessão real da conta PJ.
 */

const COOKIES = [
  { name: 'ASP.NET_SessionId', value: 'valor-falso-1', domain: 'ridigital.org.br', path: '/' },
  { name: 'sessao-de-teste', value: 'valor-falso-2', domain: 'ridigital.org.br', path: '/' },
];

/**
 * Página que só aceita o que `restaurarSessao` tem direito de fazer: pedir o contexto e setar cookies.
 * Qualquer outra chamada (goto, click, evaluate, waitFor…) seria navegar ou logar e derruba o teste.
 */
const paginaFalsa = ({ contextoSabeSetarCookie = true } = {}) => {
  const chamadas = [];
  const contexto = contextoSabeSetarCookie
    ? {
        setCookie: async (...cookies) => {
          chamadas.push({ via: 'contexto', cookies });
        },
      }
    : {};
  const permitido = {
    browserContext: () => contexto,
    setCookie: async (...cookies) => {
      chamadas.push({ via: 'pagina', cookies });
    },
  };

  const page = new Proxy(permitido, {
    get(alvo, prop) {
      if (prop in alvo) return alvo[prop];
      if (typeof prop === 'symbol' || prop === 'then') return undefined;
      throw new Error(`restaurarSessao tocou em page.${prop}: isso é navegar ou logar`);
    },
  });

  return { page, chamadas };
};

describe('restaurarSessao', () => {
  let dir;
  let conta;
  let restaurarSessao;
  let sessao;
  let CODIGO;
  let FalhaRpa;

  before(async () => {
    dir = await mkdtemp(join(tmpdir(), 'ridigital-sessao-'));
    process.env.RPA_ESTADO_DIR = dir;
    process.env.RPA_ONR_MODO = 'certificado';
    process.env.RPA_ONR_CONTA = 'teste-sessao';

    ({ restaurarSessao } = await import('../src/onr/ridigital/sessao.js'));
    ({ CODIGO, FalhaRpa } = await import('../src/erros.js'));
    sessao = await import('../src/sessao.js');
    conta = (await import('../src/config.js')).contaOnr();
  });

  beforeEach(() => rm(join(dir, 'onr'), { recursive: true, force: true }));

  after(async () => {
    // Só apaga o que ESTE teste criou, e só debaixo do tmpdir.
    if (dir?.startsWith(tmpdir())) await rm(dir, { recursive: true, force: true });
  });

  const sessaoExpirada = (e) => e instanceof FalhaRpa && e.codigo === CODIGO.SESSAO_EXPIRADA;

  test('sem jar guardado a rota não loga: devolve SESSAO_EXPIRADA e não toca na página', async () => {
    const { page, chamadas } = paginaFalsa();

    await assert.rejects(restaurarSessao(page), sessaoExpirada);

    assert.deepEqual(chamadas, []);
    assert.deepEqual(await readdir(dir), [], 'não pode criar jar nenhum');
  });

  test('jar descartado (sem cookies) também é SESSAO_EXPIRADA', async () => {
    await sessao.gravarSessao(conta, COOKIES);
    await sessao.descartarSessao(conta);
    const { page, chamadas } = paginaFalsa();

    await assert.rejects(restaurarSessao(page), sessaoExpirada);

    assert.deepEqual(chamadas, []);
  });

  test('só o jar da conta corrente vale: o de outra conta é como não ter jar', async () => {
    await sessao.gravarSessao('cert-outra-conta', COOKIES);
    const { page, chamadas } = paginaFalsa();

    await assert.rejects(restaurarSessao(page), sessaoExpirada);

    assert.deepEqual(chamadas, []);
  });

  test('com jar, entrega os cookies ao contexto do navegador e mais nada', async () => {
    await sessao.gravarSessao(conta, COOKIES);
    const { page, chamadas } = paginaFalsa();

    const retorno = await restaurarSessao(page);

    assert.equal(retorno, undefined);
    assert.deepEqual(chamadas, [{ via: 'contexto', cookies: COOKIES }]);
  });

  test('contexto sem setCookie: cai no page.setCookie', async () => {
    await sessao.gravarSessao(conta, COOKIES);
    const { page, chamadas } = paginaFalsa({ contextoSabeSetarCookie: false });

    await restaurarSessao(page);

    assert.deepEqual(chamadas, [{ via: 'pagina', cookies: COOKIES }]);
  });

  test('jar vencido pelo relógio ainda é restaurado: quem diz se vale é o portal', async () => {
    await sessao.gravarSessao(conta, COOKIES, '2020-01-01T00:00:00.000Z');
    // Pré-condição: se isto deixar de ser "morta", o teste não prova mais o que promete.
    assert.equal(sessao.estadoSessao(await sessao.carregarSessao(conta)).viva, false);
    const { page, chamadas } = paginaFalsa();

    await restaurarSessao(page);

    assert.deepEqual(chamadas, [{ via: 'contexto', cookies: COOKIES }]);
  });

  test('nunca regrava o jar: o que um humano importou fica como estava', async () => {
    await sessao.gravarSessao(conta, COOKIES);
    const arquivo = join(dir, 'onr', `${conta}.json`);
    const passado = new Date('2020-01-01T00:00:00.000Z');
    await utimes(arquivo, passado, passado);
    const antes = await readFile(arquivo, 'utf8');
    const { page } = paginaFalsa();

    await restaurarSessao(page);

    assert.equal(await readFile(arquivo, 'utf8'), antes);
    assert.equal((await stat(arquivo)).mtimeMs, passado.getTime(), 'o arquivo não pode ter sido escrito');
    assert.deepEqual(await readdir(join(dir, 'onr')), [`${conta}.json`]);
  });
});

test('a rota de espiar restaura a sessão guardada e não passa pelo login', async () => {
  const fonte = await readFile(new URL('../src/servidor.js', import.meta.url), 'utf8');
  const rota = fonte.match(/'POST \/onr\/ridigital\/espiar': async \(corpo\) => \{[\s\S]*?\n {2}\},\n/);
  assert.ok(rota, 'a rota de espiar não foi encontrada em servidor.js');

  const codigo = rota[0]
    .split('\n')
    .filter((linha) => !linha.trim().startsWith('//'))
    .join('\n');

  assert.match(codigo, /await restaurarSessao\(page\)/);
  assert.doesNotMatch(codigo, /garantirSessao|importarSessao|manterSessao|conferirSessao/);
  assert.match(fonte, /import \{ restaurarSessao \} from '\.\/onr\/ridigital\/sessao\.js';/);
  // O detalhe de um pedido é pelo `id_pedido` do corpo; vazio ou ausente = a listagem.
  assert.match(
    codigo,
    /espiarRiDigital\(page, \{[^}]*\bidPedido: String\(corpo\.id_pedido \?\? ''\)\.trim\(\) \|\| null\b/,
    'a rota tem de repassar o id_pedido do corpo ao espiar',
  );
});
