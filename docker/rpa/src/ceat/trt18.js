/**
 * CEAT do TRT18 (GO) — "Certidão de processos em andamento na 1ª ou 2ª instância", Portal de
 * Consultas (`sistemas.trt18.jus.br/consultasPortal`, Seam/RichFaces), físico + eletrônico.
 *
 * Medido em 2026-09-28/29: IPv4 direto (sem proxy); HTTP puro NÃO rende o formulário (o corpo A4J
 * idêntico ao do navegador volta sem ele), no Chrome sim. Aba `#certidao:procsEmAnda` → nome e CPF
 * do REQUERENTE (obrigatórios — o dono da conta, `SolicitanteConta`, como a revenda fazia) →
 * CPF/CNPJ do alvo → captcha numérico de 5 dígitos (imagem baixada por `fetch` de dentro da
 * página: o screenshot do elemento o 2Captcha recusa) → "Verificar" → painel "Confirma emissão de certidão
 * para <nome na Receita>?" → `#certidao:btnReturn`.
 */
import { CODIGO, FalhaRpa } from '../erros.js';
import { comChromeHonesto } from '../navegador-honesto.js';
import { clicar, depurar, digitar, dormir, formatarDocumento, guardarPdf, juntarPdfs, pastaDeDownload, resolver2Captcha } from './comum.js';

const PAGINA = 'https://sistemas.trt18.jus.br/consultasPortal/pages/Processuais/Certidao.seam';

const CAMPO = {
  nome: 'input[name^="certidao:requerenteNomeDecorate"]',
  cpf: 'input[name^="certidao:requerenteCPFDecorate"]',
  documento: 'input[name^="certidao:cpfCnpjDecorate"]',
  captcha: 'input[name^="certidao:captchaDecorate"]',
  imagem: 'img[id^="certidao:captchaImgDecorate"]',
};

/** Baixa a imagem do captcha pela sessão da página e lê pelo 2Captcha (numérico, 5 dígitos). */
const lerCaptcha = async (page) => {
  const b64 = await page.evaluate(async (sel) => {
    const img = document.querySelector(sel);
    if (!img) return null;
    const r = await fetch(img.src, { credentials: 'include', cache: 'no-store' });
    const buf = new Uint8Array(await r.arrayBuffer());
    let s = '';
    for (let i = 0; i < buf.length; i += 0x8000) s += String.fromCharCode(...buf.subarray(i, i + 0x8000));
    return btoa(s);
  }, CAMPO.imagem);
  if (!b64) return null;
  const sol = await resolver2Captcha({ type: 'ImageToTextTask', body: b64, numeric: 1, minLength: 5, maxLength: 5 }, { intervaloMs: 2000, tetoMs: 60000 });
  const txt = String(sol?.text ?? '').replace(/\D/g, '');
  return txt.length === 5 ? txt : null;
};

const mensagens = (page) => page.evaluate(() => [...document.querySelectorAll('.rich-messages, .rich-message, .msgErro, .errors, .mensagem, span[class*="rror"], li[class*="rror"]')]
  .map((e) => e.innerText.trim()).filter(Boolean).join(' | ')).catch(() => '');

export const emitirTrt18 = async ({ documento, requerenteNome, requerenteCpf }) => {
  if (!requerenteNome || requerenteCpf.length !== 11) {
    // Sem requerente não há pedido: o TRT18 exige nome e CPF de quem pede. Nunca inventar.
    throw new FalhaRpa(CODIGO.CREDENCIAL_AUSENTE, 'O TRT18 exige nome e CPF do requerente (dono da conta), e eles não vieram.');
  }

  return comChromeHonesto('ceat-trt18', async (page) => {
    const t0 = Date.now();
    const dl = await pastaDeDownload(page);
    try {
      // A aba "em andamento" emite UM grau por vez (links `procs1G`/`procs2G`, padrão 1º). O TRT7
      // e os demais certificam os dois graus; aqui se pedem os dois e o PDF sai juntado.
      const partes = [];
      for (const grau of ['procs1G', 'procs2G']) {
        const r = await emitirGrau(page, dl, grau, { documento, requerenteNome, requerenteCpf });
        if (r.documento_recusado) return { estado: 'SUCESSO', ...r, ms: Date.now() - t0, vouchers: 0 };
        partes.push(...r.partes);
      }
      const bytes = partes.length === 1 ? partes[0] : juntarPdfs(partes);
      return { estado: 'SUCESSO', ...guardarPdf(bytes, 18, documento), ms: Date.now() - t0, vouchers: 0, arquivos_origem: partes.length };
    } finally {
      dl.limpar();
    }
  });
};

/** Um grau (`procs1G`|`procs2G`): formulário limpo, captcha, confirmação e download. */
const emitirGrau = async (page, dl, grau, { documento, requerenteNome, requerenteCpf }) => {
  for (let volta = 0; volta < 3; volta++) {
    await page.goto(PAGINA, { waitUntil: 'networkidle2', timeout: 60000 });
    await clicar(page, '[id="certidao:procsEmAnda"]');
    await page.waitForSelector(`[id="certidao:${grau}"]`, { visible: true, timeout: 30000 });
    await clicar(page, `[id="certidao:${grau}"]`);
    await dormir(2000);
    await page.waitForSelector(CAMPO.documento, { visible: true, timeout: 30000 });

    await digitar(page, CAMPO.nome, requerenteNome);
    await digitar(page, CAMPO.cpf, requerenteCpf);
    await digitar(page, CAMPO.documento, formatarDocumento(documento));
    const codigo = await lerCaptcha(page);
    if (!codigo) continue;
    await digitar(page, CAMPO.captcha, codigo);

    await clicar(page, '[id="certidao:botaoEmitir"]');
    await dormir(3000);
    await page.waitForNetworkIdle({ idleTime: 1500, timeout: 90000 }).catch(() => {});

    const msg = await mensagens(page);
    if (/captcha|c[oó]digo|imagem/i.test(msg)) continue; // lido errado: outra imagem, outra volta
    if (/inv[aá]lid/i.test(msg)) return { documento_recusado: true, mensagem: msg.slice(0, 300) };

    // Painel "Confirma emissão de certidão para <nome na Receita>?" → Confirmar (A4J).
    if (await page.$('[id="certidao:btnReturn"]')) {
      await clicar(page, '[id="certidao:btnReturn"]');
      await dormir(3000);
      await page.waitForNetworkIdle({ idleTime: 2000, timeout: 150000 }).catch(() => {});
    }

    // Painel "Link para download da certidão": um `<a>` por arquivo ("N (processos encontrados)
    // - Certidao_online_…pdf"), que submete o form e volta como anexo `inline`.
    const links = await page.$$('[id="certidao:linkDownload_body"] a[onclick*="jsfcljs"]');
    const partes = [];
    for (const link of links) {
      // A âncora só tem filhos flutuantes (caixa de altura zero): o clique de mouse cai fora. O
      // `onclick` é JSF puro (submete o form), sem detector de gente — `click()` do DOM basta.
      await link.evaluate((e) => e.click());
      const b = await dl.esperarNovo(60000);
      if (!b) break;
      partes.push(b);
    }
    if (partes.length > 0) return { partes };

    await depurar(page, `trt18-${grau}-sem-pdf`);
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `O TRT18 não entregou a certidão do ${grau === 'procs1G' ? '1º' : '2º'} grau${msg ? `: ${msg.slice(0, 200)}` : ''}.`, { recuperavel: true });
  }
  throw new FalhaRpa(CODIGO.CAPTCHA_RECUSADO, 'O captcha do TRT18 não foi aceito em 3 voltas.', { recuperavel: true });
};
