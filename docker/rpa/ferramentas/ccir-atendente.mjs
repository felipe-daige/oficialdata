/**
 * Atendente do CCIR (Certificado de Cadastro de Imóvel Rural) do Incra, pela tela pública do SNCR
 * (`sncr.serpro.gov.br/ccir/emissao`). Caminho direto da `sncr_ccir`, que saía pela revenda.
 *
 * Medido em 25/12/2026 (docs/provedores/incra/ccir.md): a tela não pede gov.br. Pede o código do imóvel
 * no SNCR (13 dígitos), a UF e o município da sede, e o CPF (pessoa física) ou o CNPJ com a natureza
 * jurídica (pessoa jurídica) de um titular. Tem hCaptcha de caixinha, que num Chrome honesto novo liberou
 * sem desafio nas 4 emissões medidas (0 rodadas pagas). Se um dia abrir desafio, a própria aba resolve: o
 * 2Captcha só olha a imagem e diz onde clicar (`hcaptcha-canvas.mjs`, o mesmo do TJPA).
 *
 * "Avançar" leva a `opcoesCcir`, com os dados do certificado e o botão "Baixar CCIR", que baixa o PDF
 * oficial (com número de autenticidade). Titular que não confere volta ao formulário com
 * "Dados informados divergentes com o cadastro".
 *
 * Roda DENTRO do `rpa-1` sem estar na imagem, como o atendente do MTE: o `ccir-atendente.sh` copia este
 * arquivo e o `hcaptcha-canvas.js` para `/estado/ccir-atendente/` e sobe com `docker exec -d`. Um Chrome
 * honesto novo por pedido (`/app/src/navegador-honesto.js`), numa tela Xvfb própria, sem perfil nem sessão.
 *
 * Contrato de arquivo (o Laravel é o outro lado, `App\Services\Consultas\Incra\CcirFila`):
 *   /dados/app/private/rpa/ccir/pedidos/<id>.json   {id, codigo, uf, municipio, documento, natureza?, criado_em}
 *   /dados/app/private/rpa/ccir/respostas/<id>.json {id, status, tela, texto, arquivo, mensagem, rodadas, consultado_em}
 *   /dados/app/private/rpa/ccir/status.json         batimento a cada 30 s: {ts, atendidos, ultimo}
 * `status`: sucesso · dados_divergentes · imovel_inativo · nao_encontrado · recusado · erro.
 * `arquivo` é relativo a `storage/app` (começa em `rpa/`): o job o adota como comprovante.
 */

import { execFileSync } from 'node:child_process';
import { mkdir, mkdtemp, readdir, readFile, rename, rm, stat, writeFile, copyFile } from 'node:fs/promises';
import { join } from 'node:path';

export const ENTRADA = 'https://sncr.serpro.gov.br/ccir/emissao';

/** O select de UF da origem lista o nome por extenso, nesta grafia ("Mato Grosso Do Sul"). */
export const UF_NOMES = Object.freeze({
  AC: 'Acre', AL: 'Alagoas', AP: 'Amapá', AM: 'Amazonas', BA: 'Bahia', CE: 'Ceará', DF: 'Distrito Federal',
  ES: 'Espírito Santo', GO: 'Goiás', MA: 'Maranhão', MT: 'Mato Grosso', MS: 'Mato Grosso Do Sul',
  MG: 'Minas Gerais', PA: 'Pará', PB: 'Paraíba', PR: 'Paraná', PE: 'Pernambuco', PI: 'Piauí',
  RJ: 'Rio De Janeiro', RN: 'Rio Grande Do Norte', RS: 'Rio Grande Do Sul', RO: 'Rondônia', RR: 'Roraima',
  SC: 'Santa Catarina', SP: 'São Paulo', SE: 'Sergipe', TO: 'Tocantins',
});

/** Rótulos da página `opcoesCcir`, na grafia da origem. O valor é a folha seguinte. */
export const ROTULOS_TELA = Object.freeze({
  'Código Imovel Rural': 'codigo_imovel',
  'Denominação imóvel rural': 'denominacao',
  'Município Sede': 'municipio_sede',
  'UF Sede': 'uf_sede',
  'Número do CCIR': 'numero_ccir',
  'Data de lançamento': 'data_lancamento',
  'Data da emissão': 'data_emissao',
  'Data do vencimento': 'data_vencimento',
  'Débitos anteriores': 'debitos_anteriores',
  'Taxas de serviços cadastrais': 'taxa_servicos_cadastrais',
  'Valor cobrado': 'valor_cobrado',
  'Multa': 'multa',
  'Juros': 'juros',
  'Valor total': 'valor_total',
  'Situação do Pagamento': 'situacao_pagamento',
  'Situação do CCIR': 'situacao_ccir',
});

