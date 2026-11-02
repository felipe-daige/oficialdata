/** Ponte PE implantada no atendente estadual. Só preparar() pede consentimento; consulta nunca reloga. */
import { open, realpath, unlink, mkdir, writeFile, readFile } from 'node:fs/promises';
import { join, isAbsolute } from 'node:path';
import { pathToFileURL } from 'node:url';
import { createHash, randomUUID } from 'node:crypto';
import WebSocket from 'ws';
import { planoPe, capturarAtoPe, expressaoAtoPe } from './ato.mjs';
import { expressaoPe, classificarPe } from './diagnostico.mjs';

// O WebSocket global encerrou o handshake real aos301s, antes do consentimento.
// Só PE usa este transporte; os comandos CDP conservam o teto do conector comum.
export const socketConsentidoPe = (consentimentoMs = 600000) => class extends WebSocket {
  constructor(url) { super(url, { handshakeTimeout: consentimentoMs }); }
};

export class ServicoPe {
  constructor({ perfil = () => process.env.RPA_SEFAZ_PE_PERFIL ?? '',
    saida = () => process.env.RPA_SEFAZ_PE_ATOS_DIR ?? '/estado/sefaz-pe/atos',
    conectar = async opts => {
      const modulo = process.env.RPA_SEFAZ_PE_CDP_MODULO ?? '';
      if (!isAbsolute(modulo)) throw Error('CONECTOR_PE_NAO_CONFIGURADO');
      return (await import(pathToFileURL(modulo).href)).conectarPorPerfil({
        ...opts, WebSocketImpl: socketConsentidoPe(opts.consentimentoMs),
      });
    }, capturar = capturarAtoPe } = {}) {
    Object.assign(this, { perfil, saida, conectar, capturar });
    this.browser = null;this.preparando = null;this.ocupado = false;this.fd = null;this.trava = null;
    this.bloqueado = false;
    this.falhaPreparacao = null;
  }

  estado() {
    return { estado: this.bloqueado ? 'CONFERIR_ATO_ANTERIOR' : this.preparando ? 'AGUARDANDO_CONSENTIMENTO' : this.browser?.isConnected()
      ? 'CONEXAO_EXISTENTE' : 'AGUARDANDO_HUMANO', ocupado: this.ocupado,
    funcional: 'NAO_HOMOLOGADO_PARA_VOLUME', gate_aberto: false,
    motivo_conexao: this.falhaPreparacao };
  }

  async soltar() {
    await Promise.resolve(this.browser?.disconnect()).catch(() => {});this.browser = null;
    if (this.fd) { await this.fd.close();this.fd = null;await unlink(this.trava).catch(() => {}); }
  }

  /** DOM já carregado; não navega, autentica, limpa resultado ou emite. */
  async sondar() {
    if (this.ocupado) return { estado: 'SESSAO_OCUPADA', emissao: false };
    if (!this.browser?.isConnected()) return { estado: 'AGUARDANDO_HUMANO', emissao: false };
    this.ocupado = true;
    let paginas = [];
    try {
      paginas = await this.browser.pages();
      const documentos = [];
      for (const p of paginas) {
        let host;
        try { host = new URL(p.url()).hostname; } catch { continue; }
        if (!['efisco.sefaz.pe.gov.br', 'atendimento.sefaz.pe.gov.br', 'sso.acesso.gov.br',
          'sso.sefaz.pe.gov.br', 'sso.transdigital.ati.pe.gov.br'].includes(host)) continue;
        try { documentos.push(...(await p.avaliar(expressaoPe)).documentos); } catch {}
      }
      return { estado: 'LEITURA_CONCLUIDA', estados: classificarPe({ documentos }),
        contratos_gpf: documentos.filter(d => d.url === 'https://efisco.sefaz.pe.gov.br/sfi_trb_gpf/PREmitirCertidaoNegativaNarrativaDebitoFiscal'
          && d.marcadores?.gpf).map(d => ({ url: d.url, status: d.status, formularios: d.formularios,
          scripts: d.scripts, links: d.linksPublicos, codigos: d.codigos })),
        observado_em: new Date().toISOString(), emissao: false };
    } catch { return { estado: 'SONDAGEM_INDETERMINADA', emissao: false }; }
    finally { await Promise.allSettled(paginas.map(p => p.soltar()));this.ocupado = false; }
  }

