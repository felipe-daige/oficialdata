/**
 * Leituras puras da certidão de IPTU de SP (sem navegador), testadas em `testes/sp-iptu.test.js`.
 * Ficam fora de `certidao.js` para o teste não arrastar o puppeteer.
 */
import { CODIGO, FalhaRpa } from '../erros.js';

/** O campo do SQL recebe só os 11 dígitos e põe a máscara sozinho (medido em 27/11/2026). */
export const sqlDigitos = (sql) => {
  const digitos = String(sql ?? '').replace(/\D/g, '');
  if (digitos.length !== 11) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'O SQL do imóvel tem 11 dígitos (setor, quadra, lote e dígito).');
  }
  return digitos;
};

/**
 * Diálogo `alert()` que o formulário abre depois do Emitir. O do captcha errado é recuperável na
 * mesma aba (a página volta com imagem nova); qualquer outro vai cru para o Laravel decidir.
 */
export const classificarDialogo = (mensagem) =>
  /c[óo]digo da imagem inv[áa]lido/i.test(String(mensagem ?? '')) ? 'CAPTCHA_FORM' : 'OUTRO';

/**
 * O Laravel manda `prazo` (epoch em ms) até quando ainda espera a resposta. Pedido que ficou na
 * fila serial do robô além disso não deve abrir Chrome nem responder captcha: ninguém vai ler o
 * resultado, e a aba aberta ocuparia a única vaga de SP.
 */
export const prazoVencido = (prazo, agora = Date.now()) => {
  const limite = Number(prazo);
  return Number.isFinite(limite) && limite > 0 && agora > limite;
};

/** Trecho curto da tela para o erro e o log, quando o desfecho não é reconhecido. */
export const resumoTela = (texto, limite = 300) => String(texto ?? '').replace(/\s+/g, ' ').trim().slice(0, limite);
