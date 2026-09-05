import { config, seletores } from '../config.js';
import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';

/**
 * PJe — consulta pública processual, por CPF/CNPJ da parte ou por número.
 *
 * Contrato e medições: `docs/plataforma/rpa/pje-consulta-publica.md`.
 * Seletores: `seletores.json` → `alvos.pje`.
 *
 * ## Por que este alvo existe no container, e não como HTTP direto no Laravel
 *
 * O e-SAJ é lido por `curl` do próprio `app-1` porque devolve HTML pronto. O PJe não: o botão de
 * busca faz `A4J.AJAX.Submit('fPP', …)` **sem `reRender`**, então o RichFaces responde apenas com o
 * painel de mensagens (vazio) e a tabela de resultados nunca chega.
 *
 * 🔴 **O sintoma engana.** Um POST sem `AJAXREQUEST` renderiza a página inteira com a listagem
 * PADRÃO — 18.509.891 linhas no TJMG. Parece que o filtro foi ignorado; na verdade a ação de busca
 * não rodou. Filtrar por NOME devolve o mesmo total, que é como se prova que o problema é o submit
 * e não o nome do campo. Por isso: navegador.
 *
 * ## Leitura pura — sem trava de ato
 *
 * Não protocola, não emite, não gasta emolumento e não cria nada na origem. Mesma natureza do
 * e-SAJ direto. A trava que existe no ONR/TJMG/CNDT não cabe aqui.
 */

const alvo = () => seletores.alvos.pje;

const esperar = (ms) => new Promise((r) => setTimeout(r, ms));

/** URL do portal deste tribunal, ou falha nomeada — nunca um `undefined` que vira `about:blank`. */
const portalDe = (tribunal) => {
  const url = config.pje.portais[String(tribunal || '').toLowerCase()];

  if (!url) {
    throw new FalhaRpa(
      CODIGO.FORMA_INESPERADA,
      `tribunal '${tribunal}' não está em config.pje.portais — só entra com smoke próprio`,
    );
  }

  return url;
};

/**
 * O captcha desta tela vem SEMPRE embutido, e quem decide é o `if`. Em todos os portais medidos em
 * 2026-09-02 ele está DESLIGADO (`if (false) { … }`).
 *
 * 🔴 **A família do captcha VARIA por tribunal**, e cravar uma delas custa cobertura: TJMG e TJMA
 * usam `grecaptcha`, TJBA/TRF1/TRF6 usam `hcaptcha`. A primeira versão deste guard comparava o
 * literal `if (false) { grecaptcha` e reprovou os três com `CAPTCHA_VISIVEL` — três tribunais
 * GRATUITOS declarados como pagos. Por isso a comparação é regex e aceita as três famílias.
 *
 * 🔴 Conferir antes de buscar, e não depois: se um tribunal ligar o reCAPTCHA, a busca passa a
 * devolver a listagem inteira em vez do filtro — e entregar 18 milhões de linhas como se fossem
 * "os processos da parte" é pior do que falhar. Além disso a fonte deixaria de ser R$ 0,00 sem
 * ninguém perceber, e o preço na tela viraria mentira.
 */
