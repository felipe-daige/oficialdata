/** Manutenção experimental da APLICAÇÃO SIDEB. Não autentica, emite ou exporta cookies. */
import { readFile, mkdir, open, rename, unlink, appendFile, writeFile } from 'node:fs/promises';
import { pathToFileURL } from 'node:url';
import { pedidoPermitidoNaSonda } from './sonda.mjs';
import { processoSpConfere } from './servico.mjs';
import { observarRedeManutencaoSp } from './rede-manutencao.mjs';
import { metadadosCamadasSp } from './camadas.mjs';

export const EMISSOR_SP = 'https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/EmitirECND';
export const DIRETORIO_MANTER_SP = '/estado/sefaz-sp/manter';
export function metadadosCookiesSp(cookies, anteriores = []) {
  return cookies.filter(c => c.domain === 'www4.fazenda.sp.gov.br' && c.path === '/SIDEB/CertidaoNegativaDebitos'
    && /^FedAuth(?:C?\d+)?$/.test(c.name)).map(c => ({ nome: c.name, dominio: c.domain, caminho: c.path,
    expira: c.expires < 0 ? null : new Date(c.expires * 1000).toISOString(), sessao: c.session === true,
    alterado: anteriores.some(a => a.name === c.name && a.domain === c.domain && a.path === c.path)
      ? anteriores.find(a => a.name === c.name && a.domain === c.domain && a.path === c.path).value !== c.value : null }));
}
export function classificarManutencaoSp(r) {
  if (r?.http === 200 && r?.mesma_rota && r?.formulario && r?.sair && !r?.erro) return 'APLICACAO_ATIVA';
  if (r?.http === 0 || r?.login) return 'REENTRADA_NECESSARIA';
  return 'VERIFICACAO_INDETERMINADA';
}

/** RPC limitada ao CDP loopback existente; falhas não imprimem payloads/URLs/tokens. */
export async function conectarCdpManterSp({ browserURL = 'http://127.0.0.1:9346' } = {}) {
  const endpoint = new URL(browserURL);
  if (endpoint.protocol !== 'http:' || endpoint.hostname !== '127.0.0.1' || !/^\d+$/.test(endpoint.port)
    || endpoint.username || endpoint.password || endpoint.pathname !== '/' || endpoint.search || endpoint.hash) throw Error('CDP_SP_DIVERGENTE');
  const j = await (await fetch(endpoint.origin + '/json/version', { signal: AbortSignal.timeout(3000) })).json();
  const u = new URL(j.webSocketDebuggerUrl);
  if (u.protocol !== 'ws:' || !['127.0.0.1', 'localhost'].includes(u.hostname) || u.port !== endpoint.port
    || u.username || u.password || u.search || u.hash) throw Error('CDP_SP_DIVERGENTE');
  const ws = new WebSocket(u.href), pendentes = new Map(), ouvintes = new Set();let seq = 0;
  const encerrar = () => { for (const p of pendentes.values()) { clearTimeout(p.timer);p.reject(Error('CDP_SP_ENCERRADO')); }pendentes.clear(); };
  ws.addEventListener('message', ev => {
    const e = JSON.parse(ev.data), p = pendentes.get(e.id);
    if (p) { clearTimeout(p.timer);pendentes.delete(e.id);e.error ? p.reject(Error('CDP_SP_ERRO')) : p.resolve(e.result); }
    else if (e.method) for (const f of ouvintes) f(e);
  });
  ws.addEventListener('close', encerrar);ws.addEventListener('error', encerrar);
  await new Promise((resolve, reject) => {
    const t = setTimeout(() => { ws.close();reject(Error('CDP_SP_TEMPO_SOCKET')); }, 4000);
    ws.addEventListener('open', () => { clearTimeout(t);resolve(); }, { once: true });
    ws.addEventListener('error', () => { clearTimeout(t);reject(Error('CDP_SP_SOCKET')); }, { once: true });
  });
  return {
    send(method, params = {}, sessionId) { return new Promise((resolve, reject) => {
      const id = ++seq, timer = setTimeout(() => { pendentes.delete(id);reject(Error('CDP_SP_TEMPO_COMANDO')); }, 8000);
      pendentes.set(id, { resolve, reject, timer });ws.send(JSON.stringify({ id, method, params, ...(sessionId ? { sessionId } : {}) }));
    }); }, ouvir(f) { ouvintes.add(f);return () => ouvintes.delete(f); }, fechar() { encerrar();ws.close(); },
  };
}

