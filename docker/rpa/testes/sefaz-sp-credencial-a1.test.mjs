import test from 'node:test';import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { EventEmitter } from 'node:events';
import { PassThrough } from 'node:stream';
import { mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { createSecureContext } from 'node:tls';
import { lerParTlsSp, resumoParTlsSp } from '../src/sefaz-sp/credencial-a1.mjs';

const SENHA = 'senha-de-teste-123';

/** PKCS12 com a cifra ANTIGA, que é o formato do nosso A1 real e o que o Node 22 recusa. */
function pfxLegado() {
  const dir = mkdtempSync(join(tmpdir(), 'a1-sp-'));
  const k = join(dir, 'k.pem'), c = join(dir, 'c.pem'), p = join(dir, 'legado.pfx');
  const req = spawnSync('openssl', ['req', '-x509', '-newkey', 'rsa:2048', '-keyout', k, '-out', c,
    '-days', '2', '-nodes', '-subj', '/CN=teste-a1-sp']);
  const exp = spawnSync('openssl', ['pkcs12', '-export', '-legacy', '-inkey', k, '-in', c, '-out', p,
    '-passout', 'pass:' + SENHA]);
  if (req.status !== 0 || exp.status !== 0) { rmSync(dir, { recursive: true, force: true });return null; }

  return { pfx: p, limpar: () => rmSync(dir, { recursive: true, force: true }) };
}

test('SP extrai chave e certificado do PKCS12 que o Node recusa como pfx', async t => {
  const f = pfxLegado();
  if (!f) return t.skip('openssl sem provider legacy nesta máquina');
  try {
    // Prova de que a fixture é mesmo o caso real: o caminho `pfx` do Node morre nela.
    assert.throws(() => createSecureContext({ pfx: readFileSync(f.pfx), passphrase: SENHA }),
      /Unsupported PKCS12 PFX data/);

    const par = await lerParTlsSp(f.pfx, SENHA);
    assert.match(par.chave, /^-----BEGIN (RSA )?PRIVATE KEY-----/);
    assert.match(par.certificado, /^-----BEGIN CERTIFICATE-----/);
    // E o par extraído é aceito pelo mesmo TLS que recusou o pfx — é isso que destrava o mTLS.
    assert.doesNotThrow(() => createSecureContext({ key: par.chave, cert: par.certificado }));
  } finally { f.limpar(); }
});

test('SP recusa senha errada sem jamais ecoar a senha', async t => {
  const f = pfxLegado();
  if (!f) return t.skip('openssl sem provider legacy nesta máquina');
  try {
    await assert.rejects(lerParTlsSp(f.pfx, 'senha-errada'), e => {
      assert.match(e.message, /A1_SP_OPENSSL_FALHOU/);
      assert.equal(e.message.includes('senha-errada'), false, 'mensagem nao pode conter a senha');

      return true;
    });
  } finally { f.limpar(); }
});

test('SP recusa arquivo ausente', async () => {
  await assert.rejects(lerParTlsSp('/caminho/que/nao/existe.pfx', SENHA), /A1_SP_OPENSSL_FALHOU|ENOENT/);
});

test('SP passa a senha por descritor, nunca por argumento de linha de comando', async () => {
  let visto = null;
  await lerParTlsSp('/x.pfx', 'segredo', {
    executar: (programa, argumentos, opcoes) => {
      visto = { programa, argumentos, opcoes };

      return fingirOpenssl('-----BEGIN PRIVATE KEY-----\nk\n-----END PRIVATE KEY-----\n'
        + '-----BEGIN CERTIFICATE-----\nc\n-----END CERTIFICATE-----\n');
    },
  });
  assert.equal(visto.programa, 'openssl');
  // A senha em `argv` apareceria em `ps` para qualquer processo da máquina.
  assert.equal(visto.argumentos.some(a => String(a).includes('segredo')), false);
  assert.ok(visto.argumentos.includes('fd:3'));
  assert.equal(visto.opcoes.stdio[3], 'pipe');
});

test('SP recusa saída sem chave ou sem certificado', async () => {
  await assert.rejects(lerParTlsSp('/x.pfx', 's', {
    executar: () => fingirOpenssl('-----BEGIN CERTIFICATE-----\nc\n-----END CERTIFICATE-----\n'),
  }), /A1_SP_SEM_CHAVE/);
  await assert.rejects(lerParTlsSp('/x.pfx', 's', {
    executar: () => fingirOpenssl('-----BEGIN PRIVATE KEY-----\nk\n-----END PRIVATE KEY-----\n'),
  }), /A1_SP_SEM_CERTIFICADO/);
});

test('SP junta a cadeia inteira quando o PKCS12 traz intermediárias', async () => {
  const par = await lerParTlsSp('/x.pfx', 's', {
    executar: () => fingirOpenssl('-----BEGIN PRIVATE KEY-----\nk\n-----END PRIVATE KEY-----\n'
      + '-----BEGIN CERTIFICATE-----\nfolha\n-----END CERTIFICATE-----\n'
      + '-----BEGIN CERTIFICATE-----\nintermediaria\n-----END CERTIFICATE-----\n'),
  });
  assert.equal((par.certificado.match(/BEGIN CERTIFICATE/g) ?? []).length, 2);
});

test('SP resumo do par conta bytes e NUNCA carrega chave ou senha', async () => {
  const par = await lerParTlsSp('/x.pfx', 'segredo', {
    executar: () => fingirOpenssl('-----BEGIN PRIVATE KEY-----\nMIIsegredoDaChave\n-----END PRIVATE KEY-----\n'
      + '-----BEGIN CERTIFICATE-----\nc\n-----END CERTIFICATE-----\n'),
  });
  const resumo = resumoParTlsSp(par);
  const texto = JSON.stringify(resumo);
  assert.equal(texto.includes('segredo'), false);
  assert.equal(texto.includes('MIIsegredoDaChave'), false);
  assert.ok(resumo.bytes_chave > 0 && resumo.certificados === 1);
});

/** Processo de mentira com a mesma forma do `spawn`: stdout, stderr, fd 3 e `close`. */
function fingirOpenssl(saida, { codigo = 0, erro = '' } = {}) {
  const p = new EventEmitter();
  const fora = new PassThrough(), errado = new PassThrough(), senha = new PassThrough();
  p.stdout = fora;p.stderr = errado;p.stdio = [null, fora, errado, senha];
  setImmediate(() => {
    fora.end(saida);errado.end(erro);
    setImmediate(() => p.emit('close', codigo));
  });

  return p;
}
