import { randomUUID } from 'node:crypto';
import { inflateSync } from 'node:zlib';
import { mkdir, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

import { arquivar } from '../comprovante.js';
import { config, seletores } from '../config.js';
import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';

/**
 * Certidão judicial cível/criminal do TJMG, pelo sistema RUPE.
 *
 * Contrato medido (sem protocolar nada) e decisões de produto:
 * `docs/verticais/advocacia/certidao-tjmg-rupe.md`. O que este arquivo assume, e por quê:
 *
 * 1. **O token do reCAPTCHA v3 vem PRONTO, no corpo da chamada.** Quem resolve é o Laravel
 *    (`CapSolver::resolverRecaptchaV3`), porque cada chamada aqui precisa de exatamente UM token e
 *    a alternativa era manter um segundo CapSolver em Node. A ação assinada é `submit` e a sitekey
 *    está em `seletores.json` — token gerado com outra ação é recusado parecendo "token inválido".
 *
 * 2. **O iframe do captcha não é operado.** O `/rupe/recaptcha.html` do próprio RUPE só escreve o
 *    token em `#responseCaptcha` do PAI e clica no botão real. Fazemos as duas coisas direto.
 *
 * 3. **O botão visível não submete.** `enviaRecapthca` (com o typo da origem) só chama o JS do
 *    iframe. Quem submete é `gravarNovaSolicitacao` / `pesquisar`.
 *
 * 4. 🔴 **As telas de RESPOSTA não foram medidas** — medi-las exige protocolar de verdade, que é
 *    justamente o gate da F3. Por isso nada aqui adivinha seletor de resposta: o retorno traz o
 *    TEXTO da tela e o comprovante arquivado, e o número da solicitação sai por PADRÃO (18 dígitos,
 *    a forma que a cartilha da Corregedoria mostra), nunca por seletor inventado. Não achou o
 *    número = `FALHA`, jamais um sucesso de mentira.
 */
const alvo = () => seletores.alvos.tjmg;

/** Sessões de criação penduradas entre `iniciar` e `confirmar`. id => { page, contexto, ... } */
const sessoes = new Map();

/**
 * Escreve por ATRIBUIÇÃO, não por `type()`.
 *
 * Mesma razão do login do ONR: `maxlength` trunca digitação e não trunca atribuição, e um campo
 * truncado pela metade viraria um pedido com CPF errado protocolado num tribunal.
 */
const preencher = async (page, css, valor) => {
  const escreveu = await page.evaluate(
    (seletor, v) => {
      const campo = document.querySelector(seletor);
      if (!campo) return null;
      campo.focus();
      campo.value = v;
      campo.dispatchEvent(new Event('input', { bubbles: true }));
      campo.dispatchEvent(new Event('change', { bubbles: true }));
      return campo.value.length;
    },
    css,
    valor,
  );

  if (escreveu === null) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, `campo ${css} não existe na tela`, {
      recuperavel: false,
      contexto: { campo: css },
    });
  }

  if (escreveu !== valor.length) {
    throw new FalhaRpa(
      CODIGO.FORMA_INESPERADA,
      `o campo ${css} recebeu ${escreveu} de ${valor.length} caracteres`,
      { contexto: { campo: css, escreveu, esperado: valor.length } },
    );
  }
};

/**
 * Espera o ajax do RichFaces assentar.
 *
 * 🔴 Toda escolha nesta tela (radio E select) dispara `A4J.AJAX.Submit` e re-renderiza um pedaço do
 * formulário. A resposta chega DEPOIS, e o que ela repinta volta ao estado do bean — apagando o que
 * foi escrito no intervalo. Sem esta espera entre um controle e o próximo, o segundo apaga o
 * primeiro, e a conferência de leitura passa (porque roda antes da resposta chegar) enquanto o
 * envio vai vazio. Foi o que aconteceu em três corridas seguidas em 2026-08-27.
 */
/**
 * Sensor de ajax do RichFaces: conta as respostas que TERMINARAM.
 *
 * `A4J.AJAX.AddListener({onafterajax})` é o gancho da própria biblioteca da tela — chamado quando a
 * resposta foi processada e o DOM já foi atualizado. É o marcador POSITIVO que faltava.
 *
 * Idempotente e auto-instalável: o contador vive no `window`, então some a cada navegação de
 * verdade (o Salvar da etapa 2). Quem chama não precisa saber disso.
 */
export const instalarSensorAjax = (page) =>
  page
    .evaluate(() => {
      if (window.__a4jConcluidos !== undefined) return true;
      if (!window.A4J?.AJAX?.AddListener) return false;
      window.__a4jConcluidos = 0;
      window.A4J.AJAX.AddListener({
        onafterajax: () => {
          window.__a4jConcluidos += 1;
        },
      });

      return true;
    })
    .catch(() => false);

/**
 * Espera o ajax do RichFaces TERMINAR — não a rede ficar quieta.
 *
 * 🔴 A versão anterior era `waitForNetworkIdle({idleTime: 500, timeout: 5000}).catch(() => undefined)`
 * e **não esperava coisa nenhuma**. Medido em 2026-08-28 contra a tela real: a rede NUNCA assenta
 * (5002 ms, teto estourado) porque o badge do reCAPTCHA mantém tráfego de fundo — e o `.catch`
 * engolia o estouro. Ou seja: toda espera desta tela era uma pausa fixa de 5 s que não garantia que
 * a resposta tivesse chegado. O comentário antigo até dizia que "rede parada é raro"; o que faltou
 * foi tirar a conclusão.
 *
 * Agora espera o CONTADOR do `onafterajax` avançar. Medido na mesma tela: o rádio responde em
 * ~325 ms e o select em ~422 ms, contra os 5 s cegos de antes. São ~20 esperas por pedido, então
 * isto devolve cerca de um minuto e meio ao orçamento do job — que é o mesmo orçamento que estourou
 * no lote 431 e fez o motor perder uma certidão já protocolada.
 *
 * Se o contador não avançar dentro do teto, **falha alto**. Silêncio aqui é o que deixava a
 * montagem seguir sobre uma tela que ainda ia mudar.
 */
/**
 * Quantos ajax já terminaram. 🔴 Ler ANTES de disparar a ação, nunca depois: entre o clique e a
 * leitura cabe a resposta inteira (medido: 325 ms), e uma marca colhida tarde faria a espera
 * aguardar um SEGUNDO ajax que nunca vem.
 */
