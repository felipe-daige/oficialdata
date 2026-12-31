/** Rotas estaduais isoladas: mesmo nó RPA/token/fila, sem reiniciar o servidor principal. */
import { createServer } from 'node:http';
import { timingSafeEqual } from 'node:crypto';
import { pathToFileURL } from 'node:url';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { criarRegistroPedidos } from './pedidos.mjs';

export function criarServidorEstadual({ token, ap, sp, pe, peRegularidade, pb, df, am, recuperarAm, ce, recuperarCe, al, recuperarAl, sc, recuperarSc, rr, recuperarRr, se, recuperarSe, ro, recuperarRo, to, recuperarTo, pi, recuperarPi, mt, recuperarMt, fila = async (_a, _b, f) => f(), revisao = 'desconhecida',
  registrar = async (_uf, _corpo, executar) => executar(), ufs = ['AP', 'SP', 'PE', 'PB'] }) {
  if (typeof token !== 'string' || token.length < 16) throw Error('TOKEN_INTERNO_AUSENTE');
  if (!Array.isArray(ufs) || !ufs.length || ufs.some(uf => !['AP', 'SP', 'PE', 'PB', 'DF', 'AM', 'CE', 'AL', 'SC', 'RR', 'SE', 'RO', 'TO', 'PI', 'MT'].includes(uf)))
    throw Error('ESCOPO_ESTADUAL_INVALIDO');
  const rotas = {
    'GET /sefaz-sp/estado': async () => sp.estado(),
    'POST /sefaz-sp/preparar': async () => sp.preparar(),
    'POST /sefaz-sp/sondar': async () => fila('sefaz-sp', 'sefaz-sp-sondar', () => sp.sondar()),
    'POST /sefaz-sp/certidao': async corpo => registrar('SP', corpo,
      () => fila('sefaz-sp', 'sefaz-sp-certidao', () => sp.consultar(corpo))),
    'GET /sefaz-pe/estado': async () => pe.estado(),
    'POST /sefaz-pe/preparar': async () => pe.preparar(),
    'POST /sefaz-pe/sondar': async () => fila('sefaz-pe', 'sefaz-pe-sondar', () => pe.sondar()),
    'POST /sefaz-pe/certidao': async corpo => registrar('PE', corpo,
      () => fila('sefaz-pe', 'sefaz-pe-certidao', () => pe.consultar(corpo))),
    'POST /sefaz-ap/certidao': async corpo => registrar('AP', corpo,
      () => fila('sefaz-ap', 'sefaz-ap-certidao', () => ap(corpo))),
  };
  if (peRegularidade) {
    delete rotas['POST /sefaz-pe/preparar'];
    delete rotas['POST /sefaz-pe/sondar'];
    rotas['GET /sefaz-pe/estado'] = async () => peRegularidade.estado();
    rotas['POST /sefaz-pe/certidao'] = async corpo => registrar('PE', corpo,
      () => fila('sefaz-pe', 'sefaz-pe-regularidade', () => peRegularidade.consultar(corpo)));
  }
  if (pb) rotas['POST /sefaz-pb/certidao'] = async corpo => registrar('PB', corpo,
    () => fila('sefaz-pb', 'sefaz-pb-certidao', () => pb(corpo)));
  if (df) rotas['POST /sefaz-df/certidao'] = async corpo => registrar('DF', corpo,
    () => fila('sefaz-df', 'sefaz-df-certidao', () => df(corpo)));
  if (am) rotas['POST /sefaz-am/certidao'] = async corpo => registrar('AM', corpo,
    () => fila('sefaz-am', 'sefaz-am-certidao', () => am(corpo)));
  if (recuperarAm) rotas['POST /sefaz-am/recuperar'] = async corpo => recuperarAm(corpo);
  if (ce) rotas['POST /sefaz-ce/certidao'] = async corpo => registrar('CE', corpo,
    () => fila('sefaz-ce', 'sefaz-ce-certidao', () => ce(corpo)));
  if (recuperarCe) rotas['POST /sefaz-ce/recuperar'] = async corpo => recuperarCe(corpo);
  // AL reserva e recupera por intenção/dono dentro do atendimento, inclusive após crash.
  if (al) rotas['POST /sefaz-al/certidao'] = async corpo => fila('sefaz-al', 'sefaz-al-certidao', () => al(corpo));
  if (recuperarAl) rotas['POST /sefaz-al/recuperar'] = async corpo => recuperarAl(corpo);
  if (sc) rotas['POST /sefaz-sc/certidao'] = async corpo => fila('sefaz-sc', 'sefaz-sc-certidao', () => sc(corpo));
  if (recuperarSc) rotas['POST /sefaz-sc/recuperar'] = async corpo => recuperarSc(corpo);
  if (rr) rotas['POST /sefaz-rr/certidao'] = async corpo => fila('sefaz-rr', 'sefaz-rr-certidao', () => rr(corpo));
  if (recuperarRr) rotas['POST /sefaz-rr/recuperar'] = async corpo => recuperarRr(corpo);
  if (ro) rotas['POST /sefaz-ro/certidao'] = async corpo => fila('sefaz-ro', 'sefaz-ro-certidao', () => ro(corpo));
  if (recuperarRo) rotas['POST /sefaz-ro/recuperar'] = async corpo => recuperarRo(corpo);
  if (to) rotas['POST /sefaz-to/certidao'] = async corpo => fila('sefaz-to', 'sefaz-to-certidao', () => to(corpo));
  if (recuperarTo) rotas['POST /sefaz-to/recuperar'] = async corpo => recuperarTo(corpo);
  if (pi) rotas['POST /sefaz-pi/certidao'] = async corpo => fila('sefaz-pi', 'sefaz-pi-certidao', () => pi(corpo));
  if (recuperarPi) rotas['POST /sefaz-pi/recuperar'] = async corpo => recuperarPi(corpo);
  if (mt) rotas['POST /sefaz-mt/certidao'] = async corpo => fila('sefaz-mt', 'sefaz-mt-certidao', () => mt(corpo));
  if (recuperarMt) rotas['POST /sefaz-mt/recuperar'] = async corpo => recuperarMt(corpo);
  if (se) rotas['POST /sefaz-se/certidao'] = async corpo => fila('sefaz-se', 'sefaz-se-certidao', () => se(corpo));
  if (recuperarSe) rotas['POST /sefaz-se/recuperar'] = async corpo => recuperarSe(corpo);
  for (const key of Object.keys(rotas)) {
    const uf = key.match(/\/sefaz-([a-z]{2})\//)?.[1].toUpperCase();
    if (uf && !ufs.includes(uf)) delete rotas[key];
  }
  rotas['GET /estado'] = async () => ({ versao: 1, revisao, gate_aberto: false,
    ...(ufs.includes('SP') ? { sp: sp.estado() } : {}),
    ...(ufs.includes('PE') ? { pe: (peRegularidade ?? pe).estado() } : {}),
    ...(ufs.includes('AP') ? { ap: { estado: 'SEM_SESSAO', funcional: 'NAO_HOMOLOGADO_PARA_VOLUME' } } : {}),
    ...(ufs.includes('PB') && pb ? { pb: { estado: 'SEM_SESSAO', funcional: 'NAO_HOMOLOGADO_PARA_VOLUME' } } : {}),
    ...(ufs.includes('DF') && df ? { df: { estado: 'SEM_SESSAO', funcional: 'NAO_HOMOLOGADO_PARA_VOLUME' } } : {}),
    ...(ufs.includes('AM') && am ? { am: { estado: 'SEM_SESSAO', funcional: 'NAO_HOMOLOGADO_PARA_VOLUME' } } : {}),
    ...(ufs.includes('SE') && se ? { se: { estado: 'LOGIN_A1_POR_PEDIDO', funcional: 'EMISSAO_AUTONOMA' } } : {}),
    ...(ufs.includes('RR') && rr ? { rr: { estado: 'SEM_SESSAO', funcional: 'EMISSAO_AUTONOMA_EM_VALIDACAO' } } : {}),
    ...(ufs.includes('RO') && ro ? { ro: { estado: 'SEM_SESSAO', funcional: 'EMISSAO_AUTONOMA' } } : {}),
    ...(ufs.includes('PI') && pi ? { pi: { estado: 'SEM_SESSAO', funcional: 'EMISSAO_AUTONOMA_EM_VALIDACAO' } } : {}),
    ...(ufs.includes('MT') && mt ? { mt: { estado: 'SEM_SESSAO', funcional: 'EMISSAO_AUTONOMA_EM_VALIDACAO' } } : {}),
    ...(ufs.includes('TO') && to ? { to: { estado: 'SEM_SESSAO', funcional: 'EMISSAO_AUTONOMA' } } : {}),
    ...(ufs.includes('SC') && sc ? { sc: { estado: 'SEM_SESSAO', funcional: 'NAO_HOMOLOGADO_PARA_VOLUME' } } : {}),
    ...(ufs.includes('AL') && al ? { al: { estado: 'SEM_SESSAO', funcional: 'EMISSAO_AUTONOMA' } } : {}),
    ...(ufs.includes('CE') && ce ? { ce: { estado: 'SEM_SESSAO', funcional: 'NAO_HOMOLOGADO_PARA_VOLUME' } } : {}) });
  return createServer(async (req, res) => {
    const enviar = (status, obj) => { res.writeHead(status, { 'Content-Type': 'application/json; charset=utf-8',
      'Cache-Control': 'no-store' });res.end(JSON.stringify(obj)); };
    const recebido = Buffer.from((req.headers.authorization ?? '').replace(/^Bearer\s+/i, ''));
    const esperado = Buffer.from(token);
    if (recebido.length !== esperado.length || !timingSafeEqual(recebido, esperado)) {
      req.resume();enviar(401, { estado: 'FALHA', codigo: 'NAO_AUTORIZADO' });return;
    }
    // Caminho exato; nenhuma query com segredo/JavaScript/URL de destino é aceita.
    const rota = rotas[`${req.method} ${req.url}`];
    if (!rota) { req.resume();enviar(404, { estado: 'FALHA', codigo: 'ROTA_AUSENTE' });return; }
    let raw = '', tamanho = 0;
    try {
      for await (const chunk of req) {
        tamanho += chunk.length;
        if (tamanho > 4096) { enviar(413, { estado: 'FALHA', codigo: 'CORPO_EXCESSIVO' });return; }
        raw += chunk.toString('utf8');
      }
      let corpo = {};
      if (raw) {
        try { corpo = JSON.parse(raw); }
        catch { enviar(400, { estado: 'FALHA', codigo: 'JSON_INVALIDO' });return; }
        if (!corpo || typeof corpo !== 'object' || Array.isArray(corpo)) {
          enviar(400, { estado: 'FALHA', codigo: 'CORPO_INVALIDO' });return;
        }
      }
      enviar(200, await rota(corpo));
    } catch {
      // Não imprimir erros originais, URLs/cookies ou payloads de autenticação.
      if (!res.headersSent) enviar(500, { estado: 'FALHA', codigo: 'ATENDIMENTO_INTERROMPIDO', recuperavel: false });
    }
  });
}

/** Ambas as portas usam a mesma fila. Um pedido do SP em espera impede a admissão do PE. */
export function criarFilaSpPe(emFila) {
  let pedidosSp = 0;
  return {
    spPendente: () => pedidosSp > 0,
    async principal(conta, rotulo, executar) {
      if (conta !== 'sefaz-sp') return emFila(conta, rotulo, executar);
      pedidosSp++;
      try { return await emFila(conta, rotulo, executar); }
      finally { pedidosSp--; }
    },
    async pe(_conta, rotulo, executar) {
      return emFila('sefaz-sp', rotulo, () => pedidosSp > 0
        ? { estado: 'FALHA', codigo: 'PRIORIDADE_SP', recuperavel: false } : executar());
    },
  };
}

/** Com a CRF do PE na porta própria (17/12/2026), a ponte legada do PE sai do atendente principal. */
export function ufsDoAtendentePrincipal(ufs, regularidadePe) {
  return regularidadePe ? ufs.filter(uf => uf !== 'PE') : ufs;
}

export async function iniciar() {
  const ufs = (process.env.RPA_ESTADUAIS_UFS ?? 'AP,SP,PE,PB').split(',');
  if (!ufs.length || ufs.some(uf => !['AP', 'SP', 'PE', 'PB', 'DF', 'AM', 'CE', 'AL', 'SC', 'RR', 'SE', 'RO', 'TO', 'PI', 'MT'].includes(uf))) throw Error('ESCOPO_ESTADUAL_INVALIDO');
  const regularidadePe = process.env.RPA_SEFAZ_PE_REGULARIDADE === '1';
  if (regularidadePe && !ufs.includes('SP')) throw Error('REGULARIDADE_PE_EXIGE_SP_NO_MESMO_PROCESSO');
  const ufsPrincipal = ufsDoAtendentePrincipal(ufs, regularidadePe);
  const [{ config }, { emFila }, { pedirCertidao }, { servicoSp }, { servicoPe }, { pedirCertidaoPb }, { pedirCertidaoDf }, { pedirCertidaoAm, recuperarCertidaoAm }, { pedirCertidaoCe, recuperarCertidaoCe }, { pedirCertidaoAl, recuperarCertidaoAl }, { pedirCertidaoSc, recuperarCertidaoSc }, { pedirCertidaoRr, recuperarCertidaoRr }, { pedirCertidaoSe, recuperarCertidaoSe }, { pedirCertidaoRo, recuperarCertidaoRo }, { pedirCertidaoTo, recuperarCertidaoTo }, { pedirCertidaoPi, recuperarCertidaoPi }, { pedirCertidaoMt, recuperarCertidaoMt }] = await Promise.all([
    import('../config.js'), import('../fila.js'), ufs.includes('AP') ? import('../sefaz-ap/certidao.mjs') : {},
    ufs.includes('SP') ? import('../sefaz-sp/servico.mjs') : {}, ufsPrincipal.includes('PE') ? import('../sefaz-pe/servico.mjs') : {},
    ufs.includes('PB') ? import('../sefaz-pb/certidao.mjs') : {},
    ufs.includes('DF') ? import('../sefaz-df/certidao.mjs') : {},
    ufs.includes('AM') ? import('../sefaz-am/certidao.mjs') : {},
    ufs.includes('CE') ? import('../sefaz-ce/certidao.mjs') : {},
    ufs.includes('AL') ? import('../sefaz-al/certidao.mjs') : {},
    ufs.includes('SC') ? import('../sefaz-sc/certidao.mjs') : {},
    ufs.includes('RR') ? import('../sefaz-rr/certidao.mjs') : {},
    ufs.includes('SE') ? import('../sefaz-se/certidao.mjs') : {},
    ufs.includes('RO') ? import('../sefaz-ro/certidao.mjs') : {},
    ufs.includes('TO') ? import('../sefaz-to/certidao.mjs') : {},
    ufs.includes('PI') ? import('../sefaz-pi/certidao.mjs') : {},
    ufs.includes('MT') ? import('../sefaz-mt/certidao.mjs') : {},
  ]);
  const porta = Number(process.env.RPA_ESTADUAIS_PORTA ?? 3018);
  if (!Number.isInteger(porta) || porta < 1024 || porta > 65535 || porta === 3000) throw Error('PORTA_INVALIDA');
  const diretorio = process.env.RPA_ESTADUAIS_ESTADO_DIR ?? '/estado/sefaz-estaduais';
  await mkdir(diretorio, { recursive: true, mode: 0o700 });
  const filaSpPe = criarFilaSpPe(emFila);
  const revisao = process.env.RPA_ESTADUAIS_REVISAO ?? 'desconhecida';
  const servidor = criarServidorEstadual({ token: config.token, ap: pedirCertidao,
    sp: servicoSp, pe: servicoPe, pb: pedirCertidaoPb, df: pedirCertidaoDf, am: pedirCertidaoAm, recuperarAm: recuperarCertidaoAm,
    ce: pedirCertidaoCe, recuperarCe: recuperarCertidaoCe, al: pedirCertidaoAl, recuperarAl: recuperarCertidaoAl, sc: pedirCertidaoSc, recuperarSc: recuperarCertidaoSc, rr: pedirCertidaoRr, recuperarRr: recuperarCertidaoRr, se: pedirCertidaoSe, recuperarSe: recuperarCertidaoSe, ro: pedirCertidaoRo, recuperarRo: recuperarCertidaoRo, to: pedirCertidaoTo, recuperarTo: recuperarCertidaoTo, pi: pedirCertidaoPi, recuperarPi: recuperarCertidaoPi,
    mt: pedirCertidaoMt, recuperarMt: recuperarCertidaoMt,
    fila: filaSpPe.principal, revisao,
    registrar: criarRegistroPedidos(diretorio + '/pedidos'), ufs: ufsPrincipal });
  const portaPe = Number(process.env.RPA_SEFAZ_PE_PORTA ?? 3033);
  const servidores = [[servidor, porta]];
  if (regularidadePe) {
    if (!Number.isInteger(portaPe) || portaPe < 1024 || portaPe > 65535 || [3000, porta].includes(portaPe)) throw Error('PORTA_PE_INVALIDA');
    const dirPe = process.env.RPA_SEFAZ_PE_REGULARIDADE_DIR ?? '/estado/sefaz-pe/regularidade';
    const { criarRegularidadePe } = await import('../sefaz-pe/regularidade.mjs');
    const peRegularidade = criarRegularidadePe({ sp: servicoSp, spPendente: filaSpPe.spPendente, evidencia: dirPe + '/relogin',
      chave2c: process.env.TWOCAPTCHA_KEY, rodadasMax: Number(process.env.RPA_SEFAZ_PE_RELOGIN_MAX_RODADAS ?? 5) });
    const servidorPe = criarServidorEstadual({ token: config.token, peRegularidade, fila: filaSpPe.pe, revisao,
      registrar: criarRegistroPedidos(dirPe + '/pedidos', { cpfPe: true }), ufs: ['PE'] });
    servidores.push([servidorPe, portaPe]);
  }
  try {
    for (const [servidor, porta] of servidores) {
      servidor.requestTimeout = 180000;
      await new Promise((resolve, reject) => {
        servidor.once('error', reject);
        servidor.listen(porta, '0.0.0.0', resolve);
      });
    }
  } catch (e) {
    for (const [servidor] of servidores) if (servidor.listening) servidor.close();
    throw e;
  }
  const stat = (await readFile(`/proc/${process.pid}/stat`, 'utf8')).split(') ')[1].split(' ');
  await writeFile(`${diretorio}/atendente-processo.json`, JSON.stringify({ pid: process.pid,
    inicio_ticks: stat[19], arquivo: process.argv[1], revisao: process.env.RPA_ESTADUAIS_REVISAO ?? 'desconhecida' }), { mode: 0o600 });
  let fechando = false;
  const fechar = async () => {
    if (fechando) return;
    fechando = true;
    await Promise.all(servidores.map(([servidor]) => new Promise(resolve => {
      servidor.close(resolve);
      servidor.closeIdleConnections();
    })));
    await servicoSp?.soltar();
    await servicoPe?.soltar();
  };
  process.on('SIGTERM', fechar);process.on('SIGINT', fechar);
  console.log(JSON.stringify({ evento: 'ESTADUAIS_ATENDENTE_INICIADO', porta,
    revisao, ...(regularidadePe ? { porta_pe: portaPe } : {}), gate_aberto: false }));
  return servidor;
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  iniciar().catch(() => { console.error('ESTADUAIS_NAO_INICIOU');process.exitCode = 2; });
}
