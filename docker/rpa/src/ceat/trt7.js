/**
 * CEAT do TRT7 (CE) — "Certidão de Ações Trabalhistas nos Processos Físicos" (SPT-1/SPT-2).
 *
 * Medido em 2026-09-29: o front (`servicos.trt7.jus.br/processos_fisicos`, Angular) devolve o mesmo
 * `index` para toda URL fora do navegador, mas a API que ele chama é pública, SEM captcha, e
 * responde ao nosso IPv4 direto:
 *   GET https://api-servicos.trt7.jus.br/api/processos-fisicos/certidao/acoes-trabalhistas
 *       ?cpfCnpj=<só dígitos>[&nome=…]  → PDF (negativa 14 KB em <1 s; BB 760 KB em 16 s)
 * Mora no nó `rpa-ceat` só pelo `pdftotext`: a positiva usa fonte com glifos que o extrator PHP
 * da casa não decodifica (a frase do veredito vira `????`).
 */
import { CODIGO, FalhaRpa } from '../erros.js';
import { dormir, guardarPdf } from './comum.js';

const API = 'https://api-servicos.trt7.jus.br/api/processos-fisicos/certidao/acoes-trabalhistas';

export const emitirTrt7 = async ({ documento }) => {
  const t0 = Date.now();
  let ultimo = null;
  for (let tentativa = 0; tentativa < 2; tentativa++) {
    try {
      const r = await fetch(`${API}?cpfCnpj=${documento}`, {
        headers: { Origin: 'https://servicos.trt7.jus.br', Referer: 'https://servicos.trt7.jus.br/', Accept: 'application/pdf, */*' },
        signal: AbortSignal.timeout(150000),
      });
      const bytes = Buffer.from(await r.arrayBuffer());
      if (r.ok && bytes.subarray(0, 4).toString('latin1') === '%PDF') {
        return { estado: 'SUCESSO', ...guardarPdf(bytes, 7, documento), ms: Date.now() - t0, vouchers: 0 };
      }
      const msg = bytes.toString('utf8').replace(/\s+/g, ' ').slice(0, 200);
      // 4xx com mensagem = a origem recusou o documento (desfecho, não defeito).
      if (r.status >= 400 && r.status < 500 && /cpf|cnpj|inv[aá]lid/i.test(msg)) {
        return { estado: 'SUCESSO', documento_recusado: true, mensagem: msg, ms: Date.now() - t0, vouchers: 0 };
      }
      ultimo = new FalhaRpa(CODIGO.FONTE_EM_MANUTENCAO, `O TRT7 não emitiu (HTTP ${r.status}): ${msg}`, { recuperavel: true });
    } catch (e) {
      ultimo = e instanceof FalhaRpa ? e : new FalhaRpa(CODIGO.TIMEOUT, `O TRT7 não respondeu: ${e.message}`, { recuperavel: true });
    }
    await dormir(2000);
  }
  throw ultimo;
};
