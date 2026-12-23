import assert from 'node:assert/strict';
import { test } from 'node:test';
import vm from 'node:vm';

const {
  validarPedidoCertidao, nascimentoParaTeclas, periodoConsulta, interpretarPorta, interpretarEmissao, semCertidaoNoPeriodo,
  emitirCertidao, atenderCertidao, freioCertidoes, jsConsultar, PADRAO_PORTAS, relativoDaApi, JS_DESAFIO_VISIVEL, jsBotao, jsCampo,
  JS_ORIGEM_VIEWPORT, jsSobPonteiro, trajeto, jsDiagnosticoPonteiro, JS_ESTADO_CAPTCHA,
} = await import('../ferramentas/rfb-certidoes.mjs');

test('pedido: cada tipo com o seu documento, PF exige nascimento válido, obra completa a aferição', () => {
  assert.deepEqual(validarPedidoCertidao({ id: 'abc12345', tipo: 'pj', ni: '63.112.970/0001-07' }), { id: 'abc12345', tipo: 'PJ', ni: '63112970000107' });
  assert.deepEqual(validarPedidoCertidao({ id: 'abc12345', tipo: 'PJ', ni: '12ABC34501DE35' }).ni, '12ABC34501DE35', 'CNPJ alfanumérico');
  assert.match(validarPedidoCertidao({ id: 'abc12345', tipo: 'PJ', ni: '6311297000010' }).erro, /14/);
  assert.match(validarPedidoCertidao({ id: 'abc12345', tipo: 'PF', ni: '11144477735' }).erro, /nascimento/);
  assert.match(validarPedidoCertidao({ id: 'abc12345', tipo: 'PF', ni: '11144477735', nascimento: '1990-02-30' }).erro, /nascimento/);
  assert.equal(validarPedidoCertidao({ id: 'abc12345', tipo: 'PF', ni: '111.444.777-35', nascimento: '1990-02-28' }).nascimento, '1990-02-28');
  assert.equal(validarPedidoCertidao({ id: 'abc12345', tipo: 'OBRA', ni: '900012345678' }).afericao, '000');
  assert.equal(validarPedidoCertidao({ id: 'abc12345', tipo: 'OBRA', ni: '900012345678', afericao: '7' }).afericao, '007');
  assert.equal(validarPedidoCertidao({ id: 'abc12345', tipo: 'ITR', ni: '1.234.567-8' }).ni, '12345678');
  assert.match(validarPedidoCertidao({ id: 'x', tipo: 'PJ', ni: '63112970000107' }).erro, /id/);
  assert.match(validarPedidoCertidao({ id: 'abc12345', tipo: 'EF', ni: '63112970000107' }).erro, /tipo/);
});

test('nascimento vira as teclas do campo e o período respeita o piso do acervo', () => {
  assert.equal(nascimentoParaTeclas('1990-02-28'), '28021990');
  assert.deepEqual(periodoConsulta('PJ', new Date('2026-12-22T15:00:00Z')), { periodoInicio: '2025-12-22', periodoFim: '2026-12-22' });
  assert.deepEqual(periodoConsulta('OBRA', new Date('2022-01-10T15:00:00Z')), { periodoInicio: '2021-06-01', periodoFim: '2022-01-10' });
});

test('porta: Sucesso com idConsulta abre; 023 e 5xx viram código, sem veredito', () => {
  assert.deepEqual(interpretarPorta({ s: 200, t: '{"status":"Sucesso","mensagem":{"texto":""},"idConsulta":"abc"}' }), { ok: true, idConsulta: 'abc' });
  assert.deepEqual(interpretarPorta({ s: 400, t: '{"codigo":"023","mensagem":{"texto":"Captcha inválido"}}' }), { ok: false, codigo: '023', mensagem: 'Captcha inválido' });
  assert.equal(interpretarPorta({ s: 502, t: '<html>' }).codigo, 'HTTP_5XX');
});

test('emissão: PDF, processando, estado definitivo e erro são quatro desfechos distintos', () => {
  assert.equal(interpretarEmissao({ s: 200, t: '{"statusEmissao":"Sucesso","pdf":"JVBERi0="}' }).pdf, 'JVBERi0=');
  assert.deepEqual(interpretarEmissao({ s: 200, t: '{"statusEmissao":"EmProcessamento"}' }), { processando: true });
  assert.deepEqual(interpretarEmissao({ s: 200, t: '{"statusEmissao":"SemDireitoCertidao","mensagem":{"texto":"insuficientes"}}' }),
    { definitivo: true, statusEmissao: 'SemDireitoCertidao', mensagem: 'insuficientes' });
  assert.equal(interpretarEmissao({ s: 200, t: '{"statusEmissao":"SistemaIndisponivel"}' }).codigo, 'SistemaIndisponivel');
  assert.equal(semCertidaoNoPeriodo({ mensagem: 'Não existe certidão emitida para os dados consultados.' }), true);
});

