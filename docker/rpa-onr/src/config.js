import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const raiz = resolve(dirname(fileURLToPath(import.meta.url)), '..');

const inteiro = (nome, padrao) => {
  const bruto = process.env[nome];
  const n = Number.parseInt(bruto ?? '', 10);
  return Number.isFinite(n) && n > 0 ? n : padrao;
};

const booleano = (nome, padrao) => {
  const bruto = (process.env[nome] ?? '').trim().toLowerCase();
  if (bruto === '') return padrao;
  return ['1', 'true', 'sim', 'yes', 'on'].includes(bruto);
};

const executavelNavegador = (process.env.RPA_CHROMIUM ?? '').trim() || '/usr/bin/chromium';

/**
 * Versão ANUNCIADA = versão do binário, lida do próprio binário.
 *
 * 🔴 Existe porque o Dockerfile instala `google-chrome-stable_current_amd64.deb` — "current", não
 * uma versão fixa. Qualquer literal cravado aqui envelhece sozinho no próximo rebuild, e um Chrome
 * que anuncia 151 sendo 152 é a MESMA contradição que a escada anti-detecção existe para evitar,
 * só que pelo outro lado. Foi o que aconteceu na migração arm64 → amd64 em 2026-09-04: o literal
 * batia com o chromium 151 do Debian e passou a mentir no primeiro dia do Chrome.
 *
 * `RPA_CHROMIUM_VERSAO` ainda manda, para quem precisar forçar. O literal só sobra se a leitura
 * falhar — imagem sem o binário, por exemplo, onde nada vai navegar mesmo.
 */
const versaoDoBinario = () => {
  try {
    const saida = execFileSync(executavelNavegador, ['--version'], { encoding: 'utf8', timeout: 5000 });
    return saida.match(/(\d+\.\d+\.\d+\.\d+)/)?.[1] ?? null;
  } catch {
    return null;
  }
};

// `||` e nao `??`: o compose repassa `${RPA_CHROMIUM_VERSAO:-}`, que chega como STRING VAZIA
// quando ninguem define — e `??` deixa vazio passar, fazendo o navegador anunciar versao "".
const versaoNavegador = (process.env.RPA_CHROMIUM_VERSAO ?? '').trim()
  || versaoDoBinario()
  || '151.0.7922.173';
const majorNavegador = versaoNavegador.split('.')[0];

/**
 * Seletores vivem em UM arquivo só, versionado (`seletores.json`). Nenhum seletor solto no código:
 * quando o portal mudar de layout, o diff é um arquivo de dados, não uma caça ao string literal.
 */
export const seletores = JSON.parse(readFileSync(resolve(raiz, 'seletores.json'), 'utf8'));

