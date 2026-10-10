import { execFile } from 'node:child_process';
import { promisify } from 'node:util';

const exec = promisify(execFile);

/**
 * Prova de que o arquivo baixado é o DOCUMENTO e não um papel qualquer do mesmo pedido.
 *
 * Um pedido de certidão deixa mais de um anexo na tela (o pedido #85 tem dois: o recibo do cartório,
 * `52444573`, e a certidão, `52444574`), e a ordem deles não decide nada — quem decide é o conteúdo.
 * Por isso a prova roda AQUI, no nó, sobre o texto do PDF que acabou de ser baixado: o Laravel recebe
 * o veredito junto com o arquivo e não precisa abrir o PDF para escolher.
 *
 * Só a CERTIDÃO DE INTEIRO TEOR prova por este módulo. A visualização de matrícula tem robô e prova
 * próprios; aqui qualquer outro serviço volta "desconhecido".
 */

/** Igual a `RegistradoresCertidaoFonte::REGEX_VALIDADOR` — mudou lá, muda aqui. */
export const VALIDADOR_ONR = /assinador-web\.onr\.org\.br\/docs\/([A-Z0-9]{4,6}(?:-[A-Z0-9]{4,6}){2,4})/i;

/** O papel que já vimos no lugar da certidão: diz POR QUE não é, para o aviso à equipe. */
const RECIBO_CARTORIO = /Pedido\s+de\s+Certid[ãa]o/i;

const semProva = (tipo) => ({ achado: false, tipo, codigo: null });

export const provaDoTexto = (servico, texto) => {
  if (servico !== 'certidao') return semProva('desconhecido');

  const t = String(texto ?? '');
  const m = t.match(VALIDADOR_ONR);
  // A prova vem antes da classificação: uma certidão que cite "Pedido de Certidão" não vira recibo.
  if (m) return { achado: true, tipo: 'validador_onr', codigo: m[1].toUpperCase() };

  return semProva(RECIBO_CARTORIO.test(t) ? 'recibo_cartorio' : 'desconhecido');
};

export const ehPdf = (bytes) => Buffer.isBuffer(bytes) && bytes.subarray(0, 5).toString('latin1') === '%PDF-';

/** Texto LEGÍVEL do PDF (é só assim que o validador sai). Falha vira '' — e '' não prova nada. */
export const textoDoPdf = async (caminho) => {
  try {
    const { stdout } = await exec('pdftotext', ['-q', caminho, '-'], { timeout: 20000, maxBuffer: 20 * 1024 * 1024 });
    return stdout;
  } catch {
    return '';
  }
};
