/** Checkbox nativo da sessão; sem serviço pago, token injetado ou refresh de desafio. */
export async function resolverNativoSc(page, { registrar, classificar, limiteRodadas = 2 } = {}) {
  const temToken = () => page.evaluate(() => (document.querySelector('[name="g-recaptcha-response"]')?.value.length ?? 0) > 20);
  const anchor = page.frames().find(f => f.url().includes('/recaptcha/') && f.url().includes('/anchor'));
  if (!anchor) throw Error('CHECKBOX_SC_AUSENTE');
  const inicio = Date.now();await anchor.click('.recaptcha-checkbox-border');
  if (await page.waitForFunction(() => (document.querySelector('[name="g-recaptcha-response"]')?.value.length ?? 0) > 20, { timeout: 8000 }).then(() => true).catch(() => false))
    return { estado: 'TOKEN_NATIVO', modo: 'CHECKBOX_SEM_CLASSIFICACAO', duracao_ms: Date.now() - inicio, custo_externo_reais: 0 };
  if (!classificar) return { estado: 'DESAFIO_VISUAL_PENDENTE', custo_externo_reais: 0 };
  // Classificador injetado é explicitamente assistido no piloto; não torna o job autônomo.
  for (let rodada = 1; rodada <= Math.min(limiteRodadas, 2); rodada++) {
    const frame = page.frames().find(f => f.url().includes('/recaptcha/') && f.url().includes('/bframe'));
    if (!frame) throw Error('DESAFIO_SC_AUSENTE');
    // A sonda mostrou 9tiles visíveis, mas não o antigo contêiner rc-imageselect-target.
    await frame.waitForSelector('.rc-imageselect-tile', { visible: true, timeout: 10000 });
    const tile = await frame.$('.rc-imageselect-tile');
    const gradeHandle = await tile.evaluateHandle(e => e.closest('table'));
    const grade = gradeHandle.asElement();if (!grade) throw Error('GRADE_SC_AUSENTE');
    const imagem = Buffer.from(await grade.screenshot()).toString('base64');
    const instrucao = await frame.$eval('.rc-imageselect-instructions', e => e.innerText);
    const n = await frame.$$eval('.rc-imageselect-tile', es => es.length);
    if (![9, 16].includes(n)) throw Error('GRADE_SC_NAO_HOMOLOGADA');
    await registrar('DESAFIO_VISUAL', { rodada, imagem, instrucao, n });
    const indices = await classificar({ imagem, instrucao, n, rodada });
    if (!Array.isArray(indices) || !indices.length || new Set(indices).size !== indices.length || indices.some(i => !Number.isInteger(i) || i < 1 || i > n)) throw Error('CLASSIFICACAO_SC_INVALIDA');
    await registrar('CLASSIFICACAO_ASSISTIDA', { rodada, indices, modo: 'INSPECAO_VISUAL_LOCAL', custo_externo_reais: 0 });
    const tiles = await frame.$$('.rc-imageselect-tile');for (const i of indices) await tiles[i - 1].click();
    await frame.click('#recaptcha-verify-button');
    if (await page.waitForFunction(() => (document.querySelector('[name="g-recaptcha-response"]')?.value.length ?? 0) > 20, { timeout: 6000 }).then(() => true).catch(() => false))
      return { estado: 'TOKEN_NATIVO', modo: 'INSPECAO_VISUAL_LOCAL_ASSISTIDA', rodadas: rodada, duracao_ms: Date.now() - inicio, custo_externo_reais: 0 };
    if (await temToken()) throw Error('ESTADO_SC_INCONSISTENTE');
  }
  return { estado: 'LIMITE_VISUAL_SEM_TOKEN', custo_externo_reais: 0 };
}
