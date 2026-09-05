import { mkdir, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

import { config, seletores } from './config.js';
import { log } from './log.js';

/**
 * Invariante 4 — comprovante SEMPRE: HTML bruto + captura de tela de toda corrida.
 *
 * É prova para o cliente e é o único meio de diagnosticar mudança de layout depois do fato: quando
 * o parser quebrar em produção, a página que ele viu já não existe mais no ar.
 *
 * Grava em `storage/app/rpa/`, o mesmo volume que o Laravel monta — assim o `ComprovanteArquivador`
 * que já existe consegue adotar o arquivo na F2 sem transferência nenhuma.
 *
 * Best-effort de propósito: falha ao arquivar NUNCA invalida a corrida (mesma regra de
 * `config('consultas.comprovantes.arquivar')`).
 */
export const arquivar = async (page, { conta, rotulo }) => {
  if (!config.comprovante.ativo) return null;

  const carimbo = new Date().toISOString().replace(/[:.]/g, '-');
  const base = `${conta}__${rotulo}__${carimbo}`;
  const pasta = join(config.comprovante.diretorio, conta);

  try {
    await mkdir(pasta, { recursive: true });

    // O campo de senha é zerado ANTES da captura. O valor digitado não aparece no HTML serializado
    // (é propriedade, não atributo), mas aparece na imagem se o browser desenhar os pontinhos — e
    // o número de caracteres já é informação que não precisa vazar para um arquivo de suporte.
    const seletorSenha = seletores.alvos.onr.login.senha.css;
    await page
      .evaluate((css) => {
        const campo = document.querySelector(css);
        if (campo) campo.value = '';
      }, seletorSenha)
      .catch(() => undefined);

    const html = await page.content();
    await writeFile(join(pasta, `${base}.html`), html, { mode: 0o640 });

    const png = join(pasta, `${base}.png`);
    await page.screenshot({ path: png, fullPage: true });

    return { html: join(pasta, `${base}.html`), imagem: png };
  } catch (e) {
    log.aviso('comprovante não foi arquivado', { conta, rotulo, erro: e.message });
    return null;
  }
};
