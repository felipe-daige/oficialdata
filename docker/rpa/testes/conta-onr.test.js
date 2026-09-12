import assert from 'node:assert/strict';
import test from 'node:test';

/**
 * Identidade da conta ONR — o que separa a conta PESSOAL (e-mail+senha, é quem tem saldo) da conta
 * PJ (certificado e-CNPJ, protocola). Rodar:
 *   docker exec oficialdata-rpa-1 sh -c 'cd /app && node --test "testes/*.test.js"'
 *
 * 🔴 O que estes testes protegem é UMA invariante, e ela custa dinheiro quando quebra: jar de
 * sessão de uma conta NUNCA pode ser carregado na outra. Sessão do titular errado protocolando
 * debita emolumento do caixa errado, e não há estorno depois do ato.
 *
 * `config.js` lê `process.env` no import, então cada cenário re-importa o módulo com um sufixo de
 * query diferente — é o único jeito de furar o cache de módulo do ESM sem subprocesso.
 */
let semente = 0;

const comAmbiente = async (vars) => {
  const antes = { ...process.env };
  Object.assign(process.env, vars);
  semente += 1;

  try {
    return await import(`../src/config.js?cenario=${semente}`);
  } finally {
    for (const chave of Object.keys(vars)) delete process.env[chave];
    Object.assign(process.env, antes);
  }
};

test('modo senha (default) deriva a conta do e-mail, nunca o e-mail cru', async () => {
  const m = await comAmbiente({
    CONSULTAS_REGISTRADORES_LOGIN: 'titular@exemplo.com',
    CONSULTAS_REGISTRADORES_SENHA: 'senha-de-14-ch',
  });

  const conta = m.contaOnr();

  assert.match(conta, /^conta-[0-9a-f]{8}$/);
  // O identificador vira nome de arquivo e chave de log: credencial não entra em nenhum dos dois.
  assert.ok(!conta.includes('titular'));
  assert.deepEqual(m.credencialOnr(), { modo: 'senha', pronta: true, falta: null });
});

test('modo senha sem credencial diz O QUE falta, e não só "faltou"', async () => {
  const m = await comAmbiente({ CONSULTAS_REGISTRADORES_LOGIN: 'titular@exemplo.com' });

  assert.match(m.contaOnr(), /^conta-[0-9a-f]{8}$/);
  assert.equal(m.credencialOnr().pronta, false);
  assert.equal(m.credencialOnr().falta, 'CONSULTAS_REGISTRADORES_SENHA');
});

test('modo certificado nomeia a conta pelo rótulo — não há e-mail de onde derivar', async () => {
  const m = await comAmbiente({
    RPA_ONR_MODO: 'certificado',
    RPA_ONR_CONTA: 'pj-a1',
    RPA_A1_PFX: '/dados/app/private/certificados/sistema/fdd-63112970000107.pfx',
  });

  assert.equal(m.contaOnr(), 'cert-pj-a1');
  assert.deepEqual(m.credencialOnr(), { modo: 'certificado', pronta: true, falta: null });
});

test('modo certificado NÃO cai para e-mail+senha quando o .pfx falta', async () => {
  const m = await comAmbiente({
    RPA_ONR_MODO: 'certificado',
    RPA_ONR_CONTA: 'pj-a1',
    CONSULTAS_REGISTRADORES_LOGIN: 'titular@exemplo.com',
    CONSULTAS_REGISTRADORES_SENHA: 'senha-de-14-ch',
  });

  // 🔴 A conta PJ não tem senha, e as duas contas têm saldos diferentes: uma queda silenciosa aqui
  // faria o emolumento sair do caixa errado sem ninguém perceber até a fatura.
  assert.equal(m.credencialOnr().pronta, false);
  assert.equal(m.credencialOnr().falta, 'RPA_A1_PFX');
  assert.equal(m.contaOnr(), 'cert-pj-a1');
});

test('trocar de modo troca o jar de sessão — a MESMA credencial não vaza de uma conta para a outra', async () => {
  const env = {
    CONSULTAS_REGISTRADORES_LOGIN: 'titular@exemplo.com',
    CONSULTAS_REGISTRADORES_SENHA: 'senha-de-14-ch',
    RPA_ONR_CONTA: 'principal',
  };

  const porSenha = (await comAmbiente(env)).contaOnr();
  const porCert = (await comAmbiente({ ...env, RPA_ONR_MODO: 'certificado' })).contaOnr();

  assert.notEqual(porSenha, porCert);
});

test('rótulo de conta vira nome de arquivo seguro — jar mora no disco', async () => {
  const m = await comAmbiente({ RPA_ONR_MODO: 'certificado', RPA_ONR_CONTA: '../../etc/passwd' });

  assert.equal(m.contaOnr(), 'cert-------etc-passwd');
  assert.ok(!m.contaOnr().includes('/'));
});

test('modo desconhecido cai em `senha`, nunca em certificado por engano', async () => {
  const m = await comAmbiente({
    RPA_ONR_MODO: 'CERTIFICADO-TALVEZ',
    CONSULTAS_REGISTRADORES_LOGIN: 'titular@exemplo.com',
    CONSULTAS_REGISTRADORES_SENHA: 'x',
  });

  assert.equal(m.credencialOnr().modo, 'senha');
});
