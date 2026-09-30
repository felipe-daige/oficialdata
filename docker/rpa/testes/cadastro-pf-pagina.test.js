import assert from 'node:assert/strict';
import { test } from 'node:test';

import { classificarDesfecho, lerResultado } from '../src/cadastro-pf/pagina.js';

const REGULAR = `Comprovante de Situação Cadastral no CPF
Nome: JOSE ANTONIO FAGUNDES
CPF: 733.***.***-**
Data de Nascimento: 22/06/1968
Situação Cadastral: REGULAR
Data de Inscrição: 01/01/1990
Código de controle do comprovante: F25B.41CB.73E2.E694`;

const FALECIDO = `Nome: FULANO
CPF: 048.***.***-**
Situação Cadastral: TITULAR FALECIDO
Ano do óbito: 2019`;

const NAO_ENCONTRADO = `Não existe no Cadastro de Pessoas Físicas (CPF) a inscrição informada.`;

// O form re-exibido pela Receita quando o captcha é recusado: carrega o MESMO cabeçalho do
// comprovante (bug real do 1º smoke, 2026-09-30) mas sem valor de situação.
const CAPTCHA_RECUSADO = `Comprovante de Situação Cadastral no CPF
Preencha os campos abaixo com os dados solicitados.
O Anti-Robô não foi preenchido corretamente. Por favor, envie novamente.
CPF:
Data de Nascimento:`;

test('lerResultado extrai campos do comprovante regular', () => {
  const r = lerResultado(REGULAR);
  assert.equal(r.situacao, 'REGULAR');
  assert.equal(r.nome, 'JOSE ANTONIO FAGUNDES');
  assert.equal(r.dataNascimento, '22/06/1968');
  assert.equal(r.codigoControle, 'F25B.41CB.73E2.E694');
  assert.equal(r.anoObito, 0);
});

test('lerResultado lê ano do óbito quando titular falecido', () => {
  const r = lerResultado(FALECIDO);
  assert.equal(r.situacao, 'TITULAR FALECIDO');
  assert.equal(r.anoObito, 2019);
});

test('classificarDesfecho distingue sucesso de não-encontrado', () => {
  assert.equal(classificarDesfecho(REGULAR), 'SUCESSO');
  assert.equal(classificarDesfecho(FALECIDO), 'SUCESSO');
  assert.equal(classificarDesfecho(NAO_ENCONTRADO), 'NAO_ENCONTRADO');
});

test('classificarDesfecho: form re-exibido (captcha recusado) não é sucesso', () => {
  assert.equal(classificarDesfecho(CAPTCHA_RECUSADO), 'INDETERMINADO');
});
