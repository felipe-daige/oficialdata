import { createServer } from 'node:http';
import { timingSafeEqual } from 'node:crypto';

import { capturar } from './captura.js';
import { buscarNoPortal, imprimirPortal } from './portal-transparencia.js';
import { pedirCertidao as pedirCertidaoMpsp } from './mpsp/certidao.js';
import { baixarDocumento as baixarDocumentoTjba } from './tjba/documento.js';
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
import { config, contaId, contaOnr, seletores } from './config.js';
import { CODIGO, ESTADO, FalhaRpa, comoFalha } from './erros.js';
import { emFila, filaEstado } from './fila.js';
import { log } from './log.js';
import { abrirContextoSolto, comPagina, fecharNavegador, navegadorEstado, reciclarSeOcioso } from './navegador.js';
import { porDocumento as pjePorDocumento, porNumero as pjePorNumero, portais as pjePortais } from './pje/consulta.js';
import { canario } from './onr/canario.js';
import {
  api,
  cobertura,
  cobrancaSipe,
  comprovanteOficial,
  criarPedidoComCobranca,
  cunharSessao,
  MARGEM_DOWNLOAD_MS,
  listagem,
  pagarPendente,
  pesquisa,
  resultado,
  cacheEmDisco,
  resultadoSeRespondido,
  saldo,
  sondarStatus,
} from './onr/pnb.js';
import { conferirSessao, garantirSessao, importarSessao, manterSessao, situacaoSessao } from './onr/login.js';
import { listarVm, restaurarSessaoVm } from './onr/ridigital/vm.js';
import { documentoVm } from './onr/ridigital/vm-documento.js';
import { pedirVm, pedidoVmPermitido } from './onr/ridigital/vm-pedido.js';
import { prepararFormularioVm } from './onr/ridigital/vm-formulario.js';
import { prazoVm } from './onr/ridigital/vm-prazo.js';
import { espiar as espiarRiDigital } from './onr/ridigital/espiar.js';
import { medirPedidoCertidao, validarPassos as validarPassosMedicao } from './onr/ridigital/certidao-medir.js';
import { prepararFormularioCertidao } from './onr/ridigital/certidao-formulario.js';
import { pedirCertidao, pedidoCertidaoPermitido } from './onr/ridigital/certidao-pedido.js';
import { atoAutorizado } from './onr/ridigital/ato-autorizado.js';
import { cadeiaPermitida, pedirCadeia, prepararCadeia } from './onr/ridigital/cadeia-pedido.js';
import { orcamentoCadeia } from './onr/ridigital/cadeia-carrinho.js';
import { quitarCadeia, quitarComGuardas } from './onr/ridigital/cadeia-quitar.js';
import { medirCE } from './onr/ridigital/ce-medir.js';
import { cePermitido, prepararCE } from './onr/ridigital/ce-formulario.js';
import { estadoCE, pedirCE, rotaPedidoCE } from './onr/ridigital/ce-pedido.js';
import { listarCE } from './onr/ridigital/ce-listagem.js';
import { estadoMR, listarMR, mrPermitido, pedirMR, prepararMR } from './onr/ridigital/mr-pedido.js';
import { epPermitido, estadoEP, listarEP, pedirEP, prepararEP, telefoneDaConta } from './onr/ridigital/ep-pedido.js';
import { estadoCertidao } from './onr/ridigital/certidao-estado.js';
import { certidaoTiposPermitida, estadoTipo, lerIntencaoTipo, pedirCertidaoTipo, pedirOrcamentoTipo, prepararCertidaoTipo, rotaOrcamentoTipo,
  rotaPedidoTipo, rotaPreparoTipo } from './onr/ridigital/certidao-tipos.js';
import { diaDeHoje, lerProtocolosDoDia } from './onr/ridigital/certidao-dia.js';
import { caiuNoLogin as caiuNoLoginRi, urlDaPagina as urlDaPaginaRi } from './onr/ridigital/paginas.js';
import { restaurarSessao } from './onr/ridigital/sessao.js';
import { baixarAnexo } from './onr/ridigital/download.js';
import { listar as listarRiDigital } from './onr/ridigital/listagem.js';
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

// `contaOnr()` vem do `config.js`: conhece o modo certificado (conta PJ), que esta cópia local não
// conhecia — e jar da conta errada é pedido pago no saldo de outro titular.