const MAXIMO_RODADAS = 6;
const dormirReal = (ms) => new Promise((r) => setTimeout(r, ms));

export const semAcento = (s) => String(s ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\s+/g, ' ').trim().toLowerCase();

/** Pedido que não passa daqui nunca chega à origem. Devolve o pedido normalizado ou `{erro}`. */
export const validarPedido = (p) => {
  const id = String(p?.id ?? '');
  const codigo = String(p?.codigo ?? '').replace(/\D/g, '');
  const uf = String(p?.uf ?? '').trim().toUpperCase();
  const municipio = String(p?.municipio ?? '').replace(/\s+/g, ' ').trim();
  const documento = String(p?.documento ?? '').replace(/\D/g, '');
  const natureza = String(p?.natureza ?? '').replace(/\s+/g, ' ').trim();
  if (!/^[A-Za-z0-9-]{8,64}$/.test(id)) return { erro: 'id inválido' };
  if (codigo.length !== 13) return { erro: 'o código do imóvel no SNCR tem 13 dígitos' };
  if (!UF_NOMES[uf]) return { erro: 'UF inválida' };
  if (municipio === '') return { erro: 'município da sede ausente' };
  if (documento.length !== 11 && documento.length !== 14) return { erro: 'documento do titular deve ser CPF ou CNPJ' };
  if (documento.length === 14 && natureza === '') return { erro: 'CNPJ exige a natureza jurídica do titular' };
  return { id, codigo, uf, ufNome: UF_NOMES[uf], municipio, documento, natureza: documento.length === 14 ? natureza : null };
};

/** Opção do select que casa com o texto, sem acento nem caixa. `opcoes`: `[{valor, texto}]`. */
export const escolherOpcao = (opcoes, alvo) => {
  const a = semAcento(alvo);
  return a === '' ? null : (opcoes.find((o) => semAcento(o.texto) === a) ?? null);
};

/** Pares rótulo → valor da página `opcoesCcir`, a partir das folhas de texto em ordem. */
export const lerTela = (folhas) => {
  const tela = {};
  for (let i = 0; i < folhas.length - 1; i++) {
    const chave = ROTULOS_TELA[String(folhas[i]).trim()];
    if (chave && tela[chave] === undefined) tela[chave] = String(folhas[i + 1]).trim();
  }
  return tela;
};

/** O recado da origem, em status. Só a origem dizendo algo vira status de recusa; o resto é `erro` (retry). */
export const classificarRecado = (mensagem) => {
  const m = semAcento(mensagem);
  if (m === '') return 'erro';
  if (/divergente/.test(m)) return 'dados_divergentes';
  if (/nao esta ativo|inativo/.test(m)) return 'imovel_inativo';
  if (/nao (foi )?(encontrad|localizad)|inexistente|nao cadastrad/.test(m)) return 'nao_encontrado';
  return 'recusado';
};

const log = (m) => console.log(`[ccir] ${new Date().toISOString()} ${m}`);

/** Digita num campo com máscara e confere: o painel do PrimeFaces se redesenha por AJAX e engole o que veio antes. */
const digitar = async (page, sel, valor, dormir) => {
  for (let k = 0; k < 3; k++) {
    await page.waitForSelector(sel, { timeout: 15000 });
    await dormir(800);
    await page.click(sel, { clickCount: 3 });
    await page.keyboard.press('Backspace');
    await page.keyboard.type(valor, { delay: 45 });
    await dormir(400);
    const lido = await page.$eval(sel, (e) => e.value.replace(/\D/g, ''));
    if (lido === valor) return true;
  }
  return false;
};

const opcoesDe = (page, sel) => page.$$eval(`${sel} option`, (o) => o.map((x) => ({ valor: x.value, texto: x.textContent.trim() })));

const escolher = (page, sel, valor) => page.evaluate((s, v) => {
  const el = document.querySelector(s);
  el.value = v;
  el.dispatchEvent(new Event('change', { bubbles: true }));
}, sel, valor);

