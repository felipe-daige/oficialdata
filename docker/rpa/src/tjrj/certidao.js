/**
 * TJRJ — certidão judicial pelo CJE, dirigida no NAVEGADOR.
 *
 * Contrato medido: `docs/provedores/tjrj/cje-no-navegador.md` (as 6 telas, 03/11/2026).
 *
 * 🔴 **Por que o CJE saiu do HTTP puro.** O `TjrjCertidoesProvider` montava a sessão num
 * `CookieJar`, comprava um token de hCaptcha e postava. Em 03/11/2026 CapSolver e 2Captcha
 * tiraram o hCaptcha do catálogo, e não existe meio-termo: **não dá para resolver no navegador e
 * postar pelo PHP**, porque o token é amarrado à sessão de quem o produziu — é o `ERL0033800` que
 * o gov.br já nos ensinou. Ou o fluxo inteiro vem para a aba, ou não vem.
 *
 * 🟢 O hCaptcha do CJE tem o MESMO formato do TJPA, então o driver comum
 * (`../hcaptcha-canvas.js`) serve sem alteração, com a detecção de forma incluída.
 *
 * As chamadas, com a aba viva entre elas:
 * `abrir` → (`desafio` → `desafio/responder`)* → `protocolar`.
 */
import { randomUUID } from 'node:crypto';

import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';
import {
  armarCaixa,
  estadoToken,
  girarAteTratavel,
  lerRodada,
  quadroDesafio,
  recarregarDesafio,
  responderDesafio,
} from '../hcaptcha-canvas.js';
import { abrirChromeHonesto } from '../navegador-honesto.js';
import { config } from '../config.js';
import { log } from '../log.js';

const BASE = () => (config.tjrj?.portal ?? 'https://www3.tjrj.jus.br/CJE').replace(/\/$/, '');
const TETO_MS = 8 * 60 * 1000;
const MAXIMO_SESSOES = 2;

const sessoes = new Map();
const dorme = (ms) => new Promise((r) => setTimeout(r, ms));

const pegar = (id) => {
  const s = sessoes.get(id);

  if (!s) {
    throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'sessão do CJE inexistente ou já vencida — abra outra', { recuperavel: true });
  }

  s.expiraEm = Date.now() + TETO_MS;

  return s;
};

/**
 * 🔴 O avanço do CJE é `input[type=button]` com `onclick="validar()"`: o `textContent` é VAZIO e
 * o rótulo mora no `value`. Procurar `button` por texto não acha nada, e o sintoma é "a tela não
 * avança", sem erro nenhum.
 */
const avancar = async (page, { rotulo = /continuar|avan[çc]ar|prosseguir/i } = {}) => {
  const achou = await page.evaluate((fonte) => {
    const re = new RegExp(fonte, 'i');
    const b = [...document.querySelectorAll('input[type=button],input[type=submit],button,a')]
      .find((x) => re.test(String(x.value ?? '') + ' ' + String(x.textContent ?? '')));

    if (!b) { return null; }

    b.click();

    return String(b.value || b.textContent || '').trim().slice(0, 30);
  }, rotulo.source);

  if (achou === null) {
    const havia = await page.evaluate(() => [...document.querySelectorAll('input[type=button],input[type=submit],button')]
      .map((b) => String(b.value || b.textContent || '').trim()).filter(Boolean).join(' · '));

    throw new FalhaRpa(
      CODIGO.SELETOR_AUSENTE,
      `não achei o avanço nesta tela do CJE (havia: ${havia || 'nenhum'})`,
      { recuperavel: true },
    );
  }

  return achou;
};

/** O aviso de validação que o assistente devolve ao recusar uma tela — serve de diagnóstico. */
const criticas = (page) => page.evaluate(() => [...document.querySelectorAll('.field-validation-error, .validation-summary-errors, .text-danger, .erro')]
  .map((e) => (e.textContent || '').trim())
  .filter(Boolean)
  .slice(0, 6));

const emTela = async (page, re) => re.test(await page.content().catch(() => ''));