const conferirCaptcha = async (page, recarregado = false) => {
  const s = alvo().captcha;

  const ligado = await page.evaluate((regexDesligado) => {
    const temSitekey = document.querySelector('[data-sitekey]') !== null;
    // 🔴 Normalizar o espaço ANTES de comparar. O script vem quebrado em várias linhas com
    // indentação, então `includes('if (false) { grecaptcha')` no texto cru dá falso NEGATIVO —
    // e falso negativo aqui significa recusar por captcha um portal que não tem captcha.
    const fontes = [...document.querySelectorAll('script')]
      .map((e) => e.textContent || '')
      .join('\n')
      .replace(/\s+/g, ' ');
    const desligado = new RegExp(regexDesligado).test(fontes);

    return { temSitekey, desligado, temFuncao: /function executarReCaptcha/.test(fontes) };
  }, s.regexDesligado);

  /*
   * Sem a função, a página mudou de forma: não afirmar "sem captcha" por ausência de evidência.
   *
   * ⚠️ **Uma recarga antes de desistir**, e é medição: o TJPE fica atrás de um balanceador com nós
   * DESIGUAIS — a mesma URL devolve ora a tela completa, ora uma sem o formulário. Em 2026-09-02,
   * três buscas seguidas deram falha-sucesso-sucesso. Uma recarga cai noutro nó e normalmente
   * resolve; sem ela, um tribunal que funciona seria declarado morto em ~1 de cada 3 consultas.
   * O custo do lado dos portais realmente incompatíveis (TJRR, TRF5) é uma navegação a mais.
   */
  if (!ligado.temFuncao) {
    if (!recarregado) {
      await page.reload({ waitUntil: 'networkidle2' });
      return conferirCaptcha(page, true);
    }

    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'executarReCaptcha() sumiu da tela — remedir o portal');
  }

  if (ligado.temSitekey || !ligado.desligado) {
    throw new FalhaRpa(
      CODIGO.CAPTCHA_VISIVEL,
      'este portal LIGOU o reCAPTCHA — a busca precisa de token, e a fonte deixou de ser gratuita',
    );
  }
};

/** Página de manutenção/erro servida com 200 — reconhecer antes de caçar seletor que não sumiu. */
const conferirManutencao = async (page) => {
  const texto = await page.evaluate(() => document.body?.innerText ?? '');

  if (/em manuten|indisponível no momento|serviço temporariamente/i.test(texto) && texto.length < 4000) {
    throw new FalhaRpa(CODIGO.FONTE_EM_MANUTENCAO, 'portal do PJe em manutenção');
  }
};

/**
 * Espera a busca TERMINAR e diz se ela produziu resultado.
 *
 * O A4J troca o DOM sem navegação e sem evento observável, então o fim se detecta pela REDE ficando
 * quieta — não por um `sleep`, que erraria dos dois lados: curto demais lê a tabela velha, longo
 * demais paga o pior caso em toda consulta.
 *
 * 🔴 **Rede quieta não é o mesmo que "achou algo", e confundir os dois custou dois defeitos opostos:**
 *
 *  - Esperar só pelo contador com número dava `TIMEOUT` no TJBA, que numa busca sem resultado
 *    devolve a legenda `resultados encontrados` com o número VAZIO. Timeout ali vira "o tribunal
 *    está fora do ar" quando o certo é "nada consta".
 *  - Esperar só o tempo passar lia a tabela antes da troca no TRF1, cuja busca leva ~25 s por
 *    varrer 13 estados de acervo.
 *
 * Por isso: rede quieta primeiro (o fim de verdade), contador depois (o conteúdo).
 */
const esperarResultado = async (page) => {
  const s = alvo().busca;

  try {
    await page.waitForNetworkIdle({ idleTime: 1500, timeout: config.pje.esperaResultadoMs });
  } catch {
    // Origem que segue conversando (polling, keep-alive) nunca fica ociosa. Não é motivo para
    // desistir — o conteúdo abaixo decide, e ele tem a resposta em qualquer dos casos.
  }

  // Margem curta para o RichFaces pintar o resultado depois da última resposta.
  const limite = Date.now() + 6000;

  while (Date.now() < limite) {
    const pronto = await page.evaluate(
      (sel, rx) => {
        const t = document.querySelector(sel);
        if (!t) return false;

        return new RegExp(rx).test(t.innerText || '') || /Nenhum registro/i.test(document.body.innerText || '');
      },
      s.tabelaResultados,
      s.regexTotal,
    );

    if (pronto) return;
    await esperar(300);
  }

  // Sem contador e sem "nenhum registro": a busca terminou e não produziu linha. Quem interpreta é
  // `porDocumento`, que devolve VAZIO — nunca uma falha, que mandaria caçar defeito inexistente.
};

