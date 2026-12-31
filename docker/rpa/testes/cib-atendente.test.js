import assert from 'node:assert/strict';
import { test } from 'node:test';

const {
  normalizarCib, formatarCib, normalizarInscricao, validarPedido, escolherMunicipio, escolherInscricao,
  interpretarImovel, freioConsultas, pedidoCibExpirado,
} = await import('../ferramentas/cib-atendente.mjs');

test('a fila respeita o prazo do Laravel e mantém o limite dos pedidos síncronos', () => {
  const inicio = Date.parse('2026-12-23T10:00:00Z');
  const pedido = { expira_em: '2026-12-23T10:30:00Z' };
  assert.equal(pedidoCibExpirado(pedido, inicio, inicio + 151_000), false);
  assert.equal(pedidoCibExpirado(pedido, inicio, inicio + 1_800_000), true);
  assert.equal(pedidoCibExpirado({}, inicio, inicio + 151_000), true);
});

test('CIB com hífen, minúscula e espaço normaliza', () => {
  assert.equal(normalizarCib(' vq9gcfq-1 '), 'VQ9GCFQ1');
  assert.equal(normalizarCib('VQ9GCFQ'), null);
  assert.equal(normalizarCib('VQ9GCFQ12'), null);
  assert.equal(formatarCib('VQ9GCFQ1'), 'VQ9GCFQ-1');
});

test('cidade homônima: escolhe pela UF', () => {
  const lista = [
    { codigoIbge: 5203500, nome: 'Bom Jesus de Goiás', siglaUf: 'GO' },
    { codigoIbge: 2201903, nome: 'Bom Jesus', siglaUf: 'PI' },
    { codigoIbge: 4302352, nome: 'Bom Jesus', siglaUf: 'RS' },
  ];
  assert.equal(escolherMunicipio(lista, 'bom jesus', 'RS').codigoIbge, 4302352);
  assert.equal(escolherMunicipio(lista, 'Bom Jesus', 'SP'), null);
  assert.equal(escolherMunicipio(lista, 'Bom Jesus', 'go'), null, 'nome diferente na mesma UF não casa');
  assert.equal(escolherMunicipio([{ codigoIbge: 5003702, nome: 'Dourados', siglaUf: 'MS' }], 'DOURADOS', 'ms').codigoIbge, 5003702);
  assert.equal(escolherMunicipio([{ codigoIbge: 3550308, nome: 'São Paulo', siglaUf: 'SP' }], 'sao  paulo', 'SP').codigoIbge, 3550308);
});

test('inscrição casa só igual, nunca por prefixo', () => {
  const lista = [{ codigoIbge: 5003702, inscricao: '1000', cib: 'EPHDJ1JP' }, { codigoIbge: 5003702, inscricao: '10001', cib: 'XXXXXXX1' }];
  assert.equal(escolherInscricao(lista, '1000').cib, 'EPHDJ1JP');
  assert.equal(escolherInscricao(lista, '100'), null);
  assert.equal(escolherInscricao([{ codigoIbge: 3304557, inscricao: '17212853', cib: 'VQ9GCFQ1' }], '1721285-3').cib, 'VQ9GCFQ1');
  assert.equal(normalizarInscricao(' 01.234.567-8 '), '012345678');
});

test('pedido sem CIB e sem cidade é recusado', () => {
  assert.ok(validarPedido({ id: 'a1b2c3d4e5' }).erro);
  assert.ok(validarPedido({ id: 'curto', cib: 'VQ9GCFQ1' }).erro);
  assert.deepEqual(validarPedido({ id: 'a1b2c3d4e5', cib: 'vq9gcfq-1', municipio: 'Rio' }), { id: 'a1b2c3d4e5', cib: 'VQ9GCFQ1' });
  assert.deepEqual(validarPedido({ id: 'a1b2c3d4e5', municipio: ' Dourados ', uf: 'ms', inscricao: '1000' }),
    { id: 'a1b2c3d4e5', municipio: 'Dourados', uf: 'MS', inscricao: '1000' });
  assert.ok(validarPedido({ id: 'a1b2c3d4e5', municipio: 'Dourados', uf: 'MSX', inscricao: '1000' }).erro);
  assert.ok(validarPedido({ id: 'a1b2c3d4e5', municipio: 'Dourados', uf: 'MS', inscricao: '-' }).erro);
});