export const marcaAjax = (page) =>
  page.evaluate(() => window.__a4jConcluidos ?? null).catch(() => null);

export const esperarAjax = async (page, marca = null, teto = 15000, exigir = true, onde = '') => {
  const instalado = await instalarSensorAjax(page);

  if (!instalado) {
    // Sem A4J na página não há ajax do RichFaces para esperar (tela ainda carregando, ou navegação
    // acabou de trocar o documento). Pausa curta e segue — nunca foi este o caminho crítico.
    await new Promise((r) => setTimeout(r, 500));

    return;
  }

  const antes = marca ?? (await page.evaluate(() => window.__a4jConcluidos));

  try {
    await page.waitForFunction(
      (n) => window.__a4jConcluidos > n,
      { timeout: teto, polling: 100 },
      antes,
    );
  } catch {
    // 🔴 Controle MEDIDO como mudo (`disparaAjax: false` no `seletores.json`) não é falha: o select
    // de comarca é o único da tela que não dispara nada, o valor simplesmente cola, e exigir ajax
    // dele travava a montagem inteira nos 15 s do teto. Quem garante o valor aqui é a
    // `conferirMontagem`, que lê a tela de volta antes de qualquer submit.
    if (!exigir) {
      return;
    }

    throw new FalhaRpa(
      CODIGO.FORMA_INESPERADA,
      `o ajax do RichFaces não respondeu em ${teto} ms${onde === '' ? '' : ` para ${onde}`}`
        + ' — a montagem seguiria sobre uma tela que ainda vai mudar',
      { recuperavel: true, contexto: { campo: onde } },
    );
  }
};

/** Marca um radio pelo NOME do grupo e pelo `value`, que é como a origem os identifica. */
const marcarRadio = async (page, css, valor, exigirAjax = true) => {
  await instalarSensorAjax(page);
  const marca = await marcaAjax(page);
  const marcou = await page.evaluate(
    (seletor, v) => {
      const opcao = [...document.querySelectorAll(seletor)].find((i) => i.value === v);
      if (!opcao) return false;
      opcao.click();
      return opcao.checked;
    },
    css,
    valor,
  );

  if (!marcou) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, `radio ${css} não aceitou o valor ${valor}`, {
      contexto: { campo: css, valor },
    });
  }

  await esperarAjax(page, marca, exigirAjax ? 15000 : 1500, exigirAjax, css);
};

const selecionar = async (page, css, valor, exigirAjax = true) => {
  await instalarSensorAjax(page);
  const marca = await marcaAjax(page);
  const escolheu = await page.evaluate(
    (seletor, v) => {
      const campo = document.querySelector(seletor);
      if (!campo) return null;
      const tem = [...campo.options].some((o) => o.value === v);
      if (!tem) return false;
      campo.value = v;
      campo.dispatchEvent(new Event('change', { bubbles: true }));
      return campo.value === v;
    },
    css,
    valor,
  );

  if (escolheu === null) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, `select ${css} não existe na tela`, { contexto: { campo: css } });
  }

  if (!escolheu) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `o select ${css} não tem a opção ${valor}`, {
      contexto: { campo: css, valor },
    });
  }

  await esperarAjax(page, marca, exigirAjax ? 15000 : 1500, exigirAjax, css);
};

/** O token do v3 e a flag de "gerar código" moram em campos escondidos, sem prefixo de form. */
const escreverEscondido = async (page, css, valor) => {
  const ok = await page.evaluate(
    (seletor, v) => {
      const campo = document.querySelector(seletor);
      if (!campo) return false;
      campo.value = v;
      return true;
    },
    css,
    valor,
  );

  if (!ok) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, `campo escondido ${css} não existe na tela`, {
      contexto: { campo: css },
    });
  }
};

/**
 * Marca o radio do documento e ESPERA o campo que ele revela.
 *
 * 🔴 Medido em 2026-08-27: `tipoDocPesquisado` dispara ajax do JSF que CRIA os campos — eles não
 * existem no DOM da carga limpa. Preencher sem esperar não falha ruidosamente: escreve num campo
 * que ainda não nasceu e o pedido vai ao tribunal SEM o documento, que é justamente o dado que
 * separa o alvo dos homônimos. Por isso a espera é explícita e a ausência é falha.
 */
const marcarDocumentoEEsperar = async (page, tipoDocumento, cssRevelado) => {
  const s = alvo();
  await marcarRadio(page, s.criacao.tipoDocumento.css, tipoDocumento, s.criacao.tipoDocumento.disparaAjax !== false);

  try {
    await page.waitForSelector(cssRevelado, { visible: true, timeout: config.navegador.timeoutMs });
  } catch {
    throw new FalhaRpa(
      CODIGO.SELETOR_AUSENTE,
      `o radio ${tipoDocumento} não revelou o campo ${cssRevelado} — o ajax do JSF mudou`,
      { recuperavel: true, contexto: { tipoDocumento, campo: cssRevelado } },
    );
  }
};

/**
 * Lê de volta o que foi escrito e compara, campo a campo, antes de qualquer submit.
 *
 * 🔴 Existe por causa de um bug MEDIDO: o ajax do radio do documento re-renderiza o bloco e apaga
 * os selects preenchidos antes dele. Ninguém reclamou — `selecionar()` tinha conferido no instante
 * da escrita, e a conferência no instante da escrita não vale nada quando outro evento vem depois.
 *
 * O campo com máscara (CPF vira `084.036.521-78`) é comparado só pelos dígitos: a máscara é da
 * origem e não é divergência.
 */
