import { spawn } from 'node:child_process';
import { readFileSync, rmSync } from 'node:fs';

import puppeteer from 'puppeteer-core';

import { config } from '../config.js';
import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';

/**
 * CND Federal (RFB/PGFN) emitida DIRETO na Receita, sem provedor pago.
 *
 * Contrato medido ponta a ponta em 2026-09-03 — doc completo em `docs/provedores/receita-federal/cnd-federal.md`.
 * PJ e PF já entregaram PDF real por este caminho.
 *
 * 🟢 **A MESMA SPA emite a Certidão de Regularidade Fiscal de OBRA** (`tipo: 'OBRA'`, rota
 * `#/home/cno`), que é a linha A52 do checklist de imóvel urbano. O contrato dela foi lido no
 * bundle da origem em 2026-09-09 e a diferença cabe no mapa `TIPOS` mais um campo de formulário —
 * ver o docblock do mapa. **Não é robô novo, e não é captcha novo.**
 *
 * 🔴 **O captcha guarda UM passo, não o fluxo:**
 *
 *   POST api/consulta/validar-contribuinte  → EXIGE captcha. Devolve `idConsulta` + cookie de sessão
 *   POST api/consulta                       → sem captcha. Lista as certidões do período
 *   GET  api/consulta/seg-via/{idCertidao}  → sem captcha. Devolve o PDF em base64
 *   POST api/Emissao                        → sem captcha. Emite uma NOVA (assíncrono)
 *
 * Logo, uma única aprovação de captcha entrega o documento inteiro.
 *
 * 🔴 **A ordem é CONSULTAR primeiro, emitir só se não houver certidão válida.** Não é otimização:
 * a emissão nova pode devolver `SemDireitoCertidao` num alvo que TEM certidão publicada e legível
 * pela 2ª via — medido no CNPJ da Petrobras, que tinha certidão válida até 2026-11-02 e mesmo assim
 * teve a emissão online recusada. Emitir primeiro perderia o documento que já existe.
 *
 * 🔴 **`SemDireitoCertidao` é o `611` da InfoSimples: INDETERMINADO, JAMAIS irregular.** A origem diz
 * "informações insuficientes para emitir a certidão pela Internet" — não diz que há débito. Traduzir
 * isso em veredito acusaria de dívida quem está com a situação regular publicada. É literalmente o
 * bug do `certidao_tcu` de 2026-07-29 (regra dura do CLAUDE.md).
 *
 * A aprovação do captcha é PROBABILÍSTICA, então o desenho é **retentativa**, e ela se sustenta em
 * três fatos, não em teimosia:
 *
 *   1. tentar não custa NADA — sem chamada paga, sem solucionador, sem saldo do cliente em risco;
 *   2. a CND vale 180 dias, então o alvo precisa de UMA emissão por semestre, não uma por minuto;
 *   3. depois da porta o fluxo é determinístico.
 *
 * ⚠️ Falhando qualquer um dos três, retentar vira torneira e o caminho passa a ser convênio/API
 * oficial. Está escrito assim para que ninguém copie o padrão para um alvo onde ele não vale.
 *
 * ⚠️ **Este alvo EXIGE Google Chrome em amd64.** Com o chromium do Debian em arm64 o placar é 0/120;
 * com o `.deb` oficial do Google em amd64, 8/10. A diferença é o binário, e o Google não publica
 * Chrome para Linux arm64 — ver `docs/provedores/receita-federal/cnd-federal.md` §"O `023` CAIU".
 *
 * A origem AUTORIZA robô por escrito (500 req/s da mesma origem entre 08:00 e 00:00, texto na
 * página de login do e-CAC). O ritmo daqui fica quatro ordens de grandeza abaixo disso.
 */

const BASE = 'https://servicos.receitafederal.gov.br/servico/certidoes';

/** Códigos da própria origem, para o Laravel decidir sem reler HTML. */
export const CODIGO_RFB = Object.freeze({
  CAPTCHA_AUSENTE: '022',
  CAPTCHA_RECUSADO: '023',
  CAPTCHA_MALFORMADO: '024',
  EMISSAO_INDISPONIVEL: '020',
  PARAMETRO_INVALIDO: '032',
  // 🔴 "Não foi possível concluir a ação … tente novamente dentro de alguns minutos". NÃO é recusa
  // de captcha nem veredito: só aparece DEPOIS de o captcha passar, e é limite de cadência da
  // origem. Com a instância fresca ele alterna e cede na tentativa seguinte; depois de horas de
  // corridas passa a vir em 10 de 10, em qualquer alvo. Tratar como retry, jamais como resultado.
  LIMITE_CADENCIA: '105',
});

/** Emissão recusada pela origem por dado insuficiente — nunca é veredito sobre o contribuinte. */
export const SEM_DIREITO = 'SemDireitoCertidao';

/**
 * `statusEmissao` que são resposta DEFINITIVA da origem — retentar não muda nenhum deles.
 *
 * Os quatro saem do enum do próprio bundle da SPA (lido em 2026-09-09): `Sucesso`, `Erro`,
 * `EmProcessamento`, `SistemaIndisponivel`, `SituacaoCadastralImpeditiva`, `SemDireitoCertidao`,
 * `DataNascimentoDiferente`, `NaoCadastrado`, `AfericaoCancelada`. Os três primeiros e o
 * `SistemaIndisponivel` são transitórios (o laço já os trata); os listados aqui são veredito da
 * origem sobre o ALVO, e devolvê-los como falha do robô faria o motor gastar outras dezenas de
 * minutos para receber a mesma frase.
 *
 * 🔴 Nenhum deles é veredito sobre DÍVIDA. `NaoCadastrado` diz que o CNO não existe;
 * `AfericaoCancelada`, que aquela aferição foi cancelada; `SituacaoCadastralImpeditiva`, que o
 * cadastro impede a emissão. Quem chama traduz cada um — jamais em "Positiva", jamais em `retry`.
 */
export const STATUS_DEFINITIVOS = Object.freeze([
  SEM_DIREITO,
  'NaoCadastrado',
  'AfericaoCancelada',
  'SituacaoCadastralImpeditiva',
]);

/**
 * As três portas da MESMA SPA, e tudo o que muda entre elas.
 *
 * 🔴 **A Certidão de Regularidade Fiscal de Obra (`OBRA`) sai daqui, e não de um robô novo** — é a
 * linha A52 do Anexo I da vertical imobiliária. Rota, sigla, enum do NI, tamanho do documento e
 * piso do período são a diferença INTEIRA: captcha, sessão, ordem consultar-antes-de-emitir,
 * download em base64 e o tratamento dos desfechos definitivos já estavam pagos e não se tocam.
 *
 * `sigla` e `enumNi` NÃO são sinônimos e nem se derivam um do outro — os dois vão no MESMO corpo
 * (`tipoContribuinte` e `tipoContribuinteEnum`), com grafias diferentes. Vêm do bundle da origem:
 * `{[CNPJ]:{sigla:'PJ'}, [CPF]:{sigla:'PF'}, [CNO]:{sigla:'OBRA'}}`. Trocar um pelo outro devolve
 * `032`, que é o código de parâmetro recusado.
 *
 * `desde` é o piso do período de consulta de 2ª via, declarado pela própria tela: a certidão de
 * obra só existe a partir de 01/06/2021 (contra 01/09/2005 das outras duas). Pedir antes disso é
 * pedir por um acervo que não existe.
 */
