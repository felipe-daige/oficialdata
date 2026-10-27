import test from 'node:test';
import assert from 'node:assert/strict';
import { consultarCccCentral } from '../ferramentas/ccc-consulta-central.mjs';
const pedido = { id: 'teste-ccc-001', uf: 'SP', documento: '61301776000136' };
function pagina({ url = 'https://dfe-portal.svrs.rs.gov.br/NFE/CCC', novo = true, formulario = true } = {}) {
  let cliques = 0, emFrente = false;
  return { goto: async () => {}, lerUrl: async () => url,
    bringToFront: async () => { emFrente = true; },
    clicar: async () => { assert.equal(emFrente, true, 'clique exige aba própria em primeiro plano'); cliques++; }, cliques: () => cliques,
    avaliar: async expr => {
      if (expr.startsWith('!window.')) return novo;
      if (expr.includes('const valores =')) return formulario;
      if (expr.includes('table#ListaContribuintes')) return { linhas: [['SP','61301776000136','105506330112','Normal','Habilitado','Sem restrição','SP','NFe']], texto: '' };
      return true;
    } };
}
test('consulta central preserva parser e exige documento novo após clique', async () => {
  const p = pagina();
  const r = await consultarCccCentral(p, pedido, { dormir: async () => {} });
  assert.equal(r.status, 'sucesso'); assert.equal(r.registros[0].ie, '105506330112'); assert.equal(p.cliques(), 1);
});
test('tabela anterior não vira sucesso quando navegação não termina', async () => {
  await assert.rejects(consultarCccCentral(pagina({novo:false}), pedido, { dormir:async()=>{},tentativas:2 }), /NAO_CONFIRMADO/);
});
test('login externo e formulário incompatível não recebem consulta', async () => {
  const p=pagina({url:'https://sso.acesso.gov.br/login'});
  assert.equal((await consultarCccCentral(p,pedido)).status,'sessao_expirada'); assert.equal(p.cliques(),0);
  const q=pagina({formulario:false});
  await assert.rejects(consultarCccCentral(q,pedido),/INCOMPATIVEL/); assert.equal(q.cliques(),0);
});
test('pedido inválido é recusado antes de navegar', async () => {
  await assert.rejects(consultarCccCentral({goto:()=>assert.fail()},{}),/PEDIDO_INVALIDO/);
});
