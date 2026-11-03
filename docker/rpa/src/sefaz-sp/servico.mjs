/** SIDEB no atendente estadual: conecta só Chrome dedicado já iniciado; não reloga. */
import { open, realpath, mkdir, writeFile, unlink, readFile, readdir } from 'node:fs/promises';
import { join, isAbsolute } from 'node:path';
import { randomUUID } from 'node:crypto';
import { planoSp, capturarSp } from './ato.mjs';
import { protegerSondaSp } from './sonda.mjs';

export function processoSpConfere(argv, perfil, porta) {
  const endereco = argv.find(x => x.startsWith('--remote-debugging-address='));
  return argv.includes(`--user-data-dir=${perfil}`) && argv.includes(`--remote-debugging-port=${porta}`)
    && !argv.some(x => x.startsWith('--type='))
    && (!endereco || endereco === '--remote-debugging-address=127.0.0.1');
}

async function verificarProcesso(perfil, porta) {
  for (const pid of await readdir('/proc')) {
    if (!/^\d+$/.test(pid)) continue;
    try {
      if (processoSpConfere((await readFile(`/proc/${pid}/cmdline`, 'utf8')).split('\0'), perfil, porta)) return true;
    } catch { /* Processo terminou durante a leitura; não conectar por aproximação. */ }
  }
  return false;
}