export const config = {
  porta: inteiro('RPA_PORTA', 3000),
  token: process.env.RPA_TOKEN ?? '',

  navegador: {
    executavel: executavelNavegador,
    // Reciclagem do browser a cada N execuções: vazamento de chromium é questão de quando, não de
    // se. O número é baixo de propósito — o custo de subir o browser é segundos, o de um OOM na VPS
    // é a máquina inteira.
    reciclarACada: inteiro('RPA_RECICLAR_A_CADA', 20),
    timeoutMs: inteiro('RPA_TIMEOUT_MS', 45000),

    // 🔴 Headful é o PADRÃO desde 2026-09-01, dentro do Xvfb que o `CMD` do Dockerfile abre.
    // Headless entrega `screen` 800×600 e contexto WebGL nulo — as duas marcas de maior peso da
    // escada anti-detecção (docs/plataforma/rpa/README.md § Perfil do navegador). `RPA_HEADLESS`
    // existe para depurar sem tela virtual, não para produção.
    headless: booleano('RPA_HEADLESS', false),

    // Núcleos anunciados. Vale o número REAL do contêiner: inflar não compra nada e um Worker mede
    // o paralelismo de verdade em milissegundos.
    cpus: inteiro('RPA_CPUS', 4),
    // 1 browser, 1 aba, execução serial. Não é preferência: a sessão ASPX é única por conta e dois
    // fluxos paralelos se atropelam (ver invariante 5 em docs/plataforma/rpa/README.md).
    concorrencia: 1,

    // Identidade anunciada. 🔴 A string e o METADATA andam juntos — `page.setUserAgent(ua)` sozinho
    // não toca os Client Hints, e um `Chrome/151` na string com `sec-ch-ua: HeadlessChrome` é
    // contradição que só robô produz. Aplicados em `aplicarPerfil()` (navegador.js).
    //
    // A versão tem de bater com o chromium REAL da imagem (`chromium --version`): anunciar versão
    // que não é a do binário reintroduz a mesma contradição pelo outro lado.
    userAgent: process.env.RPA_USER_AGENT
      ?? `Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/${majorNavegador}.0.0.0 Safari/537.36`,
    userAgentMetadata: {
      architecture: 'x86',
      bitness: '64',
      mobile: false,
      model: '',
      platform: 'Linux',
      // VAZIO de propósito: é o que o Chrome do Linux publica de verdade (medido no binário desta
      // imagem, sem disfarce). Preencher com a versão do kernel inventa um Client Hint que nenhum
      // Chrome emite — contradição criada por excesso de zelo.
      platformVersion: '',
      fullVersion: versaoNavegador,
      brands: [
        { brand: 'Not;A=Brand', version: '24' },
        { brand: 'Chromium', version: majorNavegador },
        { brand: 'Google Chrome', version: majorNavegador },
      ],
      fullVersionList: [
        { brand: 'Not;A=Brand', version: '24.0.0.0' },
        { brand: 'Chromium', version: versaoNavegador },
        { brand: 'Google Chrome', version: versaoNavegador },
      ],
    },
  },

  estado: {
    diretorio: process.env.RPA_ESTADO_DIR ?? '/estado',
  },

  /**
   * Saída de rede pelo BRASIL.
   *
   * Não é anonimato: é ENDEREÇO. Origem de governo brasileiro barra IP estrangeiro — a JUCEES
   * (`simplifica.es.gov.br`) recusa conexão do nosso IP alemão E de um IP dos EUA, e `dare.sefin`,
   * `rondonia.ro.gov.br` e `portaldocidadao` fazem o mesmo. Medido em 2026-08-29.
   *
   * 🔴 O chromium e o CapSolver têm de sair pelo MESMO endereço: sessão, cookie e token de captcha
   * são amarrados ao IP na origem. Trocar um sem o outro devolve token inválido sem dizer por quê.
   *
   * A senha do proxy não cabe em `--proxy-server` (o chromium ignora userinfo na URL): quem
   * responde ao desafio é `page.authenticate`, em navegador.js.
   */
  proxy: {
    ativo: booleano('RPA_PROXY_ATIVO', false),
    servidor: process.env.RPA_PROXY_SERVIDOR ?? '',
    usuario: process.env.RPA_PROXY_USUARIO ?? '',
    senha: process.env.RPA_PROXY_SENHA ?? '',
  },

  /**
   * Certificado digital A1 de SISTEMA, para portal que autentica por mTLS (gov.br entre eles).
   * O caminho é o do volume compartilhado com o Laravel — o mesmo arquivo, um dono só.
   */
  /**
   * Junta Comercial de RO (JUCER), pelo Sigfácil. Contrato e paredes:
   * docs/plataforma/rpa/junta-comercial-ro.md
   *
   * 🔴 O `portal` leva `www.` de propósito — sem ele o SPA quebra no boot e o login redireciona
   * para um host que não existe em DNS público.
   */
  jucer: {
    portal: process.env.RPA_JUCER_PORTAL ?? 'https://www.empresafacil.ro.gov.br',
    // Sitekey do hCaptcha do LOGIN ÚNICO — é do gov.br, não da JUCER: vale para qualquer portal
    // que autentique por lá.
    govbrSitekey: process.env.RPA_GOVBR_HCAPTCHA_SITEKEY ?? '93b08d40-d46c-400a-ba07-6f91cda815b9',
    // Trava de ATO, como a do TJMG: sem ela nenhuma corrida protocola pedido nem gera guia paga.
    permitirProtocolo: booleano('RPA_JUCER_PERMITIR_PROTOCOLO', false),
  },

  certificado: {
    pfx: process.env.RPA_A1_PFX ?? '',
    senha: process.env.RPA_A1_SENHA ?? '',
    nssdb: process.env.RPA_NSSDB ?? `${process.env.HOME ?? '/home/rpa'}/.pki/nssdb`,
    // Serve só para saber se o banco já tem o certificado e evitar reimportar a cada boot.
    titular: process.env.RPA_A1_TITULAR ?? 'F D D SERVICOS LTDA',
  },

  comprovante: {
    // Invariante 4: comprovante sempre. HTML bruto + captura de toda corrida — é prova para o
    // cliente e o único meio de diagnosticar mudança de layout depois do fato.
    diretorio: process.env.RPA_COMPROVANTE_DIR ?? '/dados/app/rpa',
    ativo: booleano('RPA_COMPROVANTE', true),
  },

  onr: {
    login: process.env.CONSULTAS_REGISTRADORES_LOGIN ?? '',
    senha: process.env.CONSULTAS_REGISTRADORES_SENHA ?? '',

    // 🔴 QUAL CONTA do RI Digital o robô abre — e as duas entram por portas DIFERENTES.
    //
    // | `modo` | Como entra | Conta |
    // |---|---|---|
    // | `senha` (default) | e-mail + senha em `Acesso.aspx` | pessoal, de terceiro; LÊ, não protocola |
    // | `certificado` | `#SignInButton` + mTLS com o A1 de `certificado.pfx` | PJ da OficialData |
    //
    // O default é `senha` porque é a conta que tem SALDO. A PJ foi criada e autenticada em
    // 2026-09-12 com o e-CNPJ, mas nasceu com R$ 0 — virar antes do depósito faria todo pedido
    // cair na fila de crédito. A ordem da virada está no runbook: depositar, virar, reciclar.
    // Ver docs/provedores/onr/onr-ridigital.md §2.6.
    //
    // 🔴 A conta PJ **não tem senha**, de propósito (decisão do Felipe, 2026-09-12): no modo
    // `certificado` o par e-mail/senha não é lido nem enviado. Sem fallback — certificado que
    // falha deixa a fonte INDISPONÍVEL, não cai na conta velha. Duas contas atendendo a mesma
    // chamada é emolumento saindo do caixa errado, e ninguém perceberia até a fatura.
    modo: (process.env.RPA_ONR_MODO ?? 'senha').toLowerCase() === 'certificado' ? 'certificado' : 'senha',

    // Rótulo da conta — o MESMO nome que o Laravel usa em `config('rpa.onr.conta')` para reservar
    // saldo por conta (`SaldoOnr::reservado`). Aqui ele nomeia o jar de sessão no modo
    // certificado, onde não há e-mail para derivar hash. Os dois lados têm de dizer a mesma
    // palavra: jar de uma conta reusado na outra é sessão do titular errado protocolando.
    conta: (process.env.RPA_ONR_CONTA ?? 'principal').replace(/[^a-z0-9_-]/gi, '-').slice(0, 40),

    // Teto do handshake mTLS, em ms. Generoso de propósito: o postback do `#SignInButton` sai, o
    // Chrome escolhe o certificado pela política e o servidor valida a cadeia ICP-Brasil — e é o
    // MODAL NATIVO de escolha, quando a política não casa, que faz isso virar espera infinita.
    // Melhor estourar com mensagem própria do que devolver "portal não respondeu".
    certTimeoutMs: inteiro('RPA_ONR_CERT_TIMEOUT_MS', 45_000),
    // 🔴 MEDIDO em 2026-08-19, não suposto: a sessão do RI Digital vale **4 horas** e a janela é
    // ROLANTE — cada requisição empurra o vencimento para 4 h à frente. O `verify_token` da API do
    // PNB devolve o vencimento exato em `ridigital.expiration`, e é ele quem manda quando existe.
    //
    // A versão anterior assumia 20 min (default do ASP.NET) e re-logava a cada 14 min. Errado e
    // caro: cada login é uma chance de o portal pedir captcha, e captcha para o produto.
    //
    // Consequência prática: uma sessão aberta por humano **não precisa morrer**. Basta tocá-la
    // antes das 4 h — ver `manter()`.
    sessaoTtlMinutos: inteiro('RPA_ONR_SESSAO_TTL_MIN', 240),
    renovarAosPercentDoTtl: 80,
    // Batida de manutenção: abre uma página autenticada barata só para empurrar a janela. Bem
    // abaixo das 4 h para sobreviver a um container reiniciado ou a uma hora de fila travada.
    manterACadaMinutos: inteiro('RPA_ONR_MANTER_A_CADA_MIN', 90),
    // 🔴 O `perfil_id` que a API do PNB exige no CABEÇALHO de toda chamada (sem ele: 422 "Profile
    // not found in header"). É constante da CONTA — o perfil "Cidadão" — e não da sessão: o mesmo
    // valor apareceu no smoke pago e em todas as corridas seguintes.
    //
    // Vem de config, e não só do navegador, porque a descoberta automática depende do app terminar
    // o bootstrap em `/external-auth` — que tem reCAPTCHA invisível e pendura em headless. O
    // localStorage continua sendo consultado como plano B (ver `lerPerfil` em onr/pnb.js).
    perfilId: process.env.RPA_ONR_PERFIL_ID ?? '',

    // 🔴🔴 A TRAVA DE DINHEIRO, do lado do container. É a SEGUNDA das duas: o adapter no Laravel
    // recusa antes de chamar, e aqui recusa de novo. Duas porque uma só fica a uma linha de
    // distância de um acidente, e protocolar debita emolumento sem estorno depois do ato.
    permitirProtocolo: (process.env.RPA_ONR_PERMITIR_PROTOCOLO ?? 'false').toLowerCase() === 'true',

    // Teto por pedido, em reais. Vale mesmo com a trava liberada: se o valor lido vier acima disto,
    // o fluxo PARA em vez de pagar — é a defesa contra a origem mudar o preço ou o parser ler
    // errado. 150 porque o RJ custa R$ 122,39 de verdade (medido em 2026-08-19).
    tetoEmolumento: Number(process.env.RPA_ONR_TETO_EMOLUMENTO ?? 150),
  },

  /**
   * CNDT — emissão direta de `cndt-certidao.tst.jus.br` (TST). Contrato: docs/plataforma/rpa/cndt-tst.md
   *
   * A origem é GRATUITA — não há emolumento. A trava aqui é de ATO: dirigir robô num sistema de
   * tribunal + o gasto de OCR nosso. Espelha a do TJMG.
   *
   * 🔴 EGRESS MEDIDO 2026-09-01: o container alcança `cndt-certidao.tst.jus.br` DIRETO (HTTP 200,
   * form presente, GET /api ok) do IP alemão. Proxy BR não é necessário para a CNDT. Se
   * `RPA_PROXY_ATIVO=true` globalmente (para JUCER/gov.br), a CNDT também sai por ele — inofensivo.
   */
  cndt: {
    // 🔴🔴 TRAVA DE ATO. Com `false`, `abrirDesafio` monta tudo e `emitir` recusa antes de clicar —
    // o parser se desenvolve contra a origem real sem emitir. Ligar é decisão do Felipe, uma vez
    // por vez.
    permitirEmissao: (process.env.RPA_CNDT_PERMITIR_EMISSAO ?? 'false').toLowerCase() === 'true',
    // Quanto uma sessão fica de pé entre `abrirDesafio` e `emitir` (o intervalo do OCR no Laravel).
    // A aba segue ABERTA (tokenDesafio + JSESSIONID + INSTANCIA + ViewState morrem com ela), mas
    // NÃO segura a fila. Passado o teto, o varredor fecha e ninguém emitiu.
    sessaoTetoMs: inteiro('RPA_CNDT_SESSAO_TETO_MS', 3 * 60_000),
    // Quantas sessões de desafio podem ficar penduradas ao mesmo tempo. Sobe junto com a lane:
    // com `concorrencia` execuções em voo, outras tantas podem estar esperando o OCR do Laravel.
    sessoesMax: inteiro('RPA_CNDT_SESSOES_MAX', 5),

    // 🔴 LANE de concorrência PRÓPRIA da CNDT (fila.js). A CNDT é a única origem stateless por
    // request — contexto isolado, sem sessão compartilhada, portal público sem login — então roda
    // em paralelo consigo mesma sem atropelo, FORA do semáforo serial que protege ONR/TJMG/JUCER.
    // É o gargalo quando a CNDT for vendida por API: serial = ~1 emissão em voo (~13 s) disputada
    // com todos os outros alvos. Default 2 é o passo medido a partir da máquina atual (1 g de cap,
    // ~400 MB de Chromium morno). Subir exige medir o RSS sob carga.
    concorrencia: inteiro('RPA_CNDT_CONCORRENCIA', 2),

    // Teto de RSS do processo (MB) acima do qual a 2ª+ execução SIMULTÂNEA da lane espera a
    // anterior sair, em vez de arriscar o OOM killer dentro do cap de 1 g. Melhor-esforço — o
    // cgroup + swap é o backstop; isto é o aviso e a degradação suave para serial.
    rssTetoMb: inteiro('RPA_CNDT_RSS_TETO_MB', 820),
  },

  /**
   * PJe — consulta pública processual por CPF/CNPJ da parte. Contrato e medições:
   * docs/plataforma/rpa/pje-consulta-publica.md
   *
   * 🔴 **NÃO tem trava de ato, e é de propósito.** ONR, TJMG e CNDT têm porque PROTOCOLAM: criam
   * solicitação real, gastam emolumento ou põem servidor público a trabalhar. Aqui é LEITURA de
   * uma tela pública — a mesma natureza do e-SAJ direto, que também não tem trava. Inventar uma
   * só faria a fonte nascer desligada sem nada a proteger.
   *
   * 🔴 **Por que passa pelo container e não por HTTP**, ao contrário do e-SAJ: o botão de busca faz
   * `A4J.AJAX.Submit` SEM `reRender`, então o RichFaces devolve só o painel de mensagens e a tabela
   * de resultados nunca volta. Pior, um POST sem `AJAXREQUEST` renderiza a listagem PADRÃO (18,5
   * milhões de linhas no TJMG) — parece filtro ignorado, e é a ação de busca que não rodou.
   *
   * ⚠️ **Captcha DESLIGADO no TJMG** (`if (false) { grecaptcha... }`, sem `data-sitekey`), medido em
   * 2026-09-02. O módulo confere por tribunal e recusa com CAPTCHA_VISIVEL se algum ligar — vender
   * como R$ 0,00 o que passou a custar CapSolver seria mentira de preço.
   */
  pje: {
    /*
     * Portais MEDIDOS em 2026-09-02, via proxy BR: `documentoParte` e `searchProcessos` presentes
     * na tela. Só entra tribunal com smoke próprio — host configurado sem medição é exatamente
     * como se vende cobertura falsa.
     *
     * ⛔ FORA, com motivo: TJPI/TJAP/TJRN/TJDFT `404` · TJPA `200` de 1,6 KB e TJES `300` (redirect)
     * · TJPB `429` rate-limit (REMEDIR, pode entrar) · TJMT `200` de 60 KB sem `documentoParte`
     * (layout diferente) · TJPR é Projudi · TJSP/TJRJ/TJRS/TJSC/TJGO/TJMS/TJAL/TJSE/TJRO/TJTO
     * rodam e-SAJ, eproc ou Projudi.
     *
     * ⚠️ Os 24 TRTs NÃO estão aqui: responderam `202`/`403`/`405` ou `200` com ~1,8 KB (casca de
     * SPA) em `pje.trtN.jus.br/consultaprocessual/…`. A Justiça do Trabalho migrou de tela.
     */
    /*
     * 🔴 SÓ ENTRA TRIBUNAL COM SMOKE POSITIVO — e "o campo existe no HTML" NÃO é smoke.
     *
     * Em 2026-09-02 os 8 portais abaixo tinham `documentoParte` e `searchProcessos` na tela, e
     * isso me fez contar 8 tribunais. Ao rodar a busca de verdade nos 8, sobraram DOIS: o estado
     * do reCAPTCHA varia por tribunal e não se lê na presença dos campos.
     *
     * ✅ PROVADOS (busca real por CNPJ, 30 processos cada, captcha desligado):
     */
    /*
     * 🔴 SÓ ENTRA TRIBUNAL COM SMOKE POSITIVO — "o campo existe no HTML" NÃO é smoke.
     *
     * Dos 8 portais que tinham `documentoParte` e `searchProcessos` na tela, CINCO passaram na
     * busca real (30 processos cada, réu nacional). Os três que ficaram fora estão logo abaixo,
     * com o motivo medido.
     */
    portais: {
      tjmg: process.env.RPA_PJE_TJMG_URL ?? 'https://pje.tjmg.jus.br/pje/ConsultaPublica/listView.seam',
      tjma: process.env.RPA_PJE_TJMA_URL ?? 'https://pje.tjma.jus.br/pje/ConsultaPublica/listView.seam',
      // ⚠️ Pernambuco usa `/1g/`, não `/pje/`. E fica atrás de um balanceador com nós DESIGUAIS:
      // ~1 em 3 respostas vem sem o formulário. O módulo recarrega uma vez antes de desistir.
      tjpe: process.env.RPA_PJE_TJPE_URL ?? 'https://pje.tjpe.jus.br/1g/ConsultaPublica/listView.seam',
      // 🔴 O maior ganho da família: a 1ª Região cobre 13 estados MAIS o Distrito Federal.
      // ⚠️ Busca lenta (~25 s) — é o que forçou `esperaResultadoMs` de 20 s para 45 s.
      trf1: process.env.RPA_PJE_TRF1_URL ?? 'https://pje1g.trf1.jus.br/pje/ConsultaPublica/listView.seam',
      trf6: process.env.RPA_PJE_TRF6_URL ?? 'https://pje1g.trf6.jus.br/pje/ConsultaPublica/listView.seam',
    },

    /*
     * ⛔ FORA, com o motivo MEDIDO na busca real de 2026-09-02.
     *
     *  - `tjba` → o portal responde e tem o formulário, mas NÃO devolve resultado: zero para
     *    Bradesco, Banco do Brasil e Telefônica, e zero até para o nome "MARIA". Um estado inteiro
     *    sem processo de banco é impossível — a busca não está sendo aplicada. Entra quando alguém
     *    descobrir o que falta (campo obrigatório escondido?). Enquanto isso ficaria devolvendo
     *    "nada consta" falso, que é o pior defeito possível deste produto.
     *  - `tjrr` → serve uma tela SEM o formulário (60 KB, outro layout). Remedir.
     *  - `trf5` → redireciona para `/pjeconsulta/`, outra aplicação, sem formulário. Remedir.
     */
    portaisPendentes: {
      naoDevolveResultado: ['tjba'],
      remedir: ['tjrr', 'trf5'],
    },



    /*
     * ⛔ FORA, com o motivo MEDIDO na busca real de 2026-09-02. Não é lista morta: é o que precisa
     * acontecer para cada um entrar.
     *
     * **reCAPTCHA LIGADO** (`CAPTCHA_VISIVEL`) — entram quando o provider passar a resolver com
     * CapSolver (`resolverRecaptchaV2`), a ~R$ 0,01 por consulta, como no eproc do TJSP. Deixam de
     * ser R$ 0,00, então a decisão é de PREÇO, não técnica:
     *   tjba → https://pje.tjba.jus.br/pje/ConsultaPublica/listView.seam
     *   trf1 → https://pje1g.trf1.jus.br/pje/ConsultaPublica/listView.seam   (13 estados + DF)
     *   trf6 → https://pje1g.trf6.jus.br/pje/ConsultaPublica/listView.seam
     *
     * **`executarReCaptcha()` ausente** (`FORMA_INESPERADA`) — versão de PJe diferente; exige ler a
     * tela e medir de novo antes de prometer cobertura:
     *   tjrr → https://pje.tjrr.jus.br/pje/ConsultaPublica/listView.seam
     *   trf5 → https://pje1g.trf5.jus.br/pje/ConsultaPublica/listView.seam
     *
     * **Responde, mas sem smoke POSITIVO** — devolveu `VAZIO` para um réu nacional (Telefônica),
     * o que é suspeito: pode ser acervo mesmo, pode ser filtro que não pegou. Entra quando alguém
     * confirmar com uma parte sabidamente presente no acervo:
     *   tjpe → https://pje.tjpe.jus.br/1g/ConsultaPublica/listView.seam   (⚠️ caminho é `/1g/`)
     */
    portaisPendentes: {
      captcha: ['tjba', 'trf1', 'trf6'],
      remedir: ['tjrr', 'trf5'],
      semSmokePositivo: ['tjpe'],
    },


    /*
     * Quanto esperar o RichFaces trocar a tabela depois do clique. Não há evento observável de fim:
     * o A4J troca o DOM em silêncio, então o módulo faz espera ATIVA pela tabela (ver `consulta.js`)
     * e usa este valor como teto, não como sleep fixo — busca rápida devolve em ~9 s.
     *
     * 🔴 45 s e não 20 s: com 20 s o TRF1 dava TIMEOUT, e não era o portal — a busca dele leva
     * ~25 s (13 estados de acervo) e devolve 30 processos normalmente. Teto curto declara morto
     * um tribunal que funciona, que é o mesmo defeito de vender cobertura que não existe, ao
     * contrário.
     */
    esperaResultadoMs: inteiro('RPA_PJE_ESPERA_RESULTADO_MS', 45_000),

    /*
     * Teto de FICHAS abertas por varredura de documento.
     *
     * 🔴 Uma parte grande devolve centenas de processos. Sem teto, uma varredura viraria centenas
     * de navegações num servidor público gratuito — e é assim que se perde a porta. Espelha o
     * `ESAJ_MAX_FICHAS`, pelo mesmo motivo e com o mesmo número.
     */
    maxFichas: inteiro('RPA_PJE_MAX_FICHAS', 25),

    /*
     * Teto de PÁGINAS do Datascroller por tabela da ficha (partes e movimentos).
     *
     * A ficha medida tinha 3 páginas de polo passivo; um processo antigo pode ter dezenas. Parar
     * na primeira entrega ficha truncada — o defeito que o `cposg` do TJSP 2º grau já teve —, e não
     * ter teto é como se perde a porta.
     */
    maxPaginasTabela: inteiro('RPA_PJE_MAX_PAGINAS_TABELA', 20),

    // Pausa entre navegações, em milissegundos. Educação com origem pública gratuita — é o que
    // mantém a porta aberta. Mesmo valor do e-SAJ.
    pausaMs: inteiro('RPA_PJE_PAUSA_MS', 350),
  },

  tjmg: {
    // 🔴 QUEM ASSINA O PEDIDO PERANTE O TRIBUNAL. Decisão de produto de 2026-08-27, registrada no
    // §7 de docs/verticais/advocacia/certidao-tjmg-rupe.md: a OficialData assina, com teto e
    // trilha. Não é dado do alvo e nunca vem do corpo da requisição — vem daqui, para que trocar o
    // solicitante (se o TJMG passar a qualificar quem pede) seja CONFIGURAÇÃO, não reescrita.
    //
    // O e-mail tem de ser a caixa que o `certidoes:ler-inbox` do Laravel lê: é para lá que vão o
    // código de verificação e o aviso de liberação.
    solicitanteNome: process.env.RPA_TJMG_SOLICITANTE_NOME ?? '',
    solicitanteCpf: (process.env.RPA_TJMG_SOLICITANTE_CPF ?? '').replace(/\D/g, ''),
    solicitanteEmail: process.env.RPA_TJMG_SOLICITANTE_EMAIL ?? '',

    // 🔴🔴 A TRAVA, do lado do container — mesma forma da trava do ONR e pelo mesmo motivo, ainda
    // que aqui não haja emolumento: protocolar cria uma SOLICITAÇÃO REAL num tribunal, assinada em
    // nome de uma pessoa nossa, e põe um servidor público a trabalhar. Não tem desfazer.
    //
    // Com a trava em `false`, `iniciar` monta e valida a tela inteira e PARA antes de disparar o
    // código — dá para desenvolver o parser e conferir seletor sem tocar no tribunal.
    permitirProtocolo: (process.env.RPA_TJMG_PERMITIR_PROTOCOLO ?? 'false').toLowerCase() === 'true',

    // Quanto uma sessão de criação fica de pé esperando o código do e-mail chegar. A aba segue
    // ABERTA nesse intervalo (o `jsessionid` e o `ViewState` morrem com ela), mas NÃO segura a fila:
    // `iniciar` e `confirmar` são duas entradas separadas. Passado o teto, a aba é fechada por um
    // varredor e o pedido não chega a existir — ninguém é cobrado.
    sessaoTetoMs: inteiro('RPA_TJMG_SESSAO_TETO_MS', 5 * 60_000),

    // Quantas abas de criação podem ficar penduradas ao mesmo tempo. Baixo de propósito: cada uma é
    // um contexto de chromium vivo dentro de 1 g de VPS.
    sessoesMax: inteiro('RPA_TJMG_SESSOES_MAX', 3),
  },
};

