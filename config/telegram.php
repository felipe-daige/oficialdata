<?php

/**
 * Telegram — DOIS canais que não se misturam.
 *
 * `bot` é o canal de PLANTÃO: nosso bot (@oficialdatabot) empurra aviso de operação para o
 * Telegram do operador. Fala pela Bot API, é barato e não tem risco nenhum.
 *
 * `ponte` é uma conta de USUÁRIO real operada por MTProto, em container à parte. Existe por um
 * bloqueio de plataforma: a Bot API recusa bot→bot (`USER_BOT_TO_BOT_DISABLED`, medido em
 * 2026-08-26 contra @Skynet07Robot), então falar com bot de TERCEIRO exige uma conta de gente.
 *
 * 🔴 Não são dois jeitos de fazer a mesma coisa. Um manda aviso NOSSO para NÓS; o outro age como
 * uma pessoa dentro do Telegram, com o peso que isso tem: a sessão vale mais que a senha da conta,
 * e padrão de uso ruim custa a conta, não a mensagem.
 *
 * Desenho e invariantes: docs/plataforma/telegram.md
 */
return [

    'bot' => [
        'token' => env('TELEGRAM_BOT_TOKEN'),
        'chat_id' => env('TELEGRAM_CHAT_ID'),

        // Quem, entre os admins, é o operador de plantão. Os avisos saem por
        // `Notification::send($admins, …)` — um envio por admin, todos para o MESMO chat. Sem esta
        // trava, o segundo admin faz cada aviso chegar em dobro. Vazio = qualquer admin roteia.
        'operador_user_id' => env('TELEGRAM_OPERADOR_USER_ID'),

        'timeout' => (int) env('TELEGRAM_TIMEOUT', 10),
    ],

    'ponte' => [
        // Gate mestre, desligado por padrão. Ligar significa: existe uma conta de usuário real
        // logada num container nosso, agindo sozinha. Não é ambiente, é decisão.
        'ativa' => (bool) env('PONTE_TELEGRAM_ATIVA', false),

        'base_url' => env('PONTE_TELEGRAM_BASE_URL', 'http://telegram:3100'),
        'token' => env('PONTE_TELEGRAM_TOKEN'),

        // Curto: a ponte só repassa mensagem. O que demora de verdade é o `/perguntar`, que carrega
        // o próprio timeout — e este teto precisa caber ele com folga.
        'timeout' => (int) env('PONTE_TELEGRAM_TIMEOUT', 150),

        // Com quem esta conta pode falar. Mesma lista do `PONTE_PEERS` do container: a trava vive
        // dos DOIS lados de propósito, como a trava de protocolo do RPA. Uma trava só está a uma
        // linha de distância de um acidente.
        'peers' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('PONTE_TELEGRAM_PEERS', '')),
        ))),

        // Peer padrão de `/perguntar` quando o chamador não diz com quem falar.
        'peer_padrao' => env('PONTE_TELEGRAM_PEER_PADRAO'),

        // Segredo do webhook de ENTRADA (a ponte empurrando o que chegou). O mesmo valor vai no
        // `PONTE_TELEGRAM_WEBHOOK_TOKEN` do container.
        'webhook_token' => env('PONTE_TELEGRAM_WEBHOOK_TOKEN'),
    ],

    /**
     * Comandos do bot de terceiro `@Skynet07Robot`, que preenche o que falta na investigação
     * (CPF, nome, telefone, e-mail, placa). Grafia exata em `App\Support\Telegram\ComandoSkynet`.
     *
     * 🔴 Cada comando é ligado individualmente, e todos nascem DESLIGADOS. Ligar um é decidir que
     * aquele caminho de busca existe no produto — não é configuração de ambiente. O CNPJ fica aqui
     * para poder ser plugado depois sem mexer em código, e deve continuar desligado enquanto não
     * houver decisão de usá-lo (as fontes oficiais já cobrem PJ melhor).
     */
    'skynet' => [
        // Preço de venda decidido para os dois passos do fluxo investigativo. Não é o custo do
        // plano do bot: é o valor que sai do saldo OficialData por tentativa concluída.
        'precos' => [
            'nome' => (float) env('SKYNET_PRECO_NOME', 9.90),
            // 18/12/2026: igual a `advocacia.precos.investigativa_cpf`, que é quem decide o preço.
            'cpf' => (float) env('SKYNET_PRECO_CPF', 19.90),
            // Confirmação de proprietário pela placa. É o preço CHEIO; quem tem assinatura paga a
            // escada de `advocacia.precos_por_plano.confirmacao_veicular` (R$ 0,40 a R$ 0,80), que
            // vence este número em `CatalogoFontesAvulsas::precoDe()`.
            'placa' => (float) env('SKYNET_PRECO_PLACA', 1.00),
        ],

        // A ponte espera a resposta do bot. Sem retry automático: um timeout pode ter consumido
        // a consulta do lado de lá, e repetir duplicaria a mensagem.
        'timeout' => (int) env('SKYNET_TIMEOUT', 90),

        'comandos' => [
            'cpf' => (bool) env('SKYNET_CPF_HABILITADO', false),
            'cnpj' => (bool) env('SKYNET_CNPJ_HABILITADO', false),
            'email' => (bool) env('SKYNET_EMAIL_HABILITADO', false),
            'placa' => (bool) env('SKYNET_PLACA_HABILITADO', false),
            'nome' => (bool) env('SKYNET_NOME_HABILITADO', false),
            'telefone' => (bool) env('SKYNET_TELEFONE_HABILITADO', false),
        ],

        // Buscar pessoa a partir de dado pessoal exige finalidade declarada, no mesmo formato do
        // safeguard das fontes sensíveis (`advocacia.sensivel.finalidade_min`). Desligar isto é
        // decisão jurídica, não técnica.
        'exigir_finalidade' => (bool) env('SKYNET_EXIGIR_FINALIDADE', true),
    ],

];