  async preparar() {
    if (this.preparando || this.ocupado || this.browser?.isConnected() || this.bloqueado) return this.estado();
    const perfil = this.perfil();
    if (!perfil || !isAbsolute(perfil)) return { estado: 'RPA_NAO_CONFIGURADO' };
    this.preparando = (async () => {
      this.falhaPreparacao = null;
      await this.soltar();
      const canonico = await realpath(perfil);
      this.trava = join('/tmp', `sefaz-pe-inspecao-${createHash('sha256').update(canonico).digest('hex')}.lock`);
      this.fd = await open(this.trava, 'wx', 0o600);
      if (!isAbsolute(this.saida())) throw Error('SAIDA_INVALIDA');
      await mkdir(this.saida(), { recursive: true, mode: 0o700 });
      try { await readFile(join(this.saida(), 'ato-a-conferir.json'));this.bloqueado = true;return; }
      catch (e) { if (e.code !== 'ENOENT') throw e; }
      this.browser = await this.conectar({ perfil: canonico, consentimentoMs: 600000 });
    })().catch(async e => {
      // Só códigos fechados: não exportar mensagem, caminhos, endpoint ou erro original.
      this.falhaPreparacao = e.code === 'CDP_TIMEOUT' && e.operacao === 'Browser.getVersion'
        ? 'PRIMEIRO_COMANDO_CDP_EXPIRADO' : e.code === 'EEXIST' && e.path === this.trava
          ? 'PERFIL_EM_INSPECAO' : 'CONEXAO_NAO_CONFIRMADA';
      await this.soltar();
    }).finally(() => { this.preparando = null; });
    return this.estado();
  }

  async consultar(corpo) {
    // Piloto fechado nos dois alvos autorizados; não é abertura comercial.
    let plano;
    try { plano = planoPe(corpo?.documento); }
    catch { return { estado: 'FALHA', codigo: 'ALVO_NAO_HOMOLOGADO', recuperavel: false }; }
    if (this.bloqueado) return { estado: 'FALHA', codigo: 'CONFERIR_ATO_ANTERIOR', recuperavel: false };
    if (this.ocupado) return { estado: 'FALHA', codigo: 'SESSAO_OCUPADA', recuperavel: false };
    if (!this.browser?.isConnected()) return { estado: 'FALHA', codigo: 'AGUARDANDO_HUMANO', recuperavel: false };
    this.ocupado = true;
    let paginas = [], iniciou = false, dir;
    const marcador = join(this.saida(), 'ato-a-conferir.json');
    try {
      paginas = await this.browser.pages();
      const candidatas = [];
      for (const p of paginas) {
        try {
          if (new URL(p.url()).hostname === 'atendimento.sefaz.pe.gov.br' &&
            (await p.avaliar(expressaoAtoPe('preflight', plano.documento, true)))?.tipo_cnpj) candidatas.push(p);
        } catch { /* Não navegar para autenticar ou adotar outra conta. */ }
      }
      if (candidatas.length !== 1) return { estado: 'FALHA', codigo: 'FORMULARIO_AMBIGUO_OU_AUSENTE', recuperavel: false };
      if (!isAbsolute(this.saida())) throw Error('SAIDA_INVALIDA');
      await mkdir(this.saida(), { recursive: true, mode: 0o700 });
      dir = join(this.saida(), randomUUID());await mkdir(dir, { mode: 0o700 });
      const r = await this.capturar(candidatas[0], plano.documento, { confirmo: true,
        marcarInicio: async dados => {
          await writeFile(marcador, JSON.stringify({ id: dir.split('/').at(-1), documento: plano.documento }),
            { flag: 'wx', mode: 0o600 });
          iniciou = true;
          await writeFile(join(dir, 'ato-iniciado.json'), JSON.stringify(dados), { flag: 'wx', mode: 0o600 });
        } });
      await writeFile(join(dir, 'documento-original.pdf'), r.bytes, { flag: 'wx', mode: 0o600 });
      await writeFile(join(dir, 'resultado.json'), JSON.stringify({ sha256: r.sha256,
        documento: plano.documento, cliques_pesquisar: 1 }), { flag: 'wx', mode: 0o600 });
      await unlink(marcador);
      return { estado: 'SUCESSO', pdf_base64: r.bytes.toString('base64'), sha256: r.sha256,
        cliques_pesquisar: 1, origem_respondeu: true };
    } catch {
      this.bloqueado ||= iniciou;
      return { estado: 'FALHA', codigo: iniciou ? 'RESULTADO_INDETERMINADO_SEM_REPETICAO' : 'PREFLIGHT_NAO_CONFERIDO',
        solicitacao_iniciada: iniciou, recuperavel: false };
    } finally {
      await Promise.allSettled(paginas.map(p => p.soltar()));this.ocupado = false;
    }
  }
}

export const servicoPe = new ServicoPe();
