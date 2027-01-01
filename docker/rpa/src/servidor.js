import { createServer } from 'node:http';
import { timingSafeEqual } from 'node:crypto';

import { capturar } from './captura.js';
import { buscarNoPortal, imprimirPortal } from './portal-transparencia.js';
import { pedirCertidao as pedirCertidaoMpsp } from './mpsp/certidao.js';
import { pedirCertidao as pedirCertidaoCjf } from './cjf/certidao.js';
import { pedirCertidao as pedirCertidaoMpf } from './mpf/certidao.js';
import { encerrarSessao as encerrarSessaoSpIptu, pedirCertidao as pedirCertidaoSpIptu, responderCaptcha as responderCaptchaSpIptu, sessoesSpIptuEstado, varrerSessoesSpIptu } from './sp-iptu/certidao.js';
import { pedirCertidao as pedirCertidaoAp } from './sefaz-ap/certidao.mjs';
import { servicoPe } from './sefaz-pe/servico.mjs';
import { servicoSp } from './sefaz-sp/servico.mjs';
import { consultarCadastroPf } from './cadastro-pf/consulta.js';
import { consultarCrf } from './crf-fgts/consulta.js';
import { prepararCertificado } from './certificado.js';
import { emitirCndFederal } from './cnd-federal/emissao.js';
import {
  abrirSessaoJucer,
  desafioSessaoJucer,
  descartarSessaoJucer,
  entrarSessaoJucer,
  recarregarDesafioSessaoJucer,
  responderDesafioSessaoJucer,
  sessoesJucerEstado,
  varrerSessoesJucer,
} from './jucer/login.js';
import { empresasDoSocio, responderCaptchaBusca, sessoesJucespEstado, varrerSessoesJucesp } from './jucesp/busca.js';
import {
  abrirSessaoTjpa,
  descartarSessaoTjpa,
  desafioSessaoTjpa,
  emitirSessaoTjpa,
  pesquisarSessaoTjpa,
  responderDesafioSessaoTjpa,
  sessoesTjpaEstado,
  varrerSessoesTjpa,
} from './tjpa/certidao.js';
import { rotaProcessosTjpa } from './tjpa/processos.js';
import {
  abrirSessaoTjrj,
  descartarSessaoTjrj,
  desafioSessaoTjrj,
  protocolarSessaoTjrj,
  responderDesafioSessaoTjrj,
  sessoesTjrjEstado,
  varrerSessoesTjrj,
} from './tjrj/certidao.js';

import { comChromeHonesto } from './navegador-honesto.js';
import { garantirProxyLocal } from './proxy-local.js';
import { debitosImovel as ducDebitosImovel, imovelNaCentral as ducImovelNaCentral } from './duc/imovel.js';
import { contaDuc, garantirSessao as ducGarantirSessao, manterSessao as ducManterSessao, situacaoSessao as ducSituacaoSessao } from './duc/login.js';
import { config, contaOnr, credencialOnr, seletores } from './config.js';
import { CODIGO, ESTADO, FalhaRpa, comoFalha } from './erros.js';
import { emFila, filaEstado } from './fila.js';
import { log } from './log.js';
import { abrirContextoSolto, comPagina, fecharNavegador, navegadorEstado, reciclarSeOcioso } from './navegador.js';
import { canario } from './onr/canario.js';
import {
  api,
  cobertura,
  cobrancaSipe,
  comprovanteOficial,
  criarPedidoComCobranca,
  cunharSessao,
  listagem,
  pagarPendente,
  pesquisa,
  resultado,
  saldo,
  sondarStatus,
} from './onr/pnb.js';
import { conferirSessao, garantirSessao, importarSessao, manterSessao, situacaoSessao } from './onr/login.js';
import { importarSessao as eprocImportarSessao, manterSessao as eprocManterSessao, protocolar as eprocProtocolar } from './tjsp-eproc/login.js';
import {
  confirmarSolicitacao,
  consultarAndamento,
  iniciarSolicitacao,
  sessoesTjmgEstado,
  varrerSessoesTjmg,
} from './tjmg/certidao.js';

/**
 * Servidor do container `oficialdata-rpa`.
 *
 * Só existe uma porta de entrada e ela é interna: o serviço não é publicado no traefik, fala apenas
 * pela rede `postgres-internal`, e ainda assim exige token. Rede interna é topologia, não
 * autenticação — e quem chama aqui dirige um browser logado numa conta com saldo pré-pago.
 *
 * O que ele NÃO faz na F1: nenhum pedido, nenhuma pesquisa, nenhuma cobrança. Fundação só.
 */
const tokenConfere = (recebido) => {
  const esperado = config.token;
  if (esperado === '' || typeof recebido !== 'string') return false;

  const a = Buffer.from(recebido);
  const b = Buffer.from(esperado);
  // Comprimento diferente já é falha — `timingSafeEqual` exige buffers do mesmo tamanho.
  return a.length === b.length && timingSafeEqual(a, b);
};

const responder = (res, status, corpo) => {
  const json = JSON.stringify(corpo);
  res.writeHead(status, {
    'content-type': 'application/json; charset=utf-8',
    'content-length': Buffer.byteLength(json),
  });
  res.end(json);
};

const lerCorpo = (req) =>
  new Promise((resolve, reject) => {
    const partes = [];
    let bytes = 0;
    req.on('data', (p) => {
      bytes += p.length;
      if (bytes > 64 * 1024) {
        reject(new Error('corpo grande demais'));
        req.destroy();
        return;
      }
      partes.push(p);
    });
    req.on('end', () => {
      const bruto = Buffer.concat(partes).toString('utf8');
      if (bruto.trim() === '') return resolve({});
      try {
        resolve(JSON.parse(bruto));
      } catch {
        reject(new Error('corpo não é JSON'));
      }
    });
    req.on('error', reject);
  });

// A identidade da conta ONR mora em `config.js` (`contaOnr`) desde 2026-09-12: eram cinco cópias
// da mesma linha, e com DUAS contas no ar a cópia esquecida carrega o jar do titular errado.

/**
 * DUC roda no Chrome HONESTO (`navegador-honesto.js`), não no compartilhado.
 *
 * 🔴 Medido em 2026-10-05 e 2026-10-06 com o navegador de `navegador.js`: o login por certificado
 * passa, mas a PRIMEIRA página de dado com sessão (`frm014`, pelo link direto e pelo formulário da
 * Home) volta `ERR_EMPTY_RESPONSE`, a sessão morre e o login seguinte cai no desafio de imagem do
 * F5 da Prodam-SP. Cadência descartada (20 s entre idas, 2 logins no dia). É o padrão do bot
 * defense que o Chrome honesto já venceu no hCaptcha da Receita e no Turnstile do MPF.
 *
 * O e-CNPJ continua valendo: o banco NSS é o de `$HOME/.pki/nssdb` (independe do perfil) e a
 * política `AutoSelectCertificateForUrls` é do sistema. O proxy entra pela ponte local.
 */
const comChromeDuc = async (tarefa) => {
  const ponte = await garantirProxyLocal().catch(() => null);
  const args = ponte ? [`--proxy-server=${ponte}`, '--proxy-bypass-list=<-loopback>'] : [];
  return comChromeHonesto('duc', (page) => tarefa(page), args);
};

