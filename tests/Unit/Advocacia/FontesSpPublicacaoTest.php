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
        // TJMS — a certidão cível do estado, liberada em 2026-09-11 junto com o caminho direto. A
        // VENDIDA estava construída e nunca havia sido liberada (nenhuma chamada, nenhum pedido,
        // R$ 0,00 de histórico), então o par ABRE venda nova em vez de trocar o custo de algo que já
        // vendia. Provado ponta a ponta pelo caminho próprio: pedido 10678723 → certidão 596652,
        // NEGATIVA, PDF aberto e conferido.
        'certidao_tjms',
        'certidao_tjms_direta',
        // TJAL, 2026-09-12 — as 3 primeiras certidões de tribunal que nascem SEM revenda por baixo:
        // não existe slug `tribunal/tjal/*` no catálogo da InfoSimples, então não há paga a
        // substituir. Estão nesta lista porque `pronta()` da base SAJ a exige para a fonte sequer
        // executar; quem SEGURA A VENDA é `advocacia.fontes_janela_admin`, onde as três também
        // estão até o primeiro PDF ser aberto e conferido. É o mesmo par de listas de
        // `certidao_tjsp_criminal_eproc`, e pela mesma razão: sem emitir não se sabe o que vem.
        'certidao_tjal_civel',
        'certidao_tjal_criminal',
        'certidao_tjal_falencia',
        // TJMS, 2026-09-22 — os 4 modelos que faltavam (criminal, falência, crime militar,
        // inventários), mesmo desenho do TJAL: `fontes_janela_admin` segura a venda até o
        // primeiro PDF de cada um.
        'certidao_tjms_criminal',
        'certidao_tjms_falencia',
        'certidao_tjms_crime_militar',
        'certidao_tjms_inventarios',
        // TJRS, 2026-09-14 — cível e falência pelo portal público, sem captcha e sem revenda.
        // À VENDA no mesmo dia: os dois desfechos foram exercidos contra a origem (certidão
        // negativa com código de controle, e a recusa devolvida sem cobrar), e as duas ressalvas
        // da medição — busca por NOME, recusa que não distingue processo de homônimo — estão
        // escritas no card com peso 4.
        'certidao_tjrs_civel',
        'certidao_tjrs_criminal',
        'certidao_tjrs_execucao_fiscal',
        'certidao_tjrs_execucao_patrimonial',
        'certidao_tjrs_falencia',
        'certidao_tjrs_familia',
        'certidao_tjrs_folha_corrida',
        'certidao_tjrs_inelegibilidade_civel',
        'certidao_tjrs_inelegibilidade_criminal',
        'certidao_tjrs_insolvencia',
        'certidao_tjrs_orfanologica',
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
        // Os caminhos DIRETOS das mesmas 5 — o SAJ lido por nós —, liberados em 2026-09-11 para a
        // CONFERÊNCIA: o motor baixa por `realizarDownload.do` o pedido já protocolado, venha ele da
        // revenda ou do nosso protocolo. Critério de publicação cumprido pelo lado forte: o PDF das
        // 5 naturezas foi aberto e conferido, e o pedido #30 fechou ponta a ponta EM PRODUÇÃO —
        // certidão 4593223, md5 idêntico ao mesmo arquivo baixado por `curl`.
        // ⚠️ O PROTOCOLO não entra por aqui: tem chave própria
        // (`consultas.providers.saj_certidoes.protocolo_direto`). Esta lista abre só o DOWNLOAD.
        'certidao_tjsp_falencias_direta',
        'certidao_tjsp_inventarios_direta',
        'certidao_tjsp_civel_direta',
        'certidao_tjsp_criminal_direta',
        'certidao_tjsp_execucao_penal_direta',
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
         * 🔴 A leitura pelo PJe do mesmo tribunal devolvia `nao_encontrado` para processo NATIVO do
         * TRF6 (0 de 3 no censo, contra 2 de 2 nos herdados do TRF1, zero exceção nas duas
         * direções), e o DJEN mostra 232 de 250 publicações saindo pelo eproc. Ela foi retirada do
         * projeto em 2026-09-14, então hoje esta é a ÚNICA cobertura do TRF6.
         *
         * Medido: 79 movimentações (evento 1 ao 79) contra as 15 da janela do PJe, mais juiz,
         * assuntos com código CNJ, 10 documentos públicos e o prazo escrito no texto do evento.
         *
         * ⚠️ Custo por chamada: ~R$ 0,015 de 2Captcha.
         */
        'trf6_eproc_processos',
        /*
         * TJMG pelo EPROC, os DOIS graus (2026-09-14) — a porta que devolveu o card a Minas no
         * mesmo dia em que as cinco leituras pelo PJe saíram do projeto.
         *
         * Provado do IP de produção, SEM proxy, com o CNPJ da CEMIG (`06981180000116`): 1.000
         * processos em cada grau — e o 1.000 é o TETO, que o portal escreve na página ("Serão
         * listados apenas os 1000 primeiros registros"). Não são os mais antigos, ao contrário do
         * PJe: 824 dos 1.000 foram distribuídos entre 2023 e 2025.
         *
         * Fichas com a trilha INTEIRA: 64 eventos (1º grau, `1000088-72.2024.8.13.0024`) e 135
         * (2º grau, `2000028-23.2025.8.13.0000`), do evento 1 ao último, sem buraco.
         *
         * 🔴 O 2º grau entra com acervo MEDIDO, não com portal que responde — foi essa confusão
         * que deixou o `eproc2g` do TRF6 de fora e cinco acervos do e-SAJ parados por meses.
         *
         * ⚠️ Mesmo custo do TRF6: ~R$ 0,015 de 2Captcha por consulta.
         */
        'tjmg_eproc_primeiro_grau',
        'tjmg_eproc_segundo_grau',
        /*
         * As quatro praças de 2026-09-20. Estar AQUI é liberação de fonte pública, não prontidão:
         * quem decide se o card aparece é `pronta()`, e só o TJSC responde `true` hoje.
         *
         * ✅ **TJSC pelo eproc, os dois graus — NO AR.** O bloqueio que a segurava era User-Agent,
         * não IP: sem UA de navegador o portal devolve página de bloqueio, com Chrome devolve o
         * formulário. Conferida em cobertura, fidelidade e desfecho contra a ficha (1000 = 1000
         * linhas, 0 divergência) e provada também por OAB (416 processos no 1º grau, 92 no 2º).
         *
         * ⏸️ **TJRS (`403` de borda) e TJPR (SCMPP ainda exige credencial) NÃO entram aqui** —
         * estar nesta lista é estar vendendo, e o laço abaixo exige que toda liberada apareça
         * selecionável na vitrine. Elas entram junto com o gate, quando `pronta()` virar `true`.
         *
         * ✅ **TJDFT pelo PJe 2.x:** a SPA com API REST e busca pública por documento.
         */
        'tjdft_pje_primeiro_grau',
        'tjdft_pje_segundo_grau',
        'tjsc_eproc_primeiro_grau',
        'tjsc_eproc_segundo_grau',
        /*
         * TJRJ pelo EPROC, os dois graus (2026-09-17). Provado do IP de produção, SEM proxy, com o
         * CNPJ da Light (`60444437000146`): 1.000 processos — o teto que o portal escreve —, 989 de
         * 2025. Ficha do `3029472-36.2024.8.19.0038` com a trilha inteira (14 eventos, do 1 ao 14)
         * e o prazo escrito no evento.
         *
         * 🔴 O 2º grau entrou no MESMO dia, depois de corrigir a medição: o `403` era do host de
         * LOGIN (`eproc2g`), e a consulta pública mora no `-cp` (`eproc2g-cp`), que responde `200`
         * pela saída RESIDENCIAL — 1.000 processos da Light, com ficha e relatora.
         *
         * ⚠️ Captcha Turnstile (~R$ 0,01 por consulta), não o de imagem da família.
         */
        'tjrj_eproc_primeiro_grau',
        'tjrj_eproc_segundo_grau',
        // TJPR Projudi (2026-09-21) — elegível a vender; disponibilidade diária pelo canário/breaker.
        'tjpr_projudi_primeiro_grau',
        'tjpr_projudi_segundo_grau',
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
         * `docs/provedores/prefeitura-sp/geosampa.md`.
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
        // Caminhos DIRETOS das 3 certidões do EPROC do TJSP (2026-09-18, pendência #38). Liberam
        // só a CONFERÊNCIA: o PDF vem de `certidoes.tjsp.jus.br`, R$ 0,00, e o PROTOCOLO segue na
        // revenda porque pedir ali exige conta GOV.BR prata/ouro. Não são cards — a vitrine
        // continua com as três vendidas, e `CAMINHOS_DIRETOS` garante UM card por produto.
        'certidao_tjsp_direta',
        'certidao_tjsp_civel_2grau_direta',
        'certidao_tjsp_criminal_eproc_direta',
        // CEAT (2026-09-28): os caminhos DIRETOS da digital (app de certidões do PJe, 24 TRTs) e
        // da física (roteador por TRT). Provados com emissões reais — ver
        // docs/plataforma/camada-consultas/ceat-trt-direta.md. Não são cards: a vitrine segue com
        // `ceat_trt` e `ceat_trt_digital`, e `CAMINHOS_DIRETOS` troca a instância por baixo.
        'ceat_trt_digital_direta',
        'ceat_trt_direta',
        // MTE (2026-09-28): caminho DIRETO da `mte_certidao_debitos` pelo eProcesso da SIT, emitido
        // na aba logada do login humano. Provado com emissões reais PF e PJ, negativa e positiva —
        // ver docs/provedores/mte/mte-certidao.md. Não é card: a vitrine segue com a vendida.
        'mte_certidao_debitos_direta',
        // TCU (2026-09-29): contas julgadas irregulares e o recorte eleitoral, fontes NOVAS pelo
        // portal do TCU (R$ 0), provadas ao vivo com negativa e positiva.
        'tcu_contas_irregulares',
        'tcu_contas_irregulares_eleitoral',
        // Sollos (2026-10-07): protestos resumo, CADIN Nacional e as três de crédito aprovadas na
        // Fase A (docs/provedores/sollos/smokes.md). `protestos` vem do CSV do .env.
        'protestos_resumo',
        'cadin_nacional',
        'credito_score_pf',
        'credito_score_pj',
        'cadastro_quod',
        'renda_presumida',
    ];

    // A lista abaixo deixou de ser espelho completo do config (211 portões abriram depois dela, sem
    // voltar aqui). Ela guarda o que esta frente provou: nada dela pode sair da publicação calado.
    expect(array_values(array_diff($liberadas, (array) config('advocacia.fontes_publicas_liberadas'))))->toBe([]);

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
        // Mesmo critério, agora nas certidões de distribuição: os 6 caminhos DIRETOS pelo SAJ
        // lido por nós (2026-09-11). O cliente compra a certidão; publicar a direta desenharia
        // DOIS cards da mesma certidão, indistinguíveis para quem olha. Quem troca a instância é
        // o `CaminhoDiretoResolver`, por baixo — e é ele que faz o R$ 0,00 acontecer sem mexer no
        // preço do produto.
        'certidao_tjsp_falencias_direta',
        'certidao_tjsp_inventarios_direta',
        'certidao_tjsp_civel_direta',
        'certidao_tjsp_criminal_direta',
        'certidao_tjsp_execucao_penal_direta',
        'certidao_tjms_direta',
        // CEAT digital e física por caminho direto (2026-09-28): mesmo critério, um card por produto.
        'ceat_trt_digital_direta',
        'ceat_trt_direta',
        // MTE por caminho direto (2026-09-28): mesmo critério, um card por produto.
        'mte_certidao_debitos_direta',
        /*
         * TRF6 pelo eproc: ficou fora da vitrine em 2026-09-02 porque o tribunal já tinha card
         * pela leitura do PJe, e dois cards "TRF6" fariam o cliente escolher entre sistemas que
         * ele não tem como distinguir. Aquela leitura saiu do projeto em 2026-09-14, então o
         * motivo original caducou — hoje o eproc é a única cobertura do TRF6 e fica fora da
         * vitrine apenas pela pendência descrita abaixo.
         *
         * ✅ **PENDÊNCIA FECHADA em 2026-09-19, e quem a fechou foi uma remoção.** O card do
         * tribunal nomeava a `trf6_pje_processos` — que devolve `nao_encontrado` para processo
         * NATIVO do TRF6 —, então o monitoramento saía pelo eproc e a consulta avulsa, não. Com o
         * PJe fora do PROJETO (2026-09-14) não há duas fontes disputando o tribunal, e o eproc
         * passou a ter card. Ele SAIU desta lista: agora aparece na vitrine como as demais.
         */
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
    ];

    foreach (array_diff($liberadas, $liberadasForaDaVitrine) as $chave) {
        // 🔴 LIBERADA (gate de lançamento) não é o mesmo que VENDÁVEL (decisão comercial), e esta
        // lista é a primeira. Quem está em `fontes_em_manutencao` — os 5 do PJe desde 2026-09-11,
        // o `tjrj_eproc_processos` desde 2026-09-12 — ou em janela de admin CONTINUA liberada de
        // propósito: é o `pronta()` que o roteador e o kit de conferência precisam. O que muda é
        // o checkbox. Exigir `selecionavel` aqui obrigaria a tirar do gate tudo o que sai da
        // venda, e aí o kit ficaria cego junto.
        // As duas condições são DERIVADAS do catálogo — nunca uma lista à mão que envelhece.
        //
        // ⚠️ E elas não se afirmam do mesmo jeito. `fontes_em_manutencao` é decisão nossa e vale
        // para TODO mundo, então o checkbox morto é asserção. Janela de admin lê o ATOR — o admin
        // marca, o cliente não —, e este teste não tem ator: afirmar qualquer um dos dois lados
        // aqui seria travar o comportamento errado.
        if (\App\Support\JanelaFonte::emJanelaFechada($chave)) {
            continue;
        }

        if (CatalogoFontesAvulsas::emManutencao($chave)) {
            expect($itens[$chave]['selecionavel'])->toBeFalse("Fonte {$chave} está fora de venda: o checkbox tem de estar morto.");

            continue;
        }

        // Credencial, robô e sessão de produção não existem no `app-test` (phpunit trava os
        // interruptores): o que dá para afirmar aqui é "liberada E pronta neste ambiente ⇒ à venda".
        if (! app(\App\Services\Consultas\FonteRegistry::class)->get($chave)?->pronta()) {
            continue;
        }
        $afirmadas = ($afirmadas ?? 0) + 1;

        expect($itens[$chave]['selecionavel'])->toBeTrue("Fonte {$chave} deveria estar liberada.")
            ->and($itens[$chave]['em_manutencao'])->toBeFalse();
    }
    expect($afirmadas ?? 0)->toBeGreaterThanOrEqual(20);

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
