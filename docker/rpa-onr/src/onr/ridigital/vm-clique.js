import { mkdir, writeFile } from 'node:fs/promises';
import { CODIGO, FalhaRpa } from '../../erros.js';
import { caiuNoLogin } from './paginas.js';
import { redigir } from './redigir.js';
import { lerRespostaVm, urlFormularioVm, validarConfirmacaoVm } from './vm-formulario.js';

const PASTA = 'app/private/rpa/ridigital/pedido-vm';
const NAV = { waitUntil: 'networkidle2', timeout: 60000 };

/** Executada também no navegador: opções repetidas do mesmo código não são cidades distintas. */
export function selecionarCidadeVm(opcoes, municipio) {
  const normal = (s) => String(s ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '')
    .toUpperCase().replace(/\s+/g, ' ').trim();
  // Nome exato primeiro; sem ele, o mesmo nome com o sufixo " - CAPITAL" do portal (SP, 25/11/2026).
  const capital = (s) => normal(s).replace(/\s*-\s*CAPITAL$/, '');
  const validas = opcoes.filter((o) => o.value && o.value !== '0');
  const exatas = validas.filter((o) => normal(o.textContent) === normal(municipio));
  const codigos = [...new Set((exatas.length ? exatas : validas.filter((o) => capital(o.textContent) === capital(municipio)))
    .map((o) => o.value))];
  return codigos.length === 1 ? codigos[0] : null;
}

/**
 * ÚNICO ato pago da VM, pela TELA, como uma pessoa (2026-10-15): o envio por `fetch` voltava com o
 * formulário intacto e sem aviso no 1º RI de Barra do Garças/MT, com 2Captcha e capsolver. Aqui a
 * página roda o próprio JavaScript (cascata de cartórios, validadores, `__doPostBack`) e os avisos que
 * uma pessoa veria (`alert`) são capturados como diálogos — é o motivo real da recusa.
 *
 * Falha ANTES do "Concluir" devolve formulário de volta + aviso: o `executarAtoVm` só solta a reserva
 * com lista vazia e saldo intacto, então nenhuma leitura otimista daqui libera ato nenhum.
 */
export async function protocolarPorCliqueVm(page, alvo) {
  const dialogos = [];
  const aoDialogo = async (d) => { dialogos.push(String(d.message() ?? '').trim()); try { await d.accept(); } catch { /* já fechado */ } };
  const semAto = (motivo) => ({ protocolo: null, formularioDeVolta: true, aviso: [...dialogos, motivo].filter(Boolean).join(' ') || null });
  page.on('dialog', aoDialogo);
  try {
    await page.goto(urlFormularioVm(alvo.uf), NAV);
    if (caiuNoLogin(page.url())) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'sessão VM expirada');
    if (await page.$('#chkConcordar')) {
      await page.$eval('#chkConcordar', (el) => { el.checked = true; });
      await Promise.all([page.waitForNavigation(NAV), page.$eval('#btnProsseguir', (b) => b.click())]);
    }

    const cidade = await page.$$eval('#dpdCidade option', selecionarCidadeVm, alvo.municipio);
    if (!cidade) return semAto('Município não encontrado no formulário.');
    await page.select('#dpdCidade', cidade);

    try {
      await page.waitForFunction((c) => [...document.querySelectorAll('#dpdCartorio option')]
        .some((o) => o.value && o.value !== '0' && Number((String(o.textContent).match(/^\s*(\d+)/) || [])[1]) === c),
      { timeout: 30000 }, Number(alvo.cartorio));
    } catch { return semAto('Cartório não apareceu na lista do portal.'); }
    const cartorio = await page.$$eval('#dpdCartorio option', (os, c) => {
      const m = os.filter((o) => o.value && o.value !== '0' && Number((String(o.textContent).match(/^\s*(\d+)/) || [])[1]) === c);
      return m.length === 1 ? m[0].value : null;
    }, Number(alvo.cartorio));
    if (!cartorio) return semAto('Cartório ambíguo ou em manutenção no portal.');
    await page.select('#dpdCartorio', cartorio);
    const avisoExtinto = await page.evaluate(() => {
      const m = document.getElementById('modalAvisoCartorioExtinto');
      const aberto = !!m && m.style.display === 'block';
      if (aberto && typeof window.fecharModalAvisoCartorioExtinto === 'function') window.fecharModalAvisoCartorioExtinto();
      return aberto;
    });
    await page.$eval('#txtMatricula', (el, v) => { el.value = v; }, String(alvo.matricula).replace(/\D/g, ''));

    // 1º "Prosseguir" é gratuito: leva à confirmação com o emolumento.
    const foi = await Promise.all([page.waitForNavigation(NAV).then(() => true, () => false), page.$eval('#btnGerar', (b) => b.click())]);
    if (!foi[0] || !(await page.$('#btnConcluir'))) return semAto(avisoExtinto ? 'Aviso de cartório extinto no município.' : 'O portal não abriu a confirmação.');

    const tela = await page.evaluate(() => {
      const t = (id) => document.querySelector(id)?.textContent.trim() ?? '';
      return {
        cidade: t('#lblCidade'), cartorio: t('#lblCartorio'), matricula: t('#lblMatricula'), saldo: t('#lblCreditos'),
        emolumento: t('#lblValorTotal'), finalidades: [...document.querySelectorAll('#dpdFinalidade option')].map((o) => o.value),
        botao: document.querySelector('#btnConcluir')?.id, captcha: document.querySelector('.g-recaptcha')?.getAttribute('data-sitekey') ?? null,
      };
    });
    const valores = validarConfirmacaoVm(tela, alvo);
    if (Math.round(valores.emolumento * 100) !== Math.round(Number(alvo.emolumento) * 100)) return semAto('Cotação divergente na confirmação.');

    await page.select('#dpdFinalidade', String(alvo.finalidade));
    if (tela.captcha) {
      await page.evaluate((tk) => {
        const ta = document.getElementById('g-recaptcha-response');
        if (ta) { ta.value = tk; ta.innerHTML = tk; }
        window.responseCaptcha = tk;
      }, String(alvo.captcha_token ?? ''));
    }

    // O CLIQUE pago. Daqui em diante, só a leitura decide (nunca repetir).
    await Promise.all([page.waitForNavigation(NAV).catch(() => null), page.$eval('#btnConcluir', (b) => b.click())]);
    const html = await page.content();
    try {
      await mkdir(`/dados/${PASTA}`, { recursive: true });
      await writeFile(`/dados/${PASTA}/${alvo.chave_idempotencia}-clique.html`, redigir(html));
    } catch { /* diagnóstico; nunca derruba o ato já feito */ }
    const r = lerRespostaVm(html);
    return { protocolo: r.protocolo, formularioDeVolta: r.formularioDeVolta, aviso: [...dialogos, r.aviso].filter(Boolean).join(' ') || null };
  } finally {
    page.off('dialog', aoDialogo);
  }
}