/** 2Captcha só CLASSIFICA (grade → índices, canvas → pontos). Quem clica e recebe o token é a aba. */
export const classificarNo2Captcha = async (chave, img, enunciado, maxCliques, { buscar = fetch, dormir = dormirReal } = {}) => {
  const task = img.forma === 'grade'
    ? { type: 'GridTask', body: img.imagem, rows: 3, columns: 3, comment: enunciado, ...(img.referencia ? { imgInstructions: img.referencia } : {}) }
    : { type: 'CoordinatesTask', body: img.imagem, comment: enunciado, minClicks: 1, ...(maxCliques ? { maxClicks: maxCliques } : {}) };
  const pedir = async (url, corpo) => (await buscar(url, { method: 'POST', headers: { 'content-type': 'application/json' }, body: JSON.stringify(corpo), signal: AbortSignal.timeout(30000) })).json();
  const r = await pedir('https://api.2captcha.com/createTask', { clientKey: chave, task });
  if (r.errorId) throw new Error(`2captcha ${r.errorCode}`);
  for (let i = 0; i < 45; i++) {
    await dormir(2000);
    const s = await pedir('https://api.2captcha.com/getTaskResult', { clientKey: chave, taskId: r.taskId });
    if (s.errorId) throw new Error(`2captcha ${s.errorCode}`);
    if (s.status === 'ready') {
      return img.forma === 'grade'
        ? (s.solution?.click ?? []).map(Number).filter((n) => n >= 1 && n <= 9)
        : (s.solution?.coordinates ?? []).map((p) => ({ x: Number(p.x), y: Number(p.y) }));
    }
  }
  throw new Error('2captcha sem resposta em 90 s');
};

/** Arma a caixa do hCaptcha e, se abrir desafio, resolve na própria aba. Devolve as rodadas pagas ou lança. */
const vencerCaptcha = async (page, hc, chave2c, dormir) => {
  await hc.armarCaixa(page);
  let pagas = 0;
  for (let r = 0; r < MAXIMO_RODADAS; r++) {
    if ((await hc.estadoToken(page)).estado !== 'pendente') return pagas;
    const frame = hc.quadroDesafio(page);
    if (!frame) { await dormir(1500); continue; }
    if (!chave2c) throw new Error('o hCaptcha abriu desafio e não há TWOCAPTCHA_KEY');
    const { texto, maxCliques } = await hc.girarAteTratavel(page, frame);
    let img;
    try { img = await hc.lerRodada(page, frame); } catch (e) {
      if (await hc.recarregarDesafio(page, frame)) continue;
      throw e;
    }
    const resposta = await classificarNo2Captcha(chave2c, img, texto, maxCliques, { dormir });
    pagas += 1;
    const d = await hc.responderDesafio(page, frame, img, resposta);
    log(`rodada ${pagas}: ${img.forma} "${texto}" → ${d.estado}`);
  }
  if ((await hc.estadoToken(page)).estado !== 'pendente') return pagas;
  throw new Error(`o hCaptcha não liberou em ${pagas} rodadas`);
};

/** Espera o PDF baixado no diretório da aba (sem `.crdownload`). */
const esperarPdf = async (dir, dormir, tetoMs = 45000) => {
  for (let t = 0; t < tetoMs; t += 500) {
    const nomes = (await readdir(dir).catch(() => [])).filter((n) => /\.pdf$/i.test(n));
    if (nomes.length) return join(dir, nomes[0]);
    await dormir(500);
  }
  return null;
};

/**
 * Uma emissão num Chrome novo. Devolve `{status, tela?, pdf?, mensagem?, rodadas}`; `pdf` é o caminho
 * temporário do arquivo baixado (quem chama copia e apaga).
 */
