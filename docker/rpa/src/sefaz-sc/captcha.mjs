/** Widget nativo e classificador escolhido na mesma sessão; sem token externo ou refresh. */
import { createHash } from 'node:crypto';
const hash = b => createHash('sha256').update(b).digest('hex');
export async function resolverNativoSc(page, { registrar, classificar, limiteRodadas = 2, esperaNovaRodadaMs = 2500, esperaEstavelMs = 400 } = {}) {
  let gastos = { custo_externo_reais: 0 };
  const temToken = () => page.evaluate(() => (document.querySelector('[name="g-recaptcha-response"]')?.value.length ?? 0) > 20);
  const anchor = page.frames().find(f => f.url().includes('/recaptcha/') && f.url().includes('/anchor'));
  if (!anchor) throw Error('CHECKBOX_SC_AUSENTE');
  const inicio = Date.now();await anchor.click('.recaptcha-checkbox-border');
  if (await page.waitForFunction(() => (document.querySelector('[name="g-recaptcha-response"]')?.value.length ?? 0) > 20, { timeout: 8000 }).then(() => true).catch(() => false))
    return { estado: 'TOKEN_NATIVO', modo: 'CHECKBOX_SEM_CLASSIFICACAO', duracao_ms: Date.now() - inicio, custo_externo_reais: 0 };
  if (!classificar) return { estado: 'DESAFIO_VISUAL_PENDENTE', custo_externo_reais: 0 };
  // Array legado identifica assistência explícita. O motor local retorna metadados verificáveis.
  for (let rodada = 1; rodada <= Math.min(limiteRodadas, 2); rodada++) {
    const frame = page.frames().find(f => f.url().includes('/recaptcha/') && f.url().includes('/bframe'));
    if (!frame) throw Error('DESAFIO_SC_AUSENTE');
    // A sonda mostrou 9tiles visíveis, mas não o antigo contêiner rc-imageselect-target.
    await frame.waitForSelector('.rc-imageselect-tile', { visible: true, timeout: 10000 });
    const tile = await frame.$('.rc-imageselect-tile');
    const gradeHandle = await tile.evaluateHandle(e => e.closest('table'));
    const grade = gradeHandle.asElement();if (!grade) throw Error('GRADE_SC_AUSENTE');
    // 09/12/2026: foto tirada com os ladrilhos ainda carregando não batia com a de antes do clique
    // (IMAGEM_SC_MUDOU_SEM_RESPOSTA). Espera as imagens prontas e duas fotos iguais seguidas.
    await frame.waitForFunction(() => [...document.querySelectorAll('.rc-imageselect-tile img')]
      .every(e => e.complete && e.naturalWidth > 0), { timeout: 8000 }).catch(() => {});
    let imagemBytes = Buffer.from(await grade.screenshot());
    for (let i = 0; i < 8; i++) {
      await new Promise(r => setTimeout(r, esperaEstavelMs));
      const outra = Buffer.from(await grade.screenshot());
      if (hash(outra) === hash(imagemBytes)) break;
      imagemBytes = outra;
    }
    const imagem = imagemBytes.toString('base64');
    // 09/12/2026: comparar fotos pixel a pixel acusava "imagem mudou" com o mesmo desafio (2 de 2 rodadas
    // no atendente). A identidade do desafio é o endereço das imagens dos ladrilhos + o enunciado: só mudam
    // quando o reCAPTCHA troca o desafio de verdade.
    const assinatura = async () => [await frame.$$eval('.rc-imageselect-tile img', es => es.map(e => e.src).join('|')).catch(() => ''),
      await frame.$eval('.rc-imageselect-instructions', e => e.innerText).catch(() => '')].join('#');
    const assinaturaAntes = await assinatura();
    const instrucao = await frame.$eval('.rc-imageselect-instructions', e => e.innerText);
    const n = await frame.$$eval('.rc-imageselect-tile', es => es.length);
    if (![9, 16].includes(n)) throw Error('GRADE_SC_NAO_HOMOLOGADA');
    await registrar('DESAFIO_VISUAL', { rodada, imagem, instrucao, n });
    const resposta = await classificar({ imagem, instrucao, n, rodada });
    const automatico = ['MODELO_LOCAL_AUTOMATICO', 'GRID_AUTOMATICO_2CAPTCHA'].includes(resposta?.modo);
    if (resposta?.modo === 'GRID_AUTOMATICO_2CAPTCHA') gastos = { custo_externo_reais: null, tarefas: resposta.tarefas, custo_usd: resposta.custo_usd, custo_parcial_usd: resposta.custo_parcial_usd };
    const indices = automatico ? resposta.indices : resposta;
    const nenhuma = resposta?.modo === 'GRID_AUTOMATICO_2CAPTCHA' && resposta.estado === 'SEM_IMAGENS_CORRESPONDENTES';
    if (automatico && !nenhuma && (resposta.estado !== 'CLASSIFICADO' || !indices?.length)) {
      await registrar('CLASSIFICACAO_AUTOMATICA', { rodada, ...resposta });
      return { estado: resposta.estado === 'CATEGORIA_NAO_SUPORTADA' ? 'CATEGORIA_NAO_SUPORTADA' : 'CLASSIFICACAO_SEM_CONFIANCA', ...gastos };
    }
    if (!Array.isArray(indices) || (!indices.length && !nenhuma) || new Set(indices).size !== indices.length || indices.some(i => !Number.isInteger(i) || i < 1 || i > n)) throw Error('CLASSIFICACAO_SC_INVALIDA');
    // Se a imagem mudou durante a inferência, as coordenadas já não pertencem ao desafio.
    const atual = Buffer.from(await grade.screenshot());
    if (await assinatura() !== assinaturaAntes) {
      if (rodada >= Math.min(limiteRodadas, 2)) return { estado: 'IMAGEM_SC_MUDOU_SEM_RESPOSTA', ...gastos };
      // Sem clicar nas coordenadas antigas: pede outro desafio e usa a rodada autorizada que sobra.
      await registrar('IMAGEM_MUDOU_NOVA_RODADA', { rodada });
      await frame.click('#recaptcha-reload-button').catch(() => {});
      await new Promise(r => setTimeout(r, esperaNovaRodadaMs));
      continue;
    }
    if (automatico && resposta.imagem_sha256 !== hash(Buffer.from(imagem, 'base64'))) throw Error('PAREAMENTO_SC_DIVERGENTE');
    await registrar(automatico ? 'CLASSIFICACAO_AUTOMATICA' : 'CLASSIFICACAO_ASSISTIDA',
      { rodada, indices, ...(automatico ? resposta : { modo: 'INSPECAO_VISUAL_LOCAL' }), ...gastos });
    const tiles = await frame.$$('.rc-imageselect-tile');for (const i of indices) await tiles[i - 1].click();
    const dinamico = n === 9 && /quando nao houver mais|when there are none|once there are none/i.test(instrucao.normalize('NFD').replace(/\p{Diacritic}/gu, ''));
    if (dinamico && indices.length) {
      // As células marcadas são substituídas no mesmo desafio. Verificar antes de lê-las de
      // novo gera "Verifique também as novas imagens", não uma recusa final da classificação.
      await frame.waitForFunction(() => !document.querySelector('.rc-imageselect-dynamic-selected')
        && [...document.querySelectorAll('.rc-imageselect-tile img')].every(e => e.complete && e.naturalWidth > 0), { timeout: 12000 });
      let anterior, estavel;
      for (let i = 0; i < 12; i++) {
        const bytes = Buffer.from(await grade.screenshot()), h = hash(bytes);
        if (h !== hash(atual) && h === anterior) { estavel = h;break; }
        anterior = h;await new Promise(r => setTimeout(r, 400));
      }
      if (!estavel) return { estado: 'GRADE_DINAMICA_SC_INDETERMINADA', ...gastos };
      await registrar('GRADE_DINAMICA_ATUALIZADA', { rodada, imagem_sha256: estavel });
      continue;
    }
    await frame.click('#recaptcha-verify-button');
    if (await page.waitForFunction(() => (document.querySelector('[name="g-recaptcha-response"]')?.value.length ?? 0) > 20, { timeout: 6000 }).then(() => true).catch(() => false))
      return { estado: 'TOKEN_NATIVO', modo: automatico ? resposta.modo : 'INSPECAO_VISUAL_LOCAL_ASSISTIDA', rodadas: rodada, duracao_ms: Date.now() - inicio, ...gastos };
    if (await temToken()) return { estado: 'TOKEN_NATIVO', modo: automatico ? resposta.modo : 'INSPECAO_VISUAL_LOCAL_ASSISTIDA', rodadas: rodada, ...gastos };
    const recusa = await frame.evaluate(() => [...document.querySelectorAll('.rc-imageselect-incorrect-response,.rc-imageselect-error-select-more')]
      .filter(e => { const r = e.getBoundingClientRect(), s = getComputedStyle(e);return r.width && r.height && s.visibility !== 'hidden' && s.display !== 'none'; })
      .map(e => e.innerText).join(' ').slice(0, 500));
    await registrar('RETORNO_DESAFIO', { rodada, token_presente: false, recusa_visivel: recusa });
    if (recusa) {
      if (rodada >= Math.min(limiteRodadas, 2)) return { estado: 'DESAFIO_SC_RECUSADO_SEM_REPETICAO', ...gastos };
      // 09/12/2026: depois de "Tente novamente" o reCAPTCHA troca o desafio na mesma janela. Com rodada
      // autorizada sobrando (no máximo 2), a seguinte lê o desafio novo do zero; antes a 1ª recusa encerrava.
      await registrar('NOVA_RODADA_APOS_RECUSA', { rodada });
      await new Promise(r => setTimeout(r, esperaNovaRodadaMs));
      continue;
    }
  }
  return { estado: 'LIMITE_VISUAL_SEM_TOKEN', ...gastos };
}