const TIPOS = Object.freeze({
  PJ: { rota: 'cnpj', sigla: 'PJ', enumNi: 'CNPJ', digitos: 14, desde: null },
  PF: { rota: 'cpf', sigla: 'PF', enumNi: 'CPF', digitos: 11, desde: null },
  OBRA: { rota: 'cno', sigla: 'OBRA', enumNi: 'CNO', digitos: 12, desde: '2021-06-01' },
});

const dorme = (ms) => new Promise((r) => setTimeout(r, ms));
const sorteio = (min, max) => Math.round(min + Math.random() * (max - min));

/**
 * 🔴 Navegador lançado COMO PROCESSO e conectado por CDP — e não `puppeteer.launch()`.
 *
 * Esta função replica LITERALMENTE a sonda que emitiu os PDFs reais (8/10). A diferença não é
 * estética: `puppeteer.launch()` injeta um conjunto próprio de flags além das que passamos, e uma
 * delas é `--enable-automation`. Depois disso o stealth apaga `navigator.webdriver`
 * (`get: () => undefined`) — mas Chrome real fora de automação devolve **`false`**, porque a
 * propriedade EXISTE. Trocávamos uma marca por outra, e `undefined` é de navegador que não é
 * Chromium.
 *
 * 🔴 **CORRIGIDO em 2026-09-09: a parte sobre `webdriver` estava ERRADA.** Lançar o binário à mão
 * evita `--enable-automation`, e só. Quem acende `navigator.webdriver` é ANEXAR O CDP — que é
 * exatamente o que `puppeteer.connect` faz logo abaixo. Medido nas duas versões de Chrome do host:
 *
 *   | receita | Chrome 152 | Chrome 153 |
 *   |---|---|---|
 *   | como estava em produção            | `webdriver = true`  | `webdriver = true`  |
 *   | + `--disable-blink-features=AutomationControlled` | `webdriver = false` | `webdriver = false` |
 *
 * Ou seja: o robô rodou desde sempre com a bandeira de automação mais lida que existe, ACESA,
 * acreditando o contrário. A flag entrou por isso.
 *
 * ⚠️ **E ela NÃO resolveu o `023`** — medido no mesmo dia, mesmo alvo, mesmo IP: 4/4 recusadas com
 * `webdriver = false`. Fica porque apagar um sinal real de automação é certo por si só, não porque
 * tenha destravado a origem. Quem for investigar o `023` de novo: esta pista está QUEIMADA.
 * Medições: `docs/provedores/receita-federal/cnd-federal.md`.
 *
 * ⚠️ Vale para ESTE alvo. ONR, JUCER e TJMG continuam no `navegador.js` compartilhado — lá o stealth
 * é o que faz funcionar.
 */
/**
 * Porta de depuração EFÊMERA, escolhida pelo kernel e lida do `DevToolsActivePort` do perfil.
 *
 * 🔴 Era fixa (9333), e porta fixa não falha alto — falha CALADA e no alvo errado. Um chrome órfão
 * (medição manual, volta que escapou do `finally`, container reiniciado no meio) continua ouvindo
 * em 9333; o chrome novo não consegue ligar na porta ocupada e MORRE, mas o laço de espera abaixo
 * recebe `200` do órfão e conecta nele — outro perfil, outra sessão, e um `processo.pid` que não é
 * o dono do browser, então o `kill` do `finally` mata a casca e deixa o órfão vivo para envenenar a
 * próxima volta. Foi o que derrubou jobs reais de `cnd_federal` em 2026-09-04.
 *
 * Com porta 0 cada volta ganha a sua, o arquivo vive DENTRO do `--user-data-dir` desta volta, e
 * conectar no browser de outra pessoa deixa de ser possível por construção.
 */
const lerPortaDevTools = (perfil) => {
  try {
    const porta = Number(readFileSync(`${perfil}/DevToolsActivePort`, 'utf8').split('\n')[0]);

    return Number.isInteger(porta) && porta > 0 ? porta : null;
  } catch {
    // O arquivo só aparece quando o chrome termina de subir.
    return null;
  }
};

/** Apaga o `--user-data-dir` da volta. Descartável por construção — cada volta abre o seu. */
const descartarPerfil = (perfil) => {
  try {
    rmSync(perfil, { recursive: true, force: true });
  } catch { /* já sumiu, ou o kernel ainda está soltando; o /tmp do contêiner é efêmero */ }
};

