/**
 * Atendente da Certidão de Débitos Trabalhistas do MTE (SIT/eProcesso) — caminho direto da
 * `mte_certidao_debitos`, que a revenda cobrava a R$ 0,275 médio. Na origem a certidão é gratuita.
 *
 * Por que existe (2026-09-28, docs/provedores/mte/mte-certidao.md): emitir exige login gov.br, e a
 * sessão vive no Chrome do login humano (`login-humano-vnc.sh`, rótulo `govbr`), aberta pelo
 * `encadear --alvos mte` e mantida pelo `manter`. O POST de emissão leva um token do Cloudflare
 * Turnstile INVISÍVEL que só a página ganha. Por isso a emissão acontece NA PRÓPRIA ABA logada, pelo
 * botão da tela, e o cookie nunca sai do Chrome. O que volta ao Laravel: PDF no volume + texto dele.
 *
 * Roda DENTRO do `rpa-1` sem estar na imagem, como o atendente do CCC: o
 * `login-humano-vnc.sh atendente --qual mte` copia este arquivo e o `cdp-cru.mjs` para
 * `/estado/mte-atendente/` e o sobe com `docker exec -d`. Nenhum rebuild nem restart do `rpa-1`.
 * CDP CRU, não Puppeteer: `puppeteer.connect` trava no Chrome 153 (ver `cdp-cru.mjs`).
 *
 * Contrato de arquivo (o Laravel é o outro lado, `App\Services\Consultas\Mte\MteCertidaoService`):
 *   pedidos/<id>.json   {id, documento: "só dígitos", criado_em}           (escrita atômica: tmp + rename)
 *   respostas/<id>.json {id, status, arquivo, texto, mensagem, consultado_em} (idem)
 *   status.json         batimento a cada 30 s: {ts, sessao, atendidos}
 * `status`: sucesso · documento_recusado · sessao_expirada · erro.
 * `arquivo` é relativo a `storage/app` (começa em `rpa/`), como o do MPF: o job o adota.
 */

