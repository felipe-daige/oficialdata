/** Experimento nominal RR, uma ImageToTextTask; não é fallback do OCR local. */
import { createHash } from 'node:crypto';
export function criarOcrPagoRr({ chave, autorizado = false, fetchImpl = fetch,
  dormir = ms => new Promise(r => setTimeout(r, ms)), agora = Date.now } = {}) {
  if (!autorizado || typeof chave !== 'string' || chave.length < 16) throw Error('OCR_PAGO_RR_SEM_AUTORIZACAO');
  let usada = false;
  const api = async (rota, dados) => {
    const r = await fetchImpl('https://api.2captcha.com/' + rota, { method: 'POST', redirect: 'error',
      headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ clientKey: chave, ...dados }), signal: AbortSignal.timeout(20000) });
    if (!r.ok) throw Error('OCR_PAGO_RR_HTTP');return r.json();
  };
  const ler = async (imagem, registrar) => {
    if (usada || typeof registrar !== 'function' || !Buffer.isBuffer(imagem) || imagem.length < 24 || imagem.length > 128 * 1024
      || imagem.subarray(0, 8).toString('hex') !== '89504e470d0a1a0a' || imagem.readUInt32BE(16) !== 140 || imagem.readUInt32BE(20) !== 39) throw Error('OCR_PAGO_RR_FORA_DO_LIMITE');
    usada = true;const inicio = agora(), sha = createHash('sha256').update(imagem).digest('hex');
    // Uma reserva durável antes da compra. Falha/timeout não cria outra tarefa.
    await registrar('OCR_PAGO_RESERVADA', { imagem_sha256: sha, max_tarefas: 1, fornecedor: '2captcha' });
    let criada, r;
    try {
      criada = await api('createTask', { task: { type: 'ImageToTextTask', body: imagem.toString('base64'), case: false, numeric: 2, minLength: 3, maxLength: 10 } });
      await registrar('OCR_PAGO_CRIADA', { task_id: criada.taskId ?? null, erro: criada.errorCode ?? null });
      if (!criada.taskId || criada.errorId) throw Error('OCR_PAGO_RR_CRIACAO_RECUSADA');
      const fim = agora() + 90000;
      while (agora() < fim) {
        await dormir(3000);r = await api('getTaskResult', { taskId: criada.taskId });
        if (r.errorId || r.status === 'ready') break;
      }
    } catch {
      await registrar('OCR_PAGO_INDETERMINADA', { task_id: criada?.taskId ?? null, custo_usd: null });throw Error('OCR_PAGO_RR_SEM_REPETICAO');
    }
    const custo = typeof r?.cost === 'string' && /^\d+(?:\.\d+)?$/.test(r.cost) ? r.cost : null;
    // O captcha do RR é só letras minúsculas: pedimos `numeric: 2` (só letras) e, se ainda vier dígito,
    // desfazemos as trocas medidas (09/12/2026: "tail" lido como "tai1").
    const bruto = r?.status === 'ready' && !r.errorId && typeof r.solution?.text === 'string' ? r.solution.text.trim().toLowerCase() : '';
    const texto = bruto.replace(/1/g, 'l').replace(/0/g, 'o');
    const resultado = { estado: /^[a-z]{3,10}$/.test(texto) ? 'LEITURA_AUTOMATICA' : 'OCR_SEM_CONSENSO', texto,
      imagem_sha256: sha, motor: '2CAPTCHA_IMAGE_TO_TEXT', duracao_ms: agora() - inicio, task_id: criada.taskId,
      custo_usd: custo, custo_externo_reais: null };
    await registrar('OCR_PAGO_RETORNO', resultado);return resultado;
  };
  ler.pago = true;ler.fornecedor = '2captcha';ler.limite = 1;return ler;
}
