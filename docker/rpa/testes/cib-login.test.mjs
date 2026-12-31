import assert from 'node:assert/strict';
import { mkdtemp, readFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test } from 'node:test';

const { JS, JS_GEO, onde, entrarNoPortalUmaVez, entrarNoServico, resolverRodadaGrade, criarLoginCib, URL_SERVICO } = await import('../ferramentas/cib-login.mjs');

const PORTAL = 'https://servicos.receitafederal.gov.br/login/?redirect=x';
const GOVBR = 'https://sso.acesso.gov.br/login?client_id=servicos.receitafederal.gov.br';
const INICIO = 'https://servicos.receitafederal.gov.br/servico/consultar-gerir-imoveis/#/inicio';
const SPA_LOGIN = 'https://servicos.receitafederal.gov.br/servico/consultar-gerir-imoveis/#/login';

/**
 * Página roteirizada: `estado.url` diz onde a aba está; cada clique chama `aoClicar`, que muda o estado.
 * `avaliar` responde pelas expressões exportadas em `JS`, que é o que o login lê.
 */
const pagina = (estado, aoClicar = () => {}) => {
  const p = {
    cliques: 0,
    leiturasBotao: 0,
    leiturasDesafio: [],
    gotos: [],
    goto: async (u) => { p.gotos.push(u); estado.url = estado.aoAbrir ?? u; },
    avaliar: async (e) => {
      if (e === JS.url) return estado.url;
      if (e === JS.tempoSessao) return estado.tempo ?? 0;
      if (e === JS.botaoEntrar) {
        p.leiturasBotao++;
        // Número: quantas leituras o botão ainda demora a aparecer (a tela Angular desenha depois da URL).
        if (typeof estado.botao === 'number') return estado.botao-- > 0 ? null : { x: 10, y: 10 };
        return estado.botao === false ? null : { x: 10, y: 10 };
      }
      if (e === JS.desafio) {
        if (!estado.desafio) return null;
        // `estado.larguras`: o iframe ainda mudando de tamanho, uma largura por leitura.
        const w = estado.larguras?.length ? estado.larguras.shift() : 400;
        p.leiturasDesafio.push(w);
        return { x: 0, y: 0, w, h: 600, src: 'https://hcaptcha/frame=challenge#id=a1' };
      }
      throw new Error(`expressão inesperada: ${e.slice(0, 40)}`);
    },
    clicarPonto: async () => { p.cliques++; aoClicar(estado, p.cliques); },
    foto: async () => '',
    alvos: async () => [{ type: 'iframe', url: 'https://hcaptcha/frame=challenge#id=a1', targetId: 'f1' }],
  };
  return p;
};
const rapido = { dormir: async () => {}, esperaMs: 50, evidencia: join(tmpdir(), 'cib-login-teste') };

test('onde a aba está', () => {
  assert.equal(onde(PORTAL), 'login_portal');
  assert.equal(onde(GOVBR), 'govbr');
  assert.equal(onde(SPA_LOGIN), 'login_servico');
  assert.equal(onde(INICIO), 'servico');
  assert.equal(onde('about:blank'), 'outro');
});

test('portal com desafio em grade: duas rodadas, gov.br vivo, entra e confirma a sessão', async () => {
  const estado = { url: 'about:blank', aoAbrir: PORTAL };
  const p = pagina(estado, (s) => { if (s.url === PORTAL) s.desafio = true; });
  let rodadas = 0;
  const resolverRodada = async () => {
    rodadas++;
    if (rodadas === 2) Object.assign(estado, { desafio: false, url: INICIO, tempo: 3600 });
    return {};
  };
  const r = await entrarNoPortalUmaVez({ page: p, chave2c: 'k', resolverRodada, ...rapido });
  assert.deepEqual(p.gotos, [URL_SERVICO]);
  assert.equal(r.ok, true, r.motivo);
  assert.equal(r.rodadas, 2);
  assert.equal(r.custoEstimadoBrl, 0.04);
});

