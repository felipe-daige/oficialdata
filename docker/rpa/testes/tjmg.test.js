import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

import puppeteer from 'puppeteer-core';

/**
 * Seletores do TJMG/RUPE contra um DOM que reproduz o que foi MEDIDO em 2026-08-27.
 *
 * O que este teste existe para pegar, e não é hipotético:
 *
 *  1. **A escapada do `:` nos ids do JSF.** Todo id da origem tem `formCriacaoSolicitacaoCertidao:`
 *     no meio, e em CSS o `:` precisa de `\\:`. Errar isso não explode — `querySelector` lança, ou
 *     pior, casa nada e o campo fica vazio num pedido protocolado num tribunal.
 *  2. **O submit REAL é oculto.** `gravarNovaSolicitacao` tem `offsetParent` nulo na tela viva;
 *     `page.click()` recusaria. O clique tem de ser programático, e é o que o módulo faz.
 *  3. **Os campos do documento não existem antes do radio.** Aqui isso é afirmado como contrato:
 *     o fixture NÃO os traz, e o teste prova que o seletor não casa — se um dia alguém "consertar"
 *     preenchendo direto, este teste cai.
 *
 * Roda contra chromium de verdade:
 *   docker exec oficialdata-rpa-1 sh -c 'cd /app && node --test "testes/*.test.js"'
 */
const seletores = JSON.parse(readFileSync(new URL('../seletores.json', import.meta.url), 'utf8'));
const tjmg = seletores.alvos.tjmg;

/** Reproduz a carga LIMPA da tela de criação: sem os campos que o radio revela por ajax. */
const telaCriacaoLimpa = `
<html><body>
<form id="formCriacaoSolicitacaoCertidao" name="formCriacaoSolicitacaoCertidao">
  <input type="radio" name="formCriacaoSolicitacaoCertidao:tipoInstanciaCertidao" value="PRIMEIRA_INSTANCIA">
  <input type="radio" name="formCriacaoSolicitacaoCertidao:tipoInstanciaCertidao" value="SEGUNDA_INSTANCIA">
  <select name="formCriacaoSolicitacaoCertidao:tipoCertidaoCertidao" id="formCriacaoSolicitacaoCertidao:tipoCertidaoCertidao">
    <option value="">Selecione</option><option value="NORMAL">Normal</option><option value="VINTENARIA">Vintenária</option>
  </select>
  <input type="radio" name="formCriacaoSolicitacaoCertidao:tipoNaturezaCertidao" value="CIVEL">
  <input type="radio" name="formCriacaoSolicitacaoCertidao:tipoNaturezaCertidao" value="CRIMINAL">
  <select name="formCriacaoSolicitacaoCertidao:comarcaCertidao2" id="formCriacaoSolicitacaoCertidao:comarcaCertidao2">
    <option value="">Selecione</option><option value="7">ABAETÉ</option><option value="30">BELO HORIZONTE</option>
  </select>
  <input type="radio" name="formCriacaoSolicitacaoCertidao:tipoDocPesquisado" value="DOCUMENTO_CPF">
  <input type="radio" name="formCriacaoSolicitacaoCertidao:tipoDocPesquisado" value="DOCUMENTO_CNPJ">
  <input type="text" id="formCriacaoSolicitacaoCertidao:nomePesquisado" name="formCriacaoSolicitacaoCertidao:nomePesquisado">
  <input type="text" id="formCriacaoSolicitacaoCertidao:nomeSolicitante" name="formCriacaoSolicitacaoCertidao:nomeSolicitante">
  <input type="text" id="formCriacaoSolicitacaoCertidao:cpfSolicitante" name="formCriacaoSolicitacaoCertidao:cpfSolicitante" maxlength="14">
  <input type="text" id="formCriacaoSolicitacaoCertidao:email" name="formCriacaoSolicitacaoCertidao:email">
  <input type="text" id="formCriacaoSolicitacaoCertidao:confirmacaoEmail" name="formCriacaoSolicitacaoCertidao:confirmacaoEmail">
  <input type="text" id="formCriacaoSolicitacaoCertidao:codigoVerificacao" name="formCriacaoSolicitacaoCertidao:codigoVerificacao">
  <input type="hidden" id="responseCaptcha" name="g-recaptcha-response">
  <input type="hidden" id="gerarCodigoVerificacao" name="gerarCodigoVerificacao">
  <input class="botao" id="formCriacaoSolicitacaoCertidao:btnGerarCodigo" name="formCriacaoSolicitacaoCertidao:btnGerarCodigo" type="button" value="Gerar Código" onclick="A4J.AJAX.Submit('formCriacaoSolicitacaoCertidao',event,{'ajaxSingle':'formCriacaoSolicitacaoCertidao:btnGerarCodigo'});return false;">
  <input class="botao" id="formCriacaoSolicitacaoCertidao:formEmailCodigoVerificacao:gerarCodigoVerificacaoCertidao" name="formCriacaoSolicitacaoCertidao:formEmailCodigoVerificacao:gerarCodigoVerificacaoCertidao" type="button" value="Enviar Código de Verificação" onclick="return parent.frames[0].onClickGerarCodigo();;A4J.AJAX.Submit('x',event,{});return false;">
  <input type="submit" id="formCriacaoSolicitacaoCertidao:enviaRecapthca" name="formCriacaoSolicitacaoCertidao:enviaRecapthca" value="Salvar" onclick="return parent.frames[0].onClick();">
  <div id="painelMensagens"><span class="rich-messages-label"></span></div>
  <input type="button" id="formCriacaoSolicitacaoCertidao:gravarNovaSolicitacao" name="formCriacaoSolicitacaoCertidao:gravarNovaSolicitacao" style="display:none">
  <input type="hidden" name="javax.faces.ViewState" value="j_id1">
</form>
</body></html>`;

