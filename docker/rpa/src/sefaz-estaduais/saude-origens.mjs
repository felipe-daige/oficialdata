/** Alcance por GET, processo DF e prova histórica: nenhum deles é canário emissor. */
import { get } from 'node:https';
import { rootCertificates } from 'node:tls';
import { readFile } from 'node:fs/promises';
import { verificarEntregasCe } from '../sefaz-ce/monitor.mjs';

const entradas = {
  CE: 'https://consultapublica.sefaz.ce.gov.br/certidaonegativa/preparar-consultar',
  DF: 'https://ww1.receita.fazenda.df.gov.br/cidadao/certidoes/Certidao',
  MA: 'https://sistemas1.sefaz.ma.gov.br/certidoes/jsp/emissaoCertidaoNegativa/emissaoCertidaoNegativa.jsf',
};

// Sem cookies, Bearer, redirects ou leitura de captcha. O elo MA é o mesmo AIA já
// usado pelo provider PHP; mantém verificação de hostname e raiz do sistema.
export async function lerOrigem(uf) {
  if (!Object.hasOwn(entradas, uf)) throw Error('ORIGEM_FORA_DA_SONDA');
  const ca = uf === 'MA' ? [...rootCertificates, await readFile(new URL(
    '../../cadeias/globalsign-gcc-r3-dv-tls-ca-2020.pem', import.meta.url), 'utf8')] : undefined;
  return new Promise((resolve, reject) => {
    const req = get(entradas[uf], { ca, rejectUnauthorized: true, timeout: 8000 }, res => {
      // Só status/latência. Não persiste HTML, ViewState, cookies ou Location.
      const http = res.statusCode;res.destroy();resolve(http);
    });
    req.on('timeout', () => req.destroy(Error('TEMPO_ORIGEM')));
    req.on('error', reject);
  });
}

export function provaHistorica(prova, agoraMs) {
  const instante = Date.parse(prova?.conferido_em ?? '');
  if (!Number.isFinite(instante) || instante > agoraMs || !/^[a-f0-9]{64}$/.test(prova?.sha256 ?? '')
    || prova?.ambiente !== 'HOMOLOGACAO_PRIVADA') return { estado: 'SEM_PROVA_REGISTRADA' };
  return { estado: 'ULTIMA_ENTREGA_CONFERIDA', ambiente: prova.ambiente,
    conferido_em: new Date(instante).toISOString(), sha256: prova.sha256,
    idade_segundos: Math.floor((agoraMs - instante) / 1000), disponibilidade_atual: 'NAO_MEDIDA' };
}

export async function amostrarOrigens({ token, fetchImpl = fetch, origemGet = lerOrigem,
  lerProvas = () => readFile('/estado/sefaz-estaduais/monitor-passivo/provas-funcionais.json', 'utf8'),
  agora = () => Date.now() } = {}) {
  let provas = {};try { provas = JSON.parse(await lerProvas()); } catch {}
  const resultado = { emissao: false, login: false, captcha: false, gate_aberto: false };
  let processo = { estado: 'SEM_RESPOSTA', funcional: 'NAO_MEDIDO' };
  try {
    const r = await fetchImpl('http://rpa-cjf:3020/estado', { method: 'GET',
      headers: { Authorization: `Bearer ${token}` }, signal: AbortSignal.timeout(5000) });
    const j = r.ok ? await r.json() : {};
    if (j.df?.estado === 'SEM_SESSAO' && j.gate_aberto === false
      && /^[a-f0-9]{8}-[a-f0-9]{12}$/.test(j.revisao ?? '') && !j.sp && !j.pe && !j.pb && !j.ap)
      processo = { estado: 'ATENDENTE_RESPONDE', funcional: 'NAO_MEDIDO' };
  } catch {}
  let processoCe = { estado: 'SEM_RESPOSTA', funcional: 'NAO_MEDIDO' };
  try {
    const r = await fetchImpl('http://rpa-cjf:3023/estado', { method: 'GET',
      headers: { Authorization: `Bearer ${token}` }, signal: AbortSignal.timeout(5000) });
    const j = r.ok ? await r.json() : {};
    if (j.ce?.estado === 'SEM_SESSAO' && j.gate_aberto === false && /^[a-f0-9]{20}$/.test(j.revisao ?? '')
      && !j.sp && !j.pe && !j.df && !j.am && !j.pb && !j.ap) processoCe = { estado: 'ATENDENTE_RESPONDE', funcional: 'NAO_MEDIDO' };
  } catch {}
  await Promise.all(['DF', 'MA', 'CE'].map(async uf => {
    const inicio = agora();let origem;
    try {
      const http = await origemGet(uf);
      origem = { http, estado: http >= 200 && http < 300 ? 'HTTP_ACESSIVEL' : 'HTTP_SEM_SUCESSO',
        formulario_e_emissao: 'NAO_MEDIDOS' };
    } catch { origem = { estado: 'FALHA_DE_TRANSPORTE', formulario_e_emissao: 'NAO_MEDIDOS' }; }
    resultado[uf.toLowerCase()] = {
      processo: uf === 'DF' ? processo : uf === 'CE' ? processoCe : { estado: 'PROVIDER_HTTP_SEM_ATENDENTE_PROPRIO' },
      origem: { ...origem, decorrido_ms: Math.max(0, agora() - inicio) },
      funcional: uf === 'CE' ? await verificarEntregasCe({ token, provas: provas.CE?.entregas, fetchImpl, agora }) : provaHistorica(provas[uf], agora()),
    };
  }));
  return resultado;
}
