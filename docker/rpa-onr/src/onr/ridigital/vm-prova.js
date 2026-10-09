import { execFile } from 'node:child_process';
import { promisify } from 'node:util';

export const ehPdfVm = bytes => Buffer.isBuffer(bytes) && bytes.subarray(0, 5).toString() === '%PDF-';
export const provaVm = texto => ({
  achado: /SOLICITADO\s+POR\s*:/i.test(texto) || /Visualiza[çc][ãa]o\s+disponibilizada\s+pelo\s+RI\s+Digital/i.test(texto),
  tipo: 'carimbo_visualizacao', codigo: null,
});
export async function textoVm(arquivo) {
  try {
    return (await promisify(execFile)('pdftotext', ['-q', arquivo, '-'], { timeout: 20000, maxBuffer: 20 * 1024 * 1024 })).stdout;
  } catch { return ''; }
}