test('botão do portal aparece segundos depois da URL: espera e entra', async () => {
  const estado = { url: 'about:blank', aoAbrir: PORTAL, botao: 3 };
  const p = pagina(estado, (s) => { if (s.url === PORTAL) s.desafio = true; });
  const resolverRodada = async () => { Object.assign(estado, { desafio: false, url: INICIO, tempo: 3600 }); return {}; };
  const r = await entrarNoPortalUmaVez({ page: p, chave2c: 'k', resolverRodada, ...rapido });
  assert.equal(r.ok, true, r.detalhe);
  // Três leituras vazias, depois duas iguais (posição parada).
  assert.equal(p.leiturasBotao, 5);
  assert.equal(p.cliques, 1);
});

test('botão do portal nunca aparece: desiste em 20 leituras, sem clicar nem gastar', async () => {
  const estado = { url: PORTAL, botao: false };
  const p = pagina(estado);
  const r = await entrarNoPortalUmaVez({ page: p, chave2c: 'k', ...rapido });
  assert.equal(r.ok, false);
  assert.equal(r.motivo, 'portal');
  assert.equal(p.leiturasBotao, 20);
  assert.equal(p.cliques, 0);
  assert.equal(r.custoEstimadoBrl, 0);
});

test('seis rodadas sem sair do login do portal: motivo captcha', async () => {
  const estado = { url: PORTAL, desafio: true };
  const r = await entrarNoPortalUmaVez({ page: pagina(estado), chave2c: 'k', resolverRodada: async () => ({}), ...rapido });
  assert.equal(r.ok, false);
  assert.equal(r.motivo, 'captcha');
  assert.equal(r.rodadas, 6);
  assert.equal(r.custoEstimadoBrl, 0.12);
});

test('desafio fora da grade é trocado de graça e o login segue', async () => {
  const estado = { url: PORTAL, desafio: true };
  let vez = 0;
  const resolverRodada = async () => {
    vez++;
    if (vez <= 2) return { trocado: true };
    Object.assign(estado, { desafio: false, url: INICIO, tempo: 3600 });
    return {};
  };
  const r = await entrarNoPortalUmaVez({ page: pagina(estado), chave2c: 'k', resolverRodada, ...rapido });
  assert.equal(r.ok, true, r.detalhe);
  assert.equal(r.trocas, 2);
  assert.equal(r.rodadas, 1);
  assert.equal(r.custoEstimadoBrl, 0.02);
});

test('só desafios fora da grade: desiste depois das trocas, sem custo', async () => {
  const estado = { url: PORTAL, desafio: true };
  const r = await entrarNoPortalUmaVez({ page: pagina(estado), chave2c: 'k', resolverRodada: async () => ({ trocado: true }), ...rapido });
  assert.equal(r.ok, false);
  assert.equal(r.motivo, 'captcha');
  assert.equal(r.trocas, 5);
  assert.equal(r.rodadas, 0);
  assert.equal(r.custoEstimadoBrl, 0);
});

test('rodada com imagem única pede outro desafio pelo recarregar, sem chamar o solver', async () => {
  const cliques = [];
  const page = { clicarPonto: async (x, y) => { cliques.push([x, y]); }, foto: async () => '' };
  const geo = { instrucao: 'Clique no objeto que quebra o padrão da linha', grade: null, tiles: [], novo: { x: 60, y: 520, w: 30, h: 30 }, assin: '' };
  const nav = { sessaoDeIframe: async () => ({ avaliar: async (e) => (e === JS_GEO ? geo : true) }) };
  let solver = 0;
  const r = await resolverRodadaGrade({ page, nav, frameAlvo: { targetId: 'f1', rect: { x: 450, y: 90 } }, chave2c: 'k',
    classificarGrade: async () => { solver++; return []; }, rodada: 1, anterior: { assinatura: '' }, guardar: async () => {}, dormir: async () => {} });
  assert.deepEqual(r, { trocado: true });
  assert.deepEqual(cliques, [[525, 625]]);
  assert.equal(solver, 0);
});

test('desafio mudando de tamanho: só resolve com a posição repetida em duas leituras', async () => {
  const estado = { url: PORTAL, desafio: true, larguras: [520, 460, 400] };
  let rect = null;
  const resolverRodada = async ({ frameAlvo }) => {
    rect = frameAlvo.rect;
    Object.assign(estado, { desafio: false, url: INICIO, tempo: 3600 });
    return {};
  };
  const r = await entrarNoPortalUmaVez({ page: pagina(estado), chave2c: 'k', resolverRodada, ...rapido });
  assert.equal(r.ok, true, r.detalhe);
  assert.equal(rect.w, 400);
  assert.deepEqual(estado.larguras, []);
});

