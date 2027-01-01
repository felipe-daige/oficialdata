import { CODIGO, FalhaRpa } from '../erros.js';

const dorme = (ms) => new Promise((r) => { setTimeout(r, ms); });

/**
 * Tela "Características da Certidão de Distribuição de Feitos Cíveis" (`/emissao-complemento`).
 * Só a cível do tipo 1 passa por ela, para CPF e CNPJ, e é ela que dispara a emissão.
 *
 * O PDF não imprime estas escolhas. Por isso cada uma é marcada e conferida: processos em que a
 * pessoa é ré, sem arquivados e sem segredo de justiça. Valores lidos do site em 31/12/2026:
 * Réu = 1, Autor = 2, Ambos = 3.
 */
export const ESCOLHAS = ['tpParticipacaoReu', 'incluirProcessosNao', 'incluirSegredoNao'];
export const ESCOPO = { tpParticipacao: 1, arquivado: false, segredo: false };

const marcada = (page, id) => page.evaluate((i) => document.getElementById(i)?.checked === true, id);

/** Marca e confere as três escolhas e devolve o botão, sem clicar nele. */
export const responderComplemento = async (page, { esperaMs = 30000 } = {}) => {
  const limite = Date.now() + esperaMs;
  let tela = null;

  while (!tela && Date.now() < limite) {
    tela = await page.evaluate((ids) => {
      const aviso = [...document.querySelectorAll('.duplicidade-dialog')]
        .some((e) => e.getClientRects().length);
      if (aviso) { return 'duplicidade'; }

      return ids.every((id) => document.getElementById(id)) ? 'complemento' : null;
    }, ESCOLHAS);
    if (!tela) { await dorme(500); }
  }

  if (tela === 'duplicidade') {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'o TJPA já tem uma solicitação em andamento para este documento');
  }
  if (!tela) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o TJPA não abriu a tela de características da certidão cível');
  }

  for (const id of ESCOLHAS) {
    if (!await marcada(page, id)) {
      await page.click(`label[for="${id}"]`);
      await dorme(300);
    }
    if (!await marcada(page, id)) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `o TJPA não confirmou a opção ${id}`);
    }
  }

  const alvo = await page.evaluateHandle(() => [...document.querySelectorAll('button')]
    .find((b) => /gerar certid/i.test(b.textContent || '') && !b.disabled && b.getClientRects().length) ?? null);
  const botao = alvo.asElement();
  if (!botao) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o botão Gerar Certidão não está disponível no TJPA');
  }

  return botao;
};

/** O pedido que saiu do navegador tem de ser o que foi marcado. */
export const escopoConfere = (pedido) => Object.entries(ESCOPO)
  .every(([campo, valor]) => pedido?.[campo] === valor);