const EXP_DOM = `JSON.stringify({http:performance.getEntriesByType('navigation')[0]?.responseStatus??null,
 mesma_rota:location.href.split('?')[0]===${JSON.stringify(EMISSOR_SP)},
 formulario:!!document.querySelector('#formEmitir #tipoDocumento'),
 sair:[...document.querySelectorAll('button')].some(e=>e.innerText.trim()==='Sair'),
 login:location.hostname==='sso.acesso.gov.br'&&location.pathname.startsWith('/login'),
 erro:/HTTP ERROR 500|Failed to resume the session|Cookie not found|Problema \\(20\\)/i.test(document.body?.innerText??'')})`;
const EXP_GET = `(async()=>{try{const r=await fetch(${JSON.stringify(EMISSOR_SP)},
 {method:'GET',credentials:'same-origin',redirect:'manual',cache:'no-store',signal:AbortSignal.timeout(5000)});
 const t=r.status===200?await r.text():'';const d=new DOMParser().parseFromString(t,'text/html');
 return JSON.stringify({http:r.status,mesma_rota:r.url.split('?')[0]===${JSON.stringify(EMISSOR_SP)},
 formulario:!!d.querySelector('#formEmitir #tipoDocumento'),sair:[...d.querySelectorAll('button')].some(e=>e.textContent.trim()==='Sair'),
 erro:/HTTP ERROR 500|Failed to resume the session|Cookie not found|Problema \\(20\\)/i.test(d.body?.textContent??'')});
 }catch{return JSON.stringify({erro:true});}})()`;
export const expressaoGetManutencaoSp = EXP_GET;

/** Uma rodada: GET autenticado ou uma reentrada regular, nunca interage com login. */
export async function manterAplicacaoSp({ cdp, pagina, salvarPagina, esperar = ms => new Promise(r => setTimeout(r, ms)) }) {
  let session, target, proprio = false, remove, rede, bloqueados = 0;
  const antes = (await cdp.send('Storage.getCookies')).cookies;
  try {
    if (pagina?.target) {
      try {
        const t = (await cdp.send('Target.getTargetInfo', { targetId: pagina.target })).targetInfo;
        if (t.type === 'page' && t.url.split('?')[0] === EMISSOR_SP) { target = t.targetId;proprio = true; }
      } catch { /* A aba criada pelo mantenedor pode ter sido fechada pelo operador. */ }
    }
    if (!target) { target = (await cdp.send('Target.createTarget', { url: 'about:blank', background: true })).targetId;proprio = true;await salvarPagina({ target }); }
    session = (await cdp.send('Target.attachToTarget', { targetId: target, flatten: true })).sessionId;
    rede = observarRedeManutencaoSp(cdp, session);await cdp.send('Network.enable', {}, session);
    remove = cdp.ouvir(e => {
      if (e.sessionId !== session || e.method !== 'Fetch.requestPaused') return;
      const r = e.params.request, permitido = pedidoPermitidoNaSonda(r.url, r.method);
      if (!permitido) { bloqueados++;rede.registrarBloqueio(r.url, r.method); }
      cdp.send(permitido ? 'Fetch.continueRequest' : 'Fetch.failRequest', { requestId: e.params.requestId,
        ...(!permitido ? { errorReason: 'Aborted' } : {}) }, session).catch(() => {});
    });
    await cdp.send('Page.enable', {}, session);await cdp.send('Fetch.enable', { patterns: [{ urlPattern: '*', requestStage: 'Request' }] }, session);
    const avaliar = async expression => {
      const r = await cdp.send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true }, session);
      if (r.exceptionDetails || typeof r.result?.value !== 'string') throw Error('LEITURA_SP_INDETERMINADA');
      return JSON.parse(r.result.value);
    };
    let r, reentrou = false;
    const info = await cdp.send('Target.getTargetInfo', { targetId: target });
    if (info.targetInfo.url.split('?')[0] === EMISSOR_SP) r = await avaliar(EXP_GET);
    if (classificarManutencaoSp(r) !== 'APLICACAO_ATIVA') {
      reentrou = true;await cdp.send('Page.navigate', { url: EMISSOR_SP }, session);
      const limite = Date.now() + 20000;
      for (let i = 0; i < 20 && Date.now() < limite; i++) {
        await esperar(500);try { r = await avaliar(EXP_DOM); } catch { continue; }
        if (r.login || r.erro || classificarManutencaoSp(r) === 'APLICACAO_ATIVA') break;
      }
    }
    const estado = classificarManutencaoSp(r) === 'APLICACAO_ATIVA' ? 'APLICACAO_ATIVA'
      : r?.login ? 'AGUARDANDO_INTERVENCAO_HUMANA' : 'VERIFICACAO_INDETERMINADA';
    const depois = (await cdp.send('Storage.getCookies')).cookies;
    if (estado !== 'APLICACAO_ATIVA' && proprio) { await cdp.send('Target.closeTarget', { targetId: target });await salvarPagina(null); }
    return { estado, http: r?.http ?? null,
      conteudo_autenticado: { mesma_rota: r?.mesma_rota === true, formulario: r?.formulario === true,
        sair: r?.sair === true, erro: r?.erro === true, login: r?.login === true },
      reentrada_regular: reentrou, requisicoes_bloqueadas: bloqueados,
      diagnostico_rede: rede.resumo(),
      cookies_aplicacao: metadadosCookiesSp(depois, antes),
      camadas_autenticacao: { antes: metadadosCamadasSp(antes), depois: metadadosCamadasSp(depois, antes),
        limite: 'Metadados de cliente; não provam TTL nem renovação no servidor.' }, emissao: false, login_automatico: false,
      limite: 'GET de manutenção experimental; TTL interno, renovação e capacidade sustentada ainda em medição.' };
  } finally {
    if (session) { await cdp.send('Fetch.disable', {}, session).catch(() => {});await cdp.send('Target.detachFromTarget', { sessionId: session }).catch(() => {}); }
    remove?.();rede?.fechar();
  }
}