const comPagina = async (html, tarefa) => {
  const browser = await puppeteer.launch({
    executablePath: process.env.RPA_CHROMIUM ?? '/usr/bin/chromium',
    headless: true,
    args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-gpu', '--disable-crash-reporter', '--disable-breakpad'],
  });

  try {
    const page = await browser.newPage();
    await page.setContent(html);
    return await tarefa(page);
  } finally {
    await browser.close();
  }
};

test('todo seletor crítico da criação casa na tela limpa', async () => {
  await comPagina(telaCriacaoLimpa, async (page) => {
    // Os campos que o ajax do radio revela não existem ainda — é contrato, não falta.
    const reveladosPorAjax = new Set(['cpfPesquisado', 'cnpjPesquisado', 'identidadePesquisado', 'nomeMaePesquisado', 'nomePaiPesquisado']);

    for (const [nome, alvo] of Object.entries(tjmg.criacao)) {
      if (!alvo.critico || reveladosPorAjax.has(nome)) continue;

      const achou = await page.evaluate((css) => document.querySelectorAll(css).length, alvo.css);
      assert.ok(achou > 0, `seletor crítico ${nome} (${alvo.css}) não casou`);
    }

    const token = await page.evaluate((css) => document.querySelectorAll(css).length, tjmg.captcha.token.css);
    assert.equal(token, 1, 'o campo do token do captcha tem de ser único');
  });
});

test('os campos do documento NÃO existem antes do radio', async () => {
  await comPagina(telaCriacaoLimpa, async (page) => {
    for (const nome of ['cpfPesquisado', 'cnpjPesquisado']) {
      const achou = await page.evaluate((css) => document.querySelectorAll(css).length, tjmg.criacao[nome].css);
      assert.equal(achou, 0, `${nome} não pode existir na carga limpa — o radio é que o cria`);
    }
  });
});