test('rodada recorta e clica pela posição do iframe relida com a grade pronta', async () => {
  const cliques = [];
  const fotos = [];
  const page = {
    clicarPonto: async (x, y) => { cliques.push([x, y]); },
    foto: async (r) => { fotos.push(r); return 'b64'; },
    avaliar: async (e) => (e === JS.desafio ? { x: 513, y: 78, w: 400, h: 600, src: 's' } : null),
  };
  const tile = (i) => ({ x: 10 + (i % 3) * 130, y: 130 + Math.floor(i / 3) * 130, w: 120, h: 120 });
  const geo = { instrucao: 'Selecione o animal que voa', grade: { x: 10, y: 130, w: 380, h: 380 }, ref: null,
    tiles: [...Array(9)].map((_, i) => tile(i)), avancar: { x: 300, y: 550, w: 80, h: 35 }, novo: null, assin: 'a|b' };
  const nav = { sessaoDeIframe: async () => ({ avaliar: async (e) => (e === JS_GEO ? geo : true) }) };
  const r = await resolverRodadaGrade({ page, nav, frameAlvo: { targetId: 'f1', rect: { x: 452, y: 90 } }, chave2c: 'k',
    classificarGrade: async () => [1], rodada: 1, anterior: { assinatura: '' }, guardar: async () => {}, dormir: async () => {} });
  assert.deepEqual(r, {});
  assert.deepEqual(fotos[0], { x: 523, y: 208, width: 380, height: 380 });
  assert.ok(Math.abs(cliques[0][0] - (513 + 10 + 60)) <= 5 && Math.abs(cliques[0][1] - (78 + 130 + 60)) <= 5, JSON.stringify(cliques[0]));
  assert.deepEqual(cliques.at(-1), [513 + 300 + 40, 78 + 550 + 17.5]);
});

test('rodada que não avança encerra cedo, sem gastar as seis', async () => {
  const estado = { url: PORTAL, desafio: true };
  const r = await entrarNoPortalUmaVez({ page: pagina(estado), chave2c: 'k', resolverRodada: async () => ({ parado: 'rodada não avançou' }), ...rapido });
  assert.equal(r.motivo, 'captcha');
  assert.equal(r.rodadas, 1);
});

test('gov.br pede login e o certificado falha: motivo certificado, custo somado', async () => {
  const estado = { url: PORTAL };
  const p = pagina(estado, (s) => { s.url = GOVBR; });
  const entrarGovbr = async () => ({ ok: false, rodadas: 1, custoEstimadoBrl: 0.02, motivo: 'gov.br não liberou' });
  const r = await entrarNoPortalUmaVez({ page: p, chave2c: 'k', entrarGovbr, resolverRodada: async () => ({}), ...rapido });
  assert.equal(r.ok, false);
  assert.equal(r.motivo, 'certificado');
  assert.equal(r.custoEstimadoBrl, 0.02);
});

test('botão ainda se mexendo: só clica quando duas leituras seguidas dão a mesma posição', async () => {
  const posicoes = [{ x: 1140, y: 598 }, { x: 1140, y: 406 }, { x: 1140, y: 378 }, { x: 1140, y: 378 }];
  const cliques = [];
  const page = {
    avaliar: async (e) => {
      if (e === JS.botaoEntrar) return posicoes.length > 1 ? posicoes.shift() : posicoes[0];
      if (e === JS.url) return cliques.length ? INICIO : SPA_LOGIN;
      return null;
    },
    clicarPonto: async (x, y) => { cliques.push([x, y]); },
  };
  const r = await entrarNoServico({ page, ...rapido });
  assert.equal(r.ok, true, r.detalhe);
  assert.deepEqual(cliques, [[1140, 378]]);
});

test('serviço parado no login interno: clica "Entrar com gov.br" sem captcha', async () => {
  const estado = { url: SPA_LOGIN, tempo: 1800 };
  const p = pagina(estado, (s) => { s.url = INICIO; });
  const r = await entrarNoPortalUmaVez({ page: p, chave2c: 'k', resolverRodada: async () => { throw new Error('não devia haver desafio'); }, ...rapido });
  assert.equal(r.ok, true, r.motivo);
  assert.equal(p.cliques, 1);
  assert.equal(r.custoEstimadoBrl, 0);
});