const abrirNavegadorProprio = async () => {
  // O pid entra no nome porque o `Date.now()` de duas voltas coladas pode empatar em ms.
  const perfil = `/tmp/cnd-perfil-${Date.now()}-${process.pid}`;

  // 🔴 EGRESSO PRÓPRIO desta rota, e ele é OPT-IN — `RPA_CND_PROXY` vazio deixa tudo como estava.
  //
  // Existe para responder a pergunta nº 1 em aberto do doc: **perfil corrigido + IP residencial
  // nunca foram testados juntos**. O teste que reprovou o IP residencial (0/60) rodou às 20:31 UTC
  // e o WebGL nulo — o sinal de maior peso — só foi descoberto às 22:03 UTC; conclui-se dali "IP
  // não é a causa" com o navegador ainda quebrado. Hoje o perfil está certo e falta refazer.
  //
  // ⚠️ Variável PRÓPRIA, e não o `config.proxy` compartilhado: aquele é o proxy BR de datacenter
  // que ONR/JUCER/TJMG usam por questão de ENDEREÇO (origem estadual barra IP estrangeiro). Este
  // aqui é experimento de REPUTAÇÃO, e ligar o compartilhado mandaria as três outras famílias por
  // um túnel doméstico que ninguém pediu — quebrando o que funciona para testar o que não funciona.
  //
  // ⚠️ `--proxy-bypass-list=<-loopback>` é obrigatório: sem ele a porta de depuração em 127.0.0.1
  // sai pelo túnel e volta, e o `puppeteer.connect` nunca fecha.
  const proxy = (process.env.RPA_CND_PROXY ?? '').trim();

  const processo = spawn(config.navegador.executavel, [
    '--remote-debugging-port=0',
    `--user-data-dir=${perfil}`,
    ...(proxy ? [`--proxy-server=${proxy}`, '--proxy-bypass-list=<-loopback>'] : []),
    '--no-sandbox',
    '--disable-setuid-sandbox',
    // 🔴 SEM ISTO `navigator.webdriver` é `true`, e ele é a bandeira de automação mais lida que
    // existe — o hCaptcha a consulta direto.
    //
    // O docblock acima afirmava o contrário ("lançando o binário direto, `webdriver` é `false`
    // nativo") e mandava NÃO acrescentar esta flag. Medido em 2026-09-09, nas duas versões de
    // Chrome que existem no host (152 e 153): a receita de produção dá `true` nas duas, e com esta
    // flag dá `false` nas duas. Não é `puppeteer.launch` que acende a marca — é ANEXAR O CDP, que
    // é justamente o que `puppeteer.connect` faz. Lançar o binário à mão evita `--enable-automation`
    // e nada mais.
    //
    // ⚠️ A proibição antiga não era teimosia: ela dizia "não reintroduza variável que a medição de
    // 8/10 não tinha". O que a medição de hoje mostra é que a variável SEMPRE esteve lá, acesa —
    // então a flag não acrescenta nada ao experimento, ela conserta o que se acreditava já correto.
    // 🔬 A/B de 2026-09-12: `RPA_CND_HONESTO=1` REMOVE esta flag e devolve a receita exata que fez
    // 8/10 em 2026-09-02 — aquela corrida rodava com `webdriver = true` e PASSOU, o que prova que a
    // marca acesa não reprova neste alvo. Com a flag o valor vira `false` FORJADO, incoerente com um
    // CDP anexado, e ambiente que mente é o que o hCaptcha pontua. O raciocínio de 09/09 ("a
    // variável sempre esteve acesa, a flag só conserta") ignorou que o 8/10 aconteceu COM ela acesa.
    ...((process.env.RPA_CND_HONESTO ?? '').trim() === '1' ? [] : ['--disable-blink-features=AutomationControlled']),
    // Sem estas três, `getContext('webgl')` devolve NULL sob Xvfb — e máquina de gente sempre tem
    // WebGL. Contexto ausente denuncia mais que renderizador por software.
    '--use-gl=angle',
    '--use-angle=swiftshader',
    '--enable-unsafe-swiftshader',
    '--window-size=1920,1040',
    '--lang=pt-BR',
    '--no-first-run',
    '--no-default-browser-check',
    '--disable-crash-reporter',
    '--disable-breakpad',
    'about:blank',
    // 🔴 `detached: true` cria um GRUPO de processos — é o que permite matar o Chrome INTEIRO no
    // `finally`. Sem isso, os filhos do Chrome sobrevivem ao kill do pai e viram órfãos.
  ], { detached: true, stdio: 'ignore' });

  // A porta demora a abrir numa máquina lenta (a instância medida leva ~40 s só para renderizar
  // esta SPA). Esperar o endpoint responder é mais honesto que dormir um tempo fixo.
  //
  // ⚠️ A GRANULARIDADE é o que se paga aqui, não o teto. Com passo de 1 s, uma porta que abre em
  // 3,2 s só é notada em 4,0 s — 800 ms jogados fora por tentativa, toda tentativa. O teto de 60 s
  // continua idêntico; só o passo encolheu.
  for (let i = 0; i < 300; i++) {
    try {
      const porta = lerPortaDevTools(perfil);
      const r = porta === null ? null : await fetch(`http://127.0.0.1:${porta}/json/version`);
      if (r?.ok) {
        const navegador = await puppeteer.connect({
          browserURL: `http://127.0.0.1:${porta}`,
          defaultViewport: null,
          // Máquina lenta: com o padrão de 180 s, `Runtime.callFunctionOn` estourava no meio.
          protocolTimeout: 300000,
        });

        return { navegador, processo, perfil };
      }
    } catch { /* ainda subindo */ }
    await dorme(200);
  }

  try { processo.kill('SIGKILL'); } catch { /* já morto */ }
  descartarPerfil(perfil);
  throw new FalhaRpa(CODIGO.NAVEGADOR, 'o chrome não abriu a porta de depuração', { recuperavel: true });
};

/**
 * 🔴 INSTRUMENTO DA FRONTEIRA — ligado por `RPA_CND_DIAGNOSTICO=1`, desligado em produção.
 *
 * Existe por causa da regra de método que já custou 3 sessões neste alvo (*"instrumento ruim mede o
 * instrumento"*): toda medição do `023` tem de olhar o `POST validar-contribuinte`, e até aqui só
 * se olhava a RESPOSTA dele. O que nunca foi medido é o PEDIDO — se o token que a aba recebeu do
 * widget é o mesmo que sai no `X-Captcha-Token`, e com que idade ele sai.
 *
 * Fica dentro do arquivo de produção, e não numa sonda à parte, de propósito: sonda que replica um
 * passo mede a sonda. Com o env desligado o caminho é byte a byte o de produção.
 */
const DIAGNOSTICO = (process.env.RPA_CND_DIAGNOSTICO ?? '').trim() === '1';

/**
 * Miolo de um token de hCaptcha, sem verificar assinatura.
 *
 * O formato é `P<n>_<jwt>`: prefixo de versão e três segmentos base64url. Só o payload interessa —
 * é dele que saem `exp` e `iat`, e com eles a IDADE do token na hora do envio. Token vencido é
 * recusado com token bem formado, que é exatamente a cara do `023` (e o `024` é o malformado).
 */
const mioloDoToken = (tok) => {
  const jwt = String(tok ?? '').replace(/^P\d+_/, '');
  const partes = jwt.split('.');
  if (partes.length < 2) return null;
  try {
    return JSON.parse(Buffer.from(partes[1].replace(/-/g, '+').replace(/_/g, '/'), 'base64').toString('utf8'));
  } catch {
    return null;
  }
};