test('o botão que manda o e-mail é ajax puro, sem captcha', async () => {
  // 🔴 PROVADO em produção 2026-08-27, depois de uma corrida perdida: o `onclick` do btnGerarCodigo
  // é `A4J.AJAX.Submit(..., ajaxSingle)`. Ele NÃO passa pelo iframe do captcha — quem manda o
  // e-mail é o botão do MODAL que ele abre. Seguir a função `onClickGerarCodigo` do iframe clica no
  // Salvar com o código vazio, e o JSF recusa EM SILÊNCIO (o include de mensagens do fieldset está
  // comentado no fonte da página).
  await comPagina(telaCriacaoLimpa, async (page) => {
    const onclick = await page.evaluate((css) => document.querySelector(css)?.getAttribute('onclick'), tjmg.criacao.gerarCodigo.css);
    assert.match(onclick, /A4J\.AJAX\.Submit/);
    assert.match(onclick, /ajaxSingle/);
    assert.doesNotMatch(onclick, /onClickGerarCodigo/, 'este botão não passa pelo captcha');

    const doModal = await page.evaluate((css) => document.querySelector(css)?.getAttribute('onclick'), tjmg.criacao.modalEnviarCodigo.css);
    assert.match(doModal, /onClickGerarCodigo/, 'quem chama o captcha é o botão do modal');
  });
});

test('o Salvar da etapa 2 delega ao iframe do captcha', async () => {
  // 🔴 O botão VISÍVEL é o que se clica na etapa 2, ao contrário da intuição: o onclick dele roda a
  // função do iframe, que executa o grecaptcha de verdade neste chromium, escreve o token e clica
  // no botão oculto. Clicar direto no oculto devolve "Selecione o reCAPTCHA" (medido).
  await comPagina(telaCriacaoLimpa, async (page) => {
    const onclick = await page.evaluate((css) => document.querySelector(css)?.getAttribute('onclick'), tjmg.criacao.botaoVisivel.css);
    assert.match(onclick, /parent\.frames\[0\]\.onClick\(\)/);
  });
});

test('o submit real é oculto e só o clique programático o alcança', async () => {
  await comPagina(telaCriacaoLimpa, async (page) => {
    const oculto = await page.evaluate(
      (css) => document.querySelector(css).offsetParent === null,
      tjmg.criacao.submeter.css,
    );
    assert.ok(oculto, 'o fixture tem de reproduzir o botão oculto que a origem serve');

    // page.click() recusaria um elemento sem caixa; o clique via evaluate funciona.
    const clicou = await page.evaluate((css) => {
      let vezes = 0;
      const botao = document.querySelector(css);
      botao.addEventListener('click', () => { vezes += 1; });
      botao.click();
      return vezes;
    }, tjmg.criacao.submeter.css);

    assert.equal(clicou, 1, 'o clique programático tem de disparar o botão oculto');
  });
});

test('escrever por atribuição não é truncado pelo maxlength', async () => {
  await comPagina(telaCriacaoLimpa, async (page) => {
    const cpf = '12345678901234567890';
    const tamanho = await page.evaluate((css, v) => {
      const campo = document.querySelector(css);
      campo.value = v;
      return campo.value.length;
    }, tjmg.criacao.cpfSolicitante.css, cpf);

    assert.equal(tamanho, cpf.length, 'maxlength restringe DIGITAÇÃO, não atribuição');
  });
});

test('a sitekey e a ação do v3 são as medidas', () => {
  assert.equal(tjmg.captcha.sitekey, '6LeQY7AUAAAAAEfngXYog4Pmim0eNDxc8kvhHfQy');
  // 🔴 A ação é assinada dentro do token: mudar isto sem medir a origem quebra tudo em silêncio.
  assert.equal(tjmg.captcha.acao, 'submit');
});

/**
 * O sensor de ajax do RichFaces.
 *
 * 🔴 O defeito que este teste guarda foi MEDIDO em 2026-08-28 contra a tela real: a espera antiga
 * era `waitForNetworkIdle({idleTime: 500, timeout: 5000}).catch(() => undefined)` e **nunca**
 * assentava — o badge do reCAPTCHA mantém tráfego de fundo, o teto estourava (5002 ms medidos) e o
 * `.catch` engolia o estouro. Toda "espera de ajax" da montagem era uma pausa fixa de 5 s que não
 * garantia que a resposta tivesse chegado, e a conferência seguia sobre uma tela que ainda ia mudar.
 *
 * O contrato agora é: contar o `onafterajax` do próprio A4J e exigir que ele AVANCE.
 */
