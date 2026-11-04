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
   * docs/provedores/jucer/junta-comercial-ro.md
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

  tjrj: {
    portal: process.env.RPA_TJRJ_PORTAL ?? 'https://www3.tjrj.jus.br/CJE',
    // 🔴 Trava de ATO. O CJE é gratuito, mas `POST /validaresumo` protocola requerimento REAL em
    // nome do requerente, e a origem tem teto de 10 por dia por requerente — pedido disparado por
    // acidente queima cota de alguém.
    permitirProtocolo: booleano('RPA_TJRJ_PERMITIR_PROTOCOLO', false),
  },

  tjpa: {
    portal: process.env.RPA_TJPA_PORTAL ?? 'https://portal-certidao.tjpa.jus.br',
    // Trava de ATO, como a do TJMG e a da JUCER. A certidão do TJPA é GRATUITA na origem — a
    // gratuidade está escrita no próprio documento —, mas continua sendo pedido real em nome de
    // alguém, e pedido real não se dispara por acidente de configuração.
    permitirEmissao: booleano('RPA_TJPA_PERMITIR_EMISSAO', false),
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
   * CNDT — emissão direta de `cndt-certidao.tst.jus.br` (TST). Contrato: docs/provedores/tst/cndt-tst.md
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
   * DUC — Prefeitura de SP, bloco imobiliário. Contrato e decisões:
   * docs/superpowers/specs/2026-09-14-duc-imobiliario-design.md
   *
   * A sessão entra por CERTIFICADO no gov.br (mTLS), como o JUCER — mas sem o desafio de
   * hCaptcha: o portal delega a autenticação inteira ao gov.br/Login Único, e os hosts dele já
   * estão na política `AutoSelectCertificateForUrls` da imagem (Dockerfile).
   */
  duc: {
    conta: (process.env.RPA_DUC_CONTA ?? 'principal').replace(/[^a-z0-9_-]/gi, '-').slice(0, 40),
    sessaoTtlMinutos: inteiro('RPA_DUC_SESSAO_TTL_MIN', 120),
    manterACadaMinutos: inteiro('RPA_DUC_MANTER_A_CADA_MIN', 45),
    certTimeoutMs: inteiro('RPA_DUC_CERT_TIMEOUT_MS', 45_000),
    // 🔴 Freio de ritmo: o WAF da Prodam-SP dispara por CADÊNCIA (medido 2026-09-14, ~6 logins em
    // 20 min). E não há saída por proxy — `.gov.br` é categoria restrita no mercado inteiro.
    // 20 s entre idas ao portal e 8 logins/dia; com jar de 2 h, 8 sobra para um dia de trabalho.
    espacoMinimoMs: inteiro('RPA_DUC_ESPACO_MINIMO_MS', 20_000),
    tetoLoginsDia: inteiro('RPA_DUC_TETO_LOGINS_DIA', 8),
    // 🔴 A TRAVA. Emitir cria documento com fé pública em nome da F D D, e a TAXA é DESCONHECIDA
    // (nenhuma tela mostrou cobrança, mas ninguém emitiu). Mesmo desenho de RPA_TJMG_PERMITIR_PROTOCOLO.
    permitirEmissao: (process.env.RPA_DUC_PERMITIR_EMISSAO ?? 'false').toLowerCase() === 'true',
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