const rotas = {
  'GET /saude': async () => ({
    ok: true,
    versaoSeletores: seletores.versao,
    seletoresMedidosEm: seletores.medidoEm,
    navegador: navegadorEstado(),
    fila: filaEstado(),
    tjmg: {
      solicitanteConfigurado:
        config.tjmg.solicitanteNome !== '' && config.tjmg.solicitanteCpf !== '' && config.tjmg.solicitanteEmail !== '',
      permitirProtocolo: config.tjmg.permitirProtocolo,
      sessoes: sessoesTjmgEstado(),
    },
    jucesp: {
      sessoes: sessoesJucespEstado(),
    },
    spIptu: {
      sessoes: sessoesSpIptuEstado(),
    },
    jucer: {
      permitirProtocolo: config.jucer.permitirProtocolo,
      sessoes: sessoesJucerEstado(),
    },
    tjpa: sessoesTjpaEstado(),
    tjrj: sessoesTjrjEstado(),
    credencial: {
      // `modo` é o que responde "qual conta está no ar": `senha` = a pessoal com saldo,
      // `certificado` = a PJ da OficialData. Ver docs/provedores/onr/onr-ridigital.md §2.6.
      modo: config.onr.modo,
      conta: contaOnr(),
      pronta: credencialOnr().pronta,
      falta: credencialOnr().falta,
      login: config.onr.login !== '',
      senha: config.onr.senha !== '',
      // O tamanho é reportado porque é diagnóstico. O valor, nunca.
      tamanhoSenha: config.onr.senha.length,
      // `maxlength` do campo é restrição de DIGITAÇÃO. O RPA preenche por atribuição, então a
      // senha vai inteira mesmo quando é maior — ver `preencher()` em src/onr/login.js.
      maxlengthCampoMedido: seletores.alvos.onr.login.senha.maxlength,
      maiorQueOCampo: config.onr.senha.length > seletores.alvos.onr.login.senha.maxlength,
    },
  }),

  // Print da tela de origem que não emite documento. NÃO é ONR e NÃO navega em portal nenhum:
  // renderiza HTML que o Laravel já arquivou (ver src/captura.js). Fica na fila `captura`, própria,
  // para não esperar atrás de um pedido de cartório que leva minutos — e para não competir com ele
  // dentro do teto de 1 g do container, já que a fila serializa cada chave.
  'POST /captura': async (corpo) => emFila('captura', 'captura', () => capturar(corpo)),

  // Print da página do Portal da Transparência (CGU). NAVEGA na origem, ao contrário do `/captura`
  // acima — é a diferença entre fotografar bytes que já temos e trazer a página que o órgão monta.
  // Fila `captura` de propósito: é trabalho curto de navegador e não pode esperar atrás de um
  // pedido de cartório que leva minutos.
  'POST /portal/imprimir': async (corpo) => emFila('captura', 'portal-imprimir', () => imprimirPortal(corpo)),

  // Lê o endpoint de resultados do portal DE DENTRO da página. Existe porque o AWS WAF olha a
  // impressão digital do cliente além do cookie: com o MESMO token, `curl` leva `405` e o
  // navegador leva `200` (medido 2026-09-05). Devolve o corpo cru — quem casa com o alvo é o
  // Laravel, e o contêiner não conhece CPF de ninguém.
  'POST /portal/buscar': async (corpo) => emFila('captura', 'portal-buscar', () => buscarNoPortal(corpo)),

  // JUCESP — empresas em que o documento consta como SÓCIO (busca reversa), lida do portal com o
  // nosso certificado A1. Gêmea GRATUITA da `jucesp_nire_socio` paga.
  //
  // 🔴 São DUAS rotas porque o captcha é de IMAGEM e quem o resolve é o Laravel (é lá que mora a
  // chave do CapSolver). O `guid` do desafio morre com a aba, então a primeira rota devolve
  // `CAPTCHA_PENDENTE` e DEIXA A ABA VIVA; a segunda responde na MESMA aba e colhe a relação.
  // Fila própria: é navegação curta e não pode esperar atrás de um pedido de cartório de minutos.
  'POST /jucesp/socio-empresas': async (corpo) =>
    emFila('jucesp', 'jucesp-socio-empresas', () => empresasDoSocio(corpo, abrirContextoSolto)),

  'POST /jucesp/socio-empresas/captcha': async (corpo) =>
    emFila('jucesp', 'jucesp-socio-captcha', () => responderCaptchaBusca(corpo)),

  // Certidão do MPSP (cível/criminal), sem login. Fila `captura` pelo mesmo motivo das duas acima:
  // é trabalho curto de navegador e não pode esperar atrás de um pedido de cartório de minutos.
  // O token do reCAPTCHA vem PRONTO no corpo — quem resolve é a corrida de solvers do Laravel.
  'POST /mpsp/certidao': async (corpo) => emFila('captura', 'mpsp-certidao', () => pedirCertidaoMpsp(corpo)),

  // Certidão Unificada da Justiça Federal (CJF), cível/criminal, sem login e sem captcha pago.
  // Fila `captura`: navegação curta (10–30 s medidos), não pode esperar atrás de cartório. O POST
  // sai de DENTRO da página porque o F5 da borda recusa o mesmo POST feito por HTTP puro.
  'POST /cjf/certidao': async (corpo) => emFila('captura', 'cjf-certidao', () => pedirCertidaoCjf(corpo)),
  // Certidão Negativa do MPF, PF e PJ. Fila PRÓPRIA: cada pedido sobe um Chrome honesto só dele
  // (o compartilhado, com stealth, não ganha o token do Turnstile) — serial para nunca haver dois.
  'POST /mpf/certidao': async (corpo) => emFila('mpf', 'mpf-certidao', () => pedirCertidaoMpf(corpo)),
  // Certidão de IPTU de SP (formulário anônimo do DUC). Duas rotas, como a JUCESP: a aba fica VIVA
  // entre os captchas de imagem (o do formulário e o desafio da F5), que o Laravel resolve. Fila
  // própria e uma sessão por vez: a F5 da Prodam pune insistência.
  'POST /sp-iptu/certidao': async (corpo) => emFila('sp-iptu', 'sp-iptu-certidao', () => pedirCertidaoSpIptu(corpo)),
  'POST /sp-iptu/certidao/captcha': async (corpo) => emFila('sp-iptu', 'sp-iptu-captcha', () => responderCaptchaSpIptu(corpo)),
  // Fora da fila de propósito: só fecha a aba que o Laravel abandonou. Esperar atrás de um pedido
  // de cartório manteria a única vaga de SP ocupada por minutos.
  'POST /sp-iptu/certidao/encerrar': async (corpo) => encerrarSessaoSpIptu(corpo),
  'POST /sefaz-ap/certidao': async (corpo) => emFila('sefaz-ap', 'sefaz-ap-certidao', () => pedirCertidaoAp(corpo)),
  // PE: só a operação administrativa preparar inicia conexão consentida. Consulta não reloga.
  'POST /sefaz-pe/preparar': async () => servicoPe.preparar(),
  'GET /sefaz-pe/estado': async () => servicoPe.estado(),
  'POST /sefaz-pe/certidao': async (corpo) => emFila('sefaz-pe', 'sefaz-pe-certidao', () => servicoPe.consultar(corpo)),
  // SP: perfil exclusivo já iniciado; consulta não conecta nem reloga automaticamente.
  'POST /sefaz-sp/preparar': async () => servicoSp.preparar(),
  'GET /sefaz-sp/estado': async () => servicoSp.estado(),
  'POST /sefaz-sp/certidao': async (corpo) => emFila('sefaz-sp', 'sefaz-sp-certidao', () => servicoSp.consultar(corpo)),

  // CRF FGTS direto na CAIXA. Fila PRÓPRIA: cada consulta sobe um Chrome honesto só dela, saindo pelo
  // proxy ISP da rota (`RPA_CRF_PROXY_*`) — o Azion da CAIXA recusa o IP do contêiner. Serial de
  // propósito: um IP estático compartilhado com rajada é o jeito mais rápido de queimá-lo na
  // ShieldSquare. 10–18 s medidos por consulta.
  'POST /crf-fgts/consultar': async (corpo) => emFila('crf-fgts', 'crf-fgts-consultar', () => consultarCrf(corpo)),
  'POST /cadastro-pf/consultar': async (corpo) => emFila('cadastro-pf', 'cadastro-pf-consultar', () => consultarCadastroPf(corpo)),

  // Login gov.br exclusivamente humano; manutenção HTTP com trava própria por tribunal.
  'POST /tjsp-eproc/sessao/importar': async (corpo) => eprocImportarSessao(corpo),
  'POST /tjsp-eproc/sessao/manter': async (corpo) => eprocManterSessao(corpo),
  // Ato jurídico em nome do consultado — protocolar() nunca inventa veredito de sucesso/erro, ver
  // docblock em tjsp-eproc/login.js. Quem chama decide o que fazer com a resposta crua.
  'POST /tjsp-eproc/protocolar': async (corpo) => eprocProtocolar(corpo),

  'GET /onr/sessao': async () => ({ estado: ESTADO.SUCESSO, sessao: await situacaoSessao() }),

  'POST /onr/sessao': async (corpo) => {
    const conta = contaOnr();
    return emFila(conta, 'sessao', () =>
      comPagina(async (page) => {
        const r = await garantirSessao(page, { forcar: Boolean(corpo.forcar) });
        return r;
      }),
    );
  },

  'POST /onr/sessao/conferir': async () => {
    const conta = contaOnr();
    return emFila(conta, 'sessao-conferir', () =>
      comPagina(async (page) => {
        const check = await conferirSessao(page);
        return { estado: check.autenticado ? ESTADO.SUCESSO : ESTADO.FALHA, ...check };
      }),
    );
  },

  // Importa a sessão que um humano abriu num navegador de verdade (gov.br, certificado, IDRC…).
  // É o único caminho para PROTOCOLAR hoje: com e-mail+senha o backend do PNB não concede permissão
  // de criar pesquisa — medido em 2026-08-19 no `get_user_permissions`.
  'POST /onr/sessao/importar': async (corpo) => {
    const cabecalho = String(corpo.cookie ?? '').trim();
    if (cabecalho === '') {
      throw new FalhaRpa(CODIGO.CREDENCIAL_AUSENTE, 'informe o cabeçalho `Cookie` em `cookie`');
    }

    const conta = contaOnr();
    return emFila(conta, 'sessao-importar', () => comPagina((page) => importarSessao(page, cabecalho)));
  },

  // Empurra a janela de 4 h sem gastar login. Barato, e é o que faz uma sessão aberta por humano
  // durar indefinidamente em vez de morrer no fim da tarde.
  'POST /onr/sessao/manter': async () => {
    const conta = contaOnr();
    return emFila(conta, 'sessao-manter', () => comPagina((page) => manterSessao(page)));
  },

  // Leitura da API do PNB — grátis (não protocola, não cobra). Prova o caminho token->API que a
  // F2 inteira usa: cunha o token do handoff e chama a API direto, sem dirigir o wizard.
  'POST /onr/pnb/saldo': async () => {
    const conta = contaOnr();
    return emFila(conta, 'pnb-saldo', () =>
      comPagina(async (page) => {
        const sessao = await cunharSessao(page);
        return { estado: ESTADO.SUCESSO, ...(await saldo(page, sessao)) };
      }),
    );
  },

  'POST /onr/pnb/listagem': async (corpo) => {
    const conta = contaOnr();
    return emFila(conta, 'pnb-listagem', () =>
      comPagina(async (page) => {
        const sessao = await cunharSessao(page);
        const hoje = new Date();
        const antes = new Date(hoje.getTime() - 90 * 86400_000);
        const iso = (d) => d.toISOString().slice(0, 10);
        return {
          estado: ESTADO.SUCESSO,
          ...(await listagem(page, sessao, {
            dataInicio: corpo.dataInicio ?? iso(antes),
            dataFim: corpo.dataFim ?? iso(hoje),
          })),
        };
      }),
    );
  },

  // Cobertura por UF (cartórios + valor da pesquisa). Grátis, e é o que a vitrine deve espelhar
  // em vez de lista escrita à mão.
  'POST /onr/pnb/cobertura': async (corpo) => {
    const conta = contaOnr();
    return emFila(conta, 'pnb-cobertura', () =>
      comPagina(async (page) => {
        const sessao = await cunharSessao(page);
        return { estado: ESTADO.SUCESSO, ...(await cobertura(page, sessao, corpo.plataformaId ?? 2)) };
      }),
    );
  },

  // Leitura crua de um endpoint do PNB. GRÁTIS e sem efeito colateral por construção: só GET, e só
  // sob `/v1/pnb/`. É a ferramenta de MEDIÇÃO — descobrir se a origem expõe o rol de cartórios de
  // uma UF, conferir a forma de um payload novo — sem precisar de um deploy por hipótese testada.
  //
  // 🔴 O método é fixo em GET de propósito: criar pedido e pagar são POST/PATCH, então nenhuma
  // chamada por aqui consegue gastar emolumento, mesmo com o caminho errado.
  'POST /onr/pnb/leitura': async (corpo) => {
    const caminho = String(corpo.caminho ?? '');
    if (!caminho.startsWith('/v1/pnb/')) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'caminho tem de começar com /v1/pnb/');
    }

    const conta = contaOnr();
    return emFila(conta, 'pnb-leitura', () =>
      comPagina(async (page) => {
        const sessao = await cunharSessao(page);
        return { estado: ESTADO.SUCESSO, caminho, corpo: await api(page, sessao, 'GET', caminho) };
      }),
    );
  },

  /**
   * Comprovante oficial: a TELA do ONR impressa em PDF, mais as leituras oficiais que a alimentam.
   *
   * Leitura pura — o pedido já foi pago, isto não protocola nem debita nada. Existe porque o PNB
   * não serve documento nenhum (ver `comprovanteOficial` em pnb.js): sem isto o cliente paga o
   * emolumento e não fica com peça para anexar a processo.
   */
  'POST /onr/pnb/comprovante': async (corpo) => {
    const slug = String(corpo.slug ?? '');
    if (slug === '') {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'slug da pesquisa é obrigatório');
    }

    const conta = contaOnr();
    return emFila(conta, 'pnb-comprovante', async () => {
      try {
        return await comPagina(async (page) => ({
          estado: ESTADO.SUCESSO,
          ...(await comprovanteOficial(page, slug, {
            forcar: Boolean(corpo.forcar),
            somenteLeituras: Boolean(corpo.somenteLeituras),
          })),
        }));
      } finally {
        // 🔴 RECICLA O CHROMIUM DEPOIS DE TODA IMPRESSÃO — medido em 2026-08-20, e custou três
        // corridas de diagnóstico.
        //
        // Esta é a única rota que navega no SPA do ONR, e o SPA deixa XHR PENDURADA para
        // `api2.onr.org.br` (é o motivo de `cunharSessao` fugir para o robots.txt). Fechar a aba e
        // o contexto não derruba essas conexões: elas ficam ocupando o pool por HOST do chromium,
        // que é do BROWSER, não do contexto. Depois de algumas corridas o limite de conexões por
        // host esgota e as chamadas seguintes — inclusive as leituras baratas de OUTRAS rotas —
        // ficam na fila atrás de sockets mortos e estouram por timeout.
        //
        // O sintoma engana: parece origem fora do ar, e some sozinho ao reiniciar o container.
        // Reciclar aqui custa ~2 s no próximo uso e devolve um pool limpo.
        await fecharNavegador('comprovante: o SPA do ONR deixa XHR pendurada e satura o pool por host');
      }
    });
  },

  /**
   * Status de uma pesquisa, sem trazer o resultado. Leitura grátis — existe para diagnóstico e
   * para provar que a sonda barata (1 item em vez de 328) responde o status no envelope.
   */
  'POST /onr/pnb/status': async (corpo) => {
    const slug = String(corpo.slug ?? '');
    if (slug === '') throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'slug é obrigatório');

    const conta = contaOnr();
    return emFila(conta, 'pnb-status', () =>
      comPagina(async (page) => {
        const sessao = await cunharSessao(page);
        const inicio = Date.now();
        const status = await sondarStatus(page, sessao, slug);

        return { estado: ESTADO.SUCESSO, slug, status, sondaMs: Date.now() - inicio };
      }),
    );
  },

  // 🔴🔴 PROTOCOLA E PAGA. Debita emolumento do saldo pré-pago, sem estorno depois do ato.
  // Roda só com `RPA_ONR_PERMITIR_PROTOCOLO=true` (conferido de novo dentro de `pesquisa`), e o
  // Laravel confere a trava dele antes de chegar aqui.
  'POST /onr/pnb/pesquisa': async (corpo) => {
    const conta = contaOnr();
    return emFila(conta, 'pnb-pesquisa', () =>
      comPagina(async (page) => ({
        estado: ESTADO.SUCESSO,
        // 🔴 O corpo chega no CONTRATO OFICIAL (`ConsultaPesquisaPrevia_v4`), não no vocabulário do
        // PNB: é o mesmo contrato que a integração por Web Service vai usar, e é justamente isso que
        // permite trocar o RPA pelo convênio sem mexer em nada acima. A tradução para os nomes da
        // API do ONR mora aqui e em `pnb.js` — só nesses dois lugares.
        ...(await pesquisa(page, {
          documento: String(corpo.CPFCNPJ ?? corpo.documento ?? '').replace(/\D/g, ''),
          nome: String(corpo.NomePessoa ?? corpo.nome ?? ''),
          ufs: [String(corpo.IDEstado ?? corpo.uf ?? '').toUpperCase()].filter((uf) => uf !== ''),
          finalidadeId: corpo.Finalidade ?? corpo.finalidadeId ?? null,
          nomeSolicitante: String(corpo.NomeRequerente ?? corpo.nomeSolicitante ?? ''),
          emailSolicitante: String(corpo.EmailRequerente ?? ''),
          documentoSolicitante: String(corpo.CPFRequerente ?? '').replace(/\D/g, ''),
          protocoloProcesso: corpo.protocoloProcesso ?? '000000',
        })),
      })),
    );
  },

  // Cria o pedido e a cobrança, e PARA antes do dinheiro. Grátis (o pedido nasce "Aguardando
  // pagamento" e vence em 5 dias). É o passo que dá ao Laravel os ids para gravar ANTES de gastar —
  // sem ele, uma falha no pagamento deixa pedido no portal que o nosso lado desconhece.
  'POST /onr/pnb/criar': async (corpo) => {
    const conta = contaOnr();
    return emFila(conta, 'pnb-criar', () =>
      comPagina(async (page) => ({
        estado: ESTADO.SUCESSO,
        ...(await criarPedidoComCobranca(page, {
          documento: String(corpo.CPFCNPJ ?? corpo.documento ?? '').replace(/\D/g, ''),
          nome: String(corpo.NomePessoa ?? corpo.nome ?? ''),
          ufs: [String(corpo.IDEstado ?? corpo.uf ?? '').toUpperCase()].filter((uf) => uf !== ''),
          finalidadeId: corpo.Finalidade ?? corpo.finalidadeId ?? null,
          nomeSolicitante: String(corpo.NomeRequerente ?? corpo.nomeSolicitante ?? ''),
          emailSolicitante: String(corpo.EmailRequerente ?? ''),
          documentoSolicitante: String(corpo.CPFRequerente ?? '').replace(/\D/g, ''),
          protocoloProcesso: corpo.protocoloProcesso ?? '000000',
        })),
      })),
    );
  },

  // Resultado de um pedido já pago. Grátis, e é a etapa 2 do motor de consultas: o poll do
  // cliente não pode depender de a mesma chamada que pagou continuar viva.
  'POST /onr/pnb/resultado': async (corpo) => {
    const conta = contaOnr();
    return emFila(conta, 'pnb-resultado', () =>
      comPagina(async (page) => {
        const sessao = await cunharSessao(page);
        const r = await resultado(page, sessao, String(corpo.slug ?? ''));

        return { estado: ESTADO.SUCESSO, status: r?.status_pesquisa ?? null, resultado: r };
      }),
    );
  },

  // Ficha da cobrança no SIPE. Grátis e read-only: responde "o dinheiro saiu?" sem depender do PNB,
  // que é o lado instável. É a chamada que a reconciliação da F3 usa antes de decidir qualquer coisa.
  'POST /onr/pnb/cobranca': async (corpo) => {
    const conta = contaOnr();
    return emFila(conta, 'pnb-cobranca', () =>
      comPagina(async (page) => {
        const sessao = await cunharSessao(page);
        return { estado: ESTADO.SUCESSO, ...(await cobrancaSipe(page, sessao, String(corpo.cobrancaId ?? ''))) };
      }),
    );
  },

  // 🔴 Paga um pedido JÁ criado (pendente). Mesma trava do `/pesquisa`. É o que a reconciliação
  // da F3 chama para resolver o "criar-sem-pagar" sem protocolar de novo.
  'POST /onr/pnb/pagar': async (corpo) => {
    const conta = contaOnr();
    return emFila(conta, 'pnb-pagar', () =>
      comPagina(async (page) => ({
        estado: ESTADO.SUCESSO,
        ...(await pagarPendente(page, {
          slug: String(corpo.slug ?? ''),
          cobrancaId: String(corpo.cobrancaId ?? corpo.cobranca_uuid ?? ''),
        })),
      })),
    );
  },

  /**
   * Certidão judicial do TJMG (RUPE) — três rotas, todas na fila `tjmg` para não disputar mutex
   * com o ONR. Contrato e decisões: docs/verticais/advocacia/certidao-tjmg-rupe.md.
   *
   * 🔴 O token do reCAPTCHA v3 vem PRONTO no corpo (`captchaToken`). Quem resolve é o Laravel, com
   * `CapSolver::resolverRecaptchaV3` — cada chamada precisa de UM token, e resolver aqui exigiria
   * um segundo CapSolver em Node. A ação assinada é `submit` (medida) e a sitekey está nos
   * seletores; token com outra ação é recusado parecendo "token inválido".
   *
   * 🔴 O SOLICITANTE nunca vem do corpo — vem do config do container. Quem assina o pedido perante
   * o tribunal é decisão de produto, não parâmetro de chamada.
   */
  'POST /tjmg/certidao/iniciar': async (corpo) => {
    const documento = String(corpo.documento ?? '').replace(/\D/g, '');
    const tipoDocumento = documento.length === 14 ? 'DOCUMENTO_CNPJ' : 'DOCUMENTO_CPF';

    if (documento.length !== 11 && documento.length !== 14) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'documento tem de ser CPF (11) ou CNPJ (14 dígitos)');
    }

    const natureza = String(corpo.natureza ?? '').toUpperCase();
    if (!['CIVEL', 'CRIMINAL'].includes(natureza)) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'natureza tem de ser CIVEL ou CRIMINAL');
    }

    const comarcaId = Number.parseInt(String(corpo.comarcaId ?? ''), 10);
    if (!Number.isInteger(comarcaId) || comarcaId <= 0) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'comarcaId é o id interno do TJMG (config/comarcas_tjmg.php)');
    }

    // A criação resolve o reCAPTCHA dentro do próprio Chromium ao confirmar o modal de envio.
    // Token externo só é obrigatório no ANDAMENTO, cuja página não mantém esta sessão aberta.
    const captchaToken = String(corpo.captchaToken ?? '');

    const nomePesquisado = String(corpo.nomePesquisado ?? '').trim();
    if (nomePesquisado === '') {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'nomePesquisado é obrigatório — a origem pesquisa por NOME');
    }

    return emFila('tjmg', 'tjmg-iniciar', () =>
      iniciarSolicitacao(abrirContextoSolto, {
        instancia: String(corpo.instancia ?? 'PRIMEIRA_INSTANCIA'),
        tipo: String(corpo.tipo ?? 'NORMAL'),
        natureza,
        comarcaId,
        tipoDocumento,
        documento,
        nomePesquisado,
        identidade: corpo.identidade ?? null,
        nomeMae: corpo.nomeMae ?? null,
        nomePai: corpo.nomePai ?? null,
        captchaToken,
      }),
    );
  },

  'POST /tjmg/certidao/confirmar': async (corpo) => {
    const sessao = String(corpo.sessao ?? '');
    const codigo = String(corpo.codigo ?? '').trim();
    const captchaToken = String(corpo.captchaToken ?? '');

    // `captchaToken` é OPCIONAL aqui: o botão visível desta tela chama a função do iframe do
    // captcha, que roda o grecaptcha de verdade neste chromium e escreve o token sozinha. O
    // parâmetro fica como plano B para o dia em que a origem exigir token de fora.
    if (sessao === '' || codigo === '') {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'sessao e codigo são obrigatórios');
    }

    return emFila('tjmg', 'tjmg-confirmar', () => confirmarSolicitacao({ sessao, codigo, captchaToken }));
  },

  // Leitura pura: não protocola, não cobra. É o poll da etapa 2 do `CertidaoPedido`.
  'POST /tjmg/certidao/andamento': async (corpo) => {
    const numeroSolicitacao = String(corpo.numeroSolicitacao ?? '').replace(/\D/g, '');
    const captchaToken = String(corpo.captchaToken ?? '');

    if (numeroSolicitacao === '' || captchaToken === '') {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'numeroSolicitacao e captchaToken são obrigatórios');
    }

    return emFila('tjmg', 'tjmg-andamento', () =>
      comPagina((page) => consultarAndamento(page, { numeroSolicitacao, captchaToken })),
    );
  },

  /**
   * Login na JUCER, etapa 1: abre a tela do Login Único e devolve a URL exata.
   *
   * Leitura pura — não protocola, não gera guia, não gasta emolumento. A URL importa porque o
   * `authorization_id` dela é efêmero: é ele que o CapSolver tem de ver para o token valer.
   */
  /**
   * CND Federal (RFB/PGFN) direto na Receita — sem provedor pago, R$ 0 de emolumento.
   *
   * 🔴 **É a rota mais LENTA do contêiner, por desenho.** O captcha da origem decide por pontuação
   * de risco e aprova ~1 de cada 19 tentativas; o teto padrão de 40 leva até ~40 min. Isso é
   * aceitável porque a CND vale **180 dias** — um alvo precisa de uma emissão por semestre — e
   * porque tentar não custa nada. Quem chamar isto de dentro de um request web vai estourar
   * qualquer timeout: **é chamada de FILA**, como manda o README deste diretório.
   *
   * Esgotar o teto devolve `FALHA` com o código da origem. Quem chama traduz em `retry` — nunca em
   * veredito sobre o contribuinte, nunca em cobrança.
   */
  'POST /cnd-federal/emitir': async (corpo) => {
    const teto = Math.min(Math.max(Number(corpo.teto ?? 40), 1), 120);
    // 🔴 Quem para o laço é o RELÓGIO de quem chama, não a contagem daqui. O Laravel manda o mesmo
    // valor de `rpa.cnd_federal.timeout` que ele próprio usa no HTTP, menos a folga: sem isso o teto
    // teria de ser dimensionado pela volta mais CARA (`105`, ~230 s) e desperdiçaria as gratuitas do
    // caminho comum (~55 s). Zero = sem trava, comportamento antigo por contagem.
    const orcamentoMs = Math.max(Number(corpo.orcamento_ms ?? 0), 0);

    return emFila('cnd-federal', 'cnd-federal-emitir', () => emitirCndFederal(abrirContextoSolto, {
      ni: corpo.ni,
      // `PJ` · `PF` · `OBRA` — a terceira é a Certidão de Regularidade Fiscal de Obra, pela rota
      // `#/home/cno` da MESMA SPA. Mora nesta rota, e não numa nova, porque é o mesmo host, o mesmo
      // captcha e a mesma fila: rota separada duplicaria o roteamento de nó (`RpaClient::baseUrlDe`
      // manda `/cnd-federal/*` para o nó amd64) e deixaria as duas livres para divergir.
      tipo: String(corpo.tipo ?? 'PJ').toUpperCase(),
      nascimento: corpo.nascimento ?? null,
      // Só a obra usa. 3 dígitos; o robô completa com zeros, como a tela da origem faz.
      afericao: corpo.afericao ?? null,
      teto,
      orcamentoMs,
    }));
  },

  'POST /jucer/login/abrir': async () => emFila('jucer', 'jucer-login-abrir', () => abrirSessaoJucer(abrirContextoSolto)),

  /**
   * Login na JUCER, etapa 2a: abre o desafio visual do hCaptcha NA PRÓPRIA ABA e devolve o que
   * precisa ser classificado — enunciado, a referência de 90×90 e a grade 3×3, em PNG base64.
   *
   * 🔴 O token NÃO vem de fora. Farm devolve token que o gov.br recusa (`ERL0033800`), porque ele
   * carrega a sessão de quem resolveu. Aqui o Laravel só responde "quais ladrilhos" — quem clica,
   * quem fala com o hcaptcha.com e quem recebe o token é esta aba.
   *
   * Chamar de novo depois de `responder` devolve a rodada SEGUINTE: é assim que o laço anda sem
   * ninguém precisar saber de antemão quantas rodadas o gov.br vai pedir.
   */
  'POST /jucer/login/desafio': async (corpo) => {
    const sessao = String(corpo.sessao ?? '');
    const operacao = corpo.operacao ? String(corpo.operacao) : undefined;
    // 🔬 Só a sonda de diagnóstico manda CPF: ela mede pelo caminho que NÃO usa o certificado.
    const cpf = corpo.cpf ? String(corpo.cpf).replace(/\D/g, '') : null;

    if (sessao === '') {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'sessao é obrigatória');
    }

    return emFila('jucer', 'jucer-login-desafio', () => desafioSessaoJucer({ sessao, operacao, cpf }));
  },

  /**
   * Login na JUCER, etapa 2b: clica os ladrilhos apontados pela classificação e manda "Avançar".
   *
   * `cliques` é 1-based — é o formato que o 2Captcha devolve em `solution.click`, e converter no
   * caminho é onde um off-by-one vira rodada perdida.
   */
  'POST /jucer/login/desafio/responder': async (corpo) => {
    const sessao = String(corpo.sessao ?? '');
    const cliques = Array.isArray(corpo.cliques) ? corpo.cliques.map(Number) : [];

    if (sessao === '' || cliques.length === 0) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'sessao e cliques são obrigatórios');
    }

    return emFila('jucer', 'jucer-login-responder', () => responderDesafioSessaoJucer({ sessao, cliques }));
  },

  /**
   * Login na JUCER, etapa 2c: pede rodada NOVA ao widget quando a classificação não deu conta.
   * Custa uma classificação, contra o login inteiro (o `authorization_id` não se recupera).
   */
  'POST /jucer/login/desafio/recarregar': async (corpo) => {
    const sessao = String(corpo.sessao ?? '');

    if (sessao === '') {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'sessao é obrigatória');
    }

    return emFila('jucer', 'jucer-login-recarregar', () => recarregarDesafioSessaoJucer({ sessao }));
  },

  /**
   * Login na JUCER, etapa 3: envia o formulário ao host de mTLS, onde o chromium apresenta o A1.
   * A aba SOBREVIVE ao sucesso — é ela que carrega a sessão do portal.
   *
   * O token usado é o que o widget já pôs no formulário nas etapas 2a/2b. `captchaToken` no corpo
   * é opcional e serve só para diagnóstico: token de fora é justamente o que a origem recusa.
   */
  'POST /jucer/login/entrar': async (corpo) => {
    const sessao = String(corpo.sessao ?? '');

    if (sessao === '') {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'sessao é obrigatória');
    }

    return emFila('jucer', 'jucer-login-entrar', () => entrarSessaoJucer({ sessao }));
  },

  /** Devolve a aba ao sistema sem esperar o varredor. Idempotente. */
  'POST /jucer/login/descartar': async (corpo) => {
    await descartarSessaoJucer(String(corpo.sessao ?? ''), 'pedido explícito');

    return { estado: ESTADO.SUCESSO, descartada: true };
  },

  /**
   * Certidão judicial do TJPA — cinco rotas, fila própria.
   *
   * 🔴 São cinco e não uma pelo mesmo motivo da JUCER: o hCaptcha é vencido NESTA aba, e quem
   * classifica a imagem é o Laravel, onde mora a chave do solver. A aba fica viva entre as
   * chamadas. Comprar token pronto deixou de ser alternativa — CapSolver e 2Captcha tiraram o
   * hCaptcha do catálogo em 2026-11-03.
   *
   * Ordem: `abrir` → (`desafio` → `desafio/responder`)* → `pesquisar` → `emitir`.
   *
   * Fila `tjpa`, separada: é navegação de minutos com captcha no meio e não pode disputar mutex
   * com pedido de cartório — nem fazer um esperar atrás do outro.
   */
  'POST /tjpa/certidao/abrir': async (corpo) => {
    if (corpo.exigir_emissao === true && !config.tjpa.permitirEmissao) {
      throw new FalhaRpa(CODIGO.FONTE_EM_MANUTENCAO, 'emissão no TJPA está desligada por configuração');
    }

    const documento = String(corpo.documento ?? '').replace(/\D/g, '');
    const tipoPessoa = String(corpo.tipo_pessoa ?? corpo.tipoPessoa ?? 'CNPJ').toUpperCase();

    if (documento === '') {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'documento é obrigatório');
    }

    if (tipoPessoa !== 'CNPJ' && tipoPessoa !== 'CPF') {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `tipo_pessoa deve ser CNPJ ou CPF, veio "${tipoPessoa}"`);
    }

    return emFila('tjpa', 'tjpa-abrir', () => abrirSessaoTjpa({
      documento,
      tipoPessoa,
      nascimento: corpo.nascimento ? String(corpo.nascimento) : null,
    }));
  },

  /**
   * Devolve o que precisa ser classificado: enunciado e a imagem do canvas em PNG base64.
   *
   * 🔴 Antes de devolver, GIRA o desafio de graça enquanto o enunciado for intratável. A origem
   * sorteia o tipo, e um deles — "o número que pertence a este grupo" — é a variante adversária,
   * em que o trabalhador genérico não acerta: uma corrida pagou 4 classificações nela sem vencer.
   * Recarregar custa R$ 0,00 e é por isso que esta rota pode demorar sem cobrar nada.
   *
   * Chamar de novo depois de `responder` devolve a rodada SEGUINTE.
   */
  'POST /tjpa/certidao/desafio': async (corpo) => {
    const sessao = String(corpo.sessao ?? '');

    if (sessao === '') {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'sessao é obrigatória');
    }

    return emFila('tjpa', 'tjpa-desafio', () => desafioSessaoTjpa({ sessao }));
  },

  /**
   * Clica os pontos apontados pela classificação e envia a rodada.
   *
   * `pontos` é uma lista de `{x, y}` no referencial da IMAGEM que a rota acima devolveu — é o
   * formato que o 2Captcha entrega em `solution.coordinates`. Converter no caminho é onde um
   * deslocamento vira rodada perdida.
   */
  'POST /tjpa/certidao/desafio/responder': async (corpo) => {
    const sessao = String(corpo.sessao ?? '');
    // `resposta` é lista de ÍNDICES quando a rodada veio em grade e de pontos `{x,y}` quando veio
    // em canvas — a rota acima diz qual, em `forma`. `pontos` segue aceito por compatibilidade.
    const resposta = Array.isArray(corpo.resposta) ? corpo.resposta : (Array.isArray(corpo.pontos) ? corpo.pontos : []);

    if (sessao === '' || resposta.length === 0) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'sessao e resposta são obrigatórias');
    }

    return emFila('tjpa', 'tjpa-responder', () => responderDesafioSessaoTjpa({ sessao, resposta }));
  },

  /** Atravessa o portão e chega à conferência. Não emite nada. */
  'POST /tjpa/certidao/pesquisar': async (corpo) => {
    const sessao = String(corpo.sessao ?? '');

    if (sessao === '') {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'sessao é obrigatória');
    }

    return emFila('tjpa', 'tjpa-pesquisar', () => pesquisarSessaoTjpa({ sessao }));
  },

  /**
   * 🔴 ATO. Emite a certidão e devolve o PDF em base64 quando a origem entrega documento.
   *
   * Gratuita na origem (a gratuidade está escrita no documento), mas é pedido real em nome de
   * alguém: trava própria em `RPA_TJPA_PERMITIR_EMISSAO`, desligada por padrão.
   *
   * O veredito é da ORIGEM: `temProcesso` sai de `erro` na resposta dela — `0` devolve o PDF,
   * `1` devolve mensagem nomeada com prazo. O robô não opina.
   */
  'POST /tjpa/certidao/emitir': async (corpo) => {
    const sessao = String(corpo.sessao ?? '');

    if (sessao === '') {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'sessao é obrigatória');
    }

    return emFila('tjpa', 'tjpa-emitir', () => emitirSessaoTjpa({
      sessao,
      razaoSocial: corpo.razao_social ?? corpo.razaoSocial ?? '',
      natureza: corpo.natureza ?? '',
      tipoCertidao: corpo.tipo_certidao ?? corpo.tipoCertidao ?? '',
      campos: corpo.campos ?? {},
      estadoCivil: String(corpo.estado_civil ?? '').trim(),
      naturalidade: String(corpo.naturalidade ?? '').trim(),
      nacionalidade: String(corpo.nacionalidade ?? '').trim(),
    }));
  },

  /** Devolve a aba ao sistema sem esperar o varredor. Idempotente. */
  'POST /tjpa/certidao/descartar': async (corpo) => {
    await descartarSessaoTjpa(String(corpo.sessao ?? ''), 'pedido explícito');

    return { estado: ESTADO.SUCESSO, descartada: true };
  },

  /**
   * Consulta processual pública do TJPA (Consulta Unificada), por número ou CPF/CNPJ — fila própria.
   *
   * 🔴 Leitura pura: não emite, não solicita, não gasta taxa. O custo é só de passagem (Chrome +
   * proxy residencial), R$ 0 de origem. Uma consulta por IP, com retry de IP interno até um 200
   * limpo do F5. Contrato e medições: docs/provedores/tjpa/processos.md, src/tjpa/processos.js.
   */
  'POST /tjpa-processos/consultar': async (corpo) =>
    emFila('tjpa-processos', 'tjpa-proc', () => rotaProcessosTjpa(corpo)),

  /**
   * Certidão judicial do TJRJ pelo CJE — quatro rotas, fila própria.
   *
   * 🔴 O CJE saiu do HTTP puro porque comprar token de hCaptcha acabou, e não dá para resolver no
   * navegador e postar pelo PHP: o token é amarrado à sessão de quem o produziu. Ou o fluxo
   * inteiro vem para a aba, ou não vem. Contrato das 6 telas e as seis armadilhas:
   * docs/provedores/tjrj/cje-no-navegador.md.
   *
   * Ordem: `abrir` (anda até o resumo e arma o captcha) → (`desafio` → `desafio/responder`)* →
   * `protocolar`.
   */
  'POST /tjrj/certidao/abrir': async (corpo) => {
    const requerente = corpo.requerente ?? {};

    if (String(requerente.documento ?? '') === '') {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'requerente.documento é obrigatório');
    }

    return emFila('tjrj', 'tjrj-abrir', () => abrirSessaoTjrj({
      competencia: String(corpo.competencia ?? 'CV').toUpperCase(),
      capital: Boolean(corpo.capital ?? false),
      comarcaPorta: String(corpo.comarca_porta ?? corpo.comarcaPorta ?? ''),
      requerente,
      requerido: corpo.requerido ?? {},
      finalidade: String(corpo.finalidade ?? ''),
      complemento: String(corpo.complemento ?? ''),
      comarcaId: String(corpo.comarca_id ?? corpo.comarcaId ?? ''),
    }));
  },

  /** Devolve o que classificar; gira o desafio de graça antes, se o enunciado for intratável. */
  'POST /tjrj/certidao/desafio': async (corpo) => {
    const sessao = String(corpo.sessao ?? '');

    if (sessao === '') {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'sessao é obrigatória');
    }

    return emFila('tjrj', 'tjrj-desafio', () => desafioSessaoTjrj({ sessao }));
  },

  /** `resposta`: índices quando a rodada veio em grade, pontos `{x,y}` quando veio em canvas. */
  'POST /tjrj/certidao/desafio/responder': async (corpo) => {
    const sessao = String(corpo.sessao ?? '');
    const resposta = Array.isArray(corpo.resposta) ? corpo.resposta : [];

    if (sessao === '' || resposta.length === 0) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'sessao e resposta são obrigatórias');
    }

    return emFila('tjrj', 'tjrj-responder', () => responderDesafioSessaoTjrj({ sessao, resposta }));
  },

  /**
   * 🔴 ATO: protocola o requerimento e devolve o número.
   *
   * Duas travas: `RPA_TJRJ_PERMITIR_PROTOCOLO` (desligada por padrão) e a interceptação que
   * aborta `POST /validaresumo` até esta chamada liberá-lo. ⚠️ A origem tem teto de 10
   * requerimentos por dia por requerente; quem conta é o Laravel, que conhece o alvo.
   */
  'POST /tjrj/certidao/protocolar': async (corpo) => {
    const sessao = String(corpo.sessao ?? '');

    if (sessao === '') {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'sessao é obrigatória');
    }

    return emFila('tjrj', 'tjrj-protocolar', () => protocolarSessaoTjrj({ sessao }));
  },

  /** Devolve a aba ao sistema sem esperar o varredor. Idempotente. */
  'POST /tjrj/certidao/descartar': async (corpo) => {
    await descartarSessaoTjrj(String(corpo.sessao ?? ''), 'pedido explícito');

    return { estado: ESTADO.SUCESSO, descartada: true };
  },

  'POST /onr/canario': async () => {
    const conta = contaOnr();
    // O isolamento de contexto (agora sempre ligado, ver navegador.js) é o que faz o canário medir
    // a tela PÚBLICA mesmo com sessão viva — sem ele, viraria alarme falso diário.
    return emFila(conta, 'canario', () => comPagina((page) => canario(page, { conta })));
  },

  /**
   * DUC — Prefeitura de SP, bloco imobiliário. Fundação da sessão (Tarefa 1 do spec).
   *
   * Leitura pura: nenhuma rota aqui emite, solicita ou gasta taxa. `GET /duc/sessao` nem abre
   * navegador — só reporta se o certificado está pronto no container.
   */
  'GET /duc/sessao': async () => ducSituacaoSessao(),
  'POST /duc/sessao': async ({ forcar = false }) =>
    emFila(contaDuc(), 'duc-sessao', () => comChromeDuc((page) => ducGarantirSessao(page, { forcar }))),
  'POST /duc/imovel/debitos': async ({ sql }) =>
    emFila(contaDuc(), 'duc-debitos', () => comChromeDuc((page) => ducDebitosImovel(page, { sql }))),
  'POST /duc/imovel/central': async ({ sql }) =>
    emFila(contaDuc(), 'duc-central', () => comChromeDuc((page) => ducImovelNaCentral(page, { sql }))),

  'POST /duc/sessao/manter': async () =>
    emFila(contaDuc(), 'duc-manter', () => comChromeDuc((page) => ducManterSessao(page))),
};

