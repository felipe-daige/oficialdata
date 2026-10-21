import assert from 'node:assert/strict';
import { test } from 'node:test';

// Só a lógica pura: nenhum navegador, nenhuma chamada à origem.
const { ALVOS, GRUPOS, resolverAlvos, classificar, linkBroker, caminhoSeguro } = await import('../ferramentas/govbr-encadear.mjs');
test('JUCEES aceita redirecionamento oficial sem www sem aceitar domínio semelhante', () => {
  const html = '<h2>Meus Dados</h2> Logradouro <button>SALVAR</button>';
  assert.equal(classificar(ALVOS.jucees, { url: 'https://simplifica.es.gov.br/s/meus-dados', html }), 'AUTENTICADO');
  assert.equal(classificar(ALVOS.jucees, { url: 'https://simplifica.es.gov.br.exemplo.test/s/meus-dados', html }), 'OUTRO');
  assert.equal(classificar(ALVOS.jucees, { url: 'https://simplifica.es.gov.br/s/meus-dados', html: 'carregando' }), 'OUTRO');
});

test('PDPJ: formularios autenticados em seus hosts e GET de vigilancia sem consulta', () => {
  assert.deepEqual(resolverAlvos('pdpj'), ['pdpjprocessos', 'pdpjseeu']);
  const geral = '<input name="numeroProcesso"><span>account_circle</span>';
  const penal = '<input name="strCpf"><input name="strNomeMae">';
  assert.equal(classificar(ALVOS.pdpjprocessos, { url: 'https://portaldeservicos.pdpj.jus.br/home', html: geral }), 'AUTENTICADO');
  assert.equal(classificar(ALVOS.pdpjseeu, { url: 'https://consulta-criminal.pdpj.jus.br/tela-consulta', html: penal }), 'AUTENTICADO');
  for (const [chave, html] of [['pdpjprocessos', geral], ['pdpjseeu', penal]]) {
    assert.equal(classificar(ALVOS[chave], { url: 'https://outro.example/home', html }), 'OUTRO');
    assert.equal(classificar(ALVOS[chave], { url: ALVOS[chave].entrada, html: 'Carregando' }), 'OUTRO');
    assert.equal(classificar(ALVOS[chave], { url: 'https://sso.acesso.gov.br/login', html }), 'GOVBR');
    assert.deepEqual(ALVOS[chave].manter, [ALVOS[chave].entrada]);
  }
  assert.equal(classificar(ALVOS.pdpjprocessos, { url: 'https://portaldeservicos.pdpj.jus.br/consulta', html: geral }), 'OUTRO');
  assert.equal(classificar(ALVOS.pdpjseeu, { url: 'https://consulta-criminal.pdpj.jus.br/tela-consulta', html: '<input name="strCpf">' }), 'OUTRO');
});

test('PDPJ: broker acessogovbr usa o encadeamento existente, sem credenciais', () => {
  const url = 'https://sso.cloud.pje.jus.br/auth/realms/pje/protocol/openid-connect/auth';
  const html = '<a href="/auth/realms/pje/broker/acessogovbr/login?client_id=jusbr&amp;tab_id=teste">Entrar com</a>';
  assert.equal(classificar(ALVOS.pdpjprocessos, { url, html }), 'BROKER');
  assert.equal(linkBroker(html, url), 'https://sso.cloud.pje.jus.br/auth/realms/pje/broker/acessogovbr/login?client_id=jusbr&tab_id=teste');
});

test('grupos resolvem para chaves do catalogo, sem repetir e na ordem pedida', () => {
  assert.deepEqual(resolverAlvos('tjsc,eproc'), ['tjsc', 'tjsp']);
  assert.equal(resolverAlvos('juntas').length, GRUPOS.juntas.length);
  for (const chave of resolverAlvos('todos')) assert.ok(ALVOS[chave], chave);
});

test('alvo desconhecido e recusado, nunca ignorado em silencio', () => {
  assert.throws(() => resolverAlvos('tjsp,jucexx'), /jucexx/);
  assert.throws(() => resolverAlvos(''), /alvo/);
});

test('as duas familias de junta medidas em 2026-09-23 estao no catalogo', () => {
  assert.equal(GRUPOS.sigfacil.length, 11);
  assert.equal(GRUPOS['portal-servicos'].length, 8);
  assert.equal(ALVOS.jucees.entrada, 'https://www.simplifica.es.gov.br/certidao-online/login');
  // Pelo Portal: direto no certidaoweb a JUCEMG entra em laço de redirecionamento.
  assert.equal(ALVOS.jucemg.entrada, 'https://portalservicos.jucemg.mg.gov.br/Portal/');
});

