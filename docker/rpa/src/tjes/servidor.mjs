/**
 * Nó delta **TJES** — a certidão negativa e, desde 13/11/2026, o token do AWS WAF dos portais que
 * o exigem (`POST /aws-waf/token`, ver `aws-waf.mjs`). Os dois pela saída residencial.
 *
 * Existe separado do `rpa-1` por um motivo operacional, não de arquitetura: o ES exige credencial
 * de proxy no `environment`, e dar uma env nova ao `rpa-1` significa recriá-lo, o que mata os
 * Chromes de login gov.br (dispositivo confiável, 2FA no celular do dono). Mesma receita do
 * `rpa-cjf`, `rpa-crf` e `rpa-ceat`; roteado por `RpaClient::baseUrlDe()` (`rpa.tjes.base_url`).
 *
 * Uma emissão por vez (`ocupado`): a origem leva 12–45 s e paralelizar só aumenta a chance de o
 * tribunal ver rajada.
 */
import { createServer } from 'node:http';
import { timingSafeEqual } from 'node:crypto';
import { pathToFileURL } from 'node:url';

import { ESTADO } from '../erros.js';
import { log } from '../log.js';
import { obterTokenAwsWaf, validarPedidoWaf } from './aws-waf.mjs';
import { emitirCertidao } from './certidao.mjs';
import { validarPedido } from './pedido.mjs';

export const criarServidor = ({ token = process.env.RPA_TOKEN, emitir = emitirCertidao, tokenWaf = obterTokenAwsWaf } = {}) => {
  if (!token) throw Error('RPA_TOKEN ausente');

  const esperado = Buffer.from(`Bearer ${token}`);
  let ocupado = false;
  // Fila própria do token do WAF: um Chrome por vez (teto de CPU da VPS), sem disputar com a certidão.
  let ocupadoWaf = false;

  const json = (res, http, corpo) => {
    if (res.destroyed) return;
    res.writeHead(http, { 'content-type': 'application/json' });
    res.end(JSON.stringify(corpo));
  };

  return createServer(async (req, res) => {
    if (req.method === 'GET' && req.url === '/vivo') return json(res, 200, { vivo: true });

    const recebido = Buffer.from(req.headers.authorization ?? '');
    if (recebido.length !== esperado.length || !timingSafeEqual(recebido, esperado)) {
      return json(res, 401, { estado: ESTADO.FALHA, codigo: 'NAO_AUTORIZADO' });
    }

    const rotaWaf = req.method === 'POST' && req.url === '/aws-waf/token';

    if (!rotaWaf && (req.method !== 'POST' || req.url !== '/tjes/certidao')) {
      return json(res, 404, { estado: ESTADO.FALHA, codigo: 'ROTA_INEXISTENTE' });
    }

    if (rotaWaf ? ocupadoWaf : ocupado) {
      return json(res, 409, { estado: ESTADO.FALHA, codigo: rotaWaf ? 'WAF_OCUPADO' : 'TJES_OCUPADO' });
    }

    let corpo = '';
    try {
      for await (const parte of req) {
        corpo += parte;
        if (Buffer.byteLength(corpo) > 8192) return json(res, 413, { estado: ESTADO.FALHA, codigo: 'CORPO_EXCESSIVO' });
      }
    } catch {
      return json(res, 400, { estado: ESTADO.FALHA, codigo: 'CORPO_ILEGIVEL' });
    }

    if (rotaWaf) {
      let pedidoWaf = null;
      try { pedidoWaf = validarPedidoWaf(JSON.parse(corpo)); } catch { /* json inválido cai no 422 */ }
      if (!pedidoWaf) return json(res, 422, { estado: ESTADO.FALHA, codigo: 'PARAMETRO_INVALIDO' });

      ocupadoWaf = true;
      try {
        return json(res, 200, await tokenWaf(pedidoWaf));
      } catch (e) {
        log.aviso('aws-waf: token falhou', { codigo: e?.codigo ?? 'DESCONHECIDO', mensagem: e?.message });
        return json(res, 200, {
          estado: ESTADO.FALHA,
          codigo: e?.codigo ?? 'DESCONHECIDO',
          mensagem: e?.message ?? 'falha sem mensagem',
          recuperavel: e?.recuperavel ?? true,
        });
      } finally {
        ocupadoWaf = false;
      }
    }

    let pedido = null;
    try { pedido = validarPedido(JSON.parse(corpo)); } catch { /* json inválido cai no 422 */ }
    if (!pedido) return json(res, 422, { estado: ESTADO.FALHA, codigo: 'PARAMETRO_INVALIDO' });

    ocupado = true;
    try {
      return json(res, 200, await emitir(pedido));
    } catch (e) {
      // `FalhaRpa` traz código e `recuperavel`; erro cru vira DESCONHECIDO recuperável.
      const codigo = e?.codigo ?? 'DESCONHECIDO';
      log.aviso('tjes: pedido falhou', { codigo, mensagem: e?.message });
      return json(res, 200, {
        estado: ESTADO.FALHA,
        codigo,
        mensagem: e?.message ?? 'falha sem mensagem',
        recuperavel: e?.recuperavel ?? true,
        contexto: e?.contexto ?? null,
      });
    } finally {
      ocupado = false;
    }
  });
};

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  criarServidor().listen(Number(process.env.RPA_PORTA ?? 3000), '0.0.0.0');
  log.info('tjes: nó no ar', { porta: Number(process.env.RPA_PORTA ?? 3000) });
}