/**
 * Percorre o Datascroller de UMA tabela e devolve as linhas de TODAS as páginas.
 *
 * 🔴 Parar na primeira página entrega ficha truncada. A ficha medida em 2026-09-02 tinha 3 páginas
 * de polo passivo — ler só a primeira esconderia réus do cliente. `maxPaginasTabela` é teto e não
 * meta: origem pública sem teto é origem que um dia devolve 403 para todo mundo.
 *
 * ⚠️ **A chave anti-repetição é a PÁGINA, não o texto da linha** — e isso custou duas partes.
 * A primeira versão deduplicava por texto para se proteger de um scroller que reapresenta a mesma
 * página, e descartava linha legítima: no processo medido, `CLISSIA PENA ALVES DE CARVALHO` aparece
 * duas vezes na página 2 (advoga por réus diferentes) e `RENATO MARCONDES BRINCAS` nas páginas 1 e
 * 3. Declarados 25, capturados 23 — exatamente as duas repetições honestas. Advogado que representa
 * mais de uma parte é o caso NORMAL num processo com muitos réus, não uma anomalia.
 *
 * A proteção contra o scroller preso continua, só que pela ASSINATURA DA PÁGINA: se a página nova
 * for idêntica à anterior, o scroller não avançou e o laço termina.
 */
const lerTabelaPaginada = async (page, seletor) => {
  const linhas = [];
  let assinaturaAnterior = null;

  for (let pagina = 0; pagina < config.pje.maxPaginasTabela; pagina += 1) {
    const desta = await page.evaluate((sel) => {
      const t = document.querySelector(sel);
      if (!t) return [];

      return [...t.querySelectorAll('tr')]
        .map((tr) => (tr.innerText || '').replace(/\s+/g, ' ').trim())
        .filter((x) => x !== '');
    }, seletor);

    // Cabeçalho e controles do scroller repetem em toda página e não são dado.
    const uteis = desta.filter((l) => !/^«|^Participante |^Movimento |^Documento /.test(l));
    const assinatura = uteis.join('|');

    // Página idêntica à anterior: o scroller não avançou de verdade. Sair aqui é o que impede o
    // laço de gastar navegação num servidor público até bater no teto.
    if (assinatura !== '' && assinatura === assinaturaAnterior) {
      break;
    }

    linhas.push(...uteis);
    assinaturaAnterior = assinatura;

    const avancou = await page.evaluate((sel) => {
      const t = document.querySelector(sel);
      if (!t) return false;

      const proximo = [...t.querySelectorAll('td.rich-datascr-button, .rich-datascr-button')].find(
        (b) => /^»$/.test((b.textContent || '').trim()) && !/dsbld/.test(b.className || ''),
      );

      if (!proximo) return false;
      proximo.click();
      return true;
    }, seletor);

    if (!avancou) break;
    await esperar(config.pje.pausaMs + 500);
  }

  return linhas;
};

