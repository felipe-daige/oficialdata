/** Esperas e avaliações sobre uma página do CDP cru — o que o Puppeteer dava e o canal cru não dá.
 *
 * 🔴 Fica AO LADO de `cdp-cru.mjs`/`cdp-browser-ws.mjs`, sem tocá-los: aqueles dois sustentam CCC e
 * MTE em produção, e o porte dos atendentes não é motivo para mexer no transporte que já funciona.
 *
 * O canal cru expõe só `avaliar(expressão)`. Daí as duas diferenças que mordem quem vem do Puppeteer:
 * - **a expressão é string, não função**: função com closure não existe dentro da página. Por isso
 *   `avaliarFuncao` serializa a função E o argumento como literal (`(fn)({...})`);
 * - **não há `waitForSelector`/`waitForFunction`**: aqui são laços de leitura (condition-based
 *   waiting), com teto e rótulo, nunca `dormir` de valor chutado.
 *
 * Erro de avaliação durante navegação ("Cannot find context") é transitório e NÃO encerra a espera.
 * `CDP_TIMEOUT` sim: teto de protocolo não se resolve tentando de novo, e insistir prende o laço de
 * quem chama muito além do que ele pediu.
 */
const dormir = (ms) => new Promise((r) => setTimeout(r, ms));

const esgotada = (rotulo) => Object.assign(
  new Error(`ESPERA_ESGOTADA: ${rotulo}`), { code: 'ESPERA_ESGOTADA', rotulo },
);

/** Serializa `fn` e `arg` numa expressão única. `arg` vira literal JSON: nada de fora atravessa. */
export function avaliarFuncao(pagina, fn, arg, { proibirClosure = false } = {}) {
  const texto = String(fn);
  if (proibirClosure && /\b(require|globalThis\.[A-Za-z_$])/.test(texto)) throw Error('CLOSURE_DETECTADA');
  if (proibirClosure) {
    // Heurística barata e explícita: identificador solto que não é global conhecido da página.
    const corpo = texto.slice(texto.indexOf('=>') + 2);
    const nomes = corpo.match(/[A-Za-z_$][\w$]*/g) ?? [];
    const conhecidos = new Set(['document', 'window', 'location', 'fetch', 'URL', 'URLSearchParams',
      'JSON', 'Math', 'Number', 'String', 'Boolean', 'Array', 'Object', 'Promise', 'AbortSignal',
      'return', 'const', 'let', 'var', 'await', 'async', 'typeof', 'new', 'of', 'in', 'true',
      'false', 'null', 'undefined', 'if', 'else', 'for', 'eproc', '$', 'jQuery']);
    for (const n of nomes) {
      if (conhecidos.has(n) || texto.slice(0, texto.indexOf('=>')).includes(n)) continue;
      throw Object.assign(Error(`CLOSURE_DETECTADA: ${n}`), { code: 'CLOSURE_DETECTADA', nome: n });
    }
  }
  const argumento = arg === undefined ? '' : JSON.stringify(arg);
  return pagina.avaliar(`(${texto})(${argumento})`);
}

/** Laço de leitura até a expressão dar verdadeiro. Devolve o valor lido. */
export async function esperarValor(pagina, expressao, { timeout = 20000, intervalo = 250, rotulo = expressao } = {}) {
  const limite = Date.now() + timeout;
  for (;;) {
    try {
      const v = await pagina.avaliar(expressao);
      if (v) return v;
    } catch (e) {
      // Teto de protocolo é do transporte, não da página: não insistir.
      if (e?.code === 'CDP_TIMEOUT') throw e;
      // Contexto trocado por navegação em curso: a leitura seguinte vale.
    }
    if (Date.now() >= limite) throw esgotada(rotulo);
    await dormir(intervalo);
  }
}

export const expressaoSeletor = (seletor) => `!!document.querySelector(${JSON.stringify(seletor)})`;

export const esperarSeletor = (pagina, seletor, opcoes = {}) =>
  esperarValor(pagina, expressaoSeletor(seletor), { rotulo: `seletor ${seletor}`, ...opcoes });

export const existeSeletor = async (pagina, seletor) =>
  Boolean(await pagina.avaliar(expressaoSeletor(seletor)).catch(() => false));

/** Como o `waitForFunction`: aceita função (sem closure) ou expressão pronta. */
export const esperarCondicao = (pagina, condicao, { rotulo = 'condição', ...opcoes } = {}) => {
  const texto = typeof condicao === 'function' ? `(${String(condicao)})()` : String(condicao);
  return esperarValor(pagina, texto, { rotulo, ...opcoes });
};

/** `src` dos iframes pelo DOM. O canal cru não lista frames, mas o sitekey está no `src`. */
export const iframesSrc = async (pagina) =>
  (await pagina.avaliar('[...document.querySelectorAll("iframe")].map(f => f.src)')) ?? [];

/** Busca DENTRO da página: o `goto` do canal cru não devolve status, e a ficha precisa do 200.
 * `same-origin` é obrigatório — sem cookie a origem responde como visitante deslogado. */
export const buscarNaPagina = (pagina, url, { timeout = 60000, metodo = 'GET', corpo = null } = {}) =>
  avaliarFuncao(pagina, async ({ url, timeout, metodo, corpo }) => {
    const r = await fetch(url, {
      method: metodo,
      credentials: 'same-origin',
      ...(corpo === null ? {} : { body: new URLSearchParams(corpo) }),
      signal: AbortSignal.timeout(timeout),
    });
    return { http: r.status, corpo: await r.text() };
  }, { url, timeout, metodo, corpo });
