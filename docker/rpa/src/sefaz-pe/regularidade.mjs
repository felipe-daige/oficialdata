import { execFile } from 'node:child_process';
import { createHash } from 'node:crypto';
import { isAbsolute } from 'node:path';
import { setTimeout as dormir } from 'node:timers/promises';
import { classificar, criarReloginComFreio, entrarPeloCertificado } from '../../ferramentas/govbr-relogar-certificado.mjs';

const PORTAL = 'https://atendimento.sefaz.pe.gov.br';
const GOVBR = 'https://sso.acesso.gov.br';
const FORM = '/lowcode/form/frm_psfz_cert_regularidade_fiscal/default';
const ROTA_EMISSAO = '/lowcode/faas/run/IntegracaoSefazCertidao';
const PESQUISAR = 'button[ng-click="filtrar()"]';
const LIMITE_PDF = 5 * 1024 * 1024;
const GRUPO = 'sefaz-pe';
const URLS_SAIDA = ['*logout*', '*Logout*', '*signout*', '*SignOut*', '*sign-out*'];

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
    // Tela medida em 15/12/2026: a linha vem como "Serviço: e-Fisco - Sefaz PE".
    const aplicacao = texto.split('\n').some(linha => /^(?:Servi[çc]o:\s*)?e-Fisco\s*-\s*Sefaz PE$/i.test(linha.trim()));
    const permitido = location.origin === govbr && aplicacao;
    return { estado: permitido ? 'CONSENTIMENTO_PE' : 'CONSENTIMENTO_DIVERGENTE', ponto: autorizar };
  }
  if (location.origin === govbr) {
    if (/^\/login(?:\/|$)/.test(location.pathname) && document.readyState === 'complete') {
      return { estado: document.querySelector('#login-certificate') ? 'LOGIN' : 'LOGIN_SEM_CERTIFICADO' };
    }
  }
  // Medido em 17/12/2026: o Chrome é do SP, e o login no gov.br feito na aba do PE pode devolver a
  // cadeia ao SIDEB de SP. Fora do portal e do gov.br, a aba precisa voltar ao portal.
  if (location.origin !== portal) {
    const govbrQualquer = /(^|\.)acesso\.gov\.br$/i.test(location.hostname);
    return !govbrQualquer && /^https?:$/.test(location.protocol) && document.readyState === 'complete'
      ? { estado: 'FORA_DO_PORTAL' } : null;
  }
  if (location.pathname === form && document.querySelector(pesquisar)?.getClientRects().length) return { estado: 'FORMULARIO' };
  const login = ponto(/^login com gov\.br$/i);
  if (login) return { estado: 'ENTRADA', ponto: login };
  if (location.pathname.startsWith('/lowcode/form/') && /Certidões e Cadastro|\bSair\b/i.test(document.body?.innerText ?? '')) {
    return { estado: 'PORTAL_AUTENTICADO' };
  }
  // Medido em 16/12/2026: depois de Autorizar o gov.br devolve a /portalsefaz/lowcode/form/frm_psfz_home/default,
  // que fica em branco. O formulário abre normalmente pelo endereço direto.
  if (location.pathname.startsWith('/portalsefaz/lowcode/form/')) return { estado: 'PORTAL_AUTENTICADO' };
  return null;
}