const servidor = createServer(async (req, res) => {
  const url = new URL(req.url ?? '/', 'http://rpa.interno');
  const chave = `${req.method} ${url.pathname}`;

  // `/vivo` é liveness do docker: responde sem token e sem tocar no browser, senão o healthcheck
  // vira a coisa que mantém o chromium acordado.
  if (chave === 'GET /vivo') return responder(res, 200, { ok: true });

  const autorizacao = (req.headers.authorization ?? '').replace(/^Bearer\s+/i, '');
  if (!tokenConfere(autorizacao)) {
    log.aviso('requisição sem token válido', { rota: chave });
    return responder(res, 401, { estado: ESTADO.FALHA, codigo: 'NAO_AUTORIZADO' });
  }

  const rota = rotas[chave];
  if (!rota) return responder(res, 404, { estado: ESTADO.FALHA, codigo: 'ROTA_INEXISTENTE' });

  try {
    const corpo = req.method === 'POST' ? await lerCorpo(req) : {};
    const saida = await rota(corpo);
    return responder(res, 200, saida);
  } catch (e) {
    const falha = comoFalha(e);
    log.erro('rota falhou', { rota: chave, codigo: falha.codigo, erro: falha.message });

    // 409 para o que exige decisão humana (captcha, credencial), 500 para o resto. A distinção
    // importa: o Laravel NÃO deve reagendar um 409 — repetir é o que aproxima o captcha.
    const humano = [CODIGO.CAPTCHA_VISIVEL, CODIGO.CREDENCIAL_INCOMPATIVEL, CODIGO.CREDENCIAL_RECUSADA, CODIGO.CREDENCIAL_AUSENTE];
    return responder(res, humano.includes(falha.codigo) ? 409 : 500, falha.paraJson());
  }
});

