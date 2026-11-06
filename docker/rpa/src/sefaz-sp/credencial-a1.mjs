/**
 * Par TLS do A1 em PEM, extraído do PKCS12 **sem passar pelo disco**.
 *
 * 🔴 Por que existe, medido em 06/11,16h25: a cadeia chegou ao formulário do certificado no gov.br
 * e o POST morreu em `Unsupported PKCS12 PFX data` — o Node 22 roda OpenSSL 3, que recusa a cifra
 * antiga do nosso `empresa.pfx` quando o arquivo é passado como `pfx` para o TLS. O `openssl
 * pkcs12 -legacy` lê o mesmo arquivo sem reclamar (é o que `lerCertificadoPublicoSe` já fazia para
 * o certificado público), então a saída é extrair chave e cadeia por ali e entregar `{key, cert}`
 * ao TLS. **Não converte, não regrava e não toca o arquivo da empresa**, que está montado somente
 * para leitura.
 *
 * 🔴 A senha vai por **descritor de arquivo**, nunca em `argv`: argumento de linha de comando é
 * legível por qualquer processo da máquina em `ps`. A chave privada existe só na memória deste
 * processo, e `resumoParTlsSp` — o que vai para o artefato — conta bytes, nunca conteúdo.
 */
import { spawn } from 'node:child_process';

const BLOCO_CHAVE = /-----BEGIN (?:RSA |EC )?PRIVATE KEY-----[\s\S]*?-----END (?:RSA |EC )?PRIVATE KEY-----/;
const BLOCO_CERT = /-----BEGIN CERTIFICATE-----[\s\S]*?-----END CERTIFICATE-----/g;

/**
 * Lê o PKCS12 e devolve `{ chave, certificado }` em PEM. `executar` é injetado para o teste
 * conferir a forma da chamada sem depender do openssl da máquina.
 */
export async function lerParTlsSp(pfx, senha, { executar = spawn, legado = true } = {}) {
  const argumentos = ['pkcs12', ...(legado ? ['-legacy'] : []), '-in', pfx, '-nodes', '-passin', 'fd:3'];
  const processo = executar('openssl', argumentos, { stdio: ['ignore', 'pipe', 'pipe', 'pipe'] });

  const saida = await new Promise((resolve, reject) => {
    const fora = [], errado = [];
    processo.on('error', reject);
    processo.stdout.on('data', b => fora.push(b));
    processo.stderr.on('data', b => errado.push(b));
    processo.on('close', codigo => {
      if (codigo !== 0) {
        // Só o código e a primeira linha do stderr: nada de ecoar entrada nem despejar o resto.
        const pista = Buffer.concat(errado).toString('utf8').split('\n')[0].slice(0, 120);
        return reject(Error('A1_SP_OPENSSL_FALHOU:' + codigo + (pista ? ' ' + pista : '')));
      }
      resolve(Buffer.concat(fora).toString('utf8'));
    });
    const canalSenha = processo.stdio?.[3];
    if (canalSenha) canalSenha.end(String(senha ?? '') + '\n');
  });

  const chave = saida.match(BLOCO_CHAVE)?.[0];
  if (!chave) throw Error('A1_SP_SEM_CHAVE');
  const certificados = saida.match(BLOCO_CERT) ?? [];
  if (!certificados.length) throw Error('A1_SP_SEM_CERTIFICADO');

  // Cadeia inteira: a folha primeiro, e as intermediárias que o PKCS12 trouxer logo atrás.
  return { chave: chave + '\n', certificado: certificados.join('\n') + '\n' };
}

/** O que pode ir ao artefato: tamanho e contagem, nunca chave, cadeia ou senha. */
export function resumoParTlsSp({ chave, certificado } = {}) {
  return {
    bytes_chave: Buffer.byteLength(chave ?? ''),
    certificados: (String(certificado ?? '').match(BLOCO_CERT) ?? []).length,
    origem: 'pkcs12-legacy-em-memoria',
  };
}
