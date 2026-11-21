/** Domínio TJSP SP. A infraestrutura fornece a aba exclusiva e a trava da instância. */
export const ENTRADA = 'https://eproc1g.tjsp.jus.br/eproc/';
const texto = s => String(s ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
export function classificar({ url, html = '' }) {
  let u; try { u = new URL(url); } catch { return 'DESCONHECIDA'; }
  if (u.protocol !== 'https:') return 'DESCONHECIDA';
  if (['sso.tjsp.jus.br', 'certificado-sso.tjsp.jus.br'].includes(u.hostname)) return 'SSO';
  if (u.hostname !== 'eproc1g.tjsp.jus.br' || !u.pathname.startsWith('/eproc/')) return 'DESCONHECIDA';
  const t = texto(html);
  if (/sua sessao foi encerrada|sessao expirada/.test(t)
    || /<input[^>]+type\s*=\s*["']?password/.test(t)) return 'ENCERRADA';
  if (/captcha|autenticacao de dois fatores|codigo de verificacao/.test(t)) return 'DESCONHECIDA';
  return /painel jus postulandi/.test(t) || (/consulta processual/.test(t) && /consultar processos/.test(t))
    ? 'VIVA' : 'DESCONHECIDA';
}
export function proximoIntervaloMs(rand = Math.random) {
  const r = rand();
  if (!Number.isFinite(r) || r < 0 || r > 1) throw Error('Intervalo inválido');
  return Math.round((7 + 11 * r) * 60000);
}
export function proximoEstado({ sessao, classificacao, jaReentrou }) {
  if (classificacao === 'VIVA') return { sessao: 'VIVA', reentrar: false, novoEpisodio: sessao !== 'VIVA' };
  if (['ENCERRADA', 'SSO'].includes(classificacao)) {
    return { sessao: 'EXPIRADA', reentrar: sessao === 'VIVA' && !jaReentrou, novoEpisodio: false };
  }
  return { sessao: 'DESCONHECIDA', reentrar: false, novoEpisodio: false };
}
export const sessaoAposFalhaDeConexao = () => 'SEM_CONEXAO';
const iso = v => v == null ? null : new Date(v).toISOString();
export function montarBatimento({ sessao, logadaDesde, ultimaVisita, reentrou, visitas, agora }) {
  return { ts: iso(agora), sessao, logada_desde: iso(logadaDesde), ultima_visita: iso(ultimaVisita),
    reentrou: Boolean(reentrou), visitas };
}

/** Não abre Chrome/CDP nem aceita diálogos. porta.exclusivo usa a lease central.
 * porta.visitarEntrada() retorna {url,html}; nunca submete busca ou autenticação.
 * registrar recebe somente dados sanitizados; erros crus/HTML/URLs nunca saem.
 */
export function criarMantenedor({ porta, registrar, agora = Date.now }) {
  let sessao = 'DESCONHECIDA', logadaDesde = null, ultimaVisita = null;
  let visitas = 0, reentrou = false, jaReentrou = false, emVisita = false;
  const batimento = () => montarBatimento({ sessao, logadaDesde, ultimaVisita, reentrou, visitas, agora: agora() });
  return {
    batimento,
    async visitar() {
      if (emVisita) return { adiada: true, motivo: 'VISITA_EM_CURSO' };
      emVisita = true;
      let classificacao = 'DESCONHECIDA';
      reentrou = false;
      try {
        await porta.exclusivo(async () => {
          classificacao = classificar(await porta.visitarEntrada());
          let proximo = proximoEstado({ sessao, classificacao, jaReentrou });
          if (proximo.reentrar) {
            jaReentrou = true;
            classificacao = classificar(await porta.visitarEntrada());
            reentrou = classificacao === 'VIVA';
            proximo = proximoEstado({ sessao, classificacao, jaReentrou });
          }
          if (proximo.novoEpisodio) logadaDesde = agora();
          sessao = proximo.sessao;
          if (sessao === 'VIVA') jaReentrou = false;
          else logadaDesde = null;
        });
      } catch (e) {
        sessao = e?.code === 'CONEXAO_INDISPONIVEL' ? 'SEM_CONEXAO' : 'DESCONHECIDA';
        logadaDesde = null;
      } finally { emVisita = false; }
      ultimaVisita = agora(); visitas++;
      const sinal = batimento();
      await registrar({ ...sinal, classificacao,
        viva_ha_min: logadaDesde == null ? null : Math.floor((agora() - logadaDesde) / 60000) });
      return sinal;
    },
  };
}

/** Laço desacoplado: heartbeat não depende do tempo da navegação. Cancelamento
 * não encerra navegador; o adaptador deve limitar cada operação e liberar a lease.
 */
export async function manter({ mantenedor, publicar, signal, intervalo = proximoIntervaloMs,
  heartbeatMs = 60000, esperar = ms => new Promise(r => setTimeout(r, ms)) }) {
  if (!signal || heartbeatMs < 1) throw Error('Cancelamento e intervalo obrigatórios');
  let erroPublicacao = null, publicando = false;
  const publicarSeguro = async () => {
    if (publicando) return;
    publicando = true;
    try { await publicar(mantenedor.batimento()); } catch (e) { erroPublicacao = e; }
    finally { publicando = false; }
  };
  await publicarSeguro();
  const timer = setInterval(publicarSeguro, heartbeatMs);
  try {
    while (!signal.aborted) {
      if (erroPublicacao) throw Error('Publicação de batimento indisponível');
      await mantenedor.visitar();
      await publicarSeguro();
      let restante = intervalo();
      while (restante > 0 && !signal.aborted) {
        const passo = Math.min(restante, 1000); await esperar(passo); restante -= passo;
      }
    }
    if (erroPublicacao) throw Error('Publicação de batimento indisponível');
  } finally { clearInterval(timer); }
}
