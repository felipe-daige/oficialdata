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
    ],

    /*
    | Margem sobre REPASSE quando a venda entra pela API (decisão de 2026-09-01, Felipe).
    |
    | As três fontes do registro de imóveis não têm preço de tabela: o que se cobra é o
    | emolumento do cartório — que varia 16× entre UFs — mais a nossa margem. Na TELA essa
    | margem é a do tier de assinatura (Corporativo 0% · Escritório 10% · Equipe 15% · demais
    | 25%, em `SubscriptionPlan.capabilities.margem_onr_pct`). Pela API é ESTE número, único,
    | independente de plano.
    |
    | 🔴 Por que um eixo próprio, e não mais um tier: quem integra por API não é o consumidor
    | final, é revendedor — ele precisa de margem própria em cima da nossa para ter negócio, e
    | costuma chegar sem assinatura nenhuma (o parceiro de hoje cairia nos 25% do "demais",
    | mais caro que o cliente Corporativo da tela, que é o inverso do que se quer).
    |
    | Vale para toda chamada de API, sem cadastro por parceiro. Sobe ou desce por env, sem
    | deploy — mas mexer aqui muda preço de contrato assinado: avise antes.
    */
    'margem_onr_pct' => (float) env('API_MARGEM_ONR_PCT', 10.0),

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
    */
    'preco_consulta' => (float) env('API_PRECO_CONSULTA', 0.15),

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
        79 => '2026-11-07', // NSIGHTS — Pesquisa Prévia pela API, piloto de 30 dias decidido em 2026-10-08
    ],

    'rate_limit' => [
        'por_minuto' => (int) env('API_RATE_LIMIT_POR_MINUTO', 60),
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