test('livro próprio: o freio recusa sem tocar a página e grava em <dir>/relogin-livro.jsonl', async () => {
  const dir = await mkdtemp(join(tmpdir(), 'cib-livro-'));
  let agora = Date.parse('2026-12-22T15:00:00Z');
  let chamadas = 0;
  const entrar = async () => { chamadas++; return { ok: true, rodadas: 1, custoEstimadoBrl: 0.02, motivo: null }; };
  const login = criarLoginCib({ dir, chave2c: 'k', porDia: 2, agora: () => agora, entrarUmaVez: entrar });
  assert.equal((await login({}, {})).ok, true);
  agora += 11 * 60000;
  assert.equal((await login({}, {})).ok, true);
  agora += 11 * 60000;
  const r = await login({}, {});
  assert.equal(r.ok, false);
  assert.equal(r.motivo, 'freio');
  assert.match(r.detalhe, /LIMITE_DIARIO/);
  assert.equal(chamadas, 2);
  const livro = (await readFile(join(dir, 'relogin-livro.jsonl'), 'utf8')).trim().split('\n').map((l) => JSON.parse(l));
  assert.ok(livro.every((l) => l.grupo === 'cib'));
});

test('botão do portal é um input submit: a expressão acha pelo value', () => {
  const caixa = { x: 600, y: 440, width: 200, height: 40 };
  const el = (props) => ({ innerText: '', value: '', getBoundingClientRect: () => caixa, scrollIntoView: () => {}, ...props });
  const achar = (elementos) => {
    const document = { querySelectorAll: (sel) => elementos.filter((e) => sel.split(',').includes(e.sel)) };
    return new Function('document', `return ${JS.botaoEntrar}`)(document);
  };
  // Portal (HTML real de 22/12/2026): <input type="submit" class="br-button primary" value="Entrar com GovBR">.
  assert.deepEqual(achar([el({ sel: 'input[type=submit]', value: 'Entrar com GovBR' })]), { x: 700, y: 460 });
  // Login interno do serviço: <button>Entrar com gov.br</button>.
  assert.deepEqual(achar([el({ sel: 'button', innerText: 'Entrar com gov.br' })]), { x: 700, y: 460 });
  assert.equal(achar([el({ sel: 'input[type=submit]', value: 'Pesquisar' })]), null);
});

test('assinatura da grade muda com as imagens, venha a imagem de onde vier', () => {
  const assinar = (urls) => {
    const imgs = urls.map((u) => ({ bg: `url("${u}")` }));
    const document = { querySelector: () => null, querySelectorAll: (sel) => (sel === '.task-image .image' ? imgs : []) };
    return new Function('document', 'getComputedStyle', `return ${JS_GEO}`)(document, (e) => ({ backgroundImage: e.bg })).assin;
  };
  assert.equal(assinar(['https://imgs.hcaptcha.com/abcdefgh12']), 'abcdefgh12');
  // Endereço fora do padrão antigo (prova real de 22/12/2026): a assinatura não pode sair vazia nem igual.
  const a = assinar(['blob:https://newassets.hcaptcha.com/1111-aaaa', 'blob:https://newassets.hcaptcha.com/2222-bbbb']);
  const b = assinar(['blob:https://newassets.hcaptcha.com/3333-cccc', 'blob:https://newassets.hcaptcha.com/4444-dddd']);
  assert.ok(a.replace(/\|/g, ''));
  assert.notEqual(a, b);
  // Imagem embutida, sem endereço nenhum: vale o fim do próprio conteúdo.
  const c = assinar(['data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD' + 'x'.repeat(40) + 'AAAA']);
  const d = assinar(['data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD' + 'x'.repeat(40) + 'BBBB']);
  assert.ok(c.replace(/\|/g, ''));
  assert.notEqual(c, d);
});

test('as expressões enviadas ao navegador compilam', () => {
  for (const [nome, js] of Object.entries(JS)) {
    assert.doesNotThrow(() => new Function(`return (${js});`), `${nome} não compila`);
  }
});