test('o sensor conta o ajax que terminou, e a espera exige o contador avançar', async () => {
  const { instalarSensorAjax, marcaAjax, esperarAjax } = await import('../src/tjmg/certidao.js');

  const b = await puppeteer.launch({ executablePath: process.env.RPA_CHROMIUM ?? '/usr/bin/chromium', args: ['--no-sandbox'] });
  const page = await b.newPage();

  // Tela mínima com o A4J que a origem expõe: só `AddListener` e um disparador de resposta.
  await page.setContent(`<html><body><script>
    window.A4J = { AJAX: { _l: [], AddListener(o) { this._l.push(o); },
      responder() { this._l.forEach((o) => o.onafterajax && o.onafterajax()); } } };
  </script></body></html>`);

  assert.equal(await instalarSensorAjax(page), true, 'o sensor deve se instalar quando há A4J');
  assert.equal(await marcaAjax(page), 0, 'começa zerado');

  // Marca colhida ANTES da ação — é o contrato que evita a corrida: entre o clique e a leitura cabe
  // a resposta inteira (325 ms medidos), e uma marca colhida tarde esperaria um ajax que não vem.
  const marca = await marcaAjax(page);
  await page.evaluate(() => setTimeout(() => window.A4J.AJAX.responder(), 50));
  await esperarAjax(page, marca, 3000);

  assert.equal(await marcaAjax(page), 1, 'o contador avançou com a resposta');

  // Sem resposta nenhuma, a espera FALHA em vez de seguir calada — silêncio aqui era o defeito.
  const marcaParada = await marcaAjax(page);
  await assert.rejects(
    () => esperarAjax(page, marcaParada, 700),
    /não respondeu/,
    'ajax que não volta tem de estourar, nunca virar sucesso silencioso',
  );

  await b.close();
});

test('sem A4J na página o sensor não finge que instalou', async () => {
  const { instalarSensorAjax } = await import('../src/tjmg/certidao.js');

  const b = await puppeteer.launch({ executablePath: process.env.RPA_CHROMIUM ?? '/usr/bin/chromium', args: ['--no-sandbox'] });
  const page = await b.newPage();
  await page.setContent('<html><body>sem richfaces</body></html>');

  assert.equal(await instalarSensorAjax(page), false);

  await b.close();
});

/**
 * A leitura VIVA do formulário — a evidência que faltava no §5.4 do SDD.
 *
 * 🔴 Este teste reproduz a armadilha que produziu uma causa raiz errada em 2026-08-28. O HTML que o
 * RPA arquiva NÃO é prova do que está escolhido: valor posto por JS é *propriedade*, e
 * `page.content()` serializa o *atributo* que veio do servidor. Numa tela em que o CIVEL nasce com
 * `checked="checked"` e o CRIMINAL foi marcado por script, o arquivo mostra CIVEL e a página mostra
 * CRIMINAL. `lerEscolhasVivas` tem de ler a página.
 */
test('a leitura viva enxerga o rádio marcado por script, e o HTML arquivado mente', async () => {
  const { lerEscolhasVivas } = await import('../src/tjmg/certidao.js');

  // A tela como o servidor a manda: CIVEL marcado no ATRIBUTO.
  const telaComDefaultCivel = telaCriacaoLimpa.replace(
    `name="formCriacaoSolicitacaoCertidao:tipoNaturezaCertidao" value="CIVEL"`,
    `name="formCriacaoSolicitacaoCertidao:tipoNaturezaCertidao" value="CIVEL" checked="checked"`,
  );

  await comPagina(telaComDefaultCivel, async (page) => {
    // Marcar CRIMINAL como o `marcarRadio` faz: por clique, o que mexe na PROPRIEDADE.
    await page.evaluate((css) => {
      [...document.querySelectorAll(css)].find((i) => i.value === 'CRIMINAL').click();
    }, tjmg.criacao.natureza.css);

    const vivo = await lerEscolhasVivas(page);
    const arquivado = await page.content();

    assert.equal(vivo.natureza, 'CRIMINAL', 'a leitura viva tem de ver o que o navegador vai enviar');
    // A prova de que o arquivo não serve como evidência: ele continua dizendo CIVEL.
    assert.match(arquivado, /value="CIVEL" checked="checked"/);
  });
});