test('interpretarImovel guarda só as chaves do contrato', () => {
  const rio = {
    sinter2: true, cib: 'VQ9GCFQ1', ibge: 3304557, inscricaoImobiliaria: '17212853', situacaoCadastral: 'Ativa',
    areaTerreno: 0.0, areaConstruida: 100.0, areaPrivativa: 100.0, areaComum: null, fracaoIdeal: null, tipoImovel: 'Predial',
    tipologiaArquitetonica: 'Apartamento', anoConstrucao: 1985, bice: null, tipoLogradouro: 'Rua', nomeLogradouro: 'CONDE DE BONFIM',
    numeroImovel: '1349', complementoImovel: null, complementoEndereco: 'APT 603 BLC 2', bairro: 'TIJUCA', municipio: 'Rio de Janeiro',
    uf: 'RJ', cep: '20530001', codigoCartograficoLote: null, areaLote: null, idLote: null, dadosRestritos: null,
  };
  const r = interpretarImovel(rio);
  assert.equal(r.situacao, 'Ativa');
  assert.equal(r.imovel.inscricaoImobiliaria, '17212853');
  assert.equal(r.imovel.areaTerreno, 0);
  assert.equal('sinter2' in r.imovel, false);
  assert.equal('dadosRestritos' in r.imovel, false);
  assert.equal(interpretarImovel(null), null);
  assert.equal(interpretarImovel({ sinter2: true }), null, 'sem CIB não é cadastro');
});

test('freio por hora', () => {
  const agora = Date.now();
  assert.equal(freioConsultas(Array(120).fill(agora - 1000), agora), false);
  assert.equal(freioConsultas(Array(119).fill(agora - 1000), agora), true);
  assert.equal(freioConsultas(Array(120).fill(agora - 3_700_000), agora), true);
  assert.equal(freioConsultas(Array(5).fill(agora - 1000), agora, { porHora: 5 }), false);
});

const { consultar, atender, SessaoCaiu, JS_ESPIAO, JS_TEM_CABECALHOS, jsChamar } = await import('../ferramentas/cib-atendente.mjs');

const RIO = { sinter2: true, cib: 'VQ9GCFQ1', ibge: 3304557, inscricaoImobiliaria: '17212853', situacaoCadastral: 'Ativa', areaConstruida: 100.0, municipio: 'Rio de Janeiro', uf: 'RJ' };
const DOURADOS = { sinter2: true, cib: 'EPHDJ1JP', ibge: 5003702, inscricaoImobiliaria: '1000', situacaoCadastral: 'Ativa', municipio: 'Dourados', uf: 'MS' };
/** `chamar` falso: responde pelo caminho; o que não está no mapa é 404. Guarda o que foi pedido. */
const origem = (mapa) => {
  const vistos = [];
  const chamar = async (caminho) => {
    vistos.push(caminho);
    const r = typeof mapa[caminho] === 'function' ? mapa[caminho]() : mapa[caminho];
    if (r === undefined) return { status: 404, corpo: '' };
    return typeof r === 'number' ? { status: r, corpo: '' } : { status: 200, corpo: JSON.stringify(r) };
  };
  return { chamar, vistos };
};
const semEspera = { dormir: async () => {}, intervaloMs: 0 };

test('CIB direto: confirma e lê o cadastro', async () => {
  const o = origem({ 'cib/VQ9GCFQ1': { cib: 'VQ9GCFQ1', cdIncra: null, sinter2: true }, 'imovel/urbano/VQ9GCFQ1': RIO });
  const r = await consultar({ chamar: o.chamar, pedido: { id: 'a1b2c3d4e5', cib: 'VQ9GCFQ1' }, ...semEspera });
  assert.equal(r.status, 'sucesso');
  assert.equal(r.imovel.inscricaoImobiliaria, '17212853');
  assert.deepEqual(o.vistos, ['cib/VQ9GCFQ1', 'imovel/urbano/VQ9GCFQ1']);
});

test('CIB rural: o cdIncra leva ao cadastro rural, sem passar pelo urbano', async () => {
  const RURAL = { incra: '9500502138613', denominacao: 'Fazenda Exemplo', localizacao: 'Rodovia, km 10', areaTotal: '2099.525', situacao: 'Ativa', cibs: ['65176820'],
    municipios: [{ ibge: 5108006, descricao: 'Tapurah-MT', sede: true }], parcelas: [{ numero: '1', area: '2099.525', sigef: null }],
    snci: { nome: 'FAZENDA EXEMPLO', status: 'certificado', dataAprovacao: '2006-03-28', area: '2103.0935' }, temGeo: true, relacoesDireitosReais: null, message: null };
  const o = origem({ 'cib/65176820': { cib: '65176820', cdIncra: '9500502138613', idLote: null, sinter2: false }, 'imovel/rural/cib/65176820': RURAL });
  const r = await consultar({ chamar: o.chamar, pedido: { id: 'a1b2c3d4e5', cib: '65176820' }, ...semEspera });
  assert.equal(r.status, 'sucesso');
  assert.deepEqual(o.vistos, ['cib/65176820', 'imovel/rural/cib/65176820']);
  assert.equal(r.imovel.tipoCadastro, 'rural');
  assert.equal(r.imovel.codigoIncra, '9500502138613');
  assert.equal(r.imovel.areaTotalHa, 2099.525);
  assert.equal(r.imovel.municipio, 'Tapurah');
  assert.equal(r.imovel.uf, 'MT');
  assert.equal(r.imovel.situacaoCadastral, 'Ativa');
  assert.deepEqual(r.imovel.certificacao, { status: 'certificado', dataAprovacao: '2006-03-28', areaHa: 2103.0935 });

  const vazio = origem({ 'cib/65176820': { cib: '65176820', cdIncra: '9500502138613' }, 'imovel/rural/cib/65176820': {} });
  const s = await consultar({ chamar: vazio.chamar, pedido: { id: 'a1b2c3d4e5', cib: '65176820' }, ...semEspera });
  assert.equal(s.status, 'nao_encontrado');
});

