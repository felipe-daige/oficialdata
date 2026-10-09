import assert from 'node:assert/strict';
import test from 'node:test';

import { caiuNoLogin, urlDaPagina } from '../src/onr/ridigital/paginas.js';
import { redigir } from '../src/onr/ridigital/redigir.js';

test('só as duas listagens do RI Digital são navegáveis', () => {
  assert.equal(urlDaPagina('certidao'), 'https://ridigital.org.br/CertidaoDigital/lstPedidos.aspx');
  assert.equal(urlDaPagina('vm'), 'https://ridigital.org.br/VisualizarMatricula/ListagemPedidosVM.aspx');
  assert.throws(() => urlDaPagina('../Admin'), /serviço desconhecido/);
});

test('tela de login no lugar da listagem é sessão caída', () => {
  assert.equal(caiuNoLogin('https://ridigital.org.br/Acesso.aspx?ReturnUrl=%2fCertidaoDigital'), true);
  assert.equal(caiuNoLogin('https://ridigital.org.br/CertidaoDigital/lstPedidos.aspx'), false);
});

test('redige CPF, CNPJ e e-mail sem tocar protocolo, anexo e matrícula', () => {
  const t = redigir('CPF 015.400.228-38 CNPJ 52.345.463/0001-99 a@b.com.br P26100250427D S26100270024D_52444574 19.097');
  assert.doesNotMatch(t, /015\.400\.228-38|52\.345\.463\/0001-99|a@b\.com\.br/);
  assert.match(t, /P26100250427D/);
  assert.match(t, /52444574/);
  assert.match(t, /19\.097/);
});
