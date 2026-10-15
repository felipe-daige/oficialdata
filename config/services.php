<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'receitaws' => [
        'url' => env('RECEITAWS_API_URL', 'https://www.receitaws.com.br/v1'),
    ],

    'viacep' => [
        'url' => env('VIACEP_API_URL', 'https://viacep.com.br/ws'),
    ],

    'evolution' => [
        // Rede interna do compose (`traefik-public`, compartilhada com o app) — mais rápido que
        // o domínio público e não depende do Traefik pra chamada servidor-servidor.
        'base_url' => env('EVOLUTION_API_URL', 'http://evolution-api:8080'),
        'api_key' => env('EVOLUTION_API_KEY'),
        'instance' => env('EVOLUTION_INSTANCE'),
        // Token opaco no path do webhook (`/api/whatsapp/webhook/{secret}`) — a Evolution não
        // assina o corpo como o Mercado Pago assina.
        'webhook_secret' => env('EVOLUTION_WEBHOOK_SECRET'),
        // Aviso de entrega assíncrona (certidão pronta) também pelo WhatsApp, além do e-mail.
        // Default amarrado ao ambiente: o container de teste monta o `.env` de PROD, e sem isto
        // uma notificação síncrona na suíte mandaria mensagem real. Desliga sem deploy pela env.
        'avisos_ativo' => (bool) env('WHATSAPP_AVISOS_ATIVO', env('APP_ENV') === 'production'),
        // Onde a Evolution NOS encontra. Endereço interno da rede `traefik-public`, não o domínio
        // público: o host tem `127.0.0.1 oficialdata.com.br` no `/etc/hosts` e o DNS do Docker
        // repassa, então de dentro do contêiner dela o domínio vira o loopback DELA e toda
        // entrega morre em `ECONNREFUSED :443`. Ver `configurarWebhook()`.
        'webhook_base_url' => env('EVOLUTION_WEBHOOK_BASE_URL', 'http://oficialdata-app-1'),
        // Quem está com o APARELHO. Baileys convive com o app oficial: resposta dada pelo celular
        // chega no webhook como `fromMe=true` sem passar pelo painel, e a conversa ficaria "sem
        // dono" mesmo tendo sido atendida. Vazio = ninguém é atribuído (comportamento anterior).
        'dono_telefone_email' => env('WHATSAPP_DONO_TELEFONE_EMAIL'),
    ],

    'mercadopago' => [
        // Conta própria (sem OAuth): Access Token + Public Key da OficialData (test → prod).
        'access_token' => env('MERCADO_PAGO_ACCESS_TOKEN'),
        'public_key' => env('MERCADO_PAGO_PUBLIC_KEY'),
        // Secret da assinatura do webhook (gerado no painel MP ao cadastrar a notificação).
        'webhook_secret' => env('MERCADO_PAGO_WEBHOOK_SECRET'),
        'base_url' => env('MERCADO_PAGO_BASE_URL', 'https://api.mercadopago.com'),
        // Teto de cobrança por transação do preapproval MP (BRL). Acima disso, o MP recusa
        // ("Cannot pay an amount greater than R$ 4000.00") → roteamos pra checkout assistido (WhatsApp).
        'preapproval_teto_centavos' => (int) env('MERCADO_PAGO_PREAPPROVAL_TETO_CENTAVOS', 400000),
        // Ofertas exclusivas: preapproval_plan próprio no MP (preço negociado) → conta + plano da
        // escada. O link (init_point) vai direto ao cliente e o webhook assina a conta ao autorizar,
        // seja qual for o e-mail pagador. Ver AtivarAssinaturaMercadoPago::vincularOfertaExclusiva.
        'ofertas_exclusivas' => [
            // Brasil Salomão (Fabiana, conta 37): Parceiro por R$ 699/mês, cotas próprias e custo — venda de 2026-10-09.
            'e448c1bea9104434bde15e34d464e3a1' => ['user_id' => 553, 'plano' => 'personalizado', 'oferta' => 'parceiro_brasil_salomao'],
        ],
        // Auto top-up por saldo baixo: cooldown entre cobranças (min) + teto diário de recompras.
        'auto_topup' => [
            // Chave de go-live: só expõe o opt-in e aceita o setup quando ligado (default off).
            // Ligar em prod APÓS aplicar o ALTER do schema e validar a tokenização MIT em sandbox.
            'habilitado' => filter_var(env('MERCADO_PAGO_AUTOTOPUP_HABILITADO', false), FILTER_VALIDATE_BOOL),
            'cooldown_minutos' => (int) env('MERCADO_PAGO_AUTOTOPUP_COOLDOWN_MIN', 5),
            'max_por_dia' => (int) env('MERCADO_PAGO_AUTOTOPUP_MAX_DIA', 3),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | CapSolver — resolução de captcha de portal público
    |--------------------------------------------------------------------------
    |
    | Usado SOMENTE por origem pública, gratuita e sem login, cujo formulário é protegido por
    | reCAPTCHA (hoje: certidão municipal do WebCidadão). Custo é NOSSO, por tentativa (~US$ 0,0008
    | no v2) — não entra no ledger do cliente. Sem chave, a fonte fica indisponível sem cobrar.
    |
    */
    // hCaptcha — o CapSolver DESCONTINUOU esse tipo (medido em 2026-08-29, inclusive contra o
    // sitekey de demonstração do próprio hCaptcha). Quem resolve hoje é o 2Captcha, e só ele; o
    // CapSolver segue como resolvedor de reCAPTCHA (TJMG, WebCidadão).
    'twocaptcha' => [
        'key' => env('TWOCAPTCHA_KEY'),
        'base_url' => env('TWOCAPTCHA_BASE_URL', 'https://api.2captcha.com'),
        'timeout' => (int) env('TWOCAPTCHA_TIMEOUT', 30),
        'intervalo_segundos' => (int) env('TWOCAPTCHA_INTERVALO', 5),
        // hCaptcha invisível sai em 15-40 s medidos; acima do teto é melhor devolver `retry` do que
        // segurar o worker.
        'espera_maxima_segundos' => (int) env('TWOCAPTCHA_ESPERA_MAXIMA', 180),
    ],

    'capsolver' => [
        'key' => env('CAPSOLVER_KEY'),
        'base_url' => env('CAPSOLVER_BASE_URL', 'https://api.capsolver.com'),
        'timeout' => (int) env('CAPSOLVER_TIMEOUT', 30),
        'intervalo_segundos' => (int) env('CAPSOLVER_INTERVALO', 3),
        // Teto de espera. O v2 resolve em ~15-30 s (medido); acima disso o worker fica preso numa
        // fonte de R$ 1,00 e é melhor devolver `retry`.
        'espera_maxima_segundos' => (int) env('CAPSOLVER_ESPERA_MAXIMA', 120),
    ],

    /*
     * reCAPTCHA v2 em CORRIDA: quais solvers disputam a resolução, disparados de uma vez.
     * Consumida por `App\Services\Captcha\RecaptchaV2Cascata`.
     *
     * 🔴 Corrida, não fila. Medido em 2026-09-03 no sitekey do CNJ improbidade (5 amostras cada):
     * 2Captcha mediana ~5 s com cauda de 61 s e 77 s (é fila humana); CapSolver mediana ~17 s com
     * teto 21 s (é ML). A primeira versão tentou cascata SEQUENCIAL — teto de 20 s no 2Captcha e o
     * CapSolver depois — e em produção ela SOMOU as esperas (20,7 + 38,0 = 58,7 s; três consultas
     * deram 61,5 · 27,8 · 34,4 s). Em corrida a latência é a do mais rápido: o caso bom fica ~5 s e
     * o ruim no teto do CapSolver.
     *
     * ⚠️ Paga os DOIS tokens sempre (~R$ 0,02 contra R$ 0,01). Deliberado: a fonte vende a R$ 1,00 e
     * o custo caro era o worker parado. Para voltar ao comportamento antigo, deixe um solver só.
     *
     * A ORDEM importa só no desempate (os dois prontos na mesma volta de leitura).
     */
    'captcha_recaptcha_v2' => [
        'solvers' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('CAPTCHA_RECAPTCHA_V2_SOLVERS', 'twocaptcha,capsolver')),
        ))),
        'intervalo_segundos' => (int) env('CAPTCHA_RECAPTCHA_V2_INTERVALO', 2),
        'teto_segundos' => (int) env('CAPTCHA_RECAPTCHA_V2_TETO', 90),
    ],

    /*
    |--------------------------------------------------------------------------
    | Gemini — leitura assistida do dossiê de investigação
    |--------------------------------------------------------------------------
    |
    | Escreve o sumário executivo, a leitura da rede, os próximos passos de diligência e as
    | hipóteses do relatório investigativo. 🔴 NUNCA é fonte: redige sobre o payload já montado,
    | não chama origem, não completa máscara e não calcula número. Contrato inteiro em
    | `docs/produtos/investigacao/relatorio-investigativo-plano.md` §5.
    |
    | Custo é NOSSO, por dossiê gerado — não entra no ledger do cliente. Sem chave, o relatório
    | sai sem o bloco de leitura, e sai inteiro: o dossiê nunca depende do modelo para existir.
    |
    */
    // OpenAI — leitura da matrícula (docs/produtos/leitura-matricula.md). API paga: os dados
    // enviados não treinam modelo, o que importa para PDF de cartório com CPF de terceiros.
    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
        'timeout' => (int) env('OPENAI_TIMEOUT', 240),
        'tentativas' => (int) env('OPENAI_TENTATIVAS', 2),
    ],

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        // ⚠️ Medido em 2026-08-27, com a chave desta conta: `gemini-3.6-flash` responde um ping em
        // 2 s; `gemini-3.7-flash` levou 78 s e depois passou a devolver `503 This model is
        // currently experiencing high demand`; `gemini-3.1-pro-preview` devolve `429`; e
        // `gemini-flash-latest` não respondeu em 90 s. Trocar de modelo aqui exige medir de novo —
        // a lista de `GET /v1beta/models` diz o que existe, não o que atende.
        'model' => env('GEMINI_MODEL', 'gemini-3.6-flash'),
        // `low` porque a tarefa é redigir sobre fatos já apurados, não resolver problema: o
        // raciocínio longo só multiplicava o tempo de espera.
        'thinking' => env('GEMINI_THINKING', 'low'),
        // Um dossiê grande é uma chamada longa: o caso 20 manda ~30k tokens de contexto.
        'timeout' => (int) env('GEMINI_TIMEOUT', 180),
        // 503/429 do lado do Google é comum e passageiro. Duas tentativas extras, sem estourar:
        // relatório que espera três vezes por um modelo indisponível é pior que relatório sem o
        // bloco de leitura.
        'tentativas' => (int) env('GEMINI_TENTATIVAS', 3),
    ],

    // Asaas — gateway ÚNICO para receber e PAGAR (decisão do dono, 2026-09-24). O que o Mercado Pago
    // não faz: pagar a guia estadual (DUA/DAE) das juntas pelo QR Pix. Contrato em
    // docs/provedores/asaas/README.md. `ambiente` escolhe a chave e a base; sandbox é dinheiro fictício.
    'asaas' => [
        'ambiente' => env('ASAAS_AMBIENTE', 'sandbox'),
        'api_key' => env('ASAAS_API_KEY'),
        'api_key_sandbox' => env('ASAAS_API_KEY_SANDBOX'),
        'base_url' => env('ASAAS_BASE_URL'),
        // Header `asaas-access-token` do webhook de validação de saque. Vazio = webhook recusa tudo.
        'token_validacao' => env('ASAAS_TOKEN_VALIDACAO'),
        // Sandbox e produção chamam a MESMA URL, cada painel com o seu token. O token só autentica a
        // Asaas; aprovar continua exigindo a autorização do `PagadorGuiaPix`.
        'token_validacao_sandbox' => env('ASAAS_TOKEN_VALIDACAO_SANDBOX'),
        // Recebedores aceitos numa guia paga pelo robô (CNPJ do recebedor que o QR declara). Guia com
        // outro recebedor NÃO é paga — é a trava contra QR adulterado ou lido da tela errada.
        'recebedores_guia' => array_values(array_filter(array_map(
            fn (string $c) => preg_replace('/\D/', '', $c),
            explode(',', (string) env('ASAAS_RECEBEDORES_GUIA', '18715615000160')),
        ))),
        'timeout' => (int) env('ASAAS_TIMEOUT', 20),
        // Recebimento (assinatura; o depósito avulso vem depois) — 2026-10-15. Ambiente PRÓPRIO: a
        // guia da junta segue em `ambiente` (sandbox até o 1º pedido real), e assinatura é dinheiro
        // de verdade desde o 1º boleto.
        'recebimento_ambiente' => env('ASAAS_RECEBIMENTO_AMBIENTE', 'producao'),
        // Header `asaas-access-token` do webhook de recebimento (32–255 caracteres). Sem env, o
        // token deriva da APP_KEY (`App\Services\Asaas\TokenWebhook`): secreto e estável sem editar
        // o `.env`. Trocar a APP_KEY exige `asaas:webhook-recebimento --aplicar` de novo.
        'webhook_token' => env('ASAAS_WEBHOOK_TOKEN'),
        // Assinatura pelo Asaas (fatura com boleto, Pix ou cartão) no lugar do preapproval do
        // Mercado Pago, que só aceita cartão e trava acima de R$ 4.000.
        'assinatura' => (bool) env('ASAAS_ASSINATURA', false),
    ],

];