test('cidade e inscrição: município, lista de inscrições, cadastro', async () => {
  const o = origem({
    'urbano/municipio/Dourados': { list: [{ codigoIbge: 5003702, nome: 'Dourados', siglaUf: 'MS' }] },
    'urbano/inscricao/5003702/1000': [{ codigoIbge: 5003702, inscricao: '1000', cib: 'EPHDJ1JP' }, { codigoIbge: 5003702, inscricao: '10001', cib: 'XXXXXXX1' }],
    'imovel/urbano/EPHDJ1JP': DOURADOS,
  });
  const r = await consultar({ chamar: o.chamar, pedido: { id: 'a1b2c3d4e5', municipio: 'Dourados', uf: 'MS', inscricao: '1000' }, ...semEspera });
  assert.equal(r.status, 'sucesso');
  assert.equal(r.imovel.cib, 'EPHDJ1JP');
  assert.equal(r.municipio_ibge, 5003702);
});

test('nome de cidade com acento vai codificado no caminho', async () => {
  const o = origem({ 'urbano/municipio/S%C3%A3o%20Paulo': { list: [] } });
  const r = await consultar({ chamar: o.chamar, pedido: { id: 'a1b2c3d4e5', municipio: 'São Paulo', uf: 'SP', inscricao: '123' }, ...semEspera });
  assert.equal(r.status, 'cidade_sem_cib');
  assert.match(r.mensagem, /São Paulo/);
});

test('inscrição sem igual na lista: nao_encontrado, sem ler cadastro de vizinho', async () => {
  const o = origem({
    'urbano/municipio/Dourados': { list: [{ codigoIbge: 5003702, nome: 'Dourados', siglaUf: 'MS' }] },
    'urbano/inscricao/5003702/100': [{ codigoIbge: 5003702, inscricao: '1000', cib: 'EPHDJ1JP' }],
  });
  const r = await consultar({ chamar: o.chamar, pedido: { id: 'a1b2c3d4e5', municipio: 'Dourados', uf: 'MS', inscricao: '100' }, ...semEspera });
  assert.equal(r.status, 'nao_encontrado');
  assert.equal(o.vistos.some((v) => v.startsWith('imovel/')), false);
});

test('CIB que a Receita não conhece: nao_encontrado', async () => {
  const r = await consultar({ chamar: origem({}).chamar, pedido: { id: 'a1b2c3d4e5', cib: 'ZZZZZZZ9' }, ...semEspera });
  assert.equal(r.status, 'nao_encontrado');
});

test('401 ou 403 em qualquer chamada: SessaoCaiu', async () => {
  const o = origem({ 'cib/VQ9GCFQ1': 401 });
  await assert.rejects(consultar({ chamar: o.chamar, pedido: { id: 'a1b2c3d4e5', cib: 'VQ9GCFQ1' }, ...semEspera }), SessaoCaiu);
  const sem = async () => ({ status: 0, corpo: 'SEM_CABECALHOS' });
  await assert.rejects(consultar({ chamar: sem, pedido: { id: 'a1b2c3d4e5', cib: 'VQ9GCFQ1' }, ...semEspera }), SessaoCaiu);
});

test('5xx repetido: erro (o Laravel tenta de novo); 5xx uma vez: segue', async () => {
  const sempre = origem({ 'cib/VQ9GCFQ1': 500 });
  const r = await consultar({ chamar: sempre.chamar, pedido: { id: 'a1b2c3d4e5', cib: 'VQ9GCFQ1' }, ...semEspera });
  assert.equal(r.status, 'erro');
  assert.equal(sempre.vistos.length, 2);
  let n = 0;
  const umaVez = origem({ 'cib/VQ9GCFQ1': () => (++n === 1 ? 502 : { cib: 'VQ9GCFQ1' }), 'imovel/urbano/VQ9GCFQ1': RIO });
  assert.equal((await consultar({ chamar: umaVez.chamar, pedido: { id: 'a1b2c3d4e5', cib: 'VQ9GCFQ1' }, ...semEspera })).status, 'sucesso');
});

