import { CODIGO, FalhaRpa } from '../../erros.js';

/** O chamador fecha o contexto em finally; o prazo HTTP é sempre maior que este prazo da ação. */
export async function prazoVm(tarefa, ms) {
  let timer;
  try {
    return await Promise.race([tarefa(), new Promise((_, rejeitar) => {
      timer = setTimeout(() => rejeitar(new FalhaRpa(CODIGO.TIMEOUT, 'prazo da ação VM excedido')), ms);
    })]);
  } finally { clearTimeout(timer); }
}
