import { existsSync, readFileSync, writeFileSync } from 'node:fs';

import { log } from './log.js';

/**
 * Estado da ponte que PRECISA sobreviver a reinício.
 *
 * 🔴 Esta é a peça anti-banimento mais importante do container, e o motivo é contraintuitivo:
 * quando o Telegram responde `FLOOD_WAIT_600`, ele está dizendo "espere 600s". O servidor DELE
 * lembra do prazo; o nosso processo, não. Reiniciar o container zera a memória local e a próxima
 * mensagem sai dentro da punição — que é exatamente o comportamento que faz uma conta sair de
 * "limitada por um tempo" para "banida". Persistir o prazo em disco tira do restart o poder de
 * cavar mais fundo o buraco.
 *
 * Os contadores também são persistidos pelo mesmo motivo: teto diário que zera a cada deploy não
 * é teto diário.
 */
const CAMINHO = process.env.PONTE_ESTADO_ARQUIVO || '/estado/estado.json';

const VAZIO = {
  // Até quando não se envia nada. Vem de FLOOD_WAIT.
  pausado_ate: null,
  pausa_motivo: null,
  // Congelamento por decisão: PEER_FLOOD e amigos. Só sai por mão humana.
  congelado: false,
  congelado_motivo: null,
  congelado_em: null,
  // Instantes (ms) dos envios, para as três janelas.
  envios: [],
  flood_waits: 0,
};

let cache = null;

export const ler = () => {
  if (cache) return cache;

  try {
    cache = existsSync(CAMINHO)
      ? { ...VAZIO, ...JSON.parse(readFileSync(CAMINHO, 'utf8')) }
      : { ...VAZIO };
  } catch (e) {
    // Estado ilegível não pode virar "pode enviar à vontade": o lado seguro do erro é o restritivo.
    log('warn', 'estado ilegível, assumindo congelado', { erro: e.message });
    cache = { ...VAZIO, congelado: true, congelado_motivo: 'ESTADO_ILEGIVEL' };
  }

  return cache;
};

export const gravar = (mudancas) => {
  const novo = { ...ler(), ...mudancas };

  // Só o que cabe nas janelas: o arquivo não pode crescer sem fim.
  novo.envios = (novo.envios ?? []).filter((t) => Date.now() - t < 24 * 3600 * 1000);

  writeFileSync(CAMINHO, JSON.stringify(novo, null, 2), { mode: 0o600 });
  cache = novo;

  return novo;
};

export const registrarEnvio = () => gravar({ envios: [...ler().envios, Date.now()] });

export const pausar = (segundos, motivo) => {
  const ate = new Date(Date.now() + segundos * 1000).toISOString();

  log('warn', 'ponte pausada', { ate, motivo, segundos });

  return gravar({ pausado_ate: ate, pausa_motivo: motivo, flood_waits: ler().flood_waits + 1 });
};

export const congelar = (motivo) => {
  log('error', 'ponte CONGELADA', { motivo });

  return gravar({ congelado: true, congelado_motivo: motivo, congelado_em: new Date().toISOString() });
};

export const descongelar = () =>
  gravar({ congelado: false, congelado_motivo: null, congelado_em: null, pausado_ate: null, pausa_motivo: null, flood_waits: 0 });

export const pausaRestante = () => {
  const ate = ler().pausado_ate;
  if (!ate) return 0;

  return Math.max(0, Math.ceil((new Date(ate).getTime() - Date.now()) / 1000));
};

/** @returns {{minuto: number, hora: number, dia: number}} */
export const contagens = () => {
  const agora = Date.now();
  const envios = ler().envios ?? [];

  return {
    minuto: envios.filter((t) => agora - t < 60_000).length,
    hora: envios.filter((t) => agora - t < 3_600_000).length,
    dia: envios.filter((t) => agora - t < 86_400_000).length,
  };
};