/**
 * Roda a tarefa de LEITURA só se quem pediu ainda espera a resposta.
 *
 * 🔴 Lote 889 (2026-10-08): o Laravel desistia aos 180 s, mas o pedido abandonado seguia na fila e
 * rodava inteiro (~10 min de download). Pedidos repetidos empilharam ~2 h de fila serial. Checado
 * QUANDO a vez chega, não na chegada: é a espera na fila que faz o cliente desistir.
 *
 * Nunca usar em rota que protocola ou paga: lá, pular por "cliente saiu" deixaria o Laravel sem
 * saber se o dinheiro saiu.
 */
const seNaoAbandonada = async (req, rotulo, tarefa) => {
  if (req?.abandonada?.() === true) {
    log.aviso('leitura abandonada pelo cliente antes de começar — não executada', { rotulo });
    return { estado: ESTADO.FALHA, codigo: 'ABANDONADA', mensagem: 'O cliente desistiu antes de a leitura começar.' };
  }

  return tarefa();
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
    jucer: {
      permitirProtocolo: config.jucer.permitirProtocolo,
      sessoes: sessoesJucerEstado(),
    },
    credencial: {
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
  // TJBA — o PDF OFICIAL de uma certidão já emitida, pelo "Consultar Certidão" do portal. Fila
  // PRÓPRIA (`tjba`) porque a rota sobe um Chrome dela, sem o teto de heap da casa: o mutex por
  // conta garante que nunca haja dois vivos. Ver o docblock de `tjba/documento.js`.
  'POST /tjba/documento': async (corpo) => emFila('tjba', 'tjba-documento', () => baixarDocumentoTjba(corpo)),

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

  // F0 dos robôs de matrícula/certidão (docs/provedores/onr/robos-matricula-certidao.md): LÊ a
  // listagem "Meus pedidos" — ou, com `id_pedido`, o DETALHE daquele pedido, onde ficam os anexos —
  // e guarda HTML + tabelas REDIGIDOS no volume. Não pede, não paga e NUNCA loga: restaura o jar
  // guardado, e sessão caída é SESSAO_EXPIRADA (ver ridigital/sessao.js).
  'POST /onr/ridigital/espiar': async (corpo) => {
    const conta = contaOnr();
    return emFila(conta, 'ri-espiar', () =>
      comPagina(async (page) => {
        await restaurarSessao(page);
        return espiarRiDigital(page, {
          servico: String(corpo.servico ?? ''),
          idPedido: String(corpo.id_pedido ?? '').trim() || null,
          // Tela do PEDIDO de certidão (F4), só GET: mede campos antes do pedido próprio.
          formulario: String(corpo.formulario ?? '').trim() || null,
        });
      }),
    );
  },

  // Robô da CERTIDÃO de inteiro teor (docs/provedores/onr/robos-matricula-certidao.md): baixa UM
  // anexo de "Meus pedidos" pelo ID dele e devolve a prova calculada aqui, sobre o texto do PDF. Só
  // LÊ: não pede, não paga e NUNCA loga (sessão caída é SESSAO_EXPIRADA). Por isso pode ser
  // abandonada na fila, como a leitura da pesquisa prévia.
  'POST /onr/certidao/documento': async (corpo, req) => {
    const conta = contaOnr();
    return emFila(conta, 'ri-documento', () =>
      seNaoAbandonada(req, 'ri-documento', () =>
        comPagina(async (page) => {
          await restaurarSessao(page);
          return baixarAnexo(page, { servico: 'certidao', protocolo: String(corpo.protocolo ?? ''), anexoId: String(corpo.anexo_id ?? '') });
        }),
      ),
    );
  },

  // Listagem dos anexos de UM pedido de certidão, em dois passos (lista → detalhe), com a CHAVE de
  // cada anexo (docs/provedores/onr/robos-matricula-certidao.md §3.1). Só LÊ: não pede, não paga e
  // NUNCA loga (sessão caída é SESSAO_EXPIRADA). Por isso pode ser abandonada na fila. O protocolo é
  // obrigatório: vazio é recusado pelo robô antes de navegar, nunca vira "todos os pedidos".
  'POST /onr/certidao/listagem': async (corpo, req) => {
    const conta = contaOnr();
    return emFila(conta, 'ri-listagem', () =>
      seNaoAbandonada(req, 'ri-listagem', () =>
        comPagina(async (page) => {
          await restaurarSessao(page);
          return listarRiDigital(page, { servico: 'certidao', protocolo: String(corpo.protocolo ?? '').trim() });
        }),
      ),
    );
  },

  // MEDIÇÃO do assistente de pedido da certidão (F4): anda pelos passos com os campos/botões que
  // o chamador manda e grava cada tela redigida. R$ 0 por construção: botão, evento ou campo que
  // possa gastar é recusado ANTES de navegar (ver ridigital/certidao-medir.js). Nunca loga.
  'POST /onr/certidao/medir-pedido': async (corpo, req) => {
    const passos = validarPassosMedicao(corpo.passos);
    return emFila(contaOnr(), 'ri-medir-pedido', () =>
      seNaoAbandonada(req, 'ri-medir-pedido', () => comPagina(async (page) => {
        await restaurarSessao(page);
        return medirPedidoCertidao(page, { passos });
      })));
  },

  // Pedido próprio da CERTIDÃO (F4, docs/provedores/onr/pedido-proprio-certidao-plano.md). Preparo:
  // anda o assistente até a confirmação — R$ 0, nada que gaste é enviado — e devolve valor, saldo,
  // CNS e se os créditos cobrem. Leitura: pode ser abandonada.
  'POST /onr/certidao/estado': async (corpo) => estadoCertidao(String(corpo.chave_idempotencia ?? '')),
  'POST /onr/certidao/preparar': async (corpo, req) => emFila(contaOnr(), 'ri-certidao-preparar', () =>
    seNaoAbandonada(req, 'ri-certidao-preparar', () => comPagina(async (page) => {
      await restaurarSessao(page);
      const p = await prazoVm(() => prepararFormularioCertidao(page, corpo), 85000);
      return { estado: 'SUCESSO', saldo: p.saldo, emolumento: p.emolumento, cns: p.cns, credito_disponivel: p.credito_disponivel,
        finalidades: p.finalidades, pedido_permitido: pedidoCertidaoPermitido() };
    }))),
  // Protocolos de certidão do DIA numa serventia (CNS no Número Registral), pela listagem: a leitura
  // que reconcilia um pedido próprio ambíguo (F4). Não pede, não paga, nunca loga.
  'POST /onr/certidao/do-dia': async (corpo, req) => emFila(contaOnr(), 'ri-certidao-do-dia', () =>
    seNaoAbandonada(req, 'ri-certidao-do-dia', () => comPagina(async (page) => {
      await restaurarSessao(page);
      await page.goto(urlDaPaginaRi('certidao'), { waitUntil: 'domcontentloaded', timeout: 60000 });
      if (caiuNoLoginRi(page.url())) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'a listagem de certidões mandou para o login');
      const cns = String(corpo.cns ?? '').trim();
      const dia = String(corpo.dia ?? '').trim() || diaDeHoje();
      const protocolos = await prazoVm(() => lerProtocolosDoDia(page, { cns, dia }), 40000);
      return { estado: 'SUCESSO', cns, dia, protocolos };
    }))),
  // O ATO pago da certidão, atrás do portão RPA_ONR_CERTIDAO_PERMITIR_PEDIDO. Não é abandonado depois
  // que o cliente HTTP desconecta: intenção e protocolo seguem duráveis em disco.
  'POST /onr/certidao/pedido': async (corpo) => {
    if (!pedidoCertidaoPermitido()) return { estado: 'PROTOCOLO_DESLIGADO' };
    const aut = await atoAutorizado({ rota: 'certidao', chave: corpo.chave_idempotencia, valor: corpo.emolumento ?? null });
    if (!aut.ok) {
      log.aviso('ato pago RECUSADO: sem autorização da produção', { rota: 'certidao', motivo: aut.motivo });
      return { estado: 'NAO_AUTORIZADO', motivo: aut.motivo };
    }
    return emFila(contaOnr(), 'ri-certidao-pedido', () => comPagina(async (page) => {
      await restaurarSessao(page);
      return pedirCertidao(page, corpo);
    }));
  },

  // Certidões por TIPO (ônus, vintenária, transcrição, propriedade, pacto, condomínio, Livro 3, situação
  // jurídica, agronegócio): docs/provedores/onr/produtos-novos.md. Preparo R$ 0, leitura: anda até a
  // confirmação e diz modo (tabelado | orcamento), valor e prazo. Alvo fora do catálogo nem entra na fila.
  'POST /onr/certidao-tipo/preparar': async (corpo, req) => rotaPreparoTipo(corpo, {
    preparar: (alvo) => emFila(contaOnr(), 'ri-certidao-tipo-preparar', () =>
      seNaoAbandonada(req, 'ri-certidao-tipo-preparar', () => comPagina(async (page) => {
        await restaurarSessao(page);
        const p = await prazoVm(() => prepararCertidaoTipo(page, alvo), 85000);
        return { ...p, pedido_permitido: certidaoTiposPermitida() };
      }))),
  }),

  // ATO PAGO do tabelado por tipo: estado guardado responde antes de tudo; portão
  // `RPA_ONR_CERTIDAO_TIPOS_PERMITIR`; autorização da produção COM valor máximo, conferida de novo na fila.
  'POST /onr/certidao-tipo/pedido': async (corpo, req) => rotaPedidoTipo(corpo, {
    ler: lerIntencaoTipo,
    permitido: certidaoTiposPermitida,
    autorizar: async () => {
      const aut = await atoAutorizado({ rota: 'certidao-tipo', chave: corpo.chave_idempotencia, valor: corpo.emolumento ?? null });
      if (!aut.ok) log.aviso('ato pago RECUSADO: sem autorização da produção', { rota: 'certidao-tipo', motivo: aut.motivo });
      return aut;
    },
    fila: (tarefa) => emFila(contaOnr(), 'ri-certidao-tipo-pedido', tarefa),
    abandonada: () => req?.abandonada?.() === true,
    pedir: (c, extra) => comPagina(async (page) => {
      await restaurarSessao(page);
      return pedirCertidaoTipo(page, c, extra);
    }),
  }),
  // Pedido de ORÇAMENTO por tipo (R$ 0 no portal; o cartório orça depois), mesmo portão e autorização própria.
  'POST /onr/certidao-tipo/orcamento': async (corpo, req) => rotaOrcamentoTipo(corpo, {
    ler: lerIntencaoTipo,
    permitido: certidaoTiposPermitida,
    abandonada: () => req?.abandonada?.() === true,
    autorizar: async () => {
      const aut = await atoAutorizado({ rota: 'certidao-tipo-orcamento', chave: corpo.chave_idempotencia, valor: 0 });
      if (!aut.ok) log.aviso('pedido RECUSADO: sem autorização da produção', { rota: 'certidao-tipo-orcamento', motivo: aut.motivo });
      return aut;
    },
    fila: (tarefa) => emFila(contaOnr(), 'ri-certidao-tipo-orcamento', tarefa),
    pedir: (c) => comPagina(async (page) => {
      await restaurarSessao(page);
      return pedirOrcamentoTipo(page, c);
    }),
  }),
  'POST /onr/certidao-tipo/estado': async (corpo) => (await estadoTipo(String(corpo.chave_idempotencia ?? ''))) ?? { estado: 'PEDIDO_INVALIDO' },

  // Pesquisa Qualificada (`/CE/`), F1: MEDIÇÃO dos passos 1 a 4 sem enviar o CPF. Passo proibido derruba
  // a rota antes de navegar e a rede aborta toda requisição que leve ao débito (ver `ce-medir.js`).
  'POST /onr/ce/medir': async (corpo, req) => emFila(contaOnr(), 'ri-ce-medir', () =>
    seNaoAbandonada(req, 'ri-ce-medir', () => comPagina(async (page) => {
      await restaurarSessao(page);
      return prazoVm(() => medirCE(page, { uf: corpo.uf, passos: Array.isArray(corpo.passos) ? corpo.passos : [] }), 85000);
    }))),

  // Cotação da pesquisa qualificada: cidade + cartórios (ordinais), total por cartório com ISS. R$ 0, leitura.
  'POST /onr/ce/preparar': async (corpo, req) => emFila(contaOnr(), 'ri-ce-preparar', () =>
    seNaoAbandonada(req, 'ri-ce-preparar', () => comPagina(async (page) => {
      await restaurarSessao(page);
      const p = await prazoVm(() => prepararCE(page, { uf: corpo.uf, municipio: corpo.municipio, cartorios: corpo.cartorios }), 85000);
      return { ...p, pedido_permitido: cePermitido() };
    }))),

  // 🔴 O ATO PAGO da pesquisa qualificada: o "Finalizar" do CPF debita sem tela de confirmação. Portão
  // RPA_ONR_CE_PERMITIR + autorização da produção (valor até o total aprovado). Não abandonável: depois do
  // clique, só a intenção em disco sabe se o dinheiro saiu.
  'POST /onr/ce/pedido': async (corpo, req) => rotaPedidoCE(corpo, {
    permitido: cePermitido,
    guardado: (chave) => estadoCE(chave),
    autorizar: async () => {
      const aut = await atoAutorizado({ rota: 'ce-pedido', chave: corpo.chave_idempotencia, valor: corpo.total_autorizado ?? null });
      if (!aut.ok) log.aviso('ato pago RECUSADO: sem autorização da produção', { rota: 'ce-pedido', motivo: aut.motivo });
      return aut;
    },
    fila: (tarefa) => emFila(contaOnr(), 'ri-ce-pedido', tarefa),
    abandonada: () => req?.abandonada?.() === true,
    pedir: (c, extra) => comPagina(async (page) => {
      await restaurarSessao(page);
      return pedirCE(page, c, extra);
    }),
  }),
  // Leitura local da intenção da pesquisa qualificada: é ASSIM que se confere um pedido, nunca re-postando.
  // Pesquisa qualificada depois do envio (07/12/2026): a listagem do ONR, R$ 0, só leitura.
  'POST /onr/ce/listagem': async (corpo, req) => emFila(contaOnr(), 'ri-ce-listagem', () =>
    seNaoAbandonada(req, 'ri-ce-listagem', () => comPagina(async (page) => {
      await restaurarSessao(page);
      return prazoVm(() => listarCE(page, { protocolo: corpo.protocolo ?? null }), 70000);
    }))),
  'POST /onr/ce/estado': async (corpo) => (await estadoCE(String(corpo.chave_idempotencia ?? ''))) ?? { estado: 'PEDIDO_INVALIDO' },

  // Monitor Registral: preparo até a confirmação (R$ 0), o "Concluir Pedido" atrás de portão + autorização, e a
  // listagem dos pedidos para conferir status e reconciliar. docs/provedores/onr/produtos-novos.md
  'POST /onr/mr/preparar': async (corpo, req) => emFila(contaOnr(), 'ri-mr-preparar', () =>
    seNaoAbandonada(req, 'ri-mr-preparar', () => comPagina(async (page) => {
      await restaurarSessao(page);
      const p = await prazoVm(() => prepararMR(page, corpo), 85000);
      return { ...p, pedido_permitido: mrPermitido() };
    }))),
  'POST /onr/mr/pedido': async (corpo, req) => rotaPedidoCE(corpo, {
    permitido: mrPermitido,
    guardado: (chave) => estadoMR(chave),
    autorizar: async () => {
      const aut = await atoAutorizado({ rota: 'mr-pedido', chave: corpo.chave_idempotencia, valor: corpo.valor_autorizado ?? null });
      if (!aut.ok) log.aviso('ato pago RECUSADO: sem autorização da produção', { rota: 'mr-pedido', motivo: aut.motivo });
      return aut;
    },
    fila: (tarefa) => emFila(contaOnr(), 'ri-mr-pedido', tarefa),
    abandonada: () => req?.abandonada?.() === true,
    pedir: (c, extra) => comPagina(async (page) => {
      await restaurarSessao(page);
      return pedirMR(page, c, extra);
    }),
  }),
  // e-Protocolo: preparo até a confirmação com a prenotação (sem custo, mas cria o rascunho no ONR: só com título e
  // partes reais do cliente), o "Concluir" atrás de RPA_ONR_EP_PERMITIR + autorização, e a intenção guardada.
  'POST /onr/ep/preparar': async (corpo, req) => emFila(contaOnr(), 'ri-ep-preparar', () =>
    seNaoAbandonada(req, 'ri-ep-preparar', () => comPagina(async (page) => {
      await restaurarSessao(page);
      const p = await prazoVm(() => prepararEP(page, corpo, { chave: String(corpo.chave_idempotencia ?? 'cotacao'), telefone: telefoneDaConta }), 200000);
      const { botao, ...resto } = p;
      return { ...resto, pedido_permitido: epPermitido() };
    }))),
  'POST /onr/ep/pedido': async (corpo, req) => rotaPedidoCE(corpo, {
    permitido: epPermitido,
    guardado: (chave) => estadoEP(chave),
    autorizar: async () => {
      const aut = await atoAutorizado({ rota: 'ep-pedido', chave: corpo.chave_idempotencia, valor: corpo.valor_autorizado ?? null });
      if (!aut.ok) log.aviso('ato pago RECUSADO: sem autorização da produção', { rota: 'ep-pedido', motivo: aut.motivo });
      return aut;
    },
    fila: (tarefa) => emFila(contaOnr(), 'ri-ep-pedido', tarefa),
    abandonada: () => req?.abandonada?.() === true,
    pedir: (c, extra) => comPagina(async (page) => {
      await restaurarSessao(page);
      return pedirEP(page, c, extra);
    }),
  }),
  'POST /onr/ep/estado': async (corpo) => (await estadoEP(String(corpo.chave_idempotencia ?? ''))) ?? { estado: 'PEDIDO_INVALIDO' },
  // e-Protocolo depois do protocolo (06/12/2026): a listagem do ONR, R$ 0, só leitura.
  'POST /onr/ep/listagem': async (corpo, req) => emFila(contaOnr(), 'ri-ep-listagem', () =>
    seNaoAbandonada(req, 'ri-ep-listagem', () => comPagina(async (page) => {
      await restaurarSessao(page);
      return prazoVm(() => listarEP(page, { protocolo: corpo.protocolo ?? null }), 70000);
    }))),
  'POST /onr/mr/estado': async (corpo) => (await estadoMR(String(corpo.chave_idempotencia ?? ''))) ?? { estado: 'PEDIDO_INVALIDO' },
  'POST /onr/mr/listagem': async (corpo, req) => emFila(contaOnr(), 'ri-mr-listagem', () =>
    seNaoAbandonada(req, 'ri-mr-listagem', () => comPagina(async (page) => {
      await restaurarSessao(page);
      return prazoVm(() => listarMR(page, { protocolo: corpo.protocolo ?? null }), 70000);
    }))),

  // Cadeia dominial (tipo 18): preparo e pedido a R$ 0, e o orçamento que o cartório informa depois.
  'POST /onr/cadeia/preparar': async (corpo, req) => emFila(contaOnr(), 'ri-cadeia-preparar', () =>
    seNaoAbandonada(req, 'ri-cadeia-preparar', () => comPagina(async (page) => {
      await restaurarSessao(page);
      try {
        const p = await prazoVm(() => prepararCadeia(page, corpo), 85000);
        return { estado: 'SUCESSO', cns: p.cns, prazo: p.prazo, finalidades: p.finalidades, pedido_permitido: cadeiaPermitida() };
      } catch (e) {
        if (/TIPO_INDISPONIVEL/.test(String(e?.message))) return { estado: 'TIPO_INDISPONIVEL' };
        throw e;
      }
    }))),
  'POST /onr/cadeia/pedido': async (corpo) => {
    if (!cadeiaPermitida()) return { estado: 'PROTOCOLO_DESLIGADO' };
    const aut = await atoAutorizado({ rota: 'cadeia-pedido', chave: corpo.chave_idempotencia, valor: 0 });
    if (!aut.ok) {
      log.aviso('pedido RECUSADO: sem autorização da produção', { rota: 'cadeia-pedido', motivo: aut.motivo });
      return { estado: 'NAO_AUTORIZADO', motivo: aut.motivo };
    }
    return emFila(contaOnr(), 'ri-cadeia-pedido', () => comPagina(async (page) => {
      await restaurarSessao(page);
      return pedirCadeia(page, corpo);
    }));
  },
  'POST /onr/cadeia/carrinho': async (corpo, req) => emFila(contaOnr(), 'ri-cadeia-carrinho', () =>
    seNaoAbandonada(req, 'ri-cadeia-carrinho', () => comPagina(async (page) => {
      await restaurarSessao(page);
      return prazoVm(() => orcamentoCadeia(page, { protocolo: String(corpo.protocolo ?? ''), matricula: String(corpo.matricula ?? '') }), 150000);
    }))),
  // 🔴 O único ato que debita a conta ONR na cadeia dominial: autorização da produção até o valor aprovado.
  'POST /onr/cadeia/quitar': async (corpo, req) => {
    if (!cadeiaPermitida()) return { estado: 'PROTOCOLO_DESLIGADO' };
    const autorizar = () => atoAutorizado({ rota: 'cadeia-quitar', chave: corpo.chave_idempotencia, valor: Number(corpo.valor) });
    const aut = await autorizar();
    if (!aut.ok) {
      log.aviso('quitação RECUSADA: sem autorização da produção', { rota: 'cadeia-quitar', motivo: aut.motivo });
      return { estado: 'NAO_AUTORIZADO', motivo: aut.motivo };
    }
    // Autorização e abandono conferidos DE NOVO dentro da fila, logo antes do ato.
    return emFila(contaOnr(), 'ri-cadeia-quitar', () => comPagina((page) => quitarComGuardas({
      abandonada: () => req?.abandonada?.() === true, autorizar,
      restaurar: () => restaurarSessao(page), quitar: () => quitarCadeia(page, corpo),
    })));
  },

  'POST /onr/vm/listagem': async (corpo, req) => emFila(contaOnr(), 'vm-listagem', () =>
    seNaoAbandonada(req, 'vm-listagem', () => comPagina(async page => {
      await restaurarSessaoVm(page);
      return listarVm(page, { protocolo: String(corpo.protocolo ?? '').trim() || null,
        desde: String(corpo.desde ?? '').trim() || null, ate: String(corpo.ate ?? '').trim() || null });
    }))),
  'POST /onr/vm/documento': async (corpo, req) => emFila(contaOnr(), 'vm-documento', () =>
    seNaoAbandonada(req, 'vm-documento', () => comPagina(async page => {
      await restaurarSessaoVm(page);
      return documentoVm(page, { protocolo: String(corpo.protocolo ?? ''), anexoId: String(corpo.anexo_id ?? '') });
    }))),
  'POST /onr/vm/preparar': async (corpo, req) => emFila(contaOnr(), 'vm-preparar', () =>
    seNaoAbandonada(req, 'vm-preparar', () => comPagina(async page => {
      await restaurarSessaoVm(page);
      await listarVm(page);
      const p = await prazoVm(() => prepararFormularioVm(page, corpo), 85000);
      return { estado: 'SUCESSO', saldo: p.saldo, emolumento: p.emolumento, captcha: p.captcha,
        url: p.url, pedido_permitido: pedidoVmPermitido() };
    }))),
  'POST /onr/vm/pedido': async corpo => {
    if (!pedidoVmPermitido()) return { estado: 'PROTOCOLO_DESLIGADO' };
    const aut = await atoAutorizado({ rota: 'vm', chave: corpo.chave_idempotencia, valor: corpo.emolumento ?? null });
    if (!aut.ok) {
      log.aviso('ato pago RECUSADO: sem autorização da produção', { rota: 'vm', motivo: aut.motivo });
      return { estado: 'NAO_AUTORIZADO', motivo: aut.motivo };
    }
    // Ato não é abandonado após cliente HTTP desconectar: intenção/protocolo continuam duráveis.
    return emFila(contaOnr(), 'vm-pedido', () => comPagina(async page => {
      await restaurarSessaoVm(page);
      return pedirVm(page, corpo);
    }));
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
    const aut = await atoAutorizado({ rota: 'pnb-pesquisa', chave: corpo.chave_autorizacao });
    if (!aut.ok) {
      log.aviso('ato pago RECUSADO: sem autorização da produção', { rota: 'pnb-pesquisa', motivo: aut.motivo });
      throw new FalhaRpa(CODIGO.CREDENCIAL_RECUSADA, `NAO_AUTORIZADO: ${aut.motivo}`);
    }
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
  //
  // Resultado já baixado inteiro (cache em disco, `cacheEmDisco`) volta na hora, SEM entrar na fila:
  // ler um arquivo não disputa o navegador da conta, e é justamente a chamada que chega depois de um
  // download longo que o Laravel abandonou aos 9 min.
  'POST /onr/pnb/resultado': async (corpo, req) => {
    const conta = contaOnr();
    const slug = String(corpo.slug ?? '');
    const cache = cacheEmDisco(slug);
    const pronto = cache ? (await cache.ler())?.final : null;
    if (pronto) {
      log.info('resultado servido do cache em disco', { slug, itens: pronto.itens?.length ?? 0 });
      return { estado: ESTADO.SUCESSO, status: pronto.status_pesquisa ?? 'Respondido', resultado: pronto };
    }

    return emFila(conta, 'pnb-resultado', () =>
      seNaoAbandonada(req, 'pnb-resultado', () => comPagina(async (page) => {
        const sessao = await cunharSessao(page, { margemMs: MARGEM_DOWNLOAD_MS });
        const r = await resultadoSeRespondido(page, sessao, slug, { cache });

        return { estado: ESTADO.SUCESSO, status: r.status ?? null, resultado: r.resultado };
      })),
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
    const aut = await atoAutorizado({ rota: 'pnb-pagar', chave: corpo.cobrancaId ?? corpo.cobranca_uuid });
    if (!aut.ok) {
      log.aviso('ato pago RECUSADO: sem autorização da produção', { rota: 'pnb-pagar', motivo: aut.motivo });
      throw new FalhaRpa(CODIGO.CREDENCIAL_RECUSADA, `NAO_AUTORIZADO: ${aut.motivo}`);
    }
    const conta = contaOnr();
    return emFila(conta, 'pnb-pagar', () =>
      comPagina(async (page) => ({
        estado: ESTADO.SUCESSO,
        ...(await pagarPendente(page, {
          slug: String(corpo.slug ?? ''),
          cobrancaId: String(corpo.cobrancaId ?? corpo.cobranca_uuid ?? ''),
          // Só `false` explícito solta a fila antes da resposta: chamador antigo segue esperando.
          esperar: corpo.esperar !== false,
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

  /*
   * PJe — consulta pública processual. LEITURA PURA: não protocola, não emite, não gasta
   * emolumento. Por isso não há trava de ato aqui, ao contrário de ONR/TJMG/CNDT.
   *
   * Contrato e medições: docs/plataforma/rpa/pje-consulta-publica.md
   *
   * A fila é por TRIBUNAL, não global: uma varredura demorada no TRF1 não pode segurar uma consulta
   * ao TJMG, e são servidores públicos distintos — serializar entre eles só desperdiça janela.
   */

  /** Relação de processos de uma parte por CPF/CNPJ. `fichas: true` abre cada processo (caro). */
  'POST /pje/processos': async (corpo) => {
    const tribunal = String(corpo.tribunal ?? '').trim().toLowerCase();
    const documento = String(corpo.documento ?? '').trim();

    if (tribunal === '' || documento === '') {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'tribunal e documento são obrigatórios');
    }

    return emFila(`pje:${tribunal}`, 'pje-processos', () =>
      comPagina((page) => pjePorDocumento(page, { tribunal, documento, abrirFichas: corpo.fichas === true })),
    );
  },

  /** UM processo pelo número CNJ — o caminho do monitoramento de movimentações. */
  'POST /pje/processo': async (corpo) => {
    const tribunal = String(corpo.tribunal ?? '').trim().toLowerCase();
    const numero = String(corpo.numero ?? '').trim();

    if (tribunal === '' || numero === '') {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'tribunal e numero são obrigatórios');
    }

    return emFila(`pje:${tribunal}`, 'pje-processo', () =>
      comPagina((page) => pjePorNumero(page, { tribunal, numero })),
    );
  },

  /*
   * Tribunais que ESTE container sabe consultar.
   *
   * 🔴 Existe para o Laravel não prometer cobertura que o container não tem. Sem isto, ligar uma
   * fonte nova exigiria manter a lista nos dois lados — e listas paralelas divergem, que é
   * exatamente como se vende monitoramento de tribunal que nunca é consultado.
   */
  'POST /pje/portais': async () => ({ estado: ESTADO.SUCESSO, portais: pjePortais() }),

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

  'POST /onr/canario': async () => {
    const conta = contaOnr();
    // O isolamento de contexto (agora sempre ligado, ver navegador.js) é o que faz o canário medir
    // a tela PÚBLICA mesmo com sessão viva — sem ele, viraria alarme falso diário.
    return emFila(conta, 'canario', () => comPagina((page) => canario(page, { conta })));
  },
};

const servidor = createServer(async (req, res) => {
  // O cliente desistiu antes da resposta? (o Laravel corta a chamada pelo timeout dele). Quem
  // consulta isto é `seNaoAbandonada`, só nas rotas de LEITURA.
  let clienteSaiu = false;
  res.on('close', () => {
    if (!res.writableEnded) clienteSaiu = true;
  });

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
    const saida = await rota(corpo, { abandonada: () => res.destroyed || res.socket?.destroyed === true || clienteSaiu });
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
