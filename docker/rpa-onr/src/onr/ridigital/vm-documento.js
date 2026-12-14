import { createHash } from 'node:crypto';
import { mkdir, writeFile, rename, readdir, readFile, stat } from 'node:fs/promises';
import { join } from 'node:path';
import { CODIGO, ESTADO, FalhaRpa } from '../../erros.js';
import { caiuNoLogin } from './paginas.js';
import { listarVm, detalheVm } from './vm.js';
import { ehPdfVm, provaVm, textoVm } from './vm-prova.js';
import { prazoVm } from './vm-prazo.js';

const LIMITE_BYTES = 30 * 1024 * 1024;
const ORIGEM = 'https://ridigital.org.br';
const CAMINHO_PDF = '/VisualizarMatricula/VMPDF.aspx';

/**
 * PDF inteiro termina em `%%EOF`. O caminho antigo arquivou três vezes a matrícula 40.037 de Barra do
 * Garças/MT cortada no meio de uma imagem (2,2 a 3,5 MB de 6,8 MB, 02/12/2026): começava com `%PDF-`
 * e passava no `ehPdfVm`, mas nenhum leitor abria.
 */
export const pdfVmCompleto = (bytes) => ehPdfVm(bytes)
  && bytes.subarray(Math.max(0, bytes.length - 1024)).toString('latin1').includes('%%EOF');

/**
 * Baixa o VMPDF no Node, em fluxo, com o cookie da sessão. Antes o PDF voltava de um `fetch` dentro da
 * página como array de números pelo CDP: acima de ~3 MB cortava ou estourava o `protocolTimeout`
 * (`Runtime.callFunctionOn timed out`), e o pedido #167 ficou um dia sem entrega com o ONR servindo o
 * arquivo inteiro em 1 s (medido em 03/12/2026, R$ 0). Mesmo desenho do `buscarPdf` da certidão.
 */
export async function buscarPdfVm({ url, cookie = '', userAgent = '', referer = '', limite = LIMITE_BYTES, timeout = 120000 }, fetchImpl = fetch) {
  let alvo;
  try { alvo = new URL(url); } catch { alvo = null; }
  if (!alvo || alvo.origin !== ORIGEM || alvo.pathname !== CAMINHO_PDF || alvo.username || alvo.password) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'endpoint do PDF da visualização inválido');
  }
  const controle = new AbortController();
  const timer = setTimeout(() => controle.abort(), timeout);
  try {
    const headers = { ...(cookie ? { Cookie: cookie } : {}), ...(userAgent ? { 'User-Agent': userAgent } : {}), ...(referer ? { Referer: referer } : {}) };
    const r = await fetchImpl(alvo.href, { redirect: 'manual', signal: controle.signal, headers });
    if ([301, 302, 303, 307, 308].includes(r.status)) {
      const destino = new URL(r.headers.get('location') ?? '', alvo.href).href;
      await r.body?.cancel?.();
      if (caiuNoLogin(destino)) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'o PDF da visualização mandou para o login');
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'redirecionamento inesperado no PDF da visualização');
    }
    if (!r.ok) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `PDF da visualização respondeu HTTP ${r.status}`);
    if (Number(r.headers.get('content-length')) > limite) {
      await r.body?.cancel?.();
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'PDF da visualização excedeu 30 MB');
    }
    const partes = [];
    let total = 0;
    for await (const parte of r.body ?? []) {
      total += parte.length;
      if (total > limite) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'PDF da visualização excedeu 30 MB');
      partes.push(parte);
    }
    return Buffer.concat(partes, total);
  } catch (e) {
    if (e instanceof FalhaRpa) throw e;
    if (controle.signal.aborted) throw new FalhaRpa(CODIGO.TIMEOUT, 'o PDF da visualização não terminou no prazo', { recuperavel: true });
    // Mensagem do fetch fica fora do log: pode carregar cookie ou URL.
    throw new FalhaRpa(CODIGO.NAVEGADOR, 'falha de transporte no PDF da visualização', { recuperavel: true });
  } finally { clearTimeout(timer); }
}

/**
 * A visualização só pode ser baixada por 24 h depois de pronta ("A matrícula ficará disponível por 24 horas após a
 * conclusão do pedido"; depois, alert "O prazo para visualização expirou em ..."). Medido em 03/12/2026 no pedido
 * #167: baixado inteiro às 15h31 e recusado às 18h20 do mesmo dia. Por isso a cópia guardada vem PRIMEIRO: a mais
 * recente que esteja inteira, com o hash do nome e o carimbo do RI Digital. Cópia cortada nunca serve.
 */