export class ServicoSp {
  constructor({ perfil = () => process.env.RPA_SEFAZ_SP_PERFIL ?? '',
    saida = () => process.env.RPA_SEFAZ_SP_ATOS_DIR ?? '/estado/sefaz-sp/atos',
    endpoint = () => process.env.RPA_SEFAZ_SP_CDP_HTTP ?? '',
    conectar = async browserURL => {
      const { default: puppeteer } = await import('puppeteer-core');
      return puppeteer.connect({ browserURL, defaultViewport: null, protocolTimeout: 20000 });
    }, capturar = capturarSp, verificarPerfil = verificarProcesso } = {}) {
    Object.assign(this, { perfil, saida, endpoint, conectar, capturar, verificarPerfil });
    this.browser = null;this.preparando = null;this.ocupado = false;this.bloqueado = false;this.fd = null;
  }
  estado() {
    return { estado: this.bloqueado ? 'CONFERIR_ATO_ANTERIOR' : this.preparando ? 'PREPARANDO'
      : this.browser?.connected ? 'CONEXAO_EXISTENTE' : 'AGUARDANDO_HUMANO', ocupado: this.ocupado,
    gate_aberto: false, funcional: 'NAO_HOMOLOGADO_PARA_VOLUME' };
  }
  async soltar() {
    try { await this.browser?.disconnect(); } catch {}
    this.browser = null;
    if (this.fd) { await this.fd.close();this.fd = null;await unlink(this.trava).catch(() => {}); }
  }
  /** Um GET do formulário em aba própria. Não emite, não inicia conexão nem faz login. */
  async sondar() {
    if (this.ocupado) return { estado: 'SESSAO_OCUPADA', emissao: false };
    if (!this.browser?.connected) return { estado: 'AGUARDANDO_HUMANO', emissao: false };
    this.ocupado = true;
    let page;
    const inicio = Date.now();
    try {
      page = await this.browser.newPage();
      const bloqueados = await protegerSondaSp(page);
      const resposta = await page.goto('https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/EmitirECND',
        { waitUntil: 'domcontentloaded', timeout: 30000 });
      // O SSO ainda pode estar redirecionando após DOMContentLoaded. Aguardar só DOM;
      // nenhuma segunda navegação, login, refresh de callback ou emissão.
      await page.waitForFunction(() => !!document.querySelector('#formEmitir #tipoDocumento')
        || (location.hostname === 'sso.acesso.gov.br' && location.pathname.startsWith('/login'))
        || /HTTP ERROR 500|Forbidden|Failed to resume the session|Problema \(20\) no acesso/i.test(document.body?.innerText ?? ''), { timeout: 10000 }).catch(() => {});
      const resultado = await page.evaluate(() => ({
        emissor: location.origin === 'https://www4.fazenda.sp.gov.br'
          && location.pathname === '/SIDEB/CertidaoNegativaDebitos/EmitirECND',
        autenticado: [...document.querySelectorAll('button')].some(e => e.innerText.trim() === 'Sair'),
        formulario: !!document.querySelector('#formEmitir #tipoDocumento'),
        login: location.hostname === 'sso.acesso.gov.br' && location.pathname.startsWith('/login'),
        redirecionamento_sso: ['sso.acesso.gov.br', 'idp.sp.gov.br', 'www.identityprd.fazenda.sp.gov.br'].includes(location.hostname),
        erro500: /HTTP ERROR 500/.test(document.body?.innerText ?? ''),
        erroSessao: /Failed to resume the session/i.test(document.body?.innerText ?? ''),
        erroSso: /Problema \(20\) no acesso/i.test(document.body?.innerText ?? ''),
        erroBlazor: (() => { const aviso = document.querySelector('#blazor-error-ui');
          return !!aviso && getComputedStyle(aviso).display !== 'none'; })(),
      }));
      return { estado: resultado.erroSso ? 'ERRO_RETORNO_SSO' : resultado.erroSessao || resultado.erroBlazor ? 'SESSAO_INTERROMPIDA'
        : resultado.emissor && resultado.autenticado && resultado.formulario && !resultado.erro500
        ? 'FORMULARIO_AUTENTICADO' : resultado.login ? 'AGUARDANDO_HUMANO'
          : resultado.redirecionamento_sso ? 'REDIRECIONAMENTO_SSO' : 'SESSAO_NAO_CONFERIDA',
      ...resultado, http_entrada: resposta?.status() ?? null, emissao: false,
      requisicoes_bloqueadas: bloqueados(), inicializacao_interativa: 'NAO_MEDIDA',
      milissegundos: Date.now() - inicio, observado_em: new Date().toISOString() };
    } catch {
      return { estado: 'SONDAGEM_INDETERMINADA', emissao: false, milissegundos: Date.now() - inicio };
    } finally { await page?.close().catch(() => {});this.ocupado = false; }
  }
  async preparar() {
    if (this.preparando || this.ocupado || this.browser?.connected || this.bloqueado) return this.estado();
    let u;
    try { u = new URL(this.endpoint()); } catch { return { estado: 'RPA_NAO_CONFIGURADO' }; }
    if (u.protocol !== 'http:' || !['127.0.0.1', 'localhost'].includes(u.hostname)
      || u.username || u.password || u.search || u.hash || Number(u.port) < 1024 || u.pathname !== '/' || !isAbsolute(this.perfil())
      || !isAbsolute(this.saida())) return { estado: 'RPA_NAO_CONFIGURADO' };
    this.preparando = (async () => {
      const perfil = await realpath(this.perfil());this.trava = join(perfil, 'oficialdata-sp-operacao.lock');
      if (!await this.verificarPerfil(perfil, u.port)) throw Error('PERFIL_CDP_DIVERGENTE');
      this.fd = await open(this.trava, 'wx', 0o600);
      await mkdir(this.saida(), { recursive: true, mode: 0o700 });
      try { await readFile(join(this.saida(), 'ato-a-conferir.json'));this.bloqueado = true;return; }
      catch (e) { if (e.code !== 'ENOENT') throw e; }
      this.browser = await this.conectar(u.origin);
    })().catch(() => this.soltar()).finally(() => { this.preparando = null; });
    return this.estado();
  }
  async consultar(corpo) {
    let plano;
    try { plano = planoSp(corpo?.documento); }
    catch { return { estado: 'FALHA', codigo: 'ALVO_NAO_HOMOLOGADO', recuperavel: false }; }
    if (this.bloqueado) return { estado: 'FALHA', codigo: 'CONFERIR_ATO_ANTERIOR', recuperavel: false };
    if (this.ocupado) return { estado: 'FALHA', codigo: 'SESSAO_OCUPADA', recuperavel: false };
    if (!this.browser?.connected) return { estado: 'FALHA', codigo: 'AGUARDANDO_HUMANO', recuperavel: false };
    this.ocupado = true;
    let page, iniciou = false;
    const id = randomUUID(), dir = join(this.saida(), id), marcador = join(this.saida(), 'ato-a-conferir.json');
    try {
      await mkdir(dir, { mode: 0o700 });page = await this.browser.newPage();
      const r = await this.capturar(page, plano.documento, { marcarInicio: async dados => {
        await writeFile(marcador, JSON.stringify({ id, documento: plano.documento }), { flag: 'wx', mode: 0o600 });
        iniciou = true;
        await writeFile(join(dir, 'ato-iniciado.json'), JSON.stringify(dados), { flag: 'wx', mode: 0o600 });
      } });
      await writeFile(join(dir, 'documento-original.pdf'), r.bytes, { flag: 'wx', mode: 0o600 });
      await writeFile(join(dir, 'resultado.json'), JSON.stringify({ sha256: r.sha256,
        documento_base_origem: r.documento_base_origem, data_emissao_origem: r.data_emissao_origem }), { mode: 0o600 });
      await unlink(marcador);await page.close().catch(() => {});page = null;
      return { estado: 'SUCESSO', pdf_base64: r.bytes.toString('base64'), sha256: r.sha256,
        documento_base_origem: r.documento_base_origem, data_emissao_origem: r.data_emissao_origem,
        origem_respondeu: true, cliques_emitir: 1, cliques_baixar: 1 };
    } catch {
      this.bloqueado ||= iniciou;
      if (!iniciou) await page?.close().catch(() => {});
      return { estado: 'FALHA', codigo: iniciou ? 'RESULTADO_INDETERMINADO_SEM_REPETICAO' : 'PREFLIGHT_OU_SESSAO_NAO_CONFERIDO',
        solicitacao_iniciada: iniciou, recuperavel: false };
    } finally { this.ocupado = false; }
  }
}
export const servicoSp = new ServicoSp();
