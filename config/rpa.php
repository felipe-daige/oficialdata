<?php

/**
 * Camada RPA — portal autenticado como fonte quando não há API.
 *
 * Desenho, invariantes e fases: docs/plataforma/rpa/README.md
 * Alvo 1 (ONR / RI Digital), contrato medido: docs/provedores/onr/onr-ridigital.md
 *
 * 🔴 O RPA é PONTE, não destino. Tudo aqui nasce atrás do MESMO contrato que a integração oficial
 * vai ter (`ConsultaPesquisaPrevia_v4`); quando o convênio do Web Service sair, troca-se o adapter
 * e nada acima percebe.
 */
return [

    // Gate mestre. Desligado por padrão: a F1 é fundação, não venda. Nenhum fluxo de cliente
    // depende disto ainda, e ligar não protocola nada sozinho.
    'ativo' => (bool) env('RPA_ATIVO', false),

    // O container `oficialdata-rpa` não é publicado no traefik — só a rede interna alcança. Ainda
    // assim exige token: rede interna é topologia, não autenticação, e quem chama aqui dirige um
    // browser logado numa conta com saldo pré-pago.
    'base_url' => env('RPA_BASE_URL', 'http://rpa:3000'),
    'token' => env('RPA_TOKEN'),

    /**
     * Nó SEPARADO para a CND Federal — 🔴 **contorno ENCERRADO em 2026-09-06, bloco ainda de pé.**
     *
     * A condição escrita no fim deste comentário ("no dia em que a VPS for amd64") se cumpriu: a
     * produção migrou para Hostinger/São Paulo, `x86_64`, e o `oficialdata-rpa-1` passou a trazer
     * `google-chrome` 153 amd64 no próprio contêiner. Conferido em 2026-09-10:
     * `RPA_CND_FEDERAL_BASE_URL` vazia e `rpa-cnd-tunel.service` inativo — `/cnd-federal/*` já cai
     * no `base_url` normal, que hoje serve. A limpeza deste bloco é mudança de comportamento
     * (`RpaClient::baseUrlDe()` lê esta chave) e está no backlog, não foi feita junto da revisão
     * dos docs.
     *
     * O texto abaixo é o registro do porquê — vale enquanto o roteamento por rota existir, porque
     * é ele que permite religar um nó externo sem tocar em fonte nenhuma.
     *
     * ---
     *
     * Nó SEPARADO para a CND Federal, enquanto a VPS principal for `aarch64`.
     *
     * 🔴 O motivo é o binário, medido: o hCaptcha do portal de certidões da Receita recusa o
     * chromium do Debian em arm64 em **120 de 120** tentativas e aceita o Google Chrome oficial em
     * amd64 em **8 de 10**. Perfil, egresso, marca, GPU, histórico e disfarce foram todos
     * eliminados por medição — sobrou o binário, e o Google não publica Chrome para Linux arm64.
     * Ver `docs/provedores/receita-federal/cnd-federal.md`.
     *
     * ⚠️ **Vazio por padrão, e é assim que tem de ficar até alguém montar o nó.** Sem valor, a
     * chamada cai no `base_url` normal, onde ela simplesmente não passa — o que é melhor do que
     * apontar para um endereço que não existe. A fonte está gateada por
     * `advocacia.fontes_publicas_liberadas` de qualquer forma.
     *
     * ⚠️ **Nunca expor o nó na internet.** O `token` é a segunda tranca, não a primeira: o desenho
     * é túnel SSH da VPS para o nó (`ssh -L`), com o Laravel falando `http://127.0.0.1:<porta>`.
     * Porta pública em HTTP mandaria o `RPA_TOKEN` em claro entre dois continentes, e quem o
     * capturasse emitiria certidão na Receita em nome da nossa infraestrutura.
     *
     * No dia em que a VPS for amd64: apagar a variável do `.env` e este bloco.
     */
    /*
     * Certidões da Receita (CND Federal PJ/PF, obra) pela fila do atendente do CIB, desde 22/12/2026
     * (`App\Services\Consultas\Rfb\CertidoesFila`). `espera`: quanto o job aguarda a resposta. Cabe um
     * login com captcha (~2 min) e a emissão (~30 s); o atendente descarta pedido com mais de 160 s.
     */
    'rfb_certidoes' => [
        'espera' => (int) env('RPA_RFB_CERTIDOES_ESPERA', 170),
    ],

    // CCIR do Incra (25/12/2026): atendente `ccir-atendente.mjs`, ~35 s por emissão.
    'ccir' => [
        'espera' => (int) env('RPA_CCIR_ESPERA', 170),
    ],

    'cnd_federal' => [
        'base_url' => env('RPA_CND_FEDERAL_BASE_URL', ''),

        /*
         * 🔴 Este número é o ORÇAMENTO DO CLIENTE, não o do robô — e a diferença custou 9 minutos
         * por consulta.
         *
         * Ele era 540 s, dimensionado pelo que o robô PRECISA para vencer um captcha probabilístico
         * (várias voltas, cada uma com trabalho mais espera). Mas quem paga esses 540 s é a pessoa
         * parada na tela: nos lotes 564, 566 e 567 (2026-09-04) o cliente esperou 535–591 s e não
         * recebeu certidão nenhuma. Dimensionar pela necessidade do robô é dimensionar pela pior
         * volta dele; dimensionar pela espera tolerável é dimensionar pelo cliente. É o cliente que
         * manda.
         *
         * 🔴 **45 s, e o número sai da distribuição medida — não do que o robô gostaria.** Medição
         * de 2026-09-04 (docs/provedores/receita-federal/cnd-federal.md), receita de produção no nó E4.Flex
         * (2 OCPU / 16 GB, sa-saopaulo-1), 4 alvos:
         *
         *   3 de 4 resolveram na PRIMEIRA tentativa de captcha → 9,3 s · 10,9 s · 9,7 s
         *   1 de 4 precisou de 5 tentativas                    → 69,8 s
         *
         * 45 s cobre ~4 tentativas nesse nó e deixa o pior caso do cliente em 45 s, contra os 540 s
         * que prendiam a pessoa na tela sem entregar nada. A cauda que não couber cai no desfecho
         * honesto: sem cobrança e sem veredito.
         *
         * ⚠️ **O número está casado com o NÓ.** No free tier estrangulado a volta custa 165–218 s e
         * nenhuma cabe aqui — a fonte devolveria `RPA_INALCANCAVEL` sempre. Trocar o nó de volta
         * exige revisar este valor, e `advocacia.fontes_publicas_liberadas` junto.
         *
         * ⚠️ O teto continua sendo o do WORKER: `queue:work --timeout=600`. Estourar 600 s faz o
         * worker MATAR o job no meio e, com `--tries=3`, a fila reexecuta tudo. Com 20 s a margem
         * deixou de ser apertada.
         */
        'timeout' => (int) env('RPA_CND_FEDERAL_TIMEOUT', 45),

        /*
         * Teto de SEGURANÇA das tentativas de captcha — não é mais o dimensionamento.
         *
         * 🔴 **Quem para o laço hoje é o RELÓGIO**, não este número. A fonte manda `orcamento_ms`
         * (= `timeout` acima menos 30 s de folga) e o robô só começa uma volta que ainda cabe. O
         * motivo é que as voltas não custam igual:
         *
         *   caminho `023` (o comum) → ~50–75 s: página + interação, com espera curta entre voltas
         *   caminho `105`           → ~170–230 s: a espera de 100–160 s ali É o remédio, e ACUMULA
         *
         * Teto por contagem tem de ser calibrado pela volta CARA e por isso desperdiça a barata —
         * foi como este número virou `3` em 2026-09-04, quando a espera entre voltas ainda era de
         * 40–90 s em TODO desfecho. Essa espera foi cortada para 3–8 s fora do `105` (a hipótese de
         * que esperar melhora o `023` está medida e MORTA no doc, §"O que está MORTO" → "queima por
         * rajada"; e o `105` só aparece DEPOIS de o captcha passar, então um `023` nunca alimentou
         * a cadência que aquele backoff protegia).
         *
         * 🔴 **O número é ECONÔMICO, não técnico — e a máquina de hoje o mantém BAIXO.**
         *
         * A porta abre com p ≈ 0,415 por volta (derivado do log de 10 corridas de 2026-09-04: 2
         * esgotaram as 3 voltas, logo `q³ = 0,2`). Como as voltas são independentes, o retorno
         * marginal despenca — e cada volta custa ~70 s de espera DO CLIENTE no nó atual:
         *
         *   volta | ganho marginal | acumulado | R$ poupado (a R$ 0,30) | custo
         *   ------|----------------|-----------|------------------------|-------
         *     1   |     41,5 %     |   41,5 %  |        0,124           |   —
         *     2   |     24,3 %     |   65,8 %  |        0,073           | +70 s
         *     3   |     14,2 %     |   80,0 %  |        0,043           | +70 s
         *     4   |      8,3 %     |   88,3 %  |        0,025           | +70 s
         *     5   |      4,9 %     |   93,1 %  |        0,015           | +70 s
         *     6+  |      5,5 %     |   98,6 %  |        0,017           | +210 s
         *
         * 🔴 **A 5ª volta troca 70 s de espera do cliente por R$ 0,015.** É um péssimo negócio, e
         * só é possível fazê-lo porque o fallback pago pega 100 % do que o robô perde, em segundos,
         * por R$ 0,30. O papel do robô é abocanhar as voltas BARATAS e sair da frente — não
         * perseguir o último ponto percentual com o cliente olhando a tela.
         *
         * Em `3`: 80 % de acerto grátis, e no máximo ~210 s antes de passar a bola. Contra os ~490 s
         * de um teto 8, é 2,3× menos espera no pior caso pelo custo de R$ 0,056 por consulta em
         * média — que o fallback cobre.
         *
         * ⚠️ **Este número sobe quando a máquina migrar, e é por isso que ele é env.** A conta acima
         * é dominada pelos ~70 s da volta, que são ~27 s num nó não-burstável (medido: `goto` +
         * `waitForSelector` custa 8,2 s na VPS principal contra 38–55 s na `E2.1.Micro`). A 70 s a
         * volta 4 é cara; a 27 s ela é barata. Migrou ⇒ `RPA_CND_FEDERAL_TETO=6`, sem deploy.
         *
         * ⚠️ Continua valendo a lei: **teto que não cabe no timeout não acontece**. A diferença é
         * que agora quem verifica isso é o robô a cada volta (`orcamento_ms`), e não uma conta feita
         * no deploy — este número virou teto de SEGURANÇA sobre aquilo.
         */
        'teto_tentativas' => (int) env('RPA_CND_FEDERAL_TETO', 3),
    ],

    // Alto de propósito: subir o chromium + carregar uma página ASPX de 160 KB leva segundos, e um
    // timeout curto aborta a corrida DEPOIS de a ação já ter acontecido no portal — que é
    // exatamente o cenário de pedido órfão que a reconciliação da F3 existe para limpar.
    'timeout' => (int) env('RPA_TIMEOUT', 180),

    // Saída de rede pelo BRASIL — endereço, não anonimato.
    //
    // 🔴 MEDIDO em 2026-08-29: origem de governo brasileiro barra IP estrangeiro. A JUCEES
    // (`simplifica.es.gov.br`) recusa o nosso IP alemão E um IP dos EUA; `dare.sefin.ro.gov.br`,
    // `rondonia.ro.gov.br` e `portaldocidadao.ro.gov.br` idem. Da VM em São Paulo, os quatro
    // respondem 200. Sem isto, esses portais não são implementáveis — nem com RPA, nem com curl.
    //
    // 🔴 O MESMO endereço serve o chromium e o CapSolver: token de hCaptcha nasce amarrado ao IP
    // (ver `CapSolver::resolverHCaptcha`). Dois endereços = token recusado sem explicação.
    'proxy' => [
        'ativo' => (bool) env('RPA_PROXY_ATIVO', false),
        'host' => env('RPA_PROXY_HOST'),
        'porta' => (int) env('RPA_PROXY_PORTA', 0),
        'usuario' => env('RPA_PROXY_USUARIO'),
        'senha' => env('RPA_PROXY_SENHA'),
        'tipo' => env('RPA_PROXY_TIPO', 'http'),
    ],

    /*
     * ═══ Saída RESIDENCIAL — para origem que barra ASN de datacenter ═══
     *
     * 🔴 Chave SEPARADA do `proxy` acima, e é decisão de custo: o residencial é cobrado por GB.
     * Mandar todo o tráfego do e-SAJ por aqui queimaria dinheiro para resolver um problema que o
     * e-SAJ não tem. Só quem PRECISA aponta para cá.
     *
     * Medido em 2026-09-02, mesma URL e mesmo User-Agent, só mudando a saída:
     *
     * | destino                          | Hetzner | Oracle BR (`proxy` acima) | residencial |
     * |----------------------------------|---------|---------------------------|-------------|
     * | `pje.trtN.jus.br/pje-consulta-api` | `403`   | `403`                     | **`200`**   |
     * | `eproc1g.tjms.jus.br`            | `403`   | `403`                     | **`200`**   |
     *
     * O comum não é país — a Oracle já sai de São Paulo. É **ASN de datacenter**, que as regras
     * gerenciadas do AWS WAF cobrem: `403` imediato, corpo genérico de 919 bytes, sem desafio, e
     * não muda com User-Agent.
     *
     * ⚠️ **`pais` e `sessao_ttl` são sufixos da SENHA, não parâmetros de URL.** O IPRoyal lê
     * `<senha>_country-br_session-<id>_lifetime-30m`. Mandar como querystring não dá erro: dá uma
     * saída em outro país, e a origem recusa igual.
     *
     * ⚠️ **Sessão pegajosa é obrigatória.** Sem `session-`, cada conexão sai por um nó diferente e
     * ~1 em 3 devolve `504` do PRÓPRIO proxy (`X-Response-Origin: proxy-server`). Quem consome
     * precisa de retry POR NÓ — ver `PjeConsultaApiProvider::tentar()`.
     *
     * ⚠️ **Chromium que sair por aqui precisa de `--user-agent` de navegador REAL.** O UA padrão
     * do headless (`HeadlessChrome`) leva `403` do AWS WAF pelo MESMO IP em que o `curl` passa.
     */
    'proxy_residencial' => [
        'ativo' => (bool) env('RPA_PROXY_RESIDENCIAL_ATIVO', false),
        'host' => env('RPA_PROXY_RESIDENCIAL_HOST', 'geo.iproyal.com'),
        'porta' => (int) env('RPA_PROXY_RESIDENCIAL_PORTA', 0),
        'usuario' => env('RPA_PROXY_RESIDENCIAL_USUARIO'),
        'senha' => env('RPA_PROXY_RESIDENCIAL_SENHA'),
        'tipo' => env('RPA_PROXY_RESIDENCIAL_TIPO', 'http'),
        // Sufixos anexados à senha. Vazio desliga o sufixo — não vira string literal.
        'pais' => env('RPA_PROXY_RESIDENCIAL_PAIS', 'country-br'),
        'sessao_ttl' => env('RPA_PROXY_RESIDENCIAL_SESSAO_TTL', 'lifetime-30m'),
    ],

    /*
     * IPRoyal MOBILE (4G/5G) e ISP (estático) — ver docs/plataforma/egresso-e-proxies.md §1.
     * Credenciais que já estavam no .env; quem escolhe quem sai por aqui é o App\Support\Egresso.
     * Mobile tem a mesma regra de sufixo na senha do residencial. ISP é IP fixo: sem sufixo.
     */
    'proxy_mobile' => [
        'ativo' => (bool) env('RPA_PROXY_MOBILE_ATIVO', true),
        'host' => env('RPA_PROXY_MOBILE_HOST', ''),
        'porta' => (int) env('RPA_PROXY_MOBILE_PORTA', 0),
        'usuario' => env('RPA_PROXY_MOBILE_USUARIO'),
        'senha' => env('RPA_PROXY_MOBILE_SENHA'),
        'tipo' => env('RPA_PROXY_MOBILE_TIPO', 'http'),
        'pais' => env('RPA_PROXY_MOBILE_PAIS', 'country-br'),
        'sessao_ttl' => env('RPA_PROXY_MOBILE_SESSAO_TTL', 'lifetime-30m'),
    ],
    'proxy_isp' => [
        'ativo' => (bool) env('RPA_PROXY_ISP_ATIVO', true),
        'host' => env('RPA_PROXY_ISP_HOST', ''),
        'porta' => (int) env('RPA_PROXY_ISP_PORTA', 0),
        'usuario' => env('RPA_PROXY_ISP_USUARIO'),
        'senha' => env('RPA_PROXY_ISP_SENHA'),
        'tipo' => env('RPA_PROXY_ISP_TIPO', 'http'),
    ],

    // Junta Comercial de RO (JUCER), pelo Sigfácil. Contrato medido e as paredes:
    // docs/provedores/jucer/junta-comercial-ro.md
    //
    // 🔴 O emolumento é do ESTADO e é ALTO: R$ 76,04 a certidão simplificada (0,6382 UPF, tabela
    // 2025). Não é fonte de R$ 1,00 — é repasse com margem, como a matrícula do ONR. Quem mexer no
    // preço mexe no custo, não numa margem.
    'jucer' => [
        'ativo' => (bool) env('RPA_JUCER_ATIVO', false),

        // Trava de ATO, no espírito da `RPA_TJMG_PERMITIR_PROTOCOLO`: sem ela nenhuma corrida
        // protocola pedido nem gera guia. Login e leitura seguem permitidos.
        'permitir_protocolo' => (bool) env('RPA_JUCER_PERMITIR_PROTOCOLO', false),

        'portal' => env('RPA_JUCER_PORTAL', 'https://www.empresafacil.ro.gov.br'),

        // hCaptcha do Login Único. O sitekey é do gov.br, não da JUCER — vale para qualquer
        // portal que autentique por lá.
        'govbr_sitekey' => env('RPA_GOVBR_HCAPTCHA_SITEKEY', '93b08d40-d46c-400a-ba07-6f91cda815b9'),

        // Emolumento MEDIDO na tabela oficial (UPF 2025). Fica aqui para a cotação não depender de
        // scraping a cada pedido; a tabela muda no máximo 1×/ano.
        'emolumentos' => [
            'medido_em' => '2026-08-29',
            'fonte' => 'https://rondonia.ro.gov.br/wp-content/uploads/2024/12/VALORES-UPF-2025-PARA-SITE.pdf',
            'certidao_simplificada' => 76.04,
            'inteiro_teor_empresario' => 13.69,
            'especifica_onus' => 97.58,
            'nada_consta' => 97.58,
        ],

        // Ato 604 no requerimento oficial da JUCER (o `.docx` publicado no site).
        'ato_certidao_simplificada' => '604',
    ],

    'canario' => [
        // O canário roda de graça (R$ 0: não loga, não protocola), por isso pode ser diário.
        'ativo' => (bool) env('RPA_CANARIO_ATIVO', true),
        // Janela mínima entre dois avisos do mesmo alvo, em minutos. Sem isso um portal fora do ar
        // por meio dia vira 12 e-mails idênticos e o operador aprende a filtrar o canal do alerta.
        'janela_aviso_minutos' => (int) env('RPA_CANARIO_JANELA_AVISO_MIN', 360),
    ],

    'onr' => [
        // Caminho alternativo do snapshot de cartórios (só testes; vazio = o arquivo versionado).
        'arquivo_cartorios' => env('RPA_ONR_ARQUIVO_CARTORIOS'),
        'ri_listagem_timeout' => (int) env('RPA_ONR_RI_LISTAGEM_TIMEOUT', 90),
        'ri_documento_timeout' => (int) env('RPA_ONR_RI_DOCUMENTO_TIMEOUT', 240),
        // Certidão própria (docs/provedores/onr/robos-matricula-certidao.md): a conferência lista o
        // pedido (`ri_listagem_timeout`, acima) e baixa até N anexos no MESMO job — job (600 s) >
        // listagem + N × `ri_certidao_documento_timeout` (90 + 3×150 = 540). O teto do documento é
        // próprio: o `ri_documento_timeout` de cima (240 s) é da VM.
        'ri_certidao_documento_timeout' => (int) env('RPA_ONR_RI_CERTIDAO_DOCUMENTO_TIMEOUT', 150),
        'ri_certidao_max_anexos' => (int) env('RPA_ONR_RI_CERTIDAO_MAX_ANEXOS', 3),
        // Teto da impressão do comprovante oficial. Menor que `rpa.timeout` de propósito:
        // a chamada acontece depois da espera de tela, e a soma das duas tem de caber na
        // vida do SSE do progresso (5 min).
        'comprovante_timeout' => (int) env('RPA_ONR_COMPROVANTE_TIMEOUT', 90),
        // Só as duas leituras de API, sem browser: teto curto de propósito — se elas
        // demorarem mais que isto, a origem está degradada e insistir só segura a tela.
        'leituras_timeout' => (int) env('RPA_ONR_LEITURAS_TIMEOUT', 30),
        // 🔴🔴 A TRAVA DE DINHEIRO. Enquanto `false`, NENHUM caminho de código consegue protocolar
        // um pedido pago no portal — o adapter recusa antes de clicar, e o container recusa de
        // novo do outro lado. Duas travas de propósito: uma só é uma linha de distância de um
        // acidente.
        //
        // Protocolar debita emolumento do NOSSO saldo pré-pago e **não tem estorno depois do ato**.
        // Ligar isto é decisão do Felipe, tomada uma vez por vez, e não configuração de ambiente:
        // ele pediu explicitamente para ser perguntado antes de qualquer gasto (2026-08-18).
        //
        // O que funciona com a trava LIGADA (ou seja, hoje): abrir sessão, orçar a pesquisa lendo o
        // preço que o portal mostra ANTES do envio, e todo o parser contra fixture. Ou seja: a F2
        // inteira se desenvolve sem gastar um centavo.
        'permitir_protocolo' => (bool) env('RPA_ONR_PERMITIR_PROTOCOLO', false),

        // Teto de segurança, em reais, por pedido. Mesmo com a trava acima liberada, um valor lido
        // acima disto para o fluxo em vez de protocolar: protege contra a página mudar de layout e
        // o parser ler o número errado.
        // 150 e não 50: o RJ custa R$ 122,39 de verdade (medido, tabela abaixo). Um teto abaixo do
        // preço real recusaria venda legítima, que é o outro jeito de errar.
        'teto_emolumento' => (float) env('RPA_ONR_TETO_EMOLUMENTO', 150.00),

        // Snapshot HISTÓRICO inicial de emolumentos, medido em 2026-08-18 na página pública de
        // taxas (`ConsultaTaxas`, serviço 6), custo R$ 0. Estas 10 UFs não são a cobertura atual:
        // o mapa canônico `cobertura_por_uf` abaixo alcança as 27 UFs (26 com preço vendável).
        //
        // 🔴 Isto NÃO é a fonte de verdade do que será cobrado — o portal é, e o valor sai lido da
        // tela antes de cada pedido. Serve para orçar na vitrine, dimensionar saldo e decidir preço
        // sem bater na origem a cada visita de tela.
        //
        // 🔴 A dispersão é o dado comercial: **16× entre SP (7,62) e RJ (122,39)**. Preço único
        // nacional é impossível — o concorrente de varejo (Cartório Fácil) cobra R$ 99,90 fixo, o
        // que fica ABAIXO do custo no RJ. Este snapshot inicial de 10 UFs soma R$ 352,25; não usar
        // o total como orçamento nacional.
        'emolumento_medido' => [
            'medido_em' => '2026-08-18',
            'valores' => [
                'SP' => 7.62,
                'ES' => 8.10,
                'DF' => 12.90,
                'RO' => 13.71,
                'MS' => 16.90,
                'SC' => 22.54,
                'PR' => 38.69,
                'MG' => 44.90,
                'RS' => 64.50,
                'RJ' => 122.39,
            ],
        ],

        // Finalidade DECLARADA ao cartório — a mesma da fonte que já vende matrícula, e pelo mesmo
        // motivo: 2 = investigação jurídica sobre o imóvel e sua titularidade.
        'finalidade_padrao' => (int) env('CONSULTAS_REGISTRADORES_FINALIDADE', 2),

        // API do PNB (app.onr.org.br). Medida paga em 2026-08-19 (smoke R$ 7,62). O contrato
        // completo está em docs/provedores/onr/onr-ridigital.md §2.5. Só protocola com login FORTE
        // (gov.br/certificado) — e-mail+senha lê mas não cria pedido.
        'api_base' => env('RPA_ONR_API_BASE', 'https://api2.onr.org.br'),

        // finalidade_id do PNB (≠ dos códigos InfoSimples 1/2/3). Declaração ao cartório:
        //   crédito/solvência · IMÓVEL/titularidade · ações judiciais. O vertical usa IMÓVEL.
        // 🔴 medido: o pedido do smoke saiu com finalidade "do imóvel". Confirmar os ids no
        // endpoint `pesquisa/motivos/plataforma/2` antes de cravar — não medido campo a campo.
        'finalidade_imovel_rotulo' => 'do imóvel',

        // Resultado é assíncrono-RÁPIDO: pago -> "Respondido" em ~40-60s (medido). Poll curto, não a
        // máquina de expediente das certidões. Teto generoso para a origem respirar.
        'poll_intervalo_segundos' => (int) env('RPA_ONR_POLL_INTERVALO', 15),
        'poll_teto_segundos' => (int) env('RPA_ONR_POLL_TETO', 180),

        // Quanto a TELA DE PROCESSAMENTO segura o cliente esperando o resultado sair. Decisão de
        // produto (Felipe, 2026-08-19): "se for emitida com até 3 minutos, mantenha o usuário na
        // tela; caso contrário siga o processo das consultas assíncronas, com a linha do tempo".
        //
        // 🔴 Dois tetos duros por cima deste: o SSE do progresso vive 5 min
        // (`ConsultaController::streamProgresso`) e o worker do motor fica PRESO durante toda a
        // espera. Subir isto sem mexer nos dois troca a tela de espera por uma tela que congela.
        'espera_tela_segundos' => (int) env('RPA_ONR_ESPERA_TELA', 180),
        // Falta de crédito NOSSO no ONR não recusa venda nem devolve na hora (Felipe, 10/12/2026): o
        // pedido pago espera até isto, o robô retoma a cada 15 min e o admin é avisado. Vencido, devolve.
        // 0 desliga a espera e volta à recusa antes do clique (`CaixaOnr`, decisão de 25/09/2026).
        'espera_caixa_horas' => (int) env('RPA_ONR_ESPERA_CAIXA_HORAS', 24),
        'espera_intervalo_segundos' => (int) env('RPA_ONR_ESPERA_INTERVALO', 3),

        // Quanto o Laravel espera o robô BAIXAR o resultado de um pedido já pago. Próprio, e maior
        // que `rpa.timeout`: o download pagina 100 linhas por vez e um CNPJ com muitos imóveis levou
        // 470–679 s (lote 889, 2026-10-08). Desistir antes não cancela nada no robô — o pedido
        // abandonado roda inteiro na fila serial. Só é chamado fora de request web (entrega tardia,
        // reconciliação), nunca da tela.
        'resultado_timeout' => (int) env('RPA_ONR_RESULTADO_TIMEOUT', 540),

        // Mesma pesquisa (usuário + documento + UF + alvo) dentro desta janela reaproveita o pedido
        // respondido em vez de pagar outro emolumento. Fora dela, consulta nova = pedido novo.
        'reuso_resultado_horas' => (int) env('RPA_ONR_REUSO_RESULTADO_HORAS', 24),

        // O `/onr/pnb/pagar` paga, espera a resposta (até 180 s no robô) e baixa o resultado. Com o
        // `rpa.timeout` comum (180 s) qualquer download virava "sem resposta". Teto: o job da fila
        // `rpa` morre aos 300 s (`ProcessarPesquisaPreviaRpaJob::$timeout`) — este valor tem de caber
        // nele com folga para o `criar`.
        'pagar_timeout' => (int) env('RPA_ONR_PAGAR_TIMEOUT', 240),

        // 🔴 Vazão (2026-10-08): o pagamento leva segundos, e o robô seguia até 3 min DENTRO da trava
        // da conta esperando a origem responder — ~20 pedidos/hora. Com `true`, o `pagar` volta logo
        // depois do débito e `AcompanharPesquisaPreviaJob` pergunta o status em chamadas curtas.
        // `false` volta ao modo antigo sem deploy (env + config:cache + queue:restart).
        'pagar_sem_esperar' => filter_var(env('RPA_ONR_PAGAR_SEM_ESPERAR', true), FILTER_VALIDATE_BOOL),

        // Até quando o acompanhamento curto pergunta pelo pedido pago. Depois disso a entrega tardia
        // (`rpa:pesquisa-previa-entregar`, a cada minuto, sobre o card em acompanhamento) assume.
        'acompanhar_janela_segundos' => (int) env('RPA_ONR_ACOMPANHAR_JANELA_S', 600),

        // Depois do estorno (`prazo_devolucao_minutos`) o pedido segue pago no ONR: se o resultado
        // chegar, é entregue sem custo — por esta janela, e com uma busca a cada N minutos (não a
        // cada minuto, que é o ritmo da entrega comum).
        'entrega_pos_devolucao_dias' => (int) env('RPA_ONR_ENTREGA_POS_DEVOLUCAO_DIAS', 7),
        'entrega_pos_devolucao_intervalo_minutos' => (int) env('RPA_ONR_ENTREGA_POS_DEVOLUCAO_INTERVALO', 30),

        // Prazo TÍPICO da varredura, em minutos de relógio (o portal responde de madrugada: não há
        // expediente a respeitar aqui). Alimenta a previsão do painel de acompanhamento quando a
        // espera de tela estoura. Medido em 2026-08-19: pago 01:42:37 → respondido no portal em
        // ~1min19s. Folga de 4x porque uma única medição não é uma distribuição.
        'prazo_resposta_minutos' => (int) env('RPA_ONR_PRAZO_RESPOSTA', 5),

        // Depois disto sem resposta, o cliente é ESTORNADO e o card vira "não entregue". O
        // emolumento já gasto no portal é prejuízo nosso — é o risco do modelo de intermediação, e
        // ficar com o dinheiro de quem não recebeu nada não é opção. Generoso de propósito: 60 min
        // é ~45x o tempo medido, então só vence pedido que realmente encalhou.
        'prazo_devolucao_minutos' => (int) env('RPA_ONR_PRAZO_DEVOLUCAO', 60),

        // Cobertura MEDIDA na origem em 2026-08-19 (`POST /onr/pnb/cobertura` no container do RPA,
        // que chama `GET /v1/pnb/pesquisa_previa/estados/servicos/2`). Cobertura se mede, não se
        // copia: a lista anterior tinha 10 UFs de texto de página; o PNB alcança as 27, com 3.567
        // cartórios e 85 indisponíveis no dia da medição.
        //
        // 🔴 `IDEstado` é UM estado por chamada: busca nacional = N chamadas = N COBRANÇAS. E o
        // preço NÃO é uniforme — varia 16x entre SP (R$ 7,62) e RJ (R$ 122,39). Orçar por UF antes
        // de disparar deixou de ser zelo e virou requisito de margem.
        //
        // MA veio com valor 0,00 na origem: tratar como DESCONHECIDO e reconferir antes de vender,
        // não como grátis.
        // Data da medição acima. Fica no config, junto do que ela data: a tela EXIBE a data, e
        // cobertura sem data é promessa sem lastro — o mesmo motivo do `medido_em` do snapshot
        // público (`CoberturaOnr`). Remedir = `RpaClient::cobertura()` e regravar as duas coisas.
        'cobertura_medida_em' => '2026-08-19',

        // 🔴 A margem NÃO mora mais aqui desde 2026-08-21 (era 1.6 = 60% flat). Virou percentual
        // POR TIER de assinatura — `SubscriptionPlan.capabilities.margem_onr_pct`, resolvido por
        // `App\Support\Consultas\MargemOnrResolver` e aplicado em `PesquisaPreviaBensFonte`. Preço
        // final continua sempre POR UF: o emolumento varia 16x entre SP e RJ.

        // 🔴 Janela da TRAVA ANTI-DUPLICATA (F3). Antes de protocolar, o serviço pergunta à listagem
        // do PNB se já existe pedido vivo para o mesmo documento nesta janela — a idempotência
        // local não salva quando a NOSSA linha some, e o segundo emolumento não estorna.
        //
        // 5 dias porque é o prazo em que o portal mantém um pedido "Aguardando pagamento" antes de
        // vencer: dentro dele, um pedido novo para o mesmo alvo é quase sempre repetição do mesmo
        // trabalho, não uma segunda diligência.
        'janela_duplicata_dias' => (int) env('RPA_ONR_JANELA_DUPLICATA_DIAS', 5),

        // Órfãos JÁ RECONHECIDOS — protocolos que a varredura da F3 acha na origem, sem linha
        // nossa, e sobre os quais a decisão humana já foi tomada.
        //
        // 🔴 Existe porque alerta que se repete é alerta que se aprende a ignorar. A varredura roda
        // todo dia às 06:40; sem esta lista, os mesmos pedidos disparariam e-mail e Telegram para
        // sempre, e no dia em que um órfão DE VERDADE aparecesse ele chegaria no meio do ruído que
        // ninguém abre mais.
        //
        // ⚠️ Silencia o AVISO, nunca a contagem: o comando continua listando estes pedidos, com o
        // motivo ao lado. Esconder da varredura seria apagar dinheiro do relatório.
        //
        // ✅ 2026-08-30 (Felipe): os quatro abaixo são dos smokes de 19–20/08 no CPF 44227304873,
        // baixados como custo de desenvolvimento. Não reprotocolar nenhum.
        'orfaos_reconhecidos' => [
            'PB260800065476' => 'Smoke de 20/08: custo de desenvolvimento (2026-08-30)',
            'PB260800065387' => 'Smoke de 19/08: custo de desenvolvimento (2026-08-30)',
            'PB260800065245' => 'Smoke de 19/08, cancelado na origem e cobrado, custo de desenvolvimento (2026-08-30)',
            'PB260800060888' => 'Smoke de 19/08: custo de desenvolvimento (2026-08-30)',
        ],

        // Conta do ONR que protocola. A fila serial é chaveada por ela, então somar contas vira
        // paralelismo real sem tocar em código.
        //
        // 🔴 **São DUAS contas desde 2026-09-12, e este rótulo é o que as separa em três lugares:**
        // a reserva de saldo (`SaldoOnr::reservado`), a chave de cache do saldo lido
        // (`SaldoOnr::chaveCache`) e o jar de sessão do container (`RPA_ONR_CONTA` + `RPA_ONR_MODO`
        // em `docker-compose.yml`). Os três têm de dizer a MESMA palavra: divergiram, e a reserva
        // de uma conta passa a proteger o saldo da outra.
        //
        // | Valor | Conta | Entra por | Estado |
        // |---|---|---|---|
        // | `principal` (default) | pessoal, de terceiro | e-mail + senha | é quem tem SALDO |
        // | `pj-a1` | PJ da OficialData | certificado e-CNPJ (mTLS) | criada e autenticada, R$ 0 |
        //
        // A virada NÃO é só este valor: vai junto com `RPA_ONR_MODO=certificado`,
        // `CONSULTAS_REGISTRADORES_TIPO_LOGIN=corporativo` e o certificado em
        // `CONSULTAS_REGISTRADORES_CERT_CAMINHO`. Ordem e checklist:
        // docs/provedores/onr/onr-ridigital.md §2.6. Virar antes de depositar na PJ manda todo
        // pedido para a fila de crédito — o saldo lá é R$ 0.
        'conta' => env('RPA_ONR_CONTA', 'principal'),

        // Nó próprio do ONR (`rpa-onr` no compose). Vazio = as rotas `/onr/*` seguem no `rpa-1`.
        // 🔴 `conta` acima tem de ser a MESMA palavra do `RPA_ONR_CONTA` do nó que atende: ela nomeia
        // a reserva de saldo e o jar de sessão.
        'base_url' => env('RPA_ONR_BASE_URL', ''),

        'cobertura_por_uf' => [
            'AC' => ['cartorios' => 22, 'indisponiveis' => 0, 'valor' => 25.25],
            'AL' => ['cartorios' => 9, 'indisponiveis' => 8, 'valor' => 43.56],
            'AM' => ['cartorios' => 68, 'indisponiveis' => 0, 'valor' => 49.48],
            'AP' => ['cartorios' => 17, 'indisponiveis' => 1, 'valor' => 36.60],
            'BA' => ['cartorios' => 286, 'indisponiveis' => 15, 'valor' => 39.58],
            'CE' => ['cartorios' => 199, 'indisponiveis' => 6, 'valor' => 30.99],
            'DF' => ['cartorios' => 9, 'indisponiveis' => 0, 'valor' => 12.90],
            'ES' => ['cartorios' => 75, 'indisponiveis' => 0, 'valor' => 8.10],
            'GO' => ['cartorios' => 251, 'indisponiveis' => 1, 'valor' => 38.44],
            'MA' => ['cartorios' => 212, 'indisponiveis' => 0, 'valor' => 0.00],
            'MG' => ['cartorios' => 331, 'indisponiveis' => 10, 'valor' => 44.90],
            'MS' => ['cartorios' => 58, 'indisponiveis' => 0, 'valor' => 16.90],
            'MT' => ['cartorios' => 80, 'indisponiveis' => 0, 'valor' => 24.98],
            'PA' => ['cartorios' => 112, 'indisponiveis' => 0, 'valor' => 33.05],
            'PB' => ['cartorios' => 79, 'indisponiveis' => 1, 'valor' => 74.43],
            'PE' => ['cartorios' => 185, 'indisponiveis' => 6, 'valor' => 39.05],
            'PI' => ['cartorios' => 142, 'indisponiveis' => 3, 'valor' => 16.01],
            'PR' => ['cartorios' => 195, 'indisponiveis' => 2, 'valor' => 38.69],
            'RJ' => ['cartorios' => 167, 'indisponiveis' => 0, 'valor' => 122.39],
            'RN' => ['cartorios' => 169, 'indisponiveis' => 21, 'valor' => 15.73],
            'RO' => ['cartorios' => 28, 'indisponiveis' => 0, 'valor' => 13.71],
            'RR' => ['cartorios' => 8, 'indisponiveis' => 0, 'valor' => 8.96],
            'RS' => ['cartorios' => 236, 'indisponiveis' => 0, 'valor' => 64.50],
            'SC' => ['cartorios' => 132, 'indisponiveis' => 3, 'valor' => 22.54],
            'SE' => ['cartorios' => 43, 'indisponiveis' => 1, 'valor' => 24.43],
            'SP' => ['cartorios' => 320, 'indisponiveis' => 6, 'valor' => 7.62],
            'TO' => ['cartorios' => 134, 'indisponiveis' => 1, 'valor' => 27.34],
        ],

        // Derivada, para quem só quer saber "atende?". Mantida como lista para não quebrar chamador.
        'ufs_com_cobertura' => ['AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB', 'PE', 'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO'],

        // A Pesquisa Prévia só alcança registro a partir de 1º/01/1976; antes disso é "transcrição"
        // e fica fora da busca. É limite da origem, e a tela tem de declarar.
        'registro_minimo' => '1976-01-01',
    ],

    /**
     * Certidão judicial cível/criminal do TJMG, pelo sistema RUPE.
     *
     * Alvo 2 do RPA e o PRIMEIRO que não é o ONR. Desenho, contrato medido e as citações da
     * cartilha da Corregedoria: `docs/verticais/advocacia/certidao-tjmg-rupe.md`.
     *
     * Diferenças que importam em relação ao ONR: a origem é GRATUITA (não há emolumento), o
     * resultado leva 2 dias úteis com análise humana, e o pedido é ASSINADO por uma pessoa
     * (decisão de produto de 2026-08-27: a OficialData assina, com teto e trilha).
     */
    'tjmg' => [
        // 🔴🔴 A TRAVA. Não é dinheiro — é ATO: protocolar cria uma solicitação real num tribunal,
        // em nome de uma pessoa nossa, e põe um servidor público a trabalhar. Não tem desfazer.
        // Espelhada no container (`RPA_TJMG_PERMITIR_PROTOCOLO`), duas travas pelo mesmo motivo do
        // ONR: uma só fica a uma linha de distância de um acidente.
        'permitir_protocolo' => (bool) env('RPA_TJMG_PERMITIR_PROTOCOLO', false),

        // Teto de solicitações por dia. Serviço público gratuito com trabalho humano atrás merece
        // freio nosso, não só o freio deles. Parte da decisão do §7 do SDD.
        'teto_diario' => (int) env('RPA_TJMG_TETO_DIARIO', 20),

        /**
         * reCAPTCHA v3 da origem. ⚠️ ESPELHO: a autoridade é `docker/rpa/seletores.json`
         * (`alvos.tjmg.captcha`), que o container carrega. Vive aqui também porque quem RESOLVE o
         * token é o Laravel — o container recebe pronto, para não existir um segundo CapSolver em
         * Node. Mudou lá, mude aqui.
         *
         * 🔴 `acao` é assinada dentro do token: valor diferente do que a origem espera é recusado
         * parecendo "token inválido". Medida em 2026-08-27, igual nas quatro telas.
         */
        'captcha' => [
            'sitekey' => env('RPA_TJMG_RECAPTCHA_SITEKEY', '6LeQY7AUAAAAAEfngXYog4Pmim0eNDxc8kvhHfQy'),
            'acao' => env('RPA_TJMG_RECAPTCHA_ACAO', 'submit'),
            'pagina_criar' => 'https://rupe.tjmg.jus.br/rupe/justica/publico/certidoes/criarSolicitacaoCertidao.rupe?solicitacaoPublica=true',
            'pagina_andamento' => 'https://rupe.tjmg.jus.br/rupe/justica/publico/certidoes/consultarAndamentoSolicitacaoCertidao.rupe?solicitacaoPublica=true',
        ],

        // Prazo que a TELA promete antes da compra. 🔴 São 2 DIAS ÚTEIS, não 48 horas: é o que a
        // cartilha manda o sistema calcular, e o servidor ainda pode prorrogar. Pedido de sexta
        // vence na terça — prometer "48h" seria mentir em dia de semana.
        'prazo_dias_uteis' => (int) env('RPA_TJMG_PRAZO_DIAS_UTEIS', 2),

        // Depois disto sem liberação, o pedido vira "não entregue" e o cliente é ESTORNADO.
        // Generoso porque a análise é humana e a fila do tribunal não é nossa para administrar.
        'prazo_devolucao_dias' => (int) env('RPA_TJMG_PRAZO_DEVOLUCAO_DIAS', 10),

        // 🔴 O PDF é apagado NA ORIGEM depois de 3 meses (aviso do próprio sistema, na cartilha).
        // Fica registrado aqui porque muda uma regra: arquivar na entrega é obrigatório, e passados
        // 3 meses não existe mais de onde rebaixar de novo.
        'documento_expira_dias' => 90,
    ],

    /**
     * CNDT — Certidão Negativa de Débitos Trabalhistas, direto de `cndt-certidao.tst.jus.br` (TST).
     *
     * SDD, contrato medido e plano de fases: docs/provedores/tst/cndt-tst.md.
     *
     * A origem é GRATUITA — não há emolumento. A trava é de ATO (dirigir robô num sistema de
     * tribunal + o gasto de OCR nosso), no espírito da `rpa.tjmg.permitir_protocolo`. O captcha é
     * PRÓPRIO (texto-em-imagem) e é resolvido no LARAVEL por OCR — o container serve a imagem e
     * recebe a resposta.
     *
     * 🔴 EGRESS MEDIDO em 2026-09-01: o container `oficialdata-rpa` alcança a origem DIRETO (HTTP
     * 200, GET /api ok) do IP alemão. Proxy BR não é requisito da CNDT.
     *
     * Estado: F1 (fundação) — rotas do container, seletores, canário. `rpa_cndt` como provider
     * ainda NÃO existe; `cndt` segue servida pela InfoSimples (troca staged por
     * `config('consultas.cndt_provider')`, F3).
     */
    'cndt' => [
        'ativo' => (bool) env('RPA_CNDT_ATIVO', false),

        // 🔴 Saída residencial para falar com o TST. Medido no corte da VPS (2026-09-06): do
        // datacenter de São Paulo a origem dá 5/5 timeouts e os outros hosts do TST devolvem `403`;
        // do IP alemão respondia `200`; pelo proxy, `200` em 2,3 s. O bloqueio é do IP de saída e
        // pode mudar nos dois sentidos sem aviso — por isso é env, e não código: religar a fonte
        // (ou parar de pagar banda quando o bloqueio cair) não exige deploy.
        'via_proxy_residencial' => (bool) env('RPA_CNDT_VIA_PROXY_RESIDENCIAL', false),

        // Voltas do TRANSPORTE no passo do desafio, trocando de nó residencial a cada uma. Não
        // confundir com `tentativas_captcha`, que é de OCR. Nó ruim existe (o PJe mediu ~1 em 3
        // devolvendo `504` do próprio proxy) e sem esta volta ele virava `ORIGEM_INALCANCAVEL`,
        // abrindo o disjuntor e tirando a fonte do catálogo por 10 min. Grátis: o desafio é `GET`
        // idempotente. A EMISSÃO não repete — POST que pode ter emitido não se repete às cegas.
        'tentativas_transporte' => (int) env('RPA_CNDT_TENTATIVAS_TRANSPORTE', 3),

        // 🔴🔴 TRAVA DE ATO. Espelhada no container (`RPA_CNDT_PERMITIR_EMISSAO`). Enquanto `false`,
        // nenhum caminho emite — `abrirDesafio` monta a tela e o parser se desenvolve sem emitir.
        // Ligar é decisão do Felipe, uma vez por vez.
        'permitir_emissao' => (bool) env('RPA_CNDT_PERMITIR_EMISSAO', false),

        // Tentativas de OCR antes de desistir (cada falha pega um desafio novo). Captcha não
        // resolvido é falha NOSSA → `retry`, nunca cobra, nunca vira veredito sobre o alvo.
        //
        // 🔴 O captcha do TST é o de imagem estilo PJe: 6 chars alfanuméricos, fonte fina cinza-clara
        // com círculos de ruído. Medido no smoke de 2026-09-01: o OCR genérico do CapSolver
        // (`ImageToTextTask`) acerta ~25% na 1ª — bem abaixo dos ~70% que a spec pede. Por isso o
        // provider de OCR é configurável: `capsolver` (barato, ~US$ 0,001) ou `2captcha` (humano,
        // ~R$ 0,015, melhor nesse tipo de captcha clássico).
        'tentativas_captcha' => (int) env('RPA_CNDT_TENTATIVAS_CAPTCHA', 4),
        'ocr_provider' => env('RPA_CNDT_OCR_PROVIDER', 'capsolver'),
        // Custo de UM solve de OCR, por provider — o que a emissão custa do nosso caixa é isto vezes
        // os desafios gastos. Vai para `provedor_custos`; até 2026-09-30 ia o preço de venda
        // `consultas.fontes.cndt` (R$ 0,40) no lugar, e a trilha do admin mostrava margem falsa.
        'custo_ocr' => [
            '2captcha' => (float) env('RPA_CNDT_CUSTO_OCR_2CAPTCHA', 0.015),
            'capsolver' => (float) env('RPA_CNDT_CUSTO_OCR_CAPSOLVER', 0.005),
        ],

        // A CNDT vale 180 dias (Lei 12.440/2011). Usado só como fallback quando o PDF não traz a
        // data de validade explícita.
        'validade_dias' => (int) env('RPA_CNDT_VALIDADE_DIAS', 180),

        // 🔴 Disjuntor PRÓPRIO da fonte (App\Services\Rpa\CndtDisponibilidade), separado do do ONR.
        // Quando o TST/2Captcha degrada, a fonte sai do catálogo (pronta()=false) — SEM fallback
        // automático para a revenda InfoSimples (custa ~16× e fatura em falha; virar é decisão
        // humana). Layout JSF quebrado abre na 1ª; instabilidade transitória, em N seguidas.
        'falhas_para_abrir' => (int) env('RPA_CNDT_FALHAS_PARA_ABRIR', 3),
        // Janela curta: a próxima consulta ou o canário reprova/reaprova. Não é manutenção do ONR
        // (dezenas de minutos) — é "deixa a poeira baixar".
        'janela_reabrir_min' => (int) env('RPA_CNDT_JANELA_REABRIR_MIN', 10),

        // 🔴 Contrato de API (playbook §9.5 · contrato-fonte-comercial.md). Publicados no
        // `manifesto()` e em `EspecificacaoCndt::limites()`. Latências vêm do smoke; o p95 fica
        // `null` (env vazio) até o 1º lote real de produção — aí é só setar `RPA_CNDT_LATENCIA_P95_S`,
        // sem deploy. `teto_hora` é a vazão da lane (concorrencia=2, ~13 s/emissão), declarada
        // conservadora: recycle, variância de OCR e a degradação para serial sob pressão de RSS
        // comem folga. `timeout_maximo_s` é o pior caso: tentativas_captcha × (desafio+OCR+emissão).
        'latencia_p50_s' => (int) env('RPA_CNDT_LATENCIA_P50_S', 13),
        'latencia_p95_s' => filter_var(env('RPA_CNDT_LATENCIA_P95_S'), FILTER_VALIDATE_INT, ['options' => ['default' => null]]),
        'teto_hora' => (int) env('RPA_CNDT_TETO_HORA', 300),
        'timeout_maximo_s' => (int) env('RPA_CNDT_TIMEOUT_MAXIMO_S', 90),
    ],

    // MPSP — certidões cível e criminal (Atendimento ao Cidadão), sem login.
    'jucesp' => [
        // Login por certificado + busca avançada + (às vezes) um captcha de imagem. O padrão de
        // 180 s cobre com folga; fica explícito para poder encurtar sem mexer no resto do RPA.
        'timeout' => (int) env('RPA_JUCESP_TIMEOUT', 180),

        // Quantas vezes tentar o código da imagem antes de desistir. O OCR erra às vezes, e cada
        // recusa devolve um desafio NOVO — repetir é o caminho normal, não teimosia. Baixo de
        // propósito: cada rodada é uma busca a mais na conta, e é a cadência que faz a origem
        // passar a pedir captcha em toda consulta.
        'tentativas_captcha' => (int) env('RPA_JUCESP_TENTATIVAS_CAPTCHA', 3),

        // Espera entre ler o código e responder. Resposta instantânea é recusada mesmo certa: 0 de 8
        // aceitos a ~0,25 s, 4 de 5 a 15 s (2026-09-24). A sessão do robô vive 3 min, então com 3
        // tentativas de ~60 s cada (esta espera + 45 s de postback) ainda sobra folga.
        'espera_captcha_segundos' => (int) env('RPA_JUCESP_ESPERA_CAPTCHA', 15),
    ],

    // Certidão de IPTU de SP (formulário anônimo do DUC), medida em 27/11/2026 com emissão real.
    // Dois captchas de imagem por emissão, os dois no 2Captcha: o do formulário (4 caracteres) e o
    // desafio da F5 (6), que aparece para qualquer visitante. ~45 s ponta a ponta. A F5 da Prodam
    // pune insistência (Ruling M do DUC): teto por tipo de captcha e teto por hora, sem laço.
    // Contrato: docs/provedores/prefeituras/sp-certidao-imovel.md.
    'sp_iptu' => [
        // Nó PRÓPRIO (`rpa-sp-iptu` no compose, imagem delta `docker/rpa/Dockerfile.sp-iptu`). Vazio =
        // cai no `base_url` normal, que NÃO tem a rota: indisponível sem cobrar.
        'base_url' => env('RPA_SP_IPTU_BASE_URL', 'http://rpa-sp-iptu:3000'),
        // Pior caso de UMA chamada ao robô: 45 s de postback + 25 s esperando desfecho, mais a fila
        // serial do contêiner. O robô descarta o pedido que passar do prazo (timeout − 5 s).
        'timeout' => (int) env('RPA_SP_IPTU_TIMEOUT', 150),
        'tentativas_form' => (int) env('RPA_SP_IPTU_TENTATIVAS_FORM', 3),
        'tentativas_f5' => (int) env('RPA_SP_IPTU_TENTATIVAS_F5', 3),
        'max_por_hora' => (int) env('RPA_SP_IPTU_MAX_POR_HORA', 20),
        // Prazo da emissão inteira (até 7 chamadas ao robô), abaixo do `--timeout=600` do worker.
        'prazo_total' => (int) env('RPA_SP_IPTU_PRAZO_TOTAL', 420),
        // Uma emissão de SP por vez em toda a aplicação (o robô só tem uma vaga): quanto um job
        // espera a vez antes de devolver `retry`. Espera + prazo total ficam abaixo dos 600 s.
        'espera_vez' => (int) env('RPA_SP_IPTU_ESPERA_VEZ', 120),
    ],

    /**
     * DUC — Prefeitura de SP, bloco imobiliário. Contrato e decisões:
     * docs/superpowers/specs/2026-09-14-duc-imobiliario-design.md
     *
     * Sessão por CERTIFICADO no gov.br (e-CNPJ da F D D, sem fallback — decisão D2). Fase 1 é
     * fundação de sessão + leitura; nenhuma rota do container emite documento.
     */
    'duc' => [
        // 🔴🔴 A TRAVA. Não é só dinheiro — é ATO: emitir gera documento com fé pública em nome da
        // F D D no município. E a TAXA é DESCONHECIDA: nenhuma tela mostrou cobrança, mas ninguém
        // emitiu ainda (handoff §3). Espelhada no container (`RPA_DUC_PERMITIR_EMISSAO`).
        'permitir_emissao' => (bool) env('RPA_DUC_PERMITIR_EMISSAO', false),
        'sessao_ttl_min' => (int) env('RPA_DUC_SESSAO_TTL_MIN', 120),
    ],

    'mpsp' => [
        // Três telas mais um desafio de borda que às vezes pede recarga. O padrão de 180 s cobre;
        // fica explícito para poder encurtar sem mexer no resto do RPA.
        'timeout' => (int) env('RPA_MPSP_TIMEOUT', 180),

        // reCAPTCHA v2 de CAIXINHA (`size=normal` no iframe do anchor, sem badge) — medido em
        // 2026-09-09. Quem resolve é a `RecaptchaV2Cascata` do Laravel, e o token vai pronto ao robô.
        'captcha' => [
            'sitekey' => env('RPA_MPSP_CAPTCHA_SITEKEY', '6LcvVqcUAAAAAPEDFST6zv6VZGc1-8eHBWDniWx8'),
            'pagina' => env(
                'RPA_MPSP_CAPTCHA_PAGINA',
                'https://sis.mpsp.mp.br/atendimentocidadao/Ouvidoria/Manifestacao/Certidao?tipoCertidaoManifestacaoOuvidoria=Civil',
            ),
        ],
    ],

    'cjf' => [
        // Certidão Unificada da Justiça Federal. Até DOIS pedidos por execução (o cheio e, se o PDF
        // vier sem alguma região, um só das que faltaram), cada um esperando no máximo 28 s o SSE
        // que o gateway deles corta aos 30 s. Medido em 2026-09-27: 17–61 s de ponta a ponta.
        'timeout' => (int) env('RPA_CJF_TIMEOUT', 120),

        // Nó próprio (`rpa-cjf` no compose) enquanto o `rpa` não for reconstruído com a rota:
        // recriá-lo derruba o login humano gov.br. Vazio = cai no `base_url` normal.
        'base_url' => env('RPA_CJF_BASE_URL', 'http://rpa-cjf:3000'),
    ],

    'crf_fgts' => [
        // CRF FGTS direto na CAIXA. Um Chrome por consulta, saindo pelo proxy ISP do nó (a CAIXA
        // recusa IP de datacenter no Azion). Medido em 2026-09-28: 10–18 s de ponta a ponta.
        'timeout' => (int) env('RPA_CRF_FGTS_TIMEOUT', 90),

        // Nó próprio (`rpa-crf` no compose) — mesmo motivo do CJF: recriar o `rpa` derruba o
        // login humano gov.br. Vazio = cai no `base_url` normal.
        'base_url' => env('RPA_CRF_FGTS_BASE_URL', 'http://rpa-crf:3000'),
    ],

    'cadastro_pf' => [
        // Situação cadastral de CPF direto na Receita. One-shot: um Chrome honesto por consulta,
        // hCaptcha resolvido na própria aba (2Captcha só classifica os ladrilhos). Sem fallback pago.
        // 180s (não 120): uma rodada de grade já leva ~90-120s (ler + classificar + responder), e o
        // timeout do HTTP cortaria o nó no meio de um captcha de 2 rodadas → 'retry' eterno. Ajustar
        // pelo que o smoke medir.
        'timeout' => (int) env('RPA_CADASTRO_PF_TIMEOUT', 180),

        // Nó próprio (`rpa-cadastro-pf` no compose) — mesmo motivo do CJF/CRF. Vazio (default) = cai
        // no `base_url` normal, que não tem a rota → indisponível sem cobrar até o nó subir.
        'base_url' => env('RPA_CADASTRO_PF_BASE_URL', ''),
    ],

    'mpf' => [
        // Certidão Negativa do MPF. Um Chrome honesto por pedido, só para ganhar o token do
        // Turnstile; emitir + baixar o PDF são HTTP. Medido em 2026-09-28: ~8,5 s de ponta a ponta.
        'timeout' => (int) env('RPA_MPF_TIMEOUT', 90),

        // Mora no nó do CJF (`rpa-cjf`, imagem delta com `src/mpf/`) — não precisa de nó próprio:
        // não usa proxy nem sessão. Vazio = cai no `base_url` normal.
        'base_url' => env('RPA_MPF_BASE_URL', 'http://rpa-cjf:3000'),
    ],

    // AP: atendente estadual implantado; vazio nunca envia a rota ao nó genérico.
    'sefaz_ap' => [
        'base_url' => env('RPA_SEFAZ_AP_BASE_URL', ''),
        'timeout' => (int) env('RPA_SEFAZ_AP_TIMEOUT', 120),
    ],

    // SP: perfil exclusivo, serviço implantado e gate comercial fechado.
    'sefaz_sp' => [
        'base_url' => env('RPA_SEFAZ_SP_BASE_URL', ''),
        'timeout' => (int) env('RPA_SEFAZ_SP_TIMEOUT', 150),
    ],

    // PE: Certidão de Regularidade Fiscal no atendente dedicado.
    'sefaz_pe' => [
        'base_url' => env('RPA_SEFAZ_PE_BASE_URL', ''),
        'timeout' => (int) env('RPA_SEFAZ_PE_TIMEOUT', 540),
    ],

    // AL: manutenção e entrega de original medido; URL vazia não usa outro nó.
    'sefaz_al' => [
        'base_url' => env('RPA_SEFAZ_AL_BASE_URL', ''),
        // Até 3 sessões de captcha por pedido (~90 s cada, a última começa até 150 s): 280 s cobre.
        'timeout' => (int) env('RPA_SEFAZ_AL_TIMEOUT', 280),
    ],
    // SC: emissão pelo job assistida; autonomia do captcha ainda pendente.
    'sefaz_sc' => [
        'base_url' => env('RPA_SEFAZ_SC_BASE_URL', ''),
        'timeout' => (int) env('RPA_SEFAZ_SC_TIMEOUT', 150),
    ],
    // RR: job nominal comprovado; piloto administrativo exige runtime próprio configurado.
    // Não reaproveita a autorização 2Captcha consumida nem abre o gate público.
    'sefaz_rr' => [
        'base_url' => env('RPA_SEFAZ_RR_BASE_URL', ''),
        'timeout' => (int) env('RPA_SEFAZ_RR_TIMEOUT', 150),
        'piloto_admin' => (bool) env('RPA_SEFAZ_RR_PILOTO_ADMIN', false),
        'piloto_ocr' => env('RPA_SEFAZ_RR_PILOTO_OCR', ''),
    ],
    // SE: nó fiscal isolado; URL vazia e gate público fechado até homologação.
    'sefaz_se' => [
        'base_url' => env('RPA_SEFAZ_SE_BASE_URL', ''),
        'timeout' => (int) env('RPA_SEFAZ_SE_TIMEOUT', 180),
    ],

    // CE: somente manutenção; original HTML e impressão derivada, nenhum fallback.
    // TO (10/12/2026): robô próprio no nó CJF. O token do reCAPTCHA leva até ~1 min; teto de 300 s.
    'sefaz_to' => [
        'base_url' => env('RPA_SEFAZ_TO_BASE_URL', ''),
        'timeout' => (int) env('RPA_SEFAZ_TO_TIMEOUT', 300),
    ],

    // PI: nó isolado, com até três reCAPTCHAs e duas consultas ao filtro.
    'sefaz_pi' => [
        'base_url' => env('RPA_SEFAZ_PI_BASE_URL', ''),
        'timeout' => (int) env('RPA_SEFAZ_PI_TIMEOUT', 480),
    ],

    // MT: URL vazia mantém o provider HTTP.
    'sefaz_mt' => [
        'base_url' => env('RPA_SEFAZ_MT_BASE_URL', ''),
        'timeout' => (int) env('RPA_SEFAZ_MT_TIMEOUT', 210),
    ],

    // RO (09/12/2026): robô próprio no nó CJF.
    'sefaz_ro' => [
        'base_url' => env('RPA_SEFAZ_RO_BASE_URL', ''),
        'timeout' => (int) env('RPA_SEFAZ_RO_TIMEOUT', 150),
    ],

    'sefaz_ce' => [
        'base_url' => env('RPA_SEFAZ_CE_BASE_URL', ''),
        'timeout' => (int) env('RPA_SEFAZ_CE_TIMEOUT', 150),
    ],

    // AM: serviço isolado; HTML original e impressão PDF, sem nó genérico ou solver pago.
    'sefaz_am' => [
        'base_url' => env('RPA_SEFAZ_AM_BASE_URL', ''),
        'timeout' => (int) env('RPA_SEFAZ_AM_TIMEOUT', 150),
    ],

    // DF: serviço isolado no nó CJF; vazio não envia ao nó genérico.
    'sefaz_df' => [
        'base_url' => env('RPA_SEFAZ_DF_BASE_URL', ''),
        // 20 s nativos + até 60 s do Turnstile pago + emissão.
        'timeout' => (int) env('RPA_SEFAZ_DF_TIMEOUT', 200),
    ],

    // PB: atendente exclusivo 3019; URL explícita, sem cair no nó genérico ou nos perfis humanos.
    'sefaz_pb' => [
        'base_url' => env('RPA_SEFAZ_PB_BASE_URL', ''),
        'timeout' => (int) env('RPA_SEFAZ_PB_TIMEOUT', 120),
    ],

    'ceat' => [
        // CEAT "física" pelo navegador (TRT5, 7, 11, 18) — `POST /ceat/emitir`. Medido em
        // 2026-09-29: TRT7 3–19 s; TRT18 27–55 s (dois graus); TRT11 50–95 s; TRT5 130–150 s (AWS
        // WAF com voucher), e a volta que morre no desafio repete com outro IP — daí o teto alto.
        'timeout' => (int) env('RPA_CEAT_TIMEOUT', 600),

        // Nó PRÓPRIO (`rpa-ceat` no compose): proxy residencial + 2Captcha por env, uma fila por
        // TRT. Vazio = cai no `base_url` normal (que NÃO tem a rota).
        'base_url' => env('RPA_CEAT_BASE_URL', 'http://rpa-ceat:3000'),
    ],

    'trf3' => [
        // Certidão da Justiça Federal da 3ª Região (SP/MS). Chrome honesto pelo Akamai + Turnstile,
        // e a página da certidão impressa em PDF. Medido em 2026-09-28: 11–24 s de ponta a ponta.
        'timeout' => (int) env('RPA_TRF3_TIMEOUT', 150),

        // Mora no nó do CJF (`rpa-cjf`, imagem delta com `src/trf3/`). Vazio = `base_url` normal.
        'base_url' => env('RPA_TRF3_BASE_URL', 'http://rpa-cjf:3000'),
    ],

    'trf6' => [
        // Certidão da Justiça Federal da 6ª Região (MG), lado PJe (reCAPTCHA v3 no navegador) + a
        // junção com o PDF do eproc que o Laravel emite. Medido em 2026-09-28: 6–10 s o PJe.
        'timeout' => (int) env('RPA_TRF6_TIMEOUT', 120),

        // Mora no nó do CJF (`rpa-cjf`, imagem delta com `src/trf6/`). Vazio = `base_url` normal.
        'base_url' => env('RPA_TRF6_BASE_URL', 'http://rpa-cjf:3000'),
    ],

    // Nó que atende um pedido por vez e recusa o segundo com `*_OCUPADO` ANTES de agir: o `RpaClient`
    // espera a vez e repete (`RpaClient::CODIGOS_OCUPADO`), em vez de devolver erro ao cliente
    // (07/12/2026). A espera soma ao timeout da chamada: 90 s + 180 s do TJES cabe nos 300 s do worker.
    'ocupado' => [
        'espera_maxima_segundos' => (int) env('RPA_OCUPADO_ESPERA_MAXIMA_SEGUNDOS', 90),
        'intervalo_ms' => (int) env('RPA_OCUPADO_INTERVALO_MS', 3000),
    ],

    'tjes' => [
        // Certidão Negativa de Nada Consta do TJES — `POST /tjes/certidao`. Gratuita e SEM captcha;
        // o custo é banda do proxy residencial. Medido em 2026-11-05: 1ª instância 40–45 s (a
        // primeira emissão da janela paga o aquecimento do portal), 2ª instância ~12 s.
        'timeout' => (int) env('RPA_TJES_TIMEOUT', 180),

        // Token do AWS WAF (`POST /aws-waf/token`, TRT12): um Chrome abrindo UMA página, ~10 s
        // medidos em 13/11/2026. O teto cobre a fila de um Chrome por vez no nó.
        'timeout_waf' => (int) env('RPA_TJES_TIMEOUT_WAF', 90),

        // Nó PRÓPRIO (`rpa-tjes` no compose), porque o ES só abre com Chrome honesto MAIS saída
        // residencial e o `rpa-1` não pode ganhar env nova sem recreate (Chromes gov.br).
        // Vazio = cai no `base_url` normal, que NÃO tem a rota — indisponível sem cobrar.
        'base_url' => env('RPA_TJES_BASE_URL', 'http://rpa-tjes:3000'),
    ],

    'tjpa_processos' => [
        // Consulta processual pública do TJPA pelo nó dedicado `rpa-tjpa`: Chrome honesto + saída
        // residencial ROTATIVA (o F5 Shape clampa o IP, ~1/3 passa no 1º hit; o nó faz retry de IP
        // até um 200). Timeout largo porque uma busca pode gastar várias passagens de Chrome.
        // Vazio = cai no `base_url` normal, que NÃO tem a rota — indisponível sem cobrar.
        'base_url' => env('RPA_TJPA_PROCESSOS_BASE_URL', 'http://rpa-tjpa:3000'),
        'timeout' => (int) env('RPA_TJPA_PROCESSOS_TIMEOUT', 300),
    ],
];