/** `AAAA-MM-DD` (como o Laravel guarda) → `dd/mm/aaaa` (como a tela pede). */
const nascimentoParaTela = (v) => {
  const iso = String(v ?? '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
  return iso ? `${iso[3]}/${iso[2]}/${iso[1]}` : String(v ?? '');
};

/**
 * Passo 1 — a porta. Preenche a tela e observa o `validar-contribuinte`.
 *
 * 🔴 O clique é no BOTÃO REAL: é ele que faz o SPA chamar o `hcaptcha`, e é a NOSSA aba que recebe o
 * token — o mesmo princípio já provado no solucionador do gov.br (`jucer/desafio.js`). Token
 * comprado pronto carrega a sessão de quem resolveu e a origem recusa.
 */
const tentarAbrirSessao = async (page, { ni, tipo, nascimento, afericao }) => {
  const rota = TIPOS[tipo].rota;
  let resposta = null;

  // Relógio da volta: as idades que interessam são todas relativas ao começo dela.
  const t0 = Date.now();
  // O que o diagnóstico junta. Fora dele nada disto é preenchido nem observado.
  const rastro = { pedido: null, hcaptcha: [], getcaptcha: [], enviadoEm: null };

  const ouvinte = async (r) => {
    if (!/api\/consulta\/validar-contribuinte/.test(r.url())) return;
    let corpo = '';
    try { corpo = await r.text(); } catch { /* corpo já consumido: o status basta */ }
    resposta = { status: r.status(), corpo };
  };

  // Status e TAMANHO da resposta do `getcaptcha`, e nada além disso.
  //
  // ⚠️ Este ouvinte já foi vendido como "o oráculo que faltava", e não é. A pergunta que interessa
  // — *o hCaptcha nos serviu desafio ou nos liberou?* — NÃO se responde daqui: ver o comentário
  // dentro do `try`. O que ele entrega de útil é o relógio (quando cada rodada aconteceu, e quantas
  // foram) e a confirmação de que a origem respondeu `200`. Quem dá o veredito é o `desafio` lido
  // do DOM em `relatarFronteira`.
  const ouvinteHcaptcha = async (r) => {
    if (!DIAGNOSTICO) return;
    if (!/hcaptcha\.com\/getcaptcha/.test(r.url())) return;
    let bytes = null;
    try {
      const t = await r.text();
      bytes = t.length;
      // 🔴 NÃO tente ler o veredito daqui. Medido em 2026-09-12: com `enc_get_req: true` este corpo
      // é BINÁRIO CIFRADO de ponta a ponta — não é JSON com miolo cifrado. Um `grep` por
      // `requester_question` devolve `false` SEMPRE, inclusive quando há desafio, e isso é um
      // oráculo que mede a si mesmo (a armadilha que já custou 3 sessões neste alvo). Sobra o
      // tamanho, que é sinal fraco. Quem responde "houve desafio?" é o DOM, em `relatarFronteira`.
    } catch { /* corpo indisponível: o status e a contagem de voltas ainda valem */ }
    rastro.getcaptcha.push({ status: r.status(), bytes, ms: Date.now() - t0 });
  };

  // 🔴 O lado que faltava. Usa a MESMA porta de eventos que o ouvinte de resposta acima já abre
  // (o domínio `Network` do CDP já está ligado), então não acrescenta superfície observável nenhuma
  // à aba — o instrumento não muda o que está sendo medido.
  const ouvinteDoPedido = (r) => {
    if (!DIAGNOSTICO) return;
    const u = r.url();
    if (/hcaptcha\.com\/(getcaptcha|checksiteconfig|checkcaptcha|siteverify)/.test(u)) {
      rastro.hcaptcha.push({ url: u.replace(/\?.*$/, ''), ms: Date.now() - t0 });
      return;
    }
    if (!/api\/consulta\/validar-contribuinte/.test(u)) return;
    const h = r.headers();
    rastro.enviadoEm = Date.now() - t0;
    rastro.pedido = {
      corpo: r.postData() ?? null,
      // O token vai INTEIRO para o log: é o objeto do exame, e é de uso único e já gasto.
      token: h['x-captcha-token'] ?? null,
      // Cabeçalhos que a origem lê e que nunca foram conferidos um a um (H-D).
      cabecalhos: Object.fromEntries(Object.entries(h).filter(([k]) => !/^x-captcha-token$/.test(k))),
    };
  };

  page.on('response', ouvinte);
  page.on('response', ouvinteHcaptcha);
  page.on('request', ouvinteDoPedido);

  try {
    // 🔴 `networkidle2` NUNCA satisfaz aqui: o widget do hCaptcha mantém conexão aberta e a rede não
    // fica ociosa — a espera estoura em 90 s sem que nada esteja errado. O sinal honesto de que a
    // tela está pronta é o CAMPO existir.
    // ⚠️ Timeouts DIMENSIONADOS PELA MÁQUINA MAIS LENTA, não pela mais rápida. Medido em
    // 2026-09-03, o mesmo `goto` + `waitForSelector` nesta SPA Angular:
    //
    //   VPS principal (arm64, 7,7 GB)      →  7,0 s + 1,2 s  =  8,2 s
    //   Oracle free tier (amd64, 956 MB)   → 40,7 s + 11,1 s = 51,8 s   ← 6,3× mais lenta
    //
    // Com os 60 s anteriores o nó lento falhava por MARGEM — e o sintoma
    // (`Waiting for selector … 60000ms exceeded`) parece origem fora do ar ou seletor mudado, não
    // máquina devagar. Dois diagnósticos foram atrás do alvo errado por causa disso.
    await page.goto(`${BASE}/#/home/${rota}`, { waitUntil: 'domcontentloaded', timeout: 150000 });
    await page.waitForSelector('input[name=niContribuinte]', { timeout: 120000 });
    await dorme(sorteio(2500, 4000));

    const campo = await page.$('input[name=niContribuinte]');
    if (!campo) throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o campo do documento não está na tela da Receita', { recuperavel: true });

    await campo.click({ delay: 60 });
    await campo.type(ni, { delay: sorteio(80, 170) });
    await dorme(sorteio(800, 1500));

    // 🔴 PF tem um SEGUNDO campo obrigatório, e sem ele o formulário não submete NEM RECLAMA — o
    // sintoma é "nenhuma resposta", indistinguível de captcha reprovado. Custou 3 corridas.
    if (tipo === 'PF') {
      const dn = await page.$('input[name=dataNascimento]');
      if (!dn) throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'a tela de CPF não trouxe o campo de nascimento', { recuperavel: true });
      await dn.type(nascimentoParaTela(nascimento), { delay: sorteio(90, 180) });
      await dorme(sorteio(600, 1200));
    }

    // 🔴 A obra tem o SEU segundo campo obrigatório, e vale a mesma lição que o nascimento do CPF
    // custou: sem ele o formulário não submete NEM RECLAMA, e o sintoma ("sem resposta") é
    // indistinguível de captcha recusado. São 3 dígitos e a própria tela completa com zeros —
    // `000` é o padrão de quem não tem aferição própria, não é "campo vazio".
    if (tipo === 'OBRA') {
      const af = await page.$('input[name=afericao]');
      if (!af) throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'a tela de CNO não trouxe o campo de aferição', { recuperavel: true });
      await af.click({ delay: 60 });
      await af.type(String(afericao ?? '000'), { delay: sorteio(90, 180) });
      await dorme(sorteio(600, 1200));
    }

    // 🔴 CLIQUE DE MOUSE REAL, em coordenada — `element.click()` por JS NÃO submete este formulário.
    //
    // Medido em 2026-09-03, e custou a investigação inteira: a sonda que emitiu PDFs reais (8/10)
    // clicava com `page.mouse`, enquanto esta função usava `evaluate(() => btn.click())`. O sintoma
    // do clique sintético é o pior possível — a chamada `validar-contribuinte` simplesmente NÃO
    // ACONTECE, sem erro e sem código: o log fecha com "sem resposta", que é indistinguível de
    // captcha recusado ou de origem fora do ar. Três diagnósticos foram atrás de máquina lenta,
    // reputação de IP e limite de cadência por causa disso.
    //
    // É Angular: o handler está ligado ao evento real, e o hCaptcha invisível também pontua a
    // interação. Clique programático não gera nem um nem outro.
    const alvo = await page.evaluateHandle(() =>
      [...document.querySelectorAll('button')].find((b) => /consultar certid/i.test(b.innerText)));
    const caixa = await alvo.asElement()?.boundingBox();

    if (caixa) {
      await page.mouse.move(caixa.x + caixa.width / 2, caixa.y + caixa.height / 2, { steps: sorteio(20, 32) });
      await dorme(sorteio(200, 500));
      await page.mouse.down();
      await dorme(sorteio(45, 110));
      await page.mouse.up();
    }

    // ⚠️ Janela IDÊNTICA (18 s), passo 6× mais fino. O `validar-contribuinte` responde em ~2–6 s;
    // com passo de 1,5 s a resposta ficava até 1,5 s parada na memória antes de alguém olhar.
    for (let i = 0; i < 72 && !resposta; i++) await dorme(250);

    // Rede de segurança: o botão é `type=submit` dentro de `<form>`, e quando o mouse não submete
    // quem dispara é o TECLADO. Só entra se o mouse não tiver produzido resposta — não é retentativa
    // de captcha (aquela é a volta de fora), é o mesmo clique por outro caminho de evento.
    if (!resposta && caixa) {
      await page.evaluate(() =>
        [...document.querySelectorAll('button')].find((b) => /consultar certid/i.test(b.innerText))?.focus());
      await dorme(sorteio(200, 500));
      await page.keyboard.press('Enter');
      for (let i = 0; i < 60 && !resposta; i++) await dorme(250);
    }
  } finally {
    page.off('response', ouvinte);
    page.off('response', ouvinteHcaptcha);
    page.off('request', ouvinteDoPedido);
    if (DIAGNOSTICO) await relatarFronteira({ page, rastro, resposta });
  }

  return resposta;
};