const conferirMontagem = async (page, textos, escolhas) => {
  const divergencias = await page.evaluate(
    (mapaTexto, mapaEscolha) => {
      const so = (v) => String(v ?? '').replace(/\D/g, '');
      const problemas = [];

      for (const [css, esperado] of Object.entries(mapaTexto)) {
        const campo = document.querySelector(css);
        if (!campo) {
          problemas.push({ css, esperado, achado: null, motivo: 'campo sumiu' });
          continue;
        }

        const igual = /^[\d.\-/]+$/.test(esperado)
          ? so(campo.value) === so(esperado)
          : campo.value.trim().toUpperCase() === String(esperado).trim().toUpperCase();

        if (!igual) problemas.push({ css, esperado, achado: campo.value, motivo: 'valor diferente' });
      }

      for (const [css, esperado] of Object.entries(mapaEscolha)) {
        const marcado = [...document.querySelectorAll(css)].find((i) => i.checked);
        if (marcado?.value !== esperado) {
          problemas.push({ css, esperado, achado: marcado?.value ?? null, motivo: 'escolha diferente' });
        }
      }

      return problemas;
    },
    textos,
    escolhas,
  );

  if (divergencias.length > 0) {
    throw new FalhaRpa(
      CODIGO.FORMA_INESPERADA,
      `a tela não ficou com o que foi escrito em ${divergencias.length} campo(s) — nada foi enviado`,
      { recuperavel: true, contexto: { divergencias } },
    );
  }
};

/**
 * Lê o estado VIVO do formulário — o que o navegador realmente vai enviar.
 *
 * 🔴 Existe porque o HTML arquivado NÃO é prova do que está escolhido: valor posto por JS é
 * *propriedade*, e `page.content()` serializa o *atributo* que veio do servidor. O `checked="checked"`
 * do CIVEL aparece no arquivo mesmo com o rádio vivo em CRIMINAL — foi essa confusão que produziu uma
 * causa raiz errada em 2026-08-28. Aqui se lê `.checked` e `.value`, na página viva, e o resultado
 * volta no corpo da resposta para virar evidência do lado do Laravel.
 */
export const lerEscolhasVivas = async (page) => {
  const s = alvo();

  return page
    .evaluate(
      (css) => {
        const marcado = (seletor) => [...document.querySelectorAll(seletor)].find((i) => i.checked)?.value ?? null;
        const valor = (seletor) => document.querySelector(seletor)?.value ?? null;

        return {
          natureza: marcado(css.natureza),
          instancia: marcado(css.instancia),
          tipoDocumento: marcado(css.tipoDocumento),
          tipo: valor(css.tipo),
          comarca: valor(css.comarca),
          nomePesquisado: valor(css.nomePesquisado),
          documento: valor(css.cpf) ?? valor(css.cnpj),
          codigoVerificacao: valor(css.codigo),
        };
      },
      {
        natureza: s.criacao.natureza.css,
        instancia: s.criacao.instancia.css,
        tipoDocumento: s.criacao.tipoDocumento.css,
        tipo: s.criacao.tipo.css,
        comarca: s.criacao.comarca.css,
        nomePesquisado: s.criacao.nomePesquisado.css,
        cpf: s.criacao.cpfPesquisado.css,
        cnpj: s.criacao.cnpjPesquisado.css,
        codigo: s.criacao.codigoVerificacao.css,
      },
    )
    .catch(() => null);
};

/**
 * Abre uma tela pública do RUPE e prova que ela é a tela, e não o desafio do F5.
 *
 * O `curl` puro recebe a página do desafio com `200` — foi o que fez o levantamento de 2026-08-24
 * concluir que o portal estava fechado. O marcador POSITIVO é o `ViewState` do JSF: existe na tela
 * de verdade e não existe no desafio.
 */
const abrirTela = async (page, url, seletorMarcador) => {
  await page.goto(url, { waitUntil: 'networkidle2' });

  try {
    await page.waitForSelector(seletorMarcador, { timeout: config.navegador.timeoutMs });
    // O sensor de ajax entra aqui, com a tela já de pé: assim toda ação posterior colhe a marca
    // sobre um contador que já existe, em vez de instalá-lo no meio da própria corrida.
    await instalarSensorAjax(page);
  } catch {
    const html = await page.content();
    if (/f5_cspm|f5avr\d+_cspm_/.test(html)) {
      throw new FalhaRpa(
        CODIGO.DESAFIO_ANTIBOT,
        'a borda do TJMG (F5 BIG-IP) devolveu o desafio JavaScript e ele não se resolveu a tempo',
        { recuperavel: true, contexto: { url } },
      );
    }

    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, `a tela ${url} carregou sem ${seletorMarcador}`, {
      recuperavel: true,
      contexto: { url, marcador: seletorMarcador },
    });
  }
};

/**
 * Clica e espera o A4J responder.
 *
 * 🔴 **Nunca há navegação.** A tela é RichFaces: todo botão é `A4J.AJAX.Submit(...); return false;`.
 * A primeira versão esperava `waitForNavigation` e queimava os 45 s do timeout em toda corrida,
 * para no fim capturar a mesma tela. Hoje a espera é pelo ajax do A4J TERMINAR (ver `esperarAjax`),
 * não pela rede ficar quieta — nesta tela ela nunca fica.
 */
const submeterEEsperar = async (page, css) => {
  // Marca colhida ANTES do clique, pelo mesmo motivo de `marcarRadio`: a resposta pode chegar antes
  // de conseguirmos ler o contador.
  await instalarSensorAjax(page);
  const marca = await marcaAjax(page);

  // 🔴 A tela é ajax na maior parte do tempo, MAS o Salvar navega de verdade — e nesse instante o
  // frame antigo é destruído. Sem armar a espera de navegação ANTES do clique, a leitura seguinte
  // morre com "Attempted to use detached Frame" e o resultado se perde mesmo que o pedido tenha
  // sido gravado (medido 2026-08-27). Armar antes cobre os dois casos: ajax e navegação.
  const navegacao = page
    .waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 25000 })
    .then(() => true)
    .catch(() => false);

  await page.evaluate((seletor) => document.querySelector(seletor)?.click(), css).catch(() => undefined);

  const navegou = await navegacao;

  if (!navegou) {
    // 🔴 Aqui o contador do A4J é ACELERADOR, não juiz: se a resposta chega, seguimos na hora; se
    // não avançar, caímos no marcador que já provou este fluxo em produção — o modal "Aguarde"
    // sumindo, logo abaixo, e as mensagens de validação do JSF. Estourar aqui transformaria em
    // falha um submit que gravou a cível de 2026-08-27 sob espera cega.
    await esperarAjax(page, marca, 15000, false, css);
  }

  await new Promise((r) => setTimeout(r, navegou ? 2500 : 1200));

  // 🔴 ESPERAR O "Aguarde" SUMIR. O RichFaces mostra um modal de status (`j_id141:status`) enquanto
  // o servidor trabalha, e o Salvar da certidão leva vários segundos — a pesquisa de processos roda
  // ali. Ler a tela com o "Aguarde" aberto devolve a tela ANTERIOR e faz um pedido bem-sucedido
  // parecer falha (medido 2026-08-27: "a tela não trouxe número de solicitação", com o modal
  // visível no print).
  await page
    .waitForFunction(
      () => ![...document.querySelectorAll('div, span')].some(
        (n) => n.offsetParent !== null && (n.innerText ?? '').trim() === 'Aguarde',
      ),
      { timeout: 90000, polling: 500 },
    )
    .catch(() => undefined);

  await new Promise((r) => setTimeout(r, 1500));

  return navegou;
};

