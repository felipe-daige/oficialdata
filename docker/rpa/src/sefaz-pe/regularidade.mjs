import { execFile, spawn } from 'node:child_process';
import { createHash } from 'node:crypto';
import { mkdir, readFile } from 'node:fs/promises';
import { isAbsolute } from 'node:path';
import { setTimeout as dormir } from 'node:timers/promises';
import { conectarPorPerfil } from '../../ferramentas/cdp-browser-ws.mjs';
import { classificar, criarReloginComFreio, entrarPeloCertificado } from '../../ferramentas/govbr-relogar-certificado.mjs';

const PORTAL = 'https://atendimento.sefaz.pe.gov.br';
const GOVBR = 'https://sso.acesso.gov.br';
const FORM = '/lowcode/form/frm_psfz_cert_regularidade_fiscal/default';
const ROTA_EMISSAO = '/lowcode/faas/run/IntegracaoSefazCertidao';
const PESQUISAR = 'button[ng-click="filtrar()"]';
const LIMITE_PDF = 5 * 1024 * 1024;
const GRUPO = 'sefaz-pe';

const falha = (codigo, dados = {}) => ({ estado: 'FALHA', codigo, recuperavel: false, ...dados });
const erro = codigo => Object.assign(Error(codigo), { codigo });
const ler = (page, expressao) => page.avaliar(expressao).catch(() => null);
const ir = (page, destino) => page.goto(destino).catch(() => undefined);

async function aguardar(lerEstado, ms) {
  const fim = Date.now() + ms;
  do {
    const resultado = await lerEstado();
    if (resultado) return resultado;
    await dormir(500);
  } while (Date.now() < fim);
  return null;
}

