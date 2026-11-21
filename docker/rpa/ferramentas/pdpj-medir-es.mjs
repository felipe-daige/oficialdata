/**
 * Mede o que o PDPJ/JUS.BR entrega do ESPÍRITO SANTO, pela sessão gov.br já logada.
 *
 * 🔴 Por que o PDPJ e não o PJe do tribunal: o TJES desligou a consulta pública e devolve `300`
 * dizendo *"a consulta deve ser realizada na base nacional do CNJ"* → `portaldeservicos.pdpj.jus.br`.
 * É a porta que o próprio tribunal manda usar, e ela não tem a verificação humana da AWS WAF que
 * fica na frente do `pje.tjes.jus.br`.
 *
 * O que esta ferramenta responde, sem gastar nada e sem tocar em fonte paga:
 *   1. a sessão PDPJ está viva? (senão, é login gov.br humano — ela não tenta logar);
 *   2. `/api/v2/processos?numeroProcesso=` devolve processo do TJES, com quantas partes e quantos
 *      movimentos?
 *   3. existe DESCOBERTA por documento (CPF/CNPJ)? — é o que falta para o acervo do ES.
 *
 * Nada de PII no relatório: grava contagens, classe, órgão e datas, nunca nome de parte.
 *
 * 🔴 O Chrome do gov.br sobe SEM `--remote-debugging-port` (pref `devtools.remote_debugging`), e o
 * `DevToolsActivePort` do perfil fica DESATUALIZADO — em 06/11 ele dizia 42285 enquanto o canal
 * vivo era o 9222 que o keep-alive usa. Por isso o padrão aqui é `--porta`, não `--perfil`.
 *
 * uso: node pdpj-medir-es.mjs [--porta 9222 | --perfil <dir>]
 *                             [--numero <CNJ>] [--documento <CPF/CNPJ nosso>]
 */
import { writeFile, mkdir } from 'node:fs/promises';
import { conectarPorPerfil } from './cdp-browser-ws.mjs';
import { conectar as conectarPorPorta } from './cdp-cru.mjs';

const argv = process.argv.slice(2);
const opcao = (nome, padrao) => {
  const i = argv.indexOf(nome);
  return i >= 0 && argv[i + 1] ? argv[i + 1] : padrao;
};

const PERFIL = opcao('--perfil', null);
const PORTA = Number(opcao('--porta', PERFIL ? 0 : 9222));
const NUMERO = (opcao('--numero', '50386784520268080048') || '').replace(/\D/g, '');
const DOCUMENTO = (opcao('--documento', '63112970000107') || '').replace(/\D/g, '');
const SAIDA = opcao('--saida', '/estado/pdpj-es');

const log = (...a) => console.log(new Date().toISOString(), ...a);

/*
 * Roda DENTRO da aba logada: o token do Keycloak vive no navegador, e sair com ele para o Node
 * só aumentaria a superfície. O retorno é resumo, não corpo bruto.
 */