/**
 * Mensagens de validação do RichFaces (`rich-messages`), se houver.
 *
 * 🔴 Existe porque o fieldset principal tem o include de mensagens COMENTADO no fonte da página:
 * há caminho em que o JSF recusa e a tela volta IDÊNTICA, sem aviso nenhum. Foi assim que o
 * primeiro pedido "deu certo" sem ter feito nada. Ler daqui é o que separa recusa de silêncio.
 */
const mensagensDaTela = async (page) => {
  for (let i = 0; i < 3; i++) {
    try {
      return await page.evaluate(
        (css) => [...document.querySelectorAll(css)].map((n) => (n.innerText ?? '').trim()).filter(Boolean),
        '.rich-messages-label',
      );
    } catch {
      // frame trocado no meio da leitura: esperar o novo assentar e tentar de novo
      await new Promise((r) => setTimeout(r, 1200));
    }
  }

  return [];
};

const textoDaTela = async (page) => {
  for (let i = 0; i < 3; i++) {
    try {
      return await page.evaluate(() => (document.body?.innerText ?? '').replace(/\n{2,}/g, '\n').trim());
    } catch {
      await new Promise((r) => setTimeout(r, 1200));
    }
  }

  return '';
};

/**
 * Número da solicitação: 18 dígitos, a forma que a cartilha da Corregedoria mostra
 * (`201909040006157746`). Sai por PADRÃO e não por seletor porque a tela de resposta ainda não foi
 * medida — e um seletor inventado devolveria `null` para sempre, calado.
 */
const acharNumeroSolicitacao = (texto) => texto.match(/\b\d{18}\b/)?.[0] ?? null;

const exigirConfig = () => {
  const { solicitanteNome, solicitanteCpf, solicitanteEmail } = config.tjmg;

  if (solicitanteNome === '' || solicitanteCpf === '' || solicitanteEmail === '') {
    throw new FalhaRpa(
      CODIGO.CREDENCIAL_AUSENTE,
      'o solicitante do TJMG não está configurado (RPA_TJMG_SOLICITANTE_NOME/CPF/EMAIL)',
      { recuperavel: false },
    );
  }
};

const exigirTrava = () => {
  if (!config.tjmg.permitirProtocolo) {
    throw new FalhaRpa(
      CODIGO.CREDENCIAL_RECUSADA,
      'protocolar no TJMG está TRAVADO no container (RPA_TJMG_PERMITIR_PROTOCOLO=false). '
        + 'Protocolar cria uma solicitação real num tribunal, assinada em nome de uma pessoa nossa, '
        + 'e põe um servidor público a trabalhar — não tem desfazer.',
      { recuperavel: false },
    );
  }
};

/** Fecha e esquece uma sessão pendurada. Idempotente de propósito: é chamada de três lugares. */
const descartarSessao = async (id, motivo) => {
  const sessao = sessoes.get(id);
  if (!sessao) return;

  sessoes.delete(id);

  try {
    await sessao.page.close();
    await sessao.contexto.close();
  } catch {
    // aba já morta não é problema: o objetivo era exatamente esse
  }

  log.info('tjmg: sessão de criação descartada', { sessao: id, motivo });
};

/** Varredor das abas abandonadas. Sem ele, um `confirmar` que nunca chega vaza um contexto vivo. */
export const varrerSessoesTjmg = async () => {
  const agora = Date.now();

  for (const [id, sessao] of sessoes) {
    if (sessao.expiraEm <= agora) {
      await descartarSessao(id, 'teto de espera do código estourou');
    }
  }
};

export const sessoesTjmgEstado = () => ({
  abertas: sessoes.size,
  maximo: config.tjmg.sessoesMax,
  tetoMs: config.tjmg.sessaoTetoMs,
});

/**
 * A montagem inteira do formulário, numa função de MÓDULO — porque ela roda TRÊS vezes:
 * na carga da tela, depois de o modal do código zerar tudo, e de novo na etapa 2, imediatamente
 * antes do Salvar que grava. Repetir o código seria repetir o bug.
 *
 * 🔴 Ela é chamada da etapa 2 (`confirmarSolicitacao`), que vive fora do escopo da etapa 1 — foi
 * exatamente essa fronteira que deixou passar a natureza CRIMINAL: entre o envio do código e o
 * Salvar não havia nada reafirmando as escolhas, e o que o servidor devolveu naquele intervalo é
 * o que foi gravado.
 */