function consultaValida(doc) {
  if (!/^(?:\d{11}|\d{14})$/.test(doc) || /^(\d)\1+$/.test(doc)) return false;
  const pesos = doc.length === 11 ? [10, 9, 8, 7, 6, 5, 4, 3, 2] : [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
  const digito = pesos => {
    const resto = pesos.reduce((soma, peso, i) => soma + peso * Number(doc[i]), 0) % 11;
    return resto < 2 ? 0 : 11 - resto;
  };
  return digito(pesos) === Number(doc.at(-2)) && digito([pesos[0] + 1, ...pesos]) === Number(doc.at(-1));
}

function abrirChromePe(perfil, executavel) {
  let processo;
  let fim;
  let portaAnterior;
  const ativo = () => Boolean(processo?.pid && processo.exitCode === null && processo.signalCode === null);
  const soltar = async () => {
    if (!processo) return;
    const filho = processo;
    const encerrar = sinal => {
      if (ativo()) {
        try { process.kill(-filho.pid, sinal); } catch (e) { if (e.code !== 'ESRCH') throw e; }
      }
    };
    encerrar('SIGTERM');
    const espera = new AbortController();
    if (!await Promise.race([fim.then(() => true), dormir(3000, false, { signal: espera.signal })])) {
      encerrar('SIGKILL');
      await fim;
    }
    espera.abort();
    processo = undefined;
  };

  return {
    ativo,
    soltar,
    async conectar() {
      if (processo && !ativo()) await soltar();
      if (!processo) {
        await mkdir(perfil, { recursive: true, mode: 0o700 });
        portaAnterior = await readFile(perfil + '/DevToolsActivePort', 'utf8').catch(() => null);
        // Display exclusivo para os cliques CDP e o desafio, com o NSS já instalado no HOME.
        processo = spawn('xvfb-run', ['-a', '-n', '110', '-s', '-screen 0 1440x900x24', executavel,
          '--remote-debugging-port=0', '--remote-debugging-address=127.0.0.1',
          '--user-data-dir=' + perfil, '--no-sandbox', '--disable-dev-shm-usage',
          '--no-first-run', '--no-default-browser-check', '--disable-background-networking',
          '--disable-blink-features=AutomationControlled', '--window-size=1440,900', '--lang=pt-BR',
          '--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', 'about:blank'],
        { detached: true, stdio: 'ignore' });
        fim = new Promise(resolve => {
          processo.once('error', resolve);
          processo.once('exit', resolve);
        });
      }
      const nav = await aguardar(async () => {
        if (!ativo()) throw erro('CHROME_PE_ENCERRADO');
        const portaAtual = await readFile(perfil + '/DevToolsActivePort', 'utf8').catch(() => null);
        if (!portaAtual || portaAtual === portaAnterior) return null;
        return conectarPorPerfil({ perfil, consentir: null, consentimentoMs: 2000, tetoMs: 7000 }).catch(() => null);
      }, 20000).catch(() => null);
      if (nav) return nav;
      await soltar();
      throw erro('CHROME_PE_INDISPONIVEL');
    },
  };
}

export function lerEntradaPe(portal, govbr, form, pesquisar) {
  const itens = [...document.querySelectorAll('a,button,input[type=submit],span')];
  const ponto = (regex) => {
    const el = itens.find(e => regex.test((e.innerText || e.value || '').trim()) && e.getClientRects().length);
    if (!el || el.disabled) return null;
    el.scrollIntoView({ block: 'center' });
    const r = el.getBoundingClientRect();
    return [r.x + r.width / 2, r.y + r.height / 2];
  };
  const texto = document.body?.innerText ?? '';
  const autorizar = ponto(/^autorizar$/i);
  if (autorizar || /autoriza[çc][ãa]o para compartilhamento/i.test(texto)) {
    const aplicacao = texto.split('\n').some(linha => /^e-Fisco\s*-\s*Sefaz PE$/i.test(linha.trim()));
    const permitido = location.origin === govbr && aplicacao;
    return { estado: permitido ? 'CONSENTIMENTO_PE' : 'CONSENTIMENTO_DIVERGENTE', ponto: autorizar };
  }
  if (location.origin === govbr) {
    if (/^\/login(?:\/|$)/.test(location.pathname) && document.readyState === 'complete') {
      return { estado: document.querySelector('#login-certificate') ? 'LOGIN' : 'LOGIN_SEM_CERTIFICADO' };
    }
  }
  if (location.origin !== portal) return null;
  if (location.pathname === form && document.querySelector(pesquisar)?.getClientRects().length) return { estado: 'FORMULARIO' };
  const login = ponto(/^login com gov\.br$/i);
  if (login) return { estado: 'ENTRADA', ponto: login };
  if (location.pathname.startsWith('/lowcode/form/') && /Certidões e Cadastro|\bSair\b/i.test(document.body?.innerText ?? '')) {
    return { estado: 'PORTAL_AUTENTICADO' };
  }
  return null;
}

export async function abrirFormularioPe({ nav, novaAba, relogar, somar, lerEstado, esperaMs = 45000 }) {
  for (let volta = 0; volta < 2; volta++) {
    const page = await novaAba();
    await ir(page, PORTAL + '/');
    let entrou = false;
    let autorizou = false;
    let tentouRelogar = false;
    let abriuForm = false;
    let repetirEntrada = false;
    let limite = Date.now() + esperaMs;
    while (Date.now() < limite) {
      const entrada = await lerEstado(page);
      if (entrada?.estado === 'FORMULARIO') return page;
      if (entrada?.estado === 'CONSENTIMENTO_DIVERGENTE') throw erro(entrada.estado);
      if (entrada?.estado === 'ENTRADA' && !entrou) {
        entrou = true;
        await page.clicarPonto(...entrada.ponto);
      }
      if (entrada?.estado === 'PORTAL_AUTENTICADO' && !abriuForm) {
        abriuForm = true;
        await ir(page, PORTAL + FORM);
      }
      if (entrada?.estado === 'CONSENTIMENTO_PE' && entrada.ponto && !autorizou) {
        autorizou = true;
        await page.clicarPonto(...entrada.ponto);
      }
      if (entrada?.estado === 'LOGIN_SEM_CERTIFICADO' && !tentouRelogar) {
        if (volta === 1) throw erro('LOGIN_SEM_CERTIFICADO');
        repetirEntrada = true;
        await page.close();
        break;
      }
      if (entrada?.estado === 'LOGIN' && !tentouRelogar) {
        tentouRelogar = true;
        const r = await relogar(page, 'sefazpe', nav);
        somar(r);
        limite = Date.now() + esperaMs;
        if (r.motivo?.startsWith('FREIO_')) throw erro(r.motivo);
        if (/não está no Login Único com a opção de certificado/i.test(r.motivo ?? '')) {
          if (volta === 1) throw erro('LOGIN_SEM_CERTIFICADO');
          repetirEntrada = true;
          await page.close();
          break;
        }
        if (!r.ok) {
          // O gov.br pode apagar o desafio antes de completar a volta ao portal.
          const chegou = await aguardar(async () => {
            const depois = await lerEstado(page);
            return ['CONSENTIMENTO_PE', 'CONSENTIMENTO_DIVERGENTE', 'PORTAL_AUTENTICADO', 'FORMULARIO'].includes(depois?.estado);
          }, 10000);
          if (!chegou && r.rodadas > 0 && /^nenhum desafio visível/i.test(r.motivo ?? '')) {
            entrou = false;
            await ir(page, PORTAL + '/');
          } else if (!chegou) {
            throw erro('RELOGIN_PE_FALHOU');
          }
        }
      }
      await dormir(500);
    }
    if (!repetirEntrada) throw erro(tentouRelogar ? 'RELOGIN_PE_SEM_RETORNO_AO_FORMULARIO' : 'FORMULARIO_PE_INDISPONIVEL');
  }
  throw erro('FORMULARIO_PE_INDISPONIVEL');
}

export function observarCertidaoPe(origem, rota, doc, tipo) {
  if (location.origin !== origem) return;
  const xhr = XMLHttpRequest.prototype;
  const abrir = xhr.open;
  const enviar = xhr.send;
  let enviado = false;
  xhr.open = function (metodo, url, ...args) {
    const destino = new URL(url, location.href);
    this.certidaoPe = String(metodo).toUpperCase() === 'POST' && destino.origin === origem && destino.pathname === rota;
    return abrir.call(this, metodo, url, ...args);
  };
  xhr.send = function (body) {
    if (this.certidaoPe && typeof body === 'string') {
      try {
        const { execute, data } = JSON.parse(body);
        const alvo = String(data?.nuDoc ?? '').replace(/\D/g, '');
        const alvoConferido = typeof data?.nuDoc === 'number' ? alvo.padStart(doc.length, '0') : alvo;
        if (execute === 'certidaoRegularidadeFiscal' && String(data.tp) === tipo && alvoConferido === doc) {
          if (enviado) return this.abort();
          enviado = true;
          this.addEventListener('loadend', () => {
            if (window.resultadoCertidaoPe) return;
            let resposta;
            try { resposta = this.responseType === 'json' ? this.response : JSON.parse(this.responseText); } catch {}
            const interno = resposta?.context?.response ?? resposta?.response;
            window.resultadoCertidaoPe = { http: this.status, status: interno?.status ?? resposta?.response?.status, dados: interno?.data };
          }, { once: true });
        }
      } catch {}
    }
    return enviar.call(this, body);
  };
}

function preencherPesquisa(origem, form, seletor, tipo, doc, mascara) {
  if (location.origin !== origem || location.pathname !== form) return false;
  const botao = document.querySelector(seletor);
  const radio = [...document.querySelectorAll('input[type=radio][ng-model="selectedOption"]')].find(e => e.value === tipo);
  const campo = [...document.querySelectorAll('input[ng-model="filtro"]')].find(e => e.getClientRects().length);
  if (!botao || !campo || !radio || !window.angular) return false;
  radio.click();
  campo.value = mascara;
  campo.dispatchEvent(new Event('input', { bubbles: true }));
  campo.dispatchEvent(new Event('change', { bubbles: true }));
  const scope = window.angular.element(botao).scope();
  if (scope?.isValid !== true || String(scope.selectedOption) !== tipo || scope.result?.base64
    || String(scope.filtro).replace(/\D/g, '') !== doc || botao.disabled) return false;
  botao.click();
  return true;
}

function lerPdf(pdf) {
  return new Promise(resolve => {
    const processo = execFile('pdftotext', ['-layout', '-', '-'], { timeout: 15000, maxBuffer: 1024 * 1024 },
      (falhou, stdout) => resolve(falhou ? '' : stdout));
    processo.stdin.on('error', () => undefined);
    processo.stdin.end(pdf);
  });
}

export function situacaoPe(texto) {
  const t = texto.normalize('NFD').replace(/\p{M}/gu, '').replace(/\s+/g, ' ').toUpperCase();
  if (/\b(?:CERTIDAO|SITUACAO(?: FISCAL)?:?)\s+POSITIVA(?: DE DEBITOS(?: FISCAIS)?)? COM EFEITOS? DE NEGATIVA\b/.test(t)) return 'POSITIVA COM EFEITOS DE NEGATIVA';
  if (/\b(?:CERTIDAO|SITUACAO(?: FISCAL)?:?)\s+POSITIVA\b/.test(t)) return 'POSITIVA';
  if (/\b(?:CERTIDAO|SITUACAO(?: FISCAL)?:?)\s+NEGATIVA\b/.test(t)) return 'NEGATIVA';
  if (/\bCERTIDAO DE REGULARIDADE FISCAL\b/.test(t) && /\b(?:SITUACAO REGULAR PERANTE A FAZENDA PUBLICA ESTADUAL|NAO (?:CONSTAM|EXISTEM|POSSUI) (?:PENDENCIAS|DEBITOS|IRREGULARIDADES))\b/.test(t)) return 'NEGATIVA';
  return 'INDETERMINADO';
}

export async function interpretarCertidaoPe(r, extrairTexto = lerPdf) {
  if (!r) return falha('RESULTADO_INDETERMINADO_SEM_REPETICAO');
  if (r.http !== 200 || (r.status != null && ![200, 201].includes(Number(r.status)))) {
    return falha('ORIGEM_INDISPONIVEL', { origem_http: r.http, origem_status: Number(r.status) || null });
  }
  const dados = r.dados;
  const protocolo = typeof dados?.protocolo === 'string' || Number.isSafeInteger(dados?.protocolo)
    ? String(dados.protocolo).trim() : '';
  const irregularidades = Array.isArray(dados?.listIrregularidades) ? dados.listIrregularidades : [];
  if (!dados?.base64PDF && irregularidades.length) {
    return { estado: 'IRREGULARIDADES_SEM_PDF', protocolo: protocolo || null, irregularidades };
  }
  if (typeof dados?.base64PDF !== 'string' || protocolo.length < 1 || protocolo.length > 120) {
    return falha('DOCUMENTO_PE_AUSENTE');
  }
  const b64 = dados.base64PDF.replace(/^data:application\/pdf;base64,/i, '').replace(/\s/g, '');
  if (b64.length > Math.ceil(LIMITE_PDF / 3) * 4 || !/^[A-Za-z0-9+/]+={0,2}$/.test(b64)) return falha('PDF_PE_INVALIDO');
  const pdf = Buffer.from(b64, 'base64');
  if (pdf.length > LIMITE_PDF || pdf.subarray(0, 5).toString() !== '%PDF-' || pdf.toString('base64') !== b64) return falha('PDF_PE_INVALIDO');
  return { estado: 'SUCESSO', formato_original: 'PDF', pdf_tipo: 'ORIGINAL', protocolo, irregularidades,
    pdf_base64: b64, sha256: createHash('sha256').update(pdf).digest('hex'), situacao: situacaoPe(await extrairTexto(pdf)) };
}

async function emitirPe(page, doc, tipo) {
  const mascara = tipo === '3' ? doc.replace(/^(\d{3})(\d{3})(\d{3})(\d{2})$/, '$1.$2.$3-$4')
    : doc.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5');
  const preencher = '(' + preencherPesquisa.toString() + ')(...' + JSON.stringify([PORTAL, FORM, PESQUISAR, tipo, doc, mascara]) + ')';
  if (!await ler(page, preencher)) return falha('PESQUISA_PE_NAO_CONFIRMADA');

  const ponto = await aguardar(() => ler(page, '(() => { const modal = document.querySelector("#modalBso"); const b = modal?.querySelector("#idBtnConfirmaBso"); if (!b || b.disabled || !b.getClientRects().length || getComputedStyle(b).visibility !== "visible") return null; const r = b.getBoundingClientRect(); return [r.x + r.width / 2, r.y + r.height / 2]; })()'), 50000);
  if (!ponto) return falha('TURNSTILE_PE_NAO_LIBEROU');
  await page.clicarPonto(...ponto);
  const resposta = await aguardar(() => ler(page, 'window.resultadoCertidaoPe ?? null'), 60000);
  return interpretarCertidaoPe(resposta);
}

export function criarRegularidadePe({ perfil, chave2c, executavel, evidencia, rodadasMax = 5, navegador = abrirChromePe(perfil, executavel) }) {
  if (!isAbsolute(perfil ?? '') || !isAbsolute(evidencia ?? '') || !chave2c
      || !Number.isInteger(rodadasMax) || rodadasMax < 1 || rodadasMax > 5) throw Error('REGULARIDADE_PE_NAO_CONFIGURADA');
  let ocupado = false;
  return {
    estado: () => ({ estado: navegador.ativo() ? 'CHROME_PE_ATIVO' : 'SOB_DEMANDA', ocupado }),
    soltar: navegador.soltar,
    async consultar({ documento }) {
      const doc = String(documento ?? '').replace(/[.\/-]/g, '');
      if (!consultaValida(doc)) return falha('DOCUMENTO_PE_INVALIDO');
      if (ocupado) return falha('ATENDIMENTO_PE_OCUPADO');
      ocupado = true;
      let nav;
      const abas = [];
      let rodadas = 0;
      let custo = 0;
      let relogins = 0;
      const tipo = doc.length === 11 ? '3' : '2';
      try {
        nav = await navegador.conectar();
        const script = '(' + observarCertidaoPe.toString() + ')(...' + JSON.stringify([PORTAL, ROTA_EMISSAO, doc, tipo]) + ')';
        const resultado = await abrirFormularioPe({
          nav,
          novaAba: async () => {
            const page = await nav.newPage();
            abas.push(page);
            await page.aoAbrirDocumento(script);
            return page;
          },
          lerEstado: page => ler(page, '(' + lerEntradaPe.toString() + ')(...' + JSON.stringify([PORTAL, GOVBR, FORM, PESQUISAR]) + ')'),
          relogar: criarReloginComFreio({ dir: '/estado/govbr-manter', chave2c, grupo: GRUPO, reservaBrl: rodadasMax * 0.02,
            entrar: async args => {
              relogins++;
              const prazo = AbortSignal.timeout(300000);
              const classificarGrade = (chave, imagem, instrucao, referencia) => classificar(chave, imagem, instrucao, referencia,
                (url, opcoes) => fetch(url, { ...opcoes, signal: AbortSignal.any([opcoes.signal, prazo]) }));
              return entrarPeloCertificado({ ...args, rodadasMax: rodadasMax - rodadas, evidencia, classificarGrade });
            } }),
          somar: r => {
            rodadas += r.rodadas ?? 0;
            custo = Number((custo + (r.custoEstimadoBrl ?? 0)).toFixed(2));
          },
        });
        return { ...await emitirPe(resultado, doc, tipo), relogins, rodadas, custo_estimado_brl: custo };
      } catch (e) {
        return falha(e.codigo ?? 'ATENDIMENTO_PE_INTERROMPIDO', { relogins, rodadas, custo_estimado_brl: custo });
      } finally {
        for (const page of abas) await page.close().catch(() => undefined);
        await nav?.disconnect().catch(() => undefined);
        ocupado = false;
      }
    },
  };
}
