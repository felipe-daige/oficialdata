import test from 'node:test';
import assert from 'node:assert/strict';
import { planoPe, capturarAtoPe, bytesPdfPe, portalPe } from '../src/sefaz-pe/ato.mjs';

const cnpj = '63112970000107';
const pdf = Buffer.from('%PDF-1.4\nfixture de transporte, não certidão\n%%EOF');
function pagina({ preflight = {}, falhaEnvio = false, semPdf = false, mascara = true } = {}) {
  const acoes = [];
  return { acoes, avaliar: async expr => {
    const acao = expr.match(/\}\)\("([a-z]+)"/)?.[1];
    acoes.push(acao);
    if (acao === 'preflight') return { tipo_cnpj: true, campo_vazio: true, botao_tipo: 'button', ...preflight };
    if (acao === 'preencher') return { preenchido: mascara };
    if (acao === 'conferir') return { conferido: true };
    if (acao === 'submeter' && falhaEnvio) throw Error('conexão perdida');
    if (acao === 'resultado') return semPdf ? { resposta_sem_pdf: true } : { base64: pdf.toString('base64') };
    return {};
  } };
}
const opcoes = { confirmo: true, marcarInicio: async () => {}, esperar: async () => {} };

test('prévia limita aos dois alvos autorizados, uma operação e gate fechado', () => {
  const p = planoPe('63.112.970/0001-07');
  assert.equal(p.documento, cnpj);
  assert.equal(p.maximo_cliques_pesquisar, 1);
  assert.equal(p.gate_aberto, false);
  assert.equal(p.custo_externo_previsto_reais, 0);
  assert.equal(planoPe('44.230.464/0001-60').alvo, 'BRASIL SALOMAO E MATTHES ADVOCACIA');
  assert.throws(() => planoPe('12345678000195'), /limitado/);
});

test('sem autorização específica não lê browser, preenche ou submete', async () => {
  const p = { avaliar: () => assert.fail('Sem browser antes da autorização') };
  await assert.rejects(capturarAtoPe(p, cnpj), /autorização específica/);
  assert.throws(() => portalPe('submeter', cnpj, false, {}), /AUTORIZACAO/);
});

test('contrato alterado, resultado antigo ou captcha ativo impedem preenchimento', async () => {
  for (const preflight of [{ tipo_cnpj: false }, { campo_vazio: false }, { botao_tipo: 'submit' },
    { captcha_ativo: true }, { resultado_anterior: true }, { ato_anterior: true }]) {
    const p = pagina({ preflight });
    await assert.rejects(capturarAtoPe(p, cnpj, opcoes), /PREFLIGHT/);
    assert.deepEqual(p.acoes, ['preflight']);
  }
});

test('máscara divergente e marcador ocupado param antes do clique', async () => {
  const p = pagina({ mascara: false });
  await assert.rejects(capturarAtoPe(p, cnpj, opcoes), /PREENCHIMENTO/);
  assert.ok(!p.acoes.includes('submeter'));
  const outro = pagina();
  await assert.rejects(capturarAtoPe(outro, cnpj, { ...opcoes, marcarInicio: async () => { throw Error('EEXIST'); } }), /EEXIST/);
  assert.ok(!outro.acoes.includes('submeter'));
});

test('um clique captura bytes originais; falha após envio e resposta sem PDF não repetem', async () => {
  const p = pagina();
  const r = await capturarAtoPe(p, cnpj, opcoes);
  assert.deepEqual(r.bytes, pdf);
  assert.equal(r.veredito, 'NAO_CLASSIFICADO');
  assert.equal(p.acoes.filter(a => a === 'submeter').length, 1);
  for (const config of [{ falhaEnvio: true }, { semPdf: true }]) {
    const f = pagina(config);
    await assert.rejects(capturarAtoPe(f, cnpj, opcoes));
    assert.equal(f.acoes.filter(a => a === 'submeter').length, 1);
    assert.equal(f.acoes.at(-1), 'liberar');
  }
});

test('PDF exige assinatura, base64 válida e hash; HTML não vira documento', () => {
  assert.equal(bytesPdfPe(pdf.toString('base64')).sha256.length, 64);
  assert.deepEqual(bytesPdfPe('data:application/pdf;base64,' + pdf.toString('base64')).bytes, pdf);
  assert.throws(() => bytesPdfPe(Buffer.from('<html>erro</html>').toString('base64')), /NAO_E_PDF/);
  assert.throws(() => bytesPdfPe('%%%'), /INVALIDO/);
});