test('tela do gov.br e sempre GOVBR: o script nunca interage com ela', () => {
  const estado = classificar(ALVOS.jucees, { url: 'https://sso.acesso.gov.br/login?client_id=auth.simplifica.es.gov.br', html: '<a href="/logout">Sair</a>' });
  assert.equal(estado, 'GOVBR');
});

test('eproc autenticado exige o link de /logout no proprio portal', () => {
  assert.equal(classificar(ALVOS.tjsp, { url: 'https://certidoes.tjsp.jus.br/', html: '<a href="/logout">Sair</a>' }), 'AUTENTICADO');
  assert.equal(classificar(ALVOS.tjsp, { url: 'https://certidoes.tjsp.jus.br/', html: '<a href="/identificarSolicitante">Entrar</a>' }), 'LOGIN');
  // Mesma página em OUTRO tenant não autentica o alvo pedido.
  assert.equal(classificar(ALVOS.tjsp, { url: 'https://certidoes.tjsc.jus.br/', html: '<a href="/logout">Sair</a>' }), 'OUTRO');
});

test('Keycloak com botao do gov.br vira BROKER; o link e resolvido absoluto', () => {
  const html = '<a id="social-brasilcidadao" href="/auth/realms/Portalservicos/broker/brasilcidadao/login?client_id=certidaoweb&amp;tab_id=x">gov.br</a>';
  const url = 'https://portalservicos.jucemg.mg.gov.br/auth/realms/Portalservicos/protocol/openid-connect/auth?client_id=certidaoweb';
  assert.equal(classificar(ALVOS.jucemg, { url, html }), 'BROKER');
  assert.equal(linkBroker(html, url), 'https://portalservicos.jucemg.mg.gov.br/auth/realms/Portalservicos/broker/brasilcidadao/login?client_id=certidaoweb&tab_id=x');
  // Keycloak sem o botão (só usuário e senha) é LOGIN: não há para onde encadear.
  assert.equal(classificar(ALVOS.jucemg, { url, html: '<input type="password">' }), 'LOGIN');
});

test('broker de outro provedor nao e seguido', () => {
  assert.equal(linkBroker('<a href="/auth/realms/x/broker/google/login">Google</a>', 'https://portalservicos.jucemg.mg.gov.br/'), null);
});

test('Sigfacil: tela de login nao e autenticado, aplicacao com Sair e', () => {
  const alvo = ALVOS.jucees;
  assert.equal(classificar(alvo, { url: 'https://www.simplifica.es.gov.br/certidao-online/login', html: 'Sair' }), 'LOGIN');
  assert.equal(classificar(alvo, { url: 'https://www.simplifica.es.gov.br/certidao-online/pre-login', html: '' }), 'LOGIN');
  assert.equal(classificar(alvo, { url: 'https://www.simplifica.es.gov.br/certidao-online/solicitar', html: '<button>Sair</button>' }), 'AUTENTICADO');
  // Tela real da JUCEES logada (2026-09-23) não diz "Sair" no corpo — o menu de certidão basta.
  assert.equal(classificar(alvo, { url: 'https://www.simplifica.es.gov.br/certidao-online/', html: '<a href="https://www.simplifica.es.gov.br/certidao-online/lista-solicitacao">Acompanhar</a> <button id="botao-certidao-simplificada">' }), 'AUTENTICADO');
  // O retorno do login cai em /home (404): é OUTRO, e o `depois` leva à aplicação.
  assert.equal(classificar(alvo, { url: 'https://www.simplifica.es.gov.br/home', html: 'Erro 404' }), 'OUTRO');
  assert.equal(alvo.depois, 'https://www.simplifica.es.gov.br/certidao-online/');
  // As DUAS sessões da Sigfácil: certidao-online e o portal /s/ (que recebe o pedido).
  assert.deepEqual(alvo.manter, ['https://www.simplifica.es.gov.br/certidao-online/', 'https://www.simplifica.es.gov.br/s/meus-dados']);
  assert.equal(classificar(alvo, { url: 'https://www.simplifica.es.gov.br/s/meus-dados', html: '<h2>Meus Dados</h2> Logradouro <button>SALVAR</button>' }), 'AUTENTICADO');
  assert.equal(classificar(alvo, { url: 'https://www.simplifica.es.gov.br/s/meus-dados', html: '<p>carregando</p>' }), 'OUTRO');
  // Sem sinal de sessão a tela é incerta, não sucesso.
  assert.equal(classificar(alvo, { url: 'https://www.simplifica.es.gov.br/certidao-online/solicitar', html: '<p>carregando</p>' }), 'OUTRO');
});

