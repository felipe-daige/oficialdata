<?php

// Exceções por conta nos dois limites de requisições. Pares inválidos conservam os limites gerais.
$limitesPorConta = [];
foreach (explode(',', (string) env('API_RATE_LIMIT_CONTAS', '')) as $par) {
    if (preg_match('/^\s*([1-9]\d*)\s*:\s*([1-9]\d*)\s*$/D', $par, $valores)) {
        $limitesPorConta[(int) $valores[1]] = (int) $valores[2];
    }
}

// Desconto por VOLUME nas demais APIs (Felipe, 07/12/2026), no lugar do degrau "assinante" do
// Integrador: preço por chamada, marginal, pela posição no mês da conta (só canal API, mês de São
// Paulo). Padrão 1 a 500, Volume 501 a 2.000, Atacado 2.001 em diante: as três primeiras divisas da
// InfoSimples, que cobra do mesmo jeito. `base_033` = fonte de caminho nosso, `base_066` = revenda;
// a classificação é interna ({@see \App\Support\Api\FaixaPrecoApi}) e a doc pública chama as duas
// de "consultas de R$ 0,33" e "consultas de R$ 0,66". A Padrão É o avulso de hoje.
$faixasVolumeApi = [
    'divisas' => ['padrao' => 500, 'volume' => 2000],
    'base_033' => ['padrao' => (float) env('API_FAIXA_PROPRIA_AVULSA', 0.33), 'volume' => 0.25, 'atacado' => 0.19],
    'base_066' => ['padrao' => (float) env('API_PRECO_REVENDA_AVULSA', 0.66), 'volume' => 0.52, 'atacado' => 0.39],
];

/*
|--------------------------------------------------------------------------
| API pública — porta de entrada
|--------------------------------------------------------------------------
|
| Contrato completo: docs/plataforma/api/padrao-de-implementacao.md
|
| Só entra aqui o que a Fase 1 (a porta) consome. Dinheiro, idempotência e
| tempo têm as suas próprias fases — e config de feature que ainda não existe
| é convite a alguém ler um número e achar que ele vale.
*/

