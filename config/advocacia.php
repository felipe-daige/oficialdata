<?php

// Fontes com contrato, parâmetros do fluxo por pessoa, payload 200/611/612 e comprovantes
// validados em smoke real. São públicas por padrão; o admin ainda pode ocultá-las em
// `fonte_precos.ativo=false`, e o gate global InfoSimples continua obrigatório.
$fontesPublicasValidadas = [
    // Mapa da propriedade rural: provada em produção em 24/12/2026, R$ 0 (docs/provedores/geo-publico/smokes.md).
    'mapa_propriedade',
    // Embargos e autos ambientais: provada em produção em 24/12/2026, R$ 0 (docs/provedores/geo-publico/smokes.md).
    'ambiental_documento',
    // Garantia-Safra: provada em produção em 24/12/2026, R$ 0 (docs/provedores/cgu/smokes.md).
    'garantia_safra',
    'certidao_tjgo_civel_1g_pf',
    'certidao_tjgo_criminal_1g_pf',

    'certidao_tjgo_civel_2g_pf',
    'certidao_tjgo_criminal_2g_pf',
    'certidao_tjgo_civel_2g_pj',
    'certidao_tjgo_criminal_2g_pj',

    // TJES: liberadas em 2026-11-05 depois do smoke PJ ponta a ponta nos dois graus (certidões
    // 2026626473 e 2026626504, R$ 0,00). PF segue no catálogo porque o formulário a aceita, mas a
    // origem confere o nome da mãe contra o cadastro e recusa divergência — recusa é `fatal` sem
    // cobrança, com a frase da origem na tela. Ver docs/provedores/tjes/smokes.md.
    'certidao_tjes',
    'certidao_tjes_civel_2g',
    'certidao_tjes_criminal_2g',

    // TJTO: só emissão automática com PDF/verificador; manual estorna (contrato do tribunal).
    'certidao_tjto_civel_1g',
    'certidao_tjto_criminal_1g',
    'certidao_tjto_falencia_1g',
    'certidao_tjto_execucao_fiscal_1g',
    'certidao_tjto_geral_1g',
    'certidao_tjto_tutela_curatela_1g',
    'certidao_tjto_civel_2g',
    'certidao_tjto_criminal_2g',
    'certidao_tjto_geral_2g',
    // CADIN Nacional pela Sollos (2026-10-07): dívida ativa da União, FGTS, Previdência, BB, Bacen e
    // ANM, com inscrição e situação. Fase A aprovou (docs/provedores/sollos/novas-fontes.md).
    'cadin_nacional',
    // Bureau de crédito pela Sollos (2026-10-07): score + negativações (PF #49, PJ #88) e cadastro
    // Quod (#118/#119). Fase A aprovou estas três; CCF, renda presumida e restrições dos sócios ficaram
    // de fora (docs/provedores/sollos/credito-avulsas.md).
    'credito_score_pf',
    'credito_score_pj',
    'serasa',
    'cadastro_quod',
    // Renda presumida (#83): entrou depois de 3 smokes — a base cobre parte dos CPFs (1 de 3 com dado).
    'renda_presumida',
    // Cobranças no Quod (#32/#34), do KYC de empresa e da venda avulsa administrativa no Estúdio.
    'quod_restritivo_acoes',
    // TCU — contas julgadas irregulares (PF/PJ) e o recorte eleitoral (só CPF), fontes NOVAS sem
    // par na revenda. Portal público do TCU, R$ 0 de provedor, medido ao vivo em 2026-09-29
    // (negativas no nosso CNPJ/CPF, positiva na SISTAL, que consta da lista pública).
    'tcu_contas_irregulares',
    'tcu_contas_irregulares_eleitoral',
    // CETESB — Certidão Negativa de Débitos Financeiros (A28/A94 do Anexo III). Contrato MEDIDO em
    // 2026-09-09 (R$ 0) na página do serviço no SIGAM: 4 UFESP, requerente obrigatoriamente PESSOA
    // FÍSICA, busca pelo CNPJ base, autenticidade pública.
    // 🔴 Liberar esta fonte é um compromisso OPERACIONAL, não um gate de código: cada pedido é
    // alguém entrando no SIGAM com cadastro PF, pagando o emolumento e baixando o PDF — a origem
    // recusa requerente PJ por escrito, então conta de sistema não resolve. Autorizado pelo dono do
    // produto em 2026-09-09.
    'cetesb_cnd',
    // JUCESP — busca inversa do sócio pelo NOSSO robô, R$ 0,00 de provedor. Caminho DIRETO da
    // `jucesp_nire_socio` paga (R$ 0,28): mesma origem, mesmo dado, sem intermediário.
    //
    // ✅ PARIDADE MEDIDA em 2026-09-09, mesmo alvo e mesmo dia: as MESMAS 7 empresas, mesmos NIREs.
    // Destravar as INATIVAS foi obrigatório — no padrão o portal devolve 4 das 7.
    //
    // 🔴 Desligar esta chave é a SAÍDA DE EMERGÊNCIA: `pronta()` vira false, a troca deixa de
    // acontecer e a paga volta a rodar, sem deploy. Mesmo desenho do TJSP.
    'jucesp_nire_socio_direta',
    // JUCESP — busca INVERSA do sócio (A11/A76 do Anexo III). ✅ POSITIVO PROVADO em 2026-09-09:
    // `200` com SETE empresas para o sócio das 20.000 cotas da SD STUDENT TRAVEL LTDA.
    //
    // 🔴 Passou 6 semanas fora da vitrine, e por 5 `612` BILLABLE, por um defeito NOSSO: mandávamos
    // o documento em dígitos crus onde a origem lê MÁSCARA. Medido no portal logado com o nosso
    // certificado A1, no mesmo campo `txtDocumentoSocio` que a origem preenche por baixo:
    // `23004658844` devolve "Resultados 0 - 0 de 0" e `230.046.588-44` devolve "1 - 4 de 4".
    // A conclusão anterior ("a fonte está quebrada, é bug do provedor") estava ERRADA.
    // Travado por `JucespNireSocioFonteTest > o documento vai COM MÁSCARA`.
    'jucesp_nire_socio',
    // CEAT DIGITAL — o acervo ELETRÔNICO (PJe) do TRT, irmão do físico. Smoke pago 2026-09-09
    // (Itaú, TRT2): `200`, R$ 0,24, 76 ações em 57 varas, comprovante `.html`. **PJ só** — o
    // contrato publica `cpf`, mas o smoke foi CNPJ e `aceitaPessoa()` segue o gate de env.
    // 🔴 A origem conta VARAS em `total_processos` (57 sobre 76 processos): a fonte reconta pelo
    // que a certidão lista. Fecha A64/A130 do Anexo III de antecessores.
    'ceat_trt_digital',
    // Caminho DIRETO dela (app de certidões do PJe de cada TRT), LIGADO em 2026-09-28: 5 emissões
    // reais pelo provider, 5 captchas aceitos de primeira (TRT3, 10, 15, 23 + 1 manual), 9–29 s,
    // R$ 0,015 cada. Cobre 11 TRTs pelo IPv4 da VPS — a revenda publicava o digital só em 3. Tirar
    // daqui devolve a CEAT Digital à revenda sem deploy. Ver docs/plataforma/camada-consultas/ceat-trt-direta.md.
    'ceat_trt_digital_direta',
    // Caminho DIRETO da `ceat_trt` (a "física") nos 11 TRTs cuja CEAT oficial é o próprio app do PJe
    // — mesmo documento que a revenda entregava ali. Os TRTs com sistema próprio seguem na revenda.
    'ceat_trt_direta',
    // GeoSampa — melhoramento viário por SQL. PROVADA contra a origem viva em 2026-09-08, nos TRÊS
    // desfechos e a custo R$ 0: incide (SQL 001.001.0002 → Decreto-Lei 105/1941), não incide
    // (099.024.0025) e lote fora da base (999.999.9999 → `erro_participante`, que estorna).
    'geosampa_melhoramento_viario',
    // GeoSampa — tombamento nas 3 esferas por SQL. Smoke real em 2026-09-08 (R$ 0): lote
    // 018.064.0017 volta TOMBADO (ZEPEC-097, nível P3, RES. CONPRESP 22/16) e em área envoltória
    // municipal e estadual, com o IPHAN vazio — os quatro caminhos da camada exercitados de uma vez.
    'geosampa_tombamento',
    // GeoSampa — passivo ambiental POR IMÓVEL. Smoke real 2026-09-08 (R$ 0). É a irmã espacial da
    // `cetesb_areas_contaminadas` (que casa por NOME e devolve indício): esta responde sobre o LOTE,
    // que é o que decide numa compra e venda — a responsabilidade acompanha o imóvel.
    'geosampa_areas_contaminadas',
    // GeoSampa — restrição geotécnica do terreno. Smoke real 2026-09-08 (R$ 0). A unidade da carta
    // é CARACTERIZAÇÃO (todo lote coberto tem uma); restrição são solo mole e área de risco com
    // grau R1..R4. `AREA ENCERRADA` fica no histórico e não conta.
    'geosampa_geotecnico',
    // GeoSampa — desapropriação (DUP/DIS + plantas expropriatórias). Smoke real 2026-09-08 (R$ 0).
    // 🔴 `dt_vigencia_dispositivo_legal` é ENTRADA EM VIGOR, não caducidade (mesmo ano do decreto
    // em 3.605 de 3.786). A caducidade é inferência LEGAL do ano — 5 anos, art. 10 do DL 3.365/41.
    // Sem isso o acervo, que começa em 1917, acusava 3 de 3 lotes no smoke.
    'geosampa_desapropriacao',
    // GeoSampa — Metrô e CPTM (A39/A40). Smoke real 2026-09-08 (R$ 0): lote 308.126.0001 sob a
    // LINHA 6 - LARANJA projetada. 🔴 TRIAGEM: a planilha pede protocolo do Metrô/CPTM, e a camada
    // não o entrega — a ressalva vai em toda resposta, inclusive na negativa.
    'geosampa_metro_cptm',
    // 🔴 Achadas varrendo as 477 camadas do WFS em 2026-09-09 — a planilha do cliente não pede
    // nenhuma das duas, e a primeira é a mais grave da família. Provadas contra a origem viva no
    // mesmo dia, R$ 0, com controle positivo E negativo:
    //  - `geosampa_imovel_notificado` (005.082.0042, Av. da Liberdade 338): 1 notificação,
    //    "NAO EDIFICADO", IPTU progressivo = Sim. Casa por `cd_sql_imovel_notificado`, que guarda o
    //    SQL SEM o dígito (10 caracteres) — mandar 11 devolve zero, e zero aqui viraria "não
    //    notificado".
    //  - `geosampa_vegetacao_significativa` (248.230.0012, Tv Tropicana 160): 1 registro,
    //    levantamento de 1988. A coluna do lote chama `cd_lote_fiscal`, não `cd_lote`.
    //
    // ⚠️ `geosampa_tca` fica DE FORA: o desfecho negativo está provado, mas o POSITIVO não — em 3
    // lotes cujo polígono encosta (0,5 m) num polígono de TCA, a fonte devolveu NAO_ENCONTRADO.
    // Enquanto isso não for explicado, liberá-la seria vender um "não incide" que pode ser defeito
    // de filtro, e não resposta da base. Ver docs/provedores/prefeitura-sp/geosampa.md.
    'geosampa_imovel_notificado',
    'geosampa_vegetacao_significativa',
    // 🟢 Destravada em 2026-09-09, DEPOIS de explicado o "não incide" que a mantinha gateada: o
    // índice espacial da camada não responde a POLÍGONO contra polígono — só a ponto e a caixa. O
    // filtro virou `bbox` e o controle positivo fechou (lote 186.006.3274, R. dos Piemonteses: 6
    // TCAs da mesma incorporadora, com 150 e 35 árvores cortadas e 349 e 131 de plantio devido).
    // ⚠️ A envoltória sobre-seleciona e o texto diz "pode incidir" — nunca "incide".
    'geosampa_tca',
    // TJSP — certidão cível de 1º grau NO EPROC (`pedido-civel` + `instancia=1` → `obter-cert-1grau`).
    //
    // 🔴 Voltou à vitrine em 2026-09-10, e o que a segurava fora era um DIAGNÓSTICO ERRADO nosso,
    // não a origem. Ela saiu em 2026-07-31 porque a etapa 2 estava `615` (a etapa 1 cobra, e não
    // havia como entregar) — isso acabou: em 2026-09-08 a sonda mediu `608`, erro de NEGÓCIO, com a
    // origem processando. Só que ela continuou fora por uma segunda razão, e essa era falsa: a de
    // que duplicava a `certidao_tjsp_civel`. **São bases diferentes** — aquela é SAJ, esta é eproc,
    // e o TJSP manda complementar uma com a outra desde 31/03/2025. Enquanto isso valeu, a cível e
    // a de falências que vendíamos entregavam METADE do acervo, sem o cliente ter como saber.
    // Medido a R$ 0 em 2026-09-10: docs/verticais/imobiliaria/anexo-antecessores-sp.md#eproc.
    //
    // ⚠️ Exige credencial do SOLICITANTE (GOV.BR de sistema hoje, A1 do usuário quando a custódia
    // existir) — sem ela `pronta()` é false e a fonte fica INDISPONÍVEL, nunca cobrando. E o nome do
    // titular da credencial sai IMPRESSO na certidão do cliente ("Solicitado por: …"), conferido no
    // PDF da certidão 2488753.
    'certidao_tjsp',
    // TJSP — criminal de 1º grau NO EPROC (`pedido-criminal`, sem `instancia` → `obter-cert-1grau`).
    // Linhas A52/A118 do Anexo III. Está aqui porque `FonteGovBrInfoSimples::pronta()` exige esta
    // lista para a fonte sequer executar — e QUEM SEGURA A VENDA é `fontes_janela_admin`, onde ela
    // também está: só admin seleciona, até alguém abrir o PDF e ler se ela responde pelo eproc ou
    // repete o SAJ da `certidao_tjsp_criminal`. As duas listas fazem coisas diferentes, e é o mesmo
    // par que `obito_registro`/`certidao_obito` já usam.
    'certidao_tjsp_criminal_eproc',
    // TJSP — as 5 certidões de DISTRIBUIÇÃO (família `pedido-certidao` → `obter-certidao`).
    // PROVADAS ponta a ponta em 2026-08-30: os 5 pedidos protocolados e BAIXADOS na primeira
    // conferência (certidões 4276280/84/4276313/14/15), PDF com fé pública, "NADA CONSTAR" em
    // todas, e a natureza de cada PDF conferida contra o `modelo` pedido. Sem GOV.BR, sem A1.
    'certidao_tjsp_falencias',
    'certidao_tjsp_inventarios',
    'certidao_tjsp_civel',
    'certidao_tjsp_criminal',
    'certidao_tjsp_execucao_penal',
    // Os caminhos DIRETOS das mesmas 5 (SAJ lido por nós), liberados em 2026-09-11 para a
    // CONFERÊNCIA: o motor baixa por `realizarDownload.do` o pedido protocolado, venha de onde vier.
    // Provado: PDF das 5 naturezas aberto e conferido, e o pedido #30 conferido ponta a ponta em
    // produção (certidão 4593223, md5 idêntico ao baixado por curl). O PROTOCOLO não liga por aqui
    // — tem chave própria, `consultas.providers.saj_certidoes.protocolo_direto`.
    // Saída de emergência: tirar daqui + `config:cache` devolve a conferência à revenda.
    'certidao_tjsp_falencias_direta',
    'certidao_tjsp_inventarios_direta',
    'certidao_tjsp_civel_direta',
    'certidao_tjsp_criminal_direta',
    'certidao_tjsp_execucao_penal_direta',
    // ONR PJ: conferência gratuita homologada com VM031239928 (lote 901).
    // O protocolo próprio tem portões separados, fechados por padrão em Laravel e Node.
    'registradores_matricula_direta',
    // Inteiro teor: conferência própria homologada no #85 em 10/10/2026, sem gasto.
    // Sessão/configuração indisponível vira retry próprio; o protocolo continua na revenda.
    // Desligar exige tirar esta liberação e atualizar cache/reciclar workers conscientemente.
    'registradores_certidao_direta',
    // TJMS — a certidão cível do estado, liberada em 2026-09-11 junto com o caminho direto. A vendida
    // estava construída e NUNCA liberada (nenhuma chamada, nenhum pedido, R$ 0,00 de histórico), então
    // isto ABRE venda nova em vez de trocar o custo de algo que já vendia. Provada ponta a ponta pelo
    // caminho próprio: pedido 10678723 → certidão 596652, NEGATIVA, com o PDF aberto e conferido.
    'certidao_tjms',
    'certidao_tjms_direta',
    // As 3 do EPROC do TJSP, liberadas em 2026-09-18 (pendência #38) para a CONFERÊNCIA.
    //
    // `certidoes.tjsp.jus.br/certidao/download` entrega o PDF a quem tem o número do pedido e o
    // documento do titular, sem login e sem captcha efetivo — provado nos TRÊS pedidos que a
    // REVENDA protocolou (2502822, 2515707 e 2488753). PROTOCOLAR exige a conta GOV.BR prata/ouro
    // do dono, e tem gate próprio além desta liberação: `eproc_certidoes.protocolo_direto` + sessão
    // gov.br viva (`protocoloPronto()`, contrato medido em 2026-09-29, `certidoes-govbr-eproc.md`
    // §4.2.3). Sem os dois, a etapa 1 sai pela revenda.
    //
    // Efeito no ciclo: R$ 0,52 → R$ 0,28 por certidão (some o `obter-cert-1grau` de R$ 0,24).
    // Saída de emergência: tirar daqui + `config:cache` devolve a conferência à revenda, sem deploy.
    'certidao_tjsp_direta',
    'certidao_tjsp_civel_2grau_direta',
    'certidao_tjsp_criminal_eproc_direta',
    // TJAL, 2026-09-12 — as 3 primeiras certidões de tribunal que nascem SEM revenda por
    // baixo: não existe slug `tribunal/tjal/*` no catálogo da InfoSimples. Estão aqui
    // porque `pronta()` da base SAJ exige esta lista para a fonte executar; quem SEGURA A
    // VENDA é `fontes_janela_admin`, onde as três também estão até o primeiro PDF ser
    // aberto e conferido. Mesmo par de listas de `certidao_tjsp_criminal_eproc`.
    'certidao_tjal_civel',
    'certidao_tjal_criminal',
    'certidao_tjal_falencia',
    // TJMS, 2026-09-22 — os 4 modelos que faltavam (criminal, falência, crime militar,
    // inventários), mesmo produto SAJ do cível já vendido, sem revenda por baixo. Estão aqui
    // porque `pronta()` da base SAJ exige esta lista para a fonte executar; quem SEGURA A VENDA é
    // `fontes_janela_admin`, onde os quatro também estão até o primeiro PDF de cada um ser aberto
    // e conferido. Mesmo par de listas do TJAL.
    'certidao_tjms_criminal',
    'certidao_tjms_falencia',
    'certidao_tjms_crime_militar',
    'certidao_tjms_inventarios',
    // TJRS, 2026-09-14 — portal público, sem captcha e sem revenda. Estão aqui porque `pronta()`
    // exige esta lista para a fonte executar; quem SEGURA A VENDA é `fontes_janela_admin`, onde as
    // duas ficam até o primeiro lote real ser conferido na tela.
    'certidao_tjrs_civel',
    'certidao_tjrs_falencia',
    'certidao_tjrs_familia',
    'certidao_tjrs_orfanologica',
    'certidao_tjrs_insolvencia',
    'certidao_tjrs_execucao_patrimonial',
    'certidao_tjrs_execucao_fiscal',
    'certidao_tjrs_folha_corrida',
    'certidao_tjrs_criminal',
    'certidao_tjrs_inelegibilidade_criminal',
    'certidao_tjrs_inelegibilidade_civel',
    // TJDFT, 2026-09-15 — API pública do NUCER, síncrona, gratuita e sem captcha. Estão aqui
    // porque `pronta()` exige esta lista para a fonte executar; quem SEGURA A VENDA é
    // `fontes_janela_admin`, onde as duas ficam até a decisão comercial. Mesmo par de listas do TJRS.
    'certidao_tjdft_civel',
    'certidao_tjdft_falencia',
    'certidao_tjdft_criminal',
    'certidao_tjdft_especial',
    // TJRJ, 2026-09-17 — o CJE da Corregedoria, por robô nosso: origem gratuita (determinação do
    // CNJ), sem cadastro, e a conferência da etapa 2 sem captcha. Estão aqui porque `pronta()`
    // exige esta lista para a fonte executar; quem SEGURA A VENDA é `fontes_janela_admin`, onde as
    // duas ficam até o primeiro PDF real ser aberto e conferido. Mesmo par de listas do TJDFT.
    // 🔴 A vendida `certidao_tjrj` (revenda InfoSimples) NÃO entra aqui: segue fora do ar (`605`).
    'certidao_tjrj_civel',
    'certidao_tjrj_falencia',
    // As outras DUAS competências pedíveis do CJE (2026-09-17), a pedido do dono do produto:
    // criminal e fazendária. A 5ª do menu — `FE`, "Para Fim Especial" — NÃO é pedível: o
    // seletor de finalidade volta VAZIO nos dois ramos.
    'certidao_tjrj_criminal',
    'certidao_tjrj_fazendaria',
    // TJBA, 2026-09-17 — o Portal de Certidões novo, por API REST aberta: sem captcha no contrato,
    // sem login e SEM CUSTAS (a spec nacional dizia que a BA cobrava por guia DAJE; a medição
    // derrubou). Estão aqui porque `pronta()` exige esta lista para a fonte executar; quem SEGURA
    // A VENDA é `fontes_janela_admin`, onde as quatro ficam até o DOCUMENTO ser entregue — hoje a
    // fonte devolve veredito, processos e a URL de conferência do tribunal, mas não o PDF.
    'certidao_tjba_civel',
    'certidao_tjba_falencia',
    'certidao_tjba_criminal',
    'certidao_tjba_criminal_2g',
    'certidao_tjba_juizado_civel',
    'certidao_tjba_inventario',
    'certidao_tjba_interdicao',
    'certidao_tjba_eleitoral_2g',
    'certidao_tjba_juizado_criminal',
    // TJMG/RUPE — a certidão judicial ESTADUAL de Minas, que não existe em fornecedor nenhum.
    // PROVADA em produção 2026-08-27: solicitação 202608270035507109 protocolada e LIBERADA no
    // mesmo minuto, PDF com brasão e código de autenticação, R$ 0,00 de origem.
    'certidao_tjmg_civel',
    // TJMG/RUPE criminal — VOLTOU À VENDA em 2026-08-28, com PDF real na mão: solicitação
    // 202608280035512616, "CERTIDÃO CRIMINAL E DE EXECUÇÃO PENAL NEGATIVA", liberada no mesmo
    // minuto, R$ 0,00 de origem.
    //
    // 🔴 Ela saiu da venda mais cedo no mesmo dia porque o pedido anterior (202608280035508046)
    // devolveu uma "CERTIDÃO CÍVEL NEGATIVA" — pior que uma fonte quebrada, porque não falhava:
    // ENTREGAVA, e o "NEGATIVA" do documento cível viraria ficha criminal limpa falsa num parecer.
    // A causa NÃO era a ordem dos controles na tela (essa hipótese foi medida e refutada: o rádio
    // vivo estava em CRIMINAL). Era a espera: `esperarAjax` era um sleep cego que não garantia que a
    // resposta do RichFaces tivesse chegado, então o CLIENTE mostrava CRIMINAL enquanto o SERVIDOR
    // ficava no default. Hoje a espera exige o `onafterajax` avançar, a etapa 2 reafirma o
    // formulário inteiro antes do Salvar, e `RpaTjmgProvider::exigirNatureza` recusa a entrega se o
    // PDF liberado não for da natureza pedida. Detalhe: docs/verticais/advocacia/certidao-tjmg-rupe.md §5.4
    'certidao_tjmg_criminal',
    // Bot privado via ponte MTProto. `/cpf3` foi medido com resposta real em 2026-08-26;
    // contrato e smoke sanitizado em docs/provedores/skynet/.
    'investigativa_cpf',
    // `/nome` medido com resposta real em 2026-08-26 (fixture `tests/Fixtures/Skynet/nome.txt`):
    // `RESULTADO`, `NOME`, `CPF`, `SEXO` e `NASCIMENTO` por candidato. Já rodava e cobrava dentro
    // da investigação (`BuscarCpfPorNome`) desde então — o que faltava era a casca de `Fonte` para
    // ela poder ser vendida na vitrine.
    'busca_cpf_por_nome',
    // `/telefone` e `/email` medidos com resposta real em 2026-08-27 (fixtures `telefone.txt` e
    // `email.txt`). O `/telefone` devolve titular + endereço completo em registro ÚNICO; o
    // `/email` devolve LISTA, com os dois caminhos medidos (1 e 2 resultados).
    'titular_telefone',
    'titular_email',
    // `/placa` medido com resposta real em 2026-08-27 (fixture `tests/Fixtures/Skynet/placa.txt`):
    // proprietário e possuidor nomeados, `EMISSÃO ULTIMO CRV` e `ULTIMA ATUALIZAÇÃO` do dia
    // anterior. É o passo que confirma o dono de hoje da placa que o `historico_veicular` descobre.
    'confirmacao_veicular',
    // TJSP 1º grau lido DIRETO do e-SAJ público, R$ 0,00 — a primeira fonte gratuita que
    // SUBSTITUI uma paga em vez de complementá-la.
    //
    // Smoke de 2026-09-01, `curl` puro do `app-1` (host alemão), sem proxy/browser/captcha/login:
    // ficha `200` em ~1,8 s; relação por CNPJ `200` com 1.000 processos; "nada consta" da origem
    // reconhecido; 5 fichas em rajada sem bloqueio. Contra a fixture PAGA do MESMO processo
    // (`tjsp_primeiro_grau_por_processo.json`), todos os campos batem e as movimentações vão de
    // **5 para 105**, com teor do ato.
    //
    // ⚠️ Vale só para o TJSP. Outros hosts de e-SAJ exigem smoke próprio: na mesma medição,
    // `esaj.tjba.jus.br` e `esaj.tjsc.jus.br` recusaram conexão e `esaj.tjrn.jus.br` deu `403`.
    // ✅ LIGADA em 2026-09-01, depois de o motivo do desligamento ter caído por MEDIÇÃO.
    //
    // 🔴 O bloqueio anterior ("o portal acha 2 dos 8 processos monitorados") foi medido sobre
    // DADO DE SEED. Os 5 "processos que a InfoSimples enxerga e o portal não" são do
    // `database/seeders/VideoDemoSeeder.php` — usuário `demo.video@oficialdata.com.br`, todos
    // criados no mesmo segundo, com partes inventadas. Refeita a medição sobre os processos
    // REAIS, o portal acha 5 de 5, com 8, 45, 64, 109 e 232 movimentações.
    //
    // A cobertura foi então medida de verdade, em 99 processos reais do TJSP com movimentação
    // recente (números tirados do DJEN):
    //
    // | desfecho | qtd | quem cobre |
    // |---|---|---|
    // | ficha principal | 27 | esta fonte |
    // | ficha de incidente | 16 | esta fonte (layout próprio, tratado) |
    // | segredo de justiça | 21 | ninguém — a InfoSimples devolve registro VAZIO e cobra |
    // | nativo do eproc | 34 | esta fonte, pela consulta unificada (~R$ 0,01) |
    //
    // Provado com chamada paga real: no `4001147-48.2025.8.26.0347` (eproc) a InfoSimples devolve
    // `code 612` e cobra R$ 0,20; no `1008102-66.2025.8.26.0309` (segredo) devolve `code 200` com
    // TODOS os campos em branco e cobra R$ 0,20. Em nenhum cenário medido a origem paga entrega
    // mais que esta — e em dois ela entrega menos cobrando.
    'tjsp_esaj_primeiro_grau',
    // O outro acervo do MESMO portal (`cposg`). A ficha do 2º grau vem SEM movimentação — o
    // portal as carrega por AJAX, de 5 em 5, com cursor — e a fonte percorre até o fim: 19 atos no
    // recurso medido, contra os 5 do endpoint pago.
    //
    // ⚠️ Sem busca por documento da parte: `DOCPARTE` no `cposg` devolveu "Não existem
    // informações" para um CNPJ com 1.000 processos no 1º grau. A fonte declara isso em
    // `aceitaBuscaPorDocumento()` para o roteador não escolhê-la numa busca que sempre volta vazia.
    'tjsp_esaj_segundo_grau',
    // TJAL pelo MESMO motor, via proxy BR. Não substitui fonte paga: ABRE cobertura que não
    // existia — Alagoas não está no catálogo da InfoSimples. Smoke 2026-09-01: `200` com 2.000
    // processos na relação por CNPJ, mesmo parser do TJSP.
    'tjal_esaj_primeiro_grau',
    // TJCE, TJAC e TJAM — 2026-09-02, mesmo motor, mesma medição (contador de processos com a
    // classe CSS idêntica à do TJSP, pelo proxy BR). Cobertura NOVA: nenhum está no catálogo pago.
    'tjce_esaj_primeiro_grau',
    'tjac_esaj_primeiro_grau',
    'tjam_esaj_primeiro_grau',
    /*
     * 2º GRAU dos mesmos tribunais (2026-09-02) — o veto anterior errou o caminho E o eixo.
     *
     * O `503`/`404` anotado na config era do caminho da geração anterior: o SAJ6 mudou para
     * `cposg5` (TJAL, TJCE, TJAC, TJMS) e `cposgcr` (TJAM), e publica isso no próprio menu
     * (`/esaj/api/menus`). E a medição buscava por NÚMERO — este acervo responde por DOCUMENTO.
     *
     * `DOCPARTE` num só CNPJ, via proxy, sem captcha: TJAM 1.857 · TJMS 783 · TJAL 456 ·
     * TJCE 431 · TJAC 10. Contador na mesma classe CSS que o `ProcessoParser` já lê.
     *
     * 🔴 Isto INVERTE o que `tjsp_esaj_segundo_grau` ensinou: lá o `DOCPARTE` volta vazio e a
     * fonte declara `aceitaBuscaPorDocumento() === false`. Aquilo é medição do TJSP, não da
     * família — e por isso estes cinco não sobrescrevem nada.
     */
    'tjal_esaj_segundo_grau',
    'tjce_esaj_segundo_grau',
    'tjac_esaj_segundo_grau',
    'tjam_esaj_segundo_grau',
    // TJMS — tribunal NOVO. O 2º grau é grátis e sem captcha (783 processos).
    //
    // ✅ **O 1º grau entrou em 2026-09-11**, quando o solve do reCAPTCHA v3 foi plugado no
    // `EsajProvider::comCaptcha()`. Antes disto ele respondia o FORMULÁRIO com `200` — que o parser
    // lê como página não reconhecida —, e por isso ficava fora daqui. Smoke por `DOCPARTE` depois do
    // conserto: Itaú 500, Banco do Brasil 500, Magazine Luiza 125 (totais distintos por alvo, R$ 0,01
    // de captcha por consulta). O segundo interruptor (`ESAJ_TJMS_1G_CAPTCHA_PRONTO`) continua de pé
    // e agora nasce ligado.
    'tjms_esaj_primeiro_grau',
    'tjms_esaj_segundo_grau',
    /*
     * TRF6 pelo EPROC (2026-09-02) — não é tribunal novo, é o mesmo tribunal no acervo certo.
     *
     * 🔴 A fonte `trf6_pje_processos`, que segue registrada, devolve `nao_encontrado` para
     * processo NATIVO do TRF6: 0 de 3 no censo, contra 2 de 2 nos herdados do TRF1. Zero exceção
     * nas duas direções. E o DJEN mostra 232 de 250 publicações saindo por `eproc1g.trf6.jus.br`.
     *
     * Medido no `6024237-62.2025.4.06.3800`: **79 movimentações** (do evento 1 ao 79, sem buraco)
     * contra as 15 da janela do PJe, mais juiz, assuntos com código CNJ, 10 documentos públicos e
     * o PRAZO escrito no texto do evento.
     *
     * ⚠️ ÚNICA fonte processual com custo por chamada: ~R$ 0,015 de 2Captcha.
     */
    'trf6_eproc_processos',
    'trf6_eproc_segundo_grau',
    'tjto_sproc_historico',
    'tjto_eproc_primeiro_grau',
    'tjto_eproc_segundo_grau',
    /*
     * TJMG pelo EPROC, os dois graus — 2026-09-14. Provado do IP de produção, sem proxy: 1.000
     * processos por CNPJ em cada grau (teto declarado pelo portal), fichas com a trilha inteira
     * (64 e 135 eventos) e o prazo escrito no evento. Mesmo custo do TRF6: um captcha por consulta.
     */
    'tjmg_eproc_primeiro_grau',
    // ⚠️ Estar nesta lista é estar VENDENDO, não "construída": o `FontesSpPublicacaoTest` exige
    // que toda liberada apareça selecionável na vitrine. TJRS (`403` de borda) e TJPR (SCMPP ainda
    // exige credencial) ficam de fora até `pronta()` virar `true` — entram junto com o gate.
    'tjsc_eproc_primeiro_grau',
    'tjmg_eproc_segundo_grau',
    'tjsc_eproc_segundo_grau',
    /*
     * TJRJ pelo EPROC, os dois graus — 2026-09-17. Provado do IP de produção: 1.000 processos por
     * CNPJ em cada grau (teto declarado pelo portal), ficha com a trilha inteira e o prazo escrito
     * no evento. Custo: um Turnstile por consulta.
     *
     * ⚠️ O 2º grau sai pelo host de consulta pública (`eproc2g-cp`) e SÓ pela saída residencial —
     * o balanceador da AWS recusa o nosso datacenter. Sem proxy residencial ligado ele não nasce.
     */
    'tjrj_eproc_primeiro_grau',
    'tjrj_eproc_segundo_grau',
    // TJAC/TJMS (dois graus) e TJSE (1º): homologados em 2026-10-01; gates por portal.
    'tjac_eproc_primeiro_grau',
    'tjac_eproc_segundo_grau',
    // ✅ TJPR eproc (21/11/2026): positivo pelo Estado do PR (1º grau 1.000, no teto; 2º 85), nosso CNPJ
    // negativo nos dois graus, fichas com trilha completa; CPF em laço fechado nos dois graus no mesmo dia
    // (parte PF da relação do controle → CPF pela busca por nome → mesmos autos). docs/provedores/tjpr/eproc-smokes.md.
    'tjpr_eproc_primeiro_grau',
    'tjpr_eproc_segundo_grau',
    // ✅ TJSP eproc por CPF/CNPJ (01/12/2026), consulta avançada pública: USP 42 no 1º grau e 1 no 2º,
    // CNPJ da casa vazio, CPF em laço fechado 4 de 4. docs/provedores/tjsp/smokes.md.
    'tjsp_eproc_primeiro_grau',
    'tjsp_eproc_segundo_grau',
    'tjms_eproc_primeiro_grau',
    'tjms_eproc_segundo_grau',
    'tjse_eproc_primeiro_grau',
    'tjba_eproc_primeiro_grau',
    'tjba_saj_primeiro_grau',
    'tjba_saj_segundo_grau',
    // TRF4 (PR/RS/SC) pela Consulta Processual Unificada — ligado em 2026-10-01 depois dos smokes
    'tjba_pje_primeiro_grau',
    'tjba_projudi_primeiro_grau',
    'tjba_carteira_cnpj',
    'tjba_carteira_falencias_cnpj',
    'tjba_pje_segundo_grau',
    // por número (3 seções) e por CNPJ (1º e 2º grau). Ver docs/provedores/trf4/.
    'trf4_processos_primeiro_grau',
    'trf4_processos_segundo_grau',
    // TJSP eproc pelo índice da lista de distribuição (2026-10-02). Ver docs/produtos/monitoramento-processos/eproc-distribuicao-tjsp.md
    // Por grau desde 02/12/2026; a combinada `tjsp_eproc_distribuicao` saiu da liberação (registrada só
    // para os resultados antigos abrirem) e a vigilância lê o índice do grau dela.
    'tjsp_eproc_distribuicao_primeiro_grau',
    'tjsp_eproc_distribuicao_segundo_grau',
    /*
     * TJPR pela consulta pública do Projudi — 2026-09-21. DESCOBRE por CPF/CNPJ nos dois graus.
     * reCAPTCHA Enterprise por SCORE → SÓ pela saída residencial BR, e o pool queima sob volume.
     * 🔴 A disponibilidade DIÁRIA é do CANÁRIO (`consulta:canario-projudi`, breaker): a fonte só
     * VENDE quando o canário confirma o pool BR saudável, e sai sozinha quando queima. Estar aqui
     * é "elegível a vender", não "vendendo agora". Ver `docs/provedores/tjpr/scmpp.md`.
     */
    'tjpr_projudi_primeiro_grau',
    'tjpr_projudi_segundo_grau',
    /*
     * TJGO pela consulta pública do Projudi ("Pública processual") — 2026-09-22. DESCOBRE por
     * CPF/CNPJ, busca ÚNICA para 1º e 2º grau (a origem não marca instância por linha). Turnstile
     * via residencial — mesma trava do TJPR, sem canário/breaker próprio ainda: `pronta()` some
     * sozinha se a residencial cair, mas não há disjuntor automático por taxa de recusa. Medido em
     * produção: Banco do Brasil, 15 processos reais na página 1 de 1.945. Ver
     * docs/provedores/tjgo/projudi.md. Desde 03/12/2026 a combinada é só o motor interno
     * (monitoramento, vigilância, OAB, relatórios, busca nacional); a venda é por grau.
     */
    'tjgo_projudi_processos',
    'tjgo_projudi_processos_primeiro_grau',
    'tjgo_projudi_processos_segundo_grau',
    /*
     * TJMT pela Consulta Processual unificada — 2026-10-15. Descobre por CPF/CNPJ nos dois graus
     * (PJe, Apolo, Projudi), lê por número para o monitoramento. JSON público, sem captcha.
     * Prova técnica em docs/provedores/tjmt/smokes.md. Vende só a admin enquanto estiver em
     * `fontes_janela_admin`. Desde 01/12/2026 a combinada é só o motor interno (monitoramento,
     * vigilância, carteira OAB); a venda é por grau, nas duas linhas seguintes.
     */
    'tjmt_processos',
    'tjmt_processos_primeiro_grau',
    'tjmt_processos_segundo_grau',
    /*
     * TRF1 pela consulta pública do PJe 1.x — 2026-10-16. Descobre por CPF/CNPJ nos dois graus com
     * partição por data de autuação (teto de 30 por busca), lê por número (os dois graus) para o
     * monitoramento. Sem captcha. Prova técnica e validação pela plataforma em
     * docs/provedores/trf1/smokes.md. Vende só a admin enquanto estiver em `fontes_janela_admin`.
     */
    'trf1_pje_primeiro_grau',
    'trf1_pje_segundo_grau',
    /*
     * TJMT — certidões online do SEC, 2026-10-15: cível e criminal de 1º e 2º grau e as duas para
     * fins eleitorais, PF, grátis na origem. Prova técnica com as seis emitidas e conferidas em
     * docs/provedores/tjmt/smokes.md. Abertas ao cliente em 2026-10-15, com OK do dono do produto.
     */
    'certidao_tjmt_civel',
    'certidao_tjmt_criminal',
    'certidao_tjmt_civel_2g',
    'certidao_tjmt_criminal_2g',
    'certidao_tjmt_eleitoral_1g',
    'certidao_tjmt_eleitoral_2g',
    /*
     * TJDFT pela consulta pública do PJe **2.x** — 2026-09-19. Fecha a praça DF na pesquisa
     * processual, que até aqui só tinha certidão de distribuição.
     *
     * Provado por `curl` do egresso de produção: HTTP 200, JSON, 30 por página, `page=0,1,2` com
     * processos diferentes, teto de 300 declarado pela origem. **Sem navegador, sem captcha e sem
     * proxy** — é a fonte processual mais barata do vertical, empatada com as e-SAJ em R$ 0,00 e
     * abaixo da família eproc, que paga um captcha por consulta.
     */
    'tjdft_pje_primeiro_grau',
    // ✅ E o 2º GRAU (2026-09-19), no host `pje2i` — acervo DIFERENTE, não cópia: Apelação Cível,
    // Recurso Especial e Agravo de Instrumento, classes que não existem na relação do 1º grau.
    'tjdft_pje_segundo_grau',
    /*
     * Justiça do Trabalho pela API pública do `pjekz` — 2026-09-02. 22 TRTs × 2 graus = 44 fontes.
     *
     * 🔴 Antes disto a Justiça do Trabalho inteira era UM tribunal (TRT2) por uma fonte PAGA
     * (`trt_processos`, R$ 1,00, só por número). Os outros 23 não tinham nada.
     *
     * ⚠️ **Liberar aqui NÃO acende a família.** `PjeConsultaApiProcessosFonteBase::pronta()` exige
     * também `RPA_PROXY_RESIDENCIAL_ATIVO=true`: sem IP residencial a origem devolve `403` em todo
     * caminho, e uma fonte que só sabe dar `retry` não pode estar no roteador dizendo que cobre o
     * tribunal. A liberação é a decisão de PRODUTO; o proxy é a chave de operação, e ela está
     * desligada. Ligar o proxy acende as 44 de uma vez — é intencional e está escrito aqui.
     *
     * ⚠️ Só por NÚMERO (`aceitaBuscaPorDocumento() === false`, medido): `consultaterceiros` aceita
     * CPF/CNPJ mas exige login. Serve monitoramento, não prospecção.
     *
     * ⚠️ Custa ~R$ 0,015 de 2Captcha POR PROCESSO — segunda família de robô próprio que sai do
     * nosso caixa, depois da `trf6_eproc_processos`.
     */
    'trt1_pje_consulta_api_primeiro_grau',
    'trt1_pje_consulta_api_segundo_grau',
    'trt2_pje_consulta_api_primeiro_grau',
    'trt2_pje_consulta_api_segundo_grau',
    'trt4_pje_consulta_api_primeiro_grau',
    'trt4_pje_consulta_api_segundo_grau',
    'trt5_pje_consulta_api_primeiro_grau',
    'trt5_pje_consulta_api_segundo_grau',
    'trt6_pje_consulta_api_primeiro_grau',
    'trt6_pje_consulta_api_segundo_grau',
    'trt7_pje_consulta_api_primeiro_grau',
    'trt7_pje_consulta_api_segundo_grau',
    'trt8_pje_consulta_api_primeiro_grau',
    'trt8_pje_consulta_api_segundo_grau',
    'trt9_pje_consulta_api_primeiro_grau',
    'trt9_pje_consulta_api_segundo_grau',
    'trt10_pje_consulta_api_primeiro_grau',
    'trt10_pje_consulta_api_segundo_grau',
    'trt11_pje_consulta_api_primeiro_grau',
    'trt11_pje_consulta_api_segundo_grau',
    'trt12_pje_consulta_api_primeiro_grau',
    'trt12_pje_consulta_api_segundo_grau',
    'trt13_pje_consulta_api_primeiro_grau',
    'trt13_pje_consulta_api_segundo_grau',
    'trt14_pje_consulta_api_primeiro_grau',
    'trt14_pje_consulta_api_segundo_grau',
    'trt15_pje_consulta_api_primeiro_grau',
    'trt15_pje_consulta_api_segundo_grau',
    'trt16_pje_consulta_api_primeiro_grau',
    'trt16_pje_consulta_api_segundo_grau',
    'trt17_pje_consulta_api_primeiro_grau',
    'trt17_pje_consulta_api_segundo_grau',
    'trt18_pje_consulta_api_primeiro_grau',
    'trt18_pje_consulta_api_segundo_grau',
    'trt19_pje_consulta_api_primeiro_grau',
    'trt19_pje_consulta_api_segundo_grau',
    'trt20_pje_consulta_api_primeiro_grau',
    'trt20_pje_consulta_api_segundo_grau',
    'trt21_pje_consulta_api_primeiro_grau',
    'trt21_pje_consulta_api_segundo_grau',
    'trt22_pje_consulta_api_primeiro_grau',
    'trt22_pje_consulta_api_segundo_grau',
    'trt23_pje_consulta_api_primeiro_grau',
    'trt23_pje_consulta_api_segundo_grau',
    'trt24_pje_consulta_api_primeiro_grau',
    'trt24_pje_consulta_api_segundo_grau',
    // ⛔ As CINCO leituras pelo PJe (TJMG, TJMA, TJPE, TRF1, TRF6) saíram do PROJETO em 2026-09-14
    // — classes, provider e rota do RPA. A consulta pública do PJe entrega no máximo 30 processos
    // por documento, os mais ANTIGOS, sem paginar e sem avisar que cortou. Liberar chave sem classe
    // registrada publica card órfão: o cliente escolhe e a consulta não roda.
    // O TRF1 VOLTOU em 2026-10-16 por outro caminho (`Trf1PjeProvider`, partição por data; por grau desde 01/12/2026).
    // O TJMG VOLTOU em 2026-10-23 só por NÚMERO (TjmgPjeProcessosFonte), para o monitoramento ler o
    // `5…` que não migrou para o eproc. Liberada para o motor, FORA da vitrine (sem busca por
    // documento, que é a chave do card). Ver docs/provedores/tjmg/pje.md.
    'tjmg_pje_processos',
    // TJRJ pelo sistema antigo (DCP), 2026-10-23: só por NÚMERO, para o monitoramento ler o `0…`
    // anterior ao eproc. Mesma regra: liberada para o motor, FORA da vitrine. docs/provedores/tjrj/dcp.md.
    'tjrj_dcp_processos',
    // TJCE pelo PJe (2026-10-23): só por NÚMERO, 1º e 2º grau — o `3…` e o `0…` migrado do e-SAJ.
    // Mesma regra: liberadas para o motor, FORA da vitrine. docs/provedores/tjce/pje.md.
    'tjce_pje_primeiro_grau',
    'tjce_pje_segundo_grau',
    // AP, MA e RO pelo PJe 1.x (14/11/2026): por número e por CPF/CNPJ, 1º e 2º grau — o único sistema
    // público desses tribunais. Medição em docs/provedores/tribunais/estados.md.
    'tjap_pje_primeiro_grau',
    'tjap_pje_segundo_grau',
    'tjma_pje_primeiro_grau',
    'tjma_pje_segundo_grau',
    'tjro_pje_primeiro_grau',
    'tjro_pje_segundo_grau',
    'tjpe_pje_primeiro_grau',
    'tjpe_pje_segundo_grau',
    // TRF5 pelo PJe 1.x, só 2º grau (15/11/2026): número e CPF/CNPJ, datacenter direto, R$ 0,00.
    'trf5_pje_segundo_grau',
    // TRF5 1º grau só por NÚMERO (16/11/2026): motor/monitoramento; a relação da origem quebra.
    'trf5_pje_primeiro_grau',
    // TRF3 pelo PJe 1.x, 1º grau (15/11/2026): pela ponte do navegador honesto (Akamai), R$ 0,00.
    'trf3_pje_primeiro_grau',
    // TRF3 2º grau pela API PJe 2.x (16/11/2026), mesma ponte. R$ 0,00.
    'trf3_pje_segundo_grau',
    // TJRN pela API PJe 2.x (16/11/2026), pela ponte do navegador (Akamai). R$ 0,00.
    'tjrn_pje_primeiro_grau',
    'tjrn_pje_segundo_grau',
    // TJPB 1º grau pelo PJe 1.x (16/11/2026), pela ponte, com o desafio do Cloudflare resolvido no Laravel.
    'tjpb_pje_primeiro_grau',
    // TRF2 pelo eproc (16/11/2026): número e CNPJ nas três. Fase 1 paga em docs/provedores/trf2/smokes.md.
    'trf2_eproc_rj_primeiro_grau',
    'trf2_eproc_es_primeiro_grau',
    'trf2_eproc_segundo_grau',
    // ✅ TJRR pelo Projudi, 1º grau (14/11/2026): CPF/CNPJ e número, captcha Tencent pago (~R$ 0,04 por
    // ~50 chamadas). docs/provedores/tjrr/README.md.
    'tjrr_projudi_primeiro_grau',
    // ✅ TJPA pela Consulta Unificada (15/11/2026): CPF/CNPJ e número, nó `rpa-tjpa` (Chrome honesto
    // + residencial), R$ 0 de origem. docs/provedores/tjpa/processos.md.
    'tjpa_processos_primeiro_grau',
    // ✅ PDPJ/CNJ por tribunal (18/11/2026): ES, PI e RS por CNPJ; AM e PR no mesmo dia (o e-SAJ do AM não traz o acervo migrado ao Projudi, e o Projudi do PR está fora); STJ pelas tramitações no STJ, pela sessão gov.br do :90, R$ 0.
    // Positivo (controle INSS) e negativo real (nosso CNPJ) nos três, pelo Laravel de produção.
    // docs/provedores/cnj/smokes.md.
    'pdpj_processos_tjes',
    'pdpj_processos_tjpi',
    'pdpj_processos_tjrs',
    'pdpj_processos_tjam',
    'pdpj_processos_tjpr',
    'pdpj_processos_stj',
    // ✅ PDPJ (21/11/2026): TSE e os três TJMs pela tramitação. Rito pelo transporte de produção: controle
    // positivo 100/100 do tribunal, nosso CNPJ `404` e CPF em laço fechado 3/3 em cada um (12/12).
    // docs/provedores/cnj/smokes.md.
    'pdpj_processos_tse',
    'pdpj_processos_tjmsp',
    'pdpj_processos_tjmmg',
    'pdpj_processos_tjmrs',
    // PDPJ de reserva (18/11/2026): liberadas para a composição usar onde falta fonte própria; sem card.
    'pdpj_processos_tjac',
    'pdpj_processos_tjal',
    'pdpj_processos_tjap',
    'pdpj_processos_tjba',
    'pdpj_processos_tjce',
    'pdpj_processos_tjdft',
    'pdpj_processos_tjgo',
    'pdpj_processos_tjma',
    'pdpj_processos_tjmt',
    'pdpj_processos_tjms',
    'pdpj_processos_tjmg',
    'pdpj_processos_tjpa',
    'pdpj_processos_tjpb',
    'pdpj_processos_tjpe',
    'pdpj_processos_tjrj',
    'pdpj_processos_tjrn',
    'pdpj_processos_tjro',
    'pdpj_processos_tjrr',
    'pdpj_processos_tjsc',
    'pdpj_processos_tjse',
    'pdpj_processos_tjsp',
    'pdpj_processos_tjto',
    'pdpj_processos_trf1',
    'pdpj_processos_trf2',
    'pdpj_processos_trf3',
    'pdpj_processos_trf4',
    'pdpj_processos_trf5',
    'pdpj_processos_trf6',
    ...\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::reservasPorGrau(),
    // Cards por grau dos tribunais de vitrine (02/12/2026).
    ...\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::vitrinePorGrau(),
    // DataJud/CNJ: LIBERADA para o motor usar, mas fora da vitrine — ver a nota em
    // `$fontesPesquisaProcessual`. É complemento de histórico por número, não card de prateleira.
    'datajud_historico',
    'sit_trabalho_escravo',
    'pref_sp_ccm',
    'carf_processo',
    'cvm_processo_administrativo',
    'ofac_sancoes',
    'onu_sancoes',
    'icij_offshore_leaks',
    // Liberadas em 2026-07-27.
    // `mp_sp_inquerito_civil` e `pref_sp_cadin`: smoke `612` (nada consta) com preço confirmado
    // (R$ 0,24 e R$ 0,20) — ver `docs/provedores/infosimples/smokes.md` (rodada 2026-07-27).
    'mp_sp_inquerito_civil',
    'pref_sp_cadin',
    // JUCESP — CERTIDÃO SIMPLIFICADA. Liberada em 2026-09-08 com smoke `200` REAL
    // (`60872504000123`, Itaú Unibanco Holding, R$ 0,28, PDF entregue): NIRE, capital, objeto, 31
    // filiais, 49 participantes e código de autenticidade. O smoke também derrubou a primeira
    // implementação, que herdava o `mapearFicha()` da base: o shape da simplificada é PLANO e o da
    // ficha é aninhado, então ela ENTREGAVA sem capital, sem objeto e sem autenticidade — o tipo de
    // falha que só aparece no parecer do cliente.
    'jucesp_simplificada',
    // JUCESP — o par que entrega o CONTRATO SOCIAL. Liberado em 2026-09-08 com smoke `200` nos
    // dois: `lista-dcs` devolveu 1.826 atos do NIRE 35300010230 (R$ 0,28) e `download-dc` baixou o
    // registro 10005083 como PDF de 9 páginas, uma imagem por página (é o ato DIGITALIZADO, saído
    // do e2doc da Junta — não há texto a extrair sem OCR).
    //
    // 🔴 As duas cobraram um `606` billable de R$ 0,28 CADA para ensinar o nome do param: a relação
    // exige `nire` (recusa CNPJ) e o download exige `registro` (não `protocolo`). Os dois gates
    // agora recusam antes de chamar.
    'jucesp_documentos',
    'jucesp_documento',
    // TJSP 2º GRAU CÍVEL — provado ponta a ponta em 2026-09-08 com o CNPJ do dono da conta
    // (`63112970000107`), do jeito mais forte: pedido REAL protocolado (nº 2488753, R$ 0,28) e
    // certidão REAL colhida na mesma hora (R$ 0,24). A origem devolveu
    // `instancia: "Tribunal de Justiça (Segundo Grau)"` e `tipo_certidao: "CíVEL"` — ao contrário
    // da família `obter-certidao`, esta etapa 2 DECLARA a natureza, então a conferência não
    // depende de abrir o PDF.
    //
    // 🔴 Só existe porque `obter-cert-1grau` VOLTOU (medido no mesmo dia; estava `615` desde
    // 2026-08-01). Se cair de novo, esta fonte cai junto — é a mesma etapa 2.
    'certidao_tjsp_civel_2grau',
    // SVMA — Certidão Ambiental de São Paulo. Atendimento ASSISTIDO, como a florestal do IEF: não
    // há smoke a fazer, porque não há chamada externa — a etapa 1 é o operador protocolando no
    // SP156. O critério de liberação aqui é outro: taxa medida na fonte oficial (R$ 420,00, serviço
    // 3587 do Portal SP156, 2026-09-09), prazo lido no mesmo lugar, fila do admin já genérica
    // (deriva do provider `assistido`) e o gate do imóvel impedindo pedido que o balcão recusaria.
    'svma_certidao_ambiental',
    // A31 do checklist de imóvel urbano, irmã da SVMA acima: mesmo Portal SP156, mesma chave (o
    // Código de Contribuinte), mesmo atendimento assistido. Liberada em 2026-09-09, quando a taxa
    // foi LIDA na tabela oficial (item 10.1.5, "Certidões em geral - por lauda", R$ 14,60).
    'pref_sp_multas_unai',
    // MPSP — CERTIDÃO CÍVEL, por robô próprio (origem gratuita, R$ 0 de provedor). Provada ponta a
    // ponta em 2026-09-09 pela pilha real: `sucesso` em 23 s, PDF de 50.113 bytes arquivado e
    // código de validação `567e7267…`.
    //
    // ⚠️ Entra em produção SEM veredito, e isso é decisão consciente: o PDF é fonte CID e o texto
    // não é extraível, então quem afirma consta/nada-consta é a página de validação do portal, que
    // ainda não foi implementada. O card diz isso ao cliente e entrega o documento — inventar
    // veredito a partir de "a certidão saiu" é o erro que o `nada_consta` do TJSP custou no mesmo dia.
    'certidao_mpsp_civel',
    // A irmã CRIMINAL, liberada no mesmo dia. Esteve devolvendo `Erro 400` pela manhã (3
    // medições, PF e PJ) e VOLTOU à tarde — era instabilidade do servidor deles. Natureza
    // conferida no PDF: cabeçalho `CAOCRIM`, contra o `CAO CÍVEL E TUTELA COLETIVA` da irmã.
    // ⚠️ O corpo das duas é idêntico, então só o cabeçalho distingue — conferir pelo veredito
    // não serve (foi assim que o TJMG entregou cível por criminal).
    'certidao_mpsp_criminal',
    // CADIN ESTADUAL de SP — liberada em 2026-09-08 pelo mesmo critério das duas acima: smoke `612`
    // (`33000167000101`, R$ 0,20, "NÃO FORAM ENCONTRADAS PENDÊNCIAS", comprovante HTML entregue).
    // O `200` com pendência real segue sem medição — `chavesLista()` espelha a irmã de Minas e é
    // hipótese até um alvo apontado aparecer. É o mesmo risco aceito em `pref_sp_cadin`, e ele é
    // pequeno: o ramo não medido é o de quem ESTÁ sujo, e ali o pior caso é INDETERMINADO, nunca
    // um nada-consta falso.
    'sefaz_sp_cadin',
    // GOV.BR — liberadas em 2026-07-28 após o Felipe autorizar manualmente a credencial de sistema
    // nos portais de origem (o 620 anterior era consentimento pendente, não credencial errada).
    // Ambas fecharam com smoke `200` REAL (R$ 0,28 cada) e ambas expuseram erro de veredito na
    // classificação, corrigido junto: ver `MteCertidaoDebitosFonte::vereditoDe` (flag ≠ veredito)
    // e `PgeSpCndtFonte::vereditoDe` (falha de emissão ≠ positiva).
    'mte_certidao_debitos',
    'pge_sp_cndt',
    // `trf2_processos` foi ligada em 2026-07-27 e REVERTIDA para gated em 2026-07-28.
    //
    // O smoke provou que `cnpj` é o param correto (612 billable R$ 0,24, nunca 606/607), mas só
    // exercitou o caminho NEGATIVO. Dois CNPJs do RJ que comprovadamente litigam na Justiça
    // Federal — Petrobras (33000167000101) e Axia/ex-Eletrobras (00001180000126) — devolveram
    // ambos "Nenhum registro encontrado". A hipótese é que o eproc público não indexe busca por
    // documento de parte (normalmente exige nº do processo ou OAB).
    //
    // Enquanto isso não for descartado, a fonte não pode ser vendida: "nada consta" numa busca de
    // litígio é uma AFIRMAÇÃO, e cobrar R$ 1,00 por um falso negativo é pior do que devolver erro.
    // Para reabrir: um smoke `200` com parte sabidamente presente no acervo eproc (não Apolo —
    // são acervos distintos, ver docblock de Trf2ProcessosFonte).

    /*
     | CND Federal (RFB/PGFN) emitida pelo NOSSO robô, sem provedor no caminho.
     |
     | 🔴 Não é produto novo — é CAMINHO DE EXECUÇÃO da `cnd_federal`. O cliente compra "CND
     | Federal", recebe a MESMA certidão com o mesmo código de autenticidade, e não escolhe (nem
     | sabe) por onde saiu. Quem troca a instância é o `CaminhoDiretoResolver`.
     |
     | Medido em 2026-09-04 pelo caminho de produção (Laravel → nó amd64), 4 CNPJs variados:
     | **8 de 10 com PDF**, 155–386 s por consulta.
     |
     | 🔴 As outras 2 NÃO caem na fonte paga: a decisão SEM FALLBACK de 2026-09-04 tirou a rede de
     | baixo, e a chave `consultas.cnd_federal_direta.fallback_pago` citada aqui não existe mais
     | (conferido 2026-09-10). O desfecho é honesto — sem certidão e sem cobrança.
     |
     | Desde 22/12/2026 o robô é o atendente do CIB no rpa-1 (`docker/rpa/ferramentas/rfb-certidoes.mjs`,
     | fila `rpa/rfb-certidoes`), no Chrome logado no portal da Receita com o e-CNPJ.
     | `CndFederalDiretaFonte::pronta()` exige o batimento dele (até 90 s): atendente parado, a fonte
     | não se anuncia e a `cnd_federal` do provedor atende como sempre.
     |
     | Entra aqui, na lista VERSIONADA, e não no `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS` do `.env`
     | como as outras diretas: a liberação nasceu de uma medição publicada
     | (`docs/provedores/receita-federal/cnd-federal.md`) e vale ser auditável no git, não estado de ambiente.
     */
    // 🟢 RELIGADA em 22/12/2026, PF e PJ. Desligada desde 2026-09-04 porque a porta da tela
    // (`validar-contribuinte`) recusava o Chrome limpo do rpa-1 com `023`, sem fallback pago por trás.
    // Medido em 22/12: no Chrome do atendente do CIB, logado no portal com o e-CNPJ, a mesma porta abre
    // sem desafio (R$ 0 de captcha). Provas: PJ 2ª via 13 s, PF 2ª via 15 s, PJ emissão nova 29 s, os
    // três com PDF oficial. O robô do rpa-1 limpo ainda dá `023` (controle do mesmo dia).
    // Obra (`cnd_obra`) segue fora: sem CNO próprio para provar.
    // Imóvel rural (`nirf_imovel_direta`, 24/12/2026): o tipo ITR da mesma tela, caminho direto da
    // `nirf_imovel`. Fica FORA até a prova com certidão real de um NIRF/CIB conhecido
    // (`consulta:smoke-fonte nirf_imovel_direta`); entrar aqui tira a `nirf_imovel` da revenda.
    // Histórico das duas quedas de 2026-09-04 e da cota por IP:
    // docs/provedores/receita-federal/cnd-federal.md §"POR QUE FOI DESLIGADA" e §"Medição 2026-09-04".
    'cnd_federal_direta',
    // CCIR do Incra por robô próprio (25/12/2026): tela pública do SNCR, Chrome honesto novo por pedido, hCaptcha
    // liberado sem desafio. Prova: CCIR real com PDF e titular divergente recusado (docs/provedores/incra/ccir.md).
    'sncr_ccir_direta',

    // Justiça Federal pelo robô próprio no portal do CJF (2026-09-27), caminho direto das
    // `certidao_trf` / `certidao_trf_criminal`. PROVADA em PJ (docs/provedores/cjf/cjf-certidao-unificada.md),
    // mas DESLIGADA até dois passos que não são código:
    //   1. rebuild da imagem do `rpa-1` com a rota `POST /cjf/certidao` — a imagem no ar é de
    //      2026-09-23 e não a tem; recriar o contêiner derruba a sessão gov.br do eproc e o
    //      keep-alive das juntas (relogin humano), então é janela combinada;
    //   2. `queue:restart` + conferir PID dos workers (a fonte nova só existe no registry deles
    //      depois do restart).
    // Ligar = descomentar + `config:cache` em app/worker/scheduler. Desligar é o caminho inverso, e
    // a revenda volta a rodar sozinha (o resolver só troca com `pronta()`).
    // ✅ LIGADAS em 2026-09-28 pelo nó `rpa-cjf` (compose), sem recriar o `rpa` — os passos 1 e 2
    // acima deixaram de ser pré-requisito. E2E pelo `RpaClient` do app-1: PDF em 3 s.
    'certidao_trf_direta',
    'certidao_trf_criminal_direta',
    // Eleitoral (só CPF), sem gêmea paga — provada em 2026-09-28 no pedido 4405113/2026.
    'certidao_trf_eleitoral',
    // STJ pelo formulário público (2026-09-28): HTTP puro, sem captcha, ~0,4 s, PF e PJ. Tirar
    // daqui devolve a `certidao_stj` à revenda sem deploy. docs/plataforma/camada-consultas/stj-certidao-direta.md
    'certidao_stj_direta',
    // MPF pelo robô próprio (2026-09-28): Chrome honesto só para o token do Turnstile, ~8–16 s, PF e
    // PJ, no nó `rpa-cjf`. Tirar daqui devolve a `certidao_mpf` à revenda sem deploy.
    // docs/provedores/mpf/mpf-certidao.md
    'certidao_mpf_direta',
    // TRF3 e TRF6 pelos caminhos próprios (2026-09-29), no nó `rpa-cjf`. TRF3: Chrome honesto pelo
    // Akamai + Turnstile, 13–18 s. TRF6: os DOIS portais (eproc por HTTP + PJe pelo robô), ~20 s — a
    // revenda só consultava o PJe. R$ 0, PF e PJ. Tirar daqui devolve cada uma à vendida sem deploy
    // (a do TRF3 volta a ficar fora da vitrine: a revenda dela está pausada).
    // docs/plataforma/rpa/trf3-trf6-certidao.md
    'certidao_trf3_direta',
    'certidao_trf6_civel_direta',
    'certidao_trf6_criminal_direta',
    // Sem gêmea paga, vendidas por si (2026-09-29): TRF3 criminal e TRF6 eleitoral (só CPF).
    'certidao_trf3_criminal',
    'certidao_trf3_eleitoral',
    'certidao_trf6_eleitoral',
    // MPT no site da PRT (2026-09-28): HTTP + reCAPTCHA v2 comprado (~R$ 0,01–0,02), PF e PJ. 19 de 20
    // tokens aceitos em 17 PRTs. Tirar daqui devolve a `certidao_mpt` à revenda sem deploy.
    // docs/plataforma/camada-consultas/mpt-certidao-direta.md
    'certidao_mpt_direta',
    // MTE pelo eProcesso da SIT (2026-09-28): emitida na aba logada do login humano (gov.br pelo e-CNPJ
    // + Turnstile invisível), R$ 0, PF e PJ, ~8–14 s. SEM fallback: sessão caída = indisponível sem
    // cobrar. Tirar daqui devolve a `mte_certidao_debitos` à revenda sem deploy.
    // docs/provedores/mte/mte-certidao.md
    'mte_certidao_debitos_direta',
    // CND estadual do RS pelo portal público da SEFAZ-RS (2026-10-19): ALTCHA resolvido aqui, R$ 0,
    // PF e PJ. A InfoSimples devolvia `620` cobrado na página "em processamento". Não é chave de
    // fonte: é o gate de `CndEstadualDiretaRsFonte`, que roda sob a própria `cnd_estadual`. Tirar
    // daqui devolve o RS à revenda sem deploy. docs/provedores/sefaz-rs/certidao-situacao-fiscal.md
    'cnd_estadual_direta_rs',
    // 🔴 **Desde 10/11/2026 descomentar um gate destes tem um SEGUNDO efeito: abre o endpoint de API
    // daquela UF.** `POST /v1/consultas/cnd-estadual-{uf}` existe para as 17 UFs com caminho nosso, e
    // a spec de cada uma DERIVA o piso de `integravel()` deste gate (`EspecificacaoCndEstadualPorUfBase`)
    // — com o gate fechado ela é `somenteAdmin`, e o cliente toma 404. Então, ao abrir uma UF aqui,
    // o rito ganha `php artisan route:cache` junto do `config:cache` + `queue:restart`; sem ele a
    // rota nova não nasce. Fechar de volta continua sendo a saída de emergência sem deploy: a
    // consulta passa a morrer em `602` SEM COBRAR, mesmo com a rota ainda em cache.
    // Contrato dos endpoints: docs/plataforma/api/cnd-estadual.md
    // ✅ **GO, BA e MS ABERTAS em 10/11/2026** (Felipe: abrir a API para todas, com smoke antes). As
    // três estavam fechadas porque o contrato havia sido medido por GET e, no portal, o POST É a
    // emissão — nenhuma certidão tinha saído. O ato real foi feito no CNPJ da casa, R$ 0 de origem,
    // e as três entregaram PDF:
    //   GO — certidão 77624428, autenticação 5.555.563.926.860, negativa, validade 10/03/2027, 7.566 B.
    //   BA — certidão 20265672231, negativa, validade 09/01/2027, 99.528 B, 2,68 s.
    //   MS — certidão 210059/2026, negativa, validade 06/12/2026, 119.843 B; a origem REEMITE a
    //        certidão vigente em vez de abrir uma nova (`reemissao_vigente`), então a data de emissão
    //        volta antiga de propósito — não é cache nosso.
    // 🔴 Isto tira as três da InfoSimples TAMBÉM NA TELA, que é o efeito normal deste gate, e abre
    // `POST /v1/consultas/cnd-estadual-{go,ba,ms}`. Fechar de volta é a saída sem deploy.
    // docs/provedores/sefaz-go/certidao-debitos.md · docs/provedores/sefaz-ba/certidao-debitos.md
    // docs/provedores/sefaz-ms/certidao-debitos.md
    'cnd_estadual_direta_go',
    'cnd_estadual_direta_ba',
    'cnd_estadual_direta_ms',
    // CND estadual do MT pelo portal da SEFAZ-MT: HTTP puro, R$ 0 por ato — o gate de captcha aceita
    // Altcha, prova de trabalho que resolvemos em ~100 ms de CPU, sem solver pago. ✅ HOMOLOGADA em
    // 31/10/2026 (CND 0065617687, negativa, 31,13 s): a origem é ASSÍNCRONA, abre um requerimento e
    // pede ~15 s por volta, então esta é a mais lenta das cinco e a mais barata. Gate fechado só
    // porque a virada é conjunta, de todas as CND estaduais de uma vez (decisão do Felipe em
    // 30/10). docs/provedores/sefaz-mt/certidao-debitos.md
    //
    // ✅ **ABERTO em 10/11/2026, por decisão do Felipe** (*"essa mt ai voce pode abrir se
    // funciona"*) — e funcionou depois de um conserto: CND **0065762225**, NEGATIVA, autenticação
    // `2MUA9LT2U2L9B292`, emitida 10/11/2026, válida até 08/01/2027, 30,65 s, **R$ 0,00 de origem**,
    // PDF de 10.287 bytes no CNPJ da casa. 🔴 Isto tira o MT da InfoSimples TAMBÉM NA TELA, que é o
    // efeito normal deste gate — economiza os R$ 0,28 por chamada.
    //
    // 🔴 A primeira tentativa do dia devolveu `retry` em 0,47 s COM O REQUERIMENTO JÁ ABERTO na
    // origem: a tela de espera passou a vir com `<meta refresh content="15">` **sem `url=`**, e o
    // `SefazMtCndProvider` exigia o destino na expressão. Ato feito, documento abandonado — o pior
    // desfecho possível, e que fazia a UF parecer não homologada quando o que mudou foi o `content`.
    // Corrigido no provider; ver o docblock de `SefazMtCndProvider::ESPERA`.
    'cnd_estadual_direta_mt',
    // CND estadual do MA pelo portal JSF da SEFAZ-MA (31/10/2026): a origem não serve o emissor do
    // próprio certificado (o elo vem do AIA e mora em `Support\Egresso\CadeiaIncompleta`, com
    // verificação ESTRITA — nunca `verify => false`). Captcha de imagem de 4 caracteres por OCR
    // comprado, ~R$ 0,015/ato, dentro da regra de 31/10 que autoriza pagar solucionador quando o
    // ato sai abaixo dos ~R$ 0,24 da revenda. Gate fechado: a EMISSÃO não foi medida, e a virada é
    // conjunta com as demais CND estaduais. docs/provedores/sefaz-ma/certidao-debitos.md
    // SMOKE DE 10/11/2026 FALHOU (`retry`, portal não respondeu ao formulário). ABERTA em 09/12/2026
    // (Felipe, cobertura própria das UFs): smoke do mesmo dia no CNPJ da casa voltou negativa (nº 269601/26,
    // reemissão da vigente), OCR R$ 0,015. CNPJ e CPF.
    'cnd_estadual_direta_ma',
    // RO: ABERTA em 09/12/2026 (Felipe). Robô próprio no nó CJF: captcha de imagem por OCR pago do 2Captcha
    // (US$ 0,0055), um envio por pedido, HTML oficial + PDF de impressão. CNPJ e CPF. Antes saía pela revenda.
    'cnd_estadual_direta_ro',
    // PI: aberto em 15/12/2026 após emissão real pelo provider.
    'cnd_estadual_direta_pi',
    // TO: ABERTA em 14/12/2026 (Felipe; robô escrito em 10/12). Robô próprio no nó CJF: token do reCAPTCHA v2 pago no 2Captcha
    // (US$ 0,0155), um "Confirmar" por pedido, PDF oficial da origem. CNPJ e CPF. Antes saía pela revenda.
    'cnd_estadual_direta_to',
    // CND estadual do PR pelo portal CDW da SEFA-PR (31/10/2026): a melhor API de todas as UFs
    // (JSON, dedup por booleano, Positiva com endpoint próprio, 429 com x-ratelimit-reset) e o pior
    // captcha (reCAPTCHA Enterprise v3 por score, ~R$ 0,02 o token). 🔴 Exige SAÍDA RESIDENCIAL: do
    // IP de datacenter a origem reprova a reputação do egresso. Gate fechado porque a EMISSÃO não
    // foi medida — nenhum POST foi dado. docs/provedores/sefaz-pr/certidao-debitos.md
    // 🔴 SMOKE DE 10/11/2026 FALHOU (ato real, CNPJ da casa): `403` em 6,67 s, com a origem dizendo
    // "seu computador ou rede pode estar enviando consultas automatizadas" — a reputação do egresso de
    // datacenter é reprovada ANTES da certidão, e os R$ 0,02 do token de reCAPTCHA foram gastos à toa.
    // Confirma a exigência de saída residencial; repetir do mesmo IP só queima token.
    // 'cnd_estadual_direta_pr',
    // AP: ABERTA em 07/12/2026 por ordem do Felipe, com a InfoSimples sem saldo desde 02/12 (as UFs
    // da revenda falhavam e estornavam). PDF negativo original conferido em 02/11, qualquer CNPJ,
    // atendente `rpa:3018`; o `pronta()` também exige `rpa.sefaz_ap.base_url`, e o gate abre a API
    // `cnd-estadual-ap` junto. Volume sustentado não medido. docs/provedores/sefaz-ap/README.md
    'cnd_estadual_direta_ap',
    // PE: Certidão de Regularidade Fiscal própria, ABERTA em 17/12/2026 depois da emissão pelo
    // caminho completo no CNPJ da casa (nº 2026.000022873482-53, REGULAR, até 16/03/2027). Atendente
    // `rpa:3033` no Chrome compartilhado do SP, relogin gov.br sob demanda no grupo `sefaz-pe`.
    // O PDF pode trazer ressalva de licitação. Fechar = comentar a linha (route:cache).
    // docs/provedores/sefaz-pe/README.md
    'cnd_estadual_direta_pe',
    // SP: SIDEB próprio ABERTO (Felipe, 08/12/2026), CNPJ e CPF. Relogin automático no gov.br pelo
    // e-CNPJ + 2Captcha quando a sessão (teto de 1 h) cai; negativa e positiva conferidas com a origem.
    // Fechar = comentar a linha (route:cache). docs/provedores/sefaz-sp/README.md
    'cnd_estadual_direta_sp',
    // PB, DF e AM: ABERTAS em 08/12/2026 por ordem do Felipe, com a InfoSimples sem saldo. Até aqui
    // aceitavam só os dois CNPJs do piloto (casa e Brasil Salomão), no Laravel e no robô; a trava saiu
    // das três camadas. O parser de cada uma só aceita negativa do PRÓPRIO alvo: outro desfecho
    // (positiva, cadastro na UF, formulário novo) vira `retry` sem veredito e com estorno. Só CNPJ.
    // `pronta()` exige `rpa.sefaz_<uf>.base_url` (PB `rpa:3019`, DF `rpa-cjf:3020`, AM
    // `rpa-cjf:3021`), e o gate abre a API `cnd-estadual-<uf>` junto. Volume sustentado não medido.
    // docs/provedores/sefaz-pb/README.md · sefaz-df/README.md · sefaz-am/README.md
    'cnd_estadual_direta_pb',
    'cnd_estadual_direta_df',
    'cnd_estadual_direta_am',
    // CE: ABERTA em 09/12/2026 (Felipe, cobertura própria das UFs). Negativa CADINE com reCAPTCHA nativo
    // (sem solver pago), provada em 03/11; a trava dos 2 CNPJs do piloto saiu do robô e do Laravel.
    // Só CNPJ. `pronta()` exige `rpa.sefaz_ce.base_url` (`rpa-cjf:3023`). docs/provedores/sefaz-ce/README.md
    'cnd_estadual_direta_ce',
    // SC: ABERTA em 09/12/2026 (Felipe). reCAPTCHA resolvido por GridTask do 2Captcha em modo autônomo
    // (autorização por pedido, teto mensal no atendente, ~US$ 0,006 por emissão medido às 10h06); trava
    // do piloto removida. Só CNPJ. `pronta()` exige `rpa.sefaz_sc.base_url`. docs/provedores/sefaz-sc/README.md
    'cnd_estadual_direta_sc',
    // RR: ABERTA em 09/12/2026 (Felipe). Captcha de imagem lido por OCR pago do 2Captcha (ImageToText,
    // US$ 0,0055 medido), autorização por pedido com teto mensal no atendente; trava do piloto removida e
    // razão social do alvo enviada quando o portal não preenche. Só CNPJ. docs/provedores/sefaz-rr/README.md
    'cnd_estadual_direta_rr',
    // SE: ABERTA em 09/12/2026 (Felipe). Robô entra no portal com o A1 da casa e emite para qualquer CNPJ
    // ou CPF (medido: CPF do dono emitido logado com o nosso CNPJ). Sem captcha, R$ 0. A trava do piloto
    // (só o CNPJ da casa) saiu do robô e do Laravel. `pronta()` exige `rpa.sefaz_se.base_url`
    // (`rpa-cjf:3028`). docs/provedores/sefaz-se/README.md
    'cnd_estadual_direta_se',
    // AL: ABERTA em 09/12/2026 (Felipe). hCaptcha resolvido na nossa aba com clique apontado pelo 2Captcha
    // (CoordinatesTask, ~US$ 0,006 cada), giro grátis do enunciado antes de pagar, até 4 tarefas e 3 sessões
    // por pedido, autorização por pedido com teto mensal no atendente; trava do piloto removida. CNPJ e CPF.
    // `pronta()` exige `rpa.sefaz_al.base_url` (`rpa-cjf:3027`). docs/provedores/sefaz-al/README.md
    'cnd_estadual_direta_al',
    // CND estadual do PI em DUAS etapas pela InfoSimples (2026-10-19): `certidao-debitos` solicita e
    // `visualizar-cert` entrega. Gate de `CndEstadualPiFonte`, sob a própria `cnd_estadual`; tirar
    // daqui volta à chamada única, que só solicitava. docs/provedores/sefaz-estaduais/README.md
    'cnd_estadual_pi_duas_etapas',
    // Certidão de IPTU por imóvel, robôs próprios (Felipe, 28/11/2026). A fonte abre, e cada cidade
    // abre no mapa `consultas.cnd_imovel_municipal.municipios` só depois de emissão real: Vila Velha
    // (nº 273801/2026) e Belo Horizonte (regular, índice com letra, positiva e autenticação).
    // docs/provedores/prefeituras/smokes.md
    'cnd_imovel_municipal',
    // AVCB pelo endereço DIGITADO do imóvel (07/12/2026), provado pelo driver em produção: RUA
    // ALFREDO PUJOL, 930 (AVCB 830671 vigente, R$ 0,01) e rua inexistente (estorno, R$ 0).
    // docs/provedores/bombeiros-sp/smokes.md
    'avcb_imovel',
    // Situação fiscal do imóvel (07/12/2026), provada em produção pelo caminho completo da fonte:
    // Itapecerica da Serra, IPTU 2026 em aberto e inscrição inválida, R$ 0. docs/provedores/prefeituras/smokes.md
    'situacao_fiscal_imovel',
    // CIB do imóvel (22/12/2026), provado em produção pelo atendente do rpa-1: CIB do Rio
    // (VQ9GCFQ-1), inscrição de Dourados/MS, inscrição sem CIB e CIB inexistente, R$ 0.
    // docs/provedores/receita-federal/smokes.md
    'cib_imovel',
    // Representações fiscais para fins penais da Receita (22/12/2026), portal público sem captcha,
    // provado contra a origem real com R$ 0 (nada consta e relatório em PDF). docs/provedores/receita-federal/rffp.md
    'rfb_representacao_penal',
];

// PESQUISA processual: relação de processos por parte + espelho da tela do tribunal. NÃO é
// certidão — não tem número, validade nem fé pública. Lista única: alimenta o grupo da vitrine
// `grupos.processual.fontes` (de onde saem o chip "Não é certidão" e os rótulos do resultado) e o
// preço abaixo. Duas listas divergiriam, e a divergência aqui é dinheiro.
$fontesPesquisaProcessual = [
    /*
     * 🔴 TJSP, 1º GRAU: TROCADO em 2026-09-03 — o card é o NOSSO e-SAJ, não mais a fonte paga.
     *
     * A regra antiga ("e-SAJ que só troca a ORIGEM de algo já vendido fica de fora") diagnosticava
     * certo o problema — dois cards idênticos do TJSP fariam o cliente adivinhar uma diferença que
     * não existe para ele — e escolhia errado QUAL fica: manteve a PIOR. Medição de 2026-09-01, no
     * mesmo processo (`0041913-62.2006.8.26.0224`):
     *
     * | | `tjsp_primeiro_grau` (InfoSimples) | `tjsp_esaj_primeiro_grau` (nosso) |
     * |---|---|---|
     * | movimentações | **5** | **105** |
     * | teor do ato | 1 ato | **8 atos** |
     * | ficha (classe, foro, vara, juiz, valor, partes) | ✅ | ✅ idêntico |
     * | custo NOSSO | **R$ 0,20** | **R$ 0,00** |
     *
     * Um card só, e é o melhor. O cliente paga o mesmo e recebe 21× mais movimentação; no
     * Corporativo (`enterprise`) sai por R$ 0,00 — ver `precos_por_plano` e `planos_ao_custo`.
     *
     * ⛔ `tjsp_primeiro_grau` sai da prateleira e segue REGISTRADA como queda: se o portal do TJSP
     * cair, ela volta por configuração, sem código.
     *
     * 🔴 E o 2º GRAU foi TROCADO em 2026-09-06, desfazendo a exceção que este comentário abria.
     *
     * A exceção dizia que `tjsp_esaj_segundo_grau` tinha `aceitaBuscaPorDocumento() === false`
     * porque o `cposg` não indexa por CPF/CNPJ. **A origem indexa** — o que não lia era o nosso
     * `ProcessoParser`. A medição de 2026-09-01 usou o `02558157000162`, que tem 1.000 processos
     * no 1º grau e nenhum em 2ª instância; um alvo negativo virou uma afirmação sobre o índice.
     *
     * Refeito em 2026-09-06 com o `29979036000140` — alvo que a fonte PAGA já havia encontrado
     * (lote 585): o `cposg` declara **493 processos**, contra os 125 (5 páginas) que a paga vê.
     * Mesma troca do 1º grau e pelo mesmo motivo: o card fica com quem entrega mais, por menos.
     *
     * | | `tjsp_segundo_grau` (InfoSimples) | `tjsp_esaj_segundo_grau` (nosso) |
     * |---|---|---|
     * | processos vistos | 125 | **493** |
     * | custo NOSSO por página | R$ 0,20 | **R$ 0,00** |
     * | latência | ~3,5 s, e trava em `609` por alvo | **~0,1 s** |
     *
     * ⛔ `tjsp_segundo_grau` sai da prateleira e segue REGISTRADA como queda, igual à do 1º grau.
     * `trt_processos` continua fora desta lista, por motivo próprio — não por este.
     *
     * ✅ DENTRO: TJAL, TJCE, TJAC e TJAM. Nenhum existe no catálogo da InfoSimples, então não há
     * card pago que os cubra. Fora daqui eles estariam no ar para o monitoramento e INVISÍVEIS
     * na consulta avulsa — cobertura construída e não vendida. Os quatro são 1º grau e aceitam
     * busca por documento da parte, que é a chave desta vitrine.
     *
     * ⚠️ O chip "Não é certidão" NÃO depende mais desta lista: ele vem do grupo, e o grupo agora
     * sai de `MetadadosFonte`, que pergunta à própria fonte. Antes de 2026-09-02 as e-SAJ caíam
     * em `cadastrais` por ausência em `consultas.fonte_etapa` — inclusive as que ficam fora daqui.
     */
    'tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau',
    'tjal_esaj_primeiro_grau',
    'tjce_esaj_primeiro_grau', 'tjac_esaj_primeiro_grau', 'tjam_esaj_primeiro_grau',
    /*
     * 🔴 `tjms_esaj_primeiro_grau` — ENTROU em 2026-09-12, pela auditoria de cobertura.
     *
     * Ela era a ÚNICA das 12 e-SAJ fora desta vitrine, com o próprio 2º grau já dentro (logo
     * abaixo). Não era decisão: já estava `pronta()`, já tinha escada de preço em
     * `fonte_precos_por_plano` e já respondia — 500 processos no Itaú **e** 500 no INSS, medidos
     * na varredura da auditoria. Ficou construída, ligada e **invisível na consulta avulsa**:
     * ninguém conseguia comprar. Foi o `BuscaCatalogoTest` ("toda fonte pronta dentro de alguma
     * categoria") que a denunciou, e é o que aquele teste existe para pegar.
     *
     * ⚠️ O `500` redondo é TETO do portal, não contagem — ver a auditoria em
     * `docs/verticais/advocacia/conferencia-tribunais.md`. E este é o caderno `cpopg5`, que exige
     * reCAPTCHA v3 (R$ 0,01 de solve nosso, em `custo_captcha`).
     */
    'tjms_esaj_primeiro_grau',
    /*
     * ✅ E o 2º GRAU dos mesmos quatro, mais o TJMS (2026-09-02). Entram pelo MESMO critério: são
     * acervo que não existe no catálogo pago, e aceitam busca por documento — a chave da vitrine.
     *
     * ℹ️ Até 2026-09-06 este comentário abria uma exceção para o TJSP, que ficava fora porque o
     * `cposg` "não indexaria por documento". Ele indexa (493 num só CNPJ) e entrou junto — os
     * números dos SAJ6 seguem valendo: 1.857 · 783 · 456 · 431 · 10 processos num só CNPJ.
     *
     * ⚠️ O card do TJCE deve dizer TURMA RECURSAL: o acervo de lá é "Fórum das Turmas Recursais",
     * não as Câmaras. Vender como "2ª instância do TJ" prometeria o recurso de vara cível comum,
     * que não está neste acervo.
     */
    'tjal_esaj_segundo_grau', 'tjce_esaj_segundo_grau',
    'tjac_esaj_segundo_grau', 'tjam_esaj_segundo_grau',
    'tjms_esaj_segundo_grau',
    /*
     * PJe: mesma regra de sempre — entra quem ABRE cobertura, fica fora quem divide tribunal.
     *
     * ✅ `tjma_pje_processos`: o Maranhão não existe no catálogo pago. Sem card, a cobertura ficaria
     *    só no monitoramento e ninguém conseguiria comprar a consulta avulsa.
     * ✅ `tjmg_pje_processos` ENTROU em 2026-09-03, no lugar da paga `tjmg_processos`.
     *
     * 🔴 A regra antiga dizia que ele ficava fora porque "são acervos DIFERENTES (clássico vs.
     * eletrônico)" e dois cards confundiriam. **A premissa era falsa, e agora está medida:**
     * `pje.tjmg.jus.br/pje/ConsultaPublica` REDIRECIONA para `pje-consulta-publica.tjmg.jus.br`
     * — mesma página, mesmos 49.305 bytes. É o MESMO portal, lido de duas formas.
     *
     * Duelo na mesma parte (CNPJ 02558157000162), 2026-09-03:
     *
     * |                    | `tjmg_processos` (InfoSimples) | `tjmg_pje_processos` (nossa) |
     * |--------------------|-------------------------------|------------------------------|
     * | processos achados  | 30                            | **30** (mesmo total)         |
     * | fichas completas   | **1**                         | **25**                       |
     * | movimentos         | 15 (de um processo)           | **361**                      |
     * | partes             | 13 (de um processo)           | **228**                      |
     * | documentos         | —                             | **202**                      |
     * | custo NOSSO        | R$ 0,20 (billable)            | **R$ 0,00**                  |
     *
     * **Interseção 25 de 25, divergência ZERO** — nenhum processo que a paga acha e a nossa não.
     * Os 5 restantes a nossa acha e declara em `fichas_truncadas` (teto de 25 fichas, que existe
     * para não derrubar servidor público gratuito); a paga entrega os outros 29 como número CRU.
     *
     * ⛔ `tjmg_processos` sai da prateleira: mesmo dado, mesmo preço ao cliente, menos conteúdo e
     * R$ 0,20 do nosso caixa. Continua REGISTRADA como queda — se o PJe cair, ela volta por
     * configuração, sem código.
     *
     * ⛔ **E as cinco saíram do PROJETO em 2026-09-14** — classes, provider e rota do RPA. O bloco
     * acima fica como a medição que sustentou a entrada delas; o que as tirou foi outro número: a
     * consulta pública do PJe não passa de 30 processos por documento, entrega os mais ANTIGOS e
     * não pagina. TJMA, TJPE e TRF1 ficaram sem cobertura nenhuma; TJMG ganhou o eproc no mesmo
     * dia e o TRF6 já preferia o dele.
     *
     * ↩️ O TJMG voltou em 2026-10-23 só por NÚMERO e só para o motor (`TjmgPjeProcessosFonte`, fora
     * desta vitrine): o `5…` que ainda não migrou para o eproc só existe no PJe. O teto de 30 é da
     * busca por documento e não atinge a busca por número. Ver docs/provedores/tjmg/pje.md.
     */
    /*
     * ✅ TRF6 pelo eproc — o card VOLTOU em 2026-09-19, e o que o destravou foi uma remoção.
     *
     * A fonte ficou fora da vitrine desde que nasceu por uma razão real: o card do tribunal
     * nomeava a `trf6_pje_processos`, e ela devolve `nao_encontrado` para processo NATIVO do TRF6
     * (0 de 3 no censo, contra 2 de 2 nos herdados do TRF1). O monitoramento já saía pelo eproc; a
     * consulta avulsa do card, não — e trocar o card era decisão de vitrine, registrada como
     * pendência.
     *
     * Com o PJe fora do PROJETO (2026-09-14) não há duas fontes disputando o tribunal: quem
     * responde pela Justiça Federal de Minas é o eproc, que busca por PARTE — a chave da vitrine.
     */
    'trf6_eproc_processos',
    'trf6_eproc_segundo_grau',
    'tjto_sproc_historico',
    'tjto_eproc_primeiro_grau',
    'tjto_eproc_segundo_grau',
    // ✅ TJMG pelo eproc, 1º e 2º grau (2026-09-14) — a porta que devolveu o card a Minas no mesmo
    // dia em que o PJe saiu. Ver `TjmgEprocPrimeiroGrauFonte`.
    'tjmg_eproc_primeiro_grau',
    'tjsc_eproc_primeiro_grau',
    'tjmg_eproc_segundo_grau',
    'tjsc_eproc_segundo_grau',
    // ✅ TJRJ pelo eproc, 1º e 2º grau (2026-09-17) — os primeiros cards processuais do Rio que
    // entregam movimentação. Ver `TjrjEprocPrimeiroGrauFonte` e `TjrjEprocSegundoGrauFonte`.
    'tjrj_eproc_primeiro_grau',
    'tjrj_eproc_segundo_grau',
    // TJAC/TJMS (dois graus) e TJSE (1º): homologados em 2026-10-01; gates por portal.
    'tjac_eproc_primeiro_grau',
    'tjac_eproc_segundo_grau',
    // TJPR eproc (21/11/2026): só busca por documento. docs/provedores/tjpr/eproc-smokes.md.
    'tjpr_eproc_primeiro_grau',
    'tjpr_eproc_segundo_grau',
    // TJSP eproc por CPF/CNPJ (01/12/2026): só documento; o número segue no card do e-SAJ.
    'tjsp_eproc_primeiro_grau',
    'tjsp_eproc_segundo_grau',
    'tjms_eproc_primeiro_grau',
    'tjms_eproc_segundo_grau',
    'tjse_eproc_primeiro_grau',
    'tjba_eproc_primeiro_grau',
    'tjba_saj_primeiro_grau',
    'tjba_saj_segundo_grau',
    // ✅ TRF4 (2026-10-01): Justiça Federal de PR, RS e SC — cobertura nova, 1º e 2º grau.
    'tjba_pje_primeiro_grau',
    'tjba_projudi_primeiro_grau',
    'tjba_carteira_cnpj',
    'tjba_carteira_falencias_cnpj',
    'tjba_pje_segundo_grau',
    // ✅ TJCE pelo PJe, 1º grau (13/11/2026): busca por CPF/CNPJ no acervo novo do Ceará (o `3…`), que o
    // e-SAJ não enxerga. Relação de 30 por busca, dividida por data de autuação; sem captcha, R$ 0,00 de
    // origem. Mesmo env da busca (`TJCE_PJE_BUSCA_DOCUMENTO`): desligada, o card sai junto. docs/provedores/tjce/pje.md.
    ...(env('TJCE_PJE_BUSCA_DOCUMENTO', true) ? ['tjce_pje_primeiro_grau'] : []),
    // ✅ AP, MA e RO pelo PJe (14/11/2026): CPF/CNPJ nos dois graus, relação de 30 dividida por data,
    // sem captcha, R$ 0,00 de origem. docs/provedores/tribunais/estados.md.
    'tjap_pje_primeiro_grau',
    'tjap_pje_segundo_grau',
    'tjma_pje_primeiro_grau',
    'tjma_pje_segundo_grau',
    // RO 1º grau fica fora: só por número (busca de 144 s, ver consultas.providers.pje_legado).
    'tjro_pje_segundo_grau',
    'tjpe_pje_primeiro_grau',
    'tjpe_pje_segundo_grau',
    // ✅ TRF5 pelo PJe, 2º grau (15/11/2026): CPF/CNPJ por período, sem captcha. O 1º grau fica fora
    // (a origem lista uma linha só). docs/provedores/trf5/smokes.md.
    'trf5_pje_segundo_grau',
    // ✅ TRF3 pelo PJe, 1º grau (15/11/2026): CPF/CNPJ por período, pela ponte do navegador honesto.
    // docs/provedores/trf3/smokes.md.
    'trf3_pje_primeiro_grau',
    'trf3_pje_segundo_grau',
    // ✅ TJRN pela API PJe 2.x (16/11/2026): CNPJ nos dois graus (BB, 2.000), pela ponte do navegador.
    'tjrn_pje_primeiro_grau',
    'tjrn_pje_segundo_grau',
    // ✅ TJPB 1º grau (16/11/2026): CNPJ pela ponte, desafio do Cloudflare resolvido no Laravel.
    'tjpb_pje_primeiro_grau',
    // ✅ TRF2 pelo eproc (16/11/2026): CNPJ com positivo nas três — Caixa na JFRJ (14), Vale na JFES (401) e no
    // 2º grau (579). Só PJ: a ficha mascara o documento, sem prova de CPF. docs/provedores/trf2/smokes.md.
    'trf2_eproc_rj_primeiro_grau',
    'trf2_eproc_es_primeiro_grau',
    'trf2_eproc_segundo_grau',
    // ✅ TJRR pelo Projudi, 1º grau (14/11/2026): CPF/CNPJ e número, captcha Tencent pago (~R$ 0,04 por
    // ~50 chamadas). docs/provedores/tjrr/README.md.
    'tjrr_projudi_primeiro_grau',
    'tjpa_processos_primeiro_grau',
    // PDPJ/CNJ por tribunal (18/11/2026): ES, PI e RS sem busca por documento própria; AM e PR com a própria fora da varredura.
    // Por grau desde 02/12/2026 (consultas sempre separadas): os 8 tribunais de dois graus vendem
    // `_g1`/`_g2`; a combinada saiu da vitrine e segue na busca nacional (`fontes_internas_busca_nacional`).
    ...\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::vitrinePorGrau(),
    'pdpj_processos_stj',
    // PDPJ (21/11/2026): TSE e os três TJMs, pela tramitação como o STJ.
    'pdpj_processos_tse',
    'trf4_processos_primeiro_grau',
    'trf4_processos_segundo_grau',
    // ✅ TJSP eproc pelo nome da parte (2026-10-02): processos NOVOS do eproc do TJSP, pela lista pública de distribuição.
    // Por grau desde 02/12/2026 (consultas sempre separadas).
    'tjsp_eproc_distribuicao_primeiro_grau',
    'tjsp_eproc_distribuicao_segundo_grau',
    // ✅ TJPR Projudi (2026-09-21) — descoberta por CPF/CNPJ nos dois graus; disponibilidade diária
    // governada pelo canário/breaker (só vende com pool BR saudável). Ver $fontesPublicasValidadas.
    'tjpr_projudi_primeiro_grau',
    'tjpr_projudi_segundo_grau',
    // ✅ TJGO Projudi (2026-09-22) — descoberta por CPF/CNPJ, busca única pros dois graus (a
    // origem não distingue instância por linha, por isso não há card separado de 2º grau aqui).
    // Turnstile via residencial, sem canário próprio ainda. Ver TjgoProjudiProcessosFonte.
    // Por grau desde 03/12/2026: o grau sai da ficha, aberta em todas as linhas da janela.
    'tjgo_projudi_processos_primeiro_grau',
    'tjgo_projudi_processos_segundo_grau',
    // ✅ TJDFT pelo PJe 2.x (2026-09-19) — o primeiro card processual do Distrito Federal, e a
    // quarta das cinco praças do Brasil Salomão a ganhar pesquisa processual (falta a BA, barrada
    // por Tencent TCaptcha no PJe 1.x). Entra pelo critério de sempre: acervo que não existe no
    // catálogo pago e que aceita busca por documento, a chave desta vitrine.
    'tjdft_pje_primeiro_grau',
    'tjdft_pje_segundo_grau',
    // ⛔ `tjrj_processos` e `tjrj_eproc_processos` SAÍRAM da prateleira em 2026-09-17, substituídas
    // pelas duas acima — o mesmo desfecho da `tjmg_processos`. Estavam aqui como dois cards "em
    // manutenção": o legado travado no `600` e o eproc revendido que não trazia movimentação. As
    // classes seguem registradas, fora de venda.
    // `trt_processos` NÃO entra: a consulta unificada da Justiça do Trabalho só aceita
    // `grau` + `numero_processo`, então não há como comprá-la informando um CPF/CNPJ,
    // que é a chave desta vitrine. Ela existe para o monitoramento, que endereça pelo
    // número. Listá-la aqui venderia o que não se entrega.
    'tse_processos', 'trf2_processos',
    'trf5_processos',
    // ⛔ `tjmg_processos` SAIU da prateleira em 2026-09-03 — substituída pela gratuita
    // `tjmg_pje_processos`, que lê o MESMO portal e entrega 25 fichas onde ela entrega 1.
    // Ver o duelo medido no bloco do PJe acima. Segue registrada como queda.
    'mp_sp_inquerito_civil', 'carf_processo', 'comprot_processo',
    'cade_processos', 'cvm_processo_administrativo', 'cnj_seeu_processos',
    // ✅ TJMT (2026-10-15) — o portal voltou com a Consulta Processual unificada (PJe 1º/2º,
    // Apolo, Projudi), JSON público sem captcha. Card único para os dois graus. Classe:
    // `TjmtProcessosFonte`. Liberação em `fontes_publicas_liberadas` + `fontes_janela_admin`.
    // Por grau desde 01/12/2026 (consultas sempre separadas): a combinada saiu da vitrine.
    'tjmt_processos_primeiro_grau',
    'tjmt_processos_segundo_grau',
    // ✅ TRF1 (2026-10-16) — consulta pública do PJe 1.x, 1º e 2º grau, sem captcha. Teto de 30 por
    // busca contornado por partição da data de autuação (`Trf1PjeProvider`). Card único. Liberação
    // em `fontes_publicas_liberadas` + `fontes_janela_admin`.
    'trf1_pje_primeiro_grau',
    'trf1_pje_segundo_grau',
];

// Fontes cujo ramo PF foi EXERCIDO contra a origem, com pedido real e documento na mão. Vive em
// código (e não só na env) porque é prova, não configuração de ambiente: quem lê a lista vê ao lado
// a certidão que a sustenta. A env continua somando — as duas listas são unidas em
// `fontes_pf_liberadas`, e nada do que já estava lá se perde.
//
// As 5 do TJSP entraram em 2026-09-12 (pendência #21). Os 5 modelos rodam UM código, parametrizado
// por `camposPfDoModelo()`, e existem só DUAS formas de pedido — a completa (RG, gênero, mãe,
// nascimento: modelos 6 e 94) e a mínima (RG, gênero opcional: modelos 58, 52 e 54). As duas foram
// provadas ponta a ponta no CPF do dono, cada uma com certidão NEGATIVA na mão e lida pelo
// `CertidaoSajPdf` sem ajuste:
//   • forma completa → pedido 100309713, modelo 6, certidão **4624598**
//   • forma mínima   → pedido 100309714, modelo 52, certidão **4624600**
// Falências (58) e execução penal (94) herdam a forma da irmã; inventários (54) é PF-ONLY no
// tribunal, então é esta linha que faz aquele produto existir pela primeira vez.
// Evidência: `assets-privados/smokes/2026-09-12-tjsp-sco-pf/`.
$fontesPfValidadas = [
    // CCIR do Incra (25/12/2026): o robô próprio emite para titular PF (CPF, natureza "Produtor Rural"). Medido com
    // CPF que não é do imóvel: o Incra recebeu e recusou com "dados divergentes", R$ 0. Produtor rural é quase sempre PF.
    'sncr_ccir',
    // PF TJMS: criminal homologada em 12/10/2026 (664117, sem SEEU). Cível, falência e inventários
    // pelo portal eproc em 23/11/2026 (pedidos 13763, 13765 e 13767, PDF aberto, CPF do dono).
    'certidao_tjms_direta',
    'certidao_tjms_criminal',
    'certidao_tjms_falencia',
    'certidao_tjms_inventarios',
    // TJAL — PF medido em 2026-09-12 no CPF do dono, o mesmo critério dos smokes de PF do TJSP
    // (cada envio é ato jurídico em nome do consultado). O tribunal exige RG, gênero,
    // NACIONALIDADE e ESTADO CIVIL nos três modelos, e mais mãe e nascimento na criminal — tudo
    // descoberto por recusa de validação, que não protocola nada.
    //
    // ✅ Certidão de PF na mão: **004944186** (cível), que imprime *"FELIPE DEVECCHI DAIGE,
    // brasileira, solteiro, vinculado ao RG: 2410267"* — é o eco que PROVA os códigos do portal
    // (nacionalidade `1` = brasileira, estado civil `1` = solteiro), que nenhum buscador nos deu.
    //
    // ✅ E as outras duas fecharam no mesmo dia, com o PDF aberto e lido sem ajuste: **004944344**
    // (criminal, "AÇÕES CRIMINAIS com condenação transitada em julgado ou EXECUÇÕES PENAIS") e
    // **004944340** (falência). As três NEGATIVAS, validade de 30 dias, documento conferido.
    'certidao_tjal_civel',
    'certidao_tjal_criminal',
    'certidao_tjal_falencia',

    // TJRJ/CJE — PF medido em 2026-09-17 no CPF do dono, mesmo critério do TJAL. O CJE aceita pessoa
    // física só com NOME e CPF: nascimento e filiação são opcionais nos dois ramos (medido sem
    // protocolar), e vão quando o cadastro os tem.
    //
    // ✅ **As QUATRO com certidão de PF na mão**, todas NEGATIVAS, com o CPF impresso conferido
    // contra o pedido: cível `2026.6932211.659-1` (`CADQ66232-FRP`) · criminal `2026.6937737.948-1`
    // (`CADQ68565-BJN`) · falência `2026.6937743.594-1` (`CADQ68568-MNE`) · fazendária
    // `2026.6937756.877-1` (`CADQ68578-NOP`). Todas na Comarca da Capital.
    'certidao_tjrj_civel',
    'certidao_tjrj_criminal',
    'certidao_tjrj_falencia',
    'certidao_tjrj_fazendaria',

    // PF TJDFT, só a cível (NUCER): CPF do dono em 22/12/2026, nome conferido pelo tribunal, certidão
    // NEGATIVA com selo `2026.CTD.B4Q0.CS37.J8NW.TUV3.31IH` e o CPF impresso. R$ 0 (API pública + ALTCHA).
    'certidao_tjdft_civel',

    'certidao_tjsp_falencias_direta',
    'certidao_tjsp_inventarios_direta',
    'certidao_tjsp_civel_direta',
    'certidao_tjsp_criminal_direta',
    'certidao_tjsp_execucao_penal_direta',
];

$fontesPublicasAdicionais = array_values(array_filter(array_map(
    fn ($chave) => trim((string) $chave),
    explode(',', (string) env('ADVOCACIA_FONTES_PUBLICAS_LIBERADAS', ''))
)));

// 🔴 O prazo do TJMG, dito ANTES da compra e com o número CERTO. As duas certidões (cível e
// criminal) compartilham o fluxo inteiro, então compartilham este texto — duas cópias divergiriam
// no dia em que o tribunal mudasse o prazo, e a que ficasse velha estaria mentindo numa tela de
// cobrança.
//
// Três coisas medidas, e as três precisam estar aqui:
//   1. a emissão direta é o caminho COMUM (o pedido de prova saiu no mesmo minuto), então prometer
//      "2 dias" por padrão seria pessimismo que faz perder venda;
//   2. quando cai na análise são **2 DIAS ÚTEIS**, não 48 horas, e o servidor pode PRORROGAR —
//      pedido de sexta vence na terça;
//   3. existe um terceiro ramo que a automação NÃO fecha: o tribunal pode atribuir pendência e
//      exigir comparecimento ao Fórum da comarca com os documentos do alvo. Aí o dinheiro volta.
// Fonte: cartilha da Corregedoria-Geral de Justiça (out/2019), §2.6 de
// docs/verticais/advocacia/certidao-tjmg-rupe.md.
// 🔴 O NÚMERO vem do mesmo env que `rpa.tjmg.prazo_dias_uteis` — o comentário de lá já dizia
// "prazo que a TELA promete antes da compra", mas nada na tela o lia. Dois lugares com o número
// escrito à mão divergiriam no dia em que o tribunal mudasse o prazo, e o que ficasse velho estaria
// mentindo numa tela de cobrança. `TjmgPrazoNaVitrineTest` guarda a igualdade.
$prazoDiasTjmg = (int) env('RPA_TJMG_PRAZO_DIAS_UTEIS', 2);

$prazoTjmg = [
    // Teto de 20 caracteres no chip do rodapé do card; 'Prazo: 2 dias úteis' tem 19.
    'rotulo' => 'Prazo: '.$prazoDiasTjmg.' dias úteis',
    // `PESO_ENTREGA` (2) na taxonomia do `CatalogoFontesAvulsas`: é aviso de que o resultado pode
    // não sair na hora, não de algo que o usuário precise fazer antes de comprar. Fica abaixo do
    // chip da comarca (PESO_ACAO), que é a escolha sem a qual a consulta nem roda.
    'peso' => \App\Services\Advocacia\CatalogoFontesAvulsas::PESO_ENTREGA,
    'texto' => 'A maioria das certidões sai na hora, em segundos. Quando o sistema do TJMG encontra '
        .'uma inconsistência, o pedido vai para análise de um servidor e o tribunal informa a '
        .'previsão de '.$prazoDiasTjmg.' DIAS ÚTEIS, que ele pode prorrogar: um pedido de sexta '
        .'pode vencer na terça. Você não precisa esperar na tela: a consulta fica em andamento e '
        .'avisamos quando a certidão sair. Em casos raros o tribunal atribui pendência e exige '
        .'comparecimento ao Fórum da comarca com os documentos do consultado; nesse caso a '
        .'automação não tem como concluir, e o valor volta para o seu saldo.',
];

$tjscFonte = (bool) env('EPROC_CERTIDOES_TJSC_FONTE', false);
$tjscProtocolo = (bool) env('EPROC_CERTIDOES_TJSC_PROTOCOLO', false);
$civeisTjsc = $tjscFonte && $tjscProtocolo
    ? ['certidao_tjsc_civel_1g', 'certidao_tjsc_civel_2g'] : [];

return [
    'tjsc_eproc' => ['fonte' => $tjscFonte, 'protocolo' => $tjscProtocolo],
    // Vertical advocacia — consulta à la carte por fonte (docs/verticais/advocacia/certidoes.md).
    // PREÇO DE VENDA por fonte, em R$ (≠ consultas.fontes.*, que é o CUSTO InfoSimples usado no
    // estorno). Default R$ 1,00/fonte (decisão 2026-07-21); ajuste guiado pelo header.price
    // observado nas respostas. Override por fonte em 'precos'.
    'preco_fonte_default' => (float) env('ADVOCACIA_PRECO_FONTE_DEFAULT', 1.00),

    // Fontes EXCLUÍDAS do preço fixo por plano (`preco_avulsa_infosimples`, decisão 2026-08-22,
    // ver SPEC_PRECO_AVULSA_INFOSIMPLES.md). Fonte de repasse (`FontePrecoDinamico`) já se exclui
    // sozinha via instanceof — esta lista é só para fonte de CHAVE que não é InfoSimples e por
    // isso não tem o custo baixo que sustenta o piso de R$0,40.
    'preco_plano_excecoes' => [
        // PJe TJBA por partes custa até 40 captchas: preço próprio no Gratuito (Felipe, 2026-10-05).
        'tjba_pje_primeiro_grau',
        'tjba_pje_segundo_grau',
        // Provedor Direct Data, custo real R$1,84 — R$0,40 nela seria vender abaixo do custo.
        'vinculos_societarios',
        // A nacional com datas custa R$ 1,80 na Sollos #217 e exige preço próprio.
        'protestos',
        // Idem: `historico_veicular` é Direct Data e custa R$ 1,80 de tabela. No piso de
        // R$ 0,40 do preço fixo por plano, cada consulta daria R$ 1,40 de prejuízo.
        'historico_veicular',
        // Idem: `obito_parentescos` é Direct Data e custa R$ 1,44 de tabela — no piso de R$ 0,40
        // cada consulta daria R$ 1,04 de prejuízo.
        // ⚠️ A irmã `obito` NÃO entra aqui de propósito: a R$ 0,36 de custo o piso de R$ 0,40
        // ainda deixa margem (R$ 0,04). É a única fonte do catálogo em que o piso quase encosta no
        // custo — se a fatura vier acima de R$ 0,40, ela precisa entrar nesta lista.
        'obito_parentescos',
        // Cadastral GRÁTIS (minhareceita.org, custo zero) — não é fonte InfoSimples, e o preço
        // fixo do plano (mínimo R$0,40) transformaria a consulta cadastral em paga. Achado pelo
        // teste `ConsultaAvulsaFontesTest > seleção só de fontes gratuitas respeita o cap` na
        // implementação desta spec (2026-08-22): sem esta linha, `cadastro` custava R$1,00.
        'cadastro',
        // Base local RFB gratuita; usa a mesma cota pré-depósito do cadastro.
        'participacao_societaria',
        // Provedor Skynet: consulta contada num plano próprio, fora da economia InfoSimples.
        'investigativa_cpf',
        // Idem, mesma ponte e mesmo plano do bot.
        'busca_cpf_por_nome',
        'titular_telefone',
        'titular_email',
        // Idem: mesma ponte, mesmo plano do bot. A diferença para a linha acima é que esta TEM
        // escada por tier (`precos_por_plano`) — escapar do piso de R$ 0,40 não podia significar
        // perder o benefício de assinatura na fonte que fecha a busca de veículos.
        'confirmacao_veicular',
    ],

    // Kits cujo percentual vale em TODAS as fontes, inclusive as que o desconto de kit pula por já
    // terem preço de plano ou preço absoluto. "Endereço atualizado" (Felipe, 18/12/2026): as duas
    // bases de localização juntas saem a R$ 24,90, e não a R$ 29,80.
    'kits_desconto_em_tudo' => ['endereco-atualizado'],

    // Preço comercial ABSOLUTO fora de inclusão explícita: não leva kit nem desconto percentual.
    // A decisão para `/nome` e `/cpf3` foi R$ 1,00 nos planos que não incluem Skynet (2026-08-26).
    // No Corporativo (`enterprise`), as cinco fontes Skynet estão em `fontes_inclusas` e custam
    // R$ 0,00 em qualquer superfície (decisão 2026-09-01). A inclusão vence esta trava; nos demais
    // planos ela preserva o mesmo preço na vitrine e dentro da investigação (R$ 19,90 e R$ 9,90 desde 18/12/2026).
    'precos_sem_desconto' => [
        'investigativa_cpf', 'busca_cpf_por_nome', 'titular_telefone', 'titular_email',
        // O `precoDe()` já devolve o preço do plano (desconto percentual); não descontar de novo.
        'tjba_pje_primeiro_grau', 'tjba_pje_segundo_grau', 'quod_restritivo_acoes',
    ],

    // Expansão de páginas sob demanda (fontes `FontePaginada` — hoje só o TJSP, 25 por página).
    // A página 1 vem na consulta normal a preço de fonte; as demais só rodam depois do usuário
    // ver o preço EXATO (que só existe quando a origem informa quantas páginas há) e aceitar.
    // Spec: docs/plataforma/camada-consultas/paginacao-sob-demanda.md.
    'paginacao' => [
        // R$ 1,00 = preço de fonte, 5× o custo InfoSimples (R$ 0,20/página). Era R$ 0,50 sob o
        // argumento de "mesma chamada repetida, não trabalho novo"; virou preço cheio em
        // 2026-08-01 por decisão comercial — página adicional é acervo adicional, e o desconto
        // deixava a relação completa mais barata que consultar duas fontes.
        'preco_pagina_adicional' => (float) env('ADVOCACIA_PRECO_PAGINA_ADICIONAL', 1.00),
        // Teto por COMPRA: **50 páginas** (decisão do Felipe, 2026-09-23). Era 20 (≈ R$ 20,00 com a
        // página a R$ 1,00): pouco para quem investiga de verdade — no TJGO, 20 páginas são 300
        // processos de uma relação de 7.989 páginas. A exposição máxima de um clique sobe para
        // R$ 50,00 nas fontes a R$ 1,00/página; o modal mostra o total fechado antes do débito.
        // Quem precisa de mais repete a ação conscientemente; o que já foi pago não é recobrado.
        'max_paginas' => (int) env('ADVOCACIA_MAX_PAGINAS_EXPANSAO', 50),
        // Teto por CONSULTA (resultado × fonte), somando todas as compras: acima dele a tela não
        // vende e mostra o caminho do suporte (`ExpansaoPaginasService::tetoPaginas`). 0 = sem teto.
        // 200 páginas ≈ 3.000 processos no TJGO / 5.000 no e-SAJ. Decisão de 2026-09-23.
        'teto_paginas_por_consulta' => (int) env('ADVOCACIA_TETO_PAGINAS_POR_CONSULTA', 200),
        // Páginas por execução do job. `queue.connections.database.retry_after` é 90s e job que
        // estoura isso é RE-EXECUTADO — pagaríamos de novo pela mesma página. 8 × ~1,5s dá folga.
        'paginas_por_execucao' => (int) env('ADVOCACIA_PAGINAS_POR_EXECUCAO', 8),
        /*
         * 🔴 Orçamento de TEMPO por execução do ExpandirPaginasJob, independente do teto acima.
         * O worker mata em 600 s; com a página mais lenta medida (~90 s no portão do e-SAJ,
         * 2026-10-07) 360 s deixam folga para a página em curso terminar.
         */
        'segundos_por_execucao' => (int) env('ADVOCACIA_SEGUNDOS_POR_EXECUCAO', 360),
        /*
         * 🔴 Exceção POR FONTE ao teto acima. O worker mata por TEMPO (`--timeout=600`), e página
         * do TJGO abre ficha + "Responsáveis" dos 15 processos: ~45 s cada com as fichas em
         * paralelo (medido 2026-09-23; eram ~2 min em fila). 5 por execução ≈ 4 min.
         */
        'paginas_por_execucao_por_fonte' => [
            'tjgo_projudi_processos' => (int) env('TJGO_PAGINAS_POR_EXECUCAO', 5),
            // Cada página de um grau lê 10 páginas da relação: até ~2,5 min.
            'tjgo_projudi_processos_primeiro_grau' => 2,
            'tjgo_projudi_processos_segundo_grau' => 2,
        ],
    ],

    // E-mail para onde a certidão é enviada quando a fonte exige `email` no formulário (TRF
    // unificada via CJF; TJs 2-etapas na fase 4).
    //
    // Caixa de SISTEMA que os tribunais usam como destino do documento E é lida por IMAP na trilha
    // e-mail (docs/verticais/advocacia/certidoes.md). **Nunca o e-mail do usuário.**
    //
    // 🔴 É a caixa da MÁQUINA (`certidoes@`), separada do canal humano (`contato@`, remetente e
    // destino das respostas de cliente) desde 2026-08-12. Misturar as duas faz o leitor IMAP varrer
    // conversa de gente atrás de anexo de tribunal — e um e-mail humano com PDF anexado vira
    // candidato a casar com pedido de certidão.
    'email_solicitante' => env('ADVOCACIA_EMAIL_SOLICITANTE', 'certidoes@oficialdata.com.br'),

    // Catch-all do domínio LIGADO (medido em 2026-08-29: 6 endereços inventados chegaram todos em
    // `certidoes@`). É o que permite um endereço ÚNICO POR PEDIDO — `certidoes-<hash>@` — e com ele
    // furar a janela de "1 uso a cada 30 min por endereço" do `email_envio` do TJSP: sem isso, as 5
    // certidões de distribuição do mesmo alvo levariam 2h30 para sair.
    // ⚠️ O separador é `-`: `+` foi medido e NÃO chega nesta hospedagem.
    // Desligar devolve a caixa fixa (pedido continua saindo, sujeito à janela). Ver
    // `App\Support\EmailPedidoCertidao` e docs/verticais/advocacia/certidoes-distribuicao-tjsp.md §3.
    'catchall_pedidos' => (bool) env('ADVOCACIA_CERTIDOES_CATCHALL', true),

    // (Removido: `cpf_solicitante` de sistema. O CPF do solicitante da CEAT é SEMPRE o do dono da
    // conta — users.cpf, injetado no alvo pelo job. Um CPF de sistema como requerente emitiria
    // certidão em nome de terceiro, PII. Sem CPF do dono → CEAT INDISPONÍVEL, não cobra.)

    // Quem ASSINA os requerimentos que saem para origens sem porta automática (hoje: a certidão
    // criminal de 2º grau do TJSP, pelo `RequerimentoEmailProvider`).
    //
    // 🔴 **É uma pessoa, e ela se responsabiliza.** O modelo do TJSP fecha com *"O solicitante se
    // responsabiliza pela veracidade das informações prestadas"* — não é assinatura decorativa. Por
    // isso não há default: sem `signatario_nome` o montador LANÇA, e a fonte falha na hora em vez de
    // mandar ao tribunal uma peça sem requerente identificado.
    //
    // ⚠️ Isto NÃO contradiz a nota do `cpf_solicitante` acima. Lá o CPF de sistema viraria o
    // TITULAR da certidão (emitir documento em nome de terceiro); aqui ele é o REQUERENTE de uma
    // certidão pública e gratuita sobre outra pessoa, que é o que a norma da CGJ autoriza. O nome do
    // signatário sai impresso no documento entregue ao cliente — como já ocorre na
    // `certidao_tjsp_civel_2grau` por conta da credencial de sistema (PDF da certidão 2488753).
    'requerimento' => [
        'signatario_nome' => env('ADVOCACIA_REQUERIMENTO_SIGNATARIO_NOME', ''),
        'signatario_cpf' => env('ADVOCACIA_REQUERIMENTO_SIGNATARIO_CPF', ''),
        'signatario_papel' => env('ADVOCACIA_REQUERIMENTO_SIGNATARIO_PAPEL', 'Assinatura do Interessado'),
        // Telefone FIXO para contato: o requerimento do TJSP o pede nominalmente ("nº de telefone
        // fixo para contato, caso seja necessário").
        'telefone' => env('ADVOCACIA_REQUERIMENTO_TELEFONE', ''),
    ],

    // Prazo da certidão criminal de 2º grau do TJSP. 🔴 Os 5 dias do tribunal são ÚTEIS e só
    // começam no primeiro dia útil APÓS o recebimento do e-mail; 12 corridos cobrem um fim de
    // semana e um feriado sem falhar o pedido com a certidão ainda em produção.
    'certidao_tjsp_criminal_2grau' => [
        'prazo_dias' => (int) env('ADVOCACIA_TJSP_CRIMINAL_2G_PRAZO_DIAS', 12),
    ],

    // Teto de presets pessoais ("meus planos") por usuário — a tela de consulta carrega todos a
    // cada render, então a lista precisa de fim.
    'max_presets_por_usuario' => (int) env('ADVOCACIA_MAX_PRESETS', 30),

    // Fontes JÁ VALIDADAS com CPF real autorizado. As classes podem ter o branch PF pronto, mas
    // `aceitaPessoa()` só libera o CPF quando a chave estiver nesta lista — evita vender uma
    // capacidade apenas teórica antes de confirmar params, payload, cobrança e comprovante.
    // CSV de CHAVES (não slugs). Ex.: cndt,certidao_stj.
    //
    // ⚠️ A conferência de 2 etapas NÃO depende desta lista — ler pedido que já existe é idempotente,
    // e o pedido de PF protocolado pela revenda já baixa pelo SAJ nosso.
    'fontes_pf_liberadas' => array_values(array_unique(array_merge(
        $fontesPfValidadas,
        $civeisTjsc,
        array_values(array_filter(array_map(
            fn ($chave) => trim((string) $chave),
            explode(',', (string) env('ADVOCACIA_FONTES_PF_LIBERADAS', ''))
        ))),
    ))),

    // As fontes validadas acima ficam públicas por decisão de produto. O CSV permite acrescentar
    // outras depois; todas as demais permanecem registradas e visíveis como manutenção.
    /*
     * Fontes sem card que a busca nacional usa (02/12/2026). O tribunal responde os dois graus numa
     * chamada e o preço da busca nacional é fixo: separar ali não traz receita e dobraria a carga na
     * origem. Na tela e na API a venda é por grau. `CatalogoFontesAvulsas::grupos(comReservas: true)`
     * as conta como disponíveis, como as reservas do PDPJ.
     */
    'fontes_internas_busca_nacional' => [
        'tjmt_processos',
        'tjgo_projudi_processos',
        ...array_map(fn (string $s) => \App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::PREFIXO.$s, \App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::VITRINE_POR_GRAU),
    ],

    /*
     * Tribunal em que a fonte própria por CPF/CNPJ não lê todo o acervo (03/12/2026): a PDPJ combinada entra
     * AO LADO dela no modal "Buscar processos" e na busca nacional, nunca as `_g1`/`_g2`. TJMG: o eproc não tem
     * o PJe que ainda não migrou, e o PJe próprio só abre por número (lote 1175: PDPJ 2 processos, eproc 0).
     * Medidos em 03/12/2026, R$ 0: TJRJ (o próprio por documento é só o eproc; 13 de 15 processos só na PDPJ,
     * todos de fora do eproc), TJCE (PJe do 2º grau só por número; 4 agravos só na PDPJ) e TJAL (eproc próprio fechado
     * por 403; juizados já migrados só na PDPJ).
     * Regra em `PdpjProcessosFonte::cabeComoReserva()`.
     */
    'pdpj_ao_lado_da_propria' => ['tjmg', 'tjrj', 'tjce', 'tjal'],

    'fontes_publicas_liberadas' => array_values(array_unique(array_merge(
        $fontesPublicasValidadas,
        $civeisTjsc,
        \App\Support\Consultas\FontesRetiradas::filtrar(array_diff($fontesPublicasAdicionais, ['certidao_tjpa_civel'])),
        env('ADVOCACIA_CERTIDAO_TJPA_CIVEL_HABILITADA', false) ? ['certidao_tjpa_civel'] : [],
    ))),

    // Regionais trabalhistas com `200` PROVADO na consulta unificada `tribunal/trt/processo`.
    //
    // A unificada atende 22 regionais atrás de UM endpoint, mas cada uma é um PJe distinto por
    // trás da fachada — e `trf2_processos` já custou a lição de que param publicado não é prova
    // de índice. `TrtProcessosFonte::tribunaisAtendidos()` declara cobertura SÓ para o que está
    // aqui; para as demais o `TribunalRouter` recusa antes de cobrar, dizendo a verdade.
    //
    // CSV de NÚMEROS de região (ex.: `2,15`). TRT3 (MG) e TRT23 (MT) não existem no catálogo
    // InfoSimples e são descartados pela própria fonte, mesmo que apareçam aqui.
    'trt_regioes_provadas' => array_values(array_filter(array_map(
        fn ($regiao) => trim((string) $regiao),
        explode(',', (string) env('ADVOCACIA_TRT_REGIOES_PROVADAS', ''))
    ))),

    // 🔴 Fontes que só rodam na CONTA que a operação habilitou (`App\Support\FonteSensivel`),
    // além de tudo o que `fontes_sensiveis` já exige. Gate de 2026-09-12.
    //
    // ⚠️ **Este eixo é sobre a ORIGEM do dado, não sobre a natureza dele** — e é por isso que ele
    // NÃO é a mesma lista que `fontes_sensiveis` logo abaixo. Certidão criminal do TJMG e
    // antecedentes da PF são dado tão sensível quanto qualquer coisa aqui, e continuam exigindo
    // finalidade declarada; mas vêm de provedor com contrato, e não há ninguém a mais para
    // identificar além de quem já declara a finalidade. As cinco do agregador do Telegram não têm
    // contrato, DPA nem origem nomeável: quem as usa precisa estar identificado, um cliente por
    // vez, com motivo na trilha administrativa.
    //
    // 🔴 Unir as duas listas foi o erro da primeira versão: tirar uma fonte deste gate apagava
    // junto a exigência de finalidade dela, que é controle de LGPD e não tem relação com origem.
    //
    // Entrar aqui é decisão de produto. Fonte de agregador sem contrato nasce nesta lista.
    'fontes_somente_admin' => ['serasa'],
    'fontes_credito_estudio' => ['serasa', 'quod_restritivo_acoes'],

    'fontes_liberacao_por_conta' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('ADVOCACIA_FONTES_LIBERACAO_POR_CONTA',
            'investigativa_cpf,busca_cpf_por_nome,titular_telefone,titular_email,confirmacao_veicular')),
    ))),

    /*
    | Fontes cujo CAMINHO PRÓPRIO cobre só parte do país — 2026-11-09.
    |
    | Cortesia não as zera: fora das UFs cobertas a chamada sai por provedor que fatura, e zerar
    | pagaria o terceiro sem cobrar ninguém (decisão do Felipe: "não entra por 00, entra por preço
    | de revenda"). Degradam para `custo`, igual ao repasse de emolumento —
    | {@see \App\Support\Consultas\AcordoComercial::regraSemImpostos()}.
    |
    | 🔴 Não se infere de `CustoFonte::de()`: aquele aplica o atalho do caminho direto e devolve
    | R$ 0,00 para as duas, que é exatamente o engano que esta lista existe para não repetir.
    |
    | - `cnd_estadual`: caminho nosso em MG (`sefaz_mg_cdt`) e RS (`sefaz_rs_csf`); nas outras 15
    |   UFs da vitrine sai pela revenda, medida a R$ 0,2232 em 65 chamadas nos 60 dias até 08/11.
    | - `cnd_municipal`: o caminho próprio (`webcidadao`) atende **só Piumhi/MG**.
    |
    | Chave nova com cobertura parcial entra aqui no mesmo commit em que o caminho próprio nasce.
    */
    'fontes_custo_parcial_por_uf' => ['cnd_estadual', 'cnd_municipal'],

    // Dados criminais, mandados e execução penal são sensíveis. Código/testes podem existir, mas
    // nenhuma fonte aparece nem roda em produção sem liberação individual após base legal + DPIA.
    //
    // ⚠️ Esta lista responde "exige FINALIDADE declarada a cada consulta?". Quem responde "só roda
    // na conta habilitada?" é `fontes_liberacao_por_conta`, acima — são eixos diferentes.
    'fontes_sensiveis' => [
        // Certidão CRIMINAL de pessoa no TJMG. Decisão de produto de 2026-08-27 (§7.3 do SDD):
        // como a OficialData assina o pedido perante o tribunal, a criminal sobre terceiro exige
        // finalidade declarada e trilha. A CÍVEL do mesmo tribunal **não** é sensível.
        'certidao_tjmg_criminal' => true,
        // Bureau de crédito (Sollos, 2026-10-07): finalidade declarada a cada consulta. `true` direto —
        // não é gate de liberação; a Sollos tem contrato, então ficam FORA de `fontes_liberacao_por_conta`.
        'credito_score_pf' => true,
        'credito_score_pj' => true,
        'cadastro_quod' => true,
        'quod_restritivo_acoes' => true,
        'renda_presumida' => true,
        'serasa' => true,
        // Placa: revela proprietário. Fora de `fontes_publicas_liberadas` (preço pendente).
        'veicular_base_nacional' => true,
        'veicular_buskar_total' => true,
        'veicular_recall' => true,
        'veicular_fipe' => true,
        'veicular_proprietario_atual' => true,
        'veicular_agregados' => true,
        'veicular_sinistro' => true,
        'veicular_renajud' => true,
        'veicular_renainf' => true,
        'veicular_gravame' => true,
        'veicular_endereco_telefone_placa' => true,
        'veicular_roubo_furto' => true,
        'veicular_leilao_score' => true,
        'investigativa_cpf' => (bool) env('SKYNET_CPF_HABILITADO', false),
        // A busca por nome devolve CPF, nascimento e sexo de gente que não é o alvo — inclusive de
        // homônimos que não têm relação nenhuma com o caso. Gate próprio: ligar a ficha de CPF não
        // pode publicar junto a busca que parte de um nome qualquer.
        'busca_cpf_por_nome' => (bool) env('SKYNET_NOME_HABILITADO', false),
        // Busca reversa de contato: devolve o titular de um número/endereço que pode não ter
        // relação nenhuma com o alvo — e o `/telefone` devolve ENDEREÇO RESIDENCIAL. Gate próprio
        // por comando: ligar a busca por nome não pode publicar junto a localização de alguém.
        'titular_telefone' => (bool) env('SKYNET_TELEFONE_HABILITADO', false),
        'titular_email' => (bool) env('SKYNET_EMAIL_HABILITADO', false),
        // A resposta de `/placa` nomeia o proprietário ATUAL — dado pessoal de terceiro que não é o
        // alvo da investigação. Gate próprio: ligar a ficha de CPF não pode publicar junto a
        // identificação de quem comprou o carro.
        'confirmacao_veicular' => (bool) env('SKYNET_PLACA_HABILITADO', false),
        'antecedentes_pf' => (bool) env('ADVOCACIA_ANTECEDENTES_PF_HABILITADO', false),
        'antecedentes_sp' => (bool) env('ADVOCACIA_ANTECEDENTES_SP_HABILITADO', false),
        'mandado_prisao' => (bool) env('ADVOCACIA_MANDADO_PRISAO_HABILITADO', false),
        'cnj_seeu_processos' => (bool) env('ADVOCACIA_CNJ_SEEU_PROCESSOS_HABILITADO', false),
        // Parentesco é dado pessoal de TERCEIRO que não é parte: o irmão vivo do investigado não
        // pediu nada a ninguém. Gate próprio para que ligar a Direct Data (`CONSULTAS_DIRECTDATA_
        // ATIVO`) não publique a rede familiar junto com as fontes patrimoniais. A irmã `obito`
        // fica de fora: ela fala só do titular consultado.
        'obito_parentescos' => (bool) env('ADVOCACIA_OBITO_PARENTESCOS_HABILITADO', false),
    ],

    // Safeguard LGPD para dado sensível (art. 11): antes de rodar fonte sensível, o advogado
    // declara base legal + finalidade, persistidas na trilha de auditoria (consulta_lotes).
    // Base legal do vertical advocacia: exercício regular de direitos em processo (art. 11, II, d)
    // — o titular é terceiro (parte investigada), consentimento é inviável.
    'sensivel' => [
        'base_legal' => env('ADVOCACIA_SENSIVEL_BASE_LEGAL',
            'Exercício regular de direitos em processo judicial, administrativo ou arbitral '
            .'(LGPD art. 11, II, "d").'),
        'finalidade_min' => 10,   // mínimo de caracteres da finalidade declarada
        'retencao_dias' => (int) env('ADVOCACIA_SENSIVEL_RETENCAO_DIAS', 180),
        // Por quantos dias a finalidade declarada na contratação segue autorizando os ciclos de
        // monitoramento de fonte sensível. `0` = sem prazo.
        //
        // 🔴 Não é a mesma coisa que `retencao_dias` (quanto tempo a trilha é GUARDADA). Aqui é
        // por quanto tempo a declaração ainda AUTORIZA: o art. 6º, III (necessidade) não sustenta
        // consulta indefinida sobre dado sensível a partir de um texto escrito uma vez — encerrado
        // o processo que a justificava, a repetição perdeu o motivo. Ligando o prazo, o ciclo
        // deixa de rodar as fontes sensíveis e a assinatura pede reafirmação.
        'monitoramento_validade_dias' => (int) env('ADVOCACIA_SENSIVEL_MONITORAMENTO_VALIDADE_DIAS', 0),

        // Atalhos do campo "Motivo da consulta" (Felipe, 15/12/2026): os mesmos botões embaixo de
        // TODO campo de motivo, em qualquer tela (`public/js/finalidade-contador.js`, via
        // `App\Support\MotivoAtalhos`). `rotulo` é o que o botão diz, em UMA palavra sempre que der: com
        // o nome comprido, seis botões ocupavam 314 px de altura no celular. `texto` é o que ele escreve,
        // e precisa passar do `finalidade_min` sozinho. A ordem segue o uso real de 193 lotes
        // (15/12/2026): compliance, contraparte de imóvel, sócio e parte contrária lideram.
        // Texto que termina em "nº " deixa o cursor no ponto de completar o número.
        'atalhos' => [
            ['rotulo' => 'Parte contrária', 'texto' => 'Diligência da parte contrária no processo nº '],
            ['rotulo' => 'Citação', 'texto' => 'Localização da parte para citação no processo nº '],
            ['rotulo' => 'Execução', 'texto' => 'Pesquisa de bens para execução no processo nº '],
            ['rotulo' => 'Imóvel', 'texto' => 'Análise de contraparte em locação/compra de imóvel'],
            ['rotulo' => 'Sócio', 'texto' => 'Verificação de sócio antes da assinatura de contrato'],
            ['rotulo' => 'Compliance', 'texto' => 'Compliance de cliente ou fornecedor antes de contratar'],
        ],
        // A Ficha (marca de imóveis) fala com corretor e comprador: atalhos do mundo do imóvel.
        'atalhos_ficha' => [
            ['rotulo' => 'Compra de imóvel', 'texto' => 'Análise do vendedor antes da compra de imóvel'],
            ['rotulo' => 'Locação', 'texto' => 'Análise de locatário ou fiador para locação'],
            ['rotulo' => 'Inventário', 'texto' => 'Levantamento de bens para inventário'],
            ['rotulo' => 'Partilha no divórcio', 'texto' => 'Levantamento de bens para partilha no divórcio'],
            ['rotulo' => 'Cobrança de dívida', 'texto' => 'Localização de bens para cobrança de dívida'],
        ],
    ],

    // Campos adicionais do alvo exigidos antes de cobrar uma fonte PF. O controller valida de
    // novo; o JS usa o mesmo mapa renderizado nos data-attributes para habilitar o submit.
    'requisitos_pf' => [
        // O formulário do TJES exige CPF + Primeiro Nome + Nome da Mãe (pai é opcional); sem o
        // nome da mãe a emissão volta no próprio formulário, depois de a banda do proxy ser gasta.
        'certidao_tjsc_civel_1g' => ['nome', 'nome_mae', 'nome_pai'],
        'certidao_tjsc_civel_2g' => ['nome', 'nome_mae', 'nome_pai'],
        'certidao_tjes' => ['nome', 'nome_mae'],
        'certidao_tjes_civel_2g' => ['nome', 'nome_mae'],
        'certidao_tjes_criminal_2g' => ['nome', 'nome_mae'],
        'certidao_tjpa_civel' => ['nome', 'nome_mae', 'birthdate', 'estado_civil', 'nacionalidade', 'uf_nascimento'],
        'certidao_tjgo_civel_1g_pf' => ['nome', 'nome_mae', 'birthdate'],
        'certidao_tjgo_criminal_1g_pf' => ['nome', 'nome_mae', 'birthdate'],

        'certidao_tjgo_civel_2g_pf' => ['nome', 'nome_mae', 'birthdate'],
        'certidao_tjgo_criminal_2g_pf' => ['nome', 'nome_mae', 'birthdate'],

        // TJRS — MEDIDO em 2026-09-21, em três rodadas: nome+CPF+endereço recusou nos 12;
        // somando sexo, nascimento, nacionalidade, estado civil e UF do RG recusou nos 12 de
        // novo; com RG + órgão + mãe + nascimento, ONZE emitiram. 🔴 `rg` é o que destrava — e
        // nos dois de 2º grau ele é também a ÚNICA âncora de identidade, porque eles não
        // imprimem CPF e o cível devolve o nome do cadastro do TRIBUNAL, não o que enviamos.
        // ⚠️ `nacionalidade` e `estado_civil` ficam de fora: a origem emite sem eles (medido) e
        // o documento sai com a lacuna em branco — default ali seria afirmação falsa sobre a
        // pessoa. Vão junto quando o cadastro os tiver.
        'certidao_tjrs_civel' => ['nome', 'rg', 'orgao_expedidor', 'uf_rg', 'nome_mae', 'birthdate'],
        'certidao_tjrs_falencia' => ['nome', 'rg', 'orgao_expedidor', 'uf_rg', 'nome_mae', 'birthdate'],
        'certidao_tjrs_familia' => ['nome', 'rg', 'orgao_expedidor', 'uf_rg', 'nome_mae', 'birthdate'],
        'certidao_tjrs_orfanologica' => ['nome', 'rg', 'orgao_expedidor', 'uf_rg', 'nome_mae', 'birthdate'],
        'certidao_tjrs_insolvencia' => ['nome', 'rg', 'orgao_expedidor', 'uf_rg', 'nome_mae', 'birthdate'],
        'certidao_tjrs_execucao_patrimonial' => ['nome', 'rg', 'orgao_expedidor', 'uf_rg', 'nome_mae', 'birthdate'],
        'certidao_tjrs_execucao_fiscal' => ['nome', 'rg', 'orgao_expedidor', 'uf_rg', 'nome_mae', 'birthdate'],
        'certidao_tjrs_folha_corrida' => ['nome', 'rg', 'orgao_expedidor', 'uf_rg', 'nome_mae', 'birthdate'],
        'certidao_tjrs_criminal' => ['nome', 'rg', 'orgao_expedidor', 'uf_rg', 'nome_mae', 'birthdate'],
        'certidao_tjrs_inelegibilidade_criminal' => ['nome', 'rg', 'orgao_expedidor', 'uf_rg', 'nome_mae', 'birthdate'],
        'certidao_tjrs_inelegibilidade_civel' => ['nome', 'rg', 'orgao_expedidor', 'uf_rg', 'nome_mae', 'birthdate'],
        // TJBA — MEDIDO em 2026-09-17. PF pede SETE campos onde PJ pede três, e todos vão
        // IMPRESSOS no documento: o tribunal declara que não confere o nome contra base nenhuma.
        // ⚠️ `estado_civil` vira CÓDIGO no provider (`EstadoCivilTjba`) — mandar a palavra derruba
        // o INSERT do tribunal com erro de banco que não nomeia o campo.
        'certidao_tjba_civel' => ['nome', 'rg', 'orgao_expedidor', 'nacionalidade', 'estado_civil', 'nome_mae'],
        'certidao_tjba_falencia' => ['nome', 'rg', 'orgao_expedidor', 'nacionalidade', 'estado_civil', 'nome_mae'],
        'certidao_tjba_criminal' => ['nome', 'rg', 'orgao_expedidor', 'nacionalidade', 'estado_civil', 'nome_mae'],
        'certidao_tjba_criminal_2g' => ['nome', 'rg', 'orgao_expedidor', 'nacionalidade', 'estado_civil', 'nome_mae'],
        'certidao_tjba_juizado_civel' => ['nome', 'rg', 'orgao_expedidor', 'nacionalidade', 'estado_civil', 'nome_mae'],
        'certidao_tjba_inventario' => ['nome', 'rg', 'orgao_expedidor', 'nacionalidade', 'estado_civil', 'nome_mae'],
        'certidao_tjba_interdicao' => ['nome', 'rg', 'orgao_expedidor', 'nacionalidade', 'estado_civil', 'nome_mae'],
        'certidao_tjba_eleitoral_2g' => ['nome', 'rg', 'orgao_expedidor', 'nacionalidade', 'estado_civil', 'nome_mae'],
        'certidao_tjba_juizado_criminal' => ['nome', 'rg', 'orgao_expedidor', 'nacionalidade', 'estado_civil', 'nome_mae'],
        // TJDFT (NUCER, 20/12/2026): só a cível tem ramo PF. O tribunal confere o PRIMEIRO nome na Receita,
        // então o nome é obrigatório; filiação só nas criminal e especial, que seguem só PJ. Provada em
        // 22/12/2026 (`$fontesPfValidadas`).
        'certidao_tjdft_civel' => ['nome'],
        // TJMT (SEC, 2026-10-15): CPF + data de nascimento; o nome vem do próprio cadastro do tribunal.
        'certidao_tjmt_civel' => ['birthdate'],
        'certidao_tjmt_criminal' => ['birthdate'],
        'certidao_tjmt_civel_2g' => ['birthdate'],
        'certidao_tjmt_criminal_2g' => ['birthdate'],
        'certidao_tjmt_eleitoral_1g' => ['birthdate'],
        'certidao_tjmt_eleitoral_2g' => ['birthdate'],
        // TJAL — MEDIDO em 2026-09-12 pelas recusas de validação do próprio tribunal, que não
        // protocolam nada. Duas formas, como no TJSP: a mínima (cível 38, falência 40) e a
        // completa (criminal 39), que soma mãe e nascimento. Provadas com certidão na mão —
        // a cível 004944186 imprime "FELIPE DEVECCHI DAIGE, brasileira, solteiro, …".
        // 🔴 `rg` NÃO entra aqui — é RG × CIN, o mesmo OU exclusivo do TJSP
        // (`SajDistribuicaoDiretaFonteBase::identidade()`, que TJAL herda). Vive em
        // `requisitos_pf_alternativos`, senão um alvo só-CIN seria recusado tendo documento válido.
        'certidao_tjal_civel' => ['nome', 'genero', 'nacionalidade', 'estado_civil'],
        'certidao_tjal_falencia' => ['nome', 'genero', 'nacionalidade', 'estado_civil'],
        'certidao_tjal_criminal' => ['nome', 'genero', 'nacionalidade', 'estado_civil', 'nome_mae', 'birthdate'],
        // TJMS — MEDIDO em 2026-09-22 por `consultarCamposPorModeloSelecionado.do` (fonte real, não
        // recusa de validação como no TJAL/TJBA): gênero é obrigatório nos 4; criminal e crime
        // militar somam mãe, pai e nascimento. `rg` fica fora daqui pelo mesmo motivo do TJAL — é
        // RG × CIN, o OU exclusivo de `requisitos_pf_alternativos`.
        // Diferente do TJAL: o TJMS exige NOME DO PAI também (`nmPai` obrigatório no JSON dos
        // modelos 92/94), não só mãe e nascimento.
        // Cível, falência e inventários saíram do SAJ para o eproc (23/11/2026): no modo "somente com
        // CPF" bastam nome e CPF. Criminal e crime militar seguem no SAJ.
        'certidao_tjms' => ['nome'],
        'certidao_tjms_criminal' => ['nome', 'genero', 'nome_mae', 'nome_pai', 'birthdate'],
        'certidao_tjms_falencia' => ['nome'],
        'certidao_tjms_crime_militar' => ['nome', 'genero', 'nome_mae', 'nome_pai', 'birthdate'],
        'certidao_tjms_inventarios' => ['nome'],
        'cadastro_pf' => ['birthdate'],
        'cnd_federal' => ['birthdate'],
        'bcb_valores_receber' => ['birthdate'],
        'quitacao_eleitoral' => ['nome', 'birthdate'],
        'antecedentes_pf' => ['nome', 'birthdate', 'nome_mae', 'nome_pai', 'uf_nascimento'],
        // SP não aceita o CPF puro: o atestado é emitido contra o DOCUMENTO DE IDENTIDADE. Aqui
        // ficam só os sempre-obrigatórios — o documento é um OU exclusivo (RG+dígito+expedição ou
        // expedição da CIN) que a lista de requisitos, sendo um E, não sabe expressar.
        // `AntecedentesSpFonte::aplicavelPara()` valida o ramo e `motivoIndisponivel()` explica.
        'antecedentes_sp' => ['nome', 'birthdate', 'genero'],
        'mandado_prisao' => [],
        // UF de DOMICÍLIO (não a de nascimento): define a PRT que emite a certidão do MPT. Pedir
        // explicitamente evita emitir na Procuradoria errada — a fonte ainda aceita o fallback
        // por UF de nascimento nos caminhos sem formulário (retry/smoke).
        'certidao_mpt' => ['uf'],
        // Certidões de distribuição do TJSP em PF: a origem exige documento de IDENTIDADE além do
        // CPF (`606` billable sem ele — medido em 2026-08-30). Como no `antecedentes_sp`, o
        // documento é um OU exclusivo (RG × expedição da CIN) que esta lista, sendo um E, não
        // expressa: quem valida é `TjspDistribuicaoFonteBase::identidade()`. Aqui fica o `nome`,
        // que é sempre obrigatório.
        // O `genero` é exigido em TODA PF (medido, não é do modelo 6 como o painel diz).
        'certidao_tjsp_falencias' => ['nome', 'genero'],
        'certidao_tjsp_inventarios' => ['nome', 'genero'],
        'certidao_tjsp_civel' => ['nome', 'genero'],
        // Os modelos 6 e 7 acrescentam a filiação materna; só o 6 pede o nascimento.
        'certidao_tjsp_criminal' => ['nome', 'genero', 'nome_mae', 'birthdate'],
        'certidao_tjsp_execucao_penal' => ['nome', 'genero', 'nome_mae'],
        // eproc criminal: o formulário exige mãe e nascimento mesmo no modo "somente com CPF" (lido em
        // 24/11/2026). Sem eles o caminho próprio não pede, e a compra nem deve acontecer.
        'certidao_tjsp_criminal_eproc' => ['nome', 'nome_mae', 'birthdate'],
    ],

    /*
     * Documento de identidade da PF, quando a origem aceita QUALQUER UM de dois ramos (RG × CIN)
     * em vez de exigir os dois — o `requisitos_pf` acima, sendo uma lista única, só sabe expressar
     * E: por isso `rg`/`cin_expedicao` ficavam de fora de lá, e nada validava a ausência dos DOIS
     * antes de cobrar. Foi o buraco do lote 704 (2026-09-21): `certidao_tjsp_criminal` cobrou
     * R$ 1,00 de um CPF sem RG nem CIN, a fonte caiu em `nao_aplicavel` DEPOIS de debitar, e só não
     * virou prejuízo porque o job estorna explicitamente esse caso — o aviso deveria ter vindo
     * ANTES de gastar o crédito do cliente, na mesma hora em que `registradores_matricula` avisa
     * de matrícula faltando.
     *
     * Cada fonte lista os GRUPOS alternativos: uma lista de campos por ramo, e o requisito está
     * satisfeito quando PELO MENOS UM grupo tem TODOS os seus campos preenchidos.
     * `AplicabilidadeMatriz::documentoIdentidadeSatisfeito()` é quem lê isto — mesmo ponto único
     * que já decide `requisitos_alvo`/`requisitos_pf`, para as três regras nunca divergirem entre
     * preview, execução e oferta de reconsulta.
     *
     * Fonte sem entrada aqui não ganha exigência nenhuma (comportamento idêntico a antes).
     */
    /*
     * OU entre grupos de campos do BEM, que `requisitos_alvo` (uma lista só, E) não expressa. Com um
     * grupo completo, `requisitos_alvo` da fonte fica satisfeito; sem nenhum, vale a lista normal (é
     * ela que a tela pede). Lido por `AplicabilidadeMatriz::camposFaltantes()`.
     */
    'requisitos_alvo_alternativos' => [
        // CIB do imóvel: o próprio CIB, OU cidade + UF + inscrição do IPTU (a API de documentos manda os três).
        'cib_imovel' => [['cib'], ['imovel_municipio', 'imovel_uf', 'inscricao_imobiliaria']],
    ],

    'requisitos_pf_alternativos' => [
        // TJSP distribuição: RG sozinho, OU a declaração de que o alvo tem CIN (o número dela É o
        // CPF — `TjspDistribuicaoFonteBase::identidade()` já lê os dois exatamente assim).
        'certidao_tjsp_falencias' => [['rg'], ['cin_expedicao']],
        'certidao_tjsp_inventarios' => [['rg'], ['cin_expedicao']],
        'certidao_tjsp_civel' => [['rg'], ['cin_expedicao']],
        'certidao_tjsp_criminal' => [['rg'], ['cin_expedicao']],
        'certidao_tjsp_execucao_penal' => [['rg'], ['cin_expedicao']],
        // SSP-SP: RG completo (RG + dígito + expedição) OU a expedição da CIN — mesmos dois ramos
        // que `AntecedentesSpFonte::rgCompleto()`/`cinCompleta()` já verificam antes de montar o
        // corpo do pedido.
        'antecedentes_sp' => [['rg', 'rg_digito', 'rg_expedicao'], ['cin_expedicao']],
        // TJAL herda `SajDistribuicaoDiretaFonteBase::identidade()` — mesmo RG × CIN do TJSP
        // direto, e é a ÚNICA implementação do TJAL (não há revenda por trás): sem isto, um alvo
        // com CIN e sem RG seria recusado tendo documento de identidade válido.
        'certidao_tjal_civel' => [['rg'], ['cin_expedicao']],
        'certidao_tjal_falencia' => [['rg'], ['cin_expedicao']],
        'certidao_tjal_criminal' => [['rg'], ['cin_expedicao']],
        // TJMS (criminal e crime militar, SAJ) herda o mesmo `identidade()` (RG × CIN) da base.
        'certidao_tjms_criminal' => [['rg'], ['cin_expedicao']],
        'certidao_tjms_crime_militar' => [['rg'], ['cin_expedicao']],
    ],

    // Campos exigidos de TODO alvo (PF ou PJ), além dos requisitos específicos de PF.
    // 🔴 Fontes em JANELA FECHADA: código em produção, preço certo, mas **só admin seleciona e
    // executa**. Estado do meio entre "invisível" e "vendendo", por onde toda fonte nova passa —
    // o card continua no catálogo para todo mundo, com o motivo de manutenção, porque ele anuncia
    // o estado do PRODUTO e não o privilégio de quem olha (mesma regra do selo BREVE da Busca de
    // Bens). Gate único em `App\Support\JanelaFonte`; abrir é tirar a chave daqui, sem deploy.
    //
    // As duas de óbito entram porque a ENTREGA nunca foi exercida: não há conta PJ no portal do
    // Registro Civil, não há operador na fila, e a allowlist do inbox
    // (`consultas.inbox.remetentes_permitidos`) ainda não tem o domínio de onde a certidão chega —
    // sem ele o PDF cai em quarentena e o pedido expira estornando o cliente.
    // A criminal de 2º grau do TJSP entra pelo mesmo motivo das de óbito: a ENTREGA nunca foi
    // exercida. O caminho é medido (os dois modelos `.doc` respondem 200 e o texto exige apenas o
    // que o requerimento preenche), mas nenhum requerimento nosso foi aceito pelo DEPRO ainda — e
    // o tribunal publica `.doc`, enquanto nós mandamos PDF digitado. Vender antes do primeiro
    // deferimento é cobrar por uma entrega não provada, que é exatamente o que a regra das fontes
    // de 2 etapas proíbe. Sai daqui quando o smoke voltar com a certidão.
    //
    // ✅ A `certidao_tjsp_criminal_eproc` PASSOU por aqui e SAIU no mesmo dia (2026-09-10). Ela
    // entrou porque ninguém sabia se respondia pelo eproc ou repetia o acervo do SAJ — e o único
    // jeito de saber era emitir. O PDF da certidão 2515707 respondeu em letras: *"pesquisando os
    // registros de distribuições de AÇÕES CRIMINAIS no sistema eproc"* + *"Necessário complementar
    // com a Certidão de Distribuição de Ações Criminais SAJ SGC"*. É o ciclo completo que esta
    // janela existe para exigir: nasce fechada, o smoke prova a ENTREGA, a chave sai.
    // 🔴 ADITIVA, como `fontes_publicas_liberadas` logo acima — e pela mesma razão. A forma
    // anterior lia SÓ a env, então fonte nova nascia em janela apenas se alguém lembrasse de
    // editar o `.env` do servidor; esquecer publicava a fonte para todo mundo no deploy, que é
    // exatamente o acidente que esta lista existe para impedir. A base fica no código, junto da
    // fonte que ela gateia; a env só ACRESCENTA, e continua podendo fechar a janela de qualquer
    // chave sem deploy. Tirar daqui é ato deliberado, revisado em diff.
    'fontes_janela_admin' => array_values(array_unique(array_merge(
        [
            // CCC (2026-09-24): sessão gov.br humana no rpa-1; abrir depois de medir quanto ela dura.
            'ccc_ie',
            // 🟢 O TJAL SAIU da janela em 2026-09-12, com as três certidões de PJ abertas e
            // conferidas (4944163 cível, 4944164 criminal, 4944165 falência — todas NEGATIVAS,
            // validade de 30 dias, sem custas).
            //
            // 🟢 O TJRS entrou e SAIU no mesmo dia (2026-09-14): as duas certidões foram emitidas e
            // lidas, a recusa foi exercida, e o dono do produto decidiu VENDER sabendo o que a
            // medição achou — a pesquisa do tribunal é por NOME e a recusa não distingue processo
            // de homônimo. As duas coisas estão escritas nos cards, com peso 4, porque mudam o que
            // o cliente compra. Nada a acrescentar aqui: a lista fica vazia de propósito, e é o
            // lugar onde a PRÓXIMA fonte nova nasce.
            //
            // 🟢 O TJDFT entrou em 2026-09-15 e SAIU em 2026-09-16, com as QUATRO certidões que a
            // origem emite abertas e conferidas — as 4 naturezas negativas do CNPJ da casa, a cível
            // POSITIVA do BRB com 313 páginas e a positiva COM EFEITOS NEGATIVOS da falência. O
            // dono do produto decidiu VENDER sabendo o que a medição achou, e as três ressalvas que
            // mudam o que o cliente compra estão nos cards com peso 4 — cobre só o POLO PASSIVO
            // (cível e falência), a criminal só acusa condenação TRANSITADA EM JULGADO, e a
            // ESPECIAL contém a cível. As duas primeiras viajam também no RESULTADO, porque o card
            // não sobrevive à compra.
            //
            // 🟢 O TJRJ entrou e SAIU no mesmo dia (2026-09-17), com o robô próprio do CJE provado
            // nos DOIS ramos por certidões reais emitidas com o CNPJ da casa: `2026.6932155.102-1`
            // (cível, Comarca da Capital) e `2026.6932157.971-1` (falência, Comarca de Petrópolis) —
            // negativas, PDFs abertos, vereditos conferidos contra o texto, pedidos colhidos pelo
            // sweep e arquivados. O dono do produto decidiu VENDER. As ressalvas que mudam o que o
            // cliente compra estão nos cards com peso 4: a certidão cobre só a COMARCA DA SEDE, e a
            // busca é POR SEMELHANÇA de nome.
            //
            // 🟢 A FAZENDÁRIA saiu no mesmo dia (2026-09-17): certidão `2026.6936770.818-1`
            // (Comarca de Petrópolis, CIC `CADF81935-HCX`) aberta e conferida, NEGATIVA. O
            // documento também corrigiu o menu do portal — ele promete "Dívida Ativa Federal" e a
            // certidão lista só Estado e Municípios; o card diz o que a certidão diz.
            //
            // 🟢 A CRIMINAL saiu no mesmo dia: o pedido `2026.6936764.950-1` passou por **"Pré
            // Análise"** (triagem humana do tribunal), foi liberado horas depois e o SWEEP o colheu
            // sozinho — certidão `CADQ68136-BVL`, Comarca da Capital, NEGATIVA, PDF aberto e
            // conferido. A janela do TJRJ fica vazia: as 4 competências pedíveis do CJE vendem.
            //
            // 🟢 O TJBA entrou em 2026-09-17 e SAIU em 2026-09-18, com as NOVE certidões que a
            // origem entrega — PJ e PF — provadas em produção COM O DOCUMENTO OFICIAL do tribunal
            // anexado (`tjba:smoke todas`, nos dois tipos de pessoa, incluindo uma POSITIVA com o
            // processo listado). O que segurava a venda era o PDF, e ele passou a sair junto do
            // veredito em ~8 s (ou pelo `BaixarDocumentoTjbaJob`, com o botão opaco "a caminho").
            //
            // O dono do produto decidiu VENDER sabendo o que a medição achou, e as ressalvas que
            // mudam o que o cliente compra estão nos cards com peso 4 — lidas no PDF, não em
            // tooltip: as CRIMINAIS só acusam condenação TRANSITADA EM JULGADO, a CÍVEL e a
            // FALÊNCIA só listam processos ATIVOS, e a "positiva" de 2º grau é ENCAMINHAMENTO ao
            // SECOMGE (sai INDETERMINADO, nunca Positiva em vermelho).
            //
            // 🟢 TJMT/SEC entrou e SAIU em 2026-10-15: as seis certidões online provadas pelo provider
            // (6/6 com PDF conferido) e pelo produto (lote 973), abertas com OK do dono do produto.
            //
            // 🟢 TRF1 processos entrou e SAIU em 2026-10-16: prova técnica R$ 0, validação pela
            // plataforma (motor + varredura + tela) e prova pelo produto no lote 986 (Energisa,
            // "278+ processos" com aviso de relação parcial). Aberto com OK do dono do produto.
        ],
        [
            // 🟢 TJMS falência e inventários SAÍRAM em 24/11/2026 (OK do Felipe), com PJ e PF provados
            // pelo motor no portal eproc (pedidos 158-161, Negativas, PDFs abertos). O crime militar
            // segue aqui: continua no SAJ e a abertura não foi decidida.
            'certidao_tjms_crime_militar',
        ],
        array_filter(array_map('trim', explode(',', (string) env(
            'ADVOCACIA_FONTES_JANELA_ADMIN',
            'obito_registro,certidao_obito,certidao_tjsp_criminal_2grau',
        )))),
    ))),

    'requisitos_alvo' => [
        'cnd_estadual_propria' => ['uf'],
        'ibama_autuacoes' => ['ano'],
        // O alvo do lote é o CPF/CNPJ do consulente; o imóvel é identificado pelo SQL (11 dígitos)
        // da Prefeitura de São Paulo. Sem ele a fonte fica INDISPONÍVEL — não chama e não cobra.
        'pref_sp_valor_referencia' => ['sql'],
        // Certidão de IPTU do imóvel: a cidade vem de uma LISTA fechada (valor = chave do mapa
        // `consultas.cnd_imovel_municipal.municipios`), nunca digitada — cidade fora da cobertura
        // não chega a ser cobrada. A inscrição é a do carnê, no formato de cada prefeitura.
        'cnd_imovel_municipal' => ['imovel_prefeitura', 'inscricao_imobiliaria'],
        // Situação fiscal do imóvel: mesma entrada da certidão, cobertura própria (07/12/2026).
        'situacao_fiscal_imovel' => ['imovel_prefeitura', 'inscricao_imobiliaria'],
        // AVCB do imóvel: o endereço é DIGITADO, nunca o da Receita (o cadastro reescreve
        // `logradouro`/`municipio` com a sede). Cidade fora de SP cai em `foraDeCobertura`.
        'avcb_imovel' => ['imovel_logradouro', 'imovel_numero', 'imovel_cidade'],
        // A SVMA emite a certidão ambiental sobre o IMÓVEL: o SP156 exige IPTU ou matrícula no
        // requerimento, e é por eles que o endereço é identificado. Sem o SQL o pedido é recusado
        // no balcão — depois de o cliente já ter pago a taxa da prefeitura.
        'svma_certidao_ambiental' => ['sql'],
        // A certidão é emitida por CÓDIGO DE CONTRIBUINTE (o número da Notificação do IPTU).
        'pref_sp_multas_unai' => ['sql'],
        'geosampa_melhoramento_viario' => ['sql'],
        'geosampa_tombamento' => ['sql'],
        'geosampa_areas_contaminadas' => ['sql'],
        'geosampa_geotecnico' => ['sql'],
        'geosampa_desapropriacao' => ['sql'],
        'geosampa_metro_cptm' => ['sql'],
        // A obra é endereçada pelo CNO — o alvo do lote continua sendo o CPF/CNPJ do consulente.
        // ⚠️ A AFERIÇÃO fica de fora de propósito: ela é obrigatória na ORIGEM, mas tem padrão
        // (`000`, o próprio placeholder da tela da Receita). Exigi-la aqui deixaria INDISPONÍVEL,
        // sem nunca chamar, a consulta de quem só tem o CNO — que é o caso comum de quem compra.
        'cnd_obra' => ['cno'],
        'geosampa_imovel_notificado' => ['sql'],
        'geosampa_tca' => ['sql'],
        'geosampa_vegetacao_significativa' => ['sql'],
        // Vertical rural: o alvo continua sendo o CPF/CNPJ do consulente, e o IMÓVEL entra pelo
        // seu próprio identificador.
        'cafir_imovel' => ['cib'],
        // CIB urbano pela tela da Receita: na tela de consulta entra só pelo CIB. Cidade + inscrição
        // do IPTU chegam pela API de documentos (`DocumentosApi`), que monta o alvo inteiro.
        'cib_imovel' => ['cib'],
        'nirf_imovel' => ['nirf'],
        'mapa_propriedade' => ['car'],
        'car_imovel' => ['car'],
        // Demonstrativo e ONR entram pelo MESMO número do CAR — campo já existe na tela.
        'car_demonstrativo' => ['car'],
        'onr_mapa_registro' => ['car'],
        // O CCIR endereça o imóvel, não o titular: a doc pública diz "todos opcionais", mas o
        // smoke de 2026-07-28 provou 606 FATURADO sem este trio.
        'sncr_ccir' => ['codigo_imovel', 'uf_sede', 'municipio_sede'],
        'sncr_ccir_direta' => ['codigo_imovel', 'uf_sede', 'municipio_sede'],
        // Drill-down da parcela certificada: o alvo do lote segue sendo o CPF/CNPJ investigado, e
        // quem endereça a consulta é o CÓDIGO DA PARCELA — que vem por prefill do bem descoberto
        // pela `sigef_parcelas`, nunca da cabeça do usuário. Mesmo desenho da `confirmacao_veicular`
        // abaixo. Sem ele a fonte fica INDISPONÍVEL: não chama a origem e não cobra.
        'sigef_detalhes_parcela' => ['parcela_codigo'],
        // JUCESP. A relação de atos é endereçada pelo NIRE — a origem RECUSA o CNPJ e cobra `606`
        // billable de R$ 0,28 dizendo "NIRE deve ser informado" (medido em 2026-09-08). O NIRE vem
        // por prefill da `jucesp_simplificada`/`jucesp_completa`, nunca da cabeça do usuário.
        'jucesp_documentos' => ['nire'],
        // O download do ato: mesmo desenho do `sigef_detalhes_parcela`. `registro` é o nome que a
        // ORIGEM cobrou noutro `606` de R$ 0,28 — mandar `protocolo`, que vem no mesmo item da
        // relação, não basta. Os dois campos saem por prefill da `jucesp_documentos`.
        'jucesp_documento' => ['nire', 'registro'],
        // Visualização de matrícula: o alvo do lote continua sendo o CPF/CNPJ do consulente, mas
        // quem endereça a consulta é o IMÓVEL. Os 4 campos são obrigatórios por contrato — faltando
        // qualquer um, a fonte fica INDISPONÍVEL e não chega a protocolar (nem a pagar emolumento).
        // `imovel_municipio` é o do CARTÓRIO, não o do imóvel: provado no smoke de 2026-08-11, em
        // que a matrícula de um imóvel de Fernando Prestes está registrada em Taquaritinga.
        'registradores_matricula' => [
            'imovel_matricula', 'imovel_cartorio', 'imovel_municipio', 'imovel_uf',
        ],
        // A prévia é POR ESTADO: sem UF não há emolumento (`PesquisaPreviaBensFonte::precoPara`
        // devolve null) nem pedido. Como só escopo, a UF ficava opcional, sem `*` e no card
        // recolhido — o alvo CPF sem UF no cadastro travava em "Complete os dados" sem campo
        // visível (Lucia, 2026-10-02). PJ continua sem digitar: a UF da sede preenche.
        'pesquisa_previa_bens' => ['uf'],
        // Certidão de inteiro teor: MESMOS 4 campos da visualização. A API não expõe `PedidoPor`
        // nem campo de endereço, então só existe o caminho pela matrícula/CNM — pedir por endereço
        // é possível no portal (5 dias úteis) e inalcançável por aqui.
        'registradores_certidao' => [
            'imovel_matricula', 'imovel_cartorio', 'imovel_municipio', 'imovel_uf',
        ],
        // O alvo do lote continua sendo o CPF/CNPJ investigado, mas quem endereça a consulta é a
        // PLACA — ela vem por prefill do bem que a `historico_veicular` descobriu, e também pode
        // ser digitada na venda avulsa (a placa costuma vir de fora do sistema, e quem a tem é
        // justamente quem não sabe de quem é o carro). Sem ela a fonte fica INDISPONÍVEL e não
        // chega a gastar consulta do plano do bot.
        'confirmacao_veicular' => ['placa'],
        'veicular_base_nacional' => ['placa'],
        'veicular_buskar_total' => ['placa'],
        'veicular_recall' => ['placa'],
        'veicular_fipe' => ['placa'],
        'veicular_proprietario_atual' => ['placa'],
        'veicular_agregados' => ['placa'],
        'veicular_sinistro' => ['placa'],
        'veicular_renajud' => ['placa'],
        'veicular_renainf' => ['placa'],
        'veicular_gravame' => ['placa'],
        'veicular_endereco_telefone_placa' => ['placa'],
        'veicular_roubo_furto' => ['placa'],
        'veicular_leilao_score' => ['placa'],
        // Mesmo desenho: o alvo do lote é o CPF/CNPJ investigado, e o NOME pesquisado é o que
        // endereça a consulta. `nome_busca` e não `nome` — `nome` já é, em `requisitos_pf`, o nome
        // do TITULAR do CPF (identidade que as certidões exigem). Reusar a chave faria o nome do
        // alvo virar termo de busca sozinho, e o campo mudaria de significado conforme a fonte.
        'busca_cpf_por_nome' => ['nome_busca'],
        // As irmãs por contato, mesmo desenho: o argumento é o CONTATO, o alvo do lote segue sendo
        // o documento investigado.
        'titular_telefone' => ['telefone'],
        'titular_email' => ['email'],
    ],

    // Rótulo humano de cada campo de `requisitos_alvo`/`requisitos_pf`. Sem isto a mensagem de
    // validação devolvia a CHAVE crua ("imovel_matricula, imovel_cartorio, ...") — nome que não
    // aparece em lugar nenhum da tela, então o usuário lê o erro e não sabe qual input preencher.
    // Os textos espelham os rótulos de `public/js/consulta-fontes.js` (CAMPOS_ALVO e os campos PF):
    // o erro tem que nomear o campo com as MESMAS palavras que estão em cima do input.
    // `RotulosCamposCompletosTest` garante que todo requisito tenha rótulo aqui.
    'rotulos_campos' => [
        // Alvo (PF e PJ)
        'ano' => 'Ano consultado',
        'sql' => 'SQL do imóvel',
        'imovel_prefeitura' => 'Cidade do imóvel',
        'inscricao_imobiliaria' => 'Inscrição imobiliária (carnê do IPTU)',
        'imovel_logradouro' => 'Logradouro do imóvel',
        'imovel_numero' => 'Número do imóvel',
        'imovel_cidade' => 'Município do imóvel (SP)',
        'cno' => 'CNO da obra',
        'afericao' => 'Aferição da obra',
        // O CIB unificou o código rural (CAFIR) e o urbano (Sinter): o mesmo campo serve aos dois.
        'cib' => 'CIB do imóvel',
        'nirf' => 'NIRF do imóvel rural',
        'car' => 'Nº do CAR',
        'codigo_imovel' => 'Código do imóvel no SNCR',
        'uf_sede' => 'UF da sede do imóvel',
        'municipio_sede' => 'Município da sede do imóvel',
        'imovel_matricula' => 'Nº da matrícula (ou CNM)',
        'imovel_cartorio' => 'Cartório (nº do RI)',
        'imovel_municipio' => 'Município do cartório',
        'imovel_uf' => 'UF do cartório',
        'placa' => 'Placa do veículo',
        // Idêntico ao label do input em `public/js/campos-consulta.js`: o erro de validação nomeia
        // o campo com as MESMAS palavras que estão em cima da caixa.
        'parcela_codigo' => 'Código da parcela (SIGEF)',
        'nire' => 'NIRE da empresa (JUCESP)',
        'registro' => 'Registro do ato (JUCESP)',
        // ⚠️ Não confundir com `nome`, três linhas abaixo. Aquele é o nome do TITULAR do CPF do
        // alvo (identidade que certidões exigem); este é o termo PESQUISADO, de alguém que ainda
        // não tem documento. Os rótulos precisam separar os dois na tela, senão o card mostra dois
        // campos "Nome completo" e o usuário preenche o errado.
        'nome_busca' => 'Nome completo pesquisado',
        'telefone' => 'Telefone pesquisado',
        'email' => 'E-mail pesquisado',
        // Pessoa física
        'nome' => 'Nome completo',
        'birthdate' => 'Nascimento',
        'uf_nascimento' => 'UF nascimento',
        'uf' => 'UF domicílio',
        'nome_mae' => 'Nome da mãe',
        'nome_pai' => 'Nome do pai',
        'titulo_eleitoral' => 'Título eleitoral',
        'genero' => 'Gênero (documento)',
        'rg' => 'RG (sem dígito)',
        // 🔴 Faltava, e a mensagem de indisponibilidade devolvia a CHAVE CRUA
        // ("…RG (sem dígito), orgao_expedidor, Nome da mãe…") — nome que não aparece em tela
        // nenhuma. Exigido pelas 11 do TJRS e pelas 9 do TJBA.
        'orgao_expedidor' => 'Órgão expedidor',
        'uf_rg' => 'UF do RG',
        // Exigidos pelas nove do TJBA desde 2026-09-17, e sem rótulo desde então — o
        // `RotulosCamposCompletosTest`, que o comentário acima já citava, não existia.
        'nacionalidade' => 'Nacionalidade',
        'estado_civil' => 'Estado civil',
        'rg_digito' => 'Dígito do RG',
        'rg_expedicao' => 'Expedição do RG',
        'cin_expedicao' => 'Expedição da CIN',
        // Chave SINTÉTICA — não é campo de formulário nenhum, é o rótulo do GRUPO alternativo
        // (`requisitos_pf_alternativos`) quando NENHUM ramo está completo. Usada só por
        // `AplicabilidadeMatriz::camposFaltantes()`.
        'documento_identidade_pf' => 'RG (ou expedição da CIN)',
    ],

    // Esfera do órgão que emite o dado — o eixo do filtro que fica ACIMA das categorias na vitrine
    // (`consulta-filtro-esfera`). Categoria responde "que assunto?" (judicial, ambiental); esfera
    // responde "quem manda nisso?", que é a pergunta de quem monta uma due diligence: certidão
    // federal, estadual e municipal são documentos DIFERENTES e independentes, e faltar uma é o
    // furo mais comum de um dossiê.
    //
    // 🔴 Mapa EXPLÍCITO, nunca derivado do slug. `spu_dados_imoveis` é `sefaz/spu/...` no provedor
    // e a SPU é FEDERAL (Secretaria de Patrimônio da União); derivar por prefixo a classificaria
    // como estadual e o filtro mentiria. `EsferaFonteCompletaTest` garante que toda fonte do
    // catálogo tenha entrada aqui — fonte nova sem esfera quebra o teste, não a tela.
    //
    // Cinco valores (ver `App\Support\EsferaFonte`): as três esferas da federação mais dois
    // buckets que não são governo brasileiro e não cabem em nenhuma delas sem mentir —
    // `cartorio` (registro público delegado: protesto, matrícula) e `internacional`.
    'esferas' => [
        'certidao_tjgo_civel_1g_pf' => 'estadual',
        ...array_fill_keys(array_keys(\App\Services\Consultas\Tjgo\CertidoesAssistidas::MODALIDADES), 'estadual'),
        'certidao_tjgo_criminal_1g_pf' => 'estadual',
        'certidao_tjgo_civel_2g_pf' => 'estadual',
        'certidao_tjgo_criminal_2g_pf' => 'estadual',
        'certidao_tjgo_civel_2g_pj' => 'estadual',
        'certidao_tjgo_criminal_2g_pj' => 'estadual',
        // TJES: certidão estadual de verdade (não é por comarca). O documento declara ter
        // consultado E-Jud, SIEP, PROJUDI e PJe-1G.
        'certidao_tjsc_civel_1g' => 'estadual',
        'certidao_tjsc_civel_2g' => 'estadual',
        'certidao_tjes' => 'estadual',
        'certidao_tjes_civel_2g' => 'estadual',
        'certidao_tjes_criminal_2g' => 'estadual',
        'certidao_tjpa_civel' => 'estadual',
        'certidao_tjto_civel_1g' => 'estadual',
        'certidao_tjto_criminal_1g' => 'estadual',
        'certidao_tjto_falencia_1g' => 'estadual',
        'certidao_tjto_execucao_fiscal_1g' => 'estadual',
        'certidao_tjto_geral_1g' => 'estadual',
        'certidao_tjto_tutela_curatela_1g' => 'estadual',
        'certidao_tjto_civel_2g' => 'estadual',
        'certidao_tjto_criminal_2g' => 'estadual',
        'certidao_tjto_geral_2g' => 'estadual',
        // Pessoa física
        'investigativa_cpf' => 'privada',
        'busca_cpf_por_nome' => 'privada',
        'titular_telefone' => 'privada',
        'titular_email' => 'privada',
        // O dado nasce no RENAVAM/Detran, mas chega por agregador privado sem comprovante da
        // origem — a esfera diz de onde o DADO vem para nós, e aqui é fornecedor privado.
        'confirmacao_veicular' => 'privada',
        'cadastro_pf' => 'federal',
        'quitacao_eleitoral' => 'federal',
        'antecedentes_pf' => 'federal',
        'antecedentes_sp' => 'estadual',
        // Óbito se registra no CARTÓRIO de registro civil (é de lá que o SIRC se alimenta), e a
        // esfera diz a ORIGEM do dado, não o fornecedor que o revende.
        'obito' => 'cartorio',
        'obito_registro' => 'cartorio',
        'certidao_obito' => 'cartorio',
        // ⚠️ INFERIDA, não declarada. A rede de parentesco e as sociedades da `AML` saem da base
        // de CPF/CNPJ da Receita, não do registro civil — por isso `federal` e não `cartorio`,
        // apesar de o óbito vir junto. A Direct Data não declara origem: fica pendente a auditoria
        // que o §9 item 8 do contrato já exige de toda fonte `Fornecedor Externo`.
        'obito_parentescos' => 'federal',
        'cetesb_licenciamento' => 'estadual',
        'cetesb_areas_contaminadas' => 'estadual',
        'ccc_ie' => 'estadual',
        'geosampa_melhoramento_viario' => 'municipal',
        // Municipal, estadual E federal na mesma consulta — a esfera aqui é a do CAMINHO (base do
        // Município), não a do órgão que tombou.
        'geosampa_tombamento' => 'municipal',
        'geosampa_areas_contaminadas' => 'municipal',
        'geosampa_geotecnico' => 'municipal',
        'geosampa_desapropriacao' => 'municipal',
        'geosampa_metro_cptm' => 'municipal',
        // O CNO é cadastro da Receita: a obra pode estar em qualquer município do país.
        'cnd_obra' => 'federal',
        'geosampa_imovel_notificado' => 'municipal',
        'geosampa_tca' => 'municipal',
        'geosampa_vegetacao_significativa' => 'municipal',
        'siam_processos' => 'estadual',
        'mandado_prisao' => 'federal',

        // Certidões judiciais. Justiça do Trabalho (TRT/TST) e Eleitoral (TSE) são ramos da
        // Justiça FEDERAL — só a Justiça Comum é que se divide entre federal (TRF) e estadual (TJ).
        'certidao_stj' => 'federal',
        'certidao_stj_direta' => 'federal',
        'certidao_mpf_direta' => 'federal',
        'certidao_trf3_direta' => 'federal',
        'certidao_trf6_civel_direta' => 'federal',
        'certidao_trf6_criminal_direta' => 'federal',
        'certidao_mpt_direta' => 'federal',
        'ceat_trt_digital_direta' => 'federal',
        'ceat_trt_direta' => 'federal',
        'certidao_trf' => 'federal',
        'certidao_trf_criminal' => 'federal',
        'certidao_trf_eleitoral' => 'federal',
        'certidao_trf_direta' => 'federal',
        'certidao_trf_criminal_direta' => 'federal',
        'ceat_trt' => 'federal',
        'ceat_trt_digital' => 'federal',
        'certidao_mpt' => 'federal',
        'certidao_mpf' => 'federal',
        'certidao_tjms' => 'estadual',
        'certidao_tjal_civel' => 'estadual',
        'certidao_tjrs_civel' => 'estadual',
        'certidao_tjrs_falencia' => 'estadual',
        'certidao_tjrs_familia' => 'estadual',
        'certidao_tjrs_orfanologica' => 'estadual',
        'certidao_tjrs_insolvencia' => 'estadual',
        'certidao_tjrs_execucao_patrimonial' => 'estadual',
        'certidao_tjrs_execucao_fiscal' => 'estadual',
        'certidao_tjrs_folha_corrida' => 'estadual',
        'certidao_tjrs_criminal' => 'estadual',
        'certidao_tjrs_inelegibilidade_criminal' => 'estadual',
        'certidao_tjrs_inelegibilidade_civel' => 'estadual',
        // O DF não tem comarca: desde 19/09/2014 a emissão destas certidões é atribuição
        // EXCLUSIVA do TJDFT, e o documento cobre 1ª e 2ª instâncias num arquivo só.
        'certidao_tjdft_civel' => 'estadual',
        'certidao_tjdft_falencia' => 'estadual',
        'certidao_tjdft_criminal' => 'estadual',
        'certidao_tjdft_especial' => 'estadual',
        'certidao_tjrj_civel' => 'estadual',
        'certidao_tjba_civel' => 'estadual',
        'certidao_tjba_falencia' => 'estadual',
        'certidao_tjba_criminal' => 'estadual',
        'certidao_tjba_criminal_2g' => 'estadual',
        'certidao_tjba_juizado_civel' => 'estadual',
        'certidao_tjba_inventario' => 'estadual',
        'certidao_tjba_interdicao' => 'estadual',
        'certidao_tjba_eleitoral_2g' => 'estadual',
        'certidao_tjba_juizado_criminal' => 'estadual',
        'certidao_tjrj_falencia' => 'estadual',
        'certidao_tjrj_criminal' => 'estadual',
        'certidao_tjrj_fazendaria' => 'estadual',
        'certidao_tjal_criminal' => 'estadual',
        'certidao_tjal_falencia' => 'estadual',
        'certidao_tjms_direta' => 'estadual',
        'certidao_tjms_criminal' => 'estadual',
        'certidao_tjms_falencia' => 'estadual',
        'certidao_tjms_crime_militar' => 'estadual',
        'certidao_tjms_inventarios' => 'estadual',
        'certidao_tjsp_direta' => 'estadual',
        'certidao_tjsp_civel_2grau_direta' => 'estadual',
        'certidao_tjsp_criminal_eproc_direta' => 'estadual',
        'certidao_trf3' => 'federal',
        // TRF6 é Justiça FEDERAL (6ª Região = Minas Gerais); TJMG e as duas da SEFAZ são estaduais.
        'certidao_trf6_civel' => 'federal',
        'certidao_trf6_criminal' => 'federal',
        'certidao_trf3_criminal' => 'federal',
        'certidao_trf3_eleitoral' => 'federal',
        'certidao_trf6_eleitoral' => 'federal',
        // A certidão judicial do TJMG é ESTADUAL na esfera, mas emitida POR COMARCA (298) — não
        // existe "certidão cível de Minas Gerais". O próprio PDF diz: "abrange os processos apenas
        // da comarca pesquisada", com exceção do SEEU (execução penal), que é estadual.
        'certidao_tjmg_civel' => 'estadual',
        'certidao_tjmg_criminal' => 'estadual',
        'tjmg_processos' => 'estadual',
        // TJMT — cards em manutenção desde 2026-09-22 (ver `catalogo_fontes`): o portal
        // institucional inteiro, PJe incluso, está fora do ar por incidente de segurança.
        'certidao_tjmt_civel' => 'estadual',
        'certidao_tjmt_criminal' => 'estadual',
        'certidao_tjmt_civel_2g' => 'estadual',
        'certidao_tjmt_criminal_2g' => 'estadual',
        'certidao_tjmt_eleitoral_1g' => 'estadual',
        'certidao_tjmt_eleitoral_2g' => 'estadual',
        'tjmt_processos' => 'estadual',
        'tjmt_processos_primeiro_grau' => 'estadual',
        'tjmt_processos_segundo_grau' => 'estadual',
        'trf1_pje_primeiro_grau' => 'federal',
        'trf1_pje_segundo_grau' => 'federal',
        // Assumiu o card do TJMG em 2026-09-03; mesma esfera, mesmo tribunal.
        'tjmg_pje_processos' => 'estadual',
        // As leituras diretas do e-SAJ. Mesma esfera das gêmeas pagas (`tjsp_primeiro_grau` já
        // estava aqui): quem publica o dado é a Justiça ESTADUAL — o que muda entre elas é por
        // onde nós lemos, e a esfera descreve a origem, não o caminho.
        'tjsp_esaj_primeiro_grau' => 'estadual',
        'tjsp_esaj_segundo_grau' => 'estadual',
        'tjal_esaj_primeiro_grau' => 'estadual',
        'tjce_esaj_primeiro_grau' => 'estadual',
        'tjce_pje_primeiro_grau' => 'estadual',
        'tjap_pje_primeiro_grau' => 'estadual',
        'tjap_pje_segundo_grau' => 'estadual',
        'tjma_pje_primeiro_grau' => 'estadual',
        'tjma_pje_segundo_grau' => 'estadual',
        'tjro_pje_primeiro_grau' => 'estadual',
        'tjro_pje_segundo_grau' => 'estadual',
        'tjpe_pje_primeiro_grau' => 'estadual',
        'tjpe_pje_segundo_grau' => 'estadual',
        'tjrr_projudi_primeiro_grau' => 'estadual',
        'tjpa_processos_primeiro_grau' => 'estadual',
        'pdpj_processos_tjes' => 'estadual',
        'pdpj_processos_tjpi' => 'estadual',
        'pdpj_processos_tjrs' => 'estadual',
        'pdpj_processos_tjam' => 'estadual',
        'pdpj_processos_tjpr' => 'estadual',
        'pdpj_processos_stj' => 'federal',
        'pdpj_processos_tse' => 'federal',
        'pdpj_processos_tjmsp' => 'estadual',
        'pdpj_processos_tjmmg' => 'estadual',
        'pdpj_processos_tjmrs' => 'estadual',
        'pdpj_processos_tjac' => 'estadual',
        'pdpj_processos_tjal' => 'estadual',
        'pdpj_processos_tjap' => 'estadual',
        'pdpj_processos_tjba' => 'estadual',
        'pdpj_processos_tjce' => 'estadual',
        'pdpj_processos_tjdft' => 'estadual',
        'pdpj_processos_tjgo' => 'estadual',
        'pdpj_processos_tjma' => 'estadual',
        'pdpj_processos_tjmt' => 'estadual',
        'pdpj_processos_tjms' => 'estadual',
        'pdpj_processos_tjmg' => 'estadual',
        'pdpj_processos_tjpa' => 'estadual',
        'pdpj_processos_tjpb' => 'estadual',
        'pdpj_processos_tjpe' => 'estadual',
        'pdpj_processos_tjrj' => 'estadual',
        'pdpj_processos_tjrn' => 'estadual',
        'pdpj_processos_tjro' => 'estadual',
        'pdpj_processos_tjrr' => 'estadual',
        'pdpj_processos_tjsc' => 'estadual',
        'pdpj_processos_tjse' => 'estadual',
        'pdpj_processos_tjsp' => 'estadual',
        'pdpj_processos_tjto' => 'estadual',
        'pdpj_processos_trf1' => 'federal',
        'pdpj_processos_trf2' => 'federal',
        'pdpj_processos_trf3' => 'federal',
        'pdpj_processos_trf4' => 'federal',
        'pdpj_processos_trf5' => 'federal',
        'pdpj_processos_trf6' => 'federal',
        ...\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::porGrau(fn (string $s) => \App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::estadual($s) ? 'estadual' : 'federal'),
        'tjac_esaj_primeiro_grau' => 'estadual',
        'tjam_esaj_primeiro_grau' => 'estadual',
        // 2º grau (2026-09-02) — mesmo grupo: continua tribunal estadual, muda o acervo.
        'tjal_esaj_segundo_grau' => 'estadual',
        'tjce_esaj_segundo_grau' => 'estadual',
        'tjac_esaj_segundo_grau' => 'estadual',
        'tjam_esaj_segundo_grau' => 'estadual',
        'tjms_esaj_primeiro_grau' => 'estadual',
        'tjms_esaj_segundo_grau' => 'estadual',
        'tjmg_eproc_primeiro_grau' => 'estadual',
        'tjpr_scmpp_primeiro_grau' => 'estadual',
        'tjpr_scmpp_segundo_grau' => 'estadual',
        'tjrs_eproc_primeiro_grau' => 'estadual',
        'tjsc_eproc_primeiro_grau' => 'estadual',
        'tjmg_eproc_segundo_grau' => 'estadual',
        'tjrs_eproc_segundo_grau' => 'estadual',
        'tjsc_eproc_segundo_grau' => 'estadual',
        'tjac_eproc_primeiro_grau' => 'estadual',
        'tjac_eproc_segundo_grau' => 'estadual',
        'tjpr_eproc_primeiro_grau' => 'estadual',
        'tjpr_eproc_segundo_grau' => 'estadual',
        'tjsp_eproc_primeiro_grau' => 'estadual',
        'tjsp_eproc_segundo_grau' => 'estadual',
        'tjms_eproc_primeiro_grau' => 'estadual',
        'tjms_eproc_segundo_grau' => 'estadual',
        'tjse_eproc_primeiro_grau' => 'estadual',
        'tjba_eproc_primeiro_grau' => 'estadual',
        'tjba_saj_primeiro_grau' => 'estadual',
        'tjba_saj_segundo_grau' => 'estadual',
        'tjba_pje_primeiro_grau' => 'estadual',
        'tjba_carteira_cnpj' => 'estadual',
        'tjba_carteira_falencias_cnpj' => 'estadual',
        'tjba_projudi_primeiro_grau' => 'estadual',
        'tjba_pje_segundo_grau' => 'estadual',
        'tjpr_projudi_primeiro_grau' => 'estadual',
        'tjpr_projudi_segundo_grau' => 'estadual',
        'tjgo_projudi_processos' => 'estadual',
        'tjgo_projudi_processos_primeiro_grau' => 'estadual',
        'tjgo_projudi_processos_segundo_grau' => 'estadual',
        'tjrj_eproc_primeiro_grau' => 'estadual',
        'tjrj_eproc_segundo_grau' => 'estadual',
        // O TJDFT é Justiça ESTADUAL (segmento `8` do CNJ), apesar do nome e do orçamento federal
        // — o `07` é o código dele na Justiça dos Estados, e a origem confirma: `8.07`.
        'tjdft_pje_primeiro_grau' => 'estadual',
        'tjdft_pje_segundo_grau' => 'estadual',
        // Federal, não estadual: é TRF, e o grupo alimenta o rótulo da vitrine e do detalhe.
        'trf6_eproc_processos' => 'federal',
        'trf6_eproc_segundo_grau' => 'federal',
        'trf2_eproc_rj_primeiro_grau' => 'federal',
        'trf2_eproc_es_primeiro_grau' => 'federal',
        'trf2_eproc_segundo_grau' => 'federal',
        'tjto_sproc_historico' => 'estadual',
        'tjto_eproc_primeiro_grau' => 'estadual',
        'tjto_eproc_segundo_grau' => 'estadual',
        'trf4_processos_primeiro_grau' => 'federal',
        'tjsp_eproc_distribuicao' => 'estadual',
        'tjsp_eproc_distribuicao_primeiro_grau' => 'estadual',
        'tjsp_eproc_distribuicao_segundo_grau' => 'estadual',
        'trf4_processos_segundo_grau' => 'federal',
        'trf5_pje_segundo_grau' => 'federal',
        'trf5_pje_primeiro_grau' => 'federal',
        'trf3_pje_primeiro_grau' => 'federal',
        'trf3_pje_segundo_grau' => 'federal',
        'tjrn_pje_primeiro_grau' => 'estadual',
        'tjrn_pje_segundo_grau' => 'estadual',
        'tjpb_pje_primeiro_grau' => 'estadual',
        // Justiça do Trabalho é ramo da Justiça FEDERAL — mesma leitura das certidões do TST.
        'trt1_pje_consulta_api_primeiro_grau' => 'federal',
        'trt1_pje_consulta_api_segundo_grau' => 'federal',
        'trt2_pje_consulta_api_primeiro_grau' => 'federal',
        'trt2_pje_consulta_api_segundo_grau' => 'federal',
        'trt4_pje_consulta_api_primeiro_grau' => 'federal',
        'trt4_pje_consulta_api_segundo_grau' => 'federal',
        'trt5_pje_consulta_api_primeiro_grau' => 'federal',
        'trt5_pje_consulta_api_segundo_grau' => 'federal',
        'trt6_pje_consulta_api_primeiro_grau' => 'federal',
        'trt6_pje_consulta_api_segundo_grau' => 'federal',
        'trt7_pje_consulta_api_primeiro_grau' => 'federal',
        'trt7_pje_consulta_api_segundo_grau' => 'federal',
        'trt8_pje_consulta_api_primeiro_grau' => 'federal',
        'trt8_pje_consulta_api_segundo_grau' => 'federal',
        'trt9_pje_consulta_api_primeiro_grau' => 'federal',
        'trt9_pje_consulta_api_segundo_grau' => 'federal',
        'trt10_pje_consulta_api_primeiro_grau' => 'federal',
        'trt10_pje_consulta_api_segundo_grau' => 'federal',
        'trt11_pje_consulta_api_primeiro_grau' => 'federal',
        'trt11_pje_consulta_api_segundo_grau' => 'federal',
        'trt12_pje_consulta_api_primeiro_grau' => 'federal',
        'trt12_pje_consulta_api_segundo_grau' => 'federal',
        'trt13_pje_consulta_api_primeiro_grau' => 'federal',
        'trt13_pje_consulta_api_segundo_grau' => 'federal',
        'trt14_pje_consulta_api_primeiro_grau' => 'federal',
        'trt14_pje_consulta_api_segundo_grau' => 'federal',
        'trt15_pje_consulta_api_primeiro_grau' => 'federal',
        'trt15_pje_consulta_api_segundo_grau' => 'federal',
        'trt16_pje_consulta_api_primeiro_grau' => 'federal',
        'trt16_pje_consulta_api_segundo_grau' => 'federal',
        'trt17_pje_consulta_api_primeiro_grau' => 'federal',
        'trt17_pje_consulta_api_segundo_grau' => 'federal',
        'trt18_pje_consulta_api_primeiro_grau' => 'federal',
        'trt18_pje_consulta_api_segundo_grau' => 'federal',
        'trt19_pje_consulta_api_primeiro_grau' => 'federal',
        'trt19_pje_consulta_api_segundo_grau' => 'federal',
        'trt20_pje_consulta_api_primeiro_grau' => 'federal',
        'trt20_pje_consulta_api_segundo_grau' => 'federal',
        'trt21_pje_consulta_api_primeiro_grau' => 'federal',
        'trt21_pje_consulta_api_segundo_grau' => 'federal',
        'trt22_pje_consulta_api_primeiro_grau' => 'federal',
        'trt22_pje_consulta_api_segundo_grau' => 'federal',
        'trt23_pje_consulta_api_primeiro_grau' => 'federal',
        'trt23_pje_consulta_api_segundo_grau' => 'federal',
        'trt24_pje_consulta_api_primeiro_grau' => 'federal',
        'trt24_pje_consulta_api_segundo_grau' => 'federal',
        'sefaz_mg_cadin' => 'estadual',
        'sefaz_sp_cadin' => 'estadual',
        'sefaz_mg_protesto' => 'estadual',
        // IEF é autarquia ESTADUAL de Minas.
        'certidao_florestal_mg' => 'estadual',
        'cetesb_cnd' => 'estadual',
        'svma_certidao_ambiental' => 'municipal',
        'pref_sp_multas_unai' => 'municipal',
        'certidao_mpsp_civel' => 'estadual',
        'certidao_mpsp_criminal' => 'estadual',
        'certidao_tjsp' => 'estadual',
        'certidao_tjsc' => 'estadual',
        'certidao_tjsp_civel_2grau' => 'estadual',
        'certidao_tjsp_criminal_2grau' => 'estadual',
        'certidao_tjsp_criminal_eproc' => 'estadual',
        // As 5 de DISTRIBUIÇÃO do TJSP (família `pedido-certidao`) — Justiça Comum estadual de SP.
        'certidao_tjsp_falencias' => 'estadual',
        'certidao_tjsp_inventarios' => 'estadual',
        'certidao_tjsp_civel' => 'estadual',
        'certidao_tjsp_criminal' => 'estadual',
        'certidao_tjsp_execucao_penal' => 'estadual',

        // Integridade e sanções
        'certidao_tcu' => 'federal',
        'tcu_cnp' => 'federal',
        'tcu_cni_inidoneo' => 'federal',
        'tcu_cni_inabilitado' => 'federal',
        'tcu_contas_irregulares' => 'federal',
        'tcu_contas_irregulares_eleitoral' => 'federal',
        'improbidade' => 'federal',
        'cgu_cnc' => 'federal',
        'cgu_cnc_agente_publico' => 'federal',
        'ceis' => 'federal',
        'cnep' => 'federal',
        'cepim' => 'federal',
        'leniencia' => 'federal',
        'ceaf' => 'federal',
        'pep_cgu' => 'federal',
        'garantia_safra' => 'federal',
        'tce_sp_apenados' => 'estadual',
        'sit_trabalho_escravo' => 'federal',
        // OFAC é do Tesouro dos EUA, ONU é organismo multilateral e o ICIJ é um consórcio de
        // jornalistas. Nenhum é governo brasileiro — chamar de "federal" faria o filtro prometer
        // uma certidão oficial que essas fontes não são.
        'ofac_sancoes' => 'internacional',
        'onu_sancoes' => 'internacional',
        'ue_sancoes' => 'internacional',
        'uk_sancoes' => 'internacional',
        'icij_offshore_leaks' => 'internacional',

        // Ambiental — IBAMA é autarquia federal.
        'ambiental_documento' => 'federal',
        'ibama_embargos' => 'federal',
        'ibama_debitos' => 'federal',
        'ibama_regularidade' => 'federal',
        'ibama_autuacoes' => 'federal',

        // Patrimônio e ativos
        'bcb_valores_receber' => 'federal',
        'inpi_marcas_titular' => 'federal',
        'participacao_societaria' => 'federal',
        // Serventia extrajudicial: o registro de imóveis, não órgão de governo.
        'pesquisa_previa_bens' => 'cartorio',

        // Imóveis. INCRA, RFB (CAFIR/NIRF) e SPU são federais; o registro de imóveis é serventia
        // extrajudicial (cartório), e a prefeitura responde pelo imóvel urbano.
        'sigef_parcelas' => 'federal',
        'sigef_detalhes_parcela' => 'federal',
        'mapa_propriedade' => 'federal',
        'valor_imovel_vendas' => 'municipal',
        'car_imovel' => 'federal',
        'cafir_imovel' => 'federal',
        'cib_imovel' => 'federal',
        'rfb_representacao_penal' => 'federal',
        'nirf_imovel' => 'federal',
        'nirf_imovel_direta' => 'federal',
        'sncr_ccir' => 'federal',
        'sncr_ccir_direta' => 'federal',
        'car_demonstrativo' => 'federal',
        'onr_mapa_registro' => 'cartorio',
        'registradores_matricula' => 'cartorio',
        'registradores_certidao' => 'cartorio',
        'registradores_cadeia_dominial' => 'cartorio',
        // Em breve, RI Digital (docs/provedores/onr/produtos-novos.md).
        'registradores_pesquisa_qualificada' => 'cartorio',
        'registradores_certidao_onus' => 'cartorio',
        'registradores_certidao_vintenaria' => 'cartorio',
        'registradores_certidao_transcricao' => 'cartorio',
        'registradores_documento_arquivado' => 'cartorio',
        'registradores_monitor_registral' => 'cartorio',
        'registradores_eprotocolo' => 'cartorio',
        'pesquisa_previa_nacional' => 'cartorio',
        'cnib_indisponibilidade' => 'cartorio',
        'registradores_certidao_propriedade' => 'cartorio',
        'registradores_certidao_pacto' => 'cartorio',
        'registradores_certidao_condominio' => 'cartorio',
        'registradores_certidao_livro3_garantias' => 'cartorio',
        'registradores_certidao_livro3_auxiliar' => 'cartorio',
        'registradores_certidao_agronegocio' => 'cartorio',
        'registradores_certidao_quesitos' => 'cartorio',
        'registradores_certidao_negativa_penhor' => 'cartorio',
        'registradores_certidao_usucapiao' => 'cartorio',
        'registradores_certidao_situacao_juridica' => 'cartorio',
        'spu_dados_imoveis' => 'federal',
        'spu_certidao_imoveis' => 'federal',
        'pref_sp_valor_referencia' => 'municipal',
        'pref_sp_divida_ativa' => 'municipal',
        'pref_sp_cadin' => 'municipal',

        // Consultas processuais
        'tjsp_primeiro_grau' => 'estadual',
        'tjsp_segundo_grau' => 'estadual',
        'tjrj_processos' => 'estadual',
        'tjrj_eproc_processos' => 'estadual',
        'tse_processos' => 'federal',
        'trf2_processos' => 'federal',
        'trf5_processos' => 'federal',
        'mp_sp_inquerito_civil' => 'estadual',
        'carf_processo' => 'federal',
        'comprot_processo' => 'federal',
        'cade_processos' => 'federal',
        'cvm_processo_administrativo' => 'federal',
        'cnj_seeu_processos' => 'federal',

        // Passivo e insolvência
        'pgfn_devedores' => 'federal',
        'protestos' => 'cartorio',
        'cadin_nacional' => 'federal',
        'credito_score_pf' => 'privada',
        'credito_score_pj' => 'privada',
        'serasa' => 'privada',
        'cadastro_quod' => 'privada',
        'quod_restritivo_acoes' => 'privada',
        'renda_presumida' => 'privada',
        // Marcada "Base Federal" no catálogo Direct Data. Não é o RENAVAM ao vivo (é base
        // revendida), mas o ALCANCE declarado é nacional — e é o alcance que a esfera diz.
        'historico_veicular' => 'federal',
        'falencias' => 'federal',
        'mte_certidao_debitos' => 'federal',
        'mte_certidao_debitos_direta' => 'federal',
        'pge_sp_divida_ativa' => 'estadual',
        'pge_sp_cndt' => 'estadual',

        // Cadastro e certidões fiscais — o trio clássico da regularidade, um por esfera.
        'cadastro' => 'federal',
        'analise_fiscal' => 'federal',
        'cnd_federal' => 'federal',
        'cnd_estadual' => 'estadual',
        'cnd_estadual_propria' => 'estadual',
        'cnd_municipal' => 'municipal',
        'crf_fgts' => 'federal',
        'cndt' => 'federal',
        'sintegra' => 'estadual',
        'receita_situacao_fiscal' => 'federal',
        'pref_sp_ccm' => 'municipal',
        'cnd_municipal_direta' => 'municipal',
        'cnd_estadual_direta_mg' => 'estadual',
        'cnd_imovel_municipal' => 'municipal',
        'situacao_fiscal_imovel' => 'municipal',

        // Societária e licenças. Junta Comercial é órgão ESTADUAL (executa o registro do comércio
        // sob supervisão federal do DREI); vigilância sanitária e bombeiros também são estaduais.
        'jucesp_completa' => 'estadual',
        'jucesp_simplificada' => 'estadual',
        'jucesp_documentos' => 'estadual',
        'jucesp_documento' => 'estadual',
        'jucesp_nire_socio' => 'estadual',
        'anvisa_empresa' => 'federal',
        'pm_sp_licenca_bombeiros' => 'estadual',
        'avcb_imovel' => 'estadual',
        'sivisa_sp' => 'estadual',
    ],

    // Fontes cuja EXECUÇÃO muda conforme a UF escolhida para a consulta — não é a mesma coisa que
    // `uf_escopo` (que só avisa que o alvo é de outro estado). Aqui a UF é PARÂMETRO: ela decide
    // qual endpoint responde (`sefaz/{uf}/certidao-debitos`), qual regional emite (PRT do MPT, TRT
    // do CEAT) ou se a fonte roda (TJ estadual).
    //
    // Por que existe: a UF vinha do CADASTRO do alvo e o usuário não tinha como mudá-la. Uma
    // empresa de SP nunca conseguia pedir a CND estadual do RJ — cenário normal em due diligence
    // (a contraparte opera onde não é sede) e em contencioso (o processo corre onde o fato foi).
    // Ver `App\Support\EscopoConsulta` e `docs/produtos/consulta-cnpj/README.md`.
    'fontes_por_uf' => [
        'ceat_trt',
        'ceat_trt_digital',
        'certidao_mpt',
        'certidao_tjms',
        // O CJE emite POR COMARCA e só para comarcas do RJ: a UF decide se roda, e o município
        // decide a comarca (`ComarcaCje`). Para CPF é o ÚNICO jeito de a certidão rodar — não há
        // cadastral grátis que devolva o domicílio de pessoa física.
        'certidao_tjrj_civel',
        'certidao_tjrj_falencia',
        'certidao_tjrj_criminal',
        'certidao_tjrj_fazendaria',
        'certidao_tjsc',
        'certidao_tjsp',
        'certidao_tjsp_civel_2grau',
        // ⚠️ Entra aqui (a UF decide SE roda: pedir a criminal do TJSP num escopo do RJ não faz
        // sentido), mas NÃO em `fontes_por_municipio`: quem emite é o DEPRO, departamento único do
        // Tribunal, e o requerimento não leva comarca nenhuma.
        'certidao_tjsp_criminal_2grau',
        // Mesma família do `certidao_tjsp`: o formulário do portal pede UF e município do
        // CONSULTADO, e a UF decide se faz sentido rodar a certidão paulista neste escopo.
        'certidao_tjsp_criminal_eproc',
        'cnd_estadual',
        'cnd_estadual_propria',
        'cnd_municipal',
        'jucesp_completa',
        'jucesp_simplificada',
        'jucesp_documentos',
        'jucesp_documento',
        // A UF é o PARÂMETRO da busca, não um filtro: a Pesquisa Prévia varre os cartórios de UM
        // estado por pedido, e cada estado é uma cobrança com preço próprio (SP R$ 7,62 × RJ
        // R$ 122,39). Sem escolher a UF não há o que consultar.
        'pesquisa_previa_bens',
        'sintegra',
        'sivisa_sp',
    ],

    // Subconjunto de `fontes_por_uf` em que o MUNICÍPIO também é parâmetro (o slug da CND
    // Municipal é `pref/{uf}/{cidade}/cnd`). Trocar só a UF deixaria o município da sede antiga
    // colado num estado novo, e o par não existe no catálogo do provedor: a fonte cairia em
    // INDISPONÍVEL sem cobrar — seguro, mas ilegível para quem escolheu.
    'fontes_por_municipio' => [
        // O município escolhe a REGIONAL, não só o endereço: em São Paulo a capital responde pelo
        // TRT2 e o interior pelo TRT15, e a comarca do TJ sai do município da sede. Trocar a UF sem
        // poder trocar o município deixaria a comarca antiga colada no estado novo.
        'ceat_trt',
        'ceat_trt_digital',
        'certidao_tjms',
        'certidao_tjrj_civel',
        'certidao_tjrj_falencia',
        'certidao_tjrj_criminal',
        'certidao_tjrj_fazendaria',
        'certidao_tjsc',
        'certidao_tjsp',
        'certidao_tjsp_civel_2grau',
        'certidao_tjsp_criminal_eproc',
        'cnd_municipal',
        'pm_sp_licenca_bombeiros',
        'sivisa_sp',
    ],

    // Fontes em que a COMARCA é parâmetro. Hoje só o TJMG, e ele é o motivo de o campo existir: a
    // certidão judicial de Minas é emitida POR COMARCA — o próprio PDF diz que "abrange os
    // processos apenas da comarca pesquisada" —, e são 298 comarcas para 853 municípios.
    //
    // 🔴 NÃO é `fontes_por_municipio` com outro nome. O município do alvo só acerta quando ele é
    // SEDE de comarca (298 dos 853); nos outros ~555 `ComarcaTjmg::resolver()` devolve `null`, que
    // significa "não sei qual" e deixava a fonte indisponível sem o usuário ter como escolher.
    // Reaproveitar o campo `municipio` também colaria os dois sentidos num alvo só: a CND Municipal
    // quer a cidade da sede e o TJMG quer a comarca competente, que raramente são a mesma — e
    // trocar uma para acertar a outra faria a CND ser cobrada no município errado.
    //
    // Em branco continua valendo a sugestão pelo município, exatamente como antes deste campo.
    // Ver `App\Support\EscopoConsulta`, `App\Support\ComarcaTjmg` e o §4 de
    // `docs/verticais/advocacia/certidao-tjmg-rupe.md`.
    'fontes_por_comarca' => [
        'certidao_tjmg_civel',
        'certidao_tjmg_criminal',
    ],

    /*
     * Fontes que só abrem depois do PRIMEIRO DEPÓSITO da conta (ou com assinatura paga / acordo
     * vigente) — decisão de 2026-09-28. Gastam dinheiro de terceiro pela nossa conta PJ: Cenprot
     * Nacional e a cadeia do RI Digital. Saldo de trial, bônus e crédito manual não liberam.
     * Regra em `App\Support\Consultas\ExigeDeposito`.
     */
    // Bureau de crédito (2026-10-07): mesmo critério do protesto — dinheiro de terceiro sai da nossa
    // conta e o dado é sensível.
    'fontes_exigem_deposito' => ['protestos', 'credito_score_pf', 'credito_score_pj', 'cadastro_quod', 'quod_restritivo_acoes', 'serasa', 'renda_presumida', 'pesquisa_previa_bens', 'registradores_matricula', 'registradores_certidao', 'registradores_cadeia_dominial', 'registradores_pesquisa_qualificada',
        // Certidões por tipo do RI Digital (01/12/2026): emolumento da nossa conta PJ, como as irmãs.
        'registradores_certidao_onus', 'registradores_certidao_vintenaria', 'registradores_certidao_transcricao', 'registradores_documento_arquivado',
        'registradores_certidao_propriedade', 'registradores_certidao_pacto', 'registradores_certidao_condominio', 'registradores_certidao_livro3_garantias',
        'registradores_certidao_livro3_auxiliar', 'registradores_certidao_situacao_juridica', 'registradores_certidao_agronegocio'],

    // Dispensa operacional explícita por conta e fonte; não concede saldo nem muda preços.
    // Saíram em 16/12/2026 por não fazerem mais nada: a conta 123 já depositou (o depósito libera de
    // vez) e a conta 88 segue com saldo zero, que já libera, sem uso desde 16/10. Volta a entrada se
    // uma delas receber crédito manual sem depósito.
    'fontes_dispensa_deposito_por_conta' => [
        // Conta 194: autorizado pelo Felipe em 16/12/2026. Trial do Escritório com saldo
        // zero travava as fontes de bens; nenhuma destas gasta cota, então ele paga cada uma pelo Pix
        // (emolumento incluso). Fica redundante quando a conta fizer o primeiro depósito.
        194 => [
            'pesquisa_previa_bens', 'registradores_matricula', 'registradores_certidao',
            'protestos', 'credito_score_pf', 'credito_score_pj', 'cadastro_quod', 'renda_presumida',
        ],
    ],

    /*
     * Fontes FORA DE VENDA por decisão NOSSA — manutenção comercial.
     *
     * 🔴 É o único dos quatro estados de "não vende" que exprime uma DECISÃO, e por isso precisava
     * existir. Os outros três dizem outra coisa e têm outro dono:
     *
     *   `pronta()` false            — a integração ainda não foi liberada ao público (gate de
     *                                 lançamento: `fontes_publicas_liberadas`, `fontes_sensiveis`)
     *   `CONSULTAS_FONTES_PAUSADAS` — a ORIGEM caiu; volta sozinha, e o card diz isso ao cliente
     *   `fonte_precos.ativo` false  — despublicada no admin: o card SOME da vitrine
     *
     * ⚠️ Esta lista VENCE o `pronta()`, de propósito. `historico_veicular` e `obito_parentescos`
     * já estavam fora de venda em 2026-09-02, mas por gate de lançamento — quem publicasse a
     * fonte pelo caminho normal (`fontes_publicas_liberadas`) as recolocaria à venda sem tocar em
     * nada que pareça preço, e a decisão de manutenção teria sumido em silêncio.
     *
     * O card CONTINUA visível, marcado como manutenção, com a frase de
     * `catalogo_fontes.{chave}.motivo_manutencao`. Some da seleção, do carrinho e de
     * `chavesDisponiveis()`, que é o que os quatro pontos do `ConsultaController` conferem antes
     * de cobrar.
     */
    'fontes_em_manutencao' => [
        // TRF1 2º grau, Felipe 03/12/2026: o host da consulta pública responde 403 ao nosso servidor (medido
        // até 03/12/2026) e a consulta volta `retry`, sem cobrar e sem entregar. O 1º grau segue. Na busca nacional
        // o PDPJ de reserva (`pdpj_processos_trf1_g2`) cobre o grau. Voltar: tirar a linha quando o host
        // responder 200 ao nosso servidor (docs/provedores/trf1/README.md).
        'trf1_pje_segundo_grau',
        // Projudi do TJPR, 15/12/2026: reCAPTCHA por nota recusa todo token de robô desde 12/11 e a frente foi
        // encerrada em 16/11. O breaker parava em `degradado`, que segue vendendo, e o canário só sonda fonte
        // fora: ninguém tirava da venda. Cobertura: `pdpj_processos_tjpr_g1`/`_g2` e o eproc.
        // Voltar: tirar as duas linhas quando houver porta nova (docs/provedores/tjpr/README.md).
        'tjpr_projudi_primeiro_grau',
        'tjpr_projudi_segundo_grau',
        // Decisão do Felipe, 2026-09-02. As duas são Direct Data: o provedor não devolve preço na
        // resposta, então o custo delas não é MEDIDO como o das InfoSimples — vem do contrato,
        // digitado à mão (R$ 1,80 e R$ 1,44 em `custo_provedor_tabela`). Vender com margem, ou ao
        // custo de um número que ninguém conferiu na fatura, ao lado de um catálogo inteiro que
        // virou repasse medido, é a incoerência que estamos apagando. Voltam quando o custo for
        // confirmado na fatura do provedor.
        'historico_veicular',
        'obito_parentescos',
        // 🔴 Decisão do Felipe, 2026-09-15: "a única coisa que quero ter da Direct Data são os
        // protestos, nada mais". Com esta, as TRÊS da Direct Data que não são `protestos` saem da
        // prateleira, e o provedor fica reduzido a uma fonte só.
        //
        // O gatilho foi ela aparecer vendendo a R$ 1,00 contra custo de R$ 3,00 — R$ 2,00 de
        // prejuízo por consulta, em todos os tiers, porque não tem preço de tabela nem escada e
        // caía no `preco_fonte_default`. O piso no custo (2026-09-14) estancou o sangramento; a
        // retirada responde a pergunta seguinte, que é se valia a pena tê-la.
        //
        // ⚠️ O que o cliente perde está medido e é real: `participacao_societaria` (dump da RFB,
        // custo ZERO) responde a mesma pergunta de graça, mas com snapshot MENSAL (~40 dias de
        // atraso), saída datada por competência e CPF mascarado — o que a faz sair como `INDICIO`,
        // nunca `CONFIRMADO`. O `dataFim` real da Direct Data era o diferencial em alvo de litígio
        // recente. A classe segue registrada: se esse caso voltar a valer R$ 3,00, ela volta por
        // configuração, sem código.
        'vinculos_societarios',
        // 🔴 Decisão do Felipe, 2026-09-11: "prefiro não vender do que vender algo incompleto".
        //
        // A consulta pública do PJe exibe no máximo **30 processos** por busca de documento — oito
        // medições, cinco tribunais, com Telefônica, Bradesco, Banco do Brasil e o INSS, que é o réu
        // mais processado da Justiça Federal —, entrega os MAIS ANTIGOS (o TRF1 devolveu de 1968 a
        // 1990) e não tem página seguinte para pedir. Vender pesquisa, vigilância da parte ou
        // monitoramento por estes tribunais é vender cobertura que a origem não dá.
        //
        // ⚠️ Elas seguem `pronta()` de propósito: o kit `consulta:conferir-tribunal` continua
        // rodando e processo já monitorado não fica órfão (ver `TribunalRouter::vendavel()`, que
        // barra a VENDA e não a varredura). TJMG, TJMA, TJPE e TRF1 só têm o PJe e saem inteiros;
        // o TRF6 passa ao eproc, que já estava à venda e NÃO entrou nesta decisão.
        // ⛔ As cinco do PJe saíram do PROJETO em 2026-09-14 — classe apagada não precisa de
        // manutenção comercial, e chave morta aqui é lista que envelhece sozinha.
        /*
         * 🔴 Auditoria de cobertura, 2026-09-12 — mesmo princípio do PJe acima, outra origem.
         *
         * A fonte estava na vitrine a R$ 1,00 com **8 consultas de produção e 0 sucesso**. O que a
         * tira da venda não é o placar (a base é paulista; zero sucesso no RJ pode ser geografia) —
         * é ela não ter COMO ser honesta sobre cobertura:
         *
         *   • a relação por documento traz `assunto` e `ultimo_evento` VAZIOS nos 1000 itens,
         *     `lista_partes` vazia e o drill `processo` em `null` — nenhuma movimentação;
         *   • a origem não devolve `total`, `paginas` nem `pagina_atual`, então `tem_mais_paginas`
         *     não pode ser ligado e o `1000` redondo é teto silencioso (como o 1º grau do e-SAJ);
         *   • o docblock da própria classe já pedia isto: "NASCE GATED … falta decidir o preço de
         *     venda e o que a tela promete sobre o teto de 1000". Ela foi liberada por
         *     `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS` no `.env`, sem responder nenhuma das duas — e
         *     por isso nenhum teste percebeu: o ledger de publicação assere o DEFAULT do config.
         *
         * É a irmã do `tjrj_processos`, que segue gated por só saber dizer "nada consta".
         * Segue `pronta()` de propósito, como o PJe. Testes: `TjrjEprocForaDeVendaTest`.
         */
        'tjrj_eproc_processos',
        /*
         * ℹ️ O TJSP 1º grau (`tjsp_esaj_primeiro_grau` + `tjsp_primeiro_grau`) esteve AQUI entre
         * 2026-09-13 e 2026-09-14, por intermitência. VOLTOU à venda quando a causa foi medida e
         * consertada — não por desistência: o teto de tempo do portal subiu para 120 s, o cliente
         * passou a ver a espera explicada (`consultas.fontes_lentas`) e os alvos do canário
         * trocaram para dois ~90× mais baratos (USP e Metrô, 0,3 s contra 26 s do INSS). Ver
         * `docs/verticais/advocacia/conferencia-tribunais.md`.
         *
         * 🔴 A lição que fica, e que vale para a PRÓXIMA fonte com caminho direto: foram precisas
         * DUAS chaves. `tjsp_primeiro_grau` é a gêmea paga, fora da prateleira desde 2026-09-03 mas
         * ainda em `TribunalRouter::fontesVendaveis()` — monitoramento e vigilância seguiam
         * vendendo. E ela não seria fallback: o `CaminhoDiretoResolver` troca a instância quando a
         * nossa está `pronta()`, e manutenção comercial não mexe em `pronta()`. Travada por teste
         * genérico em `TjspPrimeiroGrauTest` ("o par anda junto").
         */
    ],

    // Metadados da VITRINE, inclusive para fontes que ainda não possuem classe Laravel. Estes
    // campos nunca liberam execução: a autoridade operacional continua sendo FonteRegistry +
    // Fonte::pronta() + Fonte::aceitaPessoa(). `tipos_pessoa` aqui descreve o destino planejado.
    'catalogo_fontes' => [
        ...\App\Services\Consultas\Tjgo\CertidoesAssistidas::metadados(),
        // Cadeia dominial (BETA, docs/provedores/onr/cadeia-dominial.md): o cartório orça e o cliente aprova.
        'registradores_cadeia_dominial' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'Matrícula + cartório',
            'descricao' => 'A sequência de proprietários do imóvel, certificada pelo cartório. O pedido é gratuito: '
                .'o cartório informa o valor e você aprova antes de qualquer cobrança.',
            'solicita_orcamento' => true,
            'beta' => true,
            'especificidades' => [[
                'rotulo' => 'Valor sob aprovação', 'peso' => 4,
                'texto' => 'O emolumento não é tabelado: o cartório analisa a matrícula e informa o valor, em geral em até 3 dias úteis. '
                    .'Você vê emolumento, taxa e total e só então aprova. A certidão sai em até 5 dias úteis depois do pagamento ao cartório.',
            ]],
        ],
        // Em breve, RI Digital: card sem preço (`solicita_orcamento` = "Sob consulta") até a taxa ser decidida.
        'registradores_pesquisa_qualificada' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'CPF/CNPJ + cartórios',
            'descricao' => 'Confirma, nos cartórios escolhidos, os imóveis em que o CPF/CNPJ tem direito ativo e os ônus de cada um. Complementa a pesquisa de matrículas, que só indica onde o documento aparece.',
            'solicita_orcamento' => true,
        ],
        'registradores_certidao_onus' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'Matrícula + cartório',
            'descricao' => 'Diz, com fé pública, se o imóvel tem hipoteca, alienação fiduciária, penhora, usufruto ou ação registrada. É a certidão que o tabelião pede para a escritura.',
            'solicita_orcamento' => true,
        ],
        'registradores_certidao_vintenaria' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'Matrícula + cartório',
            'descricao' => 'O histórico de 20 anos do imóvel: titulares, transmissões e ônus do período, com fé pública.',
            'solicita_orcamento' => true,
        ],
        'registradores_certidao_transcricao' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'Transcrição + cartório',
            'descricao' => 'A certidão do imóvel registrado no sistema antigo, anterior a 1976, que ainda não tem matrícula.',
            'solicita_orcamento' => true,
        ],
        'registradores_documento_arquivado' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'Matrícula + cartório',
            'descricao' => 'Cópia certificada de um documento guardado no cartório, como a escritura, o contrato ou a planta do imóvel.',
            'solicita_orcamento' => true,
        ],
        'registradores_monitor_registral' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'Matrícula + cartório',
            'descricao' => 'Acompanha a matrícula pelo período contratado e avisa quando entra ato novo, como penhora, hipoteca ou venda.',
            'solicita_orcamento' => true,
        ],
        'registradores_eprotocolo' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'Título assinado + cartório',
            'descricao' => 'Envia a escritura ou o contrato para registro no cartório de imóveis e acompanha até o registro ou a exigência.',
            'solicita_orcamento' => true,
        ],
        'pesquisa_previa_nacional' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'CPF/CNPJ',
            'descricao' => 'Em quais matrículas o CPF/CNPJ aparece, em todos os estados num pedido só. Resultado é indício, como na pesquisa por estado.',
            'solicita_orcamento' => true,
        ],
        'cnib_indisponibilidade' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'Relatório do titular',
            'descricao' => 'Confere o relatório de indisponibilidade de bens emitido pelo próprio titular. Hoje só o titular consulta o seu nome na origem, com certificado digital.',
            'solicita_orcamento' => true,
        ],
        'registradores_certidao_propriedade' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'CPF/CNPJ + cartório',
            'descricao' => 'Certifica se a pessoa tem ou não imóvel registrado em seu nome no cartório.',
            'solicita_orcamento' => true,
        ],
        'registradores_certidao_pacto' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'Cônjuges + cartório',
            'descricao' => 'O pacto que define o regime de bens do casal, registrado no cartório de imóveis.',
            'solicita_orcamento' => true,
        ],
        'registradores_certidao_condominio' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'Condomínio + cartório',
            'descricao' => 'A convenção registrada do condomínio, com as regras do prédio ou do loteamento.',
            'solicita_orcamento' => true,
        ],
        'registradores_certidao_livro3_garantias' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'CPF/CNPJ + cartório',
            'descricao' => 'As garantias registradas em nome da pessoa no Livro 3 do cartório de imóveis.',
            'solicita_orcamento' => true,
        ],
        'registradores_certidao_livro3_auxiliar' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'CPF/CNPJ + cartório',
            'descricao' => 'Os demais atos do Livro 3, o registro auxiliar do cartório, em nome da pessoa.',
            'solicita_orcamento' => true,
        ],
        'registradores_certidao_agronegocio' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'CPF/CNPJ + cartório',
            'descricao' => 'As garantias rurais registradas em nome do produtor, por safra e produto.',
            'solicita_orcamento' => true,
        ],
        'registradores_certidao_quesitos' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'Matrícula + cartório',
            'descricao' => 'O cartório responde, com fé pública, às perguntas que você fizer sobre o imóvel.',
            'solicita_orcamento' => true,
        ],
        'registradores_certidao_negativa_penhor' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'CPF/CNPJ + cartório',
            'descricao' => 'Certifica se há penhor registrado em nome da pessoa no cartório.',
            'solicita_orcamento' => true,
        ],
        'registradores_certidao_usucapiao' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'Imóvel + cartório',
            'descricao' => 'A certidão do cartório de imóveis usada para instruir o pedido de usucapião.',
            'solicita_orcamento' => true,
        ],
        'registradores_certidao_situacao_juridica' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'Matrícula + cartório',
            'descricao' => 'O retrato atual do imóvel: descrição, proprietário, direitos, ônus e restrições em vigor.',
            'solicita_orcamento' => true,
        ],
        'certidao_tjgo_civel_1g_pf' => [
            'descricao' => 'Certidão Cível PF do TJGO, 1º grau: negativa automática para todas as comarcas. PDF oficial conferido no localizador; exige CPF, nome, mãe e nascimento reais.',
            'uf_escopo' => ['GO'], 'tipos_pessoa' => ['PF'],
            'especificidades' => [['rotulo' => 'Só negativas', 'peso' => 4, 'texto' => 'Todas as comarcas, bancos informatizados de 1º grau desde maio de 1996. Segredo de justiça e jurisdição voluntária não positivam. Exclui SEEU. Encaminhamento manual: devolvemos o valor, sem afirmar positiva. Emissão gratuita no TJGO; serviço segue o plano. Sem prazo oficial de validade informado no PDF.']],
        ],
        'certidao_tjgo_criminal_1g_pf' => [
            'descricao' => 'Certidão Criminal PF do TJGO, 1º grau: negativa automática para todas as comarcas. PDF oficial conferido no localizador; exige CPF, nome, mãe e nascimento reais.',
            'uf_escopo' => ['GO'], 'tipos_pessoa' => ['PF'],
            'especificidades' => [['rotulo' => 'Só negativas', 'peso' => 4, 'texto' => 'Todas as comarcas, bancos informatizados de 1º grau desde maio de 1996. Somente ações penais e execuções penais; inclui Auditoria Militar, JECrim e SEEU. Encaminhamento manual: devolvemos o valor, sem afirmar positiva. Emissão gratuita no TJGO; serviço segue o plano. Sem prazo oficial de validade informado no PDF.']],
        ],

        'certidao_tjgo_civel_2g_pf' => [
            'descricao' => 'Certidão Cível do TJGO, 2º grau: negativa automática com PDF oficial conferido no localizador. CPF, nome, mãe e nascimento reais.',
            'uf_escopo' => ['GO'], 'tipos_pessoa' => ['PF'],
            'especificidades' => [['rotulo' => 'Só negativas', 'peso' => 4, 'texto' => 'Abrange SSG, Processo Digital e competência militar de 2º grau. Exclui SEEU. Não cobre todos os graus. Distribuidor/homonímia: devolvemos o valor, sem afirmar positiva. Emissão gratuita no TJGO; serviço sujeito ao plano. Sem prazo oficial de validade informado no PDF.']],
        ],
        'certidao_tjgo_criminal_2g_pf' => [
            'descricao' => 'Certidão Criminal do TJGO, 2º grau: negativa automática com PDF oficial conferido no localizador. CPF, nome, mãe e nascimento reais.',
            'uf_escopo' => ['GO'], 'tipos_pessoa' => ['PF'],
            'especificidades' => [['rotulo' => 'Só negativas', 'peso' => 4, 'texto' => 'Abrange SSG, Processo Digital e competência militar de 2º grau. Inclui consulta SEEU conforme PDF. Não cobre todos os graus. Distribuidor/homonímia: devolvemos o valor, sem afirmar positiva. Emissão gratuita no TJGO; serviço sujeito ao plano. Sem prazo oficial de validade informado no PDF.']],
        ],
        'certidao_tjgo_civel_2g_pj' => [
            'descricao' => 'Certidão Cível do TJGO, 2º grau: negativa automática com PDF oficial conferido no localizador. CNPJ numérico e razão social reais; não pede comarca.',
            'uf_escopo' => ['GO'], 'tipos_pessoa' => ['PJ'],
            'especificidades' => [['rotulo' => 'Só negativas', 'peso' => 4, 'texto' => 'Abrange SSG, Processo Digital e competência militar de 2º grau. Exclui SEEU. Não cobre todos os graus. Distribuidor/homonímia: devolvemos o valor, sem afirmar positiva. Emissão gratuita no TJGO; serviço sujeito ao plano. Sem prazo oficial de validade informado no PDF.']],
        ],
        'certidao_tjgo_criminal_2g_pj' => [
            'descricao' => 'Certidão Criminal do TJGO, 2º grau: negativa automática com PDF oficial conferido no localizador. CNPJ numérico e razão social reais; não pede comarca.',
            'uf_escopo' => ['GO'], 'tipos_pessoa' => ['PJ'],
            'especificidades' => [['rotulo' => 'Só negativas', 'peso' => 4, 'texto' => 'Abrange SSG, Processo Digital e competência militar de 2º grau. Exclui SEEU. Não cobre todos os graus. Distribuidor/homonímia: devolvemos o valor, sem afirmar positiva. Emissão gratuita no TJGO; serviço sujeito ao plano. Sem prazo oficial de validade informado no PDF.']],
        ],

        'certidao_tjpa_civel' => [
            'descricao' => 'Certidão estadual de distribuição de feitos cíveis do TJPA, para CPF ou CNPJ. Se o TJPA informar processo encontrado, a emissão depende de análise pela Central de Certidão.',
            'uf_escopo' => ['PA'],
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [
                ['rotulo' => 'Pessoa física', 'peso' => 4, 'texto' => 'Para CPF, a consulta aceita apenas nacionalidade brasileira. Informe a UF onde a pessoa nasceu.'],
                ['rotulo' => 'Análise pelo TJPA', 'peso' => 4, 'texto' => 'Quando há processo encontrado, o tribunal informa prazo de 5 dias úteis para análise. Nessa situação, a solicitação deve ser protocolada na Central de Certidão do TJPA. O resultado da consulta vem sem PDF.'],
            ],
        ],
        'certidao_tjes' => [
            'descricao' => 'Certidão Negativa do TJES, 1ª instância: uma emissão cobre cível, criminal, auditoria militar, execuções fiscais e recuperação judicial. PF e PJ.',
            'uf_escopo' => ['ES'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Só negativa', 'peso' => 4, 'texto' => 'O TJES emite "NADA CONSTA" ou recusa a emissão, inclusive por homonímia, recusa não é positiva, e nesse caso devolvemos o valor sem afirmar nada. Bases declaradas no documento: E-Jud, SIEP, PROJUDI e PJe-1G; não cobre 2ª instância (chaves próprias) nem execução penal. Família fica fora desta natureza. Validade de 30 dias pelo art. 467 do Código de Normas da Corregedoria. PF exige o nome da mãe.']],
        ],
        'certidao_tjes_civel_2g' => [
            'descricao' => 'Certidão Negativa CÍVEL do TJES na 2ª instância (Tribunal). Complementa a de 1ª instância, que não alcança o Tribunal. PF e PJ.',
            'uf_escopo' => ['ES'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Só negativa, 2º grau', 'peso' => 4, 'texto' => 'A negativa de 1ª instância não cobre o Tribunal, nem o contrário. O 2º grau do ES não tem a opção "todas": cível e criminal são duas emissões. Recusa por homonímia não é positiva, devolvemos o valor. Validade de 30 dias. PF exige o nome da mãe.']],
        ],
        'certidao_tjes_criminal_2g' => [
            'descricao' => 'Certidão Negativa CRIMINAL do TJES na 2ª instância (Tribunal). Não cobre execução penal (SEEU) nem o 1º grau. PF e PJ.',
            'uf_escopo' => ['ES'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Só negativa, 2º grau', 'peso' => 4, 'texto' => 'Cobertura criminal do estado exige esta chave MAIS a de 1ª instância; execução penal do SEEU fica fora das duas. Recusa de emissão, inclusive por homonímia, não é positiva, devolvemos o valor. Validade de 30 dias. PF exige o nome da mãe.']],
        ],

        'certidao_tjto_civel_1g' => [
            'descricao' => 'Certidão Cível do TJTO, 1º grau: PDF oficial automático sobre eproc/polo passivo. Exige documento e nome reais.',
            'uf_escopo' => ['TO'], 'tipos_pessoa' => ['PF'],
            'especificidades' => [['rotulo' => 'Emissão automática', 'peso' => 4, 'texto' => 'Não cobre SPROC, SEEU, SICAP, PROJUDI nem segredo/sigilo. Encaminhamento manual não determina veredito: não criamos pedido, devolvemos o valor. Vigência oficial de 60 dias. Só pessoa física: empresa paga despesas ao tribunal, e esse pedido não é feito por aqui.']],
        ],
        'certidao_tjto_criminal_1g' => [
            'descricao' => 'Certidão Criminal do TJTO, 1º grau: PDF oficial automático sobre eproc/polo passivo. Exige documento e nome reais.',
            'uf_escopo' => ['TO'], 'tipos_pessoa' => ['PF'],
            'especificidades' => [['rotulo' => 'Emissão automática', 'peso' => 4, 'texto' => 'Não cobre SPROC, SEEU, SICAP, PROJUDI nem segredo/sigilo. Encaminhamento manual não determina veredito: não criamos pedido, devolvemos o valor. Vigência oficial de 60 dias. Só pessoa física: empresa paga despesas ao tribunal, e esse pedido não é feito por aqui.']],
        ],
        'certidao_tjto_falencia_1g' => [
            'descricao' => 'Certidão Falência e Recuperações do TJTO, 1º grau: PDF oficial automático sobre eproc/polo passivo. Exige documento e nome reais.',
            'uf_escopo' => ['TO'], 'tipos_pessoa' => ['PF'],
            'especificidades' => [['rotulo' => 'Emissão automática', 'peso' => 4, 'texto' => 'Não cobre SPROC, SEEU, SICAP, PROJUDI nem segredo/sigilo. Encaminhamento manual não determina veredito: não criamos pedido, devolvemos o valor. Vigência oficial de 60 dias. Só pessoa física: empresa paga despesas ao tribunal, e esse pedido não é feito por aqui.']],
        ],
        'certidao_tjto_execucao_fiscal_1g' => [
            'descricao' => 'Certidão Execuções Fiscais do TJTO, 1º grau: PDF oficial automático sobre eproc/polo passivo. Exige documento e nome reais.',
            'uf_escopo' => ['TO'], 'tipos_pessoa' => ['PF'],
            'especificidades' => [['rotulo' => 'Emissão automática', 'peso' => 4, 'texto' => 'Não cobre SPROC, SEEU, SICAP, PROJUDI nem segredo/sigilo. Encaminhamento manual não determina veredito: não criamos pedido, devolvemos o valor. Vigência oficial de 60 dias. Só pessoa física: empresa paga despesas ao tribunal, e esse pedido não é feito por aqui.']],
        ],
        'certidao_tjto_geral_1g' => [
            'descricao' => 'Certidão Geral do TJTO, 1º grau: PDF oficial automático sobre eproc/polo passivo. Exige documento e nome reais.',
            'uf_escopo' => ['TO'], 'tipos_pessoa' => ['PF'],
            'especificidades' => [['rotulo' => 'Emissão automática', 'peso' => 4, 'texto' => 'Não cobre SPROC, SEEU, SICAP, PROJUDI nem segredo/sigilo. Encaminhamento manual não determina veredito: não criamos pedido, devolvemos o valor. Vigência oficial de 60 dias. Só pessoa física: empresa paga despesas ao tribunal, e esse pedido não é feito por aqui.']],
        ],
        'certidao_tjto_tutela_curatela_1g' => [
            'descricao' => 'Certidão Tutela e Curatela do TJTO, 1º grau: PDF oficial automático sobre eproc/polo passivo. Exige documento e nome reais.',
            'uf_escopo' => ['TO'], 'tipos_pessoa' => ['PF'],
            'especificidades' => [['rotulo' => 'Emissão automática', 'peso' => 4, 'texto' => 'Não cobre SPROC, SEEU, SICAP, PROJUDI nem segredo/sigilo. Encaminhamento manual não determina veredito: não criamos pedido, devolvemos o valor. Vigência oficial de 60 dias. Só pessoa física: empresa paga despesas ao tribunal, e esse pedido não é feito por aqui.']],
        ],
        'certidao_tjto_civel_2g' => [
            'descricao' => 'Certidão Cível do TJTO, 2º grau: PDF oficial automático sobre eproc/polo passivo. Exige documento e nome reais.',
            'uf_escopo' => ['TO'], 'tipos_pessoa' => ['PF'],
            'especificidades' => [['rotulo' => 'Emissão automática', 'peso' => 4, 'texto' => 'Não cobre SPROC, SEEU, SICAP, PROJUDI nem segredo/sigilo. Encaminhamento manual não determina veredito: não criamos pedido, devolvemos o valor. Vigência oficial de 60 dias. Só pessoa física: empresa paga despesas ao tribunal, e esse pedido não é feito por aqui.']],
        ],
        'certidao_tjto_criminal_2g' => [
            'descricao' => 'Certidão Criminal do TJTO, 2º grau: PDF oficial automático sobre eproc/polo passivo. Exige documento e nome reais.',
            'uf_escopo' => ['TO'], 'tipos_pessoa' => ['PF'],
            'especificidades' => [['rotulo' => 'Emissão automática', 'peso' => 4, 'texto' => 'Não cobre SPROC, SEEU, SICAP, PROJUDI nem segredo/sigilo. Encaminhamento manual não determina veredito: não criamos pedido, devolvemos o valor. Vigência oficial de 60 dias. Só pessoa física: empresa paga despesas ao tribunal, e esse pedido não é feito por aqui.']],
        ],
        'certidao_tjto_geral_2g' => [
            'descricao' => 'Certidão Geral do TJTO, 2º grau: PDF oficial automático sobre eproc/polo passivo. Exige documento e nome reais.',
            'uf_escopo' => ['TO'], 'tipos_pessoa' => ['PF'],
            'especificidades' => [['rotulo' => 'Emissão automática', 'peso' => 4, 'texto' => 'Não cobre SPROC, SEEU, SICAP, PROJUDI nem segredo/sigilo. Encaminhamento manual não determina veredito: não criamos pedido, devolvemos o valor. Vigência oficial de 60 dias. Só pessoa física: empresa paga despesas ao tribunal, e esse pedido não é feito por aqui.']],
        ],
        'tjba_carteira_cnpj' => [
            'descricao' => 'Descoberta adicional por CNPJ na certidão cível de primeiro grau: polos ativo/passivo, sem movimentos. Não representa carteira integral do TJBA.',
            'uf_escopo' => ['BA'], 'tipos_pessoa' => ['PJ'],
        ],
        'tjba_carteira_falencias_cnpj' => [
            'descricao' => 'Descoberta complementar por CNPJ no modelo de recuperação judicial, falência e concordata de primeiro grau, polos ativo/passivo. Sem movimentos; pode repetir CNJs da lista cível e não representa carteira integral.',
            'uf_escopo' => ['BA'], 'tipos_pessoa' => ['PJ'],
            'especificidades' => [['rotulo' => 'Recorte e atraso', 'peso' => 4,
                'texto' => 'Exclui baixa definitiva, segredo e juizados. Distribuições novas podem levar até 48 horas para aparecer. Certidão vazia não comprova ausência no TJBA.',
                'leitura' => 'Lista complementar por classe, sem histórico de movimentações.']],
        ],
        /*
         * 🔴 TJAM e TJCE — restrição de BASE medida em 02/11/2026, declarada no card porque muda o
         * que o cliente recebe por CNPJ, não só por CPF.
         *
         * O acervo desses tribunais está partido entre sistemas e a nossa busca por documento fala
         * com um só. No TJAM, leitura por número reconheceu origem 0001 (Fórum de Manaus) em 2 de 2
         * — uma delas em segredo de justiça, o que também prova presença na base — e devolveu "não
         * localizado" em 4 de 4 da origem 1000 e em 2 de 2 de comarcas do interior; numa amostra de
         * 300 publicações recentes do tribunal no DJEN, só 9,3% são origem 0001, e não existe fonte
         * PJe do TJAM. No TJCE, um processo de 2026 da 1ª Vara Cível de Fortaleza foi lido pelo PJe e
         * um de 2012 da MESMA vara pelo e-SAJ: a leitura por número cobre os dois, a descoberta por
         * documento só o e-SAJ.
         */
        // TJAM e TJCE: a cobertura parcial pesa PESO_REQUISITO, abaixo do "Não é certidão" (decisão de
        // 06/12/2026). Com peso 5 ela tomava a única vaga do card e o aviso de que a pesquisa não é
        // certidão ia para o "+N".
        'tjam_esaj_primeiro_grau' => [
            'descricao' => 'Processos do 1º grau do Amazonas no e-SAJ, por CPF/CNPJ. Esta base responde pela origem 0001 (Fórum de Manaus); o tribunal mantém acervo em outro sistema, que esta busca não alcança.',
            'uf_escopo' => ['AM'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Base parcial', 'peso' => \App\Services\Advocacia\CatalogoFontesAvulsas::PESO_REQUISITO, 'nivel' => 'atencao',
                'texto' => 'Medido em 02/11/2026: processos de origem 1000 e de comarcas do interior não estão nesta base, e não há fonte PJe do TJAM, numa amostra de 300 publicações recentes do tribunal, apenas 9,3% caem na origem coberta. Nada consta aqui NÃO é prova de ausência no Amazonas.',
                'leitura' => 'Relação do acervo e-SAJ do Fórum de Manaus; o restante do tribunal não é coberto por esta fonte.']],
        ],
        'tjam_esaj_segundo_grau' => [
            'descricao' => 'Processos do 2º grau do Amazonas no e-SAJ, por CPF/CNPJ.',
            'uf_escopo' => ['AM'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Base parcial', 'peso' => \App\Services\Advocacia\CatalogoFontesAvulsas::PESO_REQUISITO, 'nivel' => 'atencao',
                'texto' => 'A restrição de base medida no 1º grau em 02/11/2026 recomenda a mesma cautela aqui: nada consta não é prova de ausência no tribunal enquanto o outro acervo do TJAM não tiver fonte própria.',
                'leitura' => 'Relação do acervo e-SAJ de segundo grau; outros sistemas do tribunal não entram.']],
        ],
        'tjce_esaj_primeiro_grau' => [
            'descricao' => 'Processos do 1º grau do Ceará no e-SAJ, por CPF/CNPJ. O tribunal mantém um segundo acervo no PJe, lido por número mas fora da busca por documento.',
            'uf_escopo' => ['CE'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Sem o acervo do PJe', 'peso' => \App\Services\Advocacia\CatalogoFontesAvulsas::PESO_REQUISITO, 'nivel' => 'atencao',
                'texto' => 'Medido em 02/11/2026: processo de 2026 na 1ª Vara Cível de Fortaleza foi localizado pelo PJe e um de 2012 da mesma vara pelo e-SAJ. A leitura por número cobre os dois sistemas; esta busca por documento cobre só o e-SAJ, então processo novo da capital pode não aparecer. Nada consta aqui não é prova de ausência no Ceará.',
                'leitura' => 'Relação do acervo e-SAJ de primeiro grau; o acervo do PJe do Ceará não entra nesta busca.']],
        ],
        'tjce_pje_primeiro_grau' => [
            'descricao' => 'Processos do PJe de 1º grau do Ceará por CPF/CNPJ ou número, o acervo novo do tribunal que o e-SAJ não enxerga.',
            'uf_escopo' => ['CE'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Cobre por período', 'peso' => 4,
                'texto' => 'A consulta pública mostra até 30 processos por vez; a busca divide o período de autuação até cobrir tudo. Acervos muito grandes podem ficar com períodos pendentes, sempre informados. Processos do e-SAJ ficam no card próprio. Sigilosos não aparecem.',
                'leitura' => 'Relação de processos públicos do PJe de primeiro grau do Ceará, conferida período a período.']],
        ],
        'tjap_pje_primeiro_grau' => [
            'descricao' => 'Processos do PJe de 1º grau do Amapá por CPF/CNPJ ou número.',
            'uf_escopo' => ['AP'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Cobre por período', 'peso' => 4,
                'texto' => 'A consulta pública mostra até 30 processos por vez; a busca divide o período de autuação até cobrir tudo. Acervos muito grandes podem ficar com períodos pendentes, sempre informados. Sigilosos não aparecem.',
                'leitura' => 'Relação de processos públicos do PJe de primeiro grau do Amapá, conferida período a período.']],
        ],
        'tjap_pje_segundo_grau' => [
            'descricao' => 'Processos do PJe de 2º grau do Amapá por CPF/CNPJ ou número.',
            'uf_escopo' => ['AP'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Cobre por período', 'peso' => 4,
                'texto' => 'A consulta pública mostra até 30 processos por vez; a busca divide o período de autuação até cobrir tudo. Acervos muito grandes podem ficar com períodos pendentes, sempre informados. Sigilosos não aparecem.',
                'leitura' => 'Relação de processos públicos do PJe de segundo grau do Amapá, conferida período a período.']],
        ],
        'tjma_pje_primeiro_grau' => [
            'descricao' => 'Processos do PJe de 1º grau do Maranhão por CPF/CNPJ ou número.',
            'uf_escopo' => ['MA'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Cobre por período', 'peso' => 4,
                'texto' => 'A consulta pública mostra até 30 processos por vez; a busca divide o período de autuação até cobrir tudo. Acervos muito grandes podem ficar com períodos pendentes, sempre informados. Sigilosos não aparecem.',
                'leitura' => 'Relação de processos públicos do PJe de primeiro grau do Maranhão, conferida período a período.']],
        ],
        'tjma_pje_segundo_grau' => [
            'descricao' => 'Processos do PJe de 2º grau do Maranhão por CPF/CNPJ ou número.',
            'uf_escopo' => ['MA'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Cobre por período', 'peso' => 4,
                'texto' => 'A consulta pública mostra até 30 processos por vez; a busca divide o período de autuação até cobrir tudo. Acervos muito grandes podem ficar com períodos pendentes, sempre informados. Sigilosos não aparecem.',
                'leitura' => 'Relação de processos públicos do PJe de segundo grau do Maranhão, conferida período a período.']],
        ],
        'tjro_pje_segundo_grau' => [
            'descricao' => 'Processos do PJe de 2º grau de Rondônia por CPF/CNPJ ou número.',
            'uf_escopo' => ['RO'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Cobre por período', 'peso' => 4,
                'texto' => 'A consulta pública mostra até 30 processos por vez; a busca divide o período de autuação até cobrir tudo. Acervos muito grandes podem ficar com períodos pendentes, sempre informados. Sigilosos não aparecem.',
                'leitura' => 'Relação de processos públicos do PJe de segundo grau de Rondônia, conferida período a período.']],
        ],
        'tjpe_pje_primeiro_grau' => [
            'descricao' => 'Processos do PJe de 1º grau de Pernambuco por CPF/CNPJ ou número.',
            'uf_escopo' => ['PE'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Cobre por período', 'peso' => 4,
                'texto' => 'A consulta pública mostra até 30 processos por vez; a busca divide o período de autuação até cobrir tudo. Acervos muito grandes podem ficar com períodos pendentes, sempre informados. Sigilosos não aparecem.',
                'leitura' => 'Relação de processos públicos do PJe de primeiro grau de Pernambuco, conferida período a período.']],
        ],
        'tjrr_projudi_primeiro_grau' => [
            'descricao' => 'Processos do Projudi de 1º grau de Roraima por CPF/CNPJ ou número, com acompanhamento das movimentações.',
            'uf_escopo' => ['RR'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Cobre por unidade', 'peso' => 4,
                'texto' => 'A consulta pública recusa listas grandes; a busca divide por comarca e unidade até caber. Unidades que nem assim cabem ficam informadas no resultado. Sigilosos não aparecem.',
                'leitura' => 'Relação de processos públicos do Projudi de primeiro grau de Roraima, conferida comarca a comarca.']],
        ],
        'tjpa_processos_primeiro_grau' => [
            'descricao' => 'Processos da Consulta Unificada do TJPA por CPF/CNPJ ou número, com partes, classe, vara e valor da causa.',
            'uf_escopo' => ['PA'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Lista parcial', 'peso' => 4,
                'texto' => 'Por CPF/CNPJ a consulta pública entrega 10 processos por passagem; o total do acervo é informado no resultado. Por número, a ficha vem completa. Processos em segredo de justiça não aparecem.',
                'leitura' => 'Relação de processos públicos da Consulta Unificada do Pará; por documento, os primeiros 10 com o total declarado.']],
        ],
        'pdpj_processos_tjes' => [
            'descricao' => 'Processos do Tribunal de Justiça do Espírito Santo (TJES) em que o CPF ou o CNPJ figura como parte, pela base nacional do CNJ (PDPJ).',
            'uf_escopo' => ['ES'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Só o último ato', 'peso' => 4,
                'texto' => 'Busca na base nacional do CNJ (PDPJ), filtrada por este tribunal: lista os processos do CPF ou do CNPJ com classe, assunto, órgão, partes, advogados e o último ato. A trilha completa de movimentos não vem por aqui. Processos em segredo de justiça não aparecem.',
                'leitura' => 'Relação de processos do tribunal na base do PDPJ para o documento informado, com o último ato de cada um.']],
        ],
        'pdpj_processos_tjpi' => [
            'descricao' => 'Processos do Tribunal de Justiça do Piauí (TJPI) em que o CPF ou o CNPJ figura como parte, pela base nacional do CNJ (PDPJ).',
            'uf_escopo' => ['PI'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Só o último ato', 'peso' => 4,
                'texto' => 'Busca na base nacional do CNJ (PDPJ), filtrada por este tribunal: lista os processos do CPF ou do CNPJ com classe, assunto, órgão, partes, advogados e o último ato. A trilha completa de movimentos não vem por aqui. Processos em segredo de justiça não aparecem.',
                'leitura' => 'Relação de processos do tribunal na base do PDPJ para o documento informado, com o último ato de cada um.']],
        ],
        'pdpj_processos_tjrs' => [
            'descricao' => 'Processos do Tribunal de Justiça do Rio Grande do Sul (TJRS) em que o CPF ou o CNPJ figura como parte, pela base nacional do CNJ (PDPJ).',
            'uf_escopo' => ['RS'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Só o último ato', 'peso' => 4,
                'texto' => 'Busca na base nacional do CNJ (PDPJ), filtrada por este tribunal: lista os processos do CPF ou do CNPJ com classe, assunto, órgão, partes, advogados e o último ato. A trilha completa de movimentos não vem por aqui. Processos em segredo de justiça não aparecem.',
                'leitura' => 'Relação de processos do tribunal na base do PDPJ para o documento informado, com o último ato de cada um.']],
        ],
        'pdpj_processos_tjam' => [
            'descricao' => 'Processos do Tribunal de Justiça do Amazonas (TJAM) em que o CPF ou o CNPJ figura como parte, pela base nacional do CNJ (PDPJ).',
            'uf_escopo' => ['AM'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Só o último ato', 'peso' => 4,
                'texto' => 'Busca na base nacional do CNJ (PDPJ), filtrada por este tribunal: lista os processos do CPF ou do CNPJ com classe, assunto, órgão, partes, advogados e o último ato. A trilha completa de movimentos não vem por aqui. Processos em segredo de justiça não aparecem.',
                'leitura' => 'Relação de processos do tribunal na base do PDPJ para o documento informado, com o último ato de cada um.']],
        ],
        'pdpj_processos_tjpr' => [
            'descricao' => 'Processos do Tribunal de Justiça do Paraná (TJPR) em que o CPF ou o CNPJ figura como parte, pela base nacional do CNJ (PDPJ).',
            'uf_escopo' => ['PR'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Só o último ato', 'peso' => 4,
                'texto' => 'Busca na base nacional do CNJ (PDPJ), filtrada por este tribunal: lista os processos do CPF ou do CNPJ com classe, assunto, órgão, partes, advogados e o último ato. A trilha completa de movimentos não vem por aqui. Processos em segredo de justiça não aparecem.',
                'leitura' => 'Relação de processos do tribunal na base do PDPJ para o documento informado, com o último ato de cada um.']],
        ],
        'pdpj_processos_stj' => [
            'descricao' => 'Processos que passaram pelo Superior Tribunal de Justiça (STJ) em que o CPF ou o CNPJ figura como parte, pela base nacional do CNJ (PDPJ).',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Só o último ato', 'peso' => 4,
                'texto' => 'Busca na base nacional do CNJ (PDPJ), filtrada pelas tramitações no STJ: lista os processos do CPF ou do CNPJ com classe, assunto, órgão, partes, advogados e o último ato. A trilha completa de movimentos não vem por aqui. Processos em segredo de justiça não aparecem.',
                'leitura' => 'Relação de processos do tribunal na base do PDPJ para o documento informado, com o último ato de cada um.']],
        ],
        'pdpj_processos_tse' => [
            'descricao' => 'Processos que passaram pelo Tribunal Superior Eleitoral (TSE) em que o CPF ou o CNPJ figura como parte, pela base nacional do CNJ (PDPJ).',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Só o último ato', 'peso' => 4,
                'texto' => 'Busca na base nacional do CNJ (PDPJ), filtrada pelas tramitações no TSE: lista os processos do CPF ou do CNPJ com classe, assunto, órgão, partes, advogados e o último ato. A trilha completa de movimentos não vem por aqui. Processos em segredo de justiça não aparecem.',
                'leitura' => 'Relação de processos do tribunal na base do PDPJ para o documento informado, com o último ato de cada um.']],
        ],
        'pdpj_processos_tjmsp' => [
            'descricao' => 'Processos do Tribunal de Justiça Militar do Estado de São Paulo (TJMSP) em que o CPF ou o CNPJ figura como parte, pela base nacional do CNJ (PDPJ).',
            'uf_escopo' => ['SP'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Só o último ato', 'peso' => 4,
                'texto' => 'Busca na base nacional do CNJ (PDPJ), filtrada por este tribunal: lista os processos do CPF ou do CNPJ com classe, assunto, órgão, partes, advogados e o último ato. A trilha completa de movimentos não vem por aqui. Processos em segredo de justiça não aparecem.',
                'leitura' => 'Relação de processos do tribunal na base do PDPJ para o documento informado, com o último ato de cada um.']],
        ],
        'pdpj_processos_tjmmg' => [
            'descricao' => 'Processos do Tribunal de Justiça Militar do Estado de Minas Gerais (TJMMG) em que o CPF ou o CNPJ figura como parte, pela base nacional do CNJ (PDPJ).',
            'uf_escopo' => ['MG'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Só o último ato', 'peso' => 4,
                'texto' => 'Busca na base nacional do CNJ (PDPJ), filtrada por este tribunal: lista os processos do CPF ou do CNPJ com classe, assunto, órgão, partes, advogados e o último ato. A trilha completa de movimentos não vem por aqui. Processos em segredo de justiça não aparecem.',
                'leitura' => 'Relação de processos do tribunal na base do PDPJ para o documento informado, com o último ato de cada um.']],
        ],
        'pdpj_processos_tjmrs' => [
            'descricao' => 'Processos do Tribunal de Justiça Militar do Estado do Rio Grande do Sul (TJMRS) em que o CPF ou o CNPJ figura como parte, pela base nacional do CNJ (PDPJ).',
            'uf_escopo' => ['RS'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Só o último ato', 'peso' => 4,
                'texto' => 'Busca na base nacional do CNJ (PDPJ), filtrada por este tribunal: lista os processos do CPF ou do CNPJ com classe, assunto, órgão, partes, advogados e o último ato. A trilha completa de movimentos não vem por aqui. Processos em segredo de justiça não aparecem.',
                'leitura' => 'Relação de processos do tribunal na base do PDPJ para o documento informado, com o último ato de cada um.']],
        ],
        // Cards por grau do PDPJ (02/12/2026): a origem não filtra grau, a relação é varrida até 2.000.
        ...\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::porGrau(fn (string $s, int $g) => [
            'descricao' => 'Processos do '.(str_starts_with(\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::TRIBUNAIS[$s][0], '8.')
                ? 'Tribunal de Justiça '.\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::TRIBUNAIS[$s][1] : \App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::TRIBUNAIS[$s][1])
                .' ('.strtoupper($s).") com tramitação no {$g}º grau, em que o CPF ou o CNPJ figura como parte, pela base nacional do CNJ (PDPJ).",
            'uf_escopo' => [['tjes' => 'ES', 'tjpi' => 'PI', 'tjrs' => 'RS', 'tjam' => 'AM', 'tjpr' => 'PR', 'tjmsp' => 'SP', 'tjmmg' => 'MG', 'tjmrs' => 'RS'][$s]],
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Só o último ato', 'peso' => 4,
                'texto' => 'Busca na base nacional do CNJ (PDPJ), filtrada por este tribunal: lista os processos do CPF ou do CNPJ com classe, assunto, órgão, partes, advogados e o último ato. A trilha completa de movimentos não vem por aqui. Processos em segredo de justiça não aparecem.',
                'leitura' => 'Relação de processos do tribunal na base do PDPJ para o documento informado, com o último ato de cada um.'],
                ['rotulo' => 'Um grau por consulta', 'peso' => 3,
                    'texto' => "O CNJ lista os dois graus juntos: a relação do tribunal é lida até 2.000 processos e ficam os com tramitação no {$g}º grau. O ".($g === 1 ? 2 : 1).'º grau é outra consulta. Acima de 2.000 processos a lista é declarada parcial.']],
        ], vitrine: true),
        'tjpe_pje_segundo_grau' => [
            'descricao' => 'Processos do PJe de 2º grau de Pernambuco por CPF/CNPJ ou número.',
            'uf_escopo' => ['PE'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Cobre por período', 'peso' => 4,
                'texto' => 'A consulta pública mostra até 30 processos por vez; a busca divide o período de autuação até cobrir tudo. Acervos muito grandes podem ficar com períodos pendentes, sempre informados. Sigilosos não aparecem.',
                'leitura' => 'Relação de processos públicos do PJe de segundo grau de Pernambuco, conferida período a período.']],
        ],
        'trf5_pje_segundo_grau' => [
            'descricao' => 'Processos do PJe de 2º grau do TRF5 (AL, CE, PB, PE, RN e SE) por CPF/CNPJ ou número.',
            'uf_escopo' => ['AL', 'CE', 'PB', 'PE', 'RN', 'SE'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Cobre por período', 'peso' => 4,
                'texto' => 'A consulta pública mostra até 30 processos por vez; a busca divide o período de autuação até cobrir tudo. Acervos muito grandes podem ficar com períodos pendentes, sempre informados. Sigilosos não aparecem.',
                'leitura' => 'Relação de processos públicos do PJe de segundo grau da Justiça Federal da 5ª Região, conferida período a período.'],
                ['rotulo' => 'Só o 2º grau', 'peso' => 3,
                    'texto' => 'Recursos e processos do próprio tribunal. As varas federais do 1º grau não entram nesta busca: a consulta pública da origem não lista os processos por parte.',
                    'leitura' => 'Ausência aqui não descarta processo em vara federal de AL, CE, PB, PE, RN ou SE.']],
        ],
        'trf3_pje_primeiro_grau' => [
            'descricao' => 'Processos do PJe de 1º grau da Justiça Federal de SP e MS (TRF3) por CPF/CNPJ ou número.',
            'uf_escopo' => ['SP', 'MS'], 'tipos_pessoa' => ['PJ'],
            'especificidades' => [['rotulo' => 'Até 30 por consulta', 'peso' => 4,
                'texto' => 'A consulta pública mostra até 30 processos por vez e o tribunal limita o ritmo de acesso, então a busca faz uma pesquisa só. Acima de 30, a lista sai marcada como incompleta. Sigilosos não aparecem.',
                'leitura' => 'Relação de processos públicos do PJe de primeiro grau da Justiça Federal da 3ª Região; acima de 30, lista incompleta.'],
                ['rotulo' => 'Só o PJe', 'peso' => 3,
                    'texto' => 'Varas federais de SP e MS no PJe, inclusive os juizados. Processos físicos antigos e o 2º grau não entram nesta busca.',
                    'leitura' => 'Ausência aqui não descarta processo físico antigo nem recurso no TRF3.']],
        ],
        'trf3_pje_segundo_grau' => [
            'descricao' => 'Processos do 2º grau do TRF3 (recursos de SP e MS) por CNPJ ou número.',
            'uf_escopo' => ['SP', 'MS'], 'tipos_pessoa' => ['PJ'],
            'especificidades' => [['rotulo' => 'Até 300 por consulta', 'peso' => 3,
                'texto' => 'A consulta pública devolve até 300 processos por pesquisa e o tribunal limita o ritmo de acesso, então a busca faz uma pesquisa só. Acima de 300, a lista sai marcada como incompleta. Sigilosos não aparecem.',
                'leitura' => 'Relação de processos públicos do PJe de segundo grau da Justiça Federal da 3ª Região; acima de 300, lista incompleta.']],
        ],
        'tjrn_pje_primeiro_grau' => [
            'descricao' => 'Processos do PJe de 1º grau do Rio Grande do Norte por CNPJ ou número.',
            'uf_escopo' => ['RN'], 'tipos_pessoa' => ['PJ'],
            'especificidades' => [['rotulo' => 'Até 2.000 processos', 'peso' => 3,
                'texto' => 'A consulta pública devolve até 2.000 processos por pesquisa e o tribunal limita o ritmo de acesso, então a busca faz uma pesquisa só. Acima disso, a lista sai marcada como incompleta. Sigilosos não aparecem.',
                'leitura' => 'Relação de processos públicos do PJe de primeiro grau do Rio Grande do Norte; acima de 2.000, lista incompleta.']],
        ],
        'tjrn_pje_segundo_grau' => [
            'descricao' => 'Processos do PJe de 2º grau do Rio Grande do Norte por CNPJ ou número.',
            'uf_escopo' => ['RN'], 'tipos_pessoa' => ['PJ'],
            'especificidades' => [['rotulo' => 'Até 2.000 processos', 'peso' => 3,
                'texto' => 'A consulta pública devolve até 2.000 processos por pesquisa e o tribunal limita o ritmo de acesso, então a busca faz uma pesquisa só. Acima disso, a lista sai marcada como incompleta. Sigilosos não aparecem.',
                'leitura' => 'Relação de processos públicos do PJe de segundo grau do Rio Grande do Norte; acima de 2.000, lista incompleta.']],
        ],
        'tjpb_pje_primeiro_grau' => [
            'descricao' => 'Processos do PJe de 1º grau da Paraíba por CNPJ ou número.',
            'uf_escopo' => ['PB'], 'tipos_pessoa' => ['PJ'],
            'especificidades' => [['rotulo' => 'Até 30 por consulta', 'peso' => 3,
                'texto' => 'A consulta pública mostra até 30 processos por vez e o tribunal limita o ritmo de acesso, então a busca faz uma pesquisa só. Acima de 30, a lista sai marcada como incompleta. Sigilosos não aparecem.',
                'leitura' => 'Relação de processos públicos do PJe de primeiro grau da Paraíba; acima de 30, lista incompleta.']],
        ],
        'tjba_projudi_primeiro_grau' => [
            'descricao' => 'Busca por número, CPF/CNPJ, OAB com UF e nome no Projudi da Bahia. Nomes retornam candidatos sujeitos à confirmação de identidade. A consulta pública limita a relação aos processos ativos.',
            'uf_escopo' => ['BA'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Acervo público ativo', 'peso' => 4,
                'texto' => 'Percorre todas as páginas disponíveis. Não inclui sigilosos, arquivados ou outros sistemas. CPF positivo ainda não homologado.',
                'leitura' => 'Busca e acompanhamento do acervo público ativo do Projudi de primeiro grau.']],
        ],
        'tjba_pje_primeiro_grau' => [
            'descricao' => 'Processos do PJe de 1º grau da Bahia por número, CPF/CNPJ, OAB ou nome, inclusive baixados, com acompanhamento das movimentações.',
            'uf_escopo' => ['BA'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Cobre por período', 'peso' => 4,
                'texto' => 'A consulta pública mostra poucos processos por vez; a busca divide o período de autuação até cobrir tudo. Acervos muito grandes podem ficar com períodos pendentes, sempre informados. Busca por OAB confirma cada processo pela OAB do advogado na ficha. Sigilosos não aparecem.',
                'leitura' => 'Relação de processos públicos do PJe da Bahia, conferida período a período.']],
        ],
        'tjba_pje_segundo_grau' => [
            'descricao' => 'Processos do PJe de 2º grau da Bahia por número, CPF/CNPJ, OAB ou nome, inclusive baixados, com acompanhamento das movimentações.',
            'uf_escopo' => ['BA'], 'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Cobre por período', 'peso' => 4,
                'texto' => 'A consulta pública mostra poucos processos por vez; a busca divide o período de autuação até cobrir tudo. Acervos muito grandes podem ficar com períodos pendentes, sempre informados. Busca por OAB confirma cada processo pela OAB do advogado na ficha. Sigilosos não aparecem.',
                'leitura' => 'Relação de processos públicos do PJe da Bahia, conferida período a período.']],
        ],
        'tjba_eproc_primeiro_grau' => [
            'descricao' => 'Processos e movimentações do eproc de 1º grau da Bahia. Implantação gradativa: somente o acervo disponível neste sistema.',
            'uf_escopo' => ['BA'],
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Piloto só do INSS', 'peso' => 4, 'texto' => 'Piloto restrito às ações previdenciárias contra o INSS (competência delegada) em duas varas de Santo Antônio de Jesus; os recursos seguem para o TRF1. O resto do acervo do TJBA está em outros sistemas. Busca por nome pode incluir homônimos.']],
        ],
        'tjto_sproc_historico' => [
            'descricao' => 'Histórico cível do SPROC do Tocantins. Busca por razão social com confirmação do CNPJ publicado; exige ambos. Protocolos antigos, sem acompanhamento de processos migrados.',
            'uf_escopo' => ['TO'], 'tipos_pessoa' => ['PJ'],
            'especificidades' => [['rotulo' => 'Acervo histórico', 'peso' => 4, 'texto' => 'CNPJ isolado não localiza a parte. Cadastros sem documento ou com outra grafia podem ficar de fora. Não representa toda a carteira TJTO nem substitui o eproc ou o SEEU.']],
        ],
        'tjba_saj_primeiro_grau' => [
            'descricao' => 'Histórico do acervo SAJ de 1º grau da Bahia, pela API oficial do TJBA. Os andamentos posteriores à migração podem estar em outro sistema.',
            'uf_escopo' => ['BA'],
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Acervo histórico', 'peso' => 4, 'texto' => 'Consulta histórica: não oferece monitoramento de movimentações atuais. Documentos e OAB dependem da indexação do legado.']],
        ],
        'tjba_saj_segundo_grau' => [
            'descricao' => 'Histórico do acervo SAJ de 2º grau da Bahia, pela API oficial do TJBA. Os andamentos posteriores à migração podem estar em outro sistema.',
            'uf_escopo' => ['BA'],
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [['rotulo' => 'Acervo histórico', 'peso' => 4, 'texto' => 'Consulta histórica: não oferece monitoramento de movimentações atuais. Documentos e OAB dependem da indexação do legado.']],
        ],
        'tjpr_projudi_primeiro_grau' => [
            'motivo_manutencao' => 'Fora de venda: a consulta pública do Projudi do Paraná passou a recusar a nossa verificação anti-robô. Os processos do Paraná seguem disponíveis pela base nacional do CNJ e pelo eproc, nos dois graus.',
        ],
        'tjpr_projudi_segundo_grau' => [
            'motivo_manutencao' => 'Fora de venda: a consulta pública do Projudi do Paraná passou a recusar a nossa verificação anti-robô. Os processos do Paraná seguem disponíveis pela base nacional do CNJ e pelo eproc, nos dois graus.',
        ],
        // TRT23 — fora de venda desde 2026-09-14 (ver `fontes_em_manutencao`). O texto diz a
        // REGIÃO, e não "o PJe": o cliente escolhe tribunal, e os outros 21 seguem vendendo.
        'trt23_pje_consulta_api_primeiro_grau' => [
            'motivo_manutencao' => 'Fora de venda: a consulta pública da 23ª Região (Mato Grosso) passou a exigir uma verificação anti-robô que ainda não atravessamos. Os demais tribunais do trabalho seguem disponíveis.',
        ],
        'trt23_pje_consulta_api_segundo_grau' => [
            'motivo_manutencao' => 'Fora de venda: a consulta pública da 23ª Região (Mato Grosso) passou a exigir uma verificação anti-robô que ainda não atravessamos. Os demais tribunais do trabalho seguem disponíveis.',
        ],
        'investigativa_cpf' => [
            'tipos_pessoa' => ['PF'],
            'descricao' => 'Fonte investigativa agregada: endereços, telefones, filiação, parentes e e-mails associados ao CPF.',
            'documentos_label' => 'CPF',
            'especificidades' => [[
                // 20 chars é o teto do rodapé do card (`CoberturaChipsVitrineTest`); acima disso
                // o rótulo sai cortado, que informa menos que nada. "Descoberta, não prova" tinha
                // 21 — o termo que já é o do domínio cabe e diz o mesmo.
                'rotulo' => 'Sem fé pública',
                'peso' => 4,
                'texto' => 'Dados agregados por terceiro, sujeitos a desatualização. Servem para orientar a investigação; não têm fé pública nem substituem certidão.',
            ]],
        ],
        // A única fonte do catálogo que PRODUZ o documento em vez de partir dele. `tipos_pessoa`
        // traz PJ de propósito: quem investiga um CNPJ e quer o CPF do sócio que assinou faz a
        // mesma pergunta — a entrada é o NOME, não o documento do alvo.
        'busca_cpf_por_nome' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'Nome completo',
            'descricao' => 'CPF, nascimento e sexo das pessoas que correspondem a um nome completo, '
                .'o caminho inverso, para quando só se tem o nome da parte.',
            'especificidades' => [
                [
                    // Teto de 20 chars no rodapé do card (`CoberturaChipsVitrineTest`).
                    'rotulo' => 'Homônimo',
                    'peso' => 4,
                    'texto' => 'Nome igual não é a mesma pessoa. A busca devolve todos os homônimos com nascimento e sexo para você escolher; a plataforma não decide por você.',
                ],
                [
                    'rotulo' => 'Sem fé pública',
                    'peso' => 4,
                    'texto' => 'Base agregada privada, sem documento anexável. O CPF encontrado é indício: confirme-o na Receita antes de usá-lo como identificação.',
                ],
            ],
        ],
        // A ÚNICA fonte do catálogo que devolve endereço residencial a partir de um contato. É o
        // que a torna vendável e o que a torna sensível — as duas coisas pelo mesmo motivo.
        'titular_telefone' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'Telefone',
            'descricao' => 'Titular de um telefone, com CPF/CNPJ e o endereço cadastrado, para a '
                .'ponta solta que não leva a documento nenhum.',
            'especificidades' => [
                [
                    'rotulo' => 'Traz endereço',
                    'peso' => 4,
                    'texto' => 'Além do titular, devolve logradouro, número, bairro, município, UF e CEP do cadastro associado à linha.',
                ],
                [
                    'rotulo' => 'Indício',
                    'peso' => 4,
                    'texto' => 'A origem não informa desde quando a linha é do titular: número portado, reaproveitado ou cadastro antigo produzem o mesmo registro.',
                ],
                [
                    'rotulo' => 'Sem fé pública',
                    'peso' => 4,
                    'texto' => 'Base agregada privada, sem documento anexável. Serve para localizar e conferir; a citação exige a diligência de sempre.',
                ],
            ],
        ],
        // 🔴 A especificidade mais importante desta linha é a primeira, e ela é UMA MEDIÇÃO, não
        // uma ressalva de praxe: no smoke de 2026-08-27 um endereço pessoal conhecido devolveu
        // pessoa que não é a titular dele. Vender isso sem o aviso seria vender identificação.
        'titular_email' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'E-mail',
            'descricao' => 'Cadastros associados a um endereço de e-mail, com CPF/CNPJ, nascimento '
                .'e sexo de cada um.',
            'especificidades' => [
                [
                    'rotulo' => 'Indício fraco',
                    'peso' => 5,
                    'texto' => 'A origem não declara como o e-mail foi vinculado a cada cadastro. Endereço compartilhado, formulário preenchido por terceiro ou dado antigo geram o mesmo registro, em teste, um e-mail pessoal devolveu quem não era o titular.',
                ],
                [
                    'rotulo' => 'Pode ter vários',
                    'peso' => 4,
                    'texto' => 'A busca devolve todos os cadastros ligados ao endereço; nenhum deles é apontado como o titular.',
                ],
                [
                    'rotulo' => 'Sem fé pública',
                    'peso' => 4,
                    'texto' => 'Base agregada privada, sem documento anexável. Orienta a diligência; não identifica.',
                ],
            ],
        ],
        // Atestado da SSP-SP. A especificidade é obrigatória na vitrine: diferente de toda outra
        // fonte PF, esta NÃO parte do CPF — é emitida contra o documento de identidade, dado que
        // só o próprio titular fornece. Sem dizer isso no card, o usuário seleciona, não consegue
        // preencher e conclui que a fonte está quebrada.
        'antecedentes_sp' => [
            'tipos_pessoa' => ['PF'],
            'descricao' => 'Atestado de Antecedentes Criminais da Secretaria de Segurança Pública '
                .'de São Paulo.',
            'especificidades' => [[
                'rotulo' => 'Exige RG-SP ou CIN',
                'peso' => 3,
                'texto' => 'O atestado é emitido contra o documento de identidade, não contra o CPF: '
                    .'RG (número, dígito e data de expedição) emitido em São Paulo, ou a data de '
                    .'expedição da CIN, que vale em todo o país. RG de outro estado é recusado pela '
                    .'SSP-SP. Serve a casos em que a própria pessoa entrega os documentos '
                    .'(admissão, locação, cadastro de inquilino).',
            ]],
        ],
        // Ampliações PF de fontes já operacionais para CNPJ.
        'cnd_federal' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão conjunta da Receita Federal e da PGFN sobre tributos federais e dívida '
                .'ativa da União.',
        ],
        'cndt' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão negativa de débitos trabalhistas do TST: atesta ausência de execução '
                .'trabalhista em todo o país.',
        ],
        'certidao_stj' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão negativa de ações e processos no Superior Tribunal de Justiça.',
        ],
        // "Unificada" ≠ nacional. O PDF real do CJF (comprovante 25/07/2026) traz UMA folha por
        // região e veio com TRF1, TRF2, TRF4 e TRF5 — sem TRF3 (não respondeu naquela emissão) e
        // sem TRF6 em nenhuma emissão observada. `detalhes_certidao.tribunais` também só devolve
        // trf1..trf5 (docs/provedores/infosimples/README.md §5.1). Logo: Minas Gerais fica de fora e a
        // certidão pode sair PARCIAL. Sem isso no card, o usuário compra achando que cobre o país.
        'certidao_trf' => [
            'descricao' => 'Certidão de distribuição cível da Justiça Federal, emitida numa única chamada pelo '
                .'CJF, com uma folha por região.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'TRF1 a TRF5',
                'peso' => 3,
                // A lista completa (26 UFs + a que falta) vive em CertidaoTrfFonte::coberturaPorRegiao()
                // e abre em painel pesquisável no clique; este texto é o resumo do tooltip e do
                // resultado, onde não há modal.
                'modal' => 'trf',
                'texto' => 'Cobre as regiões 1 a 5 da Justiça Federal, 26 das 27 UFs. Minas Gerais '
                    .'(TRF6) fica de fora. Só processos CÍVEIS: o criminal federal é a certidão '
                    .'ao lado (é outra chamada na origem, por isso outro card). '
                    .'Região que não responder na hora da emissão sai de fora da certidão; as '
                    .'efetivamente consultadas constam no PDF.',
            ]],
        ],
        // Par da linha acima. Existe como card separado porque `tipo` é escalar na origem: cível e
        // criminal são duas chamadas pagas, e um toggle cobraria uma e entregaria uma.
        // Sem gêmea paga: nasceu no robô próprio do CJF (2026-09-28). Só CPF — o CJF recusa CNPJ.
        'certidao_trf_eleitoral' => [
            'descricao' => 'Certidão da Justiça Federal para fins eleitorais: atesta se há processos com '
                .'potencial de gerar inelegibilidade nas regiões 1 a 5, com uma folha por região.',
            'tipos_pessoa' => ['PF'],
            'especificidades' => [[
                'rotulo' => 'Só pessoa física',
                'peso' => 3,
                'modal' => 'trf',
                'texto' => 'É a certidão que o candidato junta ao registro de candidatura. O CJF só a '
                    .'emite para CPF. Cobre os TRFs 1 a 5, com Minas Gerais (TRF6) fora, como as '
                    .'certidões cível e criminal ao lado.',
            ]],
        ],
        'certidao_trf_criminal' => [
            'descricao' => 'Certidão de distribuição criminal da Justiça Federal, emitida numa única chamada '
                .'pelo CJF, com uma folha por região.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'TRF1 a TRF5',
                'peso' => 3,
                'modal' => 'trf',
                'texto' => 'Mesma cobertura da certidão cível: regiões 1 a 5 da Justiça Federal, 26 das '
                    .'27 UFs, com Minas Gerais (TRF6) fora. Traz só o CRIMINAL, a regularidade '
                    .'cível é a certidão ao lado, e comprar as duas são duas emissões. Vale para '
                    .'empresa também: PJ responde criminalmente por crime ambiental e pela Lei '
                    .'Anticorrupção.',
            ]],
        ],
        // CEAT é a fonte mais opaca do catálogo: quem responde é o TRT da SEDE, e o usuário não tem
        // como saber qual é o dele. Três pegadinhas em uma fonte só — o Piauí (TRT22) não emite,
        // São Paulo se divide por município entre TRT2 e TRT15, e TRT fora do ar na origem derruba
        // a UF inteira até voltar. O rótulo declara só a ausência PERMANENTE (26 de 27): o que está
        // fora do ar hoje é estado de runtime e vive no painel, que lê a config a cada render —
        // congelar esse número aqui envelheceria dentro do `config:cache`.
        'ceat_trt' => [
            // PF planejada: o CEAT aceita `cpf` nos TRTs com contrato colado (2026-08-22).
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Ações trabalhistas em andamento no TRT da sede do consultado, quem atesta débito é '
                .'a CNDT.',
            'especificidades' => [[
                'rotulo' => '26 de 27 UFs',
                'peso' => 3,
                // Lista completa (TRT por UF, os 46 municípios do TRT2 e o que está fora do ar
                // agora) em CeatTrtFonte::coberturaPorTrt(), aberta pelo painel do clique. Este
                // texto é o do tooltip e o do resultado pós-compra, onde não há painel.
                'modal' => 'ceat',
                'texto' => 'Quem responde é o TRT da SEDE do consultado: 26 das 27 UFs. O Piauí '
                    .'(TRT22) não emite CEAT. Em São Paulo a competência é por MUNICÍPIO, Grande '
                    .'São Paulo e Baixada Santista no TRT2, todo o interior no TRT15: , então sem '
                    .'o município no cadastro a consulta fica indisponível em vez de responder pela '
                    .'região errada. TRT fora do ar na origem também deixa a consulta indisponível, '
                    .'sem cobrança. A CEAT lista ações em andamento na região; para débito '
                    .'trabalhista no país inteiro, a certidão é a CNDT.',
            ]],
        ],
        // Irmã da `ceat_trt`, e a diferença NÃO é cosmética: são dois acervos do mesmo tribunal
        // (papel e PJe), e a certidão de um não fala do outro. O checklist de due diligence
        // paulista pede as duas linhas separadas.
        'ceat_trt_digital' => [
            // 🔴 Este campo é o SEGUNDO interruptor de PF, e ele não conversa com o primeiro: o
            // `.env` (`ADVOCACIA_FONTES_PF_LIBERADAS`) manda na EXECUÇÃO, este manda na VITRINE.
            // Com os dois divergindo a fonte executa CPF e não aparece no card de PF — foi o que
            // aconteceu por meia hora em 2026-09-09, entre o smoke e este ajuste.
            // ✅ PF PROVADA no mesmo dia: CPF do dono da conta, `200` R$ 0,24, certidão NEGATIVA
            // 193.576.842.641 emitida pelo TRT2, com o texto da origem dizendo "pessoa física
            // identificada" — a origem tratou como PF, não só aceitou o param.
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Ações trabalhistas ELETRÔNICAS (PJe) no TRT: o acervo que a CEAT de processos '
                .'físicos não enxerga.',
            'especificidades' => [
                [
                    // 2026-09-28: emitida direto no app de certidões do PJe de cada tribunal
                    // (`ceat_trt_digital_direta`) — antes eram só os 3 TRTs da revenda.
                    'rotulo' => '24 TRTs',
                    'peso' => 3,
                    'texto' => 'Todos os 24 tribunais do trabalho, nas 27 UFs, emitida direto no sistema de '
                        .'certidões do PJe do TRT da sede. Em São Paulo a competência é por MUNICÍPIO: '
                        .'Grande São Paulo e Baixada Santista no TRT2, o interior no TRT15. Se o tribunal '
                        .'não responder na hora, a consulta fica indisponível e não é cobrada.',
                ],
                [
                    'rotulo' => 'Grupo econômico',
                    'peso' => 3,
                    'texto' => 'A origem consulta pela RAIZ do CNPJ (8 primeiros caracteres), então o '
                        .'resultado cobre matriz e filiais juntas e não separa o estabelecimento: uma '
                        .'ação encontrada pode ser de outra unidade do mesmo grupo.',
                ],
            ],
        ],
        'certidao_mpt' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão negativa de feitos do Ministério Público do Trabalho, unificada nacional.',
        ],
        'certidao_mpf' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão negativa de feitos no Ministério Público Federal.',
        ],
        'improbidade' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Condenações por improbidade administrativa e inelegibilidade no cadastro nacional do '
                .'CNJ.',
        ],
        'ceis' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Empresas e pessoas inidôneas ou suspensas de licitar e contratar com a administração '
                .'pública.',
        ],
        'cnep' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Punições aplicadas a empresas pela Lei Anticorrupção (Lei 12.846/2013).',
        ],
        // CEPIM e leniência são PJ, CEAF é PF — por natureza da BASE, não por gate nosso:
        // impedimento e acordo recaem sobre entidade, expulsão recai sobre servidor.
        'cepim' => [
            'tipos_pessoa' => ['PJ'],
            'descricao' => 'Entidades privadas sem fins lucrativos impedidas de celebrar convênio, repasse ou '
                .'termo de parceria com a União.',
        ],
        'leniencia' => [
            'tipos_pessoa' => ['PJ'],
            'descricao' => 'Acordos de leniência firmados com a CGU. Não é sanção, mas é fato relevante de '
                .'integridade.',
        ],
        'garantia_safra' => [
            'tipos_pessoa' => ['PF'],
            'descricao' => 'Pagamentos do Garantia-Safra por CPF ou NIS, com mês de referência, município, UF e valor.',
        ],
        'ceaf' => [
            'tipos_pessoa' => ['PF'],
            'descricao' => 'Expulsões da administração federal: demissão, cassação de aposentadoria e '
                .'destituição de cargo em comissão.',
        ],
        'tce_sp_apenados' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Impedimentos do TCE-SP: complementa o TCU em licitação estadual e municipal '
                .'paulista.',
            'especificidades' => [[
                'rotulo' => 'Só impedimentos',
                'texto' => 'A consulta cobre os impedimentos de licitação, contrato, chamamento '
                    .'público e celebração de parceria. Impedimento de repasse é outra emissão do '
                    .'TCE-SP e não entra nesta consulta.',
            ]],
        ],
        'cgu_cnc' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão da CGU que consolida numa emissão ePAD, CGU-PJ, CEIS, CNEP e CEPIM.',
            'especificidades' => [[
                'rotulo' => 'Tem validade',
                'texto' => 'Diferente das consultas às bases avulsas, aqui a CGU emite uma certidão '
                    .'com código de controle e data de validade, anexável em habilitação e licitação.',
            ]],
        ],
        'cgu_cnc_agente_publico' => [
            // PF por CONTRATO da origem (`cgu/cnc-tipo2` só publica `cpf`), não por gate nosso.
            'tipos_pessoa' => ['PF'],
            'descricao' => 'Certidão da CGU para agentes públicos, consolidando ePAD, CGU-PAD e o '
                .'Banco de Sanções.',
            'especificidades' => [[
                'rotulo' => 'Somente CPF',
                'peso' => 3,
                'texto' => 'A certidão de agente público é emitida apenas para pessoa física; para '
                    .'empresas, use a Certidão Negativa Correcional de entes privados.',
            ]],
        ],
        'crf_fgts' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Para pessoa física, aplica-se ao empregador inscrito no FGTS.',
        ],

        // Novas fontes públicas prioritárias.
        'pgfn_devedores' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Se o CPF/CNPJ consta na Lista de Devedores da PGFN: dívida ativa da União e do '
                .'FGTS, com o valor devido.',
        ],
        'tcu_cnp' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão negativa de processo de contas no Tribunal de Contas da União.',
        ],
        'tcu_cni_inidoneo' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Relação de inidôneos do TCU (tipo de relação 1).',
        ],
        'tcu_cni_inabilitado' => [
            'tipos_pessoa' => ['PF'],
            'descricao' => 'Relação de inabilitados do TCU (tipo de relação 2).',
        ],
        'tcu_contas_irregulares' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão do TCU que diz se a pessoa ou empresa teve contas julgadas irregulares '
                .'pelo Tribunal, com o PDF oficial e código de controle.',
        ],
        'tcu_contas_irregulares_eleitoral' => [
            'tipos_pessoa' => ['PF'],
            'descricao' => 'Contas julgadas irregulares com implicação eleitoral: o recorte que o TCU envia à '
                .'Justiça Eleitoral, base da inelegibilidade. Só CPF.',
        ],
        'bcb_valores_receber' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Informa se existem valores; não revela saldo ou instituição.',
        ],
        'inpi_marcas_titular' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Consulta a primeira página e informa quando existem páginas adicionais.',
        ],
        'participacao_societaria' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Empresas em que o CPF/CNPJ consta como sócio, na base nacional da Receita '
                .'(dados abertos, competência mensal). Por CPF exige o nome completo: a Receita '
                .'publica o CPF do sócio mascarado, e o casamento é indício, não prova.',
        ],

        // Verticais São Paulo F7–F10 — fontes de veredito com scaffold gated.
        'mte_certidao_debitos' => [
            'descricao' => 'Certidão de débitos na fiscalização do trabalho (SIT/MTE), multas administrativas, '
                .'não as execuções da CNDT.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'requer_autenticacao' => true,
        ],
        'rfb_representacao_penal' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Representações da Receita Federal ao Ministério Público Federal por crime tributário ou '
                .'previdenciário: processo, data do envio, responsáveis e o crime apontado.',
            'especificidades' => [[
                'rotulo' => 'Desde 2018',
                'texto' => 'A Receita publica as representações enviadas desde 14/11/2018. Empresa é pesquisada pela raiz do CNPJ, com matriz e filiais.',
            ]],
        ],
        'sit_trabalho_escravo' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Cadastro de empregadores flagrados submetendo trabalhadores a condições análogas à '
                .'escravidão (a \\\'lista suja\\\').',
        ],
        'pref_sp_divida_ativa' => [
            'descricao' => 'Dívida ativa da Prefeitura de São Paulo pelo SQL do imóvel ou pela placa, a busca é '
                .'pelo bem.',
            'uf_escopo' => ['SP'],
            'tipos_pessoa' => [],
            'documentos_label' => 'Identificador',
            'motivo_manutencao' => 'Aguardando o fluxo de consulta por placa ou SQL do imóvel.',
            'especificidades' => [[
                'rotulo' => 'Só SP, placa ou SQL',
                'peso' => 3,
                'texto' => 'Dívida ativa do MUNICÍPIO de São Paulo, e a origem não busca por '
                    .'CPF/CNPJ: exige a placa do veículo ou o SQL do imóvel (a inscrição '
                    .'imobiliária paulistana). Débito municipal de outra cidade não entra.',
            ]],
        ],
        // As três abaixo são de ÓRGÃO paulista, e o nome do card não diz isso a quem não é do meio:
        // "CADIN" e "Dívida Ativa" existem em todo ente federado. Sem o chip, o usuário de outro
        // estado marca a consulta, paga e recebe nada-consta que não significa nada para ele.
        'pref_sp_cadin' => [
            'descricao' => 'Pendências no CADIN municipal de São Paulo, o cadastro de devedores da prefeitura.',
            'uf_escopo' => ['SP'],
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só município de SP',
                'peso' => 3,
                'texto' => 'CADIN do MUNICÍPIO de São Paulo: registra pendência com a Prefeitura '
                    .'paulistana (IPTU, ISS, multa municipal). Não cobre CADIN estadual, federal '
                    .'nem outra cidade, nada consta aqui não diz nada sobre débito em outro ente.',
            ]],
        ],
        'mp_sp_inquerito_civil' => [
            'descricao' => 'Inquéritos civis instaurados pelo Ministério Público do Estado de São Paulo.',
            'uf_escopo' => ['SP'],
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só o MP de SP',
                'peso' => 3,
                'texto' => 'Inquéritos civis do Ministério Público do ESTADO de São Paulo. Não '
                    .'alcança MP de outro estado, MP Federal (MPF) nem MP do Trabalho (MPT), que '
                    .'têm bases próprias.',
            ]],
        ],
        'pge_sp_divida_ativa' => [
            'descricao' => 'Consulta os débitos inscritos em dívida ativa estadual de SP. A certidão oponível é '
                .'a e-CRDA da PGE.',
            'uf_escopo' => ['SP'],
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só estado de SP',
                'peso' => 3,
                'texto' => 'Dívida ativa do ESTADO de São Paulo, inscrita na PGE-SP (ICMS, IPVA, '
                    .'multa estadual). Dívida ativa da União é a PGFN e a municipal é da '
                    .'prefeitura, cada uma tem consulta própria.',
            ]],
        ],
        'pge_sp_cndt' => [
            'descricao' => 'Certidão negativa de débitos inscritos em dívida ativa do Estado de São Paulo '
                .'(e-CRDA), com validade.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'requer_autenticacao' => true,
        ],
        'carf_processo' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Processos administrativos fiscais em julgamento no CARF, a instância recursal dos '
                .'autos de infração federais.',
        ],
        'comprot_processo' => [
            'descricao' => 'Andamento de processos administrativos no COMPROT, o protocolo do Ministério da '
                .'Fazenda.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'motivo_manutencao' => 'API pausada na origem; também aguarda o campo de período obrigatório.',
        ],
        'cade_processos' => [
            'descricao' => 'Processos e documentos administrativos do CADE (defesa da concorrência) no sistema '
                .'SEI.',
            'tipos_pessoa' => [],
            'documentos_label' => 'Nº do processo',
            'motivo_manutencao' => 'Aguardando fluxo por processo/termo e política de paginação.',
        ],
        'cvm_processo_administrativo' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Processos administrativos sancionadores e inquéritos da CVM.',
        ],
        'cnj_seeu_processos' => [
            'descricao' => 'Processos de execução penal na consulta pública do SEEU/CNJ.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'motivo_manutencao' => 'Aguardando decisão LGPD para dados de execução penal.',
            'especificidades' => [
                ['rotulo' => 'Acesso restrito', 'texto' => 'Consulta de execução penal sujeita a acesso e retenção restritos.'],
                [
                    'rotulo' => 'Só execução penal',
                    'peso' => 3,
                    'texto' => 'O SEEU é o sistema de EXECUÇÃO penal do CNJ: processos de '
                        .'cumprimento de pena. Ação penal em curso, processo cível e trabalhista '
                        .'ficam de fora, e a adesão ao SEEU varia por tribunal: ausência aqui não '
                        .'prova ausência de execução.',
                ],
            ],
        ],
        'ofac_sancoes' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Pesquisa nominal aproximada; uma ocorrência é correspondência potencial.',
            'especificidades' => [['rotulo' => 'Busca nominal', 'texto' => 'Busca nominal aproximada; resultado exige revisão humana.']],
        ],
        'onu_sancoes' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Pesquisa nominal na lista consolidada do Conselho de Segurança da ONU.',
            'especificidades' => [['rotulo' => 'Busca nominal', 'texto' => 'Busca nominal com search_score; resultado exige revisão humana.']],
        ],
        'ue_sancoes' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Pesquisa nominal na lista consolidada de sanções financeiras da União Europeia.',
            'especificidades' => [['rotulo' => 'Busca nominal', 'texto' => 'Busca nominal com score de semelhança; resultado exige revisão humana.']],
        ],
        'uk_sancoes' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Pesquisa nominal na lista de sanções do Reino Unido.',
            'especificidades' => [['rotulo' => 'Busca nominal', 'texto' => 'Busca nominal com score de semelhança; resultado exige revisão humana.']],
        ],
        'pep_cgu' => [
            'tipos_pessoa' => ['PF'],
            'descricao' => 'Cargos públicos na lista mensal de pessoas expostas politicamente da CGU.',
            'especificidades' => [[
                'rotulo' => 'CPF parcial e nome',
                'texto' => 'A CGU publica só parte do CPF: o achado é indício e deve ser confirmado com a pessoa. A lista não traz parentes nem colaboradores.',
            ]],
        ],
        'icij_offshore_leaks' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Pesquisa nominal na base Offshore Leaks; uma ocorrência é vínculo potencial.',
            'especificidades' => [['rotulo' => 'Busca nominal', 'texto' => 'Busca nominal sem score; ocorrência não confirma vínculo ou ilícito.']],
        ],

        // F7 — CCM possui classe de dado; PF permanece em manutenção até smoke dirigido.
        'pref_sp_ccm' => [
            'uf_escopo' => ['SP'],
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Ficha do Cadastro de Contribuintes Mobiliários da Prefeitura de São Paulo.',
            'especificidades' => [[
                'rotulo' => 'Só município de SP',
                'peso' => 3,
                'texto' => 'O CCM é a inscrição municipal de quem presta serviço na cidade de São '
                    .'Paulo. Empresa de outro município não tem CCM, tem a inscrição da prefeitura '
                    .'dela, que esta consulta não enxerga.',
            ]],
        ],
        'anvisa_empresa' => [
            'tipos_pessoa' => ['PJ'],
            'descricao' => 'Autorização de Funcionamento (AFE): para quais atividades reguladas o CNPJ está '
                .'autorizado.',
            'especificidades' => [[
                'rotulo' => 'Poucas empresas têm',
                'texto' => 'A maioria das empresas não precisa de AFE. O achado é o inverso: atuar '
                    .'em atividade regulada (farmácia, medicamento, cosmético, alimento) sem '
                    .'autorização ativa.',
            ]],
        ],
        'pm_sp_licenca_bombeiros' => [
            'tipos_pessoa' => ['PJ'],
            'descricao' => 'AVCB/CLCB do Corpo de Bombeiros no endereço do estabelecimento.',
            'especificidades' => [[
                'rotulo' => 'Pelo endereço',
                'peso' => 3,
                'texto' => 'A licença é do imóvel, não do CNPJ. O endereço vem da consulta '
                    .'cadastral, inclua o cadastro no mesmo lote. A exigência de AVCB depende da '
                    .'ocupação e da área, então a ausência de licença não é, por si, irregularidade.',
            ]],
        ],
        // Irmã pelo endereço DIGITADO do imóvel (07/12/2026): a de cima lê a sede do CNPJ.
        'avcb_imovel' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'AVCB/CLCB do Corpo de Bombeiros pelo endereço do imóvel.',
            'especificidades' => [[
                'rotulo' => 'Endereço do imóvel',
                'peso' => 3,
                'texto' => 'Informe logradouro, número e município do imóvel, em qualquer cidade do '
                    .'estado de São Paulo. A licença é do imóvel: a exigência de AVCB depende da '
                    .'ocupação e da área, então a ausência de licença não é, por si, irregularidade.',
            ]],
        ],
        'sivisa_sp' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Licença sanitária estadual de São Paulo (SIVISA): situação e validade da '
                .'licença do estabelecimento.',
            'especificidades' => [[
                'rotulo' => 'Só SP, por cidade',
                'peso' => 3,
                'texto' => 'A vigilância é estadual paulista e a consulta exige o município, que '
                    .'vem da consulta cadastral do mesmo lote. Alvo de outro estado não é '
                    .'consultado. Atinge muito mais empresas que a AFE da ANVISA: restaurante, '
                    .'mercado, farmácia, clínica e salão precisam de licença sanitária.',
            ]],
        ],
        'car_demonstrativo' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Demonstrativo do CAR: Reserva Legal, APP, área de uso restrito e '
                .'condição do cadastro ambiental do imóvel.',
            'especificidades' => [[
                'rotulo' => 'Exige nº do CAR',
                'peso' => 3,
                'texto' => 'A consulta ao CAR diz que o imóvel tem cadastro; o demonstrativo diz se '
                    .'a Reserva Legal está regular e quanto há de APP. Exige o número do CAR.',
            ]],
        ],
        'onr_mapa_registro' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Cartório de registro (CNS) e matrículas do imóvel rural, pelo número do CAR.',
            'especificidades' => [[
                'rotulo' => 'Exige nº do CAR',
                'peso' => 3,
                'texto' => 'Descobre em qual serventia o imóvel está registrado: o passo antes de '
                    .'pedir matrícula ou certidão de ônus. Exige o número do CAR.',
            ]],
        ],
        'pesquisa_previa_bens' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            // A busca é POR ESTADO, e isso não é detalhe: cada UF é um pedido e uma cobrança, e o
            // preço varia 16x entre estados. Dizer no chip evita o cliente descobrir no checkout.
            'documentos_label' => 'CPF/CNPJ + UF',
            'descricao' => 'Em quais matrículas o CPF/CNPJ do alvo aparece, varrendo os cartórios de '
                .'registro de imóveis do estado escolhido, urbano ou rural. É a busca inversa: '
                .'encontra o imóvel a partir da pessoa. Resultado é INDÍCIO de titularidade, diz que o documento consta '
                .'na matrícula, não a que título. Uma UF por pedido; alcança registros a partir de '
                .'01/01/1976 (antes é transcrição). '.\App\Support\RegistroImoveisApresentacao::PRAZO_PREVIA,
            'especificidades' => [
                [
                    // Rótulo sem número: a contagem sai do snapshot medido e a vitrine a injeta no
                    // botão — congelar aqui envelheceria a cada remedição, como nas duas fontes de
                    // documento acima.
                    'rotulo' => 'Cobertura por estado',
                    'peso' => 3,
                    'modal' => 'onr_previa',
                    'texto' => 'A prévia é POR ESTADO: você escolhe a UF e ela varre os cartórios '
                        .'integrados dali. O município do imóvel não entra no pedido, e a origem não '
                        .'publica quais serventias respondem por este serviço. Cada UF é um pedido e '
                        .'uma cobrança, e o emolumento varia 16x entre estados.',
                ],
                [
                    // Mesma razão das duas fontes de matrícula: o grupo dizia "propriedade rural"
                    // até 2026-08-26 e o alcance real da varredura nunca foi afirmado em lugar
                    // nenhum da vitrine.
                    'rotulo' => 'Urbano e rural',
                    'texto' => 'A varredura cobre o acervo do registro de imóveis da UF, sem separar '
                        .'urbano de rural: aparece a matrícula em que o CPF/CNPJ consta, seja '
                        .'apartamento, terreno ou fazenda.',
                ],
            ],
        ],
        'registradores_matricula' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            // O rótulo padrão diria "CPF e CNPJ", como se a busca fosse pelo documento da pessoa —
            // e ela não é: o que localiza a matrícula é cartório + município + UF + número. O
            // CPF/CNPJ do alvo só diz QUEM consulta. Aceitar os dois existe para a fonte não sumir
            // de carteira PF, não porque o documento enderece a consulta.
            // Não cabe inteiro na tarja do card (teto de 50% da largura) — "MATRÍCULA + CARTÓRIO DO
            // IM…" truncava e não dizia nada. O que identifica a consulta são os dois primeiros.
            'documentos_label' => 'Matrícula + cartório',
            'descricao' => 'Conteúdo da matrícula (proprietário, ônus, penhoras, área e cadeia de atos) em PDF '
                .'do cartório. Vale para imóvel urbano ou rural. '.\App\Support\RegistroImoveisApresentacao::PRAZO_VISUALIZACAO,
            // Ordem importa: o preço de repasse ("a partir de R$ 31,00") ocupa a esquerda do rodapé
            // e sobra UM chip. O primeiro é o que impede de comprar — sem o número da matrícula não
            // há consulta. O resto vai para o "+N" (tooltip) e para a tela do resultado.
            'especificidades' => [
                [
                    'rotulo' => 'Exige matrícula',
                    'peso' => 3,
                    // 🔴 Apontava para "ONR — Cartório e matrícula do imóvel" (o mapa por CAR) até
                    // 2026-08-26. Para imóvel URBANO o conselho era falso: aquela fonte só aceita
                    // número de CAR, que é cadastro RURAL — quem seguia o card não recebia nada.
                    // Quem não sabe a matrícula usa a Pesquisa Prévia, que parte do CPF/CNPJ.
                    'texto' => 'Exige número da matrícula, cartório (1 = 1º RI), município e UF, e '
                        .'o município é o do CARTÓRIO, não o do imóvel. Se você não tem a matrícula, '
                        .'a Pesquisa Prévia ("Pesquisa de matrículas por CPF/CNPJ") localiza as '
                        .'matrículas associadas ao documento na UF escolhida; sendo imóvel rural com CAR, o mapa do '
                        .'serviço de registro de imóveis aponta a serventia.',
                ],
                [
                    // Era "Não é certidão": negação solta, e ao lado do chip "2 etapas" (que
                    // prometia certidão) o card se contradizia. O carimbo do próprio cartório dá o
                    // rótulo afirmativo — a frase inteira continua no tooltip.
                    'rotulo' => 'Simples consulta',
                    'peso' => 3,
                    // Texto verificado no PDF real do pedido VM030132758 (2026-08-11): a tarja
                    // diagonal do cartório diz exatamente isso. Prometer valor de certidão aqui
                    // seria vender o que o documento nega na própria cara.
                    'texto' => 'O documento sai carimbado "PARA SIMPLES CONSULTA: NÃO VALE COMO '
                        .'CERTIDÃO". Serve para investigar e decidir; para escritura ou '
                        .'financiamento é preciso a certidão de inteiro teor.',
                ],
                [
                    'rotulo' => 'PDF digitalizado',
                    'texto' => 'A matrícula vem como imagem escaneada pelo cartório, do jeito que o '
                        .'livro foi registrado, leitura humana, sem campos pesquisáveis.',
                ],
                [
                    // A tarja do card diz o grupo, e o grupo dizia "Imóveis e propriedade rural"
                    // até 2026-08-26 — um cliente perguntou se a plataforma servia para imóvel
                    // urbano. O registro de imóveis é a MESMA serventia para os dois: o que muda é
                    // a matrícula, não o produto. Sem peso: o slot do rodapé é escasso e este chip
                    // desfaz um mal-entendido, não impede uma compra.
                    'rotulo' => 'Urbano e rural',
                    'texto' => 'Vale para imóvel urbano e rural: a matrícula é do registro de '
                        .'imóveis da comarca, seja apartamento, terreno ou fazenda.',
                ],
                [
                    // Rótulo sem número: a contagem sai do snapshot (CoberturaOnr) e a vitrine a
                    // injeta no botão. Número congelado aqui envelheceria a cada remedição.
                    'rotulo' => 'Cobertura parcial',
                    'peso' => 3,
                    'modal' => 'onr_matricula',
                    'texto' => 'Só sai onde o cartório está integrado ao a maior parte do país, '
                        .'não o país inteiro. E a visualização alcança MENOS municípios que a '
                        .'certidão de inteiro teor: há comarca que emite certidão e não oferece '
                        .'visualização. O município que vale é o do CARTÓRIO onde a matrícula está '
                        .'registrada, que pode não ser o do imóvel.',
                ],
            ],
        ],
        'registradores_certidao' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            // Mesma razão da irmã: o CPF/CNPJ do alvo diz QUEM consulta, não o que se busca.
            'documentos_label' => 'Matrícula + cartório',
            'descricao' => 'Certidão de inteiro teor com fé pública e assinatura do cartório: vale para '
                .'escritura e processo, de imóvel urbano ou rural.',
            'especificidades' => [
                [
                    'rotulo' => 'Tem fé pública',
                    'peso' => 3,
                    // É o que separa este produto da visualização, e é a razão de custar 3,3× mais.
                    // Verificado no PDF real do pedido P26080439871D (2026-08-12): vem assinado e
                    // conferível em assinador-web.onr.org.br.
                    'texto' => 'Documento oficial assinado digitalmente pelo cartório, conferível no '
                        .'validador do serviço de registro de imóveis. Ao contrário da visualização, vale como prova perante '
                        .'terceiros, cartórios e juízo.',
                ],
                [
                    'rotulo' => 'Sai em horas úteis',
                    'peso' => 3,
                    // Medido: pedido às 05h16, pronto às 11h34 do mesmo dia. Prometemos o que a
                    // tabela do portal promete, não o que medimos uma vez — uma medição não é SLA.
                    // 🔴 E o prazo é DO CARTÓRIO: a tabela de Taquaritinga (2026-08-13) publica
                    // 4 h úteis para o inteiro teor por matrícula e 5 dias úteis para outros tipos
                    // do MESMO cartório. Aqui, sem cartório escolhido, não existe número honesto —
                    // o real aparece na tela do pedido, ao lado do preço, antes de pagar.
                    'texto' => \App\Support\RegistroImoveisApresentacao::PRAZO_CERTIDAO.' Consulte o prazo indicado para a serventia na cotação. Você é avisado quando o documento sair.',
                ],
                [
                    'rotulo' => 'Exige matrícula',
                    'peso' => 3,
                    // 🔴 Apontava para "ONR — Cartório e matrícula do imóvel" (o mapa por CAR) até
                    // 2026-08-26. Para imóvel URBANO o conselho era falso: aquela fonte só aceita
                    // número de CAR, que é cadastro RURAL — quem seguia o card não recebia nada.
                    // Quem não sabe a matrícula usa a Pesquisa Prévia, que parte do CPF/CNPJ.
                    'texto' => 'Exige número da matrícula, cartório (1 = 1º RI), município e UF, e '
                        .'o município é o do CARTÓRIO, não o do imóvel. Se você não tem a matrícula, '
                        .'a Pesquisa Prévia ("Pesquisa de matrículas por CPF/CNPJ") localiza as '
                        .'matrículas associadas ao documento na UF escolhida; sendo imóvel rural com CAR, o mapa do '
                        .'serviço de registro de imóveis aponta a serventia.',
                ],
                [
                    'rotulo' => 'PDF digitalizado',
                    // Mesma limitação da irmã, medida no documento real: 4 páginas, 7 imagens.
                    'texto' => 'A certidão vem como imagem escaneada pelo cartório, do jeito que o '
                        .'livro foi registrado, leitura humana, sem campos pesquisáveis.',
                ],
                [
                    // A tarja do card diz o grupo, e o grupo dizia "Imóveis e propriedade rural"
                    // até 2026-08-26 — um cliente perguntou se a plataforma servia para imóvel
                    // urbano. O registro de imóveis é a MESMA serventia para os dois: o que muda é
                    // a matrícula, não o produto. Sem peso: o slot do rodapé é escasso e este chip
                    // desfaz um mal-entendido, não impede uma compra.
                    'rotulo' => 'Urbano e rural',
                    'texto' => 'Vale para imóvel urbano e rural: a matrícula é do registro de '
                        .'imóveis da comarca, seja apartamento, terreno ou fazenda.',
                ],
                [
                    'rotulo' => 'Cobertura parcial',
                    'peso' => 3,
                    'modal' => 'onr_certidao',
                    'texto' => 'Só sai onde o cartório está integrado ao a maior parte do país, '
                        .'não o país inteiro. A certidão de inteiro teor alcança MAIS municípios que '
                        .'a visualização da matrícula, e em parte do Norte e Nordeste é a única das '
                        .'duas que funciona. O município que vale é o do CARTÓRIO onde a matrícula '
                        .'está registrada, que pode não ser o do imóvel.',
                ],
            ],
        ],
        'spu_dados_imoveis' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Imóveis da União (terreno de marinha, aforamento, ocupação) vinculados '
                .'ao CPF/CNPJ.',
            'especificidades' => [[
                'rotulo' => 'Fora da matrícula',
                'texto' => 'Terreno de marinha e ocupação de área da União não constam do registro '
                    .'comum nem do CAR. Ocupar não é irregularidade, é vínculo patrimonial com '
                    .'foro e laudêmio.',
            ]],
        ],
        'spu_certidao_imoveis' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão da SPU sobre imóveis da União vinculados ao CPF/CNPJ, com '
                .'código de controle.',
            'especificidades' => [[
                'rotulo' => 'Tem validade',
                'texto' => 'Entrega certidão com código de controle e data de emissão: entra no '
                    .'controle de vencimento junto com as demais certidões.',
            ]],
        ],
        // A CERTIDÃO da Junta, irmã da ficha logo abaixo. Duas entradas para a mesma Junta não é
        // duplicação: a ficha é dado de tela (tem o histórico de atos) e esta é documento com
        // código de autenticidade conferível. O parecerista lê uma e ANEXA a outra.
        // A relação de atos arquivados: é por ela que se chega ao CONTRATO SOCIAL consolidado.
        // Exige NIRE (a origem recusa CNPJ com `606` BILLABLE), e o NIRE vem da certidão
        // simplificada ou da ficha — por isso o card fica ao lado delas.
        // O download em si. Card próprio, como o `sigef_detalhes_parcela`: a relação é a busca,
        // o documento é a compra — e cada um é uma chamada paga.
        'jucesp_documento' => [
            'uf_escopo' => ['SP'],
            'uf_escopo_bloqueia' => true,
            'tipos_pessoa' => ['PJ'],
            'descricao' => 'Inteiro teor de um ato arquivado na JUCESP: o contrato social consolidado e '
                .'suas alterações, em PDF.',
            'requer_autenticacao' => true,
            'especificidades' => [
                [
                    'rotulo' => 'Escolha na relação',
                    'peso' => 4,
                    'texto' => 'A entrada é o registro do ato, que sai da consulta "Documentos arquivados '
                        .'(JUCESP)". Sem ele a consulta fica indisponível e NÃO é cobrada, um ato por '
                        .'chamada, porque cada download é cobrado pela Junta.',
                ],
                [
                    'rotulo' => 'Vem digitalizado',
                    'peso' => 3,
                    'texto' => 'O acervo da Junta é imagem: o PDF vem escaneado, uma imagem por página '
                        .'(9 páginas no ato medido). É o documento oficial, mas o texto não é pesquisável.',
                ],
            ],
        ],
        'jucesp_documentos' => [
            'uf_escopo' => ['SP'],
            'uf_escopo_bloqueia' => true,
            'tipos_pessoa' => ['PJ'],
            'descricao' => 'Relação dos atos arquivados na Junta Comercial de SP: constituição, alterações '
                .'e consolidações do contrato social, com protocolo de cada um.',
            'requer_autenticacao' => true,
            'especificidades' => [
                [
                    'rotulo' => 'Precisa do NIRE',
                    'peso' => 4,
                    'texto' => 'A Junta endereça o arquivo da empresa pelo NIRE e recusa o CNPJ. Consulte '
                        .'antes a Certidão Simplificada (ou a Ficha completa) da JUCESP: ela devolve o '
                        .'número. Sem NIRE a consulta fica indisponível e NÃO é cobrada.',
                ],
                [
                    'rotulo' => 'É a relação',
                    'peso' => 3,
                    'texto' => 'Traz a lista dos atos com protocolo, sessão e descrição, não o documento. '
                        .'Empresa antiga passa de mil atos; o resultado mostra os mais recentes e informa '
                        .'o total. Baixar o inteiro teor de um ato é ação à parte, e paga.',
                ],
            ],
        ],
        'jucesp_simplificada' => [
            'uf_escopo' => ['SP'],
            'uf_escopo_bloqueia' => true,
            'tipos_pessoa' => ['PJ'],
            'descricao' => 'Certidão simplificada da Junta Comercial de SP: NIRE, tipo societário, capital, '
                .'objeto, sede, filiais e quadro societário, com código de autenticidade.',
            'requer_autenticacao' => true,
            'especificidades' => [
                [
                    'rotulo' => 'Certidão, não ficha',
                    'peso' => 4,
                    'texto' => 'Documento da Junta com código de autenticidade conferível: é o que se '
                        .'anexa a um parecer. A Ficha completa ao lado responde outra pergunta (o '
                        .'histórico de quem entrou e saiu do quadro societário) e não tem fé pública.',
                ],
                [
                    'rotulo' => 'Traz as filiais',
                    'peso' => 3,
                    'texto' => 'Declara NIRE e CNPJ de cada filial registrada. É o dado que diz se um '
                        .'"nada consta" municipal cobre o grupo ou só a matriz.',
                ],
            ],
        ],
        'jucesp_completa' => [
            'uf_escopo' => ['SP'],
            'uf_escopo_bloqueia' => true,
            'tipos_pessoa' => ['PJ'],
            'descricao' => 'Quadro societário atual da JUCESP mais o histórico de atos arquivados na Junta.',
            'requer_autenticacao' => true,
            'especificidades' => [
                [
                    'rotulo' => 'Histórico de atos',
                    'texto' => 'A ficha simples diz quem é sócio hoje; esta diz quem ERA e em que data '
                        .'saiu. Numa execução, a data da retirada do sócio é o que separa fraude à '
                        .'execução de saída regular.',
                ],
                [
                    // "Só SP" e não "Só empresa de SP": ao lado de `Certificado digital` (19 chars)
                    // os dois chips não cabiam no rodapé e apareciam os DOIS cortados. O nome do
                    // card já começa com JUCESP, e a frase inteira fica no tooltip.
                    'rotulo' => 'Só SP',
                    'peso' => 3,
                    'texto' => 'A JUCESP é a Junta Comercial de São Paulo: só arquiva ato de empresa '
                        .'registrada NESTE estado. Empresa de outra UF está na Junta do estado dela '
                        .'(JUCERJA, JUCEMG…), que esta consulta não alcança.',
                ],
            ],
        ],
        'jucesp_nire_socio' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Empresas paulistas em que o CPF/CNPJ consta como sócio ou '
                .'administrador, o caminho inverso da ficha.',
            'requer_autenticacao' => true,
            'especificidades' => [
                [
                    'rotulo' => 'Inclui inativas',
                    'texto' => 'A busca traz também as empresas já baixadas: participação que o alvo '
                        .'deixou é justamente o que interessa numa diligência de patrimônio.',
                ],
                [
                    // Mesmo rótulo da ficha completa: é a mesma restrição, e chip diferente para a
                    // mesma coisa faz o usuário procurar diferença que não existe.
                    'rotulo' => 'Só SP',
                    'peso' => 3,
                    'texto' => 'A busca inversa varre o registro da JUCESP, a Junta Comercial de São '
                        .'Paulo: devolve as empresas PAULISTAS do sócio. Participação em empresa '
                        .'registrada em outro estado não aparece: nada consta aqui não é ausência '
                        .'de patrimônio empresarial no país.',
                ],
            ],
        ],
        // ⚠️ `jucesp_ficha` SAIU do catálogo em 2026-07-30 (decisão do Felipe): a `jucesp_completa`
        // entrega tudo o que ela entrega MAIS o histórico de atos, pelo MESMO custo de origem
        // (R$ 0,26). Duas linhas quase iguais na vitrine faziam o cliente escolher às cegas.
        //
        // A CLASSE continua registrada e renderizável de propósito: resultado comprado antes desta
        // data tem bloco `jucesp_ficha` e precisa continuar aparecendo no detalhe (por isso ORDEM,
        // SIGLAS_DADOS e o braço do `match` no presenter ficaram), e o botão de emissão por NIRE lê
        // os dois blocos (`FichaJucespService::FONTES_ORIGEM`) — só que agora EMITE a completa.
        // Sumir do catálogo é sumir da VENDA, não do produto já vendido.
        // Demais fontes de dado e GOV.BR/A1: somente catálogo, sem classe executável.

        // F8 — fontes de dado do imóvel e fluxos cartoriais: somente catálogo.
        // Classe de dado escrita em 2026-07-27 a partir do contrato colado (sem chamada de
        // descoberta). Segue gated até o smoke fechar a grafia de `data_consulta`.
        'pref_sp_valor_referencia' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'CPF/CNPJ + imóvel',
            'descricao' => 'Valor Venal de Referência (base de cálculo do ITBI) de um imóvel de São Paulo.',
            'especificidades' => [['rotulo' => 'Exige SQL', 'peso' => 3, 'texto' => 'Exige o SQL do imóvel (11 dígitos); não atesta regularidade.']],
        ],
        // Certidão de IPTU do imóvel, robôs próprios por prefeitura (28/11/2026). A cidade é
        // escolhida numa lista fechada com só as abertas (`CndImovelMunicipalFonte::opcoesPrefeitura`).
        'cnd_imovel_municipal' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'CPF/CNPJ + imóvel',
            'descricao' => 'Certidão de débitos de IPTU do imóvel, emitida pela prefeitura pela inscrição imobiliária.',
            'especificidades' => [['rotulo' => 'Exige inscrição', 'peso' => 3, 'texto' => 'Exige a inscrição imobiliária do carnê do IPTU; as cidades atendidas estão na lista do campo.']],
        ],
        // Irmã SEM fé pública da linha acima (07/12/2026): o que está em aberto, sem documento.
        'situacao_fiscal_imovel' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'CPF/CNPJ + imóvel',
            'descricao' => 'IPTU do ano em aberto e débitos em dívida ativa do imóvel, pela inscrição imobiliária.',
            'especificidades' => [['rotulo' => 'Não é certidão', 'peso' => 3, 'texto' => 'Mostra o que está em aberto na prefeitura, sem número, validade ou fé pública. Para o documento, use a certidão de débitos do imóvel. Exige a inscrição do carnê do IPTU; as cidades atendidas estão na lista do campo.']],
        ],

        // F9 — dados societários da JUCESP: somente catálogo até confirmar contrato/login.

        // Ambiental.
        'ambiental_documento' => ['tipos_pessoa' => ['PF', 'PJ'], 'descricao' => 'Embargos e autos de infração nas bases abertas do Ibama e do ICMBio.'],
        'ibama_embargos' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão de nada consta de embargos ambientais aplicados pelo IBAMA.',
        ],
        'ibama_debitos' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão de débitos com o IBAMA, multas ambientais registradas no Sicafi.',
        ],
        'ibama_regularidade' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certificado do Cadastro Técnico Federal, exigido de quem exerce atividade '
                .'potencialmente poluidora.',
        ],
        'ibama_autuacoes' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Consulta um ano por chamada e retorna a primeira página.',
        ],
        // ⚠️ A CETESB é o órgão ambiental PAULISTA — o resto do catálogo ambiental é federal
        // (IBAMA, CAR). Deixar isso implícito faria a fonte parecer cobertura nacional.
        // PF entra como PLANEJADA: o formulário aceitou 11 dígitos sem reclamar, mas CPF fictício
        // devolvendo "nenhuma ocorrência" não prova que a base indexa pessoa física. Sem um CPF
        // real COM processo, o card aparece para PF marcado em manutenção em vez de sumir — e o
        // gate real continua sendo `aceitaPessoa()` na classe.
        // Município FORA da cobertura do provedor, atendido no sistema da própria prefeitura. Os
        // dois chips existem porque decidem a compra: quem não vê a lista de municípios acha que é
        // a CND municipal genérica e compra para uma cidade que esta fonte não atende.
        'cnd_municipal_direta' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão de débitos municipais emitida direto no sistema da prefeitura, para '
                .'municípios fora da cobertura do provedor. Sai o PDF oficial, com número de controle, '
                .'chave de autenticidade e QR de validação.',
            'especificidades' => [
                [
                    // Teto de 20 caracteres no chip: a lista completa vive no `texto`.
                    // 🔴 O `modal` é o que faz o chip virar BOTÃO e abrir a lista. Sem ele o card
                    // dizia "os municípios listados no card" e não listava nenhum — o nome da
                    // única cidade atendida não aparecia em `/app/consultas` nem em `/apis`, e
                    // quem buscava por ela no catálogo não achava a fonte. O rótulo renderizado
                    // passa a ser a contagem VIVA (`_catalogo-fontes`, `$coberturaModais`).
                    'rotulo' => 'Poucos municípios',
                    'modal' => 'cnd_municipal_direta',
                    'peso' => 3,
                    'texto' => 'Atende apenas os municípios listados no card. Para as demais cidades, a '
                        .'consulta é a CND Municipal comum, e se a cidade não estiver em nenhuma das '
                        .'duas, não há caminho automático hoje.',
                ],
                [
                    'rotulo' => 'Precisa do município',
                    'texto' => 'A cidade vem do cadastro do consultado. Sem município na ficha a consulta '
                        .'não roda, e não cobra.',
                ],
            ],
        ],

        'cetesb_licenciamento' => [
            // Só PJ na vitrine. Desde 24/11/2026 a origem é o e-CETESB, que TEM filtro por CPF,
            // mas ainda não houve um CPF real com solicitação para provar o positivo; até lá PF
            // fica fora (gate `cetesb_licenciamento_pf`), sem chip de "CPF indisponível no momento".
            'tipos_pessoa' => ['PJ'],
            // O recorte ABRE a frase: o card corta a descrição em duas linhas.
            'descricao' => 'Desde março de 2023: solicitações de licenciamento ambiental do CNPJ no '
                .'e-CETESB, com objeto, situação, validade e agência.',
            'uf_escopo' => ['SP'],
            'especificidades' => [
                [
                    // Condição da reabertura (Felipe, 24/11/2026): a base pública do e-CETESB começa
                    // em 07/03/2023 e o acervo do sistema antigo não está nela. Teto de 20 chars.
                    'rotulo' => 'Só desde 03/2023',
                    'peso' => 3,
                    'nivel' => 'atencao',
                    'texto' => 'A consulta cobre as solicitações registradas no e-CETESB, o sistema de '
                        .'licenciamento da CETESB, desde março de 2023. Licenças e processos anteriores a '
                        .'essa data, do sistema antigo, não aparecem. Nada consta aqui não prova que a '
                        .'empresa nunca teve licença ambiental em São Paulo.',
                    'leitura' => 'Solicitações do e-CETESB desde março de 2023; o acervo anterior não entra.',
                ],
                [
                    // Teto de 20 caracteres no rodapé do card (testado): acima disso vira reticências,
                    // e um chip cortado informa menos que nenhum. O resto da frase vive no `texto`.
                    'rotulo' => 'SP · não é certidão',
                    'peso' => 3,
                    'texto' => 'A CETESB é o órgão ambiental do estado de São Paulo: a consulta cobre '
                        .'solicitações de empreendimentos em SP, inclusive de empresa de outra UF. É o '
                        .'espelho da consulta pública de solicitações, não uma certidão, e não atesta '
                        .'regularidade ambiental. O ambiental federal (IBAMA e CAR) são outras consultas '
                        .'do catálogo.',
                ],
            ],
        ],

        // ⚠️ IRMÃ da de cima, e a diferença é a CHAVE DE BUSCA, não o assunto: o licenciamento
        // entra por CNPJ; este cadastro NÃO TEM documento nenhum — a origem publica razão social e
        // endereço, e nada mais. Por isso PF entra sem gate (não há índice de documento a
        // proteger) e por isso o chip precisa dizer que o casamento é por nome: quem lê "3 áreas"
        // sem essa ressalva atribui passivo ambiental a um homônimo.
        // IE pelo CCC (SVRS) — as 27 UFs numa tela só. Janela fechada (`fontes_janela_admin`):
        // depende de sessão gov.br humana no rpa-1. docs/provedores/sefaz-rs/sintegra.md.
        'ccc_ie' => [
            'tipos_pessoa' => ['PJ'],
            'descricao' => 'Inscrição estadual, situação e DF-e habilitados no Cadastro Centralizado de '
                .'Contribuintes (CCC), pela UF da sede. Cobre as 27 UFs.',
        ],
        'cetesb_areas_contaminadas' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Áreas contaminadas e reabilitadas cadastradas pela CETESB, com classificação, '
                .'contaminante, meios impactados e endereço. A busca é por NOME, o cadastro não registra '
                .'CNPJ nem CPF.',
            'uf_escopo' => ['SP'],
            'especificidades' => [[
                // Teto de 20 caracteres no rodapé do card (testado): acima disso vira reticências.
                'rotulo' => 'SP · busca por nome',
                'peso' => 3,
                'texto' => 'O cadastro de áreas contaminadas da CETESB (publicado no DataGEO, a base '
                    .'de dados espaciais do estado) identifica a área por razão social e endereço, '
                    .'sem CNPJ nem CPF. O resultado é INDÍCIO: casa por nome, pode trazer homônimo e '
                    .'não é certidão: confira endereço e município antes de atribuir a área ao '
                    .'consultado. Cobre apenas o estado de São Paulo, e não atesta ausência de '
                    .'passivo ambiental.',
            ]],
        ],
        'geosampa_melhoramento_viario' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Leis de melhoramento viário vigentes que incidem sobre o lote, pela base '
                .'cartográfica da Prefeitura de São Paulo. Consulta pelo SQL do imóvel, é o dado '
                .'municipal, não a certidão.',
            'uf_escopo' => ['SP'],
            'especificidades' => [[
                // Teto de 20 caracteres no rodapé do card (testado): acima disso vira reticências.
                'rotulo' => 'Dado, não certidão',
                'peso' => 4,
                'texto' => 'A Prefeitura de São Paulo publica o mapa de melhoramentos viários como '
                    .'dado aberto E emite a Certidão de Melhoramento Viário no balcão, só a segunda '
                    .'tem fé pública. Esta consulta responde se o lote é atingido, segundo a base '
                    .'cartográfica do Município, e serve para triagem e parecer; ela NÃO substitui a '
                    .'certidão onde o documento for exigido. Cobre apenas o município de São Paulo, '
                    .'e o imóvel é identificado pelo SQL (o Código de Contribuinte do IPTU).',
            ]],
        ],
        'geosampa_tombamento' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'O imóvel é tombado, ou vizinho de um tombado? Consulta CONPRESP (municipal), '
                .'CONDEPHAAT (estadual) e IPHAN (federal) de uma vez, pelo SQL, é o dado municipal, '
                .'não a certidão.',
            'uf_escopo' => ['SP'],
            'especificidades' => [[
                // Teto de 20 caracteres no rodapé do card (testado): acima disso vira reticências.
                'rotulo' => 'Dado, não certidão',
                'peso' => 4,
                'texto' => 'Responde as três esferas numa consulta só: se o imóvel É tombado e se está '
                    .'em ÁREA ENVOLTÓRIA de um bem tombado, que são coisas diferentes (a envoltória '
                    .'restringe altura, fachada e publicidade; o tombamento protege o próprio imóvel). '
                    .'A Prefeitura publica o mapa como dado aberto E emite a Certidão de Incidência de '
                    .'Legislação de Patrimônio Cultural no balcão: esta consulta serve para triagem e '
                    .'parecer, e NÃO substitui a certidão. Cobre apenas o município de São Paulo, o '
                    .'recorte do CONDEPHAAT aqui é o paulistano, não o estado inteiro.',
            ]],
        ],
        'geosampa_areas_contaminadas' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'O IMÓVEL tem passivo ambiental? Áreas contaminadas da SVMA e processos '
                .'SIGAC que incidem sobre o lote, pelo SQL. Responde sobre o bem, não sobre o nome do '
                .'proprietário.',
            'uf_escopo' => ['SP'],
            'especificidades' => [[
                // Teto de 20 caracteres no rodapé do card (testado): acima disso vira reticências.
                'rotulo' => 'Por imóvel, não nome',
                'peso' => 3,
                'texto' => 'Irmã espacial da consulta de Áreas Contaminadas da CETESB: aquela casa por '
                    .'RAZÃO SOCIAL no cadastro estadual e devolve indício; esta responde sobre o LOTE. '
                    .'Numa compra e venda é esta que decide, porque a responsabilidade por área '
                    .'contaminada acompanha o IMÓVEL, não quem o vendeu. Separa processo SIGAC ativo '
                    .'de encerrado, e "atividade potencial" é suspeita, não contaminação confirmada. '
                    .'Cobre o município de São Paulo e não substitui manifestação da CETESB nem laudo.',
            ]],
        ],
        'geosampa_geotecnico' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'O terreno tem restrição geotécnica? Solo mole e área de risco geológico '
                .'(escorregamento, solapamento) que incidem sobre o lote, mais a unidade geotécnica e '
                .'a aptidão à urbanização.',
            'uf_escopo' => ['SP'],
            'especificidades' => [[
                // Teto de 20 caracteres no rodapé do card (testado): acima disso vira reticências.
                'rotulo' => 'Dado, não laudo',
                'peso' => 3,
                'texto' => 'A unidade geotécnica é CARACTERIZAÇÃO do terreno (litologia, relevo, '
                    .'aptidão), não restrição, todo lote coberto tem uma. Restrição são solo mole e '
                    .'área de risco geológico, esta com grau na escala R1 a R4; área encerrada ou em '
                    .'monitoramento entra no histórico e não conta como risco de hoje. ⚠️ A carta '
                    .'geotécnica NÃO cobre todo o município: para terreno sem cobertura a ausência de '
                    .'unidade não atesta ausência de restrição. Não substitui laudo nem parecer da '
                    .'área técnica.',
            ]],
        ],
        'geosampa_desapropriacao' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Há decreto de utilidade pública ou planta expropriatória sobre o lote? '
                .'Acervo de desapropriação do Município (DUP/DIS, expropriatória e indireta), pelo SQL '
                .', com o número do decreto e a vigência.',
            'uf_escopo' => ['SP'],
            'especificidades' => [[
                // Teto de 20 caracteres no rodapé do card (testado): acima disso vira reticências.
                'rotulo' => 'Vigência importa',
                'peso' => 4,
                'texto' => 'O acervo guarda plantas desde 1917, e a origem NÃO publica quando o '
                    .'decreto caduca, a resposta aplica o prazo legal de 5 anos (art. 10 do DL '
                    .'3.365/41) sobre o ano do dispositivo, e diz que a conclusão vem da lei, não da '
                    .'origem. Registro fora do prazo vai para o histórico (pode ter sido renovado); '
                    .'registro sem ano utilizável conta como potencial, com o decreto para '
                    .'conferência. Cobre o município de São Paulo e NÃO substitui a Certidão de '
                    .'Desapropriação da Prefeitura.',
            ]],
        ],
        'geosampa_metro_cptm' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'O lote está em área de influência do Metrô/CPTM, ou sobre traçado de linha '
                .'projetada? Triagem instantânea pela base do Município, com o nome da linha.',
            'uf_escopo' => ['SP'],
            'especificidades' => [[
                // Teto de 20 caracteres no rodapé do card (testado): acima disso vira reticências.
                'rotulo' => 'Triagem, não ofício',
                'peso' => 4,
                'texto' => 'A consulta OFICIAL de desapropriação por obra de Metrô ou CPTM é feita às '
                    .'companhias, por requerimento com protocolo (portal GOV.BR e portal da CPTM), e '
                    .'leva dias. Esta consulta é a TRIAGEM que diz se vale abrir o requerimento: usa '
                    .'a área de influência e o traçado projetado que a Prefeitura publica, separa '
                    .'"faixa de influência" (já existe) de "linha projetada" (onde a desapropriação '
                    .'ainda vai acontecer) e nomeia a linha. NÃO substitui a resposta das companhias.',
            ]],
        ],

        // 🔴 A mais grave da família, e a planilha do cliente nem pede: notificado por função
        // social entra em IPTU progressivo e pode ser desapropriado em títulos da dívida pública.
        'geosampa_imovel_notificado' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'O imóvel foi notificado por descumprir a função social da propriedade '
                .'(PEUC)? Notificação vira IPTU progressivo e pode terminar em desapropriação, e '
                .'acompanha o bem.',
            'uf_escopo' => ['SP'],
            'especificidades' => [[
                // Teto de 20 caracteres no rodapé do card (testado).
                'rotulo' => 'Risco que se herda',
                'peso' => 5,
                'texto' => 'Notificado por PEUC (Parcelamento, Edificação ou Utilização '
                    .'Compulsórios), o proprietário tem prazo para dar uso ao imóvel; descumprido, '
                    .'entra IPTU progressivo no tempo: a alíquota sobe a cada ano até o teto legal '
                    .', e, esgotado o prazo, o Município pode desapropriar pagando em títulos da '
                    .'dívida pública. A obrigação acompanha o imóvel: quem compra assume. A consulta '
                    .'traz a tipologia, a situação e se o IPTU progressivo JÁ está aplicado. É o '
                    .'dado municipal, não a certidão, e cobre só o município de São Paulo.',
            ]],
        ],
        'geosampa_tca' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Há Termo de Compromisso Ambiental sobre o lote? Obrigação de plantio ou '
                .'preservação assumida perante a SVMA, em aberto, ela acompanha o imóvel.',
            'uf_escopo' => ['SP'],
            'especificidades' => [[
                'rotulo' => 'Dado, não certidão',
                'peso' => 4,
                'texto' => 'Para suprimir vegetação, a SVMA exige termo em que o interessado se '
                    .'compromete a plantar, transplantar, preservar ou entregar mudas ao viveiro. '
                    .'A consulta diz quantos TCA incidem, o que foi pactuado e: o que decide, se '
                    .'já há certificado de recebimento DEFINITIVO publicado: sem ele, a obrigação '
                    .'pode estar viva e passa para quem compra. É o dado municipal e não substitui '
                    .'certidão da SVMA. Cobre só o município de São Paulo.',
            ]],
        ],
        'geosampa_vegetacao_significativa' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'O lote está mapeado como de vegetação significativa? A supressão fica '
                .'condicionada a autorização da SVMA, com compensação, muda custo e prazo de obra.',
            'uf_escopo' => ['SP'],
            'especificidades' => [[
                'rotulo' => 'É levantamento',
                'peso' => 4,
                'texto' => 'O mapeamento vem de levantamentos de épocas diferentes (a linha diz de '
                    .'qual e de quando), não de vistoria atual: um registro de 1988 sobre lote hoje '
                    .'edificado é contexto, não retrato. E o inverso vale igual: ausência no mapa '
                    .'não autoriza supressão nem dispensa a análise da SVMA. É o dado municipal, '
                    .'não a certidão, e cobre só o município de São Paulo.',
            ]],
        ],

        // A certidão da OBRA. Fecha o checklist do imóvel urbano com um documento de fé pública —
        // as seis fontes GeoSampa acima são dado cartográfico, esta é certidão da Receita Federal.
        'cnd_obra' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'A obra tem débito previdenciário? Certidão de Regularidade Fiscal de Obra '
                .'emitida na Receita pelo número do CNO: a dívida da obra acompanha o imóvel e cai '
                .'no colo de quem compra.',
            'especificidades' => [[
                // Teto de 20 caracteres no rodapé do card (testado): acima disso vira reticências.
                'rotulo' => 'Exige o nº do CNO',
                'peso' => 5,
                'texto' => 'A entrada é o CNO (Cadastro Nacional de Obras) e, opcionalmente, a '
                    .'aferição, e nós NÃO os derivamos: não saem do SQL do IPTU, da matrícula nem '
                    .'do CNPJ do incorporador. Quem os tem é o responsável pela obra, como o número '
                    .'do IPTU no portal da Prefeitura. O documento é a certidão oficial da Receita, '
                    .'com código de autenticidade, e cobre obras a partir de 01/06/2021 na consulta '
                    .'de 2ª via. Sem o CNO a consulta fica indisponível, e não é cobrada.',
            ]],
        ],

        // ⚠️ O SIAM é o sistema ambiental de MINAS — o federal (IBAMA, CAR) é outro conjunto, e a
        // CETESB é o vizinho paulista. PF entra SEM gate: o formulário da origem valida CPF num
        // ramo próprio (`validaCPF`), e não há chamada paga a proteger.
        'siam_processos' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Processos ambientais de Minas Gerais (SEMAD, FEAM, IEF e IGAM) em que o '
                .'documento aparece como empreendedor ou como empreendimento.',
            'uf_escopo' => ['MG'],
            'especificidades' => [[
                // Teto de 20 caracteres no rodapé do card (testado): acima disso vira reticências,
                // e um chip cortado informa menos que nenhum. O resto da frase vive no `texto`.
                'rotulo' => 'MG · não é certidão',
                'peso' => 3,
                'texto' => 'O SIAM é o sistema ambiental do estado de Minas Gerais: a consulta cobre '
                    .'empreendimentos situados em MG, inclusive de empresa de outra UF. É o espelho '
                    .'da consulta pública de processos, não tem código de autenticidade e não '
                    .'atesta regularidade ambiental. A Certidão de Regularidade Florestal do IEF e o '
                    .'ambiental federal (IBAMA, CAR) são outras consultas.',
            ]],
        ],

        // Imóveis/rural: algumas fontes começam pela pessoa; outras pelo identificador do bem.
        // sigef_parcelas: tem classe própria (SigefParcelasFonte) — metadata de auth só p/ a UI.
        'sigef_parcelas' => [
            'descricao' => 'Parcelas rurais georreferenciadas e certificadas pelo INCRA em nome do titular, com '
                .'área e município.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'requer_autenticacao' => true,
        ],
        // Direct Data — 2º provedor. Fonte de DESCOBERTA (base revendida, sem comprovante):
        // acha a participação, não prova. A prova é a ficha da junta comercial.
        'vinculos_societarios' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Empresas em que o alvo é ou foi sócio, com cargo e datas de entrada e saída.',
            'especificidades' => [['rotulo' => 'Indício', 'texto' => 'Base agregada, sem documento oficial, a prova da participação é a ficha da junta comercial.']],
        ],
        // Direct Data — mesma natureza da linha acima: DESCOBRE a placa, não prova a propriedade.
        // As duas especificidades não são acabamento. A primeira é a razão de o bem nascer em
        // `Bem::VINCULO_INDETERMINADO` (a base não separa dono atual de ex-dono nem data a
        // aquisição); a segunda é a datação, porque a base é anual e quem compra precisa saber que
        // carro transferido mês passado pode não estar aí. Sem as duas, seis placas na tela passam
        // por RENAJUD.
        'historico_veicular' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Veículos relacionados ao CPF/CNPJ em âmbito nacional, com placa, chassi, '
                .'marca/modelo e município.',
            // Fora de venda em 2026-09-02 (decisão do Felipe), junto com `obito_parentescos`. As
            // duas são Direct Data: o provedor não devolve preço na resposta, então o custo delas
            // não é MEDIDO como o das InfoSimples — vem do contrato, digitado à mão. Sem número
            // verificável não dá para pôr no repasse do plano ao custo, e vender com margem ao
            // lado de 73 fontes que passaram a ser repasse é a incoerência que estamos apagando.
            // Sai da manutenção quando o custo for confirmado na fatura.
            'motivo_manutencao' => 'Fora de venda enquanto revisamos o custo do provedor.',
            'especificidades' => [
                ['rotulo' => 'Indício', 'texto' => 'A base liga o veículo ao documento, mas não informa a data de aquisição nem separa proprietário atual de ex-proprietário.'],
                ['rotulo' => 'Base anual', 'texto' => 'Retrato por ano de competência: veículo adquirido ou transferido há pouco pode não constar.'],
            ],
        ],
        // O par da linha acima, e o motivo de ela poder ser vendida sem enganar: entra pela PLACA
        // que a descoberta devolveu e diz de quem o veículo é HOJE. Medido em 2026-08-27: os três
        // carros que a base anual ligou a um CPF real estavam, os três, em nome de terceiros.
        'confirmacao_veicular' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'Placa do veículo',
            'descricao' => 'Proprietário atual do veículo pela placa, com situação, restrições e a '
                .'data do último Certificado de Registro (CRV).',
            'especificidades' => [
                ['rotulo' => 'Dono de hoje', 'texto' => 'Diferente da busca por CPF, esta consulta parte da placa e nomeia quem consta como proprietário no registro atual.'],
                ['rotulo' => 'Data é teto', 'texto' => 'A emissão do último CRV indica desde quando, no máximo, o dono atual detém o veículo, o CRV também é reemitido em segunda via e mudança de município, então é indício de transferência, não prova.'],
                ['rotulo' => 'Sem fé pública', 'texto' => 'A origem é agregador privado e não emite documento anexável. Prova de titularidade é o prontuário do Detran.'],
            ],
        ],
        // Aprofundamento da parcela: entra pelo `parcela_codigo` que a `sigef_parcelas` devolve,
        // nunca digitado. Traz município+UF+cartório (que a descoberta NÃO tem) e a situação do
        // registro — é o gate honesto antes de gastar emolumento de matrícula.
        'sigef_detalhes_parcela' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'requer_autenticacao' => true,
            'documentos_label' => 'Código da parcela (SIGEF)',
            'descricao' => 'Cartório, município e situação do registro de uma parcela certificada.',
        ],
        // Vertical rural — classes escritas em 2026-07-28 a partir da doc PÚBLICA da InfoSimples.
        // Seguem gated até o smoke com identificador real de cada uma.
        'mapa_propriedade' => ['tipos_pessoa' => ['PF', 'PJ'], 'documentos_label' => 'CPF/CNPJ + CAR', 'descricao' => 'Cruza o polígono do CAR com embargos, autuações, parcelas do SIGEF com matrícula, áreas protegidas, assentamentos, quilombolas, desmatamento, autorizações de supressão e outros CARs.'],
        'car_imovel' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'CPF/CNPJ + CAR',
            'descricao' => 'Dados e polígono do imóvel no Cadastro Ambiental Rural.',
            'especificidades' => [['rotulo' => 'Só cadastro', 'texto' => 'O status é do cadastro ambiental, não da regularidade do titular.']],
        ],
        'cafir_imovel' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'CPF/CNPJ + CIB',
            'descricao' => 'Ficha do imóvel rural no CAFIR da Receita Federal, incluindo titular e área.',
        ],
        'cib_imovel' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'Cidade + inscrição do IPTU ou CIB',
            'descricao' => 'Cadastro do imóvel no Cadastro Imobiliário Brasileiro (CIB): situação, áreas, tipo e endereço. Não mostra o dono.',
            'especificidades' => [['rotulo' => 'Sem dono', 'texto' => 'O CIB não mostra o dono. Para saber quem é o dono, peça a matrícula.']],
        ],
        'nirf_imovel' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'CPF/CNPJ + NIRF',
            'descricao' => 'Certidão de regularidade fiscal do imóvel rural, com validade e comprovante.',
        ],
        'sncr_ccir' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'documentos_label' => 'CPF/CNPJ + imóvel',
            'descricao' => 'Certificado de Cadastro de Imóvel Rural (CCIR) do INCRA.',
            'especificidades' => [['rotulo' => 'Exige CIB', 'peso' => 3, 'texto' => 'Exige o código do imóvel no SNCR, a UF e o município da sede.']],
        ],

        // Consulta processual por parte.
        // Relação processual por tribunal: o card diz a SIGLA, e a sigla não diz a abrangência para
        // quem não é do meio. Cada uma cobre um recorte — de região, de instância ou de acervo — e
        // "nada consta" num recorte não é ausência de processo.
        'tse_processos' => [
            'descricao' => 'Processos eleitorais no PJe do Tribunal Superior Eleitoral em que o CPF/CNPJ figura '
                .'como parte.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só o TSE, eleitoral',
                'peso' => 3,
                'texto' => 'Processos eleitorais no PJe do Tribunal Superior Eleitoral: a instância '
                    .'superior. Não cobre os TREs (a Justiça Eleitoral de cada estado) nem a Justiça '
                    .'comum: causa eleitoral que não subiu ao TSE não aparece.',
            ]],
        ],
        'trf2_processos' => [
            'descricao' => 'Processos no eproc da Justiça Federal da 2ª Região (RJ e ES) em que o CPF/CNPJ '
                .'figura como parte.',
            'uf_escopo' => ['RJ', 'ES'],
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só RJ e ES, eproc',
                'peso' => 3,
                'texto' => 'Justiça Federal da 2ª Região: Rio de Janeiro e Espírito Santo: , e '
                    .'apenas o acervo do eproc, o sistema eletrônico atual. Processo antigo, que '
                    .'ficou no Apolo, não entra nesta consulta.',
            ]],
        ],
        'trf5_processos' => [
            'descricao' => 'Processos na Justiça Federal da 5ª Região (AL, CE, PB, PE, RN e SE) em que o '
                .'CPF/CNPJ figura como parte.',
            'uf_escopo' => ['AL', 'CE', 'PB', 'PE', 'RN', 'SE'],
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só a 5ª Região',
                'peso' => 3,
                'texto' => 'Justiça Federal da 5ª Região: Alagoas, Ceará, Paraíba, Pernambuco, Rio '
                    .'Grande do Norte e Sergipe. Processo federal de outro estado corre em outra '
                    .'região e não aparece aqui.',
            ]],
        ],
        /*
         * 🔴 TJRJ — o acervo ANTERIOR ao eproc não é alcançado por esta busca, e isso vai ao card
         * porque muda o que o comprador recebe.
         *
         * O Rio tem dois acervos de 1º grau: o eproc, que numera `3…`, e o sistema antigo (o próprio
         * TJRJ o chama de DCP), que numera `0…` e guarda décadas de processo. A nossa fonte do DCP
         * (`tjrj_dcp_processos`) lê muito bem — 3 de 3 por número em 02/11/2026, a R$ 0, de um
         * cumprimento de sentença de 2008 a uma ação penal de 2026 —, mas lê SÓ POR NÚMERO: ela está
         * fora da vitrine e da vigilância por documento de propósito (contrato em
         * docs/provedores/tjrj/dcp.md). Logo, quem nos dá um CPF/CNPJ do Rio recebe apenas o eproc.
         * Mesma forma do buraco do TJCE, e aqui pesa mais porque o acervo antigo do Rio é grande.
         *
         * Só texto: `tipos_pessoa` e `uf_escopo` ficam de fora de propósito, para não mexer em quem
         * vê o card — a correção é de honestidade do que já está à venda, não de disponibilidade.
         */
        'trf2_eproc_rj_primeiro_grau' => [
            'descricao' => 'Processos da Justiça Federal do Rio de Janeiro (1º grau, eproc) em que o CNPJ figura como parte.',
            'uf_escopo' => ['RJ'], 'tipos_pessoa' => ['PJ'],
            'especificidades' => [[
                'rotulo' => 'Só CNPJ exato',
                // Abaixo do "Não é certidão" (4), que é o primeiro chip de toda fonte processual.
                'peso' => \App\Services\Advocacia\CatalogoFontesAvulsas::PESO_REQUISITO,
                'nivel' => 'atencao',
                'texto' => 'Medido em 16/11/2026: a busca casa o CNPJ exatamente como foi cadastrado no processo. '
                    .'Grandes entes (Caixa, INSS, União) costumam figurar como entidade ou por filial e só '
                    .'aparecem em parte. Nada consta aqui não prova ausência de processos na Justiça Federal do RJ.',
                'leitura' => 'Relação do eproc de primeiro grau da Seção Judiciária do Rio de Janeiro para o CNPJ exato informado.',
            ]],
        ],
        'trf2_eproc_es_primeiro_grau' => [
            'descricao' => 'Processos da Justiça Federal do Espírito Santo (1º grau, eproc) em que o CNPJ figura como parte.',
            'uf_escopo' => ['ES'], 'tipos_pessoa' => ['PJ'],
            'especificidades' => [[
                'rotulo' => 'Só CNPJ exato',
                // Abaixo do "Não é certidão" (4), que é o primeiro chip de toda fonte processual.
                'peso' => \App\Services\Advocacia\CatalogoFontesAvulsas::PESO_REQUISITO,
                'nivel' => 'atencao',
                'texto' => 'Medido em 16/11/2026: a busca casa o CNPJ exatamente como foi cadastrado no processo. '
                    .'Grandes entes (Caixa, INSS, União) costumam figurar como entidade ou por filial e só '
                    .'aparecem em parte. Nada consta aqui não prova ausência de processos na Justiça Federal do ES.',
                'leitura' => 'Relação do eproc de primeiro grau da Seção Judiciária do Espírito Santo para o CNPJ exato informado.',
            ]],
        ],
        'trf2_eproc_segundo_grau' => [
            'descricao' => 'Processos do TRF2 (2º grau, eproc: recursos de RJ e ES) em que o CNPJ figura como parte.',
            'uf_escopo' => ['RJ', 'ES'], 'tipos_pessoa' => ['PJ'],
            'especificidades' => [[
                'rotulo' => 'Só CNPJ exato',
                // Abaixo do "Não é certidão" (4), que é o primeiro chip de toda fonte processual.
                'peso' => \App\Services\Advocacia\CatalogoFontesAvulsas::PESO_REQUISITO,
                'nivel' => 'atencao',
                'texto' => 'Medido em 16/11/2026: a busca casa o CNPJ exatamente como foi cadastrado no processo. '
                    .'Grandes entes (Caixa, INSS, União) costumam figurar como entidade ou por filial e só '
                    .'aparecem em parte. Nada consta aqui não prova ausência de processos na Justiça Federal da 2ª Região.',
                'leitura' => 'Relação do eproc de segundo grau do TRF2 para o CNPJ exato informado.',
            ]],
        ],
        'tjrj_eproc_primeiro_grau' => [
            'descricao' => 'Processos do 1º grau do TJRJ no acervo eletrônico (eproc) em que o CPF/CNPJ '
                .'figura como parte. O tribunal mantém em outro sistema o acervo anterior ao eproc, '
                .'que esta busca por documento não alcança.',
            'especificidades' => [[
                'rotulo' => 'Sem acervo pré-eproc',
                // Abaixo do "Não é certidão" (decisão de 06/12/2026): no card cabe UM chip.
                'peso' => \App\Services\Advocacia\CatalogoFontesAvulsas::PESO_REQUISITO,
                'nivel' => 'atencao',
                'texto' => 'Medido em 02/11/2026: o sistema antigo do TJRJ (processos numerados `0…`, '
                    .'inclusive de anos como 2008) responde quando já se tem o número do processo, mas '
                    .'não é pesquisável por CPF/CNPJ. Esta busca cobre o eproc (`3…`). Nada consta aqui '
                    .'NÃO é prova de ausência de processos no Rio de Janeiro.',
                'leitura' => 'Relação do acervo eproc de primeiro grau; o acervo anterior ao eproc não '
                    .'entra nesta busca por documento.',
            ]],
        ],
        'tjrj_eproc_segundo_grau' => [
            'descricao' => 'Processos do 2º grau do TJRJ no acervo eletrônico (eproc) em que o CPF/CNPJ '
                .'figura como parte.',
            'especificidades' => [[
                'rotulo' => 'Sem acervo pré-eproc',
                // Abaixo do "Não é certidão" (decisão de 06/12/2026): no card cabe UM chip.
                'peso' => \App\Services\Advocacia\CatalogoFontesAvulsas::PESO_REQUISITO,
                'nivel' => 'atencao',
                'texto' => 'A mesma ressalva do 1º grau vale aqui: o acervo do Rio anterior ao eproc não '
                    .'é pesquisável por CPF/CNPJ. Em 02/11/2026 a busca por CPF neste grau voltou vazia '
                    .'enquanto o 1º grau trouxe positivos, então nada consta aqui não é prova de ausência '
                    .'de recurso no tribunal.',
                'leitura' => 'Relação do acervo eproc de segundo grau; outros acervos do tribunal não entram.',
            ]],
        ],
        'tjrj_processos' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Processos no TJRJ em que o CPF/CNPJ figura como parte.',
        ],
        'tjrj_eproc_processos' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Processos no acervo eletrônico (eproc) do TJRJ em que o CPF/CNPJ figura como parte.',
            // Fora de venda desde 2026-09-12 (ver `fontes_em_manutencao`). A frase fala de
            // COBERTURA, não de origem fora do ar: o endpoint responde, e quem decidiu não vender
            // fomos nós. As duas especificidades abaixo já diziam o problema — "lista limitada" e
            // "a quantidade exibida é o que a origem devolveu" —, e vender assim era cobrar R$ 1,00
            // por uma relação sobre a qual não se pode afirmar completude nenhuma.
            'motivo_manutencao' => 'Fora de venda: a relação deste tribunal vem sem movimentação e a origem não informa o total nem as páginas, então não há como dizer se a busca trouxe o acervo inteiro.',
            'especificidades' => [
                [
                    'rotulo' => 'Acervo eproc',
                    // O legado (`tribunal/tjrj/processo`) está bloqueado na origem e é OUTRA base:
                    // prometer "o TJRJ" seria prometer o que não se consulta.
                    'texto' => 'Cobre o sistema eletrônico atual do TJRJ. Processo antigo que nunca migrou '
                        .'para o eproc não aparece nesta consulta.',
                ],
                [
                    'rotulo' => 'Lista limitada',
                    // Medido: 1000 itens redondos, sem `total`/`paginas` na resposta. É teto da
                    // origem, não o acervo — dizer "constam 1000" a quem tem 4 mil seria mentira.
                    'texto' => 'Partes com muitos processos podem ter a relação limitada pelo tribunal. '
                        .'A quantidade exibida é o que a origem devolveu, não necessariamente o total.',
                ],
                [
                    'rotulo' => 'Sem movimentações',
                    'texto' => 'A busca por CPF/CNPJ lista os processos; o andamento de cada um vem na '
                        .'consulta pelo número do processo.',
                ],
            ],
        ],
        'tjsp_primeiro_grau' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Processos de 1ª instância no TJSP em que o CPF/CNPJ figura como parte.',
            'especificidades' => [[
                'rotulo' => 'Só a 1ª página',
                'texto' => 'O tribunal devolve 25 processos por página; a consulta traz a primeira e informa quantas existem.',
            ]],
        ],
        'tjsp_segundo_grau' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Recursos e ações originárias de 2ª instância no TJSP em que o CPF/CNPJ figura como parte.',
            'especificidades' => [[
                'rotulo' => 'Não inclui 1º grau',
                'texto' => 'O 2º grau é um acervo distinto do 1º: para cobertura completa, selecione as duas consultas.',
            ]],
        ],

        /*
         * TJDFT pelo PJe 2.x — 2026-09-19. As especificidades aqui declaram um GAP DE ORIGEM, e é
         * de propósito que o de maior peso seja o que falta, não o que sobra: é ele que muda a
         * decisão de compra, e o cliente tem de lê-lo ANTES de pagar.
         *
         * 🔴 O valor da causa foi caçado em QUATRO frentes e não existe: a ficha da origem publica
         * 10 campos e nenhum é valor; e-SAJ e eproc não existem no DF (DNS vazio); 8 endpoints
         * extras da API devolvem 404; o índice `api_publica_tjdft` do DataJud não tem `valorCausa`;
         * e 167 movimentações reais não citam valor nenhum. Não é leitura incompleta nossa.
         */
        'tjdft_pje_primeiro_grau' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Processos de 1ª instância no TJDFT em que o CPF/CNPJ figura como parte.',
            'especificidades' => [[
                'rotulo' => 'Sem valor da causa',
                'leitura' => 'Sem valor da causa: o TJDFT não publica esse dado em nenhum canal.',
                'peso' => 4,
                'texto' => '🔴 O TJDFT NÃO publica o valor da causa na consulta pública, nem na ficha do '
                    .'processo, nem no portal, nem na base do CNJ. Todos os demais campos vêm completos '
                    .'(foro, vara, juiz, distribuição, partes, advogados e a trilha inteira), mas o valor '
                    .'fica em branco por ausência na ORIGEM, e não por limite da consulta. Se o valor for '
                    .'decisivo para o seu caso, ele só existe nos autos.',
            ], [
                'rotulo' => 'Trilha completa',
                'peso' => 3,
                'texto' => '🟢 A consulta abre a ficha de cada processo e traz a movimentação INTEIRA desde a '
                    .'distribuição, não só as últimas. Nos processos medidos foram 124 e 43 atos, com data, '
                    .'texto e o documento de cada um, além das peças públicas e dos advogados com OAB.',
            ], [
                'rotulo' => '2.000 por busca',
                'peso' => 2,
                'texto' => 'O tribunal devolve no máximo 2.000 processos por busca e começa pelos mais antigos. '
                    .'Quando o alvo passa disso, a consulta refaz a busca filtrando as autuações recentes e '
                    .'soma os conjuntos, para o que foi distribuído por último não ficar de fora, e a tela diz '
                    .'quando isso aconteceu.',
            ], [
                'rotulo' => 'Só o 1º grau',
                // Ressalva de LEITURA, não de compra: depois de pago, um "nada consta" aqui se lê
                // como "não tem processo no DF" — e não é. Medido: as classes do 2º grau (Apelação,
                // REsp, Agravo) não aparecem na relação de 1ª instância.
                'leitura' => 'Só a 1ª instância: recursos e ações originárias do tribunal ficam no acervo de 2º grau.',
                'peso' => 1,
                'texto' => 'Acervo da 1ª instância. Os recursos correm em acervo próprio: para cobertura '
                    .'completa no DF, selecione também a consulta de 2º grau.',
            ]],
        ],

        'tjdft_pje_segundo_grau' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Recursos e ações originárias de 2ª instância no TJDFT em que o CPF/CNPJ figura como parte.',
            'especificidades' => [[
                'rotulo' => 'Sem valor da causa',
                'leitura' => 'Sem valor da causa: o TJDFT não publica esse dado em nenhum canal.',
                'peso' => 4,
                'texto' => '🔴 O TJDFT NÃO publica o valor da causa na consulta pública, nem na ficha do '
                    .'processo, nem no portal, nem na base do CNJ. Todos os demais campos vêm completos, mas o '
                    .'valor fica em branco por ausência na ORIGEM, e não por limite da consulta.',
            ], [
                'rotulo' => 'Não inclui 1º grau',
                'leitura' => 'Só a 2ª instância: o que corre em vara de 1º grau fica no acervo de 1ª instância.',
                'peso' => 3,
                'texto' => 'O 2º grau é acervo DISTINTO do 1º, e foi medido: num mesmo CNPJ, as classes daqui '
                    .'são Apelação Cível, Recurso Especial e Agravo de Instrumento, que não aparecem na '
                    .'relação de 1ª instância. Para cobertura completa, selecione as duas consultas.',
            ]],
        ],

        // Próxima etapa autenticada.
        'receita_situacao_fiscal' => [
            'descricao' => 'Relatório de situação fiscal do e-CAC, item a item: pendências na Receita Federal e '
                .'na PGFN.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'requer_autenticacao' => true,
        ],
        // A nacional da Sollos #217 aceita CPF ou CNPJ sem login do solicitante.
        'protestos' => [
            'descricao' => 'Títulos protestados em cartórios do país inteiro, COM a data de cada protesto, '
                .'o valor e o cartório. Não informa quem protestou e não é certidão de cartório.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'requer_autenticacao' => false,
        ],
        'cadin_nacional' => [
            'descricao' => 'Dívidas inscritas em dívida ativa da União, do FGTS e da Previdência, com o número '
                .'de cada inscrição e se está parcelada ou em juízo. Base agregada, não é certidão.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'requer_autenticacao' => false,
        ],
        // Bureau de crédito pela Sollos (2026-10-07). O aviso de base privada vai no card e no comprovante.
        'credito_score_pf' => [
            'descricao' => 'Score de crédito do CPF (estimativa da origem) e as negativações em bureau: credor, '
                .'data, valor e base. Informação de bureau de crédito (base privada). Não é certidão e não substitui a consulta formal ao SPC/Serasa/Boa Vista.',
            'tipos_pessoa' => ['PF'],
            'requer_autenticacao' => false,
        ],
        'credito_score_pj' => [
            'descricao' => 'Score de crédito do CNPJ (estimativa da origem) e as negativações em bureau: credor, '
                .'data, valor e base. Não informa protestos, para isso, use Protestos Nacionais. Informação de bureau de crédito (base privada). Não é certidão e não substitui a consulta formal ao SPC/Serasa/Boa Vista.',
            'tipos_pessoa' => ['PJ'],
            'requer_autenticacao' => false,
        ],
        'serasa' => [
            'descricao' => 'Score, negativações, protestos e cheques sem fundo da Serasa para CPF ou CNPJ.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'requer_autenticacao' => false,
        ],
        'cadastro_quod' => [
            'descricao' => 'Cadastro do CPF ou CNPJ no bureau Quod: nome, nascimento ou abertura, situação do '
                .'documento, endereços e telefones, com a data em que a base viu cada um. Informação de bureau de crédito (base privada). Não é certidão e não substitui a consulta formal ao SPC/Serasa/Boa Vista.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'requer_autenticacao' => false,
        ],
        'renda_presumida' => [
            'descricao' => 'Renda presumida, renda familiar, classe econômica, fonte de renda e profissão do CPF '
                .'(estimativa da origem, não comprova renda). Nem todo CPF tem renda na base: quando não tem, '
                .'a consulta volta sem informação e é cobrada. Informação de bureau de crédito (base privada). Não é certidão e não substitui a consulta formal ao SPC/Serasa/Boa Vista.',
            'tipos_pessoa' => ['PF'],
            'requer_autenticacao' => false,
        ],
        // Certidões judiciais em VALIDAÇÃO: params corretos (smoke 2026-07-25), mas a fonte oficial
        // ainda não devolve contrato de sucesso estável no provedor. Visíveis como manutenção até
        // liberar no gate (ADVOCACIA_FONTES_PUBLICAS_LIBERADAS).
        // 🔴 TRF6 é o ÚNICO caminho para a Justiça Federal de MINAS GERAIS. A `certidao_trf`
        // unificada devolve só `trf1..trf5`, e `CertidaoTrfFonte::coberturaPorRegiao()` já declara
        // MG como região FORA — a vitrine ADMITE ao cliente que Minas não é coberta. Sem estas
        // duas, o alvo mineiro paga a unificada e recebe certidão que não cita o estado dele.
        // Cível e criminal são SEPARADAS porque `tipo_certidao` é escalar: uma chamada por tipo.
        'certidao_trf6_civel' => [
            'descricao' => 'Certidão de distribuição CÍVEL da Justiça Federal de Minas Gerais (6ª Região), '
                .'emitida na hora e sem login GOV.BR.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'MG · só cível',
                'peso' => 3,
                'texto' => 'A 6ª Região da Justiça Federal é Minas Gerais: o estado que a certidão '
                    .'unificada da Justiça Federal (regiões 1 a 5) NÃO cobre. Esta é só a CÍVEL: '
                    .'a criminal é a outra consulta do catálogo, porque o tribunal emite uma por vez.',
            ]],
        ],
        'certidao_trf6_criminal' => [
            'descricao' => 'Certidão de distribuição CRIMINAL da Justiça Federal de Minas Gerais (6ª Região), '
                .'emitida na hora e sem login GOV.BR.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'MG · só criminal',
                'peso' => 3,
                // Vale para PJ: é certidão de DISTRIBUIÇÃO, não antecedente criminal de pessoa —
                // empresa figura em ação penal ambiental. Por isso não é fonte sensível LGPD.
                'texto' => 'Feitos criminais distribuídos contra o consultado na Justiça Federal de '
                    .'Minas Gerais, pessoa física ou jurídica. É certidão de distribuição, não '
                    .'atestado de antecedentes. A cível é a outra consulta do catálogo.',
            ]],
        ],
        // Sem gêmea paga: robô próprio nos dois portais do TRF6 (2026-09-29). Só CPF.
        'certidao_trf6_eleitoral' => [
            'descricao' => 'Certidão da Justiça Federal de Minas Gerais (6ª Região) para fins eleitorais: atesta '
                .'se há processos com potencial de gerar inelegibilidade, no PJe e no eproc.',
            'tipos_pessoa' => ['PF'],
            'especificidades' => [[
                'rotulo' => 'MG, só PF',
                'peso' => 3,
                'texto' => 'É a certidão que o candidato junta ao registro de candidatura. O TRF6 só a '
                    .'oferece para CPF. Cobre os dois sistemas do tribunal (PJe e eproc); a certidão '
                    .'eleitoral unificada da Justiça Federal (regiões 1 a 5) é a outra consulta do catálogo.',
            ]],
        ],
        'certidao_tjmg_civel' => [
            'descricao' => 'Certidão CÍVEL da Justiça ESTADUAL de Minas Gerais (TJMG), 1ª instância, '
                .'por comarca. Na maioria das vezes sai na hora; quando o tribunal precisa analisar, '
                .'o prazo é de até '.$prazoDiasTjmg.' dias úteis.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [
                [
                    'rotulo' => 'MG · por comarca',
                    'leitura' => 'Vale só para a comarca pesquisada, não para Minas Gerais inteira, e só para processos ativos.',
                    'peso' => 4,
                    'texto' => 'A certidão do TJMG é emitida POR COMARCA, não pelo estado: ela abrange '
                        .'os processos apenas da comarca pesquisada. Escolha a comarca onde o alvo atua '
                        .', são 298, e a do domicílio é apenas a sugestão. Certidão NEGATIVA aqui '
                        .'significa que não há processo EM ANDAMENTO na comarca, não que nunca houve.',
                ],
                // 🔴 O prazo precisa aparecer ANTES da compra, e precisa ser o prazo CERTO. Medido:
                // a emissão direta é o caminho comum (o pedido de prova saiu no mesmo minuto), mas a
                // cartilha da Corregedoria promete "2 DIAS ÚTEIS" — não 48 horas — quando cai na
                // análise, e o servidor pode PRORROGAR essa previsão. Pedido de sexta vence terça.
                // O terceiro ramo é o que a automação não fecha, e por isso está dito em voz alta.
                $prazoTjmg,
            ],
        ],
        'certidao_tjmg_criminal' => [
            'descricao' => 'Certidão CRIMINAL da Justiça ESTADUAL de Minas Gerais (TJMG), 1ª instância, '
                .'por comarca. Na maioria das vezes sai na hora; quando o tribunal precisa analisar, '
                .'o prazo é de até '.$prazoDiasTjmg.' dias úteis.',
            // Texto do card enquanto ela está fora da venda. Diz o que aconteceu sem prometer data:
            // religar depende de um pedido criminal real cujo PDF venha escrito CRIMINAL.
            'motivo_manutencao' => 'O formulário do TJMG estava devolvendo uma certidão CÍVEL para o '
                .'pedido CRIMINAL, por causa de um recarregamento da tela do tribunal. Preferimos '
                .'tirar a consulta do ar a entregar o documento errado: uma certidão cível sem '
                .'apontamentos poderia ser lida como ficha criminal limpa. A certidão CÍVEL do TJMG '
                .'continua disponível e não é afetada.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [
                [
                    'rotulo' => 'MG · por comarca',
                    'leitura' => 'Vale só para a comarca pesquisada, não para Minas Gerais inteira, e só para processos ativos.',
                    'peso' => 4,
                    'texto' => 'Mesma regra de comarca da cível. Por tratar de feitos criminais sobre '
                        .'pessoa, exige finalidade declarada e fica registrada na trilha de acesso.',
                ],
                $prazoTjmg,
            ],
        ],
        'tjmg_processos' => [
            'descricao' => 'Processos em que o consultado é parte no TJMG (PJe). É a leitura do acervo, o '
                .'tribunal não emite certidão por esta via.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'uf_escopo' => ['MG'],
            'especificidades' => [[
                'rotulo' => 'MG · não é certidão',
                'peso' => 3,
                // ⚠️ Esta frase dizia "não existe certidão cível ou criminal estadual de MG
                // disponível". Era verdade até 2026-08-27, quando as duas entraram no catálogo
                // (`certidao_tjmg_civel`/`_criminal`, via RUPE) — e virou o pior tipo de texto de
                // vitrine: o que desaconselha o produto que a própria tela vende.
                'texto' => 'Relação de processos do Tribunal de Justiça de Minas Gerais em que o '
                    .'CPF/CNPJ figura como parte. É pesquisa, não certidão: mostra os processos, '
                    .'mas não gera documento com código de autenticidade. Para o documento, as '
                    .'certidões cível e criminal do TJMG são as outras consultas do catálogo.',
            ]],
        ],
        /*
         * TJMT — os três cards abaixo (certidão cível, criminal e pesquisa processual) nascem
         * DIRETO em manutenção, 2026-09-22. Sondado antes de construir qualquer coisa: `pje.tjmt.jus.br`
         * redireciona para `consultaprocessual.tjmt.jus.br`, que devolve página de manutenção —
         * "Como medida preventiva e de contenção, foram temporariamente indisponibilizados
         * sistemas institucionais, incluindo o Processo Judicial Eletrônico (PJe), além da
         * redefinição de credenciais de acesso [e] restrição de acessos sensíveis" — incidente de
         * segurança no tribunal, não instabilidade pontual. Sem e-SAJ nem eproc no TJMT (DNS vazio
         * em `esaj.`/`eproc*.tjmt.jus.br`); a InfoSimples só cobre a certidão de 1º grau
         * (`tribunal/tjmt/primeiro-grau-pf`, ver `docs/provedores/infosimples/README.md`), sem
         * pesquisa processual nenhuma. Nenhum smoke pago é possível enquanto durar — os três
         * ficam sem classe `Fonte` registrada até o portal voltar e o contrato puder ser medido.
         * Atualização 2026-10-15: a pesquisa processual voltou (TjmtProcessosFonte) e as certidões
         * online saem pelo SEC (TjmtCertidaoFonte, docs/provedores/tjmt/certidoes-sec.md).
         */
        'certidao_tjmt_civel' => [
            'descricao' => 'Certidão Cível de 1º grau do TJMT, emitida na hora pelo SEC, com o PDF oficial.',
            'uf_escopo' => ['MT'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos em Mato Grosso, vale para pessoa de qualquer estado.',
            'tipos_pessoa' => ['PF'],
            'especificidades' => [[
                'rotulo' => 'Andamento, como réu',
                'peso' => 4,
                'leitura' => 'Só processos cíveis em andamento em que a pessoa é ré: arquivados e ações em que ela é autora não entram.',
                'complemento' => 'tjmt_processos_primeiro_grau',
                'texto' => 'A busca do TJMT de 1º grau cobre só processos cíveis EM ANDAMENTO em que a pessoa é RÉ (Justiça Comum e Juizados). Arquivados e ações em que ela é autora não entram. Se constarem processos, o TJMT não emite a certidão online e pede um pedido pago na Central de Distribuição.',
            ], [
                'rotulo' => 'Pede o nascimento',
                'peso' => 3,
                'texto' => 'O TJMT só emite para pessoa física com CPF e data de nascimento, que ele confere no próprio cadastro antes de emitir. Sem a data no cadastro do alvo a consulta não é oferecida.',
            ]],
        ],
        'certidao_tjmt_criminal' => [
            'descricao' => 'Certidão Criminal de 1º grau do TJMT, emitida na hora pelo SEC, com o PDF oficial.',
            'uf_escopo' => ['MT'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos em Mato Grosso, vale para pessoa de qualquer estado.',
            'tipos_pessoa' => ['PF'],
            'especificidades' => [[
                'rotulo' => 'Andamento, como réu',
                'peso' => 4,
                'leitura' => 'Só processos criminais em andamento em que a pessoa é ré: arquivados não entram.',
                'complemento' => 'tjmt_processos_primeiro_grau',
                'texto' => 'A busca do TJMT de 1º grau cobre só processos criminais EM ANDAMENTO em que a pessoa é RÉ, incluindo a Justiça Militar. Arquivados não entram. Se constarem processos, o TJMT não emite a certidão online e pede um pedido pago na Central de Distribuição.',
            ], [
                'rotulo' => 'Pede o nascimento',
                'peso' => 3,
                'texto' => 'O TJMT só emite para pessoa física com CPF e data de nascimento, que ele confere no próprio cadastro antes de emitir. Sem a data no cadastro do alvo a consulta não é oferecida.',
            ]],
        ],
        'certidao_tjmt_civel_2g' => [
            'descricao' => 'Certidão Cível de 2º grau do TJMT, emitida na hora pelo SEC, com o PDF oficial.',
            'uf_escopo' => ['MT'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos em Mato Grosso, vale para pessoa de qualquer estado.',
            'tipos_pessoa' => ['PF'],
            'especificidades' => [[
                'rotulo' => '20 anos, autor e réu',
                'peso' => 4,
                'leitura' => 'Só o 2º grau do TJMT, nos últimos 20 anos.',
                'complemento' => 'certidao_tjmt_civel',
                'texto' => 'Cobre o 2º grau do TJMT (feitos originários e recursos), com a pessoa como autora ou ré, nos últimos 20 anos. Se constarem processos, o TJMT informa e não emite a negativa online: o resultado sai Positiva, sem documento.',
            ], [
                'rotulo' => 'Pede o nascimento',
                'peso' => 3,
                'texto' => 'O TJMT só emite para pessoa física com CPF e data de nascimento, que ele confere no próprio cadastro antes de emitir. Sem a data no cadastro do alvo a consulta não é oferecida.',
            ]],
        ],
        'certidao_tjmt_criminal_2g' => [
            'descricao' => 'Certidão Criminal de 2º grau do TJMT, emitida na hora pelo SEC, com o PDF oficial.',
            'uf_escopo' => ['MT'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos em Mato Grosso, vale para pessoa de qualquer estado.',
            'tipos_pessoa' => ['PF'],
            'especificidades' => [[
                'rotulo' => '20 anos, autor e réu',
                'peso' => 4,
                'leitura' => 'Só o 2º grau do TJMT, nos últimos 20 anos.',
                'complemento' => 'certidao_tjmt_criminal',
                'texto' => 'Cobre o 2º grau do TJMT (feitos originários e recursos), com a pessoa como autora ou ré, nos últimos 20 anos. Se constarem processos, o TJMT informa e não emite a negativa online: o resultado sai Positiva, sem documento.',
            ], [
                'rotulo' => 'Pede o nascimento',
                'peso' => 3,
                'texto' => 'O TJMT só emite para pessoa física com CPF e data de nascimento, que ele confere no próprio cadastro antes de emitir. Sem a data no cadastro do alvo a consulta não é oferecida.',
            ]],
        ],
        'certidao_tjmt_eleitoral_1g' => [
            'descricao' => 'Certidão Criminal de 1º grau para fins eleitorais do TJMT, emitida na hora pelo SEC, com o PDF oficial.',
            'uf_escopo' => ['MT'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos em Mato Grosso, vale para pessoa de qualquer estado.',
            'tipos_pessoa' => ['PF'],
            'especificidades' => [[
                'rotulo' => 'Ativos e arquivados',
                'peso' => 4,
                'leitura' => 'Certidão para fins eleitorais: só as classes criminais que o TRE selecionou.',
                'texto' => 'Certidão para fins eleitorais: processos criminais EM ANDAMENTO e ARQUIVADOS em que a pessoa é ré, nas classes que o TRE selecionou. Ao contrário das outras, o TJMT emite também a POSITIVA, com a lista dos processos.',
            ], [
                'rotulo' => 'Pede o nascimento',
                'peso' => 3,
                'texto' => 'O TJMT só emite para pessoa física com CPF e data de nascimento, que ele confere no próprio cadastro antes de emitir. Sem a data no cadastro do alvo a consulta não é oferecida.',
            ]],
        ],
        'certidao_tjmt_eleitoral_2g' => [
            'descricao' => 'Certidão para fins eleitorais de 2º grau do TJMT, emitida na hora pelo SEC, com o PDF oficial.',
            'uf_escopo' => ['MT'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos em Mato Grosso, vale para pessoa de qualquer estado.',
            'tipos_pessoa' => ['PF'],
            'especificidades' => [[
                'rotulo' => 'Lei da Ficha Limpa',
                'peso' => 4,
                'leitura' => 'Certidão para fins eleitorais (LC 64/1990): não é uma certidão criminal geral.',
                'texto' => 'Certidão de 2º grau para os fins da Lei Complementar 64/1990 (Ficha Limpa): feitos criminais na instância. Não é uma certidão criminal geral.',
            ], [
                'rotulo' => 'Pede o nascimento',
                'peso' => 3,
                'texto' => 'O TJMT só emite para pessoa física com CPF e data de nascimento, que ele confere no próprio cadastro antes de emitir. Sem a data no cadastro do alvo a consulta não é oferecida.',
            ]],
        ],
        'tjmt_processos' => [
            'descricao' => 'Processos em que o consultado é parte no TJMT, PJe (1º e 2º grau), Apolo e Projudi.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'uf_escopo' => ['MT'],
            'especificidades' => [[
                'rotulo' => 'Até 9.960 processos',
                'peso' => 3,
                'texto' => 'Lista ativos e arquivados, do mais movimentado recentemente para o mais antigo. Para '
                    .'partes com mais de 9.960 processos no TJMT, a consulta pública do tribunal alcança só '
                    .'os 9.960 mais recentes. Processos em segredo de justiça não são detalhados.',
            ]],
        ],
        'tjmt_processos_primeiro_grau' => [
            'descricao' => 'Processos em que o consultado é parte no TJMT, 1º grau: PJe, Apolo e Projudi.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'uf_escopo' => ['MT'],
            'especificidades' => [[
                'rotulo' => 'Até 9.960 processos',
                'peso' => 3,
                'texto' => 'Lista ativos e arquivados, do mais movimentado recentemente para o mais antigo. Para '
                    .'partes com mais de 9.960 processos no TJMT, somando os dois graus, a consulta pública do tribunal alcança só '
                    .'os 9.960 mais recentes. Processos em segredo de justiça não são detalhados.',
            ], [
                'rotulo' => 'Um grau por consulta',
                'peso' => 3,
                'texto' => 'O TJMT lista os dois graus juntos. Cada página desta consulta lê os 600 processos mais '
                    .'recentes da relação do tribunal e mostra os do 1º grau; as próximas páginas podem ser carregadas.',
            ]],
        ],
        'tjmt_processos_segundo_grau' => [
            'descricao' => 'Processos em que o consultado é parte no TJMT, 2º grau (PJe): recursos e ações originárias.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'uf_escopo' => ['MT'],
            'especificidades' => [[
                'rotulo' => 'Até 9.960 processos',
                'peso' => 3,
                'texto' => 'Lista ativos e arquivados, do mais movimentado recentemente para o mais antigo. Para '
                    .'partes com mais de 9.960 processos no TJMT, somando os dois graus, a consulta pública do tribunal alcança só '
                    .'os 9.960 mais recentes. Processos em segredo de justiça não são detalhados.',
            ], [
                'rotulo' => 'Um grau por consulta',
                'peso' => 3,
                'texto' => 'O TJMT lista os dois graus juntos. Cada página desta consulta lê os 600 processos mais '
                    .'recentes da relação do tribunal e mostra os do 2º grau; as próximas páginas podem ser carregadas.',
            ]],
        ],
        'trf1_pje_primeiro_grau' => [
            'descricao' => 'Processos em que o consultado é parte na Justiça Federal da 1ª Região (TRF1), PJe, 1º grau.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'uf_escopo' => ['AC', 'AM', 'AP', 'BA', 'DF', 'GO', 'MA', 'MT', 'PA', 'PI', 'RO', 'RR', 'TO'],
            'especificidades' => [[
                'rotulo' => 'Só o PJe',
                'peso' => 3,
                'texto' => 'Cobre os processos eletrônicos do PJe do TRF1, nos dois graus. Autos físicos antigos, '
                    .'que só existem no sistema processual legado, ficam de fora.',
            ], [
                'rotulo' => 'Partes muito grandes',
                'peso' => 3,
                'texto' => 'O tribunal mostra no máximo 30 processos por busca. A consulta divide o período de '
                    .'autuação para passar desse limite; quando ainda assim algum período não cabe, o resultado '
                    .'diz quais períodos ficaram sem verificar.',
            ]],
        ],
        'trf1_pje_segundo_grau' => [
            'descricao' => 'Processos em que o consultado é parte na Justiça Federal da 1ª Região (TRF1), PJe, 2º grau.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'uf_escopo' => ['AC', 'AM', 'AP', 'BA', 'DF', 'GO', 'MA', 'MT', 'PA', 'PI', 'RO', 'RR', 'TO'],
            'especificidades' => [[
                'rotulo' => 'Só o PJe',
                'peso' => 3,
                'texto' => 'Cobre os processos eletrônicos do PJe do TRF1, nos dois graus. Autos físicos antigos, '
                    .'que só existem no sistema processual legado, ficam de fora.',
            ], [
                'rotulo' => 'Partes muito grandes',
                'peso' => 3,
                'texto' => 'O tribunal mostra no máximo 30 processos por busca. A consulta divide o período de '
                    .'autuação para passar desse limite; quando ainda assim algum período não cabe, o resultado '
                    .'diz quais períodos ficaram sem verificar.',
            ]],
        ],
        'sefaz_mg_cadin' => [
            'descricao' => 'Pendências no Cadastro Informativo de Inadimplência (CADIN) do estado de Minas Gerais.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'uf_escopo' => ['MG'],
        ],
        // Fecha o trio de CADIN do catálogo: o federal não existe no provedor, o municipal
        // paulistano é `pref_sp_cadin` e o mineiro é a linha acima. O chip de UF é obrigatório
        // aqui pelo mesmo motivo das três fontes paulistas da §4.8: "CADIN" existe em todo ente
        // federado, e sem o chip o usuário de outro estado paga por um nada-consta que não
        // significa nada para ele.
        'sefaz_sp_cadin' => [
            'descricao' => 'Pendências no Cadastro Informativo dos Créditos não Quitados (CADIN) do estado de '
                .'São Paulo.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'uf_escopo' => ['SP'],
            'especificidades' => [[
                'rotulo' => 'Só estado de SP',
                'peso' => 3,
                'texto' => 'CADIN do ESTADO de São Paulo: constar barra o alvo de contratar com a '
                    .'administração estadual e de receber incentivo fiscal do estado. Não é o CADIN '
                    .'municipal paulistano (consulta própria) nem o de outro estado. Não é certidão: '
                    .'a peça oponível de débito estadual é a e-CRDA da PGE-SP.',
            ]],
        ],
        'sefaz_mg_protesto' => [
            'descricao' => 'Títulos da dívida ativa de Minas Gerais levados a protesto pela Fazenda estadual.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'uf_escopo' => ['MG'],
            'especificidades' => [[
                // Teto de 20 caracteres no rodapé do card (testado) — 'Fazenda, não cartório'
                // tem 21 e sairia com reticências justamente na palavra que faz a distinção.
                'rotulo' => 'Não é de cartório',
                'peso' => 3,
                'texto' => 'Quem protestou aqui é a Fazenda de Minas Gerais, e o título é um PTA '
                    .'(Processo Tributário Administrativo). É passivo diferente do protesto em '
                    .'cartório: um alvo pode estar limpo numa base e não na outra.',
            ]],
        ],
        'certidao_trf3' => [
            'descricao' => 'Certidão de distribuição da Justiça Federal da 3ª Região (SP e MS), emitida na hora '
                .'e sem login GOV.BR.',
            'uf_escopo' => ['SP', 'MS'],
            'tipos_pessoa' => ['PF', 'PJ'],
            'motivo_manutencao' => 'Em validação: a fonte oficial (TRF3) está instável no provedor. Liberação em breve.',
            'especificidades' => [[
                'rotulo' => 'Só SP e MS',
                'peso' => 3,
                'texto' => 'A 3ª Região da Justiça Federal é São Paulo e Mato Grosso do Sul. Para as '
                    .'demais UFs, a certidão unificada da Justiça Federal (regiões 1 a 5) é a outra '
                    .'consulta do catálogo.',
            ]],
        ],
        // Sem gêmea paga: robô próprio no formulário do TRF3 (2026-09-29). PF e PJ.
        'certidao_trf3_criminal' => [
            'descricao' => 'Certidão de distribuição CRIMINAL da Justiça Federal da 3ª Região (SP e MS), emitida '
                .'na hora e sem login GOV.BR.',
            'uf_escopo' => ['SP', 'MS'],
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'SP e MS, só criminal',
                'peso' => 3,
                'texto' => 'Feitos criminais distribuídos contra o consultado na Justiça Federal de São '
                    .'Paulo e Mato Grosso do Sul, pessoa física ou jurídica. É certidão de distribuição, '
                    .'não atestado de antecedentes. A cível é a outra consulta do catálogo.',
            ]],
        ],
        // Sem gêmea paga: robô próprio no formulário do TRF3 (2026-09-29). Só CPF.
        'certidao_trf3_eleitoral' => [
            'descricao' => 'Certidão da Justiça Federal da 3ª Região (SP e MS) para fins eleitorais: atesta se há '
                .'processos com potencial de gerar inelegibilidade.',
            'uf_escopo' => ['SP', 'MS'],
            'tipos_pessoa' => ['PF'],
            'especificidades' => [[
                'rotulo' => 'SP e MS, só PF',
                'peso' => 3,
                'texto' => 'É a certidão que o candidato junta ao registro de candidatura. O TRF3 só a '
                    .'emite para CPF. A certidão eleitoral unificada da Justiça Federal (regiões 1 a 5) '
                    .'é a outra consulta do catálogo.',
            ]],
        ],
        // TJMS não tem entrada aqui até agora: só preço. A sigla não diz "Mato Grosso do Sul" para
        // quem não é do estado, e o pedido de 2 etapas custa espera antes de o erro aparecer.
        'certidao_tjal_civel' => [
            'descricao' => 'Certidão de distribuição CÍVEL do TJAL (modelo 38 do portal). O pedido é protocolado na hora; o tribunal não declara prazo, e nos 3 pedidos de 2026-09-12 emitiu no mesmo dia.',
            'uf_escopo' => ['AL'],
            'uf_escopo_bloqueia' => false,
            // Certidão ESTADUAL não se recusa pela UF da sede (2026-09-30, lote #815): "a empresa
            // de SP tem falência/recuperação em Alagoas?" é pergunta legítima, e o nada consta do
            // TJAL é a resposta. Mesma regra do TJRS/TJRJ — a UF vira aviso, não trava.
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos em Alagoas, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só AL, cível',
                // PESO_NOTA: "Certidão de distribuição CÍVEL do TJAL" já está na descrição do card, então
                // o chip não acrescenta nada à decisão. Em 3 empatava com "Sem eproc e 2º grau".
                'peso' => 1,
                'texto' => 'Certidão do Tribunal de Justiça de Alagoas, AÇÕES CÍVEIS em andamento nas unidades '
                    .'judiciárias do estado, incluídos os Juizados Especiais. O próprio documento ressalva '
                    .'que a pesquisa NÃO abrange execução fiscal, insolvência, falência, recuperação '
                    .'judicial e concordata, para essas, a certidão é outra. Validade de 30 dias declarada '
                    .'no PDF.',
            ], [
                'rotulo' => 'Sem eproc e 2º grau',
                'complemento' => 'tjal_esaj_segundo_grau',
                'leitura' => 'Não cobre o eproc nem o 2º grau, que exigem certidão própria.',
                'peso' => 3,
                'texto' => 'O PDF do TJAL declara, por escrito, que a certidão NÃO contempla processos do '
                    .'Sistema Eproc e NÃO contempla os processos do 2º grau de jurisdição, que exigem '
                    .'certidão específica. É a mesma divisão do TJSP: o acervo do estado está partido '
                    .'entre dois sistemas, e este documento responde por um deles.',
            ]],
        ],
        'certidao_tjal_criminal' => [
            'descricao' => 'Certidão de distribuição CRIMINAL do TJAL (modelo 39 do portal). O pedido é protocolado na hora; o tribunal não declara prazo, e nos 3 pedidos de 2026-09-12 emitiu no mesmo dia.',
            'uf_escopo' => ['AL'],
            'uf_escopo_bloqueia' => false,
            // Certidão ESTADUAL não se recusa pela UF da sede (2026-09-30, lote #815): "a empresa
            // de SP tem falência/recuperação em Alagoas?" é pergunta legítima, e o nada consta do
            // TJAL é a resposta. Mesma regra do TJRS/TJRJ — a UF vira aviso, não trava.
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos em Alagoas, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só condenação final',
                'complemento' => 'tjal_esaj_primeiro_grau',
                'leitura' => 'Só acusa condenação transitada em julgado: processo criminal em curso não aparece.',
                'peso' => 3,
                'texto' => '🔴 Mais ESTREITA que a criminal do TJSP, e o PDF diz isso com todas as letras: a '
                    .'pesquisa refere-se a AÇÕES CRIMINAIS COM CONDENAÇÃO TRANSITADA EM JULGADO ou '
                    .'EXECUÇÕES PENAIS. Processo criminal em andamento, sem trânsito em julgado, NÃO '
                    .'aparece aqui, esta certidão não equivale a uma de distribuição criminal. Validade '
                    .'de 30 dias declarada no PDF.',
            ], [
                'rotulo' => 'Sem eproc e 2º grau',
                'complemento' => 'tjal_esaj_segundo_grau',
                'leitura' => 'Não cobre o eproc nem o 2º grau, que exigem certidão própria.',
                'peso' => 3,
                'texto' => 'O PDF do TJAL declara, por escrito, que a certidão NÃO contempla processos do '
                    .'Sistema Eproc e NÃO contempla os processos do 2º grau de jurisdição, que exigem '
                    .'certidão específica. É a mesma divisão do TJSP: o acervo do estado está partido '
                    .'entre dois sistemas, e este documento responde por um deles.',
            ]],
        ],
        'certidao_tjal_falencia' => [
            'descricao' => 'Certidão de falência, insolvência, recuperação judicial/extrajudicial e concordata do TJAL (modelo 40 do portal). O pedido é protocolado na hora; o tribunal não declara prazo, e nos 3 pedidos de 2026-09-12 emitiu no mesmo dia.',
            'uf_escopo' => ['AL'],
            'uf_escopo_bloqueia' => false,
            // Certidão ESTADUAL não se recusa pela UF da sede (2026-09-30, lote #815): "a empresa
            // de SP tem falência/recuperação em Alagoas?" é pergunta legítima, e o nada consta do
            // TJAL é a resposta. Mesma regra do TJRS/TJRJ — a UF vira aviso, não trava.
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos em Alagoas, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Complementa a cível',
                // PESO_NOTA, não REQUISITO: a descrição do card já diz que é a certidão de falência,
                // insolvência e recuperação, então este chip repete o card. Em 3 empatava com
                // "Sem eproc e 2º grau" e vencia só por estar declarado antes — e aquele é o único que
                // revela uma lacuna que o comprador não tem como inferir.
                'peso' => 1,
                'texto' => 'Certidão do Tribunal de Justiça de Alagoas para AÇÕES DE FALÊNCIA, INSOLVÊNCIA, '
                    .'RECUPERAÇÃO JUDICIAL E EXTRAJUDICIAL E CONCORDATA nas unidades judiciárias do '
                    .'estado. É o complemento obrigatório da certidão cível, que exclui essas ações por '
                    .'escrito. Validade de 30 dias declarada no PDF.',
            ], [
                'rotulo' => 'Sem eproc e 2º grau',
                'complemento' => 'tjal_esaj_segundo_grau',
                'leitura' => 'Não cobre o eproc nem o 2º grau, que exigem certidão própria.',
                'peso' => 3,
                'texto' => 'O PDF do TJAL declara, por escrito, que a certidão NÃO contempla processos do '
                    .'Sistema Eproc e NÃO contempla os processos do 2º grau de jurisdição, que exigem '
                    .'certidão específica. É a mesma divisão do TJSP: o acervo do estado está partido '
                    .'entre dois sistemas, e este documento responde por um deles.',
            ]],
        ],
        'certidao_tjrs_civel' => [
            'descricao' => 'Certidão judicial cível NEGATIVA de 1º grau do TJRS, emitida na hora pelo portal do tribunal, com código de controle e validade de 90 dias.',
            'uf_escopo' => ['RS'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos no Rio Grande do Sul, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só a negativa',
                'peso' => 4,
                'texto' => '🔴 O TJRS emite pela internet apenas a certidão NEGATIVA. Quando ele recusa, a '
                    .'resposta é sempre a mesma, "o documento não pode ser fornecido por meio eletrônico", e '
                    .'ela NÃO significa que exista processo: o tribunal usa o mesmo aviso para homonímia e para '
                    .'cadastro incompleto, e manda pedir a certidão no Foro. Nesses casos nada é cobrado.',
            ], [
                'rotulo' => 'Busca pelo nome',
                'leitura' => 'TJRS não confere o CNPJ, só o nome. Confira a razão social no PDF antes de confiar na certidão.',
                'peso' => 4,
                'texto' => '🔴 O TJRS pesquisa pelo NOME informado. O CNPJ é impresso na certidão, mas não é a '
                    .'chave da busca, o próprio documento declara que os dados "são de livre preenchimento e de '
                    .'responsabilidade do emitente, não sendo submetidas a processo de validação pelo sistema". '
                    .'Enviamos a razão social exata do cadastro da Receita Federal.',
            ], [
                'rotulo' => 'Todo o RS, 90 dias',
                'peso' => 2,
                'texto' => 'Certidão de 1º grau que abrange, num documento só, os processos distribuídos em '
                    .'todas as comarcas do Rio Grande do Sul. Sai na hora, com código de controle conferível no '
                    .'site do tribunal, e o documento declara validade de 90 dias.',
            ]],
        ],
        'certidao_tjrs_falencia' => [
            'descricao' => 'Certidão judicial NEGATIVA de falência, concordata e recuperação judicial e extrajudicial do TJRS, emitida na hora pelo portal do tribunal.',
            'uf_escopo' => ['RS'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos no Rio Grande do Sul, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só a negativa',
                'peso' => 4,
                'texto' => '🔴 O TJRS emite pela internet apenas a certidão NEGATIVA. Quando ele recusa, a '
                    .'resposta é sempre a mesma, "o documento não pode ser fornecido por meio eletrônico", e '
                    .'ela NÃO significa que exista processo: o tribunal usa o mesmo aviso para homonímia e para '
                    .'cadastro incompleto, e manda pedir a certidão no Foro. Nesses casos nada é cobrado.',
            ], [
                'rotulo' => 'Busca pelo nome',
                'leitura' => 'TJRS não confere o CNPJ, só o nome. Confira a razão social no PDF antes de confiar na certidão.',
                'peso' => 4,
                'texto' => '🔴 O TJRS pesquisa pelo NOME informado. O CNPJ é impresso na certidão, mas não é a '
                    .'chave da busca, o próprio documento declara que os dados "são de livre preenchimento e de '
                    .'responsabilidade do emitente, não sendo submetidas a processo de validação pelo sistema". '
                    .'Enviamos a razão social exata do cadastro da Receita Federal.',
            ], [
                'rotulo' => 'Todo o RS, 90 dias',
                'peso' => 2,
                'texto' => 'Certidão de 1º grau para ações de falência, concordata e recuperação judicial e '
                    .'extrajudicial, em todas as comarcas do Rio Grande do Sul. É documento separado da certidão '
                    .'cível do mesmo tribunal, o título impresso nos dois é o mesmo, e só o corpo diz o que foi '
                    .'pesquisado. Validade de 90 dias declarada no documento.',
            ]],
        ],
        'certidao_tjrs_familia' => [
            'descricao' => 'Certidão judicial NEGATIVA de 1º grau do TJRS para ações de família e sucessões, inventário, '
                .'arrolamento e partilha, , emitida na hora, com código de controle e validade de 90 dias.',
            'uf_escopo' => ['RS'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos no Rio Grande do Sul, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só a negativa',
                'peso' => 4,
                'texto' => '🔴 O TJRS emite pela internet apenas a certidão NEGATIVA. Quando ele recusa, a resposta é sempre a mesma '
                    .', "o documento não pode ser fornecido por meio eletrônico", e ela NÃO significa que exista processo: o '
                    .'tribunal usa o mesmo aviso para homonímia e para cadastro incompleto, e manda pedir a certidão no Foro. '
                    .'Nesses casos nada é cobrado.',
            ], [
                'rotulo' => 'Busca pelo nome',
                'leitura' => 'TJRS não confere o CNPJ, só o nome. Confira a razão social no PDF antes de confiar na certidão.',
                'peso' => 4,
                'texto' => '🔴 O TJRS pesquisa pelo NOME informado. O CNPJ é impresso na certidão, mas não é a chave da busca, o '
                    .'próprio documento declara que os dados "são de livre preenchimento e de responsabilidade do emitente, '
                    .'não sendo submetidas a processo de validação pelo sistema". Enviamos a razão social exata do cadastro da '
                    .'Receita Federal.',
            ], [
                'rotulo' => 'Família e sucessões',
                'peso' => 3,
                'texto' => 'Documento próprio para o acervo de família e sucessões: inventário, arrolamento e partilha, em todas as '
                    .'comarcas do Rio Grande do Sul. É separado da certidão cível do mesmo tribunal, o título impresso nos '
                    .'dois é o mesmo, e só o corpo diz o que foi pesquisado.',
            ]],
        ],
        'certidao_tjrs_orfanologica' => [
            'descricao' => 'Certidão judicial NEGATIVA de 1º grau do TJRS para feitos orfanológicos, tutela, curatela e o '
                .'patrimônio de órfão e de incapaz, , emitida na hora e válida por 90 dias.',
            'uf_escopo' => ['RS'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos no Rio Grande do Sul, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só a negativa',
                'peso' => 4,
                'texto' => '🔴 O TJRS emite pela internet apenas a certidão NEGATIVA. Quando ele recusa, a resposta é sempre a mesma '
                    .', "o documento não pode ser fornecido por meio eletrônico", e ela NÃO significa que exista processo: o '
                    .'tribunal usa o mesmo aviso para homonímia e para cadastro incompleto, e manda pedir a certidão no Foro. '
                    .'Nesses casos nada é cobrado.',
            ], [
                'rotulo' => 'Busca pelo nome',
                'leitura' => 'TJRS não confere o CNPJ, só o nome. Confira a razão social no PDF antes de confiar na certidão.',
                'peso' => 4,
                'texto' => '🔴 O TJRS pesquisa pelo NOME informado. O CNPJ é impresso na certidão, mas não é a chave da busca, o '
                    .'próprio documento declara que os dados "são de livre preenchimento e de responsabilidade do emitente, '
                    .'não sendo submetidas a processo de validação pelo sistema". Enviamos a razão social exata do cadastro da '
                    .'Receita Federal.',
            ], [
                'rotulo' => 'Feito orfanológico',
                'peso' => 3,
                'texto' => 'Feito orfanológico é o que corre sobre o patrimônio de órfão e de incapaz: tutela, curatela e herança de '
                    .'menor. É o acervo que nenhuma outra certidão do tribunal alcança, e sai em documento próprio, para todas '
                    .'as comarcas do estado.',
            ]],
        ],
        'certidao_tjrs_insolvencia' => [
            'descricao' => 'Certidão judicial NEGATIVA de 1º grau do TJRS para ações de insolvência civil, emitida na hora pelo '
                .'portal do tribunal, com validade de 90 dias.',
            'uf_escopo' => ['RS'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos no Rio Grande do Sul, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só a negativa',
                'peso' => 4,
                'texto' => '🔴 O TJRS emite pela internet apenas a certidão NEGATIVA. Quando ele recusa, a resposta é sempre a mesma '
                    .', "o documento não pode ser fornecido por meio eletrônico", e ela NÃO significa que exista processo: o '
                    .'tribunal usa o mesmo aviso para homonímia e para cadastro incompleto, e manda pedir a certidão no Foro. '
                    .'Nesses casos nada é cobrado.',
            ], [
                'rotulo' => 'Busca pelo nome',
                'leitura' => 'TJRS não confere o CNPJ, só o nome. Confira a razão social no PDF antes de confiar na certidão.',
                'peso' => 4,
                'texto' => '🔴 O TJRS pesquisa pelo NOME informado. O CNPJ é impresso na certidão, mas não é a chave da busca, o '
                    .'próprio documento declara que os dados "são de livre preenchimento e de responsabilidade do emitente, '
                    .'não sendo submetidas a processo de validação pelo sistema". Enviamos a razão social exata do cadastro da '
                    .'Receita Federal.',
            ], [
                'rotulo' => 'Não é a falência',
                'leitura' => 'Insolvência civil é o devedor NÃO empresário, a falência tem certidão própria.',
                'peso' => 3,
                'texto' => '⚠️ Insolvência civil é o regime do devedor NÃO empresário. Falência, concordata e recuperação judicial '
                    .'são do empresário e saem na certidão de falências do mesmo tribunal, em documento separado. Pedir uma no '
                    .'lugar da outra deixa metade do risco sem resposta.',
            ]],
        ],
        'certidao_tjrs_execucao_patrimonial' => [
            'descricao' => 'Certidão judicial NEGATIVA de 1º grau do TJRS para ações de execução patrimonial, emitida na hora pelo '
                .'portal do tribunal, com validade de 90 dias.',
            'uf_escopo' => ['RS'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos no Rio Grande do Sul, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só a negativa',
                'peso' => 4,
                'texto' => '🔴 O TJRS emite pela internet apenas a certidão NEGATIVA. Quando ele recusa, a resposta é sempre a mesma '
                    .', "o documento não pode ser fornecido por meio eletrônico", e ela NÃO significa que exista processo: o '
                    .'tribunal usa o mesmo aviso para homonímia e para cadastro incompleto, e manda pedir a certidão no Foro. '
                    .'Nesses casos nada é cobrado.',
            ], [
                'rotulo' => 'Busca pelo nome',
                'leitura' => 'TJRS não confere o CNPJ, só o nome. Confira a razão social no PDF antes de confiar na certidão.',
                'peso' => 4,
                'texto' => '🔴 O TJRS pesquisa pelo NOME informado. O CNPJ é impresso na certidão, mas não é a chave da busca, o '
                    .'próprio documento declara que os dados "são de livre preenchimento e de responsabilidade do emitente, '
                    .'não sendo submetidas a processo de validação pelo sistema". Enviamos a razão social exata do cadastro da '
                    .'Receita Federal.',
            ], [
                'rotulo' => 'Credor privado',
                'peso' => 3,
                'texto' => 'Responde o que a certidão cível genérica não responde: há execução correndo contra o patrimônio da '
                    .'parte? É a cobrança do credor privado, a do Estado tem certidão própria, a de execuções fiscais do '
                    .'mesmo tribunal.',
            ]],
        ],
        'certidao_tjrs_execucao_fiscal' => [
            'descricao' => 'Certidão judicial NEGATIVA de 1º grau do TJRS para ações de execução fiscal, emitida na hora pelo portal '
                .'do tribunal, com validade de 90 dias.',
            'uf_escopo' => ['RS'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos no Rio Grande do Sul, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só a negativa',
                'peso' => 4,
                'texto' => '🔴 O TJRS emite pela internet apenas a certidão NEGATIVA. Quando ele recusa, a resposta é sempre a mesma '
                    .', "o documento não pode ser fornecido por meio eletrônico", e ela NÃO significa que exista processo: o '
                    .'tribunal usa o mesmo aviso para homonímia e para cadastro incompleto, e manda pedir a certidão no Foro. '
                    .'Nesses casos nada é cobrado.',
            ], [
                'rotulo' => 'Busca pelo nome',
                'leitura' => 'TJRS não confere o CNPJ, só o nome. Confira a razão social no PDF antes de confiar na certidão.',
                'peso' => 4,
                'texto' => '🔴 O TJRS pesquisa pelo NOME informado. O CNPJ é impresso na certidão, mas não é a chave da busca, o '
                    .'próprio documento declara que os dados "são de livre preenchimento e de responsabilidade do emitente, '
                    .'não sendo submetidas a processo de validação pelo sistema". Enviamos a razão social exata do cadastro da '
                    .'Receita Federal.',
            ], [
                'rotulo' => 'Ajuizada ≠ inscrita',
                'leitura' => 'Diz o que o Fisco já levou a JUÍZO, a CND estadual diz o que ele inscreveu.',
                'peso' => 3,
                'texto' => '⚠️ Execução fiscal AJUIZADA não é a mesma coisa que dívida ativa. A certidão de débitos estaduais diz o '
                    .'que o Fisco do RS inscreveu; esta diz o que ele já levou a juízo. Uma empresa pode estar em dia na '
                    .'certidão de débitos e ter execução fiscal antiga correndo, e inscrição recente ainda não virou '
                    .'processo.',
            ]],
        ],
        'certidao_tjrs_folha_corrida' => [
            'descricao' => 'Alvará de Folha Corrida do TJRS, emitido na hora pelo portal do tribunal, com código de controle e '
                .'validade de 90 dias. Pessoa física.',
            'uf_escopo' => ['RS'],
            'uf_escopo_aviso' => 'A certidão cobre o Rio Grande do Sul, vale para pessoa de qualquer estado.',
            'tipos_pessoa' => ['PF'],
            'especificidades' => [[
                'rotulo' => 'É de condenação',
                'leitura' => 'Só acusa condenação TRANSITADA EM JULGADO ou pena ativa, processo em curso não aparece.',
                'peso' => 4,
                'texto' => '🔴 Este documento NÃO lista processos: ele certifica que não consta condenação criminal com trânsito em '
                    .'julgado nem pena ativa. Ação criminal em CURSO contra a pessoa não aparece aqui, para isso o documento '
                    .'é outro.',
            ], [
                'rotulo' => 'Exige RG e filiação',
                'peso' => 4,
                'texto' => '🔴 O TJRS só emite este documento com RG, órgão expedidor, nome da mãe e data de nascimento, é o que ele '
                    .'exige para identificar a pessoa, e sem isso recusa. Os dados vão impressos no documento.',
            ], [
                'rotulo' => 'Todo o RS, 90 dias',
                'peso' => 2,
                'texto' => 'Alvará que abrange, num documento só, todas as comarcas do Rio Grande do Sul. Sai na hora, com código de '
                    .'controle conferível no site do tribunal, e declara validade de 90 dias.',
            ]],
        ],
        'certidao_tjrs_criminal' => [
            'descricao' => 'Certidão Judicial Criminal Negativa de 1º grau do TJRS, emitida na hora pelo portal do tribunal, com '
                .'validade de 90 dias. Pessoa física.',
            'uf_escopo' => ['RS'],
            'uf_escopo_aviso' => 'A certidão cobre o Rio Grande do Sul, vale para pessoa de qualquer estado.',
            'tipos_pessoa' => ['PF'],
            'especificidades' => [[
                'rotulo' => 'É de condenação',
                'leitura' => 'Só acusa condenação TRANSITADA EM JULGADO, processo em curso não aparece.',
                'peso' => 4,
                'texto' => '🔴 Certifica que não consta condenação criminal com trânsito em julgado contra a parte. NÃO é certidão de '
                    .'distribuição: ação criminal em curso não aparece. É o mesmo recorte das criminais do TJBA e do TJDFT.',
            ], [
                'rotulo' => 'Exige RG e filiação',
                'peso' => 4,
                'texto' => '🔴 O TJRS só emite este documento com RG, órgão expedidor, nome da mãe e data de nascimento, é o que ele '
                    .'exige para identificar a pessoa, e sem isso recusa. Os dados vão impressos no documento.',
            ], [
                'rotulo' => 'Todo o RS, 90 dias',
                'peso' => 2,
                'texto' => 'Cobre todas as comarcas do Rio Grande do Sul num documento só, com código de controle conferível no site '
                    .'do tribunal e validade de 90 dias declarada.',
            ]],
        ],
        'certidao_tjrs_inelegibilidade_criminal' => [
            'descricao' => 'Certidão criminal de 2º grau do TJRS para verificação de enquadramento na Lei Complementar 135/2010 '
                .'(Ficha Limpa). Pessoa física, emitida na hora.',
            'uf_escopo' => ['RS'],
            'uf_escopo_aviso' => 'A certidão cobre o Rio Grande do Sul, vale para pessoa de qualquer estado.',
            'tipos_pessoa' => ['PF'],
            'especificidades' => [[
                'rotulo' => 'É a Ficha Limpa',
                'leitura' => 'É o documento da Ficha Limpa: lista só o que EM TESE geraria inelegibilidade.',
                'peso' => 4,
                'texto' => '🔴 Este documento é da LEI DA FICHA LIMPA, não a certidão criminal de 2º grau genérica. O próprio PDF '
                    .'declara que "não atesta, necessariamente, a existência de condenações criminais" e que lista apenas os '
                    .'processos que, EM TESE, gerariam inelegibilidade por condenação de órgão colegiado, o enquadramento '
                    .'fica com a Justiça Eleitoral. Serve para checar candidato e exposição política, não para due diligence '
                    .'criminal ampla.',
            ], [
                'rotulo' => 'Exige RG',
                'peso' => 4,
                'texto' => '🔴 Sem RG e órgão expedidor o tribunal recusa a emissão, o RG é o que identifica a pessoa no cadastro do '
                    .'2º grau. Nome da mãe e data de nascimento também são exigidos.',
            ], [
                'rotulo' => 'Até a véspera',
                'peso' => 2,
                'texto' => 'O documento declara que foram considerados os registros consolidados até a data ANTERIOR à geração, o '
                    .'dia da emissão não entra. Validade de 90 dias.',
            ]],
        ],
        'certidao_tjrs_inelegibilidade_civel' => [
            'descricao' => 'Certidão cível de 2º grau do TJRS para verificação de enquadramento na Lei Complementar 135/2010 (Ficha '
                .'Limpa). Pessoa física, emitida na hora.',
            'uf_escopo' => ['RS'],
            'uf_escopo_aviso' => 'A certidão cobre o Rio Grande do Sul, vale para pessoa de qualquer estado.',
            'tipos_pessoa' => ['PF'],
            'especificidades' => [[
                'rotulo' => 'É a Ficha Limpa',
                'leitura' => 'É o documento da Ficha Limpa: lista só o que EM TESE geraria inelegibilidade.',
                'peso' => 4,
                'texto' => '🔴 Este documento é da LEI DA FICHA LIMPA, não a certidão cível de 2º grau genérica, que o TJRS não '
                    .'emite pela internet. O PDF declara que "não atesta, necessariamente, a existência de condenações '
                    .'cíveis", que lista só o que EM TESE geraria inelegibilidade, e que a consulta "não considerou processos '
                    .'de classes incidentais e as classes processuais das Vice-Presidências". O enquadramento fica com a '
                    .'Justiça Eleitoral.',
            ], [
                'rotulo' => 'Nome vem do tribunal',
                'leitura' => 'O nome impresso é o do cadastro do tribunal, e pode diferir do seu.',
                'peso' => 4,
                'texto' => '⚠️ Este documento identifica a pessoa pelo RG no cadastro do próprio tribunal e imprime o nome COMO ELE '
                    .'ESTÁ LÁ, que pode diferir do nome do seu cadastro, inclusive na filiação. Medido: enviado um sobrenome, '
                    .'o documento voltou com outro. Conferimos o RG antes de entregar; o nome não é âncora aqui.',
            ], [
                'rotulo' => 'Exige RG',
                'peso' => 3,
                'texto' => '🔴 Sem RG e órgão expedidor o tribunal recusa a emissão. Nome da mãe e data de nascimento também são '
                    .'exigidos. Registros consolidados até a véspera; validade de 90 dias.',
            ]],
        ],
        'certidao_tjba_civel' => [
            'descricao' => 'Certidão de Distribuição Cível do TJBA, emitida na hora pelo Portal de Certidões do '
                .'tribunal, cobrindo toda a Bahia em 1º grau, nos dois polos, com validade de 30 dias e sem custas.',
            'uf_escopo' => ['BA'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos na Bahia, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PJ', 'PF'],
            'especificidades' => [[
                'rotulo' => 'Só processos ativos',
                'leitura' => 'Só processos ativos: ações cíveis arquivadas não aparecem nesta certidão.',
                'peso' => 4,
                'texto' => '🔴 O próprio documento diz que "informa exclusivamente processos ativos em nome da pessoa pesquisada". Processo ARQUIVADO não aparece: uma negativa aqui quer dizer "nenhuma ação cível em andamento", não "nunca teve processo".',
            ], [
                'rotulo' => 'Cobre os dois polos',
                'peso' => 3,
                'texto' => '🟢 Diferente da maioria dos tribunais, o TJBA deixa escolher o polo, e este produto pede OS DOIS: a certidão mostra tanto as ações em que a parte é ré quanto aquelas em que ela é autora. É mais do que a certidão do Distrito Federal entrega, por exemplo, que cobre só o polo passivo.',
            ], [
                'rotulo' => 'Alvo grande recorta',
                'peso' => 3,
                'texto' => '⚠️ Esta é a pesquisa mais pesada da família: num alvo com mais de 15 mil processos a busca nos dois polos não concluiu no tempo da origem. Quando isso acontece, a consulta é refeita apenas no POLO PASSIVO e o resultado DIZ que foi recortada, nunca devolve "nada consta" por ter desistido.',
            ], [
                'rotulo' => 'Emite a positiva',
                'peso' => 3,
                'texto' => '🟢 O portal emite também a certidão POSITIVA, e ela vem com os processos listados um a um, classe, assunto, comarca e vara. O tribunal a redige como "verifiquei CONSTAR possíveis ações", e o "possíveis" é dele: a pesquisa é por documento, mas o texto ressalva.',
            ], [
                'rotulo' => 'Pede RG e filiação',
                'peso' => 3,
                'texto' => '⚠️ Para pessoa física o TJBA exige nome, RG, órgão expedidor, nacionalidade, estado civil, endereço e nome da mãe, e IMPRIME tudo no documento, sem conferir contra base nenhuma. Sem esses dados no cadastro do alvo a consulta não é oferecida, em vez de sair com identificação inventada.',
            ]],
        ],
        'certidao_tjba_falencia' => [
            'descricao' => 'Certidão de Recuperação Judicial, Falência e Concordata do TJBA, emitida na hora pelo '
                .'Portal de Certidões, cobrindo toda a Bahia em 1º grau. É a certidão que o art. 69, II da '
                .'Lei 14.133/2021 exige em licitação.',
            'uf_escopo' => ['BA'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos na Bahia, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PJ', 'PF'],
            'especificidades' => [[
                'rotulo' => 'Só processos ativos',
                'leitura' => 'Só processos ativos: falências e recuperações encerradas não aparecem nesta certidão.',
                'peso' => 4,
                'texto' => '🔴 O documento de empresa diz que "abrange as ações ativas de falência e recuperação judicial e extrajudicial". Processo encerrado não aparece: uma negativa quer dizer "nenhuma em andamento".',
            ], [
                'rotulo' => 'Cobre os dois polos',
                'peso' => 3,
                'texto' => '🟢 Diferente da maioria dos tribunais, o TJBA deixa escolher o polo, e este produto pede OS DOIS: a certidão mostra tanto as ações em que a parte é ré quanto aquelas em que ela é autora. É mais do que a certidão do Distrito Federal entrega, por exemplo, que cobre só o polo passivo.',
            ], [
                'rotulo' => 'Emite a positiva',
                'peso' => 3,
                'texto' => '🟢 O portal emite também a certidão POSITIVA, e ela vem com os processos listados um a um, classe, assunto, comarca e vara. O tribunal a redige como "verifiquei CONSTAR possíveis ações", e o "possíveis" é dele: a pesquisa é por documento, mas o texto ressalva.',
            ], [
                'rotulo' => 'Pede RG e filiação',
                'peso' => 3,
                'texto' => '⚠️ Para pessoa física o TJBA exige nome, RG, órgão expedidor, nacionalidade, estado civil, endereço e nome da mãe, e IMPRIME tudo no documento, sem conferir contra base nenhuma. Sem esses dados no cadastro do alvo a consulta não é oferecida, em vez de sair com identificação inventada.',
            ]],
        ],
        'certidao_tjba_criminal' => [
            'descricao' => 'Certidão de Distribuição Criminal do TJBA em 1º grau, emitida na hora pelo Portal de '
                .'Certidões, cobrindo toda a Bahia. Inclui os processos de Execuções Penais e de Auditoria Militar.',
            'uf_escopo' => ['BA'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos na Bahia, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PJ', 'PF'],
            'especificidades' => [[
                'rotulo' => 'Só condenação final',
                'leitura' => 'Só condenação final: inquérito e ação penal em andamento não aparecem nesta certidão.',
                'peso' => 4,
                'texto' => '🔴 O próprio documento diz que "informa exclusivamente processos em que a pessoa pesquisada figure no pólo passivo de processos criminais registrados em sistemas, com sentença condenatória transitada em julgado e processos ativos de execução de pena". Inquérito e ação penal em ANDAMENTO não aparecem: uma negativa aqui não quer dizer "sem processo criminal".',
            ], [
                'rotulo' => 'Cobre os dois polos',
                'peso' => 3,
                'texto' => '🟢 Diferente da maioria dos tribunais, o TJBA deixa escolher o polo, e este produto pede OS DOIS: a certidão mostra tanto as ações em que a parte é ré quanto aquelas em que ela é autora. É mais do que a certidão do Distrito Federal entrega, por exemplo, que cobre só o polo passivo.',
            ], [
                'rotulo' => 'Emite a positiva',
                'peso' => 3,
                'texto' => '🟢 O portal emite também a certidão POSITIVA, e ela vem com os processos listados um a um, classe, assunto, comarca e vara. O tribunal a redige como "verifiquei CONSTAR possíveis ações", e o "possíveis" é dele: a pesquisa é por documento, mas o texto ressalva.',
            ], [
                'rotulo' => 'Pede RG e filiação',
                'peso' => 3,
                'texto' => '⚠️ Para pessoa física o TJBA exige nome, RG, órgão expedidor, nacionalidade, estado civil, endereço e nome da mãe, e IMPRIME tudo no documento, sem conferir contra base nenhuma. Sem esses dados no cadastro do alvo a consulta não é oferecida, em vez de sair com identificação inventada.',
            ]],
        ],
        'certidao_tjba_criminal_2g' => [
            'descricao' => 'Certidão de Distribuição Criminal do TJBA em 2º GRAU, emitida na hora pelo Portal de '
                .'Certidões, o acervo do tribunal, não o das comarcas.',
            'uf_escopo' => ['BA'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos na Bahia, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PJ', 'PF'],
            'especificidades' => [[
                'rotulo' => 'Aponta, não afirma',
                'leitura' => 'Apontamento, não atestado: o tribunal manda analisar presencialmente, e pode ser homônimo.',
                'peso' => 4,
                'texto' => '⚠️ Quando o tribunal encontra algo em 2º grau, ele não emite uma positiva com a lista: o documento diz que "FORAM APONTADOS possíveis recursos e ou ação penal" e manda comparecer ao setor SECOMGE para análise presencial. Isso NÃO afirma que exista processo, pode ser homônimo, , e por isso o resultado sai como indeterminado, não como positivo.',
            ], [
                'rotulo' => 'Só condenação final',
                'leitura' => 'Só condenação final: ação criminal em andamento no 2º grau não torna esta certidão positiva.',
                'peso' => 4,
                'texto' => '🔴 O documento cita a resolução 121/2010 do CNJ, "que impede emissão de certidão positiva quando constar a distribuição de termo circunstanciado, inquérito ou processo em tramitação sem sentença condenatória transitada em julgado". Uma negativa aqui não quer dizer "sem processo criminal em 2º grau".',
            ], [
                'rotulo' => 'Sem cível de 2º grau',
                'peso' => 4,
                'texto' => '🔴 Esta é a ÚNICA certidão de 2º grau que o TJBA entrega hoje para pessoa jurídica. A CÍVEL de 2º grau está quebrada na origem: o portal do tribunal falha ao gravar o pedido para qualquer empresa, e um humano no site leva o mesmo erro. Não é limitação nossa, e não há como contorná-la, quem precisa da cível tem a de 1º grau.',
            ], [
                'rotulo' => 'Pede RG e filiação',
                'peso' => 3,
                'texto' => '⚠️ Para pessoa física o TJBA exige nome, RG, órgão expedidor, nacionalidade, estado civil, endereço e nome da mãe, e IMPRIME tudo no documento, sem conferir contra base nenhuma. Sem esses dados no cadastro do alvo a consulta não é oferecida, em vez de sair com identificação inventada.',
            ]],
        ],
        'certidao_tjba_juizado_civel' => [
            'descricao' => 'Certidão dos Juizados Especiais Cíveis do TJBA, emitida na hora pelo Portal de '
                .'Certidões. É acervo PRÓPRIO, não aparece na certidão cível comum, , e é onde mora o volume '
                .'de quem atende consumidor em massa.',
            'uf_escopo' => ['BA'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos na Bahia, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PJ', 'PF'],
            'especificidades' => [[
                'rotulo' => 'Acervo separado',
                'peso' => 4,
                'texto' => '🟢 Os Juizados Especiais têm acervo PRÓPRIO: os processos daqui NÃO aparecem na Certidão de Distribuição Cível comum, e vice-versa. Medido num alvo real: 15.423 processos na cível de 1º grau e outros 5.310 aqui. Quem atende consumidor em massa costuma ter aqui o maior volume.',
            ], [
                'rotulo' => 'Cobre os dois polos',
                'peso' => 3,
                'texto' => '🟢 Diferente da maioria dos tribunais, o TJBA deixa escolher o polo, e este produto pede OS DOIS: a certidão mostra tanto as ações em que a parte é ré quanto aquelas em que ela é autora. É mais do que a certidão do Distrito Federal entrega, por exemplo, que cobre só o polo passivo.',
            ], [
                'rotulo' => 'Emite a positiva',
                'peso' => 3,
                'texto' => '🟢 O portal emite também a certidão POSITIVA, e ela vem com os processos listados um a um, classe, assunto, comarca e vara. O tribunal a redige como "verifiquei CONSTAR possíveis ações", e o "possíveis" é dele: a pesquisa é por documento, mas o texto ressalva.',
            ], [
                'rotulo' => 'Pede RG e filiação',
                'peso' => 3,
                'texto' => '⚠️ Para pessoa física o TJBA exige nome, RG, órgão expedidor, nacionalidade, estado civil, endereço e nome da mãe, e IMPRIME tudo no documento, sem conferir contra base nenhuma. Sem esses dados no cadastro do alvo a consulta não é oferecida, em vez de sair com identificação inventada.',
            ]],
        ],
        'certidao_tjba_inventario' => [
            'descricao' => 'Certidão de Inventário e Arrolamento do TJBA, emitida na hora pelo Portal de '
                .'Certidões, cobrindo toda a Bahia em 1º grau.',
            'uf_escopo' => ['BA'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos na Bahia, vale para pessoa de qualquer estado.',
            'tipos_pessoa' => ['PF'],
            'especificidades' => [[
                'rotulo' => 'Só pessoa física',
                'peso' => 3,
                'texto' => 'O TJBA só oferece este modelo para pessoa física, ele desaparece do formulário quando se escolhe Pessoa Jurídica. Para empresa não existe certidão equivalente.',
            ], [
                'rotulo' => 'Pede RG e filiação',
                'peso' => 3,
                'texto' => '⚠️ Para pessoa física o TJBA exige nome, RG, órgão expedidor, nacionalidade, estado civil, endereço e nome da mãe, e IMPRIME tudo no documento, sem conferir contra base nenhuma. Sem esses dados no cadastro do alvo a consulta não é oferecida, em vez de sair com identificação inventada.',
            ]],
        ],
        'certidao_tjba_interdicao' => [
            'descricao' => 'Certidão de Interdição e Curatela do TJBA, emitida na hora pelo Portal de '
                .'Certidões. Responde sobre a capacidade civil da pessoa, o que interessa antes de um '
                .'negócio que ela assina.',
            'uf_escopo' => ['BA'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos na Bahia, vale para pessoa de qualquer estado.',
            'tipos_pessoa' => ['PF'],
            'especificidades' => [[
                'rotulo' => 'Só pessoa física',
                'peso' => 3,
                'texto' => 'O TJBA só oferece este modelo para pessoa física, ele desaparece do formulário quando se escolhe Pessoa Jurídica. Para empresa não existe certidão equivalente.',
            ], [
                'rotulo' => 'Pede RG e filiação',
                'peso' => 3,
                'texto' => '⚠️ Para pessoa física o TJBA exige nome, RG, órgão expedidor, nacionalidade, estado civil, endereço e nome da mãe, e IMPRIME tudo no documento, sem conferir contra base nenhuma. Sem esses dados no cadastro do alvo a consulta não é oferecida, em vez de sair com identificação inventada.',
            ]],
        ],
        'certidao_tjba_eleitoral_2g' => [
            'descricao' => 'Certidão Eleitoral de 2º grau do TJBA, emitida na hora pelo Portal de Certidões.',
            'uf_escopo' => ['BA'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos na Bahia, vale para pessoa de qualquer estado.',
            'tipos_pessoa' => ['PF'],
            'especificidades' => [[
                'rotulo' => 'Escopo Ficha Limpa',
                'peso' => 3,
                'texto' => 'O documento é o de "fins eleitorais" (Lei da Ficha Limpa) e abrange, no 2º grau, ações penais, crimes ambientais, ações civis públicas de improbidade, ações populares originárias do tribunal e apelações criminais. Não é uma certidão cível ou criminal geral.',
            ], [
                'rotulo' => 'Só pessoa física',
                'peso' => 3,
                'texto' => 'O TJBA só oferece este modelo para pessoa física, ele desaparece do formulário quando se escolhe Pessoa Jurídica. Para empresa não existe certidão equivalente.',
            ], [
                'rotulo' => 'Pede RG e filiação',
                'peso' => 3,
                'texto' => '⚠️ Para pessoa física o TJBA exige nome, RG, órgão expedidor, nacionalidade, estado civil, endereço e nome da mãe, e IMPRIME tudo no documento, sem conferir contra base nenhuma. Sem esses dados no cadastro do alvo a consulta não é oferecida, em vez de sair com identificação inventada.',
            ]],
        ],
        'certidao_tjba_juizado_criminal' => [
            'descricao' => 'Certidão Criminal dos Juizados Especiais do TJBA, emitida na hora pelo Portal de '
                .'Certidões. Acervo próprio, que não aparece na certidão criminal comum.',
            'uf_escopo' => ['BA'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos na Bahia, vale para pessoa de qualquer estado.',
            'tipos_pessoa' => ['PF'],
            'especificidades' => [[
                'rotulo' => 'PJ fica de fora',
                'peso' => 4,
                'texto' => '🔴 Esta certidão existe no portal também para empresa, mas ali a origem IGNORA o modelo pedido e devolve o acervo CÍVEL, medido. Vender aquilo acusaria de crime quem só tem ação de consumo, então para pessoa jurídica esta consulta não é oferecida.',
            ], [
                'rotulo' => 'Só pessoa física',
                'peso' => 3,
                'texto' => 'O TJBA só oferece este modelo para pessoa física, ele desaparece do formulário quando se escolhe Pessoa Jurídica. Para empresa não existe certidão equivalente.',
            ], [
                'rotulo' => 'Pede RG e filiação',
                'peso' => 3,
                'texto' => '⚠️ Para pessoa física o TJBA exige nome, RG, órgão expedidor, nacionalidade, estado civil, endereço e nome da mãe, e IMPRIME tudo no documento, sem conferir contra base nenhuma. Sem esses dados no cadastro do alvo a consulta não é oferecida, em vez de sair com identificação inventada.',
            ]],
        ],
        'certidao_tjdft_civel' => [
            'descricao' => 'Certidão de Distribuição Cível do TJDFT ("Nada Consta"), emitida na hora pelo NUCER, '
                .'cobrindo a 1ª e a 2ª instâncias de todo o Distrito Federal, com selo digital e validade de 30 dias.',
            'uf_escopo' => ['DF'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos no Distrito Federal, vale para pessoa ou empresa de qualquer estado.',
            // PF provada em 22/12/2026 (`$fontesPfValidadas`): CPF com o nome, que o tribunal confere.
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só o polo passivo',
                'leitura' => 'Só o polo passivo: a certidão não mostra as ações em que a parte é autora.',
                'peso' => 4,
                'texto' => '🔴 A certidão do TJDFT cobre APENAS os processos em que o consultado figura no POLO PASSIVO, como réu ou requerido. Ela NÃO mostra as ações em que a parte é AUTORA. Uma negativa aqui quer dizer \"não é ré em processo nenhum no DF\", que não é a mesma coisa que \"não tem processo\".',
            ], [
                'rotulo' => 'Emite a positiva',
                'peso' => 3,
                'texto' => '🟢 Ao contrário da maioria dos tribunais, o TJDFT emite também a certidão POSITIVA, e ela lista os processos um a um, classe, número CNJ, vara e data de distribuição. Existe ainda a POSITIVA COM EFEITOS NEGATIVOS, que consta mas não impede.',
            ], [
                'rotulo' => 'Todo o DF, 2 graus',
                'peso' => 2,
                'texto' => 'Documento ÚNICO para o Distrito Federal inteiro, nos dois graus de jurisdição: desde '
                    .'2014 a emissão é atribuição exclusiva do TJDFT, e não há divisão por circunscrição. Abrange '
                    .'ações cíveis, execuções fiscais, execuções e insolvências civis, falências, recuperações '
                    .'judiciais e extrajudiciais, inventários, interdições, tutelas e curatelas.',
            ], [
                'rotulo' => 'Pode ir para análise',
                'peso' => 3,
                'texto' => '⚠️ Quando o tribunal encontra partes que precisam de triagem humana, ele não emite na hora: encaminha o pedido ao NUCER, que responde por e-mail. Nesse caso a consulta volta INDISPONÍVEL e nada é cobrado, e isso NÃO é veredito, porque a triagem existe justamente para separar o consultado de homônimos.',
            ], [
                'rotulo' => 'CPF pede o nome',
                'peso' => 2,
                'texto' => 'Para pessoa física, o TJDFT confere o primeiro nome informado com o cadastro da Receita Federal antes de emitir. Se o nome não conferir, a consulta volta INDISPONÍVEL e nada é cobrado.',
            ]],
        ],
        'certidao_tjdft_falencia' => [
            'descricao' => 'Certidão de Distribuição de Falências e Recuperações Judiciais do TJDFT, emitida na hora '
                .'pelo NUCER. É a certidão que o art. 69, II da Lei 14.133/2021 exige em licitação.',
            'uf_escopo' => ['DF'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos no Distrito Federal, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PJ'],
            'especificidades' => [[
                'rotulo' => 'Só o polo passivo',
                'leitura' => 'Só o polo passivo: a certidão não mostra as ações em que a parte é autora.',
                'peso' => 4,
                'texto' => '🔴 A certidão do TJDFT cobre APENAS os processos em que o consultado figura no POLO PASSIVO, como réu ou requerido. Ela NÃO mostra as ações em que a parte é AUTORA. Uma negativa aqui quer dizer \"não é ré em processo nenhum no DF\", que não é a mesma coisa que \"não tem processo\".',
            ], [
                'rotulo' => 'Emite a positiva',
                'peso' => 3,
                'texto' => '🟢 Ao contrário da maioria dos tribunais, o TJDFT emite também a certidão POSITIVA, e ela lista os processos um a um, classe, número CNJ, vara e data de distribuição. Existe ainda a POSITIVA COM EFEITOS NEGATIVOS, que consta mas não impede.',
            ], [
                'rotulo' => 'A vara especializada',
                'peso' => 2,
                'texto' => 'Responde pelo acervo da Vara de Falências, Recuperações Judiciais, Insolvência Civil e '
                    .'Litígios Empresariais do DF: falência de empresários e sociedades, recuperação judicial e '
                    .'extrajudicial, habilitação e impugnação de crédito, restituição na falência, extinção das '
                    .'obrigações do falido, dissolução e liquidação de sociedade. É documento SEPARADO da certidão '
                    .'cível, que varre os demais órgãos julgadores.',
            ], [
                'rotulo' => 'Pode ir para análise',
                'peso' => 3,
                'texto' => '⚠️ Quando o tribunal encontra partes que precisam de triagem humana, ele não emite na hora: encaminha o pedido ao NUCER, que responde por e-mail. Nesse caso a consulta volta INDISPONÍVEL e nada é cobrado, e isso NÃO é veredito, porque a triagem existe justamente para separar o consultado de homônimos.',
            ]],
        ],
        'certidao_tjrj_civel' => [
            'descricao' => 'Certidão de Distribuição de Ações Cíveis do TJRJ, emitida pelo CJE da '
                .'Corregedoria Geral da Justiça. Cobre 20 anos de distribuições na comarca da sede '
                .'da empresa ou do domicílio da pessoa, com validade de 90 dias e código de conferência no site do tribunal.',
            'uf_escopo' => ['RJ'],
            'uf_escopo_aviso' => 'O TJRJ só pesquisa as comarcas do Rio de Janeiro, a certidão exige sede ou domicílio no estado.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só uma comarca',
                'leitura' => 'Uma comarca só: a certidão cobre a comarca da sede ou do domicílio, não o estado inteiro.',
                'peso' => 4,
                'texto' => '🔴 O TJRJ emite esta certidão POR COMARCA, e a busca cobre apenas a comarca da SEDE da '
                    .'empresa ou do DOMICÍLIO da pessoa, são 78 comarcas de interior mais Capital, Niterói e Campos dos Goytacazes. Uma negativa '
                    .'aqui quer dizer "nada consta NAQUELA comarca", e não no estado do Rio inteiro. Quem tem '
                    .'atuação em várias comarcas precisa de uma certidão por comarca.',
            ], [
                'rotulo' => 'Pode levar dias',
                'peso' => 3,
                'texto' => '⚠️ A emissão não é garantida na hora: o tribunal protocola o requerimento e libera a '
                    .'certidão depois, em prazo que o portal declara ser de até 8 dias, as duas primeiras que '
                    .'emitimos saíram em minutos, mas isso é o melhor caso, não uma promessa. Você é avisado quando o '
                    .'documento estiver disponível, e o pedido é conferido automaticamente até lá, sem custo adicional.',
            ], [
                'rotulo' => 'Cobre 11 classes',
                'peso' => 2,
                'texto' => 'O documento lista o que pesquisou (art. 22 da Consolidação Normativa da CGJ): falências, '
                    .'concordatas e recuperações judiciais; família; acidentárias; registros públicos; cautelares; '
                    .'ordinárias, execuções e despejos; varas regionais; inventários, interdições e curatelas; '
                    .'juizados especiais cíveis; infância, juventude e idoso; e justiça itinerante. O período é de 20 '
                    .'anos e a certidão vale 90 dias, conferíveis pelo CIC no site do tribunal.',
            ], [
                'rotulo' => 'Busca por semelhança',
                'leitura' => 'A busca é por semelhança de nome: uma positiva pode trazer homônimo.',
                'peso' => 4,
                'texto' => '🔴 O documento declara que a pesquisa é feita "por semelhança" a partir do nome e do '
                    .'CPF/CNPJ informados. Isso alarga a busca, bom para a negativa, que fica mais forte, , mas uma '
                    .'certidão POSITIVA pode trazer feito de homônimo: confira as partes de cada processo listado '
                    .'antes de tratar o apontamento como sendo da empresa.',
            ], [
                'rotulo' => 'Feitos em curso',
                'leitura' => 'O documento certifica as distribuições em curso, feito já encerrado pode não constar.',
                'peso' => 3,
                'texto' => '⚠️ O texto da certidão diz, com estas palavras, que a pesquisa abrange "as distribuições '
                    .'EM CURSO". Processo já encerrado pode não aparecer, e uma negativa não é histórico completo.',
            ]],
        ],
        'certidao_tjrj_falencia' => [
            'descricao' => 'Certidão de Distribuição de Ações de Falência e Concordata do TJRJ, emitida pelo CJE. '
                .'Responde pelas Varas Empresariais, falências, concordatas e recuperações judiciais e '
                .'extrajudiciais. É a certidão que o art. 69, II da Lei 14.133/2021 exige em licitação.',
            'uf_escopo' => ['RJ'],
            'uf_escopo_aviso' => 'O TJRJ só pesquisa as comarcas do Rio de Janeiro, a certidão exige sede ou domicílio no estado.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só uma comarca',
                'leitura' => 'Uma comarca só: a certidão cobre a comarca da sede, não o estado inteiro.',
                'peso' => 4,
                'texto' => '🔴 O TJRJ emite esta certidão POR COMARCA, e a busca cobre apenas a comarca da SEDE da '
                    .'empresa. Uma negativa aqui quer dizer "nada consta NAQUELA comarca", e não no estado do Rio inteiro.',
            ], [
                'rotulo' => 'Pode levar dias',
                'peso' => 3,
                'texto' => '⚠️ A emissão não é garantida na hora: o tribunal protocola o requerimento e libera a '
                    .'certidão depois, em prazo que o portal declara ser de até 8 dias, as duas primeiras que '
                    .'emitimos saíram em minutos, mas isso é o melhor caso, não uma promessa. Você é avisado quando o '
                    .'documento estiver disponível, e o pedido é conferido automaticamente até lá, sem custo adicional.',
            ], [
                'rotulo' => 'Busca por semelhança',
                'leitura' => 'A busca é por semelhança de nome: uma positiva pode trazer homônimo.',
                'peso' => 4,
                'texto' => '🔴 O documento declara que a pesquisa é feita "por semelhança" a partir do nome e do '
                    .'CPF/CNPJ informados. Isso alarga a busca, bom para a negativa, , mas uma certidão POSITIVA pode '
                    .'trazer feito de homônimo: confira as partes antes de tratar o apontamento como sendo da empresa.',
            ], [
                'rotulo' => 'Feitos em curso',
                'leitura' => 'O documento certifica as distribuições em curso, feito já encerrado pode não constar.',
                'peso' => 3,
                'texto' => '⚠️ O texto da certidão diz, com estas palavras, que a pesquisa abrange "as distribuições '
                    .'EM CURSO". Falência já encerrada pode não aparecer, e uma negativa não é histórico completo.',
            ], [
                'rotulo' => 'Só as empresariais',
                'peso' => 2,
                'texto' => 'Este documento pesquisa UM item do art. 22 da Consolidação Normativa da CGJ: falências, '
                    .'concordatas, recuperações judiciais e demais ações e precatórias distribuídas às varas com '
                    .'competência empresarial. É o documento específico que o art. 69, II da Lei 14.133/2021 pede, '
                    .'a certidão cível do mesmo tribunal cobre as outras dez classes.',
                'leitura' => 'Só a matéria empresarial: é um dos onze itens do art. 22, as outras dez classes estão na certidão cível do mesmo tribunal.',
                'complemento' => 'certidao_tjrj_civel',
            ]],
        ],
        'certidao_tjrj_criminal' => [
            'descricao' => 'Certidão de Distribuição de Ações Criminais do TJRJ, emitida pelo CJE. Cobre 20 anos '
                .'de distribuições criminais na comarca pesquisada, Criminal, Júri, Juizado Especial Criminal e '
                .'Violência Doméstica, , com validade de 90 dias.',
            'uf_escopo' => ['RJ'],
            'uf_escopo_aviso' => 'O TJRJ só pesquisa as comarcas do Rio de Janeiro, a certidão exige sede ou domicílio no estado.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só uma comarca',
                'leitura' => 'Uma comarca só: a certidão cobre a comarca da sede, não o estado inteiro.',
                'peso' => 4,
                'texto' => '🔴 O TJRJ emite esta certidão POR COMARCA, e a busca cobre apenas a comarca da SEDE da '
                    .'empresa. Uma negativa aqui quer dizer "nada consta NAQUELA comarca", e não no estado do Rio inteiro.',
            ], [
                'rotulo' => 'Não é antecedentes',
                'leitura' => 'É distribuição judicial, não folha de antecedentes criminais.',
                'peso' => 4,
                'texto' => '🔴 Esta certidão diz o que foi DISTRIBUÍDO na Justiça da comarca, inquérito e ação penal '
                    .'em curso constam. Não é a folha de antecedentes da polícia nem a Certidão Nacional Criminal do '
                    .'gov.br (Resolução CNJ 665/2025), que é biométrica e só existe para pessoa física.',
            ], [
                'rotulo' => 'Busca por semelhança',
                'leitura' => 'A busca é por semelhança de nome: uma positiva pode trazer homônimo.',
                'peso' => 4,
                'texto' => '🔴 O documento declara que a pesquisa é feita "por semelhança" a partir do nome e do '
                    .'CPF/CNPJ informados. Numa certidão criminal isso pede cuidado dobrado: confira as partes de cada '
                    .'processo listado antes de tratar o apontamento como sendo da empresa.',
            ], [
                'rotulo' => 'Feitos em curso',
                'leitura' => 'O documento certifica as distribuições em curso, feito já encerrado pode não constar.',
                'peso' => 3,
                'texto' => '⚠️ O texto da certidão diz que a pesquisa abrange "as distribuições EM CURSO". Processo já '
                    .'encerrado pode não aparecer, e uma negativa não é histórico completo.',
            ], [
                'rotulo' => 'Militar: só Capital',
                'leitura' => 'A Justiça Militar estadual só é certificada na Comarca da Capital.',
                'peso' => 3,
                'texto' => 'O documento lista sete classes: Varas Criminais, Júri, Juizados Especiais Criminais, '
                    .'Violência Doméstica e Familiar, crime organizado, crimes contra criança e adolescente e as '
                    .'Auditorias da Justiça Militar. ⚠️ A ÚLTIMA sai com a ressalva, escrita na própria certidão: '
                    .'"informação certificada somente pelo Distribuidor da Capital", pedida em comarca do interior, '
                    .'a certidão não responde pela Justiça Militar.',
            ]],
        ],
        'certidao_tjrj_fazendaria' => [
            'descricao' => 'Certidão de Distribuição de Ações Fazendárias do TJRJ, emitida pelo CJE: Fazenda Pública, '
                .'execuções fiscais e dívida ativa do Estado do Rio e dos municípios. É onde aparece execução fiscal '
                .'contra a parte, o que a certidão cível e a de falências não cobrem.',
            'uf_escopo' => ['RJ'],
            'uf_escopo_aviso' => 'O TJRJ só pesquisa as comarcas do Rio de Janeiro, a certidão exige sede ou domicílio no estado.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só uma comarca',
                'leitura' => 'Uma comarca só: a certidão cobre a comarca da sede, não o estado inteiro.',
                'peso' => 4,
                'texto' => '🔴 O TJRJ emite esta certidão POR COMARCA, e a busca cobre apenas a comarca da SEDE da '
                    .'empresa. Uma negativa aqui quer dizer "nada consta NAQUELA comarca", e não no estado do Rio inteiro.',
            ], [
                'rotulo' => 'Busca por semelhança',
                'leitura' => 'A busca é por semelhança de nome: uma positiva pode trazer homônimo.',
                'peso' => 4,
                'texto' => '🔴 O documento declara que a pesquisa é feita "por semelhança" a partir do nome e do '
                    .'CPF/CNPJ informados. Confira as partes antes de tratar o apontamento como sendo da empresa.',
            ], [
                'rotulo' => 'A execução fiscal',
                'peso' => 3,
                'texto' => 'O documento lista o que pesquisou: execuções fiscais do Estado e dos Municípios e suas '
                    .'autarquias, ações e cautelares promovidas por eles, as distribuídas às varas de fazenda pública, '
                    .'a dívida ativa estadual e municipal e os juizados especiais da Fazenda Pública. ⚠️ **Dívida ativa '
                    .'da UNIÃO não entra**, ela corre na Justiça Federal, embora o menu do portal a anuncie. E é o '
                    .'processo JUDICIAL de cobrança: não substitui a CND, que diz se existe débito inscrito.',
                'leitura' => 'É o processo judicial de cobrança, não o débito inscrito: quem diz se há dívida em aberto é a CND estadual.',
                'complemento' => 'cnd_estadual',
            ], [
                'rotulo' => 'Feitos em curso',
                'leitura' => 'O documento certifica as distribuições em curso, feito já encerrado pode não constar.',
                'peso' => 3,
                'texto' => '⚠️ O texto da certidão diz que a pesquisa abrange "as distribuições EM CURSO". Execução já '
                    .'extinta pode não aparecer, e uma negativa não é histórico completo.',
            ]],
        ],
        'certidao_tjdft_criminal' => [
            'descricao' => 'Certidão de Distribuição Criminal do TJDFT ("Nada Consta"), emitida na hora pelo NUCER, '
                .'cobrindo a 1ª e a 2ª instâncias de todo o Distrito Federal, com selo digital e validade de 30 dias.',
            'uf_escopo' => ['DF'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos no Distrito Federal, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PJ'],
            'especificidades' => [[
                'rotulo' => 'Só condenação final',
                'leitura' => 'Só acusa condenação transitada em julgado: processo criminal em curso não aparece.',
                'peso' => 4,
                'texto' => '🔴 \"Negativa\" NÃO quer dizer \"não tem processo criminal\". A carta de serviço do tribunal é explícita: a certidão criminal é negativa quando não há SENTENÇA CONDENATÓRIA TRANSITADA EM JULGADO, ou quando o processo foi arquivado. Alvo com inquérito aberto, termo circunstanciado ou ação penal EM CURSO recebe certidão negativa. Para saber de processo em andamento, a fonte certa é a pesquisa processual, não esta certidão.',
            ], [
                'rotulo' => 'Emite a positiva',
                'peso' => 3,
                'texto' => '🟢 Ao contrário da maioria dos tribunais, o TJDFT emite também a certidão POSITIVA, e ela lista os processos um a um, classe, número CNJ, vara e data de distribuição. Existe ainda a POSITIVA COM EFEITOS NEGATIVOS, que consta mas não impede.',
            ], [
                'rotulo' => 'Todo o DF, 2 graus',
                'peso' => 2,
                'texto' => 'Documento ÚNICO para o Distrito Federal inteiro, nos dois graus. Varre termos '
                    .'circunstanciados, inquéritos e processos criminais dos Tribunais do Júri, Varas Criminais, '
                    .'de Entorpecentes, de Delitos de Trânsito, de Execuções Penais e de Penas Alternativas, da '
                    .'Infância e Juventude, de Falências, dos Juizados Especiais Criminais, de Violência Doméstica '
                    .'e da Auditoria Militar, mais os órgãos julgadores de 2ª instância.',
            ], [
                'rotulo' => 'Pode ir para análise',
                'peso' => 3,
                'texto' => '⚠️ Quando o tribunal encontra partes que precisam de triagem humana, ele não emite na hora: encaminha o pedido ao NUCER, que responde por e-mail. Nesse caso a consulta volta INDISPONÍVEL e nada é cobrado, e isso NÃO é veredito, porque a triagem existe justamente para separar o consultado de homônimos.',
            ]],
        ],
        'certidao_tjdft_especial' => [
            'descricao' => 'Certidão ESPECIAL do TJDFT: cível e criminal num documento só, emitido na hora pelo '
                .'NUCER, cobrindo a 1ª e a 2ª instâncias de todo o Distrito Federal. Validade de 30 dias.',
            'uf_escopo' => ['DF'],
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos no Distrito Federal, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PJ'],
            'especificidades' => [[
                'rotulo' => 'Contém a cível',
                'peso' => 4,
                'texto' => '⚠️ Esta certidão JÁ INCLUI o conteúdo da Certidão de Distribuição Cível do TJDFT: '
                    .'comprar as duas é pagar duas vezes pelo mesmo acervo. Escolha esta quando quiser um '
                    .'documento só; escolha a cível e a criminal separadas quando precisar saber de que lado '
                    .'veio o que consta. ⚠️ Ela NÃO inclui a certidão de falências e recuperações, que é da '
                    .'vara especializada e continua sendo pedido à parte.',
            ], [
                'rotulo' => 'Só condenação final',
                'leitura' => 'Só acusa condenação transitada em julgado: processo criminal em curso não aparece.',
                'peso' => 4,
                'texto' => '🔴 \"Negativa\" NÃO quer dizer \"não tem processo criminal\". A carta de serviço do tribunal é explícita: a certidão criminal é negativa quando não há SENTENÇA CONDENATÓRIA TRANSITADA EM JULGADO, ou quando o processo foi arquivado. Alvo com inquérito aberto, termo circunstanciado ou ação penal EM CURSO recebe certidão negativa. Para saber de processo em andamento, a fonte certa é a pesquisa processual, não esta certidão. Isto vale para a METADE CRIMINAL deste documento.',
            ], [
                'rotulo' => 'Veredito combinado',
                'leitura' => 'Veredito combinado: não diz se o que consta é cível ou criminal; na parte cível, só o polo passivo.',
                'peso' => 3,
                'texto' => 'O veredito é do documento inteiro: uma certidão POSITIVA aqui significa que consta '
                    .'algo, cível OU criminal, sem dizer de qual lado. Cada processo vem listado no documento '
                    .'anexo com classe, número CNJ, vara e data, quem precisa do veredito separado por matéria '
                    .'compra a cível e a criminal em vez desta.',
            ], [
                'rotulo' => 'Todo o DF, 2 graus',
                'peso' => 2,
                'texto' => 'Documento ÚNICO para o Distrito Federal inteiro, nos dois graus de jurisdição: desde '
                    .'2014 a emissão é atribuição exclusiva do TJDFT, e não há divisão por circunscrição.',
            ], [
                'rotulo' => 'Pode ir para análise',
                'peso' => 3,
                'texto' => '⚠️ Quando o tribunal encontra partes que precisam de triagem humana, ele não emite na hora: encaminha o pedido ao NUCER, que responde por e-mail. Nesse caso a consulta volta INDISPONÍVEL e nada é cobrado, e isso NÃO é veredito, porque a triagem existe justamente para separar o consultado de homônimos.',
            ]],
        ],
        'certidao_tjms' => [
            'descricao' => 'Certidão cível de 1º grau do TJMS. O pedido é protocolado na hora; o tribunal não declara '
                .'prazo, e a emissão automática costuma sair em minutos.',
            'uf_escopo' => ['MS'],
            'uf_escopo_bloqueia' => false,
            // Certidão ESTADUAL não se recusa pela UF da sede (2026-09-30): consulta onde o
            // cliente quiser; a UF vira aviso. Mesma regra do TJAL/TJRS/TJRJ.
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos em Mato Grosso do Sul, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só MS, cível',
                // PESO_NOTA: já está na descrição do card, então o chip não acrescenta nada à
                // decisão. Empataria em 3 com "Sem eproc" — mesmo ajuste que o TJAL fez.
                'peso' => 1,
                'texto' => 'Certidão do Tribunal de Justiça de Mato Grosso do Sul, 1º grau CÍVEL: '
                    .'cobre as comarcas do estado, pela sede do consultado. Não é certidão criminal '
                    .'e não alcança processo de outro estado nem da Justiça Federal.',
            ], [
                // Desde 23/11/2026 a certidão sai do portal eproc e cobre os dois acervos ("nos sistemas
                // EPROC/SAJ", PDF 13763): a lacuna "Sem eproc" do documento do SAJ deixou de existir.
                'rotulo' => 'Só como réu',
                'leitura' => 'Não aponta processos em que o consultado figura como autor.',
                'peso' => 3,
                'nivel' => 'atencao',
                'texto' => 'O PDF do TJMS declara, por escrito: "Esta certidão não aponta processos em que a '
                    .'pessoa pesquisada figura como autor(a)." Cobre os sistemas EPROC e SAJ: todas as comarcas '
                    .'do estado, Juizados Especiais e execuções fiscais inclusos, em 1ª instância.',
            ], [
                // Aceito pelo Felipe em 24/11/2026: o cliente sabe antes da compra, e o PDF segue sem edição.
                'rotulo' => 'Solicitante no PDF',
                'peso' => 2,
                'texto' => 'O PDF traz a linha "Solicitado por" com o nome e o CPF mascarado do responsável pela '
                    .'OficialData, titular da conta gov.br que faz o pedido ao tribunal. O documento é entregue '
                    .'como o TJMS emite, sem edição, e a autenticidade se confere no portal do tribunal.',
            ]],
        ],
        // Os outros 4 modelos (2026-09-22). Só o crime militar segue em JANELA DE ADMIN. Cada card diz
        // o que o PDF DELE declara (falência e inventários: pedidos 158-161, 24/11/2026); ressalva lida
        // no documento do cível não é boilerplate comum.
        'certidao_tjms_criminal' => [
            'descricao' => 'Certidão criminal de 1º grau do TJMS (Ação Criminal). O pedido é protocolado na hora; '
                .'o tribunal não declara prazo.',
            'uf_escopo' => ['MS'],
            'uf_escopo_bloqueia' => false,
            // Certidão ESTADUAL não se recusa pela UF da sede (2026-09-30): consulta onde o
            // cliente quiser; a UF vira aviso. Mesma regra do TJAL/TJRS/TJRJ.
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos em Mato Grosso do Sul, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só MS, criminal',
                'peso' => 1,
                'texto' => 'Certidão do Tribunal de Justiça de Mato Grosso do Sul, AÇÃO CRIMINAL: cobre as '
                    .'comarcas do estado, pela sede do consultado. Não é certidão cível.',
            ], [
                'rotulo' => 'Sem SEEU',
                'peso' => 3,
                'nivel' => 'atencao',
                'leitura' => 'Não cobre execuções penais no SEEU. Exige certidão complementar de antecedentes criminais desse sistema.',
                'texto' => 'O PDF criminal do TJMS exclui processos de execução penal registrados no SEEU e exige certidão complementar de antecedentes criminais desse sistema. A consulta pública de processos não substitui essa certidão.',
            ]],
        ],
        'certidao_tjms_falencia' => [
            'descricao' => 'Certidão de falência, recuperação judicial e extrajudicial do TJMS. O pedido é '
                .'protocolado na hora; o tribunal não declara prazo, e a emissão automática costuma sair em minutos.',
            'uf_escopo' => ['MS'],
            'uf_escopo_bloqueia' => false,
            // Certidão ESTADUAL não se recusa pela UF da sede (2026-09-30): consulta onde o
            // cliente quiser; a UF vira aviso. Mesma regra do TJAL/TJRS/TJRJ.
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos em Mato Grosso do Sul, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só MS, falência',
                'peso' => 1,
                'texto' => 'Certidão do Tribunal de Justiça de Mato Grosso do Sul, FALÊNCIA, RECUPERAÇÃO JUDICIAL '
                    .'E EXTRAJUDICIAL, em 1ª instância, nos sistemas EPROC e SAJ: cobre todas as comarcas do '
                    .'estado. Não é a certidão cível de distribuição.',
            ], [
                // Aceito pelo Felipe em 24/11/2026: o cliente sabe antes da compra, e o PDF segue sem edição.
                'rotulo' => 'Solicitante no PDF',
                'peso' => 2,
                'texto' => 'O PDF traz a linha "Solicitado por" com o nome e o CPF mascarado do responsável pela '
                    .'OficialData, titular da conta gov.br que faz o pedido ao tribunal. O documento é entregue '
                    .'como o TJMS emite, sem edição, e a autenticidade se confere no portal do tribunal.',
            ]],
        ],
        'certidao_tjms_crime_militar' => [
            'descricao' => 'Certidão de crime militar do TJMS (Ação de Crime Militar). O pedido é protocolado na '
                .'hora; o tribunal não declara prazo.',
            'uf_escopo' => ['MS'],
            'uf_escopo_bloqueia' => false,
            // Certidão ESTADUAL não se recusa pela UF da sede (2026-09-30): consulta onde o
            // cliente quiser; a UF vira aviso. Mesma regra do TJAL/TJRS/TJRJ.
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos em Mato Grosso do Sul, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só MS, crime militar',
                'peso' => 1,
                'texto' => 'Certidão do Tribunal de Justiça de Mato Grosso do Sul, AÇÃO DE CRIME MILITAR: cobre '
                    .'as comarcas do estado, pela sede do consultado. Escopo estreito, não é a certidão '
                    .'criminal geral.',
            ]],
        ],
        'certidao_tjms_inventarios' => [
            'descricao' => 'Certidão de inventários e arrolamentos do TJMS. O pedido é protocolado na hora; o '
                .'tribunal não declara prazo, e a emissão automática costuma sair em minutos.',
            'uf_escopo' => ['MS'],
            'uf_escopo_bloqueia' => false,
            // Certidão ESTADUAL não se recusa pela UF da sede (2026-09-30): consulta onde o
            // cliente quiser; a UF vira aviso. Mesma regra do TJAL/TJRS/TJRJ.
            'uf_escopo_aviso' => 'A certidão cobre os processos distribuídos em Mato Grosso do Sul, vale para empresa de qualquer estado.',
            'tipos_pessoa' => ['PF', 'PJ'],
            'especificidades' => [[
                'rotulo' => 'Só MS, inventários',
                'peso' => 1,
                'texto' => 'Certidão do Tribunal de Justiça de Mato Grosso do Sul, INVENTÁRIOS E ARROLAMENTOS, em '
                    .'1ª instância, nos sistemas EPROC e SAJ: cobre todas as comarcas do estado.',
            ], [
                // Aceito pelo Felipe em 24/11/2026: o cliente sabe antes da compra, e o PDF segue sem edição.
                'rotulo' => 'Solicitante no PDF',
                'peso' => 2,
                'texto' => 'O PDF traz a linha "Solicitado por" com o nome e o CPF mascarado do responsável pela '
                    .'OficialData, titular da conta gov.br que faz o pedido ao tribunal. O documento é entregue '
                    .'como o TJMS emite, sem edição, e a autenticidade se confere no portal do tribunal.',
            ]],
        ],
        'falencias' => [
            'descricao' => 'Falências, recuperações judiciais e extrajudiciais no Banco Nacional de Falências e '
                .'Recuperações do TST.',
            'tipos_pessoa' => ['PJ'],
            'especificidades' => [[
                'rotulo' => 'Base, não certidão',
                'peso' => 3,
                'texto' => 'Consulta o Banco Nacional de Falências e Recuperações, base nacional '
                    .'alimentada pelos tribunais. É consulta a cadastro, não certidão do '
                    .'distribuidor: para instruir contrato ou processo, o documento aceito é a '
                    .'certidão da comarca da sede.',
            ]],
        ],
        'mandado_prisao' => [
            'descricao' => 'Se há mandado de prisão em aberto contra o CPF no Banco Nacional de Mandados de '
                .'Prisão (BNMP/CNJ).',
            'tipos_pessoa' => ['PF'],
            'especificidades' => [[
                'rotulo' => 'Não é antecedentes',
                'peso' => 3,
                'texto' => 'Lista mandado de prisão em aberto no BNMP/CNJ. Não é atestado de '
                    .'antecedentes nem certidão criminal: processo em curso, condenação já cumprida '
                    .'e inquérito não aparecem, só o mandado vigente registrado pelo tribunal.',
            ]],
        ],
        // O 2º GRAU cível — o único produto da família antiga que a nova não tem. A vitrine
        // precisa dizer as duas coisas que decidem a compra: que ela NÃO substitui a certidão de
        // 1º grau (são instâncias diferentes, e a due diligence pede as duas) e que o criminal de
        // 2º grau não existe por este caminho.
        // MPSP — a certidão do Ministério Público, por robô próprio. Não confundir com o
        // `mp_sp_inquerito_civil` (revenda InfoSimples): aquele LISTA inquéritos, este é o
        // DOCUMENTO com código de validação, que é o que um parecer anexa.
        'certidao_mpsp_civel' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão cível do Ministério Público de São Paulo sobre procedimentos '
                .'extrajudiciais, improbidade, meio ambiente, consumidor, saúde e urbanismo.',
            'especificidades' => [
                [
                    'rotulo' => 'Teor no documento',
                    'leitura' => 'O teor está no documento: o resultado não separa "consta" de "nada consta".',
                    'peso' => 4,
                    'texto' => 'A certidão sai em PDF com código de validação do MPSP, e o teor está '
                        .'nele. O resultado não traz "consta"/"nada consta" separado: confira no '
                        .'documento ou valide o código no portal do Ministério Público.',
                ],
                [
                    'rotulo' => 'Não é o inquérito',
                    'peso' => 3,
                    'texto' => 'A consulta de Inquérito Civil do MP-SP, no grupo de pesquisa processual, '
                        .'lista os procedimentos. Esta é a CERTIDÃO, o documento que se anexa a um '
                        .'parecer.',
                ],
                [
                    'rotulo' => 'Só o MP estadual',
                    'peso' => 3,
                    'texto' => 'É o Ministério Público do ESTADO de São Paulo. O federal (MPF) e o do '
                        .'trabalho (MPT) têm certidões próprias no catálogo.',
                ],
            ],
        ],
        // A irmã criminal. Card próprio porque é outra emissão e outro documento — o mesmo desenho
        // do par cível/criminal do TRF6 e do TJMG.
        'certidao_mpsp_criminal' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão criminal do Ministério Público de São Paulo: Notícias de Fato e '
                .'Procedimentos Investigatórios Criminais.',
            'especificidades' => [
                [
                    'rotulo' => 'Não é antecedente',
                    'leitura' => 'São procedimentos do Ministério Público, não é atestado de antecedentes criminais.',
                    'peso' => 4,
                    'texto' => 'É sobre procedimentos do Ministério Público, que investiga antes da ação '
                        .'penal. Não substitui o atestado de antecedentes criminais da Polícia nem a '
                        .'certidão de distribuição do tribunal, são três coisas diferentes.',
                ],
                [
                    'rotulo' => 'PF pede mais dados',
                    'peso' => 3,
                    'texto' => 'Para pessoa física a origem aceita nome + CPF, ou nome + data de nascimento '
                        .'+ nome da mãe. Sem esses dados no cadastro, o pedido pode ser recusado.',
                ],
            ],
        ],
        'certidao_tjsp_civel_2grau' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão de distribuição cível de 2º grau do TJSP (Tribunal de Justiça), '
                .'emitida em duas etapas: o pedido é protocolado e a certidão sai depois.',
            'requer_autenticacao' => true,
            'especificidades' => [
                [
                    'rotulo' => 'Não cobre 1º grau',
                    'complemento' => 'certidao_tjsp_civel',
                    'leitura' => 'Só o 2º grau: não responde pelas ações que correm nas comarcas (1º grau).',
                    'peso' => 4,
                    'texto' => 'É a instância recursal: traz o que corre no Tribunal de Justiça, não nas '
                        .'comarcas. A certidão de distribuição cível de 1º grau é outro card, e uma '
                        .'due diligence completa costuma exigir as duas.',
                ],
                [
                    // 🔴 Reescrita em 2026-09-10. O texto anterior dizia que "certidão criminal de
                    // 2º grau não sai por este caminho" — verdade sobre o CAMINHO, mas o comprador
                    // lia "não existe" e desistia de procurar. Ela existe, é gratuita, e agora tem
                    // card próprio (`certidao_tjsp_criminal_2grau`, por requerimento ao DEPRO).
                    'rotulo' => 'Só cível',
                    'peso' => 3,
                    'texto' => 'Este pedido cobre apenas a matéria cível: a origem não aceita instância '
                        .'no pedido criminal. A certidão criminal de 2º grau existe e é emitida por '
                        .'outro caminho, está no card próprio, ao lado deste.',
                ],
            ],
        ],
        // A50/A116 do checklist de antecessores. 🔴 Não é portal nem provedor: requerimento em
        // documento enviado ao DEPRO, 5 dias ÚTEIS, sem custas — ver `TjspCriminalSegundoGrauFonte`.
        'certidao_tjsp_criminal_2grau' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão de distribuição criminal de 2º grau do TJSP (Tribunal de Justiça), '
                .'requerida ao Departamento de Processamento de Segunda Instância. O pedido é '
                .'protocolado na hora e a certidão chega depois.',
            'especificidades' => [
                [
                    // A especificidade que justifica o card existir ao lado do criminal de 1º grau.
                    'rotulo' => 'Não cobre 1º grau',
                    'complemento' => 'certidao_tjsp_criminal',
                    'leitura' => 'Só o 2º grau: não responde pelas ações que correm nas comarcas (1º grau).',
                    'peso' => 4,
                    'texto' => 'É a instância recursal: traz o que corre no Tribunal de Justiça, não nas '
                        .'comarcas. A certidão de distribuição criminal de 1º grau é outro card, e uma '
                        .'due diligence completa costuma exigir as duas.',
                ],
                [
                    // 🔴 O prazo é a diferença material entre este card e todos os vizinhos: as
                    // outras certidões do TJSP saem em minutos. Quem compra sem ler isto acha que o
                    // pedido travou.
                    'rotulo' => 'Sai em 5 dias úteis',
                    'peso' => 4,
                    'texto' => 'O tribunal responde por e-mail em até 5 dias úteis, contados do primeiro '
                        .'dia útil seguinte ao pedido, não é uma certidão instantânea. Avisamos assim '
                        .'que ela sair, e o documento fica guardado em Meus Arquivos.',
                ],
                [
                    'rotulo' => 'Emitida por nome',
                    'leitura' => 'Pesquisa pelo nome: nome divergente do cadastro do tribunal pode trazer certidão de outra pessoa.',
                    'peso' => 3,
                    'texto' => 'O tribunal pesquisa pelo nome/razão social informado. Nome divergente do '
                        .'que consta no cadastro do órgão pode produzir certidão sobre outra pessoa, '
                        .'confira o nome do consultado antes de pedir.',
                ],
            ],
        ],
        'certidao_tjsp' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão cível de 1º grau do TJSP no sistema eproc (Comarcas e Turmas '
                .'Recursais), emitida em duas etapas: o pedido é protocolado e a certidão sai depois.',
            'especificidades' => [
                [
                    // 🔴 A especificidade mais importante do card, e a que justifica ele existir ao
                    // lado da irmã: sem este texto o comprador vê dois cards de "cível do TJSP" e
                    // escolhe UM, levando metade do acervo achando que levou tudo.
                    //
                    // ✅ Não é interpretação nossa: o PDF emitido IMPRIME a frase "Necessário
                    // complementar com a certidão de distribuição Cível em Geral – SAJ SGC."
                    // Conferido na certidão 2502822 (smoke pago de 2026-09-10).
                    'rotulo' => 'Complementa a do SAJ',
                    // PESO_ACAO, e a intenção já estava escrita no comentário acima: sem peso explícito o chip
                    // caía no default PESO_NOTA e o slot ia para "2 etapas" — justo no card cujo risco é o
                    // comprador levar metade do acervo. A irmã já declarava 4.
                    'peso' => 4,
                    'complemento' => 'certidao_tjsp_civel',
                    'leitura' => 'Só o acervo do eproc: o cível do SAJ exige a outra certidão do TJSP.',
                    'texto' => 'O acervo cível do TJSP está dividido em dois sistemas que não se '
                        .'enxergam. Esta certidão responde pelo eproc; a "Certidão de Distribuição '
                        .'Cível, SAJ" responde pelo outro. O próprio documento emitido diz, em '
                        .'letras: "Necessário complementar com a certidão de distribuição Cível em '
                        .'Geral, SAJ SGC". Para uma resposta completa sobre 1º grau, são as duas.',
                ],
                [
                    // 🔴 MEDIDO no PDF da 2502822, e é uma diferença REAL entre este produto e a
                    // irmã de 2º grau — que declara "polo ativo ou passivo". Esconder isso venderia
                    // como "nada consta" um silêncio que a origem nunca prometeu preencher.
                    // ≤20 chars: o chip do rodapé do card corta acima disso e um rótulo cortado
                    // informa menos que nada. Travado por `CoberturaChipsVitrineTest`.
                    'rotulo' => 'Réu, não autor',
                    'texto' => 'A certidão declara que não aponta ordinariamente os processos em que '
                        .'o pesquisado figura como AUTOR: ela responde por aquilo em que ele é '
                        .'acionado. Para quem investiga passivo é o que interessa; para levantar o '
                        .'que a pessoa move contra terceiros, a resposta é a pesquisa processual.',
                ],
                [
                    'rotulo' => 'Vale fora de SP',
                    'texto' => 'Ao contrário das certidões de comarca, esta pergunta se há processos '
                        .'correndo em São Paulo: o consultado pode ser de qualquer estado, e é '
                        .'justamente esse o caso que interessa investigar.',
                ],
                [
                    'rotulo' => 'Sem prazo do TJ',
                    'texto' => 'O pedido fica em andamento e a certidão é conferida automaticamente '
                        .'até sair. O TJSP não declara prazo de emissão, então não prometemos data.',
                ],
            ],
        ],
        // A52/A118 — a irmã CRIMINAL da `certidao_tjsp` acima: mesmo portal, mesma credencial,
        // slug `pedido-criminal` e sem `instancia`. ✅ PROVADA ponta a ponta em 2026-09-10
        // (certidão 2515707, R$ 0,52): saiu do eproc e o PDF manda complementar com a do SAJ.
        'certidao_tjsp_criminal_eproc' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão de distribuição de AÇÕES CRIMINAIS do TJSP no sistema eproc '
                .'(Comarcas e Turmas Recursais), emitida em duas etapas: o pedido é protocolado e a '
                .'certidão sai depois.',
            'especificidades' => [
                [
                    // 🔴 A especificidade que justifica o card existir ao lado da do SAJ — e ela
                    // NÃO é interpretação nossa: o PDF emitido IMPRIME a frase. Mesma estrutura do
                    // par cível, conferida na certidão 2515707 (smoke pago de 2026-09-10).
                    // ≤20 chars no rótulo: acima disso o chip do rodapé corta.
                    'rotulo' => 'Complementa a do SAJ',
                    'complemento' => 'certidao_tjsp_criminal',
                    'leitura' => 'Só o acervo do eproc: o criminal do SAJ exige a outra certidão do TJSP.',
                    'peso' => 4,
                    'texto' => 'O acervo criminal do TJSP está dividido em dois sistemas que não se '
                        .'enxergam. Esta certidão responde pelo eproc; a "Certidão de Distribuição '
                        .'Criminal (TJSP)" responde pelo SAJ. O próprio documento emitido diz, em '
                        .'letras: "Necessário complementar com a Certidão de Distribuição de Ações '
                        .'Criminais SAJ SGC". Para uma resposta completa sobre 1º grau, são as duas.',
                ],
                [
                    // Também impresso no PDF, em caixa alta — e é a pergunta que mais chega sobre
                    // certidão criminal. Omitir faria alguém usá-la para registro de candidatura.
                    'rotulo' => 'Não vale eleitoral',
                    'peso' => 3,
                    'texto' => 'O documento declara que NÃO vale para fins eleitorais. Ele abrange os '
                        .'feitos criminais, dos Juizados Especiais Criminais e das Turmas Recursais '
                        .'cadastrados no eproc, em todas as Comarcas e Foros do Estado de São Paulo.',
                ],
                [
                    // ✅ Medido: o alvo do smoke tem sede em DOURADOS/MS e a certidão saiu normal,
                    // cobrindo todas as comarcas de SP.
                    'rotulo' => 'Vale fora de SP',
                    'peso' => 2,
                    'texto' => 'Pergunta se há ações criminais correndo em São Paulo: o consultado '
                        .'pode ser de qualquer estado, e é justamente esse o caso que interessa '
                        .'investigar. Provado com alvo sediado em outro estado.',
                ],
                [
                    // ⚠️ O PDF identifica a PJ por NOME + RAIZ do CNPJ ("Raiz do CNPJ: 63.112.970"),
                    // não pelo número completo. Quem confere o documento precisa saber disso.
                    'rotulo' => 'Emitida por nome',
                    'leitura' => 'Pesquisa pelo nome: nome divergente do cadastro do tribunal pode trazer certidão de outra pessoa.',
                    'peso' => 2,
                    'texto' => 'O tribunal pesquisa pelo nome/razão social informado e o documento '
                        .'identifica a empresa pelo nome e pela RAIZ do CNPJ, não pelo número '
                        .'completo. Nome divergente do que consta no cadastro do órgão pode produzir '
                        .'certidão sobre outra pessoa, confira o nome do consultado antes de pedir.',
                ],
                [
                    'rotulo' => 'Só 1º grau',
                    'complemento' => 'certidao_tjsp_criminal_2grau',
                    'leitura' => 'Só o 1º grau: não responde pelo Tribunal de Justiça (2º grau).',
                    'peso' => 2,
                    'texto' => 'Responde pelas comarcas e turmas recursais, não pelo Tribunal de '
                        .'Justiça. A instância recursal é outro card ("Certidão de Distribuição '
                        .'Criminal, 2º grau"), e uma due diligence completa costuma exigir os dois.',
                ],
            ],
        ],
        // ── TJSP · certidões de DISTRIBUIÇÃO (família `pedido-certidao` → `obter-certidao`) ──
        //
        // 🟢 Não exigem GOV.BR nem certificado A1, e a etapa 2 está saudável na origem — as duas
        // coisas que faltam à `certidao_tjsp` acima. Enquanto o smoke pago não confirma o PDF, as
        // cinco ficam FORA de `fontes_publicas_liberadas`: aparecem no catálogo em manutenção,
        // `pronta()` = false, zero cobrança. Spec: docs/verticais/advocacia/certidoes-distribuicao-tjsp.md
        'certidao_tjsp_falencias' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão de distribuição de FALÊNCIAS, CONCORDATAS E RECUPERAÇÕES do TJSP, '
                .'emitida em duas etapas: o pedido é protocolado e a certidão sai depois.',
            'especificidades' => [
                [
                    'rotulo' => 'Certidão, não base',
                    'peso' => 4,
                    'texto' => 'É a certidão do distribuidor: documento autenticável: , não a consulta '
                        .'ao Banco Nacional de Falências do TST, que é a outra fonte do catálogo e '
                        .'serve como indício. Para instruir contrato ou processo, o aceito é este.',
                ],
                [
                    'rotulo' => 'Vale fora de SP',
                    'peso' => 3,
                    'texto' => 'Pergunta se há distribuições em São Paulo: o consultado pode ser de '
                        .'qualquer estado, e é justamente esse o caso que interessa investigar.',
                ],
                [
                    'rotulo' => 'A cível já cobre',
                    'peso' => 2,
                    'texto' => 'A Certidão de Distribuição Cível em Geral do TJSP abrange este mesmo '
                        .'alcance. Compre esta quando o destinatário exigir a certidão específica de '
                        .'falências pelo nome, em licitação e em cartório é o caso comum.',
                ],
            ],
        ],
        'certidao_tjsp_inventarios' => [
            'tipos_pessoa' => ['PF'],
            'descricao' => 'Certidão de distribuição de INVENTÁRIOS, ARROLAMENTOS E TESTAMENTOS do TJSP, '
                .'emitida em duas etapas.',
            'especificidades' => [[
                'rotulo' => 'Só pessoa física',
                'peso' => 3,
                'texto' => 'O objeto da distribuição é sucessão: inventário, arrolamento, testamento: , '
                    .'que não existe para pessoa jurídica.',
            ]],
        ],
        'certidao_tjsp_civel' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão de DISTRIBUIÇÃO CÍVEL EM GERAL do TJSP (SAJ SGC). É a mais ampla '
                .'da família: cobre ações cíveis, família e sucessões, falências e recuperações, '
                .'execuções fiscais e juizados especiais cíveis.',
            'especificidades' => [
                [
                    // Lido no PDF real (certidão 4276284, 2026-08-30). Sem este aviso o comprador
                    // leva as três e paga R$ 6,00 pelo que uma sozinha já cobre.
                    'rotulo' => 'Contém as outras 2',
                    'peso' => 4,
                    'texto' => 'O documento do TJSP declara que esta certidão abrange também '
                        .'falências/recuperações e sucessões, ou seja, contém o alcance das outras '
                        .'duas certidões cíveis do catálogo. Elas só valem à parte quando o '
                        .'destinatário exige a certidão ESPECÍFICA pelo nome (é comum em licitação '
                        .'e em cartório).',
                ],
                [
                    'rotulo' => 'Sem prazo do TJ',
                    'peso' => 3,
                    'texto' => 'O pedido fica em andamento e a certidão é conferida automaticamente até '
                        .'sair. Na prática o TJSP emitiu na primeira conferência, mas não declara prazo '
                        .', então não prometemos data.',
                ],
            ],
        ],
        'certidao_tjsp_criminal' => [
            // PJ entrou em 2026-09-10, DEPOIS da etapa 2 entregar: pedido 100242980 → certidão
            // 4557964, PDF aberto e conferido ("distribuições de AÇÕES CRIMINAIS ... NADA CONSTAR"
            // contra o CNPJ). O `['PF']` anterior era presunção nossa — a origem exige nome da mãe,
            // gênero e nascimento do RAMO PF, nunca do modelo.
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão de distribuição de AÇÕES CRIMINAIS do TJSP, emitida em duas etapas.',
            'especificidades' => [
                [
                    // ≤20 chars: acima disso o rodapé do card corta o rótulo, e rótulo cortado
                    // informa menos que nada. Os três dados estão no texto, que é o que o tooltip
                    // e o resultado exibem inteiro.
                    'rotulo' => 'Exige mãe e gênero',
                    'peso' => 4,
                    'texto' => 'A origem só protocola este modelo com gênero, nome da mãe e data de '
                        .'nascimento do consultado. Sem eles a consulta fica indisponível e NÃO é '
                        .'cobrada. A Certidão de Execução Criminal do TJSP cobre o lado penal sem '
                        .'exigir nenhum desses dados.',
                ],
                [
                    'rotulo' => 'Não é antecedente',
                    'leitura' => 'Certidão do tribunal sobre ações distribuídas, não é o atestado de antecedentes da SSP-SP.',
                    'peso' => 3,
                    'texto' => 'É certidão do TRIBUNAL, sobre ações distribuídas, não o atestado de '
                        .'antecedentes da SSP-SP, que é a outra consulta do catálogo e exige RG paulista.',
                ],
                [
                    // 🔴 O RECÍPROCO da "Complementa a do SAJ" da irmã do eproc, acrescentado em
                    // 2026-09-10 quando aquela passou a vender. Sem esta linha o comprador vê dois
                    // cards de "criminal do TJSP", escolhe UM e leva metade do acervo achando que
                    // levou tudo — foi exatamente o que aconteceu no par CÍVEL.
                    'rotulo' => 'Complementa a eproc',
                    'complemento' => 'certidao_tjsp_criminal_eproc',
                    'leitura' => 'Só o acervo do SAJ: o criminal do eproc exige a outra certidão do TJSP.',
                    'peso' => 4,
                    'texto' => 'O acervo criminal do TJSP está dividido em dois sistemas que não se '
                        .'enxergam. Esta certidão responde pelo SAJ; a "Certidão Criminal TJSP, '
                        .'eproc" responde pelo outro, e o documento dela manda, em letras, '
                        .'complementar com esta. Para uma resposta completa sobre 1º grau, são as duas.',
                ],
            ],
        ],
        'certidao_tjsp_execucao_penal' => [
            // Idem: pedido 100243044 → certidão 4558014, "distribuições de EXECUÇÕES CRIMINAIS".
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão de EXECUÇÃO CRIMINAL do TJSP, emitida em duas etapas.',
            'especificidades' => [[
                'rotulo' => 'Só CPF e nome',
                'peso' => 3,
                'texto' => 'É a porta de menor atrito do lado penal: não pede gênero, filiação nem '
                    .'data de nascimento, ao contrário da certidão de ações criminais.',
            ]],
        ],
        // A municipal de São Paulo, irmã da florestal em desenho e em natureza: requerimento pago,
        // análise humana, entrega por e-mail. Aqui o escopo BLOQUEIA, ao contrário da florestal —
        // e o motivo é o oposto: lá a obrigação segue a ATIVIDADE em Minas (empresa de fora pode
        // tê-la), aqui a certidão é sobre um IMÓVEL que só existe no município de São Paulo. Imóvel
        // de outra cidade não tem o que a SVMA certifique.
        // A31 do checklist de imóvel urbano. Gêmea próxima da SVMA logo abaixo — mesmo portal
        // (SP156), mesma chave (o Código de Contribuinte), mesma espera. Muda o balcão que emite
        // (subprefeitura) e o que se certifica (multa administrativa, não ambiental).
        'pref_sp_multas_unai' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'uf_escopo' => ['SP'],
            'descricao' => 'Certidão da Prefeitura de São Paulo atestando a situação de todas as '
                .'multas administrativas lançadas contra o imóvel, muro, calçada, limpeza e obra.',
            'documentos_label' => 'CPF/CNPJ + SQL do imóvel',
            'especificidades' => [
                [
                    'rotulo' => 'Dívida que segue',
                    'peso' => 5,
                    'texto' => 'Multa administrativa lançada contra o imóvel acompanha o bem, como o '
                        .'IPTU: quem compra herda o que estiver em aberto. A certidão é emitida por '
                        .'Código de Contribuinte: o número que aparece na Notificação de Lançamento '
                        .'do IPTU, , e é por ele que a prefeitura reúne todos os autos do imóvel.',
                ],
                [
                    'rotulo' => 'Taxa por página',
                    'peso' => 4,
                    'texto' => 'Diferente das outras certidões da prefeitura, esta é cobrada POR '
                        .'PÁGINA IMPRESSA, conforme a tabela pública: o valor final depende de '
                        .'quantos autos o imóvel tiver. O preço mostrado usa a estimativa da tabela e '
                        .'a taxa é repasse: quem fica com ela é a Prefeitura de São Paulo.',
                ],
                [
                    'rotulo' => 'Emite a subpref.',
                    'peso' => 3,
                    'texto' => 'Quem expede é a Subprefeitura da região do imóvel, e o prazo declarado '
                        .'é de 30 dias corridos a contar da confirmação do pagamento. Existe também '
                        .'um extrato, com a mesma informação e sem fé pública: o que se entrega aqui '
                        .'é a CERTIDÃO, que é a que instrui escritura.',
                ],
            ],
        ],

        'svma_certidao_ambiental' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'uf_escopo' => ['SP'],
            'descricao' => 'Certidão da Prefeitura de São Paulo atestando multas e denúncias ambientais '
                .'sobre o imóvel e seu titular.',
            'documentos_label' => 'CPF/CNPJ + SQL do imóvel',
            'especificidades' => [
                [
                    'rotulo' => 'É sobre o imóvel',
                    'peso' => 4,
                    'texto' => 'A prefeitura emite sobre um IMÓVEL: o requerimento exige o IPTU ou a '
                        .'matrícula, e é por eles que o endereço é identificado. Responde "este imóvel '
                        .'tem multa ambiental?", não "esta pessoa tem multa em qualquer lugar da cidade".',
                ],
                [
                    'rotulo' => 'Taxa da prefeitura',
                    'peso' => 3,
                    'texto' => 'O preço embute a taxa municipal, que é repasse: quem fica com ela é a '
                        .'Prefeitura de São Paulo. O prazo começa a correr da confirmação do pagamento.',
                ],
                [
                    'rotulo' => 'Só município de SP',
                    'peso' => 3,
                    'texto' => 'A SVMA é a secretaria do MUNICÍPIO de São Paulo. Imóvel de outra cidade, '
                        .'mesmo na Grande São Paulo, não é certificado por ela.',
                ],
            ],
        ],
        // A CERTIDÃO da CETESB — não confundir com `cetesb_licenciamento`/`cetesb_areas_contaminadas`,
        // que são fontes de DADO (espelho de consulta pública, sem autenticidade nem validade).
        'cartorio_pj_certidao' => [
            'tipos_pessoa' => ['PJ'],
            'descricao' => 'Certidão do Cartório de Registro Civil de Pessoa Jurídica (RCPJ), pela '
                .'Central ONRTDPJ: cobre o que a Junta não registra: sociedades simples, '
                .'associações, fundações e organizações religiosas.',
            'especificidades' => [
                [
                    // ≤ 20 chars, senão o rodapé do card corta.
                    'rotulo' => 'Não é a Junta',
                    'peso' => 3,
                    'texto' => 'O RCPJ e a Junta Comercial são registros DIFERENTES, não duas '
                        .'versões do mesmo. Sociedade empresária fica na Junta (peça a Certidão '
                        .'Simplificada da JUCESP); sociedade simples, associação, fundação e '
                        .'organização religiosa ficam no cartório, e é só aqui que elas aparecem.',
                ],
                [
                    'rotulo' => 'Atendida por pessoa',
                    'texto' => 'A central não tem porta automática para nós: o acesso por senha foi '
                        .'descontinuado e as outras duas portas exigem credencial pessoal. Cada '
                        .'pedido é requerido por uma pessoa da equipe, e a certidão chega por '
                        .'e-mail, por isso o prazo é de dias, não de minutos.',
                ],
                [
                    'rotulo' => 'Emolumento do estado',
                    'texto' => 'A certidão sai do cartório onde a PJ está registrada, e o '
                        .'emolumento é o da tabela DAQUELE estado, não o da sede do cliente. É '
                        .'repasse: quem fica com ele é o cartório.',
                ],
            ],
        ],
        'cetesb_cnd' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            // Escopo do ATO, não do domicílio — mesma decisão da florestal: a multa da CETESB é de
            // quem causou o dano EM São Paulo, e a empresa de fora com operação no estado é
            // justamente o caso que a due diligence quer achar. Avisa, não bloqueia.
            'uf_escopo' => ['SP'],
            'uf_escopo_bloqueia' => false,
            'uf_escopo_aviso' => 'vale pela atuação em São Paulo, não pela sede: peça se o alvo '
                .'opera, ou operou, atividade sujeita à fiscalização ambiental no estado.',
            'descricao' => 'Certidão Negativa de Débitos Financeiros da CETESB: atesta multa '
                .'ambiental estadual em aberto contra o CPF/CNPJ, com código de autenticidade.',
            'especificidades' => [
                [
                    'rotulo' => 'Grupo econômico',
                    'peso' => 3,
                    'texto' => 'A CETESB pesquisa pelo CNPJ BASE: havendo débito, a certidão traz as '
                        .'multas da matriz E de todas as filiais, qualquer que seja a unidade '
                        .'pedida. Um apontamento pode ser de outro estabelecimento do mesmo grupo.',
                ],
                [
                    // ≤ 20 chars: acima disso o rodapé do card corta e o rótulo informa menos
                    // que nada. A frase inteira mora no `texto`, que é o que sobra no
                    // resultado pós-compra, onde não há tooltip.
                    'rotulo' => 'Não é do imóvel',
                    'peso' => 2,
                    'texto' => 'A certidão responde por débito financeiro do documento consultado. '
                        .'A própria CETESB ressalva que ela não considera incorporações, cisões nem '
                        .'passivos ambientais preexistentes ligados a endereço ou imóvel, para o '
                        .'imóvel, o catálogo tem as áreas contaminadas por lote.',
                ],
                [
                    'rotulo' => 'Emolumento estadual',
                    'peso' => 4,
                    'texto' => 'O preço inclui o emolumento de 4 UFESP cobrado pela CETESB, que é '
                        .'repasse ao estado. Você é avisado quando a certidão sair, e ela fica '
                        .'guardada em Meus Arquivos.',
                ],
            ],
        ],
        'certidao_florestal_mg' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            // 🔴 O escopo é do ATO, não do domicílio do alvo (decisão do dono, 2026-08-31). A
            // Portaria IEF 114/2017 obriga quem explora, transporta ou consome produto florestal
            // EM MINAS — a serraria paulista com pátio em MG precisa da certidão tanto quanto a
            // mineira. Por isso `uf_escopo_bloqueia` é `false`: a UF aparece como AVISO antes do
            // pagamento e o cliente decide, em vez de a fonte sumir para quem tem a obrigação.
            'uf_escopo' => ['MG'],
            'uf_escopo_bloqueia' => false,
            // Frase própria porque o texto genérico do aviso ("pode não haver o que encontrar")
            // descreve fonte de LISTA, e aqui o que está em jogo é outra coisa: um requerimento
            // pago, de 30 dias, sobre uma atividade que o alvo pode simplesmente não ter no estado.
            'uf_escopo_aviso' => 'vale pela atividade florestal em Minas Gerais, não pela sede, '
                .'peça se o alvo explora, transporta ou consome produto florestal no estado.',
            'descricao' => 'Certidão de Regularidade Florestal do IEF de Minas Gerais: comprova a '
                .'inexistência de débito florestal junto ao órgão. Sai Negativa, Positiva ou '
                .'Positiva com efeitos de negativa, e vale 120 dias.',
            // O texto de manutenção saiu em 2026-08-31, quando a DAE foi achada na norma e a fonte
            // entrou em venda: dizer "em implantação, fechando o valor" ao lado de um preço real e
            // de um botão que cobra é mentir na tela. Se a fonte voltar para manutenção (DAE
            // zerada), o catálogo já tem motivo genérico — este campo é para explicação ESPECÍFICA.
            'especificidades' => [
                [
                    // O prazo é o do art. 12 da Portaria IEF 114/2017 e precisa aparecer ANTES da
                    // compra: é o dado que muda a decisão de quem tem audiência marcada.
                    'rotulo' => 'Até 30 dias',
                    'peso' => 4,
                    'texto' => 'O IEF emite esta certidão em até 30 dias: é prazo do órgão, fixado '
                        .'em portaria, não do OficialData. Você é avisado assim que ela ficar '
                        .'pronta, e ela fica guardada em Meus Arquivos. Para regularidade ambiental '
                        .'imediata, o catálogo tem as consultas do IBAMA e o CAR.',
                ],
                [
                    'rotulo' => 'Só Minas Gerais',
                    'peso' => 3,
                    'texto' => 'O IEF certifica a regularidade florestal no âmbito de MG. Para o '
                        .'ambiental federal, use as consultas do IBAMA; para São Paulo, a CETESB.',
                ],
                [
                    // ≤20 chars: acima disso o rodapé do card corta, e rótulo cortado informa menos
                    // que nada. A frase inteira segue no texto, que é o que o tooltip mostra.
                    'rotulo' => 'Vale 120 dias',
                    'peso' => 2,
                    'texto' => 'É certidão com fé pública e validade de 120 dias, contada da '
                        .'emissão pelo IEF, entra nos seus alertas de vencimento como as demais.',
                ],
            ],
        ],
        // Descrições do card do catálogo. A identidade visual do órgão fica separada em
        // config/orgaos.php; esta seção continua sendo só contrato editorial da fonte.
        'cadastro_pf' => [
            'descricao' => 'Situação do CPF na Receita Federal e o nome oficial da base, reusado por quem exige '
                .'grafia exata.',
        ],
        // 🔴 As duas especificidades de `obito` não são acabamento. A primeira é a razão de o
        // cliente NÃO poder levar isto a um inventário achando que resolve o papel; a segunda é a
        // única diferença palpável para o `ano_obito` que o `cadastro_pf` já entrega por R$ 0,20 —
        // sem ela, o comprador não entende por que pagaria de novo.
        'obito' => [
            'tipos_pessoa' => ['PF'],
            'descricao' => 'Se consta óbito para o CPF e em que data, sem exigir data de nascimento do '
                .'consultado.',
            'especificidades' => [
                [
                    'rotulo' => 'Não é a certidão',
                    'texto' => 'A consulta informa o óbito; a certidão de óbito que instrui inventário é '
                        .'emitida pelo cartório de registro civil.',
                ],
                [
                    'rotulo' => 'Data completa',
                    'texto' => 'A situação do CPF na Receita devolve só o ANO do óbito e exige a data de '
                        .'nascimento; aqui entra o CPF sozinho e volta a data.',
                ],
            ],
        ],
        'obito_registro' => [
            'tipos_pessoa' => ['PF'],
            'descricao' => 'Onde está o registro de óbito: cartório, livro e folha: a localização do '
                .'assento na base nacional do registro civil, sem emitir a certidão.',
            'especificidades' => [
                [
                    'rotulo' => 'Não é a certidão',
                    // PESO_ACAO: responde "é isto que você quer comprar?", a pergunta anterior a todas —
                    // mesma régua do "Não é certidão" das pesquisas processuais. Sem peso explícito caía no
                    // default PESO_NOTA e perdia o slot para o chip de prazo de entrega.
                    'peso' => 4,
                    'texto' => 'Aqui sai a LOCALIZAÇÃO do registro, não um documento com fé pública. '
                        .'Inventário, seguro e baixa de sócio pedem a certidão, o card ao lado.',
                ],
                [
                    'rotulo' => 'Preço único no país',
                    'texto' => 'A busca custa o mesmo em qualquer estado. Quem varia por UF é o emolumento, '
                        .'e ele só existe quando a certidão é emitida.',
                ],
                [
                    'rotulo' => 'Busca por nome e UF',
                    'texto' => 'A base do registro civil indexa por nome, não por CPF. Homônimo é possível: '
                        .'quando houver mais de um candidato, devolvemos todos em vez de escolher por você.',
                ],
            ],
        ],
        'certidao_obito' => [
            'tipos_pessoa' => ['PF'],
            'descricao' => 'A certidão de óbito emitida pelo cartório de registro civil: o documento '
                .'com fé pública que instrui inventário, seguro e baixa de sócio falecido.',
            // A UF aparece como ESCOPO porque decide o preço (emolumento de cartório varia ~10x
            // entre estados), não porque a fonte seja regional: a cobertura é nacional.
            'especificidades' => [
                [
                    'rotulo' => 'Preço varia por UF',
                    // `modal` transforma o chip em BOTÃO (painel `cobertura-certidao-obito`). Sem
                    // ele o rodapé desenha só o tooltip, e a pergunta que traz o comprador até
                    // aqui — "quanto custa no MEU estado?" — fica sem resposta clicável.
                    'modal' => 'certidao_obito',
                    'texto' => 'O emolumento é do cartório e é repasse: de R$ 18,60 (AL) a R$ 182,65 (PA). '
                        .'O valor exato aparece antes da compra, depois de escolhida a UF do óbito.',
                ],
                [
                    'rotulo' => 'A UF é a do óbito',
                    'texto' => 'O assento fica no cartório do lugar do falecimento ou do domicílio '
                        .'(art. 77 da Lei 6.015/73), não é a UF de nascimento nem a da sede.',
                ],
                [
                    'rotulo' => 'Sai em dias úteis',
                    'texto' => 'Acervo antigo pode exigir busca no cartório de origem: só São Paulo (1940) '
                        .'e Pernambuco (1976) declaram desde quando o acervo está indexado.',
                ],
                [
                    'rotulo' => 'Data ajuda a achar',
                    'texto' => 'Se você souber a data do falecimento, informe: a busca do assento é por '
                        .'nome e período, e a data encurta a procura. Sem ela o cartório busca assim mesmo.',
                ],
                [
                    'rotulo' => 'Já inclui a busca',
                    // 🔴 A busca vai no preço mesmo quando o cliente sabe o cartório: é a conferência
                    // do assento ANTES de pagar o emolumento, e é ela que evita comprar a certidão de
                    // um homônimo — erro que custa o emolumento inteiro e não tem estorno na origem.
                    // Quem só quer localizar o registro compra a busca sozinha, no card ao lado.
                    'texto' => 'O preço já traz a conferência do assento no cartório certo. Se você só '
                        .'precisa saber ONDE o óbito foi registrado, o card de busca sai bem mais barato.',
                ],
            ],
        ],
        // Sensível: parente é terceiro que não é parte. A vitrine precisa dizer as duas coisas que
        // decidem a compra — que ela CONTÉM a consulta barata (senão o cliente soma as duas) e que
        // o parentesco não é prova de filiação (senão vai ao juízo com uma base revendida).
        'obito_parentescos' => [
            'tipos_pessoa' => ['PF'],
            'descricao' => 'Óbito do titular somado à rede familiar com CPF e grau de parentesco, e às '
                .'sociedades em que ele figura.',
            // Mesma decisão de 2026-09-02 da `historico_veicular`: custo de contrato, não medido, e
            // o desta é o mais frouxo do catálogo ("~R$ 1,44"). Ela já estava atrás do gate LGPD
            // (`ADVOCACIA_OBITO_PARENTESCOS_HABILITADO=false`); o motivo abaixo faz o card DIZER
            // por que não vende, em vez de aparecer mudo.
            'motivo_manutencao' => 'Fora de venda enquanto revisamos o custo do provedor.',
            'especificidades' => [
                [
                    'rotulo' => 'Contém o óbito',
                    'texto' => 'Responde o mesmo que a consulta de Óbito por CPF. Não é preciso comprar as '
                        .'duas para o mesmo consultado.',
                ],
                [
                    'rotulo' => 'Indício',
                    'texto' => 'O grau vem de base cadastral revendida. Quem prova filiação e sucessão é a '
                        .'certidão do registro civil.',
                ],
                [
                    'rotulo' => 'Sem datas de sócio',
                    'texto' => 'As sociedades vêm sem data de entrada e saída do sócio: para datar a saída, '
                        .'a consulta é a de Vínculos societários.',
                ],
            ],
        ],
        'quitacao_eleitoral' => [
            'descricao' => 'Se o eleitor está quite com a Justiça Eleitoral, com título, zona/seção e município '
                .'de domicílio.',
        ],
        'antecedentes_pf' => [
            'descricao' => 'Certidão de antecedentes criminais da Polícia Federal, com abrangência nacional.',
        ],
        'certidao_tcu' => [
            'descricao' => 'Certidão consolidada do TCU: numa emissão, licitantes inidôneos (TCU), improbidade '
                .'(CNJ), CEIS e CNEP.',
        ],
        'cadastro' => [
            'descricao' => 'Ficha do CNPJ na Receita Federal: razão social, situação, endereço, CNAEs e quadro '
                .'societário, e o raio-X tributário da mesma ficha: regime, histórico no Simples, '
                .'CNAEs secundários, QSA detalhado e parecer.',
        ],
        // Fora da vitrine desde 2026-09-03 (ver `grupos.fiscal`). A entrada fica para as telas que
        // renderizam lote antigo pela chave — descrição no passado, para ninguém procurar o card.
        'analise_fiscal' => [
            'descricao' => 'Raio-X tributário da ficha da Receita: hoje incluído na Situação Cadastral, '
                .'sem custo.',
        ],
        'cnd_estadual_propria' => [
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Emissão própria por UF, em teste administrativo. Informe uma UF. '
                .'Disponível conforme o escopo e a infraestrutura de cada estado; sem fallback pago.',
        ],
        'cnd_estadual' => [
            // PF planejada: a unificada aceita `cpf` (contrato 2026-08-22). O checkbox só habilita
            // quando a chave entrar em `ADVOCACIA_FONTES_PF_LIBERADAS` — até lá a vitrine mostra
            // como em manutenção para pessoa física, em vez de esconder.
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão de débitos estaduais na SEFAZ da UF do consultado. Em SP, o piloto da Certidão Única SEFAZ/PGE-SP (SIDEB) abrange débitos tributários inscritos e não inscritos e débitos não tributários inscritos em dívida ativa.',
        ],
        'cnd_municipal' => [
            // PF planejada, com cobertura MENOR que a de PJ: só os municípios cujo contrato traz
            // `cpf` (`consultas.cnd_municipal.slugs_pf`). Ver `CndMunicipalFonte::aplicavelPara`.
            'tipos_pessoa' => ['PF', 'PJ'],
            'descricao' => 'Certidão de débitos mobiliários na prefeitura do município do consultado. '
                .'Nos municípios fora da cobertura do provedor a certidão sai direto no sistema da '
                .'prefeitura, com chave de autenticidade e QR de validação.',
            'especificidades' => [[
                // Chip de COBERTURA: o `modal` é o que o transforma em botão que abre o painel
                // pesquisável (`$coberturaModais` em `_catalogo-fontes`), e o rótulo renderizado é a
                // contagem viva dos dois caminhos, não este texto. Era um `@if` hardcoded no blade
                // até 2026-08-27; virou declaração quando a cobertura passou a ser fundida.
                'rotulo' => 'Cobertura parcial',
                'modal' => 'cnd_municipal',
                'peso' => 3,
                'texto' => 'A cobertura é parcial e a cidade vem do cadastro do consultado. Fora da '
                    .'lista a consulta devolve indisponível, e não cobra.',
            ]],
        ],
        'sintegra' => [
            'descricao' => 'Inscrição estadual e situação do contribuinte de ICMS no SINTEGRA da UF.',
        ],
    ],

    // Preço do GRATUITO por categoria (Felipe, 2026-10-06, depois de comparar concorrentes que
    // vendem pela tela: Jusfy R$ 2,99/consulta, Judit R$ 4/processo, despachante ~R$ 39/certidão,
    // "localizar pessoa" R$ 22–70). Os planos pagos derivam por desconto percentual
    // (`margem_avulsa` tipo desconto). Preço próprio MAIOR em `precos` vence; `precos` = 0 segue
    // grátis; override do admin (`fonte_precos`) vence tudo. Categoria: fonte sensível =
    // investigação; `fonte_etapa` certidoes_* = certidões; processual = processos; resto = simples.
    // Piso de margem do desconto dos planos (2026-10-08): o preço nunca fica abaixo do custo +
    // este percentual. Fonte de custo VARIÁVEL declara o custo máximo em `custo_maximo`.
    'margem_minima_pct' => 20,
    // Imposto + taxa do gateway (Asaas) sobre a VENDA, em % (estimativa da escada 2026-10 — confirmar a
    // alíquota real com o contador). Acordo "preço de custo" com `custo_com_impostos` cobra
    // custo ÷ (1 − este %), que é o ponto de equilíbrio: o líquido da venda paga o fornecedor e mais
    // nada. Sem a marca, o custo puro perde este percentual em cada consulta paga.
    'custo_impostos_taxas_pct' => (float) env('ADVOCACIA_CUSTO_IMPOSTOS_TAXAS_PCT', 15),
    // Cota dos planos antigos. Só CADIN Nacional permanece na cesta. A consulta com datas
    // conserva a regra própria e nunca substitui automaticamente uma escolha anterior.
    'cesta_protesto_divida' => ['cadin_nacional'],
    'custo_maximo' => [
        // CEAT em ciclo: custo medido de solver; não confundir com preço do produto.
        'ceat_trt_direta' => 0.015,
        'ceat_trt_digital_direta' => 0.015,
        // PJe TJBA por partes: até 40 captchas Tencent (~R$ 1,60) num advogado grande.
        'tjba_pje_primeiro_grau' => 1.60,
        'tjba_pje_segundo_grau' => 1.60,
    ],

    'preco_gratuito_por_categoria' => [
        'investigacao' => 9.90,
        'certidoes' => 4.90,
        'processos' => 3.90,
        'simples' => 2.99,
    ],

    // Preço único da busca processual (Felipe, 10/11/2026): o tribunal por CPF/CNPJ custa igual no
    // catálogo, na busca, no relatório e na vigilância, e 1 busca gasta 1 da cota. Só robô nosso
    // com busca por documento (`BuscaProcessual::abrange`). Desligada = regra anterior.
    // Spec: docs/produtos/monitoramento-processos/preco-unico-busca-processual.md.
    'busca_processual' => [
        'preco_unico' => (bool) env('BUSCA_PROCESSUAL_PRECO_UNICO', false),
        'preco_tribunal' => 0.25,
        'piso_nao_assinante' => 1.00,
        'margem_busca' => 0.10,
    ],

    'precos' => [
        // Certidão de débitos do imóvel (IPTU), Felipe, 26/11/2026: R$ 4,90, a faixa da CND
        // municipal da pessoa. Sem esta linha a etapa `imoveis` a põe na categoria `simples`
        // (R$ 2,99). Origem gratuita; custo nosso ~R$ 0,01 de captcha.
        'cnd_imovel_municipal' => 4.90,
        'situacao_fiscal_imovel' => 2.99,
        // TJES: mesmo preço único das demais certidões de tribunal (decisão de 2026-09-18).
        'certidao_tjsc_civel_1g' => 1.00,
        'certidao_tjsc_civel_2g' => 1.00,
        'certidao_tjes' => 1.00,
        'certidao_tjes_civel_2g' => 1.00,
        'certidao_tjes_criminal_2g' => 1.00,
        'certidao_tjpa_civel' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJPA_CIVEL', 1.00),
        'certidao_tjto_civel_1g' => 1.00,
        'certidao_tjto_criminal_1g' => 1.00,
        'certidao_tjto_falencia_1g' => 1.00,
        'certidao_tjto_execucao_fiscal_1g' => 1.00,
        'certidao_tjto_geral_1g' => 1.00,
        'certidao_tjto_tutela_curatela_1g' => 1.00,
        'certidao_tjto_civel_2g' => 1.00,
        'certidao_tjto_criminal_2g' => 1.00,
        'certidao_tjto_geral_2g' => 1.00,
        // Consulta cadastral (situação + raio-X tributário) é GRÁTIS (minhareceita, custo zero) —
        // plano Gratuito.
        'cadastro' => 0.00,
        // PJe TJBA: preço da categoria processos (`preco_gratuito_por_categoria`), desde 2026-10-06.
        // Gratuita na plataforma; PricingCatalogService limita a 15 grátis por dia para quem não assina.
        'participacao_societaria' => 0.00,
        // Chave LEGADA (2026-09-03): a Análise Fiscal virou parte do cadastro grátis e saiu da
        // vitrine. Preço 0 aqui porque 5 lotes, 3 kits e os presets ainda carregam a chave — sem
        // esta linha ela cairia no `preco_fonte_default` de R$ 1,00 e cobraria por nada.
        'analise_fiscal' => 0.00,
        // CCC (SVRS): origem gratuita. Preço de venda ainda não decidido — R$ 0 na janela de admin.
        'ccc_ie' => 0.00,
        // Localizar pessoa (Felipe, 18/12/2026): R$ 19,90 avulso, o dobro da categoria `investigacao`.
        // A cota dos planos não muda; fora dela, o desconto do plano incide sobre este preço.
        'investigativa_cpf' => 19.90,
        // 🔴 R$ 9,90 (18/12/2026; era R$ 1,00) é o MESMO preço que `BuscarCpfPorNome` cobra dentro da investigação
        // (`telegram.skynet.precos.nome`). Os dois caminhos fazem a mesma chamada ao mesmo bot;
        // divergir aqui faria a superfície escolhida mudar o preço da pergunta.
        'busca_cpf_por_nome' => 9.90,
        // Mesma ponte, mesmo plano do bot, mesma chamada única: R$ 1,00 nas duas. Preço diferente
        // entre elas sugeriria qualidade diferente de dado, e o que muda é a PERGUNTA, não o custo.
        'titular_telefone' => 1.00,
        'titular_email' => 1.00,
        // Confirmação de proprietário pela placa (Skynet). Preço CHEIO (sem assinatura); a escada
        // por tier está em `precos_por_plano`. Decisão comercial do Felipe em 2026-08-27.
        'confirmacao_veicular' => 1.00,
        // 'cnd_municipal' => 1.50,  // exemplo de override pontual

        // 🔴 Preço DINÂMICO de verdade: `PesquisaPreviaBensFonte` implementa `FontePrecoDinamico` e
        // o valor real sai do EMOLUMENTO da UF (SP R$ 7,62 × RJ R$ 122,39 na origem — 16x). Este
        // número é só o piso da vitrine ("a partir de"), calculado sobre a UF mais barata medida.
        // Quem cobra é `precoPara()`, e UF sem emolumento conhecido não é vendida.
        'pesquisa_previa_bens' => 12.19,

        /*
         * 🔴 **PREÇO ÚNICO de R$ 1,00 em TODA certidão de tribunal** — decisão do Felipe em
         * 2026-09-18: *"padroniza tudo um real"*, para o catálogo ficar consistente.
         *
         * Estas linhas eram R$ 2,00, e a justificativa tinha VALIDADE: *"fonte de 2 etapas custa ≥2
         * chamadas pagas (pedido + N conferências ~R$ 0,24), não cabe no R$ 1,00 das single-call"*.
         * Ela caiu por dois motivos medidos:
         *
         *  1. **A conferência saiu da revenda** (pendência #38, 2026-09-18): o `obter-cert-1grau` de
         *     R$ 0,24 deixou de ser chamado e o ciclo do TJSP caiu de R$ 0,52 para R$ 0,28 — menos
         *     que a metade do que justificava o dobro do preço;
         *  2. **as `*_direta` nunca foram revenda**: são robô nosso, custo ~R$ 0,00, e cobravam o
         *     mesmo que a revenda paga enquanto as irmãs (TJBA, TJRJ, TJDFT) cobravam R$ 1,00.
         *
         * ⚠️ **A margem menor é conhecida e aceita**: a `certidao_tjsc` custa R$ 0,66 de ciclo (a
         * que mais confere antes de liberar) e passa a 34% de margem — a pior do catálogo, e ainda
         * positiva. Medido antes da decisão; o SC continua sendo o candidato a virar fonte própria,
         * e aí a margem sobe sozinha (pedir exige gov.br OURO/PRATA — ver a pendência de admin).
         */
        'certidao_tjms' => 1.00,
        'certidao_tjms_criminal' => 1.00,
        'certidao_tjms_falencia' => 1.00,
        'certidao_tjms_crime_militar' => 1.00,
        'certidao_tjms_inventarios' => 1.00,
        'certidao_tjal_civel' => 1.00,
        // R$ 1,00: origem gratuita, sem captcha — o ciclo do TJRS custa R$ 0,00.
        'certidao_tjrs_civel' => 1.00,
        'certidao_tjrs_falencia' => 1.00,
        'certidao_tjrs_familia' => 1.00,
        'certidao_tjrs_orfanologica' => 1.00,
        'certidao_tjrs_insolvencia' => 1.00,
        'certidao_tjrs_execucao_patrimonial' => 1.00,
        'certidao_tjrs_execucao_fiscal' => 1.00,
        'certidao_tjrs_folha_corrida' => 1.00,
        'certidao_tjrs_criminal' => 1.00,
        'certidao_tjrs_inelegibilidade_criminal' => 1.00,
        'certidao_tjrs_inelegibilidade_civel' => 1.00,
        // R$ 1,00: origem gratuita, síncrona e sem captcha — o ciclo do TJBA custa R$ 0,00.
        'certidao_tjba_civel' => 1.00,
        'certidao_tjba_falencia' => 1.00,
        'certidao_tjba_criminal' => 1.00,
        'certidao_tjba_criminal_2g' => 1.00,
        'certidao_tjba_juizado_civel' => 1.00,
        'certidao_tjba_inventario' => 1.00,
        'certidao_tjba_interdicao' => 1.00,
        'certidao_tjba_eleitoral_2g' => 1.00,
        'certidao_tjba_juizado_criminal' => 1.00,
        'certidao_tjmt_civel' => 1.00,
        'certidao_tjmt_criminal' => 1.00,
        'certidao_tjmt_civel_2g' => 1.00,
        'certidao_tjmt_criminal_2g' => 1.00,
        'certidao_tjmt_eleitoral_1g' => 1.00,
        'certidao_tjmt_eleitoral_2g' => 1.00,
        // R$ 1,00: origem gratuita, síncrona e sem captcha — o ciclo do TJDFT custa R$ 0,00.
        'certidao_tjdft_civel' => 1.00,
        'certidao_tjdft_falencia' => 1.00,
        'certidao_tjdft_criminal' => 1.00,
        'certidao_tjdft_especial' => 1.00,
        // R$ 1,00, e NÃO os R$ 2,00 da vendida `certidao_tjrj`: aquele preço existe porque cada
        // conferência da revenda era chamada paga. Aqui a etapa 2 é HTTP puro e gratuito, e o
        // ciclo inteiro custa um token de captcha.
        'certidao_tjrj_civel' => 1.00,
        'certidao_tjrj_falencia' => 1.00,
        'certidao_tjrj_criminal' => 1.00,
        'certidao_tjrj_fazendaria' => 1.00,
        'certidao_tjal_criminal' => 1.00,
        'certidao_tjal_falencia' => 1.00,
        'certidao_tjsp' => 1.00, // idem: pedido + N conferências
        /*
         * ✅ A gêmea de 2º GRAU — ausente até 2026-09-14 (pendência #20), e estava VENDENDO a
         * R$ 1,00, metade da irmã IDÊNTICA logo acima, contra um ciclo que custa R$ 0,52.
         *
         * 🔴 Não é uma fonte parecida: `TjspCertidaoCivelSegundoGrauFonte` estende a mesma classe da
         * `certidao_tjsp` e só crava `instancia = '2'` — mesmos dois slugs pagos, mesma fatura. A
         * única diferença é o produto que sai.
         *
         * ⚠️ Como em toda linha deste bloco, esta é o PREÇO DE VENDA e não se confunde com
         * `consultas.fontes.*`, que alimenta `custoCreditos()` ([[feedback-preco-venda-nao-e-chave-de-execucao]]).
         * A ausência aqui não dava erro nenhum: caía no default de R$ 1,00, em silêncio.
         */
        'certidao_tjsp_civel_2grau' => 1.00,
        // A irmã criminal do eproc faz a MESMA conta: `pedido-criminal` R$ 0,28 + N conferências.
        // 🔴 Esta linha é o PREÇO DE VENDA e não é a mesma coisa que `consultas.fontes.*`, que
        // alimenta `custoCreditos()`: sem ela o card caía no default de R$ 1,00 e anunciava metade
        // do preço que a fonte declara ([[feedback-preco-venda-nao-e-chave-de-execucao]]).
        'certidao_tjsp_criminal_eproc' => 1.00,
        'certidao_tjsc' => 1.00,
        // Distribuição do TJSP: mesma conta de 2 etapas (pedido + N conferências de R$ 0,20).
        'certidao_tjsp_falencias' => 1.00,
        'certidao_tjsp_inventarios' => 1.00,
        'certidao_tjsp_civel' => 1.00,
        'certidao_tjsp_criminal' => 1.00,
        'certidao_tjsp_execucao_penal' => 1.00,

        // CGU CNC: 1 chamada só, mas entrega DOCUMENTO (código de controle + validade + comprovante)
        // no lugar do print de consulta que `ceis`/`cnep` devolvem. Preço próprio porque é produto
        // diferente, não porque custa mais — o custo InfoSimples é o mesmo ~R$ 0,24. Sem isso, a
        // consolidada canibalizaria `ceis` + `cnep` (R$ 1,00 cada) entregando mais por menos.
        'cgu_cnc' => 2.00,
        'cgu_cnc_agente_publico' => 2.00,

        // Protestos nacionais com datas (Sollos #217), preço cheio do Gratuito.
        'protestos' => 9.90,
        // CADIN Nacional pela Sollos (#52/#59, custo R$ 0,19), 2026-10-07.
        'cadin_nacional' => 2.99,
        // Bureau de crédito pela Sollos: score PF/PJ (custo 0,89 / 1,29) a R$ 9,90 desde 2026-10-08
        // (mercado: SPC R$ 11,90+, Serasa R$ 35, risco CNPJ R$ 11,30+). O cadastro Quod (custo até
        // 0,79) traz o endereço com data e vale como localização: R$ 9,90 desde 18/12/2026
        // (Felipe; era R$ 2,99). Preço CHEIO (Gratuito).
        'credito_score_pf' => 9.90,
        'credito_score_pj' => 9.90,
        'quod_restritivo_acoes' => 2.99, // venda avulsa no Estúdio
        'serasa' => 9.90, // provisório, preço em aberto
        'cadastro_quod' => 9.90,
        'renda_presumida' => 2.99,

        // Histórico Veicular Nacional (Direct Data, custo de tabela R$ 1,80). Fora do padrão
        // de R$ 1,00 pelo mesmo motivo do `protestos`: o custo é próprio e alto demais para o
        // piso da categoria InfoSimples. Preço CHEIO (sem assinatura); a escada por tier está
        // em `precos_por_plano`.
        'historico_veicular' => 4.90,

        // Óbito e Parentesco (Direct Data `AML`, custo de tabela R$ 1,44). Fora do padrão de
        // R$ 1,00 pelo mesmo motivo das duas acima: custo próprio e alto demais para o piso da
        // categoria InfoSimples. Preço CHEIO; a escada por tier está em `precos_por_plano`.
        // ⚠️ A irmã `obito` fica no default de R$ 1,00 (`preco_fonte_default`) de propósito: a
        // R$ 0,36 de custo ela cabe no padrão, e um preço próprio só faria a triagem parecer cara
        // ao lado desta — que é justamente o degrau que se quer vender.
        'obito_parentescos' => 3.90,
    ],

    // Escada de preço POR FONTE e por TIER de assinatura. Eixo separado do
    // `preco_avulsa_infosimples` (um número por plano para toda a categoria InfoSimples): existe
    // para a fonte de custo alto e próprio, que fica em `preco_plano_excecoes` para escapar do piso
    // de R$ 0,40 — mas escapar do piso não pode significar perder o benefício de plano, que é o
    // incentivo de subida de tier.
    //
    // 🔴 **A chave é o `codigo` do plano, não o nome exibido, e os dois DIVERGEM no catálogo
    // atual:** `enterprise` é o "Corporativo", `corporativo` é o "Escritório" e `escritorio` é o
    // "Equipe". Escrever pelo nome da tela inverteria dois tiers em silêncio, e quem paga o plano
    // mais caro receberia o preço do intermediário. Conferir em `subscription_plans.codigo` antes
    // de mexer.
    //
    // Plano ausente do mapa cai no preço cheio de `precos` acima — ausência nunca vira desconto.
    // Resolve em `App\Support\Consultas\PrecoFontePorPlanoResolver`.
    /*
    |--------------------------------------------------------------------------
    | Custo REAL por chamada, por fonte — o que sai do nosso caixa
    |--------------------------------------------------------------------------
    |
    | 🔴 Não é preço: é CUSTO. Cada número aqui foi medido no `header.price` que a InfoSimples
    | devolve na própria resposta (log `InfoSimples consulta`), não estimado. A rodada de
    | 2026-09-02 mostrou que o "R$ 0,20 por varredura" repetido nos comentários do produto é falso
    | para o TJRJ, que cobra R$ 0,24 — 20% acima do que a conta de margem assumia.
    |
    | Serve ao plano AO CUSTO (`planos_ao_custo`): no topo da escada o cliente paga exatamente o
    | que a consulta custa, e por isso o número precisa ser o real da fonte, não uma média.
    |
    | ⚠️ **Fonte ausente aqui não vale zero.** Quem não está mapeado cai no preço fixo do plano
    | (`capabilities.preco_varredura_processo`), que é maior que qualquer custo conhecido — errar
    | para cima é perder margem, errar para baixo é vender abaixo do custo.
    |
    | ⚠️ As fontes de ROBÔ PRÓPRIO não entram: elas custam R$ 0,00 e já têm escada em
    | `precos_por_plano`, que é consultada antes desta tabela.
    */
    'custo_provedor' => [
        // Certidões SAJ diretas (TJSP/TJMS): protocolo com reCAPTCHA v3 no CapSolver (~US$ 1 por mil)
        // + conferência por HTTP grátis. Lido por `CustoFonte` quando o pedido direto está ligado.
        'certidao_tjsp_civel_direta' => 0.01,
        'certidao_tjsp_falencias_direta' => 0.01,
        'certidao_tjsp_inventarios_direta' => 0.01,
        'certidao_tjsp_criminal_direta' => 0.01,
        'certidao_tjsp_execucao_penal_direta' => 0.01,
        'certidao_tjms_direta' => 0.00, // portal eproc (23/11/2026): sem captcha e sem provedor
        // ═══ Medido em 2026-09-02 por `php artisan advocacia:custos-medidos` ═══
        //
        // 73 fontes, sobre todos os logs retidos. O comando NÃO escreve aqui de propósito: preço de
        // cliente que se atualiza sozinho a partir de log é preço que ninguém revisou. Rode-o de
        // novo depois de ligar fonte nova e cole o que ele imprimir — ele marca DIVERGE quando a
        // origem remarcou e FALTA quando a fonte ainda não tem linha.
        //
        // ⚠️ **Fonte de DUAS ETAPAS não está aqui e não pode entrar**: `certidao_tjsp`,
        // `certidao_tjrj`, `certidao_tjms`, `certidao_tjsc`, `certidao_tjsp_falencias`,
        // `registradores_certidao` e `registradores_matricula` gastam pedido + N conferências +
        // download, e o número medido é o de UMA etapa. Elas seguem no preço fixo do plano, que
        // cobre o ciclo inteiro. O comando as separa sozinho.
        //
        // ⚠️ O valor é o MAIOR preço visto, não a média: o mês que vem pode ser o pior caso.
        'antecedentes_pf' => 0.24, // 8 chamada(s) paga(s)
        'antecedentes_sp' => 0.24, // 2 chamada(s) paga(s)
        'bcb_valores_receber' => 0.20, // 6 chamada(s) paga(s)
        'cadastro_pf' => 0.24, // 12 chamada(s) paga(s)
        'cade_processos' => 0.24, // 2 chamada(s) paga(s)
        'cafir_imovel' => 0.26, // 1 chamada(s) paga(s)
        'car_demonstrativo' => 0.24, // 1 chamada(s) paga(s)
        'mapa_propriedade' => 0.0,
        'valor_imovel_vendas' => 0.0,
        'car_imovel' => 0.20, // 1 chamada(s) paga(s)
        'cib_imovel' => 0.04, // captcha do login do portal, rateado (atendente próprio)
        'rfb_representacao_penal' => 0.00, // portal público da Receita, sem captcha
        'carf_processo' => 0.20, // 3 chamada(s) paga(s)
        'garantia_safra' => 0.00,
        'ceaf' => 0.24, // 1 chamada(s) paga(s)
        'ceis' => 0.24, // 5 chamada(s) paga(s)
        'cepim' => 0.24, // 1 chamada(s) paga(s)
        // 🟢 Caminho direto medido em 2026-09-28 (`certidao_mpf_direta`, robô no portal do MPF):
        // R$ 0,00 de provedor. Ledger da revenda até ali: 26 chamadas, média R$ 0,252, máx R$ 0,26.
        'certidao_mpf' => 0.26, // 5 chamada(s) paga(s)
        // 🟢 Caminho direto medido em 2026-09-28 (`certidao_mpt_direta`, site da PRT): só o reCAPTCHA
        // comprado, ~R$ 0,01–0,02. Ledger da revenda até ali: 5 chamadas, média R$ 0,22.
        'certidao_mpt' => 0.24, // 4 chamada(s) paga(s)
        // 🟢 Caminho direto LIGADO em 2026-09-28 (`certidao_stj_direta`, formulário público do STJ):
        // R$ 0,00 de provedor. Ledger da revenda até ali: 30 chamadas, média R$ 0,187, máx R$ 0,20.
        'certidao_stj' => 0.20, // 5 chamada(s) paga(s)
        'certidao_tcu' => 0.20, // 2 chamada(s) paga(s)
        // 🟢 Caminho direto medido em 2026-09-27 (`certidao_trf_direta`, robô no portal do CJF):
        // R$ 0,00 de provedor — certidão gratuita, reCAPTCHA v3 desligado no front, sem proxy.
        // Ledger da revenda até ali: 33 chamadas, média R$ 0,228, máx R$ 0,24. Estas duas linhas
        // caem para 0,00 quando as `*_direta` entrarem em `fontes_publicas_liberadas` — mas só para
        // CNPJ: PF segue pela revenda até ser provada (`CertidaoTrfDiretaFonteBase`).
        'certidao_trf' => 0.24, // 10 chamada(s) paga(s)
        'certidao_trf_criminal' => 0.24, // mesmo `tribunal/trf/cert-unificada` da cível
        'certidao_trf_eleitoral' => 0.00, // robô próprio no portal do CJF, sem captcha nem proxy (2026-09-28)
        // 🟢 Caminhos diretos NO AR em 2026-09-29 (`certidao_trf3_direta`, `certidao_trf6_*_direta`): R$ 0,00
        // de provedor. A revenda do TRF3 está pausada; a do TRF6 consultava só o portal do PJe.
        'certidao_trf3' => 0.24, // 1 chamada(s) paga(s)
        'certidao_trf6_civel' => 0.24, // 4 chamada(s) paga(s)
        'cgu_cnc' => 0.24, // 9 chamada(s) paga(s)
        'cgu_cnc_agente_publico' => 0.24, // 3 chamada(s) paga(s)
        'cnd_federal' => 0.30, // 64 chamada(s) paga(s)
        'cnd_municipal' => 0.20, // 1 chamada(s) paga(s)
        'cndt' => 0.24, // 52 chamada(s) paga(s)
        'cnep' => 0.24, // 5 chamada(s) paga(s)
        'cnj_seeu_processos' => 0.24, // 1 chamada(s) paga(s)
        'crf_fgts' => 0.26, // 72 chamada(s) paga(s)
        'cvm_processo_administrativo' => 0.20, // 4 chamada(s) paga(s)
        'ibama_autuacoes' => 0.26, // 4 chamada(s) paga(s)
        'ibama_debitos' => 0.28, // 4 chamada(s) paga(s)
        'ambiental_documento' => 0.0,
        'ibama_embargos' => 0.26, // 5 chamada(s) paga(s)
        'ibama_regularidade' => 0.20, // 4 chamada(s) paga(s)
        'icij_offshore_leaks' => 0.24, // 2 chamada(s) paga(s)
        'improbidade' => 0.24, // 11 chamada(s) paga(s)
        'inpi_marcas_titular' => 0.20, // 6 chamada(s) paga(s)
        'jucesp_completa' => 0.26, // 2 chamada(s) paga(s)
        'jucesp_simplificada' => 0.28, // 1 chamada(s) paga(s)
        'jucesp_documentos' => 0.28, // 3 chamada(s) paga(s), 1 delas 606 por falta de NIRE
        'jucesp_documento' => 0.28, // 2 chamada(s) paga(s), 1 delas 606 por mandar protocolo em vez de registro
        'jucesp_ficha' => 0.26, // 7 chamada(s) paga(s)
        // Remedido em 2026-09-09 no lote #606 (1ª execução em produção, fora de smoke):
        // `header.price` R$ 0,28 contra os R$ 0,26 dos 5 smokes anteriores.
        'jucesp_nire_socio' => 0.28, // 6 chamada(s) paga(s)
        'leniencia' => 0.24, // 1 chamada(s) paga(s)
        'mandado_prisao' => 0.24, // 3 chamada(s) paga(s)
        'mp_sp_inquerito_civil' => 0.24, // 5 chamada(s) paga(s)
        'mte_certidao_debitos' => 0.28, // 4 chamada(s) paga(s)
        'nirf_imovel' => 0.26, // 1 chamada(s) paga(s)
        'ofac_sancoes' => 0.20, // 2 chamada(s) paga(s)
        'onu_sancoes' => 0.20, // 2 chamada(s) paga(s)
        'pge_sp_cndt' => 0.28, // 4 chamada(s) paga(s)
        'pge_sp_divida_ativa' => 0.24, // 4 chamada(s) paga(s)
        // Remedido em 2026-09-02: 6 chamadas pagas, `header.price` máximo R$ 0,30 (era R$ 0,26 com
        // 5 chamadas). Única linha que a remedição mudou — as outras 72 bateram com o que já
        // estava aqui.
        'pgfn_devedores' => 0.30, // 6 chamada(s) paga(s)
        'pm_sp_licenca_bombeiros' => 0.20, // 2 chamada(s) paga(s)
        'pref_sp_cadin' => 0.20, // 12 chamada(s) paga(s)
        'pref_sp_ccm' => 0.20, // 1 chamada(s) paga(s)
        'pref_sp_valor_referencia' => 0.20, // 2 chamada(s) paga(s)
        'sefaz_mg_cadin' => 0.20, // 1 chamada(s) paga(s)
        'sefaz_sp_cadin' => 0.20, // 1 chamada(s) paga(s)
        'sefaz_mg_protesto' => 0.24, // 1 chamada(s) paga(s)
        'sigef_detalhes_parcela' => 0.30, // 1 chamada(s) paga(s)
        'sigef_parcelas' => 0.30, // 6 chamada(s) paga(s)
        'sintegra' => 0.24, // 50 chamada(s) paga(s)
        'sit_trabalho_escravo' => 0.20, // 2 chamada(s) paga(s)
        'sivisa_sp' => 0.20, // 1 chamada(s) paga(s)
        'sncr_ccir' => 0.26, // 2 chamada(s) paga(s)
        'spu_certidao_imoveis' => 0.24, // 3 chamada(s) paga(s)
        'spu_dados_imoveis' => 0.24, // 4 chamada(s) paga(s)
        'tce_sp_apenados' => 0.24, // 5 chamada(s) paga(s)
        'tcu_cni_inidoneo' => 0.24, // 5 chamada(s) paga(s)
        'tcu_cnp' => 0.24, // 3 chamada(s) paga(s)
        'tjmg_processos' => 0.20, // 3 chamada(s) paga(s)
        'tjrj_eproc_processos' => 0.24, // 16 chamada(s) paga(s)
        'tjrj_processos' => 0.24, // 9 chamada(s) paga(s)
        'tjsp_primeiro_grau' => 0.20, // 132 chamada(s) paga(s)
        'tjsp_segundo_grau' => 0.20, // 38 chamada(s) paga(s)
        'trf2_processos' => 0.24, // 3 chamada(s) paga(s)
        'trt_processos' => 0.20, // 2 chamada(s) paga(s)

        // ── Quatro que o comando NÃO casa sozinho (2026-09-02) ──
        // Ele traduz slug → chave pelo `FonteRegistry`, e estas quebram a tradução: duas DIVIDEM o
        // slug com uma irmã (que ficou com a linha) e duas têm slug variável. O custo é medido
        // igual, só que colado à mão.
        'certidao_trf6_criminal' => 0.24,  // mesmo `tribunal/trf6/certidao` da cível
        'certidao_trf3_criminal' => 0.00, // robô próprio no formulário do TRF3 (2026-09-29)
        'certidao_trf3_eleitoral' => 0.00, // idem, só CPF
        'certidao_trf6_eleitoral' => 0.00, // robô próprio nos dois portais do TRF6 (2026-09-29)
        'tcu_cni_inabilitado' => 0.24,     // mesmo `tcu/cni` da `tcu_cni_inidoneo`
        'ceat_trt' => 0.24,                // `tribunal/trt{n}/ceat`: 0,20 no TRT24 e 0,24 no TRT2/TRT23 — fica o pior
        'ceat_trt_digital' => 0.24,        // `tribunal/trt{n}/ceat-digital`: MEDIDO no smoke de 2026-09-09 — o "0,04" do painel era listagem, a cobrança é a mesma do físico
        'cnd_estadual' => 0.28,            // `sefaz/certidao-debitos`: 0,20 (MS) · 0,24 (SP) · 0,28 (MT) — fica o pior

        // ── Custo ZERO comprovado, fora da economia InfoSimples (2026-09-02) ──
        // Zero aqui não é "não medimos": é o custo REAL. Duas são PJe lido com robô próprio, uma é
        // a API pública do CNJ e a última é derivada — nenhuma gasta um centavo do nosso caixa, e
        // mesmo assim cobravam o piso de R$ 0,40 do Corporativo, porque não estar em tabela nenhuma
        // as jogava no preço fixo. Mesmo furo que o e-SAJ teve até ganhar escada.
        //
        // ⚠️ As quatro também têm linha em `precos_por_plano` (`enterprise => 0.00`). Não é
        // duplicata inútil: aquela tabela é o que `VigilanciaPartes::fonteComEscadaPropria()` lê
        // para saber que o tribunal é de robô próprio, e esta é o que precifica a consulta avulsa.
        // Os dois números dizem o mesmo fato — o custo é zero — para dois mecanismos diferentes.
        'tjmg_pje_processos' => 0.00,
        'tjma_pje_processos' => 0.00,
        'datajud_historico' => 0.00,
        'analise_fiscal' => 0.00,
    ],

    /*
    |--------------------------------------------------------------------------
    | Custo do CICLO — fonte que gasta mais de uma chamada por pedido
    |--------------------------------------------------------------------------
    |
    | 🔴 Não é medição de UMA chamada, e por isso não mora em `custo_provedor`: é a SOMA do ciclo
    | mínimo (pedido + as conferências que a origem exige até liberar). `advocacia:custos-medidos`
    | mede uma etapa e separa estas fontes de propósito — o número inteiro é leitura, feita aqui.
    |
    | Conferências por pedido, contadas nos logs (chamadas PAGAS de `obter-*` ÷ pagas de
    | `pedido-*`, arredondado para cima): TJSP 1 · TJRJ 1 · TJMS 1 · **TJSC 2**.
    |
    | ⚠️ **Era aqui que se perdia dinheiro.** As nove caíam no preço fixo do Corporativo, R$ 0,40,
    | contra custo de R$ 0,44 a R$ 0,66: toda certidão de distribuição pedida pelo tier de topo saía
    | no prejuízo desde 2026-08-22, quando o preço fixo passou a vencer a tabela de R$ 2,00 que
    | existia justamente porque "a R$ 1,00 a margem virava negativa".
    |
    | ⚠️ Conferência a mais custa R$ 0,20. Tribunal mais lento sobe este bloco — a exposição é
    | nossa, não do cliente.
    */
    'custo_provedor_ciclo' => [
        /*
         * 🔴 CORRIGIDO de 0,46 para 0,52 em 2026-09-14 — o 0,46 era ESTIMATIVA, e estava errada.
         *
         * O comentário antigo dizia "`pedido-civel` R$ 0,26 + 1 conferência R$ 0,20". O ledger diz
         * outra coisa, sem variância nenhuma: `tribunal/tjsp/pedido-civel` custa **R$ 0,28** (linhas
         * #932 e #966, 08 e 10/09, as duas `200 sucesso`) e `obter-cert-1grau` custa **R$ 0,24**
         * (#933, #967, #979). Ciclo real: **R$ 0,52**.
         *
         * ⚠️ E o erro estava exatamente onde o docblock da irmã criminal tinha PREVISTO que estaria:
         * ele avisa que "a simetria com a irmã teria escrito 0,46 aqui, R$ 0,06 abaixo do real, e o
         * piso do Corporativo (R$ 0,40) já fica embaixo dos dois". A previsão estava certa — só que
         * o número errado não era o da criminal, era o desta linha, que ninguém remediu.
         */
        // 🟢 0,52 → 0,28 em 2026-09-18: a CONFERÊNCIA saiu da revenda (pendência #38). O
        // `obter-cert-1grau` de R$ 0,24 deixou de ser chamado — o PDF vem de
        // `certidoes.tjsp.jus.br/certidao/download`, HTTP público, R$ 0,00. Sobra só o
        // `pedido-civel`/`pedido-criminal` de R$ 0,28, que ainda é da revenda porque protocolar
        // exige conta GOV.BR prata/ouro. As três linhas abaixo caem pela MESMA razão.
        // ⚠️ Volta a 0,52 se as chaves `*_direta` saírem de `fontes_publicas_liberadas`.
        'certidao_tjsp' => 0.28,
        /*
         * ✅ A gêmea de 2º GRAU — ausente até 2026-09-14 (pendência #20), e estava VENDENDO.
         *
         * 🔴 Sem linha aqui o plano AO CUSTO não sabia o custo do ciclo, e sem linha em `precos` ela
         * caía no default de R$ 1,00 — metade da irmã idêntica, contra um custo de R$ 0,52. No tier
         * Corporativo o piso de R$ 0,40 vencia, e cada pedido dava prejuízo.
         *
         * O custo é o MESMO da irmã por construção, não por semelhança: `TjspCertidaoCivelSegundoGrauFonte`
         * estende `TjspPedidoCertidaoFonte` e só crava `instancia = '2'` — mesmos dois slugs, mesma
         * fatura. ⚠️ Ela nunca rodou em produção (zero linhas no ledger), então o número vem da
         * medição da irmã, que faz as chamadas idênticas — não de estimativa.
         */
        'certidao_tjsp_civel_2grau' => 0.28,
        // ✅ MEDIDO no ciclo completo de 2026-09-10 (ledger `provedor_custos` #978/#979): o
        // `pedido-criminal` custa R$ 0,28 — igual ao cível, conferido em 2026-09-14 — e o
        // `obter-cert-1grau` R$ 0,24. Estimar custo é o que este bloco proíbe.
        'certidao_tjsp_criminal_eproc' => 0.28,
        // Distribuição do TJSP: as 5 naturezas saem do mesmo `pedido-certidao` R$ 0,24 + 1.
        'certidao_tjsp_civel' => 0.44,
        'certidao_tjsp_criminal' => 0.44,
        'certidao_tjsp_falencias' => 0.44,
        'certidao_tjsp_inventarios' => 0.44,
        'certidao_tjsp_execucao_penal' => 0.44,
        'certidao_tjsc' => 0.66,  // R$ 0,26 + **2**: é a que mais confere antes de liberar
        'certidao_tjms' => 0.44,  // R$ 0,24 + 1
        // TJMS, os 4 modelos novos (2026-09-22): mesma doutrina do TJAL — não há provedor no
        // meio, o ciclo custa só o token do CapSolver no protocolo (`saj_certidoes.custo_captcha`).
        'certidao_tjms_criminal' => 0.01,
        'certidao_tjms_falencia' => 0.01,
        'certidao_tjms_crime_militar' => 0.01,
        'certidao_tjms_inventarios' => 0.01,
        // TJAL: não há provedor no meio. O ciclo custa o token do CapSolver no protocolo
        // (a conferência não tem captcha), medido em `saj_certidoes.custo_captcha`.
        'certidao_tjal_civel' => 0.01,
        // Medido em 2026-09-14: 3 requisições HTTP, nenhum captcha, nenhum provedor pago.
        'certidao_tjrs_civel' => 0.00,
        'certidao_tjrs_falencia' => 0.00,
        'certidao_tjrs_familia' => 0.00,
        'certidao_tjrs_orfanologica' => 0.00,
        'certidao_tjrs_insolvencia' => 0.00,
        'certidao_tjrs_execucao_patrimonial' => 0.00,
        'certidao_tjrs_execucao_fiscal' => 0.00,
        'certidao_tjrs_folha_corrida' => 0.00,
        'certidao_tjrs_criminal' => 0.00,
        'certidao_tjrs_inelegibilidade_criminal' => 0.00,
        'certidao_tjrs_inelegibilidade_civel' => 0.00,
        // Medido em 2026-09-17: UMA requisição HTTP por certidão, nenhum captcha no contrato,
        // nenhum provedor pago e nenhuma custa judicial.
        'certidao_tjba_civel' => 0.00,
        'certidao_tjba_falencia' => 0.00,
        'certidao_tjba_criminal' => 0.00,
        'certidao_tjba_criminal_2g' => 0.00,
        'certidao_tjba_juizado_civel' => 0.00,
        'certidao_tjba_inventario' => 0.00,
        'certidao_tjba_interdicao' => 0.00,
        'certidao_tjba_eleitoral_2g' => 0.00,
        'certidao_tjba_juizado_criminal' => 0.00,
        // TJMT (SEC): origem grátis; um token reCAPTCHA v3 por emissão.
        'certidao_tjmt_civel' => 0.01,
        'certidao_tjmt_criminal' => 0.01,
        'certidao_tjmt_civel_2g' => 0.01,
        'certidao_tjmt_criminal_2g' => 0.01,
        'certidao_tjmt_eleitoral_1g' => 0.01,
        'certidao_tjmt_eleitoral_2g' => 0.01,
        // Medido em 2026-09-15: 3 requisições HTTP, nenhum captcha, nenhum provedor pago.
        'certidao_tjdft_civel' => 0.00,
        'certidao_tjdft_falencia' => 0.00,
        'certidao_tjdft_criminal' => 0.00,
        'certidao_tjdft_especial' => 0.00,
        // TJRJ: não há provedor no meio. O ciclo custa UM token de hCaptcha no protocolo (a
        // conferência da etapa 2 não tem captcha), medido em `tjrj_certidoes.custo_captcha`.
        'certidao_tjrj_civel' => 0.03,
        'certidao_tjrj_falencia' => 0.03,
        'certidao_tjrj_criminal' => 0.03,
        'certidao_tjrj_fazendaria' => 0.03,
        'certidao_tjal_criminal' => 0.01,
        'certidao_tjal_falencia' => 0.01,
    ],

    /*
    |--------------------------------------------------------------------------
    | Custo de TABELA do provedor — o que a InfoSimples nunca vai medir
    |--------------------------------------------------------------------------
    |
    | 🔴 Mesma natureza de `custo_provedor` (é CUSTO, não preço) e mesmo uso (o plano AO CUSTO paga
    | este número), mas com outra PROCEDÊNCIA: aqui o número vem do contrato do provedor, porque
    | `advocacia:custos-medidos` só sabe ler o `header.price` da InfoSimples. Fonte de outro
    | provedor não aparece naquela medição — e ficava, por isso, fora do repasse ao custo.
    |
    | Foi o que a remedição de 2026-09-02 expôs: as quatro abaixo eram as ÚNICAS do catálogo que o
    | Corporativo ainda pagava com margem, justamente as mais caras. O `protestos` saía a R$ 4,00
    | sobre custo de R$ 3,50, e o `vinculos_societarios` a R$ 1,00 sobre custo de R$ 3,00 — este
    | último abaixo do custo, para TODO plano.
    |
    | ⚠️ Número de CONTRATO, não medido: quem mexe no plano do provedor mexe aqui junto. Não existe
    | comando que corrija esta tabela sozinho, e é o preço que o cliente de R$ 3.000/mês paga.
    |
    | ⚠️ Robô próprio continua FORA das três tabelas: custo R$ 0,00 já entregue pela escada de
    | `precos_por_plano` e por `fontes_inclusas`. Escrever zero aqui não mudaria preço nenhum e
    | daria à tabela de custo o poder de zerar fonte por engano de digitação.
    */
    'custo_provedor_tabela' => [
        // Protestos nacionais com datas (Sollos #217).
        'protestos' => 1.80,
        'cadin_nacional' => 0.19,
        // Bureau de crédito (Sollos, 2026-10-07). Quod: o maior dos dois ids (#119 PJ; o #118 PF é 0,59).
        'credito_score_pf' => 0.89,
        'credito_score_pj' => 1.29,
        'serasa' => 5.49,
        'cadastro_quod' => 0.79,
        'renda_presumida' => 0.12,
        // Direct Data — as três restantes. Custo de tabela citado nas escadas de `precos_por_plano`.
        'historico_veicular' => 1.80,
        'obito_parentescos' => 1.44,
        // 🔴 R$ 3,00 é MAIOR que o preço cheio de R$ 1,00 desta fonte: fora do Corporativo ela
        // segue vendida abaixo do custo, e corrigir isso é decisão comercial, não desta tabela.
        // A via gratuita do mesmo dado é `participacao_societaria` (dump da RFB, custo zero).
        'vinculos_societarios' => 3.00,
    ],

    /*
     * Provedores que nos cobram POR CHAMADA. Fora desta lista, a chamada é robô nosso e custa
     * R$ 0,00 — e é assim que {@see \App\Support\Consultas\CustoFonte} decide, ANTES de olhar as
     * três tabelas de custo.
     *
     * 🔴 Existe por causa da `cndt`: ela tem R$ 0,24 medidos da época da InfoSimples e hoje sai
     * pelo robô próprio (`consultas.cndt_provider` = `rpa_cndt`), uma troca STAGED e reversível
     * sem deploy. Sem esta lista, a linha de custo antiga cobraria R$ 0,24 do Corporativo por uma
     * chamada que não custa nada — e, no dia em que o flag voltar para a InfoSimples, o custo real
     * volta junto sem ninguém precisar lembrar de reeditar a tabela. O custo segue o PROVEDOR DE
     * HOJE, não o de quando alguém mediu.
     *
     * ⚠️ Robô próprio que passe a ter custo real (proxy pago, resolvedor de captcha) precisa
     * entrar aqui E ganhar linha de custo — as duas coisas, ou o repasse continua vendendo a zero.
     */
    // `sollos` desde 2026-10-07 (protestos): sem ele aqui o custo da fonte viraria R$ 0,00 e o plano
    // ao custo / custo + % venderia protesto abaixo do que a Sollos nos cobra.
    'provedores_pagos' => ['infosimples', 'directdata', 'sollos', 'appconsultaai'],

    // Custo de serviço NOSSO por consulta, fora de provedor pago (captcha no 2Captcha). Lido por
    // `CustoFonte::de()` antes de tudo. Tencent = US$ 0,0074 ≈ R$ 0,04 (getstats, 2026-10-05).
    // PJe TJBA por partes: 1 captcha por número/busca pequena, até 40 numa carteira grande —
    // R$ 0,40 é a média ESTIMADA; recalibrar pelo `provedor_custos` depois das primeiras semanas.
    'custo_proprio' => [
        // Certidão do imóvel (IPTU), 27 e 28/11/2026: só captcha, pelo pior caso. SP = 2 imagens no
        // 2Captcha (formulário e desafio da F5, ~R$ 0,02); BH = 2 tokens reCAPTCHA no CapSolver
        // (emissão e autenticação, ~R$ 0,04); Tributos Web = 1 imagem no CapSolver.
        'cnd_imovel_municipal' => 0.04,
        // Situação fiscal do imóvel: Prescon sem captcha, R$ 0 de origem.
        'situacao_fiscal_imovel' => 0.00,
        'certidao_tjgo_civel_1g_pf' => 0.03,
        'certidao_tjgo_criminal_1g_pf' => 0.03,

        // Estimativa operacional: até dois Turnstile (US$ 0,0012/tarefa) + saída residencial.
        'certidao_tjgo_civel_2g_pf' => 0.03,
        'certidao_tjgo_criminal_2g_pf' => 0.03,
        'certidao_tjgo_civel_2g_pj' => 0.03,
        'certidao_tjgo_criminal_2g_pj' => 0.03,

        // TJES: origem gratuita e SEM captcha. O custo é banda do proxy residencial, exigido pelo
        // 403 do balanceador — ordem de alguns centavos por emissão, abaixo do arredondamento.
        'certidao_tjsc_civel_1g' => 0.00,
        'certidao_tjsc_civel_2g' => 0.00,
        'certidao_tjes' => 0.00,
        'certidao_tjes_civel_2g' => 0.00,
        'certidao_tjes_criminal_2g' => 0.00,
        // Estimativa pelo portão medido em R$ 0,049. Custo ponta a ponta da cível ainda não medido.
        'certidao_tjpa_civel' => 0.05,
        'certidao_tjto_civel_1g' => 0.00,
        'certidao_tjto_criminal_1g' => 0.00,
        'certidao_tjto_falencia_1g' => 0.00,
        'certidao_tjto_execucao_fiscal_1g' => 0.00,
        'certidao_tjto_geral_1g' => 0.00,
        'certidao_tjto_tutela_curatela_1g' => 0.00,
        'certidao_tjto_civel_2g' => 0.00,
        'certidao_tjto_criminal_2g' => 0.00,
        'certidao_tjto_geral_2g' => 0.00,
        'tjba_pje_primeiro_grau' => 0.40,
        'tjba_pje_segundo_grau' => 0.40,
        'tjba_projudi_primeiro_grau' => 0.04,
        'tjrr_projudi_primeiro_grau' => 0.04, // captcha Tencent no 2Captcha, ~50 chamadas por ticket
        'tjpa_processos_primeiro_grau' => 0.02, // R$ 0 de origem; só banda do proxy residencial por passagem
        'tjba_eproc_primeiro_grau' => 0.04,
    ],

    // Custo MEDIDO dos robôs com captcha (2026-10-06) — REFERÊNCIA, ainda não é preço: entrar em
    // `custo_proprio` muda gratuidade, piso da API e o "ao custo" (decisão comercial pendente).
    'custo_medido_captcha' => [
        // fatura 2Captcha de 30 dias = 704 tarefas, US$ 5,53
        // (≈ R$ 0,042 por captcha) contra R$ 6,24 no ledger — as estimativas por chamada
        // (R$ 0,01–0,015) subestimavam ~4×. Média medida: 1,4 captcha por consulta ≈ R$ 0,06.
        // Proxy (IPRoyal) e bot do Telegram são mensalidade fixa, não entram por consulta.
        'certidao_tjms_criminal' => 0.01, // SAJ direto: reCAPTCHA v3 no CapSolver
        'certidao_tjms_falencia' => 0.01, // SAJ direto: reCAPTCHA v3 no CapSolver
        'certidao_tjms_crime_militar' => 0.01, // SAJ direto: reCAPTCHA v3 no CapSolver
        'certidao_tjms_inventarios' => 0.01, // SAJ direto: reCAPTCHA v3 no CapSolver
        'certidao_tjal_civel' => 0.01, // SAJ direto: reCAPTCHA v3 no CapSolver
        'certidao_tjal_criminal' => 0.01, // SAJ direto: reCAPTCHA v3 no CapSolver
        'certidao_tjal_falencia' => 0.01, // SAJ direto: reCAPTCHA v3 no CapSolver
        'certidao_tjrj_civel' => 0.06,
        'certidao_tjrj_falencia' => 0.06,
        'certidao_tjrj_criminal' => 0.06,
        'certidao_tjrj_fazendaria' => 0.06,
        'improbidade' => 0.06,
        'bcb_valores_receber' => 0.06,
        'tjsp_esaj_primeiro_grau' => 0.06,
        'tjsp_esaj_segundo_grau' => 0.06,
        'tjal_esaj_primeiro_grau' => 0.06,
        'tjce_esaj_primeiro_grau' => 0.06,
        'tjce_pje_primeiro_grau' => 0.06,
        'tjac_esaj_primeiro_grau' => 0.06,
        'tjam_esaj_primeiro_grau' => 0.06,
        'tjms_esaj_primeiro_grau' => 0.06,
        'tjal_esaj_segundo_grau' => 0.06,
        'tjce_esaj_segundo_grau' => 0.06,
        'tjac_esaj_segundo_grau' => 0.06,
        'tjam_esaj_segundo_grau' => 0.06,
        'tjms_esaj_segundo_grau' => 0.06,
        'trf6_eproc_processos' => 0.06,
        'trf6_eproc_segundo_grau' => 0.06,
        'tjmg_eproc_primeiro_grau' => 0.06,
        'tjsc_eproc_primeiro_grau' => 0.06,
        'tjmg_eproc_segundo_grau' => 0.06,
        'tjsc_eproc_segundo_grau' => 0.06,
        'tjrj_eproc_primeiro_grau' => 0.06,
        'trf2_eproc_rj_primeiro_grau' => 0.06,
        'trf2_eproc_es_primeiro_grau' => 0.06,
        'trf2_eproc_segundo_grau' => 0.06,
        'tjrj_eproc_segundo_grau' => 0.06,
        'tjac_eproc_primeiro_grau' => 0.06,
        'tjac_eproc_segundo_grau' => 0.06,
        'tjpr_eproc_primeiro_grau' => 0.06,
        'tjpr_eproc_segundo_grau' => 0.06,
        // Um Turnstile (R$ 0,01) por grau mais a banda residencial: dezenas de KB numa parte comum, ~1,9 MB no INSS.
        'tjsp_eproc_primeiro_grau' => 0.03,
        'tjsp_eproc_segundo_grau' => 0.03,
        'tjms_eproc_primeiro_grau' => 0.06,
        'tjms_eproc_segundo_grau' => 0.06,
        'tjse_eproc_primeiro_grau' => 0.06,
        'trf4_processos_primeiro_grau' => 0.06,
        'trf4_processos_segundo_grau' => 0.06,
        'tjpr_projudi_primeiro_grau' => 0.06,
        'tjpr_projudi_segundo_grau' => 0.06,
        'tjgo_projudi_processos' => 0.06,
        'tjgo_projudi_processos_primeiro_grau' => 0.06,
        'tjgo_projudi_processos_segundo_grau' => 0.06,
        'pge_sp_divida_ativa' => 0.06,
        'pref_sp_cadin' => 0.06,
        'pm_sp_licenca_bombeiros' => 0.06,
        'avcb_imovel' => 0.06,
        'cndt' => 0.06,
    ],

    /*
     * Planos que pagam a varredura AO CUSTO em vez do preço de tabela.
     *
     * Decisão do Felipe em 2026-09-02, substituindo o "grátis em qualquer tribunal" de mais cedo
     * no mesmo dia: no Corporativo (R$ 3.000) a consulta é repasse — R$ 0,00 onde lemos com robô
     * próprio, R$ 0,24 no TJRJ, R$ 0,20 no TRT. Grátis onde o custo é real transformava cada parte
     * vigiada em diária num prejuízo recorrente de R$ 5,04/mês.
     *
     * ⚠️ `enterprise` é o plano de TELA "Corporativo" (R$ 3.000). Ver o aviso de códigos no mapa
     * abaixo.
     *
     * `corporativo` (exibido como "Escritório", R$ 1.200) entrou em 2026-09-14 por decisão
     * comercial (D21): mesmo raciocínio, aplicado também às fontes avulsas InfoSimples
     * (`CatalogoFontesAvulsas::precoAoCustoPara`) — o valor de `preco_avulsa_infosimples` na
     * capability dele vira fallback inalcançável.
     */
    'planos_ao_custo' => ['enterprise', 'corporativo'],

    'precos_por_plano' => [
        /*
         * ═══ TRIBUNAIS DE ROBÔ PRÓPRIO — escada de 2026-09-02 (decisão do Felipe) ═══
         *
         * Corporativo grátis · Escritório R$ 0,20 · Equipe R$ 0,30 · Pro R$ 0,50 · Essencial R$ 0,60
         * · Gratuito paga o cheio (R$ 1,00).
         *
         * 🔴 **Só as fontes que NÓS lemos entram aqui.** O custo delas é R$ 0,00 (portal público,
         * captcha desligado), então a escada é margem inteira e o desconto de tier não custa nada.
         * As gêmeas PAGAS do mesmo tribunal — `tjsp_primeiro_grau`, `tjmg_processos` e as demais
         * InfoSimples — ficam FORA: elas custam R$ 0,20 do nosso caixa por chamada, e cobrar
         * R$ 0,20 do Escritório seria vender a zero de margem.
         *
         * ⚠️ `enterprise => 0.00` é redundante com `fontes_inclusas` do plano (que já zera estas
         * chaves) e está aqui de propósito: se alguém tirar a fonte da capability, o preço do topo
         * continua sendo o que foi decidido, em vez de saltar silenciosamente para o cheio.
         *
         * ⚠️ Os códigos DIVERGEM dos nomes de tela — `enterprise` é o "Corporativo", `corporativo`
         * é o "Escritório" e `escritorio` é o "Equipe". Ver o aviso no topo deste mapa.
         */
        // ── Custo ZERO que NÃO era e-SAJ (2026-09-02) ──
        // O e-SAJ já estava aqui; estas quatro custam o mesmo R$ 0,00 e mesmo assim cobravam o
        // preço fixo de R$ 0,40 do Corporativo, porque "não ter escada" as jogava no piso. Duas são
        // PJe lido com robô próprio, uma é API pública do CNJ e a última nem chama provedor.
        //
        // ⚠️ Só `enterprise` por ora: a decisão de 2026-09-02 foi sobre o tier de topo. Os demais
        // continuam no preço fixo do plano deles até haver decisão comercial para a escada inteira.
        //
        // ⚠️ Ter linha aqui também marca a fonte como robô próprio para `VigilanciaPartes::
        // fonteComEscadaPropria()`, que é o que se quer: nos dois PJe a vigilância passa a usar a
        // tabela barata, como já faz no e-SAJ.
        'tjmg_pje_processos' => ['enterprise' => 0.00],
        'tjma_pje_processos' => ['enterprise' => 0.00],
        'datajud_historico' => ['enterprise' => 0.00],
        'analise_fiscal' => ['enterprise' => 0.00],

        // TJSP 1º grau
        'tjsp_esaj_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        /*
         * 2º GRAU (2026-09-02) — escada CHEIA, igual à do 1º grau, por decisão comercial.
         *
         * Nada dobra sozinho com isto: a varredura de processo cobra por processo MONITORADO, pelo
         * grau dele (`VarreduraProcessos::varrerGrupo` roteia por `$primeiro->grau`), e a vigilância
         * de parte é assinada por tribunal+grau (`VigilanciaParte` tem as duas colunas). Nos dois
         * caminhos o 2º grau é um destino que o cliente ESCOLHE — nunca um multiplicador do que ele
         * já contratou. Por isso preço cheio não surpreende ninguém na fatura.
         *
         * Nosso custo nestes cinco é R$ 0,00: robô próprio, sem captcha.
         */
        // TJAL 2º grau — 456 processos por DOCPARTE (Câmaras)
        'tjal_esaj_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        // TJCE 2º grau — 431. ⚠️ o acervo é TURMA RECURSAL, não Câmara
        'tjce_esaj_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        // TJAC 2º grau — 10. Acervo pequeno, mas real
        'tjac_esaj_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        // TJAM 2º grau — 1.857, o maior dos cinco (caminho `cposgcr`)
        'tjam_esaj_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        // TJMS 2º grau — 783. Tribunal NOVO na plataforma
        'tjms_esaj_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        /*
         * TJMS 1º grau — escada igual, mas é a ÚNICA fonte e-SAJ com custo de caixa: reCAPTCHA v3,
         * ~R$ 0,015/solve (2Captcha) ou ~US$ 0,008 (CapSolver), pelos números já medidos em
         * `docs/provedores/tst/cndt-tst.md`. A escada existe desde já porque
         * `VigilanciaPartes::fonteComEscadaPropria()` usa a PRESENÇA dela como teste de "é robô
         * próprio" — sem a entrada, o destino seria precificado como fonte paga da InfoSimples.
         *
         * ⚠️ A fonte está DESLIGADA (`pronta()` exige `ESAJ_TJMS_1G_CAPTCHA_PRONTO`), então esta
         * escada não cobra nada de ninguém hoje.
         */
        // TJMS 1º grau — gated até o solve do captcha ser provado
        'tjms_esaj_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        // TJSP 2º grau
        'tjsp_esaj_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        // TJAL
        'tjal_esaj_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        // TJCE
        'tjce_esaj_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        // TJCE pelo PJe (2026-10-23): a mesma escada do e-SAJ do Ceará — o cliente não escolhe o
        // sistema em que o processo tramita.
        'tjce_pje_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjce_pje_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        // AP, MA e RO pelo PJe (14/11/2026): a mesma escada dos demais tribunais estaduais.
        'tjap_pje_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjap_pje_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjma_pje_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjma_pje_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjro_pje_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjro_pje_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjpe_pje_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjrr_projudi_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjpa_processos_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'pdpj_processos_tjes' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjpi' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjrs' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjam' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjpr' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_stj' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tse' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjmsp' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjmmg' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjmrs' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjac' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjal' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjap' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjba' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjce' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjdft' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjgo' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjma' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjmt' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjms' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjmg' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjpa' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjpb' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjpe' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjrj' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjrn' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjro' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjrr' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjsc' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjse' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjsp' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_tjto' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_trf1' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_trf2' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_trf3' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_trf4' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_trf5' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'pdpj_processos_trf6' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        ...\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::porGrau(fn () => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60]),
        'tjpe_pje_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'trf5_pje_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'trf3_pje_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'trf3_pje_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjrn_pje_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjrn_pje_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjpb_pje_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        // TJAC
        'tjac_esaj_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        // TJAM
        'tjam_esaj_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        // TJMG/PJe
        'tjmg_pje_processos' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        // TJMA/PJe
        'tjma_pje_processos' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        // TJPE/PJe
        'tjpe_pje_processos' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        // TRF1/PJe
        'trf1_pje_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trf1_pje_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        // TRF6/PJe
        'trf6_pje_processos' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        /*
         * TRF6 pelo eproc — mesma escada da gêmea PJe, e é decisão consciente.
         *
         * ⚠️ Esta é a ÚNICA fonte processual de robô próprio com custo real: ~R$ 0,015 de
         * 2Captcha por chamada. Nos degraus de baixo (Essencial R$ 0,60) a margem é enorme; no
         * Corporativo, que é `0.00`, ela é NEGATIVA — cada consulta sai do nosso caixa.
         *
         * Fica assim mesmo porque a alternativa é pior: a fonte que ela substitui responde
         * "não consta" para a maioria do acervo do tribunal, e cobrar diferente do resto da
         * família faria o cliente pagar mais para deixar de receber resposta errada.
         */
        'trf6_eproc_processos' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],

        'tjto_eproc_primeiro_grau' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'tjto_eproc_segundo_grau' => ['enterprise' => 0.00, 'corporativo' => 0.20, 'escritorio' => 0.30, 'profissional' => 0.50, 'essencial' => 0.60],
        'trf6_eproc_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        // TRF4 (2026-10-01) — mesma escada da família de captcha por consulta.
        'trf4_processos_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        // TJSP eproc pelo índice da lista de distribuição (2026-10-02) — mesma escada da família.
        'tjsp_eproc_distribuicao' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'tjsp_eproc_distribuicao_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'tjsp_eproc_distribuicao_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trf4_processos_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        // TJMG pelo eproc (2026-09-14) — a escada do TRF6, pelo mesmo motivo escrito acima: mesmo
        // captcha por consulta, e cobrar diferente do resto da família faria o cliente pagar mais
        // pelo tribunal onde a consulta é melhor.
        'tjmg_eproc_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
        ],
        'tjpr_scmpp_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjpr_scmpp_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjrs_eproc_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
        ],
        'tjsc_eproc_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
        ],
        'tjmg_eproc_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjrs_eproc_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjsc_eproc_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        // eproc de TJAC/TJMS/TJSE (2026-10-01) — mesma escada da família e IGUAL à e-SAJ do mesmo
        // tribunal: o roteador escolhe o sistema pelo número, e o preço não pode mudar com isso.
        'tjac_eproc_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjac_eproc_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjpr_eproc_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjpr_eproc_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjsp_eproc_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjsp_eproc_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjms_eproc_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjms_eproc_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjse_eproc_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        // TJPR pela consulta pública do Projudi (2026-09-21) — mesma escada da família: um token de
        // reCAPTCHA Enterprise por consulta (via residencial), a família cobra igual em todo tribunal.
        'tjpr_projudi_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjpr_projudi_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        // TJGO Projudi (2026-09-22) — mesma escada da família Projudi/captcha-por-consulta
        // (TJPR, TJRJ eproc): decisão do Felipe, "o mesmo preço dos demais".
        'tjgo_projudi_processos' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjgo_projudi_processos_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjgo_projudi_processos_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        // TJMT pela Consulta Processual unificada (2026-10-15) — a mesma escada da pesquisa
        // processual dos demais tribunais ("o mesmo preço dos demais").
        'tjmt_processos' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjmt_processos_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjmt_processos_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        // TJRJ pelo eproc (2026-09-17) — a mesma escada, pelo mesmo motivo: um captcha por consulta
        // (aqui Turnstile, ~R$ 0,01), e a família cobra igual em todo tribunal. O 2º grau ainda
        // gasta banda do proxy residencial, que é custo de infra, não de chamada.
        'tjrj_eproc_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'trf2_eproc_rj_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'trf2_eproc_es_primeiro_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'trf2_eproc_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        'tjrj_eproc_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        // TJRJ pelo sistema antigo (2026-10-23): a mesma escada do eproc do Rio — o cliente não
        // escolhe o sistema em que o processo tramita, e pagar diferente por isso seria arbitrário.
        'tjrj_dcp_processos' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        // TJDFT pelo PJe 2.x (2026-09-19) — a MESMA escada das irmãs, e de propósito.
        //
        // O custo nosso aqui é R$ 0,00 (HTTP puro, sem captcha), então a margem é melhor que a da
        // família eproc. Mesmo assim o preço não desce: o cliente compra "pesquisa processual no
        // tribunal X" e cobrar por tribunal conforme o nosso custo faria o DF valer menos que
        // Minas na conta dele — preço é do PRODUTO, não do caminho de execução.
        'tjdft_pje_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
        ],
        'tjdft_pje_segundo_grau' => [
            'enterprise' => 0.00,
            'corporativo' => 0.20,
            'escritorio' => 0.30,
            'profissional' => 0.50,
            'essencial' => 0.60,
        ],
        /*
         * Justiça do Trabalho pelo `pjekz` — mesma escada da família, e é decisão consciente.
         *
         * ⚠️ Segunda família processual de robô próprio COM custo real: ~R$ 0,015 de 2Captcha por
         * PROCESSO (o token não reusa). No Corporativo, que é `0.00`, a margem é NEGATIVA — e aqui
         * são 44 fontes, não uma como na `trf6_eproc_processos`.
         *
         * Fica assim mesmo porque o que ela substitui é pior: 23 dos 24 TRTs não tinham cobertura
         * nenhuma, e o único que tinha saía por R$ 1,00 de fonte paga que só devolve o número.
         * Cobrar diferente do resto da família faria o cliente pagar mais pelo tribunal onde a
         * consulta é melhor.
         */
        'trt1_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt1_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt2_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt2_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt4_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt4_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt5_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt5_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt6_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt6_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt7_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt7_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt8_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt8_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt9_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt9_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt10_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt10_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt11_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt11_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt12_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt12_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt13_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt13_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt14_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt14_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt15_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt15_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt16_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt16_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt17_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt17_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt18_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt18_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt19_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt19_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt20_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt20_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt21_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt21_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt22_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt22_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt23_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt23_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt24_pje_consulta_api_primeiro_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        'trt24_pje_consulta_api_segundo_grau' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso, e no PREJUÍZO do captcha
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
            // `free` não entra: paga o cheio (R$ 1,00), como nas demais escadas.
        ],
        // CNJ/DataJud — mesmo custo nosso (R$ 0,00) e mesma escada das demais de robô próprio.
        'datajud_historico' => [
            'enterprise' => 0.00,   // Corporativo (R$ 3.000) — incluso
            'corporativo' => 0.20,  // Escritório (R$ 1.200)
            'escritorio' => 0.30,   // Equipe (R$ 799)
            'profissional' => 0.50, // Pro (R$ 299)
            'essencial' => 0.60,    // Essencial (R$ 49)
        ],

        // Decisão comercial de 2026-08-27, sobre custo de tabela de R$ 3,50: margem de 14% no tier
        // mais caro (o desconto é o benefício de assinatura, não venda no prejuízo) até 68% no
        // preço cheio.
        //
        // ⚠️ O `enterprise` desta escada NÃO é mais o que o Corporativo paga: com a fonte em
        // `custo_provedor_tabela` desde 2026-09-02, o caminho AO CUSTO devolve R$ 3,50 antes de
        // esta linha ser lida (`CatalogoFontesAvulsas::precoDe`). A linha fica como piso de
        // segurança — se `planos_ao_custo` for esvaziado, o topo volta para R$ 4,00 e não para o
        // cheio de R$ 5,90. Mesma coisa nas duas escadas abaixo.
        // Reescalada em 2026-10-07 com a troca para a Sollos (custo R$ 1,80, cheio R$ 4,90): os
        // mesmos degraus de R$ 0,50, abaixo do cheio.
        'protestos' => [
            'enterprise' => 3.00,   // exibido como "Corporativo"
            'corporativo' => 3.50,  // exibido como "Escritório"
            'escritorio' => 4.00,   // exibido como "Equipe"
            // `profissional`, `essencial` e `free` não entram: pagam o cheio (R$ 4,90).
        ],
        // Decisão comercial de 2026-08-27, sobre custo de tabela de R$ 1,80: R$ 3,00 no tier mais
        // caro (definido pelo Felipe) e os mesmos degraus do `protestos` — +R$ 0,50 por tier abaixo,
        // e +R$ 0,90 do último tier para o preço cheio. Margem de 67% no Corporativo a 172% no
        // cheio; mais gorda que a do `protestos` porque aqui o custo é que é baixo, não o preço.
        'historico_veicular' => [
            'enterprise' => 3.00,   // exibido como "Corporativo"
            'corporativo' => 3.50,  // exibido como "Escritório"
            'escritorio' => 4.00,   // exibido como "Equipe"
            // `profissional`, `essencial` e `free` não entram: pagam o cheio (R$ 4,90).
        ],
        // Decisão comercial de 2026-08-27 (Felipe): R$ 2,00 no tier mais caro, subindo até o cheio
        // de R$ 3,90 que os três planos de ENTRADA pagam. Sobre custo de tabela de R$ 1,44 a escada
        // cai exatamente nos degraus que `protestos` e `historico_veicular` já usam — +R$ 0,50 por
        // tier e +R$ 0,90 do último para o cheio. Margem de 39% no Corporativo a 171% no cheio.
        //
        // ⚠️ 39% é a MENOR margem de tier do catálogo (o piso anterior era os 14% do `protestos`,
        // sobre custo bem maior). Se a primeira fatura vier acima de R$ 1,44 de tabela, é este
        // degrau que aperta primeiro — conferir antes de mexer nos de baixo.
        'obito_parentescos' => [
            'enterprise' => 2.00,   // exibido como "Corporativo"
            'corporativo' => 2.50,  // exibido como "Escritório"
            'escritorio' => 3.00,   // exibido como "Equipe"
            // `profissional`, `essencial` e `free` não entram: pagam o cheio (R$ 3,90).
        ],
        // Confirmação de proprietário pela placa (2026-08-27). Custo é consulta do plano do bot,
        // não repasse de tabela — por isso a escada desce até R$ 0,40 sem risco de vender abaixo do
        // custo, ao contrário das Direct Data acima. Ela é cobrada POR PLACA: o alvo com três
        // carros paga três vezes, e é por isso que o unitário precisa ser baixo.
        'confirmacao_veicular' => [
            'enterprise' => 0.40,   // exibido como "Corporativo"
            'corporativo' => 0.60,  // exibido como "Escritório"
            'escritorio' => 0.80,   // exibido como "Equipe"
            // `profissional`, `essencial` e `free` não entram: pagam o cheio (R$ 1,00).
        ],
    ],

    // TJMS — certidão cível de 2 etapas (fase 4). `modelo`/`comarca` exigem GRAFIA EXATA do eSAJ.
    // VALIDADO por smoke real (pedido 10559945, 2026-07-22): modelo "WEB - Ação Cível" +
    // comarca "Dourados" → 200. `comarca` default = Title-case do município (minhareceita manda
    // em caixa alta); o mapa abaixo cobre exceções acentuadas / grafia divergente.
    'tjms' => [
        'modelo' => env('ADVOCACIA_TJMS_MODELO', 'WEB - Ação Cível'),
        // Override município (CAIXA ALTA, como vem da minhareceita) → comarca (grafia exata eSAJ).
        'comarca_por_municipio' => [
            // exceções que o Title-case não acerta (acento / preposição minúscula):
            // 'AGUA CLARA' => 'Água Clara', 'CORUMBA' => 'Corumbá', 'PONTA PORA' => 'Ponta Porã',
        ],
        // Cada conferência (`obter-certidao`) é uma chamada PAGA (~R$ 0,24). Intervalo curto e fixo
        // dava margem NEGATIVA (12 polls = ~R$ 2,88 contra R$ 1,00 de receita). Escala + teto:
        // 1ª em 1h (o TJMS costuma emitir no mesmo dia → resolve em 1 chamada), depois 4h/12h/24h.
        // 1ª conferência 1h após o pedido; depois o backoff da escala. `prazo_inicial_min` é o
        // 1º degrau: mantenha-o = intervalos_min[0] para uma cadência única (1h,+1h,+4h,+12h,+24h).
        'prazo_inicial_min' => (int) env('ADVOCACIA_TJMS_PRAZO_INICIAL_MIN', 60),
        'intervalos_min' => [60, 240, 720, 1440],
        'max_verificacoes' => (int) env('ADVOCACIA_TJMS_MAX_VERIFICACOES', 5),
    ],

    // TJSP — certidão cível de 2 etapas. A etapa 1 (`pedido-civel`) exige credencial do
    // SOLICITANTE (GOV.BR ou A1); a etapa 2 (`obter-cert-1grau`) NÃO. Fase de validação roda na
    // credencial de SISTEMA do .env; antes da liberação pública passa a ser o certificado A1 do
    // próprio usuário (decisão de 2026-07-31) — a troca é dentro de `credencialGovBr()`.
    //
    // ⚠️ Nenhum destes valores foi confirmado por smoke. `finalidade` e `pais` são os candidatos a
    // `607` BILLABLE, e por isso saem por env: corrigir grafia é 1 variável, não 1 deploy.
    'tjsp' => [
        // Grafia exata do formulário. O contrato traz "Confirmação" como exemplo.
        'finalidade' => env('ADVOCACIA_TJSP_FINALIDADE', 'Confirmação'),
        // Obrigatório para PJ. Grafia NÃO confirmada — 1º suspeito se a etapa 1 devolver 607.
        'pais' => env('ADVOCACIA_TJSP_PAIS', 'Brasil'),
        // 1 = Comarcas/Turmas Recursais (default da origem); 2 = 2º grau, que é OUTRA certidão e
        // outra cobrança — nunca disparar as duas no mesmo pedido.
        'instancia' => env('ADVOCACIA_TJSP_INSTANCIA', '1'),
        // O TJSP NÃO declara prazo de emissão (§4.6), então a 1ª conferência é mais tardia que a do
        // TJMS: conferir cedo demais é pagar `obter` para ouvir "ainda não".
        'prazo_inicial_min' => (int) env('ADVOCACIA_TJSP_PRAZO_INICIAL_MIN', 120),
        'intervalos_min' => [120, 360, 720, 1440],
        'max_verificacoes' => (int) env('ADVOCACIA_TJSP_MAX_VERIFICACOES', 5),
    ],

    // TJSP — as 5 certidões de DISTRIBUIÇÃO (família `pedido-certidao` → `obter-certidao`). Bloco
    // próprio, e não o `tjsp` acima: a família nova não tem `finalidade`, `pais` nem `instancia`, e
    // reaproveitar o bloco antigo faria a etapa 1 mandar param que a origem não conhece (`607`,
    // billable). A etapa 2 é a saudável (100% / 1,0 s), mas cada conferência custa R$ 0,20 — daí o
    // backoff escalonado. Spec: docs/verticais/advocacia/certidoes-distribuicao-tjsp.md
    // Certidão de Regularidade Florestal do IEF/MG (atendimento assistido). O prazo é o do art. 12
    // da Portaria IEF 114/2017 — até 30 dias do pagamento do DAE — e é o teto que faz o pedido
    // falhar e estornar se o documento não chegar. Não encurtar para parecer melhor: quem promete
    // o prazo é o órgão.
    // SVMA — Certidão Ambiental da prefeitura de São Paulo (multas e denúncias). Atendimento
    // assistido, como a florestal logo abaixo.
    /**
     * UNAI/UNICAI — Certidão de Auto de Multa da Prefeitura de São Paulo (linha A31 do checklist).
     */
    'unai' => [
        // 🔴 Dias CORRIDOS, e a carta de serviços da Prefeitura declara 30 — diferente da SVMA, que
        // promete 30 ÚTEIS. 40 dá folga para a confirmação do pagamento e para feriado municipal,
        // sem fazer o pedido falhar e ESTORNAR antes de a prefeitura estar atrasada.
        'prazo_dias' => (int) env('ADVOCACIA_UNAI_PRAZO_DIAS', 40),

        // 💰 **R$ 14,60 POR LAUDA** — item `10.1.5.` ("Certidões em geral - por lauda", código SAF
        // 8295) da Tabela de Preços Públicos da Prefeitura de São Paulo, lida na planilha oficial
        // da Secretaria da Fazenda em 2026-09-09. É a família `10.1.x` que a carta de serviços da
        // UNAI cita como `010.01.05`, e bate com o que ela descreve: cobrança por página impressa.
        //
        // 🔴 **É o preço de UMA lauda, e o documento tem tantas quantas forem as multas do imóvel.**
        // Este número é a ESTIMATIVA para a certidão típica (1 lauda) — imóvel com muitos autos sai
        // mais caro, e a diferença é repasse: quem fica com ela é o município. Se aparecer certidão
        // de várias laudas com frequência, o valor daqui é que tem de subir, não a margem.
        //
        // ⚠️ Envelhece quando a Prefeitura reajusta a tabela e ninguém percebe — por isso sai de
        // env, e a procedência fica escrita aqui, como no bloco `svma` logo abaixo.
        'taxa_reais' => (float) env('ADVOCACIA_UNAI_TAXA_REAIS', 14.60),

        // Piso da margem, na mesma escada do ONR/florestal/SVMA. Só vale quando a taxa existir.
        'margem_piso_reais' => (float) env('ADVOCACIA_UNAI_MARGEM_PISO_REAIS', 0),
    ],

    'svma' => [
        // 🔴 Prazo em dias CORRIDOS, mas o portal promete 30 dias ÚTEIS a contar da confirmação do
        // pagamento. 30 úteis ≈ 42 corridos; 45 dá folga para feriado municipal, que em São Paulo
        // não é raro. Encurtar isto faz o pedido falhar e ESTORNAR antes de a prefeitura estar
        // atrasada — o cliente perde a certidão que já estava em análise.
        'prazo_dias' => (int) env('ADVOCACIA_SVMA_PRAZO_DIAS', 45),

        // 💰 Taxa da prefeitura, REPASSE (quem fica com ela é o município), com a mesma escada de
        // margem do ONR e da florestal.
        //
        // 📖 **R$ 420,00**, lido no serviço 3587 do Portal SP156 em 2026-09-09. ⚠️ Uma fonte
        // secundária dizia R$ 366,20 — número velho. Fica em REAIS porque São Paulo fixa assim (a
        // florestal fica em UFEMG pelo motivo oposto), e o risco muda de lugar: aqui o valor
        // envelhece quando a prefeitura reajusta e ninguém percebe. Conferir contra o BOLETO do
        // primeiro pedido: a tabela diz quanto DEVE ser, o boleto diz quanto É.
        'taxa_reais' => (float) env('ADVOCACIA_SVMA_TAXA_REAIS', 420.00),

        // Piso de margem em reais: percentual sozinho não paga trabalho HUMANO. Mesmo motivo do
        // piso da florestal.
        'margem_piso_reais' => (float) env('ADVOCACIA_SVMA_MARGEM_PISO_REAIS', 0),
    ],

    // ── CETESB — Certidão Negativa de Débitos Financeiros (A28/A94 do Anexo III) ──
    'cetesb_cnd' => [
        // 🔴 Prazo em dias CORRIDOS, e NÃO é o prazo de emissão: a carta de serviço do estado
        // promete a certidão em "até 10 minutos" depois de PAGA, e é verdade. O que demora é a
        // compensação do emolumento, único trecho fora do nosso controle. Encurtar isto faz o
        // pedido falhar e ESTORNAR enquanto o pagamento ainda compensa — o cliente perde uma
        // certidão que estava a caminho.
        'prazo_dias' => (int) env('ADVOCACIA_CETESB_CND_PRAZO_DIAS', 7),

        // 💰 Emolumento em **UFESP**, não em reais, pelo mesmo motivo da florestal (que fica em
        // UFEMG): a CETESB fixa em unidade indexada e o valor muda todo 1º de janeiro.
        //
        // 📖 **4 UFESP**, lido em 2026-09-09 na página do serviço
        // (`sigam.ambiente.sp.gov.br/sigam3/Default.aspx?idPagina=16623`): "O custo da emissão é de
        // 4 UFESP por certidão".
        //
        // 🔴 **A carta de serviço do estado exibe R$ 138,00 — e esse número está VELHO.** 138,00 é
        // 4 × a UFESP de 2023 (R$ 34,26 = R$ 137,04); com a de 2026 dá R$ 153,68. É a prova viva do
        // motivo de guardar a unidade e não o real: quem copiou reais uma vez ficou 3 anos vendendo
        // pelo preço errado, calado.
        'taxa_ufesp' => (float) env('ADVOCACIA_CETESB_CND_TAXA_UFESP', 4),

        // Valor da UFESP do exercício. 📖 **R$ 38,42** de 01/01/2026 a 31/12/2026, Comunicado
        // DICAR-88/25 de 17-12-2025 (tabela oficial da SEFAZ-SP). Atualizar todo janeiro; enquanto
        // não atualizar, o preço fica DEFASADO PARA BAIXO e a diferença sai do nosso caixa.
        'ufesp_valor' => (float) env('ADVOCACIA_CETESB_CND_UFESP_VALOR', 38.42),

        // Piso da margem em reais: percentual sozinho não paga trabalho HUMANO, e aqui cada pedido
        // é alguém entrando no SIGAM, pagando e baixando o PDF. Mesma rede da florestal e da SVMA.
        'margem_piso_reais' => (float) env('ADVOCACIA_CETESB_CND_MARGEM_PISO', 12.00),
    ],

    'cartorio_pj_certidao' => [
        // 🔴 Prazo em dias CORRIDOS, com FOLGA de propósito. Entre o pedido e a certidão há um
        // pagamento a compensar e um cartório com expediente próprio; encurtar isto faz o pedido
        // FALHAR e ESTORNAR enquanto o documento ainda está a caminho — o cliente perde uma
        // certidão que ia chegar. Mesma lição da CETESB.
        'prazo_dias' => (int) env('ADVOCACIA_CARTORIO_PJ_PRAZO_DIAS', 10),

        // 💰 Emolumento do CARTÓRIO, em reais. **Nasce ZERO de propósito**: sem custo conhecido a
        // fonte não fica `pronta()` e não aparece para venda. Vender repasse sem saber o custo é
        // apostar dinheiro nosso — é a regra que a CETESB estabeleceu e vale para todo intermediado.
        //
        // 📖 **AINDA NÃO MEDIDO.** As páginas públicas da Central ONRTDPJ não publicam a tabela
        // (conferido em 2026-09-09, R$ 0): o valor só aparece depois do login. Quem for medir, veja
        // que o emolumento é do estado do CARTÓRIO onde a PJ está registrada — não o do cliente —,
        // então este número é uma MÉDIA de partida e o caso caro precisa de teto.
        //
        // ⚠️ Em reais, e não em unidade indexada como a CETESB (UFESP) ou a florestal (UFEMG):
        // tabela de emolumento de cartório é publicada em reais e revista por ato do tribunal. Em
        // compensação ela envelhece calada — revisar a cada virada de ano.
        'taxa_reais' => (float) env('ADVOCACIA_CARTORIO_PJ_TAXA_REAIS', 0),

        // Piso da margem em reais: percentual sozinho não paga trabalho HUMANO, e aqui cada pedido
        // é alguém entrando na central, pagando e baixando o PDF. Mesma rede da CETESB e da SVMA.
        'margem_piso_reais' => (float) env('ADVOCACIA_CARTORIO_PJ_MARGEM_PISO', 12.00),
    ],

    'florestal_mg' => [
        'prazo_dias' => (int) env('ADVOCACIA_FLORESTAL_MG_PRAZO_DIAS', 30),

        // 💰 A DAE (taxa estadual) é REPASSE, não receita — mesma natureza do emolumento do ONR, e
        // por isso a mesma escada de margem por tier (`MargemOnrResolver`).
        //
        // 🔴 Guardada em **UFEMG**, não em reais: a taxa é FIXADA em unidades e o valor da UFEMG
        // muda todo 1º de janeiro por resolução da SEF. Gravar R$ aqui significa vender pelo preço
        // do ano passado a partir de janeiro, calado — e num produto de repasse a diferença sai do
        // nosso caixa.
        //
        // ⚠️ `dae_ufemg = 0` mantém a fonte INDISPONÍVEL (o preço fica `null` e o catálogo não
        // vende): enquanto o número real da certidão não for confirmado no DAE do IEF, é melhor não
        // vender do que vender por um custo inventado.
        //
        // 📖 O NÚMERO DA NORMA é **6,873962 UFEMG** (= R$ 39,80 em 2026). Vem do art. 11 da
        // Portaria IEF 114/2017 — "emolumentos ... no valor de R$ 22,35 ... corrigido anualmente
        // com base na variação da UFEMG" —, com a portaria de 26/10/2017 e a UFEMG de 2017 em
        // R$ 3,2514 (Resolução SEF 4.952/2016): 22,35 ÷ 3,2514 = 6,873962. **Preenchido no .env em
        // 2026-08-31** — a fonte VENDE a R$ 79,80. Falta bater contra o DAE emitido no primeiro
        // pedido: a norma diz quanto DEVE ser, o boleto diz quanto É. Se divergir, é só corrigir a
        // chave — preço, vitrine e cobrança acompanham. Trilha: docs/verticais/utam-handoff-florestal.md
        'dae_ufemg' => (float) env('ADVOCACIA_FLORESTAL_MG_DAE_UFEMG', 0),

        // Valor da UFEMG do exercício corrente (SEF-MG). **2026: R$ 5,7899** — lido na tabela
        // oficial "Taxas de Expediente 2026" (Lei 6.763/75, atualizada até a Lei 25.525 de
        // 09/10/2025). 2025 era R$ 5,5310; o reajuste anual é exatamente o motivo de a taxa ficar
        // em UFEMG e não em reais.
        'ufemg_valor' => (float) env('ADVOCACIA_FLORESTAL_MG_UFEMG_VALOR', 5.7899),

        // 🔴 PISO em reais sobre a margem. O percentual do ONR funciona porque lá o custo marginal
        // é ~zero (RPA); aqui cada pedido consome TEMPO HUMANO — abrir o SEI, instruir, acompanhar,
        // entregar. Sobre uma taxa pequena, 5% viram centavos e o pedido dá prejuízo. O piso é o
        // que garante que a margem pague o atendimento, e some quando o percentual o supera.
        //
        // ⚠️ Com a DAE da norma (R$ 39,80 em 2026) o piso NUNCA some: 25% dela são R$ 9,95, e os 4
        // tiers do `MargemOnrResolver` caem todos no piso — Corporativo e avulso pagam o mesmo
        // R$ 79,80. Enquanto a taxa for desse tamanho, a escada de margem é decorativa aqui.
        'margem_piso_reais' => (float) env('ADVOCACIA_FLORESTAL_MG_MARGEM_PISO', 40.00),
    ],

    'tjsp_distribuicao' => [
        // O tribunal não declara prazo. 1 h é o compromisso entre "sai na hora" e não pagar
        // conferência para ouvir "ainda não".
        'prazo_inicial_min' => (int) env('ADVOCACIA_TJSP_DIST_PRAZO_INICIAL_MIN', 60),
        'intervalos_min' => [60, 240, 720, 1440],
        'max_verificacoes' => (int) env('ADVOCACIA_TJSP_DIST_MAX_VERIFICACOES', 5),
    ],

    // O mesmo pedido conferido pelo SAJ lido por nós. A conferência é GRATUITA, então o ritmo
    // pode ser denso e a janela pode cobrir os "05 dias" que o TJSP imprime como prazo máximo:
    // 30+60+240+720+1440×6 min ≈ 6,7 dias. Na medição a certidão saiu antes da 1ª conferência.
    'tjsp_distribuicao_direta' => [
        // Conferir é GRÁTIS no SAJ (sem captcha na etapa 2): degraus curtos primeiro (2026-09-30).
        // Os ~30 min "medidos" até então eram só o 1º degrau antigo — o tribunal podia ter
        // emitido antes e ninguém olhava.
        'prazo_inicial_min' => (int) env('ADVOCACIA_TJSP_DIST_DIRETA_PRAZO_INICIAL_MIN', 5),
        'intervalos_min' => [5, 10, 20, 30, 60, 240, 720, 1440],
        'max_verificacoes' => (int) env('ADVOCACIA_TJSP_DIST_DIRETA_MAX_VERIFICACOES', 15),
    ],

    // TJMS pelo SAJ nosso. A revenda usava 1h/4h/12h/24h porque cada conferência custava
    // ~R$ 0,24; aqui a conferência é gratuita, então o primeiro degrau é curto. O TJMS costuma
    // emitir no mesmo dia (medido pela revenda em 2026-07-22).
    // TJAL pelo SAJ — mesmo motor e mesma conferência gratuita do TJSP/TJMS. Sem este bloco a
    // base caía no default de 30 min.
    'tjal_distribuicao_direta' => [
        'prazo_inicial_min' => (int) env('ADVOCACIA_TJAL_DIRETA_PRAZO_INICIAL_MIN', 5),
        'intervalos_min' => [5, 10, 20, 30, 60, 240, 720, 1440],
        'max_verificacoes' => (int) env('ADVOCACIA_TJAL_DIRETA_MAX_VERIFICACOES', 15),
    ],

    'tjms_distribuicao_direta' => [
        // Conferir é GRÁTIS no SAJ (sem captcha na etapa 2): degraus curtos primeiro (2026-09-30).
        // Os ~30 min "medidos" até então eram só o 1º degrau antigo — o tribunal podia ter
        // emitido antes e ninguém olhava.
        'prazo_inicial_min' => (int) env('ADVOCACIA_TJMS_DIRETA_PRAZO_INICIAL_MIN', 5),
        'intervalos_min' => [5, 10, 20, 30, 60, 240, 720, 1440],
        'max_verificacoes' => (int) env('ADVOCACIA_TJMS_DIRETA_MAX_VERIFICACOES', 15),
    ],

    // TJRJ — certidão cível de 2 etapas (RJ-only). `comarca`/`finalidade` exigem GRAFIA EXATA do
    // site (validar por smoke antes de liberar). SLA até 8 dias úteis → backoff mais longo que o
    // TJMS. `tipo_certidao=civel` é a regularidade da PJ. Fica gated em fontes_publicas_liberadas.
    'tjrj' => [
        /*
         * ═══ O CJE por robô próprio (`certidao_tjrj_civel` · `certidao_tjrj_falencia`) ═══
         *
         * Tudo abaixo foi medido em 2026-09-17 andando o assistente até o Resumo, nos dois ramos,
         * sem finalizar nenhum requerimento. O que está aqui é a grafia EXATA que a origem aceita —
         * e nesta família a grafia errada falha em SILÊNCIO: o assistente volta para a tela
         * anterior sem recado nenhum, que é indistinguível de sessão perdida.
         */

        // Telefone do requerente. A tela exige o campo e aplica máscara `(99) 9999-9999`.
        'telefone' => env('ADVOCACIA_TJRJ_TELEFONE', '(21)3133-2000'),

        // `CompFinalidade`, texto livre de 255 posições que a certidão imprime.
        // ⚠️ TEXTO SIMPLES: "Habilitacao em licitacao - art. 69 II Lei 14.133/2021" foi RECUSADO
        // (volta à tela da finalidade, sem recado); "Auditoria" passou. Sem pontuação de citação
        // legal, sem barra.
        'complemento_finalidade' => env('ADVOCACIA_TJRJ_COMPLEMENTO', 'Auditoria'),

        // Ids do `<select name="FinalidadeCombo">`. 🔴 As listas são DIFERENTES por ramo E por
        // competência: a cível do interior tem 7 opções, a cível da Capital tem 68, e a de falência
        // tem 2 nos dois ramos (`232` Concorrência · `233` Licitação — não existe "Outros").
        'finalidade_civel_interior' => env('ADVOCACIA_TJRJ_FINALIDADE_CIVEL_INTERIOR', '100'), // Outros (Ação Cível)
        'finalidade_civel_capital' => env('ADVOCACIA_TJRJ_FINALIDADE_CIVEL_CAPITAL', '172'),   // Auditoria
        'finalidade_falencia' => env('ADVOCACIA_TJRJ_FINALIDADE_FALENCIA', '233'),             // Licitação
        // Criminal: a lista do interior tem 43 nominais e NENHUM "Outros" — `27` Licitação é a
        // genérica; na Capital vale a de 68, com `172` Auditoria.
        'finalidade_criminal_interior' => env('ADVOCACIA_TJRJ_FINALIDADE_CRIMINAL_INTERIOR', '27'),
        'finalidade_criminal_capital' => env('ADVOCACIA_TJRJ_FINALIDADE_CRIMINAL_CAPITAL', '172'),
        // Fazendária: 13 no interior (`16` Concorrência e Licitação) e `177`, de mesmo nome, na Capital.
        'finalidade_fazendaria_interior' => env('ADVOCACIA_TJRJ_FINALIDADE_FAZENDARIA_INTERIOR', '16'),
        'finalidade_fazendaria_capital' => env('ADVOCACIA_TJRJ_FINALIDADE_FAZENDARIA_CAPITAL', '177'),

        /*
         * As 78 comarcas do ramo do INTERIOR => id do `<select name="Comarca">`, na ordem e na
         * grafia do portal. Capital, Niterói e Campos dos Goytacazes NÃO estão aqui: têm porta
         * própria (`solicitarCapital?comarca=…`) e o id não existe para elas — ver `ComarcaCje`.
         *
         * ⚠️ O rótulo COMPOSTO é informação, não enfeite: `Nova Iguaçu / Mesquita` e
         * `Porto Real - Quatis` declaram que a comarca responde por mais de um município, e é assim
         * que o resolvedor acha a sede sem um mapa município→comarca de 92 linhas.
         */
        'comarcas' => [
            'Angra dos Reis' => 383,
            'Araruama' => 341,
            'Arraial do Cabo' => 1022,
            'Barra do Piraí' => 385,
            'Barra Mansa' => 384,
            'Belford Roxo' => 1870,
            'Bom Jardim' => 343,
            'Bom Jesus de Itabapoana' => 342,
            'Búzios' => 2246,
            'Cabo Frio' => 386,
            'Cachoeiras de Macacu' => 344,
            'Cambuci' => 345,
            'Cantagalo' => 346,
            'Carapebus / Quissamã' => 2371,
            'Carmo' => 347,
            'Casimiro de Abreu' => 348,
            'Conceição de Macabu' => 349,
            'Cordeiro' => 350,
            'Duas Barras' => 351,
            'Duque de Caxias' => 388,
            'Engenheiro Paulo de Frontin' => 352,
            'Guapimirim' => 2219,
            'Iguaba Grande' => 2189,
            'Itaboraí' => 389,
            'Itaguaí' => 390,
            'Italva / Cardoso Moreira' => 2249,
            'Itaocara' => 353,
            'Itaperuna' => 391,
            'Itatiaia' => 2339,
            'Japeri' => 2342,
            'Laje do Muriaé' => 354,
            'Macaé' => 392,
            'Magé' => 393,
            'Mangaratiba' => 355,
            'Maricá' => 356,
            'Mendes' => 357,
            'Miguel Pereira' => 358,
            'Miracema' => 359,
            'Natividade' => 360,
            'Nilópolis' => 394,
            'Nova Friburgo' => 395,
            'Nova Iguaçu / Mesquita' => 396,
            'Paracambi' => 361,
            'Paraíba do Sul' => 362,
            'Paraty' => 363,
            'Paty do Alferes' => 2220,
            'Petrópolis' => 398,
            'Pinheiral' => 2331,
            'Piraí' => 364,
            'Porciúncula' => 365,
            'Porto Real - Quatis' => 2218,
            'Queimados' => 2209,
            'Resende' => 399,
            'Rio Bonito' => 366,
            'Rio Claro' => 367,
            'Rio das Flores' => 368,
            'Rio das Ostras' => 2162,
            'Santa Maria Madalena' => 369,
            'Santo Antônio de Pádua' => 370,
            'São Fidelis' => 371,
            'São Francisco do Itabapoana' => 2194,
            'São Gonçalo' => 400,
            'São João da Barra' => 372,
            'São João de Meriti' => 401,
            'São José do Vale do Rio Preto' => 2336,
            'São Pedro da Aldeia' => 373,
            'São Sebastião do Alto' => 374,
            'Sapucaia' => 375,
            'Saquarema' => 376,
            'Seropédica' => 2345,
            'Silva Jardim' => 377,
            'Sumidouro' => 378,
            'Teresópolis' => 402,
            'Trajano de Moraes' => 379,
            'Três Rios' => 403,
            'Valença' => 404,
            'Vassouras' => 380,
            'Volta Redonda' => 405,
        ],

        'tipo_certidao' => env('ADVOCACIA_TJRJ_TIPO', 'civel'),
        // ⚠️ A lista de finalidades é ESPECÍFICA por comarca+tipo_certidao (o endpoint devolve a
        // lista no 608). NÃO há string única pras comarcas: Capital cível tem "Cadastro" mas não
        // "Outros (Acao Civel)"; Petrópolis é o inverso (smoke 2026-07-25). Por isso o mapa
        // por-comarca abaixo. O `finalidade` global é só o último recurso p/ comarca fora do mapa.
        'finalidade' => env('ADVOCACIA_TJRJ_FINALIDADE', 'Cadastro'), // grafia exata do site
        // Finalidade por comarca (grafia SEM acento, como o site devolve). Chave = comarca resolvida.
        'finalidade_por_comarca' => [
            'Capital' => 'Cadastro',              // validado (Petrobras, smoke 2026-07-25)
            'Petrópolis' => 'Outros (Acao Civel)', // validado (FAMART, smoke 2026-07-25)
        ],
        // Município (CAIXA ALTA, minhareceita) → comarca (grafia exata). "Capital" p/ a capital.
        'comarca_por_municipio' => [
            'RIO DE JANEIRO' => 'Capital',
            // Grafia do portal CJE (www3.tjrj.jus.br/CJE): "Petrópolis" com acento, Title case
            // (sub-item de "Outras Comarcas"). A confirmar no smoke — se 606, ajustar pela grafia
            // que o InfoSimples devolver no errors[].
            'PETROPOLIS' => 'Petrópolis',
        ],
        // SLA de 8 dias úteis: 1ª conferência em 6h, depois 12h/24h/48h. Cada obter é pago.
        'prazo_inicial_min' => (int) env('ADVOCACIA_TJRJ_PRAZO_INICIAL_MIN', 360),
        'intervalos_min' => [360, 720, 1440, 2880],
        'max_verificacoes' => (int) env('ADVOCACIA_TJRJ_MAX_VERIFICACOES', 6),
    ],

    // TRF3 — Certidão de Distribuição (Justiça Federal 3ª Região, SP/MS). ESPECIAL: a etapa 1
    // (`certidao-distr`) JÁ resolve o veredito + numero_certidao; a etapa 2 (`obter-certidao`) só
    // baixa o PDF oficial. Sem GOV.BR. `abrangencia`/`tipo` default = Regional/Cível.
    'trf3' => [
        'abrangencia' => env('ADVOCACIA_TRF3_ABRANGENCIA', '1'), // 1 Regional
        'tipo' => env('ADVOCACIA_TRF3_TIPO', '1'),               // 1 Cível
        // Etapa 2 (download do PDF) sai em segundos: 1ª conferência rápida, poucas tentativas.
        'prazo_inicial_min' => (int) env('ADVOCACIA_TRF3_PRAZO_INICIAL_MIN', 2),
        'intervalos_min' => [2, 10, 30],
        'max_verificacoes' => (int) env('ADVOCACIA_TRF3_MAX_VERIFICACOES', 4),
    ],

    // TCE-SP Certidão de Apenados. `tipo_certidao` escolhe QUAL relação a origem devolve, e uma
    // chamada atende UM tipo — trocar por env muda o produto inteiro; vender os dois exigiria 2
    // chamadas pagas e decisão comercial, como na paginação sob demanda. Nunca fazer fan-out
    // automático.
    // ⚠️ `tipo_certidao` é INVERTIDO em relação ao que o painel documenta: **2 = licitação/
    // contrato/chamamento/celebração de parceria** e **1 = repasse**. Provado por 2 smokes pagos em
    // 2026-07-30 contra um CNPJ com impedimento de licitar VIGENTE e publicado pelo TCE-SP
    // (51.093.616/0001-95, Art. 156 III da Lei 14.133/21, 06/10/2025→06/10/2028): o `tipo_certidao=1`
    // devolveu certidão de "IMPEDIMENTOS DE REPASSE ... NÃO constam" (`nada_consta=true`), e o
    // `tipo_certidao=2` devolveu "CONSTA(M) ... IMPEDIMENTO(S) DE LICITAÇÃO/CONTRATO/CHAMAMENTO
    // PÚBLICO/CELEBRAÇÃO DE PARCERIA" com o apontamento listado. O default 1 anterior perguntava
    // sobre repasse e devolvia "Negativa" para empresa impedida de licitar — falso nada consta numa
    // fonte paga, o mesmo defeito de [[project-falso-nada-consta-lista]]. Nunca chegou a vender: a
    // fonte está fora de `fontes_publicas_liberadas`.
    'tce_sp' => [
        'tipo_certidao' => env('ADVOCACIA_TCE_SP_TIPO_CERTIDAO', '2'),
    ],

    // JUCESP. `inclui_inativas` na busca por sócio: empresa que o alvo DEIXOU é o que interessa numa
    // diligência de patrimônio (transferência, fraude à execução), então o default é incluir.
    'jucesp' => [
        'inclui_inativas' => (bool) env('ADVOCACIA_JUCESP_INCLUI_INATIVAS', true),
        // 2ª chamada que EMITE a ficha, a partir de um NIRE devolvido pela busca por CNPJ. R$ 0,50 =
        // mesma lógica da página adicional: é a mesma chamada de novo (custo R$ 0,26), não trabalho
        // novo, então cobrar o preço cheio de fonte tornaria a ficha inviável. Medição de 2026-07-30:
        // 3 de 4 CNPJs precisam desta etapa, então o preço tem de ser suave.
        'preco_ficha_nire' => (float) env('ADVOCACIA_JUCESP_PRECO_FICHA_NIRE', 0.50),
    ],

    // SIVISA-SP. Grafia do `municipio` (param OBRIGATÓRIO da origem): `simples` manda "SAO PAULO",
    // `com_uf` manda "SAO PAULO / SP" — a forma que o exemplo do painel ECOA. O eco do painel já se
    // provou formatado e não literal no `pm/sp/licenca-bombeiros` (mesmo " / SP" no eco, e o smoke
    // passou com o município puro), então o default é `simples` e a troca é por env: `611`/`612` são
    // billable e descobrir a grafia na marra custa dinheiro a cada tentativa.
    'sivisa' => [
        'formato_municipio' => env('ADVOCACIA_SIVISA_FORMATO_MUNICIPIO', 'simples'),
    ],

    // CAR. `demonstrativo_pdf` troca o slug do demonstrativo para a variante que devolve o PDF:
    // MESMA entrada e MESMA resposta, mais o documento. É toggle, não fonte nova — duas entradas de
    // catálogo para a mesma pergunta cobrariam duas vezes pelo mesmo trabalho.
    'car' => [
        'demonstrativo_pdf' => (bool) env('ADVOCACIA_CAR_DEMONSTRATIVO_PDF', false),
    ],

    // ONR. A doc pública lista `camada` sem dizer os valores aceitos; mandar palpite é `606`
    // faturado. Nasce VAZIO (param não é enviado) e só ganha valor depois que um smoke mostrar o
    // que a origem espera.
    'onr' => [
        'camada' => env('ADVOCACIA_ONR_CAMADA', ''),
    ],

    // SPU. `tipo_certidao` é eixo de produto e eixo de produto já mentiu no TCE-SP (painel
    // documentava 1 e 2 TROCADOS). Nasce vazio: sem valor, o param não vai e a origem aplica o
    // default dela — o smoke mostra qual é antes de qualquer decisão.
    'spu' => [
        // OBRIGATÓRIO na origem: sem ele, `606` FATURADO ("É necessário informar o parâmetro
        // 'tipo_certidao'", R$ 0,24 no smoke de 2026-07-30). O valor `1` foi PROVADO no mesmo dia:
        // devolveu "Certidão Negativa de Débitos Patrimoniais" da Petrobras, com código de controle
        // e PDF. Os demais valores seguem desconhecidos — descobrir custa R$ 0,24 por tentativa, e
        // só vale se algum cliente pedir outro tipo.
        'tipo_certidao' => env('ADVOCACIA_SPU_TIPO_CERTIDAO', '1'),
    ],

    // Grupos de apresentação da tela de seleção (ordem = ordem visual). As fontes judiciais
    // da fase 2 entram em grupos novos (judicial, trabalhista, integridade, passivo).
    // 🔎 SINÔNIMOS DA BUSCA DO CATÁLOGO — as palavras que o cliente digita e que NÃO estão no nome
    // da fonte. O nome é escrito pelo órgão ("CEAT — Ações Trabalhistas"), mas quem procura digita
    // o problema ("processo trabalhista", "reclamação de empregado"), o objeto ("carro", "fazenda")
    // ou o apelido ("dinheiro esquecido"). Sem isto, a busca só encontra quem já sabe o nome — e
    // quem já sabe o nome não precisa de busca.
    //
    // Entram no `data-busca` do card (invisíveis na tela) junto com nome, descrição, categoria,
    // órgão e UF de escopo. Termo aqui é minúsculo e SEM acento: o `data-busca` passa por
    // `Str::ascii` e o JS normaliza a digitação do mesmo jeito, então "protesto" acha "protestos" e
    // "veículo" acha "veiculo". Errar a grafia é problema do fuzzy do JS, não desta lista.
    'busca_sinonimos' => [
        // Veículos: ninguém procura "histórico veicular" — procura o carro.
        'historico_veicular' => 'carro moto caminhao automovel placa detran renavam frota veiculos',
        'confirmacao_veicular' => 'carro moto placa detran renavam dono do carro proprietario veiculo',

        // Imóvel urbano e registro.
        'pesquisa_previa_bens' => 'casa apartamento terreno imovel imoveis bens patrimonio matricula',
        'registradores_matricula' => 'matricula imovel cartorio registro de imoveis escritura casa terreno',
        'registradores_certidao' => 'certidao de matricula inteiro teor cartorio registro de imoveis imovel',
        'registradores_pesquisa_qualificada' => 'pesquisa qualificada dono do imovel proprietario bens onus penhora cartorio',
        'registradores_certidao_onus' => 'onus reais penhora hipoteca alienacao fiduciaria escritura compra e venda imovel cartorio',
        'registradores_certidao_vintenaria' => 'vintenaria 20 anos historico imovel antecessores usucapiao cartorio',
        'registradores_certidao_transcricao' => 'transcricao imovel antigo livro 3 antes de 1976 cartorio',
        'registradores_documento_arquivado' => 'copia escritura contrato planta documento arquivado titulo cartorio imovel',
        'registradores_monitor_registral' => 'monitorar matricula alerta penhora acompanhar imovel vigia escritura',
        'registradores_eprotocolo' => 'e-protocolo registrar escritura contrato registro de imoveis prenotacao',
        'pesquisa_previa_nacional' => 'bens imoveis brasil todos os estados patrimonio matricula nacional',
        'cnib_indisponibilidade' => 'cnib indisponibilidade bloqueio de bens bens bloqueados ordem judicial imovel vendedor',
        'registradores_certidao_propriedade' => 'certidao negativa de propriedade bens imoveis dono casa nada consta cartorio',
        'registradores_certidao_pacto' => 'pacto antenupcial regime de bens casamento conjuge escritura cartorio',
        'registradores_certidao_condominio' => 'convencao de condominio predio edificio regras apartamento cartorio',
        'registradores_certidao_livro3_garantias' => 'livro 3 garantias cedula penhor registro auxiliar cartorio',
        'registradores_certidao_livro3_auxiliar' => 'livro 3 registro auxiliar outros registros cartorio',
        'registradores_certidao_agronegocio' => 'agronegocio safra soja penhor rural cedula produtor fazenda garantia',
        'registradores_certidao_quesitos' => 'quesitos perguntas certidao especifica matricula cartorio',
        'registradores_certidao_negativa_penhor' => 'negativa de penhor garantia safra rural maquinas cartorio',
        'registradores_certidao_usucapiao' => 'usucapiao posse imovel sem escritura regularizacao cartorio',
        'registradores_certidao_situacao_juridica' => 'situacao juridica atual imovel onus proprietario restricoes matricula cartorio',
        'onr_mapa_registro' => 'cartorio do imovel registro de imoveis rural fazenda',
        'pref_sp_valor_referencia' => 'itbi valor venal imovel prefeitura sao paulo transmissao',
        'cnd_imovel_municipal' => 'iptu certidao negativa debitos imovel prefeitura inscricao imobiliaria carne',
        'situacao_fiscal_imovel' => 'iptu em aberto divida ativa debitos imovel prefeitura situacao fiscal inscricao imobiliaria carne',
        'spu_dados_imoveis' => 'terreno de marinha uniao foro laudemio praia imovel publico',
        'spu_certidao_imoveis' => 'terreno de marinha uniao foro laudemio certidao imovel publico',

        // Rural.
        'garantia_safra' => 'garantia safra seca semiarido agricultor familiar beneficio',
        'sigef_parcelas' => 'fazenda sitio chacara terra rural gleba incra georreferenciamento area rural',
        'sigef_detalhes_parcela' => 'fazenda terra rural gleba incra georreferenciamento matricula rural',
        'mapa_propriedade' => 'mapa propriedade rural sobreposicao terra indigena unidade conservacao desmatamento prodes embargo car sigef matricula assentamento quilombola supressao',
        'car_imovel' => 'cadastro ambiental rural fazenda sitio area rural poligono reserva legal',
        'car_demonstrativo' => 'reserva legal app area de preservacao fazenda rural ambiental',
        'cafir_imovel' => 'itr terra nua fazenda imovel rural receita',
        'cib_imovel' => 'cib cpf do imovel cadastro imobiliario brasileiro sinter inscricao iptu',
        'rfb_representacao_penal' => 'rffp representacao fiscal fins penais crime tributario sonegacao ministerio publico receita',
        'nirf_imovel' => 'itr nirf cib fazenda imovel rural receita certidao rural',
        'sncr_ccir' => 'ccir incra fazenda imovel rural certificado cadastro rural',

        // Ambiental — "meio ambiente" é o termo que as pessoas usam; nenhum nome de fonte o tem.
        'certidao_florestal_mg' => 'meio ambiente floresta madeira carvao lenha desmatamento ief semad sisema minas gerais reposicao florestal',
        'cetesb_cnd' => 'certidao negativa debito ambiental multa cetesb sao paulo estadual auto de infracao',
        'svma_certidao_ambiental' => 'certidao ambiental multa denuncia auto de infracao meio ambiente svma prefeitura sao paulo imovel',
        'pref_sp_multas_unai' => 'certidao auto de multa unai unicai multas administrativas extrato debitos muro calcada limpeza obra subprefeitura codigo contribuinte iptu prefeitura sao paulo imovel',
        'certidao_mpsp_civel' => 'certidao civel ministerio publico sao paulo improbidade inquerito procedimento extrajudicial mpsp',
        'certidao_trf_eleitoral' => 'certidao eleitoral justica federal candidato candidatura inelegibilidade registro trf cjf',
        'certidao_mpsp_criminal' => 'certidao criminal ministerio publico sao paulo noticia de fato procedimento investigatorio mpsp caocrim',
        'certidao_tjsp_criminal_2grau' => 'certidao criminal segundo grau segunda instancia distribuicao tribunal de justica sao paulo tjsp depro recursal antecedentes',
        'certidao_tjsp_criminal_eproc' => 'certidao criminal primeiro grau distribuicao eproc tribunal de justica sao paulo tjsp comarcas turmas recursais antecedentes acoes criminais',
        'ambiental_documento' => 'meio ambiente embargo ambiental multa ambiental auto infracao ibama icmbio desmatamento',
        'ibama_embargos' => 'meio ambiente embargo area embargada multa ambiental desmatamento',
        'ibama_debitos' => 'meio ambiente multa ambiental debito ambiental',
        'ibama_regularidade' => 'meio ambiente ctf cadastro tecnico federal regularidade ambiental',
        'ibama_autuacoes' => 'meio ambiente auto de infracao multa ambiental fiscalizacao',
        'cetesb_licenciamento' => 'meio ambiente licenca ambiental licenciamento poluicao sao paulo',
        'cetesb_areas_contaminadas' => 'meio ambiente contaminacao passivo ambiental solo poluicao sao paulo',
        'ccc_ie' => 'inscricao estadual ie icms cadastro de contribuinte ccc sintegra sefaz',
        'geosampa_melhoramento_viario' => 'melhoramento viario desapropriacao alargamento alinhamento imovel sql iptu sao paulo geosampa',
        'geosampa_metro_cptm' => 'metro cptm trem linha projetada area de influencia faixa de dominio desapropriacao obra imovel sql sao paulo geosampa',
        'geosampa_desapropriacao' => 'desapropriacao dup dis utilidade publica interesse social decreto expropriatoria imovel sql sao paulo geosampa',
        'geosampa_geotecnico' => 'geotecnico solo mole risco geologico escorregamento talude fundacao terreno aptidao imovel sql sao paulo geosampa',
        'geosampa_areas_contaminadas' => 'area contaminada passivo ambiental sigac svma cetesb contaminacao solo imovel sql sao paulo geosampa',
        'geosampa_tombamento' => 'tombamento patrimonio historico cultural conpresp condephaat iphan zepec area envoltoria imovel tombado sao paulo geosampa',
        'siam_processos' => 'meio ambiente licenciamento ambiental minas gerais processo ambiental semad',

        // Trabalhista.
        'cndt' => 'trabalhista justica do trabalho divida trabalhista certidao negativa debito',
        'ceat_trt' => 'trabalhista justica do trabalho reclamacao trabalhista empregado processo trabalhista trt',
        'ceat_trt_digital' => 'trabalhista eletronico pje digital justica do trabalho reclamacao trabalhista processo eletronico trt',
        'certidao_mpt' => 'trabalhista ministerio publico do trabalho inquerito trabalhista',
        'mte_certidao_debitos' => 'trabalhista ministerio do trabalho multa trabalhista fiscalizacao',
        'sit_trabalho_escravo' => 'lista suja trabalho escravo trabalho analogo escravidao',
        'falencias' => 'falencia recuperacao judicial concordata insolvencia quebra',

        // Criminal.
        'antecedentes_pf' => 'ficha criminal antecedentes criminais crime policia federal atestado',
        'antecedentes_sp' => 'ficha criminal antecedentes criminais crime policia civil atestado',
        'mandado_prisao' => 'foragido procurado prisao crime bnmp mandado',
        'cnj_seeu_processos' => 'execucao penal preso pena crime cumprimento de pena',

        // Protesto e dívida.
        'protestos' => 'titulo protestado cartorio de protesto divida protestada ieptb nacional data do protesto',
        'cadin_nacional' => 'cadin divida ativa uniao pgfn fgts previdencia inscricao parcelamento sispar devedor inadimplente',
        'credito_score_pf' => 'credito score serasa spc scpc boa vista negativacao nome sujo inadimplente devedor restricao cpf',
        'credito_score_pj' => 'credito score serasa spc scpc boa vista negativacao inadimplente risco restricao empresa cnpj',
        'cadastro_quod' => 'credito bureau quod cadastro endereco telefone localizar pessoa empresa',
        'renda_presumida' => 'renda salario classe economica faixa de renda profissao capacidade de pagamento inquilino fiador',
        'pgfn_devedores' => 'divida ativa devedor inadimplente lista de devedores uniao',
        'pge_sp_divida_ativa' => 'divida ativa devedor inadimplente estado sao paulo',
        'sefaz_mg_cadin' => 'cadin inadimplente divida estadual minas gerais',
        'sefaz_sp_cadin' => 'cadin inadimplente divida ativa estadual sao paulo fazenda',
        'sefaz_mg_protesto' => 'protesto divida ativa estadual minas gerais',
        'pref_sp_cadin' => 'cadin inadimplente divida municipal prefeitura sao paulo',

        // Fiscal e cadastro.
        // 🔴 Os termos da Análise Fiscal migraram para cá em 2026-09-03, junto com o dado: quem
        // busca "regime tributário" tem de achar o card que hoje entrega isso, e um verbete
        // apontando para a chave legada devolveria busca vazia (`BuscaCatalogoTest`).
        'cadastro' => 'situacao cadastral cnpj cartao cnpj dados da empresa razao social '
            .'regime tributario simples nacional lucro presumido lucro real parecer analise fiscal',
        'cnd_federal' => 'certidao negativa receita federal pgfn regularidade fiscal debito federal',
        'geosampa_imovel_notificado' => 'imovel notificado funcao social peuc iptu progressivo desapropriacao titulos parcelamento edificacao utilizacao compulsorios sao paulo geosampa',
        'geosampa_tca' => 'termo compromisso ambiental tca svma plantio compensacao corte arvore supressao vegetacao sao paulo geosampa',
        'geosampa_vegetacao_significativa' => 'vegetacao significativa arvore supressao corte restricao obra svma lote sao paulo geosampa',
        'cnd_obra' => 'certidao obra cno cadastro nacional de obras inss previdenciaria construcao habite-se matricula cei regularidade fiscal receita federal',
        'cnd_estadual' => 'pge-sp sefaz-sp sideb certidao unica divida ativa certidao negativa sefaz estadual icms regularidade estadual debito estadual',
        'cnd_municipal' => 'certidao negativa prefeitura iss municipal regularidade municipal debito municipal',
        'crf_fgts' => 'fgts caixa regularidade fundo de garantia crf certidao',
        'sintegra' => 'inscricao estadual icms cadastro de contribuinte',
        'receita_situacao_fiscal' => 'pendencia fiscal ecac relatorio de situacao fiscal receita federal',
        'pref_sp_ccm' => 'ccm inscricao municipal prefeitura sao paulo cadastro de contribuintes mobiliarios',

        // Societária e licenças.
        'jucesp_completa' => 'junta comercial contrato social socios quadro societario ficha cadastral empresa',
        'jucesp_simplificada' => 'certidao simplificada junta comercial jucesp nire capital social objeto filiais',
        'jucesp_documentos' => 'contrato social consolidacao alteracao contratual atos arquivados junta comercial documentos',
        'jucesp_documento' => 'contrato social consolidado inteiro teor ato arquivado junta comercial download pdf',
        'jucesp_nire_socio' => 'empresas do socio busca inversa participacao societaria junta comercial',
        'participacao_societaria' => 'socio quadro societario qsa empresas do socio participacao',
        'anvisa_empresa' => 'afe autorizacao de funcionamento vigilancia sanitaria anvisa alvara',
        'pm_sp_licenca_bombeiros' => 'avcb clcb bombeiros incendio vistoria alvara do corpo de bombeiros',
        'avcb_imovel' => 'avcb clcb bombeiros incendio vistoria alvara do corpo de bombeiros imovel endereco predio condominio',
        'sivisa_sp' => 'vigilancia sanitaria licenca sanitaria alvara sanitario sao paulo',
        'inpi_marcas_titular' => 'marca registrada propriedade industrial patente inpi',

        // Integridade.
        'ceis' => 'licitacao empresa impedida inidonea sancao lista suja licitar',
        'cnep' => 'lei anticorrupcao empresa punida sancao licitacao',
        'cepim' => 'ong entidade impedida convenio sancao',
        'leniencia' => 'acordo de leniencia delacao corrupcao cgu',
        'improbidade' => 'improbidade administrativa condenacao cnj agente publico',
        'certidao_tcu' => 'licitacao inidoneo inabilitado tribunal de contas',
        'tcu_contas_irregulares' => 'contas irregulares julgadas tcu tribunal de contas gestor recurso publico',
        'tcu_contas_irregulares_eleitoral' => 'contas irregulares eleitoral inelegivel inelegibilidade candidato tcu tribunal de contas',
        'tce_sp_apenados' => 'licitacao apenado inidoneo tribunal de contas sao paulo',

        // Pessoa e identificação — o grupo em que a busca por palavra rende mais.
        'busca_cpf_por_nome' => 'achar cpf descobrir cpf pelo nome localizar pessoa',
        'titular_telefone' => 'telefone celular numero dono do telefone localizar pessoa whatsapp',
        'titular_email' => 'email e-mail dono do email localizar pessoa',
        'obito_registro' => 'obito falecido morte assento livro folha cartorio registro civil onde foi registrado busca',
        'certidao_obito' => 'certidao de obito atestado de obito inventario espolio falecido morte cartorio registro civil segunda via',
        'bcb_valores_receber' => 'dinheiro esquecido valores a receber banco central svr saldo esquecido',

        // Processual — quem procura digita "processo".
        'tjsp_esaj_primeiro_grau' => 'processo judicial esaj acao tribunal de justica sao paulo',
        'tjsp_esaj_segundo_grau' => 'processo judicial recurso apelacao esaj sao paulo segunda instancia',
        'tjrj_eproc_primeiro_grau' => 'processo judicial eproc acao tribunal de justica rio de janeiro primeira instancia',
        'tjrj_eproc_segundo_grau' => 'processo judicial recurso apelacao agravo eproc tribunal de justica rio de janeiro segunda instancia',
        'tjmg_eproc_primeiro_grau' => 'processo judicial eproc acao tribunal de justica minas gerais primeira instancia',
        'tjrs_eproc_primeiro_grau' => 'processo judicial eproc acao tribunal de justica rio grande do sul primeira instancia',
        'tjsc_eproc_primeiro_grau' => 'processo judicial eproc acao tribunal de justica santa catarina primeira instancia',
        'tjmg_eproc_segundo_grau' => 'processo judicial recurso apelacao agravo eproc tribunal de justica minas gerais segunda instancia',
        'tjrs_eproc_segundo_grau' => 'processo judicial recurso apelacao agravo eproc tribunal de justica rio grande do sul segunda instancia',
        'tjsc_eproc_segundo_grau' => 'processo judicial recurso apelacao agravo eproc tribunal de justica santa catarina segunda instancia',
        'tjac_eproc_primeiro_grau' => 'processo judicial eproc tribunal de justica acre primeira instancia',
        'tjac_eproc_segundo_grau' => 'processo judicial recurso apelacao agravo eproc tribunal de justica acre segunda instancia',
        'tjpr_eproc_primeiro_grau' => 'processo judicial eproc tribunal de justica parana primeira instancia',
        'tjsp_eproc_primeiro_grau' => 'processo judicial eproc tribunal de justica sao paulo primeira instancia cpf cnpj fazenda publica turma recursal',
        'tjsp_eproc_segundo_grau' => 'processo judicial recurso apelacao agravo eproc tribunal de justica sao paulo segunda instancia cpf cnpj',
        'tjpr_eproc_segundo_grau' => 'processo judicial recurso apelacao agravo eproc tribunal de justica parana segunda instancia',
        'tjms_eproc_primeiro_grau' => 'processo judicial eproc tribunal de justica mato grosso do sul primeira instancia',
        'tjms_eproc_segundo_grau' => 'processo judicial recurso apelacao agravo eproc tribunal de justica mato grosso do sul segunda instancia',
        'tjse_eproc_primeiro_grau' => 'processo judicial eproc tribunal de justica sergipe primeira instancia',
        'trf4_processos_primeiro_grau' => 'processo judicial justica federal acao trf4 parana rio grande do sul santa catarina primeira instancia',
        'trf1_pje_primeiro_grau' => 'processo judicial justica federal acao trf1 mato grosso goias bahia distrito federal brasilia para maranhao piaui tocantins amazonas acre amapa rondonia roraima cuiaba goiania salvador belem sao luis teresina manaus primeira instancia',
        'trf1_pje_segundo_grau' => 'processo judicial justica federal acao trf1 mato grosso goias bahia distrito federal brasilia para maranhao piaui tocantins amazonas acre amapa rondonia roraima cuiaba goiania salvador belem sao luis teresina manaus segunda instancia recurso apelacao agravo',
        'trf4_processos_segundo_grau' => 'processo judicial justica federal recurso apelacao agravo trf4 segunda instancia',
        'tjsp_eproc_distribuicao' => 'processo judicial eproc tribunal de justica sao paulo processo novo distribuicao',
        'tjsp_eproc_distribuicao_primeiro_grau' => 'processo judicial eproc tribunal de justica sao paulo processo novo distribuicao primeira instancia primeiro grau',
        'tjsp_eproc_distribuicao_segundo_grau' => 'processo judicial eproc tribunal de justica sao paulo processo novo distribuicao segunda instancia segundo grau recurso',
        'tjpr_projudi_primeiro_grau' => 'processo judicial projudi acao tribunal de justica parana primeira instancia',
        'tjpr_projudi_segundo_grau' => 'processo judicial recurso apelacao agravo projudi tribunal de justica parana segunda instancia',
        'trf2_processos' => 'processo judicial justica federal acao rio de janeiro espirito santo',
        'trf5_processos' => 'processo judicial justica federal acao nordeste',
        'tse_processos' => 'processo eleitoral justica eleitoral acao tse',
        'carf_processo' => 'processo administrativo fiscal recurso tributario carf receita',
        'comprot_processo' => 'processo administrativo ministerio da fazenda protocolo',
        'cvm_processo_administrativo' => 'processo administrativo mercado de capitais cvm sancionador',
        'mp_sp_inquerito_civil' => 'inquerito civil ministerio publico acao civil publica sao paulo',

        // 🔴 A SIGLA da UF, para quem filtra o estado digitando "MG"/"SP" em vez de "Minas Gerais".
        // O nome destes cards traz o estado por extenso ou dentro de uma sigla colada ("TJMG"), e
        // busca por palavra inteira — que é a regra das siglas de 2 letras — não enxerga nenhum dos
        // dois. Só entra onde a fonte é mesmo daquele estado: pôr "sp" num card nacional devolveria
        // meio catálogo para quem pediu São Paulo.
        'certidao_tjes' => 'es espirito santo vitoria certidao negativa nada consta estadual civel criminal execucao fiscal recuperacao judicial',
        'certidao_tjes_civel_2g' => 'es espirito santo civel segundo grau tribunal',
        'certidao_tjes_criminal_2g' => 'es espirito santo criminal segundo grau tribunal',
        'certidao_tjpa_civel' => 'pa para belem certidao distribuicao feitos civeis tribunal',
        'certidao_tjmg_civel' => 'mg minas gerais processo civel estadual comarca',
        'certidao_tjmg_criminal' => 'mg minas gerais criminal estadual comarca ficha criminal',
        'certidao_trf6_civel' => 'mg minas gerais justica federal civel',
        'certidao_trf6_criminal' => 'mg minas gerais justica federal criminal',
        'certidao_trf3_criminal' => 'sp ms sao paulo mato grosso do sul justica federal criminal trf3',
        'certidao_trf3_eleitoral' => 'sp ms sao paulo mato grosso do sul justica federal eleitoral candidato candidatura inelegibilidade trf3',
        'certidao_trf6_eleitoral' => 'mg minas gerais justica federal eleitoral candidato candidatura inelegibilidade trf6',
        'sefaz_mg_cadin' => 'mg cadin inadimplente divida estadual minas gerais',
        'sefaz_sp_cadin' => 'sp sao paulo cadin inadimplente divida estadual',
        'sefaz_mg_protesto' => 'mg protesto divida ativa estadual minas gerais',
        'siam_processos' => 'mg meio ambiente licenciamento ambiental minas gerais processo ambiental semad',
        'certidao_florestal_mg' => 'mg meio ambiente floresta madeira carvao lenha desmatamento ief semad sisema minas gerais reposicao florestal',
        'svma_certidao_ambiental' => 'sp sao paulo certidao ambiental multa denuncia auto de infracao svma',
        'pref_sp_multas_unai' => 'sp sao paulo certidao auto de multa unai unicai multas administrativas subprefeitura',
        'cetesb_cnd' => 'sp sao paulo certidao negativa debito ambiental multa cetesb estadual',
        'certidao_mpsp_civel' => 'sp sao paulo certidao civel ministerio publico mpsp improbidade',
        'certidao_mpsp_criminal' => 'sp sao paulo certidao criminal ministerio publico mpsp',
        'certidao_tjsp_criminal_2grau' => 'sp sao paulo certidao criminal segundo grau segunda instancia tribunal de justica tjsp depro recursal',
        'certidao_tjsp_criminal_eproc' => 'sp sao paulo certidao criminal primeiro grau distribuicao eproc tribunal de justica tjsp comarcas turmas recursais',
        'obito_registro' => 'obito falecido falecimento morte assento livro folha cartorio registro civil onde foi registrado busca crc arpen',
        'certidao_obito' => 'certidao de obito atestado de obito inventario espolio falecido morte cartorio registro civil segunda via crc arpen',
        'certidao_tjsp_civel' => 'sp sao paulo processo civel distribuicao',
        'certidao_tjsp_criminal' => 'sp sao paulo criminal distribuicao ficha criminal',
        'certidao_tjsp_falencias' => 'sp sao paulo falencia recuperacao judicial concordata',
        'certidao_tjsp_inventarios' => 'sp sao paulo inventario espolio heranca',
        'certidao_tjsp_execucao_penal' => 'sp sao paulo execucao penal pena crime',
        'tjsp_esaj_primeiro_grau' => 'sp sao paulo processo judicial esaj acao tribunal de justica',
        'tjsp_esaj_segundo_grau' => 'sp sao paulo processo judicial recurso apelacao esaj segunda instancia',
        'tjrj_eproc_primeiro_grau' => 'rj rio de janeiro processo judicial eproc acao',
        'tjrj_eproc_segundo_grau' => 'rj rio de janeiro processo judicial recurso apelacao agravo eproc segunda instancia',
        // `tjdf` e `tjdft` juntos: o tribunal é citado das duas formas, e quem digita a sigla curta
        // não pode ficar sem o card. `brasilia` entra porque é como o cliente chama a praça.
        //
        // ⚠️ UMA linha só, de propósito. Este array tem ~20 chaves DUPLICADAS (as irmãs do eproc
        // inclusive): em PHP a última vence, então o primeiro texto some calado e metade dos
        // sinônimos escritos nunca chegou à busca. Aqui os dois conjuntos vêm juntos na mesma
        // string — mesmo defeito que o `portaisPendentes` do RPA, e a mesma correção.
        'tjdft_pje_primeiro_grau' => 'df dft distrito federal brasilia tjdf tjdft processo judicial pje acao '
            .'tribunal de justica distrito federal e territorios primeira instancia',
        'tjdft_pje_segundo_grau' => 'df dft distrito federal brasilia tjdf tjdft processo judicial recurso apelacao '
            .'agravo recurso especial pje segunda instancia camara turma',
        'tjmg_eproc_primeiro_grau' => 'mg minas gerais belo horizonte processo judicial eproc acao',
        'tjrs_eproc_primeiro_grau' => 'rs rio grande do sul  processo judicial eproc acao',
        'tjsc_eproc_primeiro_grau' => 'sc santa catarina  processo judicial eproc acao',
        'tjmg_eproc_segundo_grau' => 'mg minas gerais processo judicial recurso apelacao agravo eproc segunda instancia',
        'tjrs_eproc_segundo_grau' => 'rs rio grande do sul processo judicial recurso apelacao agravo eproc segunda instancia',
        'tjsc_eproc_segundo_grau' => 'sc santa catarina processo judicial recurso apelacao agravo eproc segunda instancia',
        'tjac_eproc_primeiro_grau' => 'ac acre rio branco processo judicial eproc acao',
        'tjac_eproc_segundo_grau' => 'ac acre processo judicial recurso apelacao agravo eproc segunda instancia',
        'tjpr_eproc_primeiro_grau' => 'pr parana curitiba processo judicial eproc acao',
        'tjsp_eproc_primeiro_grau' => 'sp sao paulo processo judicial eproc acao',
        'tjsp_eproc_segundo_grau' => 'sp sao paulo processo judicial recurso apelacao agravo eproc segunda instancia',
        'tjpr_eproc_segundo_grau' => 'pr parana processo judicial recurso apelacao agravo eproc segunda instancia',
        'tjms_eproc_primeiro_grau' => 'ms mato grosso do sul campo grande processo judicial eproc acao',
        'tjms_eproc_segundo_grau' => 'ms mato grosso do sul processo judicial recurso apelacao agravo eproc segunda instancia',
        'tjse_eproc_primeiro_grau' => 'se sergipe aracaju processo judicial eproc acao',
        'trf4_processos_primeiro_grau' => 'pr rs sc parana rio grande do sul santa catarina curitiba porto alegre florianopolis justica federal processo',
        'trf4_processos_segundo_grau' => 'pr rs sc justica federal trf4 recurso apelacao agravo segunda instancia',
        'tjsp_eproc_distribuicao' => 'sp sao paulo eproc processo novo distribuido',
        'tjsp_eproc_distribuicao_primeiro_grau' => 'sp sao paulo eproc processo novo distribuido primeiro grau',
        'tjsp_eproc_distribuicao_segundo_grau' => 'sp sao paulo eproc processo novo distribuido segundo grau',
        'tjpr_projudi_primeiro_grau' => 'pr parana curitiba processo judicial projudi acao',
        'tjpr_projudi_segundo_grau' => 'pr parana processo judicial recurso apelacao agravo projudi segunda instancia',
        'certidao_tjms' => 'ms mato grosso do sul processo civel certidao',
        'certidao_tjms_criminal' => 'ms mato grosso do sul campo grande processo criminal certidao distribuicao antecedentes',
        'certidao_tjms_falencia' => 'ms mato grosso do sul campo grande falencia concordata recuperacao judicial extrajudicial certidao',
        'certidao_tjms_crime_militar' => 'ms mato grosso do sul campo grande crime militar certidao',
        'certidao_tjms_inventarios' => 'ms mato grosso do sul campo grande inventario arrolamento certidao',
        'certidao_tjal_civel' => 'al alagoas maceio processo civel certidao distribuicao',
        'certidao_tjrs_civel' => 'rs rio grande do sul porto alegre processo civel certidao distribuicao alvara folha corrida',
        'certidao_tjrs_falencia' => 'rs rio grande do sul porto alegre falencia concordata recuperacao judicial certidao',
        'certidao_tjrs_familia' => 'rs rio grande do sul porto alegre familia sucessao inventario arrolamento partilha certidao',
        'certidao_tjrs_orfanologica' => 'rs rio grande do sul porto alegre orfanologico tutela curatela incapaz orfao certidao',
        'certidao_tjrs_insolvencia' => 'rs rio grande do sul porto alegre insolvencia civil devedor nao empresario certidao',
        'certidao_tjrs_execucao_patrimonial' => 'rs rio grande do sul porto alegre execucao patrimonial penhora credor certidao',
        'certidao_tjrs_execucao_fiscal' => 'rs rio grande do sul porto alegre execucao fiscal divida ativa estado fazenda certidao',
        'certidao_tjrs_folha_corrida' => 'rs rio grande do sul porto alegre alvara folha corrida antecedentes criminais condenacao pf',
        'certidao_tjrs_criminal' => 'rs rio grande do sul porto alegre criminal antecedentes condenacao transito em julgado certidao pf',
        'certidao_tjrs_inelegibilidade_criminal' => 'rs rio grande do sul inelegibilidade ficha limpa lc 135 criminal segundo grau eleitoral candidato',
        'certidao_tjrs_inelegibilidade_civel' => 'rs rio grande do sul inelegibilidade ficha limpa lc 135 civel segundo grau eleitoral candidato',
        'certidao_tjdft_civel' => 'df distrito federal brasilia processo civel certidao distribuicao nada consta nucer tjdft',
        'certidao_tjdft_falencia' => 'df distrito federal brasilia falencia recuperacao judicial concordata certidao nada consta nucer tjdft',
        'certidao_tjdft_criminal' => 'df distrito federal brasilia criminal antecedentes processo crime certidao nada consta nucer tjdft',
        'certidao_tjdft_especial' => 'df distrito federal brasilia especial civel criminal certidao nada consta nucer tjdft combinada',
        'certidao_tjrj_civel' => 'rj rio de janeiro capital niteroi campos processo civel certidao distribuicao cje comarca',
        'certidao_tjba_civel' => 'ba bahia salvador feira de santana processo civel certidao distribuicao nada consta tjba',
        'certidao_tjba_falencia' => 'ba bahia salvador recuperacao judicial falencia concordata certidao distribuicao tjba',
        'certidao_tjba_criminal' => 'ba bahia salvador processo criminal execucao penal certidao distribuicao tjba',
        'certidao_tjba_criminal_2g' => 'ba bahia salvador processo criminal segundo grau certidao distribuicao tjba',
        'certidao_tjba_juizado_civel' => 'ba bahia salvador juizado especial civel consumidor jec certidao distribuicao tjba',
        'certidao_tjba_inventario' => 'ba bahia salvador inventario arrolamento espolio certidao distribuicao tjba',
        'certidao_tjba_interdicao' => 'ba bahia salvador interdicao curatela capacidade civil certidao tjba',
        'certidao_tjba_eleitoral_2g' => 'ba bahia salvador eleitoral segundo grau certidao distribuicao tjba',
        'certidao_tjba_juizado_criminal' => 'ba bahia salvador juizado especial criminal jecrim certidao tjba',
        'certidao_tjmt_civel' => 'mt mato grosso cuiaba civel primeiro grau certidao distribuicao nada consta sec tjmt',
        'certidao_tjmt_criminal' => 'mt mato grosso cuiaba criminal primeiro grau certidao distribuicao nada consta sec tjmt',
        'certidao_tjmt_civel_2g' => 'mt mato grosso cuiaba civel segundo grau certidao distribuicao nada consta sec tjmt',
        'certidao_tjmt_criminal_2g' => 'mt mato grosso cuiaba criminal segundo grau certidao distribuicao nada consta sec tjmt',
        'certidao_tjmt_eleitoral_1g' => 'mt mato grosso cuiaba eleitoral criminal primeiro grau ficha limpa certidao distribuicao nada consta sec tjmt',
        'certidao_tjmt_eleitoral_2g' => 'mt mato grosso cuiaba eleitoral segundo grau ficha limpa certidao distribuicao nada consta sec tjmt',
        'certidao_tjrj_falencia' => 'rj rio de janeiro capital falencia concordata recuperacao judicial certidao distribuicao cje licitacao',
        'certidao_tjrj_criminal' => 'rj rio de janeiro capital criminal crime juri violencia domestica certidao distribuicao cje antecedentes',
        'certidao_tjrj_fazendaria' => 'rj rio de janeiro capital fazendaria fazenda publica divida ativa execucao fiscal certidao distribuicao cje',
        'certidao_tjal_criminal' => 'al alagoas maceio processo criminal certidao distribuicao antecedentes',
        'certidao_tjal_falencia' => 'al alagoas maceio falencia insolvencia recuperacao judicial concordata certidao',
    ],

    /*
     * Perguntas que NÃO se derivam do prefixo do tribunal (catálogo por pergunta, fase 1).
     * O conjunto marcado por padrão NÃO se declara aqui: é o que `EscadaPlanos::ordinaria()` disser
     * (ver `CatalogoPerguntas`), porque o flip de provider move fontes entre grátis e paga.
     */
    'perguntas_compostas' => [
        'processos_administrativos' => [
            'rotulo' => 'Processos administrativos e especiais',
            'texto' => 'Há processos administrativos, inquéritos ou execuções penais contra este alvo?',
            'fontes' => [
                'carf_processo', 'cade_processos', 'cvm_processo_administrativo', 'comprot_processo',
                'mp_sp_inquerito_civil', 'cnj_seeu_processos', 'tse_processos', 'rfb_representacao_penal',
            ],
        ],
        'sancoes_impedimentos' => [
            'rotulo' => 'Sanções e impedimentos',
            'texto' => 'Este alvo tem sanção, impedimento ou contas irregulares no poder público?',
            'fontes' => [
                'certidao_tcu', 'tcu_cnp', 'tcu_cni_inidoneo', 'tcu_cni_inabilitado',
                'tcu_contas_irregulares', 'tcu_contas_irregulares_eleitoral', 'improbidade',
                'cgu_cnc', 'cgu_cnc_agente_publico', 'ceis', 'cnep', 'cepim', 'leniencia', 'ceaf',
                'tce_sp_apenados', 'sit_trabalho_escravo',
            ],
        ],
        'risco_internacional' => [
            'rotulo' => 'Risco internacional',
            'texto' => 'Este alvo aparece em listas internacionais de sanções ou offshore?',
            'fontes' => ['ofac_sancoes', 'onu_sancoes', 'icij_offshore_leaks'],
        ],
    ],

    'grupos' => [
        'pessoa_fisica' => [
            'label' => 'Pessoa física',
            // 🔴 `obito` e `obito_parentescos` (Direct Data) foram DESCONTINUADAS em 2026-09-02,
            // por decisão do dono do produto. Elas respondiam "morreu, e quando" a partir de base
            // revendida — sem fé pública, sem comprovante da origem, e com a qualidade que a
            // revenda tem. Quem responde essa pergunta agora é `certidao_obito`, que traz o
            // DOCUMENTO do cartório.
            //
            // As classes continuam registradas e o presenter continua sabendo desenhá-las: lote
            // antigo tem de continuar abrindo. O que saiu foi a VENDA — ausência desta lista é o
            // que tira a fonte do catálogo, como diz a nota do grupo `patrimonio`.
            //
            // `certidao_obito` vem logo depois do `cadastro_pf` pelo mesmo motivo que a antecessora
            // vinha: a sequência de leitura é "o CPF existe" → "o titular morreu, e aqui está a
            // prova".
            'fontes' => ['busca_cpf_por_nome', 'titular_telefone', 'titular_email', 'investigativa_cpf', 'cadastro_pf', 'obito_registro', 'certidao_obito', 'quitacao_eleitoral', 'antecedentes_pf', 'antecedentes_sp', 'mandado_prisao'],
        ],
        'judicial' => [
            'label' => 'Certidões judiciais',
            // 🔴 `certidao_tjsp` VOLTOU À VENDA em 2026-09-10, e a nota que a tirava daqui estava
            // errada. (Antes desta data ela aparecia no grupo mesmo fora de
            // `fontes_publicas_liberadas`, porque sem aparecer quem procurava a certidão do TJSP não
            // achava nada com esse nome e acabava comprando a pesquisa processual achando que era a
            // mesma coisa — foi o que houve com o usuário 533. Hoje ela está nas duas listas.)
            // Ela dizia: "a `certidao_tjsp_civel` entrega o mesmo documento por um caminho que
            // funciona". Não entrega — aquela é do **SAJ** e esta é do **eproc**, dois acervos que
            // não se enxergam e que o próprio TJSP manda somar desde 31/03/2025. As duas ficam lado
            // a lado de propósito, e o card diz por que (ver `especificidades`).
            'fontes' => [...array_keys(\App\Services\Consultas\Tjgo\CertidoesAssistidas::MODALIDADES), 'certidao_tjgo_civel_1g_pf', 'certidao_tjgo_criminal_1g_pf', 'certidao_tjgo_civel_2g_pf', 'certidao_tjgo_criminal_2g_pf', 'certidao_tjgo_civel_2g_pj', 'certidao_tjgo_criminal_2g_pj', 'certidao_tjto_civel_1g', 'certidao_tjto_criminal_1g', 'certidao_tjto_falencia_1g', 'certidao_tjto_execucao_fiscal_1g', 'certidao_tjto_geral_1g', 'certidao_tjto_tutela_curatela_1g', 'certidao_tjto_civel_2g', 'certidao_tjto_criminal_2g', 'certidao_tjto_geral_2g', 'certidao_stj', 'certidao_trf', 'certidao_trf_criminal', 'certidao_trf_eleitoral', 'ceat_trt', 'ceat_trt_digital', 'certidao_mpt', 'certidao_mpf', 'certidao_tjms', 'certidao_tjms_criminal', 'certidao_tjms_falencia', 'certidao_tjms_crime_militar', 'certidao_tjms_inventarios', 'certidao_tjal_civel', 'certidao_tjal_criminal', 'certidao_tjal_falencia', 'certidao_tjrs_civel', 'certidao_tjrs_falencia', 'certidao_tjrs_familia', 'certidao_tjrs_orfanologica', 'certidao_tjrs_insolvencia', 'certidao_tjrs_execucao_patrimonial', 'certidao_tjrs_execucao_fiscal', 'certidao_tjrs_folha_corrida', 'certidao_tjrs_criminal', 'certidao_tjrs_inelegibilidade_criminal', 'certidao_tjrs_inelegibilidade_civel', 'certidao_tjdft_civel', 'certidao_tjdft_falencia', 'certidao_tjdft_criminal', 'certidao_tjdft_especial', 'certidao_trf3', 'certidao_trf3_criminal', 'certidao_trf3_eleitoral', 'certidao_tjrj_civel', 'certidao_tjrj_falencia', 'certidao_tjrj_criminal', 'certidao_tjrj_fazendaria', 'certidao_tjsc', ...$civeisTjsc, 'certidao_tjsp', 'certidao_tjsp_falencias', 'certidao_tjsp_inventarios', 'certidao_tjsp_civel', 'certidao_tjsp_criminal', 'certidao_tjsp_execucao_penal', 'certidao_tjsp_civel_2grau', 'certidao_tjsp_criminal_2grau', 'certidao_tjsp_criminal_eproc', 'certidao_mpsp_civel', 'certidao_mpsp_criminal', 'certidao_trf6_civel', 'certidao_trf6_criminal', 'certidao_trf6_eleitoral', 'certidao_tjmg_civel', 'certidao_tjmg_criminal', 'certidao_tjba_civel', 'certidao_tjba_falencia', 'certidao_tjba_criminal', 'certidao_tjba_criminal_2g', 'certidao_tjba_juizado_civel', 'certidao_tjba_inventario', 'certidao_tjba_interdicao', 'certidao_tjba_eleitoral_2g', 'certidao_tjba_juizado_criminal', 'certidao_tjmt_civel', 'certidao_tjmt_criminal', 'certidao_tjmt_civel_2g', 'certidao_tjmt_criminal_2g', 'certidao_tjmt_eleitoral_1g', 'certidao_tjmt_eleitoral_2g', 'certidao_tjes', 'certidao_tjes_civel_2g', 'certidao_tjes_criminal_2g', 'certidao_tjpa_civel'],
        ],
        'integridade' => [
            'label' => 'Integridade e sanções',
            'fontes' => [
                'certidao_tcu', 'tcu_cnp', 'tcu_cni_inidoneo', 'tcu_cni_inabilitado',
                'tcu_contas_irregulares', 'tcu_contas_irregulares_eleitoral',
                'improbidade', 'cgu_cnc', 'cgu_cnc_agente_publico', 'ceis', 'cnep', 'cepim',
                'leniencia', 'ceaf', 'tce_sp_apenados', 'sit_trabalho_escravo', 'rfb_representacao_penal',
                'ofac_sancoes', 'onu_sancoes', 'icij_offshore_leaks',
            ],
        ],
        'ambiental' => [
            'label' => 'Ambiental',
            'fontes' => [
                // A ESTADUAL de MG do grupo, e a única de atendimento assistido: o IEF só emite por
                // requerimento no SEI, então a etapa 1 é humana e o cliente não percebe diferença.
                'certidao_florestal_mg',
                // A MUNICIPAL do grupo, e a segunda de atendimento assistido: a SVMA só emite por
                // requerimento no SP156, com boleto e análise humana em três setores.
                'svma_certidao_ambiental',
                // A ESTADUAL de SP, terceira assistida: a CETESB exige cadastro no SIGAM e o
                // requerente tem de ser PESSOA FÍSICA, o que descarta conta de sistema PJ por
                // construção. É a única CERTIDÃO da CETESB — as duas abaixo são fonte de DADO.
                'cetesb_cnd',
                'ambiental_documento', 'ibama_embargos', 'ibama_debitos', 'ibama_regularidade', 'ibama_autuacoes',
                // Os dois ESTADUAIS do grupo, um por estado: SP (CETESB) e MG (SIAM). O resto é
                // federal — deixar isso implícito faria o grupo parecer cobertura nacional.
                'cetesb_licenciamento', 'cetesb_areas_contaminadas', 'siam_processos',
            ],
        ],
        'patrimonio' => [
            'label' => 'Patrimônio e ativos',
            // 🔴 `confirmacao_veicular` vem logo depois da `historico_veicular` porque é o par
            // dela: uma descobre a placa pelo CPF, a outra diz de quem a placa é HOJE. Esta lista é
            // a AUTORIDADE da vitrine — `grupos()` itera por ela, e `chavesDisponiveis()` sai daí.
            // Fonte registrada, precificada e liberada mas ausente daqui simplesmente não existe
            // para o catálogo: `pronta()` responde `true` e a tela nunca a oferece.
            'fontes' => [
                'bcb_valores_receber', 'inpi_marcas_titular', 'participacao_societaria',
                'historico_veicular', 'confirmacao_veicular',
            ],
        ],
        // 🔴 Imóvel são DOIS grupos, não um. Enquanto foi um balde só ("Imóveis e propriedade
        // rural"), a tarja do card — que é o `label` deste array, ver `_catalogo-fontes.blade.php`
        // — carimbava PROPRIEDADE RURAL na certidão de inteiro teor do RI Digital, e um cliente
        // escreveu em 2026-08-26 perguntando se a plataforma servia para imóvel urbano. Servia; o
        // rótulo é que não dizia. O corte é pela ENTRADA da fonte: o que se pede ao registro
        // (matrícula + cartório, ou CPF/CNPJ) atende urbano e rural; o que exige identificador
        // rural (CAR, NIRF/CIB, código da parcela) só existe para fazenda.
        'imoveis_registro' => [
            'label' => 'Registro de imóveis',
            'fontes' => [
                // Pesquisa Prévia do ONR: acha a MATRÍCULA pelo CPF/CNPJ do titular — a pergunta
                // inversa das duas abaixo, que exigem já saber qual é o imóvel. Vem primeiro de
                // propósito: é o passo anterior no mesmo fluxo (achar → visualizar → certidão), e é
                // para cá que os cards das outras duas mandam quem não sabe o número da matrícula.
                'pesquisa_previa_bens',
                'registradores_matricula', 'registradores_certidao',
                // Cadeia dominial (BETA): orçamento do cartório antes da cobrança; card com CTA próprio.
                'registradores_cadeia_dominial',
                // Produtos do RI Digital SEM integração (30/11/2026): não têm classe no registry, então a
                // vitrine os trata como "Em breve" (só com `?roadmap=1`). docs/provedores/onr/produtos-novos.md
                'registradores_pesquisa_qualificada',
                'registradores_certidao_onus',
                'registradores_certidao_vintenaria',
                'registradores_certidao_transcricao',
                'registradores_documento_arquivado',
                'registradores_monitor_registral',
                'registradores_eprotocolo',
                'pesquisa_previa_nacional',
                'cnib_indisponibilidade',
                'registradores_certidao_propriedade',
                'registradores_certidao_pacto',
                'registradores_certidao_condominio',
                'registradores_certidao_livro3_garantias',
                'registradores_certidao_livro3_auxiliar',
                'registradores_certidao_agronegocio',
                'registradores_certidao_quesitos',
                'registradores_certidao_negativa_penhor',
                'registradores_certidao_usucapiao',
                'registradores_certidao_situacao_juridica',
                // Patrimônio da União e valor de referência do ITBI paulistano: não são registro,
                // mas são perguntas sobre o IMÓVEL que ninguém procura no grupo rural. Grupo
                // próprio para duas fontes cada seria fatiar a vitrine em baldes de um item.
                'spu_dados_imoveis', 'spu_certidao_imoveis',
                'pref_sp_valor_referencia',
                // Cadastro Imobiliário Brasileiro (CIB): cadastro da prefeitura no Sinter. Mesma razão das três acima.
                'cib_imovel',
                // Certidão de débitos de IPTU do imóvel, pela inscrição, nas cidades da lista.
                'cnd_imovel_municipal',
                // Situação fiscal do imóvel (sem fé pública), mesma entrada, cobertura própria.
                'situacao_fiscal_imovel',
                // AVCB pelo endereço digitado do imóvel (SP). A do CNPJ segue em licenças.
                'avcb_imovel',
                // Entra pelo MESMO SQL do `pref_sp_valor_referencia` — o campo já existe na tela.
                // Fica aqui, e não no grupo `ambiental`, porque a pergunta é sobre o IMÓVEL (o lote
                // é atingido?), não sobre quem o consulta.
                'geosampa_melhoramento_viario',
                'geosampa_tombamento',
                'geosampa_areas_contaminadas',
                'geosampa_geotecnico',
                'geosampa_desapropriacao',
                'geosampa_metro_cptm',
                // A certidão da OBRA fecha o checklist do imóvel urbano: as seis linhas acima são
                // dado cartográfico municipal, esta é documento federal com fé pública. Fica no
                // mesmo grupo porque a pergunta é a mesma — o que pesa sobre este imóvel.
                'geosampa_imovel_notificado',
                'geosampa_tca',
                'geosampa_vegetacao_significativa',
                'cnd_obra',
            ],
        ],
        'imoveis_rural' => [
            'label' => 'Imóvel rural',
            'fontes' => [
                'sigef_parcelas',
                // 🔴 REPOSTA em 2026-08-30. Saiu em 2026-07-28 sob o argumento de que "o drill-down
                // por código não abre nenhum caso de uso novo" — o smoke pago de 2026-08-15 provou o
                // contrário: a descoberta traz matrícula e CNS, mas **não traz município nem UF**, e
                // sem os dois o `registradores/matric/pedido` não sai. O CNS também não resolve
                // local: `Cartorio/dados/cartorios-onr.php` é rol nominal por município, sem CNS.
                // Esta lista é a AUTORIDADE da vitrine (`chavesDisponiveis()` sai daqui), então
                // ausência aqui deixava a oferta "Onde a fazenda está registrada" com
                // `disponivel: false` no dossiê — botão que a tela desenha e nunca executa.
                'sigef_detalhes_parcela',
                'car_imovel', 'mapa_propriedade', 'car_demonstrativo',
                // Do ONR como as três de registro, e AINDA ASSIM rural: `params()` só manda `car`
                // (`OnrMapaRegistroImoveisFonte`), e CAR é Cadastro Ambiental RURAL. Quem decide o
                // grupo é a entrada aceita, não o operador que responde.
                'onr_mapa_registro',
                'cafir_imovel', 'nirf_imovel',
                'sncr_ccir',
                'garantia_safra',
            ],
        ],
        // 🔴 Categoria SEPARADA das certidões de propósito, e o rótulo diz o verbo, não o
        // substantivo: aqui se PESQUISA um acervo, não se EMITE documento. O usuário 533 comprou
        // `tjsp_primeiro_grau` (2026-08-17, lote 324) esperando a certidão do TJSP e recebeu o
        // print da tela do e-SAJ — que é exatamente o que esta fonte entrega. "Consultas
        // processuais" ao lado de "Certidões judiciais" não marcava a diferença; o chip
        // `Não é certidão` (CatalogoFontesAvulsas::especificidades) fecha o resto.
        'processual' => [
            'label' => 'Pesquisa processual',
            'fontes' => $fontesPesquisaProcessual,
        ],
        'passivo' => [
            'label' => 'Passivo e insolvência',
            'fontes' => [
                // O protesto de dívida ativa de MG tem escopo próprio, distinto dos cartórios nacionais.
                'sefaz_mg_protesto',
                'sefaz_mg_cadin',
                'sefaz_sp_cadin',
                'pgfn_devedores', 'cadin_nacional', 'protestos', 'falencias', 'mte_certidao_debitos',
                'pge_sp_divida_ativa', 'pge_sp_cndt',
                // Vieram do grupo de imóveis em 2026-08-26. São dívida do CONTRIBUINTE cobrada pela
                // prefeitura de São Paulo (IPTU incluso), não dado do imóvel — e `consultas.fonte_etapa`
                // já as tratava como passivo desde sempre: a vitrine é que dizia outra coisa.
                'pref_sp_divida_ativa', 'pref_sp_cadin',
                // Mesma lógica das duas acima, e o mesmo erro evitado: multa administrativa (muro,
                // calçada, limpeza, obra) é dívida do CONTRIBUINTE cobrada pela prefeitura, não
                // dado do imóvel nem questão ambiental. `consultas.fonte_etapa` já a trata como
                // passivo — a vitrine tinha de concordar.
                'pref_sp_multas_unai',
            ],
        ],
        // Bureau de crédito (Sollos, 2026-10-07). Grupo próprio, logo depois do passivo: é dado de base
        // privada, não registro oficial, e o card diz isso.
        'credito' => [
            'label' => 'Crédito e restrições',
            'fontes' => ['credito_score_pf', 'credito_score_pj', 'serasa', 'cadastro_quod', 'renda_presumida'],
        ],
        'fiscal' => [
            'label' => 'Cadastro e certidões fiscais',
            // `cadastro` (GRÁTIS, plano Gratuito) traz a ficha da RFB E o raio-X tributário.
            // 🔴 `analise_fiscal` SAIU da vitrine em 2026-09-03: era o mesmo dado da mesma chamada,
            // cobrado à parte só para monetizar a descoberta do regime. Virou um card só, grátis.
            // A chave continua no registry e no histórico — some só da prateleira, como a
            // `cnd_municipal_direta` abaixo.
            'fontes' => [
                'cadastro', 'cnd_federal',
                // 🔴 `cnd_municipal_direta` SAIU da vitrine em 2026-08-27 e não volta: é caminho de
                // EXECUÇÃO da `cnd_municipal`, não produto. Enquanto foram dois cards com o mesmo
                // nome, "a minha cidade entra?" exigia abrir duas coberturas e nenhuma das duas
                // mostrava a lista. Quem escolhe o caminho é o município do alvo, no
                // `ProcessarConsultaJob`. A chave continua viva no registry, no histórico e no
                // resultado — some só da prateleira.
                'cnd_estadual', 'cnd_estadual_propria', 'cnd_municipal', 'crf_fgts', 'cndt', 'sintegra', 'ccc_ie',
                'receita_situacao_fiscal',
                'pref_sp_ccm',
            ],
        ],
        // Separado do `fiscal` em 2026-07-30: com a ficha completa da JUCESP e o SIVISA o grupo
        // fiscal chegou a 16 fontes misturando certidão de débito com licença de funcionamento —
        // coisas que o usuário procura em momentos diferentes. O CCM fica no fiscal: é inscrição
        // municipal de tributo, não licença.
        'societaria_licencas' => [
            'label' => 'Societária e licenças',
            'fontes' => [
                'jucesp_completa', 'jucesp_simplificada', 'jucesp_documentos', 'jucesp_documento',
                'jucesp_nire_socio',
                'anvisa_empresa', 'pm_sp_licenca_bombeiros', 'sivisa_sp',
            ],
        ],
    ],
];