test('atender: freio por hora estourado devolve indisponivel sem chamar a origem nem logar', async () => {
  const agora = Date.now();
  let chamadas = 0;
  const r = await atender({
    pedido: { id: 'a1b2c3d4e5', cib: 'VQ9GCFQ1' }, livro: Array(120).fill(agora - 1000), agora: () => agora,
    garantir: async () => { chamadas++; return { ok: true }; }, chamar: async () => { chamadas++; return { status: 200, corpo: '{}' }; }, ...semEspera,
  });
  assert.equal(r.status, 'indisponivel');
  assert.equal(chamadas, 0);
});

test('atender: login recusado (freio do 2Captcha, certificado) vira indisponivel, nunca nao_encontrado', async () => {
  const r = await atender({
    pedido: { id: 'a1b2c3d4e5', cib: 'VQ9GCFQ1' }, livro: [],
    garantir: async () => ({ ok: false, mensagem: 'freio' }), chamar: async () => { throw new Error('não devia chamar'); }, ...semEspera,
  });
  assert.equal(r.status, 'indisponivel');
});

test('atender: sessão cai no meio, reloga UMA vez forçando e repete o pedido', async () => {
  const forcas = [];
  let primeira = true;
  const o = origem({ 'cib/VQ9GCFQ1': () => (primeira ? (primeira = false, 401) : { cib: 'VQ9GCFQ1' }), 'imovel/urbano/VQ9GCFQ1': RIO });
  const livro = [];
  const r = await atender({ pedido: { id: 'a1b2c3d4e5', cib: 'VQ9GCFQ1' }, livro, garantir: async (forcar) => { forcas.push(forcar); return { ok: true }; }, chamar: o.chamar, ...semEspera });
  assert.equal(r.status, 'sucesso');
  assert.deepEqual(forcas, [false, true]);
  assert.equal(livro.length, 1, 'uma consulta no livro, não uma por chamada');
});

test('atender: sessão cai duas vezes, indisponivel', async () => {
  const r = await atender({ pedido: { id: 'a1b2c3d4e5', cib: 'VQ9GCFQ1' }, livro: [], garantir: async () => ({ ok: true }), chamar: origem({ 'cib/VQ9GCFQ1': 403 }).chamar, ...semEspera });
  assert.equal(r.status, 'indisponivel');
});

test('o espião e a chamada que vão ao navegador compilam, e a chamada não devolve o token', () => {
  assert.doesNotThrow(() => new Function(`return (${JS_ESPIAO});`));
  const js = jsChamar('cib/VQ9GCFQ1');
  assert.doesNotThrow(() => new Function(`return (${js});`));
  assert.match(js, /consultar-gerir-imoveis\/api\/cib\/VQ9GCFQ1/);
  assert.equal(/return[^;]*Authorization/.test(js), false);
});

test('o espião guarda só os três cabeçalhos, só das chamadas da API da tela', async () => {
  const vm = await import('node:vm');
  class XHR { open() {} setRequestHeader() {} }
  const janela = { XMLHttpRequest: XHR, Headers, fetch: async () => ({}) };
  janela.window = janela;
  const ctx = vm.createContext(janela);
  vm.runInContext(JS_ESPIAO, ctx);
  vm.runInContext(JS_ESPIAO, ctx); // segundo documento-script no mesmo documento: não embrulha duas vezes
  const x = new ctx.XMLHttpRequest();
  x.open('GET', 'https://servicos.receitafederal.gov.br/servico/consultar-gerir-imoveis/api/imovel/quantidade');
  x.setRequestHeader('Authorization', 'Bearer T');
  x.setRequestHeader('X-Client-Host', 'servico-x');
  x.setRequestHeader('X-ID-CLIENT-NAME', '12371-s');
  x.setRequestHeader('Content-Type', 'application/json');
  const outro = new ctx.XMLHttpRequest();
  outro.open('GET', 'https://servicos.receitafederal.gov.br/login/api/Usuario/tempoSessaoRestante');
  outro.setRequestHeader('Authorization', 'Bearer OUTRO');
  assert.deepEqual({ ...ctx.window.__cibCab }, { Authorization: 'Bearer T', 'X-Client-Host': 'servico-x', 'X-ID-CLIENT-NAME': '12371-s' });
  assert.equal(vm.runInContext(JS_TEM_CABECALHOS, ctx), true);
});