/* ------------------------------------------------------------------ abrir: telas 1 a 5 */

export const abrirSessaoTjrj = async ({
  competencia = 'CV',
  capital = false,
  comarcaPorta = '',
  requerente = {},
  requerido = {},
  finalidade = '',
  complemento = '',
  comarcaId = '',
}) => {
  const doc = String(requerente.documento ?? '').replace(/\D/g, '');

  if (doc === '') {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'documento do requerente é obrigatório');
  }

  if (sessoes.size >= MAXIMO_SESSOES) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `já há ${sessoes.size} sessões do CJE abertas (teto ${MAXIMO_SESSOES})`, { recuperavel: true });
  }

  const id = randomUUID();
  const { navegador, fechar } = await abrirChromeHonesto(`tjrj-${id.slice(0, 8)}`);

  try {
    const page = (await navegador.pages())[0] ?? await navegador.newPage();
    page.setDefaultTimeout(45000);
    page.setDefaultNavigationTimeout(45000);

    // 🔴 Trava de ato, na porta do navegador: o protocolo é `POST /validaresumo`, e enquanto a
    // sessão não for explicitamente autorizada a protocolar, ele morre aqui. Guarda em
    // profundidade — a trava de configuração vem depois, em `protocolarSessaoTjrj`.
    await page.setRequestInterception(true);
    page.on('request', (req) => {
      const alvo = /validaresumo/i.test(req.url());

      if (alvo && !page.__tjrjAutorizado) {
        log.aviso('tjrj: POST de protocolo abortado — sessão não autorizada a protocolar');
        req.abort();

        return;
      }

      req.continue();
    });

    // 🔴 O assistente guarda estado na SESSÃO: começar por uma tela do meio cai em `erro.aspx`.
    await page.goto(`${BASE()}/certidao/judicial/solicitar`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    await dorme(1500);

    if (capital) {
      if (comarcaPorta === '') {
        throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'o ramo da Capital exige a comarca da porta');
      }

      await page.goto(`${BASE()}/certidao/judicial/solicitarCapital?comarca=${encodeURIComponent(comarcaPorta)}`,
        { waitUntil: 'domcontentloaded', timeout: 45000 });
      await dorme(1500);
    } else {
      const foi = await page.evaluate(() => {
        const a = [...document.querySelectorAll('a')].find((x) => /busca por modelos|compet/i.test(x.textContent || ''));

        if (!a) { return false; }

        a.click();

        return true;
      });

      if (!foi) {
        throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o CJE não ofereceu a busca por competências', { recuperavel: true });
      }

      await dorme(2500);
    }

    // ── tela 2: competência. 🔴 O rádio NÃO tem texto: a competência é o `value`.
    const marcou = await page.evaluate((v) => {
      const r = document.querySelector(`input[type=radio][name="TipoModelo"][value="${v}"]`);

      if (!r) { return false; }

      r.click();

      return r.checked;
    }, competencia);

    if (!marcou) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `a competência "${competencia}" não está na tela do CJE`);
    }

    await dorme(600);
    await avancar(page);
    await dorme(2500);

    // ── tela 3: requerente. `ImpReq` copia nome e documento para a pesquisa.
    const pf = String(requerente.tipoPessoa ?? 'PJ').toUpperCase() === 'PF';
    const preencheu = await page.evaluate((d) => {
      const set = (nome, valor) => {
        const n = document.querySelector(`input[name="${nome}"],textarea[name="${nome}"]`);

        if (!n) { return false; }

        n.focus();
        n.value = valor;
        n.dispatchEvent(new Event('input', { bubbles: true }));
        n.dispatchEvent(new Event('change', { bubbles: true }));

        return true;
      };

      document.querySelector(`input[type=radio][name="TipoPessoa"][value="${d.pf ? 'F' : 'J'}"]`)?.click();

      const imp = document.querySelector('input[type=checkbox][name="ImpReq"]');

      if (imp && !imp.checked) { imp.click(); }

      return {
        nome: set('Nome', d.nome),
        documento: set('Documento', d.documento),
        email: set('Email', d.email),
        telefone: set('Telefone', d.telefone),
        impReq: Boolean(imp?.checked),
      };
    }, {
      pf,
      nome: String(requerente.nome ?? ''),
      documento: String(requerente.documento ?? ''),
      email: String(requerente.email ?? ''),
      telefone: String(requerente.telefone ?? ''),
    });

    if (!preencheu.nome || !preencheu.documento) {
      throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'a tela do requerente do CJE não trouxe os campos esperados', { recuperavel: true });
    }

    await dorme(600);
    await avancar(page);
    await dorme(3000);

    // ── tela 4: requerido.
    // 🔴 Duas armadilhas medidas: o `ImpReq` NÃO copia o tipo de pessoa (a tela nasce em Física
    // com um CNPJ e o assistente responde "CPF ou CNPJ inválido"), e mãe e pai são OBRIGATÓRIOS
    // salvo marcar "Não é possível informar" — para PJ, marcar é o caminho normal.
    const ajustou = await page.evaluate((d) => {
      const feito = {};
      const atual = (document.querySelector('input[name="Documento"]')?.value ?? '').replace(/\D/g, '');
      const ehPj = atual.length === 14;
      const alvo = document.querySelector(`input[type=radio][name="TipoPessoa"][value="${ehPj ? 'J' : 'F'}"]`);

      if (alvo && !alvo.checked) { alvo.click(); feito.tipoPessoa = ehPj ? 'J' : 'F'; }

      const texto = (nome, valor) => {
        const n = document.querySelector(`input[name="${nome}"]`);

        if (!n || valor === '') { return false; }

        n.focus();
        n.value = valor;
        n.dispatchEvent(new Event('input', { bubbles: true }));
        n.dispatchEvent(new Event('change', { bubbles: true }));

        return true;
      };

      if (!ehPj) {
        feito.nascimento = texto('DataNascimento', d.dataNascimento);
        feito.mae = texto('NomeMae', d.nomeMae);
        feito.pai = texto('NomePai', d.nomePai);
      }

      for (const [campo, indicador] of [['NomeMae', 'IndMaeNPI'], ['NomePai', 'IndPaiNPI']]) {
        const preenchido = (document.querySelector(`input[name="${campo}"]`)?.value ?? '').trim() !== '';
        const c = document.querySelector(`input[type=checkbox][name="${indicador}"]`);

        if (c && !preenchido && !c.checked) { c.click(); feito[indicador] = true; }
        if (c && preenchido && c.checked) { c.click(); }
      }

      return feito;
    }, {
      dataNascimento: String(requerido.dataNascimento ?? ''),
      nomeMae: String(requerido.nomeMae ?? ''),
      nomePai: String(requerido.nomePai ?? ''),
    });

    log.info('tjrj: tela do requerido ajustada', ajustou);
    await dorme(600);
    await avancar(page);
    await dorme(3000);

    const recusou = await criticas(page);

    if (recusou.length > 0 && await emTela(page, /cadastrarequerido|Dados para Pesquisa/i)) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `o CJE recusou os dados do consultado: ${recusou.join(' · ')}`);
    }

    // ── tela 5: finalidade.
    // 🔴 O placeholder dos `select` tem `value="0"`, não vazio: testar por valor ausente dá a tela
    // por preenchida e a corrida fica em círculo no `validafinalidade`.
    const escolheu = await page.evaluate((d) => {
      const feito = {};
      const opcao = (nome, desejado) => {
        const s = document.querySelector(`select[name="${nome}"]`);

        if (!s) { return null; }

        const alvo = desejado !== ''
          ? [...s.options].find((o) => o.value === String(desejado))
          : [...s.options].find((o) => o.value !== '' && o.value !== '0');

        if (!alvo) { return null; }

        s.value = alvo.value;
        s.dispatchEvent(new Event('change', { bubbles: true }));

        return `${alvo.value}=${alvo.textContent.trim().slice(0, 30)}`;
      };

      feito.finalidade = opcao('FinalidadeCombo', d.finalidade);

      if (document.querySelector('select[name="Comarca"]')) {
        feito.comarca = opcao('Comarca', d.comarcaId);
      }

      const comp = document.querySelector('textarea[name="CompFinalidade"],input[name="CompFinalidade"]');

      if (comp) {
        comp.focus();
        comp.value = d.complemento;
        comp.dispatchEvent(new Event('input', { bubbles: true }));
        comp.dispatchEvent(new Event('change', { bubbles: true }));
        feito.complemento = d.complemento;
      }

      return feito;
    }, { finalidade: String(finalidade), comarcaId: String(comarcaId), complemento: String(complemento || 'Auditoria') });

    if (escolheu.finalidade === null) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `a finalidade "${finalidade}" não está na lista do CJE`);
    }

    log.info('tjrj: finalidade escolhida', escolheu);
    await dorme(600);
    await avancar(page);
    await dorme(3500);

    // ── tela 6: resumo, com o hCaptcha.
    if (!await emTela(page, /hcaptcha|data-sitekey/i)) {
      const c = await criticas(page);

      throw new FalhaRpa(
        CODIGO.FORMA_INESPERADA,
        `o CJE não chegou ao resumo${c.length ? ': '.concat(c.join(' · ')) : ` (ficou em ${page.url()})`}`,
        { recuperavel: true },
      );
    }

    await armarCaixa(page);

    sessoes.set(id, { navegador, page, fechar, expiraEm: Date.now() + TETO_MS, rodadas: 0, escolheu, competencia });
    log.info('tjrj: sessão do CJE aberta no resumo', { sessao: id, competencia });

    return { estado: ESTADO.SUCESSO, sessao: id, url: page.url(), escolhas: escolheu, expiraEmMs: TETO_MS };
  } catch (e) {
    try { navegador.disconnect(); } catch { /* já solto */ }
    await fechar();

    throw e;
  }
};