test('Portal de Servicos autentica dentro de /certidaoweb, nunca no Keycloak', () => {
  const alvo = ALVOS.jucisrs;
  assert.equal(classificar(alvo, { url: 'https://portalservicos.jucisrs.rs.gov.br/certidaoweb/selecionarCertidao.seam', html: '<a>Sair</a>' }), 'AUTENTICADO');
  assert.equal(classificar(alvo, { url: 'https://portalservicos.jucisrs.rs.gov.br/Portal/pages/principal.jsf', html: 'FELIPE Sair' }), 'AUTENTICADO');
  assert.equal(classificar(alvo, { url: 'https://portalservicos.jucisrs.rs.gov.br/auth/realms/Portalservicos/login-actions/x', html: '<a>Sair</a>' }), 'LOGIN');
});

test('pagina de erro do Chrome encerra o alvo na hora', () => {
  assert.equal(classificar(ALVOS.tjsp, { url: 'chrome-error://chromewebdata/', html: '' }), 'ERRO_REDE');
});

test('WAF que classifica como robo vira BLOQUEADO, nao espera', () => {
  const html = '<h1>Bloqueio temporário do portal institucional</h1> Support ID: 16385777316727169456_BOT';
  assert.equal(classificar(ALVOS.tjsc, { url: 'https://certidoes.tjsc.jus.br/identificarSolicitante', html }), 'BLOQUEADO');
});

test('o relatorio nunca carrega query string (code/state do OIDC)', () => {
  assert.equal(caminhoSeguro('https://certidoes.tjsp.jus.br/identificarSolicitante?code=segredo&state=x'), 'certidoes.tjsp.jus.br/identificarSolicitante');
  assert.equal(caminhoSeguro('about:blank'), 'about:blank');
});

test('CCC da SVRS: Soe/Login e LOGIN; a tela do CCC e AUTENTICADO', () => {
  const ccc = ALVOS.ccc;
  assert.ok(ccc, 'ccc no catalogo');
  assert.deepEqual(resolverAlvos('ccc'), ['ccc']);
  assert.equal(classificar(ccc, { url: 'https://dfe-portal.svrs.rs.gov.br/Soe/Login?returnUrl=%2fNFE%2fCCC&provider=OpenIdConnect', html: '' }), 'LOGIN');
  assert.equal(classificar(ccc, { url: 'https://sso.acesso.gov.br/login?client_id=p-dfe-portal.svrs.rs.gov.br', html: '' }), 'GOVBR');
  const form = '<select name="CodUf"></select><input name="CodInscrMf"><button id="BtnPesquisarCodInscrMf">Pesquisar</button>';
  assert.equal(classificar(ccc, { url: 'https://dfe-portal.svrs.rs.gov.br/NFE/CCC', html: form }), 'AUTENTICADO');
  assert.equal(classificar(ccc, { url: 'https://dfe-portal.svrs.rs.gov.br/Nfe/CCC?origem=2', html: form }), 'AUTENTICADO');
  assert.equal(classificar(ccc, { url: 'https://dfe-portal.svrs.rs.gov.br/NFE/CCC', html: '<h1>Erro</h1>' }), 'OUTRO');
  assert.equal(classificar(ccc, { url: 'https://dfe-portal.svrs.rs.gov.br/Erro/NivelGovBrInsuficiente', html: '' }), 'ACESSO_RECUSADO');
  assert.ok(ccc.manter.length > 0, 'CCC declara pagina de manutencao');
});

test('MTE: /Entrar nao e autenticado; /Certidao/Emitir e (anonimo e redirecionado de la)', () => {
  const mte = ALVOS.mte;
  assert.ok(mte, 'mte no catalogo');
  assert.deepEqual(resolverAlvos('mte'), ['mte']);
  assert.match(mte.entrada, /\/login\/Gov_Br\?returnUrl=%2FCertidao%2FEmitir$/);
  assert.equal(classificar(mte, { url: 'https://eprocesso.sit.trabalho.gov.br/Entrar?ReturnUrl=%2FCertidao%2FEmitir', html: 'Entrar com GOV.BR' }), 'LOGIN');
  assert.equal(classificar(mte, { url: 'https://sso.acesso.gov.br/authorize?client_id=eprocesso.sit.trabalho.gov.br', html: '' }), 'GOVBR');
  assert.equal(classificar(mte, { url: 'https://eprocesso.sit.trabalho.gov.br/Certidao/Emitir', html: '<input name="Consulta.NrInscricao"><select id="inscricaoEmpregadorDropdownList"></select>' }), 'AUTENTICADO');
  assert.equal(classificar(mte, { url: 'https://eprocesso.sit.trabalho.gov.br/Certidao/Emitir', html: '<h1>Erro</h1>' }), 'OUTRO');
  assert.ok(mte.manter.length > 0, 'MTE declara pagina de manutencao');
});