/** Abre a ficha de um processo pelo token `ca` e lê as quatro tabelas, paginadas. */
const lerFicha = async (page, origem, caminho) => {
  const s = alvo().ficha;
  const url = new URL(caminho, origem).toString();

  await page.goto(url, { waitUntil: 'networkidle2' });
  await conferirManutencao(page);

  /*
   * O cabeçalho é uma sequência PLANA de rótulo→valor, sem tabela e sem id por campo (medido em
   * 2026-09-02):
   *
   *   Número Processo 1260282-31.1999.8.13.0024 Data da Distribuição 14/01/2021
   *   Classe Judicial [CÍVEL] AÇÃO CIVIL COLETIVA (63) Assunto DIREITO CIVIL (899) - …
   *   Jurisdição Belo Horizonte Órgão Julgador 5ª Vara Cível da Comarca de Belo Horizonte
   *
   * 🔴 Por isso cada campo é lido do SEU rótulo até o PRÓXIMO rótulo conhecido, e não por um
   * padrão genérico de "duas palavras e dois espaços". A primeira versão tentou o genérico e
   * devolvia `classe` vazia — o assunto tem parênteses, hífens e várias linhas, e qualquer
   * heurística de fim que não seja "o próximo rótulo" corta no meio.
   */
  const cabecalho = await page.evaluate(() => {
    const t = (document.body.innerText || '').replace(/\s+/g, ' ').trim();

    // Ordem importa: é ela que delimita o fim de cada campo. `Polo ativo` fecha o bloco.
    const rotulos = [
      ['numero', 'Número Processo'],
      ['distribuicao', 'Data da Distribuição'],
      ['classe', 'Classe Judicial'],
      ['assunto', 'Assunto'],
      ['jurisdicao', 'Jurisdição'],
      ['orgao', 'Órgão Julgador'],
      ['processo_referencia', 'Processo referência'],
    ];
    const fecha = ['Polo ativo', 'Polo Ativo'];
    const escapar = (x) => x.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

    const saida = {};
    rotulos.forEach(([chave, rotulo], i) => {
      const seguintes = rotulos.slice(i + 1).map(([, r]) => r).concat(fecha).map(escapar).join('|');
      const re = new RegExp(escapar(rotulo) + '\\s+(.*?)\\s*(?=' + seguintes + '|$)');
      const m = t.match(re);
      saida[chave] = m && m[1].trim() !== '' ? m[1].trim() : null;
    });

    return saida;
  });

  /*
   * 🔴 O TOTAL QUE O TRIBUNAL DECLARA, tabela por tabela — e não o que coube na tela.
   *
   * A consulta pública do PJe CORTA os movimentos em 15, sempre, e **não oferece paginação** para
   * o resto: medido em 2026-09-02 em seis processos do TJMG, com 43, 156, 99, 106, 71 e 16
   * movimentos declarados — todos exibiram 15. Sem guardar o número declarado, uma trilha decepada
   * fica indistinguível de uma completa no banco, e a tela diria "este processo tem 15
   * movimentações" sobre um que tem 156.
   *
   * É o mesmo defeito que a família e-SAJ já trata na porta do eproc (`janela_movimentacoes`), e
   * pela mesma razão: quem lê sem esta declaração conclui que o resto não existe.
   */
  const declarados = await page.evaluate((sels) => {
    const totalDe = (sel) => {
      const t = document.querySelector(sel);
      if (!t) return null;

      let no = t;
      for (let i = 0; i < 6 && no; i += 1) {
        const span = [...no.querySelectorAll('span')].find((x) => /resultados? encontrados/i.test(x.innerText || ''));
        if (span) {
          const m = (span.innerText || '').match(/([\d.]+)\s*resultados? encontrados/i);
          return m ? Number(m[1].replace(/\./g, '')) : null;
        }
        no = no.parentElement;
      }

      return null;
    };

    return {
      polo_ativo: totalDe(sels.poloAtivo),
      polo_passivo: totalDe(sels.poloPassivo),
      movimentos: totalDe(sels.movimentos),
      documentos: totalDe(sels.documentos),
    };
  }, s);

  const poloAtivo = await lerTabelaPaginada(page, s.poloAtivo);
  const poloPassivo = await lerTabelaPaginada(page, s.poloPassivo);
  const movimentos = await lerTabelaPaginada(page, s.movimentos);
  const documentos = await lerTabelaPaginada(page, s.documentos);

  return {
    ...cabecalho,
    url,
    polo_ativo: poloAtivo,
    polo_passivo: poloPassivo,
    movimentos,
    documentos,
    /*
     * Quantos o tribunal diz que existem vs. quantos vieram. `null` quando a origem não declarou.
     *
     * ⚠️ `movimentos.completa === false` é o sinal que impede a tela de afirmar um histórico que
     * não temos. Ele é do PROCESSO, não da consulta: repetir a busca não traz os que faltam,
     * porque a origem não os oferece a ninguém sem login.
     */
    janela: {
      movimentos: { declarados: declarados.movimentos, capturados: movimentos.length,
        completa: declarados.movimentos === null ? null : movimentos.length >= declarados.movimentos },
      documentos: { declarados: declarados.documentos, capturados: documentos.length,
        completa: declarados.documentos === null ? null : documentos.length >= declarados.documentos },
      polo_ativo: { declarados: declarados.polo_ativo, capturados: poloAtivo.length },
      polo_passivo: { declarados: declarados.polo_passivo, capturados: poloPassivo.length },
    },
  };
};