export async function abrirFormularioPe({ nav, novaAba, relogar, somar, lerEstado, estadoSp, cederAoSp = () => {},
  esperaMs = 45000, esperaRetornoMs = 4000, entradasMax = 3, intervaloEntradaMs = 8000 }) {
  for (let volta = 0; volta < 2; volta++) {
    const page = await novaAba();
    await ir(page, PORTAL + '/');
    // Medido em 16/12/2026: com a sessão do portal vencida, a volta em branco de /portalsefaz/ é
    // onde o portal cria a sessão; sair dela na hora devolve a home com "Login com gov.br" de novo.
    // Por isso espera-se um pouco no retorno e a entrada pode ser repetida, com teto.
    let entradas = 0;
    let ultimaEntrada = 0;
    let retornoDesde = 0;
    let voltasAoPortal = 0;
    let ultimo = null;
    let autorizou = false;
    let tentouRelogar = false;
    let abriuForm = false;
    let repetirEntrada = false;
    let limite = Date.now() + esperaMs;
    while (Date.now() < limite) {
      cederAoSp();
      const entrada = await lerEstado(page);
      ultimo = entrada?.estado ?? 'DESCONHECIDO';
      if (entrada?.estado === 'FORMULARIO') return page;
      if (entrada?.estado === 'CONSENTIMENTO_DIVERGENTE') throw erro(entrada.estado);
      if (entrada?.estado === 'ENTRADA' && entradas < entradasMax && Date.now() - ultimaEntrada >= intervaloEntradaMs) {
        entradas++;
        ultimaEntrada = Date.now();
        autorizou = false;
        abriuForm = false;
        retornoDesde = 0;
        if (entradas > 1) limite = Math.max(limite, Date.now() + esperaMs);
        await page.clicarPonto(...entrada.ponto);
      }
      if (entrada?.estado === 'FORA_DO_PORTAL' && voltasAoPortal < 2) {
        voltasAoPortal++;
        ultimaEntrada = 0;
        if (entradas >= entradasMax) entradas = entradasMax - 1;
        autorizou = false;
        abriuForm = false;
        retornoDesde = 0;
        limite = Math.max(limite, Date.now() + esperaMs);
        await ir(page, PORTAL + '/');
      }
      if (entrada?.estado === 'PORTAL_AUTENTICADO' && !abriuForm) {
        retornoDesde ||= Date.now();
        if (Date.now() - retornoDesde >= esperaRetornoMs) {
          abriuForm = true;
          await ir(page, PORTAL + FORM);
        }
      }
      if (entrada?.estado === 'CONSENTIMENTO_PE' && entrada.ponto && !autorizou) {
        autorizou = true;
        await page.clicarPonto(...entrada.ponto);
      }
      if (['LOGIN', 'LOGIN_SEM_CERTIFICADO'].includes(entrada?.estado) && !tentouRelogar) {
        const estado = await estadoSp();
        cederAoSp();
        if (estado.sessao_valida === true) throw erro('SESSAO_SP_VIVA_PE_SEM_LOGIN');
        if (estado.sessao_valida !== false) throw erro('SESSAO_SP_NAO_CONFERIDA');
      }
      if (entrada?.estado === 'LOGIN_SEM_CERTIFICADO' && !tentouRelogar) {
        if (volta === 1) throw erro('LOGIN_SEM_CERTIFICADO');
        repetirEntrada = true;
        await page.close({ preservarUltima: true });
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
          await page.close({ preservarUltima: true });
          break;
        }
        if (!r.ok) {
          // O gov.br pode apagar o desafio antes de completar a volta ao portal.
          const chegou = await aguardar(async () => {
            const depois = await lerEstado(page);
            return ['CONSENTIMENTO_PE', 'CONSENTIMENTO_DIVERGENTE', 'PORTAL_AUTENTICADO', 'FORMULARIO'].includes(depois?.estado);
          }, 10000);
          if (!chegou && r.rodadas > 0 && /^nenhum desafio visível/i.test(r.motivo ?? '')) {
            ultimaEntrada = 0;
            await ir(page, PORTAL + '/');
          } else if (!chegou) {
            throw erro('RELOGIN_PE_FALHOU');
          }
        }
      }
      await dormir(500);
    }
    if (!repetirEntrada) {
      const onde = typeof page.avaliar === 'function' ? await ler(page, 'location.origin + location.pathname') : null;
      console.warn(JSON.stringify({ evento: 'PE_SEM_FORMULARIO', ultimo, entradas, autorizou, abriuForm,
        onde: typeof onde === 'string' ? onde.slice(0, 160) : null }));
      throw erro(tentouRelogar ? 'RELOGIN_PE_SEM_RETORNO_AO_FORMULARIO' : 'FORMULARIO_PE_INDISPONIVEL');
    }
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
        // Medido em 17/12/2026: o portal manda {params: {execute, input_token}, data: {tp, nuDoc, tokenBso}};
        // o formato antigo trazia execute na raiz.
        const corpo = JSON.parse(body);
        const execute = corpo?.params?.execute ?? corpo?.execute;
        const data = corpo?.data;
        const alvo = String(data?.nuDoc ?? '').replace(/\D/g, '');
        const alvoConferido = typeof data?.nuDoc === 'number' ? alvo.padStart(doc.length, '0') : alvo;
        if (execute === 'certidaoRegularidadeFiscal' && String(data.tp) === tipo && alvoConferido === doc) {
          if (enviado) return this.abort();
          enviado = true;
          window.envioCertidaoPe = Date.now();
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

export async function emitirPe(page, doc, tipo, cederAoSp, { esperaBotaoMs = 50000, esperaRespostaMs = 120000 } = {}) {
  const mascara = tipo === '3' ? doc.replace(/^(\d{3})(\d{3})(\d{3})(\d{2})$/, '$1.$2.$3-$4')
    : doc.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5');
  const preencher = '(' + preencherPesquisa.toString() + ')(...' + JSON.stringify([PORTAL, FORM, PESQUISAR, tipo, doc, mascara]) + ')';
  if (!await ler(page, preencher)) return falha('PESQUISA_PE_NAO_CONFIRMADA');
  // A verificação da Cloudflare (Turnstile) não anda em aba escondida; o Chrome é compartilhado com o SP.
  await page.bringToFront?.().catch(() => undefined);

  const ponto = await aguardar(() => {
    cederAoSp();
    return ler(page, '(() => { const modal = document.querySelector("#modalBso"); const b = modal?.querySelector("#idBtnConfirmaBso"); if (!b || b.disabled || !b.getClientRects().length || getComputedStyle(b).visibility !== "visible") return null; const r = b.getBoundingClientRect(); return [r.x + r.width / 2, r.y + r.height / 2]; })()');
  }, esperaBotaoMs);
  if (!ponto) return falha('TURNSTILE_PE_NAO_LIBEROU');
  cederAoSp();
  await page.bringToFront?.().catch(() => undefined);
  await page.clicarPonto(...ponto);
  // 16/12/2026: 60 s sem resposta, sem saber se o pedido saiu. Agora espera 120 s e separa os casos.
  const resposta = await aguardar(() => ler(page, 'window.resultadoCertidaoPe ?? null'), esperaRespostaMs);
  if (!resposta && !await ler(page, 'window.envioCertidaoPe ?? null')) return falha('PROSSEGUIR_SEM_ENVIO');
  return interpretarCertidaoPe(resposta);
}

export function criarRegularidadePe({ sp, chave2c, evidencia, rodadasMax = 5, spPendente = () => false,
  criarRelogin = criarReloginComFreio }) {
  if (!sp || !isAbsolute(evidencia ?? '') || !chave2c
      || !Number.isInteger(rodadasMax) || rodadasMax < 1 || rodadasMax > 5) throw Error('REGULARIDADE_PE_NAO_CONFIGURADA');
  let ocupado = false;
  const cederAoSp = () => {
    if (spPendente()) throw erro('PRIORIDADE_SP');
  };
  return {
    estado: () => ({ estado: 'CHROME_COMPARTILHADO_SP', ocupado }),
    async consultar({ documento }) {
      const doc = String(documento ?? '').replace(/[.\/-]/g, '');
      if (!consultaValida(doc)) return falha('DOCUMENTO_PE_INVALIDO');
      if (ocupado) return falha('ATENDIMENTO_PE_OCUPADO');
      ocupado = true;
      let rodadas = 0;
      let custo = 0;
      let relogins = 0;
      const tipo = doc.length === 11 ? '3' : '2';
      try {
        cederAoSp();
        return await sp.comChromeParaPe(async (nav, estadoSp) => {
          const abas = [];
          try {
            const script = '(' + observarCertidaoPe.toString() + ')(...' + JSON.stringify([PORTAL, ROTA_EMISSAO, doc, tipo]) + ')';
            const page = await abrirFormularioPe({
              nav, estadoSp, cederAoSp,
              novaAba: async () => {
                const aba = await nav.newPage();
                abas.push(aba);
                await aba.bloquearUrls(URLS_SAIDA);
                await aba.aoAbrirDocumento(script);
                return aba;
              },
              lerEstado: aba => ler(aba, '(' + lerEntradaPe.toString() + ')(...' + JSON.stringify([PORTAL, GOVBR, FORM, PESQUISAR]) + ')'),
              relogar: (...argumentos) => criarRelogin({ dir: '/estado/govbr-manter', chave2c, grupo: GRUPO, reservaBrl: rodadasMax * 0.02,
                entrar: async args => {
                  relogins++;
                  const prazo = AbortSignal.timeout(300000);
                  const classificarGrade = (chave, imagem, instrucao, referencia) => {
                    cederAoSp();
                    return classificar(chave, imagem, instrucao, referencia,
                      (url, opcoes) => fetch(url, { ...opcoes, signal: AbortSignal.any([opcoes.signal, prazo]) }));
                  };
                  return entrarPeloCertificado({ ...args, rodadasMax: rodadasMax - rodadas, evidencia, classificarGrade });
                } })(...argumentos),
              somar: r => {
                rodadas += r.rodadas ?? 0;
                custo = Number((custo + (r.custoEstimadoBrl ?? 0)).toFixed(2));
              },
            });
            cederAoSp();
            return { ...await emitirPe(page, doc, tipo, cederAoSp), relogins, rodadas, custo_estimado_brl: custo };
          } finally {
            for (const page of abas) await page.close({ preservarUltima: true }).catch(() => undefined);
          }
        });
      } catch (e) {
        return falha(e.codigo ?? 'ATENDIMENTO_PE_INTERROMPIDO', { relogins, rodadas, custo_estimado_brl: custo });
      } finally {
        ocupado = false;
      }
    },
  };
}