/* ------------------------------------------------------------------ captcha */

export const desafioSessaoTjrj = async ({ sessao }) => {
  const s = pegar(sessao);
  const t = await estadoToken(s.page);

  if (t.estado !== 'pendente') {
    return { estado: ESTADO.SUCESSO, pronto: true, rodadas: s.rodadas };
  }

  const frame = quadroDesafio(s.page);

  if (!frame) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o desafio do hCaptcha não está aberto', { recuperavel: true });
  }

  const { texto, maxCliques, giros } = await girarAteTratavel(s.page, frame);

  let img;

  try {
    img = await lerRodada(s.page, frame);
  } catch (e) {
    const t2 = await estadoToken(s.page);

    if (t2.estado !== 'pendente') { return { estado: ESTADO.SUCESSO, pronto: true, rodadas: s.rodadas }; }

    if (await recarregarDesafio(s.page, frame)) { img = await lerRodada(s.page, frame); } else { throw e; }
  }

  s.desafio = { ...img, enunciado: texto };

  return {
    estado: ESTADO.SUCESSO,
    pronto: false,
    forma: img.forma,
    enunciado: texto,
    imagem: img.imagem,
    referencia: img.referencia ?? null,
    linhas: img.linhas ?? null,
    colunas: img.colunas ?? null,
    maxCliques,
    animado: img.animado ?? false,
    girosGratuitos: giros,
    rodadas: s.rodadas,
  };
};