const montarFormulario = async (page, dados) => {
  const s = alvo();
  const ehCpf = dados.tipoDocumento === 'DOCUMENTO_CPF';
  const campoDocumento = ehCpf ? s.criacao.cpfPesquisado.css : s.criacao.cnpjPesquisado.css;

  // 🔴 O RADIO DO DOCUMENTO VEM PRIMEIRO, e a ordem custou um bug real (2026-08-27).
  //
  // O ajax que ele dispara não só CRIA os campos do documento: ele re-renderiza o bloco e
  // **zera os selects já preenchidos**. Na primeira versão, Tipo e Comarca eram preenchidos
  // antes e voltavam para "Selecione" sem erro nenhum — `selecionar()` tinha conferido e passado,
  // e o HTML arquivado não denuncia (valor posto por JS é propriedade, não atributo). Só o PRINT
  // mostrou. Teria virado certidão do tipo e da comarca errados, protocolada num tribunal.
  // 🔴 A ORDEM É LEI NESTA TELA, e descobri-la custou três corridas.
  //
  // TODO controle de escolha (os radios e os DOIS selects) dispara ajax do RichFaces que
  // re-renderiza o bloco "Dados da Certidão" e **apaga os campos de texto já preenchidos**. Medido
  // em 2026-08-27: com CPF e Nome preenchidos ANTES do select de Tipo/Comarca, os dois voltavam
  // vazios sem erro nenhum — e o pedido chegava ao servidor sem eles ("CPF Pesquisado é um campo
  // obrigatório").
  //
  // Regra: **primeiro tudo que re-renderiza, depois tudo que é texto.** Nunca intercalar.
  //
  // 🔴 Quem dispara ajax e quem não dispara é MEDIÇÃO, e mora no `seletores.json` (`disparaAjax`).
  // O select de comarca é o ÚNICO controle de escolha mudo da tela — medido em 2026-08-28: o
  // contador do `onafterajax` não sai do lugar e o valor cola sozinho. Exigir ajax dele fazia a
  // montagem inteira morrer no teto de 15 s, com uma mensagem que acusava a tela em vez do código.
  await marcarDocumentoEEsperar(page, dados.tipoDocumento, campoDocumento);
  await marcarRadio(page, s.criacao.instancia.css, dados.instancia, s.criacao.instancia.disparaAjax !== false);
  await marcarRadio(page, s.criacao.natureza.css, dados.natureza, s.criacao.natureza.disparaAjax !== false);
  await selecionar(page, s.criacao.tipo.css, dados.tipo, s.criacao.tipo.disparaAjax !== false);
  await selecionar(page, s.criacao.comarca.css, String(dados.comarcaId), s.criacao.comarca.disparaAjax !== false);

  await preencher(page, campoDocumento, dados.documento);
  await preencher(page, s.criacao.nomePesquisado.css, dados.nomePesquisado);

  // Opcionais, e só no caminho PF. Desempatam homônimo quando existem; quase nunca existem.
  if (ehCpf) {
    for (const [valor, seletor] of [
      [dados.identidade, s.criacao.identidadePesquisado.css],
      [dados.nomeMae, s.criacao.nomeMaePesquisado.css],
      [dados.nomePai, s.criacao.nomePaiPesquisado.css],
    ]) {
      if (typeof valor === 'string' && valor.trim() !== '') {
        await preencher(page, seletor, valor.trim());
      }
    }
  }

  await preencher(page, s.criacao.nomeSolicitante.css, config.tjmg.solicitanteNome);
  await preencher(page, s.criacao.cpfSolicitante.css, config.tjmg.solicitanteCpf);
  await preencher(page, s.criacao.email.css, config.tjmg.solicitanteEmail);
  await preencher(page, s.criacao.confirmacaoEmail.css, config.tjmg.solicitanteEmail);

  // 🔴 LER DE VOLTA ANTES DE DISPARAR. Reordenar resolveu o caso conhecido; isto resolve a
  // CLASSE. Qualquer re-render do JSF que apague um campo — hoje ou no próximo deploy deles —
  // para aqui, e não no tribunal. Comparar por valor, não confiar em ter escrito.
  await conferirMontagem(page, {
    [s.criacao.tipo.css]: dados.tipo,
    [s.criacao.comarca.css]: String(dados.comarcaId),
    [campoDocumento]: dados.documento,
    [s.criacao.nomePesquisado.css]: dados.nomePesquisado,
    [s.criacao.nomeSolicitante.css]: config.tjmg.solicitanteNome,
    [s.criacao.cpfSolicitante.css]: config.tjmg.solicitanteCpf,
    [s.criacao.email.css]: config.tjmg.solicitanteEmail,
    [s.criacao.confirmacaoEmail.css]: config.tjmg.solicitanteEmail,
  }, {
    [s.criacao.instancia.css]: dados.instancia,
    [s.criacao.natureza.css]: dados.natureza,
    [s.criacao.tipoDocumento.css]: dados.tipoDocumento,
  });
};

/**
 * ETAPA 1 — monta a solicitação e pede o código de verificação por e-mail.
 *
 * A aba fica ABERTA depois de responder: o `jsessionid` e o `ViewState` da tela morrem com ela, e o
 * código só vale nessa sessão. Ela não segura a fila (esta chamada e a `confirmar` são entradas
 * separadas), mas segura um contexto de chromium — daí o teto e o varredor.
 *
 * Com a trava desligada, tudo é montado e conferido e o código NÃO é disparado: dá para validar
 * seletor e preenchimento sem tocar no tribunal.
 */