export const contaId = (login) => {
  // O identificador da conta nunca é o e-mail: ele vira nome de arquivo, chave de log e chave de
  // mutex, e nenhum dos três precisa carregar credencial.
  let h = 0;
  for (let i = 0; i < login.length; i += 1) {
    h = (Math.imul(31, h) + login.charCodeAt(i)) | 0;
  }
  return `conta-${(h >>> 0).toString(16).padStart(8, '0')}`;
};

/**
 * Identidade da conta ONR corrente — **a única fonte**, e é por isso que ela existe.
 *
 * Até 2026-09-12 esta linha estava copiada em cinco lugares (`login.js` ×3, `pnb.js`, `servidor.js`)
 * na forma `contaId(config.onr.login)`. Com uma conta só isso era repetição inofensiva; com duas
 * vira defeito silencioso: o lugar que não for atualizado carrega o jar da conta ERRADA, e o
 * sintoma é um pedido pago saindo do saldo de outro titular.
 *
 * No modo `certificado` não há e-mail para derivar hash — a identidade vem do rótulo da conta, o
 * mesmo que o Laravel usa para reservar saldo.
 */
export const contaOnr = () => {
  if (config.onr.modo === 'certificado') return `cert-${config.onr.conta}`;

  return config.onr.login === '' ? 'sem-credencial' : contaId(config.onr.login);
};

/** A credencial do modo corrente chegou ao container? Diz o que falta, sem revelar valor. */
export const credencialOnr = () => {
  if (config.onr.modo === 'certificado') {
    return {
      modo: 'certificado',
      pronta: config.certificado.pfx !== '',
      falta: config.certificado.pfx === '' ? 'RPA_A1_PFX' : null,
    };
  }

  const falta = [];
  if (config.onr.login === '') falta.push('CONSULTAS_REGISTRADORES_LOGIN');
  if (config.onr.senha === '') falta.push('CONSULTAS_REGISTRADORES_SENHA');

  return { modo: 'senha', pronta: falta.length === 0, falta: falta.length > 0 ? falta.join(', ') : null };
};