/* Preparação da sessão (prova real de 22/12/2026): a URL lida logo depois do goto ainda dizia "serviço", o Angular
 * só depois mandava ao login interno `#/login`, e o atendente se dava por logado sem nunca clicar "Entrar com gov.br". */
const { prepararSessao, deveRelogar, PRESO_RELOGAR_MS } = await import('../ferramentas/cib-atendente.mjs');
const login = await import('../ferramentas/cib-login.mjs');
const SERVICO = 'https://servicos.receitafederal.gov.br/servico/consultar-gerir-imoveis/';

/** Aba roteirizada: `roteiro` é a sequência de URLs que cada leitura devolve (a última se repete). */
const abaCib = ({ roteiro, tempo = 3600, logadoNoServico = false, emBrancoAte = 0, saidaFalha = false }) => {
  const a = { cab: false, gotos: 0, internos: 0, saidas: 0, rotas: [], lidas: [...roteiro] };
  a.page = {
    goto: async (u) => {
      // Sair do portal derruba a sessão (salvo `saidaFalha`); não conta como documento do serviço.
      if (String(u).endsWith('/login/logout')) { a.saidas++; if (!saidaFalha) tempo = 0; return; }
      a.gotos++; if (a.gotos > 1) a.lidas = [`${SERVICO}#/inicio`];
    },
    avaliar: async (e) => {
      if (e === login.JS.url) return a.lidas.length > 1 ? a.lidas.shift() : a.lidas[0];
      if (e === login.JS.tempoSessao) return tempo;
      const rota = /location\.hash='([^']+)'/.exec(e)?.[1];
      if (rota) {
        a.rotas.push(rota);
        // Rota protegida: logado, a tela chama a API com o token; sem o login interno, manda a #/login.
        // `emBrancoAte`: nos primeiros documentos a tela fica na rota, em branco, sem token (auth lento da Receita).
        if (a.gotos <= emBrancoAte) a.lidas = [`${SERVICO}${rota}`];
        else if (logadoNoServico) { a.lidas = [`${SERVICO}${rota}`]; a.cab = true; } else a.lidas = [`${SERVICO}#/login`];
      }
      return undefined;
    },
  };
  a.tem = async () => a.cab;
  a.entrarNoServico = async () => { a.internos++; logadoNoServico = true; a.lidas = [`${SERVICO}#/inicio`]; return { ok: true }; };
  return a;
};
const rapidoSessao = { dormir: async () => {}, esperaMs: 1 };

test('sessão: tela que redireciona ao login interno depois do goto entra pelo login interno, sem login pago', async () => {
  const a = abaCib({ roteiro: [SERVICO, SERVICO, `${SERVICO}#/login`] });
  let pagos = 0;
  const r = await prepararSessao({ page: a.page, forcar: false, tem: a.tem, login: async () => { pagos++; return { ok: true }; },
    onde: login.onde, JS: login.JS, entrarNoServico: a.entrarNoServico, ...rapidoSessao });
  assert.deepEqual(r, { ok: true });
  assert.equal(a.internos, 1);
  assert.equal(pagos, 0);
});

test('sessão: início público sem token; a rota protegida faz a tela mandar o token, sem login nenhum', async () => {
  const a = abaCib({ roteiro: [`${SERVICO}#/inicio`], logadoNoServico: true });
  let pagos = 0;
  const r = await prepararSessao({ page: a.page, forcar: false, tem: a.tem, login: async () => { pagos++; return { ok: true }; },
    onde: login.onde, JS: login.JS, entrarNoServico: a.entrarNoServico, ...rapidoSessao });
  assert.deepEqual(r, { ok: true });
  assert.deepEqual(a.rotas, ['#/gerenciar-credenciais']);
  assert.equal(a.internos, 0);
  assert.equal(pagos, 0);
});

test('sessão: início público, rota protegida volta ao login interno; entra de graça e o token aparece', async () => {
  const a = abaCib({ roteiro: [`${SERVICO}#/inicio`] });
  let pagos = 0;
  const r = await prepararSessao({ page: a.page, forcar: false, tem: a.tem, login: async () => { pagos++; return { ok: true }; },
    onde: login.onde, JS: login.JS, entrarNoServico: a.entrarNoServico, ...rapidoSessao });
  assert.deepEqual(r, { ok: true });
  assert.equal(a.internos, 1);
  assert.equal(pagos, 0);
  assert.deepEqual(a.rotas, ['#/gerenciar-credenciais', '#/gerenciar-credenciais']);
});

