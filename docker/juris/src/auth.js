import { timingSafeEqual } from 'node:crypto';

/**
 * `Authorization: Bearer <token>` em tempo constante. Rede interna é topologia, não autenticação.
 * Token configurado vazio recusa tudo — nunca "sem token = aberto".
 */
export const tokenValido = (cabecalho, token) => {
  if (!token) return false;
  const achado = /^Bearer (.+)$/.exec(cabecalho ?? '');
  if (!achado) return false;
  const recebido = Buffer.from(achado[1]);
  const esperado = Buffer.from(token);
  return recebido.length === esperado.length && timingSafeEqual(recebido, esperado);
};
