<?php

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
    'onr_taxas' => [
        'pesquisa_previa_bens' => 10.0,
        'registradores_matricula' => 15.0,
        'registradores_certidao' => 20.0,
    ],
    // Taxa combinada com quem está em `piloto_contas`, até o último dia do piloto (ver PrecoOnr).
    'onr_taxas_piloto' => [
        'pesquisa_previa_bens' => 5.0,
        'registradores_matricula' => 10.0,
        'registradores_certidao' => 15.0,
    ],
    // Quem paga `onr_taxas_piloto`: só a conta cujo teste foi VENDIDO nessa taxa, e só enquanto o
    // piloto dela vale. Piloto sozinho abre o acesso e cobra `onr_taxas` (2026-10-15: o José recebeu
    // a proposta em 10/15/20). Proposta gerada com `--teste-ate` promete esta taxa: incluir a conta.
    'onr_taxas_piloto_contas' => [
        79, // NSIGHTS — guia de 2026-10-10 em 5/10/15, até o fim do piloto (07/11)
    ],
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
    | cota sai só pelo emolumento (a assinatura já pagou); fora dela, ao custo, a parte nossa
    | (`PrecoOnr::condicao`) nunca fica abaixo do piso. Orçamento, acompanhamento e download não
    | cobram. Fonte com captcha ou operação cara pode ganhar preço próprio acima — ainda nenhuma.
    */
    'preco_consulta' => (float) env('API_PRECO_CONSULTA', 0.30),

    /*
    | Rate limit por TOKEN (§ Fase 5). Nomeado `api` e registrado no
    | AppServiceProvider — a chave é o id do token, nunca o IP: dez clientes
    | atrás do mesmo NAT dividiriam um balde só.
    */
    /*
    | Liberação MANUAL do acesso à API (2026-09-01).
    |
    | `true` = plano pago NÃO basta: a conta também precisa de `accounts.api_liberada_em`, posta
    | por um operador em /app/admin/usuarios/{id}. É o estado de hoje, e o motivo é medido:
    | 3 de 16 fontes com endpoint, RPA serializado por conta (~72s/pedido, ≈50/hora por origem),
    | zero lotes com `origem = 'api'` em produção e `latencia_p95_s` publicado como "não medido".
    |
    | 🔴 Este é o interruptor do DIA DA ABERTURA. Virar para `false` libera todo mundo que tem
    | plano, sem migration e sem tocar em conta nenhuma — e as contas já liberadas continuam
    | liberadas se ele voltar para `true`, porque a coluna não é apagada.
    */
    'liberacao_manual' => filter_var(env('API_LIBERACAO_MANUAL', true), FILTER_VALIDATE_BOOL),

    /*
    | Piloto comercial de API por CONTA (2026-10-08): `account_id => último dia` (inclusive, data de
    | Brasília). Dispensa só o gate de PLANO (`api_tokens`); a liberação manual acima continua
    | exigida, e a conta segue no plano e nos preços dela.
    |
    | Existe porque o acordo personalizado não serve para isso: ele troca a tabela de preço inteira.
    | Na conta 79 (Gratuito), o acordo em modo "normal" mudou 313 preços (CND de R$ 4,90 para
    | R$ 0,40) e foi revertido. Vencido o prazo, a conta volta a precisar de plano — sem tocar em
    | nada. Ver `App\Support\AcessoApi::emPiloto()`.
    */
    'piloto_contas' => [
        // NSIGHTS — o acesso já vem do depósito (R$ 1.000); a entrada só segura a taxa de 5/10/15
        // (`onr_taxas_piloto_contas`) até 07/11. Depois paga 10/15/20, sem mexer em nada.
        79 => '2026-11-07',
        // José Vitor — Visualização de Matrícula. 14 dias a partir da 1ª consulta paga (combinado por WhatsApp
        // em 2026-10-14); `ate_maximo` encerra mesmo sem uso. Ver `AcessoApi::piloto()`.
        86 => ['dias_apos_uso' => 14, 'ate_maximo' => '2026-11-30'],
    ],

    /*
    | Depósito que abre o gate de PLANO sem assinatura (decisão de 2026-10-14, Felipe).
    |
    | Integrador não quer mensalidade: o mercado (InfoSimples, Direct Data) vende API pré-paga, e o
    | compromisso é o saldo, não o plano. Conta que somou este valor em depósitos PAGOS — compras
    | confirmadas menos estornos do Mercado Pago; trial, bônus e crédito manual não contam — entra
    | pela mesma porta do assinante. A liberação manual continua exigida. `0` desliga o caminho.
    | Ver `App\Support\AcessoApi::depositado()`.
    */
    'deposito_minimo' => (float) env('API_DEPOSITO_MINIMO', 500),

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
    | Sonda da fila `api` (§9.5): job disponível há mais que `idade_maxima_minutos` = worker morto
    | ou entupido. Avisa admin por e-mail + Telegram, no máximo 1× por `janela_aviso_minutos`.
    */
    'sonda' => [
        'idade_maxima_minutos' => (int) env('API_SONDA_IDADE_MAXIMA_MINUTOS', 10),
        'janela_aviso_minutos' => (int) env('API_SONDA_JANELA_AVISO_MINUTOS', 60),
    ],

    /*
    | Idempotência (§3.2). Chave FORNECIDA pelo cliente no header — só ele sabe se
    | aquilo é retry ou pedido novo. A chave natural do servidor continua existindo
    | como última rede contra duplo débito, mas ela sozinha impede repesquisa
    | legítima: o mesmo alvo, na mesma UF, seis meses depois, é outro pedido.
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

];