export const responderDesafioSessaoTjrj = async ({ sessao, resposta }) => {
  const s = pegar(sessao);

  if (!s.desafio) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'não há rodada aberta nesta sessão — peça o desafio antes');
  }

  const frame = quadroDesafio(s.page);

  if (!frame) {
    const t = await estadoToken(s.page);

    if (t.estado !== 'pendente') { return { estado: ESTADO.SUCESSO, desfecho: 'TOKEN', rodadas: s.rodadas }; }

    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o desafio fechou e não deixou token', { recuperavel: true });
  }

  s.rodadas += 1;
  const r = await responderDesafio(s.page, frame, s.desafio, resposta);
  s.desafio = null;

  return { estado: ESTADO.SUCESSO, desfecho: r.estado, rodadas: s.rodadas };
};

/* ------------------------------------------------------------------ o ATO */

/** Número do requerimento, no formato `2026.6932155.102-1`. */
const NUMERO = /\b\d{4}\.\d{6,8}\.\d{3}-\d\b/;

/**
 * 🔴 **PROTOCOLA.** Requerimento real no tribunal, em nome do requerente.
 *
 * Duas travas, de propósito: a de configuração (`RPA_TJRJ_PERMITIR_PROTOCOLO`, desligada por
 * padrão) e a do navegador, que aborta o `POST /validaresumo` até esta função liberá-lo.
 *
 * ⚠️ A origem tem teto de **10 requerimentos por dia por REQUERENTE** — é o que torna "o
 * requerente é o próprio consultado" uma decisão de produto, e não um detalhe de preenchimento.
 * Quem cuida disso é o Laravel, que conhece o alvo; o robô não conta nada.
 */
