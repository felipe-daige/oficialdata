import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { conferirContrato, planoDoAto, submeterUmaVez } from '../../src/sefaz-ap/formulario.mjs';

// Fixture medida: não é resposta de emissão nem homologação dos desfechos.
const fixture = JSON.parse(readFileSync(new URL('./contrato-visitante.json', import.meta.url), 'utf8'));
const contrato = () => structuredClone(fixture.contrato);

test('smoke sem confirmo só imprime prévia, sem importar navegador', () => {
  const saida = execFileSync(process.execPath, [fileURLToPath(new URL('../../src/sefaz-ap/smoke.mjs', import.meta.url)),
    '--cnpj=63112970000107'], { encoding: 'utf8', env: { ...process.env, RPA_CHROME_MODULO: 'file:///navegador-proibido.mjs' } });
  const plano = JSON.parse(saida);
  assert.equal(plano.confirmado, false);
  assert.equal(plano.maximo_submissoes, 1);
  assert.equal(plano.gate_aberto, false);
});

test('sem confirmação não lê navegador, preenche ou submete', async () => {
  await assert.rejects(submeterUmaVez({}, '63112970000107'), /autorização específica/);
});

test('contrato alterado, captcha ou campo novo impedem envio', async () => {
  for (const alteracao of [{ action: 'http://www.sefaz.ap.gov.br/sate/dia/DIAf_EmitirCertidaoDebito.do' },
    { method: 'get' }, { target: '_self' }, { captcha: true }, { camposAdicionais: true }, { campos: [] }]) {
    const frame = { evaluate: async () => ({ ...contrato(), ...alteracao }),
      $eval: () => assert.fail('Não pode clicar com contrato desconhecido') };
    await assert.rejects(submeterUmaVez(frame, '63112970000107', { confirmo: true }), /Contrato AP mudou/);
  }
});

test('pedido autorizado faz um clique de emissão; falha não repete', async () => {
  for (const falhar of [false, true]) {
    const cliques = [];
    const frame = { evaluate: async () => contrato(), type: async () => {},
      $eval: async seletor => {
        if (seletor.includes('edtNrDocumento')) return '63112970000107';
        cliques.push(seletor);
        if (falhar && seletor.includes('btnAvancar')) throw Error('Conexão perdida após pedido');
        return true;
      } };
    const pedido = submeterUmaVez(frame, '63112970000107', { confirmo: true });
    if (falhar) await assert.rejects(pedido, /Conexão perdida/);
    else assert.equal((await pedido).maximo_submissoes, 1);
    assert.equal(cliques.filter(s => s.includes('btnAvancar')).length, 1);
  }
});

test('seleção não confirmada e máscara alterada impedem o clique de emissão', async () => {
  for (const selecionado of [false, true]) {
    const frame = { evaluate: async () => contrato(), type: async () => {}, $eval: async seletor => {
      if (seletor.includes('rdbTpDocumento')) return selecionado;
      if (seletor.includes('edtNrDocumento')) return '970000107';
      assert.fail('Não pode submeter tipo/documento incorreto');
    } };
    await assert.rejects(submeterUmaVez(frame, '63112970000107', { confirmo: true }), /nada submetido/);
  }
});

test('CPF e entradas fora do contrato não iniciam envio', () => {
  assert.throws(() => planoDoAto('12345678909'), /CPF exige/);
  assert.throws(() => planoDoAto('AB112970000107'), /CNPJ numérico/);
  assert.equal(conferirContrato(contrato()).method, 'post');
});