export const iniciarSolicitacao = async (abrirContexto, dados) => {
  exigirConfig();

  if (sessoes.size >= config.tjmg.sessoesMax) {
    throw new FalhaRpa(
      CODIGO.FORMA_INESPERADA,
      `já há ${sessoes.size} solicitações do TJMG esperando código (teto ${config.tjmg.sessoesMax})`,
      { recuperavel: true },
    );
  }

  const s = alvo();
  const { contexto, page } = await abrirContexto();

  try {
    await abrirTela(page, s.urls.criar, s.criacao.viewstate.css);

    await montarFormulario(page, dados);

    const comprovanteMontagem = await arquivar(page, { conta: 'tjmg', rotulo: 'criacao-montada' });

    // 🔴 A trava fica DEPOIS da montagem inteira de propósito: assim o ensaio exercita cada seletor
    // e cada valor, e só não aperta o gatilho.
    exigirTrava();

    // 🔴 "Gerar Código" é o `btnGerarCodigo`, e ele NÃO passa pelo captcha — o `onclick` dele é
    // `A4J.AJAX.Submit(..., ajaxSingle)`, ajax puro do RichFaces. Medido no HTML da própria tela em
    // 2026-08-27, depois de a primeira versão seguir a função `onClickGerarCodigo` do iframe do
    // captcha, que a página NÃO usa.
    //
    // O que aconteceu ao seguir o iframe: clicamos no `gravarNovaSolicitacao` (o Salvar) com o
    // `codigoVerificacao` ainda vazio. A validação do JSF recusou **em silêncio** — o include de
    // mensagens está COMENTADO no fieldset (`<!--… mensagens.xhtml …-->`), então a tela volta
    // idêntica, sem aviso, e nenhum e-mail sai. Não confundir "tela igual" com "nada aconteceu".
    await submeterEEsperar(page, s.criacao.gerarCodigo.css);

    // 🔴 O A4J ZERA O FORMULÁRIO INTEIRO ao abrir o modal (medido 2026-08-27: `ajaxSingle` no
    // `btnGerarCodigo` re-renderiza a região a partir de um bean sem valores, e a tela volta com
    // Tipo/Comarca em "Selecione" e todo campo de texto vazio). Sem repreencher, o submit que vem
    // a seguir manda um pedido EM BRANCO. A conferência de leitura roda de novo, e é ela que
    // garante que a segunda montagem colou.
    await page
      .waitForSelector(s.criacao.modalEnviarCodigo.css, { visible: true, timeout: config.navegador.timeoutMs })
      .catch(() => {
        throw new FalhaRpa(
          CODIGO.SELETOR_AUSENTE,
          'o botão Gerar Código não abriu o modal de envio — a tela mudou',
          { recuperavel: true },
        );
      });

    // 🔴 A ORDEM AQUI custou duas corridas. O clique no `btnGerarCodigo` zera o formulário; o
    // clique no botão do MODAL zera o bloco "Dados da Certidão" outra vez (CPF e Nome Pesquisado,
    // que são justamente os que o servidor reclama). Repreencher tem de vir DEPOIS do modal abrir
    // e ANTES do envio — e a conferência de leitura, imediatamente antes do clique.
    await montarFormulario(page, dados);

    // O clique aqui roda `onClickGerarCodigo()` do iframe do captcha: ele executa o grecaptcha de
    // VERDADE no nosso chromium, escreve o token em #responseCaptcha, marca a flag e clica no
    // Salvar. Por isso esta etapa não consome CapSolver.
    await submeterEEsperar(page, s.criacao.modalEnviarCodigo.css);

    // A validação do JSF é a autoridade sobre o que aconteceu — não a aparência da tela.
    const recusas = await mensagensDaTela(page);
    if (recusas.length > 0) {
      await arquivar(page, { conta: 'tjmg', rotulo: 'codigo-recusado' });
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `o TJMG recusou: ${recusas.join(' · ')}`, {
        recuperavel: true,
        contexto: { recusas },
      });
    }

    const texto = await textoDaTela(page);
    const comprovante = await arquivar(page, { conta: 'tjmg', rotulo: 'codigo-solicitado' });

    const id = randomUUID();
    sessoes.set(id, {
      page,
      contexto,
      criadaEm: Date.now(),
      expiraEm: Date.now() + config.tjmg.sessaoTetoMs,
      dados,
    });

    return {
      estado: ESTADO.SUCESSO,
      sessao: id,
      expiraEm: new Date(Date.now() + config.tjmg.sessaoTetoMs).toISOString(),
      solicitanteEmail: config.tjmg.solicitanteEmail,
      // Cru e sem interpretação: a tela de resposta ainda não foi medida (ver o cabeçalho).
      texto,
      comprovante,
      comprovanteMontagem,
    };
  } catch (erro) {
    try {
      await arquivar(page, { conta: 'tjmg', rotulo: 'criacao-falhou' });
      await page.close();
      await contexto.close();
    } catch {
      // a falha original é o que importa
    }
    throw erro;
  }
};

/**
 * ETAPA 2 — devolve o código que chegou por e-mail e grava a solicitação.
 *
 * O código é preso à SESSÃO: sem a aba da etapa 1 ele não vale, e é por isso que esta chamada pede
 * o `sessao` em vez de reabrir a tela.
 */