const SONDA = (numero, documento) => `(async () => {
  const achaToken = () => {
    for (const loja of [localStorage, sessionStorage]) {
      for (let i = 0; i < loja.length; i++) {
        const v = loja.getItem(loja.key(i)) || '';
        const direto = v.match(/^ey[A-Za-z0-9_-]+\\.[A-Za-z0-9_-]+\\.[A-Za-z0-9_-]+$/) ? v : null;
        if (direto) return direto;
        try {
          const o = JSON.parse(v);
          for (const campo of ['access_token', 'accessToken', 'token', 'id_token']) {
            if (typeof o?.[campo] === 'string' && o[campo].startsWith('ey')) return o[campo];
          }
        } catch (e) { /* não era JSON */ }
      }
    }
    return null;
  };

  const token = achaToken();
  const cabecalho = token ? { Authorization: 'Bearer ' + token } : {};

  const chamar = async (caminho) => {
    const t = Date.now();
    try {
      const r = await fetch(caminho, { credentials: 'include', headers: { Accept: 'application/json', ...cabecalho } });
      const texto = await r.text();
      let corpo = null;
      try { corpo = JSON.parse(texto); } catch (e) { /* html */ }
      return { caminho, status: r.status, ms: Date.now() - t, json: !!corpo, corpo, amostra: corpo ? null : texto.slice(0, 160) };
    } catch (e) {
      return { caminho, erro: String(e).slice(0, 160), ms: Date.now() - t };
    }
  };

  const resumoProcesso = (p) => ({
    tribunal: p?.tribunal?.sigla ?? p?.siglaTribunal ?? null,
    numero: (p?.numeroProcesso ?? '').slice(-6),
    classe: p?.classe?.descricao ?? p?.classe?.nome ?? null,
    orgao: p?.orgaoJulgador?.nome ?? p?.orgaoJulgador?.descricao ?? null,
    distribuicao: (p?.dataHoraUltimaDistribuicao ?? p?.dataAjuizamento ?? '').slice(0, 10),
    sigilo: p?.nivelSigilo ?? null,
    partes: Array.isArray(p?.partes) ? p.partes.length : null,
    movimentos: Array.isArray(p?.movimentos) ? p.movimentos.length : null,
    ultimoMovimento: Array.isArray(p?.movimentos) && p.movimentos.length
      ? String(p.movimentos[p.movimentos.length - 1]?.dataHora ?? '').slice(0, 10) : null,
    documentos: Array.isArray(p?.documentos) ? p.documentos.length : null,
  });

  const porNumero = await chamar('/api/v2/processos?numeroProcesso=${numero}');
  const lista = porNumero.corpo?.content ?? porNumero.corpo?.conteudo ?? porNumero.corpo?.items ?? [];

  const descoberta = {};
  for (const campo of ['documento', 'cpfCnpj', 'numeroDocumento', 'cpf', 'cnpj', 'documentoParte']) {
    const r = await chamar('/api/v2/processos?' + campo + '=${documento}&size=5');
    const itens = r.corpo?.content ?? r.corpo?.items ?? [];
    descoberta[campo] = {
      status: r.status,
      total: r.corpo?.totalElements ?? r.corpo?.total ?? (Array.isArray(itens) ? itens.length : null),
      devolveu: Array.isArray(itens) ? itens.length : null,
      erro: r.corpo?.message ?? r.amostra ?? r.erro ?? null,
    };
  }

  return JSON.stringify({
    url: location.href,
    logado: !!token,
    porNumero: {
      status: porNumero.status,
      ms: porNumero.ms,
      total: porNumero.corpo?.totalElements ?? porNumero.corpo?.total ?? (Array.isArray(lista) ? lista.length : null),
      primeiro: Array.isArray(lista) && lista.length ? resumoProcesso(lista[0]) : null,
      chavesCorpo: porNumero.corpo ? Object.keys(porNumero.corpo).slice(0, 12) : null,
      chavesProcesso: Array.isArray(lista) && lista.length ? Object.keys(lista[0]).slice(0, 30) : null,
      amostra: porNumero.amostra,
    },
    descoberta,
  });
})()`;

const principal = async () => {
  const navegador = PORTA
    ? await conectarPorPorta({ porta: PORTA })
    : await conectarPorPerfil({ perfil: PERFIL });
  try {
    const paginas = await navegador.pages();
    const aba = paginas.find((p) => p.url().includes('portaldeservicos.pdpj.jus.br'));
    if (!aba) {
      log('🔴 nenhuma aba do PDPJ aberta neste Chrome — abrir pelo encadeamento antes de medir');
      process.exitCode = 2;
      return;
    }

    log('aba PDPJ:', aba.url().slice(0, 90));
    // A aba da conexão consentida (`cdp-browser-ws`) fala `avaliar`; a do puppeteer, `evaluate`.
    const bruto = await (aba.avaliar ?? aba.evaluate).call(aba, SONDA(NUMERO, DOCUMENTO));
    const medicao = JSON.parse(String(bruto));

    if (!medicao.logado && medicao.porNumero?.status !== 200) {
      log('🔴 sessão PDPJ CAÍDA (sem token e sem resposta) — login gov.br é passo humano');
    }

    log('por número:', JSON.stringify(medicao.porNumero));
    log('descoberta por documento:', JSON.stringify(medicao.descoberta));

    await mkdir(SAIDA, { recursive: true });
    const arquivo = `${SAIDA}/medicao-${new Date().toISOString().replace(/[:.]/g, '-')}.json`;
    await writeFile(arquivo, JSON.stringify({ numero: NUMERO, documento: DOCUMENTO.slice(-4), ...medicao }, null, 2));
    log('relatório em', arquivo);
  } finally {
    await navegador.close?.();
  }
};

await principal();