/**
 * Relação de processos de uma parte, por CPF/CNPJ.
 *
 * `abrirFichas` decide se o retorno é a relação crua (barata, uma navegação) ou a relação COM as
 * fichas abertas (cara, uma navegação por processo). O monitoramento por parte quer a relação; a
 * consulta avulsa quer as fichas.
 */
export const porDocumento = async (page, { tribunal, documento, abrirFichas = false }) => {
  const s = alvo().busca;
  const doc = String(documento || '').replace(/\D/g, '');

  if (doc.length !== 11 && doc.length !== 14) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'documento precisa ser CPF (11) ou CNPJ (14 dígitos)');
  }

  const url = portalDe(tribunal);
  await page.goto(url, { waitUntil: 'networkidle2' });
  await conferirManutencao(page);
  await conferirCaptcha(page);

  // 🔴 Os radios NÃO têm `value` — são trocadores de máscara no cliente. Índice 0 = CPF, 1 = CNPJ.
  // Clicar no errado deixa a máscara de CPF num CNPJ e o campo trunca em silêncio.
  const radios = await page.$$(s.radiosTipoDocumento);

  if (radios.length < 2) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'os dois radios de tipo de documento não estão na tela');
  }

  await radios[doc.length === 14 ? 1 : 0].click();

  // Digitado SEM máscara: a página aplica sozinha (medido: 02558157000162 → 02.558.157/0001-62).
  //
  // 🔴 `delay: 15` embaralhava os dígitos: a máscara reformata o campo a cada tecla, e um digitar
  // rápido demais corre contra esse reformat — medido em 2026-09-03, `02558157000162` virou
  // `02581557001620` na tela. Não deu erro nenhum: o portal só respondeu "Documento de
  // Identificação Inválido" e a tabela ficou vazia, o que `esperarResultado`/`porDocumento` não
  // distinguem de "nada consta". 120ms deixa o reformat terminar entre teclas.
  await page.click(s.campoDocumento, { clickCount: 3 });
  await page.type(s.campoDocumento, doc, { delay: 120 });

  // Cinto e suspensório: conferir o que ficou no campo ANTES de pesquisar. Se a máscara ainda
  // assim embaralhar (portal mudou, ambiente mais lento), falhar alto — nunca deixar isso virar
  // VAZIO em silêncio, que é a pior resposta possível para um CPF/CNPJ que o RPA nunca chegou a
  // consultar de verdade.
  const digitado = await page.$eval(s.campoDocumento, (el) => (el.value || '').replace(/\D/g, ''));

  if (digitado !== doc) {
    throw new FalhaRpa(
      CODIGO.FORMA_INESPERADA,
      `documento embaralhado ao digitar: esperado '${doc}', campo ficou com '${digitado}'`,
    );
  }

  await page.click(s.botaoPesquisar);
  await esperarResultado(page);

  const relacao = await page.evaluate(
    (selTabela, rxTotal, rxLink) => {
      const t = document.querySelector(selTabela);
      const corpo = document.body.innerText || '';
      const m = corpo.match(new RegExp(rxTotal));
      const linhas = t ? [...t.querySelectorAll('tr')] : [];

      const itens = linhas
        .map((tr) => {
          const texto = (tr.innerText || '').replace(/\s+/g, ' ').trim();
          const gatilho = [...tr.querySelectorAll('a')]
            .map((a) => a.getAttribute('onclick') || a.getAttribute('href') || '')
            .join(' ');
          const link = gatilho.match(new RegExp(rxLink));

          return {
            numero: (texto.match(/\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4}/) || [null])[0],
            resumo: texto,
            caminho: link ? link[1] : null,
          };
        })
        .filter((x) => x.numero !== null && x.caminho !== null);

      return { total: m ? Number(m[1].replace(/\./g, '')) : null, itens, vazio: /Nenhum registro/i.test(corpo) };
    },
    s.tabelaResultados,
    s.regexTotal,
    s.regexLinkFicha,
  );

  if (relacao.vazio || relacao.itens.length === 0) {
    // 🔴 A MESMA forma do sucesso, com as listas vazias. Omitir `relacao` aqui fazia todo consumidor
    // precisar checar o estado antes de ler o tamanho — e quem esquecia quebrava com
    // "Cannot read properties of undefined". Vazio é resposta, não outro formato.
    return {
      estado: ESTADO.VAZIO,
      tribunal,
      documento: doc,
      total: 0,
      fichas_truncadas: 0,
      relacao: [],
      processos: [],
    };
  }

  const origem = new URL(page.url()).origin;
  const processos = [];

  if (abrirFichas) {
    const teto = Math.min(relacao.itens.length, config.pje.maxFichas);

    for (let i = 0; i < teto; i += 1) {
      await esperar(config.pje.pausaMs);
      try {
        processos.push(await lerFicha(page, origem, relacao.itens[i].caminho));
      } catch (erro) {
        // Uma ficha que falha não pode derrubar a relação inteira: o cliente perde um processo,
        // não a consulta. O erro vai no lugar dela, nomeado.
        log.aviso?.('pje: ficha falhou', { numero: relacao.itens[i].numero, erro: String(erro?.message ?? erro) });
        processos.push({ numero: relacao.itens[i].numero, erro: String(erro?.message ?? erro) });
      }
    }
  }

  return {
    estado: ESTADO.SUCESSO,
    tribunal,
    documento: doc,
    total: relacao.total,
    // Quantos a origem diz que existem vs. quantos vieram: o Laravel precisa saber que truncou,
    // senão apresenta uma amostra como se fosse o acervo.
    fichas_truncadas: abrirFichas ? Math.max(0, relacao.itens.length - config.pje.maxFichas) : 0,
    relacao: relacao.itens.map((x) => ({ numero: x.numero, resumo: x.resumo })),
    processos,
  };
};

