<?php

// O mesmo registro que resolve as chamadas define as chaves individuais do ambiente.
$provedoresAtivos = [];
foreach (array_keys(\App\Services\Consultas\ProviderResolver::PROVEDORES) as $nomeProvedor) {
    $chaveProvedor = 'CONSULTAS_PROVEDOR_'.strtoupper($nomeProvedor).'_ATIVO';
    $provedoresAtivos[$nomeProvedor] = filter_var(env($chaveProvedor, true), FILTER_VALIDATE_BOOLEAN);
}

return [
    'cib' => [
        'espera_inicial_segundos' => 20,
        'espera_total_minutos' => 30,
        'release_segundos' => 30,
        'atendente_parado_minutos' => 10,
    ],

    /*
    | Teto anti-abuso de chamadas por minuto, por CONTA.
    |
    | 🔴 Não é limite comercial e não aparece na vitrine — é da mesma classe que rate limit de
    | login. Protege a ORIGEM, não o caixa: fonte própria custa R$ 0 de provedor, então nenhum teto
    | em dinheiro a alcança, e o que um cliente em loop gasta é o nosso ACESSO ao tribunal. Portal
    | de tribunal não tem SLA nem suporte para ligar; quando bloqueia, bloqueia para todos.
    |
    | `0` desliga a guarda. Ver `App\Support\Consultas\CadenciaConta`.
    */
    'cadencia_max_por_minuto' => (int) env('CONSULTAS_CADENCIA_MAX_POR_MINUTO', 60),

    'comprovantes' => [
        // Best-effort: uma falha de arquivamento nunca pode invalidar a consulta já cobrada.
        'arquivar' => (bool) env('CONSULTAS_ARQUIVAR_COMPROVANTES', true),
        // Converte comprovante HTML (SEFAZ-SP, Caixa/FGTS etc.) em PDF ao arquivar, pra o download
        // vir sempre como PDF. Falha na conversão cai pro HTML original (não perde a evidência).
        'html_para_pdf' => (bool) env('CONSULTAS_COMPROVANTE_HTML_PDF', true),
        // 🔴 Folhas de estilo que o dompdf NÃO aguenta: removidas ANTES de renderizar, porque o
        // estouro de memória é erro FATAL — mata o worker, nenhum catch pega, e o fallback "saiu em
        // branco, refaz sem CSS" nunca chega a rodar. Casa por trecho do `href`. `dsgov` é o design
        // system do gov.br: o recibo do SIGEF `612` (33 KB) passava de 256 MB e 2 min com ela, e
        // sai em 1,9 s e 18 MB sem ela (medido em 2026-09-30, lotes 756 e 807).
        'css_bloqueado' => ['dsgov'],
        // Teto de LINHAS da "Lista Completa" no comprovante. O comprovante nasce dentro do job da
        // consulta (timeout 600 s): 1.500 linhas custaram 131 s de CPU, e em 90 dias houve listas
        // de 20.608 (pesquisa prévia), 7.851 e 2.000. Resultado, resumo e destaques contam a lista
        // inteira; só a lista impressa é cortada, com o corte declarado na página 1 e no fim.
        'max_registros' => (int) env('CONSULTAS_COMPROVANTE_MAX_REGISTROS', 500),

        // Imagens de localização nas fontes oficiais elegíveis. O comprovante comercial
        // usa somente texto, inclusive para a ficha investigativa de CPF.
        'max_localizacoes' => (int) env('CONSULTAS_COMPROVANTE_MAX_LOCALIZACOES', 2),

        // Origem que responde uma TELA e mais nada (CETESB, SIAM/MG): a página que ela devolveu é
        // a única evidência que existe, e ela já passa pela nossa mão. Guardamos os bytes, o
        // endereço de onde vieram e o SHA-256 — é procedência, não fé pública.
        'paginas_origem' => [
            'arquivar' => (bool) env('CONSULTAS_PAGINAS_ORIGEM_ARQUIVAR', true),
            // Teto de páginas por consulta. O SIAM abre uma por empreendedor (teto 6) + a do
            // empreendimento; a CETESB, uma por unidade.
            'max_paginas' => (int) env('CONSULTAS_PAGINAS_ORIGEM_MAX', 8),
            // Teto das LINHAS de procedência (URL, HTTP, bytes, SHA-256). Fica acima do de arquivo
            // porque procedência é texto: o que não couber no arquivo continua com endereço e hash
            // no papel, e nenhuma linha da tabela fica sem dizer de onde veio. A CETESB chega a 13
            // páginas (1 busca + 12 fichas).
            'max_procedencia' => (int) env('CONSULTAS_PAGINAS_ORIGEM_MAX_PROCEDENCIA', 64),
            // Página acima disso entra na procedência (URL, tamanho e hash continuam verdadeiros)
            // mas não é arquivada nem renderizada: 2 MB de HTML já é portal fora do normal.
            'max_bytes_pagina' => (int) env('CONSULTAS_PAGINAS_ORIGEM_MAX_BYTES', 2_000_000),

            // Print da tela real, embutido no nosso PDF. Roda no container de RPA (chromium), fora
            // do caminho crítico — o cliente já recebeu resultado e comprovante quando a imagem
            // chega. Desligar aqui não tira nada do papel além da imagem.
            'captura' => [
                'ativa' => (bool) env('CONSULTAS_CAPTURA_TELA_ATIVA', true),
                // Quantas páginas viram imagem. As demais continuam arquivadas e com hash no papel:
                // imagem é ilustração da tela, a tabela de registros é o que se audita.
                'max_paginas' => (int) env('CONSULTAS_CAPTURA_MAX_PAGINAS', 3),
                // Fatias por página. O PDF não corta imagem entre folhas, então a tela alta é
                // fatiada na altura de uma folha e o corte é declarado.
                'max_fatias' => (int) env('CONSULTAS_CAPTURA_MAX_FATIAS', 4),
                'largura' => (int) env('CONSULTAS_CAPTURA_LARGURA', 1366),
                'altura_fatia' => (int) env('CONSULTAS_CAPTURA_ALTURA_FATIA', 1700),
                'timeout' => (int) env('CONSULTAS_CAPTURA_TIMEOUT', 120),
                // Teto do que as imagens somam DENTRO do PDF. Comprovante de 30 MB não abre no
                // celular de quem recebe, e a tabela de registros já leva o conteúdo todo.
                'max_bytes_total' => (int) env('CONSULTAS_CAPTURA_MAX_BYTES', 8_000_000),
            ],
        ],
    ],

    // Consulta CNPJ pública (/consulta-cnpj): sem login, sem cobrança, indexável.
    'lote' => [
        // Janela além da qual um lote preso em `pendente`/`processando` deixa de ser "aguardando"
        // e vira ERRO — na tela (`DesfechoLoteResolver`) e no banco (`consultas:expirar-travadas`).
        //
        // 20 minutos porque o teto real de uma consulta é o timeout do provedor vezes o número de
        // fontes do lote, e o maior deles hoje é o cartório (540s). Lote que passa disso não está
        // demorando: o batch morreu (worker reciclado no meio, job sem tentativa restante) e o
        // dinheiro fica preso num card que diz "Aguardando resultados" para sempre.
        //
        // ⚠️ Não confundir com a entrega em 2 etapas (certidão por e-mail, pedido de cartório):
        // aquilo fecha o lote como CONCLUIDO na hora e a espera vive em `certidoes`/pedido, fora
        // do lote. Nenhuma origem legítima segura o lote aberto por mais que esta janela.
        'stale_minutos' => (int) env('CONSULTAS_LOTE_STALE_MINUTOS', 20),
    ],

    'publico' => [
        // O CPF de sócio que a RFB publica já vem mascarado (`***112108**`). Republicar isso numa
        // página aberta entrega o material de correlação em massa que o mascaramento existe para
        // dificultar — por isso o padrão é NÃO exibir. Ligar só com a decisão registrada.
        'exibir_cpf_socio' => (bool) env('CONSULTA_PUBLICA_EXIBIR_CPF_SOCIO', false),
    ],

    // Gate do 2º provedor, espelhando `infosimples_ativo`. Desligado até o depósito + smoke.
    'directdata_ativo' => (bool) env('CONSULTAS_DIRECTDATA_ATIVO', false),
    'directdata_teste_cpfs' => array_filter(explode(',', (string) env('CONSULTAS_DIRECTDATA_TESTE_CPFS', ''))),
    'directdata_teste_cnpjs' => array_filter(explode(',', (string) env('CONSULTAS_DIRECTDATA_TESTE_CNPJS', ''))),

    // Gate da Sollos Consultas (docs/provedores/sollos/README.md), na mesma forma dos outros dois.
    'sollos_ativo' => (bool) env('CONSULTAS_SOLLOS_ATIVO', false),

    // Providers cujas chamadas NÃO custam dinheiro. Existe para o ferramental (hoje o
    // `consulta:smoke-fonte`) saber quando pular os guard-rails que só fazem sentido com saldo em
    // risco: allowlist de documento de teste, aviso de chamada paga e a confirmação interativa.
    // 🔴 É uma lista EXPLÍCITA de propósito. Inferir "grátis" da ausência de token faria um
    // provedor pago mal configurado passar por gratuito e derrubar justamente a proteção.
    // ⚠️ `sefaz_mg_cdt` entra aqui: a origem é gratuita e não há custo nosso por chamada (o
    // certificado já está pago). `webcidadao` NÃO entra — lá cada emissão gasta um captcha.
    // `assistido` entra aqui porque a etapa 1 NÃO faz chamada externa — o custo dela é trabalho
    // humano nosso, que vive no preço da fonte, não numa fatura de provedor.
    // `pje` entrou em 2026-09-08: é o nosso container de RPA lendo a consulta pública, sem
    // provedor e sem fatura (zero linhas em `provedor_custos`), exatamente como o `esaj` ao
    // lado. Faltando aqui, `consulta:smoke-fonte` anunciava "1 consulta PAGA ao InfoSimples"
    // antes de auditar um TJMG ou um TRF1 — e ainda exigia o documento na allowlist de teste
    // do InfoSimples para deixar rodar o que não custa nada.
    'providers_gratuitos' => ['geo_publico', 'vendas_itbi', 'minhareceita', 'cetesb', 'siam', 'esaj', 'pje', 'tjrs_certidoes', 'tjdft_certidoes', 'stj_certidoes', 'rpa_mpf', 'rpa_trf3', 'rpa_trf6', 'mte_sit', 'receita_cib', 'incra_ccir', 'rfb_rffp', 'datageo', 'geosampa', 'rfb_dump', 'sefaz_mg_cdt', 'sefaz_rs_csf', 'sefaz_go_certidao', 'sefaz_ba_dscre', 'sefaz_ms_pndfis', 'sefaz_mt_cnd', 'sefaz_ma_cnd', 'sefaz_pr_cnd', 'sefaz_ap_certidao', 'sefaz_pe_regularidade', 'sefaz_sp_certidao', 'assistido', 'datajud', 'portal_transparencia', 'tcu_certidoes', 'tjrj_certidoes', 'tjba_certidoes', 'tjba_saj', 'tjto_sproc', 'tjto_certidoes', 'tjgo_certidoes', 'seeu_publico', 'requerimento_email', 'sicar_wfs'],

    // Caminho público medido por CNJ; documento continua no contrato da revenda.
    'cnj_seeu_provider' => env('CONSULTAS_CNJ_SEEU_PROVIDER', 'infosimples'),

    'providers' => [
        'seeu_publico' => [
            'habilitado' => (bool) env('SEEU_PUBLICO_HABILITADO', false),
        ],
        // PDFs negativos de segundo grau medidos individualmente; sem primeiro grau.
        'tjgo_certidoes' => [
            'civel_1g_pf_habilitado' => (bool) env('TJGO_CERTIDOES_CIVEL_1G_PF_HABILITADO', true),
            'criminal_1g_pf_habilitado' => (bool) env('TJGO_CERTIDOES_CRIMINAL_1G_PF_HABILITADO', true),

            'civel_2g_pf_habilitado' => (bool) env('TJGO_CERTIDOES_CIVEL_2G_PF_HABILITADO', true),
            'criminal_2g_pf_habilitado' => (bool) env('TJGO_CERTIDOES_CRIMINAL_2G_PF_HABILITADO', true),
            'civel_2g_pj_habilitado' => (bool) env('TJGO_CERTIDOES_CIVEL_2G_PJ_HABILITADO', true),
            'criminal_2g_pj_habilitado' => (bool) env('TJGO_CERTIDOES_CRIMINAL_2G_PJ_HABILITADO', true),
        ],
        'minhareceita' => [
            'base_url' => env('MINHARECEITA_BASE_URL', 'https://minhareceita.org'),
            'timeout' => (int) env('MINHARECEITA_TIMEOUT', 20),
            'tries' => (int) env('MINHARECEITA_TRIES', 2),
        ],
        // Reserva do cadastro quando a minhareceita cai (5xx/sem conexão) — mesmo dump da RFB,
        // outro formato, traduzido em `CnpjWsCadastro`. Plano público: 3 req/min por IP, por isso
        // é só reserva. Contrato: docs/provedores/README.md.
        'cnpjws' => [
            'base_url' => env('CNPJWS_BASE_URL', 'https://publica.cnpj.ws'),
            'timeout' => (int) env('CNPJWS_TIMEOUT', 15),
            'reserva_do_cadastro' => (bool) env('CNPJWS_RESERVA_CADASTRO', true),
        ],
        // CETESB, licenciamento ambiental do estado de São Paulo, pela API JSON pública do
        // e-CETESB ("Consulta pública de solicitações"), desde 24/11/2026. O ASP legado
        // `processo_consulta.asp` saiu do ar em 20/10/2026.
        //
        // Não é provedor comercial: não há token, não há contrato e não há fatura. Sem WAF, sem
        // captcha, sem login, medido do container do app. NÃO passa pelo container de RPA.
        // 🔴 A base começa em 07/03/2023. Contrato e medições em `docs/provedores/cetesb/cetesb.md`.
        //
        // ⚠️ O RESTO do domínio `cetesb.sp.gov.br` está atrás de AWS WAF Bot Control. Não
        // generalizar para outras telas da CETESB sem medir.
        'cetesb' => [
            'base_url' => env('CETESB_BASE_URL', 'https://e.cetesb.sp.gov.br/portal-servicos-backend/v1/public/requisitions'),
            'timeout' => (int) env('CETESB_TIMEOUT', 45),
            // Tamanho da página da lista (uma requisição). Acima disso o resultado declara quantas
            // solicitações ficaram de fora; nunca pagina em rajada.
            'max_lista' => (int) env('CETESB_MAX_LISTA', 200),
            // Teto de solicitações cujo detalhe é aberto. A consulta é grátis, mas cada detalhe é
            // UMA requisição a um servidor público. Acima do teto a relação vem completa e os
            // detalhes ficam truncados, com o total declarado no resultado.
            'max_fichas' => (int) env('CETESB_MAX_FICHAS', 12),
            // Pausa entre requisições, em milissegundos. Educação com origem pública gratuita —
            // é o que mantém a porta aberta.
            'pausa_ms' => (int) env('CETESB_PAUSA_MS', 350),
        ],
        // SIAM/MG — processos ambientais de Minas (SEMAD, FEAM, IEF, IGAM), RASPADO por HTTP
        // direto. Mesma natureza da CETESB: JSP legado, público, sem token, sem login, sem captcha
        // e sem WAF, medido em 2026-08-24 respondendo `200` a `curl` puro. Contrato e medições em
        // `docs/provedores/semad-mg/siam-mg.md`. **Não passa pelo container de RPA.**
        // WebCidadão (Memory Informática) — sistema tributário de prefeituras. A certidão sai de
        // graça e sem login; o gate é um reCAPTCHA v2, resolvido pelo CapSolver (custo NOSSO).
        // ⚠️ O `host` é separado do `base_url` porque o `action` do form JSF vem como caminho
        // absoluto ("/web-cidadao-web/…") e precisa ser remontado sobre o domínio.
        'webcidadao' => [
            'host' => env('WEBCIDADAO_HOST', 'https://webcidadao.com.br'),
            'base_url' => env('WEBCIDADAO_BASE_URL', 'https://webcidadao.com.br/web-cidadao-web'),
            'timeout' => (int) env('WEBCIDADAO_TIMEOUT', 45),
            'user_agent' => env('WEBCIDADAO_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'),
        ],
        // Tributos Web (Smarapd/SIL) — sistema tributário que roda NO DOMÍNIO de cada prefeitura,
        // por isso o endereço mora no mapa `cnd_imovel_municipal.municipios`, não aqui. Público e
        // sem login; o gate é um captcha de IMAGEM, resolvido pelo CapSolver (custo NOSSO, ~US$
        // 0,0008). Captcha recusado tem resposta própria, então vale uma segunda tentativa.
        'tributos_web' => [
            'timeout' => (int) env('TRIBUTOS_WEB_TIMEOUT', 45),
            'tentativas_captcha' => (int) env('TRIBUTOS_WEB_TENTATIVAS_CAPTCHA', 2),
            'user_agent' => env('TRIBUTOS_WEB_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'),
        ],
        // Certidão de Situação Fiscal e Enfitêutica do IPTU do Rio (ASP clássico), medida em
        // 30/11/2026 com emissão real. HTTP puro; captcha de imagem lido pelo 2Captcha (~40% de
        // acerto: até 5 tentativas, uma sessão nova cada). Antes de ~7 s da abertura o portal
        // responde "Sessão expirada!": `espera_minima`. Contrato:
        // docs/provedores/prefeituras/rio-certidao-fiscal.md.
        // Betha Cidadão Web, servidor único do fornecedor para as prefeituras clientes (JSF/A4J),
        // certidão negativa de imóvel pela inscrição, medido em 30/11/2026 com três emissões reais
        // em Barbacena. Sem captcha em 66 das 69 entidades com a certidão; relatório assíncrono
        // (`report` → `reportId` → `<url>`), com `tentativas_relatorio` voltas de
        // `espera_relatorio` segundos. Contrato: docs/provedores/prefeituras/betha-cidadao-web.md.
        // Portal do cidadão da Conam (PHP simples, sem captcha na maioria), certidão negativa de
        // tributos imobiliários pela inscrição ou pelo código do cadastro, medida em 30/11/2026.
        // Contrato: docs/provedores/prefeituras/conam-cidadao.md.
        'cetil_cidadao' => [
            'timeout' => (int) env('CETIL_CIDADAO_TIMEOUT', 45),
            'user_agent' => env('CETIL_CIDADAO_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'),
        ],
        // GRP da Thema (Mauá): captcha de imagem no 2Captcha, até `tentativas_captcha` imagens por consulta.
        // Contrato: docs/provedores/prefeituras/thema-grp.md.
        'thema_grp' => [
            'timeout' => (int) env('THEMA_GRP_TIMEOUT', 60),
            'tentativas_captcha' => (int) env('THEMA_GRP_TENTATIVAS_CAPTCHA', 3),
            'user_agent' => env('THEMA_GRP_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'),
        ],
        // São Luís: lista de imóveis por CPF/CNPJ e certidão do imóvel. ALTCHA resolvido no próprio PHP, R$ 0.
        // Contrato: docs/provedores/prefeituras/sao-luis-stm.md.
        'stm_sao_luis' => [
            'base_url' => env('STM_SAO_LUIS_BASE_URL', 'https://stm.semfaz.saoluis.ma.gov.br'),
            'timeout' => (int) env('STM_SAO_LUIS_TIMEOUT', 40),
            'user_agent' => env('STM_SAO_LUIS_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'),
        ],
        // Vitória, sistema tributário próprio: sem captcha. Contrato: docs/provedores/prefeituras/vitoria-tributario.md.
        'vitoria_tributario' => [
            'timeout' => (int) env('VITORIA_TRIBUTARIO_TIMEOUT', 60),
            'user_agent' => env('VITORIA_TRIBUTARIO_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'),
        ],
        // Portal SIAT da DSF (Sorocaba): sem captcha. O portal exige o CPF/CNPJ de quem emite: é o da casa,
        // nunca o do cliente. Contrato: docs/provedores/prefeituras/dsf-siat.md.
        'dsf_siat' => [
            'timeout' => (int) env('DSF_SIAT_TIMEOUT', 60),
            'responsavel_emissao' => env('DSF_SIAT_RESPONSAVEL_EMISSAO', '63112970000107'),
            'user_agent' => env('DSF_SIAT_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'),
        ],
        // Siap e-Gov (GeoSiap): captcha de imagem só em São Gonçalo (2Captcha). O relatório já devolveu um
        // `500` passageiro: `tentativas_relatorio` voltas, com `espera_relatorio` segundos entre elas.
        // Contrato: docs/provedores/prefeituras/siap-egov.md.
        'siap_egov' => [
            'timeout' => (int) env('SIAP_EGOV_TIMEOUT', 60),
            'tentativas_captcha' => (int) env('SIAP_EGOV_TENTATIVAS_CAPTCHA', 3),
            'tentativas_relatorio' => (int) env('SIAP_EGOV_TENTATIVAS_RELATORIO', 3),
            'espera_relatorio' => (int) env('SIAP_EGOV_ESPERA_RELATORIO', 3),
            'user_agent' => env('SIAP_EGOV_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'),
        ],
        // Certidões Web de Campinas: Turnstile pelo CapSolver sem proxy (~US$ 0,001), um por tentativa;
        // token recusado ou resposta vazia pede outro, até `tentativas_captcha`. Contrato:
        // docs/provedores/prefeituras/campinas-certidoes-web.md.
        'campinas_certidoes_web' => [
            'timeout' => (int) env('CAMPINAS_CERTIDOES_WEB_TIMEOUT', 45),
            'tentativas_captcha' => (int) env('CAMPINAS_CERTIDOES_WEB_TENTATIVAS', 3),
            'user_agent' => env('CAMPINAS_CERTIDOES_WEB_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'),
        ],
        'ecidade_matricula' => [
            'timeout' => (int) env('ECIDADE_MATRICULA_TIMEOUT', 45),
            'user_agent' => env('ECIDADE_MATRICULA_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'),
        ],
        'conam_cidadao' => [
            'timeout' => (int) env('CONAM_CIDADAO_TIMEOUT', 45),
            'user_agent' => env('CONAM_CIDADAO_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'),
        ],
        'betha_cidadao_web' => [
            'url' => env('BETHA_CIDADAO_WEB_URL', 'https://e-gov.betha.com.br/cdweb'),
            'timeout' => (int) env('BETHA_CIDADAO_WEB_TIMEOUT', 45),
            'tentativas_captcha' => (int) env('BETHA_CIDADAO_WEB_TENTATIVAS_CAPTCHA', 3),
            'tentativas_relatorio' => (int) env('BETHA_CIDADAO_WEB_TENTATIVAS_RELATORIO', 10),
            'espera_relatorio' => (int) env('BETHA_CIDADAO_WEB_ESPERA_RELATORIO', 3),
            'user_agent' => env('BETHA_CIDADAO_WEB_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'),
        ],
        'rio_iptu' => [
            'url' => env('RIO_IPTU_URL', 'https://www2.rio.rj.gov.br/smf/iptucertfiscal'),
            'timeout' => (int) env('RIO_IPTU_TIMEOUT', 30),
            'tentativas_captcha' => (int) env('RIO_IPTU_TENTATIVAS_CAPTCHA', 5),
            'espera_minima' => (int) env('RIO_IPTU_ESPERA_MINIMA', 10),
            'user_agent' => env('RIO_IPTU_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'),
        ],
        // CNDOnline da PBH (JSF/PrimeFaces), certidão de IPTU por índice cadastral, medido em
        // 27/11/2026 com emissão real. Gate: reCAPTCHA v3 ENTERPRISE, token do CapSolver sem proxy
        // (aceito do nosso IP). Período (mês/ano inicial e final) é obrigatório na origem.
        // Contrato: docs/provedores/prefeituras/pbh-cnd-online.md.
        'pbh_cnd_online' => [
            'url' => env('PBH_CND_URL', 'https://cnd.pbh.gov.br/CNDOnline/'),
            'timeout' => (int) env('PBH_CND_TIMEOUT', 30),
            'tentativas_captcha' => (int) env('PBH_CND_TENTATIVAS_CAPTCHA', 2),
            'site_key' => env('PBH_CND_SITE_KEY', '6LdBvoonAAAAAG2RduAxWppMsMH2xp4FLowz6x2t'),
            'acao' => env('PBH_CND_ACAO', 'cndonline_certidao_negativa_debitos'),
            'anos_periodo' => (int) env('PBH_CND_ANOS_PERIODO', 5),
            'user_agent' => env('PBH_CND_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'),
        ],

        /*
         * e-SAJ — consulta processual pública dos tribunais que rodam SAJ, por HTTP DIRETO.
         *
         * Origem gratuita, sem token, sem login, sem captcha, sem sessão e **sem proxy** (medido
         * em 2026-09-01: `200` do próprio `app-1`, host alemão). Não é RPA e não passa pelo
         * container `oficialdata-rpa`.
         *
         * 🔴 **Substitui uma fonte PAGA por uma melhor.** No mesmo processo, contra o endpoint
         * `tribunal/tjsp/primeiro-grau` da InfoSimples (R$ 0,20): todos os campos iguais, mais
         * **105 movimentações contra 5** e o teor dos atos. Ver `App\Services\Consultas\Esaj\ProcessoParser`.
         */
        'esaj' => [
            /*
             * Host do e-SAJ por tribunal. A chave é a mesma que aparece no slug
             * (`esaj/{tribunal}/{caderno}`), e o caderno decide `cpopg` (1º grau) ou `cposg` (2º).
             *
             * ⚠️ **Só entra aqui tribunal com deployment PROVADO.** Cada host precisa do próprio
             * smoke: `esaj.tjba.jus.br` e `esaj.tjsc.jus.br` recusaram conexão na medição de
             * 2026-09-01, e `esaj.tjrn.jus.br` devolveu `403`. Declarar cobertura que a origem não
             * atende faria o `TribunalRouter` vender monitoramento que nunca consulta — o pior
             * defeito possível deste produto.
             */
            /*
             * Forma curta (só a URL) quando o tribunal responde DIRETO; forma completa
             * (`['url' => …, 'via_proxy' => true]`) quando ele exige saída BR.
             *
             * 🔴 A diferença era MEDIDA do host ALEMÃO: o TJSP respondia `200` direto e por isso
             * NÃO passa pelo proxy; TJAL e TJAM não resolviam o DNS de lá e estouravam o tempo na
             * conexão, respondendo na hora pelo proxy de São Paulo.
             *
             * ⚠️ **Essa justificativa caducou em 2026-09-06**, quando a produção mudou para São
             * Paulo. Remedido em 2026-09-10 do host novo, SEM proxy: TJAL, TJCE, TJAC e TJAM
             * respondem `200` com DNS em 0,02–0,37 s, e a relação por `DOCPARTE` sai idêntica pelas
             * duas rotas (TJCE 431 · TJAC 10, exatos). Os `via_proxy => true` abaixo apontam para
             * a Oracle (`RPA_PROXY_*`), desligada desde 2026-09-06 — na prática saem DIRETO
             * (`App\Support\Egresso`, §1.1 de docs/plataforma/egresso-e-proxies.md).
             *
             * 🔴 **Estar no Brasil NÃO dispensa proxy em geral.** A CNDT mede o inverso (TST aceita
             * o IP alemão e dá 5/5 timeouts ao IP do datacenter BR): o eixo é o ASN de saída, não o
             * país. Ver `docs/plataforma/egresso-e-proxies.md`.
             */
            'portais' => [
                // ✅ PROVADO 2026-09-01, DIRETO: relação por CNPJ (1.000 processos) e ficha completa.
                'tjsp' => [
                    'url' => env('ESAJ_TJSP_URL', 'https://esaj.tjsp.jus.br'),
                    /*
                     * 🔴 VIA PROXY desde 2026-09-12 — e por MEDIÇÃO, não por simetria.
                     *
                     * O TJSP era o ÚNICO e-SAJ sem esta chave, e o portal passou a BLOQUEAR o
                     * nosso egresso direto: o `search.do` dos dois cadernos estoura o tempo em 3
                     * de 3 corridas, enquanto o `open.do` do MESMO domínio responde `200` em 40 ms.
                     * Não é origem fora do ar nem parser — pelo proxy BR a mesma busca, no mesmo
                     * minuto, devolve relação cheia (1º grau 1.000 · 2º grau 483 no INSS).
                     *
                     * 🔴 É a fonte que carrega a produção inteira do e-SAJ (14 dos 15 sucessos), e
                     * o bloqueio ficou INVISÍVEL: a última consulta de cliente foi em 2026-09-10 e
                     * o desfecho é `retry`, que não vira "nada consta". Sem cliente para tropeçar,
                     * nada reclamou. Auditoria em
                     * `docs/verticais/advocacia/conferencia-tribunais.md`.
                     *
                     * 🔴 **INERTE enquanto `RPA_PROXY_ATIVO=false`** — que é o estado de produção
                     * (conferido em 2026-09-12, à tarde). `EsajProvider::proxyBr()` lê `rpa.proxy.*`
                     * (a VM da Oracle, NÃO o residencial) e devolve `null` com o interruptor
                     * desligado: o TJSP, e os outros 5 e-SAJ, saem DIRETO com ou sem esta chave. O
                     * "pelo proxy" acima foi medido com o proxy ligado em memória.
                     *
                     * 🔴 E em 2026-09-13 a VM do `RPA_PROXY_*` estava MORTA — 0 de 3 até contra host
                     * neutro. Ligar `RPA_PROXY_ATIVO=true` derrubaria os SEIS e-SAJ de uma vez, não
                     * só este: os outros cinco declaram `via_proxy` e hoje funcionam porque o
                     * interruptor está desligado. A saída de emergência é o desligado, não o ligado.
                     *
                     * E à tarde o
                     * direto respondeu 26 de 26 no 2º grau; o 1º grau é que leva 28–60 s contra o
                     * `timeout` de 30. Ver a correção em `conferencia-tribunais.md`.
                     */
                    'via_proxy' => true,
                    /*
                     * ⏱️ TETO DE TEMPO PRÓPRIO — 120 s desde 2026-09-14 (o global é 30 s).
                     *
                     * 🔴 O 1º grau responde DIRETO em 29,9 · 30,1 · 31,5 s: a fonte falhava por um
                     * décimo de segundo, e o canário a tirou da venda às 00:02. Não é bloqueio —
                     * pelo proxy da Oracle deu 0 de 3 (a VM está morta) e pelo residencial, 2 de 3
                     * mais lentos.
                     *
                     * 🔴 **E os 60 s não bastaram: a fonte piscou o dia 13 inteiro** — 10 corridas
                     * do canário PASSOU contra 15 ORIGEM_SEM_RESPOSTA. A série do log dizia onde
                     * estava o muro: corrida VERDE custa 110–177 s (o alvo que responde leva 44–58
                     * s) e corrida VERMELHA são três alvos em 60,0 s exatos. O portal vivia
                     * encostado no teto, e quem decidia a consulta era o relógio.
                     *
                     * Medido serial em 2026-09-13/14, sem concorrência: 28,7 s · 46,6 s · 31,0 s
                     * nos três alvos e **50,5 s** no INSS já de madrugada. 120 s dá o dobro da pior
                     * medida — e o cliente vê a espera explicada (`consultas.fontes_lentas`), que é
                     * o que separa "lento" de "travado".
                     *
                     * ⚠️ Por PORTAL, não global: os outros cinco respondem em 1–15 s, e dar a eles
                     * esta paciência só atrasaria o desfecho de quem trava.
                     */
                    'timeout' => (int) env('ESAJ_TJSP_TIMEOUT', 120),
                    /*
                     * 🔴 TETO de registros por busca — medido, não inferido (2026-09-12).
                     *
                     * O `total` do 1º grau NÃO é contagem: Itaú `60701190000104` e INSS
                     * `29979036000140`, que nada têm em comum, devolveram **1.000** os dois. O
                     * mesmo padrão apareceu em TJAL (2.000), TJCE (3.000) e TJMS (500) — número
                     * redondo e próprio de cada tribunal.
                     *
                     * Quem lê isto é `EsajProcessosFonteBase::tetoDaRelacao()`, e o efeito é
                     * parar de VENDER as páginas 2..N de uma relação que a origem truncou
                     * (`ExpansaoPaginasService`). O 2º grau fica FORA: ele oscila (441 · 475 ·
                     * 483 · 493 no mesmo alvo) e não bate num número redondo.
                     */
                    'teto_relacao' => ['primeiro-grau' => 1000],
                    /*
                     * A SEGUNDA porta do mesmo tribunal — a Consulta Processual Unificada.
                     *
                     * 🔴 O TJSP migrou para o eproc e o e-SAJ deixou de ver o que nasceu lá. Censo
                     * de 2026-09-01 sobre 99 processos reais com movimentação recente (números
                     * tirados do DJEN): o `cpopg` devolve "Não existem informações" para 34, todos
                     * com sequência `4xxxxxx` — nativos do eproc. A unificada acha os mesmos 34.
                     *
                     * 🔴 E a InfoSimples também NÃO os vê: chamada paga real no
                     * `4001147-48.2025.8.26.0347` devolveu `code 612` e cobrou R$ 0,20. Esta porta
                     * não é luxo: sem ela, trocar a origem paga pela gratuita perderia um terço do
                     * acervo ativo — mas mantê-la na paga perderia o MESMO terço e ainda pagaria.
                     *
                     * ⚠️ Custa ~R$ 0,01 de CapSolver (Turnstile) e EXIGE o proxy BR, porque o token
                     * é amarrado ao IP que o resolveu. Por isso só é consultada quando o `cpopg`
                     * gratuito já disse "não existe" — 43% dos processos fecham antes, a R$ 0,00.
                     *
                     * ⚠️ `instancias` NÃO aceita `1`/`2`: os códigos do portal são `SP` (1º grau),
                     * `TJSP` (2º) e `TUR` (turma recursal). Valor errado devolve o formulário com
                     * `200` e o erro escondido num `<textarea id="txaInfraValidacao">`.
                     *
                     * ✅ MEDIDOS em 2026-10-20 (docs/provedores/tjsp/smokes.md): `SP` traz 1º grau,
                     * Fazenda Pública E turma recursal (número de turma termina no código da
                     * comarca, igual ao 1º grau, e a instância `SP` o acha); `TJSP` traz o 2º grau,
                     * mas SÓ no host próprio (`urls`) — no host do 1º grau responde "não localizado".
                     */
                    'consulta_unificada' => [
                        'url' => env(
                            'ESAJ_TJSP_UNIFICADA_URL',
                            'https://eproc-consulta.tjsp.jus.br/consulta_1g/externo_controlador.php?acao=tjsp@consulta_unificada_publica/consultar',
                        ),
                        'sitekey' => env('ESAJ_TJSP_UNIFICADA_SITEKEY', '0x4AAAAAABC6galUOytMs1K-'),
                        'instancias' => ['primeiro-grau' => 'SP', 'segundo-grau' => 'TJSP'],
                        'urls' => [
                            'segundo-grau' => env(
                                'ESAJ_TJSP_UNIFICADA_2G_URL',
                                'https://eproc2g-consulta.tjsp.jus.br/eproc/externo_controlador.php?acao=tjsp@consulta_unificada_publica/consultar',
                            ),
                        ],
                        // O que o CapSolver cobra por Turnstile resolvido, em R$. Declarado para o
                        // `RespostaProvider` não afirmar `price: 0.0` numa chamada que custou.
                        'custo_captcha' => (float) env('ESAJ_TJSP_UNIFICADA_CUSTO', 0.01),
                        /*
                         * A porta da CHAVE DE ACESSO — outro host e outro `acao` do mesmo eproc.
                         *
                         * ⚠️ Postar no `controlador.php` (o interno) devolve "Sua sessão foi
                         * encerrada. Por favor, inicie uma nova sessão." — medido em 2026-09-02. O
                         * público é o `externo_controlador.php`, como na unificada.
                         */
                        'chave_url' => env(
                            'ESAJ_TJSP_CHAVE_URL',
                            'https://eproc1g.tjsp.jus.br/eproc/externo_controlador.php?acao=processo_consulta_publica_chave/consultar&acao_origem=processo_consulta_publica_chave/consultar&acao_retorno=',
                        ),
                    ],
                    /*
                     * A SEGUNDA PORTA do 2º grau — mesmo host, outro caderno. Colégio Recursal /
                     * Turma de Uniformização: acervo separado das Câmaras (`cposg`), também
                     * indexado por documento, com interseção ZERO na página 1 medida.
                     *
                     * ✅ PROVADO 2026-09-19, DIRETO (sem proxy): INSS `29979036000140` deu 495 no
                     * `cposg` contra 2 no `cposgcr`; Itaú `60701190000104` deu 499; USP
                     * `63025530000104` deu 90; Metrô SP `62070362000106` deu 8. Todo alvo com
                     * volume tem os DOIS não-vazios — não é fallback do `cposg` vazio, é segunda
                     * chamada sempre. Ver `EsajProvider::comColegioRecursal()`.
                     */
                    'colegio_recursal' => 'cposgcr',
                ],
                // ✅ PROVADO 2026-09-01, VIA PROXY: relação por CNPJ devolveu 2.000 processos e 25
                // itens na página, com o MESMO parser do TJSP. Direto, a conexão estoura o tempo.
                'tjal' => [
                    'url' => env('ESAJ_TJAL_URL', 'https://www2.tjal.jus.br'),
                    'via_proxy' => true,
                    // Teto MEDIDO em 2026-09-12 (Itaú e INSS deram o mesmo número redondo). Ver o
                    // bloco do `tjsp` acima e `EsajProcessosFonteBase::tetoDaRelacao()`.
                    'teto_relacao' => ['primeiro-grau' => 2000],
                    // 456 processos por DOCPARTE em 2026-09-02. Classes de Câmara (Apelação
                    // Cível, Agravo de Instrumento, Embargos) — é instância recursal de verdade.
                    'cadernos' => ['segundo-grau' => 'cposg5'],
                ],
                /*
                 * ✅ PROVADOS 2026-09-02, VIA PROXY — os três estavam vetados por medição INCOMPLETA.
                 *
                 * 🔴 O veto anterior ("`esaj.tjac.jus.br` e `esaj.tjce.jus.br` não resolvem o DNS")
                 * foi medido SÓ DIRETO, do host alemão. Pelo proxy BR os dois respondem `200` com o
                 * formulário completo. Mesmo erro que já tinha acontecido com o TJAL: ausência de
                 * rota do host alemão virou "tribunal não atende", e não é a mesma coisa.
                 *
                 * 🔴 O veto do TJAM ("`200` pelo proxy mas SEM o contador de processos") foi medido
                 * sobre uma resposta de RESULTADO ÚNICO — que no e-SAJ redireciona para a ficha e
                 * legitimamente não tem contador (é o caso que `EsajProvider::umUnicoProcesso()`
                 * trata). Refeita com réu de volume (Bradesco), o contador está lá, com a MESMA
                 * classe CSS dos demais.
                 *
                 * Relação por CNPJ `02558157000162`, regex exato do `ProcessoParser`:
                 * TJSP 1.000 · TJAL 570 · **TJCE 665** · **TJAC 106** · TJAM 8 (Bradesco).
                 * Markup byte-idêntico ao do TJSP — parser roda sem uma linha de ajuste.
                 *
                 * ⚠️ **Só 1º grau.** O `cposg` dos três NÃO passou no smoke: TJAM e TJAC devolvem
                 * `503`, TJCE devolve `404`. Declarar grau 2 aqui venderia o que não se consulta.
                 */
                // ✅ Ceará — 665 processos na relação medida. Maior acervo dos três.
                'tjce' => [
                    'url' => env('ESAJ_TJCE_URL', 'https://esaj.tjce.jus.br'),
                    'via_proxy' => true,
                    // Teto MEDIDO em 2026-09-12 (Itaú e INSS deram o mesmo número redondo). Ver o
                    // bloco do `tjsp` acima e `EsajProcessosFonteBase::tetoDaRelacao()`.
                    'teto_relacao' => ['primeiro-grau' => 3000],
                    // 431 por DOCPARTE. Aqui o acervo é a TURMA RECURSAL ("Fórum das Turmas
                    // Recursais", Recurso Inominado), não as Câmaras — a tela precisa dizer isso.
                    'cadernos' => ['segundo-grau' => 'cposg5'],
                ],
                // ✅ Acre — 106 processos na relação medida, em DOIS CNPJs distintos.
                'tjac' => [
                    'url' => env('ESAJ_TJAC_URL', 'https://esaj.tjac.jus.br'),
                    'via_proxy' => true,
                    // Só 10 no CNPJ medido — o menor dos cinco, mas é acervo real (Apelação
                    // Cível, Recurso Inominado) e responde por documento.
                    'cadernos' => ['segundo-grau' => 'cposg5'],
                ],
                // ✅ Amazonas — host fora do padrão `esaj.` (é `consultasaj.`).
                'tjam' => [
                    'url' => env('ESAJ_TJAM_URL', 'https://consultasaj.tjam.jus.br'),
                    'via_proxy' => true,
                    /*
                     * 🔴 `cposgcr`, não `cposg5` — o TJAM não tem portal SAJ6 (`/esaj/api/menus`
                     * não responde) e o 2º grau ficou no caminho do Colégio Recursal. Apesar do
                     * nome, o que volta é Apelação Cível: **1.857 processos** num CNPJ que o
                     * 1º grau deste mesmo tribunal devolve **8**.
                     *
                     * ⚠️ A desproporção é o recado: o acervo vivo do Amazonas é PROJUDI
                     * (`projudi.tjam.jus.br` em 124 de 250 permalinks do DJEN, 2026-09-02). O
                     * `cpopg` daqui é remanescente, e nossa cobertura de 1º grau no AM é fina.
                     */
                    'cadernos' => ['segundo-grau' => 'cposgcr'],
                ],
                /*
                 * ⛔ FORA, com o motivo MEDIDO em 2026-09-02 (direto e via proxy BR):
                 *  - `esaj.tjrn.jus.br` → `403` nas duas rotas (WAF na origem).
                 *  - `www3.tjsc.jus.br/cpopg` → `200` de 31 KB, com formulário, mas a busca por
                 *    documento devolve `"Bloqueio temporário do portal institucional"`. É o 200
                 *    falso de novo, e desta vez nem o TAMANHO denuncia — só o texto.
                 *  - `esaj.tjba.jus.br`, `esaj.tjpe.jus.br`, `esaj.tjro.jus.br`, `esaj.tjpb.jus.br`,
                 *    `esaj.tjmt.jus.br`, `esaj.tjmsp.jus.br` → sem rota nas duas.
                 *  - TJSE é `tjnet` (`respnumprocesso.wsp`), TJMG é `juridico/sf/*.jsp`, TJRJ é
                 *    `gedcacheweb`. **Nenhum é SAJ** — lido do permalink que o DJEN publica, que é
                 *    a resposta da origem e não chute de hostname.
                 *
                 * 🔴 A varredura que fechou a família (2026-09-02): 660 combinações de host
                 * (22 padrões × 30 tribunais, os 3 militares incluídos) mais o censo de permalinks
                 * do DJEN nos 27 estaduais. **Existem SEIS e-SAJ no Brasil** — TJSP, TJAL, TJCE,
                 * TJAC, TJAM e TJMS. Não procurar um sétimo sem uma origem nova.
                 */

                /*
                 * ✅ TJMS — o veto anterior ("`200` de 5,7 KB, página de indisponibilidade") estava
                 * com o CAMINHO errado, não com o tribunal.
                 *
                 * Aqueles 5,7 KB eram o **shell Next.js do portal SAJ6** montado em `/esaj`, que
                 * renderiza no cliente. O caminho real está no menu que o próprio portal publica
                 * em `/esaj/api/menus`: `cpopg5` e `cposg5`. Mesmos campos do motor atual.
                 *
                 * ⚠️ **1º grau exige reCAPTCHA v3** (sitekey `6Ld7VI4aAAAAAFv5gK5ePhA9j1sXMdAjV3_WX4Gg`,
                 * assinatura `api.js?render=`): `DOCPARTE` devolve os mesmos 43.838 bytes do
                 * formulário em dois CNPJs distintos. Por isso `tjms_esaj_primeiro_grau` nasce
                 * GATED em `advocacia.fontes_publicas_liberadas`.
                 *
                 * ✅ **2º grau é grátis e sem captcha**: 783 processos por DOCPARTE, classes de
                 * Câmara (Apelação Cível, Agravo de Instrumento).
                 */
                'tjms' => [
                    'url' => env('ESAJ_TJMS_URL', 'https://esaj.tjms.jus.br'),
                    'via_proxy' => true,
                    // Teto MEDIDO em 2026-09-12 (Itaú e INSS deram o mesmo número redondo). Ver o
                    // bloco do `tjsp` acima e `EsajProcessosFonteBase::tetoDaRelacao()`.
                    'teto_relacao' => ['primeiro-grau' => 500],
                    // Segundo interruptor do 1º grau — ver `TjmsEsajPrimeiroGrauFonte::pronta()`.
                    //
                    // ✅ LIGADO em 2026-09-11: o solve foi plugado (`EsajProvider::comCaptcha()`) e o
                    // smoke por DOCPARTE devolveu contador — Itaú 500, Banco do Brasil 500, Magazine
                    // Luiza 125, totais distintos por alvo. Antes disso o portal respondia o
                    // FORMULÁRIO com `200`, que o parser lê como página não reconhecida.
                    'captcha_pronto' => (bool) env('ESAJ_TJMS_1G_CAPTCHA_PRONTO', true),
                    // O reCAPTCHA v3 é gasto NOSSO (~US$ 0,001 no CapSolver, ~7 s). Declarado aqui
                    // para nascer em `provedor_custos` em vez de virar margem invisível.
                    'custo_captcha' => (float) env('ESAJ_TJMS_CUSTO_CAPTCHA', 0.01),
                    'cadernos' => [
                        'primeiro-grau' => 'cpopg5',
                        'segundo-grau' => 'cposg5',
                    ],
                ],
            ],
            'timeout' => (int) env('ESAJ_TIMEOUT', 30),
            /*
             * Teto de FICHAS abertas por varredura de documento.
             *
             * 🔴 Uma parte grande tem 1.000 processos (medido). Sem teto, uma varredura viraria mil
             * requisições a um servidor público gratuito — e é assim que se perde a porta. Acima do
             * teto a relação vem completa e o detalhamento fica truncado, marcado em
             * `fichas_truncadas`. 25 espelha a página da origem e o agrupamento da `VarreduraProcessos`.
             */
            'max_fichas' => (int) env('ESAJ_MAX_FICHAS', 25),
            /*
             * Teto de DOCUMENTOS de evento buscados por consulta ao eproc.
             *
             * 🔴 O teor sai de graça (a sessão já pagou o Turnstile), mas custa DUAS requisições
             * por documento a um servidor público. Um processo com 71 eventos pode ter dezenas —
             * e é assim que se perde a porta. Os mais recentes são os que importam num produto de
             * prazo; o resto continua com a descrição que o tribunal publicou.
             *
             * `0` desliga a busca de teor sem desligar a porta do eproc.
             */
            'max_documentos_eproc' => (int) env('ESAJ_MAX_DOCUMENTOS_EPROC', 5),
            /*
             * Consulta por CHAVE DE ACESSO do eproc — o processo inteiro, autorizado pelo cliente.
             *
             * 🔴 NASCE DESLIGADA, e o motivo é o de sempre nesta casa: o caminho de SUCESSO não
             * foi medido. O contrato da requisição está mapeado (2026-09-02: `txtNumProcesso` +
             * `txtNumChaveDocumento` em `externo_controlador.php`, mesmo Turnstile da unificada),
             * mas sem uma chave VÁLIDA em mãos ninguém viu como é a resposta boa — e chave
             * inválida devolve o FORMULÁRIO com `200`, indistinguível de campo faltando.
             *
             * ⚠️ **LIGADA EM BETA desde 2026-09-02, por decisão de produto.** O caminho de sucesso
             * segue sem medição — não temos uma chave válida em mãos, e ninguém aqui é parte em
             * processo do eproc. A saída foi entregar aos usuários que TÊM chave, rotulado como
             * beta na tela: a primeira tentativa real de um cliente é que vira o nosso smoke.
             *
             * O que torna isso seguro (e não uma cobertura vendida no escuro):
             *  - a chave é OPCIONAL e não muda nada de quem não a fornecer;
             *  - desfecho desconhecido devolve `null` e o motor cai para as portas públicas —
             *    jamais um "nada consta" falso;
             *  - `ProcessosController::salvarChaveEproc` TESTA na hora e conta a verdade ao
             *    usuário, em vez de deixar a descoberta para uma varredura silenciosa;
             *  - cada tentativa é registrada em log (`chave eproc`), que é a medição que faltava.
             *
             * Quando a primeira chave abrir uma ficha, tirar o rótulo de beta da tela e registrar
             * o layout medido no doc. Se recusar em massa, desligar aqui e voltar ao smoke.
             */
            'chave_eproc_habilitada' => (bool) env('ESAJ_CHAVE_EPROC_HABILITADA', true),
            /*
             * Teto de páginas de MOVIMENTAÇÃO no 2º grau (`cposg`), que as carrega por AJAX.
             *
             * O portal entrega 5 atos por página e só o cursor da seguinte; um recurso antigo pode
             * ter centenas. 60 páginas = 300 atos, folgado para o corpus medido (o maior recurso
             * da amostra de 2026-09-01 tinha 19) e ainda assim um teto — origem pública sem teto é
             * origem que um dia devolve 403 para todo mundo.
             */
            'max_paginas_movimentacao' => (int) env('ESAJ_MAX_PAGINAS_MOVIMENTACAO', 60),
            // Teto de páginas (de 5) da trilha SOB DEMANDA do 1º grau do TJSP quando a ficha vem de uma
            // RELAÇÃO por documento (2026-10-01). 25 fichas × N páginas prenderia o portal, exclusivo por
            // host; a relação entrega as 10 mais recentes e a consulta por número, a trilha inteira.
            // Movimento que caia fora da janela vira `possivel_lacuna` (PersistenciaProcessos).
            'max_paginas_movimentacao_relacao' => (int) env('ESAJ_MAX_PAGINAS_MOVIMENTACAO_RELACAO', 2),
            // Pausa entre requisições, em milissegundos. Educação com origem pública gratuita —
            // é o que mantém a porta aberta. ⚠️ Vale DENTRO de um processo, entre as requisições de
            // uma mesma busca: não coordena os 3 workers. Quem faz isso é o portão abaixo.
            'pausa_ms' => (int) env('ESAJ_PAUSA_MS', 350),

            /*
             * 🔴 UMA busca por vez em cada PORTAL (2026-09-14) — `EsajProvider::comPortalExclusivo`.
             *
             * O e-SAJ não tem `rate_limit_por_segundo` e isso é deliberado: cadência não resolve o
             * problema medido. Cada busca dura dezenas de segundos, então espaçar PARTIDAS deixa
             * várias em voo; o que degrada o portal é a CONCORRÊNCIA. No TJSP, do host de produção:
             * 1 busca = 29 s · 4 simultâneas = 29 · 33 · 42 · **66 s** · 8 = duas recusadas na hora.
             * Com o teto antigo de 60 s, a nossa própria concorrência derrubava a fonte.
             *
             * Lock no cache (`database`), então vale entre os 3 workers. A chave é o HOST — `cpopg`
             * e `cposg` dividem o mesmo servidor —, e é por PORTAL, não por provider: o `esaj`
             * atende 12 tribunais e um portão único faria o TJAL esperar o TJSP à toa.
             *
             * ⚠️ `espera_portal_s` é o teto da FILA, e estourá-lo NÃO é erro: a busca segue sem o
             * portão, degradando para o comportamento anterior. O job morre em 600 s
             * (`queue:work --timeout=600`) e consulta várias fontes — segurar uma delas por minutos
             * mataria o lote. 90 s cobre uma busca lenta na frente (29–50 s medidos) com folga.
             *
             * `ESAJ_PORTAL_EXCLUSIVO=false` desliga sem deploy, se algum dia atrapalhar mais do que
             * ajudar. Ver `docs/plataforma/camada-consultas/pausa-entre-consultas.md`.
             */
            'portal_exclusivo' => filter_var(env('ESAJ_PORTAL_EXCLUSIVO', true), FILTER_VALIDATE_BOOL),
            'espera_portal_s' => (int) env('ESAJ_ESPERA_PORTAL_S', 90),
        ],

        /*
         * ═══ SAJ de certidões — as duas etapas por HTTP, R$ 0,00 de origem ═══
         *
         * `sco/` do MESMO portal do `esaj` acima. Medido em 2026-09-11 do IP de produção: a
         * conferência (`realizarDownload.do`) é HTTP puro; o protocolo (`salvarCadastro.do`)
         * exige reCAPTCHA v3, conferido pelo servidor antes dos campos. Ver
         * `App\Services\Consultas\Providers\SajCertidoesProvider`.
         */
        'saj_certidoes' => [
            // TJMS entrou em 2026-09-11: mesmo produto SAJ (chave de captcha própria, modelos 91–95),
            // com o DOWNLOAD provado sem ato (pedido inexistente → recado "Pedido não encontrado").
            // 🔴 O protocolo FOI exercido — pedido 10678723, certidão 596652 ENTREGUE (ver
            // `protocolo_direto` abaixo) — e `certidao_tjms_direta` está LIBERADA desde então. Só o
            // modelo 91 (cível) tem fonte construída; 92–95 (criminal/falências/crime militar/
            // inventários) existem no portal mas nunca foram pedidos. Ver `certidoes-distribuicao-tjms.md`.
            'portais' => [
                'tjsp' => env('SAJ_CERTIDOES_TJSP_URL', 'https://esaj.tjsp.jus.br'),
                'tjms' => env('SAJ_CERTIDOES_TJMS_URL', 'https://esaj.tjms.jus.br'),
                // TJAL em 2026-09-12: mesmo `/sco`, MESMOS 32 campos de formulário e reCAPTCHA
                // v3 só no pedido (chave própria) — e SEM `_csrf` em página nenhuma, que é a
                // única diferença de protocolo. Host é `www2`, não `esaj`.
                'tjal' => env('SAJ_CERTIDOES_TJAL_URL', 'https://www2.tjal.jus.br'),
            ],
            // 🔴 Protocolar é ATO JURÍDICO em nome do consultado. LIGADO em 2026-09-11, por decisão do
            // dono do repo, depois de dois protocolos reais pelo motor com o token do CapSolver aceito:
            // TJSP 100280308 (pedido #31) e TJMS 10678723 (pedido #32, certidão 596652 ENTREGUE).
            // Vale só para PJ (`aplicavelPara` das diretas); PF segue na revenda. Desligar é uma env —
            // a conferência continua saindo por aqui, porque quem a governa é `fontes_publicas_liberadas`.
            'protocolo_direto' => (bool) env('SAJ_CERTIDOES_PROTOCOLO_DIRETO', true),
            // A ação faz parte da assinatura do token; o provider a lê do JS da página e cai
            // aqui só se a página mudar de forma.
            'acao_recaptcha' => env('SAJ_CERTIDOES_ACAO_RECAPTCHA', 'consulta'),
            // ~US$ 1 por mil tokens v3 no CapSolver: o que o ledger registra por protocolo.
            'custo_captcha' => (float) env('SAJ_CERTIDOES_CUSTO_CAPTCHA', 0.01),
            'timeout' => (int) env('SAJ_CERTIDOES_TIMEOUT', 30),
            // Educação com origem pública gratuita: um protocolo são 5 requisições.
            'pausa_ms' => (int) env('SAJ_CERTIDOES_PAUSA_MS', 300),
            'rate_limit_por_segundo' => (float) env('SAJ_CERTIDOES_RPS', 1),
        ],

        /*
         * ═══ TJRS — certidões judiciais pelo portal público, R$ 0,00 e sem captcha ═══
         *
         * `www.tjrs.jus.br/proc/alvara/`: formulário único para 12 documentos, POST direto para
         * `gera_alvara.php` e download em `alvara.php?identificador=…&t=…`. Medido em 2026-09-14
         * — nenhum captcha, login ou certificado em nenhuma das três chamadas.
         *
         * 🔴 A pesquisa é pelo NOME informado; o CNPJ só é impresso ("livre preenchimento (…) não
         * sendo submetidas a processo de validação pelo sistema", diz o próprio PDF). Ver o
         * docblock do `TjrsCertidoesProvider`.
         */
        'tjrs_certidoes' => [
            'url' => env('TJRS_CERTIDOES_URL', 'https://www.tjrs.jus.br'),
            'timeout' => (int) env('TJRS_CERTIDOES_TIMEOUT', 60),
            // Educação com origem pública gratuita: uma emissão são 3 requisições.
            'pausa_ms' => (int) env('TJRS_CERTIDOES_PAUSA_MS', 500),
        ],
        // TJDFT/NUCER — a API pública que emite a "Certidão de Nada Consta" do Distrito
        // Federal. É a `cnc-api`, não o portal: o `cnc.tjdft.jus.br` é só a SPA Quasar que fala
        // com ela. Medida em 2026-09-15 respondendo `200` a `curl` do container do app e do
        // worker, sem captcha, sem login e sem proxy.
        //
        // ⚠️ `url` é o gate de emergência desta fonte: vazia, `pronta()` vira false e as duas
        // certidões saem da venda sem deploy.
        // TJBA — Portal de Certidões (`portalcertidoes.tjba.jus.br`), API REST aberta, medida em
        // 2026-09-17. Uma requisição por certidão, R$ 0,00, sem captcha no contrato e SEM CUSTAS.
        //
        // ⚠️ `timeout` alto de propósito: a cível volta em 0,3 s no alvo pequeno, mas levou 40 s
        // num alvo com 15.423 processos. Abaixo disso a fonte desiste de alvo grande e devolve
        // INDISPONÍVEL sem necessidade — e o gateway da origem já corta em ~120 s sozinho.
        //
        // ⚠️ `url` é o gate de emergência: vazia, `pronta()` vira false e as quatro certidões
        // saem da venda sem deploy.
        'tjba_pje' => [
            'habilitado' => (bool) env('TJBA_PJE_HABILITADO', false),
            // Gate da descoberta por CPF/CNPJ no PJe do TJBA.
            'busca_partes_habilitada' => (bool) env('TJBA_PJE_BUSCA_PARTES', true),
            // US$ 0,0074 por Tencent no 2Captcha (getstats, 2026-10-05) ≈ R$ 0,04.
            'custo_captcha' => (float) env('TJBA_PJE_CUSTO_CAPTCHA', 0.04),
            'max_fichas' => (int) env('TJBA_PJE_MAX_FICHAS', 3),
            // Teto de captchas do legado e das buscas por períodos já comprados.
            'max_buscas_particao' => (int) env('TJBA_PJE_MAX_BUSCAS', 40),
            // Captchas pedidos juntos por nível da partição (o tempo cresce com a profundidade).
            'buscas_paralelas' => (int) env('TJBA_PJE_BUSCAS_PARALELAS', 8),
            // Cabe no job: base 600 s + 300 s de `orcamento_job.extra_por_fonte`.
            'tempo_max_s' => (int) env('TJBA_PJE_TEMPO_MAX_S', 700),
            'max_conferencias_ficha' => (int) env('TJBA_PJE_MAX_CONFERENCIAS', 300),
            'pausa_retentativa_ms' => 5000,
        ],
        // Contrato medido: docs/provedores/tjto/certidoes.md; nunca herda gate processual.
        'tjto_certidoes' => [
            // 23/11/2026: o emissor (`acao=cj_online`) passou a exigir login gov.br. Ligado, cada
            // página vem pela aba logada do `tjto-atendente.mjs` (ação PAGINA); o PDF, por HTTP direto.
            // Ligado por padrão desde 15/12/2026: cível PF de 1º grau emitida e conferida por este
            // caminho, e o PDF não imprime o titular da sessão. A venda segue fechada à parte.
            'via_sessao' => (bool) env('TJTO_CERTIDOES_VIA_SESSAO', true),
            // Empresa fechada desde 15/12/2026 (Felipe): o PDF diz que PJ paga despesas e o CNPJ da casa foi
            // ao requerimento manual. Em outubro outra PJ saiu automática, então a regra não é conhecida.
            // Fixo aqui, e não no `.env`, até uma emissão PJ conferida.
            'capacidades' => [
                1 => [
                    'civel' => [
                        'PF' => (bool) env('TJTO_CERTIDOES_CIVEL_1G_PF_HABILITADO', false),
                        'PJ' => false,
                    ],
                    'criminal' => [
                        'PF' => (bool) env('TJTO_CERTIDOES_CRIMINAL_1G_PF_HABILITADO', false),
                        'PJ' => false,
                    ],
                    'falencia' => [
                        'PF' => (bool) env('TJTO_CERTIDOES_FALENCIA_1G_PF_HABILITADO', false),
                        'PJ' => false,
                    ],
                    'execucao_fiscal' => [
                        'PF' => (bool) env('TJTO_CERTIDOES_EXECUCAO_FISCAL_1G_PF_HABILITADO', false),
                        'PJ' => false,
                    ],
                    'geral' => [
                        'PF' => (bool) env('TJTO_CERTIDOES_GERAL_1G_PF_HABILITADO', false),
                        'PJ' => false,
                    ],
                    'tutela_curatela' => [
                        'PF' => (bool) env('TJTO_CERTIDOES_TUTELA_CURATELA_1G_PF_HABILITADO', false),
                        'PJ' => false,
                    ],
                ],
                2 => [
                    'civel' => [
                        'PF' => (bool) env('TJTO_CERTIDOES_CIVEL_2G_PF_HABILITADO', false),
                        'PJ' => false,
                    ],
                    'criminal' => [
                        'PF' => (bool) env('TJTO_CERTIDOES_CRIMINAL_2G_PF_HABILITADO', false),
                        'PJ' => false,
                    ],
                    'geral' => [
                        'PF' => (bool) env('TJTO_CERTIDOES_GERAL_2G_PF_HABILITADO', false),
                        'PJ' => false,
                    ],
                ],
            ],
        ],
        'tjto_sproc' => [
            'habilitado' => (bool) env('TJTO_SPROC_HABILITADO', false),
            'tempo_max_s' => 240,
        ],
        'tjba_saj' => [
            // Consulta histórica.
            'habilitado' => (bool) env('TJBA_SAJ_HABILITADO', false),
            'url' => env('TJBA_SAJ_API_URL', 'https://consultaprocessualapi.tjba.jus.br/api/processos'),
            'timeout' => 45,
            'max_bytes' => 5000000,
            'max_processos' => 2000,
            'max_fichas' => 10,
        ],
        'tjba_projudi' => [
            'habilitado' => (bool) env('TJBA_PROJUDI_HABILITADO', false),
            'localizar_ficha_api' => (bool) env('TJBA_PROJUDI_LOCALIZAR_FICHA_API', false),
            'documentos_html' => (bool) env('TJBA_PROJUDI_DOCUMENTOS_HTML', false),
            'max_documentos' => (int) env('TJBA_PROJUDI_MAX_DOCUMENTOS', 20),
            'custo_captcha' => (float) env('TJBA_PROJUDI_CUSTO_CAPTCHA', 0.04),
            'max_fichas' => (int) env('TJBA_PROJUDI_MAX_FICHAS', 3),
            // 🔴 MEDIDO em 07/11/2026, 2 de 2: a relação pública pagina de 28 em 28 e o provider
            // percorre TODAS as páginas com UM captcha só. EMBASA (`13504675000110`) = 12.478
            // processos ativos em 446 páginas, ~625 s; Bradesco (`60746948000112`) = 17.239 em 616
            // páginas, ~708 s — os DOIS acima dos 600 s de job que esta fonte tinha.
            // Cabe no job: base 600 s + 300 s de `orcamento_job.extra_por_fonte`.
            // Estourado, o provider PARA e declara o recorte, em vez de o job morrer com o captcha
            // pago e nada entregue (`TjbaProjudiProvider::tempoEsgotado`).
            'tempo_max_s' => (int) env('TJBA_PROJUDI_TEMPO_MAX_S', 700),
        ],
        // Projudi de Roraima (14/11/2026): API REST `consilium-api` com captcha Tencent no 2Captcha. O
        // ticket vale ~50 chamadas; CPF/CNPJ acima de um teto pequeno é recusado e o provider desce
        // raiz → comarca → vara. Medições: docs/provedores/tjrr/smokes.md.
        'tjrr_projudi' => [
            'habilitado' => (bool) env('TJRR_PROJUDI_HABILITADO', true),
            'custo_captcha' => (float) env('TJRR_PROJUDI_CUSTO_CAPTCHA', 0.04),
            'max_captchas' => (int) env('TJRR_PROJUDI_MAX_CAPTCHAS', 6),
            'max_buscas' => (int) env('TJRR_PROJUDI_MAX_BUSCAS', 300),
            'max_fichas' => (int) env('TJRR_PROJUDI_MAX_FICHAS', 3),
            'tempo_max_s' => (int) env('TJRR_PROJUDI_TEMPO_MAX_S', 240),
            'pausa_ms' => (int) env('TJRR_PROJUDI_PAUSA_MS', 300),
            'timeout' => 45,
        ],
        // TJPA — Consulta Unificada de Processos pelo nó `rpa-tjpa` (Chrome honesto + saída
        // residencial rotativa). R$ 0 de origem; o custo é a banda do proxy por passagem. O F5
        // Shape clampa IP, então uma busca por IP e o nó faz retry até um 200. docs/provedores/tjpa.
        'tjpa_processos' => [
            'habilitado' => (bool) env('TJPA_PROCESSOS_HABILITADO', true),
            'custo_passagem' => (float) env('TJPA_PROCESSOS_CUSTO_PASSAGEM', 0.02),
        ],
        // PDPJ/CNJ (18/11/2026): processos por CPF/CNPJ filtrados por tribunal, pela sessão gov.br do
        // Chrome `govbr-recuperacao` (atendente `docker/rpa/ferramentas/pdpj-atendente.mjs`). R$ 0.
        // `jtr` = código do tribunal na base do PDPJ (lido do bundle do portal em 16/11/2026).
        'pdpj' => [
            'habilitado' => (bool) env('PDPJ_PROCESSOS_HABILITADO', true),
            // Uma por sessão gov.br na fila (19/11/2026): principal (:90) e reserva (:97).
            'status_arquivos' => ['status.json', 'status-reserva.json'],
            'tribunais' => [
                'tjes' => ['jtr' => '808'],
                'tjpi' => ['jtr' => '818'],
                'tjrs' => ['jtr' => '821'],
                'tjam' => ['jtr' => '804'],
                'tjpr' => ['jtr' => '816'],
                'stj' => ['jtr' => '300'],
                // 21/11/2026: TSE (J=6) e TJMs (J=9), JTR = J + TR medido no PDPJ.
                'tse' => ['jtr' => '600'],
                'tjmsp' => ['jtr' => '926'],
                'tjmmg' => ['jtr' => '913'],
                'tjmrs' => ['jtr' => '921'],
                // Reservas (18/11/2026): só onde falta fonte própria. JTR = J + TR.
                'tjac' => ['jtr' => '801'],
                'tjal' => ['jtr' => '802'],
                'tjap' => ['jtr' => '803'],
                'tjba' => ['jtr' => '805'],
                'tjce' => ['jtr' => '806'],
                'tjdft' => ['jtr' => '807'],
                'tjgo' => ['jtr' => '809'],
                'tjma' => ['jtr' => '810'],
                'tjmt' => ['jtr' => '811'],
                'tjms' => ['jtr' => '812'],
                'tjmg' => ['jtr' => '813'],
                'tjpa' => ['jtr' => '814'],
                'tjpb' => ['jtr' => '815'],
                'tjpe' => ['jtr' => '817'],
                'tjrj' => ['jtr' => '819'],
                'tjrn' => ['jtr' => '820'],
                'tjro' => ['jtr' => '822'],
                'tjrr' => ['jtr' => '823'],
                'tjsc' => ['jtr' => '824'],
                'tjse' => ['jtr' => '825'],
                'tjsp' => ['jtr' => '826'],
                'tjto' => ['jtr' => '827'],
                'trf1' => ['jtr' => '401'],
                'trf2' => ['jtr' => '402'],
                'trf3' => ['jtr' => '403'],
                'trf4' => ['jtr' => '404'],
                'trf5' => ['jtr' => '405'],
                'trf6' => ['jtr' => '406'],
            ],
            // CNPJ provado; CPF em laço fechado 15/15 em 18/11/2026 (3 por tribunal: CPF de parte PF
            // lido no índice → busca pelo CPF devolve o mesmo processo). docs/provedores/cnj/smokes.md.
            'pessoas' => ['PJ', 'PF'],
            'pagina_maxima' => (int) env('PDPJ_PAGINA_MAXIMA', 20),
            'batimento_max_s' => 300,
            'espera_s' => 60,
            // `pdpj:vigiar-recusa` (24/11/2026): avisa os admins quando esta fração dos pedidos da
            // janela falhou. Simulado em 20–24/11: acusaria 8 das 12 horas com uso, e não 23/11 14h e 16h.
            'vigia' => ['minutos' => 60, 'minimo' => 10, 'taxa' => 0.5, 'silencio_horas' => 6],
        ],
        'tjba_certidoes' => [
            'carteira_cnpj_habilitada' => (bool) env('TJBA_CARTEIRA_CNPJ_HABILITADA', false),
            'url' => env('TJBA_CERTIDOES_URL', 'https://portalcertidoesws.tjba.jus.br'),
            'timeout' => (int) env('TJBA_CERTIDOES_TIMEOUT', 120),
            // O PDF OFICIAL, pelo robô (`/tjba/documento`). Medido em 2026-09-18: 5–7 s numa
            // certidão comum, 18 s na positiva de 5.326 processos. Até `documento_prazo_s` ele sai
            // JUNTO do veredito; passou disso, vai para o `BaixarDocumentoTjbaJob` e o card mostra
            // o botão "a caminho". `0` desliga o caminho junto (tudo vai pelo job).
            'documento_prazo_s' => (int) env('TJBA_DOCUMENTO_PRAZO_S', 20),
            'documento_prazo_job_s' => (int) env('TJBA_DOCUMENTO_PRAZO_JOB_S', 200),
            // Acima disto nem o portal monta a tela: a cível da COELBA (18.880 processos) não
            // renderizou em 2 min, e o contêiner do robô bateu 831 MB de 1 GB tentando. 5.326 é o
            // maior PROVADO; 6.000 dá folga sem entrar no território que travou.
            'documento_limite_processos' => (int) env('TJBA_DOCUMENTO_LIMITE_PROCESSOS', 6000),
        ],

        'tjdft_certidoes' => [
            'url' => env('TJDFT_CERTIDOES_URL', 'https://cnc-api.tjdft.jus.br'),
            'timeout' => (int) env('TJDFT_CERTIDOES_TIMEOUT', 60),
            // São 3 requisições por emissão (identificar, pedir, baixar). A origem é gratuita e
            // não declara limite; a pausa é educação com serviço público, como no TJRS.
            'pausa_ms' => (int) env('TJDFT_CERTIDOES_PAUSA_MS', 400),
            // Teto para resolver o ALTCHA do passo 1 (prova de trabalho, 22/12/2026). O desafio vale
            // 5 min; o provider para antes da validade, e o que passar vira retry.
            'captcha_segundos' => (int) env('TJDFT_CERTIDOES_CAPTCHA_SEGUNDOS', 200),
        ],

        // STJ — certidão de distribuição pelo formulário público (caminho direto da `certidao_stj`).
        // GET + POST, PDF no corpo da resposta, sem captcha nem login (medido 2026-09-28).
        // Ver docs/plataforma/camada-consultas/stj-certidao-direta.md.
        // MPT — certidão negativa de feitos no site de cada PRT (caminho direto da `certidao_mpt`).
        // GET + reCAPTCHA v2 comprado + POST; a certidão volta em HTML e vira PDF pelo dompdf.
        // Ver docs/plataforma/camada-consultas/mpt-certidao-direta.md.
        'mpt_certidoes' => [
            // O captcha sozinho leva 5–45 s; o teto aqui é das chamadas HTTP à PRT.
            'timeout' => (int) env('MPT_CERTIDOES_TIMEOUT', 60),
        ],

        // CEAT do acervo ELETRÔNICO no app de certidões do PJe (caminho direto da `ceat_trt_digital`).
        // POST captcha → solução comprada → emissão → conteúdo em HTML, que vira PDF pelo dompdf.
        // Ver docs/plataforma/camada-consultas/ceat-trt-direta.md.
        'pje_certidoes' => [
            // Emissão de alvo grande é LENTA: raiz do Banco do Brasil = 29 s no TRT15 e 110 s no TRT1
            // (7.932 processos, pelo residencial). O teto é por chamada HTTP; o job tem 600 s.
            'timeout' => (int) env('PJE_CERTIDOES_TIMEOUT', 150),
            'custo_captcha' => (float) env('PJE_CERTIDOES_CUSTO_CAPTCHA', 0.015),
            // Censo de 2026-09-28 (`curl -4` — 🔴 o host sai por IPv6 onde há AAAA, os containers
            // não; o 1º censo, feito do host, mascarou 5 TRTs). O tipo de captcha (imagem, reCAPTCHA)
            // o provider lê do `/propriedades` a cada emissão; aqui só quem atende e por onde.
            'trts' => array_values(array_filter(array_map('intval', explode(',', (string) env(
                'PJE_CERTIDOES_TRTS',
                '1,2,3,4,5,6,7,8,9,10,11,12,13,14,15,16,17,18,19,20,21,22,23,24',
            ))))),
            // Os que barram o IPv4 da VPS (403/405) e respondem pelo residencial — egresso declarado
            // por tribunal em `App\Support\Egresso\Catalogo` (ponto `trt{n}_pje_certidoes`). Sem o
            // residencial ligado, o ponto RECUSA e a vendida segue: nunca sair direto para levar 403.
            // 15 desde 24/11/2026: `GET /propriedades` deu 403 pela VPS e 200 pelo residencial (lote 1170).
            'trts_residencial' => array_values(array_filter(array_map('intval', explode(',', (string) env(
                'PJE_CERTIDOES_TRTS_RESIDENCIAL',
                '1,2,4,5,7,12,13,14,15,17,19,21,22',
            ))))),
            // TRTs cuja CEAT OFICIAL (a `ceat_trt`, "física") é o próprio app do PJe — a revenda já
            // entregava ele (4, 6, 10, 12, 17, 23 medidos nas respostas reais; 9, 13, 14, 16, 19 pela
            // página oficial do tribunal) — ou cujo acervo É todo PJe (24: selo "100% PJe" no portal;
            // a certidão própria dele pesquisa o mesmo acervo). 20: a página oficial de certidões do
            // TRT20 só leva ao app do PJe (2026-09-28). Os de sistema próprio com físico ficam fora.
            'trts_ceat_oficial' => array_values(array_filter(array_map('intval', explode(',', (string) env(
                'PJE_CERTIDOES_TRTS_CEAT_OFICIAL',
                '4,6,9,10,12,13,14,16,17,19,20,23,24',
            ))))),
        ],

        // CEAT pelo sistema LEGADO "feitosTrabalhistas" (JSF), o que alcança o acervo FÍSICO. Um portal
        // por TRT, com o captcha e o acervo que a certidão declara (medido em 2026-09-28).
        // Ver docs/plataforma/camada-consultas/ceat-trt-direta.md.
        'ceat_legado' => [
            'timeout' => (int) env('CEAT_LEGADO_TIMEOUT', 150),
            'custo_captcha_imagem' => 0.015,
            'custo_captcha_recaptcha' => 0.02,
            'portais' => [
                // Só o físico (SAPWeb) — "válido somente se acompanhada da referente às em meio
                // eletrônico". reCAPTCHA Enterprise caixa visível: token pelo residencial.
                1 => ['base' => 'https://ceat.trt1.jus.br', 'captcha' => 'recaptcha_enterprise', 'acervo' => 'fisico'],
                // Físico (SIAP1/SIAP2) + PJe numa certidão só. Captcha de imagem, 5 caracteres.
                3 => ['base' => 'https://certidao.trt3.jus.br', 'captcha' => 'imagem', 'acervo' => 'fisico_eletronico'],
            ],
            // Portais cujo captcha só passa pelo residencial (score do reCAPTCHA Enterprise).
            'trts_residencial' => [1],
            // Portais LIGADOS (os demais saem da rota e a física volta à revenda). TRT1 fora desde
            // 2026-10-01: o reCAPTCHA Enterprise foi recusado 4 de 4 ("Não foi possível confirmar
            // que a consulta é legítima"). Religar: CEAT_LEGADO_TRTS=1,3.
            'ativos' => array_values(array_filter(array_map('intval', explode(',', (string) env('CEAT_LEGADO_TRTS', '3'))))),
        ],

        // CEAT do acervo FÍSICO do TRT2 no sistema próprio do tribunal (sem captcha, IPv4 direto).
        // Medido em 2026-09-28. Ver docs/plataforma/camada-consultas/ceat-trt-direta.md.
        'ceat_trt2_fisico' => [
            'ativo' => (bool) env('CEAT_TRT2_FISICO_ATIVO', true),
            'base' => env('CEAT_TRT2_FISICO_URL', 'https://aplicacoes10.trt2.jus.br'),
            'timeout' => (int) env('CEAT_TRT2_FISICO_TIMEOUT', 120),
        ],

        // CEAT do TRT15 no sistema próprio (físico + eletrônico), captcha de CONTA em imagem. Barra o
        // IPv4 da VPS — sai pelo residencial (`trt15_ceat_fisico`). Medido em 2026-09-28.
        'ceat_trt15' => [
            'ativo' => (bool) env('CEAT_TRT15_ATIVO', true),
            'base' => env('CEAT_TRT15_URL', 'https://ceat.trt15.jus.br'),
            'timeout' => (int) env('CEAT_TRT15_TIMEOUT', 150),
            'custo_captcha' => 0.015,
        ],

        // CEAT do TRT21 (físico SAP1/SAP2 + PJe) — atrás do AWS WAF: token pelo CapSolver na mesma
        // sessão residencial (`trt21_ceat`), depois UM GET devolve o PDF. Medido em 2026-09-28.
        'ceat_trt21' => [
            'ativo' => (bool) env('CEAT_TRT21_ATIVO', true),
            'base' => env('CEAT_TRT21_URL', 'https://apps.trt21.jus.br/certidao-web'),
            'timeout' => (int) env('CEAT_TRT21_TIMEOUT', 150),
            'custo_waf' => 0.012,
        ],

        // CEAT "física" pelo nó `rpa-ceat` (Chrome honesto): TRT5 (AWS WAF com captcha visual →
        // 2Captcha `AmazonTask`), TRT11 (AWS WAF + reCAPTCHA v2), TRT18 (captcha numérico; exige o
        // requerente = dono da conta) e TRT7 (API sem captcha, no nó só pelo `pdftotext`). Medido em
        // 2026-09-29. Tirar um TRT da lista devolve ele à revenda — sem deploy. TRT11 fica FORA: a
        // negativa sai (pelo ISP), mas toda pesquisa com processo estoura o `504` de 60 s da borda e
        // a origem não guarda a certidão — positiva não sai por caminho nenhum. TRT5 também FORA desde
        // 2026-09-29 manhã: o voucher da AWS passou a abrir 1 em 5–7 (era 1 em 2), ~8 min por
        // certidão, acima do prazo da consulta — a revenda dele segue. Religar: `CEAT_RPA_TRTS=5,7,18`.
        'ceat_rpa' => [
            'trts' => array_values(array_filter(array_map('intval', explode(',', (string) env('CEAT_RPA_TRTS', '7,18'))))),
            'custo_voucher_aws' => 0.008,  // 2Captcha AmazonTask, ~US$ 1,45/mil
            'custo_recaptcha' => 0.015,
            'custo_captcha_imagem' => 0.004,
        ],

        'stj_certidoes' => [
            'url' => env('STJ_CERTIDOES_URL', 'https://processo.stj.jus.br'),
            'timeout' => (int) env('STJ_CERTIDOES_TIMEOUT', 60),
            'pausa_ms' => (int) env('STJ_CERTIDOES_PAUSA_MS', 400),
        ],

        // TJRJ/CJE — a Certidão Judicial Eletrônica da Corregedoria Geral da Justiça do RJ, por
        // robô nosso. Origem GRATUITA (determinação do CNJ) e sem cadastro; o que custa é o token
        // do hCaptcha do envio, que é dinheiro NOSSO e não entra no ledger do cliente.
        //
        // Substitui a revenda `tribunal/tjrj/pedido-cert`, fora do ar desde 2026-08-01 e remedida
        // em 2026-09-14 (`605`, `billable:false`, nada protocolado).
        //
        // ⚠️ `url` é o gate de emergência: vazia, `pronta()` vira false e as duas certidões saem da
        // venda sem deploy.
        // Certidões do EPROC — `certidoes.tjsp.jus.br`, o OUTRO sistema do TJSP (o SAJ é o
        // `saj_certidoes` acima). Medido em 2026-09-18: a etapa 2 é `GET /certidao/download` e
        // entrega `application/pdf` a quem tem número do pedido + documento do titular, SEM login
        // e sem captcha efetivo — inclusive para os pedidos que a REVENDA protocolou.
        //
        // 🔴 O PROTOCOLO (etapa 1) NÃO está aqui: ele exige conta GOV.BR prata/ouro por pedido, e
        // é frente própria (`docs/verticais/advocacia/certidoes-govbr-eproc.md`). Enquanto ela não
        // existir, quem protocola é a fonte vendida e este provider só confere.
        'eproc_certidoes' => [
            'portais' => [
                'tjsp' => env('EPROC_CERTIDOES_TJSP_URL', 'https://certidoes.tjsp.jus.br'),
                // TJMS (23/11/2026): cível, falências e inventários, que o SAJ retirou. Provado em PJ e PF.
                'tjms' => env('EPROC_CERTIDOES_TJMS_URL', 'https://certidoes.tjms.jus.br'),
                'tjsc' => 'https://certidoes.tjsc.jus.br',
            ],
            // Contrato de download ainda sem medição. Só usar o fluxo comum após conferir as duas rotas.
            'download_tjsc' => null,
            'timeout' => (int) env('EPROC_CERTIDOES_TIMEOUT', 45),
            'pausa_ms' => (int) env('EPROC_CERTIDOES_PAUSA_MS', 400),
            // O campo do Turnstile precisa EXISTIR no download; o portal não o valida ali (quem
            // confere é um AJAX que só governa o submit no navegador). Vira env para que uma
            // mudança da origem se responda sem deploy — ver o docblock do provider.
            'turnstile_token' => (string) env('EPROC_CERTIDOES_TURNSTILE_TOKEN', 'nao-verificado'),
            // 🔴 PROTOCOLO direto (etapa 1) — ato jurídico em nome do consultado, pela conta gov.br
            // do dono. Contrato medido no envio real #7 (2026-09-29, pedido 2678909). Mesmo ligado,
            // só vale com a sessão gov.br viva (`SessaoEprocGovbr`); desligar devolve o pedido à
            // revenda sem deploy. Ver `docs/verticais/advocacia/certidoes-govbr-eproc.md` §4.2.3.
            'protocolo_direto' => (bool) env('EPROC_CERTIDOES_PROTOCOLO_DIRETO', false),
            // Teto de pedidos por dia (São Paulo) ao portal, tela e API somadas. Todo pedido sai pela
            // conta gov.br da casa, com o nome do dono no PDF: 50 no TJMS por decisão do Felipe em
            // 24/11/2026. Zero desliga. Atingido, a venda é recusada antes do débito.
            'teto_diario' => [
                'tjms' => (int) env('EPROC_CERTIDOES_TJMS_TETO_DIARIO', 50),
            ],
        ],

        'tjrj_certidoes' => [
            'url' => env('TJRJ_CERTIDOES_URL', 'https://www3.tjrj.jus.br/CJE'),
            'timeout' => (int) env('TJRJ_CERTIDOES_TIMEOUT', 45),
            // São 6 telas por requerimento, e a origem é serviço público gratuito: a pausa é
            // educação com ela, como no TJRS e no TJDFT.
            'pausa_ms' => (int) env('TJRJ_CERTIDOES_PAUSA_MS', 400),
            // O que UM token de hCaptcha custa no 2Captcha (~US$ 0,003). Vai para `provedor_custos`
            // como custo de origem — é gasto real nosso, ainda que a certidão seja gratuita.
            'custo_captcha' => (float) env('TJRJ_CERTIDOES_CUSTO_CAPTCHA', 0.03),
            // Teto de espera do hCaptcha, acima dos 180 s padrão do 2Captcha: medido em 2026-09-17,
            // este sitekey resolve entre 68 s e mais de 3 min, e o estouro derrubava 2 de 3 pedidos.
            // Falhar aqui não cobra nada — o caro é o cliente ter de repetir a compra.
            'espera_captcha_s' => (int) env('TJRJ_CERTIDOES_ESPERA_CAPTCHA_S', 420),
            // 🔴 Liga o proxy BR para o navegador E para o captcha, juntos — token de hCaptcha
            // nasce amarrado ao IP. Desligado porque a produção já sai de São Paulo e o CJE
            // responde a ela em 0,1 s (medido 2026-09-17); existe para o dia em que não responder.
            'via_proxy' => (bool) env('TJRJ_CERTIDOES_VIA_PROXY', false),
        ],

        // Consulta PÚBLICA do Projudi (TJPR) por CPF/CNPJ — DESCOBRE processos, ao contrário do
        // SCMPP (CNJ-only). reCAPTCHA Enterprise por SCORE: só passa pela saída residencial
        // (medido 2026-09-21, docs/provedores/tjpr/scmpp-smokes.md). Provider: ProjudiPublicoProvider.
        'projudi' => [
            'timeout' => (int) env('PROJUDI_TIMEOUT', 60),
            'user_agent' => env('PROJUDI_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36'),
            // Um token de reCAPTCHA Enterprise por consulta (via residencial). Único custo da família.
            'custo_captcha' => (float) env('PROJUDI_CUSTO_CAPTCHA', 0.03),
            // Sessão da busca guardada para as páginas 2..N (POST do `#navigator`, sem captcha).
            // Vencida, a página cai na busca completa — nunca em falha.
            'sessao_ttl_min' => (int) env('PROJUDI_SESSAO_TTL_MIN', 15),
            // Lidos da página em runtime; ficam aqui só de fallback.
            'sitekey' => env('PROJUDI_SITEKEY', '6Lel5ngsAAAAAGd7_7JAws7FlFzamPK7-2kS8b8V'),
            'acao_recaptcha' => env('PROJUDI_ACAO_RECAPTCHA', 'actre_consulta_publica'),
            'portais' => [
                'tjpr' => [
                    'primeiro-grau' => [
                        'habilitado' => (bool) env('PROJUDI_TJPR_1G_HABILITADO', false),
                        'url' => env('PROJUDI_TJPR_URL', 'https://consulta.tjpr.jus.br'),
                        'opcao' => '1',
                    ],
                    'segundo-grau' => [
                        'habilitado' => (bool) env('PROJUDI_TJPR_2G_HABILITADO', false),
                        'url' => env('PROJUDI_TJPR_URL', 'https://consulta.tjpr.jus.br'),
                        'opcao' => '2',
                    ],
                ],
            ],
        ],

        // Consulta PÚBLICA do Projudi (TJGO) por CPF/CNPJ — "Pública processual", sem login.
        // Projudi "de fábrica" (não o fork SCMPP do TJPR): outro form, outro captcha (Turnstile,
        // não reCAPTCHA Enterprise), e a busca é ÚNICA para 1º e 2º grau — sem marcador de
        // instância por linha. Medido em 2026-09-22 (residencial): sitekey e fluxo funcionaram
        // de primeira. Provider: ProjudiTjgoProvider. Ver docs/provedores/tjgo/projudi.md.
        /*
         * TRF4 — Consulta Processual Unificada (`consulta.trf4.jus.br`), medida em 2026-10-01
         * (docs/provedores/trf4/consulta.md). O eproc da 4ª Região não busca por parte; este
         * portal busca por CPF/CNPJ, OAB e número, por origem (TRF, PR, RS, SC). Turnstile resolvido
         * sem proxy foi aceito do nosso IP; as fichas da mesma sessão abrem sem token novo.
         * Desde 21/12/2026 os pedidos saem pela ISP BR (`proxy_isp`, ponto `trf4_consulta`).
         */
        /*
         * Índice da Lista de Distribuição pública do eproc do TJSP (2026-10-02): a lista do dia traz todo
         * processo distribuído com as partes por nome. A busca por CPF/CNPJ existe na consulta avançada
         * pública (medida em 01/12/2026, docs/provedores/tjsp/smokes.md); este índice segue para o nome.
         * Um Turnstile por grau por dia, pela saída residencial (~10 MB no 1º grau).
         * docs/produtos/monitoramento-processos/eproc-distribuicao-tjsp.md
         */
        'eproc_distribuicao' => [
            'habilitado' => (bool) env('EPROC_DISTRIBUICAO_TJSP_HABILITADO', false),
            'timeout' => (int) env('EPROC_DISTRIBUICAO_TIMEOUT', 240),
        ],

        /*
         * eproc do TJSP por CPF/CNPJ pela consulta avançada PÚBLICA (`tjsp@consulta_publica_eproc`),
         * medida em 01/12/2026 (docs/provedores/tjsp/smokes.md). Um host por grau, cada um com o seu
         * Turnstile, que vale para os órgãos dele; teto de 1.000 linhas por órgão, sem paginação.
         */
        'tjsp_eproc' => [
            'habilitado' => (bool) env('TJSP_EPROC_PUBLICO_HABILITADO', true),
            'hosts' => [
                1 => env('TJSP_EPROC_PUBLICO_1G_URL', 'https://eproc-consulta.tjsp.jus.br/consulta_1g'),
                2 => env('TJSP_EPROC_PUBLICO_2G_URL', 'https://eproc2g-consulta.tjsp.jus.br/eproc'),
            ],
            'custo_captcha' => (float) env('TJSP_EPROC_PUBLICO_CUSTO', 0.01),
            // O corte de 1.000 vem ANTES de um filtro da origem, então a parte grande volta com menos:
            // medido em 01/12/2026, Banco do Brasil 822 no SP (o nosso índice tem 48.777 dele desde
            // jul/2025), Itaú 959, Nubank 987, INSS 995. A partir de 800 a relação é dada como cortada.
            'limite_corte' => 800,
            'timeout' => (int) env('TJSP_EPROC_PUBLICO_TIMEOUT', 90),
            'pausa_ms' => 300,
        ],

        'trf4_consulta' => [
            'habilitado' => (bool) env('TRF4_CONSULTA_HABILITADO', false),
            'url' => env('TRF4_CONSULTA_URL', 'https://consulta.trf4.jus.br/trf4'),
            // Desde 21/12/2026 o IP da VPS leva `500` vazio; pela ISP BR responde. Desligado = direto.
            'proxy_isp' => (bool) env('TRF4_CONSULTA_PROXY_ISP', true),
            'timeout' => (int) env('TRF4_CONSULTA_TIMEOUT', 40),
            // A relação vem numa página só e pode ser enorme (Caixa no RS: 8.391 processos, 3,1 MB, 63 s).
            'timeout_relacao' => (int) env('TRF4_CONSULTA_TIMEOUT_RELACAO', 150),
            'custo_captcha' => (float) env('TRF4_CONSULTA_CUSTO_CAPTCHA', 0.01),
            // Fichas abertas por seção na busca por parte (sem token: mesma sessão).
            'max_fichas' => (int) env('TRF4_CONSULTA_MAX_FICHAS', 25),
            // Processos guardados por consulta (a origem não corta; gravar 8.391 estoura o job).
            'max_processos' => (int) env('TRF4_CONSULTA_MAX_PROCESSOS', 2000),
            // Páginas extras de eventos (10 por página): ficha da relação × busca por número.
            'paginas_eventos_relacao' => (int) env('TRF4_CONSULTA_PAGINAS_EVENTOS_RELACAO', 2),
            'paginas_eventos' => (int) env('TRF4_CONSULTA_PAGINAS_EVENTOS', 30),
            'pausa_ms' => (int) env('TRF4_CONSULTA_PAUSA_MS', 300),
        ],

        /*
         * TJMT pela Consulta Processual unificada (PJe 1º/2º, Apolo, Projudi) — 2026-10-15. API
         * pública JSON, sem login e sem captcha. `Take` ≤ 60 e ~10 mil itens por busca: 166 páginas.
         * Contrato: docs/provedores/tjmt/consulta-processual.md.
         */
        'tjmt_consulta' => [
            'habilitado' => (bool) env('TJMT_CONSULTA_HABILITADO', true),
            'url' => env('TJMT_CONSULTA_URL', 'https://hellsgate.tjmt.jus.br/consultaprocessual'),
            'origem' => env('TJMT_CONSULTA_ORIGEM', 'https://consultaprocessual.tjmt.jus.br'),
            'timeout' => (int) env('TJMT_CONSULTA_TIMEOUT', 30),
            // Fichas (detalhe) abertas por página da relação, ~0,3 s cada (medido 2026-10-15).
            'max_fichas' => (int) env('TJMT_CONSULTA_MAX_FICHAS', 60),
            // Skip + Take ≤ ~10.000 na origem: 166 × 60 = 9.960 (Skip 9941 já volta vazio).
            'paginas_maximas' => (int) env('TJMT_CONSULTA_PAGINAS_MAXIMAS', 166),
            // Consulta de um grau (01/12/2026): a origem não filtra grau, então cada página do grau lê
            // esta janela de páginas de 60 e fica com os itens dele. 10 × 60 = 600 itens, ~4 s de relação:
            // no CNPJ do BB as 8 primeiras páginas da origem são só do 2º grau (medido em 02/12/2026), e
            // uma janela de 5 entregaria a página 1 do 1º grau vazia.
            'janela_por_grau' => (int) env('TJMT_CONSULTA_JANELA_POR_GRAU', 10),
            'pausa_ms' => (int) env('TJMT_CONSULTA_PAUSA_MS', 100),
            // Ligada em 2026-10-15 após a prova com a OAB 20607/MT (três grafias, um advogado só,
            // nenhuma outra UF). Desligar sem deploy: TJMT_CONSULTA_BUSCA_POR_OAB=false.
            'busca_por_oab' => (bool) env('TJMT_CONSULTA_BUSCA_POR_OAB', true),
        ],

        /*
         * TRF1 pela API JSON da consulta pública do PJe 2.x (1º e 2º grau), sem captcha — desde
         * 13/11/2026; o PJe 1.x (`listView.seam`) saiu do ar em 01/11. Teto de 300 por busca, mesmo
         * com `size=300`: a busca por CPF/CNPJ divide o período de autuação (orçamento de buscas e
         * tempo abaixo). Só IPv4. Contrato: docs/provedores/trf1/README.md (seção de 13/11/2026).
         */
        'trf1_pje' => [
            'habilitado' => (bool) env('TRF1_PJE_HABILITADO', true),
            'url_primeiro_grau' => env('TRF1_PJE_URL_1G', 'https://pje1g-consultapublica.trf1.jus.br'),
            'url_segundo_grau' => env('TRF1_PJE_URL_2G', 'https://pje2g-consultapublica.trf1.jus.br'),
            'user_agent' => env('TRF1_PJE_USER_AGENT', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36'),
            // O tempo segue a PARTE, não a janela: INSS no 1º grau levou 85 s numa janela de 7 dias,
            // CNPJ sem processo 0,1 s (13/11/2026). 90 s cobre a resposta lenta sem esperar a borda.
            'timeout' => (int) env('TRF1_PJE_TIMEOUT', 90),
            'autuacao_inicial' => env('TRF1_PJE_AUTUACAO_INICIAL', '1960-01-01'),
            // Decisão do Felipe (2026-10-16): 40 buscas, 8 reservadas ao 2º grau; o que o 1º não
            // usar passa ao 2º. Cada tentativa gasta uma.
            'max_buscas' => (int) env('TRF1_PJE_MAX_BUSCAS', 40),
            'buscas_reservadas_2g' => (int) env('TRF1_PJE_BUSCAS_2G', 8),
            // Cabe no job (600 s); o 1º grau para 60 s antes para o 2º sempre ter vez.
            'tempo_max_s' => (int) env('TRF1_PJE_TEMPO_MAX_S', 480),
            'tempo_reservado_2g_s' => (int) env('TRF1_PJE_TEMPO_2G_S', 60),
            // Fichas abertas na busca por parte: 0 — a linha da relação já traz classe, partes e
            // última movimentação, e o tempo vai para a partição. Por número a ficha sempre abre.
            'max_fichas' => (int) env('TRF1_PJE_MAX_FICHAS', 0),
            // Itens por página nas coleções da ficha (partes e trilha). A origem pagina de 10/15 e
            // aceita `size` maior (100 medido em 13/11/2026): uma chamada por coleção no caso comum.
            'tamanho_colecao' => (int) env('TRF1_PJE_TAMANHO_COLECAO', 100),
            'pausa_retentativa_ms' => (int) env('TRF1_PJE_PAUSA_MS', 3000),
        ],

        /*
         * TJMG pela consulta pública do PJe 1.x — só por NÚMERO, 1º grau, sem captcha (2026-10-23).
         * O `5…` que ainda não migrou para o eproc. Busca < 1 s, ficha 1–2 s. Contrato:
         * docs/provedores/tjmg/pje.md.
         */
        'tjmg_pje' => [
            'habilitado' => (bool) env('TJMG_PJE_HABILITADO', true),
            'url' => env('TJMG_PJE_URL', 'https://pje-consulta-publica.tjmg.jus.br'),
            'user_agent' => env('TJMG_PJE_USER_AGENT', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36'),
            'timeout' => (int) env('TJMG_PJE_TIMEOUT', 60),
            'pausa_retentativa_ms' => (int) env('TJMG_PJE_PAUSA_MS', 3000),
        ],

        /*
         * TJCE pela consulta pública do PJe 1.x — só por NÚMERO, 1º (`/pje1grau`) e 2º grau
         * (`/pje2grau`), sem captcha (2026-10-23). Busca < 1 s; ficha de 89 atos em 6 páginas.
         * Contrato: docs/provedores/tjce/pje.md.
         */
        'tjce_pje' => [
            'habilitado' => (bool) env('TJCE_PJE_HABILITADO', true),
            'url' => env('TJCE_PJE_URL', 'https://pje-consulta.tjce.jus.br'),
            'user_agent' => env('TJCE_PJE_USER_AGENT', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36'),
            'timeout' => (int) env('TJCE_PJE_TIMEOUT', 60),
            'pausa_retentativa_ms' => (int) env('TJCE_PJE_PAUSA_MS', 3000),
            // 🔴 O TJCE corta o TLS em rajada (~8 requisições seguidas e o 2º grau já caía). Medido em
            // 2026-10-24: com 1,5 s entre requisições, 1º grau + 2º grau + uma ficha de 10 páginas
            // passaram em sequência. Ver docs/provedores/tjce/pje.md § Proteção contra rajada.
            'pausa_entre_requisicoes_ms' => (int) env('TJCE_PJE_PAUSA_ENTRE_MS', 1500),
            // Busca por CPF/CNPJ no 1º grau (13/11/2026): relação de 30 por busca, dividida por data
            // de autuação. Uma busca = 2 requisições (formulário + POST), então 12 buscas ≈ 24
            // requisições espaçadas de 1,5 s, abaixo da rajada que derruba o TLS. Ver
            // docs/provedores/tjce/pje.md § Busca por documento.
            'busca_documento' => (bool) env('TJCE_PJE_BUSCA_DOCUMENTO', true),
            'max_buscas' => (int) env('TJCE_PJE_MAX_BUSCAS', 12),
            'max_fichas' => (int) env('TJCE_PJE_MAX_FICHAS', 3),
            'tempo_max_s' => (int) env('TJCE_PJE_TEMPO_MAX_S', 150),
        ],

        /*
         * PJe 1.x dos tribunais em que a consulta pública é SÓ o PJe, com o formulário do TJCE —
         * por número e por CPF/CNPJ (`PjeLegadoPortaisProvider`). Medido em 14/11/2026 do egresso de
         * produção, R$ 0,00: captcha desligado (`if (false)`) e, no CNPJ do Banco do Brasil
         * formatado, 30 linhas com o aviso "somente os 30 primeiros" em cada grau — a relação é
         * dividida por data de autuação, como no TJCE. Tribunal novo da mesma tela = uma entrada aqui
         * + as fontes. Ver docs/provedores/tribunais/estados.md (medição de 14/11/2026).
         *
         * `graus_documento`: graus com busca por CPF/CNPJ provada (CNPJ em todos; CPF pendente —
         * a varredura lê a prova por pessoa em `varredura_judicial.fontes`).
         * Pausa de 1 s entre requisições: o RO 1º alternou 200/503 na medição.
         */
        'pje_legado' => [
            // Token do desafio do Cloudflare (TJPB), em R$: US$ 0,0075 medido pelo saldo do 2Captcha em 16/11/2026.
            // Vai no `price` da consulta que o resolveu (gasto nosso, `billable: false`).
            'custo_desafio' => (float) env('PJE_LEGADO_CUSTO_DESAFIO', 0.04),
            'pausa_desafio_ms' => 3000,
            'portais' => [
                'tjap' => [
                    'habilitado' => (bool) env('PJE_LEGADO_TJAP_HABILITADO', true),
                    'busca_documento' => (bool) env('PJE_LEGADO_TJAP_BUSCA_DOCUMENTO', true),
                    'segmento' => '803',
                    'graus' => [
                        'primeiro-grau' => ['url' => 'https://pje.tjap.jus.br', 'contexto' => '/1gconsulta'],
                        'segundo-grau' => ['url' => 'https://pje.tjap.jus.br', 'contexto' => '/2gconsulta'],
                    ],
                    'graus_documento' => [1, 2],
                    'timeout' => 60, 'pausa_retentativa_ms' => 3000, 'pausa_entre_requisicoes_ms' => 1000,
                    'max_buscas' => 12, 'max_fichas' => 3, 'tempo_max_s' => 150,
                ],
                'tjma' => [
                    'habilitado' => (bool) env('PJE_LEGADO_TJMA_HABILITADO', true),
                    'busca_documento' => (bool) env('PJE_LEGADO_TJMA_BUSCA_DOCUMENTO', true),
                    'segmento' => '810',
                    'graus' => [
                        'primeiro-grau' => ['url' => 'https://pje.tjma.jus.br', 'contexto' => '/pje'],
                        'segundo-grau' => ['url' => 'https://pje2.tjma.jus.br', 'contexto' => '/pje2g'],
                    ],
                    'graus_documento' => [1, 2],
                    'timeout' => 60, 'pausa_retentativa_ms' => 3000, 'pausa_entre_requisicoes_ms' => 1000,
                    'max_buscas' => 12, 'max_fichas' => 3, 'tempo_max_s' => 150,
                ],
                'tjro' => [
                    'habilitado' => (bool) env('PJE_LEGADO_TJRO_HABILITADO', true),
                    'busca_documento' => (bool) env('PJE_LEGADO_TJRO_BUSCA_DOCUMENTO', true),
                    'segmento' => '822',
                    'graus' => [
                        'primeiro-grau' => ['url' => 'https://pjepg-consulta.tjro.jus.br', 'contexto' => '/consulta'],
                        'segundo-grau' => ['url' => 'https://pjesg-consulta.tjro.jus.br', 'contexto' => '/consulta'],
                    ],
                    // 1º grau só por NÚMERO: cada busca levou 144 s (GET ~20 s + POST ~2 min) em 14/11/2026,
                    // acima do teto de 150 s por consulta. O 2º grau responde em ~8 s.
                    'graus_documento' => [2],
                    'timeout' => 60, 'pausa_retentativa_ms' => 3000, 'pausa_entre_requisicoes_ms' => 1000,
                    'max_buscas' => 12, 'max_fichas' => 3, 'tempo_max_s' => 150,
                ],
                // TJPE: a borda (AWS WAF) desafia o IP de datacenter — `202` vazio em todo pedido direto —
                // e deixa passar o residencial sem token (6/6 `200`, ~3 s), medido em 14/11/2026.
                'tjpe' => [
                    'habilitado' => (bool) env('PJE_LEGADO_TJPE_HABILITADO', true),
                    'busca_documento' => (bool) env('PJE_LEGADO_TJPE_BUSCA_DOCUMENTO', true),
                    'segmento' => '817',
                    'via_proxy_residencial' => true,
                    'graus' => [
                        'primeiro-grau' => ['url' => 'https://pje.cloud.tjpe.jus.br', 'contexto' => '/1g'],
                        'segundo-grau' => ['url' => 'https://pje.cloud.tjpe.jus.br', 'contexto' => '/2g'],
                    ],
                    'graus_documento' => [1, 2],
                    'timeout' => 60, 'pausa_retentativa_ms' => 3000, 'pausa_entre_requisicoes_ms' => 1000,
                    'max_buscas' => 12, 'max_fichas' => 3, 'tempo_max_s' => 150,
                ],
                // TRF5, só o 2º grau (15/11/2026): a consulta pública passou a `/pjeconsulta`, mesma tela,
                // captcha desligado, datacenter direto. CNPJ do BB/CEF com 30 linhas e corte; CPF em laço
                // fechado 3/3. O 1º grau (`pje1g.trf5.jus.br`) declara 30 e renderiza UMA linha, inclusive
                // no navegador — defeito da origem; não entra. docs/provedores/trf5/smokes.md.
                'trf5' => [
                    'habilitado' => (bool) env('PJE_LEGADO_TRF5_HABILITADO', true),
                    'busca_documento' => (bool) env('PJE_LEGADO_TRF5_BUSCA_DOCUMENTO', true),
                    'segmento' => '405',
                    // 1º grau só por NÚMERO (16/11/2026): a relação declara o total e renderiza uma linha, e a
                    // ordem não é por autuação — descascar a lista não fecha. Por número abre a ficha em ~3 s.
                    'graus' => [
                        'primeiro-grau' => ['url' => 'https://pje1g.trf5.jus.br', 'contexto' => '/pjeconsulta'],
                        'segundo-grau' => ['url' => 'https://pje2g.trf5.jus.br', 'contexto' => '/pjeconsulta'],
                    ],
                    'graus_documento' => [2],
                    'timeout' => 60, 'pausa_retentativa_ms' => 3000, 'pausa_entre_requisicoes_ms' => 1000,
                    'max_buscas' => 12, 'max_fichas' => 3, 'tempo_max_s' => 150,
                ],
                // TRF3, 1º grau (15/11/2026): mesma tela, captcha desligado, mas o Akamai segura o TLS de
                // quem não é navegador (curl/Guzzle em timeout, direto e residencial). `via_navegador`
                // manda as requisições pela ponte `rpa/pje-transporte` (fetch no Chrome honesto do rpa-1),
                // que precisa de pé: `docker/rpa/ferramentas/pje-transporte.sh` (religador cuida).
                // CNPJ do BB: 30 linhas com corte, ~5 s por POST. docs/provedores/trf3/smokes.md.
                // TJPB, 1º grau (16/11/2026): a tela do TJCE atrás do desafio do Cloudflare ("Um momento…",
                // intermitente). Pela ponte do navegador; o desafio volta ao Laravel e se resolve no 2Captcha
                // (`TwoCaptcha::resolverTurnstileDesafio`, ~US$ 0,0075), autorizado pelo Felipe. BB: 30 com
                // corte + ficha; CNPJ próprio: vazio legível. O 2º grau (`consultapublica-pjesg/pje2g`) passou
                // do desafio mas não respondeu à pesquisa em 60 s — fica fora até medir. docs/provedores/tjpb/smokes.md.
                'tjpb' => [
                    'habilitado' => (bool) env('PJE_LEGADO_TJPB_HABILITADO', true),
                    'busca_documento' => (bool) env('PJE_LEGADO_TJPB_BUSCA_DOCUMENTO', true),
                    'segmento' => '815',
                    'via_navegador' => true,
                    'graus' => [
                        'primeiro-grau' => ['url' => 'https://consultapublica.tjpb.jus.br', 'contexto' => '/pje'],
                    ],
                    'graus_documento' => [1],
                    // Ponte: 30 s para abrir, até 60 s de navegação e 15 s da entrada. O Laravel
                    // soma 15 s ao timeout. O prazo de 450 s inclui a espera de ritmo e a ficha.
                    'timeout' => 100, 'pausa_retentativa_ms' => 5000, 'pausa_entre_requisicoes_ms' => 2500,
                    'prazo_ponte_s' => 450, 'limite_tarefas_ponte' => 1, 'tentativas_numero_ficha' => 1,
                    'max_buscas' => 1, 'max_fichas' => 1, 'tempo_max_s' => 450,
                    'intervalo_minimo_s' => 90, 'espera_ritmo_max_s' => 120,
                ],
                // Rajada derruba: 12 fatias seguidas levaram o Akamai a recusar (403) até aba nova. No
                // ritmo de uma pesquisa por consulta e uma consulta a cada ~3 min, 3/3 passaram (15/11/2026).
                // Não insistir para "vencer" bloqueio: falha vira `retry`, e o ritmo abaixo é a trava.
                'trf3' => [
                    'habilitado' => (bool) env('PJE_LEGADO_TRF3_HABILITADO', true),
                    'busca_documento' => (bool) env('PJE_LEGADO_TRF3_BUSCA_DOCUMENTO', true),
                    'segmento' => '403',
                    'via_navegador' => true,
                    'graus' => [
                        'primeiro-grau' => ['url' => 'https://pje1g.trf3.jus.br', 'contexto' => '/pje'],
                    ],
                    'graus_documento' => [1],
                    // Volume mínimo de propósito: ~3 pesquisas seguidas bastaram para o Akamai recusar
                    // (15/11/2026). UMA pesquisa por consulta, sem dividir por data: acima de 30 a lista sai
                    // marcada incompleta, com o período pendente declarado. Uma ficha, ritmo de gente.
                    'timeout' => 60, 'pausa_retentativa_ms' => 5000, 'pausa_entre_requisicoes_ms' => 2500,
                    'max_buscas' => 1, 'max_fichas' => 1, 'tempo_max_s' => 150,
                    // Trava de ritmo do sistema inteiro: uma consulta a cada 90 s (3 espaçadas de ~3 min
                    // passaram em 15/11/2026). Quem chega antes espera até 120 s pela vez, depois `retry`.
                    'intervalo_minimo_s' => 90, 'espera_ritmo_max_s' => 120,
                ],
            ],
        ],

        /*
         * TJRJ pelo sistema antigo (DCP), API JSON da Consulta Processual — só por NÚMERO, 1º grau,
         * sem captcha medido (2026-10-23). O `0…` anterior ao eproc. Duas chamadas, < 0,5 s. Contrato:
         * docs/provedores/tjrj/dcp.md.
         */
        'tjrj_dcp' => [
            'habilitado' => (bool) env('TJRJ_DCP_HABILITADO', true),
            'url' => env('TJRJ_DCP_URL', 'https://www3.tjrj.jus.br/consultaprocessual/api'),
            'user_agent' => env('TJRJ_DCP_USER_AGENT', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36'),
            'timeout' => (int) env('TJRJ_DCP_TIMEOUT', 60),
            'pausa_retentativa_ms' => (int) env('TJRJ_DCP_PAUSA_MS', 3000),
        ],

        /*
         * TJMT — certidões online do SEC (seis modalidades PF, grátis), 2026-10-15. HTTP direto +
         * reCAPTCHA v3. Contrato: docs/provedores/tjmt/certidoes-sec.md.
         */
        'tjmt_sec' => [
            'habilitado' => (bool) env('TJMT_SEC_HABILITADO', true),
            'api' => env('TJMT_SEC_API', 'https://sec-api.tjmt.jus.br'),
            'sec2' => env('TJMT_SEC_SEC2', 'https://hellsgate.tjmt.jus.br/sec2gestao'),
            'origem' => env('TJMT_SEC_ORIGEM', 'https://sec.tjmt.jus.br'),
            'recaptcha_chave' => env('TJMT_SEC_RECAPTCHA', '6LcMi8woAAAAAAugqjQJZj_kvD50tTkHK2YNH3-U'),
            'timeout' => (int) env('TJMT_SEC_TIMEOUT', 90),
            'user_agent' => env('TJMT_SEC_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36'),
            // Um token reCAPTCHA v3 (CapSolver) por emissão (~US$ 0,001).
            'custo_captcha' => (float) env('TJMT_SEC_CUSTO_CAPTCHA', 0.01),
        ],

        'projudi_tjgo' => [
            // Ficha pública por CNJ completo, medida sem captcha/proxy em 08/10/2026.
            'numero_direto' => filter_var(env('PROJUDI_TJGO_NUMERO_DIRETO', true), FILTER_VALIDATE_BOOL),
            'habilitado' => (bool) env('PROJUDI_TJGO_HABILITADO', false),
            'url' => env('PROJUDI_TJGO_URL', 'https://projudi.tjgo.jus.br'),
            'timeout' => (int) env('PROJUDI_TJGO_TIMEOUT', 60),
            'user_agent' => env('PROJUDI_TJGO_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36'),
            // Um token de Turnstile por descoberta/fallback (via residencial — medido: o
            // Turnstile do TJSP recusa em silêncio token resolvido sem proxy; ver
            // `CapSolver::resolverTurnstile`). Único custo da família.
            'custo_captcha' => (float) env('PROJUDI_TJGO_CUSTO_CAPTCHA', 0.03),
            // Lido da página em runtime; fica aqui só de fallback.
            'sitekey' => env('PROJUDI_TJGO_SITEKEY', '0x4AAAAAABeYdOewv6AT0dzB'),
            /*
             * FICHA de cada linha (`POST` com `Id_Processo`, mesmo jar e token da busca — sem
             * captcha novo, medido 15/15 em 2026-09-22). É ela que diz o GRAU: no TJGO o recurso
             * corre nos autos de origem, e a relação não separa instância. 15 = uma página inteira
             * da origem. Desligar (`PROJUDI_TJGO_ABRIR_FICHAS=false`) volta à relação crua.
             */
            'abrir_fichas' => filter_var(env('PROJUDI_TJGO_ABRIR_FICHAS', true), FILTER_VALIDATE_BOOL),
            'max_fichas' => (int) env('PROJUDI_TJGO_MAX_FICHAS', 15),
            /*
             * Consulta de UM grau (03/12/2026): páginas da relação (15 cada) lidas por página do grau, com a
             * ficha de todas as linhas pela rota pública por número (R$ 0: 17 fichas em 3,1 s). A lista sai pelo
             * residencial, 35 KB por página. 10 = 150 processos por consulta.
             */
            'janela_por_grau' => (int) env('PROJUDI_TJGO_JANELA_POR_GRAU', 10),
            // Teto de fichas que a rota pública não abriu e vão pelo residencial (127 a 287 KB cada, proxy a
            // ~R$ 38/GB): 8 ≈ R$ 0,06. Acima disso a linha sai sem grau, contada no resultado.
            'fichas_residenciais_por_janela' => (int) env('PROJUDI_TJGO_FICHAS_RESIDENCIAIS', 8),
            /*
             * Fichas abertas AO MESMO TEMPO, cada uma numa sessão própria (faixa). O TJGO leva
             * ~2,6 s para começar a responder cada pedido: em fila, 15 fichas + 15 "Responsáveis"
             * davam ~100 s por página; em 5 faixas, 25 s (medido 2026-09-23, 15/15 corretas).
             */
            'fichas_paralelas' => (int) env('PROJUDI_TJGO_FICHAS_PARALELAS', 5),
            // Por quantos minutos a sessão da busca (cookies + token + IP residencial) fica guardada
            // para a expansão de páginas reaproveitar sem captcha. Medido: vale ao menos 60 s parada;
            // o que a origem esquecer antes cai no fluxo completo, sem falha para o cliente.
            'sessao_ttl_min' => (int) env('PROJUDI_TJGO_SESSAO_TTL_MIN', 15),
            // O JUIZ/RELATOR não está na ficha: mora em "Responsáveis pelo Processo" (botão da
            // própria ficha, +1 request leve por ficha, sem captcha). Medido em 2026-09-22.
            'abrir_responsaveis' => filter_var(env('PROJUDI_TJGO_ABRIR_RESPONSAVEIS', true), FILTER_VALIDATE_BOOL),
            // Fôlego entre fichas, em milissegundos — mesmo valor do e-SAJ e do eproc.
            'pausa_ms' => (int) env('PROJUDI_TJGO_PAUSA_MS', 350),
        ],

        // SCMPP/Projudi oficial — contrato em docs/provedores/tjpr/scmpp.md.
        'tjpr_scmpp' => [
            'habilitado' => (bool) env('TJPR_SCMPP_HABILITADO', false),
            'id_consultante' => env('TJPR_SCMPP_ID_CONSULTANTE'),
            'codigo' => env('TJPR_SCMPP_CODIGO'),
            'timeout' => (int) env('TJPR_SCMPP_TIMEOUT', 40),
            'endpoints' => [
                1 => 'https://projudi.tjpr.jus.br/projudi_consulta/webservices/projudiIntercomunicacaoWebService222',
                2 => 'https://projudi.tjpr.jus.br/projudi_consulta/webservices/projudiIntercomunicacaoWebService2G222',
            ],
        ],

        /*
         * ═══ eproc — consulta pública por HTTP, R$ 0,00 de origem, um captcha por consulta ═══
         *
         * O eproc PADRÃO, que não é o do TJSP. A `consulta_unificada` do TJSP mora em
         * `providers.esaj.portais.tjsp.consulta_unificada` porque é uma instalação atípica
         * (Turnstile, códigos de instância próprios, 10 eventos e ponto). Aqui está o contrato
         * comum: captcha de imagem embutido e a trilha INTEIRA disponível.
         *
         * ⚠️ **`app` existe porque o prefixo MUDA por instalação.** Medido em 2026-09-02 pelos
         * permalinks do DJEN: `/eproc` (TRF6, TJAC, TJRJ), `/eproc1g` (TJMMG), `/eprocV2` (TRF4),
         * `/eproc_1g_prod` (STM), `/eprocV2_prod_1grau` (TJTO), `/consulta1g` (TJSC). Testar só
         * `/eproc` produz `404` em cinco tribunais que estão de pé.
         */
        'eproc' => [
            'timeout' => (int) env('EPROC_TIMEOUT', 40),
            'user_agent' => env('EPROC_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36'),
            // Um token de 2Captcha por consulta. É o ÚNICO custo desta família, e é declarado na
            // resposta mesmo quando não se acha nada — o token foi comprado do mesmo jeito.
            'custo_captcha' => (float) env('EPROC_CUSTO_CAPTCHA', 0.015),
            /*
             * Quantas FICHAS a busca por documento abre. A relação é só o índice — número, autor e
             * réu; a trilha mora na ficha, e sem este drill a consulta entregava uma lista e nada
             * mais (achado no e2e do TJMG em 2026-09-15).
             *
             * 🔴 25, o mesmo do e-SAJ, e o teto é o ponto: uma parte grande tem 1.000 processos no
             * TJMG, e abrir todas viraria mil requisições a um servidor público gratuito. O que
             * ficou de fora é DECLARADO em `fichas_truncadas`, nunca some em silêncio.
             */
            'max_fichas' => (int) env('EPROC_MAX_FICHAS', 25),
            // Fôlego entre fichas, em milissegundos. Mesmo valor do e-SAJ.
            'pausa_ms' => (int) env('EPROC_PAUSA_MS', 350),

            /*
             * ═══ Completação das fichas que a busca não abriu (`CompletarFichasProcessuaisJob`) ═══
             *
             * 🔴 O teto acima protege a origem, mas deixava 1.777 processos da CEMIG no acervo com
             * "0 movimentações" — indistinguível de processo sem andamento. Como o `hash` da linha
             * abre a ficha FORA da sessão (medido 2026-09-16), o que falta é lido depois, de graça,
             * por um job em ritmo lento.
             *
             * Desligar (`EPROC_COMPLETAR_FICHAS=false`) volta ao comportamento antigo sem deploy —
             * é o freio se um dia o tribunal reclamar do volume.
             */
            'completar_fichas' => filter_var(env('EPROC_COMPLETAR_FICHAS', true), FILTER_VALIDATE_BOOL),
            // 1 ficha por segundo: mais devagar que a busca (350 ms) porque aqui ninguém espera.
            'completar_pausa_ms' => (int) env('EPROC_COMPLETAR_PAUSA_MS', 1000),
            // Fatia por execução. ~3,5 min no ritmo acima; o worker mata em 600 s.
            'completar_por_execucao' => (int) env('EPROC_COMPLETAR_POR_EXECUCAO', 200),
            /*
             * 🔴 O TETO QUE VALE, porque o worker mata por TEMPO e não por contagem (600 s no
             * `docker-compose.yml`). Medido em 2026-09-17: ficha do TJMG custa ~1,7 s (direto) e
             * cabe em 200; a do 2º grau do TJRJ custa ~6 s (proxy residencial) e a mesma fatia
             * pediria 20 minutos. O job passa a parar em 420 s e re-despachar o resto.
             *
             * ⚠️ `0` desliga o orçamento e volta ao comportamento antigo — que é o que deixou
             * 2.190 processos do Rio com "0 movimentações".
             */
            'completar_tempo_max_s' => (float) env('EPROC_COMPLETAR_TEMPO_MAX_S', 420),
            // Freio do caso patológico: mais que isto numa busca só não vira fila.
            'completar_max' => (int) env('EPROC_COMPLETAR_MAX', 2000),
            'portais' => [
                'tjrs' => [
                    'primeiro-grau' => [
                        'habilitado' => (bool) env('EPROC_TJRS_1G_HABILITADO', false),
                        'url' => env('EPROC_TJRS_1G_URL', 'https://eproc1g.tjrs.jus.br'),
                        'app' => 'eproc',
                        'via_proxy_residencial' => (bool) env('EPROC_TJRS_VIA_PROXY_RESIDENCIAL', false),
                        'chave_habilitada' => true,
                        'fallback_publico' => ['url' => 'https://eproc1g.tjrs.jus.br', 'app' => 'eproc'],
                    ],
                    'segundo-grau' => [
                        'habilitado' => (bool) env('EPROC_TJRS_2G_HABILITADO', false),
                        'url' => env('EPROC_TJRS_2G_URL', 'https://eproc2g.tjrs.jus.br'),
                        'app' => 'eproc',
                        'via_proxy_residencial' => (bool) env('EPROC_TJRS_VIA_PROXY_RESIDENCIAL', false),
                        'chave_habilitada' => true,
                        'fallback_publico' => ['url' => 'https://eproc2g.tjrs.jus.br', 'app' => 'eproc'],
                    ],
                ],
                'tjsc' => [
                    'primeiro-grau' => [
                        'habilitado' => (bool) env('EPROC_TJSC_1G_HABILITADO', false),
                        'url' => env('EPROC_TJSC_1G_URL', 'https://eprocwebcon.tjsc.jus.br'),
                        'app' => 'consulta1g',
                        'captcha' => 'turnstile',
                        'teto_relacao' => 1000,
                        'ficha_exige_sessao' => true,
                        'custo_captcha' => (float) env('EPROC_TJSC_CUSTO_CAPTCHA', 0.01),
                        'via_proxy_residencial' => (bool) env('EPROC_TJSC_VIA_PROXY_RESIDENCIAL', false),
                        'chave_habilitada' => true,
                        'fallback_publico' => ['url' => 'https://eprocwebcon.tjsc.jus.br', 'app' => 'consulta1g'],
                    ],
                    'segundo-grau' => [
                        'habilitado' => (bool) env('EPROC_TJSC_2G_HABILITADO', false),
                        'url' => env('EPROC_TJSC_2G_URL', 'https://eprocwebcon.tjsc.jus.br'),
                        'app' => 'consulta2g',
                        'captcha' => 'turnstile',
                        'teto_relacao' => 1000,
                        'ficha_exige_sessao' => true,
                        'custo_captcha' => (float) env('EPROC_TJSC_CUSTO_CAPTCHA', 0.01),
                        'via_proxy_residencial' => (bool) env('EPROC_TJSC_VIA_PROXY_RESIDENCIAL', false),
                        'chave_habilitada' => true,
                        'fallback_publico' => ['url' => 'https://eprocwebcon.tjsc.jus.br', 'app' => 'consulta2g'],
                    ],
                ],
                /*
                 * TJAC, TJMS e TJSE — medidos em 2026-10-01 (Fase 1 de
                 * docs/produtos/monitoramento-processos/eproc-expansao-2026-10.md; ledger em
                 * docs/provedores/{tjac,tjms,tjse}-eproc/smokes.md). Gates DESLIGADOS até a Fase 3.
                 *
                 * 🔴 `url` é o host FINAL. No TJMS 2º e no TJSE o host que o DJEN publica responde
                 * `302` fixo para outro (`-download`/`-down`), e o POST no host de entrada devolve o
                 * formulário SEM mensagem de erro: o `PHPSESSID` do captcha ficou no outro host.
                 *
                 * TJAC sai direto (datacenter `200`); TJMS (`403` do ELB em todos os nós) e TJSE
                 * (`405` = desafio do AWS WAF) só pela residencial. Turnstile resolvido sem proxy foi
                 * aceito nos dois. Teto 1.000 ESCRITO na página nos três 1º graus; nos 2º graus
                 * ninguém chegou perto, então não se declara.
                 *
                 * TJSE 2º grau NÃO entra: o eproc dele não tem acervo (vazio para INSS, BB e uma
                 * OAB com 1.000+ no 1º grau; o 2º grau publica pelo sistema próprio).
                 */
                /*
                 * TJPR — eproc em migração (21/11/2026). O Projudi segue com o grosso do acervo (e fora da
                 * busca nacional por nota de reCAPTCHA); a consulta pública do eproc responde `200` sem login,
                 * do datacenter, com o captcha de imagem do Infra. Medido pelo Estado do PR: 1º grau 1.000
                 * (bate no teto), 2º grau 85. docs/provedores/tjpr/eproc-smokes.md.
                 */
                'tjpr' => [
                    'primeiro-grau' => [
                        'habilitado' => (bool) env('EPROC_TJPR_1G_HABILITADO', true),
                        'url' => env('EPROC_TJPR_1G_URL', 'https://eproc1g.tjpr.jus.br'),
                        'app' => 'eproc',
                        'teto_relacao' => 1000,
                    ],
                    'segundo-grau' => [
                        'habilitado' => (bool) env('EPROC_TJPR_2G_HABILITADO', true),
                        'url' => env('EPROC_TJPR_2G_URL', 'https://eproc2g.tjpr.jus.br'),
                        'app' => 'eproc',
                    ],
                ],
                'tjac' => [
                    'primeiro-grau' => [
                        'habilitado' => (bool) env('EPROC_TJAC_1G_HABILITADO', false),
                        'url' => env('EPROC_TJAC_1G_URL', 'https://eproc1g.tjac.jus.br'),
                        'app' => 'eproc',
                        'teto_relacao' => 1000,
                    ],
                    'segundo-grau' => [
                        'habilitado' => (bool) env('EPROC_TJAC_2G_HABILITADO', false),
                        'url' => env('EPROC_TJAC_2G_URL', 'https://eproc2g.tjac.jus.br'),
                        'app' => 'eproc',
                    ],
                ],
                /*
                 * ⚠️ TJAL — NASCE FECHADO, e o motivo é medido (02/11/2026).
                 *
                 * O tribunal está MIGRANDO para o eproc: desde 20/07/2026 o 1º Juizado Especial
                 * Cível da Capital protocola aqui, o SAJ fica com o legado, e há cronograma de
                 * implantação por unidade. Endereço oficial publicado pelo próprio TJAL no bundle
                 * de `tjal.jus.br/eproc`: `https://eproc1g.tjal.jus.br/`.
                 *
                 * 🔴 O balanceador (`server: awselb/2.0`) devolve **403 em TODO caminho** para o
                 * nosso egresso — raiz, `externo_controlador.php`, imagem e favicon, nos dois graus.
                 * Não é rota nem método: do MESMO egresso, `eproc1g.tjac.jus.br` devolve 200 com
                 * 62 KB e o TJSE devolve 405. É o mesmo retrato do `-cp` do TJRJ, que recusa
                 * datacenter no balanceador — por isso `via_proxy_residencial`, que faz
                 * `Egresso::pronto()` exigir a saída residencial e mantém `pronta()` em `false`
                 * enquanto ela não estiver ativa. Falta a prova pela saída residencial; sem ela
                 * NÃO abrir o gate: fonte "coberta" que só sabe dar `retry` é pior que descoberta.
                 *
                 * `prefixosDoSequencial()` fica vazio de propósito: em 300 publicações recentes do
                 * TJAL no DJEN não apareceu nenhum sequencial `5…` (99,7% começa com `0`), então
                 * não há prefixo medido para o eproc disputar número com o e-SAJ.
                 */
                'tjal' => [
                    /*
                     * `fixar_no` pelo mesmo motivo do TJRJ, e o docblock do `EprocProvider` já o
                     * explica: o 403 do balanceador da AWS é do NÓ, não do IP. `eproc1g.tjal.jus.br`
                     * resolve para 56.126.71.1 e 54.233.84.130; com o nó descoberto a cada consulta,
                     * o provider tenta um a um e fica com o que serviu o formulário do captcha.
                     */
                    'primeiro-grau' => [
                        'habilitado' => (bool) env('EPROC_TJAL_1G_HABILITADO', false),
                        'url' => env('EPROC_TJAL_1G_URL', 'https://eproc1g.tjal.jus.br'),
                        'app' => 'eproc',
                        'via_proxy_residencial' => true,
                        // ⚠️ `fixar_no` fica, mas NÃO resolveu: medido em 02/11/2026, os dois nós
                        // (54.233.84.130 e 56.126.71.1) devolvem 403 pelo cliente do produto, e
                        // TAMBÉM pela saída residencial — IP residencial BR confirmado na mesma
                        // corrida contra a api.ipify (191.242.144.220 contra 179.199.144.223 direto).
                        // `navegador_honesto` NÃO foi declarado porque não foi medido aqui.
                        'fixar_no' => true,
                        'teto_relacao' => 1000,
                    ],
                    'segundo-grau' => [
                        'habilitado' => (bool) env('EPROC_TJAL_2G_HABILITADO', false),
                        'url' => env('EPROC_TJAL_2G_URL', 'https://eproc2g.tjal.jus.br'),
                        'app' => 'eproc',
                        'via_proxy_residencial' => true,
                        'fixar_no' => true,
                    ],
                ],
                'tjms' => [
                    'primeiro-grau' => [
                        'habilitado' => (bool) env('EPROC_TJMS_1G_HABILITADO', false),
                        'url' => env('EPROC_TJMS_1G_URL', 'https://eproc1g.tjms.jus.br'),
                        'app' => 'eproc',
                        'captcha' => 'turnstile',
                        'custo_captcha' => (float) env('EPROC_TJMS_CUSTO_TURNSTILE', 0.01),
                        'teto_relacao' => 1000,
                        'via_proxy_residencial' => true,
                        // Completar depois sairia ficha a ficha pela banda residencial paga.
                        'completar_fichas' => false,
                    ],
                    'segundo-grau' => [
                        'habilitado' => (bool) env('EPROC_TJMS_2G_HABILITADO', false),
                        'url' => env('EPROC_TJMS_2G_URL', 'https://eproc2g-download.tjms.jus.br'),
                        'app' => 'eproc',
                        'via_proxy_residencial' => true,
                        'completar_fichas' => false,
                    ],
                ],
                'tjba' => [
                    'primeiro-grau' => [
                        'habilitado' => (bool) env('EPROC_TJBA_1G_HABILITADO', false),
                        'url' => env('EPROC_TJBA_1G_URL', 'https://eproc1g.tjba.jus.br'),
                        'app' => 'eproc',
                        'captcha' => 'imagem',
                        'busca_nome' => true,
                        // Estimativa conservadora em R$: solver mediu US$ 0,0055 por imagem.
                        'custo_captcha' => (float) env('EPROC_TJBA_CUSTO_CAPTCHA', 0.04),
                    ],
                ],
                'tjse' => [
                    'primeiro-grau' => [
                        'habilitado' => (bool) env('EPROC_TJSE_1G_HABILITADO', false),
                        'url' => env('EPROC_TJSE_1G_URL', 'https://eproc1g-down.tjse.jus.br'),
                        'app' => 'eproc',
                        'captcha' => 'turnstile',
                        'custo_captcha' => (float) env('EPROC_TJSE_CUSTO_TURNSTILE', 0.01),
                        'teto_relacao' => 1000,
                        'via_proxy_residencial' => true,
                        // Ficha pelo `hash` fora da sessão da busca devolve o formulário (medido).
                        'ficha_exige_sessao' => true,
                        'completar_fichas' => false,
                    ],
                ],
                /*
                 * ✅ TRF6 — PROVADO 2026-09-02, via proxy BR.
                 *
                 * Por número: ficha + **79 eventos, do 1 ao 79, sem buraco**, 10 com documento
                 * público. Por CNPJ: **61 processos** na relação.
                 *
                 * 🔴 E é o acervo CERTO: a fonte `trf6_pje_processos`, no ar, devolve
                 * `nao_encontrado` para processo nativo do TRF6 (0 de 3 no censo, contra 2 de 2
                 * nos herdados do TRF1), e o DJEN mostra 232 de 250 publicações saindo pelo eproc.
                 */
                'tjto' => [
                    'primeiro-grau' => [
                        'habilitado' => (bool) env('EPROC_TJTO_1G_HABILITADO', false),
                        'url' => 'https://eproc1.tjto.jus.br',
                        'app' => 'eprocV2_prod_1grau',
                        'completar_fichas' => false,
                    ],
                    'segundo-grau' => [
                        'habilitado' => (bool) env('EPROC_TJTO_2G_HABILITADO', false),
                        'url' => 'https://eproc2.tjto.jus.br',
                        'app' => 'eprocV2_prod_2grau',
                        'completar_fichas' => false,
                    ],
                ],
                'trf6' => [
                    /*
                     * 🔴 **F5/Shape no 1º grau também — medido em 2026-11-09, e foi por isso que
                     * esta fonte NUNCA entregou nada.**
                     *
                     * `GET /eproc/externo_controlador.php?acao=processo_consulta_publica` por HTTP
                     * simples devolve `200` com **6.245 bytes** que não são o formulário: são o
                     * desafio do F5 (`window["bobcmn"]`, `re.security.f5aas.com`, "Please enable
                     * JavaScript to view the page content"). Sem formulário não há
                     * `divInfraCaptcha`, então `EprocProvider::resolverCaptcha()` devolve `null` e
                     * a consulta morre em `615` — "não foi possível resolver o código de
                     * confirmação". O `615` era SINTOMA; a causa é a borda.
                     *
                     * Comparação no mesmo instante, mesmo caminho: o TJMG 1º grau devolve 59.896
                     * bytes COM `divInfraCaptcha` (×5) e o captcha em `data:image/png;base64`.
                     * Daí um entregar e o outro não, com o mesmo provider e o mesmo solver.
                     *
                     * Prova de que `navegador_honesto` atravessa ESTE portal: o 2º grau, que já o
                     * declara desde 2026-10-05, tem chamadas reais com `code 200` em
                     * `provedor_custos` (2 sucessos em 06/10, 1 `nao_encontrado` em 02/11). O 1º
                     * grau não tem UMA linha no histórico inteiro.
                     *
                     * ⚠️ `via_proxy` fica declarado e é INERTE: aponta para a Oracle
                     * (`RPA_PROXY_*`), desligada desde 2026-09-06 — na prática saía direto, e é por
                     * isso que o proxy não era a causa. Ver `docs/plataforma/egresso-e-proxies.md`.
                     */
                    'primeiro-grau' => [
                        'url' => env('EPROC_TRF6_1G_URL', 'https://eproc1g.trf6.jus.br'),
                        'app' => 'eproc',
                        'via_proxy' => true,
                        'navegador_honesto' => true,
                    ],
                    // Medido 2026-10-05: F5 exige Chrome honesto também no POST por número.
                    'segundo-grau' => [
                        'habilitado' => (bool) env('EPROC_TRF6_2G_HABILITADO', false),
                        'url' => env('EPROC_TRF6_2G_URL', 'https://eproc2g.trf6.jus.br'),
                        'app' => 'eproc',
                        'navegador_honesto' => true,
                        'teto_relacao' => 1000,
                        // Sem completar mil fichas pelo navegador; número é lido na varredura.
                        'completar_fichas' => false,
                    ],
                ],
                /*
                 * TRF2 (JFRJ, JFES e 2º grau) — LIGADO em 16/11/2026 após a Fase 1 paga (~R$ 0,08): número nas
                 * três; CNPJ só na JFRJ (docs/provedores/trf2/smokes.md). Formulário medido de graça em
                 * 07/10 e 16/11/2026: os três hosts de consulta abrem do datacenter (`200`, ~43 KB),
                 * Turnstile + imagem, busca por número, CPF/CNPJ, OAB e nome, e os NOMES DOS CAMPOS
                 * SORTEADOS a cada carga — `campos_sorteados` casa pelo rótulo antes de comprar captcha.
                 * 🔴 A `url` é o host FINAL (`eproc-consulta.*`), nunca o do link do DJEN: o `302`
                 * faz o POST perder a sessão. Origem `51…` JFRJ, `50…` JFES.
                 */
                'trf2' => [
                    'primeiro-grau-rj' => [
                        'habilitado' => (bool) env('EPROC_TRF2_1G_HABILITADO', true),
                        'url' => env('EPROC_TRF2_RJ_URL', 'https://eproc-consulta.jfrj.jus.br'),
                        'app' => 'eproc',
                        'captcha' => 'turnstile',
                        'custo_captcha' => (float) env('EPROC_TRF2_CUSTO_CAPTCHA', 0.01),
                        'campos_sorteados' => true,
                        'ficha_exige_sessao' => true,
                    ],
                    'primeiro-grau-es' => [
                        'habilitado' => (bool) env('EPROC_TRF2_1G_HABILITADO', true),
                        'url' => env('EPROC_TRF2_ES_URL', 'https://eproc-consulta.jfes.jus.br'),
                        'app' => 'eproc',
                        'captcha' => 'turnstile',
                        'custo_captcha' => (float) env('EPROC_TRF2_CUSTO_CAPTCHA', 0.01),
                        'campos_sorteados' => true,
                        'ficha_exige_sessao' => true,
                    ],
                    'segundo-grau' => [
                        'habilitado' => (bool) env('EPROC_TRF2_2G_HABILITADO', true),
                        'url' => env('EPROC_TRF2_2G_URL', 'https://eproc-consulta.trf2.jus.br'),
                        'app' => 'eproc',
                        'captcha' => 'turnstile',
                        'custo_captcha' => (float) env('EPROC_TRF2_CUSTO_CAPTCHA', 0.01),
                        'campos_sorteados' => true,
                        'ficha_exige_sessao' => true,
                    ],
                ],
                /*
                 * ✅ TJMG — PROVADO 2026-09-14, do IP de produção (Hostinger/SP), SEM proxy: 0,13 s
                 * no formulário, ~10 s na busca com captcha.
                 *
                 * Os dois graus em hosts próprios, com o formulário padrão da família (`txtCpfCnpj`,
                 * `txtStrOAB`, `txtNumProcesso`, `txtInfraCaptcha`). CNPJ da CEMIG: 1.000 processos
                 * em CADA grau. Fichas: 64 eventos (1º) e 135 (2º), trilha inteira nos dois.
                 *
                 * 🔴 `teto_relacao` é MEDIDO e o portal o declara no HTML: "A pesquisa encontrou
                 * muitos processos. Serão listados apenas os 1000 primeiros registros." Sem
                 * paginação acima disso — é corte, não acervo.
                 */
                'tjmg' => [
                    'primeiro-grau' => [
                        'url' => env('EPROC_TJMG_1G_URL', 'https://eproc-consulta-publica-1g.tjmg.jus.br'),
                        'app' => 'eproc',
                        'via_proxy' => false,
                        'teto_relacao' => 1000,
                    ],
                    'segundo-grau' => [
                        'url' => env('EPROC_TJMG_2G_URL', 'https://eproc-consulta-publica-2g.tjmg.jus.br'),
                        'app' => 'eproc',
                        'via_proxy' => false,
                        'teto_relacao' => 1000,
                    ],
                ],
                /*
                 * ✅ TJRJ — PROVADO 2026-09-17, do IP de produção.
                 *
                 * CNPJ da Light: 1.000 processos por grau (teto declarado, 989 de 2025). Ficha do
                 * `3029472-36.2024.8.19.0038`: 14 eventos, do 1 ao 14, com prazo no evento; no 2º
                 * grau, `3000533-29.2025.8.19.0000` com câmara, relatora e 47 eventos.
                 *
                 * 🔴 **Os dois graus moram em hosts com travas OPOSTAS, e o `-cp` é o que importa.**
                 * `eproc1g`/`eproc2g` são os hosts de LOGIN; quem serve a consulta pública é o
                 * `-cp` (`eproc1g-cp`, `eproc2g-cp`), que é o endereço publicado pela InfoSimples.
                 * O 1º grau responde nos DOIS (o de login, direto, no nó que atende); o 2º grau só
                 * no `-cp`, e só pela saída RESIDENCIAL — o balanceador da AWS recusa o nosso
                 * datacenter com `403` de 520 bytes (`Server: awselb/2.0`).
                 *
                 * ⚠️ Em 2026-09-17 o 2º grau foi dado como inexistente por medição no host de
                 * login. Ele existe: 1.000 processos por CNPJ, com ficha e relatora.
                 */
                'tjrj' => [
                    // 1º grau DIRETO: sem proxy (banda e latência de graça) e ~5× mais rápido que
                    // pelo residencial na medição. O `-cp` fica como caminho alternativo escrito na
                    // doc, caso o tribunal feche a consulta no host de login.
                    'primeiro-grau' => [
                        'url' => env('EPROC_TJRJ_1G_URL', 'https://eproc1g.tjrj.jus.br'),
                        'app' => 'eproc',
                        'via_proxy' => false,
                        'captcha' => 'turnstile',
                        'custo_captcha' => (float) env('EPROC_TJRJ_CUSTO_CAPTCHA', 0.01),
                        'fixar_no' => true,
                        'ficha_exige_sessao' => true,
                        'teto_relacao' => 1000,
                    ],
                    'segundo-grau' => [
                        'url' => env('EPROC_TJRJ_2G_URL', 'https://eproc2g-cp.tjrj.jus.br'),
                        'app' => 'eproc',
                        'via_proxy' => false,
                        // 🔴 Obrigatório, e medido: daqui o balanceador só devolve `403`.
                        'via_proxy_residencial' => true,
                        'captcha' => 'turnstile',
                        'custo_captcha' => (float) env('EPROC_TJRJ_CUSTO_CAPTCHA', 0.01),
                        // Sem `fixar_no`: pela saída residencial o nó é escolhido do outro lado, e
                        // o `403` de nó do 1º grau não apareceu aqui.
                        'ficha_exige_sessao' => true,
                        'teto_relacao' => 1000,
                    ],
                ],
            ],
        ],

        /*
         * ═══ pje_consulta_publica — a consulta pública do PJe **2.x**, por HTTP ═══
         *
         * A SPA Angular que substituiu o RichFaces em parte dos tribunais, e que traz o que a 1.x
         * nunca teve: **API REST versionada, busca pública por CPF/CNPJ e paginação de verdade**.
         *
         * ```
         * GET {url}/v1/processos?page={0-based}&documento={sem máscara}
         * → {status, code, messages[], result[], pageInfo{current,last,size,count}}
         * ```
         *
         * 🔴 **Não confundir com as outras duas famílias de PJe.** A 1.x (`src/pje/consulta.js` no
         * RPA) mostra 30 numa tela sem paginação e está fora de venda desde 2026-09-11; o
         * `pje_consulta_api` dos 22 TRTs (logo abaixo) só busca por NÚMERO. Esta é a terceira.
         *
         * ⚠️ **O teto é POR BUSCA e POR INSTALAÇÃO:** 2.000 no TJDFT contra 30 no TRF3. Por isso
         * `teto_relacao` mora no grau, nunca na família — herdar o de Brasília chamaria de completa
         * uma relação que o outro tribunal cortou.
         *
         * 🔴 **E o corte é sempre no RECENTE**, porque a origem ordena do mais antigo e não aceita
         * inversão. Quem resolve é a escada de `janelas_recentes_meses`, não o teto.
         *
         * ⚠️ **`via_navegador` marca a instalação que HTTP não alcança.** O TRF3 roda a mesma API
         * atrás do Akamai Bot Manager: `curl` morre e o Chrome honesto passa. Enquanto a marca
         * estiver lá a fonte não nasce (`pronta() === false`) — cobertura que só sabe dar `retry`
         * é pior que cobertura ausente.
         *
         * Contrato e medições: `docs/plataforma/rpa/pje-consulta-publica-v2.md`.
         */
        'pje_consulta_publica' => [
            'timeout' => (int) env('PJE_CP_TIMEOUT', 45),
            /*
             * 🔴 Quantos registros pedir por busca — e 2.000 é o teto MEDIDO da origem.
             *
             * `size=5000` devolve exatamente os mesmos 2.000 (1.104.353 bytes, byte a byte), em
             * ~1,4 s. O default da origem é 30, e foi ele que criou a lenda do "teto de 30" na
             * família 1.x: com `size=30` o `count` para em 300 (10 páginas), com `size=500` vai a
             * 500. Nada disso era acervo.
             *
             * ⚠️ Pedir alto não custa em alvo pequeno: `size` é limite, não enchimento — o CNPJ do
             * Brasil Salomão devolve 2 registros com `size=2000`.
             */
            'tamanho_busca' => (int) env('PJE_CP_TAMANHO_BUSCA', 2000),
            /*
             * Janela da SEGUNDA busca, disparada só quando a primeira bate no teto.
             *
             * 🔴 Existe porque a origem ordena do mais ANTIGO para o mais novo e **não aceita
             * inversão** (`sort`, `orderBy`, `ordenacao` e `direction` testados em 2026-09-19:
             * todos ignorados em silêncio). Sem esta janela, réu de massa sai com 1991–2019 e o
             * recém-distribuído — o que o advogado compra — não aparece.
             *
             * 🔴 **São VÁRIAS, da mais larga para a mais estreita, e para na primeira que couber.**
             * Janela que estoura o teto sofre o MESMO corte pelo mais antigo, ou seja, volta a
             * esconder o recente — a única razão de ela existir. Medido no Banco do Brasil (DF) em
             * 2026-09-19: 24, 12 e 6 meses estouraram (2.000 cada, e a de 24 meses não trouxe
             * NENHUM processo de 2026); só a de **3 meses** coube, com 1.320.
             */
            'janelas_recentes_meses' => [24, 12, 6, 3],
            /*
             * 🔴 Teto de FICHAS abertas por consulta — o MESMO 25 do e-SAJ e do eproc.
             *
             * A relação traz 6 campos e a ÚLTIMA movimentação; foro, vara, distribuição, partes com
             * documento e a TRILHA só existem na ficha (`/dados`, `/movimentacoes`, `/poloAtivo`,
             * `/poloPassivo`). Sem abrir ficha o processo grava com tudo nulo e 1 movimentação —
             * medido em produção nos processos 11264/11265, cuja tela saiu vazia.
             *
             * ⚠️ São 4 chamadas por processo. Uma parte grande devolve milhares: sem teto, uma
             * varredura viraria dezenas de milhares de requisições num servidor público gratuito,
             * que é como se perde a porta.
             */
            'max_fichas' => (int) env('PJE_CP_MAX_FICHAS', 25),
            /*
             * 🔴 Teto por COLEÇÃO dentro da ficha — movimentações, partes e documentos.
             *
             * A origem pagina de 15 em 15 (partes, de 10 em 10), e pedir o default entrega uma
             * fatia com cara de total: medido em 2026-09-19, um processo tem **132 movimentações**
             * e **73 documentos**, e a ficha trazia 15 de cada — 11% da trilha, sem nada avisar.
             *
             * ⚠️ Pedir alto não multiplica requisição; evita as 9 idas que montariam a mesma trilha.
             */
            'tamanho_ficha' => (int) env('PJE_CP_TAMANHO_FICHA', 500),
            'user_agent' => env('PJE_CP_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36'),
            'portais' => [
                // TJBA (15/12/2026): a porta 2.x foi verificada sem resolver captcha.
                'tjba' => array_map(static fn (array $portal) => $portal + [
                    'captcha' => true,
                    'codigo_tribunal' => '8.05',
                    'config_consulta' => 'consultas.providers.tjba_pje',
                    'ficha_por_numero_obrigatoria' => true,
                    // 2.000 é o teto medido no TJDFT: a relação cabe numa chamada e num captcha só.
                    // Com 30, passar da 1ª página dependia de a origem aceitar o ticket de novo.
                    'tamanho_busca' => 2000,
                    'max_paginas' => 10,
                    // O portal entrega 50 por pesquisa: medido em 07/11/2026 (Bradesco, dois graus) e
                    // na 2.x em 15/12/2026 (Coelba, 1º grau).
                    'corte_relacao' => 50,
                    'particionar_por_autuacao' => true,
                    'janela_recente' => false,
                ], [
                    'primeiro-grau' => [
                        'url' => env('PJE_CP_TJBA_1G_URL', 'https://pje1g-consulta-api.tjba.jus.br'),
                        'frontend' => 'https://pje1g-consulta.tjba.jus.br',
                        'grau' => 1,
                        'ponto_egresso' => 'tjba_pje_primeiro_grau',
                    ],
                    'segundo-grau' => [
                        'url' => env('PJE_CP_TJBA_2G_URL', 'https://pje2g-consulta-api.tjba.jus.br'),
                        'frontend' => 'https://pje2g-consulta.tjba.jus.br',
                        'grau' => 2,
                        'ponto_egresso' => 'tjba_pje_segundo_grau',
                        'proxy_isp' => true,
                    ],
                ]),
                /*
                 * ✅ PROVADO 2026-09-19, por `curl` do egresso de produção: HTTP 200, JSON, 30 por
                 * página, `page=0,1,2` com processos diferentes. **Sem navegador, sem captcha, sem
                 * proxy.** Teto de 300 declarado pela origem em `messages[]`.
                 *
                 * ⚠️ A API mora em HOST PRÓPRIO aqui (`…-api.tjdft.jus.br`); no TRF3 ela responde
                 * no mesmo host da SPA. Por isso a URL é do portal, não derivada por convenção.
                 */
                'tjdft' => [
                    'primeiro-grau' => [
                        'url' => env('PJE_CP_TJDFT_URL', 'https://pje-consultapublica-api.tjdft.jus.br'),
                        // O teto é POR BUSCA e acompanha o `tamanho_busca` — 2.000, medido.
                        'teto_relacao' => 2000,
                    ],
                    /*
                     * 🔴 `pje2i` — "2ª instância", e NÃO `pje2g`. A varredura de DNS testou
                     * `pje2g-consultapublica`, `pje-consultapublica-2g`, `pje2g`, `pjesg` e
                     * `consultaunificada`: nenhum existe. O nome saiu da página `/pje` do próprio
                     * tribunal. Convenção de host não se adivinha — se lê na origem.
                     *
                     * ✅ PROVADO 2026-09-19: 2.000 por busca, classes de recurso (Apelação Cível
                     * 646, Recurso Especial 460, Agravo em REsp 334), `codigo-tribunal` = 8.07.
                     */
                    'segundo-grau' => [
                        'url' => env('PJE_CP_TJDFT_2G_URL', 'https://pje2i-consultapublica-api.tjdft.jus.br'),
                        'teto_relacao' => 2000,
                    ],
                ],
                /*
                 * TRF3, 2º grau (16/11/2026) — a API 2.x atrás do **Akamai Bot Manager**: `curl` fica sem
                 * byte, o Chrome honesto passa. `via_navegador` manda as chamadas pela ponte
                 * `rpa/pje-transporte` (fetch na aba). Teto MEDIDO de 300 por busca (BB: 300 com o aviso).
                 * Rajada derruba o Akamai (no 1º grau, ~3 pesquisas seguidas), então: uma busca por
                 * consulta (`janela_recente: false`), uma ficha (5 chamadas) e trava de ritmo.
                 * O 1º grau 2.x (`pje1g-consultapublica`) responde 403 a todos: o 1º grau do TRF3 é o
                 * PJe 1.x em `pje_legado.portais.trf3`. docs/provedores/trf3/smokes.md.
                 */
                /*
                 * TJRN (16/11/2026) — `pje1g`/`pje2g.tjrn.jus.br` redirecionam para a SPA 2.x
                 * `pje{1,2}gconsulta.tjrn.jus.br`; a API (`pje{1,2}gconsulta-api`) fica atrás do Akamai
                 * (`curl` = "Access Denied"; o Chrome honesto passa). `captchaEnabled: 'false'`. Teto MEDIDO
                 * de 2.000 por busca (BB, nos dois graus). Pela ponte, com o mesmo ritmo do TRF3.
                 * docs/provedores/tjrn/smokes.md.
                 */
                'tjrn' => [
                    'primeiro-grau' => [
                        'url' => env('PJE_CP_TJRN_1G_URL', 'https://pje1gconsulta-api.tjrn.jus.br'),
                        'via_navegador' => true, 'teto_relacao' => 2000, 'tamanho_busca' => 2000,
                        'janela_recente' => false, 'max_fichas' => 1, 'pausa_entre_requisicoes_ms' => 2000,
                        'intervalo_minimo_s' => 90, 'espera_ritmo_max_s' => 120,
                    ],
                    'segundo-grau' => [
                        'url' => env('PJE_CP_TJRN_2G_URL', 'https://pje2gconsulta-api.tjrn.jus.br'),
                        'via_navegador' => true, 'teto_relacao' => 2000, 'tamanho_busca' => 2000,
                        'janela_recente' => false, 'max_fichas' => 1, 'pausa_entre_requisicoes_ms' => 2000,
                        'intervalo_minimo_s' => 90, 'espera_ritmo_max_s' => 120,
                    ],
                ],
                'trf3' => [
                    'segundo-grau' => [
                        'url' => env('PJE_CP_TRF3_2G_URL', 'https://pje2g-consultapublica.trf3.jus.br'),
                        'via_navegador' => true,
                        'teto_relacao' => 300,
                        'tamanho_busca' => 300,
                        'janela_recente' => false,
                        'max_fichas' => 1,
                        'pausa_entre_requisicoes_ms' => 2000,
                        'intervalo_minimo_s' => 90,
                        'espera_ritmo_max_s' => 120,
                    ],
                ],
            ],
        ],

        /*
         * ═══ pje-consulta-api — a API pública do `pjekz` da Justiça do Trabalho ═══
         *
         * 22 TRTs no MESMO contrato: o bundle Angular do `/consultaprocessual/` é idêntico byte a
         * byte entre instalações (`main-es2015.f38c8781fb617120d6fc.js` em TRT2 e TRT12). Um alvo,
         * 22 hosts — a maior expansão por unidade de esforço do mapa de tribunais.
         *
         * O host é uniforme (`pje.trt<N>.jus.br`) e os DOIS GRAUS moram nele: quem separa é o
         * cabeçalho `X-Grau-Instancia: 1|2`, não o caminho. Por isso aqui há uma entrada por
         * TRIBUNAL, e o grau vem do slug da fonte.
         *
         * 🔴 **Exige saída RESIDENCIAL** (`rpa.proxy_residencial`). De IP de datacenter — inclusive
         * da nossa saída BR na Oracle — a origem devolve `403` de 919 bytes do CloudFront em todo
         * caminho. Sem isso a família inteira só sabe dar `retry`, e `pronta()` confere isso.
         *
         * ⚠️ **Ausentes de propósito, e é medição:**
         *  - **TRT3**: `405` do CloudFront em `/consultaprocessual/` E em todo `/pje-consulta-api/`.
         *    O `/pjekz/` responde `200`, então o host está de pé e a rota da consulta mora noutro
         *    lugar. `405` não é veto — é medição incompleta, a assinatura que este produto já pagou
         *    três vezes.
         *  - **TRT12**: `/consultaprocessual/` responde `200`, mas `/pje-consulta-api/` devolve
         *    `403` de 919 bytes em OITO nós de saída diferentes. Regra no caminho, não no IP.
         *  - **TST**: responde no mesmo contrato (medido nos dois graus), mas os processos que ele
         *    guarda carregam o número do TRT de ORIGEM, não um segmento próprio. Como fonte ele
         *    competiria pelo mesmo `5.NN` do TRT e o `TribunalRouter` devolve UMA fonte por
         *    tribunal+grau. Fica de fora até haver queda em cadeia — e ele é a segunda porta do
         *    TRT12, medida: o processo `0000522-87.2016.5.12.0040`, que o TRT12 recusa, o TST
         *    devolve `200`.
         */
        'pje_consulta_api' => [
            'timeout' => (int) env('PJE_CONSULTA_API_TIMEOUT', 45),
            // ⚠️ Navegador REAL. O UA padrão do Chromium headless leva `403` do AWS WAF pelo MESMO
            // IP residencial em que o `curl` passa — medido em 2026-09-02.
            'user_agent' => env('PJE_CONSULTA_API_USER_AGENT', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0.0.0 Safari/537.36'),
            // 🔴 Um token de 2Captcha por PROCESSO — o `captchaToken` devolvido no header NÃO vale
            // para outro processo (medido: reusar devolve `200` com desafio novo no corpo).
            'custo_captcha' => (float) env('PJE_CONSULTA_API_CUSTO_CAPTCHA', 0.015),
            // Anubis (techaro) na frente da API — TRT23 desde 2026-10. Prova de trabalho resolvida
            // por binário nativo, passaporte (cookie de 7 dias, preso a IP + UA) no cache. Ligado
            // por portal (`'anubis' => true`). Contrato: docs/provedores/trt23/pje-consulta-anubis.md.
            'anubis' => [
                'binario' => env('ANUBIS_BINARIO', base_path('app/Services/Consultas/Anubis/bin/anubis-pow')),
                // 2 threads = ~330 s na dificuldade 8 (medido). A VPS tem teto de CPU: não subir sem medir.
                'threads' => (int) env('ANUBIS_THREADS', 2),
                'timeout' => (int) env('ANUBIS_TIMEOUT', 900),
                // Cada dígito a mais = 16× o trabalho. Acima disto recusa antes de gastar CPU, e alerta.
                'dificuldade_maxima' => (int) env('ANUBIS_DIFICULDADE_MAXIMA', 8),
                'renovar_antes_horas' => 48,
                'renovar_ja_horas' => 12,
                // Entre `renovar_antes_horas` e `renovar_ja_horas`, só nestas horas (SP, inclusive).
                'janela_madrugada' => [2, 5],
            ],
            /*
             * AWS WAF com desafio SILENCIOSO na frente da API (TRT12, medido em 13/11/2026). O token
             * sai do Chrome honesto do nó `rpa-tjes` e é PRESO AO IP: `PassaporteAwsWaf` guarda token
             * + sessão residencial juntos. `validade_min` fica abaixo do `lifetime-30m` da sessão do
             * IPRoyal; `veto_min` lembra o "não" do CAPTCHA de imagem para não abrir Chrome por consulta.
             */
            'aws_waf' => [
                'validade_min' => (int) env('PJE_AWS_WAF_VALIDADE_MIN', 20),
                'veto_min' => (int) env('PJE_AWS_WAF_VETO_MIN', 60),
            ],
            'portais' => [
                /*
                 * 🔴 `via_proxy_residencial` é MEDIDO, e a medida é do par TRIBUNAL × IP DE SAÍDA —
                 * não do tribunal sozinho. Quem não declara nada usa o proxy (o default é `true`),
                 * que é o lado seguro: pagar banda é caro, `403` numa consulta paga é pior.
                 *
                 * Medido em 2026-09-06, do IP do datacenter em São Paulo (Hostinger), no endpoint
                 * REAL `pje-consulta-api/api/processos/dadosbasicos` com número inexistente — a
                 * origem devolve `400`/`204` e nada é cobrado:
                 *
                 * | direto (proxy dispensado) | 6, 8, 9, 10, 11, 15, 16, 18, 20, 23, 24 |
                 * | 403 direto, 200 pelo proxy | 2, 4, 5, 7, 13, 14, 17, 21, 22          |
                 * | ambíguo, mantidos no proxy | 1 (`202`), 19 (`405`)                   |
                 *
                 * ⚠️ Sondar a PÁGINA engana: o TRT5 responde `200` em `/consultaprocessual/` e
                 * `403` na API. Só a rota que o provider usa vale como prova.
                 *
                 * Direto também é mais RÁPIDO: 0,03–0,2 s contra 1,8–7,5 s pelo proxy.
                 *
                 * 🔴 TROCOU DE SERVIDOR? Esta tabela morre junto. Refazer a medição antes de
                 * confiar nela — o método está em `docs/plataforma/egresso-e-proxies.md`.
                 */
                'trt1' => ['url' => env('PJE_CONSULTA_API_TRT1_URL', 'https://pje.trt1.jus.br')],  // Rio de Janeiro
                'trt2' => ['url' => env('PJE_CONSULTA_API_TRT2_URL', 'https://pje.trt2.jus.br')],  // São Paulo — capital e Grande SP
                'trt4' => ['url' => env('PJE_CONSULTA_API_TRT4_URL', 'https://pje.trt4.jus.br')],  // Rio Grande do Sul
                'trt5' => ['url' => env('PJE_CONSULTA_API_TRT5_URL', 'https://pje.trt5.jus.br')],  // Bahia
                'trt6' => ['url' => env('PJE_CONSULTA_API_TRT6_URL', 'https://pje.trt6.jus.br'), 'via_proxy_residencial' => false],  // Pernambuco
                'trt7' => ['url' => env('PJE_CONSULTA_API_TRT7_URL', 'https://pje.trt7.jus.br')],  // Ceará
                'trt8' => ['url' => env('PJE_CONSULTA_API_TRT8_URL', 'https://pje.trt8.jus.br'), 'via_proxy_residencial' => false],  // Pará e Amapá
                'trt9' => ['url' => env('PJE_CONSULTA_API_TRT9_URL', 'https://pje.trt9.jus.br'), 'via_proxy_residencial' => false],  // Paraná
                'trt10' => ['url' => env('PJE_CONSULTA_API_TRT10_URL', 'https://pje.trt10.jus.br'), 'via_proxy_residencial' => false],  // Distrito Federal e Tocantins
                'trt11' => ['url' => env('PJE_CONSULTA_API_TRT11_URL', 'https://pje.trt11.jus.br'), 'via_proxy_residencial' => false],  // Amazonas e Roraima
                // 🔴 AWS WAF na frente da API (13/11/2026): sem o `aws-waf-token` do desafio JS,
                // `403` do CloudFront em todo cliente, inclusive residencial. O passaporte sai do
                // Chrome honesto do `rpa-tjes` e só vale na sessão residencial em que nasceu.
                // Contrato: docs/provedores/trt12/README.md.
                'trt12' => ['url' => env('PJE_CONSULTA_API_TRT12_URL', 'https://pje.trt12.jus.br'), 'via_proxy_residencial' => true, 'aws_waf' => true],  // Santa Catarina
                'trt13' => ['url' => env('PJE_CONSULTA_API_TRT13_URL', 'https://pje.trt13.jus.br')],  // Paraíba
                'trt14' => ['url' => env('PJE_CONSULTA_API_TRT14_URL', 'https://pje.trt14.jus.br')],  // Rondônia e Acre
                // 🔴 SAIU dos diretos em 2026-09-14, na remedição com processo REAL: direto ele
                // responde em 0,1 s com "o PJe não entregou o código de confirmação" — não serve o
                // desafio do captcha; pelo proxy o mesmo processo devolve 48 movimentações.
                'trt15' => ['url' => env('PJE_CONSULTA_API_TRT15_URL', 'https://pje.trt15.jus.br'), 'via_proxy_residencial' => true],  // São Paulo — Campinas e interior
                'trt16' => ['url' => env('PJE_CONSULTA_API_TRT16_URL', 'https://pje.trt16.jus.br'), 'via_proxy_residencial' => false],  // Maranhão
                'trt17' => ['url' => env('PJE_CONSULTA_API_TRT17_URL', 'https://pje.trt17.jus.br')],  // Espírito Santo
                'trt18' => ['url' => env('PJE_CONSULTA_API_TRT18_URL', 'https://pje.trt18.jus.br'), 'via_proxy_residencial' => false],  // Goiás
                'trt19' => ['url' => env('PJE_CONSULTA_API_TRT19_URL', 'https://pje.trt19.jus.br')],  // Alagoas
                'trt20' => ['url' => env('PJE_CONSULTA_API_TRT20_URL', 'https://pje.trt20.jus.br'), 'via_proxy_residencial' => false],  // Sergipe
                'trt21' => ['url' => env('PJE_CONSULTA_API_TRT21_URL', 'https://pje.trt21.jus.br')],  // Rio Grande do Norte
                'trt22' => ['url' => env('PJE_CONSULTA_API_TRT22_URL', 'https://pje.trt22.jus.br')],  // Piauí
                // Anubis na frente da API desde 2026-10 (dificuldade 8): passaporte renovado pelo
                // `pje:anubis-renovar`. Direto de propósito — o cookie é preso ao IP de saída.
                'trt23' => ['url' => env('PJE_CONSULTA_API_TRT23_URL', 'https://pje.trt23.jus.br'), 'via_proxy_residencial' => false, 'anubis' => true],  // Mato Grosso
                'trt24' => ['url' => env('PJE_CONSULTA_API_TRT24_URL', 'https://pje.trt24.jus.br'), 'via_proxy_residencial' => false],  // Mato Grosso do Sul
            ],
        ],

        /*
         * DataJud — a base processual do CNJ (Res. 331/2020), por API pública.
         *
         * `https://api-publica.datajud.cnj.jus.br/api_publica_{tribunal}/_search` — Elasticsearch,
         * grátis, **sem proxy, sem captcha e sem login**. Responde em ~90 tribunais (estaduais,
         * federais, trabalhistas e superiores), medido em 2026-09-02.
         *
         * ## Para que serve, e para que NÃO serve
         *
         * ✅ **HISTÓRICO.** É a trilha completa, que a consulta pública do PJe não dá: no
         * `1260282-31.1999.8.13.0024`, o PJe exibe 15 movimentos e declara 43; o DataJud devolve
         * **699 distintos** entre 2002 e 2026, somando as 17 peças do processo (1º grau e todos os
         * recursos). No `0524537-60.2002.8.13.0433`: PJe declara 156, DataJud traz 242.
         *
         * 🔴 **NUNCA para alerta.** Medido em 2026-09-02: ZERO documentos atualizados nos últimos
         * 7 dias no TJSP e no TRF4, e o mais recente do TJSP tinha 27 dias. É carga em lote, com
         * 2 a 4 semanas de atraso. Vender "avisamos quando seu processo andar" em cima disso
         * entregaria aviso três semanas atrasado. Quem alerta é o e-SAJ/PJe, lidos ao vivo.
         *
         * 🔴 **Não acha processo por parte.** O documento não tem polo, nome de parte, CPF/CNPJ nem
         * advogado — só número, classe, assunto, órgão julgador e `movimentos`. A descoberta por
         * documento continua sendo do e-SAJ e do PJe.
         *
         * ⚠️ **A chave pública ROTACIONA** (trocada de novo antes de 12/12/2026: a velha passou a dar
         * `401`, visto pelo canário em 24/12). A anterior foi revogada e devolve
         * `unable to find apikey`. A vigente sai de `datajud-wiki.cnj.jus.br/api-publica/acesso/`.
         * Sem chave configurada a fonte nasce `pronta() === false` — nunca consulta sem credencial.
         */
        'datajud' => [
            'base_url' => env('DATAJUD_BASE_URL', 'https://api-publica.datajud.cnj.jus.br'),
            'api_key' => env('DATAJUD_API_KEY', 'TXpyMllLSUJIOW84aDU4bldtY2M6ZnQxaTN0WkxRcENaanQzWU9aRGw2dw=='),
            'timeout' => (int) env('DATAJUD_TIMEOUT', 30),
            /*
             * Teto de PEÇAS do mesmo número trazidas numa consulta.
             *
             * 🔴 Um número CNJ tem VÁRIOS documentos no índice — um por peça/instância. O processo
             * medido tinha 17 (1º grau + apelação + embargos + REsp + RExt + agravos), e é a UNIÃO
             * deles que forma a trilha real. Pegar `size: 1` devolveria uma fatia arbitrária: no
             * teste, veio a peça do Recurso Especial, não o 1º grau.
             */
            'max_pecas' => (int) env('DATAJUD_MAX_PECAS', 30),
        ],

        /*
         * CNJ — Cadastro de Improbidade Administrativa e Inelegibilidade, direto de
         * `consultar_requerido.php` (PHP legado, sajax, ISO-8859-1, sem login). reCAPTCHA v2
         * checkbox resolvido por 2Captcha; a saída imita o `data[0]` da InfoSimples.
         * Recon e contrato: docs/provedores/cnj/cnj-improbidade.md.
         */
        'cnj_improbidade' => [
            'base_url' => env('CNJ_IMPROBIDADE_BASE_URL', 'https://www.cnj.jus.br/improbidade_adm/'),
            'user_agent' => env('CNJ_IMPROBIDADE_UA', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0 Safari/537.36'),
            'timeout' => (int) env('CNJ_IMPROBIDADE_TIMEOUT', 40),
            'recaptcha_sitekey' => env('CNJ_IMPROBIDADE_SITEKEY', '6Lf3eX8UAAAAAALvetl_ejEffDUcPP1Ir8sw9lJi'),
            // O que UMA consulta custa do nosso caixa: um reCAPTCHA v2 no 2Captcha (mesmo número de
            // `ceat_rpa.custo_recaptcha`). É isto que vai para `provedor_custos` — nunca o preço de
            // venda `consultas.fontes.improbidade`, que até 2026-09-30 entrava lá como custo (R$ 1,00).
            'custo_captcha' => (float) env('CNJ_IMPROBIDADE_CUSTO_CAPTCHA', 0.015),
            // Sem bloco de seletores: o corpo sajax de `pesquisarRequeridoGetTabela` não tem os
            // ids do `?validar=form` (`#divTabelaProcesso`, `#divAvisoPesquisarRequerido`). O
            // CnjResultadoParser lê pela href das âncoras (`visualizar_condenacao.php` /
            // `visualizar_processo.php`) e pelo marcador `Nenhum Requerido encontrado` — contrato
            // medido em docs/provedores/cnj/cnj-improbidade.md.
            // Latência medida no 1º lote real — null = não medido (nunca estimativa).
            'latencia_p50_s' => env('CNJ_IMPROBIDADE_LATENCIA_P50_S') !== null ? (int) env('CNJ_IMPROBIDADE_LATENCIA_P50_S') : null,
            'latencia_p95_s' => env('CNJ_IMPROBIDADE_LATENCIA_P95_S') !== null ? (int) env('CNJ_IMPROBIDADE_LATENCIA_P95_S') : null,
        ],

        /*
         * Portal da Transparência (CGU) — API oficial de dados abertos, no lugar da revenda
         * InfoSimples nas 4 fontes de sanção. Recon: spec
         * `docs/superpowers/specs/2026-09-03-portal-transparencia-nativo-design.md` §3.
         *
         * 🔴 A API não valida a entrada: param errado devolve `200` + página global do acervo. O
         * `PortalTransparenciaProvider` confere registro a registro que o documento bate com o alvo.
         * Grátis, sem captcha, sem login (só o header `chave-api-dados`). Rate limit oficial: 400
         * req/min (06h–24h), 700 (00h–06h) → `403`/`429` tratados como retry com 1 backoff.
         *
         * Sem chave → as 4 fontes nascem `pronta() === false` no ramo nativo (nunca consulta sem
         * credencial). A chave de prod sob identidade da empresa é responsabilidade do Felipe.
         */
        'portal_transparencia' => [
            'base_url' => env('PORTAL_TRANSPARENCIA_BASE_URL', 'https://api.portaldatransparencia.gov.br/api-de-dados'),
            'api_key' => env('PORTAL_TRANSPARENCIA_API_KEY', ''),
            'timeout' => (int) env('PORTAL_TRANSPARENCIA_TIMEOUT', 30),
            // Pausa entre páginas da varredura. A CGU permite 400/min; 250ms é folgado.
            'pausa_ms' => (int) env('PORTAL_TRANSPARENCIA_PAUSA_MS', 250),
            // Teto duro de registros varridos. Pior caso real medido < 50; 2000 (≈134 páginas) é
            // folga. Acima disso o envelope sai com `_relacao_completa=false` ("constam pelo menos N").
            'max_registros' => (int) env('PORTAL_TRANSPARENCIA_MAX_REGISTROS', 2000),
            // Backoff (ms) após 403/429 antes da única re-tentativa da página.
            'backoff_ms' => (int) env('PORTAL_TRANSPARENCIA_BACKOFF_MS', 1200),
            // Teto de req/s do throttle do motor (a CGU permite 400/min ≈ 6,6/s). 0 = sem throttle.
            'rate_limit_por_segundo' => (int) env('PORTAL_TRANSPARENCIA_RPS', 6),
            // Latência medida no 1º lote real — null = não medido (nunca estimativa).
            'latencia_p50_s' => env('PORTAL_TRANSPARENCIA_LATENCIA_P50_S') !== null ? (int) env('PORTAL_TRANSPARENCIA_LATENCIA_P50_S') : null,
            'latencia_p95_s' => env('PORTAL_TRANSPARENCIA_LATENCIA_P95_S') !== null ? (int) env('PORTAL_TRANSPARENCIA_LATENCIA_P95_S') : null,

            /*
             * ═══ Comprovante OFICIAL: a página do PORTAL, impressa ═══
             *
             * A API acima é dado; isto é PAPEL. A CGU não emite certidão por estes cadastros, então
             * a peça de maior qualidade que a fonte admite é a página de detalhe da sanção no
             * portal HTML — a mesma que a revenda InfoSimples entregava como `site_receipt`.
             *
             * 🔴 Nasce DESLIGADO. Ligar significa: gastar ~US$ 0,002 de CapSolver por token de AWS
             * WAF, ocupar o contêiner de RPA por ~20 s e depender do proxy BR — tudo isso só no
             * desfecho POSITIVO, que nestas fontes é raro. Quem liga aceita esse custo.
             */
            'comprovante_oficial' => filter_var(env('PORTAL_TRANSPARENCIA_COMPROVANTE_OFICIAL', false), FILTER_VALIDATE_BOOLEAN),
            // Vida do cookie `aws-waf-token` no cache. Curta de propósito: ele vence sozinho e tem
            // orçamento de requisições, e token vencido custa uma ida e volta ao portal.
            'waf_token_ttl' => (int) env('PORTAL_TRANSPARENCIA_WAF_TTL', 300),
            // User-Agent do consumo. 🔴 O WAF pontua o UA junto do cookie: o padrão do cliente HTTP
            // (e o `HeadlessChrome` do chromium) leva 403 pelo MESMO IP em que um navegador passa.
            'user_agent' => env(
                'PORTAL_TRANSPARENCIA_USER_AGENT',
                'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0.0.0 Safari/537.36',
            ),
            // Teto de linhas lidas da busca do portal ao procurar a página de detalhe do alvo.
            'comprovante_max_linhas' => (int) env('PORTAL_TRANSPARENCIA_COMPROVANTE_MAX_LINHAS', 30),
            // Espera, no navegador, entre o `200` e o print: a página é SPA e o conteúdo chega por
            // AJAX. Curta demais imprime o esqueleto — um PDF que parece documento e não é.
            'comprovante_espera_ms' => (int) env('PORTAL_TRANSPARENCIA_COMPROVANTE_ESPERA_MS', 3500),
            'comprovante_timeout' => (int) env('PORTAL_TRANSPARENCIA_COMPROVANTE_TIMEOUT', 120),
        ],

        /*
         * TCU — webservices públicos oficiais, SEM AUTENTICAÇÃO, no lugar da revenda InfoSimples
         * de `certidao_tcu`, `tcu_cni_inidoneo` e `tcu_cni_inabilitado`. Medido ao vivo em
         * 2026-09-04 (`docs/plataforma/camada-consultas/fontes-sancao-caminho-proprio.md`).
         *
         * 🔴 `base_url_cni` NÃO valida corpo vazio: um POST sem filtro devolve a lista nacional
         * inteira. `TcuCertidoesProvider` nunca chama sem documento de 11/14 dígitos.
         */
        'tcu_certidoes' => [
            'base_url_certidoes' => env('TCU_CERTIDOES_BASE_URL', 'https://certidoes-apf.apps.tcu.gov.br/api/rest/publico/certidoes'),
            'base_url_cni' => env('TCU_CNI_BASE_URL', 'https://certidoes.apps.tcu.gov.br/api/publico'),
            'timeout' => (int) env('TCU_CERTIDOES_TIMEOUT', 30),
            // 🔴 Kill-switch do DOCUMENTO oficial, não da consulta. Desligado, as 3 fontes seguem
            // entregando veredito pelo caminho nativo e o comprovante volta a ser o sintético —
            // é a saída sem deploy caso o TCU mude o captcha ou o endpoint da certidão.
            'emitir_certidao' => filter_var(env('TCU_CERTIDOES_EMITIR_PDF', true), FILTER_VALIDATE_BOOLEAN),
            // Orçamento da prova de trabalho do captcha Altcha do portal de certidões (`AltchaPow`).
            // Medido no contêiner do app: ~10 s por emissão. O teto existe para que um aumento de
            // dificuldade na origem não prenda o worker — estourou, a consulta sai sem PDF.
            'pow_teto_segundos' => (int) env('TCU_CERTIDOES_POW_TETO_S', 45),
            'latencia_p50_s' => env('TCU_CERTIDOES_LATENCIA_P50_S') !== null ? (int) env('TCU_CERTIDOES_LATENCIA_P50_S') : null,
            'latencia_p95_s' => env('TCU_CERTIDOES_LATENCIA_P95_S') !== null ? (int) env('TCU_CERTIDOES_LATENCIA_P95_S') : null,
        ],

        'siam' => [
            'base_url' => env('SIAM_BASE_URL', 'https://www.siam.mg.gov.br/siam/processo'),
            'timeout' => (int) env('SIAM_TIMEOUT', 45),
            // Teto de cadastros de empreendedor cuja relação de processos é aberta. O mesmo
            // documento pode ter vários cadastros (filiais, municípios) e cada um é UMA requisição
            // a um servidor público. Acima do teto a relação de cadastros vem completa e o
            // detalhamento fica truncado, marcado no resultado — nunca some em silêncio.
            'max_empreendedores' => (int) env('SIAM_MAX_EMPREENDEDORES', 6),
            // Pausa entre requisições, em milissegundos. Educação com origem pública gratuita —
            // é o que mantém a porta aberta.
            'pausa_ms' => (int) env('SIAM_PAUSA_MS', 350),
        ],

        // SPU — cadastro de imóveis da União no ASP legado do SPUnet, caminho próprio da
        // `spu_dados_imoveis` (`SpuCadastroProvider`). Público, sem login e sem captcha; a URL do
        // portal novo (`patrimoniodetodos`, serviço 38) é só um link para cá. Ver
        // docs/provedores/spu/spu-dados-imoveis.md.
        'pge_sp' => [
            'base_url' => env('PGE_SP_BASE_URL', 'https://www.dividaativa.pge.sp.gov.br'),
            'timeout' => (int) env('PGE_SP_TIMEOUT', 20),
            'tentativas_captcha' => (int) env('PGE_SP_TENTATIVAS_CAPTCHA', 2),
            // O que UM token de reCAPTCHA v2 custa do nosso caixa, em R$ (vai para `provedor_custos`).
            'custo_captcha' => (float) env('PGE_SP_CUSTO_CAPTCHA', 0.02),
            // Tipos de débito cujo detalhe (lista de CDAs) é aberto; os demais saem pelo resumo.
            'max_tipos' => (int) env('PGE_SP_MAX_TIPOS', 10),
        ],
        'bombeiros_sp' => [
            'base_url' => env('BOMBEIROS_SP_BASE_URL', 'https://viafacil2.policiamilitar.sp.gov.br/sgsci/'),
            'timeout' => (int) env('BOMBEIROS_SP_TIMEOUT', 30),
            'tentativas_captcha' => (int) env('BOMBEIROS_SP_TENTATIVAS_CAPTCHA', 4),
            'custo_captcha' => (float) env('BOMBEIROS_SP_CUSTO_CAPTCHA', 0.01),
            // Códigos distintos do MESMO nome de logradouro a tentar (cada detalhe é um GET grátis).
            'max_candidatos' => (int) env('BOMBEIROS_SP_MAX_CANDIDATOS', 3),
        ],
        'cadin_sp' => [
            'base_url' => env('CADIN_SP_BASE_URL', 'https://www3.prefeitura.sp.gov.br/cadin/'),
            'timeout' => (int) env('CADIN_SP_TIMEOUT', 30),
            'tentativas_captcha' => (int) env('CADIN_SP_TENTATIVAS_CAPTCHA', 3),
            // O que UM desafio custa do nosso caixa no 2Captcha, em R$. Vai para `provedor_custos`
            // multiplicado pelas tentativas — nunca o preço de venda da fonte.
            'custo_captcha' => (float) env('CADIN_SP_CUSTO_CAPTCHA', 0.01),
        ],
        'siare_mg' => [
            'base_url' => env('SIARE_MG_PROTESTO_URL', 'https://www2.fazenda.mg.gov.br/sol/ctrl/SOL/DIVATIV/CONSULTA_001'),
            'timeout' => (int) env('SIARE_MG_TIMEOUT', 30),
        ],
        // SICAR — WFS público do GeoServer, caminho próprio da `car_imovel` (`SicarWfsProvider`).
        // Sem login, sem captcha; responde direto da VPS de SP (medido 2026-10-20).
        // `max_vertices`: acima disso a geometria não é guardada no resultado, só a contagem.
        'geo_publico' => [
            'timeout' => (int) env('CONSULTAS_GEO_PUBLICO_TIMEOUT', 20),
            'mapa_max_chamadas' => (int) env('CONSULTAS_GEO_MAPA_MAX_CHAMADAS', 80),
            'mapa_max_segundos' => (float) env('CONSULTAS_GEO_MAPA_MAX_SEGUNDOS', 75),
        ],
        'sicar_wfs' => [
            'base_url' => env('SICAR_WFS_BASE_URL', 'https://geoserver.car.gov.br/geoserver/sicar/wfs'),
            'timeout' => (int) env('SICAR_WFS_TIMEOUT', 30),
            'max_vertices' => (int) env('SICAR_WFS_MAX_VERTICES', 5000),
        ],
        // SICAR — demonstrativo pela consulta pública do car.gov.br (`SicarDemonstrativoProvider`).
        // reCAPTCHA v2: o token do 2Captcha levou 95 s na medição de 2026-10-20, daí o teto folgado.
        'sicar_demonstrativo' => [
            'base_url' => env('SICAR_DEMONSTRATIVO_BASE_URL', 'https://car.gov.br'),
            'timeout' => (int) env('SICAR_DEMONSTRATIVO_TIMEOUT', 30),
            'teto_captcha_segundos' => (int) env('SICAR_DEMONSTRATIVO_TETO_CAPTCHA', 150),
            // PDF oficial do demonstrativo: custa um SEGUNDO token (o primeiro serve só ao JSON) e
            // ~20 s de geração na origem. Provado em 2026-10-21.
            'pdf_oficial' => (bool) env('SICAR_DEMONSTRATIVO_PDF_OFICIAL', true),
            'timeout_pdf' => (int) env('SICAR_DEMONSTRATIVO_TIMEOUT_PDF', 60),
        ],
        'spu_cadastro' => [
            'base_url' => env('SPU_CADASTRO_BASE_URL', 'https://atendimentovirtual2.spu.planejamento.gov.br'),
            'timeout' => (int) env('SPU_CADASTRO_TIMEOUT', 30),
            // A ficha do imóvel principal já falhou uma vez em lote paralelo e abriu normal logo
            // depois (lote 814): uma retentativa, com pausa.
            'tentativas_ficha' => (int) env('SPU_CADASTRO_TENTATIVAS_FICHA', 2),
            'pausa_ms' => (int) env('SPU_CADASTRO_PAUSA_MS', 800),
        ],

        // INPI — busca pública de marcas por titular do pePI, caminho próprio da
        // `inpi_marcas_titular` (`InpiPepiProvider`). Login anônimo, sem captcha. Ver
        // docs/provedores/inpi/inpi-marcas-titular.md.
        'inpi_pepi' => [
            'base_url' => env('INPI_PEPI_BASE_URL', 'https://busca.inpi.gov.br/pePI'),
            'timeout' => (int) env('INPI_PEPI_TIMEOUT', 40),
        ],

        // BCB — consulta PÚBLICA do Sistema de Valores a Receber, caminho próprio da
        // `bcb_valores_receber` (`BcbSvrProvider`). Sem gov.br; captcha próprio de imagem resolvido
        // pelo 2Captcha (CapSolver acertou 0/6, 2Captcha 3/4 — medido em 2026-09-30). Ver
        // docs/provedores/banco-central/bcb-valores-receber.md.
        'bcb_svr' => [
            'base_url' => env('BCB_SVR_BASE_URL', 'https://valoresareceber.bcb.gov.br/publico/rest'),
            'timeout' => (int) env('BCB_SVR_TIMEOUT', 30),
            'tentativas_captcha' => (int) env('BCB_SVR_TENTATIVAS_CAPTCHA', 3),
            // O que UM desafio custa do nosso caixa no 2Captcha, em R$. Vai para `provedor_custos`
            // multiplicado pelas tentativas — nunca o preço de venda da fonte.
            'custo_captcha' => (float) env('BCB_SVR_CUSTO_CAPTCHA', 0.01),
        ],

        // Receita Federal: representações fiscais para fins penais (RFFP). Público, sem captcha; a página
        // entrega o cookie do balanceador e a consulta sem ele não responde. Relatório de empresa grande
        // levou 9 s na recon (22/12/2026). docs/provedores/receita-federal/rffp.md
        'rfb_rffp' => [
            'base_url' => env('RFB_RFFP_BASE_URL', 'https://servicos.receitafederal.gov.br/servico/rffp'),
            'timeout' => (int) env('RFB_RFFP_TIMEOUT', 60),
        ],

        // CDT — Certidão de Débitos Tributários da SEFAZ-MG. Origem PÚBLICA e gratuita, mas atrás
        // de login por CERTIFICADO A1 no handshake TLS (mTLS). Não passa por provedor nenhum: os
        // dois caminhos pela InfoSimples estão fechados (`620` faturado no GOV.BR, `604` na cifra
        // de parâmetros deles). Medição fim a fim: docs/plataforma/camada-consultas/sefaz-mg-cdt.md.
        //
        // ⚠️ São DOIS domínios e eles não são intercambiáveis: `acesso_url` é o Keycloak que
        // autentica (realm `extranet`), `base_url` é o portal que responde a consulta.
        'sefaz_mg' => [
            'base_url' => env('SEFAZ_MG_CDT_BASE_URL', 'https://cdt.fazenda.mg.gov.br'),
            'acesso_url' => env('SEFAZ_MG_ACESSO_URL', 'https://acesso.fazenda.mg.gov.br'),
            // Client PÚBLICO do OIDC (sem secret) — é o que a própria SPA usa.
            'client_id' => env('SEFAZ_MG_CDT_CLIENT_ID', 'cdt-frontend'),
            'timeout' => (int) env('SEFAZ_MG_TIMEOUT', 45),
            'user_agent' => env('SEFAZ_MG_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'),
        ],

        // CSF da SEFAZ-RS (CND estadual RS), portal público sem login. Contrato medido em 19/10/2026:
        // `docs/provedores/sefaz-rs/certidao-situacao-fiscal.md`. "Em processamento" repete o mesmo
        // pedido até `tentativas_processamento` vezes; à noite o portal pode levar horas, e aí `retry`.
        'sefaz_rs' => [
            'captcha_url' => env('SEFAZ_RS_CAPTCHA_URL', 'https://api2.sefaz.rs.gov.br/captcha/api/altcha/challenge'),
            'formulario_url' => env('SEFAZ_RS_CSF_FORMULARIO_URL', 'https://www.sefaz.rs.gov.br/sat/CertidaoSitFiscalSolic.aspx'),
            'pedido_url' => env('SEFAZ_RS_CSF_PEDIDO_URL', 'https://www.sefaz.rs.gov.br/sat/CertidaoSitFiscalSolic_result.aspx'),
            'timeout' => (int) env('SEFAZ_RS_TIMEOUT', 45),
            'tentativas_processamento' => (int) env('SEFAZ_RS_TENTATIVAS_PROCESSAMENTO', 4),
            'espera_processamento_s' => (int) env('SEFAZ_RS_ESPERA_PROCESSAMENTO_S', 15),
        ],

        // SEFAZ-GO — Certidão de Débitos (dívida ativa) no portal público. ASP clássico, sem login
        // e sem captcha; dois passos, e o primeiro (confirmação do nome) NÃO emite. Contrato medido
        // por GET público em 2026-10-30: `docs/provedores/sefaz-go/certidao-debitos.md`.
        'sefaz_go' => [
            'formulario_url' => env('SEFAZ_GO_FORMULARIO_URL', 'https://www.sefaz.go.gov.br/Certidao/Emissao/'),
            'pedido_url' => env('SEFAZ_GO_PEDIDO_URL', 'https://www.sefaz.go.gov.br/Certidao/Emissao/certidao.asp'),
            // Conferência pública por número da certidão (8 dígitos). Ainda não consumida pelo
            // provider: entra quando houver certidão nossa para conferir.
            'validacao_url' => env('SEFAZ_GO_VALIDACAO_URL', 'https://www.sefaz.go.gov.br/Certidao/Validacao/validar.asp'),
            // Única opção do formulário: `01` = Dívida Ativa. Tipo diferente volta `ERRO:7 EMISSAO
            // SUSPENSA PARA ESTE TIPO` (medido).
            'tipo_certidao' => env('SEFAZ_GO_TIPO_CERTIDAO', '01'),
            // 🔴 HIPÓTESE até o primeiro ato: o padrão que reconhece o desfecho "a origem respondeu
            // sobre o alvo mas não entrega o documento a terceiro". Em config porque muda sem deploy,
            // e porque errar para cá é inofensivo (não vira débito nem veredito) — errar para o outro
            // lado seria acusar quem não deve.
            'restrita_regex' => env('SEFAZ_GO_RESTRITA_REGEX', '/pr.pri[oa]\\s+contribuinte|apenas\\s+para\\s+o\\s+sujeito|procure\\s+a\\s+(?:reparti..o|delegacia)/iu'),
            'timeout' => (int) env('SEFAZ_GO_TIMEOUT', 45),
        ],

        // SEFAZ-MS — Certidão Tributária no PNDFIS. Portal público com captcha de IMAGEM próprio
        // (140×40, texto em minúsculas), resolvido por OCR comprado — a única das primeiras UFs
        // próprias que custa, e ainda assim ~16× mais barata que a revenda.
        // Contrato: `docs/provedores/sefaz-ms/certidao-debitos.md`.
        'sefaz_ms' => [
            'base_url' => env('SEFAZ_MS_BASE_URL', 'https://servicos.efazenda.ms.gov.br/pndfis'),
            // Só API: seleção explícita, sem cascata. Não habilita gate ou novas tarefas pagas.
            'ocr_api' => env('SEFAZ_MS_OCR_API', '2captcha'),
            'tentativas_captcha' => (int) env('SEFAZ_MS_TENTATIVAS_CAPTCHA', 3),
            'custo_captcha' => (float) env('SEFAZ_MS_CUSTO_CAPTCHA', 0.015),
            // 🔴 Dedup DA ORIGEM: quando o portal avisa que já existe certidão válida, reemitimos
            // aquela (`chavep`) em vez de gerar outra (`chave`). Desligar só para quem precisar de
            // documento novo de propósito — gerar sem necessidade é ato à toa.
            'reemitir_vigente' => (bool) env('SEFAZ_MS_REEMITIR_VIGENTE', true),
            // Hipótese datada, como em GO e BA: errar para cá é inofensivo (não vira débito).
            'restrita_regex' => env('SEFAZ_MS_RESTRITA_REGEX', '/pr.pri[oa]\\s+contribuinte|apenas\\s+para\\s+o\\s+sujeito|ag.ncia\\s+fazend.ria/iu'),
            'timeout' => (int) env('SEFAZ_MS_TIMEOUT', 60),
        ],

        // SEFAZ-MT — CND no servlet GeneXus público, atrás de um gate de captcha do WAF.
        // 🟢 R$ 0 por ato: o gate aceita **Altcha**, prova de trabalho que resolvemos em ~100 ms de
        // CPU, enquanto o navegador pagaria Turnstile ou reCAPTCHA v3.
        // Contrato medido em 2026-10-30: `docs/provedores/sefaz-mt/certidao-debitos.md`.
        // 🔴 A origem do MA NÃO serve o emissor do próprio certificado — o elo que falta vem do
        // AIA da folha e mora em `App\Support\Egresso\CadeiaIncompleta`, com verificação estrita.
        // Captcha de IMAGEM de 4 caracteres (RichFaces Paint2DResource), OCR comprado.
        // 🔴 PR: a melhor API de todas as UFs e o pior captcha. reCAPTCHA Enterprise v3 por
        // score, que SÓ é aceito pela saída residencial — do IP de datacenter a origem reprova a
        // reputação do egresso (medido no Projudi do TJPR, o mesmo estado). Assíncrono por
        // `tokenRequisicao`. Tudo medido por GET público em 31/10/2026, sem um POST.
        'sefaz_pr' => [
            'base' => env('SEFAZ_PR_BASE', 'https://cdwfazenda.paas.pr.gov.br/cdwportal'),
            'pagina' => env('SEFAZ_PR_PAGINA', 'https://cdwfazenda.paas.pr.gov.br/cdwportal/certidao/automatica'),
            'recaptcha_sitekey' => env('SEFAZ_PR_RECAPTCHA_SITEKEY', '6LefsvgrAAAAANMWBz5JPyq5K2Z9KyOR6lDKSR_8'),
            // A ação é parte da assinatura do token: lida do JS da origem, não inventada.
            'recaptcha_acao' => env('SEFAZ_PR_RECAPTCHA_ACAO', 'CDWPORTAL_automatica'),
            'custo_captcha' => (float) env('SEFAZ_PR_CUSTO_CAPTCHA', 0.02),
            // 🔴 Fica FALSO porque a nossa saída residencial recusa tunelar `.gov.br` (medido em
            // 31/10/2026: CONNECT 403 em todo host do domínio; `.jus.br` e `.org` passam). Ligar
            // só quando houver egresso que alcance `.gov.br` — hoje ligar isto é desligar o PR.
            'exige_residencial' => (bool) env('SEFAZ_PR_EXIGE_RESIDENCIAL', false),
            // Dedup da origem é um booleano no corpo: `false` reaproveita certidão vigente (que vem
            // com a data de expedição ORIGINAL, lição do MS), `true` força emissão nova.
            'nova_certidao' => (bool) env('SEFAZ_PR_NOVA_CERTIDAO', false),
            'espera_tentativas' => (int) env('SEFAZ_PR_ESPERA_TENTATIVAS', 6),
            'espera_intervalo_s' => (int) env('SEFAZ_PR_ESPERA_INTERVALO_S', 5),
            // Guarda o objeto `certidao` quando falta campo — cada ato do PR custa um token, e
            // adivinhar nome de campo saiu errado em cinco UFs seguidas.
            'guardar_resposta' => (bool) env('SEFAZ_PR_GUARDAR_RESPOSTA', true),
            // 🔴 A recusa ANTIAUTOMAÇÃO da origem, medida em 31/10/2026 no 3º ato: `403` com
            // "seu computador ou rede pode estar enviando consultas automatizadas". Existe para o
            // desfecho dizer a causa certa — não é indisponibilidade, e repetir só gasta token.
            'recusa_automacao_regex' => env('SEFAZ_PR_RECUSA_AUTOMACAO_REGEX', '/consultas\\s+automatizadas|automated\\s+queries|unusual\\s+traffic|tr.fego\\s+incomum/iu'),
            // ⚠️ HIPÓTESE até o 1º ato; errar para cá é inofensivo (não vira débito).
            'restrita_regex' => env('SEFAZ_PR_RESTRITA_REGEX', '/pr.pri[oa]\\s+contribuinte|agência\\s+(?:da\\s+)?receita|atendimento\\s+presencial/iu'),
            'timeout' => (int) env('SEFAZ_PR_TIMEOUT', 60),
        ],

        'sefaz_ma' => [
            'formulario_url' => env('SEFAZ_MA_FORMULARIO_URL', 'https://sistemas1.sefaz.ma.gov.br/certidoes/jsp/emissaoCertidaoNegativa/emissaoCertidaoNegativa.jsf'),
            'ocr_api' => env('SEFAZ_MA_OCR_API', '2captcha'),
            'tentativas_captcha' => (int) env('SEFAZ_MA_TENTATIVAS_CAPTCHA', 3),
            'custo_captcha' => (float) env('SEFAZ_MA_CUSTO_CAPTCHA', 0.015),
            'tamanho_captcha' => (int) env('SEFAZ_MA_TAMANHO_CAPTCHA', 4),
            // 🔴 O campo do documento TROCA DE NOME com o tipo (`inscricaoEstadual` 9 para IE →
            // `cpfCnpj` 14 para CPF/CNPJ), e os `id` do JSF são gerados: achamos por TAMANHO.
            'tamanho_minimo_documento' => (int) env('SEFAZ_MA_TAMANHO_MIN_DOCUMENTO', 9),
            'rotulo_submit' => env('SEFAZ_MA_ROTULO_SUBMIT', 'Emitir Certidão'),
            // ⚠️ As duas regex abaixo são HIPÓTESE até o 1º ato; errar para cá é inofensivo
            // (nenhuma vira débito nem veredito negativo).
            'captcha_recusado_regex' => env('SEFAZ_MA_CAPTCHA_RECUSADO_REGEX', '/c.digo\\s+(?:de\\s+)?(?:seguran.a|verifica..o)\\s+(?:inv.lido|incorreto)|captcha\\s+(?:inv.lido|incorreto)|imagem\\s+inv.lida/iu'),
            'restrita_regex' => env('SEFAZ_MA_RESTRITA_REGEX', '/pr.pri[oa]\\s+contribuinte|ag.ncia\\s+(?:fazend.ria|de\\s+rendas)|atendimento\\s+presencial/iu'),
            'guardar_tela_desconhecida' => (bool) env('SEFAZ_MA_GUARDAR_TELA', true),
            'timeout' => (int) env('SEFAZ_MA_TIMEOUT', 60),
        ],

        'sefaz_mt' => [
            'formulario_url' => env('SEFAZ_MT_FORMULARIO_URL', 'https://www.sefaz.mt.gov.br/cnd/certidao/servlet/ServletRotdAberto?origem=60'),
            'pedido_url' => env('SEFAZ_MT_PEDIDO_URL', 'https://www.sefaz.mt.gov.br/cnd/certidao/servlet/ServletRotdAberto'),
            'desafio_url' => env('SEFAZ_MT_DESAFIO_URL', 'https://www.sefaz.mt.gov.br/auth/captcha/api/altcha/challenge'),
            'validate_url' => env('SEFAZ_MT_VALIDATE_URL', 'https://www.sefaz.mt.gov.br/auth/captcha/validate'),
            // 🔴 Teto NOSSO para a prova de trabalho: o `maxnumber` vem da origem, e um valor
            // absurdo viraria worker preso queimando CPU. Nas amostras de 30/10 a origem pediu
            // 100.000 e a resposta saiu entre 41 e 65 mil iterações.
            'prova_maxima' => (int) env('SEFAZ_MT_PROVA_MAXIMA', 200000),
            // Ocultos do formulário; só entram se a página não trouxer os dela. A URL de entrada usa
            // `origem=60`, mas o POST manda 76 — não uniformizar.
            'origem' => env('SEFAZ_MT_ORIGEM', '76'),
            // 🔴 Etapas do servlet, medidas em 31/10/2026: 57 reimprime a vigente, 62 emite nova.
            'origem_reimpressao' => env('SEFAZ_MT_ORIGEM_REIMPRESSAO', '57'),
            'origem_nova' => env('SEFAZ_MT_ORIGEM_NOVA', '62'),
            // 🔴 MT é assíncrono: o POST abre um requerimento e a tela pede 15 s de espera. Voltas
            // e teto de espera são NOSSOS — o `content` do meta vem da origem e prenderia o worker.
            'espera_tentativas' => (int) env('SEFAZ_MT_ESPERA_TENTATIVAS', 4),
            'espera_maxima_s' => (int) env('SEFAZ_MT_ESPERA_MAXIMA_S', 20),
            // 🔴 Em MT o padrão é EMITIR NOVA, ao contrário do MS — e por medição, não por gosto:
            // o `origem=57` não devolve o PDF, abre um SEGUNDO formulário ("Selecione o tipo de
            // documento") que recomeça o fluxo, enquanto emitir nova é um re-POST só. Some-se a
            // isso que a reimpressão traz a data de expedição ORIGINAL (lição do MS, 30/10/2026) e
            // que o ato em MT custa R$ 0. Quem quiser a vigente põe `true` e implementa o 2º form.
            'reemitir_vigente' => (bool) env('SEFAZ_MT_REEMITIR_VIGENTE', false),
            'indice_modelo' => env('SEFAZ_MT_INDICE_MODELO', '19'),
            // Mesma hipótese datada de GO, BA e MS — errar para cá é inofensivo (não vira débito).
            'restrita_regex' => env('SEFAZ_MT_RESTRITA_REGEX', '/pr.pri[oa]\\s+contribuinte|apenas\\s+para\\s+o\\s+sujeito|ag.ncia\\s+fazend.ria/iu'),
            // 🔴 Identificação HONESTA, não disfarce: ver o docblock do cliente no provider.
            // Fingir Chrome fez o F5 da origem recusar todo pedido nosso até 31/10/2026.
            'user_agent' => env('SEFAZ_MT_USER_AGENT', 'OficialData/1.0 (+https://oficialdata.com.br)'),
            'timeout' => (int) env('SEFAZ_MT_TIMEOUT', 60),
        ],

        // SEFAZ-BA — Certidão Negativa de Débitos Tributários no DSCRE público. ASP.NET WebForms
        // (`__VIEWSTATE` + `__EVENTVALIDATION`), sem captcha; documento em PDF do Crystal Reports.
        // Contrato medido por GET público em 2026-10-30: `docs/provedores/sefaz-ba/certidao-debitos.md`.
        'sefaz_ba' => [
            'formulario_url' => env('SEFAZ_BA_FORMULARIO_URL', 'https://servicos.sefaz.ba.gov.br/sistemas/DSCRE/Modulos/Publico/EmissaoCertidao.aspx'),
            // Mesma hipótese datada do GO — ver a nota de `sefaz_go.restrita_regex`.
            'restrita_regex' => env('SEFAZ_BA_RESTRITA_REGEX', '/pr.pri[oa]\\s+contribuinte|apenas\\s+para\\s+o\\s+sujeito|inspetoria\\s+fazend.ria/iu'),
            'timeout' => (int) env('SEFAZ_BA_TIMEOUT', 60),
        ],

        // DataGEO — infraestrutura de dados espaciais da SEMIL/SIMA (IDE-SP), servida por
        // GeoServer. É a origem REAL do cadastro de áreas contaminadas que a CETESB divulga: o
        // domínio `cetesb.sp.gov.br` está atrás de AWS WAF Bot Control e responde `202` a tudo,
        // enquanto aqui o WFS é aberto — sem token, sem login, sem captcha. Contrato medido em
        // `docs/provedores/cetesb/cetesb-areas-contaminadas.md` (2026-08-26, R$ 0,00).
        //
        // 🔴 A URL é a do WORKSPACE (`/geoserver/datageo/ows`). O WFS GLOBAL (`/geoserver/wfs`)
        // está DESABILITADO e responde `Service WFS is disabled` — foi o que escondeu esta base
        // nas primeiras medições. Não "simplificar" a base_url.
        'datageo' => [
            'base_url' => env('DATAGEO_BASE_URL', 'https://datageo.ambiente.sp.gov.br/geoserver/datageo/ows'),
            'timeout' => (int) env('DATAGEO_TIMEOUT', 45),
            // Teto de feições DETALHADAS por consulta. A origem não pagina (`startIndex` estoura),
            // então o corte é o `count` do WFS — e `totalFeatures` continua trazendo o total real
            // do filtro, que é o que o resultado declara. Nome curto casa milhares (3.401 em
            // `%POSTO%`): sem teto, uma consulta traria 5,8 MB para dentro do resultado.
            'max_feicoes' => (int) env('DATAGEO_MAX_FEICOES', 200),
        ],
        // GeoSampa — GeoServer público do MUNICÍPIO de São Paulo (SMUL/Prodam). Irmão do `datageo`
        // no protocolo (WFS 2.0.0, sem token, R$ 0) e diferente na pergunta: aqui a consulta é
        // ESPACIAL — o SQL do imóvel vira geometria e se pergunta o que incide sobre ela.
        //
        // 🔴 A URL é a do subdomínio de DADO (`wfs.`). Os portais INTERATIVOS da Prodam
        // (`iptu.`, `duc.`, `geosampa.`, `itbi.`) estão atrás de F5 TSPD com desafio de imagem e
        // recusam cliente HTTP; medido em 2026-09-08. Não trocar por eles.
        'geosampa' => [
            'base_url' => env('GEOSAMPA_BASE_URL', 'http://wfs.geosampa.prefeitura.sp.gov.br/geoserver/geoportal/wfs'),
            'timeout' => (int) env('GEOSAMPA_TIMEOUT', 45),
            // Teto de feições DETALHADAS. `totalFeatures` continua trazendo o total real do filtro
            // espacial, então o corte aparece no resultado e nunca some em silêncio.
            'max_feicoes' => (int) env('GEOSAMPA_MAX_FEICOES', 200),
        ],
        // Direct Data v3 — 2º provedor. Cobre o que a InfoSimples não tem: veículo por CPF
        // nacional, varredura processual por parte, vínculo societário com entrada E saída.
        // Contrato: docs/provedores/directdata/README.md.
        //
        // 🔴 O token vai na QUERY STRING (apiKey/in:query, imposição do provedor). O
        // DirectDataProvider nunca loga a URL por causa disso.
        // AppConsultaAi — contrato: docs/provedores/appconsultaai/README.md. Bearer; token só no .env.
        'appconsultaai' => [
            'base_url' => env('APPCONSULTAAI_BASE_URL', 'https://appconsultaai.com/api/v1'),
            'token' => env('APPCONSULTAAI_TOKEN'),
            'timeout' => (int) env('APPCONSULTAAI_TIMEOUT', 60),
            'precos' => [],     // slug => centavos (tarefas seguintes)
            'consultas' => [],  // chave de fonte => slug (tarefas seguintes)
        ],

        // Sollos Consultas — contrato: docs/provedores/sollos/README.md. Token fixo do painel
        // (`sk_…`) no header `x-access-token`; o `slug` da fonte é o id numérico da consulta.
        'sollos' => [
            'base_url' => env('SOLLOS_BASE_URL', 'https://api.sollosconsultas.vanced.tec.br'),
            'token' => env('SOLLOS_TOKEN'),
            'timeout' => (int) env('SOLLOS_TIMEOUT', 60),
            'polling_tentativas' => (int) env('SOLLOS_POLLING_TENTATIVAS', 15),
            'polling_segundos' => (int) env('SOLLOS_POLLING_SEGUNDOS', 2),
            // Id da consulta por chave de fonte (conferido em `GET /consultas`, 2026-10-07).
            'consultas' => [
                'protestos' => '217',
                // CADIN Nacional (dívida ativa União/FGTS/Previdência/BB/Bacen/ANM), Fase A 2026-10-07.
                'cadin_nacional_pf' => '52',
                'cadin_nacional_pj' => '59',
                // Crédito (bureau), Fase A 2026-10-07 — docs/provedores/sollos/credito-avulsas.md.
                'credito_score_pf' => '49',
                'credito_score_pj' => '88',
                'serasa_pf' => '128',
                'serasa_pj' => '149',
                'cadastro_quod_pf' => '118',
                'cadastro_quod_pj' => '119',
                'quod_restritivo_acoes_pf' => '32',
                'quod_restritivo_acoes_pj' => '34',
                'renda_presumida' => '83',
            ],
            // Preço de tabela da conta por id (R$), para o ledger de custo do provedor.
            'precos' => ['217' => 1.80, '52' => 0.19, '59' => 0.19,
                '49' => 0.89, '88' => 1.29, '118' => 0.59, '119' => 0.79, '83' => 0.12,
                '32' => 0.69, '34' => 0.89, '128' => 4.90, '149' => 5.49],

            /*
             * 🔴 O `400` que é falha NOSSA, não do alvo — assinaturas no corpo da resposta.
             *
             * O `400` normal da Sollos é sobre o ALVO (CPF malformado, parâmetro faltando), e por
             * isso ele é `erro_participante`: alguém respondeu recusando os dados, e cobrar é
             * justo. Mas a origem usa o MESMO código para dizer que a consulta está desligada ou
             * sem saldo na NOSSA conta — aí o alvo não tem defeito nenhum, nada foi perguntado
             * sobre ele, e `erro_participante` (que não estorna) deixava o cliente pagando pela
             * nossa configuração. Medido no lote #1110 (2026-11-11): id #39 (protestos resumo, PF)
             * devolveu "Esta consulta está desativada." e R$ 1,49 ficaram cobrados.
             *
             * Casando aqui, a resposta vira `fatal`: estorna no fechamento do lote
             * (`ResultadoFonte::ehFalhaEstornavel`) e abre o breaker, que tira a fonte da venda
             * enquanto o id seguir desligado no painel.
             *
             * ⚠️ **ALLOWLIST de falha nossa, não denylist de erro do alvo** — mesma direção (e
             * mesmo motivo) de `falha_tecnica_612`. Assinatura ampla demais transformaria "CPF
             * inválido" em estorno, que é o erro simétrico. Comparação sem acento e sem caixa.
             */
            'falha_nossa_400' => [
                'consulta esta desativada',
                'consulta desativada',
                'consulta nao habilitada',
                'consulta inativa',
                'sem permissao para esta consulta',
                'saldo insuficiente',
                'credito insuficiente',
                'creditos insuficientes',
            ],
        ],
        'directdata' => [
            'base_url' => env('DIRECTDATA_BASE_URL', 'https://apiv3.directd.com.br'),
            'token' => env('DIRECTDATA_TOKEN'),
            'timeout' => (int) env('DIRECTDATA_TIMEOUT', 60),
            'timeout_por_slug' => [],
            // Sem limite documentado; 2 rps é chute conservador até medir.
            'rate_limit_por_segundo' => (float) env('DIRECTDATA_RPS', 2),
        ],
        'infosimples' => [
            'base_url' => env('INFOSIMPLES_BASE_URL', 'https://api.infosimples.com/api/v2/consultas'),
            'token' => env('INFOSIMPLES_TOKEN'),
            'timeout' => (int) env('INFOSIMPLES_TIMEOUT', 120),

            // Timeout MAIOR para slugs cuja origem é reconhecidamente lenta. O default de 120s
            // derrubava `ibama/autuacoes` por 605 (timeout) sem culpa da integração: a média
            // medida no painel em 2026-07-29 foi de 212,9s. Teto da InfoSimples é 600s.
            // ⚠️ O HTTP local usa este valor + 10s, e o worker roda com --timeout=600 — manter
            // qualquer entrada aqui confortavelmente abaixo de 590.
            'timeout_por_slug' => [
                'ibama/autuacoes' => (int) env('INFOSIMPLES_TIMEOUT_IBAMA_AUTUACOES', 300),
                // Média medida no painel: 155,3 s — acima do default de 120 s, que devolveria
                // `605` (timeout) num pedido que a origem estava processando normalmente.
                // 300s NÃO bastou: medido `605` em 2026-08-11 com `code_message` "A consulta não foi
                // realizada dentro do tempo de limite de timeout especificado" (não faturado). A doc
                // dava média de 155,3s, mas o cartório passa disso.
                //
                // 540 e não o teto (clamp 580 / InfoSimples 600) por causa da cadeia de timeouts:
                // o provider soma 10s ao valor (550s de HTTP) e o worker roda com `--timeout=600`.
                // Se o JOB estourar 600s, o worker o mata e o Laravel o repete (`$tries = 3`) —
                // e repetir `matric/pedido` protocola outro ato no cartório e paga outro emolumento.
                // Os 50s de folga são para o resto do job (gravação, notificação) caber antes disso.
                // `DB_QUEUE_RETRY_AFTER=1000` no .env mantém a ordem correta: retry_after > worker.
                'registradores/matric/pedido' => (int) env('INFOSIMPLES_TIMEOUT_REGISTRADORES_PEDIDO', 540),
                // Mesmo portal, mesmo risco, e aqui o emolumento é 3,3× maior (R$ 76,98). O
                // `certid/pedido` é ASSÍNCRONO (a certidão sai em 4 h úteis), então deve responder
                // mais rápido que o irmão — mas isso é hipótese, e cair no default de 120 s
                // devolveria `605` num pedido que a origem PROTOCOLOU: emolumento gasto e
                // `numero_pedido` perdido, sem rota de recuperação (não existe `certid/lista`).
                // Igualado ao irmão até haver medição real.
                'registradores/certid/pedido' => (int) env('INFOSIMPLES_TIMEOUT_REGISTRADORES_CERTID', 540),
                // Etapa 2 do TJSP: estourou o default e voltou `605` em 2026-07-31 (o `605` não
                // cobra, mas queima uma conferência do backoff sem entregar nada). A etapa 1 do
                // mesmo tribunal responde normal — é o `obter` que é lento.
                'tribunal/tjsp/obter-cert-1grau' => (int) env('INFOSIMPLES_TIMEOUT_TJSP_OBTER', 300),
            ],
            'tries' => (int) env('INFOSIMPLES_TRIES', 3),
            'rate_limit_por_segundo' => (float) env('INFOSIMPLES_RATE_LIMIT', 1),
        ],
    ],

    // Credencial GOV.BR de SISTEMA (fase de validação apenas). As fontes GOV.BR (SIGEF, situação
    // fiscal PF) exigem login_cpf+login_senha do SOLICITANTE em cada chamada. Enquanto a custódia
    // por-usuário (cert A1) não existe, uma credencial única de sistema roda a feature para smoke.
    // NUNCA hardcodar a senha: fica só no .env do host (fora do git). Sem credencial, as fontes
    // GOV.BR ficam INDISPONÍVEL (não chamam, não cobram).
    // MIGRAÇÃO: quando a captura de cert A1 por usuário existir, trocar a origem de login_* aqui
    // por pkcs12_cert/pkcs12_pass do usuário — a Fonte não muda, só a fonte da credencial.
    'govbr' => [
        'login_cpf' => env('CONSULTAS_GOVBR_LOGIN_CPF'),
        'login_senha' => env('CONSULTAS_GOVBR_LOGIN_SENHA'),
    ],

    // Certificado digital A1 de SISTEMA — o PAR ALTERNATIVO ao login GOV.BR.
    //
    // 🔴 A InfoSimples aceita **um dos dois pares** nas origens que exigem login:
    // `login_cpf`+`login_senha` OU `pkcs12_cert`+`pkcs12_pass`. Não é preferência estética — o
    // GOV.BR exige AUTORIZAÇÃO MANUAL uma vez por portal (`620` billable até o titular autorizar:
    // SEFAZ-MG em 2026-08-28, MTE antes disso), e cada portal novo repete a dança. O certificado
    // autentica direto, sem consentimento.
    //
    // ⚠️ Aqui o certificado autentica QUEM PERGUNTA, não o alvo — que segue em `cnpj`/`cpf`. Serve
    // para consultar terceiros. **Não serve para `receita_situacao_fiscal`**: o e-CAC só entrega a
    // situação do TITULAR do certificado (ou de quem tem procuração), e esse caminho precisa do A1
    // do próprio cliente, que é o desenho que o clearance já tem
    // (`CertificadoDigitalService::materialParaConsulta`).
    //
    // 🔴 NASCE DESLIGADO, de propósito. O encoding do `pkcs12_cert` (base64 do `.pfx`) está em
    // produção no clearance desde 2026-07-13 **sem confirmação do fornecedor** e com zero
    // certificados cadastrados — nunca foi exercido. Ligar 13 fontes sobre uma suposição não
    // medida é o erro que o fallback silencioso de lá esconde. Ligar só depois do smoke real.
    'certificado_a1' => [
        'ativo' => filter_var(env('CONSULTAS_A1_ATIVO', false), FILTER_VALIDATE_BOOLEAN),
        // Caminho relativo ao disk `local` (raiz `storage/app/private`).
        'caminho' => env('CONSULTAS_A1_PFX'),
        'senha' => env('CONSULTAS_A1_SENHA'),
    ],

    // Credencial do portal RI Digital do ONR (`registradores/*`) — conta do PRÓPRIO OficialData.
    //
    // 🔴 **SÃO DUAS CONTAS desde 2026-09-12, e só uma delas está ligada.**
    //
    // | Conta | Entra por | Protocola? | Saldo |
    // |---|---|---|---|
    // | pessoal, de TERCEIRO (as chaves abaixo) | e-mail + senha (`saec`) | não — só LÊ | é quem tem |
    // | PJ da OficialData | e-CNPJ A1 (`corporativo`) | sim | R$ 0 |
    //
    // A conta PESSOAL é medida, não suposta: `#lblNomeUsuario` traz nome de pessoa física e
    // `get_user_permissions` carimba `autenticacaoVia: "EmailSenha"` com perfil "Cidadão" — 12
    // permissões, **nenhuma de criar pesquisa**. Por isso protocolar por ela depende de sessão de
    // login forte importada por humano (`rpa:sessao-importar`).
    //
    // A conta PJ foi criada e autenticada em 2026-09-12 com o e-CNPJ `F D D SERVICOS LTDA:
    // 63112970000107` (o MESMO .pfx que já serve gov.br e JUCESP por mTLS, válido até 24/08/2027).
    // Ela resolve o gate de protocolo — e nasceu com **R$ 0**.
    //
    // ✅ DECIDIDO (2026-08-29, reafirmado em 2026-09-12): vira quando o saldo da pessoal acabar,
    // e não antes. Virar com a PJ zerada manda todo pedido para a fila de crédito e deixa os
    // R$ 97,74 restantes presos na conta velha. Ordem da virada — depositar, virar, reciclar — e
    // checklist completo: docs/provedores/onr/onr-ridigital.md §2.6.
    //
    // NÃO é GOV.BR: `608` em `registradores/info-conta` provou que a credencial de sistema GOV.BR
    // não abre este portal. Ao contrário das demais fontes, aqui a conta é NOSSA por decisão de
    // produto (2026-08-07): compramos e revendemos, e o emolumento do cartório sai dos créditos
    // pré-pagos DESTA conta — logo transita pelo nosso saldo e exige cobrança antes de protocolar.
    // Os termos do portal não proíbem isso (as cláusulas de revenda e de robôs são escopadas no
    // relatório do CNM e no "Validar Certidão"); ver docs/verticais/advocacia/expansao-endpoints-sp-brasil.md §F6.
    // NUNCA hardcodar a senha: fica só no .env do host (fora do git). Sem credencial, as fontes
    // `registradores/*` ficam INDISPONÍVEL (não chamam, não cobram, não protocolam pedido pago).
    'registradores' => [
        // Cadeia dominial (tipo 18), BETA: docs/provedores/onr/cadeia-dominial.md. Desligada por padrão;
        // o robô tem portão próprio (`RPA_ONR_CADEIA_PERMITIR`).
        'cadeia_dominial' => [
            'habilitado' => (bool) env('CONSULTAS_REGISTRADORES_CADEIA_DOMINIAL_HABILITADO', false),
        ],
        // Pesquisa qualificada (F2, docs/provedores/onr/f4-f5-multi-uf-e-qualificada.md). Tudo fechado por
        // padrão: a tela só abre com `habilitado`, só para admin enquanto `somente_admin`, e o modo vigiado
        // limita os pedidos pagos em voo (-1 = sem limite). O robô tem portão próprio (`RPA_ONR_CE_PERMITIR`).
        // Certidões por tipo do RI Digital (ônus, vintenária, transcrição etc.), F2a: só o modo tabelado.
        // docs/provedores/onr/produtos-novos.md. Fechado por padrão; o robô tem `RPA_ONR_CERTIDAO_TIPOS_PERMITIR`.
        'certidoes_tipo' => [
            'habilitado' => (bool) env('CONSULTAS_REGISTRADORES_CERTIDOES_TIPO_HABILITADO', false),
            'somente_admin' => (bool) env('CONSULTAS_REGISTRADORES_CERTIDOES_TIPO_SOMENTE_ADMIN', true),
            // Envios pagos ainda sem protocolo ao mesmo tempo; a emissão no cartório não conta. -1 = sem limite.
            'limite_pedidos' => (int) env('CONSULTAS_REGISTRADORES_CERTIDOES_TIPO_LIMITE', 10),
            // Desde 07/12/2026 o limite conta só os TRAVADOS: sem protocolo há mais que isto, ou em
            // conferência humana. A fila normal do robô (minutos por pedido) não segura vaga.
            'travado_minutos' => (int) env('CONSULTAS_REGISTRADORES_CERTIDOES_TIPO_TRAVADO_MINUTOS', 30),
            'validade_cotacao_minutos' => 60,
            // Trava POR PRODUTO dentro da família aberta: chave aqui fica "Em breve", fora da tela e sem
            // cotação. Quesitos e negativa de penhor (03/12/2026) nascem fechadas até o OK do Felipe;
            // abrir = linha vazia (ou sem elas) no `.env` + `config:cache` + workers.
            'fechadas' => array_values(array_filter(array_map('trim', explode(',', (string) env(
                'CONSULTAS_REGISTRADORES_CERTIDOES_TIPO_FECHADAS',
                'registradores_certidao_quesitos,registradores_certidao_negativa_penhor,registradores_certidao_usucapiao'))))),
        ],
        // e-Protocolo (RI Digital): tela própria, fechado por padrão; o robô tem `RPA_ONR_EP_PERMITIR`.
        'eprotocolo' => [
            'habilitado' => (bool) env('CONSULTAS_REGISTRADORES_EPROTOCOLO_HABILITADO', false),
            'somente_admin' => (bool) env('CONSULTAS_REGISTRADORES_EPROTOCOLO_SOMENTE_ADMIN', true),
        ],
        // Monitor registral (RI Digital): tela própria, fechado por padrão; o robô tem `RPA_ONR_MR_PERMITIR`.
        'monitor' => [
            'habilitado' => (bool) env('CONSULTAS_REGISTRADORES_MONITOR_HABILITADO', false),
            'somente_admin' => (bool) env('CONSULTAS_REGISTRADORES_MONITOR_SOMENTE_ADMIN', true),
        ],
        // Pesquisa prévia NACIONAL (F4): vários estados num pedido, tela própria. Fechada por padrão.
        // docs/provedores/onr/f4-f5-multi-uf-e-qualificada.md
        'previa_nacional' => [
            'habilitado' => (bool) env('CONSULTAS_REGISTRADORES_PREVIA_NACIONAL_HABILITADO', false),
            'somente_admin' => (bool) env('CONSULTAS_REGISTRADORES_PREVIA_NACIONAL_SOMENTE_ADMIN', true),
        ],
        'qualificada' => [
            'habilitado' => (bool) env('CONSULTAS_REGISTRADORES_QUALIFICADA_HABILITADO', false),
            'somente_admin' => (bool) env('CONSULTAS_REGISTRADORES_QUALIFICADA_SOMENTE_ADMIN', true),
            // Envios pagos ainda sem protocolo ao mesmo tempo; o protocolado não conta. -1 = sem limite.
            'limite_pedidos' => (int) env('CONSULTAS_REGISTRADORES_QUALIFICADA_LIMITE', 10),
            'travado_minutos' => (int) env('CONSULTAS_REGISTRADORES_QUALIFICADA_TRAVADO_MINUTOS', 30),
            'validade_cotacao_minutos' => 60,
        ],
        'direta' => [
            'protocolo' => [
                'matricula' => (bool) env('CONSULTAS_REGISTRADORES_MATRICULA_DIRETA_PROTOCOLO', false),
                // Pedido próprio da certidão de inteiro teor; o robô também tem portão próprio.
                // Contrato e liberação: docs/provedores/onr/pedido-proprio-certidao-plano.md.
                'certidao' => (bool) env('CONSULTAS_REGISTRADORES_CERTIDAO_DIRETA_PROTOCOLO', false),
            ],
            'matricula' => ['cadencia_minutos' => [1, 2, 5, 10, 30], 'max_verificacoes' => 48],
            // Piloto encerrado em 19/10/2026: emissão aberta às contas habilitadas, sem teto total.
            // Um limite >= 0 ainda permite operação vigiada; cheio, recusa sem chamar a revenda.
            'certidao' => [
                'limite_pedidos' => (int) env('CONSULTAS_REGISTRADORES_CERTIDAO_LIMITE_PEDIDOS', -1),
                'somente_admin' => (bool) env('CONSULTAS_REGISTRADORES_CERTIDAO_SOMENTE_ADMIN', false),
            ],
        ],
        'login' => env('CONSULTAS_REGISTRADORES_LOGIN'),
        'senha' => env('CONSULTAS_REGISTRADORES_SENHA'),

        // `tipo_login`: **`saec`** (conta padrão, é o default da API) ou **`corporativo`** (área
        // restrita). Contrato colado em docs/provedores/infosimples/registradores-matric.md em 2026-08-10.
        // Vazio = não vai no payload, e a API assume `saec` — que é o caso da conta de teste atual.
        // ⚠️ Na virada este valor vira `corporativo` E o saldo deixa de vir no `info-conta` (a doc
        // diz que conta corporativa não expõe créditos). Isso **já está coberto**: quem responde
        // pelo saldo é o `SaldoProvedorService`, que lê o portal por RPA e cai no derivado
        // (marco − gasto) quando a leitura falha — nada depende do `info-conta`. O que NÃO pode
        // faltar é registrar um marco novo logo após a virada: o marco vigente é da conta velha, e
        // derivar o saldo da PJ a partir dele é inventar dinheiro.
        'tipo_login' => env('CONSULTAS_REGISTRADORES_TIPO_LOGIN', ''),

        // Certificado A1 (e-CNPJ) da NOSSA conta PJ no RI Digital.
        //
        // 🔴 **A conta PJ não tem senha** (decisão do Felipe, 2026-09-12) — e é assim que fica. O
        // certificado não é "o modo preferido": é o ÚNICO. `CredencialRegistradores` já trata isso
        // sem mudança: com certificado configurado, o par e-mail/senha não é enviado.
        //
        // ⚠️ Preencher estas duas chaves **vira a conta** para todas as fontes `registradores/*`,
        // na hora, sem deploy. Não é ensaio: é a virada. Preencher junto com
        // `CONSULTAS_REGISTRADORES_TIPO_LOGIN=corporativo`, `RPA_ONR_MODO=certificado` e
        // `RPA_ONR_CONTA` — os quatro, ou as fontes e o RPA passam a falar de contas diferentes.
        //
        // 🔴 Credencial de SISTEMA, não do cliente. O `CertificadoDigitalService` guarda o
        // certificado DO CLIENTE por `cliente_id` (clearance); este é o da OficialData, e por isso
        // vem de config e não do banco: o pedido represado por falta de crédito pode esperar dias,
        // e credencial copiada para dentro de um pedido persistido envelhece.
        //
        // `caminho` aponta para o `.pfx` no disco do servidor (fora de `public/`, óbvio). Quando os
        // dois estão preenchidos, a credencial vai como `pkcs12_cert` (base64) + `pkcs12_pass` e o
        // e-mail/senha deixa de ser enviado — a API aceita um OU outro.
        'certificado_caminho' => env('CONSULTAS_REGISTRADORES_CERT_CAMINHO', ''),
        'certificado_senha' => env('CONSULTAS_REGISTRADORES_CERT_SENHA', ''),

        // Finalidade DECLARADA ao cartório, não preferência técnica: 1 = avaliação de crédito/
        // solvência; 2 = investigação jurídica sobre o imóvel e sua titularidade; 3 = o solicitante
        // É titular de direito real sobre o imóvel.
        // 🔴 `3` fora do default de propósito: due diligence de imóvel de terceiro não é titularidade,
        // e marcar 3 seria declaração falsa feita em nome do cliente. O caso do vertical é o 2.
        'finalidade_padrao' => (int) env('CONSULTAS_REGISTRADORES_FINALIDADE', 2),

        // Cache da cotação de emolumento (horas). Longo de propósito: a tabela é fixada por lei e
        // muda no máximo 1×/ano, e cada cotação custa 5 requisições à página pública do portal.
        'cotacao_cache_horas' => (int) env('CONSULTAS_REGISTRADORES_COTACAO_CACHE_HORAS', 168),

        // Por quantos dias um pedido bloqueia a próxima venda do MESMO imóvel (o portal recusa um
        // segundo pedido enquanto o anterior está vigente, e a recusa é faturada).
        // 🔴 **Suposição, não medição.** O link do documento expira em ~7 dias e o default segue
        // essa pista; ninguém mediu a vigência real do bloqueio. Para mais recusa venda legítima,
        // para menos reabre o ciclo cobrar-recusar-estornar dos lotes #298 a #300. Fica em config
        // para o número mudar sem deploy no dia em que alguém medir.
        //
        // ✅ **Piso medido: ≥ 19 h 20 DEPOIS DA ENTREGA.** A matrícula 21916 teve o PDF baixado às
        // 03h50 de 11/08 e mesmo assim foi recusada com `620` às 16h32, 18h04 e 23h10 do mesmo dia.
        // Ou seja, "vigente" no ONR **não** é "em processamento": o bloqueio sobrevive à entrega do
        // documento. Por isso o gate ignora o estado do pedido e olha só a data — mudar isso para
        // "libera quando concluir" reabriria o ciclo na primeira venda.
        'janela_bloqueio_dias' => (int) env('CONSULTAS_REGISTRADORES_JANELA_BLOQUEIO_DIAS', 7),

        // Emolumento ESTIMADO da visualização, em reais. Só dimensiona o depósito que o admin
        // precisa fazer para liberar a fila — nunca é o preço cobrado do cliente.
        // Medido em 2026-08-11 (Taquaritinga/SP): cobrado R$ 23,08 onde a página pública de taxas
        // dizia R$ 22,67. O default fica ACIMA do medido de propósito: subestimar faz o admin
        // depositar de menos e a fila parar de novo na primeira tentativa.
        'emolumento_estimado_visualizacao' => (float) env(
            'CONSULTAS_REGISTRADORES_EMOLUMENTO_ESTIMADO',
            25.00,
        ),

        // ------------------------------------------------------- certidão de inteiro teor

        // Mesmo papel do estimado da visualização, para a fila de crédito. Medido em 2026-08-12
        // (Taquaritinga/SP): cobrado **R$ 76,98**, exatamente o que a página pública de taxas dizia
        // — diferente da visualização, onde tabela e cobrança divergiram. Default acima do medido.
        'emolumento_estimado_certidao' => (float) env(
            'CONSULTAS_REGISTRADORES_EMOLUMENTO_ESTIMADO_CERTIDAO',
            80.00,
        ),

        // Expediente do cartório. Previsão e conferências da revenda correm dentro desta janela.
        // A conferência própria contínua é exceção: lê o portal em segundos corridos, inclusive
        // fora do expediente, sem alterar o prazo útil da emissão. Ver `ExpedienteCartorio`
        // e as fontes (tabela do portal,
        // Provimento 149/CNJ/2023 art. 327, NSCGJ-SP).
        // 🔴 9h–16h é o padrão do RI paulista, não uma constante: a NSCGJ delega o horário ao juízo
        // competente "atendidas as peculiaridades locais", e Taquaritinga não publica o dela. Errar
        // para MENOS (janela mais curta que a real) só adia conferência; errar para MAIS gasta
        // R$ 0,20 por chamada com o cartório fechado.
        'expediente' => [
            'timezone' => env('CONSULTAS_REGISTRADORES_EXPEDIENTE_TZ', 'America/Sao_Paulo'),
            'inicio' => env('CONSULTAS_REGISTRADORES_EXPEDIENTE_INICIO', '09:00'),
            'fim' => env('CONSULTAS_REGISTRADORES_EXPEDIENTE_FIM', '16:00'),
            'dias' => [1, 2, 3, 4, 5],
            // Feriados NACIONAIS já entram por padrão (fixos + os móveis derivados da Páscoa).
            // Aqui vão só os estaduais/municipais que alguém medir, no formato `YYYY-MM-DD`.
            'feriados' => [],
        ],

        // Minutos ÚTEIS até a 1ª conferência da etapa 2, e entre uma conferência e a próxima.
        //
        // 🔴 Era 240 (a promessa inteira de 4 h úteis) e isso escondia entrega pronta: o
        // P26080439871D estava disponível às 11h34 e a agenda só olharia depois. Como o relógio
        // agora só anda com o cartório ABERTO, conferir de 30 em 30 min custa no máximo o mesmo
        // teto de sempre (`certidao_max_verificacoes` × R$ 0,20 = R$ 4,00) contra ~R$ 20 de margem,
        // e a certidão aparece na meia hora seguinte à emissão em vez de horas depois.
        'certidao_prazo_inicial_minutos' => (int) env(
            'CONSULTAS_REGISTRADORES_CERTIDAO_PRAZO_INICIAL',
            30,
        ),

        // Prazo PUBLICADO pela origem, em minutos úteis: a tabela do portal diz
        // `4 HORA(S) ÚTIL(EIS)` para `Matrícula - Inteiro Teor` pedida por matrícula. É o que a
        // tela promete ao cliente — muda quando a origem mudar, não quando a nossa agenda mudar.
        'certidao_prazo_entrega_minutos' => (int) env(
            'CONSULTAS_REGISTRADORES_CERTIDAO_PRAZO_ENTREGA',
            240,
        ),

        // Teto de conferências antes de desistir.
        // 🔴 Se a janela esgotar antes da emissão, o motor falha e estorna o cliente com o
        // emolumento de R$ 76,98 JÁ GASTO e não devolvido pelo cartório — prejuízo nosso, e o
        // documento chega sem ninguém buscar. Por isso o teto é generoso.
        // O FIM DE SEMANA deixou de ditar o número: com o relógio de expediente, sábado e domingo
        // não consomem conferência nenhuma. 24 × 30 min úteis = 12 h de expediente, 3× a promessa
        // de 4 h úteis da origem. Pior caso R$ 4,80 de chamadas, muito mais barato que um
        // emolumento perdido; o caso normal gasta poucas.
        'certidao_max_verificacoes' => (int) env(
            'CONSULTAS_REGISTRADORES_CERTIDAO_MAX_VERIFICACOES',
            24,
        ),

        // Degrau longo do backoff, em minutos ÚTEIS: depois de estourado o prazo publicado, espaça
        // as conferências para esticar a janela sem gastar o teto.
        'certidao_intervalo_longo_minutos' => (int) env(
            'CONSULTAS_REGISTRADORES_CERTIDAO_INTERVALO_LONGO',
            60,
        ),

        // Emolumento que alimenta o PISO da vitrine ("a partir de"), nunca a cobrança — quem cobra
        // é `precoPara()`, cotado no cartório real.
        // 🔴 É o valor MEDIDO em Taquaritinga/SP (2026-08-12). A versão anterior derivava do
        // emolumento de visualização mais barato ÷ 0,30 e produzia R$ 54,00 de piso contra R$ 98,00
        // cobrados — o cliente escolhia pelo número da vitrine e via o dobro no carrinho.
        // Mover para outra praça só quando houver certidão MEDIDA mais barata.
        'emolumento_referencia_certidao' => (float) env(
            'CONSULTAS_REGISTRADORES_EMOLUMENTO_REFERENCIA_CERTIDAO',
            76.98,
        ),
    ],

    // Liga/desliga do provider InfoSimples: enquanto false, as fontes InfoSimples
    // não são consultadas. Ligar só após pagar/validar o InfoSimples e confirmar o
    // estorno preciso por fonte. ENV: CONSULTAS_INFOSIMPLES_ATIVO.
    /*
     * ═══ Reuso da certidão VIGENTE que o cliente já tem ═══
     *
     * 🔴 É otimização de RELÓGIO, não de custo. A CND Federal pelo robô próprio leva 155–386 s
     * (SPA Angular + hCaptcha probabilístico) e a certidão vale 180 dias: quando o usuário já tem
     * uma válida no acervo, reemitir gasta minutos de espera dele para produzir documento idêntico
     * ao que ele já tinha. `CertidaoVigenteReuso` entrega a do acervo e **cobra normalmente** — o
     * cliente comprou uma CND válida e recebe uma CND válida (decisão de produto, 2026-09-04).
     *
     * 🔴 **`chaves` lista as DUAS chaves do mesmo produto**, porque `certidoes.tipo` guarda quem
     * EXECUTOU: `cnd_federal` pelo provedor, `cnd_federal_direta` pelo robô. Sem cruzar, certidão
     * emitida por um caminho fica invisível ao outro e o reuso pega metade dos casos — sem sintoma.
     *
     * 🔴 **`margem_dias` não é folga técnica, é utilidade.** CND vencendo em 5 dias é recusada em
     * habilitação de licitação e em fechamento de contrato: entregá-la cumpre o pedido na letra e
     * falha no propósito. Abaixo da margem, emite-se de novo.
     *
     * ⚠️ **Lista fechada de propósito.** O mecanismo serve qualquer fonte com validade explícita
     * (`FonteDocumentoVigente`), mas ligá-lo para todas de uma vez mudaria em silêncio o que dezenas
     * de fontes entregam. Adicionar família é 1 linha — e uma decisão de produto por produto.
     *
     * 🔴 **Nasce DESLIGADO (`CONSULTAS_REUSO_VIGENTE_ATIVO`), e o motivo é experimental.** Enquanto
     * a CND Federal roda sem fallback pago para medir o robô sozinho, o reuso CONFUNDE a medida:
     * alvo repetido sairia do acervo sem tocar no robô, e a taxa observada não seria a dele. São
     * duas mudanças no mesmo caminho — ligar as duas juntas mede as duas ao mesmo tempo, que é o
     * mesmo que não medir nenhuma. Ligar quando o experimento do fallback terminar.
     */
    'reaproveitar_vigente' => env('CONSULTAS_REUSO_VIGENTE_ATIVO', false) ? [
        'cnd_federal' => [
            'chaves' => ['cnd_federal', 'cnd_federal_direta'],
            'margem_dias' => (int) env('CONSULTAS_REUSO_CND_FEDERAL_MARGEM_DIAS', 30),
        ],
    ] : [],

    'infosimples_ativo' => (bool) env('CONSULTAS_INFOSIMPLES_ATIVO', false),

    // Troca STAGED da fonte `cndt`: qual provider a `CndtFonte` usa. `infosimples` (default) é a
    // revenda atual; `rpa_cndt` é a emissão própria pelo contêiner de RPA
    // (docs/provedores/tst/cndt-tst.md). Reversível sem deploy — CNDT já teve remoção revertida
    // pelo Felipe (2026-07-16), então a flip para o RPA só vira default depois do smoke pago (F3).
    // `chave`, `slug` e `custoCreditos` da fonte não mudam; o slug InfoSimples só é usado quando
    // este valor é `infosimples`. ENV: CONSULTAS_CNDT_PROVIDER.
    'cndt_provider' => env('CONSULTAS_CNDT_PROVIDER', 'infosimples'),

    // De quem o CRF FGTS vem HOJE: `infosimples` (revenda, default) ou `rpa_crf_fgts` (robô próprio
    // na CAIXA, R$ 0 de provedor). Mesma fonte e mesma chave `crf_fgts` nos dois — reversível sem
    // deploy. O robô depende do nó `rpa-crf` e do proxy ISP dele (a CAIXA barra IP de datacenter).
    // Ver docs/provedores/caixa/crf-fgts.md. ENV: CONSULTAS_CRF_FGTS_PROVIDER.
    'crf_fgts_provider' => env('CONSULTAS_CRF_FGTS_PROVIDER', 'infosimples'),

    // De quem a situação cadastral de CPF vem HOJE: `infosimples` (revenda `receita-federal/cpf`,
    // default) ou `rpa_cadastro_pf` (robô próprio na Receita, R$ 0 de provedor, hCaptcha resolvido
    // na própria aba). Mesma fonte e chave `cadastro_pf` nos dois — reversível sem deploy. O robô
    // não tem fallback pago: não passou = INDETERMINADO sem cobrar. Ver docs/provedores/receita-federal/cadastro-pf.md.
    // ENV: CONSULTAS_CADASTRO_PF_PROVIDER.
    'cadastro_pf_provider' => env('CONSULTAS_CADASTRO_PF_PROVIDER', 'infosimples'),

    // Troca STAGED da fonte `improbidade`: qual provider a `ImprobidadeFonte` usa. `infosimples`
    // (default) é a revenda atual; `cnj_improbidade` é a emissão própria do portal do CNJ
    // (docs/provedores/cnj/cnj-improbidade.md). Reversível sem deploy — flip para CNJ só vira
    // default depois do smoke pago. `chave` e `slug` da fonte não mudam; o slug InfoSimples só é
    // usado quando este valor é `infosimples`. ENV: CONSULTAS_IMPROBIDADE_PROVIDER.
    'improbidade_provider' => env('CONSULTAS_IMPROBIDADE_PROVIDER', 'infosimples'),

    // Troca da fonte `spu_dados_imoveis`: `infosimples` (default, a revenda) ou `spu_cadastro` (o
    // ASP público do SPUnet, R$ 0). Sem fallback pago: a origem fora do ar vira `retry` sem cobrar.
    // Ver docs/provedores/spu/spu-dados-imoveis.md. ENV: CONSULTAS_SPU_DADOS_IMOVEIS_PROVIDER.
    'spu_dados_imoveis_provider' => env('CONSULTAS_SPU_DADOS_IMOVEIS_PROVIDER', 'infosimples'),

    // Troca da fonte `car_imovel`: `sicar_wfs` (default desde 2026-10-20, o WFS público do GeoServer
    // do SICAR, R$ 0, sem captcha) ou `infosimples` (a revenda, R$ 0,20). Medido antes de ligar: o
    // mesmo imóvel do smoke pago de 31/08 sai com os mesmos dados. Sem fallback pago: origem fora do
    // ar vira `retry` sem cobrar. Ver docs/provedores/sicar/README.md. ENV: CONSULTAS_CAR_IMOVEL_PROVIDER.
    'car_imovel_provider' => env('CONSULTAS_CAR_IMOVEL_PROVIDER', 'sicar_wfs'),

    // Troca da fonte `car_demonstrativo`: `sicar_demonstrativo` (default desde 2026-10-20, a
    // consulta pública do car.gov.br + reCAPTCHA v2 comprado, ~R$ 0,02 de captcha) ou
    // `infosimples` (a revenda, R$ 0,24). Medido antes de ligar: demonstrativo real de Araçuaí/MG.
    // Sem fallback pago. ENV: CONSULTAS_CAR_DEMONSTRATIVO_PROVIDER.
    'car_demonstrativo_provider' => env('CONSULTAS_CAR_DEMONSTRATIVO_PROVIDER', 'sicar_demonstrativo'),

    // Troca da fonte `sefaz_mg_protesto`: `siare_mg` (default desde 2026-10-01, a consulta pública
    // de protesto do SIARE/SEF-MG, R$ 0, sem captcha) ou `infosimples` (a revenda). Medido ao vivo
    // antes de ligar: 2 positivos (5 e 1 PTA) e 1 negativo, iguais aos da revenda. Sem fallback pago:
    // a origem fora do ar vira `retry` sem cobrar. A revenda volta sem deploy com
    // CONSULTAS_SEFAZ_MG_PROTESTO_PROVIDER=infosimples. Ver docs/provedores/sefaz-mg/siare-mg-protesto.md.
    'sefaz_mg_protesto_provider' => env('CONSULTAS_SEFAZ_MG_PROTESTO_PROVIDER', 'siare_mg'),

    // Troca da fonte `pref_sp_cadin`: `cadin_sp` (default desde 2026-10-01, a consulta pública do
    // CADIN Municipal, R$ 0 de provedor + ~R$ 0,01 de OCR por captcha) ou `infosimples` (a revenda).
    // Medido ao vivo antes de ligar: 9 de 9 captchas aceitos de primeira, positivos e negativos. Sem
    // fallback pago: captcha não resolvido ou origem fora do ar vira `retry` sem cobrar. A revenda
    // volta sem deploy com CONSULTAS_PREF_SP_CADIN_PROVIDER=infosimples. Ver docs/provedores/prefeitura-sp/cadin-sp.md.
    'pref_sp_cadin_provider' => env('CONSULTAS_PREF_SP_CADIN_PROVIDER', 'cadin_sp'),

    // Troca da fonte `pm_sp_licenca_bombeiros`: `bombeiros_sp` (default desde 2026-10-01, a consulta
    // pública do Via Fácil Bombeiros, R$ 0 de provedor + R$ 0,01–0,03 de OCR) ou `infosimples` (a
    // revenda). Medido ao vivo antes de ligar: AVCB vigente, nada consta, "AV" abreviado, Campinas e
    // logradouro inexistente. Sem fallback pago. A revenda volta sem deploy com
    // CONSULTAS_PM_SP_LICENCA_BOMBEIROS_PROVIDER=infosimples. Ver docs/provedores/bombeiros-sp/bombeiros-sp.md.
    'pm_sp_licenca_bombeiros_provider' => env('CONSULTAS_PM_SP_LICENCA_BOMBEIROS_PROVIDER', 'bombeiros_sp'),

    // Troca da fonte `pge_sp_divida_ativa`: `pge_sp` (default desde 2026-10-01, a consulta pública do
    // Site do Contribuinte da PGE-SP, R$ 0 de provedor + ~R$ 0,02 de reCAPTCHA) ou `infosimples` (a
    // revenda). Medido ao vivo antes de ligar: 27 CDAs em 4 tipos (o mesmo total da revenda), 2 CDAs e
    // nada consta. Sem fallback pago. A revenda volta sem deploy com
    // CONSULTAS_PGE_SP_DIVIDA_ATIVA_PROVIDER=infosimples. Ver docs/provedores/pge-sp/pge-sp-divida-ativa.md.
    'pge_sp_divida_ativa_provider' => env('CONSULTAS_PGE_SP_DIVIDA_ATIVA_PROVIDER', 'pge_sp'),

    // Troca da fonte `inpi_marcas_titular`: `infosimples` (default, a revenda) ou `inpi_pepi` (a
    // busca pública do INPI, R$ 0). Sem fallback pago. Ver docs/provedores/inpi/inpi-marcas-titular.md.
    // ENV: CONSULTAS_INPI_MARCAS_TITULAR_PROVIDER.
    'inpi_marcas_titular_provider' => env('CONSULTAS_INPI_MARCAS_TITULAR_PROVIDER', 'infosimples'),

    // Troca da fonte `bcb_valores_receber`: `infosimples` (default, a revenda) ou `bcb_svr` (a
    // consulta pública do SVR + 2Captcha). Sem fallback pago. Ver
    // docs/provedores/banco-central/bcb-valores-receber.md. ENV: CONSULTAS_BCB_VALORES_RECEBER_PROVIDER.
    'bcb_valores_receber_provider' => env('CONSULTAS_BCB_VALORES_RECEBER_PROVIDER', 'infosimples'),

    // Fallback para InfoSimples quando o provider nativo (CNJ) não consegue responder (fora do ar,
    // captcha ruim, etc.). `true` = tenta InfoSimples automaticamente; `false` = falha de
    // verdade. Staging: mantém a porta aberta e não deixa cliente na mão. ENV: CONSULTAS_IMPROBIDADE_FALLBACK.
    'improbidade_fallback_infosimples' => (bool) env('CONSULTAS_IMPROBIDADE_FALLBACK', true),

    // Troca STAGED das 4 fontes de sanção da CGU: qual provider cada uma usa. `infosimples`
    // (default) é a revenda atual; `portal_transparencia` é a API oficial de dados abertos
    // (spec `docs/superpowers/specs/2026-09-03-portal-transparencia-nativo-design.md`). Grátis, sem
    // truncamento, sem captcha. Reversível sem deploy, migrável em ondas (per-fonte). `chave`,
    // `slug` e `custoCreditos` da fonte NÃO mudam; o slug InfoSimples só é usado quando este valor
    // é `infosimples`. Sem fallback: falha nativa vira retry sem cobrar.
    // ENV: CONSULTAS_{CEIS,CNEP,CEPIM,LENIENCIA}_PROVIDER.
    'ceis_provider' => env('CONSULTAS_CEIS_PROVIDER', 'infosimples'),
    'cnep_provider' => env('CONSULTAS_CNEP_PROVIDER', 'infosimples'),
    'cepim_provider' => env('CONSULTAS_CEPIM_PROVIDER', 'infosimples'),
    'leniencia_provider' => env('CONSULTAS_LENIENCIA_PROVIDER', 'infosimples'),
    // CEAF é a 5ª da família — ficou de fora da leva de 2026-09-04, migrada depois (mesmo padrão).
    'ceaf_provider' => env('CONSULTAS_CEAF_PROVIDER', 'infosimples'),

    // Dívida ativa da União: `infosimples` (revenda ao vivo, default) ou `pgfn_dados_abertos` (base
    // local dos dados abertos TRIMESTRAIS da PGFN, R$ 0, carregada por `pgfn:devedores-sync`).
    // Reversível sem deploy. docs/plataforma/camada-consultas/fontes-sancao-caminho-proprio.md §8.
    'pgfn_devedores_provider' => env('CONSULTAS_PGFN_DEVEDORES_PROVIDER', 'infosimples'),

    // OFAC, ONU, ICIJ e lista suja do MTE: `infosimples` (revenda, default) ou `listas_publicas`
    // (listas abertas carregadas no banco `rfb` por `listas:sync`, R$ 0). Reversível sem deploy.
    // docs/plataforma/camada-consultas/listas-publicas.md
    'ofac_sancoes_provider' => env('CONSULTAS_OFAC_SANCOES_PROVIDER', 'infosimples'),
    'onu_sancoes_provider' => env('CONSULTAS_ONU_SANCOES_PROVIDER', 'infosimples'),
    // PEP, União Europeia e Reino Unido só existem na base própria: não há revenda para voltar.
    'pep_cgu_provider' => 'listas_publicas',
    'ue_sancoes_provider' => 'listas_publicas',
    'uk_sancoes_provider' => 'listas_publicas',
    'icij_offshore_leaks_provider' => env('CONSULTAS_ICIJ_OFFSHORE_LEAKS_PROVIDER', 'infosimples'),
    'sit_trabalho_escravo_provider' => env('CONSULTAS_SIT_TRABALHO_ESCRAVO_PROVIDER', 'infosimples'),

    // Troca STAGED das 3 fontes do TCU: qual provider cada uma usa. `infosimples` (default) é a
    // revenda atual; `tcu_certidoes` é o webservice público SEM AUTENTICAÇÃO do TCU
    // (`docs/plataforma/camada-consultas/fontes-sancao-caminho-proprio.md`). Grátis, sem captcha,
    // sem chave. Reversível sem deploy, por fonte — `chave`/`slug`/`custoCreditos` não mudam.
    // ENV: CONSULTAS_{CERTIDAO_TCU,TCU_CNI_INIDONEO,TCU_CNI_INABILITADO}_PROVIDER.
    'certidao_tcu_provider' => env('CONSULTAS_CERTIDAO_TCU_PROVIDER', 'infosimples'),
    'tcu_cni_inidoneo_provider' => env('CONSULTAS_TCU_CNI_INIDONEO_PROVIDER', 'infosimples'),
    'tcu_cni_inabilitado_provider' => env('CONSULTAS_TCU_CNI_INABILITADO_PROVIDER', 'infosimples'),
    // `tcu_cnp` (Certidão de Processos, 2026-09-29) nasce JÁ no caminho próprio: medido ao vivo
    // antes de ligar (PF e PJ, negativa e positiva com efeito de negativa, R$ 0). A revenda volta
    // sem deploy com CONSULTAS_TCU_CNP_PROVIDER=infosimples.
    'tcu_cnp_provider' => env('CONSULTAS_TCU_CNP_PROVIDER', 'tcu_certidoes'),

    // GUARD DE TESTE: se NÃO vazio, só estes CNPJs (14 dígitos, CSV) realmente chamam o
    // InfoSimples — qualquer outro é bloqueado ANTES da chamada (sem cobrança). Use durante os
    // testes pagos p/ não consumir saldo por engano. Vazio = produção normal (todos passam).
    // ENV: CONSULTAS_INFOSIMPLES_TESTE_CNPJS.
    'infosimples_teste_cnpjs' => array_values(array_filter(array_map(
        fn ($c) => preg_replace('/[^0-9]/', '', (string) $c),
        explode(',', (string) env('CONSULTAS_INFOSIMPLES_TESTE_CNPJS', ''))
    ))),

    // Mesmo guard para fontes de pessoa física. Vazio = todos os CPFs liberados.
    'infosimples_teste_cpfs' => array_values(array_filter(array_map(
        fn ($c) => preg_replace('/[^0-9]/', '', (string) $c),
        explode(',', (string) env('CONSULTAS_INFOSIMPLES_TESTE_CPFS', ''))
    ))),

    'provedores_ativos' => $provedoresAtivos,

    // Fontes TEMPORARIAMENTE pausadas na origem (InfoSimples pausa o endpoint globalmente quando
    // o site oficial está instável/em manutenção — ex.: tst/banco-falencias=falencias,
    // ieptb/protestos=protestos). Enquanto na lista, a fonte fica `pronta()=false`: some da tela
    // de seleção, não entra no registry, não é cobrada. Não é bug de código nem permissão —
    // reabrir REMOVENDO da lista quando a InfoSimples despausar (re-testar). CSV de CHAVES de fonte
    // (não slugs). Controle OPERACIONAL por ENV (não baked no código): CONSULTAS_FONTES_PAUSADAS.
    // Prod hoje (2026-07-22): `falencias,protestos` (pausadas na origem InfoSimples).
    'fontes_pausadas' => array_values(array_filter(array_map(
        fn ($c) => trim((string) $c),
        explode(',', (string) env('CONSULTAS_FONTES_PAUSADAS', ''))
    ))),

    // Tempos observados no caminho próprio. Amostras pequenas e condições distintas:
    // não são p50/p95 nem prazo garantido; a fila não entra na duração do atendente.
    // O provider faz parte da chave para não levar a medição própria para a revenda.
    'tempos_fontes' => [
        // Certidão do imóvel (IPTU), 27/11/2026: Tributos Web ~1,5 s, BH ~7 s, SP ~45 s (dois
        // captchas e o desafio da F5 no Chrome do rpa). Uma linha só porque o roteador é um
        // provider só; o aviso usa o pior caso, SP.
        'cnd_imovel_municipal' => [
            'prefeitura_imovel' => [
                'medido_em' => '2026-11-27',
                'sem_classificacao' => ['min_s' => 1.5, 'max_s' => 45.0, 'amostras' => 4],
                'aviso' => env('CND_IMOVEL_AVISO_TEMPO', 'a emissão no sistema da prefeitura leva de poucos segundos a cerca de 1 minuto, conforme a cidade; a fila do seu lote pode aumentar esse tempo'),
            ],
        ],
        // CND estadual pelo portal da SEFAZ-GO: UMA amostra, a do próprio ato de homologação
        // (30/10/2026, certidão 77359855). Dois passos possíveis — o portal pode emitir no
        // primeiro POST, como aconteceu aqui, ou pedir confirmação de nome antes; o caminho com
        // confirmação ainda não foi cronometrado, então o aviso fala em "segundos", sem prometer
        // número. Amostra de 1 não é p50 nem prazo garantido.
        'cnd_estadual' => [
            'sefaz_go_certidao' => [
                'medido_em' => '2026-10-30',
                'sem_classificacao' => ['min_s' => 1.1, 'max_s' => 1.1, 'amostras' => 1],
                'aviso' => env('SEFAZ_GO_AVISO_TEMPO', 'a emissão no portal da SEFAZ-GO levou pouco mais de 1 segundo na medição; a fila do seu lote pode aumentar esse tempo'),
            ],
            // SEFAZ-BA: UMA amostra, a do ato de homologação (30/10/2026, certidão 20265414051),
            // somando os TRÊS passos — formulário, postback e download do relatório.
            'sefaz_ba_dscre' => [
                'medido_em' => '2026-10-30',
                'sem_classificacao' => ['min_s' => 2.3, 'max_s' => 2.3, 'amostras' => 1],
                'aviso' => env('SEFAZ_BA_AVISO_TEMPO', 'a emissão no portal da SEFAZ-BA levou cerca de 2 segundos na medição; a fila do seu lote pode aumentar esse tempo'),
            ],
            // SEFAZ-MS: UMA amostra, o ato de homologação (30/10/2026, certidão 210059/2026), com os
            // QUATRO passos. 🔴 Quase todo o tempo é o OCR do captcha, que é de terceiro: 8,8 s
            // contra 1,1 s de GO e 2,3 s da BA, que não têm captcha. O aviso fala em "alguns
            // segundos" porque a fila do solver varia mais que a origem.
            'sefaz_ms_pndfis' => [
                'medido_em' => '2026-10-30',
                'sem_classificacao' => ['min_s' => 8.8, 'max_s' => 8.8, 'amostras' => 1],
                'aviso' => env('SEFAZ_MS_AVISO_TEMPO', 'a emissão no portal da SEFAZ-MS levou cerca de 9 segundos na medição, a maior parte na leitura do captcha; a fila do seu lote pode aumentar esse tempo'),
            ],
            // PR: token de reCAPTCHA + a chamada JSON. Medido em 31/10/2026 no ato da certidão
            // 40727028-20, com o token aceito SEM proxy e na primeira tentativa. O tempo é quase
            // todo do solucionador, não da origem.
            'sefaz_pr_cnd' => [
                'medido_em' => '2026-10-31',
                'sem_classificacao' => ['min_s' => 8.5, 'max_s' => 8.5, 'amostras' => 1],
                'aviso' => env('SEFAZ_PR_AVISO_TEMPO', 'a emissão no portal da SEFA-PR levou cerca de 9 segundos na medição, a maior parte na resolução da verificação de segurança; a fila do seu lote pode aumentar esse tempo'),
            ],
            // 🔴 MT é a fonte mais LENTA das cinco, e não por nossa culpa: a origem é assíncrona e
            // a própria tela de espera pede 15 s por volta. Medido em 31/10/2026: 31,1 s em duas
            // voltas, das quais ~30 s são a espera que a SEFAZ-MT manda cumprir. A prova de
            // trabalho do captcha custa ~100 ms e não aparece no total.
            // MA: três passos A4J + o POST do documento, mais o OCR do captcha. Medido em
            // 31/10/2026 no ato da certidão 269601/26, com 1 tentativa de captcha.
            'sefaz_ma_cnd' => [
                'medido_em' => '2026-10-31',
                'sem_classificacao' => ['min_s' => 9.3, 'max_s' => 9.3, 'amostras' => 1],
                'aviso' => env('SEFAZ_MA_AVISO_TEMPO', 'a emissão no portal da SEFAZ-MA levou cerca de 9 segundos na medição, somando a leitura do captcha e os três passos do formulário; a fila do seu lote pode aumentar esse tempo'),
            ],
            'sefaz_mt_cnd' => [
                'medido_em' => '2026-10-31',
                'sem_classificacao' => ['min_s' => 31.1, 'max_s' => 31.1, 'amostras' => 1],
                'aviso' => env('SEFAZ_MT_AVISO_TEMPO', 'a SEFAZ-MT emite a certidão por fila: o portal abre um requerimento e pede cerca de 15 segundos por consulta ao resultado, o que levou 31 segundos na medição'),
            ],
        ],
        'sigef_parcelas' => [
            'rpa_sigef_parcelas' => [
                'medido_em' => '2026-10-07',
                'sem_classificacao' => ['min_s' => 9.4, 'max_s' => 15.2, 'amostras' => 2],
                'aviso' => env('SIGEF_PARCELAS_AVISO_TEMPO', 'nas consultas recentes em que o captcha liberou direto, a busca levou de 9 a 16 segundos; resolver imagens ou aguardar a fila pode aumentar esse tempo'),
            ],
        ],
        'sigef_detalhes_parcela' => [
            'rpa_sigef_detalhes' => [
                'medido_em' => '2026-10-07',
                'pesquisa_recente' => ['duracao_s' => 1.8, 'amostras' => 1],
                'pesquisa_com_captcha' => ['min_s' => 30.3, 'max_s' => 88.5, 'amostras' => 3],
                'aviso' => env('SIGEF_DETALHES_AVISO_TEMPO', 'a ficha levou cerca de 2 segundos após uma pesquisa recente; com pesquisa e captcha, levou de 30 a 89 segundos; o captcha e a espera na fila podem aumentar esse tempo'),
            ],
        ],
    ],

    // Fontes cuja ORIGEM oficial responde devagar (média observada no painel InfoSimples). O job
    // marca `fonte_lenta` no progresso quando consulta uma delas e o frontend mostra um aviso
    // explícito — o usuário entende que a demora é do órgão, não travamento, e não fecha a página.
    // Mapa chave => motivo curto (compõe "⏳ {Fonte}: {motivo}"). Só afeta UX; não muda execução.
    'fontes_lentas' => [
        'ibama_autuacoes' => 'o site do IBAMA está lento/instável e pode levar até ~1 minuto',
        'tjgo_projudi_processos_primeiro_grau' => 'a consulta do TJGO abre a ficha de cada processo e pode levar alguns minutos em partes com muitos processos',
        'tjgo_projudi_processos_segundo_grau' => 'a consulta do TJGO abre a ficha de cada processo e pode levar alguns minutos em partes com muitos processos',
        'ibama_debitos' => 'o site do IBAMA responde devagar (~25s)',
        'ibama_embargos' => 'o site do IBAMA responde devagar (~30s)',
        // eproc: a busca por parte abre até 25 FICHAS, uma a uma e com fôlego entre elas — é o
        // preço de entregar movimentação em vez de uma lista de números. Medido em 2026-09-15 no
        // TJMG com o CNPJ da CEMIG: 1m08s ponta a ponta.
        'tjmg_eproc_primeiro_grau' => 'a consulta do TJMG abre a ficha de cada processo e pode levar cerca de 1 minuto',
        'tjrs_eproc_primeiro_grau' => 'a consulta do TJRS abre a ficha de cada processo e pode levar cerca de 1 minuto',
        'tjsc_eproc_primeiro_grau' => 'a consulta do TJSC abre a ficha de cada processo e pode levar cerca de 1 minuto',
        'tjmg_eproc_segundo_grau' => 'a consulta do TJMG abre a ficha de cada processo e pode levar cerca de 1 minuto',
        'tjrs_eproc_segundo_grau' => 'a consulta do TJRS abre a ficha de cada processo e pode levar cerca de 1 minuto',
        'tjsc_eproc_segundo_grau' => 'a consulta do TJSC abre a ficha de cada processo e pode levar cerca de 1 minuto',
        'tjac_eproc_primeiro_grau' => 'a consulta do TJAC abre a ficha de cada processo e pode levar cerca de 1 minuto',
        'tjac_eproc_segundo_grau' => 'a consulta do TJAC abre a ficha de cada processo e pode levar cerca de 1 minuto',
        'tjpr_eproc_primeiro_grau' => 'a consulta do TJPR abre a ficha de cada processo e pode levar cerca de 1 minuto',
        'tjsp_eproc_primeiro_grau' => 'a busca no 1º grau do eproc do TJSP lê três bases e leva de 15 a 25 segundos',
        'tjsp_eproc_segundo_grau' => 'a busca no 2º grau do eproc do TJSP leva de 10 a 15 segundos',
        'tjpr_eproc_segundo_grau' => 'a consulta do TJPR abre a ficha de cada processo e pode levar cerca de 1 minuto',
        'tjms_eproc_primeiro_grau' => 'a consulta do TJMS abre a ficha de cada processo e pode levar cerca de 1 minuto',
        'tjms_eproc_segundo_grau' => 'a consulta do TJMS abre a ficha de cada processo e pode levar cerca de 1 minuto',
        'tjse_eproc_primeiro_grau' => 'a consulta do TJSE abre a ficha de cada processo e pode levar cerca de 1 minuto',
        'tjrj_eproc_primeiro_grau' => 'a consulta do TJRJ abre a ficha de cada processo e pode levar cerca de 1 minuto',
        'tjrj_eproc_segundo_grau' => 'a consulta do TJRJ abre a ficha de cada processo e pode levar cerca de 1 minuto',
        'trf6_eproc_segundo_grau' => 'a consulta do TRF6 2º grau abre fichas no navegador e pode levar alguns minutos',
        'trf6_eproc_processos' => 'a consulta do TRF6 abre a ficha de cada processo e pode levar cerca de 1 minuto',
        'trf4_processos_primeiro_grau' => 'a consulta do TRF4 percorre as três seções (PR, RS e SC) e pode levar alguns minutos',
        'trf4_processos_segundo_grau' => 'a consulta do TRF4 abre a ficha de cada processo e pode levar cerca de 1 minuto',
        'sigef_parcelas' => 'o SIGEF/INCRA é lento e pode levar 1–2 minutos',
        'sigef_detalhes_parcela' => 'o SIGEF/INCRA é lento e pode levar 1–2 minutos',
        'certidao_tjsp' => 'o portal de certidões do TJSP é lento na hora de baixar a certidão',
        'certidao_tjsp_civel_2grau' => 'o portal de certidões do TJSP é lento na hora de baixar a certidão',
        'certidao_tjsp_criminal_eproc' => 'o portal de certidões do TJSP é lento na hora de baixar a certidão',
        // 🔴 MEDIDO em 2026-09-03: 74,9 s para 30 processos (a paga que ela substituiu levava
        // 9,3 s). O tempo é o preço de abrir 25 fichas em vez de devolver 30 números crus — mas
        // sem este aviso o cliente encara um minuto e meio de tela parada achando que travou.
        'tjmg_pje_processos' => 'a consulta pública do TJMG abre uma ficha por processo e pode levar 1–2 minutos',
        /*
         * 🔴 MEDIDO em 2026-09-13/14, serial e sem concorrência: 28,7 · 31,0 · 46,6 s nos três
         * alvos do canário, e 50,5 s no INSS de madrugada. A busca por documento do `cpopg` é
         * simplesmente cara neste portal, e foi por isso que a fonte saiu de venda em 13/09: com
         * teto de 60 s ela entregava ~40% das vezes.
         *
         * O teto subiu para 120 s — mas teto maior sem aviso é tela parada por dois minutos, e o
         * cliente fecha a página achando que travou. Este texto é a outra metade do conserto: ele
         * aparece em âmbar enquanto ESTA fonte está sendo consultada e some na fonte seguinte.
         *
         * ⚠️ O front compõe "⏳ {Nome da fonte}: {este texto}. Estamos aguardando o órgão oficial —
         * não feche a página." Então a frase entra em minúscula, sem ponto final e sem repetir o
         * nome da fonte. Ver `updateAvisoLento` em `public/js/consulta-lote.js`.
         */
        'tjsp_esaj_primeiro_grau' => 'a busca por documento no 1º grau do TJSP é lenta e pode levar de 30 segundos a 2 minutos',
        // A gêmea paga compartilha o portal e o destino: quem comprou pela chave antiga vê o mesmo
        // aviso, porque o `CaminhoDiretoResolver` manda as duas para a mesma origem.
        'tjsp_primeiro_grau' => 'a busca por documento no 1º grau do TJSP é lenta e pode levar de 30 segundos a 2 minutos',
    ],

    // Mapa fonte → etapa (grupo) do progresso. Várias fontes compartilham a mesma etapa
    // (ex: cnd_federal/cndt/crf_fgts = certidoes_federais), p/ o strip avançar por grupo e não
    // repetir um "loop" por fonte. As chaves de etapa vêm de PlanoCatalog (resolvedEtapas).
    'fonte_etapa' => [
        'certidao_tjgo_civel_1g_pf' => 'certidoes_judiciais',
        'certidao_tjgo_criminal_1g_pf' => 'certidoes_judiciais',
        'certidao_tjgo_civel_2g_pf' => 'certidoes_judiciais',
        'certidao_tjgo_criminal_2g_pf' => 'certidoes_judiciais',
        'certidao_tjgo_civel_2g_pj' => 'certidoes_judiciais',
        'certidao_tjgo_criminal_2g_pj' => 'certidoes_judiciais',
        'certidao_tjto_civel_1g' => 'certidoes_judiciais',
        'certidao_tjto_criminal_1g' => 'certidoes_judiciais',
        'certidao_tjto_falencia_1g' => 'certidoes_judiciais',
        'certidao_tjto_execucao_fiscal_1g' => 'certidoes_judiciais',
        'certidao_tjto_geral_1g' => 'certidoes_judiciais',
        'certidao_tjto_tutela_curatela_1g' => 'certidoes_judiciais',
        'certidao_tjto_civel_2g' => 'certidoes_judiciais',
        'certidao_tjto_criminal_2g' => 'certidoes_judiciais',
        'certidao_tjto_geral_2g' => 'certidoes_judiciais',
        'cadastro' => 'cadastrais',
        'analise_fiscal' => 'cadastrais',
        'cnd_federal' => 'certidoes_federais',
        'cnd_federal_direta' => 'certidoes_federais',
        'cndt' => 'certidoes_federais',
        'crf_fgts' => 'certidoes_federais',
        'cnd_estadual' => 'certidoes_estaduais',
        'cnd_estadual_propria' => 'certidoes_estaduais',
        'cnd_municipal' => 'certidoes_estaduais',
        'sintegra' => 'certidoes_estaduais',
        'ccc_ie' => 'certidoes_estaduais',
        // Vertical advocacia (grupos novos do strip — só aparecem em lote avulso).
        'certidao_stj' => 'certidoes_judiciais',
        'certidao_stj_direta' => 'certidoes_judiciais',
        'certidao_mpf_direta' => 'certidoes_judiciais',
        'certidao_trf3_direta' => 'certidoes_judiciais',
        'certidao_trf6_civel_direta' => 'certidoes_judiciais',
        'certidao_trf6_criminal_direta' => 'certidoes_judiciais',
        'certidao_mpt_direta' => 'certidoes_judiciais',
        'ceat_trt_digital_direta' => 'certidoes_judiciais',
        // Busca processual nacional: CEAT Digital com o TRT fixo, uma chave por região.
        ...array_fill_keys(array_map(fn (int $n) => "ceat_trt_digital_nacional_trt{$n}", range(1, 24)), 'certidoes_judiciais'),
        'ceat_trt_direta' => 'certidoes_judiciais',
        // Busca processual nacional: CEAT física com o TRT fixo, só nos TRTs de acervo próprio.
        ...array_fill_keys(array_map(fn (int $n) => "ceat_trt_nacional_trt{$n}", [1, 2, 3, 5, 7, 11, 15, 18, 21]), 'certidoes_judiciais'),
        'certidao_trf' => 'certidoes_judiciais',
        'certidao_trf_criminal' => 'certidoes_judiciais',
        'certidao_trf_direta' => 'certidoes_judiciais',
        'certidao_trf_criminal_direta' => 'certidoes_judiciais',
        'certidao_trf_eleitoral' => 'certidoes_judiciais',
        'ceat_trt' => 'certidoes_judiciais',
        'ceat_trt_digital' => 'certidoes_judiciais',
        'certidao_mpt' => 'certidoes_judiciais',
        'certidao_mpf' => 'certidoes_judiciais',
        'certidao_tjms' => 'certidoes_judiciais',
        'certidao_tjal_civel' => 'certidoes_judiciais',
        'certidao_tjal_criminal' => 'certidoes_judiciais',
        'certidao_tjal_falencia' => 'certidoes_judiciais',
        'certidao_tjms_direta' => 'certidoes_judiciais',
        'certidao_tjms_criminal' => 'certidoes_judiciais',
        'certidao_tjms_falencia' => 'certidoes_judiciais',
        'certidao_tjms_crime_militar' => 'certidoes_judiciais',
        'certidao_tjms_inventarios' => 'certidoes_judiciais',
        'certidao_tjrs_civel' => 'certidoes_judiciais',
        'certidao_tjrs_falencia' => 'certidoes_judiciais',
        'certidao_tjrs_familia' => 'certidoes_judiciais',
        'certidao_tjrs_orfanologica' => 'certidoes_judiciais',
        'certidao_tjrs_insolvencia' => 'certidoes_judiciais',
        'certidao_tjrs_execucao_patrimonial' => 'certidoes_judiciais',
        'certidao_tjrs_execucao_fiscal' => 'certidoes_judiciais',
        'certidao_tjrs_folha_corrida' => 'certidoes_judiciais',
        'certidao_tjrs_criminal' => 'certidoes_judiciais',
        'certidao_tjrs_inelegibilidade_criminal' => 'certidoes_judiciais',
        'certidao_tjrs_inelegibilidade_civel' => 'certidoes_judiciais',
        'certidao_tjdft_civel' => 'certidoes_judiciais',
        'certidao_tjdft_falencia' => 'certidoes_judiciais',
        'certidao_tjdft_criminal' => 'certidoes_judiciais',
        'certidao_tjdft_especial' => 'certidoes_judiciais',
        'certidao_tjrj_civel' => 'certidoes_judiciais',
        'certidao_tjrj_falencia' => 'certidoes_judiciais',
        'certidao_tjrj_criminal' => 'certidoes_judiciais',
        'certidao_tjrj_fazendaria' => 'certidoes_judiciais',
        'certidao_tjba_civel' => 'certidoes_judiciais',
        'certidao_tjba_falencia' => 'certidoes_judiciais',
        'certidao_tjba_criminal' => 'certidoes_judiciais',
        'certidao_tjba_criminal_2g' => 'certidoes_judiciais',
        'certidao_tjba_juizado_civel' => 'certidoes_judiciais',
        'certidao_tjba_inventario' => 'certidoes_judiciais',
        'certidao_tjba_interdicao' => 'certidoes_judiciais',
        'certidao_tjba_eleitoral_2g' => 'certidoes_judiciais',
        'certidao_tjba_juizado_criminal' => 'certidoes_judiciais',
        'certidao_tjmt_civel' => 'certidoes_judiciais',
        'certidao_tjmt_criminal' => 'certidoes_judiciais',
        'certidao_tjmt_civel_2g' => 'certidoes_judiciais',
        'certidao_tjmt_criminal_2g' => 'certidoes_judiciais',
        'certidao_tjmt_eleitoral_1g' => 'certidoes_judiciais',
        'certidao_tjmt_eleitoral_2g' => 'certidoes_judiciais',
        'certidao_tjsp' => 'certidoes_judiciais',
        'certidao_tjsp_civel_2grau' => 'certidoes_judiciais',
        'certidao_tjsp_criminal_2grau' => 'certidoes_judiciais',
        'certidao_tjsp_criminal_eproc' => 'certidoes_judiciais',
        // As 5 certidões de DISTRIBUIÇÃO do TJSP (família `pedido-certidao`, sem GOV.BR).
        'certidao_tjsp_falencias' => 'certidoes_judiciais',
        'certidao_tjsp_inventarios' => 'certidoes_judiciais',
        'certidao_tjsp_civel' => 'certidoes_judiciais',
        'certidao_tjsp_criminal' => 'certidoes_judiciais',
        'certidao_tjsp_execucao_penal' => 'certidoes_judiciais',
        'certidao_tjsp_direta' => 'certidoes_judiciais',
        'certidao_tjsp_civel_2grau_direta' => 'certidoes_judiciais',
        'certidao_tjsp_criminal_eproc_direta' => 'certidoes_judiciais',
        'certidao_tjsp_falencias_direta' => 'certidoes_judiciais',
        'certidao_tjsp_inventarios_direta' => 'certidoes_judiciais',
        'certidao_tjsp_civel_direta' => 'certidoes_judiciais',
        'certidao_tjsp_criminal_direta' => 'certidoes_judiciais',
        'certidao_tjsp_execucao_penal_direta' => 'certidoes_judiciais',
        'certidao_tjsc_civel_1g' => 'certidoes_judiciais',
        'certidao_tjsc_civel_2g' => 'certidoes_judiciais',
        'certidao_tjsc' => 'certidoes_judiciais',
        'certidao_tjes' => 'certidoes_judiciais',
        'certidao_tjes_civel_2g' => 'certidoes_judiciais',
        'certidao_tjes_criminal_2g' => 'certidoes_judiciais',
        'certidao_tjpa_civel' => 'certidoes_judiciais',
        'certidao_trf3' => 'certidoes_judiciais',
        'certidao_trf6_civel' => 'certidoes_judiciais',
        'certidao_tjmg_civel' => 'certidoes_judiciais',
        'certidao_tjmg_criminal' => 'certidoes_judiciais',
        'certidao_trf6_criminal' => 'certidoes_judiciais',
        'certidao_trf3_criminal' => 'certidoes_judiciais',
        'certidao_trf3_eleitoral' => 'certidoes_judiciais',
        'certidao_trf6_eleitoral' => 'certidoes_judiciais',
        'tjmg_processos' => 'processual',
        /*
         * 🔴 Assumiu o card do TJMG em 2026-09-03. Sem esta linha ela cairia no default
         * `'cadastrais'` — grupo errado, SEM o chip "Não é certidão", na vitrine e no Clearance.
         * Foi exatamente o que aconteceu com as três fontes e-SAJ até 2026-09-02.
         */
        'tjmg_pje_processos' => 'processual',
        'sefaz_mg_cadin' => 'passivo',
        'sefaz_sp_cadin' => 'passivo',
        'certidao_florestal_mg' => 'ambiental',
        'cetesb_cnd' => 'ambiental',
        // Societária: o RCPJ é o registro das PJs que a Junta não guarda.
        'cartorio_pj_certidao' => 'cadastrais',
        'svma_certidao_ambiental' => 'ambiental',
        // Multa administrativa é dívida do IMÓVEL, como o IPTU — etapa de passivo, não ambiental.
        'pref_sp_multas_unai' => 'passivos',
        'certidao_mpsp_civel' => 'certidoes_judiciais',
        'certidao_mpsp_criminal' => 'certidoes_judiciais',
        'sefaz_mg_protesto' => 'passivo',
        'certidao_tcu' => 'integridade',
        'improbidade' => 'integridade',
        'ceis' => 'integridade',
        'cnep' => 'integridade',
        'cgu_cnc' => 'integridade',
        'cgu_cnc_agente_publico' => 'integridade',
        'cepim' => 'integridade',
        'leniencia' => 'integridade',
        'ceaf' => 'integridade',
        'garantia_safra' => 'imoveis',
        'tce_sp_apenados' => 'integridade',
        'protestos' => 'passivo',
        'cadin_nacional' => 'passivo',
        // Bureau de crédito pela Sollos (2026-10-07): etapa e grupo próprios, "Crédito e restrições".
        'credito_score_pf' => 'credito',
        'credito_score_pj' => 'credito',
        'serasa' => 'credito',
        'cadastro_quod' => 'credito',
        'quod_restritivo_acoes' => 'credito',
        'renda_presumida' => 'credito',
        'falencias' => 'passivo',
        'cadastro_pf' => 'cadastrais',
        // As três buscas inversas rodam ANTES de qualquer coisa que dependa do documento — são
        // elas que o produzem. Acompanham o strip das cadastrais, não o das patrimoniais.
        'busca_cpf_por_nome' => 'cadastrais',
        'titular_telefone' => 'cadastrais',
        'titular_email' => 'cadastrais',
        // Óbito é dado CADASTRAL da pessoa, não passivo nem patrimônio: a pergunta é sobre a
        // existência do titular. `obito_parentescos` fica no mesmo grupo porque responde a MESMA
        // pergunta com a rede em volta — separá-los faria o comprador achar que são produtos
        // distintos e comprar os dois para o mesmo alvo.
        'obito' => 'cadastrais',
        'obito_parentescos' => 'cadastrais',
        // A certidão fica no MESMO grupo das duas consultas de óbito: é o degrau
        // seguinte delas, e separá-la faria o cliente procurar em outro lugar o
        // documento do fato que acabou de descobrir.
        'obito_registro' => 'cadastrais',
        'certidao_obito' => 'cadastrais',
        'quitacao_eleitoral' => 'certidoes_judiciais',
        'antecedentes_pf' => 'certidoes_judiciais',
        'antecedentes_sp' => 'certidoes_judiciais',
        'mandado_prisao' => 'integridade',
        // Catálogo futuro: estes grupos só passam a ser usados pelo job quando a fonte for
        // registrada e operacional; antes disso servem apenas à ordenação/documentação.
        'pgfn_devedores' => 'passivo',
        'tcu_cnp' => 'integridade',
        'tcu_cni_inidoneo' => 'integridade',
        'tcu_cni_inabilitado' => 'integridade',
        'tcu_contas_irregulares' => 'integridade',
        'tcu_contas_irregulares_eleitoral' => 'integridade',
        'bcb_valores_receber' => 'patrimonio',
        'inpi_marcas_titular' => 'patrimonio',
        'ambiental_documento' => 'ambiental',
        'ibama_embargos' => 'ambiental',
        'ibama_debitos' => 'ambiental',
        'ibama_regularidade' => 'ambiental',
        'ibama_autuacoes' => 'ambiental',
        'cetesb_licenciamento' => 'ambiental',
        'siam_processos' => 'ambiental',
        'cetesb_areas_contaminadas' => 'ambiental',
        'cnd_municipal_direta' => 'certidoes_estaduais',
        'cnd_imovel_municipal' => 'imoveis',
        'situacao_fiscal_imovel' => 'imoveis',
        'imoveis_iptu' => 'imoveis',
        'cnd_estadual_direta_mg' => 'certidoes_estaduais',
        'geosampa_melhoramento_viario' => 'imoveis',
        'geosampa_tombamento' => 'imoveis',
        'geosampa_areas_contaminadas' => 'imoveis',
        'geosampa_geotecnico' => 'imoveis',
        'geosampa_desapropriacao' => 'imoveis',
        'geosampa_metro_cptm' => 'imoveis',
        // Certidão FEDERAL, mas a etapa é a do IMÓVEL de propósito: o strip agrupa pelo que o
        // cliente está fazendo, e quem pede a certidão da obra está lendo o checklist do imóvel —
        // não a regularidade de uma empresa. Ver `CndObraFonte`.
        'cnd_obra' => 'imoveis',
        'geosampa_imovel_notificado' => 'imoveis',
        'geosampa_tca' => 'imoveis',
        'geosampa_vegetacao_significativa' => 'imoveis',
        'sigef_parcelas' => 'imoveis',
        'sigef_detalhes_parcela' => 'imoveis',
        'vinculos_societarios' => 'patrimonio',
        'participacao_societaria' => 'patrimonio',
        'historico_veicular' => 'patrimonio',
        'confirmacao_veicular' => 'patrimonio',
        'mapa_propriedade' => 'imoveis',
        'valor_imovel_vendas' => 'imoveis',
        'car_imovel' => 'imoveis',
        'cafir_imovel' => 'imoveis',
        'cib_imovel' => 'imoveis',
        'nirf_imovel' => 'imoveis',
        'nirf_imovel_direta' => 'imoveis',
        'sncr_ccir' => 'imoveis',
        'sncr_ccir_direta' => 'imoveis',
        'pref_sp_valor_referencia' => 'imoveis',
        'tse_processos' => 'processual',
        'trf2_processos' => 'processual',
        'trf5_processos' => 'processual',
        'tjsp_primeiro_grau' => 'processual',
        // Assumiu o card do 1º grau do TJSP em 2026-09-03. A etapa vem daqui só para o STRIP de
        // progresso não mudar de comportamento com a troca — o grupo da vitrine (e o chip "Não é
        // certidão") já sai de `MetadadosFonte`, que pergunta à própria fonte.
        'tjsp_esaj_primeiro_grau' => 'processual',
        'tjsp_segundo_grau' => 'processual',
        'tjrj_processos' => 'processual',
        'receita_situacao_fiscal' => 'cadastrais',
        // Verticais São Paulo F7–F10.
        'mte_certidao_debitos' => 'passivo',
        'mte_certidao_debitos_direta' => 'passivo',
        'sit_trabalho_escravo' => 'integridade',
        'rfb_representacao_penal' => 'integridade',
        'pref_sp_ccm' => 'cadastrais',
        'jucesp_ficha' => 'cadastrais',
        'jucesp_completa' => 'cadastrais',
        'jucesp_simplificada' => 'cadastrais',
        'jucesp_documentos' => 'cadastrais',
        'jucesp_documento' => 'cadastrais',
        'jucesp_nire_socio' => 'cadastrais',
        // Caminho DIRETO da linha acima (robô próprio, R$ 0,00): a chave PERSISTIDA é a do
        // caminho que rodou, então o presenter precisa conhecê-la ou a entrega some da tela —
        // foi o buraco do lote 553 com a `cnd_federal_direta`.
        'jucesp_nire_socio_direta' => 'cadastrais',
        'anvisa_empresa' => 'cadastrais',
        'pm_sp_licenca_bombeiros' => 'cadastrais',
        // Etapa do IMÓVEL: não depende do cadastro, o endereço é digitado (como a CND da obra).
        'avcb_imovel' => 'imoveis',
        'sivisa_sp' => 'cadastrais',
        'car_demonstrativo' => 'cadastrais',
        'onr_mapa_registro' => 'cadastrais',
        'pesquisa_previa_bens' => 'cadastrais',
        'registradores_matricula' => 'cadastrais',
        'registradores_matricula_direta' => 'cadastrais',
        'registradores_certidao' => 'cadastrais',
        'registradores_cadeia_dominial' => 'cadastrais',
        'registradores_pesquisa_qualificada' => 'cadastrais',
        'registradores_certidao_onus' => 'cadastrais',
        'registradores_certidao_vintenaria' => 'cadastrais',
        'registradores_certidao_transcricao' => 'cadastrais',
        'registradores_documento_arquivado' => 'cadastrais',
        'registradores_monitor_registral' => 'cadastrais',
        'registradores_eprotocolo' => 'cadastrais',
        'pesquisa_previa_nacional' => 'cadastrais',
        'cnib_indisponibilidade' => 'cadastrais',
        'registradores_certidao_propriedade' => 'cadastrais',
        'registradores_certidao_pacto' => 'cadastrais',
        'registradores_certidao_condominio' => 'cadastrais',
        'registradores_certidao_livro3_garantias' => 'cadastrais',
        'registradores_certidao_livro3_auxiliar' => 'cadastrais',
        'registradores_certidao_agronegocio' => 'cadastrais',
        'registradores_certidao_quesitos' => 'cadastrais',
        'registradores_certidao_negativa_penhor' => 'cadastrais',
        'registradores_certidao_usucapiao' => 'cadastrais',
        'registradores_certidao_situacao_juridica' => 'cadastrais',
        'registradores_certidao_direta' => 'cadastrais',
        'spu_dados_imoveis' => 'cadastrais',
        'spu_certidao_imoveis' => 'cadastrais',
        'pref_sp_divida_ativa' => 'passivo',
        'pref_sp_cadin' => 'passivo',
        'mp_sp_inquerito_civil' => 'processual',
        'pge_sp_divida_ativa' => 'passivo',
        'pge_sp_cndt' => 'passivo',
        'carf_processo' => 'processual',
        'comprot_processo' => 'processual',
        'cade_processos' => 'processual',
        'cvm_processo_administrativo' => 'processual',
        'cnj_seeu_processos' => 'processual',
        'ofac_sancoes' => 'integridade',
        'onu_sancoes' => 'integridade',
        'ue_sancoes' => 'integridade',
        'uk_sancoes' => 'integridade',
        // A etapa de integridade se chama "Integridade e Sanções", e cargo público não é sanção.
        'pep_cgu' => 'cadastrais',
        'icij_offshore_leaks' => 'integridade',
    ],

    // Nome amigável de cada fonte, usado na mensagem de progresso ("Consultando {nome} (i de N)").
    // Dá feedback textual por fonte mesmo quando várias caem na mesma etapa/grupo (ex: as 3
    // federais). Fallback = a própria chave quando não mapeada.
    'fonte_nome' => [
        ...array_map(fn (array $m) => $m['nome'], \App\Services\Consultas\Tjgo\CertidoesAssistidas::MODALIDADES),
        'certidao_tjgo_civel_1g_pf' => 'Certidão Cível: 1º grau, PF (TJGO)',
        'certidao_tjgo_criminal_1g_pf' => 'Certidão Criminal: 1º grau, PF (TJGO)',
        'certidao_tjgo_civel_2g_pf' => 'Certidão Cível: 2º grau, PF (TJGO)',
        'certidao_tjgo_criminal_2g_pf' => 'Certidão Criminal: 2º grau, PF (TJGO)',
        'certidao_tjgo_civel_2g_pj' => 'Certidão Cível: 2º grau, PJ (TJGO)',
        'certidao_tjgo_criminal_2g_pj' => 'Certidão Criminal: 2º grau, PJ (TJGO)',
        'certidao_tjto_civel_1g' => 'Certidão Cível: 1º grau, eproc (TJTO)',
        'certidao_tjto_criminal_1g' => 'Certidão Criminal: 1º grau, eproc (TJTO)',
        'certidao_tjto_falencia_1g' => 'Certidão Falência e Recuperações: 1º grau, eproc (TJTO)',
        'certidao_tjto_execucao_fiscal_1g' => 'Certidão Execuções Fiscais: 1º grau, eproc (TJTO)',
        'certidao_tjto_geral_1g' => 'Certidão Geral: 1º grau, eproc (TJTO)',
        'certidao_tjto_tutela_curatela_1g' => 'Certidão Tutela e Curatela: 1º grau, eproc (TJTO)',
        'certidao_tjto_civel_2g' => 'Certidão Cível: 2º grau, eproc (TJTO)',
        'certidao_tjto_criminal_2g' => 'Certidão Criminal: 2º grau, eproc (TJTO)',
        'certidao_tjto_geral_2g' => 'Certidão Geral: 2º grau, eproc (TJTO)',
        // 🔴 Era "Fonte Investigativa" — nome que descrevia a NOSSA intenção, não o que o cliente
        // recebe. Quem lia a vitrine sem já conhecer a fonte não descobria que ali estão endereços,
        // telefones, e-mails, parentes e sociedades de um CPF. As irmãs da mesma ponte já nomeiam a
        // pergunta ("CPF pelo nome completo", "Titular e endereço pelo telefone"), e esta ficava
        // fora do padrão justamente sendo a mais rica das cinco.
        //
        // ⚠️ "Sociedades" fica de fora do NOME de propósito, embora a fonte as devolva: nomeá-la
        // competiria com a `participacao_societaria`, que responde essa pergunta de graça e melhor.
        // O card e o comprovante seguem listando tudo.
        'investigativa_cpf' => 'Contatos, endereços e parentes pelo CPF',
        'busca_cpf_por_nome' => 'CPF pelo nome completo',
        'titular_telefone' => 'Titular e endereço pelo telefone',
        'titular_email' => 'Cadastros ligados a um e-mail',
        'confirmacao_veicular' => 'Proprietário do veículo (placa)',
        // Não é fonte de catálogo: nada cobra por ela e nenhum executor a produz. Está aqui
        // porque `NomeFonte::de()` humanizaria a chave para "Associacao Usuario" e a tela
        // mostraria a chave crua com outra roupa.
        'associacao_usuario' => 'Associado por você',
        // Um card só desde 2026-09-03: a Análise Fiscal (regime, Simples, parecer) saiu de trás do
        // paywall e voltou para a ficha cadastral, que é a mesma chamada e custa zero.
        'cadastro' => 'Situação Cadastral e Análise Fiscal (grátis)',
        // Legado — lote antigo renderiza por esta chave.
        'analise_fiscal' => 'Análise Fiscal (incluída na Situação Cadastral)',
        'cnd_federal' => 'CND Federal (Receita/PGFN)',
        // Mesmo nome de PRODUTO: o cliente compra "CND Federal" e o caminho de execução é detalhe
        // nosso. Nome diferente na tela faria parecer duas compras distintas.
        'cnd_federal_direta' => 'CND Federal (Receita/PGFN)',
        'cndt' => 'CNDT (débitos trabalhistas)',
        'crf_fgts' => 'CRF FGTS (Caixa)',
        'cnd_estadual' => 'CND Estadual',
        'cnd_estadual_propria' => 'CND Estadual: própria',
        'cnd_municipal' => 'CND Municipal',
        'sintegra' => 'SINTEGRA',
        'ccc_ie' => 'Inscrição Estadual (CCC)',
        'certidao_stj' => 'Certidão STJ',
        // Mesmo título da vendida: o cliente comprou esta certidão e recebeu exatamente isso.
        'certidao_stj_direta' => 'Certidão STJ',
        'certidao_mpf_direta' => 'Certidão MPF',
        // Mesmos títulos das vendidas: o cliente comprou esta certidão e recebeu exatamente isso.
        'certidao_trf3_direta' => 'Certidão de Distribuição TRF3',
        'certidao_trf6_civel_direta' => 'Certidão Cível da Justiça Federal de Minas Gerais (TRF6)',
        'certidao_trf6_criminal_direta' => 'Certidão Criminal da Justiça Federal de Minas Gerais (TRF6)',
        'certidao_mpt_direta' => 'Certidão MPT',
        'ceat_trt_digital_direta' => 'CEAT Digital: Ações Trabalhistas eletrônicas (PJe)',
        ...array_combine(
            array_map(fn (int $n) => "ceat_trt_digital_nacional_trt{$n}", range(1, 24)),
            array_map(fn (int $n) => "CEAT Digital: TRT{$n}", range(1, 24)),
        ),
        'ceat_trt_direta' => 'CEAT: Ações Trabalhistas (TRT da sede)',
        ...array_combine(
            array_map(fn (int $n) => "ceat_trt_nacional_trt{$n}", [1, 2, 3, 5, 7, 11, 15, 18, 21]),
            array_map(fn (int $n) => "CEAT física: TRT{$n}", [1, 2, 3, 5, 7, 11, 15, 18, 21]),
        ),
        'certidao_trf' => 'Certidão Justiça Federal (TRFs)',
        'certidao_trf_criminal' => 'Certidão Criminal da Justiça Federal (TRFs)',
        // Mesmo título da vendida: o cliente comprou esta certidão e recebeu exatamente isso.
        'certidao_trf_direta' => 'Certidão Justiça Federal (TRFs)',
        'certidao_trf_criminal_direta' => 'Certidão Criminal da Justiça Federal (TRFs)',
        'certidao_trf_eleitoral' => 'Certidão Eleitoral da Justiça Federal (TRFs)',
        'ceat_trt' => 'CEAT: Ações Trabalhistas (TRT da sede)',
        'ceat_trt_digital' => 'CEAT Digital: Ações Trabalhistas eletrônicas (PJe)',
        'certidao_mpt' => 'Certidão MPT (feitos trabalhistas)',
        'certidao_mpf' => 'Certidão MPF',
        // Sem "(2 etapas)" no nome: a vitrine já mostra o chip "2 etapas" no rodapé do card, e o
        // sufixo comia duas linhas do título (que corta em 2) para repetir o chip vizinho.
        'certidao_tjms' => 'Certidão Cível TJMS',
        'certidao_tjms_direta' => 'Certidão Cível TJMS',
        'certidao_tjms_criminal' => 'Certidão de Distribuição Criminal (TJMS)',
        'certidao_tjms_falencia' => 'Certidão de Falências e Recuperações (TJMS)',
        'certidao_tjms_crime_militar' => 'Certidão de Crime Militar (TJMS)',
        'certidao_tjms_inventarios' => 'Certidão de Inventários e Arrolamento (TJMS)',
        // O TJRS chama os dois documentos de "Certidão Judicial Cível Negativa" — o mesmo título
        // para a cível e para a de falência. O rótulo diz o que foi PESQUISADO, senão os dois
        // cards ficam com o mesmo nome na vitrine e na trilha.
        'certidao_tjrs_civel' => 'Certidão de Distribuição Cível (TJRS)',
        'certidao_tjrs_falencia' => 'Certidão de Falências e Recuperações (TJRS)',
        'certidao_tjrs_familia' => 'Certidão de Família e Sucessões (TJRS)',
        'certidao_tjrs_orfanologica' => 'Certidão Orfanológica (TJRS)',
        'certidao_tjrs_insolvencia' => 'Certidão de Insolvência Civil (TJRS)',
        'certidao_tjrs_execucao_patrimonial' => 'Certidão de Execuções Patrimoniais (TJRS)',
        'certidao_tjrs_execucao_fiscal' => 'Certidão de Execuções Fiscais (TJRS)',
        'certidao_tjrs_folha_corrida' => 'Alvará de Folha Corrida (TJRS)',
        'certidao_tjrs_criminal' => 'Certidão Criminal (TJRS)',
        'certidao_tjrs_inelegibilidade_criminal' => 'Inelegibilidade Criminal 2º Grau · LC 135 (TJRS)',
        'certidao_tjrs_inelegibilidade_civel' => 'Inelegibilidade Cível 2º Grau · LC 135 (TJRS)',
        // O TJDFT chama os dois de "Certidão de Nada Consta" e separa pelo TIPO pedido; o
        // rótulo diz o que foi pesquisado, senão os dois cards ficam com o mesmo nome.
        'certidao_tjdft_civel' => 'Certidão de Distribuição Cível (TJDFT)',
        'certidao_tjdft_falencia' => 'Certidão de Falências e Recuperações (TJDFT)',
        'certidao_tjdft_criminal' => 'Certidão de Distribuição Criminal (TJDFT)',
        // O nome diz "cível e criminal" porque é ISSO que o documento é — e porque o comprador
        // precisa ver, na vitrine, que esta certidão SE SOBREPÕE à cível avulsa.
        'certidao_tjdft_especial' => 'Certidão Especial cível e criminal (TJDFT)',
        'certidao_tjrj_civel' => 'Certidão de Distribuição Cível (TJRJ)',
        'certidao_tjrj_falencia' => 'Certidão de Falências e Concordatas (TJRJ)',
        'certidao_tjrj_criminal' => 'Certidão de Distribuição Criminal (TJRJ)',
        'certidao_tjrj_fazendaria' => 'Certidão de Distribuição Fazendária (TJRJ)',
        'certidao_tjba_civel' => 'Certidão de Distribuição Cível (TJBA)',
        'certidao_tjba_falencia' => 'Certidão de Recuperação Judicial, Falência e Concordata (TJBA)',
        'certidao_tjba_criminal' => 'Certidão de Distribuição Criminal (TJBA)',
        'certidao_tjba_criminal_2g' => 'Certidão de Distribuição Criminal de 2º grau (TJBA)',
        'certidao_tjba_juizado_civel' => 'Certidão dos Juizados Especiais Cíveis (TJBA)',
        'certidao_tjba_inventario' => 'Certidão de Inventário e Arrolamento (TJBA)',
        'certidao_tjba_interdicao' => 'Certidão de Interdição e Curatela (TJBA)',
        'certidao_tjba_eleitoral_2g' => 'Certidão Eleitoral de 2º grau (TJBA)',
        'certidao_tjba_juizado_criminal' => 'Certidão Criminal dos Juizados Especiais (TJBA)',
        'certidao_tjmt_civel' => 'Certidão Cível de 1º Grau (TJMT)',
        'certidao_tjmt_criminal' => 'Certidão Criminal de 1º Grau (TJMT)',
        'certidao_tjmt_civel_2g' => 'Certidão Cível de 2º Grau (TJMT)',
        'certidao_tjmt_criminal_2g' => 'Certidão Criminal de 2º Grau (TJMT)',
        'certidao_tjmt_eleitoral_1g' => 'Certidão Criminal para Fins Eleitorais de 1º Grau (TJMT)',
        'certidao_tjmt_eleitoral_2g' => 'Certidão para Fins Eleitorais de 2º Grau (TJMT)',
        // 🔴 O rótulo TEM de dizer "eproc": este card e o `certidao_tjsp_civel` ficam lado a lado no
        // grupo "Certidões judiciais", falam do mesmo tribunal e da mesma matéria, e o comprador
        // precisa das DUAS (o TJSP manda complementar uma com a outra). Enquanto se chamou
        // "Certidão Cível TJSP" era indistinguível da irmã do SAJ — e foi assim que ela passou por
        // duplicata e ficou fora da vitrine. Travado por `TjspPedidoCertidaoFonteTest`.
        'certidao_tjsp' => 'Certidão de Distribuição Cível: eproc (TJSP)',
        'certidao_tjsp_civel_2grau' => 'Certidão de Distribuição Cível: 2º grau, eproc (TJSP)',
        'certidao_tjsp_criminal_2grau' => 'Certidão de Distribuição Criminal: 2º grau, por e-mail ao DEPRO (TJSP)',
        'certidao_tjsp_criminal_eproc' => 'Certidão de Distribuição Criminal: eproc (TJSP)',
        // O rótulo diz o OBJETO da distribuição, não o modelo da origem: é por ele que o comprador
        // reconhece o documento que o cartório/contrato pede.
        'certidao_tjsp_falencias' => 'Certidão de Falências e Recuperações: SAJ (TJSP)',
        'certidao_tjsp_inventarios' => 'Certidão de Inventários e Testamentos: SAJ (TJSP)',
        'certidao_tjsp_civel' => 'Certidão de Distribuição Cível: SAJ (TJSP)',
        'certidao_tjsp_criminal' => 'Certidão de Distribuição Criminal: SAJ (TJSP)',
        'certidao_tjsp_execucao_penal' => 'Certidão de Execução Criminal: SAJ (TJSP)',
        // TJAL entrou sem rótulo e o `NomeFonte` humanizava o slug: "Certidão Tjal Civel", sem
        // acento e com a sigla em caixa baixa, na vitrine, na investigação e no PDF. Mesmo padrão
        // das do TJSP acima — o objeto da distribuição, não o "modelo 38/39/40" do portal.
        'certidao_tjal_civel' => 'Certidão de Distribuição Cível (TJAL)',
        'certidao_tjal_criminal' => 'Certidão de Distribuição Criminal (TJAL)',
        'certidao_tjal_falencia' => 'Certidão de Falências e Recuperações (TJAL)',
        // Mesmo nome de PRODUTO dos caminhos diretos: a rota de execução é detalhe nosso.
        'certidao_tjsp_direta' => 'Certidão de Distribuição Cível: eproc (TJSP)',
        'certidao_tjsp_civel_2grau_direta' => 'Certidão Cível 2º Grau (TJSP)',
        'certidao_tjsp_criminal_eproc_direta' => 'Certidão de Distribuição Criminal: eproc (TJSP)',
        'certidao_tjsp_falencias_direta' => 'Certidão de Falências e Recuperações: SAJ (TJSP)',
        'certidao_tjsp_inventarios_direta' => 'Certidão de Inventários e Testamentos: SAJ (TJSP)',
        'certidao_tjsp_civel_direta' => 'Certidão de Distribuição Cível: SAJ (TJSP)',
        'certidao_tjsp_criminal_direta' => 'Certidão de Distribuição Criminal: SAJ (TJSP)',
        'certidao_tjsp_execucao_penal_direta' => 'Certidão de Execução Criminal: SAJ (TJSP)',
        'certidao_tjsc_civel_1g' => 'Certidão Cível 1º Grau (TJSC)',
        'certidao_tjsc_civel_2g' => 'Certidão Cível 2º Grau (TJSC)',
        'certidao_tjsc' => 'Certidão TJSC',
        'certidao_tjes' => 'Certidão Negativa TJES (1ª instância)',
        'certidao_tjes_civel_2g' => 'Certidão Negativa Cível TJES (2ª instância)',
        'certidao_tjes_criminal_2g' => 'Certidão Negativa Criminal TJES (2ª instância)',
        'certidao_tjpa_civel' => 'Certidão de Distribuição de Feitos Cíveis (TJPA)',
        'certidao_trf3' => 'Certidão de Distribuição TRF3',
        // O rótulo diz MINAS GERAIS, não "6ª Região": a sigla não localiza ninguém que não seja do
        // ramo, e é justamente o estado que a certidão unificada da Justiça Federal NÃO cobre.
        'certidao_trf6_civel' => 'Certidão Cível da Justiça Federal de Minas Gerais (TRF6)',
        // POR COMARCA, e o rótulo diz: sem isso o cliente lê como se cobrisse o estado inteiro.
        'certidao_tjmg_civel' => 'Certidão Cível Estadual de Minas Gerais (TJMG, por comarca)',
        'certidao_tjmg_criminal' => 'Certidão Criminal Estadual de Minas Gerais (TJMG, por comarca)',
        'certidao_trf6_criminal' => 'Certidão Criminal da Justiça Federal de Minas Gerais (TRF6)',
        'certidao_trf3_criminal' => 'Certidão Criminal da Justiça Federal de SP e MS (TRF3)',
        'certidao_trf3_eleitoral' => 'Certidão Eleitoral da Justiça Federal de SP e MS (TRF3)',
        'certidao_trf6_eleitoral' => 'Certidão Eleitoral da Justiça Federal de Minas Gerais (TRF6)',
        'tjmg_processos' => 'Processos no TJMG (Minas Gerais)',
        'sefaz_mg_cadin' => 'CADIN de Minas Gerais (SEFAZ-MG)',
        'sefaz_sp_cadin' => 'CADIN do Estado de São Paulo (SEFAZ-SP)',
        'certidao_florestal_mg' => 'Certidão de Regularidade Florestal (IEF-MG)',
        'cetesb_cnd' => 'Certidão Negativa de Débitos Ambientais (CETESB-SP)',
        'cartorio_pj_certidao' => 'Certidão do Cartório de Registro Civil de PJ (RCPJ)',
        'svma_certidao_ambiental' => 'Certidão Ambiental: multas e denúncias (SVMA-SP)',
        'pref_sp_multas_unai' => 'Certidão de Auto de Multa: UNAI (Prefeitura de SP)',
        'certidao_mpsp_civel' => 'Certidão Cível (MPSP)',
        'certidao_mpsp_criminal' => 'Certidão Criminal (MPSP)',
        'sefaz_mg_protesto' => 'Protesto de Dívida Ativa de Minas Gerais (SEFAZ-MG)',
        'certidao_tcu' => 'TCU: Consolidada (inidôneos/inabilitados)',
        'improbidade' => 'CNJ: Improbidade Administrativa',
        'ceis' => 'CEIS (inidôneas e suspensas)',
        'cnep' => 'CNEP (Lei Anticorrupção)',
        'cgu_cnc' => 'CGU: Certidão Negativa Correcional',
        'cgu_cnc_agente_publico' => 'CGU: Certidão Correcional de agente público',
        'cepim' => 'CEPIM (entidades privadas impedidas)',
        'leniencia' => 'Acordos de Leniência (CGU)',
        'garantia_safra' => 'Portal da Transparência: Garantia-Safra',
        'ceaf' => 'CEAF (expulsões da administração federal)',
        'tce_sp_apenados' => 'TCE-SP: Certidão de Apenados',
        // "Nacionais" no rótulo é o que separa esta da irmã paulista na vitrine: as duas viviam
        // como "Protestos em Cartório", e o cliente escolhia pela sigla entre parênteses. O
        // ALCANCE é a diferença que importa na hora de comprar, então ele vai no nome.
        'protestos' => 'Protestos Nacionais, com a data de cada protesto',
        'cadin_nacional' => 'Dívida ativa: CADIN Nacional (União, FGTS, Previdência)',
        'credito_score_pf' => 'Score de crédito e negativações: CPF',
        'credito_score_pj' => 'Score de crédito e risco: CNPJ',
        'cadastro_quod' => 'Cadastro em bureau de crédito (Quod)',
        'quod_restritivo_acoes' => 'Cobranças, negativações, falências e cheques sem fundo',
        'renda_presumida' => 'Renda presumida e classe econômica',
        // AppConsultaAi (21/11/2026), fora de venda: nome dado em 06/12/2026 para a tela nunca
        // mostrar a chave nem o fornecedor quando abrirem.
        'serasa' => 'Serasa',
        'veicular_base_nacional' => 'Veículo pela placa: dados e restrições',
        'veicular_buskar_total' => 'Veículo pela placa: dossiê completo',
        'veicular_recall' => 'Veículo pela placa: recall do fabricante',
        'veicular_fipe' => 'Veículo pela placa: Tabela FIPE',
        'veicular_proprietario_atual' => 'Veículo pela placa: proprietário atual',
        'veicular_agregados' => 'Veículo pela placa: ficha técnica',
        'veicular_sinistro' => 'Veículo pela placa: sinistro',
        'veicular_renajud' => 'Veículo pela placa: restrições judiciais (RENAJUD)',
        'veicular_renainf' => 'Veículo pela placa: infrações (RENAINF)',
        'veicular_gravame' => 'Veículo pela placa: gravame',
        'veicular_endereco_telefone_placa' => 'Veículo pela placa: endereço e telefone do proprietário',
        'veicular_roubo_furto' => 'Veículo pela placa: roubo e furto',
        'veicular_leilao_score' => 'Veículo pela placa: leilão e score',
        // "Nacional" no rótulo é o alcance, que é a decisão de compra — e o que separa esta
        // da `ConsultaVeicularEstadual`, que entra por PLACA e é outro produto.
        'historico_veicular' => 'Veículos por CPF/CNPJ: Nacional',
        'falencias' => 'Falências e Recuperações (TST)',
        'cadastro_pf' => 'Cadastro e situação do CPF (Receita Federal)',
        // O rótulo tem de separar as duas na vitrine sem exigir que o cliente leia a descrição:
        // uma responde SE, a outra responde QUEM. Vendidas com o mesmo nome, o comprador levaria a
        // cara achando que a barata não existia — ou a barata achando que teria os herdeiros.
        'obito' => 'Óbito por CPF (data do falecimento)',
        'obito_registro' => 'Registro de Óbito: busca do assento (cartório, livro e folha)',
        'certidao_obito' => 'Certidão de Óbito (cartório de registro civil)',
        'obito_parentescos' => 'Óbito e Parentesco (herdeiros e sociedades)',
        'quitacao_eleitoral' => 'Quitação Eleitoral (TSE)',
        'antecedentes_pf' => 'Antecedentes Criminais (Polícia Federal)',
        'antecedentes_sp' => 'Antecedentes Criminais (SSP-SP)',
        'cetesb_licenciamento' => 'Licenciamento Ambiental de São Paulo (CETESB)',
        'cetesb_areas_contaminadas' => 'Áreas Contaminadas de São Paulo (CETESB)',
        'siam_processos' => 'Processos Ambientais de Minas Gerais (SIAM/MG)',
        'geosampa_melhoramento_viario' => 'Melhoramento Viário de São Paulo (GeoSampa)',
        'geosampa_tombamento' => 'Tombamento e Patrimônio Cultural de São Paulo (GeoSampa)',
        'geosampa_areas_contaminadas' => 'Áreas Contaminadas por imóvel de São Paulo (GeoSampa/SVMA)',
        'geosampa_geotecnico' => 'Restrições Geotécnicas do terreno em São Paulo (GeoSampa)',
        'geosampa_desapropriacao' => 'Desapropriação do imóvel em São Paulo (GeoSampa/PIDE)',
        'geosampa_metro_cptm' => 'Metrô e CPTM sobre o imóvel em São Paulo (GeoSampa)',
        'cnd_obra' => 'Certidão de Regularidade Fiscal de Obra (CNO)',
        'geosampa_imovel_notificado' => 'Imóvel Notificado por Função Social: PEUC (GeoSampa)',
        'geosampa_tca' => 'Termo de Compromisso Ambiental: TCA (GeoSampa/SVMA)',
        'geosampa_vegetacao_significativa' => 'Vegetação Significativa do lote (GeoSampa)',
        // Mesmo nome da `cnd_municipal`, de propósito: os dois são o MESMO produto, e este rótulo
        // aparece na barra de progresso e no histórico. "(prefeitura direta)" ali contava ao
        // comprador qual fornecedor respondeu o pedido dele, que é informação nossa, não dele.
        'cnd_municipal_direta' => 'CND Municipal',
        'cnd_imovel_municipal' => 'Certidão de débitos do imóvel (IPTU)',
        'situacao_fiscal_imovel' => 'Situação fiscal do imóvel (IPTU em aberto e dívida ativa)',
        'imoveis_iptu' => 'Imóveis no IPTU de São Luís',
        // Mesmo nome da `cnd_estadual`, pelo mesmo motivo do par municipal: é o MESMO produto, e
        // o rótulo aparece na barra de progresso e no histórico. Dizer "(SEFAZ direta)" ali contaria
        // ao comprador qual caminho respondeu o pedido dele — informação nossa, não dele.
        'cnd_estadual_direta_mg' => 'CND Estadual',
        'mandado_prisao' => 'Mandados de Prisão vigentes (CNJ/BNMP)',
        'pgfn_devedores' => 'Dívida Ativa: Lista de Devedores PGFN',
        'tcu_cnp' => 'TCU: Certidão Negativa de Processo',
        'tcu_cni_inidoneo' => 'TCU: Certidão de Inidôneo',
        'tcu_cni_inabilitado' => 'TCU: Certidão de Inabilitado',
        'tcu_contas_irregulares' => 'TCU: Contas Julgadas Irregulares',
        'tcu_contas_irregulares_eleitoral' => 'TCU: Contas Irregulares (fins eleitorais)',
        'bcb_valores_receber' => 'Banco Central: Valores a Receber',
        'inpi_marcas_titular' => 'INPI: Marcas por titular',
        'ambiental_documento' => 'Embargos e autuações ambientais (Ibama e ICMBio)',
        'ibama_embargos' => 'IBAMA: Certidão de Embargos',
        'ibama_debitos' => 'IBAMA: Certidão de Débitos',
        'ibama_regularidade' => 'IBAMA: Certificado de Regularidade',
        'ibama_autuacoes' => 'IBAMA: Autuações Ambientais',
        'sigef_parcelas' => 'INCRA/SIGEF: Parcelas por titular',
        'sigef_detalhes_parcela' => 'INCRA/SIGEF: Detalhe e registro da parcela',
        'vinculos_societarios' => 'Vínculos societários (participações)',
        'participacao_societaria' => 'Participação societária (Receita Federal, base nacional)',
        'mapa_propriedade' => 'Mapa da propriedade rural',
        'valor_imovel_vendas' => 'Valor do imóvel pelas vendas do prédio',
        'car_imovel' => 'CAR: Dados e polígono do imóvel',
        'cafir_imovel' => 'Receita Federal: CAFIR do imóvel',
        'cib_imovel' => 'Receita Federal: Cadastro Imobiliário Brasileiro (CIB)',
        'nirf_imovel' => 'Receita Federal: Certidão NIRF/CIB',
        'nirf_imovel_direta' => 'Receita Federal: Certidão NIRF/CIB',
        'sncr_ccir' => 'SNCR: Certificado CCIR',
        'sncr_ccir_direta' => 'SNCR: Certificado CCIR',
        'tse_processos' => 'TSE/PJe: Processos por parte',
        'trf2_processos' => 'TRF2: Processos por parte',
        'trf5_processos' => 'TRF5: Processos por parte',
        'tjsp_primeiro_grau' => 'TJSP / e-SAJ: Processos do 1º grau',
        'tjsp_segundo_grau' => 'TJSP / e-SAJ: Processos do 2º grau',
        'tjrj_processos' => 'TJRJ: Processos por parte',
        // O eproc é OUTRO acervo do mesmo tribunal (o legado `tjrj_processos` está bloqueado na
        // origem): o rótulo precisa dizer qual sistema, senão as duas linhas ficam idênticas na
        // tela de escolha. Sem esta entrada o `fonte_nome` caía no fallback e a modal de busca
        // por documento mostrava o slug cru `tjrj_eproc_processos`.
        'tjrj_eproc_processos' => 'TJRJ / eproc: Processos por parte',
        // Só o motor a usa (por número, acervo `0…` anterior ao eproc), mas o nome aparece no
        // detalhe do processo e no histórico: sem ele a tela humanizava a chave.
        'tjrj_dcp_processos' => 'TJRJ / DCP: Processo por número (1º grau)',
        /*
         * As quatro e-SAJ que ENTRAM na vitrine (as gêmeas do TJSP ficam fora — ver
         * `$fontesPesquisaProcessual` em `config/advocacia.php`). Sem rótulo aqui, `fonte_nome`
         * cai no slug e o modal exibe `tjce_esaj_primeiro_grau` como se fosse nome de tribunal —
         * foi o que já aconteceu com `tjrj_eproc_processos`.
         *
         * O rótulo diz o VERBO ("Processos"), não "Certidão": é pesquisa de acervo, não documento.
         */
        /*
         * As gêmeas do TJSP também precisam de rótulo, mesmo FORA da vitrine.
         *
         * 🔴 Descoberto em 2026-09-02 pelo guard do `NomeFonteTest`: elas nasceram sem entrada aqui,
         * e `fonte_nome` cai na CHAVE quando falta o rótulo. Estar fora da prateleira não as tira
         * da trilha, do e-mail nem do badge de progresso — que é onde `certidao_tjsp_criminal` já
         * apareceu cru para um cliente em 2026-08-30. O rótulo diz o ACERVO porque em São Paulo
         * convivem a fonte paga e esta, lendo o mesmo tribunal por origens diferentes.
         */
        // Sistema explícito em todos os cards: tribunal / e-SAJ ou eproc, seguido do grau.
        'tjsp_esaj_primeiro_grau' => 'TJSP / e-SAJ: Processos do 1º grau',
        'tjsp_esaj_segundo_grau' => 'TJSP / e-SAJ: Processos do 2º grau',
        'tjal_esaj_primeiro_grau' => 'TJAL / e-SAJ: Processos do 1º grau (Alagoas)',
        'tjce_esaj_primeiro_grau' => 'TJCE / e-SAJ: Processos do 1º grau (Ceará)',
        'tjce_pje_primeiro_grau' => 'TJCE / PJe: Processos do 1º grau (Ceará)',
        'tjce_pje_segundo_grau' => 'TJCE / PJe: Processos do 2º grau (Ceará)',
        'tjap_pje_primeiro_grau' => 'TJAP / PJe: Processos do 1º grau (Amapá)',
        'tjap_pje_segundo_grau' => 'TJAP / PJe: Processos do 2º grau (Amapá)',
        'tjma_pje_primeiro_grau' => 'TJMA / PJe: Processos do 1º grau (Maranhão)',
        'tjma_pje_segundo_grau' => 'TJMA / PJe: Processos do 2º grau (Maranhão)',
        'tjro_pje_primeiro_grau' => 'TJRO / PJe: Processos do 1º grau (Rondônia)',
        'tjro_pje_segundo_grau' => 'TJRO / PJe: Processos do 2º grau (Rondônia)',
        'tjpe_pje_primeiro_grau' => 'TJPE / PJe: Processos do 1º grau (Pernambuco)',
        'tjpe_pje_segundo_grau' => 'TJPE / PJe: Processos do 2º grau (Pernambuco)',
        'trf5_pje_segundo_grau' => 'TRF5 / PJe: Processos do 2º grau (AL, CE, PB, PE, RN e SE)',
        'trf5_pje_primeiro_grau' => 'TRF5 / PJe: Processos do 1º grau (AL, CE, PB, PE, RN e SE)',
        'trf3_pje_primeiro_grau' => 'TRF3 / PJe: Processos do 1º grau (SP e MS)',
        'trf3_pje_segundo_grau' => 'TRF3 / PJe: Processos do 2º grau (SP e MS)',
        'tjrn_pje_primeiro_grau' => 'TJRN / PJe: Processos do 1º grau (Rio Grande do Norte)',
        'tjrn_pje_segundo_grau' => 'TJRN / PJe: Processos do 2º grau (Rio Grande do Norte)',
        'tjpb_pje_primeiro_grau' => 'TJPB / PJe: Processos do 1º grau (Paraíba)',
        'tjrr_projudi_primeiro_grau' => 'TJRR / Projudi: Processos do 1º grau (Roraima)',
        'tjpa_processos_primeiro_grau' => 'TJPA / Consulta Unificada: Processos (Pará)',
        'pdpj_processos_tjes' => 'TJES / PDPJ (CNJ): Processos (Espírito Santo)',
        'pdpj_processos_tjpi' => 'TJPI / PDPJ (CNJ): Processos (Piauí)',
        'pdpj_processos_tjrs' => 'TJRS / PDPJ (CNJ): Processos (Rio Grande do Sul)',
        'pdpj_processos_tjam' => 'TJAM / PDPJ (CNJ): Processos (Amazonas)',
        'pdpj_processos_tjpr' => 'TJPR / PDPJ (CNJ): Processos (Paraná)',
        'pdpj_processos_stj' => 'STJ / PDPJ (CNJ): Processos (Superior Tribunal de Justiça)',
        'pdpj_processos_tse' => 'TSE / PDPJ (CNJ): Processos (Tribunal Superior Eleitoral)',
        'pdpj_processos_tjmsp' => 'TJMSP / PDPJ (CNJ), Processos (Tribunal de Justiça Militar do Estado de São Paulo)',
        'pdpj_processos_tjmmg' => 'TJMMG / PDPJ (CNJ), Processos (Tribunal de Justiça Militar do Estado de Minas Gerais)',
        'pdpj_processos_tjmrs' => 'TJMRS / PDPJ (CNJ), Processos (Tribunal de Justiça Militar do Estado do Rio Grande do Sul)',
        'pdpj_processos_tjac' => 'TJAC / PDPJ (CNJ): Processos (Acre)',
        'pdpj_processos_tjal' => 'TJAL / PDPJ (CNJ): Processos (Alagoas)',
        'pdpj_processos_tjap' => 'TJAP / PDPJ (CNJ): Processos (Amapá)',
        'pdpj_processos_tjba' => 'TJBA / PDPJ (CNJ): Processos (Bahia)',
        'pdpj_processos_tjce' => 'TJCE / PDPJ (CNJ): Processos (Ceará)',
        'pdpj_processos_tjdft' => 'TJDFT / PDPJ (CNJ): Processos (Distrito Federal e dos Territórios)',
        'pdpj_processos_tjgo' => 'TJGO / PDPJ (CNJ): Processos (Goiás)',
        'pdpj_processos_tjma' => 'TJMA / PDPJ (CNJ): Processos (Maranhão)',
        'pdpj_processos_tjmt' => 'TJMT / PDPJ (CNJ): Processos (Mato Grosso)',
        'pdpj_processos_tjms' => 'TJMS / PDPJ (CNJ): Processos (Mato Grosso do Sul)',
        'pdpj_processos_tjmg' => 'TJMG / PDPJ (CNJ): Processos (Minas Gerais)',
        'pdpj_processos_tjpa' => 'TJPA / PDPJ (CNJ): Processos (Pará)',
        'pdpj_processos_tjpb' => 'TJPB / PDPJ (CNJ): Processos (Paraíba)',
        'pdpj_processos_tjpe' => 'TJPE / PDPJ (CNJ): Processos (Pernambuco)',
        'pdpj_processos_tjrj' => 'TJRJ / PDPJ (CNJ): Processos (Rio de Janeiro)',
        'pdpj_processos_tjrn' => 'TJRN / PDPJ (CNJ): Processos (Rio Grande do Norte)',
        'pdpj_processos_tjro' => 'TJRO / PDPJ (CNJ): Processos (Rondônia)',
        'pdpj_processos_tjrr' => 'TJRR / PDPJ (CNJ): Processos (Roraima)',
        'pdpj_processos_tjsc' => 'TJSC / PDPJ (CNJ): Processos (Santa Catarina)',
        'pdpj_processos_tjse' => 'TJSE / PDPJ (CNJ): Processos (Sergipe)',
        'pdpj_processos_tjsp' => 'TJSP / PDPJ (CNJ): Processos (São Paulo)',
        'pdpj_processos_tjto' => 'TJTO / PDPJ (CNJ): Processos (Tocantins)',
        'pdpj_processos_trf1' => 'TRF1 / PDPJ (CNJ): Processos (1ª Região)',
        'pdpj_processos_trf2' => 'TRF2 / PDPJ (CNJ): Processos (2ª Região)',
        'pdpj_processos_trf3' => 'TRF3 / PDPJ (CNJ): Processos (3ª Região)',
        'pdpj_processos_trf4' => 'TRF4 / PDPJ (CNJ): Processos (4ª Região)',
        'pdpj_processos_trf5' => 'TRF5 / PDPJ (CNJ): Processos (5ª Região)',
        'pdpj_processos_trf6' => 'TRF6 / PDPJ (CNJ): Processos (6ª Região)',
        // Reserva por grau (18/11/2026): `_g1`/`_g2`, só no grau que a fonte própria não cobre.
        ...\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::porGrau(fn (string $s, int $g) => strtoupper($s)." / PDPJ (CNJ): Processos do {$g}º grau"),
        'tjac_esaj_primeiro_grau' => 'TJAC / e-SAJ: Processos do 1º grau (Acre)',
        'tjam_esaj_primeiro_grau' => 'TJAM / e-SAJ: Processos do 1º grau (Amazonas)',
        // O 2º grau da família e-SAJ nasceu sem rótulo (expansão de 2026-09-02) e caía no fallback
        // humanizado: a lista "Onde procurar" do modal de busca por CPF/CNPJ mostrava
        // "Tjal Esaj Segundo Grau" ao lado de "TJAL — Processos do 1º grau (Alagoas)".
        'tjal_esaj_segundo_grau' => 'TJAL / e-SAJ: Processos do 2º grau (Alagoas)',
        'tjce_esaj_segundo_grau' => 'TJCE / e-SAJ: Processos do 2º grau (Ceará)',
        'tjac_esaj_segundo_grau' => 'TJAC / e-SAJ: Processos do 2º grau (Acre)',
        'tjam_esaj_segundo_grau' => 'TJAM / e-SAJ: Processos do 2º grau (Amazonas)',
        'tjms_esaj_primeiro_grau' => 'TJMS / e-SAJ: Processos do 1º grau (Mato Grosso do Sul)',
        'tjms_esaj_segundo_grau' => 'TJMS / e-SAJ: Processos do 2º grau (Mato Grosso do Sul)',
        // PJe: o rótulo diz o ACERVO, não só o tribunal — em Minas convivem duas fontes do
        // mesmo TJ lendo sistemas diferentes, e "TJMG" sozinho não distinguiria as duas na trilha.
        // ⚠️ O rótulo dizia "(acervo eletrônico)" para separá-la da paga `tjmg_processos`. Medido
        // em 2026-09-03: as duas leem o MESMO portal (uma redireciona para a outra), então o
        // parêntese afirmava uma distinção que não existe — e a paga saiu da prateleira.
        'tjmg_pje_processos' => 'Processos no TJMG (Minas Gerais)',
        'tjma_pje_processos' => 'TJMA/PJe: Processos por parte (Maranhão)',
        'tjpe_pje_processos' => 'TJPE/PJe: Processos por parte (Pernambuco)',
        // As federais dizem a REGIÃO e o alcance: "TRF1" sozinho não diz a um advogado de Goiás
        // que o tribunal dele está incluído.
        'trf1_pje_primeiro_grau' => 'TRF1/PJe: Processos do 1º grau na Justiça Federal (13 estados e DF)',
        'trf1_pje_segundo_grau' => 'TRF1/PJe: Processos do 2º grau na Justiça Federal (13 estados e DF)',
        'trf6_pje_processos' => 'TRF6/PJe: Processos na Justiça Federal (Minas Gerais)',
        // O rótulo diz o SISTEMA porque as duas fontes leem o mesmo tribunal: a do eproc é a que
        // responde pelo acervo de verdade (1º grau, medido), e a do PJe é a que ela substituiu.
        'trf6_eproc_segundo_grau' => 'TRF6 / eproc: Processos do 2º grau (Minas Gerais)',
        'trf2_eproc_rj_primeiro_grau' => 'TRF2 / eproc: Processos do 1º grau (Rio de Janeiro)',
        'trf2_eproc_es_primeiro_grau' => 'TRF2 / eproc: Processos do 1º grau (Espírito Santo)',
        'trf2_eproc_segundo_grau' => 'TRF2 / eproc: Processos do 2º grau (RJ e ES)',
        'tjto_eproc_primeiro_grau' => 'TJTO / eproc: Processos do 1º grau',
        'tjto_eproc_segundo_grau' => 'TJTO / eproc: Processos do 2º grau',
        'trf6_eproc_processos' => 'TRF6 / eproc: Processos na Justiça Federal (Minas Gerais)',
        'trf4_processos_primeiro_grau' => 'TRF4: Processos do 1º grau na Justiça Federal (PR, RS e SC)',
        'trf4_processos_segundo_grau' => 'TRF4: Processos do 2º grau (Tribunal Regional Federal da 4ª Região)',
        'tjsp_eproc_distribuicao' => 'TJSP / eproc: Processos do 1º e 2º grau (desde jul/2025)',
        'tjsp_eproc_distribuicao_primeiro_grau' => 'TJSP / eproc: Processos novos do 1º grau, pelo nome (desde jul/2025)',
        'tjsp_eproc_distribuicao_segundo_grau' => 'TJSP / eproc: Processos novos do 2º grau, pelo nome (desde jul/2025)',
        'tjsp_eproc_primeiro_grau' => 'TJSP / eproc: Processos do 1º grau por CPF/CNPJ (São Paulo)',
        'tjsp_eproc_segundo_grau' => 'TJSP / eproc: Processos do 2º grau por CPF/CNPJ (São Paulo)',
        // O sistema identifica o acervo mesmo quando há uma única fonte do tribunal.
        'tjmg_eproc_primeiro_grau' => 'TJMG / eproc: Processos do 1º grau (Minas Gerais)',
        'tjpr_scmpp_primeiro_grau' => 'TJPR: Processo por número CNJ (1º grau)',
        'tjpr_scmpp_segundo_grau' => 'TJPR: Processo por número CNJ (2º grau)',
        'tjpr_projudi_primeiro_grau' => 'TJPR: Processos do 1º grau (Paraná)',
        'tjpr_projudi_segundo_grau' => 'TJPR: Processos do 2º grau (Paraná)',
        // Busca ÚNICA pros dois graus — a origem não marca instância por linha, então o rótulo
        // não diz "1º grau" como os irmãos acima.
        'tjgo_projudi_processos' => 'TJGO: Processos (Goiás)',
        'tjgo_projudi_processos_primeiro_grau' => 'TJGO: Processos do 1º grau (Goiás)',
        'tjgo_projudi_processos_segundo_grau' => 'TJGO: Processos do 2º grau (Goiás)',
        'tjmt_processos' => 'TJMT: Processos (Mato Grosso)',
        'tjmt_processos_primeiro_grau' => 'TJMT: Processos do 1º grau (Mato Grosso)',
        'tjmt_processos_segundo_grau' => 'TJMT: Processos do 2º grau (Mato Grosso)',
        'tjrs_eproc_primeiro_grau' => 'TJRS / eproc: Processos do 1º grau (Rio Grande do Sul)',
        'tjsc_eproc_primeiro_grau' => 'TJSC / eproc: Processos do 1º grau (Santa Catarina)',
        'tjmg_eproc_segundo_grau' => 'TJMG / eproc: Processos do 2º grau (Minas Gerais)',
        'tjrs_eproc_segundo_grau' => 'TJRS / eproc: Processos do 2º grau (Rio Grande do Sul)',
        'tjsc_eproc_segundo_grau' => 'TJSC / eproc: Processos do 2º grau (Santa Catarina)',
        'tjac_eproc_primeiro_grau' => 'TJAC / eproc: Processos do 1º grau (Acre)',
        'tjal_eproc_primeiro_grau' => 'TJAL / eproc: Processos do 1º grau (Alagoas)',
        'tjal_eproc_segundo_grau' => 'TJAL / eproc: Processos do 2º grau (Alagoas)',
        'tjac_eproc_segundo_grau' => 'TJAC / eproc: Processos do 2º grau (Acre)',
        'tjpr_eproc_primeiro_grau' => 'TJPR / eproc: Processos do 1º grau (Paraná)',
        'tjpr_eproc_segundo_grau' => 'TJPR / eproc: Processos do 2º grau (Paraná)',
        'tjms_eproc_primeiro_grau' => 'TJMS / eproc: Processos do 1º grau (Mato Grosso do Sul)',
        'tjms_eproc_segundo_grau' => 'TJMS / eproc: Processos do 2º grau (Mato Grosso do Sul)',
        'tjse_eproc_primeiro_grau' => 'TJSE / eproc: Processos do 1º grau (Sergipe)',
        'tjba_eproc_primeiro_grau' => 'TJBA / eproc: Processos do 1º grau (Bahia)',
        'tjto_sproc_historico' => 'TJTO / SPROC: Histórico cível',
        'tjba_saj_primeiro_grau' => 'TJBA / SAJ: Histórico do 1º grau (Bahia)',
        'tjba_saj_segundo_grau' => 'TJBA / SAJ: Histórico do 2º grau (Bahia)',
        'tjba_pje_primeiro_grau' => 'TJBA / PJe: Processos do 1º grau (Bahia)',
        'tjba_projudi_primeiro_grau' => 'TJBA / Projudi: Processos públicos ativos do 1º grau (Bahia)',
        'tjba_carteira_cnpj' => 'TJBA: Descoberta cível adicional por CNPJ (1º grau)',
        'tjba_carteira_falencias_cnpj' => 'TJBA: Recuperação e falência por CNPJ (1º grau)',
        'tjba_pje_segundo_grau' => 'TJBA / PJe: Processos do 2º grau (Bahia)',
        'tjrj_eproc_primeiro_grau' => 'TJRJ / eproc: Processos do 1º grau (Rio de Janeiro)',
        'tjrj_eproc_segundo_grau' => 'TJRJ / eproc: Processos do 2º grau (Rio de Janeiro)',
        // ⚠️ O rótulo diz 1º grau porque é o que foi medido. O TJDFT não publica host de 2º grau e
        // nenhuma origem `0000` apareceu nas 90 linhas lidas — ver `TjdftPjePrimeiroGrauFonte`.
        'tjdft_pje_primeiro_grau' => 'TJDFT: Processos do 1º grau (Distrito Federal)',
        'tjdft_pje_segundo_grau' => 'TJDFT: Processos do 2º grau (Distrito Federal)',
        // Justiça do Trabalho pela API pública do `pjekz` — 22 TRTs, os dois graus. O rótulo diz
        // o GRAU porque as duas fontes do mesmo tribunal leem acervos distintos (Vara × Gabinete).
        'trt1_pje_consulta_api_primeiro_grau' => 'TRT1/PJe: Processos trabalhistas, 1º grau (Rio de Janeiro)',
        'trt1_pje_consulta_api_segundo_grau' => 'TRT1/PJe: Processos trabalhistas, 2º grau (Rio de Janeiro)',
        'trt2_pje_consulta_api_primeiro_grau' => 'TRT2/PJe: Processos trabalhistas, 1º grau (São Paulo: capital e Grande SP)',
        'trt2_pje_consulta_api_segundo_grau' => 'TRT2/PJe: Processos trabalhistas, 2º grau (São Paulo: capital e Grande SP)',
        'trt4_pje_consulta_api_primeiro_grau' => 'TRT4/PJe: Processos trabalhistas, 1º grau (Rio Grande do Sul)',
        'trt4_pje_consulta_api_segundo_grau' => 'TRT4/PJe: Processos trabalhistas, 2º grau (Rio Grande do Sul)',
        'trt5_pje_consulta_api_primeiro_grau' => 'TRT5/PJe: Processos trabalhistas, 1º grau (Bahia)',
        'trt5_pje_consulta_api_segundo_grau' => 'TRT5/PJe: Processos trabalhistas, 2º grau (Bahia)',
        'trt6_pje_consulta_api_primeiro_grau' => 'TRT6/PJe: Processos trabalhistas, 1º grau (Pernambuco)',
        'trt6_pje_consulta_api_segundo_grau' => 'TRT6/PJe: Processos trabalhistas, 2º grau (Pernambuco)',
        'trt7_pje_consulta_api_primeiro_grau' => 'TRT7/PJe: Processos trabalhistas, 1º grau (Ceará)',
        'trt7_pje_consulta_api_segundo_grau' => 'TRT7/PJe: Processos trabalhistas, 2º grau (Ceará)',
        'trt8_pje_consulta_api_primeiro_grau' => 'TRT8/PJe: Processos trabalhistas, 1º grau (Pará e Amapá)',
        'trt8_pje_consulta_api_segundo_grau' => 'TRT8/PJe: Processos trabalhistas, 2º grau (Pará e Amapá)',
        'trt9_pje_consulta_api_primeiro_grau' => 'TRT9/PJe: Processos trabalhistas, 1º grau (Paraná)',
        'trt9_pje_consulta_api_segundo_grau' => 'TRT9/PJe: Processos trabalhistas, 2º grau (Paraná)',
        'trt10_pje_consulta_api_primeiro_grau' => 'TRT10/PJe: Processos trabalhistas, 1º grau (Distrito Federal e Tocantins)',
        'trt10_pje_consulta_api_segundo_grau' => 'TRT10/PJe: Processos trabalhistas, 2º grau (Distrito Federal e Tocantins)',
        'trt11_pje_consulta_api_primeiro_grau' => 'TRT11/PJe: Processos trabalhistas, 1º grau (Amazonas e Roraima)',
        'trt11_pje_consulta_api_segundo_grau' => 'TRT11/PJe: Processos trabalhistas, 2º grau (Amazonas e Roraima)',
        'trt12_pje_consulta_api_primeiro_grau' => 'TRT12/PJe: Processos trabalhistas, 1º grau (Santa Catarina)',
        'trt12_pje_consulta_api_segundo_grau' => 'TRT12/PJe: Processos trabalhistas, 2º grau (Santa Catarina)',
        'trt13_pje_consulta_api_primeiro_grau' => 'TRT13/PJe: Processos trabalhistas, 1º grau (Paraíba)',
        'trt13_pje_consulta_api_segundo_grau' => 'TRT13/PJe: Processos trabalhistas, 2º grau (Paraíba)',
        'trt14_pje_consulta_api_primeiro_grau' => 'TRT14/PJe: Processos trabalhistas, 1º grau (Rondônia e Acre)',
        'trt14_pje_consulta_api_segundo_grau' => 'TRT14/PJe: Processos trabalhistas, 2º grau (Rondônia e Acre)',
        'trt15_pje_consulta_api_primeiro_grau' => 'TRT15/PJe: Processos trabalhistas, 1º grau (São Paulo: Campinas e interior)',
        'trt15_pje_consulta_api_segundo_grau' => 'TRT15/PJe: Processos trabalhistas, 2º grau (São Paulo: Campinas e interior)',
        'trt16_pje_consulta_api_primeiro_grau' => 'TRT16/PJe: Processos trabalhistas, 1º grau (Maranhão)',
        'trt16_pje_consulta_api_segundo_grau' => 'TRT16/PJe: Processos trabalhistas, 2º grau (Maranhão)',
        'trt17_pje_consulta_api_primeiro_grau' => 'TRT17/PJe: Processos trabalhistas, 1º grau (Espírito Santo)',
        'trt17_pje_consulta_api_segundo_grau' => 'TRT17/PJe: Processos trabalhistas, 2º grau (Espírito Santo)',
        'trt18_pje_consulta_api_primeiro_grau' => 'TRT18/PJe: Processos trabalhistas, 1º grau (Goiás)',
        'trt18_pje_consulta_api_segundo_grau' => 'TRT18/PJe: Processos trabalhistas, 2º grau (Goiás)',
        'trt19_pje_consulta_api_primeiro_grau' => 'TRT19/PJe: Processos trabalhistas, 1º grau (Alagoas)',
        'trt19_pje_consulta_api_segundo_grau' => 'TRT19/PJe: Processos trabalhistas, 2º grau (Alagoas)',
        'trt20_pje_consulta_api_primeiro_grau' => 'TRT20/PJe: Processos trabalhistas, 1º grau (Sergipe)',
        'trt20_pje_consulta_api_segundo_grau' => 'TRT20/PJe: Processos trabalhistas, 2º grau (Sergipe)',
        'trt21_pje_consulta_api_primeiro_grau' => 'TRT21/PJe: Processos trabalhistas, 1º grau (Rio Grande do Norte)',
        'trt21_pje_consulta_api_segundo_grau' => 'TRT21/PJe: Processos trabalhistas, 2º grau (Rio Grande do Norte)',
        'trt22_pje_consulta_api_primeiro_grau' => 'TRT22/PJe: Processos trabalhistas, 1º grau (Piauí)',
        'trt22_pje_consulta_api_segundo_grau' => 'TRT22/PJe: Processos trabalhistas, 2º grau (Piauí)',
        'trt23_pje_consulta_api_primeiro_grau' => 'TRT23/PJe: Processos trabalhistas, 1º grau (Mato Grosso)',
        'trt23_pje_consulta_api_segundo_grau' => 'TRT23/PJe: Processos trabalhistas, 2º grau (Mato Grosso)',
        'trt24_pje_consulta_api_primeiro_grau' => 'TRT24/PJe: Processos trabalhistas, 1º grau (Mato Grosso do Sul)',
        'trt24_pje_consulta_api_segundo_grau' => 'TRT24/PJe: Processos trabalhistas, 2º grau (Mato Grosso do Sul)',
        // O rótulo diz HISTÓRICO e diz CNJ: é o que separa esta fonte, atrasada e completa, das
        // consultas ao vivo do tribunal, que são recentes e (no PJe) cortadas.
        'datajud_historico' => 'CNJ/DataJud: Histórico completo do processo',
        'trt_processos' => 'Justiça do Trabalho: Processos (TRTs)',
        'receita_situacao_fiscal' => 'Receita Federal: Situação Fiscal',
        // Verticais São Paulo F7–F10 — scaffolds de veredito.
        'mte_certidao_debitos' => 'MTE: Certidão de Débitos Trabalhistas',
        'mte_certidao_debitos_direta' => 'MTE: Certidão de Débitos Trabalhistas',
        'sit_trabalho_escravo' => 'SIT: Trabalho Escravo',
        'rfb_representacao_penal' => 'Receita Federal: Representações Fiscais para Fins Penais',
        'pref_sp_divida_ativa' => 'Prefeitura de São Paulo: Dívida Ativa',
        'pref_sp_cadin' => 'Prefeitura de São Paulo: CADIN',
        'mp_sp_inquerito_civil' => 'MP-SP: Inquérito Civil',
        'pge_sp_divida_ativa' => 'PGE-SP: Dívida Ativa',
        'pge_sp_cndt' => 'PGE-SP: Certidão Negativa de Débitos Tributários',
        'carf_processo' => 'CARF: Processo',
        'comprot_processo' => 'COMPROT: Processo',
        'cade_processos' => 'CADE: Processos',
        'cvm_processo_administrativo' => 'CVM: Processo Administrativo',
        'cnj_seeu_processos' => 'CNJ/SEEU: Processos',
        'ofac_sancoes' => 'OFAC: Sanções',
        'onu_sancoes' => 'ONU: Sanções',
        'ue_sancoes' => 'União Europeia: Sanções',
        'uk_sancoes' => 'Reino Unido: Sanções',
        'pep_cgu' => 'CGU: Pessoas Expostas Politicamente',
        'icij_offshore_leaks' => 'ICIJ: Offshore Leaks',

        // Verticais São Paulo F7–F10 — fontes de dado/gov/cart ainda em manutenção.
        'pref_sp_ccm' => 'Prefeitura de São Paulo: CCM',
        'jucesp_ficha' => 'JUCESP: Ficha cadastral (quadro societário)',
        'jucesp_completa' => 'JUCESP: Ficha completa (histórico de atos)',
        'jucesp_simplificada' => 'JUCESP: Certidão Simplificada',
        'jucesp_documentos' => 'JUCESP: Documentos arquivados (contrato social e alterações)',
        'jucesp_documento' => 'JUCESP: Inteiro teor de ato arquivado',
        'jucesp_nire_socio' => 'JUCESP: Empresas do sócio (busca inversa)',
        'jucesp_nire_socio_direta' => 'JUCESP: Empresas do sócio (busca inversa)',
        'anvisa_empresa' => 'ANVISA: Autorização de Funcionamento (AFE)',
        'pm_sp_licenca_bombeiros' => 'Bombeiros SP: AVCB/CLCB do endereço',
        'avcb_imovel' => 'Bombeiros SP: AVCB/CLCB do imóvel',
        'sivisa_sp' => 'SIVISA-SP: Licença sanitária estadual',
        'car_demonstrativo' => 'CAR: Demonstrativo (Reserva Legal e APP)',
        // O nome diz a ENTRADA, não só a saída: a fonte só aceita `car` e CAR é Cadastro
        // Ambiental RURAL. O título anterior ('ONR — Cartório e matrícula do imóvel') deixava
        // o card indistinguível das fontes de matrícula, e mandava quem tem imóvel urbano
        // para uma consulta que nunca responderia.
        'onr_mapa_registro' => 'Cartório do imóvel rural (por CAR)',
        'pesquisa_previa_bens' => 'Pesquisa de matrículas por CPF/CNPJ (serviço de registro de imóveis)',
        'registradores_matricula' => 'Visualização da matrícula',
        'registradores_matricula_direta' => 'Visualização da matrícula',
        'registradores_certidao' => 'Certidão de inteiro teor da matrícula',
        'registradores_cadeia_dominial' => 'Certidão de cadeia dominial',
        'registradores_pesquisa_qualificada' => 'Pesquisa qualificada de imóveis',
        'registradores_certidao_onus' => 'Certidão de ônus do imóvel',
        'registradores_certidao_vintenaria' => 'Certidão vintenária do imóvel',
        'registradores_certidao_transcricao' => 'Certidão de transcrição',
        'registradores_documento_arquivado' => 'Certidão de documento arquivado',
        'registradores_monitor_registral' => 'Monitor registral da matrícula',
        'registradores_eprotocolo' => 'Protocolo eletrônico de títulos',
        'pesquisa_previa_nacional' => 'Pesquisa de matrículas no Brasil inteiro',
        'cnib_indisponibilidade' => 'Indisponibilidade de bens (relatório do titular)',
        'registradores_certidao_propriedade' => 'Certidão de propriedade (positiva ou negativa)',
        'registradores_certidao_pacto' => 'Certidão de pacto antenupcial',
        'registradores_certidao_condominio' => 'Certidão de convenção de condomínio',
        'registradores_certidao_livro3_garantias' => 'Certidão de garantias (Livro 3)',
        'registradores_certidao_livro3_auxiliar' => 'Certidão de outros registros (Livro 3)',
        'registradores_certidao_agronegocio' => 'Certidão do agronegócio',
        'registradores_certidao_quesitos' => 'Certidão por quesitos',
        'registradores_certidao_negativa_penhor' => 'Certidão negativa de penhor',
        'registradores_certidao_usucapiao' => 'Certidão para fins de usucapião',
        'registradores_certidao_situacao_juridica' => 'Certidão da situação jurídica atualizada do imóvel',
        'registradores_certidao_direta' => 'Certidão de inteiro teor da matrícula',
        'spu_dados_imoveis' => 'SPU: Imóveis da União do titular',
        'spu_certidao_imoveis' => 'SPU: Certidão de imóveis da União',
        'pref_sp_valor_referencia' => 'Prefeitura de São Paulo: Valor de Referência',
    ],

    // Atributos de consultas_incluidas que NÃO são fontes — renderizados inline a partir dos
    // dados já obtidos (ex: parecer_fiscal é um parecer gerado dos dados cadastrais). Não
    // bloqueiam o roteamento pro Laravel nem geram chamada externa.
    'atributos_inline' => ['parecer_fiscal'],

    // Grupos de código InfoSimples → status canônico (fonte: docs/provedores/infosimples/README.md)
    /*
     * A PAUSA entre consultas ao mesmo provedor (`ThrottleProvider`).
     *
     * `espera_fila_s` é quanto um processo espera na fila antes de desistir DA PAUSA — nunca da
     * consulta: estourando, ele segue sem espaçar e registra `throttle: fila cheia` no log. Um
     * `LockTimeoutException` solto ali derrubaria o job de uma consulta JÁ PAGA, que é o oposto do
     * que se quer proteger. Mesma filosofia do `espera_portal_s` do portão do e-SAJ.
     *
     * 🔴 A fila comporta ~(espera / janela + 1) chamadas concorrentes: com 10 s e o `rps` 1 da
     * InfoSimples, são ~11, contra 3 workers hoje. Medido no stress de 2026-09-14 (15 processos:
     * 12 passaram, 3 cederam em ~10 s). Quem escalar worker sobe este número — e o
     * `ThrottleProviderTest` cobra a folga sozinho a cada mudança de `rps`.
     * Detalhe: `docs/plataforma/camada-consultas/pausa-entre-consultas.md`.
     */
    'throttle' => [
        'espera_fila_s' => (int) env('CONSULTAS_THROTTLE_ESPERA_FILA_S', 10),
    ],

    'codigos' => [
        'sucesso' => [200],
        'nao_encontrado' => [612],
        // 611 = a fonte oficial não conseguiu emitir pela internet (dados insuficientes).
        // NÃO é irregularidade — vira INDETERMINADO, preservando a mensagem. Não estorna.
        'indeterminado' => [611],
        'erro_participante' => [608, 619, 620],
        'retry' => [600, 605, 609, 610, 613, 614, 615, 618],
        'fatal' => [601, 602, 603, 604, 606, 607, 617, 621, 622],
    ],

    /*
     * 🔴 O `612` que MENTE — assinaturas de FALHA TÉCNICA no `errors[]` (pendência #22).
     *
     * O `612` normal é a resposta BOA ("a origem não devolveu dados" = nada consta), e 20 fontes
     * em produção dependem disso. Mas a origem devolve o MESMO código quando a máquina dela falhou
     * — e aí "Não encontrada" é mentira, porque nada se descobriu sobre o alvo. Quando o `errors[]`
     * casar com uma destas assinaturas, `ClassificadorCodigo::classificarResposta()` devolve
     * `retry` em vez de `nao_encontrado`: o auto-retry tenta de novo e, se não entregar, o valor é
     * estornado.
     *
     * ⚠️ **É ALLOWLIST de falha, não denylist de "nada consta", e a direção é a segurança.** Todo
     * `612` legítimo TAMBÉM traz `errors[]` — é lá que a origem escreve "Não foram encontrados
     * valores a receber", "Não encontrou nenhuma empresa correspondente", "Não existe imóvel
     * cadastrado para este responsável". Reprovar pela mera presença de `errors[]` derrubaria as 20
     * fontes de uma vez. Assinatura técnica desconhecida mantém o comportamento de hoje; frase de
     * "nada consta" desconhecida nunca vira falha.
     *
     * 🔴 **Antes de acrescentar linha aqui, MEÇA.** A pergunta é "esta frase pode aparecer num
     * 'nada consta' legítimo?". Uma assinatura ampla demais transforma resposta boa em falha
     * estornável — o erro simétrico, e igualmente caro.
     *
     * Medido em 2026-09-11 (`/tmp/ceat-smoke/`, 19 TRTs da CEAT): o TRT18/GO devolveu `612`
     * BILLABLE com "Atenção!Erro ao pesquisar CPF/CNPJ na Receita Federal.", enquanto o TRT3/MG
     * devolveu `615` (já `retry`) com "Falha no serviço de consulta de nomes por CPF/CNPJ" — a
     * MESMA falha com dois códigos. Comparação sem acento e sem caixa.
     */
    'falha_tecnica_612' => array_values(array_filter(array_map('trim', explode('|', (string) env(
        'CONSULTA_FALHA_TECNICA_612',
        // "erro ao <verbo>": a origem afirmando que uma OPERAÇÃO dela falhou. É o TRT18.
        'erro ao '
        // "falha no serviço de…", "falha na consulta…" — a forma que o TRT3 usa no `615`.
        .'|falha no servico'
        .'|falha na consulta'
        .'|erro interno'
        .'|servico indisponivel'
        .'|tente novamente mais tarde'
    ))))),

    // Cobertura parcial do InfoSimples para CND Estadual (SEFAZ por UF). Só estas UFs são
    // consultadas; alvo em UF fora da lista é pulado (sem cobrar). Ajustar à cobertura real
    // do plano InfoSimples. ENV: CONSULTA_CND_ESTADUAL_UFS (CSV). CND Municipal terá tabela
    // cidade→slug própria (cobertura por município).
    'cnd_estadual' => [
        // Default = as 27 UFs listadas no catálogo do repo (docs/provedores/infosimples/README.md,
        // `sefaz/{uf}/certidao-debitos`). NÃO foi verificado contra a cobertura real do plano
        // InfoSimples — ao ativar, conferir e TRIMAR via ENV CONSULTA_CND_ESTADUAL_UFS (CSV) para
        // a cobertura efetiva, senão UFs não atendidas serão chamadas (e cobradas) à toa.
        'ufs_cobertas' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env(
                'CONSULTA_CND_ESTADUAL_UFS',
                'AC,AL,AM,AP,BA,CE,DF,ES,GO,MA,MG,MS,MT,PA,PB,PE,PI,PR,RJ,RN,RO,RR,RS,SC,SE,SP,TO'
            ))
        ))),

        // 🔴 UFs cujo portal exige LOGIN GOV.BR do solicitante. Medido em 2026-08-28 (lote 432,
        // alvo `07464960000151`, Piumhi/MG): `sefaz/mg/certidao-debitos` devolveu
        //
        //   606 · billable · R$ 0,28 · "Um dos pares de parâmetros deve ser informado para login
        //   no gov.br: 'login_cpf'/'login_senha' OU 'pkcs12_cert'/'pkcs12_pass'."
        //
        // ⚠️ O contrato colado do painel (§4.11 do README do provedor) dizia a credencial
        // **OPCIONAL** em MG. É falso, e o erro custa R$ 0,28 por tentativa — a chamada sai,
        // é faturada e volta sem certidão. Só entra aqui UF MEDIDA, nunca suposta: errar para
        // menos custa uma chamada; errar para mais tira do ar uma UF que funcionava.
        //
        // Quem lê é `CndEstadualFonte`: nas UFs desta lista ela injeta a credencial de sistema
        // (`consultas.govbr`) e, sem credencial, fica INDISPONÍVEL em vez de queimar o 606.
        // PE também medida: lote 1014 (18/10/2026), 606 billable sem credencial.
        //
        // 🔴 SP entrou em 06/11/2026, pelo SIDEB. A SEFAZ-SP e a PGE-SP consolidaram a certidão
        // única em 14/10/2026 no SIDEB (`www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos`),
        // que exige conta GOV.BR prata ou superior — e a REVENDA não resolve esse login: a página
        // pública de `sefaz/sp/certidao-debitos` publica como parâmetros exatamente
        // `login_cpf`/`login_senha` **ou** `pkcs12_cert`/`pkcs12_pass`, ou seja, a credencial é do
        // solicitante, igual a MG e PE. Sem SP aqui a chamada sai sem credencial e o provedor
        // fatura a recusa de login sem certidão. A janela 06h–21h de `janelas_portal` continua
        // valendo: ela é que impede a chamada fora do horário de atendimento do portal.
        // Produção: CONSULTA_CND_ESTADUAL_UFS_GOVBR=MG,PE,SP; presença não homologa login.
        'ufs_govbr' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('CONSULTA_CND_ESTADUAL_UFS_GOVBR', 'MG,PE,SP'))
        ))),
    ],

    'sintegra' => [
        // 🔴 UFs em que `sintegra/unificada` exige LOGIN GOV.BR. Medido em 2026-09-23 (lotes
        // 734/735, alvo `09162318000143`, Betim/MG): `606` · billable · R$ 0,23 — "Um dos pares de
        // parâmetros deve ser informado para login no gov.br". Mesma regra da CND Estadual: só UF
        // MEDIDA entra. Quem lê é `SintegraFonte`: injeta a credencial de sistema
        // (`consultas.govbr`) e, sem ela, fica INDISPONÍVEL em vez de queimar o 606.
        'ufs_govbr' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('CONSULTA_SINTEGRA_UFS_GOVBR', 'MG'))
        ))),
    ],

    // ── Orçamento de tempo do job de consulta ────────────────────────────────────────────────
    //
    // 🔴 O worker roda com `--timeout=600`, e isso QUASE custou uma entrega. Medido no lote 432
    // (2026-08-28): duas certidões do TJMG num alvo consumiram **591 s de 600** — nove segundos de
    // folga. O que morre ali morre DEPOIS de o tribunal já ter protocolado: o dinheiro volta, mas
    // ficam solicitações órfãs que o cliente não recebe. Foi exatamente o desfecho do lote 431.
    //
    // A fonte lenta não é lenta por defeito: o TJMG tem DUAS etapas com um e-mail no meio
    // (iniciar ~69 s → código ~22 s → confirmar ~121 s → andamento ~40 s ≈ 254 s por natureza).
    //
    // 🔴 O teto NÃO é escolhido, é DERIVADO de `queue.connections.database.retry_after`: job que
    // passa do `retry_after` é re-reservado enquanto ainda roda, e aí o tribunal recebe o pedido
    // DUAS vezes. A margem de 100 s cobre o intervalo de varredura da fila.
    'orcamento_job' => [
        'base' => (int) env('CONSULTAS_JOB_TIMEOUT', 600),

        // Segundos EXTRA por fonte medidamente lenta. Só entra aqui o que foi cronometrado.
        'extra_por_fonte' => [
            'certidao_tjmg_civel' => 300,
            'certidao_tjmg_criminal' => 300,
            // CEAT física pelo nó `rpa-ceat`: TRT5 com vouchers da AWS leva até ~9 min (prazo do nó).
            'ceat_trt' => 300,
            // PJe TJBA por parte: até 25 captchas de ~25 s + conferência de fichas (2026-10-05).
            'tjba_pje_primeiro_grau' => 300,
            'tjba_pje_segundo_grau' => 300,
            // Projudi TJBA por documento: a relação pagina de 28 em 28 e litigante massivo tem
            // centenas de páginas — EMBASA 446 em ~625 s e Bradesco 616 em ~708 s (medido em
            // 07/11/2026). Sem este extra o job morria aos 600 s com o captcha já pago.
            'tjba_projudi_primeiro_grau' => 300,
            // TJTO: o relogin gov.br sob demanda leva 76 s na mediana e até 207 s (57 aceitos até 15/12/2026).
            'certidao_tjto_civel_1g' => 240,
            'certidao_tjto_civel_2g' => 240,
            'certidao_tjto_criminal_1g' => 240,
            'certidao_tjto_criminal_2g' => 240,
            'certidao_tjto_falencia_1g' => 240,
            'certidao_tjto_execucao_fiscal_1g' => 240,
            'certidao_tjto_geral_1g' => 240,
            'certidao_tjto_tutela_curatela_1g' => 240,
            'certidao_tjto_geral_2g' => 240,
            'tjto_eproc_primeiro_grau' => 240,
            'tjto_eproc_segundo_grau' => 240,
        ],
    ],

    // ── Janelas de ATENDIMENTO dos portais oficiais ──────────────────────────────────────────
    //
    // 🔴 Portal com horário comercial recusa fora dele, e a recusa vem FATURADA. Medido em
    // 2026-08-25 (lote 382): o comprovante da SEFAZ-SP traz no rodapé "Sistema disponível em dias
    // úteis das 06:00 às 21:00 hrs". Chamar às 22h é R$ 0,24 por nada — o mesmo erro que o
    // `ExpedienteCartorio` já tinha eliminado do backoff do RI Digital, agora na porta de entrada.
    //
    // Formato: `{chave-da-fonte} => {UF|'*'} => janela`. A janela é a mesma do `ExpedienteCartorio`
    // (`timezone`, `inicio`, `fim`, `dias` ISO, `feriados` YYYY-MM-DD) mais `origem`, que é o nome
    // que aparece na tela. `inicio`/`fim` são OBRIGATÓRIOS: sem os dois a janela é ignorada, em vez
    // de herdar o 9h–16h de cartório e fechar um portal que atende o dia inteiro.
    //
    // 🔴 Só entra aqui horário MEDIDO na origem (rodapé do portal, página de ajuda, comprovante
    // arquivado). UF sem medição fica de fora e continua sendo consultada 24h — errar para menos
    // custa uma chamada; errar para mais é venda recusada com o portal aberto.
    //
    // Quem lê isto é `App\Services\Consultas\JanelaPortal`, chamado no `aplicavelPara()` da
    // fonte — o mesmo gate da cobertura por UF, então o job pula sem cobrar (e estorna no lote
    // avulso) e o catálogo já mostra a fonte como indisponível com o motivo.
    'janelas_portal' => [
        'cnd_estadual' => [
            'SP' => [
                'origem' => 'O sistema de Certidão de Débitos Não Inscritos da SEFAZ-SP',
                'timezone' => 'America/Sao_Paulo',
                'inicio' => '06:00',
                'fim' => '21:00',
                'dias' => [1, 2, 3, 4, 5],
                // Feriados NACIONAIS já entram sozinhos (ver ExpedienteCartorio). Aqui só os
                // estaduais/municipais que alguém medir, no formato `YYYY-MM-DD`.
                'feriados' => [],
            ],
        ],
    ],

    // Kill-switch das janelas acima. Portal que muda de horário sem avisar não pode exigir deploy
    // para voltar a vender: `CONSULTAS_JANELAS_PORTAL=0` faz toda fonte voltar a ser consultada
    // 24h. Os testes o desligam (phpunit.xml) para não depender da hora em que a suíte roda.
    'janelas_portal_ativas' => filter_var(
        env('CONSULTAS_JANELAS_PORTAL', true),
        FILTER_VALIDATE_BOOLEAN,
    ),

    // Cobertura CND Municipal: mapa "{uf}:{cidade-normalizada}" → slug InfoSimples. O slug NÃO
    // é gerável do nome (ex: "Rio de Janeiro" → pref/rj/rio-janeiro/cnd, sem "de"), então é
    // explícito. Cidade do alvo vem do cadastro (minhareceita). Cidade fora do mapa → INDISPONÍVEL.
    // Inicial = cidades com slug /cnd explícito no catálogo do repo; COMPLETAR/validar via InfoSimples.
    // CEAT por TRT: quais regionais NÃO atendem hoje. Diferente de `SEM_CEAT` (TRT22, que nunca
    // teve endpoint): aqui a origem existe mas está fora do ar, e isso muda sem aviso. Estado de
    // TRTs com a CEAT fora do ar na origem. Enquanto listado, o alvo daquela UF recebe INDISPONIVEL
    // **sem cobrar**, em vez de falhar. Reabrir = tirar do CSV, sem deploy — e o valor vive no DEFAULT
    // abaixo, porque a env não está setada em produção: mudar exige `config:cache` em app, worker e
    // scheduler.
    //
    // 2026-07-29, do painel: TRT7/CE, TRT8/PA+AP, TRT11/AM+RR, TRT16/MA e TRT20/SE indisponíveis.
    // 2026-09-11, medido TRT a TRT (docs/provedores/infosimples/README.md §5.2): TRT7, TRT8 e TRT11
    // EMITIRAM certidão (`200`) e foram reabertos; TRT16 e TRT20 seguiram em `605`; o TRT21/RN, que
    // estava à venda, deu `605` nas três tentativas do dia e entrou. `607` não prova origem de pé — é
    // validação de parâmetro do provedor; quem reabre é o `200`.
    // 2026-09-11, reteste do TRT18/GO com os params corrigidos (`cpf_requerente`+`nome_requerente`):
    // passou da validação e a ORIGEM falhou — `612` BILLABLE, "Erro ao pesquisar CPF/CNPJ na Receita
    // Federal". `612` não é falha estornável (é resposta "boa"), então o alvo de GO pagava R$ 1,00
    // para receber `NAO_ENCONTRADA` — numa CEAT isso se lê como "não há ações". Pausado até a origem
    // voltar; o rótulo enganoso do `612`-com-erro é pendência de admin à parte.
    'ceat' => [
        'trts_indisponiveis' => array_values(array_filter(array_map(
            'intval',
            array_filter(array_map('trim', explode(',', (string) env('CONSULTA_CEAT_TRTS_INDISPONIVEIS', '16,18,20,21')))),
        ))),
    ],

    /**
     * Municípios atendidos pelo caminho DIRETO (sistema da própria prefeitura), fora da cobertura
     * do provedor. Chave = "uf:cidade-normalizada" — a mesma grafia do mapa de `cnd_municipal`.
     *
     * Município novo do WebCidadão entra aqui e mais nada: o `codAux` é o código dele no sistema,
     * lido da URL de serviços do site da prefeitura.
     */
    'cnd_municipal_direta' => [
        'municipios' => [
            'sp:sao-paulo' => ['nome' => 'São Paulo', 'uf' => 'SP', 'sistema' => 'sp_certidao_anonima', 'ativo' => (bool) env('CND_MUNICIPAL_SP_ATIVO', false)],
            'mg:piumhi' => ['cod_aux' => env('WEBCIDADAO_COD_PIUMHI', '9CHJUT'), 'nome' => 'Piumhi', 'uf' => 'MG', 'sistema' => 'webcidadao'],
        ],
    ],

    /**
     * Certidão de débitos do IMÓVEL pela inscrição imobiliária, no sistema da prefeitura.
     * Chave = "uf:cidade-normalizada", a mesma grafia de `cnd_municipal_direta`.
     *
     * Município novo do Tributos Web entra aqui e mais nada: `base_url` é o contexto do sistema
     * no domínio da prefeitura (o caminho antes de `/loginWeb.jsp`), lido do site dela.
     * `ativo => false` deixa a cidade fora da cobertura sem apagar o que se sabe dela.
     *
     * - Vila Velha: aba medida em 26/11/2026 (captcha aceito, "Nenhum cadastro foi encontrado.").
     * - Cariacica: mesma aba e mesmos campos (`i25…`), conferidos por GET em 26/11/2026.
     * - Serra: mesma aba, mas o HTTPS da `:8080` responde com cadeia de certificado incompleta
     *   (curl 60). Fica inativa: verificação de TLS não se desliga para buscar documento oficial.
     * - Guarapari roda versão antiga (`/tb/`, `execobj=ServicoCertidaoNegativaContrib`) e precisa
     *   de medição própria antes de entrar.
     */
    /*
     * Situação fiscal do imóvel (07/12/2026): IPTU em aberto e dívida ativa pela inscrição, SEM fé
     * pública. Mapa próprio, porque a cobertura difere da certidão. Linha nova = cidade provada.
     */
    'situacao_fiscal_imovel' => [
        'municipios' => [
            // Prescon (Oracle APEX), sem captcha; provado em 07/12/2026 pelo driver.
            'sp:itapecerica-da-serra' => ['nome' => 'Itapecerica da Serra', 'uf' => 'SP', 'sistema' => 'prescon', 'app' => '1679',
                'base_url' => env('PRESCON_ITAPECERICA_BASE_URL', 'https://itapecericadaserra.presconinformatica.com.br/ords/pmis/')],
            // São Paulo (08/12/2026): o mesmo robô e formulário anônimo da certidão de IPTU; diz SE há
            // débito, não quanto (os extratos pedem login). Pausa junto com a certidão de SP.
            'sp:sao-paulo' => ['nome' => 'São Paulo', 'uf' => 'SP', 'sistema' => 'sp_certidao_anonima',
                'base_url' => 'https://duc.prefeitura.sp.gov.br/certidoes', 'ativo' => (bool) env('CND_IMOVEL_SP_ATIVO', true)],
        ],
    ],

    'cnd_imovel_municipal' => [
        'municipios' => [
            'es:vila-velha' => ['nome' => 'Vila Velha', 'uf' => 'ES', 'sistema' => 'tributos_web', 'base_url' => env('TRIBUTOS_WEB_VILA_VELHA', 'https://tributacao.vilavelha.es.gov.br/tbw')],
            // Cariacica: mesmo sistema de Vila Velha, mas sem emissão real com inscrição de lá.
            'es:cariacica' => ['nome' => 'Cariacica', 'uf' => 'ES', 'sistema' => 'tributos_web', 'base_url' => env('TRIBUTOS_WEB_CARIACICA', 'https://sistemas.cariacica.es.gov.br/tbw'), 'ativo' => (bool) env('CND_IMOVEL_CARIACICA_ATIVO', false)],
            'es:serra' => ['nome' => 'Serra', 'uf' => 'ES', 'sistema' => 'tributos_web', 'base_url' => 'https://tributacao.serra.es.gov.br:8080/tbserra', 'ativo' => false],
            // Mesmo formulário de Vila Velha (aba `tabCertNegImovel`, prefixo i25, captcha de imagem),
            // sondado em 29/11/2026, MAS com o campo "CNPJ/CPF do Proprietário" (`{p}cnpj`). Duas
            // inscrições de leilão por cidade deram "Cadastro de Imobiliário/Contribuinte não
            // localizado" com o campo vazio: provável que exijam o par inscrição + documento do dono.
            // Fechadas até a emissão real. docs/provedores/prefeituras/tributos-web.md.
            'sp:mogi-das-cruzes' => ['nome' => 'Mogi das Cruzes', 'uf' => 'SP', 'sistema' => 'tributos_web', 'base_url' => env('TRIBUTOS_WEB_MOGI_DAS_CRUZES', 'https://servicos.mogidascruzes.sp.gov.br/tbw'), 'ativo' => false],
            'sp:itaquaquecetuba' => ['nome' => 'Itaquaquecetuba', 'uf' => 'SP', 'sistema' => 'tributos_web', 'base_url' => env('TRIBUTOS_WEB_ITAQUAQUECETUBA', 'https://itaquaquecetuba.siltecnologia.com.br'), 'ativo' => false],
            'sp:sertaozinho' => ['nome' => 'Sertãozinho', 'uf' => 'SP', 'sistema' => 'tributos_web', 'base_url' => env('TRIBUTOS_WEB_SERTAOZINHO', 'https://pmsertaozinho.smarapd.com.br/tb'), 'ativo' => false],
            'sp:cubatao' => ['nome' => 'Cubatão', 'uf' => 'SP', 'sistema' => 'tributos_web', 'base_url' => env('TRIBUTOS_WEB_CUBATAO', 'https://smarweb.cubatao.sp.gov.br/tbw'), 'ativo' => false],
            // Capitais com sistema próprio (27/11/2026). BH aberta em 28/11/2026 depois das emissões
            // reais; SP aberta em 29/11/2026, com o robô no nó próprio `rpa-sp-iptu` (recriar o rpa-1
            // derruba os Chromes gov.br) e emissão pelo alvo do endpoint.
            // docs/provedores/prefeituras/sp-certidao-imovel.md e pbh-cnd-online.md.
            'sp:sao-paulo' => ['nome' => 'São Paulo', 'uf' => 'SP', 'sistema' => 'sp_certidao_anonima', 'base_url' => 'https://duc.prefeitura.sp.gov.br/certidoes', 'ativo' => (bool) env('CND_IMOVEL_SP_ATIVO', true)],
            'mg:belo-horizonte' => ['nome' => 'Belo Horizonte', 'uf' => 'MG', 'sistema' => 'pbh_cnd_online', 'base_url' => 'https://cnd.pbh.gov.br/CNDOnline', 'ativo' => (bool) env('CND_IMOVEL_BH_ATIVO', true)],
            // Rio: driver HTTP medido em 30/11/2026 (três certidões reais por script). Fechado até a
            // emissão pelo alvo do endpoint. docs/provedores/prefeituras/rio-certidao-fiscal.md.
            'rj:rio-de-janeiro' => ['nome' => 'Rio de Janeiro', 'uf' => 'RJ', 'sistema' => 'rio_certidao_fiscal', 'base_url' => 'https://www2.rio.rj.gov.br/smf/iptucertfiscal', 'ativo' => (bool) env('CND_IMOVEL_RIO_ATIVO', true)],
            // e-Cidade (DBSeller), certidão conjunta do imóvel pela matrícula municipal, HTTP puro sem captcha.
            // Aberta em 30/11/2026 (emissão pelo alvo do endpoint). docs/provedores/prefeituras/ecidade-imovel.md.
            'rj:niteroi' => ['nome' => 'Niterói', 'uf' => 'RJ', 'sistema' => 'ecidade_matricula', 'base_url' => 'https://portais.niteroi.rj.gov.br/e-cidadeonline', 'identificador' => 'matricula', 'ativo' => true],
            // Campinas, Certidões Web (sistema próprio da prefeitura), certidão pelo código cartográfico, com
            // Cloudflare Turnstile resolvido sem proxy. Aberta em 01/12/2026 (positiva com efeito de negativa emitida
            // pelo driver em produção). docs/provedores/prefeituras/campinas-certidoes-web.md.
            'sp:campinas' => ['nome' => 'Campinas', 'uf' => 'SP', 'sistema' => 'campinas_certidoes_web', 'base_url' => 'https://certidoes-web.campinas.sp.gov.br', 'identificador' => 'cartografico', 'ativo' => (bool) env('CND_IMOVEL_CAMPINAS_ATIVO', true)],
            // GRP da Thema (JSF), acesso externo da certidão negativa do imóvel; `entidade` = número do programa.
            // Captcha de imagem. Aberta em 01/12/2026 (negativa emitida pelo driver em produção).
            // docs/provedores/prefeituras/thema-grp.md.
            'sp:maua' => ['nome' => 'Mauá', 'uf' => 'SP', 'sistema' => 'thema_grp', 'base_url' => 'https://e-gov.maua.sp.gov.br', 'entidade' => '684841', 'ativo' => (bool) env('CND_IMOVEL_MAUA_ATIVO', true)],
            // Vitória, sistema tributário próprio (ASP.NET), certidão pela INSCRIÇÃO FISCAL do carnê, sem captcha.
            // Aberta em 01/12/2026 (negativa emitida pelo driver em produção). docs/provedores/prefeituras/vitoria-tributario.md.
            'es:vitoria' => ['nome' => 'Vitória', 'uf' => 'ES', 'sistema' => 'vitoria_tributario', 'base_url' => 'https://tributario.vitoria.es.gov.br/Servicos', 'identificador' => 'inscricao_fiscal', 'ativo' => (bool) env('CND_IMOVEL_VITORIA_ATIVO', true)],
            // São Luís, sistema próprio (JSF), certidão pela inscrição de 17 dígitos; ALTCHA resolvido no PHP. Aberta em
            // 02/01/2027 (negativa emitida pelo driver). docs/provedores/prefeituras/sao-luis-stm.md.
            'ma:sao-luis' => ['nome' => 'São Luís', 'uf' => 'MA', 'sistema' => 'stm_sao_luis', 'base_url' => 'https://stm.semfaz.saoluis.ma.gov.br', 'ativo' => (bool) env('CND_IMOVEL_SAO_LUIS_ATIVO', true)],
            // Portal SIAT da DSF, certidão negativa imobiliária pela inscrição, sem captcha. Aberta em 01/12/2026
            // (negativa emitida pelo driver em produção). docs/provedores/prefeituras/dsf-siat.md.
            'sp:sorocaba' => ['nome' => 'Sorocaba', 'uf' => 'SP', 'sistema' => 'dsf_siat', 'base_url' => 'https://portalsiat.sorocaba.sp.gov.br', 'ativo' => (bool) env('CND_IMOVEL_SOROCABA_ATIVO', true)],
            // Siap e-Gov (GeoSiap), certidão pela inscrição só com dígitos e os zeros à esquerda, uma instalação por
            // prefeitura. Jacareí, Nilópolis e Japeri sem captcha, abertas em 01/12/2026 (certidões emitidas pelo driver
            // em produção). São Gonçalo tem captcha de imagem e os 9 imóveis testados tinham débito: fechada até a
            // primeira certidão emitida. docs/provedores/prefeituras/siap-egov.md.
            'sp:jacarei' => ['nome' => 'Jacareí', 'uf' => 'SP', 'sistema' => 'siap_egov', 'base_url' => 'https://egov.jacarei.sp.gov.br/pmjacarei/websis', 'ativo' => true],
            'rj:nilopolis' => ['nome' => 'Nilópolis', 'uf' => 'RJ', 'sistema' => 'siap_egov', 'base_url' => 'https://pmnilopolis.geosiap.net.br/pmnilopolis/websis', 'ativo' => true],
            'rj:japeri' => ['nome' => 'Japeri', 'uf' => 'RJ', 'sistema' => 'siap_egov', 'base_url' => 'https://japeri.geosiap.net.br/pmjaperi/websis', 'ativo' => true],
            'rj:sao-goncalo' => ['nome' => 'São Gonçalo', 'uf' => 'RJ', 'sistema' => 'siap_egov', 'base_url' => 'https://sistema.pmsg.rj.gov.br/pmsaogoncalo/websis', 'ativo' => false],
            // Cetil, Portal do Cidadão (30/11/2026): certidão pelo número do cadastro imobiliário, uma instalação por
            // prefeitura, mesmo formulário, sem captcha. Araruama e Montes Claros abertas (emissão pelo alvo do endpoint,
            // 30/11/2026); as outras, fechadas até a sua. Fora: São Roque e
            // Arcos (só CPF/CNPJ do dono), São Pedro (sequência), Itaperuna e Guariba (sem resposta), Teodoro
            // Sampaio (só HTTP). docs/provedores/prefeituras/cetil-cidadao.md.
            'mg:montes-claros' => ['nome' => 'Montes Claros', 'uf' => 'MG', 'sistema' => 'cetil_cidadao', 'base_url' => 'https://servicos1.montesclaros.mg.gov.br/cidadao', 'identificador' => 'cadastro', 'ativo' => true],
            'rj:araruama' => ['nome' => 'Araruama', 'uf' => 'RJ', 'sistema' => 'cetil_cidadao', 'base_url' => 'https://webapp1-araruama.cidade360.cloud:8443/cidadao', 'identificador' => 'cadastro', 'ativo' => true],
            'sp:campo-limpo-paulista' => ['nome' => 'Campo Limpo Paulista', 'uf' => 'SP', 'sistema' => 'cetil_cidadao', 'base_url' => 'https://webapp1-campolimpopaulista.cidade360.cloud:8443/cidadao', 'identificador' => 'cadastro', 'ativo' => false],
            'rj:paraiba-do-sul' => ['nome' => 'Paraíba do Sul', 'uf' => 'RJ', 'sistema' => 'cetil_cidadao', 'base_url' => 'https://webapp1-paraibadosul.cidade360.cloud:8443/cidadao', 'identificador' => 'cadastro', 'ativo' => false],
            'rj:santo-antonio-de-padua' => ['nome' => 'Santo Antônio de Pádua', 'uf' => 'RJ', 'sistema' => 'cetil_cidadao', 'base_url' => 'https://webapp1-stapadua.cidade360.cloud:8443/cidadao', 'identificador' => 'cadastro', 'ativo' => false],
            'sp:barrinha' => ['nome' => 'Barrinha', 'uf' => 'SP', 'sistema' => 'cetil_cidadao', 'base_url' => 'https://webapp1-barrinha.cidade360.cloud:8443/cidadao', 'identificador' => 'cadastro', 'ativo' => false],
            'rj:quissama' => ['nome' => 'Quissamã', 'uf' => 'RJ', 'sistema' => 'cetil_cidadao', 'base_url' => 'https://webapp1-quissama.cidade360.cloud:8443/cidadao', 'identificador' => 'cadastro', 'ativo' => false],
            // Conam (portal do cidadão, 30/11/2026): uma pasta por prefeitura no mesmo host, sem captcha.
            // Abertas Ferraz, Poá, Caieiras, Itapeva, Porto Ferreira, Santa Rita do Passa Quatro e Igaraçu do
            // Tietê e Barra Bonita (emissão pelo alvo do endpoint, 30/11/2026); as demais,
            // fechadas até a sua. Fora: Praia Grande (reCAPTCHA Enterprise)
            // e Mairiporã (código + inscrição juntos e captcha). docs/provedores/prefeituras/conam-cidadao.md.
            'sp:ferraz-de-vasconcelos' => ['nome' => 'Ferraz de Vasconcelos', 'uf' => 'SP', 'sistema' => 'conam_cidadao', 'base_url' => 'https://portal.cidadao.conam.com.br/ferrazdevasconcelos', 'ativo' => true],
            'sp:poa' => ['nome' => 'Poá', 'uf' => 'SP', 'sistema' => 'conam_cidadao', 'base_url' => 'https://portal.cidadao.conam.com.br/poa', 'ativo' => true],
            'sp:cacapava' => ['nome' => 'Caçapava', 'uf' => 'SP', 'sistema' => 'conam_cidadao', 'base_url' => 'https://portal.cidadao.conam.com.br/cacapava', 'ativo' => false],
            'sp:caieiras' => ['nome' => 'Caieiras', 'uf' => 'SP', 'sistema' => 'conam_cidadao', 'base_url' => 'https://portal.cidadao.conam.com.br/caieiras', 'ativo' => true],
            'sp:itapeva' => ['nome' => 'Itapeva', 'uf' => 'SP', 'sistema' => 'conam_cidadao', 'base_url' => 'https://portal.cidadao.conam.com.br/itapeva', 'identificador' => 'codigo', 'ativo' => true],
            'sp:bebedouro' => ['nome' => 'Bebedouro', 'uf' => 'SP', 'sistema' => 'conam_cidadao', 'base_url' => 'https://portal.cidadao.conam.com.br/bebedouro', 'ativo' => false],
            'sp:embu-guacu' => ['nome' => 'Embu-Guaçu', 'uf' => 'SP', 'sistema' => 'conam_cidadao', 'base_url' => 'https://portal.cidadao.conam.com.br/embuguacu', 'identificador' => 'codigo', 'ativo' => false],
            'sp:porto-ferreira' => ['nome' => 'Porto Ferreira', 'uf' => 'SP', 'sistema' => 'conam_cidadao', 'base_url' => 'https://portal.cidadao.conam.com.br/portoferreira', 'ativo' => true],
            'sp:cabreuva' => ['nome' => 'Cabreúva', 'uf' => 'SP', 'sistema' => 'conam_cidadao', 'base_url' => 'https://portal.cidadao.conam.com.br/cabreuva', 'ativo' => false],
            'sp:barra-bonita' => ['nome' => 'Barra Bonita', 'uf' => 'SP', 'sistema' => 'conam_cidadao', 'base_url' => 'https://portal.cidadao.conam.com.br/barrabonita', 'ativo' => true],
            'sp:cordeiropolis' => ['nome' => 'Cordeirópolis', 'uf' => 'SP', 'sistema' => 'conam_cidadao', 'base_url' => 'https://portal.cidadao.conam.com.br/cordeiropolis', 'ativo' => false],
            'sp:santa-rita-do-passa-quatro' => ['nome' => 'Santa Rita do Passa Quatro', 'uf' => 'SP', 'sistema' => 'conam_cidadao', 'base_url' => 'https://portal.cidadao.conam.com.br/santarita', 'ativo' => true],
            'sp:cajuru' => ['nome' => 'Cajuru', 'uf' => 'SP', 'sistema' => 'conam_cidadao', 'base_url' => 'https://portal.cidadao.conam.com.br/cajuru', 'ativo' => false],
            'sp:igaracu-do-tiete' => ['nome' => 'Igaraçu do Tietê', 'uf' => 'SP', 'sistema' => 'conam_cidadao', 'base_url' => 'https://portal.cidadao.conam.com.br/igaracutiete', 'ativo' => true],
            // Betha Cidadão Web (30/11/2026): as entidades do Sudeste cuja tela "Certidão negativa de
            // imóvel" aceita a inscrição, maiores primeiro. `entidade` é o código da prefeitura no
            // portal. Ribeirão das Neves, Timóteo e Rincão pedem captcha. `identificador => codigo`: a tela não
            // aceita a inscrição, só o código do imóvel (21 cidades). Abertas as 20 com emissão
            // pelo alvo do endpoint em 30/11/2026 (inscrições de editais de leilão); as demais,
            // fechadas até a sua. Ficaram de fora 17 que só emitem pelo CPF/CNPJ do dono e 19 que
            // não abrem a área do contribuinte. docs/provedores/prefeituras/betha-cidadao-web.md.
            'mg:ribeirao-das-neves' => ['nome' => 'Ribeirão das Neves', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '8400', 'ativo' => false],
            'mg:divinopolis' => ['nome' => 'Divinópolis', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '10065', 'ativo' => true],
            'mg:ibirite' => ['nome' => 'Ibirité', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '12004', 'ativo' => true],
            'sp:atibaia' => ['nome' => 'Atibaia', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '11229', 'ativo' => true],
            'mg:varginha' => ['nome' => 'Varginha', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '9916', 'ativo' => true],
            'mg:conselheiro-lafaiete' => ['nome' => 'Conselheiro Lafaiete', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '7949', 'identificador' => 'codigo', 'ativo' => false],
            'rj:resende' => ['nome' => 'Resende', 'uf' => 'RJ', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '195', 'ativo' => true],
            'sp:araras' => ['nome' => 'Araras', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '955', 'ativo' => true],
            'mg:barbacena' => ['nome' => 'Barbacena', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '668', 'ativo' => true],
            'mg:itauna' => ['nome' => 'Itaúna', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '4825', 'ativo' => true],
            'mg:para-de-minas' => ['nome' => 'Pará de Minas', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '7267', 'ativo' => false],
            'mg:timoteo' => ['nome' => 'Timóteo', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '6896', 'ativo' => false],
            'mg:alfenas' => ['nome' => 'Alfenas', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '374', 'ativo' => true],
            'mg:formiga' => ['nome' => 'Formiga', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '1173', 'ativo' => true],
            'mg:mariana' => ['nome' => 'Mariana', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '643', 'identificador' => 'codigo', 'ativo' => false],
            'sp:batatais' => ['nome' => 'Batatais', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '9173', 'ativo' => true],
            'rj:cachoeiras-de-macacu' => ['nome' => 'Cachoeiras de Macacu', 'uf' => 'RJ', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '89', 'identificador' => 'codigo', 'ativo' => true],
            'mg:congonhas' => ['nome' => 'Congonhas', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '836', 'ativo' => false],
            'mg:lagoa-da-prata' => ['nome' => 'Lagoa da Prata', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '3202', 'ativo' => true],
            'sp:jardinopolis' => ['nome' => 'Jardinópolis', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '415', 'identificador' => 'codigo', 'ativo' => true],
            'sp:serrana' => ['nome' => 'Serrana', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '1134', 'identificador' => 'codigo', 'ativo' => true],
            'sp:socorro' => ['nome' => 'Socorro', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '12008', 'ativo' => true],
            'mg:ouro-branco' => ['nome' => 'Ouro Branco', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '2356', 'ativo' => false],
            'sp:santa-fe-do-sul' => ['nome' => 'Santa Fé do Sul', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '9325', 'ativo' => true],
            'sp:aguai' => ['nome' => 'Aguaí', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '4568', 'identificador' => 'codigo', 'ativo' => false],
            'rj:itatiaia' => ['nome' => 'Itatiaia', 'uf' => 'RJ', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '98', 'identificador' => 'codigo', 'ativo' => false],
            'mg:claudio' => ['nome' => 'Cláudio', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '3333', 'ativo' => true],
            'mg:sacramento' => ['nome' => 'Sacramento', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '2886', 'identificador' => 'codigo', 'ativo' => false],
            'mg:mantena' => ['nome' => 'Mantena', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '4915', 'ativo' => false],
            'rj:pinheiral' => ['nome' => 'Pinheiral', 'uf' => 'RJ', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '448', 'ativo' => true],
            'sp:dois-corregos' => ['nome' => 'Dois Córregos', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '1135', 'identificador' => 'codigo', 'ativo' => false],
            'mg:carmo-do-cajuru' => ['nome' => 'Carmo do Cajuru', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '2463', 'ativo' => false],
            'sp:santa-rosa-de-viterbo' => ['nome' => 'Santa Rosa de Viterbo', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '1617', 'ativo' => true],
            'mg:minas-novas' => ['nome' => 'Minas Novas', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '12130', 'ativo' => false],
            'sp:santa-gertrudes' => ['nome' => 'Santa Gertrudes', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '820', 'identificador' => 'codigo', 'ativo' => false],
            'es:atilio-vivacqua' => ['nome' => 'Atílio Vivácqua', 'uf' => 'ES', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '270', 'ativo' => false],
            'es:brejetuba' => ['nome' => 'Brejetuba', 'uf' => 'ES', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '272', 'ativo' => false],
            'mg:alto-caparao' => ['nome' => 'Alto Caparaó', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '7982', 'ativo' => false],
            'mg:alvinopolis' => ['nome' => 'Alvinópolis', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '12150', 'ativo' => false],
            'mg:botelhos' => ['nome' => 'Botelhos', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '904', 'identificador' => 'codigo', 'ativo' => false],
            'mg:bugre' => ['nome' => 'Bugre', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '12141', 'ativo' => false],
            'mg:guaranesia' => ['nome' => 'Guaranésia', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '886', 'ativo' => false],
            'mg:igaratinga' => ['nome' => 'Igaratinga', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '3361', 'identificador' => 'codigo', 'ativo' => false],
            'mg:itaguara' => ['nome' => 'Itaguara', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '2990', 'ativo' => false],
            'mg:itatiaiucu' => ['nome' => 'Itatiaiuçu', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '1128', 'ativo' => false],
            'mg:luz' => ['nome' => 'Luz', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '3246', 'ativo' => false],
            'mg:santa-maria-de-itabira' => ['nome' => 'Santa Maria de Itabira', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '11972', 'ativo' => false],
            'mg:santana-da-vargem' => ['nome' => 'Santana da Vargem', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '5390', 'ativo' => false],
            'mg:santo-antonio-do-amparo' => ['nome' => 'Santo Antônio do Amparo', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '3706', 'ativo' => false],
            'mg:sao-jose-do-goiabal' => ['nome' => 'São José do Goiabal', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '12133', 'ativo' => false],
            'mg:sao-sebastiao-do-oeste' => ['nome' => 'São Sebastião do Oeste', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '3321', 'identificador' => 'codigo', 'ativo' => false],
            'mg:serrania' => ['nome' => 'Serrania', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '1947', 'ativo' => false],
            'rj:cambuci' => ['nome' => 'Cambuci', 'uf' => 'RJ', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '7491', 'identificador' => 'codigo', 'ativo' => false],
            'rj:porto-real' => ['nome' => 'Porto Real', 'uf' => 'RJ', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '2904', 'ativo' => false],
            'rj:rio-das-flores' => ['nome' => 'Rio das Flores', 'uf' => 'RJ', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '134', 'identificador' => 'codigo', 'ativo' => false],
            'sp:areias' => ['nome' => 'Areias', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '1710', 'ativo' => false],
            'sp:cassia-dos-coqueiros' => ['nome' => 'Cássia dos Coqueiros', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '3568', 'identificador' => 'codigo', 'ativo' => false],
            'sp:cunha' => ['nome' => 'Cunha', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '2077', 'ativo' => false],
            'sp:gaviao-peixoto' => ['nome' => 'Gavião Peixoto', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '635', 'identificador' => 'codigo', 'ativo' => false],
            'sp:guatapara' => ['nome' => 'Guatapará', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '568', 'ativo' => false],
            'sp:itaoca' => ['nome' => 'Itaoca', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '2671', 'identificador' => 'codigo', 'ativo' => false],
            'sp:jambeiro' => ['nome' => 'Jambeiro', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '1090', 'ativo' => false],
            'sp:mirante-do-paranapanema' => ['nome' => 'Mirante do Paranapanema', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '7487', 'identificador' => 'codigo', 'ativo' => false],
            'sp:natividade-da-serra' => ['nome' => 'Natividade da Serra', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '1903', 'ativo' => false],
            'sp:nhandeara' => ['nome' => 'Nhandeara', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '12035', 'ativo' => false],
            'sp:rincao' => ['nome' => 'Rincão', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '9209', 'ativo' => false],
            'sp:santo-antonio-do-pinhal' => ['nome' => 'Santo Antônio do Pinhal', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '3557', 'identificador' => 'codigo', 'ativo' => false],
            'sp:sao-jose-do-barreiro' => ['nome' => 'São José do Barreiro', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '1902', 'identificador' => 'codigo', 'ativo' => false],
            'rj:engenheiro-paulo-de-frontin' => ['nome' => 'Engenheiro Paulo de Frontin', 'uf' => 'RJ', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '3060', 'ativo' => false],
        ],
    ],

    'cnd_municipal' => [
        'infosimples_ativo' => (bool) env('CND_MUNICIPAL_INFOSIMPLES_ATIVO', true),
        // Municípios cujo endpoint EXISTE no catálogo mas está fora do ar agora (pausado ou
        // indisponível na origem, snapshot do painel de 2026-07-29). Enquanto listados, a CND fica
        // INDISPONIVEL **sem cobrar** e some da vitrine de cobertura — melhor que prometer uma
        // cidade e falhar. Reabrir = tirar do CSV, sem deploy. Diferente das 7 cidades REMOVIDAS
        // do mapa em 2026-07-29, cujo slug saiu do catálogo da InfoSimples (essas não voltam).
        'slugs_indisponiveis' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'CONSULTA_CND_MUNICIPAL_INDISPONIVEIS',
            'pref/sp/guarulhos/cnd,pref/mg/araujos/cnd,pref/mg/juatuba/cnd,'
            .'pref/go/itumbiara/cnd,pref/ma/balsas/cnd,pref/rs/santa-cruz-do-sul/cnd'
        ))))),

        // Municípios cujo endpoint aceita **CPF** de entrada, provado pelo contrato colado do
        // painel. A liberação de PF é por SLUG, não global: o param `cpf` está documentado em
        // Belo Horizonte e Ribeirão Preto (2026-08-20), mas nas outras ~75 prefeituras do mapa é
        // desconhecido — e endpoint que só aceita CNPJ recusa com 606/607, que são BILLABLE.
        // Alvo PF em cidade fora desta lista fica INDISPONIVEL sem cobrar, com motivo honesto.
        // Cidade nova entra aqui ao colar a página do painel dela. CSV env-overridável.
        'slugs_pf' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'CONSULTA_CND_MUNICIPAL_SLUGS_PF',
            'pref/mg/belo-horizonte/cnd,pref/sp/ribeirao-preto/cnd,pref/sp/sao-paulo/ctm'
        ))))),

        // Municípios cujo endpoint InfoSimples EXIGE `inscricao_municipal` de entrada (não basta
        // CNPJ). Chave "{uf}:{cidade-normalizada}", mesmas chaves de `slugs`. Consequências:
        //   · só ESTES recebem o param `inscricao_municipal` no request (os demais rodam por CNPJ;
        //     mandar IM neles arriscaria 607/param inválido);
        //   · sem IM no perfil, a consulta é PULADA (INDISPONIVEL, sem chamar) — evita o 606
        //     billable que o InfoSimples cobra por consulta fadada.
        // Fonte: doc InfoSimples do serviço (input `cnpj, cpf, inscricao_municipal`). Confirmado:
        // Ribeirão Preto/SP. ADICIONAR aqui ao descobrir outros (via 606 recorrente). Override:
        // CONSULTA_CND_MUNICIPAL_REQUER_IM (CSV de chaves).
        'requer_im' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'CONSULTA_CND_MUNICIPAL_REQUER_IM',
            // São Bernardo do Campo/SP: 606 pago no lote #815 (2026-09-30) pedindo `inscricao`.
            'sp:ribeirao-preto,sp:sao-bernardo,sp:sao-bernardo-do-campo'
        ))))),

        // Nome do parâmetro da IM quando o endpoint NÃO usa `inscricao_municipal`. Slug => nome.
        // São Bernardo pede `inscricao` (erro literal do 606 do lote #815).
        'param_im' => [
            'pref/sp/sao-bernardo/cnd' => 'inscricao',
        ],

        // Endpoints que exigem o REQUERENTE (quem pede a certidão) em cada chamada: CPF, nome,
        // e-mail e telefone — `requerente_cpf/nome/email/telefone`. É o dono da conta
        // (`App\Support\SolicitanteConta`), como no TRT18. Faltando qualquer um no perfil dele,
        // a fonte fica INDISPONÍVEL sem chamar — o 606 é cobrado.
        'requer_requerente' => [
            'pref/sp/sao-bernardo/cnd',
        ],

        // Mapa completo extraído da doc oficial InfoSimples (docs/provedores/infosimples/catalogo.md). Chave =
        // "{uf}:{cidade-normalizada}". Aliases adicionais cobrem nomes oficiais cujo slug difere
        // (ex: rio-de-janeiro→rio-janeiro), pra casar com o município que a minhareceita retorna.
        'slugs' => [
            'ap:macapa' => 'pref/ap/macapa/cnd',
            'ap:santana' => 'pref/ap/santana/cnd',
            'ba:camacari' => 'pref/ba/camacari/cnd',
            'ba:ilheus' => 'pref/ba/ilheus/cnd',
            'ba:juazeiro' => 'pref/ba/juazeiro/cnd',
            'ba:salvador' => 'pref/ba/salvador/cnd',
            'ce:caucaia' => 'pref/ce/caucaia/cnd',
            'ce:fortaleza' => 'pref/ce/fortaleza/cnd',
            'ce:jaguaretama' => 'pref/ce/jaguaretama/cnd',
            'go:anapolis' => 'pref/go/anapolis/cnd',
            'go:aparecida-goiania' => 'pref/go/aparecida-goiania/cnd',
            'go:aparecida-de-goiania' => 'pref/go/aparecida-goiania/cnd',
            'go:campos-verdes' => 'pref/go/campos-verdes/cnd',
            'go:catalao' => 'pref/go/catalao/cnd',
            'go:firminopolis' => 'pref/go/firminopolis/cnd',
            'go:goiania' => 'pref/go/goiania/cnd',
            'go:itumbiara' => 'pref/go/itumbiara/cnd',
            'go:jatai' => 'pref/go/jatai/cnd',
            'go:morrinhos' => 'pref/go/morrinhos/cnd',
            'go:rio-verde' => 'pref/go/rio-verde/cnd',
            'go:uruacu' => 'pref/go/uruacu/cnd',
            'ma:balsas' => 'pref/ma/balsas/cnd',
            'ma:sao-luis' => 'pref/ma/sao-luis/cnd',
            'mg:araujos' => 'pref/mg/araujos/cnd',
            'mg:belo-horizonte' => 'pref/mg/belo-horizonte/cnd',
            'mg:betim' => 'pref/mg/betim/cnd',
            'mg:contagem' => 'pref/mg/contagem/cnd',
            'mg:divinopolis' => 'pref/mg/divinopolis/cnd',
            'mg:itauna' => 'pref/mg/itauna/cnd',
            'mg:janauba' => 'pref/mg/janauba/cnd',
            'mg:juatuba' => 'pref/mg/juatuba/cnd',
            'mg:luz' => 'pref/mg/luz/cnd',
            'mg:montes-claros' => 'pref/mg/montes-claros/cnd',
            'mg:nova-serrana' => 'pref/mg/nova-serrana/cnd',
            'mg:para-minas' => 'pref/mg/para-minas/cnd',
            'mg:para-de-minas' => 'pref/mg/para-minas/cnd',
            'mg:santa-vitoria' => 'pref/mg/santa-vitoria/cnd',
            'mg:uberaba' => 'pref/mg/uberaba/cnd',
            'mg:uberlandia' => 'pref/mg/uberlandia/cnd',
            'ms:chapadao-do-sul' => 'pref/ms/chapadao-do-sul/cnd',
            'ms:mundo-novo' => 'pref/ms/mundo-novo/cnd',
            'ms:navirai' => 'pref/ms/navirai/cnd',
            'mt:cuiaba' => 'pref/mt/cuiaba/cnd',
            'mt:rondonopolis' => 'pref/mt/rondonopolis/cnd',
            'pb:mataraca' => 'pref/pb/mataraca/cnd',
            'pe:recife' => 'pref/pe/recife/cnd',
            'pr:curitiba' => 'pref/pr/curitiba/cnd',
            'pr:francisco-beltrao' => 'pref/pr/francisco-beltrao/cnd',
            'pr:maringa' => 'pref/pr/maringa/cnd',
            'rj:duque-de-caxias' => 'pref/rj/duque-de-caxias/cnd',
            'rj:rio-janeiro' => 'pref/rj/rio-janeiro/cnd',
            'rj:rio-de-janeiro' => 'pref/rj/rio-janeiro/cnd',
            'rn:natal' => 'pref/rn/natal/cnd',
            'rn:touros' => 'pref/rn/touros/cnd',
            'rs:canela' => 'pref/rs/canela/cnd',
            'rs:caxias-do-sul' => 'pref/rs/caxias-do-sul/cnd',
            'rs:montenegro' => 'pref/rs/montenegro/cnd',
            'rs:porto-alegre' => 'pref/rs/porto-alegre/cnd',
            'rs:santa-cruz-do-sul' => 'pref/rs/santa-cruz-do-sul/cnd',
            'rs:tres-coroas' => 'pref/rs/tres-coroas/cnd',
            'sc:balneario' => 'pref/sc/balneario/cnd',
            'sc:balneario-camboriu' => 'pref/sc/balneario/cnd',
            'sc:blumenau' => 'pref/sc/blumenau/cnd',
            'sc:florianopolis' => 'pref/sc/florianopolis/cnd',
            'sc:itajai' => 'pref/sc/itajai/cnd',
            'sc:joinville' => 'pref/sc/joinville/cnd',
            'se:laranjeiras' => 'pref/se/laranjeiras/cnd',
            'sp:campinas' => 'pref/sp/campinas/cnd',
            'sp:guarulhos' => 'pref/sp/guarulhos/cnd',
            'sp:hortolandia' => 'pref/sp/hortolandia/cnd',
            'sp:mairipora' => 'pref/sp/mairipora/cnd',
            'sp:ribeirao-preto' => 'pref/sp/ribeirao-preto/cnd',
            // São Paulo capital NÃO tem slug `/cnd`: a certidão mobiliária paulistana é a CTM
            // (`duc.prefeitura.sp.gov.br`). O `data[0]` é o shape canônico de certidão
            // (`certidao_codigo`, `conseguiu_emitir_certidao_negativa`, `emissao_data`,
            // `validade_data`), então cabe no contrato-padrão desta fonte sem classe nova.
            // Params: `cnpj` OU `cpf`, sem `inscricao_municipal` (contrato colado 2026-08-20).
            'sp:sao-paulo' => 'pref/sp/sao-paulo/ctm',
            'sp:sao-bernardo' => 'pref/sp/sao-bernardo/cnd',
            'sp:sao-bernardo-do-campo' => 'pref/sp/sao-bernardo/cnd',
            'sp:sao-carlos' => 'pref/sp/sao-carlos/cnd',
            'to:palmas' => 'pref/to/palmas/cnd',
        ],
    ],

    // Custo por fonte paga, em R$, usado no estorno preciso.
    /*
     | CND Federal pelo robô próprio: o que fazer quando ele NÃO entra.
     |
     | 🔴 O caminho direto entrega 8 de 10 (medido 2026-09-04, 4 CNPJs variados). Sem fallback, as
     | outras 2 deixam o cliente SEM certidão — e ele não escolheu o caminho, nem sabe que existe
     | um. Com o fallback, ele recebe nas dez; nós pagamos o provedor só nas duas.
     |
     | Por 10 consultas: 8 × R$ 0 + 2 × R$ 0,30 = R$ 0,60, contra R$ 3,00 sem o robô.
     |
     | ⚠️ O cliente é cobrado UMA vez, pelo `custoCreditos()` da fonte, independentemente de
     | quantos caminhos foram tentados. O preço do provedor entra em `provedor_custos` (custo
     | nosso), não no saldo dele.
     |
     | Desligar (`false`) faz a falha do robô voltar a ser `retry` — sem cobrança e sem veredito.
     | É o comportamento certo para medir a taxa real do robô sem a rede embaixo.
     */
    'cnd_federal_direta' => [
        /*
         | Janela em que um alvo que JÁ falhou no robô vai direto para a fonte paga.
         |
         | 🔴 O `ProcessarConsultaJob` retenta fonte que devolveu `retry`, e o worker roda com
         | `--tries=3`: sem esta trava, um alvo que o robô não consegue custa ~10 min por execução
         | e o lote fica preso em ciclos, com o cliente esperando. Foi o que aconteceu no lote 555
         | (2026-09-04) e o que derrubou a fonte no mesmo dia em que entrou.
         |
         | 15 min cobre o ciclo de retentativas de um lote sem punir a próxima consulta do mesmo
         | CNPJ: passada a janela, o caminho gratuito é tentado de novo.
         */
        'cooldown_falha' => (int) env('CONSULTA_CND_FEDERAL_COOLDOWN_FALHA', 900),
    ],

    'fontes' => [
        'certidao_tjgo_civel_1g_pf' => 0.03,
        'certidao_tjgo_criminal_1g_pf' => 0.03,

        'certidao_tjgo_civel_2g_pf' => 0.03,
        'certidao_tjgo_criminal_2g_pf' => 0.03,
        'certidao_tjgo_civel_2g_pj' => 0.03,
        'certidao_tjgo_criminal_2g_pj' => 0.03,

        'certidao_tjto_civel_1g' => 0.00,
        'certidao_tjto_criminal_1g' => 0.00,
        'certidao_tjto_falencia_1g' => 0.00,
        'certidao_tjto_execucao_fiscal_1g' => 0.00,
        'certidao_tjto_geral_1g' => 0.00,
        'certidao_tjto_tutela_curatela_1g' => 0.00,
        'certidao_tjto_civel_2g' => 0.00,
        'certidao_tjto_criminal_2g' => 0.00,
        'certidao_tjto_geral_2g' => 0.00,
        'cnd_federal' => (float) env('CONSULTA_CREDITOS_CND_FEDERAL', 0.40),
        // Caminho DIRETO da mesma certidão, por robô próprio na Receita: origem gratuita e sem
        // 🔴 O MESMO preço da `cnd_federal` — e não zero. É o produto que tem preço, não o caminho:
        // o cliente compra "CND Federal", recebe a MESMA certidão, com o mesmo código de
        // autenticidade, e não escolhe (nem sabe) se ela saiu do provedor ou do nosso robô.
        //
        // A versão anterior declarava `0.0` confundindo "não temos custo" com "não cobramos". O
        // efeito seria dar a fonte de graça para TODO MUNDO no instante em que o caminho direto
        // fosse ligado — inclusive para quem está no plano de entrada —, e a receita da fonte
        // sumiria junto com o custo.
        //
        // ⚠️ Gratuidade é decisão COMERCIAL e mora noutro lugar:
        // `SubscriptionPlan.capabilities.fontes_inclusas` (Corporativo), pela CHAVE
        // `cnd_federal`. Ali ela é auditável, editável sem deploy e some junto com o plano —
        // ver `FontesInclusasResolver`. Zerar aqui atropelaria esse eixo inteiro.
        'cnd_federal_direta' => (float) env('CONSULTA_CREDITOS_CND_FEDERAL', 0.40),
        // ⚠️ Não existe `consultas.cnd_federal_direta.fallback_pago` — a chave saiu junto com a
        // decisão SEM FALLBACK de 2026-09-04 (docblock do `RfbCertidoesProvider`). Conferido em
        // 2026-09-10: o que o robô não entrega não cai na revenda paga, e ninguém é cobrado.
        'cndt' => (float) env('CONSULTA_CREDITOS_CNDT', 0.40),
        'crf_fgts' => (float) env('CONSULTA_CREDITOS_CRF_FGTS', 0.40),
        'cnd_estadual' => (float) env('CONSULTA_CREDITOS_CND_ESTADUAL', 0.40),
        // SINTEGRA: R$ 1,00 por CNPJ.
        'sintegra' => (float) env('CONSULTA_CREDITOS_SINTEGRA', 1.00),
        // CCC (SVRS): origem gratuita, sem provedor no meio.
        'ccc_ie' => (float) env('CONSULTA_CREDITOS_CCC_IE', 0.00),
        'cnd_municipal' => (float) env('CONSULTA_CREDITOS_CND_MUNICIPAL', 0.40),
        // Vertical advocacia: custo interno DEFAULT = preço de venda (R$ 1,00) até o
        // header.price real ser observado no smoke — essas fontes só rodam em lote avulso,
        // cujo estorno usa precosVenda (não este valor); aqui é fallback/consistência.
        'certidao_stj' => (float) env('CONSULTA_CREDITOS_CERTIDAO_STJ', 1.00),
        // Caminho direto (formulário do STJ): MESMA env da vendida — o preço é do produto.
        'certidao_stj_direta' => (float) env('CONSULTA_CREDITOS_CERTIDAO_STJ', 1.00),
        // Caminho direto (robô no portal do MPF): MESMA env da vendida — o preço é do produto.
        'certidao_mpf_direta' => (float) env('CONSULTA_CREDITOS_CERTIDAO_MPF', 1.00),
        // Caminhos diretos (TRF3 e TRF6): MESMA env da vendida — o preço é do produto.
        'certidao_trf3_direta' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TRF3', 1.00),
        'certidao_trf6_civel_direta' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TRF6_CIVEL', 1.00),
        'certidao_trf6_criminal_direta' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TRF6_CRIMINAL', 1.00),
        // Caminho direto (site da PRT): MESMA env da vendida — o preço é do produto.
        'certidao_mpt_direta' => (float) env('CONSULTA_CREDITOS_CERTIDAO_MPT', 1.00),
        // Caminho direto (app de certidões do PJe): MESMA env da vendida — o preço é do produto.
        'ceat_trt_digital_direta' => (float) env('CONSULTA_CREDITOS_CEAT_TRT_DIGITAL', 1.00),
        'ceat_trt_direta' => (float) env('CONSULTA_CREDITOS_CEAT_TRT', 1.00),
        'certidao_trf' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TRF', 1.00),
        'certidao_trf_criminal' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TRF_CRIMINAL', 1.00),
        // Caminho direto (robô CJF): MESMA env da vendida — o preço é do produto, não do caminho.
        'certidao_trf_direta' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TRF', 1.00),
        'certidao_trf_criminal_direta' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TRF_CRIMINAL', 1.00),
        'certidao_trf_eleitoral' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TRF_ELEITORAL', 1.00),
        'ceat_trt' => (float) env('CONSULTA_CREDITOS_CEAT_TRT', 1.00),
        'ceat_trt_digital' => (float) env('CONSULTA_CREDITOS_CEAT_TRT_DIGITAL', 1.00),
        'certidao_mpt' => (float) env('CONSULTA_CREDITOS_CERTIDAO_MPT', 1.00),
        'certidao_mpf' => (float) env('CONSULTA_CREDITOS_CERTIDAO_MPF', 1.00),
        'certidao_tjms' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJMS', 1.00),
        // Mesma env da vendida: o preço é do PRODUTO.
        'certidao_tjms_direta' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJMS', 1.00),
        // R$ 1,00: a origem do TJRS é gratuita e não tem captcha — o ciclo custa R$ 0,00.
        'certidao_tjrs_civel' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJRS_CIVEL', 1.00),
        'certidao_tjrs_falencia' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJRS_FALENCIA', 1.00),
        'certidao_tjrs_familia' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJRS_FAMILIA', 1.00),
        'certidao_tjrs_orfanologica' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJRS_ORFANOLOGICA', 1.00),
        'certidao_tjrs_insolvencia' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJRS_INSOLVENCIA', 1.00),
        'certidao_tjrs_execucao_patrimonial' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJRS_EXECUCAO_PATRIMONIAL', 1.00),
        'certidao_tjrs_execucao_fiscal' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJRS_EXECUCAO_FISCAL', 1.00),
        'certidao_tjrs_folha_corrida' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJRS_FOLHA_CORRIDA', 1.00),
        'certidao_tjrs_criminal' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJRS_CRIMINAL', 1.00),
        'certidao_tjrs_inelegibilidade_criminal' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJRS_INELEGIBILIDADE_CRIMINAL', 1.00),
        'certidao_tjrs_inelegibilidade_civel' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJRS_INELEGIBILIDADE_CIVEL', 1.00),
        // R$ 1,00: a origem do TJDFT é gratuita, síncrona e sem captcha — o ciclo custa R$ 0,00.
        'certidao_tjdft_civel' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJDFT_CIVEL', 1.00),
        'certidao_tjdft_falencia' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJDFT_FALENCIA', 1.00),
        'certidao_tjdft_criminal' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJDFT_CRIMINAL', 1.00),
        // Mesmo R$ 1,00 das irmãs, e é o melhor negócio do DF: uma chamada resolve cível + criminal.
        'certidao_tjdft_especial' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJDFT_ESPECIAL', 1.00),
        // R$ 1,00: a origem é gratuita e a conferência (etapa 2) não custa nada — ao contrário
        // da vendida `certidao_tjrj` (R$ 2,00), em que cada `obter` era uma chamada paga.
        'certidao_tjrj_civel' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJRJ_CIVEL', 1.00),
        'certidao_tjrj_falencia' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJRJ_FALENCIA', 1.00),
        'certidao_tjrj_criminal' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJRJ_CRIMINAL', 1.00),
        'certidao_tjrj_fazendaria' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJRJ_FAZENDARIA', 1.00),
        // TJBA: R$ 0,00 de provedor (sem custas, sem captcha, sem RPA). O preço é do PRODUTO,
        // não do caminho — mesma doutrina da CND Federal por robô próprio.
        // TJAL: sem linha aqui as três caíam no default 2.00 de `SajDistribuicaoDiretaFonteBase`
        // e COBRAVAM o dobro do que a vitrine anunciava — a vitrine lê `advocacia.precos`, que já
        // dizia R$ 1,00 ([[feedback-preco-venda-nao-e-chave-de-execucao]]).
        'certidao_tjal_civel' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJAL_CIVEL', 1.00),
        'certidao_tjal_criminal' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJAL_CRIMINAL', 1.00),
        'certidao_tjal_falencia' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJAL_FALENCIA', 1.00),
        // TJMS, os 4 modelos que faltavam (2026-09-22): mesma doutrina do TJAL — R$ 0,00 de
        // provedor (só o captcha, ~R$ 0,01), preço do PRODUTO é R$ 1,00 fixo em `advocacia.precos`.
        'certidao_tjms_criminal' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJMS_CRIMINAL', 1.00),
        'certidao_tjms_falencia' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJMS_FALENCIA', 1.00),
        'certidao_tjms_crime_militar' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJMS_CRIME_MILITAR', 1.00),
        'certidao_tjms_inventarios' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJMS_INVENTARIOS', 1.00),
        'certidao_tjba_civel' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJBA_CIVEL', 1.00),
        'certidao_tjba_falencia' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJBA_FALENCIA', 1.00),
        'certidao_tjba_criminal' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJBA_CRIMINAL', 1.00),
        'certidao_tjba_criminal_2g' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJBA_CRIMINAL_2G', 1.00),
        'certidao_tjba_juizado_civel' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJBA_JUIZADO_CIVEL', 1.00),
        'certidao_tjba_inventario' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJBA_INVENTARIO', 1.00),
        'certidao_tjba_interdicao' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJBA_INTERDICAO', 1.00),
        'certidao_tjba_eleitoral_2g' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJBA_ELEITORAL_2G', 1.00),
        'certidao_tjba_juizado_criminal' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJBA_JUIZADO_CRIMINAL', 1.00),
        'certidao_tjmt_civel' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJMT_CIVEL', 1.00),
        'certidao_tjmt_criminal' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJMT_CRIMINAL', 1.00),
        'certidao_tjmt_civel_2g' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJMT_CIVEL_2G', 1.00),
        'certidao_tjmt_criminal_2g' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJMT_CRIMINAL_2G', 1.00),
        'certidao_tjmt_eleitoral_1g' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJMT_ELEITORAL_1G', 1.00),
        'certidao_tjmt_eleitoral_2g' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJMT_ELEITORAL_2G', 1.00),
        'certidao_tjsp' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJSP', 1.00),
        'certidao_tjsp_civel_2grau' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJSP_2GRAU', 1.00),
        // 🔴 R$ 1,00, e NÃO os R$ 2,00 das irmãs: aquele preço paga as N conferências pagas da
        // etapa 2 na InfoSimples. Aqui a origem não cobra custas e não há chamada a provedor
        // nenhum — o que se vende é requerer, acompanhar por 5 dias úteis e arquivar.
        'certidao_tjsp_criminal_2grau' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJSP_CRIMINAL_2GRAU', 1.00),
        // 2 etapas na InfoSimples (pedido ~R$ 0,26 + N conferências a R$ 0,24), como a irmã cível
        // do eproc — por isso R$ 2,00 e não o R$ 1,00 da criminal de 2º grau, que sai por
        // requerimento gratuito ao DEPRO e não tem custo de provedor.
        'certidao_tjsp_criminal_eproc' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJSP_CRIMINAL_EPROC', 1.00),
        // Distribuição do TJSP: 2 etapas (pedido R$ 0,04 adicional + N conferências de R$ 0,20),
        // mesma conta que já pôs TJMS/TJRJ/TJSP/TJSC em R$ 2,00 — a R$ 1,00 a margem vira negativa
        // no pior caso de polling.
        'certidao_tjsp_falencias' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJSP_FALENCIAS', 1.00),
        'certidao_tjsp_inventarios' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJSP_INVENTARIOS', 1.00),
        'certidao_tjsp_civel' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJSP_CIVEL', 1.00),
        'certidao_tjsp_criminal' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJSP_CRIMINAL', 1.00),
        'certidao_tjsp_execucao_penal' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJSP_EXECUCAO_PENAL', 1.00),
        // 🔴 Os caminhos diretos leem a MESMA env da vendida: o preço é do PRODUTO. Zero aqui daria
        // a certidão de graça a todo plano quando o caminho direto fosse ligado.
        // 🔴 Cada direta lê a env da VENDIDA: preço é do produto, não do caminho.
        'certidao_tjsp_direta' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJSP', 1.00),
        'certidao_tjsp_civel_2grau_direta' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJSP_CIVEL_2GRAU', 1.00),
        'certidao_tjsp_criminal_eproc_direta' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJSP_CRIMINAL_EPROC', 1.00),
        'certidao_tjsp_falencias_direta' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJSP_FALENCIAS', 1.00),
        'certidao_tjsp_inventarios_direta' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJSP_INVENTARIOS', 1.00),
        'certidao_tjsp_civel_direta' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJSP_CIVEL', 1.00),
        'certidao_tjsp_criminal_direta' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJSP_CRIMINAL', 1.00),
        'certidao_tjsp_execucao_penal_direta' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJSP_EXECUCAO_PENAL', 1.00),
        'certidao_tjsc_civel_1g' => 1.00,
        'certidao_tjsc_civel_2g' => 1.00,
        'certidao_tjsc' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJSC', 1.00),
        'certidao_tjes' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJES', 1.00),
        'certidao_tjes_civel_2g' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJES_CIVEL_2G', 1.00),
        'certidao_tjes_criminal_2g' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJES_CRIMINAL_2G', 1.00),
        'certidao_tjpa_civel' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJPA_CIVEL', 1.00),
        'certidao_trf3' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TRF3', 1.00),
        // `tipo_certidao` é escalar na origem: cível e criminal são DUAS chamadas pagas
        // (R$ 0,24 cada), logo dois itens comerciais. Preço unitário igual ao das demais.
        'certidao_trf6_civel' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TRF6_CIVEL', 1.00),
        'certidao_trf6_criminal' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TRF6_CRIMINAL', 1.00),
        // Robôs próprios sem gêmea paga (2026-09-29): o preço é da própria chave.
        'certidao_trf3_criminal' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TRF3_CRIMINAL', 1.00),
        'certidao_trf3_eleitoral' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TRF3_ELEITORAL', 1.00),
        'certidao_trf6_eleitoral' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TRF6_ELEITORAL', 1.00),
        'tjmg_processos' => (float) env('CONSULTA_CREDITOS_TJMG_PROCESSOS', 1.00),
        // Certidões judiciais do TJMG (portal RUPE, via RPA). Origem GRATUITA: o preço paga a
        // automação, o arquivamento e o alerta de vencimento — não o dado. Mesmo argumento da
        // CETESB, do SIAM e da CND direta, e ele precisa estar claro na oferta.
        'certidao_tjmg_civel' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJMG_CIVEL', 1.00),
        'certidao_tjmg_criminal' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TJMG_CRIMINAL', 1.00),
        'sefaz_mg_cadin' => (float) env('CONSULTA_CREDITOS_SEFAZ_MG_CADIN', 1.00),
        'sefaz_sp_cadin' => (float) env('CONSULTA_CREDITOS_SEFAZ_SP_CADIN', 1.00),
        // 🔴 Nasce em 0,00 DE PROPÓSITO, e `pronta()` recusa vender a zero: o preço desta fonte
        // paga TRABALHO HUMANO por pedido (protocolo no SEI) mais a DAE do estado, e só o dono
        // pode dizer quanto é. Definir o número aqui liga a venda.
        'certidao_florestal_mg' => (float) env('CONSULTA_CREDITOS_CERTIDAO_FLORESTAL_MG', 0.00),
        // Preço vem do emolumento (UFESP) + margem, em `FontePrecoDinamico` — este stub fica 0.
        'cetesb_cnd' => (float) env('CONSULTA_CREDITOS_CETESB_CND', 0.00),
        // 0,00 porque o preço é DINÂMICO (emolumento + margem do tier), como o do ONR e o da
        // CETESB: quem responde é `precoPara()`, nunca esta tabela.
        'cartorio_pj_certidao' => (float) env('CONSULTA_CREDITOS_CARTORIO_PJ_CERTIDAO', 0.00),
        'sefaz_mg_protesto' => (float) env('CONSULTA_CREDITOS_SEFAZ_MG_PROTESTO', 1.00),
        'certidao_tcu' => (float) env('CONSULTA_CREDITOS_CERTIDAO_TCU', 1.00),
        'improbidade' => (float) env('CONSULTA_CREDITOS_IMPROBIDADE', 1.00),
        'ceis' => (float) env('CONSULTA_CREDITOS_CEIS', 1.00),
        'cnep' => (float) env('CONSULTA_CREDITOS_CNEP', 1.00),
        'cgu_cnc' => (float) env('CONSULTA_CREDITOS_CGU_CNC', 1.00),
        'cgu_cnc_agente_publico' => (float) env('CONSULTA_CREDITOS_CGU_CNC_AGENTE_PUBLICO', 1.00),
        'cepim' => (float) env('CONSULTA_CREDITOS_CEPIM', 1.00),
        'leniencia' => (float) env('CONSULTA_CREDITOS_LENIENCIA', 1.00),
        'garantia_safra' => (float) env('CONSULTA_CREDITOS_GARANTIA_SAFRA', 1.00),
        'ceaf' => (float) env('CONSULTA_CREDITOS_CEAF', 1.00),
        // Custo real R$ 0,28 (R$ 0,24 + R$ 0,04 de adicional por chamada, painel 2026-07-29) — o
        // único slug do vertical com adicional. Venda no padrão de R$ 1,00.
        'tce_sp_apenados' => (float) env('CONSULTA_CREDITOS_TCE_SP_APENADOS', 1.00),
        // Sollos #217 com datas, conferida em GET /consultas e no faturamento.
        'protestos' => (float) env('CONSULTA_CREDITOS_PROTESTOS', 1.80),
        // CADIN Nacional pela Sollos (#52/#59), preço da conta medido na Fase A de 2026-10-07.
        'cadin_nacional' => (float) env('CONSULTA_CREDITOS_CADIN_NACIONAL', 0.19),
        // Bureau de crédito pela Sollos, preço da conta medido na Fase A de 2026-10-07. Quod: o maior
        // dos dois ids (#119 PJ R$ 0,79; #118 PF R$ 0,59).
        'credito_score_pf' => (float) env('CONSULTA_CREDITOS_CREDITO_SCORE_PF', 0.89),
        'credito_score_pj' => (float) env('CONSULTA_CREDITOS_CREDITO_SCORE_PJ', 1.29),
        'cadastro_quod' => (float) env('CONSULTA_CREDITOS_CADASTRO_QUOD', 0.79),
        'quod_restritivo_acoes' => 0.89,
        // Consulta Veicular Nacional pela AppConsultaAi (placa). Fora de venda: sem preço comercial ainda.
        'veicular_base_nacional' => 1.70,
        'veicular_buskar_total' => 25.00,
        'veicular_recall' => 1.50,
        'veicular_fipe' => 2.00,
        'veicular_proprietario_atual' => 2.00,
        'veicular_agregados' => 2.30,
        'veicular_sinistro' => 5.30,
        'veicular_renajud' => 5.30,
        'veicular_renainf' => 5.30,
        'veicular_gravame' => 5.90,
        'veicular_endereco_telefone_placa' => 6.00,
        'veicular_roubo_furto' => 6.80,
        'veicular_leilao_score' => 11.20,
        // Sollos #128 (CPF, 4,90) e #149 (CNPJ, 5,49): vale o maior.
        'serasa' => 5.49,
        'renda_presumida' => (float) env('CONSULTA_CREDITOS_RENDA_PRESUMIDA', 0.12),
        // Histórico Veicular Nacional (Direct Data `HistoricoVeiculosNacional`). Custo de
        // TABELA do catálogo — conferir na primeira fatura e corrigir aqui se divergir.
        // A irmã `ConsultaVeicularFrotasNacional` traz renavam+motor a mais por R$ 4,55
        // (2,5x) sobre a MESMA base anual e sem data de aquisição: fora, por decisão.
        'historico_veicular' => (float) env('CONSULTA_CREDITOS_HISTORICO_VEICULAR', 1.80),
        'falencias' => (float) env('CONSULTA_CREDITOS_FALENCIAS', 1.00),
        'cadastro_pf' => (float) env('CONSULTA_CREDITOS_CADASTRO_PF', 0.20),
        // Óbito (Direct Data `Obito`). Custo de TABELA do catálogo — conferir na primeira fatura.
        // ⚠️ É a fonte mais barata do catálogo e o piso de R$ 0,40 do preço fixo por plano deixa
        // só R$ 0,04 de margem. Ainda é positiva, por isso ela NÃO entra em `preco_plano_excecoes`
        // — mas se a fatura vier acima de R$ 0,40 ela precisa entrar, ou o tier vende no prejuízo.
        'obito' => (float) env('CONSULTA_CREDITOS_OBITO', 0.36),
        // 0,00 de propósito: `certidao_obito` é `FontePrecoDinamico` e o preço sai do
        // emolumento da UF (R$ 18,60 a R$ 182,65) + busca + margem do tier. Número fixo
        // aqui venderia o Pará no preço de Alagoas.
        'obito_registro' => (float) env('CONSULTA_CREDITOS_OBITO_REGISTRO', 0.00),
        'certidao_obito' => (float) env('CONSULTA_CREDITOS_CERTIDAO_OBITO', 0.00),
        // Óbito + parentescos + sociedades (Direct Data `AML`). Custo de TABELA. Cobre o `Obito`
        // e o `PEPParentescos` do mesmo fornecedor: não comprar os três.
        'obito_parentescos' => (float) env('CONSULTA_CREDITOS_OBITO_PARENTESCOS', 1.44),
        'quitacao_eleitoral' => (float) env('CONSULTA_CREDITOS_QUITACAO_ELEITORAL', 1.00),
        'antecedentes_pf' => (float) env('CONSULTA_CREDITOS_ANTECEDENTES_PF', 1.00),
        'antecedentes_sp' => (float) env('CONSULTA_CREDITOS_ANTECEDENTES_SP', 1.00),
        'mandado_prisao' => (float) env('CONSULTA_CREDITOS_MANDADO_PRISAO', 1.00),
        // Origem GRATUITA (raspagem do formulário público da CETESB): o custo de provedor é R$ 0 e
        // a margem é integral. O preço acompanha as demais fontes avulsas porque o que se vende é
        // a consulta pronta, normalizada e arquivada — não o repasse de uma tarifa que não existe.
        'cetesb_licenciamento' => (float) env('CONSULTA_CREDITOS_CETESB_LICENCIAMENTO', 1.00),
        // Origem GRATUITA (raspagem do portal público do SIAM/MG): custo de provedor R$ 0 e margem
        // integral, pelo mesmo argumento da CETESB — o que se vende é a consulta pronta,
        // normalizada e arquivada, não o repasse de uma tarifa que não existe.
        'siam_processos' => (float) env('CONSULTA_CREDITOS_SIAM_PROCESSOS', 1.00),
        // Origem GRATUITA (WFS público do DataGEO/SEMIL): custo de provedor R$ 0, pelo mesmo
        // argumento da CETESB e do SIAM — o que se vende é a consulta pronta, normalizada e
        // arquivada, não o repasse de uma tarifa que não existe.
        'cetesb_areas_contaminadas' => (float) env('CONSULTA_CREDITOS_CETESB_AREAS_CONTAMINADAS', 1.00),
        // Mesmo argumento da CETESB acima: a origem é dado aberto e não cobra nada — o que se
        // vende é a consulta pronta (SQL → geometria → incidência), normalizada e arquivada com
        // procedência. Custo de PROVEDOR é R$ 0 e vive no `price` da resposta, não aqui.
        'geosampa_melhoramento_viario' => (float) env('CONSULTA_CREDITOS_GEOSAMPA_MELHORAMENTO_VIARIO', 1.00),
        'geosampa_tombamento' => (float) env('CONSULTA_CREDITOS_GEOSAMPA_TOMBAMENTO', 1.00),
        'geosampa_areas_contaminadas' => (float) env('CONSULTA_CREDITOS_GEOSAMPA_AREAS_CONTAMINADAS', 1.00),
        'geosampa_geotecnico' => (float) env('CONSULTA_CREDITOS_GEOSAMPA_GEOTECNICO', 1.00),
        'geosampa_desapropriacao' => (float) env('CONSULTA_CREDITOS_GEOSAMPA_DESAPROPRIACAO', 1.00),
        'geosampa_metro_cptm' => (float) env('CONSULTA_CREDITOS_GEOSAMPA_METRO_CPTM', 1.00),
        // Certidão de Obra (CNO), emitida pelo NOSSO robô no portal da Receita: R$ 0 de provedor,
        // como a família acima. ⚠️ NÃO acompanha o R$ 0,40 da `cnd_federal_direta`: aquele preço é
        // ancorado na revenda InfoSimples da MESMA certidão, e a de obra não é revendida por
        // ninguém — não há âncora, e o que se cobra é a consulta pronta e arquivada.
        'cnd_obra' => (float) env('CONSULTA_CREDITOS_CND_OBRA', 1.00),
        // Mesma família das seis do GeoSampa: origem é dado aberto, custo de PROVEDOR R$ 0, e
        // o que se vende é a consulta pronta (SQL → geometria/atributo → incidência), normalizada
        // e arquivada com procedência.
        'geosampa_imovel_notificado' => (float) env('CONSULTA_CREDITOS_GEOSAMPA_IMOVEL_NOTIFICADO', 1.00),
        'geosampa_tca' => (float) env('CONSULTA_CREDITOS_GEOSAMPA_TCA', 1.00),
        'geosampa_vegetacao_significativa' => (float) env('CONSULTA_CREDITOS_GEOSAMPA_VEGETACAO_SIGNIFICATIVA', 1.00),
        // Origem GRATUITA (sistema da própria prefeitura), mas com custo nosso por consulta: cada
        // emissão gasta uma resolução de captcha (~US$ 0,0008). O preço acompanha a `cnd_municipal`
        // porque para quem compra é a MESMA certidão — só muda por onde ela é buscada.
        'cnd_municipal_direta' => (float) env('CONSULTA_CREDITOS_CND_MUNICIPAL_DIRETA', 1.00),
        // Igual ao preço da tela (`advocacia.precos`, 26/11/2026): é o que o retry cobra quando o lote
        // não gravou o preço por alvo. Este valor sozinho NÃO define o preço da vitrine.
        'cnd_imovel_municipal' => (float) env('CONSULTA_CREDITOS_CND_IMOVEL_MUNICIPAL', 4.90),
        'situacao_fiscal_imovel' => (float) env('CONSULTA_CREDITOS_SITUACAO_FISCAL_IMOVEL', 2.99),
        'imoveis_iptu' => (float) env('CONSULTA_CREDITOS_IMOVEIS_IPTU', 2.99),
        // Origem GRATUITA e SEM custo nosso por chamada (não há captcha nem provedor): o
        // certificado A1 já está pago e o portal do CDT não cobra. O preço acompanha a
        // `cnd_estadual` porque para quem compra é a MESMA certidão — só muda por onde ela sai.
        'cnd_estadual_direta_mg' => (float) env('CONSULTA_CREDITOS_CND_ESTADUAL_DIRETA_MG', 1.00),
        // Fontes novas: custo conservador até observar `header.price` em smoke autorizado.
        'pgfn_devedores' => (float) env('CONSULTA_CREDITOS_PGFN_DEVEDORES', 1.00),
        'tcu_cnp' => (float) env('CONSULTA_CREDITOS_TCU_CNP', 1.00),
        'tcu_cni_inidoneo' => (float) env('CONSULTA_CREDITOS_TCU_CNI_INIDONEO', 1.00),
        'tcu_cni_inabilitado' => (float) env('CONSULTA_CREDITOS_TCU_CNI_INABILITADO', 1.00),
        'tcu_contas_irregulares' => (float) env('CONSULTA_CREDITOS_TCU_CONTAS_IRREGULARES', 1.00),
        'tcu_contas_irregulares_eleitoral' => (float) env('CONSULTA_CREDITOS_TCU_CONTAS_IRREGULARES_ELEITORAL', 1.00),
        'bcb_valores_receber' => (float) env('CONSULTA_CREDITOS_BCB_VALORES_RECEBER', 1.00),
        'inpi_marcas_titular' => (float) env('CONSULTA_CREDITOS_INPI_MARCAS_TITULAR', 1.00),
        'ambiental_documento' => (float) env('CONSULTA_CREDITOS_AMBIENTAL_DOCUMENTO', 1.00),
        'ibama_embargos' => (float) env('CONSULTA_CREDITOS_IBAMA_EMBARGOS', 1.00),
        'ibama_debitos' => (float) env('CONSULTA_CREDITOS_IBAMA_DEBITOS', 1.00),
        'ibama_regularidade' => (float) env('CONSULTA_CREDITOS_IBAMA_REGULARIDADE', 1.00),
        'ibama_autuacoes' => (float) env('CONSULTA_CREDITOS_IBAMA_AUTUACOES', 1.00),
        'sigef_parcelas' => (float) env('CONSULTA_CREDITOS_SIGEF_PARCELAS', 1.00),
        'sigef_detalhes_parcela' => (float) env('CONSULTA_CREDITOS_SIGEF_DETALHES_PARCELA', 1.00),
        // Custo de provedor R$ 1,84 (Direct Data). Preço de venda acima do custo, ao contrário
        // das InfoSimples (R$ 0,20-0,26 de custo para R$ 1,00 de venda).
        'vinculos_societarios' => (float) env('CONSULTA_CREDITOS_VINCULOS_SOCIETARIOS', 3.00),
        // Dump local RFB gratuito; compartilha a cota pré-depósito do cadastro.
        'participacao_societaria' => 0.00,
        // Vertical rural — stub R$ 1,00 até o `header.price` real aparecer no smoke.
        'sncr_ccir' => (float) env('CONSULTA_CREDITOS_SNCR_CCIR', 1.00),
        'sncr_ccir_direta' => (float) env('CONSULTA_CREDITOS_SNCR_CCIR', 1.00),
        'cafir_imovel' => (float) env('CONSULTA_CREDITOS_CAFIR_IMOVEL', 1.00),
        'cib_imovel' => (float) env('CONSULTA_CREDITOS_CIB_IMOVEL', 1.00),
        'nirf_imovel' => (float) env('CONSULTA_CREDITOS_NIRF_IMOVEL', 1.00),
        // Caminho direto (robô da Receita, 24/12/2026): mesmo produto, mesmo preço, mesma env.
        'nirf_imovel_direta' => (float) env('CONSULTA_CREDITOS_NIRF_IMOVEL', 1.00),
        'valor_imovel_vendas' => (float) env('CONSULTA_CREDITOS_VALOR_IMOVEL_VENDAS', 4.90),
        'mapa_propriedade' => (float) env('CONSULTA_CREDITOS_MAPA_PROPRIEDADE', 4.90),
        'car_imovel' => (float) env('CONSULTA_CREDITOS_CAR_IMOVEL', 1.00),
        // Consultas processuais (lista de processos por parte) — custo conservador até smoke.
        'trf2_processos' => (float) env('CONSULTA_CREDITOS_TRF2_PROCESSOS', 1.00),
        'tse_processos' => (float) env('CONSULTA_CREDITOS_TSE_PROCESSOS', 1.00),
        'trf5_processos' => (float) env('CONSULTA_CREDITOS_TRF5_PROCESSOS', 1.00),
        'tjsp_primeiro_grau' => (float) env('CONSULTA_CREDITOS_TJSP_PRIMEIRO_GRAU', 1.00),
        'tjsp_segundo_grau' => (float) env('CONSULTA_CREDITOS_TJSP_SEGUNDO_GRAU', 1.00),
        'tjrj_processos' => (float) env('CONSULTA_CREDITOS_TJRJ_PROCESSOS', 1.00),
        /*
         * e-SAJ na vitrine: mesmo preço das irmãs processuais. O custo NOSSO é R$ 0,00 (origem
         * pública), então a linha é margem inteira — mas o preço acompanha a categoria porque o
         * que o cliente recebe é o mesmo produto: a relação de processos da parte no tribunal.
         *
         * ⚠️ No plano Corporativo (`enterprise`) estas quatro são INCLUSAS e saem por R$ 0,00 —
         * ver `fontes_inclusas` nas capabilities do plano. Aqui fica o preço de quem não é topo.
         */
        'tjal_esaj_primeiro_grau' => (float) env('CONSULTA_CREDITOS_TJAL_ESAJ_PRIMEIRO_GRAU', 1.00),
        'tjce_esaj_primeiro_grau' => (float) env('CONSULTA_CREDITOS_TJCE_ESAJ_PRIMEIRO_GRAU', 1.00),
        'tjce_pje_primeiro_grau' => (float) env('CONSULTA_CREDITOS_TJCE_PJE_PRIMEIRO_GRAU', 1.00),
        'tjap_pje_primeiro_grau' => (float) env('CONSULTA_CREDITOS_TJAP_PJE_PRIMEIRO_GRAU', 1.00),
        'tjap_pje_segundo_grau' => (float) env('CONSULTA_CREDITOS_TJAP_PJE_SEGUNDO_GRAU', 1.00),
        'tjma_pje_primeiro_grau' => (float) env('CONSULTA_CREDITOS_TJMA_PJE_PRIMEIRO_GRAU', 1.00),
        'tjma_pje_segundo_grau' => (float) env('CONSULTA_CREDITOS_TJMA_PJE_SEGUNDO_GRAU', 1.00),
        'tjro_pje_segundo_grau' => (float) env('CONSULTA_CREDITOS_TJRO_PJE_SEGUNDO_GRAU', 1.00),
        'tjpe_pje_primeiro_grau' => (float) env('CONSULTA_CREDITOS_TJPE_PJE_PRIMEIRO_GRAU', 1.00),
        'tjpe_pje_segundo_grau' => (float) env('CONSULTA_CREDITOS_TJPE_PJE_SEGUNDO_GRAU', 1.00),
        'trf5_pje_segundo_grau' => (float) env('CONSULTA_CREDITOS_TRF5_PJE_SEGUNDO_GRAU', 1.00),
        'trf5_pje_primeiro_grau' => (float) env('CONSULTA_CREDITOS_TRF5_PJE_PRIMEIRO_GRAU', 1.00),
        'trf3_pje_primeiro_grau' => (float) env('CONSULTA_CREDITOS_TRF3_PJE_PRIMEIRO_GRAU', 1.00),
        'trf3_pje_segundo_grau' => (float) env('CONSULTA_CREDITOS_TRF3_PJE_SEGUNDO_GRAU', 1.00),
        'tjrn_pje_primeiro_grau' => (float) env('CONSULTA_CREDITOS_TJRN_PJE_PRIMEIRO_GRAU', 1.00),
        'tjrn_pje_segundo_grau' => (float) env('CONSULTA_CREDITOS_TJRN_PJE_SEGUNDO_GRAU', 1.00),
        'tjpb_pje_primeiro_grau' => (float) env('CONSULTA_CREDITOS_TJPB_PJE_PRIMEIRO_GRAU', 1.00),
        'tjrr_projudi_primeiro_grau' => (float) env('CONSULTA_CREDITOS_TJRR_PROJUDI_PRIMEIRO_GRAU', 1.00),
        'tjpa_processos_primeiro_grau' => (float) env('CONSULTA_CREDITOS_TJPA_PROCESSOS_PRIMEIRO_GRAU', 1.00),
        'pdpj_processos_tjes' => 1.00,
        'pdpj_processos_tjpi' => 1.00,
        'pdpj_processos_tjrs' => 1.00,
        'pdpj_processos_tjam' => 1.00,
        'pdpj_processos_tjpr' => 1.00,
        'pdpj_processos_stj' => 1.00,
        'pdpj_processos_tse' => 1.00,
        'pdpj_processos_tjmsp' => 1.00,
        'pdpj_processos_tjmmg' => 1.00,
        'pdpj_processos_tjmrs' => 1.00,
        'pdpj_processos_tjac' => 1.00,
        'pdpj_processos_tjal' => 1.00,
        'pdpj_processos_tjap' => 1.00,
        'pdpj_processos_tjba' => 1.00,
        'pdpj_processos_tjce' => 1.00,
        'pdpj_processos_tjdft' => 1.00,
        'pdpj_processos_tjgo' => 1.00,
        'pdpj_processos_tjma' => 1.00,
        'pdpj_processos_tjmt' => 1.00,
        'pdpj_processos_tjms' => 1.00,
        'pdpj_processos_tjmg' => 1.00,
        'pdpj_processos_tjpa' => 1.00,
        'pdpj_processos_tjpb' => 1.00,
        'pdpj_processos_tjpe' => 1.00,
        'pdpj_processos_tjrj' => 1.00,
        'pdpj_processos_tjrn' => 1.00,
        'pdpj_processos_tjro' => 1.00,
        'pdpj_processos_tjrr' => 1.00,
        'pdpj_processos_tjsc' => 1.00,
        'pdpj_processos_tjse' => 1.00,
        'pdpj_processos_tjsp' => 1.00,
        'pdpj_processos_tjto' => 1.00,
        'pdpj_processos_trf1' => 1.00,
        'pdpj_processos_trf2' => 1.00,
        'pdpj_processos_trf3' => 1.00,
        'pdpj_processos_trf4' => 1.00,
        'pdpj_processos_trf5' => 1.00,
        'pdpj_processos_trf6' => 1.00,
        ...\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::porGrau(fn () => 1.00),
        'tjac_esaj_primeiro_grau' => (float) env('CONSULTA_CREDITOS_TJAC_ESAJ_PRIMEIRO_GRAU', 1.00),
        'tjam_esaj_primeiro_grau' => (float) env('CONSULTA_CREDITOS_TJAM_ESAJ_PRIMEIRO_GRAU', 1.00),
        'tjmg_pje_processos' => (float) env('CONSULTA_CREDITOS_TJMG_PJE_PROCESSOS', 1.00),
        'tjma_pje_processos' => (float) env('CONSULTA_CREDITOS_TJMA_PJE_PROCESSOS', 1.00),
        'tjpe_pje_processos' => (float) env('CONSULTA_CREDITOS_TJPE_PJE_PROCESSOS', 1.00),
        'trf1_pje_primeiro_grau' => (float) env('CONSULTA_CREDITOS_TRF1_PJE_PROCESSOS', 1.00),
        'trf1_pje_segundo_grau' => (float) env('CONSULTA_CREDITOS_TRF1_PJE_PROCESSOS', 1.00),
        'trf6_pje_processos' => (float) env('CONSULTA_CREDITOS_TRF6_PJE_PROCESSOS', 1.00),
        'datajud_historico' => (float) env('CONSULTA_CREDITOS_DATAJUD_HISTORICO', 1.00),
        // Verticais São Paulo F7–F10: stub R$ 1,00, salvo `header.price` confirmado em smoke.
        'mte_certidao_debitos' => (float) env('CONSULTA_CREDITOS_MTE_CERTIDAO_DEBITOS', 1.00),
        'mte_certidao_debitos_direta' => (float) env('CONSULTA_CREDITOS_MTE_CERTIDAO_DEBITOS', 1.00),
        'sit_trabalho_escravo' => (float) env('CONSULTA_CREDITOS_SIT_TRABALHO_ESCRAVO', 1.00),
        'rfb_representacao_penal' => (float) env('CONSULTA_CREDITOS_RFB_REPRESENTACAO_PENAL', 1.00),
        'pref_sp_ccm' => (float) env('CONSULTA_CREDITOS_PREF_SP_CCM', 0.20),
        // O painel ecoa `price: "0.00001"` no exemplo do 200 — implausível para o padrão da casa
        // (R$ 0,20–0,28) e tratado como placeholder. Preço de venda no padrão até o smoke medir.
        'jucesp_ficha' => (float) env('CONSULTA_CREDITOS_JUCESP_FICHA', 1.00),
        // Ficha COMPLETA a R$ 1,00 (decisão do Felipe, 2026-07-30). Nasceu R$ 1,50 pela lógica da
        // CGU CNC — produto diferente, preço próprio —, mas o argumento não se sustenta aqui: a
        // simples SAIU da vitrine no mesmo dia, então esta virou a única porta de entrada da JUCESP e
        // subir o piso de R$ 1,00 para R$ 1,50 cobraria a mais por um degrau que o cliente não pode
        // mais escolher. Margem segue larga: custo real R$ 0,26.
        //
        // ⚠️ Este valor alimenta `Fonte::custoCreditos()` (registro por fonte no job e no retry); o
        // preço de VENDA vem de `advocacia.precos.*` → default `preco_fonte_default` (R$ 1,00). Os
        // dois divergindo faz o estorno devolver valor diferente do cobrado — foi o que acontecia
        // com o 1,50 aqui contra o 1,00 da venda.
        'jucesp_completa' => (float) env('CONSULTA_CREDITOS_JUCESP_COMPLETA', 1.00),
        'jucesp_simplificada' => (float) env('CONSULTA_CREDITOS_JUCESP_SIMPLIFICADA', 1.50),
        'jucesp_documentos' => (float) env('CONSULTA_CREDITOS_JUCESP_DOCUMENTOS', 1.00),
        'jucesp_documento' => (float) env('CONSULTA_CREDITOS_JUCESP_DOCUMENTO', 2.00),
        'certidao_mpsp_civel' => (float) env('CONSULTA_CREDITOS_CERTIDAO_MPSP_CIVEL', 1.00),
        'certidao_mpsp_criminal' => (float) env('CONSULTA_CREDITOS_CERTIDAO_MPSP_CRIMINAL', 1.00),
        'jucesp_nire_socio' => (float) env('CONSULTA_CREDITOS_JUCESP_NIRE_SOCIO', 1.00),
        'anvisa_empresa' => (float) env('CONSULTA_CREDITOS_ANVISA_EMPRESA', 1.00),
        'pm_sp_licenca_bombeiros' => (float) env('CONSULTA_CREDITOS_PM_SP_LICENCA_BOMBEIROS', 1.00),
        'avcb_imovel' => (float) env('CONSULTA_CREDITOS_PM_SP_LICENCA_BOMBEIROS', 1.00),
        'sivisa_sp' => (float) env('CONSULTA_CREDITOS_SIVISA_SP', 1.00),
        'car_demonstrativo' => (float) env('CONSULTA_CREDITOS_CAR_DEMONSTRATIVO', 1.00),
        'onr_mapa_registro' => (float) env('CONSULTA_CREDITOS_ONR_MAPA_REGISTRO', 1.00),
        // Preço de VENDA, não custo: aqui o custo é emolumento de cartório (R$ 22,95 em SP
        // capital, tabela estadual) mais ~R$ 0,56 de InfoSimples nas 2 etapas. O default cobre
        // o emolumento paulista com margem de serviço; UF cara exige revisão antes de vender.
        // TETO de catálogo, não o preço cobrado. O preço real é cotado por cartório
        // (`RegistradoresMatriculaFonte::precoPara()` = emolumento + margem do admin): o emolumento
        // é fixado por lei estadual e varia por município, então preço fixo aqui ou come a margem
        // num cartório caro, ou assusta num barato. 60 cobre com folga o pior caso conhecido.
        'registradores_matricula' => (float) env('CONSULTA_CREDITOS_REGISTRADORES_MATRICULA', 60.00),
        'registradores_matricula_direta' => (float) env('CONSULTA_CREDITOS_REGISTRADORES_MATRICULA', 60.00),
        // Mesmo raciocínio de teto, com emolumento 3,3× maior: R$ 76,98 medido em Taquaritinga/SP
        // (2026-08-12, cobrado ao centavo igual à tabela pública). 130 cobre praças mais caras que
        // a única que conhecemos, sem virar preço de venda — quem cobra é `precoPara()`.
        'registradores_certidao' => (float) env('CONSULTA_CREDITOS_REGISTRADORES_CERTIDAO', 130.00),
        'registradores_certidao_direta' => (float) env('CONSULTA_CREDITOS_REGISTRADORES_CERTIDAO', 130.00),
        'registradores_cadeia_dominial' => 0.0, // preço sob orçamento, cobrado na aprovação
        'spu_dados_imoveis' => (float) env('CONSULTA_CREDITOS_SPU_DADOS_IMOVEIS', 1.00),
        'spu_certidao_imoveis' => (float) env('CONSULTA_CREDITOS_SPU_CERTIDAO_IMOVEIS', 1.00),
        'pref_sp_valor_referencia' => (float) env('CONSULTA_CREDITOS_PREF_SP_VALOR_REFERENCIA', 0.20),
        'pref_sp_divida_ativa' => (float) env('CONSULTA_CREDITOS_PREF_SP_DIVIDA_ATIVA', 1.00),
        'pref_sp_cadin' => (float) env('CONSULTA_CREDITOS_PREF_SP_CADIN', 1.00),
        'mp_sp_inquerito_civil' => (float) env('CONSULTA_CREDITOS_MP_SP_INQUERITO_CIVIL', 1.00),
        'pge_sp_divida_ativa' => (float) env('CONSULTA_CREDITOS_PGE_SP_DIVIDA_ATIVA', 1.00),
        'pge_sp_cndt' => (float) env('CONSULTA_CREDITOS_PGE_SP_CNDT', 1.00),
        'carf_processo' => (float) env('CONSULTA_CREDITOS_CARF_PROCESSO', 1.00),
        'comprot_processo' => (float) env('CONSULTA_CREDITOS_COMPROT_PROCESSO', 1.00),
        'cade_processos' => (float) env('CONSULTA_CREDITOS_CADE_PROCESSOS', 1.00),
        'cvm_processo_administrativo' => (float) env('CONSULTA_CREDITOS_CVM_PROCESSO_ADMINISTRATIVO', 1.00),
        'cnj_seeu_processos' => (float) env('CONSULTA_CREDITOS_CNJ_SEEU_PROCESSOS', 1.00),
        'ofac_sancoes' => (float) env('CONSULTA_CREDITOS_OFAC_SANCOES', 1.00),
        'onu_sancoes' => (float) env('CONSULTA_CREDITOS_ONU_SANCOES', 1.00),
        'ue_sancoes' => (float) env('CONSULTA_CREDITOS_UE_SANCOES', 1.00),
        'uk_sancoes' => (float) env('CONSULTA_CREDITOS_UK_SANCOES', 1.00),
        'pep_cgu' => (float) env('CONSULTA_CREDITOS_PEP_CGU', 1.00),
        'icij_offshore_leaks' => (float) env('CONSULTA_CREDITOS_ICIJ_OFFSHORE_LEAKS', 1.00),
        // Situação Fiscal (GOV.BR): custo InfoSimples real R$ 0,28 (0,08 adicional + base).
        'receita_situacao_fiscal' => (float) env('CONSULTA_CREDITOS_RECEITA_SITUACAO_FISCAL', 1.00),
    ],

    // Teto de registros RESUMIDOS que uma fonte de LISTA persiste/exibe. `total_registros` é sempre
    // a contagem honesta (não é afetada por este teto) — o corte é só no detalhe listado. O default
    // 20 serve às listas de sanção (CEIS/CNEP raramente passam disso). As consultas PROCESSUAIS
    // (trf2/trf5/tse — "quantos/quais processos a parte tem") devolvem a relação INTEIRA numa
    // chamada (sem paginação — descoberta 2026-07-26), então recebem um teto maior p/ não truncar a
    // lista de números. Ver docs/verticais/advocacia/expansao-endpoints-sp-brasil.md.
    'lista_max_registros_processual' => (int) env('CONSULTAS_LISTA_MAX_PROCESSUAL', 200),

    // ────────────────────────────────────────────────────────────────────────────────────────
    // SAÚDE DAS FONTES — breaker automático de disponibilidade. Spec: docs/plataforma/camada-consultas/saude-fontes.md
    //
    // Sinal primário é `header.billable`, NÃO o código: `billable=false` significa que o provedor
    // admite não ter entregue (culpa da origem, VOTA); `billable=true` (606/607/608/619/620)
    // significa que alguém respondeu — a origem está viva e o que não bate é o dado do alvo
    // (NUNCA vota, nunca é retestado sozinho: retestar queima R$ 0,24 por rodada e nunca vira 200).
    //
    // ⚠️ NENHUM limiar daqui pode virar constante no código: o admin edita por fonte na tela
    // (override em banco sobre este config, mesmo padrão do preço por fonte / FontePreco).
    // Precedência de estado: override manual do admin > `fontes_pausadas` (env) > breaker > auto.
    'saude' => [
        'ativo' => (bool) env('CONSULTAS_SAUDE_ATIVO', true),

        // INDISPONÍVEL ("fora"): evidência forte de que a origem caiu para todo mundo. A contagem é
        // de ALVOS DISTINTOS — o mesmo CNPJ tentando 20 vezes vale 1 voto, senão um único alvo
        // problemático (ou um usuário insistindo no botão) derrubaria a fonte para a base inteira.
        'janela_fora_segundos' => (int) env('CONSULTAS_SAUDE_JANELA_FORA', 600),
        'alvos_para_fora' => (int) env('CONSULTAS_SAUDE_ALVOS_FORA', 3),

        // `615` = "origem oficial fora do ar", dito pelo próprio provedor: é o sinal mais forte que
        // existe e não precisa do 3º alvo para convencer.
        'codigos_origem_fora' => [615],
        'alvos_para_fora_origem_fora' => (int) env('CONSULTAS_SAUDE_ALVOS_FORA_615', 2),

        // INSTÁVEL ("degradado"): continua vendendo, com aviso. Existe para a fonte de BAIXO
        // TRÁFEGO, que nunca junta 3 alvos distintos em 10 min e ficaria vendendo morta para
        // sempre. Aqui o mesmo alvo conta — o que se mede é "nenhum sucesso no período".
        'janela_degradado_segundos' => (int) env('CONSULTAS_SAUDE_JANELA_DEGRADADO', 3600),
        'falhas_para_degradado' => (int) env('CONSULTAS_SAUDE_FALHAS_DEGRADADO', 3),

        // Cooldown por (fonte, alvo): par que acabou de falhar não re-chama o provedor nesta
        // janela — vai direto para a fila. Mata o spam antes de virar worker e dinheiro queimados,
        // e mantém o breaker livre de ruído.
        'cooldown_alvo_segundos' => (int) env('CONSULTAS_SAUDE_COOLDOWN_ALVO', 300),

        // Escada de reteste, em MINUTOS. Soma = 3.815 min ≈ 63,6 h (2 dias e 15 h) — teto UNIFORME
        // para todas as fontes, de propósito: teto por fonte seriam ~68 números para manter, cada
        // um uma chance de divergir em silêncio. Editável global, não por fonte.
        'backoff_minutos' => [5, 30, 60, 120, 240, 480, 960, 1920],
        // Falha `retry` destas fontes não vira pendência: cada reteste custa captcha e a taxa por
        // tentativa é baixa (SIGEF: 16 de 39 em 15/12/2026). Elas repetem só no job (teto global de
        // `retry.auto.max_tentativas`) e o valor volta na hora. Pior caso: 3 tentativas, cerca de R$ 0,54.
        'sem_pendencia' => ['sigef_parcelas', 'sigef_detalhes_parcela'],

        // Códigos PERMANENTES: não se curam por sonda (slug removido do catálogo / serviço não
        // habilitado na conta). Abrem o breaker mas nunca entram na escada — viram falha conclusiva
        // na hora e alertam o admin.
        'codigos_permanentes' => [602, 603],

        // Retenção da trilha `fonte_saude_eventos` (1 linha por falha de origem). A tela olha 7
        // dias; 90 respondem "é crônico?" sem deixar a tabela crescer para sempre.
        // Poda: `saude:podar-eventos` (scheduler, diário).
        'retencao_eventos_dias' => (int) env('CONSULTAS_SAUDE_RETENCAO_EVENTOS_DIAS', 90),

        // Throttle do aviso ao operador quando uma fonte sai da venda. Origem que oscila (cai,
        // volta, cai) mandaria e-mail a cada ciclo e o canal viraria ruído — e aí o aviso que
        // importa passa batido junto. 0 desliga o throttle (não recomendado).
        'aviso_admin_janela_minutos' => (int) env('CONSULTAS_SAUDE_AVISO_ADMIN_MINUTOS', 360),
        // Espera antes de mandar o aviso de queda/retorno: o que cair junto nesse intervalo sai num
        // e-mail só (2026-09-28: ~40 e-mails de cada lado quando o proxy residencial zerou).
        'aviso_agrupar_segundos' => (int) env('CONSULTAS_SAUDE_AVISO_AGRUPAR_SEGUNDOS', 120),
    ],

    /*
     * ═══ Canário de tribunal — `consulta:canario-tribunal` ═══
     *
     * 🔴 Existe por causa de 2026-09-12: o TJSP ficou DOIS DIAS sem entregar e nada no sistema
     * soube — a última consulta de cliente tinha sido em 10/09, e o desfecho honesto (`retry`) não
     * vira alarme sozinho. O canário faz a busca que o cliente faria, de graça, e tira a fonte da
     * venda antes de alguém pagar por ela. Spec: `docs/verticais/advocacia/conferencia-tribunais.md`.
     *
     * A agenda (TJSP de hora em hora, os demais a cada 6 h) mora em `routes/console.php`.
     */
    // Canário do TJPR/Projudi: busca real de hora em hora que RELIGA a fonte sozinha quando o pool
    // BR volta a passar o reCAPTCHA por score, e a mantém fora enquanto está queimado. Espelha os
    // retries de produção (2 tentativas) para não piscar no ~2/3. Ver ConsultaCanarioProjudiCommand.
    'canario_projudi' => [
        'ativo' => (bool) env('CONSULTAS_CANARIO_PROJUDI_ATIVO', true),
        // Tentativas por corrida (espelha o auto-retry). ≥1 sucesso = pool saudável → religa.
        'tentativas' => (int) env('CONSULTAS_CANARIO_PROJUDI_TENTATIVAS', 2),
        // Alvo com acervo MEDIDO (Copel), pelo 1º grau — o pool de egresso é o mesmo dos dois graus.
        'alvo' => env('CONSULTAS_CANARIO_PROJUDI_ALVO', '76483817000120'),
        'alvo_nome' => env('CONSULTAS_CANARIO_PROJUDI_ALVO_NOME', 'COMPANHIA PARANAENSE DE ENERGIA - COPEL'),
    ],

    'canario_tribunal' => [
        'ativo' => (bool) env('CONSULTAS_CANARIO_TRIBUNAL_ATIVO', true),

        // Rede caída só derruba na N-ésima corrida SEGUIDA. Forma quebrada e relação vazia em todos
        // os alvos derrubam na primeira. A distinção é a lição da CNDT (2026-09-07): nó ruim de
        // proxy tirava a fonte do catálogo com o portal intacto.
        'falhas_sem_resposta_para_derrubar' => (int) env('CONSULTAS_CANARIO_TRIBUNAL_FALHAS_REDE', 3),

        // Um aviso por fonte nesta janela. Portal fora por meio dia não vira 12 e-mails.
        'janela_aviso_minutos' => (int) env('CONSULTAS_CANARIO_TRIBUNAL_JANELA_AVISO', 360),

        /*
         * Alvos por fonte — 2 ou 3, na ORDEM em que são tentados. O primeiro que devolver acervo
         * encerra a corrida; o alarme só dispara quando TODOS falham.
         *
         * 🔴 Por que mais de um: o Bradesco sumiu do 2º grau de TJAL e TJMS enquanto o Itaú
         * respondia 364 e 459 nos MESMOS portais. Um alvo só teria acusado quebra onde não havia.
         *
         * 🔴 Nenhum começa com ZERO: o 2º grau de TJSP, TJAL e TJMS não acha documento assim e
         * devolve "sem resultado" com o portal saudável (defeito de 2026-09-11).
         *
         * ⚠️ Nunca cravar CONTAGEM aqui ou no teste: o TJAM caiu de 1.857 para 318 no mesmo CNPJ em 8
         * dias. O que o canário confere é "devolveu acervo", não quanto.
         *
         * MEDIDOS em 2026-09-12, pelo caminho do produto (provider + parser + timeout), 4 candidatos
         * em cada uma das 12 fontes. Ordem = o que foi mais robusto primeiro. Itaú `60701190000104`,
         * INSS `29979036000140`, Santander `90400888000142`, Bradesco `60746948000112`.
         *
         * 🔴 **O INSS NÃO tem processo no 1º grau do TJAM** (`nao_encontrado`) — o handoff da manhã o
         * dava como provado nos 12. Ali o acervo é ralo em todo mundo (Bradesco 8, Itaú 1, Santander
         * 1), e é a fonte com a vigilância mais frágil da lista.
         *
         * ⚠️ No TJSP a medição mostrou TIMEOUT, não ausência: no 1º grau só o INSS passou (28,4 s) e os
         * outros três estouraram os 30 s do `esaj.timeout`. Os três ficam porque têm acervo lá (Itaú
         * deu 1.000 na varredura da manhã).
         *
         * Quem cobra 2+ alvos, sem zero à esquerda, de toda fonte e-SAJ é
         * `tests/Feature/Advocacia/CanarioTribunalTest.php`.
         */
        'alvos' => [
            /*
             * 🔴 TJSP 1º grau — alvos TROCADOS em 2026-09-14, e a troca é o conserto, não um ajuste.
             *
             * Os três antigos (INSS, Itaú, Santander) são o PIOR caso do portal: cada busca custava
             * 26–50 s serial, então a corrida verde levava 110–177 s e a vermelha 180 s. Era essa
             * conta que encostava a fonte no teto de tempo e a fazia piscar o dia inteiro.
             *
             * ⚠️ E a explicação óbvia — "o acervo é grande" — está ERRADA. A USP também bate no teto
             * de 1000 processos e responde em **0,3 s**; o INSS, com o mesmo teto, leva 26 s. Medido
             * 3 voltas espaçadas em 2026-09-14:
             *
             * | alvo | v1 | v2 | v3 |
             * |---|---|---|---|
             * | USP `63025530000104` | 0,28 s | 0,36 s | 0,29 s |
             * | Metrô SP `62070362000106` | 0,28 s | 0,31 s | 0,27 s |
             * | INSS `29979036000140` | 26,1 s | 26,3 s | — |
             *
             * O custo está no ALVO, não no tamanho da relação. Os dois novos são ~90× mais baratos
             * e devolvem relação de verdade (30 linhas, 40 páginas), então o parser continua sendo
             * exercido — que é o que o canário existe para vigiar.
             *
             * Por que ESTES dois: são entidade PÚBLICA de SP (autarquia estadual e empresa pública,
             * conferidas na RFB), litigantes permanentes que batem no teto — logo nunca ficam vazios,
             * que é o falso positivo do canário — e não são CPF de ninguém nem CNPJ de cliente. Havia
             * alvos pequenos e rápidos no nosso acervo, mas eram CPFs de alvos de clientes: dado
             * pessoal não vira sonda de hora em hora.
             *
             * ℹ️ De quebra: a resposta dos rápidos é BYTE-IDÊNTICA entre voltas (114.739 e 119.181),
             * enquanto a do INSS varia (119.513 · 119.690). É evidência a favor da hipótese de
             * "resposta parcial sob carga" do Defeito 3 — a dispersão está na busca lenta.
             *
             * O INSS fica de terceiro, como confirmação pesada: se os dois rápidos voltarem vazios,
             * ele diz se o índice do portal caiu de verdade.
             */
            'tjsp_esaj_primeiro_grau' => ['63025530000104', '62070362000106', '29979036000140'],
            /*
             * 🔴 2º grau TROCADO em 2026-09-14, pela mesma razão do 1º — e medido pelo CAMINHO DO
             * PRODUTO, não por sonda.
             *
             * ⚠️ Aqui o `curl` cru NÃO SERVE: USP, Metrô e INSS devolvem os MESMOS 33.305 bytes em
             * 0,05 s no `cposg` — é página genérica, não a relação. Quem mede é o provider real com
             * `max_fichas = 1`, exatamente como o canário roda. Duas voltas espaçadas:
             *
             * | alvo | v1 | v2 | total declarado |
             * |---|---|---|---|
             * | USP `63025530000104` | 4,4 s | 4,7 s | 188 |
             * | Metrô SP `62070362000106` | 6,4 s | 6,3 s | 357 |
             * | INSS `29979036000140` | 24,0 s | — | 499 |
             *
             * ~4× mais barato, e a corrida do TJSP inteira deixa de custar meio minuto no 2º grau.
             *
             * ⚠️ Diferença para o 1º grau: lá os dois primeiros batem no TETO de 1000 e por isso
             * nunca ficam vazios. Aqui declaram 188 e 357 — acervo robusto, mas não teto. O INSS
             * fica de terceiro justamente por ser o mais pesado: se os dois rápidos voltarem vazios,
             * ele diz se o índice do portal caiu de verdade.
             */
            'tjsp_esaj_segundo_grau' => ['63025530000104', '62070362000106', '29979036000140'],
            'tjal_esaj_primeiro_grau' => ['29979036000140', '90400888000142', '60701190000104'],
            'tjal_esaj_segundo_grau' => ['90400888000142', '60701190000104', '29979036000140'],
            'tjce_esaj_primeiro_grau' => ['90400888000142', '60701190000104', '29979036000140'],
            'tjce_esaj_segundo_grau' => ['60701190000104', '90400888000142', '29979036000140'],
            'tjac_esaj_primeiro_grau' => ['90400888000142', '60701190000104', '29979036000140'],
            'tjac_esaj_segundo_grau' => ['90400888000142', '29979036000140', '60701190000104'],
            'tjam_esaj_primeiro_grau' => ['60746948000112', '60701190000104', '90400888000142'],
            'tjam_esaj_segundo_grau' => ['60701190000104', '90400888000142', '29979036000140'],
            // Cada busca aqui gasta ~R$ 0,01 de reCAPTCHA; o primeiro alvo passando encerra a corrida.
            'tjms_esaj_primeiro_grau' => ['60701190000104', '90400888000142', '29979036000140'],
            'tjms_esaj_segundo_grau' => ['60701190000104', '90400888000142', '29979036000140'],
        ],
    ],

    // Orçamento de custo por consulta (Felipe, 24/11/2026: "não pode exceder o que o usuário paga").
    // Fonte de custo VARIÁVEL recebe o que ainda cabe do pago (menos imposto e reserva) e, sem espaço
    // para uma busca, nem é chamada. `App\Support\Consultas\OrcamentoCustoConsulta`.
    'orcamento_custo' => [
        // Só o PJe do TJBA varia (até 40 captchas de R$ 0,04 por chamada). Lista vazia desliga.
        'fontes' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'CONSULTAS_ORCAMENTO_FONTES', 'tjba_pje_primeiro_grau,tjba_pje_segundo_grau'
        ))))),
        // Custo dos outros ~100 tribunais da busca nacional: R$ 0,77 a 0,93 medido de 20 a 24/11.
        'reserva_busca_nacional' => (float) env('CONSULTAS_ORCAMENTO_RESERVA_NACIONAL', 0.95),
        // Unidade de cota sem mensalidade conhecida: a menor da escada (Parceiro, R$ 699 ÷ 480).
        'valor_unidade_padrao' => (float) env('CONSULTAS_ORCAMENTO_UNIDADE_PADRAO', 1.46),
    ],

    // Botão "Completar" da lista incompleta por período de autuação (24/11/2026): fontes que pesquisam
    // por janelas (`periodos` no provider) e gravam as janelas no bloco. `ComplementoPeriodosService`.
    'complemento_periodos' => [
        'fontes' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'CONSULTAS_COMPLEMENTO_FONTES', 'tjba_pje_primeiro_grau,tjba_pje_segundo_grau'
        ))))),
    ],

    // Reconsulta de fontes com falha transitória (classe `retry`, ex. código 600).
    // 'desconto_pct' = desconto sobre o preço do PLANO na reconsulta (cobrada por CNPJ afetado).
    // Retry é ilimitado. Re-falha da classe `retry` é estornada (provedor não fatura instabilidade
    // → líquido zero); re-falha `erro_participante` mantém a cobrança (a fonte oficial responde
    // recusando os dados e o provedor FATURA a chamada, ex. 620 FGTS billable).
    'retry' => [
        'desconto_pct' => (int) env('CONSULTAS_RETRY_DESCONTO_PCT', 50),

        // Auto-retry DENTRO do job: fonte que falha com classe `retry` (transitória, não
        // cobrada — ex.: 615 origem oficial fora do ar) é retentada ao fim do alvo. O cooldown
        // é o da 1ª tentativa e CRESCE por tentativa (backoff linear): 15s, depois 30s. A espera
        // é contada desde a falha, então o tempo já gasto nas fontes seguintes abate.
        // `erro_participante`/`fatal`/`indeterminado`(611) não entram (re-falha determinística —
        // reconsultar dá o mesmo resultado e/ou fatura). 0 tentativas desliga. Recuperar a fonte
        // cancela o estorno dela no fechamento.
        'auto' => [
            'max_tentativas' => (int) env('CONSULTAS_AUTO_RETRY_TENTATIVAS', 2),
            'cooldown_segundos' => (int) env('CONSULTAS_AUTO_RETRY_COOLDOWN', 15),

            // Fonte que já custou isto no alvo não é repetida de novo (0 desliga). R$ 2,00 deixa UMA
            // repetição da chamada mais cara do PJe do TJBA (R$ 1,60): na refação do lote 1170 a 1ª
            // falhou (R$ 1,48) e a 2ª trouxe 188 processos. Busca comum custa R$ 0,04 e não é tocada.
            'teto_gasto_reais' => (float) env('CONSULTAS_AUTO_RETRY_TETO_GASTO', 2.00),

            // ⚠️ O teto acima é por fonte e só barra a próxima repetição. Quem garante que a consulta
            // inteira não custa mais do que o cliente pagou é o orçamento (`orcamento_custo`, abaixo).

            /*
             * Teto POR FONTE — o `max_tentativas` acima é só o default de quem não está aqui.
             *
             * 🔴 **Subir o teto GLOBAL é quase sempre desperdício, e isto foi MEDIDO** em 30 dias
             * de produção (2026-09-21): das 60 falhas do período, 36 foram `fatal` e 10
             * `erro_participante` — nenhuma entra no auto-retry, por contrato. Das 14 da classe
             * `retry`, 8 eram da `cnd_federal_direta`, que retenta por dentro do próprio robô (o
             * `105` de cadência). Sobraram **~6 eventos em 30 dias** que realmente esgotaram as 2
             * tentativas, e a maioria era origem fora do ar — que 30 s depois continua fora.
             * Subir o global adicionaria até +30 s de latência em TODA falha retentável da base
             * para resgatar meia dúzia de consultas por mês, quase nenhuma resgatável.
             *
             * 🟢 **O 3º retry só paga onde a falha é ALEATÓRIA DE JANELA CURTA** — e aí paga
             * muito: a 2/3 por tentativa, 2 tentativas entregam ~89% e 3 entregam ~96%. Duas
             * fontes estão nesse caso, as duas com a taxa medida, não estimada:
             *
             *  - **TJRS 2º grau (LC 135/2010)**: o tribunal DESISTE da busca e devolve a mesma
             *    página de recusa que usa para homonímia. O diagnóstico é o TEMPO — o sucesso é
             *    lento (17-30 s) e a falha é rápida (~10 s). Medido 2 de 3 no mesmo alvo, com os
             *    mesmos params e no mesmo minuto.
             *    Ver `docs/verticais/advocacia/certidoes-distribuicao-tjrs.md` §5.3.
             *  - **TJPR Projudi**: variância de score do reCAPTCHA Enterprise, ~2/3 por tentativa.
             *    A doc do provedor já prometia ~96% "com os 3 retries do job" — que não existiam
             *    enquanto o teto era o global de 2. Agora existem.
             *
             * ⚠️ **Fonte nova só entra aqui com a taxa MEDIDA**, nunca por precaução: teto alto em
             * falha determinística (recusa por nome, alvo sem dado, slug morto) é só latência para
             * chegar no mesmo lugar. No TJRS isso é literal — o 1º grau recusa de forma ESTÁVEL por
             * nome e por isso a recusa dele nem chega a ser `retry` (é `fatal`), enquanto a do 2º
             * grau é `retry` exatamente por ser aleatória.
             */
            'por_fonte' => [
                // No caminho próprio a pendência já agenda a próxima consulta à PGE-SP.
                ...(env('CONSULTAS_PGE_SP_DIVIDA_ATIVA_PROVIDER', 'pge_sp') === 'pge_sp'
                    ? ['pge_sp_divida_ativa' => 0]
                    : []),
                'certidao_tjrs_inelegibilidade_criminal' => (int) env('CONSULTAS_AUTO_RETRY_TJRS_2G', 3),
                'certidao_tjrs_inelegibilidade_civel' => (int) env('CONSULTAS_AUTO_RETRY_TJRS_2G', 3),
                'tjpr_projudi_primeiro_grau' => (int) env('CONSULTAS_AUTO_RETRY_PROJUDI', 3),
                'tjpr_projudi_segundo_grau' => (int) env('CONSULTAS_AUTO_RETRY_PROJUDI', 3),
                // 🔴 ZERO, medido (campanha da busca nacional, 22/11/2026): sem resposta, cada
                // tentativa espera o timeout inteiro (45 s) e em 14 falhas nenhuma tentativa extra
                // resgatou a origem; nos smokes de 10/11 o timeout foi 10/10 determinístico por alvo.
                'tjba_saj_primeiro_grau' => (int) env('CONSULTAS_AUTO_RETRY_TJBA_SAJ', 0),
                'tjba_saj_segundo_grau' => (int) env('CONSULTAS_AUTO_RETRY_TJBA_SAJ', 0),
                // PDPJ (CNJ): `503` intermitente por pedido. Em 23/11/2026 a 1ª repetição resgatou 22
                // de 35 e a 2ª, 8 de 13 (~62% cada); nos dias ruins (20 a 22/11), ~30% cada. R$ 0.
                ...array_fill_keys(
                    array_map(fn ($f) => $f->chave(), \App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::instancias()),
                    (int) env('CONSULTAS_AUTO_RETRY_PDPJ', 3),
                ),
            ],
        ],

        // Códigos InfoSimples das classes reconsultáveis (`retry` + `erro_participante`)
        // agrupados em motivos acionáveis (o que o usuário FAZ muda). Usado pela tela do
        // lote p/ orientar a reconsulta.
        // 'codigo_motivo': código InfoSimples → motivo. 'motivos': apresentação por motivo.
        'codigo_motivo' => [
            605 => 'origem_instavel', 613 => 'origem_instavel', 614 => 'origem_instavel',
            615 => 'origem_instavel', 618 => 'origem_instavel',
            600 => 'tecnica_pontual', 610 => 'tecnica_pontual',
            609 => 'origem_persistente',
            608 => 'dados_participante', 619 => 'dados_participante', 620 => 'dados_participante',
            // Sem estas linhas, os códigos abaixo caíam no fallback `tecnica_pontual`, que diz
            // "pode reconsultar já" — errado e CARO: 606/607 são faturados e falham igual, e
            // 601-604 são configuração nossa, que nenhuma reconsulta do usuário resolve.
            601 => 'configuracao_plataforma', 602 => 'configuracao_plataforma',
            603 => 'configuracao_plataforma', 604 => 'configuracao_plataforma',
            606 => 'integracao_desatualizada', 607 => 'integracao_desatualizada',
            617 => 'provedor_sobrecarregado',
            621 => 'comprovante_indisponivel',
            622 => 'repeticao_excessiva',
        ],
        'motivos' => [
            'origem_instavel' => [
                'rotulo' => 'Fonte oficial instável',
                'aguardar_minutos' => 30,
                'icone' => '⏳',
                'responsavel' => 'origem',
                'reconsulta_util' => true,
                'orientacao' => 'A fonte oficial (ex.: Receita Federal) está fora do ar ou lenta. Aguarde ~30 min e reconsulte.',
            ],
            'tecnica_pontual' => [
                'rotulo' => 'Falha técnica pontual',
                'aguardar_minutos' => 2,
                'icone' => '↻',
                'responsavel' => 'provedor',
                'reconsulta_util' => true,
                'orientacao' => 'Falha momentânea do provedor. Pode reconsultar já.',
            ],
            'origem_persistente' => [
                'rotulo' => 'Fonte com problema persistente',
                'aguardar_minutos' => 60,
                'icone' => '🏛',
                'responsavel' => 'origem',
                'reconsulta_util' => true,
                'orientacao' => 'A fonte não respondeu após várias tentativas. Aguarde ~60 min e reconsulte.',
            ],
            'dados_participante' => [
                'rotulo' => 'Fonte recusou os dados do CNPJ',
                'aguardar_minutos' => 0,
                'icone' => '✏',
                'responsavel' => 'usuario',
                'reconsulta_util' => false,
                'orientacao' => 'A fonte oficial recusou a consulta com os dados deste CNPJ. Confira o cadastro (CNPJ/UF/situação) antes de reconsultar: essa resposta é faturada pela fonte, então a reconsulta é cobrada mesmo que a recusa se repita. Se persistir, comunique o suporte.',
            ],

            // Falha NOSSA de configuração/integração: nenhuma ação do usuário resolve, e insistir
            // só gasta. `reconsulta_util => false` é o que impede a tela de oferecer o botão.
            'configuracao_plataforma' => [
                'rotulo' => 'Indisponível por configuração',
                'aguardar_minutos' => 0,
                'icone' => '🔧',
                'responsavel' => 'plataforma',
                'reconsulta_util' => false,
                'orientacao' => 'A integração desta consulta está com problema de configuração no OficialData. Não é nada no documento consultado e reconsultar não resolve, nossa equipe já tem o registro.',
            ],
            'integracao_desatualizada' => [
                'rotulo' => 'Consulta desatualizada',
                'aguardar_minutos' => 0,
                'icone' => '🔄',
                'responsavel' => 'plataforma',
                'reconsulta_util' => false,
                'orientacao' => 'O órgão mudou o formulário desta consulta e a nossa integração ainda não acompanhou. Reconsultar falharia igual e seria cobrado; a correção é nossa.',
            ],
            'provedor_sobrecarregado' => [
                'rotulo' => 'Provedor sobrecarregado',
                'aguardar_minutos' => 0,
                'icone' => '📞',
                'responsavel' => 'provedor',
                'reconsulta_util' => false,
                'orientacao' => 'O provedor de consultas sinalizou sobrecarga e pediu contato. Não reconsulte: nossa equipe precisa acionar o prestador.',
            ],
            'comprovante_indisponivel' => [
                'rotulo' => 'Comprovante indisponível',
                'aguardar_minutos' => 10,
                'icone' => '📄',
                'responsavel' => 'provedor',
                'reconsulta_util' => true,
                'orientacao' => 'A consulta chegou ao órgão, mas o provedor não conseguiu gerar o documento. Reconsulte mais tarde se precisar do comprovante.',
            ],
            'repeticao_excessiva' => [
                'rotulo' => 'Consulta repetida em excesso',
                'aguardar_minutos' => 60,
                'icone' => '🚦',
                'responsavel' => 'usuario',
                'reconsulta_util' => true,
                'orientacao' => 'Este documento foi consultado nesta fonte vezes demais em pouco tempo e o provedor bloqueou temporariamente. Aguarde antes de tentar de novo.',
            ],
        ],
    ],

    // Pedidos de certidão de 2 ETAPAS (fase 4) — genérico a TODO tribunal (não é TJMS-específico).
    // Bloco PRÓPRIO, irmão de `retry`: aninhá-lo dentro do retry (como já aconteceu uma vez)
    // desloca `codigo_motivo`/`motivos` e o RetryConsultaService passa a ler config vazia.
    // `retry_tecnico_max`: quantas re-conferências CURTAS (15s→30s) uma falha transitória (615/605)
    // ganha antes de contar como conferência efetiva ao tribunal.
    'pedidos' => [
        'retry_tecnico_max' => (int) env('CONSULTAS_PEDIDOS_RETRY_TECNICO_MAX', 2),
        // Trilha e-mail (CJF): dias até considerar o PDF não-entregue e falhar o pedido.
        'email_prazo_dias' => (int) env('CONSULTAS_PEDIDOS_EMAIL_PRAZO_DIAS', 3),
    ],

    // Caixa de sistema lida por IMAP na trilha e-mail das certidões de 2 etapas
    // (docs/verticais/advocacia/certidoes.md). Sem creds → reader indisponível → ingestão
    // no-op (feature gated). O comando `certidoes:ler-inbox` roda no scheduler.
    'inbox' => [
        'imap' => [
            'host' => env('CERTIDOES_IMAP_HOST'),
            'port' => (int) env('CERTIDOES_IMAP_PORT', 993),
            'encryption' => env('CERTIDOES_IMAP_ENCRYPTION', 'ssl'),
            'username' => env('CERTIDOES_IMAP_USER'),
            'password' => env('CERTIDOES_IMAP_PASS'),
            'pasta' => env('CERTIDOES_IMAP_PASTA', 'INBOX'),
        ],
        // Quanto o motor espera pelo código de verificação do TJMG, que chega por e-mail no MEIO
        // da criação da certidão. Menor que o teto da sessão no contêiner (5 min): esperar além
        // disso é esperar por uma aba que já morreu, e o pedido nem chega a existir.
        'tjmg' => [
            'espera_segundos' => (int) env('CERTIDOES_TJMG_ESPERA_CODIGO', 240),
        ],
        // Domínios de remetente aceitos (tribunais). CSV no .env. Allowlist VAZIA = trava fechada:
        // nada é aceito, tudo vai pra quarentena (segurança por padrão).
        'remetentes_permitidos' => array_values(array_filter(array_map(
            fn ($d) => trim(strtolower((string) $d)),
            explode(',', (string) env('CERTIDOES_INBOX_REMETENTES', 'cjf.jus.br,trf1.jus.br,trf2.jus.br,trf3.jus.br,trf4.jus.br,trf5.jus.br,trf6.jus.br'))
        ))),
    ],

    // Card "Relacionamento & Movimentação Fiscal" no resultado da consulta.
    // 'visivel' = itens por lista (produtos/contrapartes) mostrados antes do "ver mais";
    // 'maximo'  = teto buscado/expandível por lista. CFOPs usam 'visivel' (lista curta).
    'panorama_fiscal' => [
        'visivel' => (int) env('CONSULTA_PANORAMA_VISIVEL', 10),
        'maximo' => (int) env('CONSULTA_PANORAMA_MAXIMO', 30),
    ],

    // ⚠️ PISO DE ATENÇÃO, não validade legal. A partir de quantos dias uma consulta já feita passa
    // a ser sinalizada como velha no canvas da investigação. Não existe regra de validade por fonte
    // no sistema (está no backlog): certidão federal, matrícula e antecedente têm prazos próprios e
    // diferentes, e nenhum deles é este número. Ele diz "confira se ainda serve", nunca "venceu".
    'idade_alerta_dias' => (int) env('CONSULTAS_IDADE_ALERTA_DIAS', 180),
];