/**
 * Imprime, numa linha só, os dois lados da fronteira do `validar-contribuinte`.
 *
 * 🔴 O campo que decide: `igual`. Se o token que saiu no cabeçalho é o mesmo que o widget deixou no
 * `h-captcha-response`, então a aba entregou íntegro o que recebeu, e o `023` é veredito do
 * hCaptcha sobre o AMBIENTE. Se for diferente (ou vazio, ou vencido), o defeito é nosso e tem
 * conserto.
 */
const relatarFronteira = async ({ page, rastro, resposta }) => {
  // Leitura pura do DOM, DEPOIS do envio: não injeta nada na página antes do carregamento.
  const doWidget = await page.evaluate(() => {
    const ta = document.querySelector('textarea[name="h-captcha-response"], textarea#h-captcha-response');
    return ta ? ta.value : null;
  }).catch(() => null);

  // ⚠️ Os nomes destes campos NÃO podem conter `token`, `hash`, `senha` nem `cookie`: o `redigir()`
  // do `log.js` troca por `***` QUALQUER chave que case com isso (`log.js:34`), e foi assim que a
  // primeira corrida instrumentada voltou com os dois comprimentos mascarados. O valor inteiro
  // continua fora do log de propósito — o que o exame precisa é tamanho, prefixo e igualdade.
  const recorte = (v) => (typeof v === 'string' ? v.slice(0, 28) : null);

  // 🔴 O oráculo VÁLIDO de "o widget nos reprovou?": o iframe de desafio do hCaptcha no DOM.
  //
  // É indicador já provado nesta mesma família — na página do e-CAC, `hcaptcha.execute()` deixa o
  // iframe de challenge ABERTO por 60 s (§"O gate do e-CAC é DEBUGÁVEL"). Desafio servido = o
  // hCaptcha nos pontuou mal do lado do cliente. Nenhum desafio + token emitido = o widget nos
  // liberou, e quem recusou foi a verificação do lado do SERVIDOR da Receita. São dois problemas
  // diferentes e só este campo os separa.
  const desafio = await page.evaluate(() => {
    const frames = [...document.querySelectorAll('iframe')].filter((f) => /hcaptcha\.com/.test(f.src || ''));
    const visivel = (el) => {
      const r = el.getBoundingClientRect();
      const e = getComputedStyle(el);
      return r.width > 40 && r.height > 40 && e.visibility !== 'hidden' && e.display !== 'none' && Number(e.opacity) > 0.1;
    };
    return {
      iframes: frames.length,
      // O hCaptcha marca o papel do iframe na própria URL (`#frame=challenge` × `#frame=checkbox`).
      challenge: frames.filter((f) => /frame=challenge/.test(f.src)).length,
      challengeVisivel: frames.filter((f) => /frame=challenge/.test(f.src) && visivel(f)).length,
    };
  }).catch(() => null);

  const enviado = rastro.pedido?.token ?? null;
  const miolo = mioloDoToken(enviado);
  const agora = Math.floor(Date.now() / 1000);

  log.info('cnd-federal: fronteira do validar-contribuinte', {
    // --- o pedido saiu?
    chamou: rastro.pedido !== null,
    enviadoEmMs: rastro.enviadoEm,
    corpo: rastro.pedido?.corpo ?? null,
    // --- o token
    enviadoLen: enviado?.length ?? 0,
    enviadoPrefixo: recorte(enviado),
    // `null` = a textarea do widget nem existe na página; `''` = existe e está vazia. São
    // diagnósticos diferentes, e colapsar os dois em "0" esconde qual dos dois aconteceu.
    widgetPresente: doWidget !== null,
    widgetLen: doWidget?.length ?? 0,
    widgetPrefixo: recorte(doWidget),
    igual: enviado !== null && doWidget !== null && enviado === doWidget,
    // `exp`/`iat` do próprio token: idade e validade na hora em que a origem o recebeu.
    exp: miolo?.exp ?? null,
    iat: miolo?.iat ?? null,
    idadeS: miolo?.iat ? agora - miolo.iat : null,
    venceEmS: miolo?.exp ? miolo.exp - agora : null,
    // --- o que o widget conversou com a hCaptcha, e quando
    hcaptcha: rastro.hcaptcha,
    getcaptcha: rastro.getcaptcha,
    desafio,
    // --- e o veredito, que é o que torna isto uma medição (regra de método)
    http: resposta?.status ?? null,
    codigo: (resposta?.corpo?.match(/"codigo":"(\d+)"/) ?? [])[1] ?? null,
    cabecalhos: rastro.pedido?.cabecalhos ?? null,
  });
};

/**
 * Passo 2 — lista as certidões do período e baixa a 2ª via da melhor.
 *
 * Sem captcha: por `fetch` de dentro da página, com o cookie que o passo 1 deixou. Além de mais
 * rápido, escapa das duas armadilhas de automação da SPA (o `<button type=submit>` que não submete
 * por clique de mouse sintético e o radio que trava o formulário em silêncio).
 *
 * 🔴 Os nomes dos parâmetros são os do CONTRATO, não os do formulário: `tipoPesquisa: DATA_EMISSAO`
 * (não "EMISSAO"), `periodoInicio`/`periodoFim` (NÃO "dataInicial"/"dataFinal", que são só o `name`
 * dos INPUTs). Cada um desses erros devolve `032`.
 */
