import assert from 'node:assert/strict';
import { test } from 'node:test';

const { validarPedido, interpretar, deveSondar, sessaoAposFalhaDeConexao, criarConexaoAtendente } = await import('../ferramentas/mte-atendente.mjs');

test('consentimento sem resposta gera só uma tentativa até reativação explícita', async () => {
  let tentativas = 0;
  const c = criarConexaoAtendente({ opcoes: { browserWsPerfil: '/perfil' }, conectar: async () => {
    tentativas++; throw Error('consentimento expirou');
  } });
  for (let i = 0; i < 6; i++) { await assert.rejects(c.pagina()); await c.falha(); }
  assert.equal(tentativas, 1);
});

test('falha de navegação preserva conexão e aba; queda real não reconecta sem humano', async () => {
  let conexoes = 0, abas = 0, viva = true;
  const pagina = { existe: async () => true };
  const c = criarConexaoAtendente({ opcoes: { browserWsPerfil: '/perfil' }, arquivoAba: '/estado/aba',
    conectar: async () => { conexoes++; return {
      isConnected: () => viva, ownedPage: async () => { abas++; return pagina; },
      disconnect: async () => {},
    }; },
  });
  assert.equal(await c.pagina(), pagina);
  for (let i = 0; i < 5; i++) { await c.falha(); assert.equal(await c.pagina(), pagina); }
  assert.equal(conexoes, 1); assert.equal(abas, 1);
  viva = false; await c.falha(); await assert.rejects(c.pagina(), /reativação/);
  assert.equal(conexoes, 1);
});

test('modo por porta: falha fecha a aba que abrimos antes de soltar — sem aba órfã', async () => {
  let abertas = 0, fechadas = 0, conexoes = 0;
  const c = criarConexaoAtendente({ opcoes: { porta: 9222 },
    conectar: async () => { conexoes++; return {
      // `cdp-cru` por porta não tem `isConnected`.
      newPage: async () => { abertas++; return { close: async () => { fechadas++; } }; },
      disconnect: async () => {},
    }; },
  });
  for (let i = 0; i < 4; i++) { await c.pagina(); await c.falha(); }
  assert.equal(abertas, 4);
  assert.equal(fechadas, 4, 'cada aba aberta foi fechada');
  assert.equal(conexoes, 4);
  assert.equal(c.precisaReativacao(), false, 'por porta reconecta sozinho');
});

test('modo perfil: queda depois da ativação acende o pedido de reativação', async () => {
  let viva = true;
  const c = criarConexaoAtendente({ opcoes: { browserWsPerfil: '/perfil' },
    conectar: async () => ({ isConnected: () => viva, ownedPage: async () => ({ existe: async () => true }), disconnect: async () => {} }),
  });
  assert.equal(c.precisaReativacao(), false, 'antes de conectar ainda há a tentativa autorizada');
  await c.pagina();
  assert.equal(c.precisaReativacao(), false);
  viva = false; await c.falha();
  assert.equal(c.precisaReativacao(), true);
});

test('aba própria fechada é reposta sem pedir nova conexão', async () => {
  let abas = 0, conexoes = 0;
  const c = criarConexaoAtendente({ opcoes: { browserWsPerfil: '/perfil' },
    conectar: async () => { conexoes++; return {
      isConnected: () => true, ownedPage: async () => { abas++; return { existe: async () => false }; },
    }; },
  });
  await c.pagina(); await c.falha(); await c.pagina();
  assert.equal(conexoes, 1); assert.equal(abas, 2);
});

test('pedido: CNPJ vira tipo 0, CPF vira tipo 1; o resto e recusado antes da origem', () => {
  assert.deepEqual(validarPedido({ id: 'abcd-1234', documento: '02.558.157/0001-62' }), { id: 'abcd-1234', documento: '02558157000162', tipo: '0' });
  assert.deepEqual(validarPedido({ id: 'abcd-1234', documento: '084.036.521-78' }), { id: 'abcd-1234', documento: '08403652178', tipo: '1' });
  assert.ok(validarPedido({ id: 'abcd-1234', documento: '123' }).erro);
  assert.ok(validarPedido({ id: '../x', documento: '08403652178' }).erro);
});