async function copiaGuardada(diretorioBase, protocolo, anexoId, texto) {
  const pasta = join(diretorioBase, `rpa/ridigital/vm/${protocolo}`);
  let nomes;
  try { nomes = await readdir(pasta); } catch { return null; }
  const candidatos = [];
  for (const nome of nomes) {
    const m = nome.match(new RegExp(`^${anexoId}-([0-9a-f]{64})\\.pdf$`));
    if (m) candidatos.push({ nome, sha: m[1], quando: (await stat(join(pasta, nome))).mtimeMs });
  }
  for (const c of candidatos.sort((a, b) => b.quando - a.quando)) {
    const absoluto = join(pasta, c.nome);
    const bytes = await readFile(absoluto);
    if (!pdfVmCompleto(bytes) || createHash('sha256').update(bytes).digest('hex') !== c.sha) continue;
    const prova = provaVm(await texto(absoluto));
    if (prova.achado) return { arquivo: `rpa/ridigital/vm/${protocolo}/${c.nome}`, bytes: bytes.length, sha256: c.sha, prova };
  }
  return null;
}

const EXPIROU = /prazo para visualiza[çc][ãa]o expirou/i;

/** Só abre ação de um pedido que a sessão atual listou; nunca Doc. Fiscais. */
export const documentoVm = (page, pedido, opcoes = {}) => prazoVm(() => baixarVm(page, pedido, opcoes), 210000);

async function baixarVm(page, { protocolo, anexoId }, { listar = listarVm, obterPdf = buscarPdfVm, texto = textoVm, diretorioBase = '/dados/app/private' } = {}) {
  const inicio = Date.now();
  const url = detalheVm(protocolo, anexoId);
  const lista = await listar(page, { protocolo });
  if (!lista.pedidos.some(p => p.itens.some(a => a.anexo_id === anexoId))) {
    return { estado: ESTADO.VAZIO, motivo: 'documento não disponível na listagem' };
  }
  const guardada = await copiaGuardada(diretorioBase, protocolo, anexoId, texto);
  if (guardada) {
    return { estado: ESTADO.SUCESSO, servico: 'vm', protocolo, anexo_id: anexoId, ...guardada, copia_guardada: true, duracao_ms: Date.now() - inicio };
  }
  await page.goto(url, { waitUntil: 'networkidle2', timeout: 60000 });
  if (caiuNoLogin(page.url())) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'sessão VM expirada');
  const numero = await page.$eval('#lblProtocolo2', el => el.textContent.trim()).catch(() => null);
  if (numero !== protocolo) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'protocolo divergente no detalhe VM');
  if (!await page.$('#btnPDF')) return { estado: ESTADO.VAZIO, motivo: 'PDF ainda não disponível' };
  // O postback grátis gera um PDF e navega para VMPDF.aspx (application/octet-stream).
  const resposta = page.waitForResponse(r => {
    const u = new URL(r.url());
    return u.origin === ORIGEM && u.pathname === CAMINHO_PDF;
  }, { timeout: 60000 });
  resposta.catch(() => {});
  // Sem quem atenda, o alert do prazo vencido trava a página até o protocolTimeout; com ele, a resposta é imediata.
  let avisar;
  const aviso = new Promise((resolver) => { avisar = resolver; });
  const aoDialogo = async (d) => {
    const m = String(d.message() ?? '');
    await d.dismiss().catch(() => {});
    if (EXPIROU.test(m)) avisar(m);
  };
  page.on('dialog', aoDialogo);
  let r;
  try {
    await page.click('#btnPDF');
    r = await Promise.race([resposta, aviso.then((m) => ({ expirou: m }))]);
  } finally { page.off('dialog', aoDialogo); }
  if (r.expirou) return { estado: 'EXPIRADO', protocolo, anexo_id: anexoId, motivo: r.expirou.slice(0, 160) };
  const cookies = await page.cookies(r.url());
  const bytes = await obterPdf({
    url: r.url(),
    cookie: cookies.map(({ name, value }) => `${name}=${value}`).join('; '),
    userAgent: await page.evaluate(() => navigator.userAgent),
    referer: url,
    limite: LIMITE_BYTES,
    timeout: 120000,
  });
  if (!ehPdfVm(bytes)) {
    if (/Acesso\.aspx|type\s*=\s*["']password["']/i.test(bytes.toString('utf8'))) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'PDF da visualização devolveu a página de login');
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'download VM não é PDF');
  }
  if (!pdfVmCompleto(bytes)) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'PDF da visualização incompleto', { recuperavel: true });
  const sha256 = createHash('sha256').update(bytes).digest('hex');
  const arquivo = `rpa/ridigital/vm/${protocolo}/${anexoId}-${sha256}.pdf`;
  const absoluto = join(diretorioBase, arquivo);
  await mkdir(join(diretorioBase, `rpa/ridigital/vm/${protocolo}`), { recursive: true });
  await writeFile(`${absoluto}.tmp`, bytes, { mode: 0o600 });
  await rename(`${absoluto}.tmp`, absoluto);
  return { estado: ESTADO.SUCESSO, servico: 'vm', protocolo, anexo_id: anexoId,
    arquivo, bytes: bytes.length, sha256, prova: provaVm(await texto(absoluto)), duracao_ms: Date.now() - inicio };
}