test('sessão: tela em branco sem token com o portal vivo recarrega de graça, sem login pago', async () => {
  const a = abaCib({ roteiro: [`${SERVICO}#/inicio`], logadoNoServico: true, emBrancoAte: 1 });
  let pagos = 0;
  const vistos = [];
  const r = await prepararSessao({ page: a.page, forcar: true, tem: a.tem, login: async () => { pagos++; return { ok: true }; },
    onde: login.onde, JS: login.JS, entrarNoServico: a.entrarNoServico, registro: (m) => vistos.push(m), ...rapidoSessao });
  assert.deepEqual(r, { ok: true });
  assert.equal(a.gotos, 2);
  assert.equal(pagos, 0);
  assert.deepEqual(vistos, ['sessão: tela sem token com o portal vivo, recarregando']);
});

test('sessão: portal vivo e a tela nunca entrega o token; não gasta login pago', async () => {
  const a = abaCib({ roteiro: [`${SERVICO}#/inicio`], logadoNoServico: true, emBrancoAte: 9 });
  let pagos = 0;
  const r = await prepararSessao({ page: a.page, forcar: true, tem: a.tem, login: async () => { pagos++; return { ok: true }; },
    onde: login.onde, JS: login.JS, entrarNoServico: a.entrarNoServico, ...rapidoSessao });
  assert.deepEqual(r, { ok: false, preso: true, mensagem: 'a tela do serviço não entregou o token com o portal vivo' });
  assert.equal(pagos, 0);
  assert.equal(a.saidas, 0);
});

test('sessão: preso há 5 min com o portal vivo, sai do portal e faz o login pago; o token volta', async () => {
  const a = abaCib({ roteiro: [`${SERVICO}#/inicio`], logadoNoServico: true, emBrancoAte: 9 });
  let pagos = 0;
  const vistos = [];
  const r = await prepararSessao({ page: a.page, forcar: true, tem: a.tem, relogar: true, registro: (m) => vistos.push(m),
    login: async () => { pagos++; a.cab = true; a.lidas = [`${SERVICO}#/inicio`]; return { ok: true }; },
    onde: login.onde, JS: login.JS, entrarNoServico: a.entrarNoServico, ...rapidoSessao });
  assert.deepEqual(r, { ok: true });
  assert.equal(a.saidas, 1);
  assert.equal(pagos, 1);
  assert.ok(vistos.includes('sessão: portal vivo sem token há mais de 5 min, saindo do portal para entrar de novo'));
});

test('sessão: a saída do portal não derrubou a sessão; não paga login e segue preso', async () => {
  const a = abaCib({ roteiro: [`${SERVICO}#/inicio`], logadoNoServico: true, emBrancoAte: 9, saidaFalha: true });
  let pagos = 0;
  const r = await prepararSessao({ page: a.page, forcar: true, tem: a.tem, relogar: true, login: async () => { pagos++; return { ok: true }; },
    onde: login.onde, JS: login.JS, entrarNoServico: a.entrarNoServico, ...rapidoSessao });
  assert.deepEqual(r, { ok: false, preso: true, mensagem: 'a saída do portal não confirmou' });
  assert.equal(pagos, 0);
});

test('sair e entrar só depois de 5 min preso', () => {
  const t = Date.parse('2026-12-24T10:00:00Z');
  assert.equal(deveRelogar(null, t), false);
  assert.equal(deveRelogar(t, t + PRESO_RELOGAR_MS - 1), false);
  assert.equal(deveRelogar(t, t + PRESO_RELOGAR_MS), true);
});

test('sessão: cabeçalhos já na aba, nada a fazer', async () => {
  const a = abaCib({ roteiro: [`${SERVICO}#/inicio`] });
  a.cab = true;
  const r = await prepararSessao({ page: a.page, forcar: false, tem: a.tem, login: async () => { throw new Error('não'); },
    onde: login.onde, JS: login.JS, entrarNoServico: a.entrarNoServico, ...rapidoSessao });
  assert.deepEqual(r, { ok: true });
  assert.equal(a.gotos, 0);
});

test('sessão: portal sem sessão cai no login pago; falha vira loginFalhou com o motivo', async () => {
  const a = abaCib({ roteiro: ['https://servicos.receitafederal.gov.br/login/?x=1'], tempo: 0 });
  const r = await prepararSessao({ page: a.page, forcar: false, tem: a.tem, login: async () => ({ ok: false, motivo: 'freio', detalhe: 'FREIO_INTERVALO_MINIMO' }),
    onde: login.onde, JS: login.JS, entrarNoServico: a.entrarNoServico, ...rapidoSessao });
  assert.deepEqual(r, { ok: false, loginFalhou: true, mensagem: 'freio do login (FREIO_INTERVALO_MINIMO)' });
  assert.equal(a.internos, 0);
});