test('fora de /Certidao/Emitir e sessao expirada, nunca veredito', () => {
  assert.equal(interpretar({ caminho: '/Entrar' }).status, 'sessao_expirada');
  assert.equal(interpretar({ caminho: '/login' , resposta: { status: 200, corpo: '{"docPdfBase64":"JVBERi0x"}' } }).status, 'sessao_expirada');
});

test('200 com PDF em base64 e sucesso', () => {
  const r = interpretar({ caminho: '/Certidao/Emitir', resposta: { status: 200, corpo: '{"docPdfBase64":"JVBERi0xLjQ","nrInscricao":"63112970000107"}' } });
  assert.equal(r.status, 'sucesso');
  assert.equal(r.pdfBase64, 'JVBERi0xLjQ');
});

test('200 sem PDF nao e sucesso (nunca inventar certidao)', () => {
  assert.equal(interpretar({ caminho: '/Certidao/Emitir', resposta: { status: 200, corpo: '{}' } }).status, 'erro');
});

test('4xx com recado da origem = documento recusado; 5xx = erro', () => {
  const r = interpretar({ caminho: '/Certidao/Emitir', resposta: { status: 400, corpo: '{"erro":"O número do CPF/CNPJ informado não é válido ou não foi encontrado."}' } });
  assert.equal(r.status, 'documento_recusado');
  assert.match(r.mensagem, /não é válido/);
  assert.equal(interpretar({ caminho: '/Certidao/Emitir', resposta: { status: 500, corpo: 'x' } }).status, 'erro');
  assert.equal(interpretar({ caminho: '/Certidao/Emitir', resposta: { status: 401, corpo: '' } }).status, 'sessao_expirada');
});

test('sem XHR: recado de validacao da tela = recusado; silencio = erro', () => {
  assert.equal(interpretar({ caminho: '/Certidao/Emitir', erroTela: 'O número do CPF/CNPJ informado não é válido ou não foi encontrado.' }).status, 'documento_recusado');
  assert.equal(interpretar({ caminho: '/Certidao/Emitir' }).status, 'erro');
});

test('sessao viva tambem e sondada periodicamente: sem isto ela expira ociosa (19/10, 14:42)', () => {
  const agora = 10_000_000;
  // Fora de VIVA: a cada 60 s, como antes.
  assert.equal(deveSondar({ sessao: 'EXPIRADA', agora, ultimaSonda: agora - 61_000, renovarMs: 600_000 }), true);
  assert.equal(deveSondar({ sessao: 'DESCONHECIDA', agora, ultimaSonda: agora - 30_000, renovarMs: 600_000 }), false);
  // VIVA: renova no intervalo de keep-alive, e não antes.
  assert.equal(deveSondar({ sessao: 'VIVA', agora, ultimaSonda: agora - 599_000, renovarMs: 600_000 }), false);
  assert.equal(deveSondar({ sessao: 'VIVA', agora, ultimaSonda: agora - 600_001, renovarMs: 600_000 }), true);
});

test('falha de conexao ao Chrome vira SEM_CONEXAO, nunca segue VIVA, e volta a tentar em 60 s', () => {
  // 19/10: com a conexão caída o status seguia VIVA e a próxima tentativa só saía em 600 s,
  // enquanto cada tentativa deixava um "Permitir" na tela do Chrome do e-CNPJ.
  assert.equal(sessaoAposFalhaDeConexao(), 'SEM_CONEXAO');
  assert.equal(deveSondar({ sessao: sessaoAposFalhaDeConexao(), agora: 61000, ultimaSonda: 0, renovarMs: 600000 }), true);
  assert.equal(deveSondar({ sessao: 'VIVA', agora: 61000, ultimaSonda: 0, renovarMs: 600000 }), false);
});

test('consentimento automático (19/11/2026): queda reconecta sem pedir reativação humana', async () => {
  let conexoes = 0, viva = true;
  const pagina = { existe: async () => true };
  const c = criarConexaoAtendente({ opcoes: { browserWsPerfil: '/perfil', consentimentoAutomatico: true }, arquivoAba: '/estado/aba',
    conectar: async () => { conexoes++; viva = true; return {
      isConnected: () => viva, ownedPage: async () => pagina, disconnect: async () => {},
    }; },
  });
  assert.equal(await c.pagina(), pagina);
  viva = false; await c.falha();
  assert.equal(c.precisaReativacao(), false);
  assert.equal(await c.pagina(), pagina);
  assert.equal(conexoes, 2);
});
