/** GridTask SC: orçamento nominal, somente recorte/instrução, sem criar token nem solver alternativo. */
import { createHash } from 'node:crypto';
export function criarClassificadorSc({ chave, autorizado = false, maximo = 2, fetchImpl = fetch,
  dormir = ms => new Promise(r => setTimeout(r, ms)), agora = Date.now } = {}) {
  if (!autorizado || typeof chave !== 'string' || chave.length < 16 || !Number.isInteger(maximo) || maximo < 1 || maximo > 2) throw Error('ORCAMENTO_GRID_SC_AUSENTE');
  let tarefas = 0, custo = 0, conhecido = true;
  const resumo = () => ({ tarefas, custo_usd: conhecido ? custo : null, custo_parcial_usd: custo });
  const api = async (rota, dados) => {
    const r = await fetchImpl('https://api.2captcha.com/' + rota, { method: 'POST', redirect: 'error',
      headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ clientKey: chave, ...dados }), signal: AbortSignal.timeout(20000) });
    if (!r.ok) throw Error('GRID_SC_HTTP');return r.json();
  };
  const classificar = async ({ imagem, instrucao, n }, registrar) => {
    if (typeof registrar !== 'function' || tarefas >= maximo || ![9, 16].includes(n)
      || typeof imagem !== 'string' || imagem.length > 820000 || !/^[A-Za-z0-9+/]+={0,2}$/.test(imagem) || Buffer.from(imagem, 'base64').length > 600 * 1024
      || typeof instrucao !== 'string' || instrucao.length > 2000 || /\d[\d.\/-]{9,}\d/.test(instrucao)) throw Error('GRID_SC_FORA_DO_LIMITE');
    const numero = ++tarefas, hash = createHash('sha256').update(Buffer.from(imagem, 'base64')).digest('hex');
    // Reserva antes de createTask; timeout de criação nunca gera nova criação automática.
    await registrar('GRID_RESERVADA', { numero, imagem_sha256: hash, n, instrucao });
    let criada, r;
    try {
      criada = await api('createTask', { task: { type: 'GridTask', body: imagem, comment: instrucao, rows: Math.sqrt(n), columns: Math.sqrt(n), canNoAnswer: 1 } });
      await registrar('GRID_CRIADA', { numero, task_id: criada.taskId ?? null, erro: criada.errorCode ?? null });
      if (!criada.taskId || criada.errorId) throw Error('GRID_SC_CRIACAO_RECUSADA');
      const fim = agora() + 90000;
      while (agora() < fim) {
        await dormir(3000);
        // A tarefa já foi criada (e paga): uma consulta ilegível no meio da espera (página de erro HTML
        // do 2Captcha, medida em 07/12 e 09/12/2026, ou HTTP fora de 2xx) não perde a tarefa; consulta de novo.
        try { r = await api('getTaskResult', { taskId: criada.taskId }); } catch { r = undefined;continue; }
        if (r.errorId || r.status === 'ready') break;
      }
    } catch (e) {
      conhecido = false;await registrar('GRID_INDETERMINADA', { numero, task_id: criada?.taskId ?? null, custo_usd: null });throw Error('GRID_SC_SEM_REPETICAO');
    }
    const valor = typeof r?.cost === 'string' && /^\d+(?:\.\d+)?$/.test(r.cost) ? r.cost : null;
    if (valor === null) conhecido = false;else custo += Number(valor);
    const indices = r?.status === 'ready' && !r.errorId && Array.isArray(r.solution?.click) ? r.solution.click : [];
    const nenhuma = r?.status === 'ready' && !r.errorId && r.solution?.click === 'No_matching_images';
    const resultado = { estado: indices.length ? 'CLASSIFICADO' : nenhuma ? 'SEM_IMAGENS_CORRESPONDENTES' : 'GRID_SEM_SOLUCAO', modo: 'GRID_AUTOMATICO_2CAPTCHA',
      indices, imagem_sha256: hash, task_id: criada.taskId, custo_tarefa_usd: valor, ...resumo() };
    await registrar('GRID_RETORNO', { numero, ...resultado });return resultado;
  };
  classificar.resumo = resumo;
  classificar.pago = true;
  classificar.limite = maximo;
  return classificar;
}
