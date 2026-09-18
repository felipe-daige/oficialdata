import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { dirname, join } from 'node:path';

import { config } from './config.js';
import { log } from './log.js';

/**
 * Cookie jar persistido em disco — invariante 5: "sessão é recurso único; login é a parte cara e
 * frágil, faz uma vez e usa muitas".
 *
 * Persistir em VOLUME (e não em memória) é o que faz o reinício do container, o recreate do compose
 * e a reciclagem do browser não custarem um login novo. Login novo é justamente onde o reCAPTCHA
 * pode aparecer — cada um evitado é risco a menos.
 *
 * O arquivo nunca leva o e-mail no nome: `contaOnr()` devolve ou o hash da credencial (modo
 * senha) ou o rótulo da conta (modo certificado, onde não há e-mail). Um jar por conta, e é o
 * que impede a sessão de um titular de ser reusada na conta do outro.
 */
const VERSAO = 1;

/**
 * `familia` tem default 'onr' porque o jar nasceu para o ONR e os chamadores dele não passam nada.
 * O DUC (SenhaWeb da Prefeitura de SP) é o segundo morador: mesma máquina, pasta separada — jar de
 * um portal jamais pode ser lido como sessão de outro.
 */
const caminho = (contaId, familia = 'onr') => join(config.estado.diretorio, familia, `${contaId}.json`);

export const carregarSessao = async (contaId, familia = 'onr') => {
  try {
    const bruto = await readFile(caminho(contaId, familia), 'utf8');
    const dados = JSON.parse(bruto);
    if (dados?.versao !== VERSAO || !Array.isArray(dados.cookies)) return null;
    return dados;
  } catch {
    return null;
  }
};

/**
 * `expiraEmDeclarado`: quando o portal DIZ quando a sessão morre, é ele quem manda.
 *
 * A API do PNB devolve `ridigital.expiration` em toda chamada de `verify_token`, e o valor
 * **desliza a cada requisição** — janela de 4 h rolante, medida em 2026-08-19. O TTL de config é só
 * o palpite de quando ninguém disse nada; usar o palpite tendo o número real fazia o container
 * re-logar de hora em hora sem necessidade, e cada login é uma chance de captcha.
 */
export const gravarSessao = async (contaId, cookies, expiraEmDeclarado = null, familia = 'onr', ttlMinutos = null) => {
  const agora = new Date();
  const declarado = expiraEmDeclarado ? Date.parse(expiraEmDeclarado) : NaN;
  const dados = {
    versao: VERSAO,
    contaId,
    cookies,
    renovadaEm: agora.toISOString(),
    expiraEm: Number.isFinite(declarado)
      ? new Date(declarado).toISOString()
      : new Date(agora.getTime() + (ttlMinutos ?? config.onr.sessaoTtlMinutos) * 60_000).toISOString(),
    origemDaValidade: Number.isFinite(declarado) ? 'portal' : 'palpite-de-config',
  };

  const arquivo = caminho(contaId, familia);
  await mkdir(dirname(arquivo), { recursive: true });
  // 0600: o jar É a credencial depois do login. Quem lê o cookie entra sem senha.
  await writeFile(arquivo, JSON.stringify(dados), { mode: 0o600 });
  log.info('sessão gravada', { familia, contaId, cookies: cookies.length, expiraEm: dados.expiraEm });

  return dados;
};

export const descartarSessao = async (contaId, familia = 'onr') => {
  try {
    await writeFile(caminho(contaId, familia), JSON.stringify({ versao: VERSAO, contaId, cookies: [] }), { mode: 0o600 });
  } catch (e) {
    log.aviso('não deu para descartar a sessão', { contaId, erro: e.message });
  }
};

/**
 * A renovação é PROATIVA: a sessão é considerada "para trocar" bem antes de morrer.
 *
 * Descobrir a sessão expirada no meio de um pedido é o cenário que deixa emolumento gasto e pedido
 * órfão — o que a reconciliação da F3 existe para limpar. Melhor gastar um login de graça agora.
 */
export const estadoSessao = (dados, agora = new Date()) => {
  if (!dados || !Array.isArray(dados.cookies) || dados.cookies.length === 0) {
    return { existe: false, viva: false, renovar: true, motivo: 'sem jar' };
  }

  const expiraEm = Date.parse(dados.expiraEm ?? '');
  if (!Number.isFinite(expiraEm)) {
    return { existe: true, viva: false, renovar: true, motivo: 'jar sem validade legível' };
  }

  const renovadaEm = Date.parse(dados.renovadaEm ?? '') || expiraEm - config.onr.sessaoTtlMinutos * 60_000;
  const idadeMs = agora.getTime() - renovadaEm;
  const ttlMs = expiraEm - renovadaEm;
  const gatilhoMs = (ttlMs * config.onr.renovarAosPercentDoTtl) / 100;

  if (agora.getTime() >= expiraEm) {
    return { existe: true, viva: false, renovar: true, motivo: 'expirada', expiraEm: dados.expiraEm };
  }

  return {
    existe: true,
    viva: true,
    renovar: idadeMs >= gatilhoMs,
    motivo: idadeMs >= gatilhoMs ? 'renovação proativa' : 'dentro da janela',
    expiraEm: dados.expiraEm,
    idadeSegundos: Math.round(idadeMs / 1000),
  };
};