export const confirmarSolicitacao = async ({ sessao: id, codigo, captchaToken }) => {
  const sessao = sessoes.get(id);

  if (!sessao) {
    throw new FalhaRpa(
      CODIGO.SESSAO_EXPIRADA,
      'a sessão de criação não existe mais (teto de espera do código estourou ou o container reiniciou)',
      { recuperavel: false, contexto: { sessao: id } },
    );
  }

  const s = alvo();
  const { page } = sessao;

  try {
    // 🔴 O ESTADO VIVO ANTES DE QUALQUER CORREÇÃO — é a EVIDÊNCIA de §5.4 do SDD, e ela custa zero.
    //
    // A criminal de 2026-08-28 (solicitação `202608280035508046`) foi pedida com CRIMINAL, conferida
    // viva na etapa 1, e voltou "CERTIDÃO CÍVEL NEGATIVA". O trecho não medido era exatamente este:
    // entre o envio do código e o Salvar, quem repintou o formulário foi a RESPOSTA DO SERVIDOR, e
    // ninguém olhou o que sobrou. Esta leitura sai no corpo da resposta e vira log do lado do
    // Laravel — na próxima corrida real ela diz, sem custar um pedido a mais, se a natureza tinha
    // voltado ao default.
    const escolhasAntes = await lerEscolhasVivas(page);

    // 🔴 E ESTA É A CORREÇÃO. A natureza (e todo o resto) é REAFIRMADA aqui, no último instante
    // antes do submit que grava — não porque se saiba que ela se perdeu, mas porque este é o único
    // ponto em que "o que está na tela" e "o que vai ao tribunal" são a mesma coisa. `montarFormulario`
    // termina em `conferirMontagem`, então uma tela que não aceitar o valor falha ALTO aqui, e não
    // vira um documento errado protocolado.
    //
    // A cível nunca sofreu porque CIVEL é o DEFAULT da tela: ela acertava mesmo com a escolha
    // perdida no caminho. Não tratar "a cível funciona" como prova de que o campo chega ao servidor.
    await montarFormulario(page, sessao.dados);

    // O código vem DEPOIS da montagem: cada controle de escolha dispara ajax que re-renderiza o
    // bloco, e um código escrito antes seria apagado pela última resposta.
    await preencher(page, s.criacao.codigoVerificacao.css, codigo);

    // A flag `gerarCodigoVerificacao` NÃO é mexida aqui: quem a controla é a função do iframe
    // (`onClick` deixa vazia, `onClickGerarCodigo` põe `true`). Escrever à mão competiria com ela.

    // O que efetivamente vai ser enviado, lido vivo. Com a correção acima isto tem de bater com o
    // pedido; se um dia não bater, é aqui que se descobre — antes do tribunal, não depois do PDF.
    const escolhasEnviadas = await lerEscolhasVivas(page);

    if (escolhasEnviadas && escolhasEnviadas.natureza !== sessao.dados.natureza) {
      await arquivar(page, { conta: 'tjmg', rotulo: 'natureza-divergente' });
      throw new FalhaRpa(
        CODIGO.FORMA_INESPERADA,
        `a tela ficou em ${escolhasEnviadas.natureza ?? 'nenhuma natureza'} depois de reafirmar `
          + `${sessao.dados.natureza} — gravar aqui pediria a certidão errada`,
        { recuperavel: true, contexto: { escolhasAntes, escolhasEnviadas } },
      );
    }

    // 🔴 AQUI SE CLICA NO BOTÃO VISÍVEL, não no oculto — e é o contrário da intuição.
    //
    // O `enviaRecapthca` (Salvar, com o typo da origem) tem `onclick="return parent.frames[0].
    // onClick();"`: a função do iframe roda o grecaptcha DE VERDADE neste chromium, escreve o token
    // em #responseCaptcha e clica no `gravarNovaSolicitacao` por nós. Clicar direto no oculto pula
    // essa etapa e o servidor recusa com "Selecione o reCAPTCHA" (medido 2026-08-27).
    //
    // Consequência boa: **esta etapa não consome CapSolver** — a página resolve sozinha, de graça.
    // O `captchaToken` fica como plano B para o dia em que o v3 exigir token de fora.
    if (typeof captchaToken === 'string' && captchaToken !== '' && captchaToken !== 'x') {
      await escreverEscondido(page, s.captcha.token.css, captchaToken);
    }

    await submeterEEsperar(page, s.criacao.botaoVisivel.css);

    const recusas = await mensagensDaTela(page);
    if (recusas.length > 0) {
      await arquivar(page, { conta: 'tjmg', rotulo: 'gravacao-recusada' });
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `o TJMG recusou ao gravar: ${recusas.join(' · ')}`, {
        recuperavel: true,
        contexto: { recusas },
      });
    }

    const texto = await textoDaTela(page);
    const comprovante = await arquivar(page, { conta: 'tjmg', rotulo: 'solicitacao-gravada' });
    const numero = acharNumeroSolicitacao(texto);

    if (!numero) {
      // 🔴 Sem número não há sucesso. O pedido PODE ter sido gravado assim mesmo — daí o
      // comprovante voltar junto, e daí a fonte ser `FonteNaoIdempotente` do lado do Laravel:
      // a reexecução pergunta o ANDAMENTO, nunca repete a criação.
      throw new FalhaRpa(
        CODIGO.FORMA_INESPERADA,
        'a tela não trouxe número de solicitação (18 dígitos) depois de gravar',
        { recuperavel: false, contexto: { comprovante, trecho: texto.slice(0, 600) } },
      );
    }

    return {
      estado: ESTADO.SUCESSO,
      numeroSolicitacao: numero,
      cpfSolicitante: config.tjmg.solicitanteCpf,
      // O que o pedido pediu e o que a tela tinha nos dois instantes que importam. `escolhasAntes`
      // é a medição do §5.4 que faltava; `escolhasEnviadas` é a prova do que foi ao tribunal.
      natureza: sessao.dados.natureza,
      escolhasAntes,
      escolhasEnviadas,
      texto,
      comprovante,
    };
  } finally {
    await descartarSessao(id, 'etapa 2 concluída');
  }
};

/**
 * Consulta o andamento de uma solicitação já protocolada. Não protocola e não cobra.
 *
 * 🔴 O CPF do solicitante é o do CONFIG, nunca do corpo: é o mesmo que assinou o pedido, e aceitar
 * outro pelo corpo abriria a porta para consultar pedido alheio.
 */
/**
 * Baixa o PDF da certidão liberada e grava junto do comprovante.
 *
 * Contrato lido de `baixarArquivo()` em `/rupe/geral/scripts/functions.js` (2026-08-27):
 * `POST /rupe/assinarConteudo`, form-urlencoded, com o id e o hash que o `onclick` do botão
 * carrega. Nada disso se inventa — sem os três valores da tela, o endpoint não serve o arquivo.
 *
 * 🔴 O fetch roda DENTRO da página, e não pelo Node: é o único jeito de herdar o cookie do desafio
 * F5 e o `jsessionid` da sessão. Chamar de fora devolve o desafio, não o PDF.
 *
 * ⚠️ `desenveloparArquivoAssinado` tem typo da ORIGEM (como `enviaRecapthca`). Copiar como está.
 */
/**
 * O texto de dentro do PDF.
 *
 * 🔴 **A tela de andamento não diz o que a certidão decidiu.** Medido em 2026-08-28 no pedido
 * `202608280035512616`: a tela traz situação, validade e solicitante — e mais nada. Nem "NEGATIVA",
 * nem a natureza, nem o Código de Autenticação. Todos os três só existem DENTRO do arquivo, na
 * primeira linha ("CERTIDÃO CRIMINAL E DE EXECUÇÃO PENAL NEGATIVA"). Sem ler daqui, o
 * `vereditoDoTexto` do Laravel lia a tela, não achava veredito nenhum e devolvia `Indeterminada`
 * para uma certidão limpa — o cliente pagava e não recebia resposta.
 *
 * O PDF do TJMG é texto comprimido em `FlateDecode`, sem criptografia: inflar os streams e colher os
 * literais dos operadores de texto basta. Stream que não infla (imagem, fonte) não é candidato e é
 * ignorado sem barulho — nenhuma dependência nova entra por causa disto (`vendor/` do RPA vem da
 * imagem, e pacote novo é rebuild).
 */
const textoDoPdf = (bytes) => {
  const cru = bytes.toString('latin1');
  const pedacos = [];

  for (const m of cru.matchAll(/stream\r?\n([\s\S]*?)endstream/g)) {
    try {
      pedacos.push(inflateSync(Buffer.from(m[1], 'latin1')).toString('latin1'));
    } catch {
      // não é texto comprimido: segue
    }
  }

  const literais = pedacos.join('\n').match(/\((?:\\.|[^()\\])*\)/g) ?? [];

  return literais
    .map((t) => t.slice(1, -1).replace(/\\([()\\])/g, '$1'))
    .join(' ')
    .replace(/\s+/g, ' ')
    .trim()
    .slice(0, 8000);
};