/**
 * Modo token (09/12/2026): em vez de classificar imagens, pede ao 2Captcha o token do reCAPTCHA v2
 * (RecaptchaV2TaskProxyless, mesmo caminho da CEAT em produção) e o põe no `g-recaptcha-response`.
 * O SC usa reCAPTCHA v2 comum (api2, render explícito, sem callback). A grade por imagem errava por
 * variações do desafio (recusa, grade dinâmica, troca de imagem). Uma tarefa por pedido.
 */
export async function resolverTokenSc(page, { registrar, chave, fetchImpl = fetch, dormir = ms => new Promise(r => setTimeout(r, ms)),
  agora = Date.now, tetoMs = 120000 } = {}) {
  if (typeof registrar !== 'function' || typeof chave !== 'string' || chave.length < 16) throw Error('TOKEN_SC_SEM_ORCAMENTO');
  const anchor = page.frames().find(f => f.url().includes('/recaptcha/') && f.url().includes('/anchor'));
  const sitekey = anchor ? new URL(anchor.url()).searchParams.get('k') : null;
  if (!sitekey || !/^[\w-]{20,60}$/.test(sitekey)) return { estado: 'SITEKEY_SC_AUSENTE', custo_externo_reais: 0, tarefas: 0 };
  const api = async (rota, dados) => (await fetchImpl('https://api.2captcha.com/' + rota, { method: 'POST', redirect: 'error',
    headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ clientKey: chave, ...dados }), signal: AbortSignal.timeout(20000) })).json();
  await registrar('TOKEN_RESERVADO', { sitekey });
  const criada = await api('createTask', { task: { type: 'RecaptchaV2TaskProxyless', websiteURL: page.url(), websiteKey: sitekey } }).catch(() => ({}));
  await registrar('TOKEN_CRIADO', { task_id: criada.taskId ?? null, erro: criada.errorCode ?? null });
  if (!criada.taskId || criada.errorId) return { estado: 'TOKEN_SC_RECUSADO', custo_externo_reais: null, tarefas: 1, custo_usd: null };
  let r;
  for (const fim = agora() + tetoMs; agora() < fim;) {
    await dormir(5000);
    try { r = await api('getTaskResult', { taskId: criada.taskId }); } catch { r = undefined;continue; }
    if (r?.errorId || r?.status === 'ready') break;
  }
  const custo = typeof r?.cost === 'string' && /^\d+(?:\.\d+)?$/.test(r.cost) ? Number(r.cost) : null;
  const token = r?.status === 'ready' ? (r.solution?.gRecaptchaResponse ?? r.solution?.token ?? null) : null;
  await registrar('TOKEN_RETORNO', { task_id: criada.taskId, pronto: !!token, erro: r?.errorCode ?? null, custo_usd: custo });
  const gastos = { custo_externo_reais: null, tarefas: 1, custo_usd: custo, custo_parcial_usd: custo ?? 0 };
  if (typeof token !== 'string' || token.length < 20) return { estado: 'TOKEN_SC_SEM_SOLUCAO', ...gastos };
  await page.evaluate(t => {
    for (const el of document.querySelectorAll('textarea[name="g-recaptcha-response"]')) { el.value = t;el.innerHTML = t; }
    // Script que pergunte ao widget (e não ao campo) recebe o mesmo token.
    if (window.grecaptcha && typeof window.grecaptcha.getResponse === 'function') window.grecaptcha.getResponse = () => t;
  }, token);
  const presente = await page.evaluate(() => (document.querySelector('[name="g-recaptcha-response"]')?.value.length ?? 0) > 20);
  return presente ? { estado: 'TOKEN_NATIVO', modo: 'TOKEN_2CAPTCHA', rodadas: 1, ...gastos } : { estado: 'TOKEN_SC_NAO_APLICADO', ...gastos };
}
