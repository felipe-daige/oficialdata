import { createHash } from 'node:crypto';
import { mkdir, writeFile, rename } from 'node:fs/promises';
import { CODIGO, ESTADO, FalhaRpa } from '../../erros.js';
import { caiuNoLogin } from './paginas.js';
import { listarVm, detalheVm } from './vm.js';
import { ehPdfVm, provaVm, textoVm } from './vm-prova.js';
import { prazoVm } from './vm-prazo.js';

/** Só abre ação de um pedido que a sessão atual listou; nunca Doc. Fiscais. */
export const documentoVm = (page, pedido) => prazoVm(() => baixarVm(page, pedido), 210000);

async function baixarVm(page, { protocolo, anexoId }) {
  const inicio = Date.now();
  const url = detalheVm(protocolo, anexoId);
  const lista = await listarVm(page, { protocolo });
  if (!lista.pedidos.some(p => p.itens.some(a => a.anexo_id === anexoId))) {
    return { estado: ESTADO.VAZIO, motivo: 'documento não disponível na listagem' };
  }
  await page.goto(url, { waitUntil: 'networkidle2', timeout: 60000 });
  if (caiuNoLogin(page.url())) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'sessão VM expirada');
  const numero = await page.$eval('#lblProtocolo2', el => el.textContent.trim()).catch(() => null);
  if (numero !== protocolo) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'protocolo divergente no detalhe VM');
  if (!await page.$('#btnPDF')) return { estado: ESTADO.VAZIO, motivo: 'PDF ainda não disponível' };
  // O postback grátis gera um PDF e navega para VMPDF.aspx (application/octet-stream).
  const resposta = page.waitForResponse(r => {
    const u = new URL(r.url());
    return u.origin === 'https://ridigital.org.br' && u.pathname === '/VisualizarMatricula/VMPDF.aspx';
  }, { timeout: 60000 });
  resposta.catch(() => {});
  await page.click('#btnPDF');
  const r = await resposta;
  const bytes = Buffer.from(await page.evaluate(async u => {
    const res = await fetch(u, { credentials: 'include', signal: AbortSignal.timeout(30000) });
    if (!res.ok) throw new Error('download VM recusado');
    return [...new Uint8Array(await res.arrayBuffer())];
  }, r.url()));
  if (!ehPdfVm(bytes)) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'download VM não é PDF');
  const sha256 = createHash('sha256').update(bytes).digest('hex');
  const arquivo = `rpa/ridigital/vm/${protocolo}/${anexoId}-${sha256}.pdf`;
  const absoluto = `/dados/app/private/${arquivo}`;
  await mkdir(`/dados/app/private/rpa/ridigital/vm/${protocolo}`, { recursive: true });
  await writeFile(`${absoluto}.tmp`, bytes, { mode: 0o600 });
  await rename(`${absoluto}.tmp`, absoluto);
  return { estado: ESTADO.SUCESSO, servico: 'vm', protocolo, anexo_id: anexoId,
    arquivo, bytes: bytes.length, sha256, prova: provaVm(await textoVm(absoluto)), duracao_ms: Date.now() - inicio };
}
