/** O 2Captcha classifica imagens; o token permanece no Chrome. Não compra token pronto. */
export const validarSolucao = (task, solution) => {
  if (task.type === 'GridTask') {
    if (!Array.isArray(solution?.click)) throw new Error('CLASSIFICACAO_ILEGIVEL');
    const max = task.rows * task.columns;
    if (solution.click.some(n => !Number.isInteger(n) || n < 1 || n > max)) {
      throw new Error('CLASSIFICACAO_ILEGIVEL');
    }
    return { click: [...new Set(solution.click)] };
  }
  if (task.type === 'CoordinatesTask') {
    if (!Array.isArray(solution?.coordinates) || solution.coordinates.length === 0) {
      throw new Error('CLASSIFICACAO_ILEGIVEL');
    }
    return { coordinates: solution.coordinates.map(p => {
      if (!Number.isFinite(p.x) || !Number.isFinite(p.y) || p.x < 0 || p.y < 0) {
        throw new Error('CLASSIFICACAO_ILEGIVEL');
      }
      return { x: p.x, y: p.y };
    }) };
  }
  throw new Error('DESAFIO_NAO_SUPORTADO');
};

export const classificar = async (task, {
  chave = process.env.TWOCAPTCHA_KEY,
  prazo = Date.now() + 70000,
  fetchApi = fetch,
  dormir = ms => new Promise(r => setTimeout(r, ms)),
  registrar,
} = {}) => {
  if (!chave) throw new Error('CREDENCIAL_AUSENTE');
  if (!registrar) throw new Error('LEDGER_AUSENTE');
  if (!['GridTask', 'CoordinatesTask'].includes(task.type)) throw new Error('DESAFIO_NAO_SUPORTADO');
  if (Date.now() >= prazo) throw new Error('TIMEOUT');
  const post = async (rota, dados) => {
    const r = await fetchApi(`https://api.2captcha.com/${rota}`, {
      method: 'POST', headers: { 'content-type': 'application/json' },
      body: JSON.stringify({ clientKey: chave, ...dados }),
      signal: AbortSignal.timeout(Math.max(1, Math.min(20000, prazo - Date.now()))),
    });
    if (!r.ok) throw new Error(`CLASSIFICADOR_HTTP_${r.status}`);
    return r.json();
  };
  // Nunca repetir createTask: timeout de rede pode esconder uma tarefa já criada/faturada.
  await registrar({ evento: 'solicitada', tipo: task.type });
  const criada = await post('createTask', { task });
  await registrar({ evento: 'criada', tipo: task.type, taskId: criada.taskId ?? null,
    errorCode: criada.errorCode ?? null });
  if (criada.errorId || !criada.taskId) throw new Error('CLASSIFICADOR_RECUSOU');
  while (Date.now() < prazo) {
    await dormir(Math.min(2000, Math.max(1, prazo - Date.now())));
    if (Date.now() >= prazo) break;
    const r = await post('getTaskResult', { taskId: criada.taskId });
    if (r.errorId || r.status === 'ready') {
      await registrar({ evento: 'resultado', taskId: criada.taskId, status: r.status ?? null,
        errorCode: r.errorCode ?? null, custo_usd: r.cost ?? null });
      // Sem solução não é recusa da conta: quem chama pede outro desafio dentro das rodadas que restam.
      if (r.errorId) throw new Error(r.errorCode === 'ERROR_CAPTCHA_UNSOLVABLE' ? 'CLASSIFICADOR_SEM_SOLUCAO' : 'CLASSIFICADOR_RECUSOU');
      return validarSolucao(task, r.solution);
    }
  }
  await registrar({ evento: 'prazo-esgotado', taskId: criada.taskId, custo_usd: null });
  throw new Error('TIMEOUT');
};
