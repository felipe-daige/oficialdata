/** Somente imagem/instrução ao 2Captcha. Sem token comprado, cookies, CNPJ ou retry de createTask. */
export function criarClassificadorAl({ chave, fetchImpl = fetch, dormir = ms => new Promise(r => setTimeout(r, ms)), agora = Date.now } = {}) {
  if (typeof chave !== 'string' || chave.length < 16) throw Error('CLASSIFICADOR_AL_NAO_CONFIGURADO');
  const api = async (rota, dados) => {
    const r = await fetchImpl('https://api.2captcha.com/' + rota, { method: 'POST', redirect: 'error',
      headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ clientKey: chave, ...dados }), signal: AbortSignal.timeout(15000) });
    if (!r.ok) throw Error('CLASSIFICADOR_AL_HTTP');return r.json();
  };
  return async ({ tipo, imagem, instrucao, referencia, linhas, colunas, maximo_cliques }, registrar = async () => {}) => {
    if (!['CoordinatesTask', 'GridTask'].includes(tipo) || typeof imagem !== 'string' || Buffer.from(imagem, 'base64').length > 600 * 1024
      || typeof instrucao !== 'string' || instrucao.length > 2000) throw Error('IMAGEM_AL_INVALIDA');
    // Na prova04/11 o trabalhador selecionou laços abertos para o enunciado 'fechados'.
    // 21/12/2026: duas respostas erradas no enunciado das rodas com o texto só em português.
    const comentario = /la[çc]os fechados/i.test(instrucao)
      ? instrucao + ' Select only CLOSED loops, with no gap. Do NOT select open shapes. Click inside each closed loop.'
      : /mesmo n[úu]mero de rodas que o exemplo/i.test(instrucao)
        ? instrucao + ' / English: look at the EXAMPLE image (imgInstructions) and count its wheels. Select ONLY the tiles whose vehicle has EXACTLY that same number of wheels. Leave every other tile unselected.'
        : instrucao;
    const task = { type: tipo, body: imagem, comment: comentario,
      ...(tipo === 'GridTask' ? { rows: linhas ?? 3, columns: colunas ?? 3, ...(referencia ? { imgInstructions: referencia } : {}) } : { minClicks: 1, ...(/[íi]cone que [ée] diferente/i.test(instrucao) || maximo_cliques === 1 ? { maxClicks: 1 } : {}) }) };
    await registrar('CLASSIFICACAO_PEDIDO', { tipo, instrucao: comentario, min_cliques: task.minClicks ?? null, max_cliques: task.maxClicks ?? null });
    const criada = await api('createTask', { task });
    await registrar('CLASSIFICACAO_CRIADA', { task_id: criada.taskId ?? null, erro: criada.errorCode ?? null });
    if (!criada.taskId || criada.errorId) return { resposta: null, custo_usd: null, codigo: 'CLASSIFICACAO_RECUSADA' };
    let r;const fim = agora() + 70000;
    while (agora() < fim) {
      await dormir(2000);
      // Tarefa já criada (e paga): consulta ilegível no meio da espera (página HTML de erro do 2Captcha,
      // medida no SC em 07/12 e 09/12/2026, ou HTTP fora de 2xx) não perde a tarefa; consulta de novo.
      try { r = await api('getTaskResult', { taskId: criada.taskId }); } catch { r = undefined;continue; }
      if (r?.errorId || r?.status === 'ready') break;
    }
    return { task_id: criada.taskId, custo_usd: typeof r?.cost === 'string' && /^\d+(?:\.\d+)?$/.test(r.cost) ? r.cost : null,
      resposta: !r?.errorId && r?.status === 'ready' ? (tipo === 'GridTask' ? r.solution?.click : r.solution?.coordinates) : null,
      codigo: r?.errorCode ?? null };
  };
}
