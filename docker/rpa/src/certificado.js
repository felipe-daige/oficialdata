import { execFile } from 'node:child_process';
import { existsSync, mkdirSync, readdirSync, writeFileSync, rmSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { promisify } from 'node:util';

import { config } from './config.js';
import { log } from './log.js';

const exec = promisify(execFile);

const DIR_INTERMEDIARIAS = fileURLToPath(new URL('../intermediarias/', import.meta.url));

/**
 * Intermediárias que a ORIGEM deixa de mandar no handshake.
 *
 * 🔴 O chromium do Linux não busca intermediária faltante pelo AIA (o Chrome do Windows/macOS busca),
 * então servidor com cadeia incompleta dá `ERR_CERT_AUTHORITY_INVALID` aqui e abre normal no
 * navegador do Felipe. Medido em 2026-10-05: `duc.prefeitura.sp.gov.br` entrega só a folha
 * (`*.prefeitura.sp.gov.br`), sem a `Sectigo Public Server Authentication CA OV R36` que o
 * `senhawebsts.` do mesmo órgão manda. Com a intermediária no banco NSS (trust `,,` — não vira
 * raiz, só completa o caminho até a Sectigo R46, que o Chrome já confia) o DUC abre.
 *
 * Um `.pem` por arquivo em `docker/rpa/intermediarias/`; o apelido no NSS é o nome do arquivo.
 */
const importarIntermediarias = async (nssdb, listados) => {
  if (!existsSync(DIR_INTERMEDIARIAS)) return;

  for (const arquivo of readdirSync(DIR_INTERMEDIARIAS).filter((a) => a.endsWith('.pem'))) {
    const apelido = `intermediaria-${arquivo.replace(/\.pem$/, '')}`;
    if (listados.includes(apelido)) continue;

    await exec('certutil', ['-d', `sql:${nssdb}`, '-A', '-n', apelido, '-t', ',,', '-i', `${DIR_INTERMEDIARIAS}${arquivo}`]);
    log.info('intermediária importada no banco NSS', { apelido });
  }
};

/**
 * Certificado digital A1 (e-CNPJ) dentro do chromium, para portal que autentica por mTLS.
 *
 * 🔴 **O chromium do Linux NÃO lê certificado de arquivo.** Ele lê de um banco NSS em
 * `$HOME/.pki/nssdb`, e a escolha do certificado é um modal nativo — invisível ao puppeteer, que
 * fica esperando até o timeout **sem erro legível**. Por isso são DUAS peças, e as duas são
 * obrigatórias:
 *
 * 1. o banco NSS com a chave privada dentro (este arquivo, em tempo de boot);
 * 2. a política `AutoSelectCertificateForUrls`, escrita na IMAGEM (ver Dockerfile), que dispensa o
 *    modal para os hosts declarados.
 *
 * 🔴 **O `CN` do filtro da política é o do EMISSOR e bate letra por letra.** O apelido que o
 * `certutil -L` lista (`… - ICP-Brasil`) NÃO é o CN (`Autoridade Certificadora SERPRORFBv5`). Com o
 * sufixo errado a política carrega, aparece como "Mandatory OK" em `chrome://policy`, e o modal
 * abre assim mesmo — sintoma idêntico ao de não haver certificado. Receita completa e as
 * armadilhas: docs/plataforma/camada-consultas/sefaz-mg-cdt.md §7.
 *
 * A senha do `.pfx` NUNCA vai em `argv` (argumento de processo é legível por qualquer um com
 * `ps`): vai em arquivo temporário de permissão 600, apagado no `finally`.
 */
/**
 * Banco NSS do Chrome com as intermediárias, com ou sem A1. Devolve o `certutil -L` de ANTES da
 * importação (o chamador confere se o A1 já estava lá). Nó sem certificado também precisa disto:
 * o `rpa-sp-iptu` (29/11/2026) não tem A1 e abre o DUC, que tem a cadeia incompleta.
 */
const prepararBancoNss = async (nssdb) => {
  mkdirSync(nssdb, { recursive: true });

  // `-N --empty-password` falha se o banco já existe — e existir é o caso normal do restart.
  if (!existsSync(`${nssdb}/cert9.db`)) {
    await exec('certutil', ['-d', `sql:${nssdb}`, '-N', '--empty-password']);
  }

  const { stdout: antes } = await exec('certutil', ['-d', `sql:${nssdb}`, '-L']).catch(() => ({ stdout: '' }));
  await importarIntermediarias(nssdb, antes).catch((e) =>
    log.aviso('falha ao importar intermediárias no banco NSS', { erro: e.message }),
  );

  return antes;
};

export const prepararCertificado = async () => {
  const { pfx, senha, nssdb } = config.certificado;

  if (!pfx || !existsSync(pfx)) {
    await prepararBancoNss(nssdb).catch((e) =>
      log.aviso('falha ao preparar o banco NSS sem certificado', { erro: e.message }),
    );

    if (!pfx) {
      log.info('certificado A1 não configurado; portal por mTLS fica indisponível');
    } else {
      log.aviso('certificado A1 declarado mas ausente no disco', { pfx });
    }

    return false;
  }

  const arquivoSenha = `${nssdb}/.senha`;

  try {
    const antes = await prepararBancoNss(nssdb);

    if (antes.includes(config.certificado.titular)) {
      log.info('certificado A1 já presente no banco NSS', { titular: config.certificado.titular });
      return true;
    }

    writeFileSync(arquivoSenha, senha ?? '', { mode: 0o600 });
    await exec('pk12util', ['-i', pfx, '-d', `sql:${nssdb}`, '-w', arquivoSenha]);

    log.info('certificado A1 importado no banco NSS', { pfx });
    return true;
  } catch (e) {
    log.aviso('falha ao preparar o certificado A1', { erro: e.message });
    return false;
  } finally {
    try {
      rmSync(arquivoSenha, { force: true });
    } catch {
      // arquivo já removido: nada a fazer
    }
  }
};