/**
 * Sela o estado persistido de uma rodada.
 *
 * 🔴 Rodada pausada ou adiada NÃO observa nada: `executarRodadaSp` devolve o estado anterior com
 * `requisicoes_nesta_rodada: 0` e nenhuma rede acontece. Reescrever `observado_em` com a hora de
 * agora fazia uma observação de 03/11,20h22 parecer de hoje — e é justamente o campo em que um
 * alarme de silêncio olharia, então o alarme leria frescor inexistente. A hora da tentativa do
 * timer passa a ser `tentado_em`; `observado_em` só anda quando houve rede, e
 * `sem_observacao_desde` diz desde quando ninguém mais olhou de verdade.
 */
export function selarEstadoManterSp({ r, anterior, agora = new Date() }) {
  const em = agora.toISOString();
  const observou = r.requisicoes_nesta_rodada !== 0 && !String(r.estado ?? '').startsWith('ADIADO_');
  const ativo = r.estado === 'APLICACAO_ATIVA';
  return { ...r, tentado_em: em,
    observado_em: observou ? em : anterior?.observado_em ?? null,
    sem_observacao_desde: observou ? null : anterior?.sem_observacao_desde ?? em,
    ultimo_sucesso_em: ativo ? em : anterior?.ultimo_sucesso_em ?? null,
    verificacao_rede_em: observou ? em : anterior?.verificacao_rede_em ?? null,
    vivo_desde: ativo ? anterior?.vivo_desde ?? em : null, gate_aberto: false,
    intervalo_experimental_segundos: 300,
    // Medido no próprio tráfego de 06/11,17h32: o IdP de SP pede `max_age=3600` ao gov.br, então a
    // sessão tem teto de uma hora por PROTOCOLO. GET de manutenção não renova nada: 13 leituras
    // autenticadas em 51min14s e a sessão caiu igual (03/11,20h17→20h22).
    vigencia_conhecida: 'TETO_DECLARADO_PELO_IDP_SP_max_age_3600; GET_DE_MANUTENCAO_NAO_RENOVA; INTERVALO_E_EXPERIMENTO_NAO_SLA',
    concorrencia_emissora: 'NAO_HOMOLOGADA_EXECUTAR_SOMENTE_COM_EMISSOR_OCIOSO' };
}

/** O ledger guarda transição e observação real; eco de pausa não vira linha (826 iguais, 1,1 MB). */
export function deveRegistrarObservacaoSp(estado, anterior) {
  if (!anterior) return true;
  if (estado.estado !== anterior.estado) return true;
  return estado.observado_em !== (anterior.observado_em ?? null);
}