test('as expressões que vão ao navegador compilam', () => {
  for (const js of [`(${JS_DESAFIO_VISIVEL})`, jsBotao('Emitir Certidão'), jsCampo('niContribuinte'), JS_ORIGEM_VIEWPORT, jsSobPonteiro(12, 34), jsDiagnosticoPonteiro(12, 34), JS_ESTADO_CAPTCHA,
    jsConsultar({ pedido: { tipo: 'OBRA', ni: '900012345678', afericao: '000' }, idConsulta: 'x', hoje: new Date('2026-12-22T12:00:00Z') })]) {
    assert.doesNotThrow(() => new Function(`return ${js}`));
  }
  const corpo = jsConsultar({ pedido: { tipo: 'ITR', ni: '12345678' }, idConsulta: 'id-1', hoje: new Date('2026-12-22T12:00:00Z') });
  assert.match(corpo, /\\"tipoContribuinte\\":\\"ITR\\",\\"tipoContribuinteEnum\\":\\"CIB\\"/);
  assert.match(corpo, /\\"periodoInicio\\":\\"2025-12-22\\"/);
});

test('portas observadas pelo Chrome: as duas com captcha e a emissão, por URL relativa ou absoluta, e nada mais', () => {
  const urls = ['api/consulta/validar-contribuinte', 'api/consulta', 'api/consulta/seg-via/abc',
    'https://servicos.receitafederal.gov.br/servico/certidoes/api/Emissao/verificar', 'https://servicos.receitafederal.gov.br/servico/certidoes/api/Emissao', 'api/env'];
  assert.deepEqual(urls.filter((u) => PADRAO_PORTAS.test(u)).map(relativoDaApi), ['consulta/validar-contribuinte', 'Emissao/verificar', 'Emissao']);
});

/**
 * Aba simulada: responde às expressões pelo que elas pedem e faz o papel da tela quando o botão é clicado
 * (a porta entra nas respostas vistas pelo Chrome; a emissão grava `EmProcessamento` e depois o PDF).
 */
