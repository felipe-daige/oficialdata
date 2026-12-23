/** Reserva durável por pedido; um replay nunca inicia outra emissão ou devolve PDF de outro alvo. */
import { mkdir, readFile, unlink, writeFile } from 'node:fs/promises';
import { join, isAbsolute } from 'node:path';
import { createHash } from 'node:crypto';

export function criarRegistroPedidos(diretorio, { cpfPe = false } = {}) {
  if (!isAbsolute(diretorio ?? '')) throw Error('DIRETORIO_PEDIDOS_INVALIDO');
  return async (uf, corpo, executar) => {
    const documento = String(corpo?.documento ?? '').replace(/[.\/-]/g, '');
    const id = corpo?.pedido_id;
    const falha = codigo => ({ estado: 'FALHA', codigo, recuperavel: false });
    if (!['AP', 'SP', 'PE', 'PB', 'DF', 'AM', 'CE', 'AL'].includes(uf) || !/^[a-f0-9]{8}-[a-f0-9]{4}-[45][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i.test(id ?? '')
      // CPF em SP e no atendente da CRF PE.
      || !(/^\d{14}$/.test(documento) || ((uf === 'SP' || (uf === 'PE' && cpfPe)) && /^\d{11}$/.test(documento)))) return falha('PEDIDO_INVALIDO');
    await mkdir(diretorio, { recursive: true, mode: 0o700 });
    const chave = createHash('sha256').update(uf + ':' + id.toLowerCase()).digest('hex');
    const arquivo = join(diretorio, chave + '.json');
    const dados = { uf, documento, pedido_id: id.toLowerCase(), estado: 'RESERVADO',
      iniciado_em: new Date().toISOString() };
    try { await writeFile(arquivo, JSON.stringify(dados), { flag: 'wx', mode: 0o600 }); }
    catch (e) {
      if (e.code !== 'EEXIST') throw e;
      try {
        const anterior = JSON.parse(await readFile(arquivo, 'utf8'));
        if (anterior.documento !== documento || anterior.uf !== uf) return falha('PEDIDO_ID_CONFLITANTE');
        return falha('PEDIDO_JA_RECEBIDO_CONFERIR_RESULTADO');
      } catch { return falha('REGISTRO_PEDIDO_A_CONFERIR'); }
    }
    // AM e DF só confirmam zero envios após encerrar a sessão e liberar o próprio diretório.
    const resultado = await executar();
    if (['AM', 'DF'].includes(uf) && resultado?.estado === 'FALHA'
      && resultado.codigo === uf + '_NADA_ENVIADO' && resultado.posts === 0) {
      await unlink(arquivo);
      return resultado;
    }
    await writeFile(arquivo, JSON.stringify({ ...dados, concluido_em: new Date().toISOString(),
      estado: ['SUCESSO', 'POSITIVA', 'POSITIVA_COM_EFEITO_NEGATIVA', 'IRREGULARIDADES_SEM_PDF'].includes(resultado?.estado) ? 'CONCLUIDO' : 'CONFERIR_RESULTADO',
      sha256: /^[a-f0-9]{64}$/.test(resultado?.sha256 ?? '') ? resultado.sha256 : null,
      // Motivo da falha para conferência posterior (16/12/2026: sem ele, o PE exigiu nova medição na origem).
      codigo: /^[A-Z0-9_]{1,80}$/.test(resultado?.codigo ?? '') ? resultado.codigo : undefined }), { mode: 0o600 });
    return resultado;
  };
}