if (config.token === '') {
  log.erro('RPA_TOKEN vazio — o servidor recusaria tudo. Abortando antes de subir.');
  process.exit(1);
}

/**
 * Varredor das abas de criação do TJMG que ninguém confirmou. Sem ele, um `confirmar` que nunca
 * chega deixa um contexto de chromium vivo para sempre dentro de 1 g de VPS.
 * `unref()` porque um timer pendurado não pode segurar o desligamento do processo.
 */
setInterval(() => {
  varrerSessoesTjmg().catch((e) => log.aviso('varredura de sessões do TJMG falhou', { erro: e.message }));
  varrerSessoesJucer().catch((e) => log.aviso('varredura de sessões da JUCER falhou', { erro: e.message }));
  varrerSessoesJucesp().catch((e) => log.aviso('varredura de sessões da JUCESP falhou', { erro: e.message }));
  varrerSessoesSpIptu().catch((e) => log.aviso('varredura de sessões do IPTU de SP falhou', { erro: e.message }));
  varrerSessoesTjpa().catch((e) => log.aviso('varredura de sessões do TJPA falhou', { erro: e.message }));
  varrerSessoesTjrj().catch((e) => log.aviso('varredura de sessões do TJRJ falhou', { erro: e.message }));
  // Reciclagem diferida do chromium: a cota pode ter estourado enquanto a lane CNDT tinha contexto
  // em voo (ou pelo caminho `abrirContextoSolto`, que não tem `finally`). Aqui a casa está ociosa.
  reciclarSeOcioso().catch((e) => log.aviso('reciclagem diferida do chromium falhou', { erro: e.message }));
}, 30_000).unref();

