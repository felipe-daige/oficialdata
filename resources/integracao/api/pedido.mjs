// Salve como oficialdata.mjs. Execute somente no backend (Node.js 22+).
// Uso: await consultarOficialData(pedido.id, process.env.OFICIALDATA_TOKEN, dadosDaConsulta);
// pedido.id é o ID interno já existente no ERP, nunca CPF/CNPJ.
import { randomUUID, createHash } from 'node:crypto';
import { mkdir, open, readFile, rename, unlink } from 'node:fs/promises';
import { join } from 'node:path';

export async function consultarOficialData(pedidoId, token, dados = __DADOS_JSON__) {
  if (!pedidoId || !token) throw new Error('Informe o ID interno do pedido e o token.');
  const endpoint = __ENDPOINT_JSON__;
  const diretorio = join(process.cwd(), '.oficialdata-pedidos');
  await mkdir(diretorio, { recursive: true, mode: 0o700 });
  const nome = createHash('sha256').update(endpoint + ':' + pedidoId).digest('hex');
  const arquivo = join(diretorio, nome + '.json');
  // Uma execução por pedido. Não apague uma trava enquanto outra execução estiver ativa.
  const trava = await open(arquivo + '.lock', 'wx', 0o600);
  const salvar = async (pedido) => {
    const temporario = arquivo + '.tmp';
    const fd = await open(temporario, 'w', 0o600);
    try { await fd.writeFile(JSON.stringify(pedido)); await fd.sync(); }
    finally { await fd.close(); }
    await rename(temporario, arquivo);
  };
  try {
    let pedido;
    try { pedido = JSON.parse(await readFile(arquivo, 'utf8')); }
    catch (erro) {
      if (erro.code !== 'ENOENT') throw erro;
      pedido = { chave: randomUUID(), criadoEm: Date.now(), dados, protocolo: null };
      await salvar(pedido); // Guarda ANTES de enviar: falha de rede não perde a chave.
    }
    if (JSON.stringify(pedido.dados) !== JSON.stringify(dados)) {
      throw new Error('Este pedido já tem outros dados. Use outro ID para uma nova emissão.');
    }
    if (!pedido.protocolo && Date.now() - pedido.criadoEm >= __JANELA_MS__) {
      throw new Error('Prazo de repetição vencido. Confira o histórico antes de criar outro pedido.');
    }
    const url = pedido.protocolo
      ? __BASE_JSON__ + '/v1/consultas/' + encodeURIComponent(pedido.protocolo)
      : endpoint;
    const resposta = await fetch(url, {
      method: pedido.protocolo ? 'GET' : 'POST',
      headers: {
        Authorization: 'Bearer ' + token, Accept: 'application/json',
        ...(!pedido.protocolo && { 'Content-Type': 'application/json', 'Idempotency-Key': pedido.chave }),
      },
      ...(!pedido.protocolo && { body: JSON.stringify(pedido.dados) }),
      signal: AbortSignal.timeout(30000),
    });
    const corpo = await resposta.json();
    if (!resposta.ok) {
      // 409/429: aguarde Retry-After; timeout: repita depois com o MESMO pedidoId.
      throw new Error('HTTP ' + resposta.status + ': ' + JSON.stringify(corpo));
    }
    if (!pedido.protocolo) {
      const protocolo = corpo.data?.[0]?.protocolo;
      if (corpo.code !== 202 || !protocolo) throw new Error(JSON.stringify(corpo));
      pedido.protocolo = String(protocolo);
      await salvar(pedido);
    }
    // code 202: chame novamente após intervalo_consulta_segundos; será apenas GET.
    // code 200/6xx: confira o desfecho no corpo. Nunca crie outro POST para acompanhar.
    return { protocolo: pedido.protocolo, resposta: corpo };
  } finally {
    await trava.close();
    await unlink(arquivo + '.lock');
  }
}
