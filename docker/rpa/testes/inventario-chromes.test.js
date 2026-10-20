import assert from 'node:assert/strict';
import { test } from 'node:test';

const { portasEscutando, chromeDe, vncDe } = await import('../ferramentas/inventario-chromes.mjs');

// Linhas reais de /proc/net/tcp e tcp6 do rpa-1 (19/10/2026): 9222 e 46717 em loopback, 5913 no IP
// do container, e uma conexão ESTABELECIDA (01) que não é porta escutando.
const TCP = `  sl  local_address rem_address   st tx_queue rx_queue tr tm->when retrnsmt   uid  timeout inode
   0: 0100007F:2406 00000000:0000 0A 00000000:00000000 00:00000000 00000000    33        0 1 1 0 100 0 0 10 0
   1: 0100007F:B67D 00000000:0000 0A 00000000:00000000 00:00000000 00000000    33        0 2 1 0 100 0 0 10 0
   2: 060012AC:1719 00000000:0000 0A 00000000:00000000 00:00000000 00000000    33        0 3 1 0 100 0 0 10 0
   3: 0100007F:B67D 0100007F:D2F0 01 00000000:00000000 00:00000000 00000000    33        0 4 1 0 20 4 30 10 -1`;
const TCP6 = `  sl  local_address                         remote_address                        st tx_queue rx_queue tr tm->when retrnsmt   uid  timeout inode
   0: 00000000000000000000000000000000:170E 00000000000000000000000000000000:0000 0A 00000000:00000000 00:00000000 00000000     0        0 5 1 0 100 0 0 10 0`;

test('portas escutando: so estado 0A, v4 e v6', () => {
  const portas = portasEscutando(`${TCP}\n${TCP6}`);
  assert.deepEqual([...portas].sort((a, b) => a - b), [5902, 5913, 9222, 46717]);
});

test('Chrome do e-CNPJ, sem porta de automacao, e websocket consentido', () => {
  const argv = ['/usr/bin/google-chrome', '--no-sandbox', '--user-data-dir=/tmp/govbr-diagnostico-20261019/perfil', '--window-size=1440,900', 'https://eprocesso.sit.trabalho.gov.br/login/Gov_Br'];
  assert.deepEqual(chromeDe(argv), { perfil: '/tmp/govbr-diagnostico-20261019/perfil', cdp: 'websocket_consentido' });
});

test('Chrome do eproc, com porta de automacao, e porta dinamica', () => {
  const argv = ['/usr/bin/google-chrome', '--remote-debugging-address=127.0.0.1', '--remote-debugging-port=0', '--user-data-dir=/tmp/login-humano-tjsp-eproc-processos/perfil', 'about:blank'];
  assert.deepEqual(chromeDe(argv), { perfil: '/tmp/login-humano-tjsp-eproc-processos/perfil', cdp: 'porta_dinamica' });
});

test('processos filhos do Chrome e outros binarios nao sao Chrome principal', () => {
  assert.equal(chromeDe(['/opt/google/chrome/chrome', '--type=renderer', '--user-data-dir=/tmp/x']), null);
  assert.equal(chromeDe(['/opt/google/chrome/chrome', '--type=gpu-process']), null);
  assert.equal(chromeDe(['node', 'src/servidor.js']), null);
  // Chrome do puppeteer de producao (perfil temporario) nao e Chrome de login: entra sem perfil fixo.
  assert.equal(chromeDe(['/usr/bin/google-chrome', '--headless']), null);
});

test('x11vnc: display, porta e endereco de escuta', () => {
  const argv = ['x11vnc', '-display', ':93', '-noshm', '-rfbauth', '/tmp/senha', '-rfbport', '5914', '-listen', '127.0.0.1', '-forever'];
  assert.deepEqual(vncDe(argv), { display: ':93', porta: 5914, escuta: '127.0.0.1' });
  assert.equal(vncDe(['Xvfb', ':93']), null);
});
