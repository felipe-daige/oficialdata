import assert from 'node:assert/strict';
import test from 'node:test';

import { CODIGO, FalhaRpa } from '../src/erros.js';
import { alvoDoEspiar, espiar } from '../src/onr/ridigital/espiar.js';
import { caiuNoLogin, urlDaPagina, urlDoDetalhe } from '../src/onr/ridigital/paginas.js';
import { redigir } from '../src/onr/ridigital/redigir.js';

const formaInesperada = (e) => e instanceof FalhaRpa && e.codigo === CODIGO.FORMA_INESPERADA;

test('só as duas listagens do RI Digital são navegáveis', () => {
  assert.equal(urlDaPagina('certidao'), 'https://ridigital.org.br/CertidaoDigital/lstPedidos.aspx');
  assert.equal(urlDaPagina('vm'), 'https://ridigital.org.br/VisualizarMatricula/ListagemPedidosVM.aspx');
  assert.throws(() => urlDaPagina('../Admin'), /serviço desconhecido/);
});

test('nome herdado de Object não é serviço: só chave PRÓPRIA do mapa vale', () => {
  for (const servico of ['constructor', '__proto__', 'toString', 'hasOwnProperty']) {
    assert.throws(() => urlDaPagina(servico), formaInesperada, servico);
  }
});

test('detalhe de um pedido de certidão: só pelo IDPedido, de 6 a 10 dígitos', () => {
  assert.equal(
    urlDoDetalhe('certidao', '45468045'),
    'https://ridigital.org.br/CertidaoDigital/lstConsultaPedidos.aspx?IDPedido=45468045',
  );
  assert.match(urlDoDetalhe('certidao', '123456'), /\?IDPedido=123456$/);
  assert.match(urlDoDetalhe('certidao', '1234567890'), /\?IDPedido=1234567890$/);

  const recusados = [
    ['certidao', '45468045&x=1'], // parâmetro contrabandeado na URL
    ['certidao', '12'],
    ['certidao', '12345'],
    ['certidao', '12345678901'],
    ['certidao', '45468045\n'],
    ['certidao', ' 45468045'],
    ['certidao', '../45468045'],
    ['certidao', '٤٥٤٦٨٠٤٥'], // dígito que não é ASCII
    ['certidao', ''],
    ['certidao', null],
    ['certidao', undefined],
    ['vm', '45468045'], // só a certidão tem a tela de detalhe mapeada
    ['constructor', '45468045'],
    ['__proto__', '45468045'],
  ];
  for (const [servico, id] of recusados) {
    assert.throws(() => urlDoDetalhe(servico, id), formaInesperada, `${servico} / ${JSON.stringify(id)}`);
  }
});

test('o arquivo do espiar diz se é a listagem ou o detalhe de qual pedido', () => {
  assert.deepEqual(alvoDoEspiar({ servico: 'certidao' }), {
    url: 'https://ridigital.org.br/CertidaoDigital/lstPedidos.aspx',
    sufixo: 'certidao',
    id_pedido: null,
  });
  assert.deepEqual(alvoDoEspiar({ servico: 'vm', idPedido: null }), {
    url: 'https://ridigital.org.br/VisualizarMatricula/ListagemPedidosVM.aspx',
    sufixo: 'vm',
    id_pedido: null,
  });
  assert.deepEqual(alvoDoEspiar({ servico: 'certidao', idPedido: '45468045' }), {
    url: 'https://ridigital.org.br/CertidaoDigital/lstConsultaPedidos.aspx?IDPedido=45468045',
    sufixo: 'certidao-detalhe-45468045',
    id_pedido: '45468045',
  });
  // O sufixo vira nome de arquivo: nada que não tenha passado pela validação chega a ele.
  assert.throws(() => alvoDoEspiar({ servico: 'certidao', idPedido: '../../estado/x' }), formaInesperada);
  assert.throws(() => alvoDoEspiar({ servico: 'constructor' }), formaInesperada);
});

/**
 * Página que só aceita o que o espiar pode fazer até o ponto testado e PARA ali: nada é extraído e
 * nada é gravado em `/dados` (os testes rodam no build da imagem, como root).
 */
const paginaFalsa = ({ urlFinal = null } = {}) => {
  const visitas = [];
  const permitido = {
    goto: async (url) => {
      visitas.push(url);
      if (urlFinal === null) throw new Error('parou no goto');
    },
    url: () => urlFinal,
  };
  const page = new Proxy(permitido, {
    get(alvo, prop) {
      if (prop in alvo) return alvo[prop];
      if (typeof prop === 'symbol' || prop === 'then') return undefined;
      throw new Error(`espiar tocou em page.${prop}`);
    },
  });
  return { page, visitas };
};

test('espiar com IDPedido abre o detalhe do pedido; sem ele, a listagem', async () => {
  const detalhe = paginaFalsa();
  await assert.rejects(espiar(detalhe.page, { servico: 'certidao', idPedido: '45468045' }), /parou no goto/);
  assert.deepEqual(detalhe.visitas, ['https://ridigital.org.br/CertidaoDigital/lstConsultaPedidos.aspx?IDPedido=45468045']);

  const lista = paginaFalsa();
  await assert.rejects(espiar(lista.page, { servico: 'certidao' }), /parou no goto/);
  assert.deepEqual(lista.visitas, ['https://ridigital.org.br/CertidaoDigital/lstPedidos.aspx']);
});

test('IDPedido inválido nem navega', async () => {
  for (const [servico, idPedido] of [['certidao', '45468045&x=1'], ['certidao', ''], ['vm', '45468045']]) {
    const { page, visitas } = paginaFalsa();
    await assert.rejects(espiar(page, { servico, idPedido }), formaInesperada, `${servico} / ${idPedido}`);
    assert.deepEqual(visitas, [], `${servico} / ${idPedido}`);
  }
});

test('detalhe que cai no login é sessão expirada, e nada é lido nem gravado', async () => {
  const { page, visitas } = paginaFalsa({
    urlFinal: 'https://ridigital.org.br/Acesso.aspx?ReturnUrl=%2fCertidaoDigital%2flstConsultaPedidos.aspx',
  });
  await assert.rejects(
    espiar(page, { servico: 'certidao', idPedido: '45468045' }),
    (e) => e instanceof FalhaRpa && e.codigo === CODIGO.SESSAO_EXPIRADA,
  );
  assert.deepEqual(visitas, ['https://ridigital.org.br/CertidaoDigital/lstConsultaPedidos.aspx?IDPedido=45468045']);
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