export const emitir = async ({ page, pedido, hc, chave2c, dirDownload, dormir = dormirReal }) => {
  const cdp = await page.target().createCDPSession();
  await cdp.send('Browser.setDownloadBehavior', { behavior: 'allow', downloadPath: dirDownload });
  await page.goto(ENTRADA, { waitUntil: 'networkidle2', timeout: 60000 });

  if (!(await digitar(page, '#inputCodigoImovel', pedido.codigo, dormir))) return { status: 'erro', mensagem: 'o código do imóvel não ficou no campo', rodadas: 0 };

  const uf = escolherOpcao(await opcoesDe(page, '#selectUfSede'), pedido.ufNome);
  if (!uf) return { status: 'erro', mensagem: `a UF ${pedido.uf} não está no formulário`, rodadas: 0 };
  await escolher(page, '#selectUfSede', uf.valor);
  await page.waitForFunction(() => document.querySelectorAll('#selectMunicipioSede option').length > 1, { timeout: 25000 });
  const municipio = escolherOpcao(await opcoesDe(page, '#selectMunicipioSede'), pedido.municipio);
  if (!municipio) return { status: 'recusado', mensagem: `O município "${pedido.municipio}" não está na lista do Incra para ${pedido.uf}.`, rodadas: 0 };
  await escolher(page, '#selectMunicipioSede', municipio.valor);

  const pj = pedido.documento.length === 14;
  if (pj) {
    await page.click('#selectTipoPessoa\\:1');
    await dormir(1500);
  }
  if (!(await digitar(page, pj ? '#inputCnpj' : '#inputCpf', pedido.documento, dormir))) {
    return { status: 'erro', mensagem: 'o documento do titular não ficou no campo', rodadas: 0 };
  }
  if (pj) {
    const natureza = escolherOpcao(await opcoesDe(page, '#selectNaturezaJuridica'), pedido.natureza);
    if (!natureza) return { status: 'recusado', mensagem: `A natureza jurídica "${pedido.natureza}" não está na lista do Incra.`, rodadas: 0 };
    await escolher(page, '#selectNaturezaJuridica', natureza.valor);
  }

  const rodadas = await vencerCaptcha(page, hc, chave2c, dormir);
  await page.click('#botaoEmitir');

  // Dois futuros: a página do certificado, ou o formulário de volta com o recado em `.ui-messages-error`.
  let recado = '';
  for (let t = 0; t < 45000; t += 500) {
    if (/\/opcoesCcir/.test(page.url())) break;
    recado = await page.evaluate(() => [...document.querySelectorAll('.ui-messages-error, .ui-messages-warn, .ui-growl-message')]
      .map((e) => e.innerText.replace(/\s+/g, ' ').trim()).find(Boolean) ?? '').catch(() => '');
    if (recado) break;
    await dormir(500);
  }
  if (!/\/opcoesCcir/.test(page.url())) {
    return { status: classificarRecado(recado), mensagem: recado || 'a tela não respondeu ao Avançar', rodadas };
  }

  await dormir(1500);
  const folhas = await page.evaluate(() => [...document.querySelectorAll('body *')]
    .filter((e) => e.children.length === 0 && e.innerText && e.innerText.trim().length < 80)
    .map((e) => e.innerText.trim()));
  const tela = lerTela(folhas);
  const baixar = await page.evaluateHandle(() => [...document.querySelectorAll('a,button,input')]
    .find((e) => /baixar ccir/i.test(e.innerText || e.value || '')));
  let pdf = null;
  if (baixar?.asElement()) {
    await baixar.asElement().click();
    pdf = await esperarPdf(dirDownload, dormir);
  }
  return { status: 'sucesso', tela, pdf, mensagem: pdf ? null : 'A tela não liberou o PDF do CCIR.', rodadas };
};

const gravarAtomico = async (arquivo, dados) => {
  await writeFile(`${arquivo}.tmp`, JSON.stringify(dados), { mode: 0o640 });
  await rename(`${arquivo}.tmp`, arquivo);
};

/** Copia o PDF para o volume (`storage/app/rpa/ccir/`) e devolve o caminho relativo e o texto. */
const gravarPdf = async (dados, id, temporario) => {
  const bytes = await readFile(temporario);
  if (bytes.subarray(0, 4).toString('latin1') !== '%PDF') throw new Error('o arquivo baixado não é PDF');
  const relativo = join('rpa', 'ccir');
  await mkdir(join(dados, 'app', relativo), { recursive: true });
  const nome = `ccir-${id}.pdf`;
  const absoluto = join(dados, 'app', relativo, nome);
  await copyFile(temporario, absoluto);
  let texto = '';
  try {
    texto = execFileSync('pdftotext', ['-layout', absoluto, '-'], { encoding: 'utf8', timeout: 20000, maxBuffer: 8 * 1024 * 1024 });
  } catch { /* sem texto o Laravel fica com os dados da tela */ }
  return { arquivo: join(relativo, nome), texto: texto.slice(0, 60000) };
};