const abaFalsa = ({ porta = { s: 200, t: '{"status":"Sucesso","idConsulta":"id-1"}' }, consultas = [], emissoes = [], verificar = { s: 200, t: '{"status":"Sucesso"}' }, desafio = false } = {}) => {
  const estado = { espiao: [], campo: null, valores: {}, botao: null, goto: [], teclas: [], consultas: [...consultas], emissoes: [...emissoes], cliques: 0 };
  const page = {
    estado,
    async goto(u) { estado.goto.push(u); if (u !== 'about:blank') { estado.valores = {}; } },
    async bringToFront() {},
    async foto() { return 'cG5n'; },
    async clicarPonto(x, y) {
      estado.cliques += 1;
      if (y !== 60) return;
      if (estado.botao === 'Consultar Certidão') estado.espiao.push({ u: 'api/consulta/validar-contribuinte', ...porta });
      const emitir = () => { for (const e of estado.emissoes) estado.espiao.push({ u: 'api/Emissao', s: 200, t: JSON.stringify(e) }); };
      if (estado.botao === 'Emitir Certidão') {
        estado.espiao.push({ u: 'api/Emissao/verificar', ...verificar });
        if (!/Emitida/.test(verificar.t)) emitir();
      }
      if (estado.botao === 'Emitir Nova Certidão') emitir();
    },
    async digitarTexto(s) { estado.teclas.push(s); estado.valores[estado.campo] = s; },
    async observarRespostas(padrao) { estado.observando = padrao; },
    respostas() { return estado.observando ? estado.espiao.filter((r) => estado.observando.test(r.u)) : []; },
    limparRespostas() { estado.espiao = []; },
    async avaliar(expr) {
      if (expr.includes('__rfbCert')) throw new Error('espião na página');
      if (expr.includes('scrollIntoView') && expr.includes('input[name=')) { estado.campo = expr.match(/input\[name=(\w+)\]/)[1]; return { x: 10, y: 20 }; }
      if (expr.includes('e.select')) return true;
      if (expr.includes('.value||""')) return estado.valores[expr.match(/input\[name=(\w+)\]/)[1]] ?? '';
      if (expr.includes('querySelectorAll("button")')) { estado.botao = JSON.parse(expr.match(/=>("[^"]+")===b\.innerText/)[1]); return { x: 50, y: 60 }; }
      if (expr.includes('frame=challenge')) return desafio;
      if (expr.includes('"ponto="')) return 'ponto=INPUT hover=DIV n=9';
      if (expr.includes('outerHeight')) return { x: 10, y: 153, r: 1 };
      if (expr.includes(':hover')) return estado.alinhado ?? true;
      if (expr.includes('api/consulta') && expr.includes('seg-via')) return estado.consultas.shift() ?? { http: 200, status: null, mensagem: 'Não existe certidão emitida', certidoes: [] };
      throw new Error(`expressão inesperada: ${expr.slice(0, 60)}`);
    },
  };
  return page;
};
const rapido = { dormir: async () => {}, esperaMs: 1 };

test('certidão válida no período: 2ª via, sem emitir nada', async () => {
  const page = abaFalsa({ consultas: [{ http: 200, status: 'Sucesso', nome: 'F. D. D. SERVICOS LTDA', certidoes: [{}],
    escolhida: { tipoCertidao: 'Negativa', numeroControle: 'BD31.E220.FC38.D92C', dataValidade: '2027-02-28', situacao: 'Válida' }, pdf: 'JVBERi0x' }] });
  const r = await emitirCertidao({ page, pedido: { tipo: 'PJ', ni: '63112970000107' }, ...rapido });
  assert.equal(r.estado, 'SUCESSO');
  assert.equal(r.via, 'segunda-via');
  assert.equal(r.certidao.tipoCertidao, 'Negativa');
  assert.equal(page.estado.espiao.some((e) => /Emissao/.test(e.u)), false, 'não emitiu');
  assert.deepEqual(page.estado.teclas, ['63112970000107']);
});

test('mão de gente: a página rola antes do formulário e o mouse anda até cada ponto antes do clique', async () => {
  const page = abaFalsa({ consultas: [{ http: 200, status: 'Sucesso', nome: 'X', certidoes: [{}],
    escolhida: { tipoCertidao: 'Negativa', numeroControle: 'A', dataValidade: '2027-02-28', situacao: 'Válida' }, pdf: 'JVBERi0x' }] });
  const trilha = [];
  page.moverPara = async (x, y) => { trilha.push(['mover', Math.round(x), Math.round(y)]); };
  page.rolar = async (dy) => { trilha.push(['rolar', Math.sign(dy)]); };
  const clicar = page.clicarPonto;
  page.clicarPonto = async (x, y) => { trilha.push(['clicar', x, y]); return clicar(x, y); };
  const r = await emitirCertidao({ page, pedido: { tipo: 'PJ', ni: '63112970000107' }, ...rapido });
  assert.equal(r.estado, 'SUCESSO');
  const cliques = trilha.map((e, i) => [e, i]).filter(([e]) => e[0] === 'clicar');
  assert.ok(cliques.length >= 2, 'clicou no campo e no botão');
  for (const [[, x, y], i] of cliques) assert.deepEqual(trilha[i - 1], ['mover', x, y], 'o mouse chegou ao ponto antes do clique');
  const primeiroClique = cliques[0][1];
  assert.ok(trilha.slice(0, primeiroClique).some((e) => e[0] === 'rolar' && e[1] > 0), 'rolou para baixo antes de preencher');
});

const valida = () => ({ consultas: [{ http: 200, status: 'Sucesso', nome: 'X', certidoes: [{}],
  escolhida: { tipoCertidao: 'Negativa', numeroControle: 'A', dataValidade: '2027-02-28', situacao: 'Válida' }, pdf: 'JVBERi0x' }] });
/** Mouse da tela falso: grava o que a máquina faria e entrega o clique à aba no ponto da PÁGINA (origem 10,153). */
const telaFalsa = (page, { quebrar = false, tecladoMudo = false } = {}) => {
  const clicarNaAba = page.clicarPonto;
  const tela = { trilha: [], diretos: 0 };
  tela.digitar = async (s, o = {}) => {
    if (quebrar) throw new Error('X11 sem resposta');
    tela.trilha.push(['digitar', s, Boolean(o.substituir)]);
    if (!tecladoMudo) page.estado.valores[page.estado.campo] = s;
  };
  page.clicarPonto = async (x, y) => { tela.diretos += 1; return clicarNaAba(x, y); };
  tela.mover = async (x, y) => { if (quebrar) throw new Error('X11 sem resposta'); tela.trilha.push(['mover', x, y]); };
  tela.rolar = async (n) => { tela.trilha.push(['rolar', n]); };
  tela.clicar = async (x, y) => { tela.trilha.push(['clicar', x, y]); return clicarNaAba(x - 10, y - 153); };
  return tela;
};

test('conferência do ponteiro: vale o elemento do ponto estar entre os :hover (rótulo sobre o campo), e recusa ponteiro em outro lugar', () => {
  const label = { tag: 'LABEL' }, input = { tag: 'INPUT' }, titulo = { tag: 'DIV' }, html = { tag: 'HTML' };
  const rodar = (noPonto, hover) => vm.runInNewContext(jsSobPonteiro(304, 378), {
    document: { elementFromPoint: () => noPonto, querySelectorAll: () => hover },
  });
  assert.equal(rodar(label, [html, label, input]), true, 'sobre o rótulo, o campo também fica em hover e vem depois');
  assert.equal(rodar(input, [html, input]), true);
  assert.equal(rodar(input, [html, titulo]), false, 'ponteiro no título');
  assert.equal(rodar(null, [html]), false);
});

test('trajeto: 15 a 30 pontos inteiros, o último exatamente no destino', () => {
  for (let i = 0; i < 50; i++) {
    const pts = trajeto({ x: 900, y: 700 }, { x: 60, y: 213 });
    assert.ok(pts.length >= 15 && pts.length <= 30);
    assert.ok(pts.every((p) => Number.isInteger(p.x) && Number.isInteger(p.y) && p.x >= 0 && p.y >= 0));
    assert.deepEqual(pts.at(-1), { x: 60, y: 213 });
  }
});

test('mouse da tela: rola pela rodinha real e cada clique sai pelo X11, no ponto da página somado à origem, depois do trajeto', async () => {
  const page = abaFalsa(valida());
  const tela = telaFalsa(page);
  const r = await emitirCertidao({ page, pedido: { tipo: 'PJ', ni: '63112970000107' }, ...rapido, tela });
  assert.equal(r.estado, 'SUCESSO');
  assert.equal(tela.diretos, 0, 'nenhum clique pelo Chrome');
  const cliques = tela.trilha.map((e, i) => [e, i]).filter(([e]) => e[0] === 'clicar');
  assert.deepEqual(cliques.map(([e]) => [e[1], e[2]]), [[20, 173], [60, 213]], 'campo (10,20) e botão (50,60) na tela');
  for (const [[, x, y], i] of cliques) assert.deepEqual(tela.trilha[i - 1], ['mover', x, y], 'o ponteiro chegou ao ponto antes do clique');
  assert.ok(tela.trilha.slice(0, cliques[0][1]).some((e) => e[0] === 'rolar' && e[1] > 0), 'rolou para baixo antes de preencher');
  assert.deepEqual(tela.trilha.filter((e) => e[0] === 'digitar'), [['digitar', '63112970000107', true]], 'CNPJ pelo teclado da tela, tomando o lugar do que houver');
  assert.ok(tela.trilha.findIndex((e) => e[0] === 'digitar') > cliques[0][1], 'digita depois de clicar no campo');
  assert.deepEqual(page.estado.teclas, [], 'nada digitado pelo Chrome');
  assert.equal(page.estado.observando, PADRAO_PORTAS, 'respostas lidas pelo Chrome');
});

test('teclado da tela que não preenche: o campo é digitado pelo Chrome e o motivo vai ao registro', async () => {
  const page = abaFalsa(valida());
  const tela = telaFalsa(page, { tecladoMudo: true });
  const linhas = [];
  const r = await emitirCertidao({ page, pedido: { tipo: 'PJ', ni: '63112970000107' }, ...rapido, tela, registro: (m) => linhas.push(m) });
  assert.equal(r.estado, 'SUCESSO');
  assert.deepEqual(page.estado.teclas, ['63112970000107']);
  assert.ok(linhas.some((m) => /teclado da tela não preencheu niContribuinte; teclado pelo Chrome/.test(m)));
});

test('mouse da tela: :hover atrasado é esperado com micro-movimento, e o clique sai pela tela quando confere', async () => {
  const page = abaFalsa(valida());
  const tela = telaFalsa(page);
  let perguntas = 0;
  const avaliar = page.avaliar;
  page.avaliar = async (expr) => {
    if (expr.includes(':hover') && !expr.includes('"ponto="')) { perguntas += 1; return perguntas % 3 === 0; }
    return avaliar(expr);
  };
  const r = await emitirCertidao({ page, pedido: { tipo: 'PJ', ni: '63112970000107' }, ...rapido, tela });
  assert.equal(r.estado, 'SUCESSO');
  assert.equal(tela.diretos, 0, 'nenhum clique pelo Chrome');
  const cliques = tela.trilha.map((e, i) => [e, i]).filter(([e]) => e[0] === 'clicar');
  assert.equal(cliques.length, 2);
  for (const [[, x, y], i] of cliques) assert.deepEqual(tela.trilha[i - 1], ['mover', x, y], 'volta ao ponto exato antes do clique');
  assert.ok(tela.trilha.some((e, i) => e[0] === 'mover' && i < cliques[0][1] && Math.abs(e[1] - 20) === 1 && e[2] === 173), 'micro-movimento de 1 px');
});

test('mouse da tela fora do ponto, ou X11 mudo: o clique volta a ser o do Chrome e o motivo vai ao registro', async () => {
  for (const [nome, prep] of [['desalinhado', (page) => { page.estado.alinhado = false; return telaFalsa(page); }], ['quebrado', (page) => telaFalsa(page, { quebrar: true })]]) {
    const page = abaFalsa(valida());
    const tela = prep(page);
    const linhas = [];
    const r = await emitirCertidao({ page, pedido: { tipo: 'PJ', ni: '63112970000107' }, ...rapido, tela, registro: (m) => linhas.push(m) });
    assert.equal(r.estado, 'SUCESSO', nome);
    assert.equal(tela.trilha.some((e) => e[0] === 'clicar'), false, `${nome}: nada clicado pela tela`);
    assert.ok(tela.diretos >= 2, `${nome}: campo e botão pelo Chrome`);
    assert.ok(linhas.some((m) => /clique pelo Chrome/.test(m)), `${nome}: registro diz por quê`);
    if (nome === 'quebrado') {
      assert.deepEqual(page.estado.teclas, ['63112970000107'], 'X11 mudo: teclado pelo Chrome');
      assert.ok(linhas.some((m) => /teclado da tela falhou \(X11 sem resposta\)/.test(m)));
    }
    if (nome === 'desalinhado') assert.ok(linhas.some((m) => /\[ponto=INPUT hover=DIV n=9\]/.test(m)), 'registro traz o que está sob o ponteiro');
  }
});

test('PF: digita nascimento e, sem certidão no período, emite pelo botão e reconsulta o tipo', async () => {
  const page = abaFalsa({
    consultas: [
      { http: 200, status: null, mensagem: 'Não existe certidão emitida para os dados consultados.', certidoes: [] },
      { http: 200, status: 'Sucesso', certidoes: [{}], escolhida: { tipoCertidao: 'Positiva com efeitos de negativa', numeroControle: 'AAAA.BBBB', situacao: 'Válida' }, pdf: 'JVBERi0y' },
    ],
    emissoes: [{ statusEmissao: 'EmProcessamento' }, { statusEmissao: 'Sucesso', pdf: 'JVBERi0z' }],
  });
  const r = await emitirCertidao({ page, pedido: { tipo: 'PF', ni: '11144477735', nascimento: '1990-02-28' }, ...rapido });
  assert.equal(r.estado, 'SUCESSO');
  assert.equal(r.via, 'emissao');
  assert.equal(r.pdf, 'JVBERi0z', 'o PDF é o da emissão, não o da reconsulta');
  assert.equal(r.certidao.tipoCertidao, 'Positiva com efeitos de negativa');
  assert.deepEqual(page.estado.teclas, ['11144477735', '28021990', '11144477735', '28021990']);
  assert.equal(page.estado.goto.filter((u) => u.endsWith('#/home/cpf')).length, 2, 'formulário novo para emitir');
});

test('emissão recusada por dado insuficiente volta como estado definitivo, nunca como sucesso', async () => {
  const page = abaFalsa({ emissoes: [{ statusEmissao: 'SemDireitoCertidao', mensagem: { texto: 'informações insuficientes' } }] });
  const r = await emitirCertidao({ page, pedido: { tipo: 'PJ', ni: '33000167000101' }, ...rapido });
  assert.deepEqual([r.estado, r.codigo, r.via], ['FALHA', 'SemDireitoCertidao', 'emissao']);
});

test('verificar diz Emitida: em produção é divergência (nova tentativa, nada emitido); na prova, clica Emitir Nova Certidão', async () => {
  const emitida = { s: 200, t: '{"status":"Emitida"}' };
  const p1 = abaFalsa({ verificar: emitida, emissoes: [{ statusEmissao: 'Sucesso', pdf: 'JVBERi0z' }] });
  const r1 = await emitirCertidao({ page: p1, pedido: { tipo: 'PJ', ni: '63112970000107' }, ...rapido });
  assert.deepEqual([r1.estado, r1.codigo], ['FALHA', 'EMITIDA']);
  assert.equal(p1.estado.espiao.some((e) => e.u === 'api/Emissao'), false);
  const p2 = abaFalsa({ verificar: emitida, consultas: [{ http: 200, status: 'Sucesso', certidoes: [{}], escolhida: { tipoCertidao: 'Negativa' }, pdf: 'velho' }],
    emissoes: [{ statusEmissao: 'Sucesso', pdf: 'JVBERi0z' }] });
  const r2 = await emitirCertidao({ page: p2, pedido: { tipo: 'PJ', ni: '63112970000107' }, ...rapido, emitirSempre: true });
  assert.deepEqual([r2.estado, r2.via, r2.pdf], ['SUCESSO', 'emissao', 'JVBERi0z']);
});

test('verificar com código de erro encerra a emissão com o código da origem', async () => {
  const p = abaFalsa({ verificar: { s: 400, t: '{"codigo":"023","mensagem":{"texto":"captcha"}}' } });
  const r = await emitirCertidao({ page: p, pedido: { tipo: 'PJ', ni: '63112970000107' }, ...rapido });
  assert.deepEqual([r.estado, r.codigo, r.via], ['FALHA', '023', 'emissao']);
});

test('023 na porta e desafio aberto encerram sem consultar', async () => {
  const p1 = abaFalsa({ porta: { s: 400, t: '{"codigo":"023","mensagem":{"texto":"captcha"}}' } });
  const r1 = await emitirCertidao({ page: p1, pedido: { tipo: 'PJ', ni: '63112970000107' }, ...rapido });
  assert.deepEqual([r1.estado, r1.codigo], ['FALHA', '023']);
  const evid = [];
  const p2 = abaFalsa({ porta: null, desafio: true });
  p2.clicarPonto = async () => {};
  const r2 = await emitirCertidao({ page: p2, pedido: { tipo: 'PJ', ni: '63112970000107' }, ...rapido, evidencia: async (n) => evid.push(n) });
  assert.deepEqual([r2.estado, r2.codigo], ['FALHA', 'DESAFIO']);
  assert.deepEqual(evid, ['desafio']);
});

test('atender: 023 com a sessão viva vale UM relogin forçado e uma repetição; freio e sessão caída não emitem', async () => {
  const chamadas = [];
  const respostas = [{ estado: 'FALHA', codigo: '023' }, { estado: 'SUCESSO', pdf: 'x' }];
  const r = await atenderCertidao({ pedido: {}, livro: [], garantir: async (f) => { chamadas.push(f); return { ok: true }; }, emitir: async () => respostas.shift() });
  assert.deepEqual(chamadas, [false, true]);
  assert.deepEqual([r.estado, r.tentativas], ['SUCESSO', 2]);

  const r2 = await atenderCertidao({ pedido: {}, livro: [], garantir: async () => ({ ok: true }), emitir: async () => ({ estado: 'FALHA', codigo: '105' }) });
  assert.deepEqual([r2.codigo, r2.tentativas], ['105', 1], '105 é cadência: não reloga');

  let emitiu = false;
  const r3 = await atenderCertidao({ pedido: {}, livro: [], garantir: async () => ({ ok: false, mensagem: 'freio do login' }), emitir: async () => { emitiu = true; } });
  assert.deepEqual([r3.codigo, emitiu], ['SEM_SESSAO', false]);

  const agora = 1_000_000_000;
  assert.equal(freioCertidoes(Array(30).fill(agora - 10), agora, { porHora: 30 }), false);
  const r4 = await atenderCertidao({ pedido: {}, livro: Array(30).fill(agora - 10), agora: () => agora, garantir: async () => ({ ok: true }), emitir: async () => { emitiu = true; } });
  assert.deepEqual([r4.codigo, emitiu], ['FREIO', false]);
});