const consultarEBaixar = async (page, { ni, tipo, idConsulta, afericao }) => page.evaluate(async ({ ni, sigla, enumNi, desde, idConsulta, afericao }) => {
  const pedir = (u, o) => fetch(u, { credentials: 'include', ...o })
    .then(async (x) => ({ http: x.status, json: await x.json().catch(() => ({})) }));

  const hoje = new Date();
  const iso = (d) => d.toISOString().slice(0, 10);
  // Janela de 12 meses, o padrão da própria tela. A CND vale 180 dias, então isso cobre as válidas
  // e ainda mostra as expiradas recentes.
  const doze = new Date(hoje.getFullYear() - 1, hoje.getMonth(), hoje.getDate());
  // ⚠️ Piso declarado pela origem por tipo de alvo (a certidão de obra começa em 01/06/2021).
  // Hoje a janela de 12 meses nunca o alcança; a trava existe para o dia em que alguém a alargar —
  // pedir período anterior ao acervo é pedir por documento que não pode existir.
  const inicio = desde && iso(doze) < desde ? desde : iso(doze);

  const lista = await pedir('/servico/certidoes/api/consulta', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      ni,
      tipoContribuinte: sigla,
      tipoContribuinteEnum: enumNi,
      // Só a obra tem aferição; nas outras duas o campo vai `undefined` e o `JSON.stringify` o
      // omite — que é exatamente como a SPA se comporta (o objeto dela carrega a chave nula).
      identificadorAfericao: afericao ?? undefined,
      tipoPesquisa: 'DATA_EMISSAO',
      periodoInicio: inicio,
      periodoFim: iso(hoje),
      idConsulta,
    }),
  });

  const mensagem = lista.json?.mensagem?.texto ?? '';

  // 🔴 "Não existe certidão emitida para os dados consultados" é HTTP 200 com
  // `statusConsulta !== 'Sucesso'` — mas NÃO é erro: é o alvo que simplesmente não tem certidão no
  // período, que é exatamente o caso em que se EMITE uma nova.
  //
  // A versão anterior tratava tudo que não fosse `Sucesso` como falha da consulta, e o desfecho
  // chegava ao Laravel como `retry`. Aí o motor re-executava o robô, e um alvo perfeitamente
  // emissível ficava em ciclos de ~10 min sem nunca chegar à emissão. Foi o que prendeu os lotes
  // 555 e 560 (2026-09-04) — e é a razão de a fonte ter sido desligada no dia em que entrou.
  const semCertidaoNoPeriodo = /n[ãa]o existe certid[ãa]o/i.test(mensagem);

  if (lista.json?.statusConsulta !== 'Sucesso' && !semCertidaoNoPeriodo) {
    return { etapa: 'consulta', http: lista.http, codigo: lista.json?.codigo ?? null, mensagem };
  }

  const certidoes = lista.json.certidoes ?? [];
  const valida = certidoes.find((c) => c.situacao === 'Válida');
  if (!valida) return { etapa: 'consulta', nome: lista.json.nome ?? null, semCertidaoValida: true, certidoes };

  // `idCertidao` é token OPACO (base64 de `NI|numeroControle|dataEmissao|flags`): repassa-se como
  // veio, nunca se constrói.
  const via = await pedir(`/servico/certidoes/api/consulta/seg-via/${encodeURIComponent(valida.idCertidao)}`);
  if (!via.json?.pdf) {
    return { etapa: 'seg-via', http: via.http, codigo: via.json?.codigo ?? null, mensagem: via.json?.mensagem?.texto ?? '', certidao: valida };
  }

  return { nome: lista.json.nome ?? null, certidao: valida, certidoes, pdf: via.json.pdf };
}, { ni, sigla: TIPOS[tipo].sigla, enumNi: TIPOS[tipo].enumNi, desde: TIPOS[tipo].desde, idConsulta, afericao });

/**
 * Passo 3 — emite uma certidão NOVA. Só é chamado quando não há válida no período.
 *
 * ⚠️ É ASSÍNCRONO: a origem devolve `EmProcessamento` por várias voltas (~5 s cada) e é o próprio
 * SPA que repolla. Repetir aqui NÃO é nova emissão — é a mesma, ainda sendo montada do outro lado.
 * O teto existe para isto nunca virar laço infinito.
 */
const emitirNova = async (page, { ni, tipo, nascimento, afericao }) => {
  const corpo = { ni, tipoContribuinte: TIPOS[tipo].sigla, tipoContribuinteEnum: TIPOS[tipo].enumNi };
  if (tipo === 'PF' && nascimento) corpo.dataNascimento = nascimento;
  // Mesmo campo do passo 1 e do passo 2: o trio (ni, tipoContribuinteEnum, identificadorAfericao) é
  // o que endereça a obra em TODAS as chamadas — a SPA o carrega inteiro entre as telas.
  if (tipo === 'OBRA') corpo.identificadorAfericao = afericao ?? '000';

  // ⚠️ Janela de ~72 s preservada, passo de 6 s → 1,5 s. A origem monta a certidão em ~5 s e o
  // próprio SPA repolla nesse ritmo; com passo de 6 s pagava-se até 6 s de atraso POR VOLTA sobre
  // um documento que já estava pronto do outro lado.
  for (let i = 1; i <= 48; i++) {
    const r = await page.evaluate(async (b) => {
      const res = await fetch('/servico/certidoes/api/Emissao', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(b),
        credentials: 'include',
      });
      const j = await res.json().catch(() => ({}));
      const pdf = j.pdf ?? null;
      delete j.pdf;
      return { http: res.status, statusEmissao: j.statusEmissao ?? null, codigo: j.codigo ?? null, mensagem: j.mensagem?.texto ?? '', pdf };
    }, corpo);

    if (r.pdf) return r;
    if (r.statusEmissao && r.statusEmissao !== 'EmProcessamento') return r;
    if (r.http >= 400 && !r.statusEmissao) return r;
    await dorme(1500);
  }

  throw new FalhaRpa(CODIGO.TIMEOUT, 'a emissão não concluiu dentro da janela de repolling', { recuperavel: true });
};

/**
 * Fluxo completo, com retentativa até a porta abrir.
 *
 * 🔴 **Quem manda no número de voltas é o RELÓGIO (`orcamentoMs`), não a contagem (`teto`).**
 *
 * As voltas não custam igual: no caminho `023` uma volta sai por ~50–75 s, e no `105` por ~170–230 s
 * (o backoff longo, que ali é o remédio). Teto fixo tem de ser dimensionado pelo caso CARO, e aí
 * desperdiça o barato — foi como `6` virou `3` em 2026-09-04, cortando 3 tentativas gratuitas de
 * quem estava no caminho comum. Com orçamento, o barato roda quantas couberem e o caro para na hora.
 *
 * A lei que isto respeita é a do doc: **teto que não cabe no timeout não acontece** — só faz a fonte
 * demorar mais para desistir, e pior, atrasa o fallback pago que atenderia o cliente.
 *
 * `orcamentoMs = 0` desliga a trava e volta ao comportamento por contagem pura.
 *
 * @param {Function} abrirContexto  injetado pelo servidor (`abrirContextoSolto`)
 * @param {number}   orcamentoMs    relógio de parede total; deixe folga para o HTTP de quem chama
 * @returns {Promise<{estado:string, pdf:string|null, tentativas:number, codigo:string|null}>}
 */