const comTeto = (promessa, ms, valor) => Promise.race([promessa, new Promise((r) => setTimeout(() => r(valor), ms))]);

const argumento = (argv, nome, padrao) => {
  const i = argv.indexOf(`--${nome}`);
  return i >= 0 && argv[i + 1] ? argv[i + 1] : padrao;
};

export const executar = async (argv) => {
  const dados = argumento(argv, 'dados', '/dados');
  const fila = join(dados, 'app', 'private', 'rpa', 'ccir');
  const pedidos = join(fila, 'pedidos');
  const respostas = join(fila, 'respostas');
  await mkdir(pedidos, { recursive: true });
  await mkdir(respostas, { recursive: true });
  const dirAqui = new URL('.', import.meta.url).pathname;
  const hc = await import(join(dirAqui, 'hcaptcha-canvas.mjs'));
  const { comChromeHonesto } = await import('/app/src/navegador-honesto.js');
  const chave2c = (process.env.TWOCAPTCHA_KEY ?? '').trim();

  let atendidos = 0;
  let ultimo = null;
  let ultimoBatimento = 0;
  log(`atendendo ${fila}`);

  for (;;) {
    if (Date.now() - ultimoBatimento > 30000) {
      await gravarAtomico(join(fila, 'status.json'), { ts: new Date().toISOString(), atendidos, ultimo }).catch(() => undefined);
      ultimoBatimento = Date.now();
    }
    const nomes = (await readdir(pedidos).catch(() => [])).filter((n) => n.endsWith('.json')).sort();
    if (!nomes.length) { await dormirReal(500); continue; }

    for (const nome of nomes) {
      const arquivo = join(pedidos, nome);
      const emAtendimento = `${arquivo}.atendendo`;
      try { await rename(arquivo, emAtendimento); } catch { continue; }

      let bruto = null;
      try { bruto = JSON.parse(await readFile(emAtendimento, 'utf8')); } catch { /* pedido ilegível */ }
      const pedido = validarPedido(bruto);
      const id = pedido.id ?? String(bruto?.id ?? nome.replace(/\.json$/, '')).replace(/[^A-Za-z0-9-]/g, '');
      const idade = Date.now() - ((await stat(emAtendimento).catch(() => null))?.mtimeMs ?? Date.now());

      let resultado;
      if (pedido.erro) {
        resultado = { status: 'erro', mensagem: pedido.erro, rodadas: 0 };
      } else if (idade > 150000) {
        // O Laravel já desistiu de esperar: não emite por ninguém.
        resultado = { status: 'erro', mensagem: 'pedido expirado antes do atendimento', rodadas: 0 };
      } else {
        const dirDownload = await mkdtemp('/tmp/ccir-baixado-');
        try {
          resultado = await comTeto(
            comChromeHonesto('ccir', (page) => emitir({ page, pedido, hc, chave2c, dirDownload })),
            150000,
            { status: 'erro', mensagem: 'a emissão travou', rodadas: 0 },
          );
          if (resultado.status === 'sucesso' && resultado.pdf) {
            const { arquivo: pdf, texto } = await gravarPdf(dados, id, resultado.pdf);
            resultado = { ...resultado, arquivo: pdf, texto };
          }
        } catch (e) {
          resultado = { status: 'erro', mensagem: String(e.message).slice(0, 200), rodadas: 0 };
        } finally {
          delete resultado.pdf;
          await rm(dirDownload, { recursive: true, force: true });
        }
        atendidos += 1;
      }

      if (id) await gravarAtomico(join(respostas, `${id}.json`), { id, ...resultado, consultado_em: new Date().toISOString() }).catch(() => undefined);
      await rm(emAtendimento, { force: true });
      ultimo = { ts: new Date().toISOString(), status: resultado.status };
      ultimoBatimento = 0;
      log(`${pedido.uf ?? '?'} → ${resultado.status}${resultado.rodadas ? ` (${resultado.rodadas} rodadas pagas)` : ''}${resultado.status !== 'sucesso' && resultado.mensagem ? `: ${resultado.mensagem}` : ''}`);
    }
  }
};

// Flag PRÓPRIA: o teste importa este módulo e não pode entrar no laço.
if (process.argv.includes('--atender')) {
  executar(process.argv).catch((e) => { console.error(`[ccir] parou: ${e.message}`); process.exit(1); });
}