import { execFileSync } from 'node:child_process';
import { appendFile, mkdir, readdir, readFile, rename, rm, stat, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

const ORIGEM = 'https://eprocesso.sit.trabalho.gov.br';
const ENTRADA = `${ORIGEM}/Certidao/Emitir`;
const CAMINHO_EMITIR = /^\/certidao\/emitir\/?$/i;

/** Pedido que não passa daqui nunca chega à origem. Devolve o pedido normalizado ou `{erro}`. */
export const validarPedido = (p) => {
  const documento = String(p?.documento ?? '').replace(/\D/g, '');
  if (!/^[A-Za-z0-9-]{8,64}$/.test(String(p?.id ?? ''))) return { erro: 'id inválido' };
  if (documento.length !== 14 && documento.length !== 11) return { erro: 'documento deve ser CNPJ ou CPF' };
  return { id: String(p.id), documento, tipo: documento.length === 14 ? '0' : '1' };
};

/**
 * Lê o desfecho da tela. `resposta` = o que o XHR de emissão devolveu (`{status, corpo}`), ou nulo
 * se nenhum saiu. `erroTela` = recado que a própria página mostrou (validação local ou Turnstile).
 * Não decide veredito — isso é do Laravel, pelo texto do PDF.
 */
export const interpretar = ({ caminho, resposta = null, erroTela = '' }) => {
  if (!CAMINHO_EMITIR.test(String(caminho ?? ''))) {
    return { status: 'sessao_expirada', mensagem: 'A sessão do eProcesso (MTE) não está ativa.' };
  }

  if (resposta) {
    let corpo = null;
    try { corpo = JSON.parse(String(resposta.corpo ?? '')); } catch { /* corpo não-JSON */ }

    if (resposta.status === 200 && typeof corpo?.docPdfBase64 === 'string' && corpo.docPdfBase64.startsWith('JVBER')) {
      return { status: 'sucesso', pdfBase64: corpo.docPdfBase64, mensagem: null };
    }
    // 401/403 ou redirecionado para o login no meio do POST: a sessão caiu entre a tela e o envio.
    if ([401, 403].includes(resposta.status)) {
      return { status: 'sessao_expirada', mensagem: 'A sessão do eProcesso (MTE) caiu durante a emissão.' };
    }
    const recado = String(corpo?.erro ?? '').trim();
    // 4xx com recado = a origem FALOU sobre o documento (não é pane nossa, não vale retry).
    if (resposta.status >= 400 && resposta.status < 500 && recado !== '') {
      return { status: 'documento_recusado', mensagem: recado };
    }
    return { status: 'erro', mensagem: recado !== '' ? recado : `eProcesso respondeu HTTP ${resposta.status} sem certidão.` };
  }

  // Nenhum XHR saiu. A tela recusou antes (validação do número) ou o Turnstile falhou.
  const recado = String(erroTela ?? '').trim();
  if (/n[uú]mero do CPF\/CNPJ informado n[aã]o [eé] v[aá]lido/i.test(recado)) {
    return { status: 'documento_recusado', mensagem: recado };
  }
  return { status: 'erro', mensagem: recado !== '' ? recado : 'A tela do MTE não enviou o pedido (Turnstile ou tela alterada).' };
};

/**
 * Quando abrir `/Certidao/Emitir` sem emitir. Fora de VIVA, a cada 60 s (descobre o relogin). VIVA,
 * a cada `renovarMs`: a sessão do eProcesso é deslizante (o prazo avança numa visita depois da
 * metade da janela de ~1 h) e, sem pedido nenhum, ninguém a visitava — foi assim que a sessão
 * logada em 19/10 expirou às 14:42, ociosa, com o atendente parado em VIVA.
 */
export const deveSondar = ({ sessao, agora, ultimaSonda, renovarMs }) =>
  agora - ultimaSonda > (sessao === 'VIVA' ? renovarMs : 60000);

/** Somente GET no navegador: cookies ficam no Chrome e nenhum redirecionamento é seguido. */
export async function lerSondaMteNoBrowser() {
  try {
    const resposta = await fetch('/Certidao/Emitir', { credentials: 'same-origin', cache: 'no-store',
      redirect: 'manual', signal: AbortSignal.timeout(10000) });
    if (resposta.type === 'opaqueredirect') return { sessao: 'SEM_CONEXAO', motivo: 'REDIRECIONAMENTO', http: 0 };
    if (resposta.status === 401) return { sessao: 'EXPIRADA', motivo: 'HTTP_401', http: 401 };
    if (resposta.status !== 200) return { sessao: 'SEM_CONEXAO', motivo: 'HTTP_NAO_OK', http: resposta.status };
    const html = await resposta.text();
    const doc = new DOMParser().parseFromString(html, 'text/html');
    const formulario = Boolean(doc.querySelector('[name="Consulta.NrInscricao"]')
      && doc.querySelector('#inscricaoEmpregadorDropdownList') && doc.querySelector('#btnConsultarInscricaoCertidao'));
    if (!formulario) return { sessao: 'SEM_CONEXAO', motivo: 'FORMULARIO_AUSENTE', http: 200 };
    // Apenas valor literal; nunca executar scripts da resposta nem exportar HTML/cookies.
    const prazo = html.match(/window\.dtExpiraMs\s*=\s*(?:JSON\.parse\s*\()?\s*["']*\s*(\d{10,17})/);
    const numero = prazo ? Number(prazo[1]) : null;
    return { sessao: 'VIVA', motivo: 'FORMULARIO_CONFIRMADO', http: 200,
      prazoBruto: Number.isSafeInteger(numero) ? numero : null };
  } catch {
    return { sessao: 'SEM_CONEXAO', motivo: 'REDE_OU_TIMEOUT', http: null };
  }
}

export async function sondarSessaoMte(page) {
  let origem = await page.avaliar('location.origin');
  if (origem === 'null') {
    // Inicialização de aba própria vazia. Não mover aba que esteja em autenticação.
    await page.goto(ENTRADA, { timeout: 15000 });
    origem = await page.avaliar('location.origin');
  }
  if (origem !== ORIGEM) return { sessao: 'SEM_CONEXAO', motivo: 'FORA_DA_ORIGEM', http: null };
  const resultado = await page.avaliar(`(${lerSondaMteNoBrowser.toString()})()`);
  if (!resultado || !['VIVA', 'EXPIRADA', 'SEM_CONEXAO'].includes(resultado.sessao)) throw Error('SONDA_INVALIDA');
  return resultado;
}

/**
 * Conexão ao Chrome falhou: Chrome morto ou "Permitir" pendente na tela (o websocket consentido pede
 * a cada conexão nova). Não é sessão VIVA nem EXPIRADA — até 19/10 o estado ficava VIVA e o vigia e
 * a venda seguiam verdes. Fora de VIVA, `deveSondar` volta a tentar a cada 60 s.
 */
export const sessaoAposFalhaDeConexao = () => 'SEM_CONEXAO';

/** Uma ativação humana autoriza uma tentativa de conexão, não um laço de diálogos. */
export const criarConexaoAtendente = ({ conectar, opcoes, arquivoAba, registrarAbas = async () => {} }) => {
  let browser = null, page = null, tentouConsentimento = false;
  return {
    async pagina() {
      if (browser?.isConnected && !browser.isConnected()) { browser = null; page = null; }
      if (!browser) {
        // Com o clique automático do "Permitir" (19/11/2026) reconectar não abre fila de diálogos.
        if (opcoes.browserWsPerfil && tentouConsentimento && !opcoes.consentimentoAutomatico) {
          throw new Error('Consentimento pendente: reativação explícita do atendente necessária.');
        }
        tentouConsentimento = true;
        browser = await conectar(opcoes);
      }
      if (!page) {
        page = browser.ownedPage ? await browser.ownedPage(arquivoAba) : await browser.newPage();
        if (browser.resumoAbas) await registrarAbas(await browser.resumoAbas()).catch(() => undefined);
      }
      return page;
    },
    async falha() {
      if (typeof browser?.isConnected === 'function') {
        // Timeout de navegação não significa perda de conexão: reutilizar a mesma aba.
        if (browser.isConnected()) {
          try { if (page?.existe && !await page.existe()) page = null; } catch {}
          return;
        }
      } else if (browser) {
        // Modo por porta (`cdp-cru` sem perfil): não há sinal de conexão. Fecha a aba que NÓS
        // abrimos antes de soltar — sem isso cada falha deixava uma aba órfã no Chrome logado e o
        // próximo `newPage()` abria mais uma.
        try { await page?.close?.(); } catch {}
      }
      try { await browser?.disconnect?.(); } catch {}
      browser = null; page = null;
    },
    /**
     * Modo perfil que já gastou a ativação humana e ficou sem conexão: só uma reativação explícita
     * volta (reconectar sozinho abriria um "Permitir" atrás do outro na tela do login). O laço usa
     * isto para parar de sondar à toa, responder na hora e publicar o pedido de reativação.
     */
    /** Navegador atual (para o relogin, que lê iframes do captcha por ele). */
    navegador() { return browser; },
    precisaReativacao() {
      return Boolean(opcoes.browserWsPerfil && !opcoes.consentimentoAutomatico && tentouConsentimento && !browser);
    },
  };
};

const argumento = (argv, nome, padrao = null) => {
  const i = argv.indexOf(`--${nome}`);
  return i >= 0 && argv[i + 1] !== undefined ? argv[i + 1] : padrao;
};
const dormir = (ms) => new Promise((r) => setTimeout(r, ms));
const comTeto = (promessa, ms, reserva) => Promise.race([promessa, new Promise((r) => { setTimeout(() => r(reserva), ms).unref?.(); })]);
const gravarAtomico = async (arquivo, dados) => {
  await writeFile(`${arquivo}.tmp`, JSON.stringify(dados), { mode: 0o640 });
  await rename(`${arquivo}.tmp`, arquivo);
};

/**
 * Prepara a tela e dispara o botão Emitir. O `ajaxComplete` do jQuery guarda o desfecho do XHR em
 * `window.__mteEmissao` — é a página que faz o POST (com o token do Turnstile que só ela ganha).
 * O servidor recebe só os DÍGITOS (`raw()` do campo), e o tipo apenas troca a máscara; sem a máscara
 * certa o CPF entra truncado na de CNPJ e a tela recusa sem enviar nada (medido 2026-09-28).
 */
const scriptEmitir = (documento, tipo) => `(() => {
  const campo = $("input[name='Consulta.NrInscricao']").data('kendoMaskedTextBox');
  const lista = $('#inscricaoEmpregadorDropdownList').data('kendoDropDownList');
  if (!campo || !lista) return { pronto: false };
  window.__mteEmissao = null;
  $(document).off('ajaxComplete.mte').on('ajaxComplete.mte', (e, xhr, opcoes) => {
    if (String(opcoes.type).toUpperCase() !== 'POST') return;
    window.__mteEmissao = { status: xhr.status, corpo: xhr.responseText };
  });
  document.querySelectorAll('.k-notification').forEach((n) => n.remove());
  lista.value('${tipo}');
  campo.setOptions({ mask: '${tipo}' === '1' ? '000\\\\.000\\\\.000-00' : '00\\\\.000\\\\.000/0000-00' });
  campo.value('${documento}');
  const lido = campo.raw();
  if (lido !== '${documento}') return { pronto: true, lido };
  document.getElementById('btnConsultarInscricaoCertidao').click();
  return { pronto: true, lido };
})()`;

const LER_DESFECHO = `(() => ({
  resposta: window.__mteEmissao,
  erroTela: [...document.querySelectorAll('.k-notification, .field-validation-error, .k-invalid-msg')]
    .map((n) => n.innerText.trim()).filter(Boolean).join(' | ').slice(0, 500),
}))()`;

/** Uma emissão na aba dedicada. Teto de 60 s pelo XHR — o Turnstile invisível resolve em segundos. */
const emitir = async (page, pedido) => {
  await page.goto(ENTRADA, { timeout: 45000 });
  const caminho = new URL(page.url()).pathname;
  if (!CAMINHO_EMITIR.test(caminho)) return interpretar({ caminho });

  let preparo = { pronto: false };
  for (let i = 0; i < 20 && !preparo?.pronto; i++) {
    preparo = await page.avaliar(scriptEmitir(pedido.documento, pedido.tipo)).catch(() => ({ pronto: false }));
    if (!preparo?.pronto) await dormir(500);
  }
  if (!preparo?.pronto) return { status: 'erro', mensagem: 'A tela de emissão do MTE não carregou os campos.' };
  if (preparo.lido !== pedido.documento) return { status: 'erro', mensagem: 'O campo do MTE não aceitou o documento (máscara alterada?).' };

  let desfecho = { resposta: null, erroTela: '' };
  const limite = Date.now() + 60000;
  while (Date.now() < limite) {
    await dormir(700);
    desfecho = await page.avaliar(LER_DESFECHO).catch(() => desfecho) ?? desfecho;
    if (desfecho.resposta) break;
    // Recado de validação local aparece e nenhum XHR sai: não adianta esperar os 60 s.
    if (desfecho.erroTela && Date.now() > limite - 55000) break;
  }
  return interpretar({ caminho: new URL(await page.lerUrl()).pathname, ...desfecho });
};

/** Grava o PDF no volume compartilhado (`/dados` = storage/) e devolve caminho relativo + texto. */
const gravarPdf = async (dados, documento, pdfBase64) => {
  const bytes = Buffer.from(pdfBase64, 'base64');
  if (bytes.subarray(0, 4).toString('latin1') !== '%PDF') throw new Error('corpo não é PDF');
  const relativo = join('rpa', 'mte');
  await mkdir(join(dados, 'app', relativo), { recursive: true });
  const nome = `mte-${documento}-${Date.now()}.pdf`;
  const absoluto = join(dados, 'app', relativo, nome);
  await writeFile(absoluto, bytes, { mode: 0o640 });
  let texto = '';
  try {
    texto = execFileSync('pdftotext', ['-layout', absoluto, '-'], { encoding: 'utf8', timeout: 20000, maxBuffer: 8 * 1024 * 1024 });
  } catch { /* sem texto o Laravel devolve INDETERMINADO, com o PDF anexo */ }
  return { arquivo: join(relativo, nome), texto: texto.replace(/[ \t]+/g, ' ').trim().slice(0, 30000) };
};

export const executar = async (argv) => {
  const porta = Number(argumento(argv, 'porta'));
  const browserWsPerfil = argumento(argv, 'browser-ws-perfil');
  const renovarMs = Math.max(60, Math.min(300, Number(argumento(argv, 'renovar-s', '300')) || 300)) * 1000;
  // Modo perfil (websocket consentido) dispensa a porta: os Chromes não a expõem mais (19/11/2026).
  if (!browserWsPerfil && (!Number.isInteger(porta) || porta < 1024 || porta > 65535)) throw new Error('--porta CDP inválida');
  const dados = argumento(argv, 'dados', '/dados');
  const fila = argumento(argv, 'fila', join(dados, 'app', 'private', 'rpa', 'mte'));
  const dirEstado = argumento(argv, 'saida', '/estado/mte-atendente');
  const pedidos = join(fila, 'pedidos');
  const respostas = join(fila, 'respostas');
  for (const d of [pedidos, respostas, dirEstado]) await mkdir(d, { recursive: true });
  const { conectar } = await import('./cdp-cru.mjs');
  // Relogin único (20/11/2026): sessão EXPIRADA na sonda → certificado sob o freio, grupo `mte`.
  const { garantirSessao, reloginDoAmbiente } = await import('./govbr-garantir-sessao.mjs');
  const relogin = await reloginDoAmbiente('mte');

  let page = null;
  const conexao = criarConexaoAtendente({
    conectar, opcoes: { porta, tetoMs: 20000, browserWsPerfil, consentimentoAutomatico: process.env.RPA_CONSENTIMENTO_AUTOMATICO === '1' },
    arquivoAba: join(dirEstado, 'aba-propria.json'),
    registrarAbas: resumo => gravarAtomico(join(dirEstado, 'abas-resumo.json'), {
      ts: new Date().toISOString(), ...resumo,
    }),
  });
  let sessao = 'DESCONHECIDA';
  let atendidos = 0;
  let ultimoBatimento = 0;
  let ultimaSonda = 0;
  let ultimaSondaOk = null, detalheSonda = null, prazoAnterior = null, renovacoesObservadas = 0;

  let avisouReativacao = false;
  const MSG_REATIVAR = 'O atendente do MTE precisa ser reativado: a conexão com o Chrome do login caiu e só uma nova ativação humana a refaz.';

  for (;;) {
    if (Date.now() - ultimoBatimento > 30000) {
      // `reativacao_pendente`: SEM_CONEXAO sozinho não distingue "Chrome fora" de "precisa de alguém
      // reativar o atendente"; o painel de sessões lê este sinal.
      const batimento = { ts: new Date().toISOString(), sessao, atendidos, reativacao_pendente: conexao.precisaReativacao() };
      Object.assign(batimento, { ultima_sonda: ultimaSonda ? new Date(ultimaSonda).toISOString() : null,
        ultima_sonda_ok: ultimaSondaOk, motivo_sonda: detalheSonda?.motivo ?? null,
        renovacoes_observadas: renovacoesObservadas });
      await gravarAtomico(join(dirEstado, 'status.json'), batimento).catch(() => undefined);
      // Cópia na fila: é por ela que o Laravel sabe se há atendente vivo antes de deixar pedido.
      await gravarAtomico(join(fila, 'status.json'), batimento).catch(() => undefined);
      ultimoBatimento = Date.now();
    }

    const nomes = (await readdir(pedidos).catch(() => [])).filter((n) => n.endsWith('.json')).sort();
    if (nomes.length === 0) {
      // Sessão expirada: o Laravel para de mandar pedido (`atendenteVivo()` = falso), então ninguém
      // mais emitiria e o estado nunca voltaria a VIVA depois do relogin. Sonda a tela a cada 60 s,
      // SEM emitir — só confere se `/Certidao/Emitir` abre logado. Sessão VIVA também é visitada,
      // no ritmo do keep-alive (`deveSondar`), para o prazo deslizante não vencer ocioso.
      if (conexao.precisaReativacao()) {
        // Sondar não adianta: nenhuma tentativa reconecta sem o humano. Avisa uma vez e espera.
        if (!avisouReativacao) {
          console.log(`[mte] ${new Date().toISOString()} ${MSG_REATIVAR}`);
          avisouReativacao = true;
          ultimoBatimento = 0;
        }
        sessao = sessaoAposFalhaDeConexao();
      } else if (deveSondar({ sessao, agora: Date.now(), ultimaSonda, renovarMs })) {
        ultimaSonda = Date.now();
        try {
          page = await conexao.pagina();
          if (browserWsPerfil) {
            detalheSonda = await sondarSessaoMte(page);
          } else {
            // Transporte por porta legado não aguarda Promise de Runtime.evaluate.
            await page.goto(ENTRADA, { timeout: 45000 });
            detalheSonda = { sessao: CAMINHO_EMITIR.test(new URL(page.url()).pathname) ? 'VIVA' : 'EXPIRADA', motivo: 'SONDA_LEGADA' };
          }
          sessao = detalheSonda.sessao;
          // Deslogado, o `/Certidao/Emitir` responde 302 → a sonda lê REDIRECIONAMENTO, não EXPIRADA
          // (medido 20/11/2026 com logout de propósito). O `garantirSessao` confere antes de gastar.
          if ((sessao === 'EXPIRADA' || ['REDIRECIONAMENTO', 'FORA_DA_ORIGEM'].includes(detalheSonda.motivo)) && relogin) {
            const { ALVOS } = await import('./govbr-encadear.mjs');
            const g = await garantirSessao(page, { alvo: ALVOS.mte, relogin, nav: conexao.navegador() ?? page, rotulo: 'MTE eProcesso' });
            console.log(`[mte] ${new Date().toISOString()} relogin ${JSON.stringify(g)}`);
            if (g.ok) { detalheSonda = { sessao: 'VIVA', motivo: 'RELOGADA' }; sessao = 'VIVA'; }
            // Falhou: não deixar a aba parada no gov.br (a sonda leria FORA_DA_ORIGEM para sempre).
            else await page.goto(ENTRADA, { timeout: 30000 }).catch(() => undefined);
          }
          if (sessao === 'VIVA') {
            ultimaSondaOk = new Date().toISOString();
            if (Number.isSafeInteger(detalheSonda.prazoBruto)) {
              if (prazoAnterior !== null && detalheSonda.prazoBruto > prazoAnterior) renovacoesObservadas++;
              prazoAnterior = detalheSonda.prazoBruto;
            }
          }
          ultimoBatimento = 0; // publica o estado novo já
        } catch {
          await conexao.falha();
          page = null;
          sessao = sessaoAposFalhaDeConexao();
          detalheSonda = { sessao, motivo: 'FALHA_CDP' };
          ultimoBatimento = 0;
        }
        await appendFile(join(dirEstado, 'manutencao.jsonl'), JSON.stringify({
          ts: new Date().toISOString(), ...detalheSonda, duracao_ms: Date.now() - ultimaSonda,
          renovacoes_observadas: renovacoesObservadas,
        }) + '\n', { mode: 0o640 }).catch(() => console.error('[mte] falha ao persistir diagnóstico de manutenção'));
      }
      await dormir(500);
      continue;
    }

    for (const nome of nomes) {
      const arquivo = join(pedidos, nome);
      const emAtendimento = `${arquivo}.atendendo`;
      try { await rename(arquivo, emAtendimento); } catch { continue; }

      let bruto = null;
      try { bruto = JSON.parse(await readFile(emAtendimento, 'utf8')); } catch { /* pedido ilegível */ }
      const pedido = validarPedido(bruto);
      const id = pedido.id ?? String(bruto?.id ?? nome.replace(/\.json$/, '')).replace(/[^A-Za-z0-9-]/g, '');

      // Pedido velho: o Laravel já desistiu de esperar. Não emite por ninguém.
      const idade = Date.now() - ((await stat(emAtendimento).catch(() => null))?.mtimeMs ?? Date.now());
      let resultado;
      if (pedido.erro) {
        resultado = { status: 'erro', mensagem: pedido.erro };
      } else if (idade > 120000) {
        resultado = { status: 'erro', mensagem: 'pedido expirado antes do atendimento' };
      } else if (conexao.precisaReativacao()) {
        // Responde na hora, com o motivo certo, em vez de tentar uma conexão que não vai vir.
        resultado = { status: 'erro', mensagem: MSG_REATIVAR };
        sessao = sessaoAposFalhaDeConexao();
      } else {
        let semConexao = false;
        try {
          page = await conexao.pagina();
          resultado = await comTeto(emitir(page, pedido), 120000, { status: 'erro', mensagem: 'emissão travou' });
          if (resultado.status === 'sucesso') {
            const { arquivo: pdf, texto } = await gravarPdf(dados, pedido.documento, resultado.pdfBase64);
            resultado = { status: 'sucesso', arquivo: pdf, texto, mensagem: null };
          }
        } catch (e) {
          resultado = { status: 'erro', mensagem: `Chrome do login indisponível (${String(e.message).slice(0, 80)})` };
          // Preservar conexão/aba em erro de navegação; não gerar novos consentimentos.
          await conexao.falha();
          page = null;
          semConexao = true;
        }
        sessao = semConexao ? sessaoAposFalhaDeConexao()
          : (resultado.status === 'sessao_expirada' ? 'EXPIRADA' : (resultado.status === 'erro' ? sessao : 'VIVA'));
        if (semConexao) ultimoBatimento = 0;
        atendidos += 1;
      }

      delete resultado.pdfBase64;
      if (id) await gravarAtomico(join(respostas, `${id}.json`), { id, ...resultado, consultado_em: new Date().toISOString() }).catch(() => undefined);
      await rm(emAtendimento, { force: true });
      console.log(`[mte] ${new Date().toISOString()} ${pedido.tipo === '1' ? 'CPF' : 'CNPJ'} → ${resultado.status}`);
    }
  }
};

// Flag PRÓPRIA: o teste importa este módulo e não pode entrar no laço.
if (process.argv.includes('--atender')) {
  executar(process.argv).catch((e) => { console.error(`[mte] parou: ${e.message}`); process.exit(1); });
}
