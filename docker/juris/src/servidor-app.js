import { createServer } from 'node:http';

import { tokenValido } from './auth.js';
import { validarBusca } from './busca.js';
import { particoes } from './schema.js';

/**
 * Rotas do nó. Fábrica sem porta fixa para os testes subirem em porta efêmera.
 * F0: `/buscar` valida o contrato e devolve vazio — o motor híbrido entra na F1.
 */
const LIMITE_CORPO = 64 * 1024;

const responder = (res, status, corpo) => {
  res.writeHead(status, { 'content-type': 'application/json; charset=utf-8' });
  res.end(JSON.stringify(corpo));
};

const lerCorpo = (req) =>
  new Promise((ok, falha) => {
    const partes = [];
    let tamanho = 0;
    let estourou = false;
    req.on('data', (pedaco) => {
      if (estourou) return;
      tamanho += pedaco.length;
      if (tamanho > LIMITE_CORPO) {
        estourou = true;
        falha(Object.assign(new Error('corpo acima de 64 KB'), { status: 413 }));
        return;
      }
      partes.push(pedaco);
    });
    req.on('end', () => {
      if (!estourou) ok(Buffer.concat(partes).toString('utf8'));
    });
    req.on('error', falha);
  });

const saude = async (pool) => {
  try {
    const ext = await pool.query("SELECT extversion FROM pg_extension WHERE extname = 'vector'");
    const tabela = await pool.query("SELECT to_regclass('public.decisoes') IS NOT NULL AS existe");
    return {
      status: 200,
      corpo: {
        ok: true,
        db: true,
        pgvector: ext.rows[0]?.extversion ?? null,
        schema: tabela.rows[0].existe,
        particoes: tabela.rows[0].existe ? await particoes(pool) : [],
      },
    };
  } catch (e) {
    return { status: 503, corpo: { ok: false, db: false, erro: e.code ?? e.message } };
  }
};

export const criarServidor = ({ pool, token }) =>
  createServer(async (req, res) => {
    try {
      const { pathname } = new URL(req.url, 'http://juris');

      if (req.method === 'GET' && pathname === '/vivo') return responder(res, 200, { ok: true });

      if (!tokenValido(req.headers.authorization, token)) {
        return responder(res, 401, { erro: 'token inválido' });
      }

      if (req.method === 'GET' && pathname === '/saude') {
        const { status, corpo } = await saude(pool);
        return responder(res, status, corpo);
      }

      if (req.method === 'POST' && pathname === '/buscar') {
        let corpo;
        try {
          corpo = JSON.parse(await lerCorpo(req));
        } catch (e) {
          if (e.status === 413) {
            responder(res, 413, { erro: e.message });
            req.resume();
            return undefined;
          }
          return responder(res, 400, { erro: 'JSON inválido' });
        }
        const validado = validarBusca(corpo);
        if (validado.erro) return responder(res, 400, { erro: validado.erro });
        return responder(res, 200, { resultados: [], total: 0, consulta: validado.consulta, motor: 'f0-vazio' });
      }

      return responder(res, 404, { erro: 'rota inexistente' });
    } catch (e) {
      console.error(JSON.stringify({ evento: 'falha-interna', erro: e.message }));
      if (!res.headersSent) responder(res, 500, { erro: 'falha interna' });
      return undefined;
    }
  });