test('o botão "Entrar com gov.br" casa com espaço especial entre as palavras', () => {
  const caixa = { x: 1060, y: 730, width: 176, height: 44 };
  const document = { querySelectorAll: () => [{ innerText: 'Entrar com\u00a0gov.br', value: '', getBoundingClientRect: () => caixa, scrollIntoView: () => {} }] };
  assert.deepEqual(new Function('document', `return ${login.JS.botaoEntrar}`)(document), { x: 1148, y: 752 });
  assert.equal(login.onde('https://certificado.sso.acesso.gov.br/login?client_id=x'), 'govbr');
});

/* Mantém-viva e Bearer (medido em 22/12/2026): o Bearer é JWT de 1 h, a sessão do portal cai sem atividade e uma
 * chamada à API a renova; a primeira chamada depois de parado levou 22 s. */
const { jsTemCabecalhos, manterViva, sessaoInvalida, MANTER_MARGEM_TOKEN_SEG, CAMINHO_MANTER } = await import('../ferramentas/cib-atendente.mjs');

const jwt = (exp) => `Bearer h.${Buffer.from(JSON.stringify({ sub: 'x', exp })).toString('base64url')}.s`;
const comCabecalhos = async (autorizacao) => {
  const vm = await import('node:vm');
  const janela = { atob, Date, JSON, String };
  janela.window = janela;
  janela.__cibCab = { Authorization: autorizacao, 'X-Client-Host': 'h', 'X-ID-CLIENT-NAME': 'n' };
  return vm.createContext(janela);
};

test('Bearer: vale com folga, recusado perto de vencer ou vencido', async () => {
  const vm = await import('node:vm');
  const agora = Math.floor(Date.now() / 1000);
  assert.equal(vm.runInContext(jsTemCabecalhos(120), await comCabecalhos(jwt(agora + 3000))), true);
  assert.equal(vm.runInContext(jsTemCabecalhos(120), await comCabecalhos(jwt(agora + 60))), false);
  assert.equal(vm.runInContext(jsTemCabecalhos(120), await comCabecalhos(jwt(agora - 10))), false);
  // O mantém-viva troca o token com 20 min de folga.
  assert.equal(vm.runInContext(jsTemCabecalhos(MANTER_MARGEM_TOKEN_SEG), await comCabecalhos(jwt(agora + 600))), false);
  // Bearer que não é JWT: decide só a presença.
  assert.equal(vm.runInContext(jsTemCabecalhos(120), await comCabecalhos('Bearer opaco')), true);
});

test('a chamada desiste sozinha antes do teto CDP e compila', () => {
  const js = jsChamar('cib/VQ9GCFQ1');
  assert.doesNotThrow(() => new Function(`return (${js});`));
  assert.match(js, /AbortController/);
  assert.match(js, /TEMPO_ESGOTADO/);
});

test('Receita sem resposta: tenta de novo uma vez e responde erro sem cair a sessão', async () => {
  let n = 0;
  const chamar = async () => { n++; return { status: 0, corpo: 'TEMPO_ESGOTADO' }; };
  const r = await consultar({ chamar, pedido: { id: 'a1b2c3d4e5', cib: 'VQ9GCFQ1' }, ...semEspera });
  assert.equal(n, 2);
  assert.deepEqual(r, { status: 'erro', mensagem: 'A Receita não respondeu a tempo.' });
});

test('500 que a tela trata como sessão inválida vira sessão caída (relogin), não erro da Receita', async () => {
  assert.equal(sessaoInvalida({ status: 500, corpo: '{"message":"Token expirado"}' }), true);
  assert.equal(sessaoInvalida({ status: 500, corpo: '{"message":"Ocorreu um erro inesperado!"}' }), false);
  const chamar = async () => ({ status: 500, corpo: "{\"message\":\"Required request header 'Authorization' is not present\"}" });
  await assert.rejects(consultar({ chamar, pedido: { id: 'a1b2c3d4e5', cib: 'VQ9GCFQ1' }, ...semEspera }), SessaoCaiu);
});

const manter = ({ temBom = true, resposta = { status: 200, corpo: '[]' }, garantido = { ok: true } } = {}) => {
  const f = { garantias: [], chamadas: [], margens: [] };
  f.args = {
    page: {},
    temCom: async (_p, margem) => { f.margens.push(margem); return temBom; },
    chamar: async (c) => { f.chamadas.push(c); return resposta; },
    garantir: async (forcar) => { f.garantias.push(forcar); return garantido; },
  };
  return f;
};

test('mantém-viva: Bearer bom, uma chamada leve renova o portal e nada de login', async () => {
  const f = manter();
  assert.deepEqual(await manterViva(f.args), { ok: true, acao: 'renovou' });
  assert.deepEqual(f.chamadas, [CAMINHO_MANTER]);
  assert.deepEqual(f.garantias, []);
  assert.deepEqual(f.margens, [MANTER_MARGEM_TOKEN_SEG]);
});