/**
 * O título é o VEREDITO, e é ele que diz a natureza do que foi entregue.
 *
 * "CERTIDÃO CÍVEL NEGATIVA" · "CERTIDÃO CRIMINAL E DE EXECUÇÃO PENAL NEGATIVA" — as duas formas
 * medidas. Sai por padrão ancorado em CERTIDÃO…NEGATIVA/POSITIVA, nunca por posição no arquivo.
 */
const tituloDaCertidao = (texto) => texto.match(/CERTID[ÃA]O[^.]{0,140}?(?:NEGATIVA|POSITIVA)/u)?.[0] ?? null;

const baixarPdf = async (page, botaoCss, numeroSolicitacao) => {
  const args = await page.evaluate((css) => {
    const onclick = document.querySelector(css)?.getAttribute('onclick') ?? '';
    const m = onclick.match(/baixarArquivo\(\s*'([^']+)'\s*,\s*'([^']+)'\s*,\s*'([^']+)'\s*,\s*([^,]+),\s*([^,]+),\s*([^)]+)\)/);

    return m ? { titulo: m[1], id: m[2], hash: m[3], viewFile: m[4].trim(), desenvelopar: m[5].trim(), linkValidacao: m[6].trim() } : null;
  }, botaoCss);

  if (!args) {
    return { baixado: false, motivo: 'o botão não trouxe os argumentos de baixarArquivo()' };
  }

  const resposta = await page.evaluate(async (a) => {
    const params = new URLSearchParams({
      acao: 'download',
      viewFile: a.viewFile,
      desenveloparArquivoAssinado: a.desenvelopar,
      adicionarLinkValidacao: a.linkValidacao,
      idArquivoDownload: a.id,
      tituloDoc: a.titulo,
      hashArquivo: a.hash,
    });

    const r = await fetch('/rupe/assinarConteudo', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: params.toString(),
    });

    if (!r.ok) return { erro: `HTTP ${r.status}` };

    const buf = new Uint8Array(await r.arrayBuffer());
    // Base64 em pedaços: `String.fromCharCode(...buf)` estoura a pilha em arquivo grande.
    let bin = '';
    for (let i = 0; i < buf.length; i += 8192) {
      bin += String.fromCharCode.apply(null, buf.subarray(i, i + 8192));
    }

    return { tipo: r.headers.get('content-type'), tamanho: buf.length, b64: btoa(bin) };
  }, args);

  if (resposta.erro || !resposta.b64) {
    return { baixado: false, motivo: resposta.erro ?? 'resposta vazia', nomeArquivo: args.titulo };
  }

  const bytes = Buffer.from(resposta.b64, 'base64');

  // Marcador POSITIVO: PDF de verdade começa com %PDF. Sem isto, uma página de erro de 2 KB
  // viraria "certidão baixada" e o cliente receberia HTML no lugar do documento.
  if (bytes.subarray(0, 4).toString('ascii') !== '%PDF') {
    return { baixado: false, motivo: 'o conteúdo não é PDF', tamanho: bytes.length, nomeArquivo: args.titulo };
  }

  const pasta = join(config.comprovante.diretorio, 'tjmg');
  await mkdir(pasta, { recursive: true });
  const caminho = join(pasta, `certidao__${numeroSolicitacao}__${args.titulo}`);
  await writeFile(caminho, bytes, { mode: 0o640 });

  // O que o documento DIZ viaja junto do arquivo: é a única fonte do veredito, da natureza entregue
  // e do Código de Autenticação — nada disso aparece na tela de andamento.
  const texto = textoDoPdf(bytes);

  return {
    baixado: true,
    caminho,
    // 🔴 O MESMO arquivo, no endereço que o LARAVEL entende. O volume é compartilhado, o caminho
    // não é: aqui ele é `/dados/app/...` e lá `storage/app/...`. Guardar só o absoluto daqui
    // produzia um `arquivo_path` que não abria em tela nenhuma — PDF gravado, do tamanho certo, e
    // o cliente sem documento (medido no lote 432, 2026-08-28).
    caminhoRelativo: `rpa/tjmg/certidao__${numeroSolicitacao}__${args.titulo}`,
    nomeArquivo: args.titulo,
    tamanho: bytes.length,
    hash: args.hash,
    idArquivo: args.id,
    titulo: tituloDaCertidao(texto),
    texto,
  };
};

export const consultarAndamento = async (page, { numeroSolicitacao, captchaToken }) => {
  exigirConfig();

  const s = alvo();

  await abrirTela(page, s.urls.andamento, s.andamento.numeroSolicitacao.css);

  await preencher(page, s.andamento.numeroSolicitacao.css, String(numeroSolicitacao));
  await preencher(page, s.andamento.cpfSolicitante.css, config.tjmg.solicitanteCpf);
  await escreverEscondido(page, s.captcha.token.css, captchaToken);
  await submeterEEsperar(page, s.andamento.submeter.css);

  const texto = await textoDaTela(page);
  const comprovante = await arquivar(page, { conta: 'tjmg', rotulo: `andamento-${numeroSolicitacao}` });

  // O botão "Visualizar certidão" só existe quando o documento está liberado — é o marcador
  // POSITIVO de "tem PDF", melhor que interpretar a frase da situação.
  const temDocumento = await page
    .evaluate((css) => Boolean(document.querySelector(css)), s.andamento.visualizarCertidao.css)
    .catch(() => false);

  const documento = temDocumento
    ? await baixarPdf(page, s.andamento.visualizarCertidao.css, numeroSolicitacao)
    : { baixado: false, motivo: 'a certidão ainda não foi liberada' };

  // A validade sai da própria tela ("Válida até 25/11/2026") — não do PDF. Alimenta
  // `FonteDocumentoVigente` e os alertas de vencimento sem precisar abrir o arquivo.
  const validaAte = texto.match(/[Vv]álida até (\d{2}\/\d{2}\/\d{4})/)?.[1] ?? null;
  const liberadaEm = texto.match(/[Ll]iberada em (\d{2}\/\d{2}\/\d{2,4})/)?.[1] ?? null;

  return {
    // VAZIO não existe aqui: "não achei a solicitação" é diferente de "nada consta". Quem decide o
    // veredito é o Laravel, lendo o PDF e a situação — não esta camada.
    estado: ESTADO.SUCESSO,
    numeroSolicitacao: String(numeroSolicitacao),
    liberada: temDocumento,
    validaAte,
    liberadaEm,
    documento,
    texto,
    comprovante,
  };
};
