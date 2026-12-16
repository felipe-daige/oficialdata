/** SIDEB no atendente estadual, com conexão ao Chrome já iniciado. */
import { open, realpath, mkdir, writeFile, unlink, readFile, readdir } from 'node:fs/promises';
import { join, isAbsolute } from 'node:path';
import { randomUUID } from 'node:crypto';
import { planoSp, capturarSp } from './ato.mjs';
import { sondarBrowserSp } from './sonda.mjs';
import { comExclusaoSp } from './exclusao.mjs';
import { conectarPorPerfil } from '../../ferramentas/cdp-browser-ws.mjs';
import { endpointDoChrome, reloginSpDoAmbiente, dentroDoHorarioSp } from './relogin.mjs';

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
    }, capturar = capturarSp, verificarPerfil = verificarProcesso, exclusao = comExclusaoSp,
    relogar, horario = dentroDoHorarioSp,
    conectarPe = async (perfil, endpoint) => conectarPorPerfil({
      perfil, endpoint: await endpointDoChrome(endpoint), consentir: null, consentimentoMs: 2000, tetoMs: 7000,
    }) } = {}) {
    Object.assign(this, { perfil, saida, endpoint, conectar, capturar, verificarPerfil, exclusao, horario, conectarPe });
    // Sem as envs de produção (RPA_RELOGIN_AUTOMATICO, chave e módulos) fica nulo: espera o humano.
    this.relogar = relogar === undefined ? reloginSpDoAmbiente(process.env, { endpoint, perfil }) : relogar;
    this.browser = null;this.preparando = null;this.ocupado = false;this.bloqueado = false;this.fd = null;
    this.sessaoValida = null;
    this.sessaoObservadaEm = null;
  }
  estado() {
    return { estado: this.bloqueado ? 'CONFERIR_ATO_ANTERIOR' : this.preparando ? 'PREPARANDO'
      : this.browser?.connected ? 'CONEXAO_EXISTENTE' : 'AGUARDANDO_HUMANO', ocupado: this.ocupado,
      gate_aberto: false, funcional: 'NAO_HOMOLOGADO_PARA_VOLUME',
      sessao_valida: this.browser?.connected ? this.sessaoValida : null,
      sessao_observada_em: this.browser?.connected ? this.sessaoObservadaEm : null };
  }
  async soltar() {
    try { await this.browser?.disconnect(); } catch {}
    this.browser = null;
    this.sessaoValida = null;
    this.sessaoObservadaEm = null;
    if (this.fd) { await this.fd.close();this.fd = null;await unlink(this.trava).catch(() => {}); }
  }
  /** Um GET do formulário em aba própria. Não emite, não inicia conexão nem faz login. */
  async sondar() {
    if (this.ocupado) return { estado: 'SESSAO_OCUPADA', emissao: false };
    if (!this.browser?.connected) return { estado: 'AGUARDANDO_HUMANO', emissao: false };
    this.ocupado = true;
    try {
      return await this.exclusao(() => this.sondarSessao());
    } finally { this.ocupado = false; }
  }
  async sondarSessao() {
    const resultado = await sondarBrowserSp(this.browser);
    this.sessaoValida = resultado.estado === 'FORMULARIO_AUTENTICADO' ? true
      : resultado.estado === 'AGUARDANDO_HUMANO' ? false : null;
    this.sessaoObservadaEm = resultado.observado_em ?? new Date().toISOString();
    return resultado;
  }

  /** Cede o Chrome sob a mesma trava interprocessos usada pelo emissor e pelas sondas. */
  async comChromeParaPe(executar) {
    const falha = codigo => ({ estado: 'FALHA', codigo, recuperavel: false });
    if (this.ocupado) return falha('SESSAO_OCUPADA');
    if (!this.browser?.connected) {
      await this.preparar();
      await this.preparando;
    }
    if (this.bloqueado) return falha('CONFERIR_ATO_ANTERIOR');
    if (!this.browser?.connected) return falha('CHROME_SP_INDISPONIVEL');
    if (this.ocupado) return falha('SESSAO_OCUPADA');
    this.ocupado = true;
    try {
      const resultado = await this.exclusao(async () => {
        const nav = await this.conectarPe(this.perfil(), this.endpoint());
        try {
          return await executar(nav, async () => {
            await this.sondarSessao();
            return this.estado();
          });
        } finally {
          await nav.disconnect().catch(() => undefined);
        }
      });
      return resultado.estado === 'SESSAO_OCUPADA' ? falha('SESSAO_OCUPADA') : resultado;
    } finally {
      this.ocupado = false;
    }
  }

  async preparar() {
    if (this.preparando || this.ocupado || this.browser?.connected || this.bloqueado) return this.estado();
    let u;
    try { u = new URL(this.endpoint()); } catch { return { estado: 'RPA_NAO_CONFIGURADO' }; }
    if (u.protocol !== 'http:' || !['127.0.0.1', 'localhost'].includes(u.hostname)
      || u.username || u.password || u.search || u.hash || Number(u.port) < 1024 || u.pathname !== '/' || !isAbsolute(this.perfil())
      || !isAbsolute(this.saida())) return { estado: 'RPA_NAO_CONFIGURADO' };
    this.preparando = (async () => {
      if (this.fd) await this.soltar();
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
    // Fora da janela a origem não atende: nem conecta, nem reloga, nem gasta captcha.
    if (!this.horario(new Date())) return { estado: 'FALHA', codigo: 'FORA_DO_HORARIO_ORIGEM', recuperavel: true };
    if (!this.browser?.connected && !this.bloqueado && !this.ocupado) {
      await this.preparar();
      await this.preparando;
    }
    if (this.bloqueado) return { estado: 'FALHA', codigo: 'CONFERIR_ATO_ANTERIOR', recuperavel: false };
    if (this.ocupado) return { estado: 'FALHA', codigo: 'SESSAO_OCUPADA', recuperavel: false };
    if (!this.browser?.connected) return { estado: 'FALHA', codigo: 'AGUARDANDO_HUMANO', recuperavel: false };
    return this.exclusao(async () => {
      this.ocupado = true;
      let page, iniciou = false;
      const id = randomUUID(), dir = join(this.saida(), id), marcador = join(this.saida(), 'ato-a-conferir.json');
      try {
        await mkdir(dir, { mode: 0o700 });page = await this.browser.newPage();
        const opcoes = { marcarInicio: async dados => {
          await writeFile(marcador, JSON.stringify({ id, documento: plano.documento }), { flag: 'wx', mode: 0o600 });
          iniciou = true;
          await writeFile(join(dir, 'ato-iniciado.json'), JSON.stringify(dados), { flag: 'wx', mode: 0o600 });
        } };
        let r;
        try { r = await this.capturar(page, plano.documento, opcoes); }
        catch (e) {
          // Sessão caída é descoberta ANTES do marcador (a entrada caiu no Login Único): nenhum ato
          // começou, então relogar e tentar uma vez é seguro. Qualquer outra falha segue o caminho antigo.
          if (iniciou || e?.message !== 'AGUARDANDO_HUMANO' || !this.relogar) throw e;
          const login = await this.relogar().catch(erro => ({ ok: false, rodadas: 0, motivo: String(erro?.message ?? erro).slice(0, 160) }));
          if (!login?.ok) {
            await page.close().catch(() => {});page = null;
            return { estado: 'FALHA', codigo: 'RELOGIN_FALHOU', motivo: login?.motivo ?? null,
              rodadas: login?.rodadas ?? 0, solicitacao_iniciada: false, recuperavel: true };
          }
          r = await this.capturar(page, plano.documento, opcoes);
        }
        if (r.positiva) {
          await writeFile(join(dir, 'resultado.json'), JSON.stringify({ resultado_origem: 'Positiva',
            documento_base_origem: r.documento_base_origem, data_consulta_origem: r.data_consulta_origem }), { mode: 0o600 });
          await unlink(marcador);await page.close().catch(() => {});page = null;
          return { estado: 'POSITIVA', certidao_emitida: false, resultado_origem: 'Positiva',
            motivo_origem: 'DEBITOS_VINCULADOS', documento_base_origem: r.documento_base_origem,
            data_consulta_origem: r.data_consulta_origem, origem_respondeu: true, cliques_emitir: 1, cliques_baixar: 0 };
        }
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
    });
  }
}
export const servicoSp = new ServicoSp();