test('mantém-viva: Bearer perto de vencer, troca o token antes de chamar', async () => {
  const f = manter({ temBom: false });
  assert.deepEqual(await manterViva(f.args), { ok: true, acao: 'token' });
  assert.deepEqual(f.garantias, [true]);
  assert.deepEqual(f.chamadas, []);
});

test('mantém-viva: sessão caída na chamada, reloga sozinho', async () => {
  const f = manter({ resposta: { status: 401, corpo: '' } });
  assert.deepEqual(await manterViva(f.args), { ok: true, acao: 'relogin', mensagem: 'HTTP 401' });
  assert.deepEqual(f.garantias, [true]);
});

test('mantém-viva: relogin barrado pelo freio fica registrado como falha', async () => {
  const f = manter({ temBom: false, garantido: { ok: false, mensagem: 'freio do login (FREIO_INTERVALO_MINIMO)' } });
  assert.deepEqual(await manterViva(f.args), { ok: false, acao: 'token', mensagem: 'freio do login (FREIO_INTERVALO_MINIMO)' });
});

test('mantém-viva: Receita lenta não dispara relogin', async () => {
  const f = manter({ resposta: { status: 0, corpo: 'TEMPO_ESGOTADO' } });
  const r = await manterViva(f.args);
  assert.equal(r.ok, false);
  assert.equal(r.acao, 'sem_resposta');
  assert.deepEqual(f.garantias, []);
});

const { jsBaixarEcib, sondarEcib, sondaEcibVencida, SONDA_ECIB_MS, ECIB_MAX_BYTES } = await import('../ferramentas/cib-atendente.mjs');

test('e-CIB: a chamada compila, vai ao caminho do PDF e não devolve o token', () => {
  const js = jsBaixarEcib('VQ9GCFQ1');
  assert.doesNotThrow(() => new Function(`return (${js});`));
  assert.match(js, /consultar-gerir-imoveis\/api\/cib\/ecib_urbano\//);
  assert.match(js, /"VQ9GCFQ1"/);
  assert.match(js, /%PDF-/);
  assert.match(js, new RegExp(String(ECIB_MAX_BYTES)));
  assert.equal(/return[^;]*Authorization/.test(js), false);
});

test('e-CIB: só é PDF bom com corpo %PDF- e 200; a amostra é guardada', async () => {
  const guardadas = [];
  const r = await sondarEcib({ baixar: async () => ({ status: 200, pdf: true, bytes: 51234, base64: 'JVBERi0=' }), guardarAmostra: async (b) => { guardadas.push(b); }, agora: () => 0 });
  assert.deepEqual(r, { ts: '1970-01-01T00:00:00.000Z', ok: true, status: 200, bytes: 51234 });
  assert.deepEqual(guardadas, ['JVBERi0=']);
  // 200 sem PDF (página de erro em HTML) não conta.
  const html = await sondarEcib({ baixar: async () => ({ status: 200, pdf: false, corpo: '<html>  erro </html>' }), agora: () => 0 });
  assert.equal(html.ok, false);
  assert.equal(html.mensagem, '<html> erro </html>');
});

test('e-CIB: o 500 de hoje, sessão ausente e Receita lenta ficam como falha, sem lançar', async () => {
  const r500 = await sondarEcib({ baixar: async () => ({ status: 500, pdf: false, corpo: '{"message":"Ocorreu um erro inesperado!"}' }) });
  assert.equal(r500.ok, false);
  assert.equal(r500.status, 500);
  assert.match(r500.mensagem, /erro inesperado/);
  assert.equal((await sondarEcib({ baixar: async () => ({ status: 0, corpo: 'SEM_CABECALHOS' }) })).mensagem, 'sem sessão na aba');
  assert.equal((await sondarEcib({ baixar: async () => ({ status: 0, corpo: 'TEMPO_ESGOTADO' }) })).mensagem, 'a Receita não respondeu a tempo');
  const caiu = await sondarEcib({ baixar: async () => { throw new Error('Target closed'); } });
  assert.equal(caiu.ok, false);
  assert.match(caiu.mensagem, /Target closed/);
});

test('e-CIB: uma sonda por dia, contando a de antes de o atendente reiniciar', () => {
  const agora = Date.parse('2026-12-23T12:00:00Z');
  assert.equal(sondaEcibVencida(null, agora), true);
  assert.equal(sondaEcibVencida({ ts: 'lixo' }, agora), true);
  assert.equal(sondaEcibVencida({ ts: new Date(agora - SONDA_ECIB_MS + 60_000).toISOString() }, agora), false);
  assert.equal(sondaEcibVencida({ ts: new Date(agora - SONDA_ECIB_MS).toISOString() }, agora), true);
});