export const emitirCndFederal = async (_abrirContexto, { ni, tipo = 'PJ', nascimento = null, afericao = null, teto = 40, orcamentoMs = 0 } = {}) => {
  const documento = String(ni ?? '').replace(/\D/g, '');
  const alvo = tipo.toUpperCase();
  const comecou = Date.now();

  if (!TIPOS[alvo]) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `tipo ${alvo} não existe nesta SPA (use PJ, PF ou OBRA)`);
  }
  if (documento.length !== TIPOS[alvo].digitos) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `${alvo} precisa de ${TIPOS[alvo].digitos} dígitos`);
  }
  // A origem exige nascimento para PF — a mesma regra que a fonte paga já aplica.
  if (alvo === 'PF' && !nascimento) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'CPF exige data de nascimento (AAAA-MM-DD)');
  }
  // Aferição SEMPRE preenchida na obra: `000` é o valor de quem não tem uma, e a própria tela
  // completa com zeros à esquerda. Campo em branco não submete o formulário.
  const afericaoObra = alvo === 'OBRA'
    ? String(afericao ?? '').replace(/\D/g, '').padStart(3, '0').slice(-3) || '000'
    : null;

  let ultimoCodigo = null;
  // Voltas REALMENTE executadas — pode ser menor que `teto` quando o orçamento fecha antes.
  let voltas = 0;
  // `105` CONSECUTIVOS. É o que separa "a origem alternou" de "a instância saturou" — e os
  // dois pedem esperas de ordem diferente. Zera em qualquer outro desfecho.
  let seguidos105 = 0;
  // 🔴 Custo REAL da volta mais cara já executada nesta chamada. Substitui a estimativa cravada que
  // o orçamento usava: `75000` foi medido no nó free tier estrangulado (56 s de página + ~20 s de
  // interação) e num nó sadio a volta inteira custa ~10 s. Com a constante, QUALQUER orçamento
  // abaixo de ~80 s admitia UMA volta só — o robô parava achando que não cabia outra quando cabiam
  // seis, e a economia da retentativa sumia sem sintoma. Medir é o único jeito de o mesmo código
  // servir aos dois nós.
  let piorVoltaMs = 0;

  for (let tentativa = 1; tentativa <= teto; tentativa++) {
    voltas = tentativa;
    const voltaComecou = Date.now();
    // 🔴 Contexto NOVO a cada volta: token de hCaptcha é de uso único, e aba reusada carrega o
    // veredito anterior — a tentativa seguinte nasceria condenada.
    // Navegador NOVO a cada volta, e não contexto reusado: token de hCaptcha é de uso único, e a
    // aba que levou um veredito carrega o estado dele.
    const { navegador, processo, perfil } = await abrirNavegadorProprio();
    const page = (await navegador.pages())[0] ?? await navegador.newPage();

    try {
      // Sem `setViewport`: a janela real do Xvfb já é 1920×1040, e emulação de viewport quebra a
      // coerência entre `innerHeight`, `outerHeight` e `screen` — que é lida por quem pontua risco.
      const porta = await tentarAbrirSessao(page, { ni: documento, tipo: alvo, nascimento, afericao: afericaoObra });
      const corpo = porta?.corpo ?? '';
      ultimoCodigo = (corpo.match(/"codigo":"(\d+)"/) ?? [])[1] ?? null;
      const idConsulta = (corpo.match(/"idConsulta":"([^"]+)"/) ?? [])[1] ?? null;

      // 🔴 Observabilidade da PORTA. Sem isto, uma corrida que esgota o teto some do log: o `catch`
      // abaixo só registra exceção, e tentativa que apenas não passa no captcha não lança nada.
      // O resultado era "3 tentativas em 476 s e nenhuma sessão", sem dizer se foi `023` (captcha
      // recusou o ambiente) ou `105` (limite de cadência da origem) — dois problemas diferentes,
      // com respostas diferentes, indistinguíveis no diagnóstico.
      if (!idConsulta) {
        log.info('cnd-federal: porta fechada', {
          tipo: alvo,
          tentativa,
          codigo: ultimoCodigo ?? 'sem resposta',
          http: porta?.status ?? null,
        });
      }

      if (idConsulta) {
        log.info('cnd-federal: sessão aberta', { tipo: alvo, tentativas: tentativa });

        const achado = await consultarEBaixar(page, { ni: documento, tipo: alvo, idConsulta, afericao: afericaoObra });

        if (achado.pdf) {
          const bytes = Buffer.from(achado.pdf, 'base64').length;
          log.info('cnd-federal: 2ª via baixada', { tentativas: tentativa, bytes });
          return {
            estado: ESTADO.SUCESSO,
            pdf: achado.pdf,
            bytes,
            via: 'segunda-via',
            nome: achado.nome,
            certidao: achado.certidao,
            tentativas: tentativa,
            codigo: null,
          };
        }

        // Nenhuma certidão válida no período: aí sim vale gastar uma emissão.
        if (achado.semCertidaoValida) {
          log.info('cnd-federal: sem certidão válida, emitindo nova', { tentativas: tentativa });
          const nova = await emitirNova(page, { ni: documento, tipo: alvo, nascimento, afericao: afericaoObra });

          if (nova.pdf) {
            const bytes = Buffer.from(nova.pdf, 'base64').length;
            log.info('cnd-federal: certidão emitida', { tentativas: tentativa, bytes });
            return { estado: ESTADO.SUCESSO, pdf: nova.pdf, bytes, via: 'emissao', nome: achado.nome, tentativas: tentativa, codigo: null };
          }

          // 🔴 `SemDireitoCertidao` = `611` = INDETERMINADO. A origem diz que os dados dela são
          // insuficientes para emitir pela Internet — NÃO diz que o contribuinte deve. Quem chama
          // devolve indeterminado, jamais "positiva" e jamais cobrança.
          return {
            estado: ESTADO.FALHA,
            pdf: null,
            via: 'emissao',
            nome: achado.nome,
            tentativas: tentativa,
            codigo: STATUS_DEFINITIVOS.includes(nova.statusEmissao)
              ? nova.statusEmissao
              : (nova.codigo ?? CODIGO_RFB.EMISSAO_INDISPONIVEL),
            mensagem: nova.mensagem,
          };
        }

        // 🔴 Porta aberta e a consulta falhou. Sem este log, o desfecho chega ao Laravel como
        // `retry` com HTTP 200 e nada mais — e "a sessão abriu mas a certidão não veio" é
        // indistinguível de erro de contrato nosso (`032`), de alvo sem certidão no período e de
        // recusa da origem. Aconteceu no lote 555 (2026-09-04).
        log.aviso('cnd-federal: sessão abriu mas a certidão não saiu', {
            etapa: achado.etapa ?? null,
            codigo: achado.codigo ?? null,
            http: achado.http ?? null,
            mensagem: (achado.mensagem ?? '').slice(0, 200),
            certidoes: Array.isArray(achado.certidoes) ? achado.certidoes.length : null,
        });

        // É resposta da ORIGEM, não falha de captcha. Devolver como sucesso mascararia um erro de
        // contrato nosso (o `032`, por exemplo).
        return {
          estado: ESTADO.FALHA,
          pdf: null,
          via: achado.etapa,
          tentativas: tentativa,
          codigo: achado.codigo ?? CODIGO_RFB.EMISSAO_INDISPONIVEL,
          mensagem: achado.mensagem,
        };
      }
    } catch (e) {
      log.aviso('cnd-federal: tentativa falhou', { tentativa, erro: e.message?.slice(0, 160) });
    } finally {
      // `disconnect` + `kill`, e não `close()`: o browser não é do puppeteer, é um processo nosso.
      // Sem o kill explícito sobra um chrome órfão por volta — e em 750 MB isso derruba a máquina
      // na terceira tentativa.
      try { navegador.disconnect(); } catch { /* já solto */ }

      // 🔴 `-pid` mata o GRUPO inteiro (o processo sobe `detached`), não só o pai. Matar apenas o
      // pai deixa zygote, renderer e gpu-process vivos, e cada volta acumula: medido em 2026-09-04,
      // depois de uma sequência de consultas a instância tinha vários Chromes vivos mais um
      // `<defunct>` de 12 min, chegou a `load average 9,01` em 2 vCPU e passou a devolver
      // `RPA_INALCANCAVEL` por timeout. Parecia máquina fraca; era lixo nosso.
      try { process.kill(-processo.pid, 'SIGKILL'); } catch { /* grupo já morto */ }
      try { processo.kill('SIGKILL'); } catch { /* pai já morto */ }
      // Só o tempo de o SIGKILL ser colhido pelo kernel e a memória voltar — não é backoff.
      await dorme(500);
      // Perfil é descartável e pesa ~30-60 MB por volta. Ninguém apagava, e num teto de 40
      // tentativas isso é ~2 GB de `/tmp` por consulta numa instância que tem 956 MB de RAM.
      // Depois do kill: o chrome ainda escreve no perfil enquanto vive.
      descartarPerfil(perfil);
    }

    // 🔴 A espera entre voltas é POR CÓDIGO, e a assimetria é o ponto — os dois desfechos têm
    // causas diferentes e só UM deles é resolvido por tempo.
    //
    //   `105` (limite de cadência) → esperar É o remédio. Ele mede ritmo e ACUMULA por instância
    //          (medido em 2026-09-03: depois de ~6 h de corridas passou a vir 10/10). Insistir no
    //          mesmo ritmo prolonga o bloqueio.
    //
    //   qualquer outro (`023` etc.) → esperar NÃO compra nada, e custava 40–90 s por volta.
    //          O `023` é pontuação de risco do hCaptcha sobre o AMBIENTE — perfil, binário, egresso.
    //          Nada disso muda por ficar parado, e a hipótese foi testada e MORTA: 3 h de silêncio
    //          seguidas de uma única tentativa deram `023` igual (doc §"O que está MORTO", linha
    //          "Queima por rajada"). Some-se que o `105` só aparece DEPOIS de o captcha passar —
    //          logo um `023` nunca contribuiu para a cadência que o backoff longo protegia.
    //
    // ⚠️ O sono curto NÃO é laço apertado: a volta inteira já custa 45–70 s de trabalho real
    // (página + interação), e a origem autoriza 500 req/s da mesma origem. O jitter existe para a
    // sequência não sair metronômica, não para aplacar a origem.
    //
    // 🔴 Isto barateia a VOLTA, e não decide QUANTAS valem a pena — quem decide é a economia, e ela
    // mora em `config/rpa.php` → `rpa.cnd_federal.teto_tentativas` (tabela de retorno marginal: a
    // 5ª volta troca 70 s de espera do cliente por R$ 0,015, e o fallback pago pega o resto em
    // segundos). Quem aumentar a espera aqui reveja aquele número — ou o orçamento abaixo corta as
    // voltas extras e a config vira ficção.
    if (tentativa >= teto) break;

    seguidos105 = ultimoCodigo === CODIGO_RFB.LIMITE_CADENCIA ? seguidos105 + 1 : 0;

    // 🔴 A espera do `105` é PROGRESSIVA, porque as duas medições que temos dele discordam — e as
    // duas estão certas, sobre instâncias em estados diferentes:
    //
    //   instância FRESCA  → "ele alterna e cede sozinho na tentativa seguinte; retry simples
    //                        resolve, sem backoff exótico" (5 voltas espaçadas: 1 e 3 levaram
    //                        `105`, as 2, 4 e 5 passaram)
    //   instância SATURADA → depois de ~6 h de corridas contínuas, `105` em 10 de 10, inclusive num
    //                        CNPJ que havia emitido horas antes — o crédito ACUMULA por origem
    //
    // Esperar 100–160 s no PRIMEIRO `105` é pagar o preço da saturação num estado que quase sempre
    // é o fresco — e produção não se parece nada com 6 h de corridas: a CND vale 180 dias. A escada
    // deixa o caso comum barato e ainda alcança a espera longa quando o `105` insiste, que é o
    // único sinal honesto de que a instância acumulou crédito.
    const escada105 = [sorteio(20000, 35000), sorteio(55000, 90000), sorteio(100000, 160000)];
    const espera = seguidos105 > 0
      ? escada105[Math.min(seguidos105, escada105.length) - 1]
      : sorteio(3000, 8000);

    // 🔴 Não começar volta que não termina. Uma volta custa a espera MAIS o trabalho, e quanto vale
    // esse trabalho depende do NÓ — 165–218 s no free tier estrangulado, ~10 s num nó sadio. Por
    // isso a régua é a pior volta REALMENTE observada nesta chamada, e não um número escrito à mão.
    // Se ela não cabe no que sobra, parar AGORA devolve o controle ao Laravel dentro do orçamento;
    // insistir só garante que o relógio do cliente vença no meio e o desfecho chegue sem código da
    // origem, indistinguível de recusa.
    piorVoltaMs = Math.max(piorVoltaMs, Date.now() - voltaComecou);

    const sobra = orcamentoMs - (Date.now() - comecou);

    if (orcamentoMs > 0 && sobra < espera + piorVoltaMs) {
      log.info('cnd-federal: orçamento esgotado, encerrando', { tentativas: tentativa, sobra_ms: Math.max(sobra, 0), pior_volta_ms: piorVoltaMs });
      break;
    }

    await dorme(espera);
  }

  // Esgotar o teto NÃO é veredito sobre o contribuinte: quem chama devolve `retry`, nunca
  // "irregular" e nunca cobrança.
  return { estado: ESTADO.FALHA, pdf: null, tentativas: voltas, codigo: ultimoCodigo ?? CODIGO_RFB.CAPTCHA_RECUSADO };
};