return [

    /*
    | Versão do contrato. Viaja em DOIS lugares por decisão da §1.2: no caminho
    | (`/v1/...`), que roteia, e em `header.api_version` da resposta, que audita.
    | Só o caminho deixaria o log sem como distinguir versões num mesmo alvo.
    */
    'versao' => 'v1',

    'tokens' => [

        /*
        | Prefixo do escopo por fonte: `consultas:pesquisa-previa-bens`.
        | Namespace explícito porque um dia haverá escopo que não é de consulta
        | (relatório, webhook), e `pesquisa-previa-bens` solto não diria de quê.
        */
        'escopo_prefixo' => 'consultas:',

        /*
        | Teto de tokens VIVOS por conta. Não é limite comercial: é para que
        | revogar continue sendo uma decisão possível. Conta com 200 tokens
        | ativos não revoga nada, porque ninguém sabe mais o que cada um faz.
        */
        'maximo_por_conta' => (int) env('API_TOKENS_MAXIMO_POR_CONTA', 20),

        /*
        | Validade máxima, em dias, de um token novo. O GitHub fine-grained PAT
        | força expiração justamente porque token eterno é o que sobrevive à
        | saída da pessoa que o criou. `null` em `expira_em` continua sendo
        | aceito (integração que não pode cair sozinha), mas a tela recomenda
        | prazo e este é o teto de quem escolhe um.
        */
        'validade_maxima_dias' => (int) env('API_TOKENS_VALIDADE_MAXIMA_DIAS', 365),

        /*
        | Quantos caracteres do token aparecem como "prefixo" na listagem.
        | Prefixo + últimos 4 é o que permite alguém reconhecer QUAL token
        | revogar sem que a gente precise guardar o token inteiro.
        */
        'prefixo_visivel' => 12,

        /*
        | Ver o token de novo (docs/plataforma/api/tela-tokens.md). A senha confirmada vale 15
        | minutos — curto para sessão esquecida aberta não virar vitrine, longo para copiar dois
        | tokens sem digitar duas vezes. O texto revelado volta à máscara em 30 s.
        */
        'confirmacao_senha_segundos' => 900,
        'visualizacao_segundos' => 30,
    ],

    // ONR: taxa fixa por pedido + emolumento e execução. Acordos vigentes prevalecem.
    // Reajuste de 2026-10-14 (5/10/15 → 10/15/20): revendedor precisa de margem própria, mas a
    // pesquisa prévia a R$ 5 consumia a mesma capacidade do robô (~50/h) que a tela vende por R$ 30.
    // Avulso da API, sem plano (Felipe, 31/10/2026): 10/15/20 → 9,90/14,90/19,90.
    // 🔴 Desde 25/11/2026 (Felipe) o GRATUITO não paga mais esta tabela pela API: paga o mesmo da
    // tela, `planos.onr.taxas` 29,90/29,90/39,90 (`PrecoOnr::condicao`), e o avulso exibido sai de
    // `PrecoOnr::taxaAvulsaApi`. Esta tabela ficou para plano contratado sem degrau (investigativo)
    // e como piso do desconto da tela (`PrecoOnr::comDesconto`).
    'onr_taxas' => [
        'pesquisa_previa_bens' => 9.90,
        'registradores_matricula' => 14.90,
        'registradores_certidao' => 19.90,
        // Cadeia dominial (Felipe, 26/11/2026): 1,5× o inteiro teor, como a taxa da tela.
        'registradores_cadeia_dominial' => 29.90,
    ],
    // 🔴 Não existe mais tabela de taxa só do piloto (Felipe, 2026-11-10). `api.onr_taxas_piloto` e
    // `api.onr_taxas_piloto_contas` (5/10/15, com lista de contas que a tinham comprado) foram
    // APAGADAS: eram um terceiro preço de cartório que o sistema não vendia em lugar nenhum, e quem
    // testava via um número que não existiria depois. O piloto passou a ser o plano Integrador por
    // 15 dias — mesma taxa de `planos.integradores.integrador.taxas`, resolvida em
    // {@see \App\Support\Consultas\PrecoOnr::taxaDoPlanoIntegrador()} —, então o teste prova a
    // condição real de quem assina. Não recriar sem decisão explícita.
    // Outras fontes de repasse ainda usam o resolver percentual compartilhado.
    'margem_onr_pct' => (float) env('API_MARGEM_ONR_PCT', 20.0),

    /*
    | Preço ÚNICO da consulta pela API (decisão de 2026-09-02, Felipe).
    |
    | Vale para TODOS os planos e para toda fonte de preço de tabela — inclusive as que o
    | Corporativo recebe de graça na tela (`SubscriptionPlan.capabilities.fontes_inclusas`).
    | O dinheiro do produto vem da ASSINATURA; a API é outro canal, e nele o que se cobra é o
    | custo de operar a chamada, igual para quem clica e para quem integra.
    |
    | 🔴 Não confundir com `margem_onr_pct`: fonte de REPASSE (`FontePrecoDinamico`, as três do
    | registro de imóveis) nunca cai neste número — lá se cobra o emolumento do cartório mais a
    | margem de canal acima. Este preço é das outras, cuja origem é gratuita ou nossa.
    |
    | 🔴 Preço fixo por canal, não por plano: é o que impede o benefício de assinatura de virar
    | revenda de graça. Um Corporativo com token teria consulta ilimitada a custo zero, e o
    | integrador que compra sem assinar pagaria mais do que ele.
    |
    | 🔴 PISO de toda consulta pela API (Felipe, 2026-10-16: R$ 0,40 → R$ 0,30). Toda chamada paga
    | a operação (captcha, robô, servidor) UMA vez: ou gasta 1 da cota, ou paga ao menos este valor
    | de parte nossa — inclusive a fonte que a tela dá de graça ou ao custo. O cartório DENTRO da
    | cartório é EXTRAORDINÁRIO desde 31/10/2026: paga emolumento + a taxa do degrau
    | (`planos.onr.taxas_por_degrau`) sem gastar cota; a parte nossa
    | (`PrecoOnr::condicao`) nunca fica abaixo do piso. Orçamento, acompanhamento e download não
    | cobram. Fonte com captcha ou operação cara pode ganhar preço próprio acima — ainda nenhuma.
    | 🔴 **Renomeada em 2026-11-08: era `preco_consulta` e fazia TRÊS coisas ao mesmo tempo** —
    | preço da consulta, piso do canal e piso da nossa taxa no ato de cartório. Com as faixas abaixo
    | ela ficou só com a terceira, que é o que ela sempre decidiu de fato em
    | {@see \App\Support\Consultas\PrecoOnr::condicao} (quatro ramos, sempre `max($piso, $taxa)`).
    |
    | Ficou em R$ 0,30 de propósito: descer para R$ 0,19 junto com a faixa derrubaria 37% da taxa de
    | cartório de quem paga ao custo (Corporativo) — mudança de preço de cartório de carona numa
    | mudança de preço de consulta. Decisão do Felipe em 08/11/2026: cartório não se mexe aqui.
    */
    'piso_taxa_cartorio' => (float) env('API_PISO_TAXA_CARTORIO', 0.30),

    /*
    | Faixa PRÓPRIA (Felipe, 2026-11-08): a chamada roda por nossa conta, etapa única — robô, eproc,
    | base nossa. O comparável público do mercado é o R$ 0,36 modal da Direct Data (catálogo V5.8,
    | 95 das ~130 linhas de preço; piso deles R$ 0,16). A R$ 0,19 uma fonte de caminho nosso rende
    | 13× o custo medido (esaj R$ 0,01, eproc R$ 0,015).
    | Ver docs/plataforma/api/precos-por-faixa-e-protestos.md §3.3.
    */
    'faixa_propria' => (float) env('API_FAIXA_PROPRIA', 0.19),

    /*
    | Degrau de ASSINATURA (Felipe, 09/11/2026): as faixas acima valem para quem assina o plano
    | Integrador; quem chama sem plano paga o avulso. É a mesma lógica que o card do Integrador já
    | anuncia nas taxas de cartório (avulso 29,90/29,90/39,90 contra 2,90/3,90/4,90 no plano, desde 25/11/2026).
    |
    | R$ 0,33 fica ABAIXO do único preço público comparável, os R$ 0,36 modais do catálogo da Direct
    | Data — de propósito: é o número que o integrador lê antes de assinar qualquer coisa. E segue
    | 22× o custo de uma fonte de caminho nosso (R$ 0,015).
    |
    | ⚠️ O preço PRÓPRIO por fonte (`precos_por_fonte`) NÃO tem degrau: protestos custa o mesmo nos
    | dois. Com +70% a versão com data iria a R$ 7,63, perto dos R$ 8,10 do concorrente, e o
    | argumento de "metade do preço" morreria junto.
    */
    'faixa_propria_avulsa' => $faixasVolumeApi['base_033']['padrao'],
    'preco_revenda_avulsa' => $faixasVolumeApi['base_066']['padrao'],
    'faixas_volume' => $faixasVolumeApi,

    /*
    | Faixa de REVENDA: a chamada sai por provedor que fatura por chamada. R$ 0,39 líquido de
    | imposto são ~R$ 0,33 contra custo de até R$ 0,30 — abaixo disso a gente paga para trabalhar
    | nas UFs sem robô. A InfoSimples nos cobra R$ 0,15 a R$ 0,30 (943 chamadas em 90 dias, médio
    | R$ 0,2366). Quem decide a faixa é {@see \App\Support\Api\FaixaPrecoApi}.
    |
    | 🔴 **A faixa é classificação INTERNA de custo, nunca informação ao cliente** (Felipe,
    | 08/11/2026). Fornecedor não se publica: nem na doc, nem no payload, nem em mensagem de erro.
    | Campo de resposta que identifique o provedor é removido no normalizador da fonte.
    */
    'preco_revenda' => (float) env('API_PRECO_REVENDA', 0.39),

    /*
    | Taxa do DOCUMENTO OFICIAL da origem (Felipe, 2026-11-08), somada à faixa quando o cliente
    | pede o documento na chamada e a fonte é `FonteDocumentoOficialDaOrigem`.
    |
    | 🔴 Não vale para fonte sem documento da origem (protestos, investigativas): ali o PDF é
    | comprovante NOSSO e vai incluso. Nem para fonte de emolumento (matrícula, inteiro teor), onde
    | o documento É a compra. Os três grupos estão na §3.5 da spec.
    */
    'preco_documento_oficial' => (float) env('API_PRECO_DOCUMENTO_OFICIAL', 0.10),

    /*
    | Providers que rodam por NOSSA conta — faixa `faixa_propria`. Custo é captcha, proxy e
    | servidor nossos, nunca fatura de terceiro.
    |
    | 🔴 A lista existe para que provider NOVO estoure em `FaixaPrecoApi::de()` em vez de herdar a
    | faixa barata em silêncio. Classificar um provider é uma linha; descobrir que uma fonte de
    | revenda foi vendida a R$ 0,19 por três meses é outra coisa.
    */
    'provedores_proprios' => [
        'esaj', 'eproc', 'projudi', 'projudi_tjgo', 'saj_certidoes', 'pje_certidoes',
        'pje_consulta_api', 'trf4_consulta', 'tjba_pje', 'tjba_projudi', 'tjrr_projudi', 'tjpa_processos', 'pdpj', 'tjba_certidoes',
        'tjrj_certidoes', 'tjmt_sec', 'tjmg_pje', 'rpa_tjmg', 'rpa_trf6', 'rpa_cndt',
        // Portal eproc de certidões (TJSP e, desde 23/11/2026, TJMS): HTTP direto com a sessão gov.br da casa.
        'eproc_certidoes',
        // eproc do TJSP por CPF/CNPJ (01/12/2026): consulta avançada pública, um Turnstile por grau.
        'tjsp_eproc',
        'sicar_wfs', 'sicar_demonstrativo',
        // 🔴 **Os dezenove portais de SEFAZ são caminho NOSSO**, um por UF. Quatro já estavam aqui;
        // os outros quinze entraram em 10/11/2026, quando a `cnd_estadual` saiu de
        // `faixa_propria_chaves` e a faixa passou a ler o provider da fonte que de fato roda —
        // até então o atalho respondia ANTES de olhar o provider, e a ausência deles era invisível.
        // Quem acusou foi o `LogicException` de `FaixaPrecoApi::de()`, que existe para isto: ele
        // ESTOURA em vez de assumir uma faixa, e foi o que impediu de vender caminho próprio ao
        // preço de revenda (ou o contrário) em quinze UFs.
        'sefaz_mg_cdt', 'sefaz_ma_cnd', 'sefaz_pr_cnd', 'sefaz_ms_pndfis',
        'sefaz_rs_csf', 'sefaz_mt_cnd', 'sefaz_go_certidao', 'sefaz_ba_dscre',
        'sefaz_al_certidao', 'sefaz_am_certidao', 'sefaz_ap_certidao', 'sefaz_ce_certidao',
        'sefaz_df_certidao', 'sefaz_pb_certidao', 'sefaz_pe_regularidade', 'sefaz_rr_certidao',
        'sefaz_sc_certidao', 'sefaz_se_certidao', 'sefaz_sp_certidao', 'sefaz_ro_certidao', 'sefaz_to_certidao', 'sefaz_pi_certidao',
        'webcidadao', 'prefeitura_municipal', 'pgfn_dados_abertos', 'listas_publicas', 'bcb_svr', 'ceat_direta',
        // Certidão de IPTU do imóvel: robôs próprios por sistema municipal (28/11/2026).
        'prefeitura_imovel',
        // `rfb_certidoes` e `cnj_improbidade` têm custo de solver/proxy (R$ 0,30 e R$ 0,0150
        // medidos), mas o caminho é nosso: não há fatura de provedor de dados por trás.
        'rfb_certidoes', 'cnj_improbidade', 'assistido',
        // Portal público lido por HTTP direto (sem provedor no caminho) e dump que roda aqui dentro.
        'cetesb', 'datageo', 'siam', 'rfb_dump',
        // APIs de processos por tribunal (22/11/2026): consulta pública do PJe 2.x (TJDFT, TJPE,
        // TJRN, TJPB, TRF3, TRF1), PJe 1.x por portal (AP, MA, RO, TRF5; PE pelo residencial nosso),
        // TJCE PJe e a Consulta Processual do TJMT. Origem pública, sem fatura de terceiro.
        'pje_consulta_publica', 'pje_legado', 'tjce_pje', 'tjmt_consulta', 'trf1_pje',
        // APIs de certidão por tribunal (22/11/2026): certidão gratuita na origem, emitida por robô
        // ou HTTP nosso. Custo nosso de nó, proxy residencial (TJES, TJGO) ou captcha (TJGO), sem
        // revenda: CJF, TJES, TRF3, TJDFT (API pública do NUCER), TJGO, TJRS e TJTO.
        'rpa_cjf', 'rpa_tjes', 'rpa_tjpa_certidoes', 'rpa_trf3', 'tjdft_certidoes', 'tjgo_certidoes', 'tjrs_certidoes', 'tjto_certidoes',
        // AVCB do imóvel (07/12/2026): Via Fácil da PM-SP lido por HTTP nosso, custo só do captcha
        // de imagem (R$ 0,01 medido). Origem pública, sem revenda.
        'bombeiros_sp',
        // Situação fiscal do imóvel (07/12/2026): portal da prefeitura lido por HTTP nosso, R$ 0.
        'prefeitura_situacao',
        // CIB do imóvel (22/12/2026): tela da Receita (Sinter) pelo atendente nosso no rpa-1; custo só
        // do captcha do login, rateado (R$ 0,04). Sem revenda.
        'receita_cib',
        // CCIR do Incra (25/12/2026): tela pública do SNCR pelo atendente nosso no rpa-1, R$ 0. Sem revenda.
        'incra_ccir',
    ],

    /*
    | Providers de terceiro que FATURAM por chamada — faixa `preco_revenda`.
    */
    'provedores_pagos' => [
        'infosimples', 'sollos', 'appconsultaai', 'directdata', 'ridigital', 'rpa_onr', 'skynet', 'openai',
        // RI Digital por robô nosso (visualização e certidão, inclusive a cadeia dominial): a
        // execução é nossa, mas o emolumento é fatura do cartório, como no `rpa_onr`. Fonte de
        // repasse não chega à faixa (o emolumento sai antes, em `CatalogoFontesAvulsas`); sem a
        // classificação, `FaixaPrecoApi::de()` estourava para a cadeia dominial (30/11/2026).
        'rpa_ridigital_certidao', 'rpa_ridigital_vm',
    ],

    /*
    | Chaves que, NESTE CANAL, nunca saem por provedor pago — faixa `faixa_propria` (2026-11-09).
    |
    | A faixa normal lê o `provider()` DECLARADO pela fonte e precifica pelo pior caminho, que é o
    | certo quando o pior caminho pode acontecer. Na `cnd_estadual` pela API ele **não pode**: o
    | `CaminhoDiretoResolver` devolve `CndEstadualApiIndisponivelFonte` para toda UF sem caminho
    | nosso, e o docblock dela diz o porquê — *"Recusa defensiva: API própria nunca executa o
    | provider de revenda herdado"*. Medido em 09/11/2026 nas 17 UFs da vitrine: só MG
    | (`sefaz_mg_cdt`) e RS (`sefaz_rs_csf`) rodam; as outras 15 devolvem `602` **sem cobrar**.
    |
    | Como a fonte declara `infosimples`, a faixa saía R$ 0,66 avulso / R$ 0,39 assinante — cobrando
    | do cliente um risco de revenda que este canal não corre. Decisão do Felipe em 09/11: faixa
    | própria, R$ 0,33 / R$ 0,19.
    |
    | ⚠️ O preço do ASSINANTE (R$ 0,19) fica abaixo do custo DECLARADO da chave
    | (`advocacia.custo_provedor.cnd_estadual` = R$ 0,28), e isso é correto: aquele número é o custo
    | da REVENDA, que neste canal é inalcançável. `precoCobreCusto()` compara o avulso (R$ 0,33) e
    | passa. Não "consertar" subindo o preço — o que estaria errado é tratar como custo uma fatura
    | que não chega.
    |
    | 🔴 Sai desta lista no dia em que a API passar a revender a chave. Enquanto a recusa defensiva
    | existir, ela é o que torna a faixa própria verdadeira — não é desconto, é o custo real.
    |
    | ✅ **E esse dia chegou em 10/11/2026: a `cnd_estadual` SAIU desta lista.** Por decisão do
    | Felipe (*"permito ... as 10 UF sem caminho"*), as UFs de `cnd_estadual_revenda_ufs` passaram a
    | sair pela REVENDA neste canal, então a premissa acima — "o pior caminho não pode acontecer" —
    | deixou de valer para elas, e manter a chave aqui venderia revenda de R$ 0,28 de custo a
    | R$ 0,19. A lista ficou VAZIA, e no lugar entrou algo melhor que a exceção: `faixa_por_uf_chaves`
    | faz a faixa perguntar ao `CaminhoDiretoResolver` qual fonte de fato roda naquele alvo, e tirar
    | a faixa do `provider()` DELA. MG, RS e MT dão caminho nosso → R$ 0,33 / R$ 0,19; as dez da
    | revenda → R$ 0,66 / R$ 0,39. Deixa de ser aproximação pessimista e passa a ser o caminho real.
    */
    'faixa_propria_chaves' => [],

    /*
    | Chaves cuja FAIXA depende do ALVO, não só da chave (2026-11-10).
    |
    | Para elas, `FaixaPrecoApi` pergunta ao `CaminhoDiretoResolver` qual fonte roda NAQUELE alvo
    | (com `canal = api`) e lê o `provider()` dela, em vez de ler o da fonte registrada. É o que
    | permite a `cnd_estadual` custar faixa própria em MG/RS/MT e faixa de revenda nas dez UFs
    | autorizadas, com UM preço por UF em vez de um preço por chave.
    |
    | ⚠️ **Lista explícita, e curta de propósito.** Consultar o resolver para toda chave trocaria a
    | faixa de fontes que nada têm a ver com isto (as duas do RI Digital resolvem para o caminho
    | próprio quando o protocolo está ligado) e custaria uma construção do resolver por
    | precificação. Entra aqui a chave cujo CUSTO muda com o alvo — nunca por higiene.
    |
    | 🔴 Sem `uf` no alvo não há o que resolver, e aí vale o `provider()` da fonte registrada, que na
    | `cnd_estadual` é `infosimples`: a vitrine sem UF mostra o preço CARO. É o lado certo do erro,
    | o mesmo de `de()` sem `userId` — cobrar menos do que se anunciou é recuperável; anunciar menos
    | do que se cobra, não.
    */
    'faixa_por_uf_chaves' => ['cnd_estadual'],

    /*
    | UFs em que a API PODE revender a `cnd_estadual` (2026-11-10, decisão do Felipe).
    |
    | 🔴 São as dez sem caminho nosso no canal API. A regra geral segue sendo a recusa defensiva —
    | *"API própria nunca executa o provider de revenda herdado"* —, e ela continua valendo para as
    | 14 UFs cujo caminho nosso existe e está com o gate fechado: essas recusam de graça, porque
    | vender revenda onde estamos construindo caminho próprio é decisão comercial, não efeito
    | colateral de uma lista derivada.
    |
    | PR e PE estão aqui mesmo tendo classe própria escrita: o PR exige egresso residencial e o PE
    | emite negativa de dívida ativa, que não serve para licitação — nenhum dos dois entra no ramo de
    | API do resolver, então para este canal eles são UF sem caminho.
    |
    | Quem está nesta lista paga a FAIXA DE REVENDA (R$ 0,66 / R$ 0,39), pela via de
    | `faixa_por_uf_chaves`. Tirar uma UF daqui FECHA o endpoint dela — `integravel()` da
    | `EspecificacaoCndEstadualRevendaPorUfBase` lê esta lista —, então o cliente passa a receber 404
    | na hora e a chamada volta ao `602` sem cobrar. É a saída de emergência desta frente.
    |
    | 🔴 **SÃO SETE, NÃO DEZ: a sondagem paga de 10/11/2026 reprovou três.** O Felipe autorizou as
    | dez; sete foram provadas no CNPJ da casa e três não entregam hoje, então não entraram em venda.
    | Vender as três seria vender a recusa — o defeito que esta frente existiu para não cometer.
    |
    |   • ✅ `200` faturado, certidão entregue: **AC, PA, PE, RJ, RN, RO, TO**
    |   • ❌ **ES** — `615`, *"a API foi pausada temporariamente"*: pausa do PROVEDOR, não nossa, e
    |     não faturada. Volta sozinha quando ele reabrir; basta reacrescentar a UF aqui.
    |   • ❌ **PR** — `609`, tentativas à origem excedidas (não faturado). Combina com o que a classe
    |     própria já dizia: a SEFA-PR reprova a reputação do nosso egresso de datacenter.
    |   • PI passou a caminho próprio com gate fechado. A revenda em duas etapas segue na web.
    |
    | Ledger das sondagens: `docs/provedores/sefaz-estaduais/smokes.md`.
    */
    'cnd_estadual_revenda_ufs' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('API_CND_ESTADUAL_REVENDA_UFS', 'AC,PA,PE,RJ,RN,RO,TO'))
    ))),

    /*
    | Fonte SENSÍVEL em que a faixa vence o piso do tier — 2026-11-09, decisão do Felipe.
    |
    | `CatalogoFontesAvulsas::comPisoDaApi()` preserva o piso de fonte sensível de propósito: as 5
    | investigativas declaram `custoCreditos() = 1,00` contra uma faixa de R$ 0,39, e deixar a faixa
    | vencer venderia a chamada abaixo do custo. A `certidao_tjmg_criminal` caía na mesma regra e
    | saía a **R$ 1,00** pela API, contra R$ 0,33 da cível — mesma origem, mesmo robô, mesmo
    | trabalho. Não era decisão: nem ela nem a cível têm preço em `advocacia.precos`, então o piso
    | preservava o `preco_fonte_default`.
    |
    | 🔴 **Por que não dá para derivar isto:** o custo real da certidão do TJMG é R$ 0 — o RUPE é
    | gratuito e não há captcha medido —, mas `rpa_tjmg` não está em `consultas.providers_gratuitos`
    | e `custoCreditos()` devolve 1,00, que ali é preço de reserva e não custo. Nenhum número
    | declarado separa "não nos custa nada" de "custa R$ 1,00", e inventar essa inferência
    | arriscaria as investigativas, onde o custo é real. Por isso a exceção é uma LISTA, com o
    | motivo escrito.
    |
    | Medido em 09/11/2026 para sustentar o preço: InfoSimples **não vende** certidão do TJMG ("o
    | TJMG não publica certidão pelo provedor"); os comparáveis judiciais dela custam R$ 0,20 (STJ)
    | a R$ 0,24 (TRF/TRF6/TJSP); o modal público da Direct Data é R$ 0,36.
    |
    | ⚠️ Vale só para o CANAL API. O preço da TELA não muda: lá a criminal segue em R$ 1,00, e
    | baixá-lo é outra decisão.
    */
    'faixa_vence_piso_sensivel' => ['certidao_tjmg_criminal'],

    /*
    | Preço PRÓPRIO de canal, por chave de fonte, acima da faixa (Felipe, 2026-10-20).
    | Mesmo papel da faixa: vale para todo plano e vence inclusão/desconto de tier; a cota
    | ordinária continua sendo gasta antes, quando a fonte é ordinária. Nunca abaixo da faixa.
    |
    | Protestos nacionais com data (#217) custam R$ 1,80 na Sollos.
    | CAR saiu daqui no mesmo dia: é caminho nosso (SICAR), então cai na faixa própria.
    */
    /*
    | Cidades da certidão de IPTU com o endpoint provado pela API (28/11/2026). O endpoint de cada
    | cidade (`certidao-iptu-{cidade}`) só abre com a cidade `ativo` no mapa
    | `consultas.cnd_imovel_municipal.municipios` (que já exige emissão real) E a chave aqui, depois
    | de uma emissão pelo mesmo caminho do endpoint, registrada em
    | `docs/provedores/prefeituras/smokes.md`.
    */
    // Provadas em 29/11/2026, alvo montado como o endpoint: BH nº 40.226.052, Vila Velha nº
    // 274218/2026, São Paulo nº 0002665489-2026 (pelo nó rpa-sp-iptu).
    // Betha Cidadão Web, 30/11/2026 (alvo do endpoint, inscrições de editais de leilão): Barbacena
    // nº 11880, Ibirité 107666, Atibaia, Resende 22927, Araras 114472, Itaúna 24980, Formiga 6950,
    // Batatais 6000, Alfenas 7138; na 2ª prova, Divinópolis 46603 e Varginha 30112; na 3ª, Lagoa da
    // Prata 7208 (positiva), Socorro 3568 e Santa Fé do Sul 4315 (positiva); na 4ª (pelo código do imóvel), Jardinópolis 44416
    // (positiva), Serrana 5979 e Cachoeiras de Macacu 6142; na 5ª, Cláudio 8242 (positiva), Pinheiral 7627
    // (positiva) e Santa Rosa de Viterbo 1823.
    // Rio de Janeiro, 30/11/2026 (alvo do endpoint, ~R$ 0,03 de captcha): nº 00-9.237.760/2026-5.
    // Conam, 30/11/2026 (alvo do endpoint, R$ 0): Ferraz de Vasconcelos nº 4161/2026, Poá 2985/2026,
    // Caieiras 59694/2026 (positiva); Itapeva 4069/2026 (pelo código do cadastro); na 3ª, Porto Ferreira
    // 12745, Santa Rita do Passa Quatro e Igaraçu do Tietê 809/2026 (as três positivas); na 4ª, Barra
    // Bonita 2754/2026.
    // Niterói (e-Cidade), 30/11/2026 (alvo do endpoint, R$ 0): negativa, positiva e positiva com efeito de
    // negativa, sem número impresso. Araruama (Cetil), 30/11/2026: negativa 346167/2026 e positiva 346169/2026.
    // Montes Claros (Cetil), 30/11/2026: negativa 252286/2026.
    // Campinas (Certidões Web), 01/12/2026: positiva com efeito de negativa pelo driver em produção (R$ 0 de
    // origem, Turnstile ~US$ 0,001), além de "não localizado" e "débito, sem emissão automática".
    // Sorocaba (DSF), 01/12/2026, pelo driver em produção (R$ 0): negativa 0.639.483/26-38.
    // Mauá (GRP Thema), 01/12/2026, pelo driver em produção (captcha ~R$ 0,01): negativa 20482/2026.
    // Vitória, 01/12/2026, pelo driver em produção (R$ 0): negativa, chave bb8e83dc-3895-44f0-a8de-fb57076f3112.
    // Siap e-Gov, 01/12/2026, pelo driver em produção (R$ 0, sem captcha): Jacareí negativa 1147048/2026 e
    // positiva 1147049/2026; Nilópolis negativa 170727/2026; Japeri positiva 46105/2026.
    'cnd_imovel_cidades_provadas' => [
        'mg:belo-horizonte', 'es:vila-velha', 'sp:sao-paulo',
        'mg:barbacena', 'mg:ibirite', 'sp:atibaia', 'rj:resende', 'sp:araras', 'mg:itauna', 'mg:formiga', 'sp:batatais', 'mg:alfenas',
        'mg:divinopolis', 'mg:varginha', 'rj:rio-de-janeiro',
        'mg:lagoa-da-prata', 'sp:socorro', 'sp:santa-fe-do-sul',
        'sp:jardinopolis', 'sp:serrana', 'rj:cachoeiras-de-macacu',
        'sp:ferraz-de-vasconcelos', 'sp:poa', 'sp:caieiras', 'sp:itapeva',
        'sp:porto-ferreira', 'sp:santa-rita-do-passa-quatro', 'sp:igaracu-do-tiete', 'sp:barra-bonita',
        'mg:claudio', 'rj:pinheiral', 'sp:santa-rosa-de-viterbo',
        'rj:niteroi', 'rj:araruama', 'mg:montes-claros',
        'sp:campinas', 'sp:jacarei', 'rj:nilopolis', 'rj:japeri', 'sp:sorocaba', 'es:vitoria', 'sp:maua',
    ],

    'precos_por_fonte' => [
        'protestos' => 4.49,
        // Localizar pessoa (Felipe, 18/12/2026): o mesmo preço da tela, sem degrau de volume.
        'investigativa_cpf' => 19.90,
        'busca_cpf_por_nome' => 9.90,
        'cadastro_quod' => 9.90,
    ],

    /*
    | Rate limit por TOKEN (§ Fase 5). Nomeado `api` e registrado no
    | AppServiceProvider — a chave é o id do token, nunca o IP: dez clientes
    | atrás do mesmo NAT dividiriam um balde só.
    */
    /*
    | Liberação MANUAL do acesso à API (2026-09-01).
    |
    | `true` = a conta precisa de `accounts.api_liberada_em`, posta por um operador em
    | /app/admin/usuarios/{id}. Desde 2026-10-16 é a ÚNICA porta: plano, depósito e piloto deixaram
    | de abrir a API (o plano pesa no preço, pela cota). O motivo da liberação é medido:
    | 3 de 16 fontes com endpoint, RPA serializado por conta (~72s/pedido, ≈50/hora por origem),
    | zero lotes com `origem = 'api'` em produção e `latencia_p95_s` publicado como "não medido".
    |
    | 🔴 Este é o interruptor do DIA DA ABERTURA. Virar para `false` libera TODA conta com dono,
    | com ou sem plano, sem migration e sem tocar em conta nenhuma — e as contas já liberadas continuam
    | liberadas se ele voltar para `true`, porque a coluna não é apagada.
    */
    'liberacao_manual' => filter_var(env('API_LIBERACAO_MANUAL', true), FILTER_VALIDATE_BOOL),

    /*
    | Piloto comercial de API por CONTA (2026-10-08): `account_id => último dia` (inclusive, data de
    | Brasília). Desde 2026-10-16 não abre acesso (a porta é só a liberação manual): serve à TAXA do
    | cartório — desde 2026-11-10 a do plano Integrador, por 15 dias, em vez de uma tabela própria
    | ({@see \App\Support\Consultas\PrecoOnr::taxaDoPlanoIntegrador()}) — e ao aviso de prazo no
    | marketplace.
    |
    | Existe porque o acordo personalizado não serve para isso: ele troca a tabela de preço inteira.
    | Na conta 79 (Gratuito), o acordo em modo "normal" mudou 313 preços (CND de R$ 4,90 para
    | R$ 0,40) e foi revertido. Ver `App\Support\AcessoApi::emPiloto()`.
    */
    // 07/12/2026: piloto esvaziado junto com a saída do Integrador da venda (desconto por volume no
    // lugar). A única entrada (NSIGHTS, conta 79, até 07/11) já estava vencida.
    'piloto_contas' => [
        // José Vitor (conta 86) — piloto de 14 dias após a 1ª consulta paga (2026-10-14), RETIRADO
        // em 2026-11-10 (Felipe): cancelou a assinatura e voltou à tabela do Gratuito. O formato
        // `['dias_apos_uso' => N, 'ate_maximo' => 'AAAA-MM-DD']` segue aceito ({@see AcessoApi::piloto()}).
    ],

    /*
    | Fila própria da API (§9.3 do padrão, 2026-10-14), consumida SÓ pelo serviço `worker-api` do
    | compose. Os 3 workers da tela não a leem: um lote de integrador nunca entra na frente — nem
    | ocupa o lugar — de quem clicou na tela.
    |
    | 🔴 Trocar o nome exige trocar o `--queue=` do `worker-api` no mesmo ato. Fila sem worker não
    | dá erro nenhum: o cliente faz polling num protocolo que ninguém processa (a sonda avisa).
    */
    'fila' => env('API_FILA', 'api'),

    /*
    | Fontes endereçadas pelo IMÓVEL: pela API, o lote não roda a "Situação Cadastral" (`cadastro`)
    | quando só elas foram pedidas (lote 976, 2026-10-16). Na tela o cadastro segue — é o card de
    | situação. Não incluir fonte que decide `aplicavelPara()` pela UF/município da sede.
    */
    'dispensa_cadastro' => ['registradores_matricula', 'registradores_certidao'],

    'rate_limit' => [
        'contas' => $limitesPorConta,
        'por_minuto' => (int) env('API_RATE_LIMIT_POR_MINUTO', 60),

        // §9.4: o balde de cima, da CONTA. Sem ele, 20 tokens × 60/min = 1.200 req/min por conta,
        // dentro das regras — basta o cliente paralelizar, que é o que toda doc de API ensina.
        'por_conta_minuto' => (int) env('API_RATE_LIMIT_POR_CONTA_MINUTO', 120),
    ],

    /*
    | Teto de consultas EM ANDAMENTO (lotes `origem = api` ainda pendentes/processando).
    |
    | O rate limit conta requisições; isto conta TRABALHO. Uma consulta aceita vira job, e as de
    | cartório viram pedido no robô compartilhado com a tela (~50/hora por conta ONR). Sem teto, um
    | lote de 300 alvos enfileira 6 horas de robô na frente do advogado que clicou depois. Passou do
    | teto: `429` com `Retry-After`, nada cobrado, e a mesma `Idempotency-Key` volta a valer.
    |
    | 🔴 Desde 07/12/2026 o teto NÃO recusa (decisão do Felipe): passou dele, a consulta é aceita e
    | cobrada e o lote espera a vez da conta (`App\Services\Api\VagaApiConta`); quem espera volta ao fim
    | da fila, então os outros clientes seguem passando na frente.
    |
    | `janela_minutos`: lote mais velho que isto não conta — travado não pode prender a conta para
    | sempre (os da API fecham em minutos: pesquisa prévia ~2, matrícula ~5).
    */
    'em_voo' => [
        'por_conta' => (int) env('API_EM_VOO_POR_CONTA', 5),
        'global' => (int) env('API_EM_VOO_GLOBAL', 15),
        'janela_minutos' => (int) env('API_EM_VOO_JANELA_MINUTOS', 120),
        'retry_after_s' => 30,
    ],

    /*
    | Busca processual nacional (`/v1/consultas/busca-processual-nacional`, Fase B do preço único).
    |
    | Um CPF/CNPJ em todos os tribunais com prova de busca por documento. Preço por BUSCA, não por
    | tribunal. FIXADO (Felipe, 12/11/2026) depois de 4 buscas medidas: custo real de R$ 0,30 (sem
    | os Projudi do TJPR/TJBA) a R$ 0,66 por busca. Spec: docs/plataforma/api/busca-processual-nacional.md.
    |
    | `fila`: própria, com worker próprio — uma busca ocupa robô por 10–15 min e não pode passar na
    | frente das chamadas de um tribunal na fila `api`. `janela_lote_minutos`: o `expirar-travados`
    | não fecha a busca antes disto (a janela padrão de 20 min é menor que uma busca em cadeia).
    | `em_voo.global`: IGUAL ao número de processos do `worker-api-busca` (2 desde 12/11/2026,
    | `deploy.replicas` no compose). Medido em 12/11 (#1134 + #1135 juntas, 31/31 cada): 2 processos
    | somaram 300 MB e pico de 76% de um núcleo; a busca não usa o Chrome do `rpa-1`.
    */
    /*
    | Leitura da matrícula por IA na API (Felipe, 20/11/2026) — docs/plataforma/api/leitura-matricula.md.
    | `POST /v1/consultas/{protocolo}/leitura` sobre a matrícula/inteiro teor JÁ entregue. Opcional e
    | cobrada à parte, nunca embutida no ato: quem só quer o PDF não espera 15–75 s, não paga e não
    | manda CPF de terceiro para a IA. Custo medido em 20/11: R$ 0,01–0,06 por leitura (as duas
    | chamadas), até ~R$ 0,30 numa matrícula de 40 páginas. "Assinante" é a régua da faixa da API:
    | plano da categoria Integrador. Sem desconto por plano da escada nem cota — a cota paga o ato.
    | `ativa = false` fecha a venda sem deploy (`503`, nada cobrado); exige `config:cache`.
    */
    'leitura_matricula' => [
        'ativa' => (bool) env('API_LEITURA_MATRICULA_ATIVA', true),
        'preco_avulso' => (float) env('API_LEITURA_MATRICULA_PRECO_AVULSO', 2.90),
        'preco_assinante' => (float) env('API_LEITURA_MATRICULA_PRECO_ASSINANTE', 1.90),
        'intervalo_consulta_segundos' => 15,
    ],

    // Consultas avulsas de pessoa (Ficha do Imóvel): preço fechado por consulta, no lugar da soma do Gratuito.
    // Processos é a busca nacional (Felipe, 13/12/2026): R$ 4,90 por busca, rateado entre os tribunais.
    'consultas_pessoa' => [
        'preco_fixo' => [
            'empresas-socio' => (float) env('API_PESSOA_PRECO_EMPRESAS_SOCIO', 2.90),
            'processos' => (float) env('API_PESSOA_PRECO_PROCESSOS', 4.90),
            // As duas bases de localização juntas (Felipe, 18/12/2026): R$ 24,90, menos que a soma.
            'endereco-completo' => (float) env('API_PESSOA_PRECO_ENDERECO_COMPLETO', 24.90),
        ],
    ],

    'busca_nacional' => [
        'preco_avulso' => (float) env('API_BUSCA_NACIONAL_PRECO_AVULSO', 3.90),
        'preco_assinante' => (float) env('API_BUSCA_NACIONAL_PRECO_ASSINANTE', 2.90),
        'preco_reaproveitado' => (float) env('API_BUSCA_NACIONAL_PRECO_REAPROVEITADO', 0.30),
        // Cortesia por CONTA com teto de buscas, no formato `conta:buscas` separado por vírgula
        // (Felipe, 23/11/2026: piloto pela plataforma, 2 buscas). Abre a busca para a conta e cota
        // R$ 0 sem gastar a cota do plano enquanto sobrar cortesia. `App\Support\Api\CortesiaBuscaNacional`.
        'cortesia' => (string) env('API_BUSCA_NACIONAL_CORTESIA', ''),
        'janela_reaproveitamento_h' => 24,
        // Felipe, 30/12/2026: teto por pedido na tela, para um pedido não prender a fila por dias.
        'documentos_por_pedido' => 50,
        'fila' => env('API_BUSCA_NACIONAL_FILA', 'api-busca'),
        'intervalo_consulta_segundos' => 60,
        'janela_lote_minutos' => (int) env('API_BUSCA_NACIONAL_JANELA_LOTE_MINUTOS', 90),
        // `api:sonda-fila` na fila `api-busca`: a última fatia espera a busca inteira na fila.
        'sonda_idade_maxima_minutos' => (int) env('API_BUSCA_NACIONAL_SONDA_IDADE_MAXIMA_MINUTOS', 30),
        // Fontes da composição que a busca da API NÃO consulta. Felipe, 11/11/2026: "tira esses
        // projudi que estão falhando por hora até arrumarmos" — nas amostras #1128–#1130 o Projudi
        // do TJPR entregou 1 de 6 graus e o do TJBA 0 de 3, e os dois somaram 45–67% do tempo e
        // metade do custo. Lista por env (vírgula) para devolver sem deploy; `config:cache` + reiniciar
        // `worker-api` e `worker-api-busca`. Só a busca da API: a tela e o dossiê seguem a composição.
        'fontes_fora' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'API_BUSCA_NACIONAL_FONTES_FORA',
            // TJBA voltou em 16/11/2026: o vazio da origem e a sessão derrubada pelo ticket de outro IP
            // eram as falhas (docs/provedores/tjba/smokes.md). TJPR segue fora: score do reCAPTCHA.
            'tjpr_projudi_primeiro_grau,tjpr_projudi_segundo_grau'
        ))))),
        // CEAT Digital dos 24 TRTs dentro da busca (Felipe, 13/11/2026): a Justiça do Trabalho só
        // tem busca por CPF/CNPJ pela certidão — a consulta processual dos TRTs exige login para
        // documento. Uma emissão por região (`CeatDigitalTrtNacionalFonte`), R$ 0,015–0,02 de
        // captcha cada. 🔴 Desligada por padrão: as 24 chaves só existem no worker depois de
        // reiniciá-lo; ligar antes faria a busca pedir fonte que o worker não conhece.
        'ceat_digital' => (bool) env('API_BUSCA_NACIONAL_CEAT_DIGITAL', false),
        // Emissões de CEAT por job da cadeia: 9–29 s cada, mais o residencial que perde ~1 em 3
        // conexões. 8 por fatia fica bem abaixo do teto de 900 s do job.
        'ceat_por_fatia' => (int) env('API_BUSCA_NACIONAL_CEAT_POR_FATIA', 8),
        // CEAT física (Felipe, 16/11/2026): o acervo anterior ao PJe, só nos TRTs em que a CEAT
        // oficial NÃO é o app do PJe (`CeatTrtNacionalFonte::TRTS`) e só por caminho nosso. 🔴 Mesmo
        // cuidado da Digital: ligar só depois de reiniciar os workers. §11 da spec.
        'ceat_fisica' => (bool) env('API_BUSCA_NACIONAL_CEAT_FISICA', false),
        // Sistemas lentos (robô no `rpa-ceat`, residencial do TRT15, WAF do TRT21): poucos por job,
        // longe do teto de 900 s.
        'ceat_fisica_por_fatia' => (int) env('API_BUSCA_NACIONAL_CEAT_FISICA_POR_FATIA', 2),
        'em_voo' => [
            'por_conta' => (int) env('API_BUSCA_NACIONAL_EM_VOO_POR_CONTA', 1),
            // = processos do `worker-api-busca` (`deploy.replicas` no compose). Cada cadeia tem um
            // job por vez, então N cadeias em N processos não esperam; acima disso intercalam em
            // FIFO e a busca a mais estoura a janela do lote (revisão de 11/11/2026). Mudou um,
            // mude o outro.
            'global' => (int) env('API_BUSCA_NACIONAL_EM_VOO_GLOBAL', 2),
            'retry_after_s' => 60,
        ],
    ],

    /*
    | Sonda da fila `api` (§9.5): job disponível há mais que `idade_maxima_minutos` = worker morto
    | ou entupido. Avisa admin por e-mail + Telegram, no máximo 1× por `janela_aviso_minutos`.
    */
    'sonda' => [
        'idade_maxima_minutos' => (int) env('API_SONDA_IDADE_MAXIMA_MINUTOS', 10),
        'janela_aviso_minutos' => (int) env('API_SONDA_JANELA_AVISO_MINUTOS', 60),
    ],

    /*
    | Idempotência (§3.2). Header opcional identifica reenvios do mesmo pedido.
    | Sem header, cada POST inicia uma consulta nova, mesmo com dados iguais.
    | Travas internas por lote/pedido permanecem independentes deste contrato.
    */
    'idempotencia' => [

        'header' => 'Idempotency-Key',

        /*
        | Janela em que a MESMA chave devolve a MESMA resposta, sem novo protocolo
        | e sem nova cobrança. 24 h é a da Stripe v1, que é a que o mercado copiou
        | — a v2 subiu para 30 dias. Fica em config, e não em constante, para subir
        | sem deploy no dia em que um cliente pedir.
        */
        'janela_horas' => (int) env('API_IDEMPOTENCIA_JANELA_HORAS', 24),

        /*
        | Teto de tamanho da chave. 255 é o limite da coluna: aceitar mais e truncar
        | faria duas chaves diferentes do cliente colidirem numa só — que é
        | exatamente a cobrança errada que a idempotência existe para impedir.
        */
        'maximo_caracteres' => 255,
    ],

    /*
    | Webhook de conclusão (§4.4). Consulta assíncrona sem webhook obriga o cliente
    | a fazer polling, e um produto de ~4 h úteis (a certidão de inteiro teor) com
    | polling é o cliente martelando o rate limit por horas para descobrir algo que
    | nós já sabíamos no instante em que aconteceu.
    |
    | 🔴 Ele NÃO substitui o polling, e é por isso que continua opcional: cliente sem
    | endereço público (ou atrás de firewall) precisa conseguir integrar do mesmo jeito.
    | O `GET /v1/consultas/{protocolo}` continua sendo a fonte da verdade.
    */
    'webhook' => [

        // Em breve. Só liberar após autorização explícita; manter desligado também nos testes.
        'ativo' => false,

        /*
        | Tentativas de entrega, com espera crescente entre elas. O destino é servidor
        | de terceiro: ele cai, reinicia e faz deploy como o nosso. Uma tentativa só
        | transformaria qualquer janela de manutenção do cliente em evento perdido.
        */
        'tentativas' => (int) env('API_WEBHOOK_TENTATIVAS', 5),

        /*
        | Espera entre tentativas, em segundos. Soma ~17 min de janela — cobre restart
        | e deploy do outro lado sem virar fila entupida do nosso.
        */
        'backoff_segundos' => [10, 60, 300, 600],

        /*
        | Teto de espera de UMA entrega. Curto de propósito: o endereço é de terceiro e
        | um destino que pendura a conexão não pode segurar o nosso worker — a entrega é
        | um aviso, e avisar não vale prender fila de consulta paga.
        */
        'timeout_segundos' => (int) env('API_WEBHOOK_TIMEOUT', 10),

        /*
        | Nome do cabeçalho da assinatura HMAC-SHA256 do CORPO CRU, com o segredo da
        | conta. Sem ela o cliente não tem como distinguir o nosso POST do de qualquer
        | um que descubra a URL dele — e a URL vaza em log, proxy e histórico.
        */
        'header_assinatura' => 'X-OficialData-Assinatura',

        /*
        | Cabeçalho com o instante do envio (ISO-8601). Vai FORA do corpo e DENTRO da
        | assinatura para que o cliente possa recusar entrega antiga: sem ele, quem
        | capturar um POST válido pode reenviá-lo para sempre.
        */
        'header_timestamp' => 'X-OficialData-Timestamp',
    ],

    /*
    | KYC de empresa: um por CNPJ, fora da cota do plano. `preco` é o pacote (as quatro partes pagas);
    | `faixas` = [pacotes já feitos no mês, preço do pacote dali em diante], em ordem crescente.
    | Seleção parcial soma `partes`. Contagem e piso: `App\Support\Kyc\PrecoKyc`.
    */
    'kyc_empresa' => [
        'preco' => 2.90,
        'faixas' => [[100, 2.40], [500, 1.90]],
        'partes' => ['processos' => 1.90, 'cobrancas' => 1.50, 'trabalhista' => 0.50, 'dividas' => 0.30, 'cadastro' => 0.0],
        'prazo_segundos' => 300,
        'fila' => 'api',
    ],

    /*
    | Relatórios pela API (docs/plataforma/api/relatorios.md). Listas de `account_id`, vazias = fechado.
    | `isentas`: não pagam nada, nem o cartório (Felipe, 03/12/2026, só para a Ficha do Imóvel). O
    | cartório sai do nosso caixa, então `isentas_teto_dia` limita o emolumento por dia de São Paulo.
    */
    'relatorios' => [
        'fila' => env('API_RELATORIOS_FILA', 'parceiro'),
        'sonda_idade_maxima_minutos' => 10,
        'cib_documento_padrao' => env('API_CIB_DOCUMENTO_PADRAO', '63112970000107'),
        'contas' => array_values(array_filter(array_map('intval', explode(',', (string) env('API_RELATORIOS_CONTAS', ''))))),
        'isentas' => array_values(array_filter(array_map('intval', explode(',', (string) env('API_RELATORIOS_ISENTAS', ''))))),
        'marca_ficha' => array_values(array_filter(array_map('intval', explode(',', (string) env('API_RELATORIOS_MARCA_FICHA', ''))))),
        'credito_completo_contas' => array_values(array_filter(array_map('intval', explode(',', (string) env('API_RELATORIOS_CREDITO_COMPLETO_CONTAS', ''))), fn (int $id) => $id > 0)),
        'isentas_teto_dia' => (float) env('API_RELATORIOS_ISENTAS_TETO_DIA', 500),
        // Certidão de IPTU avulsa pela API de documentos (a Ficha do Imóvel), Felipe, 07/12/2026: R$ 7,90
        // fechado, sem desconto de plano. A prefeitura não cobra; o custo nosso é o captcha (até R$ 0,04).
        'preco_certidao_iptu' => 7.90,
        // CIB do imóvel pela Receita (22/12/2026): preço fechado, sem cartório.
        'preco_cib' => (float) env('API_RELATORIOS_PRECO_CIB', 4.90),
        // Mapa da propriedade rural pelo CAR (24/12/2026): o preço da tela, fechado. A Ficha não paga a OficialData.
        'preco_mapa_propriedade' => (float) env('API_RELATORIOS_PRECO_MAPA_PROPRIEDADE', 4.90),
        // CCIR do Incra (25/12/2026): robô próprio, sem cartório; preço fechado como o CIB.
        'preco_ccir' => (float) env('API_RELATORIOS_PRECO_CCIR', 4.90),
        // Quanto vale (01/01/2027): vendas do ITBI, base própria. O preço ao cliente é da Ficha; aqui é o piso.
        'preco_quanto_vale' => (float) env('API_RELATORIOS_PRECO_QUANTO_VALE', 4.90),
        'quanto_vale_aberto' => (bool) env('API_RELATORIOS_QUANTO_VALE_ABERTO', true),
    ],

];