/** UM processo pelo número — o caminho do monitoramento de movimentações. */
export const porNumero = async (page, { tribunal, numero }) => {
  const s = alvo().busca;
  const limpo = String(numero || '').replace(/\D/g, '');

  if (limpo.length !== 20) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'número CNJ precisa ter 20 dígitos');
  }

  const url = portalDe(tribunal);
  await page.goto(url, { waitUntil: 'networkidle2' });
  await conferirManutencao(page);
  await conferirCaptcha(page);

  // Mesmo risco do CPF/CNPJ em `porDocumento` (ver o comentário lá, 2026-09-03): a máscara do
  // número CNJ reformata a cada tecla, e `delay: 15` corria contra isso. 120ms + conferir o valor.
  await page.click(s.campoNumeroProcesso, { clickCount: 3 });
  await page.type(s.campoNumeroProcesso, limpo, { delay: 120 });

  const digitado = await page.$eval(s.campoNumeroProcesso, (el) => (el.value || '').replace(/\D/g, ''));

  if (digitado !== limpo) {
    throw new FalhaRpa(
      CODIGO.FORMA_INESPERADA,
      `número embaralhado ao digitar: esperado '${limpo}', campo ficou com '${digitado}'`,
    );
  }

  await page.click(s.botaoPesquisar);
  await esperarResultado(page);

  const achado = await page.evaluate(
    (selTabela, rxLink) => {
      const t = document.querySelector(selTabela);
      if (!t) return null;

      for (const tr of t.querySelectorAll('tr')) {
        const gatilho = [...tr.querySelectorAll('a')]
          .map((a) => a.getAttribute('onclick') || a.getAttribute('href') || '')
          .join(' ');
        const link = gatilho.match(new RegExp(rxLink));
        if (link) return link[1];
      }

      return null;
    },
    s.tabelaResultados,
    s.regexLinkFicha,
  );

  if (!achado) {
    return { estado: ESTADO.VAZIO, tribunal, numero: limpo, processo: null };
  }

  const origem = new URL(page.url()).origin;
  return { estado: ESTADO.SUCESSO, tribunal, numero: limpo, processo: await lerFicha(page, origem, achado) };
};

/** Tribunais que este container sabe consultar — para o Laravel não prometer o que não existe. */
export const portais = () => Object.keys(config.pje.portais);