export const protocolarSessaoTjrj = async ({ sessao }) => {
  const s = pegar(sessao);

  if (!config.tjrj?.permitirProtocolo) {
    throw new FalhaRpa(CODIGO.FONTE_EM_MANUTENCAO, 'protocolo no CJE está desligado por configuração (RPA_TJRJ_PERMITIR_PROTOCOLO)');
  }

  const t = await estadoToken(s.page);

  if (t.estado === 'pendente') {
    throw new FalhaRpa(CODIGO.CAPTCHA_RECUSADO, 'o hCaptcha ainda não liberou — nada será protocolado', { recuperavel: true });
  }

  s.page.__tjrjAutorizado = true;

  try {
    const botao = await avancar(s.page, { rotulo: /confirmar|finalizar|solicitar|enviar|continuar/i });
    log.aviso('tjrj: PROTOCOLO disparado no CJE', { sessao, botao, competencia: s.competencia });

    const limite = Date.now() + 90000;
    let numero = null;
    let texto = '';

    while (Date.now() < limite && numero === null) {
      await dorme(2000);
      texto = await s.page.evaluate(() => document.body?.innerText ?? '').catch(() => '');
      numero = texto.match(NUMERO)?.[0] ?? null;
    }

    if (numero === null) {
      const c = await criticas(s.page);

      throw new FalhaRpa(
        CODIGO.FORMA_INESPERADA,
        `o CJE não devolveu o número do requerimento${c.length ? ': '.concat(c.join(' · ')) : ''}`,
        { recuperavel: true },
      );
    }

    log.aviso('tjrj: requerimento PROTOCOLADO', { sessao, numero });

    return {
      estado: ESTADO.SUCESSO,
      numeroRequerimento: numero,
      competencia: s.competencia,
      escolhas: s.escolheu,
      rodadasCaptcha: s.rodadas,
      tela: texto.replace(/\n{2,}/g, '\n').slice(0, 800),
    };
  } finally {
    // Reatar a trava: a aba pode ser reaproveitada, e autorização é por ATO, não por sessão.
    s.page.__tjrjAutorizado = false;
  }
};

/* ------------------------------------------------------------------ higiene */

export const descartarSessaoTjrj = async (id, motivo = 'pedido') => {
  const s = sessoes.get(id);

  if (!s) { return; }

  sessoes.delete(id);

  try { s.navegador.disconnect(); } catch { /* já solto */ }

  await s.fechar().catch(() => null);
  log.info('tjrj: sessão descartada', { sessao: id, motivo });
};

export const varrerSessoesTjrj = async () => {
  const agora = Date.now();

  for (const [id, s] of sessoes) {
    if (s.expiraEm <= agora) { await descartarSessaoTjrj(id, 'teto de espera estourou'); }
  }
};

export const sessoesTjrjEstado = () => ({
  abertas: sessoes.size,
  teto: MAXIMO_SESSOES,
  permitirProtocolo: Boolean(config.tjrj?.permitirProtocolo),
});