/**
 * Manutenção PRÓPRIA da sessão eproc (TJSP/TJSC) — não depende do `scheduler` do Laravel.
 *
 * 🔴 Medido 2026-09-22: a janela é de 1h, e `Schedule::command()->cron('*\/20 * * * *')` só
 * dispara o PRÓXIMO tick agendado. Um restart do `scheduler-1`/`app-1` — por QUALQUER deploy,
 * nem precisa ser desta frente — pode deixar até 20 min de vácuo, e coincidindo mal (perto do
 * fim da janela) a sessão morre sem ninguém tocar em nada do eproc. Rodou assim duas vezes no
 * mesmo dia: `runInBackground()` engolindo falha (corrigido) e depois um restart alheio puro.
 *
 * Aqui dentro do `rpa-1` a corrida é interna ao processo — não depende de HTTP, do Laravel, nem
 * do scheduler existir. Só quebra se o PRÓPRIO `rpa-1` cair, o que é raro (só acontece em deploy
 * desta frente, não de qualquer feature do produto). É defesa em profundidade: o `scheduler`
 * continua batendo também (com corrida de recuperação no próprio boot dele), os dois juntos
 * cobrem os dois lados de quem pode reiniciar primeiro.
 */
const manterSessaoEprocPropria = () => {
  for (const tribunal of ['tjsp', 'tjsc']) {
    eprocManterSessao({ tribunal }).catch((e) => log.aviso('manutenção própria da sessão eproc falhou', { tribunal, erro: e.message }));
  }
};
manterSessaoEprocPropria();
setInterval(manterSessaoEprocPropria, 20 * 60_000).unref();

servidor.listen(config.porta, '0.0.0.0', async () => {
  // O banco NSS é montado no boot, não na primeira corrida: importar certificado no meio de um
  // fluxo pago é gastar o tempo do cliente com trabalho de infraestrutura, e a falha apareceria
  // como "portal não respondeu".
  const comCertificado = await prepararCertificado();

  log.info('rpa no ar', {
    porta: config.porta,
    versaoSeletores: seletores.versao,
    reciclarACada: config.navegador.reciclarACada,
    proxy: config.proxy.ativo ? config.proxy.servidor : 'direto',
    certificadoA1: comCertificado,
  });
});

const desligar = async (sinal) => {
  log.info('desligando', { sinal });
  servidor.close();
  await fecharNavegador(`sinal ${sinal}`);
  process.exit(0);
};

process.on('SIGTERM', () => desligar('SIGTERM'));
process.on('SIGINT', () => desligar('SIGINT'));