export async function executarRodadaSp({ anterior, estadoAtendente, verificarProcesso, executar }) {
  if (anterior?.pausado) return { ...anterior, requisicoes_nesta_rodada: 0 };
  const a = await estadoAtendente();
  if (a.sp?.ocupado || a.sp?.estado !== 'CONEXAO_EXISTENTE') return { estado: 'ADIADO_ATENDENTE', emissao: false };
  if (!await verificarProcesso()) return { estado: 'ADIADO_IDENTIDADE_OU_ATO', emissao: false };
  const b = await estadoAtendente();
  if (b.sp?.ocupado || b.sp?.estado !== 'CONEXAO_EXISTENTE') return { estado: 'ADIADO_ATENDENTE', emissao: false };
  const r = await executar();
  return { ...r, pausado: r.estado === 'AGUARDANDO_INTERVENCAO_HUMANA' || r.estado === 'VERIFICACAO_INDETERMINADA' };
}

async function main() {
  const { config } = await import('../config.js');
  const dir = DIRETORIO_MANTER_SP, pid = Number(process.env.RPA_SEFAZ_SP_PID), inicio = process.env.RPA_SEFAZ_SP_INICIO;
  if (!Number.isInteger(pid) || pid < 2 || !/^\d+$/.test(inicio ?? '')) throw Error('IDENTIDADE_SP_NAO_CONFIGURADA');
  await mkdir(dir, { recursive: true, mode: 0o700 });
  await mkdir('/estado/sefaz-sp/sonda-isolada', { recursive: true, mode: 0o700 });
  const lock = '/estado/sefaz-sp/sonda-isolada/operacao.lock';let fd, cdp;
  try { fd = await open(lock, 'wx', 0o600); } catch (e) { if (e.code === 'EEXIST') { console.log('MANTER_SP_ADIADO_OCUPADO');return; }throw e; }
  const ler = async nome => { try { return JSON.parse(await readFile(dir + '/' + nome, 'utf8')); } catch (e) { if (e.code === 'ENOENT') return null;throw e; } };
  const salvar = async (nome, obj) => { const tmp = `${dir}/${nome}.${process.pid}.tmp`;await writeFile(tmp, JSON.stringify(obj), { flag: 'wx', mode: 0o600 });await rename(tmp, dir + '/' + nome); };
  try {
    const anterior = await ler('estado.json');
    // Só o operador retoma após tratar o motivo; o timer nunca limpa uma pausa.
    const contextoAnterior = process.argv.includes('--retomar-apos-humano') ? { ...anterior, pausado: false } : anterior;
    const r = await executarRodadaSp({ anterior: contextoAnterior,
      estadoAtendente: async () => { const r = await fetch('http://127.0.0.1:3018/estado', { headers: { Authorization: `Bearer ${config.token}` }, signal: AbortSignal.timeout(3000) });if (!r.ok) throw Error('ATENDENTE_SP_SEM_RESPOSTA');return r.json(); },
      verificarProcesso: async () => {
        const args = (await readFile(`/proc/${pid}/cmdline`, 'utf8')).split('\0');
        const ticks = (await readFile(`/proc/${pid}/stat`, 'utf8')).split(') ')[1].split(' ')[19];
        try { await readFile('/estado/sefaz-sp/atos/ato-a-conferir.json');return false; } catch (e) { if (e.code !== 'ENOENT') throw e; }
        return ticks === inicio && processoSpConfere(args, '/estado/chromes/sefaz-sp-isolado-20261102/perfil', '9346');
      }, executar: async () => { cdp = await conectarCdpManterSp();return manterAplicacaoSp({ cdp, pagina: await ler('pagina.json'), salvarPagina: p => salvar('pagina.json', p) }); },
    });
    const estado = selarEstadoManterSp({ r, anterior });
    await salvar('estado.json', estado);
    if (deveRegistrarObservacaoSp(estado, anterior)) await appendFile(dir + '/observacoes.jsonl', JSON.stringify(estado) + '\n', { mode: 0o600 });
    console.log(JSON.stringify(estado));
  } catch {
    const estado = { estado: 'VERIFICACAO_INDETERMINADA', pausado: true, emissao: false,
      login_automatico: false, observado_em: new Date().toISOString(), tentado_em: new Date().toISOString(),
      gate_aberto: false, motivo: 'FALHA_TECNICA_SEM_REPETICAO_DE_LOGIN; CONFERIR_ANTES_DE_RETOMAR' };
    await salvar('estado.json', estado);await appendFile(dir + '/observacoes.jsonl', JSON.stringify(estado) + '\n', { mode: 0o600 });
    console.log(JSON.stringify(estado));
  } finally { cdp?.fechar();await fd.close();await unlink(lock); }
}
if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) main().catch(() => { console.error('MANTER_SP_INTERROMPIDO');process.exitCode = 2; });
