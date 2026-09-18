<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    // As fontes Skynet não são InfoSimples: o gate delas é a ponte MTProto ligada e o comando
    // habilitado, UM POR COMANDO. Ligados aqui pelo mesmo motivo do token falso acima — o que este
    // teste mede é a lógica do CATÁLOGO, não se o ambiente de teste tem provedor de verdade.
    config()->set('telegram.ponte.ativa', true);
    config()->set('telegram.skynet.comandos.cpf', true);
    config()->set('telegram.skynet.comandos.placa', true);
    config()->set('telegram.skynet.comandos.nome', true);
    config()->set('telegram.skynet.comandos.telefone', true);
    config()->set('telegram.skynet.comandos.email', true);
    // Mesmo motivo do token falso acima: as 44 fontes da Justiça do Trabalho exigem saída
    // RESIDENCIAL em `pronta()` (sem IP residencial a origem devolve `403` em todo caminho). O que
    // este teste mede é a lógica do CATÁLOGO, não se o ambiente de teste tem proxy de verdade.
    config()->set('rpa.proxy_residencial.ativo', true);
});

test('publica somente fontes com fluxo por pessoa e smoke confirmado', function () {
    $fontesSp = [
        'mte_certidao_debitos',
        'sit_trabalho_escravo',
        'pref_sp_ccm',
        'pref_sp_divida_ativa',
        'pref_sp_cadin',
        'mp_sp_inquerito_civil',
        'pge_sp_divida_ativa',
        'pge_sp_cndt',
        'carf_processo',
        'comprot_processo',
        'cade_processos',
        'cvm_processo_administrativo',
        'cnj_seeu_processos',
        'ofac_sancoes',
        'onu_sancoes',
        'icij_offshore_leaks',
    ];
    // O critério de publicação é "smoke real com params aceitos e preço observado" — não
    // necessariamente um `200`: numa fonte de LISTA o `612` (nada consta) É a resposta de sucesso
    // do caminho negativo, e é ele que prova que a grafia dos params está certa (um param errado
    // devolveria 606/607, não 612).
    $liberadas = [
        'sit_trabalho_escravo',
        'pref_sp_ccm',
        'carf_processo',
        'cvm_processo_administrativo',
        'ofac_sancoes',
        'onu_sancoes',
        'icij_offshore_leaks',
        // Liberadas em 2026-07-27 por smoke com preço confirmado. O `mp_sp_inquerito_civil`
        // ganhou depois um smoke `200` real (3 inquéritos), fechando também o caminho positivo.
        'mp_sp_inquerito_civil',
        'pref_sp_cadin',
        // GOV.BR liberadas em 2026-07-28: autorização manual do solicitante nos portais de origem
        // destravou o 620, e ambas fecharam com smoke `200` real.
        'mte_certidao_debitos',
        'pge_sp_cndt',
        // `trf2_processos` saiu daqui em 2026-07-28: só o caminho negativo foi provado e dois
        // litigantes federais notórios do RJ deram "nada consta". Ver config/advocacia.php.
        //
        // `investigativa_cpf` (2026-08-26) é a primeira entrada desta lista que NÃO é InfoSimples:
        // vem do bot Skynet, pela ponte MTProto. O critério de publicação é o mesmo em espírito —
        // resposta real medida e contrato escrito (docs/provedores/skynet/) —, mas não há código
        // de provedor para citar, porque a origem é um chat e não uma API.
        'investigativa_cpf',
        // As outras duas da mesma ponte, pelo mesmo critério: `/placa` medido em 2026-08-27
        // (fixture `placa.txt`) e `/nome` em 2026-08-26 (fixture `nome.txt`). `/telefone` e
        // `/email` seguem FORA — nunca foram medidos, e sem fixture não há parser honesto.
        'confirmacao_veicular',
        'busca_cpf_por_nome',
        // As duas buscas por CONTATO fecharam o quarteto em 2026-08-27, com smoke real e fixture:
        // `/telefone` (registro único, com endereço) e `/email` (lista, os dois caminhos medidos).
        'titular_telefone',
        'titular_email',
        // TJMG/RUPE, 2026-08-27: a certidão judicial ESTADUAL de Minas, que não existe em
        // fornecedor nenhum. Critério de publicação cumprido do jeito mais forte possível — não é
        // fixture, é um pedido REAL protocolado e liberado (solicitação 202608270035507109), com
        // o PDF baixado e conferido. Origem gratuita, sem provedor: quem executa é o contêiner de
        // RPA contra o portal do tribunal.
        'certidao_tjmg_civel',
        'certidao_tjmg_criminal',
        // TJRS, 2026-09-14 — cível e falência pelo portal público, sem captcha e sem revenda.
        // À VENDA no mesmo dia: os dois desfechos foram exercidos contra a origem (certidão
        // negativa com código de controle, e a recusa devolvida sem cobrar), e as duas ressalvas
        // da medição — busca por NOME, recusa que não distingue processo de homônimo — estão
        // escritas no card com peso 4.
        'certidao_tjrs_civel',
        'certidao_tjrs_falencia',
        // TJDFT, 2026-09-15 — cível e falência pela API pública do NUCER, síncronas, gratuitas,
        // sem captcha e sem login. Critério de publicação cumprido pelo lado forte: SEIS certidões
        // reais emitidas e abertas, incluindo os TRÊS vereditos que a origem tem (negativa,
        // positiva com 313 páginas de processos, e positiva COM EFEITOS NEGATIVOS). Estão aqui
        // porque `pronta()` exige esta lista; quem SEGURA A VENDA é `advocacia.fontes_janela_admin`,
        // onde as duas ficam até a decisão comercial sobre o recorte de POLO PASSIVO.
        // TJBA — as quatro do Portal de Certidões, liberadas em 2026-09-17. API REST aberta, sem
        // captcha no contrato e SEM CUSTAS: a praça era classificada como paga por guia DAJE e a
        // medição derrubou. Provadas por emissões reais, negativa e POSITIVA (com o processo
        // listado). Seguram a venda em `fontes_janela_admin` até o DOCUMENTO ser entregue — o PDF
        // do tribunal é montado no cliente. A cível de 2º GRAU não entra: a origem devolve 400.
        'certidao_tjba_civel',
        'certidao_tjba_falencia',
        'certidao_tjba_criminal',
        'certidao_tjba_criminal_2g',
        'certidao_tjba_juizado_civel',
        'certidao_tjba_inventario',
        'certidao_tjba_interdicao',
        'certidao_tjba_eleitoral_2g',
        'certidao_tjba_juizado_criminal',
        'certidao_tjdft_civel',
        'certidao_tjdft_falencia',
        // As outras DUAS naturezas que a MESMA API emite, construídas em 2026-09-16 a pedido do
        // dono do produto ("todas que existem"): com elas o DF fica com as 4 do rádio externo.
        // A 5ª do enum (`ANTECEDENTES_PENAIS`) é interna — o POST externo devolve 422.
        'certidao_tjdft_criminal',
        'certidao_tjdft_especial',
        // TJRJ, 2026-09-17: o CJE da Corregedoria por robô próprio. 🔴 Ao contrário do TJDFT e do
        // TJSP, NENHUM requerimento real foi protocolado — protocolar é ato jurídico em nome do
        // consultado. Estão aqui porque `pronta()` exige esta lista para a fonte executar; quem
        // SEGURA A VENDA é `advocacia.fontes_janela_admin`, onde as duas ficam até o primeiro PDF
        // ser aberto e conferido.
        'certidao_tjrj_civel',
        'certidao_tjrj_falencia',
        // As outras duas competências pedíveis do CJE (2026-09-17), também em janela de admin.
        'certidao_tjrj_criminal',
        'certidao_tjrj_fazendaria',
        // TJSP, 2026-08-30: as 5 certidões de DISTRIBUIÇÃO (família `pedido-certidao`), sem
        // GOV.BR. Mesmo critério forte do TJMG — não é fixture: os 5 pedidos foram protocolados de
        // verdade e o PDF de cada um foi baixado e conferido contra o `modelo` pedido (certidões
        // 4276280 · 4276284 · 4276313 · 4276314 · 4276315).
        'certidao_tjsp_falencias',
        'certidao_tjsp_inventarios',
        'certidao_tjsp_civel',
        'certidao_tjsp_criminal',
        'certidao_tjsp_execucao_penal',
        // 2026-09-08 — o 2º GRAU cível, que as 5 acima não cobrem: o formulário público do TJSP
        // (`sco/abrirCadastro.do`) tem 6 modelos e nenhum campo de instância. Sai pela família
        // ANTIGA (`pedido-civel` + `instancia=2`), que voltou a ser possível quando
        // `obter-cert-1grau` saiu do ar em 2026-08-01 e VOLTOU antes de 2026-09-08. Mesmo critério
        // forte das 5: pedido REAL protocolado (2488753) e certidão REAL colhida.
        'certidao_tjsp_civel_2grau',
        // 2026-09-10 — o 1º grau do EPROC, irmã da de cima pelo mesmo par de slugs
        // (`pedido-civel` → `obter-cert-1grau`), com `instancia=1` em vez de `2`.
        //
        // 🔴 Não é fonte nova: é uma que estava PRONTA e ficou fora por diagnóstico errado nosso.
        // O critério forte das outras (pedido real protocolado + PDF conferido) foi satisfeito pelo
        // par: a etapa 2 está provada pela certidão 2488753, e foi o PDF dela que revelou por que
        // esta precisa existir — o rodapé declara os feitos "nos sistemas informatizados SAJ **e
        // eproc**", denunciando que a família `pedido-certidao` (só SAJ) entrega METADE do 1º grau.
        // ✅ O par completo em `instancia=1` FOI provado em 2026-09-10 (smoke pago R$ 0,52,
        // certidão 2502822) — este comentário dizia que faltava; ver
        // docs/verticais/imobiliaria/anexo-antecessores-sp.md#eproc.
        'certidao_tjsp',
        // 2026-09-10 — A52/A118: a irmã CRIMINAL da de cima, `tribunal/tjsp/pedido-criminal`.
        //
        // 🔴 Está liberada e **NÃO está à venda**, e as duas coisas são deliberadas. Liberada
        // porque `FonteGovBrInfoSimples::pronta()` exige esta lista para a fonte sequer executar;
        // fora da venda porque ela nasce em `advocacia.fontes_janela_admin`, onde só o admin
        // seleciona. É o mesmo par que `obito_registro`/`certidao_obito` usam.
        //
        // ⚠️ O critério forte das irmãs (pedido protocolado + PDF conferido) NÃO foi satisfeito
        // aqui, e é justamente por isso que ela está na janela: falta abrir o primeiro PDF e ler
        // se ela responde pelo **eproc** — fechando A52/A118 — ou se repete o acervo do **SAJ**
        // que a `certidao_tjsp_criminal` já vende, caso em que a fonte deve ser APAGADA, não
        // aberta. O caminho, esse, está medido: 100% / 43 s no painel do provedor.
        'certidao_tjsp_criminal_eproc',
        // 2026-09-09 — a segunda fonte de ATENDIMENTO ASSISTIDO do catálogo (a primeira é a
        // florestal do IEF). Não há smoke porque não há chamada externa: quem protocola é o
        // operador, no Portal SP156. O critério de publicação é o equivalente — taxa e prazo lidos
        // na fonte oficial, e o gate do imóvel impedindo pedido que o balcão recusaria.
        'svma_certidao_ambiental',
        // 2026-09-09 — a irmã dela: Certidão de Auto de Multa (UNAI), linha A31 do checklist de
        // imóvel urbano. Mesmo Portal SP156, mesma chave (Código de Contribuinte), mesmo
        // atendimento assistido. O critério de publicação aqui é o PREÇO, não o smoke: ela nasceu
        // gateada porque a taxa é por página impressa, e só entrou quando o valor foi lido na fonte
        // oficial — item `10.1.5.` ("Certidões em geral - por lauda", SAF 8295, R$ 14,60) da Tabela
        // de Preços Públicos da Prefeitura. Sem esse número `pronta()` continua false por
        // construção, mesmo com a chave listada aqui.
        'pref_sp_multas_unai',
        // 2026-09-09 — MPSP cível por ROBÔ PRÓPRIO (origem gratuita, sem login). Não há smoke de
        // provedor porque não há provedor: o critério de publicação é a prova ponta a ponta pela
        // pilha real — `sucesso` em 23 s, PDF de 50.113 bytes arquivado, código de validação
        // conferido. A criminal fica FORA: mesma origem devolve `Erro 400` (3 medições).
        'certidao_mpsp_civel',
        // A irmã criminal, liberada horas depois: devolvia `Erro 400` pela manhã e voltou à
        // tarde — instabilidade da origem. Natureza conferida no PDF (cabeçalho `CAOCRIM`).
        'certidao_mpsp_criminal',
        // TJSP 1º grau lido DIRETO do e-SAJ público, 2026-09-01. Primeira entrada desta lista que
        // não abre produto novo: ela SUBSTITUI a origem de `tjsp_primeiro_grau`, que já se vende,
        // por uma gratuita. Critério de publicação cumprido pelo lado mais forte — a resposta real
        // do portal foi comparada campo a campo com a resposta PAGA do MESMO processo, e a
        // gratuita entrega mais (105 movimentações contra 5, com teor do ato). Por isso ela fica
        // liberada mas FORA da vitrine: quem escolhe é o `TribunalRouter`, por baixo.
        'tjsp_esaj_primeiro_grau',
        // O outro acervo do MESMO portal (`cposg`), 2026-09-01. Substitui a origem de
        // `tjsp_segundo_grau`, que já se vende. A ficha do 2º grau vem sem movimentação nenhuma —
        // o portal as carrega por AJAX, de 5 em 5 — e a fonte percorre o cursor até o fim: 19 atos
        // no recurso medido, contra os 5 do endpoint pago. Mesma razão, mesmo lugar: liberada e
        // fora da vitrine.
        'tjsp_esaj_segundo_grau',
        // TJAL pelo mesmo motor, via proxy BR. Não substitui fonte paga: ABRE cobertura que
        // não existia — Alagoas não está no catálogo da InfoSimples. Smoke 2026-09-01: `200`
        // com 2.000 processos na relação por CNPJ.
        'tjal_esaj_primeiro_grau',
        /*
         * TJCE, TJAC e TJAM — 2026-09-02, mesmo motor e mesma natureza do TJAL: cobertura NOVA,
         * nenhum deles no catálogo da InfoSimples. Diferente das gêmeas do TJSP, estes entram
         * TAMBÉM na vitrine (`$fontesPesquisaProcessual`): sem card, o tribunal existiria só para
         * o monitoramento e ninguém conseguiria comprar a pesquisa avulsa dele.
         *
         * 🔴 Os três estavam vetados na config por medição feita SÓ do host alemão, sem proxy. O
         * veto do TJAM ("sem contador de processos") vinha de uma resposta de RESULTADO ÚNICO, que
         * no e-SAJ redireciona para a ficha e legitimamente não tem contador. Pelo proxy BR e com
         * réu de volume: TJCE 665 · TJAC 106 · TJAM 8 processos na relação, contador com a MESMA
         * classe CSS do TJSP. Smoke real ponta a ponta (`esaj:smoke`) nos três: `200`, R$ 0,00,
         * com partes, petições, audiências e 31/55/1118 movimentações.
         */
        /*
         * 2026-09-08 — as 4 fontes abertas para fechar a "Lista Padrão Antecessor(es) SP", o
         * checklist de due diligence que um cliente mandou. Todas com smoke pago no mesmo dia:
         *
         * - `sefaz_sp_cadin`: `612` R$ 0,20 (nada consta com comprovante). Mesmo critério do
         *   `pref_sp_cadin` acima — numa fonte de lista o `612` prova a grafia dos params.
         * - `jucesp_simplificada`: `200` R$ 0,28, PDF com 31 filiais e 49 participantes.
         * - `jucesp_documentos` + `jucesp_documento`: `200` R$ 0,28 cada, 1.826 atos na relação e
         *   o PDF de 9 páginas do ato escolhido.
         */
        'sefaz_sp_cadin',
        'jucesp_simplificada',
        'jucesp_documentos',
        'jucesp_documento',
        // Religada em 2026-09-09 com POSITIVO provado (7 empresas). Ficou fora por 5 `612`
        // que eram defeito nosso: documento sem máscara. Ver JucespNireSocioFonteTest.
        'jucesp_nire_socio',
        // Caminho DIRETO da de cima: o MESMO portal, pelo nosso robô, a R$ 0,00. Liberada em
        // 2026-09-09 com paridade medida (as mesmas 7 empresas do mesmo alvo, no mesmo dia).
        'jucesp_nire_socio_direta',
        /*
         * CEAT DIGITAL — o acervo ELETRÔNICO (PJe) do TRT, 2026-09-09. Fecha A64/A130 do Anexo III
         * de antecessores: a `ceat_trt` cobre só o acervo FÍSICO, e a certidão de um não fala do
         * outro. Smoke pago (Itaú, TRT2): `200` R$ 0,24, 76 ações em 57 varas — e o preço mediu
         * 6x o que o painel listava (R$ 0,04), como já tinha acontecido no `obter-cert-1grau`.
         * PJ apenas: o contrato publica `cpf`, mas o smoke foi CNPJ.
         */
        'ceat_trt_digital',
        /*
         * CETESB — Certidão Negativa de Débitos Financeiros, 2026-09-09. Fecha A28/A94 do Anexo III.
         *
         * 🔴 Não tem smoke pago porque não TEM chamada: é atendimento assistido, como a florestal
         * de MG e a SVMA. O que foi medido (R$ 0, na página do serviço) é o contrato — 4 UFESP,
         * requerente obrigatoriamente PESSOA FÍSICA, busca pelo CNPJ base, autenticidade pública.
         * Liberar aqui foi decisão OPERACIONAL do dono do produto, não resultado de chamada.
         */
        'cetesb_cnd',
        'tjce_esaj_primeiro_grau',
        'tjac_esaj_primeiro_grau',
        'tjam_esaj_primeiro_grau',
        /*
         * 2º GRAU dos mesmos tribunais, mais o TJMS — 2026-09-02.
         *
         * 🔴 Estavam vetados por medição que errou DUAS coisas. O caminho: o `503`/`404` anotado
         * era do `cposg`, e o SAJ6 renomeou para `cposg5` (TJAL/TJCE/TJAC/TJMS) e `cposgcr`
         * (TJAM) — endereços que o PRÓPRIO portal publica em `/esaj/api/menus`. E o eixo: a
         * medição buscou por NÚMERO, com números tirados do DJEN cujo permalink já apontava para
         * PJe/eproc. Estes acervos respondem por DOCUMENTO.
         *
         * `DOCPARTE` num só CNPJ, via proxy, sem captcha: TJAM 1.857 · TJMS 783 · TJAL 456 ·
         * TJCE 431 · TJAC 10. Contador na mesma classe CSS que o `ProcessoParser` já lia.
         *
         * ⚠️ TJCE é TURMA RECURSAL, não Câmara — o órgão que volta é "Fórum das Turmas Recursais".
         */
        'tjal_esaj_segundo_grau',
        'tjce_esaj_segundo_grau',
        'tjac_esaj_segundo_grau',
        'tjam_esaj_segundo_grau',
        /*
         * TJMS — tribunal NOVO. O veto ("`200` de 5,7 KB, indisponibilidade") era o shell Next.js
         * do portal SAJ6, servido para qualquer rota inexistente.
         *
         * ⚠️ Só o 2º grau entra: o 1º exige reCAPTCHA v3 e nasce desligado por DUAS travas
         * (fora desta lista, e `pronta()` ainda cobra `ESAJ_TJMS_1G_CAPTCHA_PRONTO`).
         */
        'tjms_esaj_primeiro_grau',
        'tjms_esaj_segundo_grau',
        /*
         * TRF6 pelo EPROC (2026-09-02) — mesmo tribunal, acervo CERTO.
         *
         * 🔴 A gêmea `trf6_pje_processos` segue registrada e devolve `nao_encontrado` para
         * processo NATIVO do TRF6: 0 de 3 no censo, contra 2 de 2 nos herdados do TRF1, zero
         * exceção nas duas direções. O DJEN mostra 232 de 250 publicações saindo pelo eproc.
         *
         * Medido: 79 movimentações (evento 1 ao 79) contra as 15 da janela do PJe, mais juiz,
         * assuntos com código CNJ, 10 documentos públicos e o prazo escrito no texto do evento.
         *
         * ⚠️ ÚNICA fonte processual com custo por chamada: ~R$ 0,015 de 2Captcha.
         */
        'trf6_eproc_processos',
        /*
         * PJe pelo container de RPA — 2026-09-02. Outra FAMÍLIA e outro caminho: o e-SAJ é lido por
         * HTTP direto do `app-1`; o PJe só entrega a tabela a um navegador, porque o botão faz
         * `A4J.AJAX.Submit` sem `reRender`. Ver docs/plataforma/rpa/pje-consulta-publica.md.
         *
         * Busca real por CNPJ nos dois: 30 processos cada. Ficha do TJMG com 3 no polo ativo,
         * **23 no polo passivo** (três páginas do Datascroller percorridas) e 15 movimentos.
         *
         * ⚠️ Só DOIS, e não os 8 que tinham os campos na tela: TJBA/TRF1/TRF6 com reCAPTCHA LIGADO,
         * TJRR/TRF5 numa versão sem `executarReCaptcha()`. Campo presente no HTML NÃO é smoke — foi
         * o que fez a contagem inicial dizer 8.
         */
        'tjmg_pje_processos',
        'tjma_pje_processos',
        /*
         * GeoSampa — melhoramento viário por SQL do imóvel (2026-09-08). Primeira fonte de uma
         * família: o WFS ABERTO do município de São Paulo (478 camadas, R$ 0, sem token), fora do
         * F5 TSPD que protege os portais interativos da Prodam.
         *
         * Smoke real nos TRÊS desfechos, custo R$ 0,00: incide (SQL 001.001.0002 → Decreto-Lei
         * 105/1941), não incide (099.024.0025) e lote fora da base (999.999.9999 →
         * `erro_participante`, que estorna).
         *
         * 🔴 É DADO, não certidão: entra em `FonteSemVeredito`, e o texto diz que não substitui a
         * Certidão de Melhoramento Viário da Prefeitura. Contrato em
         * `docs/plataforma/rpa/geosampa.md`.
         */
        'geosampa_melhoramento_viario',
        // Mesma família, 4 camadas numa consulta (bem tombado + 3 envoltórias). Smoke real
        // 2026-09-08: lote 018.064.0017 volta TOMBADO e em envoltória municipal e estadual.
        'geosampa_tombamento',
        'geosampa_areas_contaminadas',
        'geosampa_geotecnico',
        'geosampa_desapropriacao',
        'geosampa_metro_cptm',
        // 2026-09-09 — as duas achadas varrendo as 477 camadas do WFS, que a planilha do cliente
        // NÃO pede. Mesmo critério das seis acima: smoke real contra a origem viva, R$ 0, com
        // controle POSITIVO nomeado — `005.082.0042` (Av. da Liberdade 338) volta notificado por
        // função social com IPTU progressivo aplicado, e `248.230.0012` (Tv Tropicana 160) volta
        // com vegetação significativa do levantamento de 1988.
        //
        //
        // A terceira (`geosampa_tca`) entrou horas depois, quando o "não incide" que a segurava foi
        // EXPLICADO: o índice espacial da camada não responde a polígono contra polígono. No mesmo
        // lote (186.006.3274), `DWITHIN` com o polígono dá 0 até a 50 m e `BBOX` da envoltória dá 5.
        // Trocado o filtro, o controle positivo fechou — 6 TCAs da mesma incorporadora, com 150 e 35
        // árvores cortadas contra 349 e 131 de plantio devido. ⚠️ A envoltória sobre-seleciona, e
        // por isso o texto dela diz "pode incidir" e manda confirmar na SVMA.
        'geosampa_imovel_notificado',
        'geosampa_vegetacao_significativa',
        'geosampa_tca',
        /*
         * Segunda leva do PJe, 2026-09-02 — os três que a PRIMEIRA medição reprovou por engano.
         *
         * 🔴 O guard de captcha comparava o literal `if (false) { grecaptcha` e estes portais usam
         * `hcaptcha`: a função estava lá, com o `if (false)`, e mesmo assim eles foram declarados
         * "reCAPTCHA LIGADO". Três tribunais GRATUITOS contados como pagos por uma família de
         * captcha que o guard não conhecia.
         *
         * TRF1 é o maior ganho isolado da família: 13 estados MAIS o Distrito Federal.
         */
        'tjpe_pje_processos',
        'trf1_pje_processos',
        'trf6_pje_processos',
        /*
         * DataJud/CNJ — o HISTÓRICO por número, que fecha a janela de 15 movimentos do PJe: 699
         * movimentos no processo medido, unindo as 17 peças, contra 15 exibidos pelo tribunal.
         *
         * Liberada mas FORA da vitrine, e por um motivo próprio: não é card de prateleira nem troca
         * a origem de um card existente — é complemento endereçado por NÚMERO, sem busca por parte
         * (o documento do CNJ não tem polo, nome nem CPF/CNPJ). Vender "consulte o CNJ" ao lado de
         * "consulte o TJMG" faria o cliente escolher entre coisas que se somam, não que competem.
         */
        'datajud_historico',
        /*
         * Justiça do Trabalho pela API pública do `pjekz` — 2026-09-03. **22 TRTs × 2 graus = 44.**
         *
         * Antes disto a Justiça do Trabalho inteira era UM tribunal (TRT2), por uma fonte PAGA
         * (`trt_processos`, R$ 1,00, só por número). Os outros 23 não tinham nada.
         *
         * ⚠️ Liberadas aqui NÃO significa acesas: `PjeConsultaApiProcessosFonteBase::pronta()`
         * exige também `RPA_PROXY_RESIDENCIAL_ATIVO` — sem IP residencial a origem devolve `403`
         * em todo caminho, e fonte que só sabe dar `retry` não pode dizer ao roteador que cobre o
         * tribunal.
         *
         * ⚠️ Todas ficam FORA da vitrine, e é medição: `aceitaBuscaPorDocumento()` é `false`
         * porque `/processos/consultaterceiros` exige login. Esta vitrine vende por CPF/CNPJ.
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
        // Caminhos DIRETOS das 3 certidões do EPROC do TJSP (2026-09-18, pendência #38). Liberam
        // só a CONFERÊNCIA: o PDF vem de `certidoes.tjsp.jus.br`, R$ 0,00, e o PROTOCOLO segue na
        // revenda porque pedir ali exige conta GOV.BR prata/ouro. Não são cards — a vitrine
        // continua com as três vendidas, e `CAMINHOS_DIRETOS` garante UM card por produto.
        'certidao_tjsp_direta',
        'certidao_tjsp_civel_2grau_direta',
        'certidao_tjsp_criminal_eproc_direta',
    ];

    expect(config('advocacia.fontes_publicas_liberadas'))->toEqualCanonicalizing($liberadas);

    $itens = collect(app(CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn (array $grupo) => $grupo['fontes'])
        ->keyBy('chave');

    foreach ($fontesSp as $chave) {
        expect($itens->has($chave))->toBeTrue("Fonte {$chave} deve permanecer visível na vitrine.");
    }

    /*
     * 🔴 Liberada ≠ vendida na vitrine, e a diferença nasceu em 2026-09-01.
     *
     * Até ali as duas coisas eram a mesma: toda fonte provada virava linha de catálogo. A
     * `tjsp_esaj_primeiro_grau` quebrou a equivalência porque ela não abre produto novo — lê o
     * MESMO acervo que `tjsp_primeiro_grau` já vende, só que de graça. Publicá-la poria duas
     * linhas "TJSP 1º grau" indistinguíveis na tela; quem escolhe entre elas é o `TribunalRouter`,
     * por baixo. Estar liberada significa "provada e ligada", não "à venda".
     *
     * ⚠️ **O critério é TROCA DE ORIGEM, não a família e-SAJ** — corrigido em 2026-09-02.
     *
     * O `tjal_esaj_primeiro_grau` estava nesta lista sem se encaixar no argumento que a criou:
     * Alagoas NÃO existe no catálogo da InfoSimples, então ele não duplica card nenhum. Na
     * prática a cobertura estava construída, no ar para o monitoramento e impossível de comprar
     * na consulta avulsa. Ele sai daqui junto com TJCE, TJAC e TJAM, que têm exatamente a mesma
     * natureza.
     *
     * Fica quem de fato duplica uma linha já vendida: as duas gêmeas do TJSP. A do 2º grau tem
     * ainda um segundo motivo — `aceitaBuscaPorDocumento()` é false, e esta vitrine vende por
     * CPF/CNPJ, então o card voltaria vazio sempre.
     */
    $liberadasForaDaVitrine = [
        // 🔴 Os 3 caminhos DIRETOS do EPROC do TJSP: são CAMINHO, não produto. O cliente compra
        // `certidao_tjsp`, `certidao_tjsp_civel_2grau` e `certidao_tjsp_criminal_eproc`, que
        // continuam na vitrine e continuam PROTOCOLANDO pela revenda; estas chaves só dizem quem
        // baixa o PDF. Publicá-las poria dois cards indistinguíveis por produto — a mesma razão
        // pela qual as 5 diretas do SAJ nunca estiveram na vitrine.
        'certidao_tjsp_direta',
        'certidao_tjsp_civel_2grau_direta',
        'certidao_tjsp_criminal_eproc_direta',
        /*
         * 🔴 `tjsp_esaj_primeiro_grau` e a leitura do TJMG pelo PJe SAÍRAM desta lista em
         * 2026-09-03 — as duas assumiram o card do próprio tribunal, e a paga é que saiu da
         * prateleira. (A do TJMG foi retirada do projeto em 2026-09-14 e Minas ficou sem card.)
         *
         * O critério "não duplicar card já vendido" continua valendo; o que estava errado era a
         * escolha de QUAL das duas fica. Medições que inverteram a decisão:
         *
         * | tribunal | paga (InfoSimples) | nossa | custo nosso |
         * |---|---|---|---|
         * | TJSP 1º grau | 5 movimentações | **105** | R$ 0,20 → R$ 0,00 |
         * | TJMG | 30 números crus + 1 ficha | **25 fichas** (361 movimentos) | R$ 0,20 → R$ 0,00 |
         *
         * No TJMG a premissa da exclusão era FALSA: o texto dizia "acervos distintos (clássico vs.
         * eletrônico)" e as duas fontes liam o MESMO portal —
         * `pje.tjmg.jus.br/pje/ConsultaPublica` redireciona para `pje-consulta-publica.tjmg.jus.br`.
         */
        // ℹ️ O 2º grau do TJSP saiu desta lista em 2026-09-06 e ENTROU na vitrine: a medição que
        // o mantinha fora ("o `cposg` não indexa por CPF/CNPJ") usou um alvo sem acervo em 2ª
        // instância. Refeita com um alvo que a fonte paga já achava, a origem devolveu 493
        // processos — ver `TjspEsajSegundoGrauFonte::aceitaBuscaPorDocumento()`.
        // Complemento por número, sem busca por parte — a vitrine vende por CPF/CNPJ.
        'datajud_historico',
        // Caminho DIRETO da `jucesp_nire_socio`: o cliente compra a chave paga e o
        // `CaminhoDiretoResolver` troca a INSTÂNCIA por esta, que lê o mesmo portal a R$ 0,00.
        // Card próprio duplicaria o produto — quem escolhe o caminho é o motor, não o cliente.
        'jucesp_nire_socio_direta',
        /*
         * TRF6 pelo eproc: MESMO critério do `tjmg_pje_processos` acima — o TRF6 já tem card
         * (`trf6_pje_processos`), e dois cards "TRF6" fariam o cliente escolher entre sistemas
         * que ele não tem como distinguir. Quem escolhe é o `TribunalRouter`, por baixo, e ele
         * já prefere o eproc (registrado antes no `AppServiceProvider`).
         *
         * 🔴 **PENDÊNCIA CONHECIDA, não esquecimento:** o card da vitrine consulta pela fonte que
         * ele nomeia, e a nomeada é a PJe — que devolve `nao_encontrado` para processo nativo do
         * TRF6. O monitoramento já sai pelo eproc; a CONSULTA AVULSA do card, não. Trocar o card
         * é decisão de vitrine e está registrada em `mapa-sistemas-tribunais.md`.
         */
        'trf6_eproc_processos',
        /*
         * Os 44 pares da Justiça do Trabalho: fora da vitrine pelo MESMO motivo do
         * `datajud_historico` e do `trt_processos` — endereçam por NÚMERO, não por parte.
         * `aceitaBuscaPorDocumento()` é `false` e é medido: `/processos/consultaterceiros` aceita
         * `cpfParte`/`cnpjParte`/`oabAdvProcesso` e devolve `400 SJT-004` sem login. Listá-los aqui
         * venderia o que não se entrega — exatamente a nota que já existe para o `trt_processos`.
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
    ];

    foreach (array_diff($liberadas, $liberadasForaDaVitrine) as $chave) {
        expect($itens[$chave]['selecionavel'])->toBeTrue("Fonte {$chave} deveria estar liberada.")
            ->and($itens[$chave]['em_manutencao'])->toBeFalse();
    }

    foreach ($liberadasForaDaVitrine as $chave) {
        expect($itens->has($chave))->toBeFalse("Fonte {$chave} não deve aparecer na vitrine.");
        expect(app(\App\Services\Consultas\FonteRegistry::class)->get($chave)?->pronta())
            ->toBeTrue("Fonte {$chave} deveria estar pronta para o roteador, mesmo fora da vitrine.");
    }

    $emManutencao = array_values(array_diff($fontesSp, $liberadas));
    foreach ($emManutencao as $chave) {
        expect($itens[$chave]['selecionavel'])->toBeFalse("Fonte {$chave} deveria permanecer bloqueada.")
            ->and($itens[$chave]['em_manutencao'])->toBeTrue();
    }

    // CADE teve 200 por processo, mas permanece bloqueado até o painel coletar esse identificador.
    expect($itens['cade_processos']['motivo_manutencao'])->toContain('processo/termo');

    $ccmPj = collect(app(CatalogoFontesAvulsas::class)->grupos('PJ'))
        ->flatMap(fn (array $grupo) => $grupo['fontes'])
        ->firstWhere('chave', 'pref_sp_ccm');
    $ccmPf = collect(app(CatalogoFontesAvulsas::class)->grupos('PF'))
        ->flatMap(fn (array $grupo) => $grupo['fontes'])
        ->firstWhere('chave', 'pref_sp_ccm');

    expect($ccmPj['selecionavel'])->toBeTrue()
        ->and($ccmPf['selecionavel'])->toBeFalse()
        ->and($ccmPf['tipos_pessoa_em_manutencao'])->toContain('PF');
});