test('a leitura viva devolve os campos que decidem o pedido', async () => {
  const { lerEscolhasVivas } = await import('../src/tjmg/certidao.js');

  await comPagina(telaCriacaoLimpa, async (page) => {
    await page.evaluate((css) => {
      const marcar = (seletor, v) => [...document.querySelectorAll(seletor)].find((i) => i.value === v).click();
      marcar(css.instancia, 'PRIMEIRA_INSTANCIA');
      marcar(css.natureza, 'CRIMINAL');
      marcar(css.tipoDocumento, 'DOCUMENTO_CPF');
      document.querySelector(css.tipo).value = 'NORMAL';
      document.querySelector(css.comarca).value = '30';
      document.querySelector(css.nome).value = 'FULANO DE TAL';
      document.querySelector(css.codigo).value = '1234-5678-9012-3456-7890';
    }, {
      instancia: tjmg.criacao.instancia.css,
      natureza: tjmg.criacao.natureza.css,
      tipoDocumento: tjmg.criacao.tipoDocumento.css,
      tipo: tjmg.criacao.tipo.css,
      comarca: tjmg.criacao.comarca.css,
      nome: tjmg.criacao.nomePesquisado.css,
      codigo: tjmg.criacao.codigoVerificacao.css,
    });

    const vivo = await lerEscolhasVivas(page);

    assert.deepEqual(
      { natureza: vivo.natureza, instancia: vivo.instancia, tipo: vivo.tipo, comarca: vivo.comarca },
      { natureza: 'CRIMINAL', instancia: 'PRIMEIRA_INSTANCIA', tipo: 'NORMAL', comarca: '30' },
    );
    assert.equal(vivo.nomePesquisado, 'FULANO DE TAL');
    assert.equal(vivo.codigoVerificacao, '1234-5678-9012-3456-7890');
    // O campo do documento só nasce depois do ajax do radio; na tela limpa ele não existe, e a
    // leitura tem de dizer `null` em vez de inventar.
    assert.equal(vivo.documento, null);
  });
});

/**
 * Controle MEDIDO como mudo não vira falha.
 *
 * 🔴 Custou uma corrida em 2026-08-28: com a espera pelo `onafterajax` exigindo avanço em TODO
 * controle, a montagem inteira morria em 15 s no select de comarca — o único da tela que não
 * dispara ajax nenhum (medido: contador parado em 6 s, valor colando sozinho). A medição vive no
 * `seletores.json` (`disparaAjax`), e quem garante o valor do controle mudo é a `conferirMontagem`.
 */
test('a espera de ajax só estoura onde o ajax foi MEDIDO como existente', async () => {
  const { esperarAjax } = await import('../src/tjmg/certidao.js');

  const b = await puppeteer.launch({ executablePath: process.env.RPA_CHROMIUM ?? '/usr/bin/chromium', args: ['--no-sandbox'] });
  const page = await b.newPage();
  await page.setContent(`<html><body><script>
    window.A4J = { AJAX: { _l: [], AddListener(o) { this._l.push(o); } } };
  </script></body></html>`);

  // Nada responde: o controle que DEVE disparar ajax falha alto...
  await assert.rejects(() => esperarAjax(page, 0, 700, true, 'radio natureza'), /não respondeu/);

  // ...e o controle medido como mudo passa sem barulho.
  await esperarAjax(page, 0, 700, false, 'select comarca');

  await b.close();
});

test('a medição de quem dispara ajax está no seletores.json, não no código', () => {
  // O select de comarca é o único mudo. Se um dia a origem mudar, é ESTE arquivo que muda.
  assert.equal(tjmg.criacao.comarca.disparaAjax, false);

  for (const campo of ['tipoDocumento', 'instancia', 'natureza', 'tipo']) {
    assert.equal(tjmg.criacao[campo].disparaAjax, true, `${campo} foi medido disparando ajax`);
  }
});
