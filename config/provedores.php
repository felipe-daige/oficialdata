<?php

/*
|--------------------------------------------------------------------------
| Caixa nos provedores externos
|--------------------------------------------------------------------------
|
| Saldo pré-pago NOSSO em cada fornecedor, o ledger de custo e o alerta.
| Não confundir com `config/consultas.php` (como consultamos) nem com o saldo
| do CLIENTE (`SaldoService`): aqui é o dinheiro que sai da OficialData.
|
| Painel: /app/admin/provedores
*/

return [

    /*
    | Abaixo deste valor, em R$, o provedor entra em alerta. Continua vendendo —
    | quem trava a venda é o breaker de saúde, não o caixa. A escolha é
    | deliberada: um saldo baixo ainda atende os próximos pedidos, e tirar a
    | fonte da vitrine cedo demais perde venda que daria para entregar.
    |
    | O limiar é por provedor porque o ticket é MUITO diferente: uma consulta
    | InfoSimples custa centavos, um emolumento do ONR passa de R$ 16 — R$ 30
    | ali é uma consulta, aqui é menos de dois pedidos.
    */
    'limiar_alerta_padrao' => (float) env('PROVEDOR_LIMIAR_ALERTA', 30),

    'limiar_alerta' => [
        'infosimples' => (float) env('PROVEDOR_LIMIAR_INFOSIMPLES', 30),
        'ridigital' => (float) env('PROVEDOR_LIMIAR_RIDIGITAL', 50),
        // Leitura da matrícula custa ~R$ 0,02: R$ 10 ainda são centenas de leituras, tempo de
        // sobra para recarregar antes de a leitura passar a falhar e estornar.
        'openai' => (float) env('PROVEDOR_LIMIAR_OPENAI', 10),
    ],

    /*
    | Rótulo humano de cada provedor. Fonte única do nome que aparece na tela —
    | o identificador técnico (`ridigital`) é o que viaja no ledger e nunca muda.
    */
    'rotulos' => [
        'hostinger' => 'Hostinger',
        'dominio' => 'Domínio',
        'infosimples' => 'InfoSimples',
        'ridigital' => 'RI Digital (ONR)',
        'openai' => 'OpenAI (leitura da matrícula)',
        'minhareceita' => 'Minha Receita (grátis)',
        'rpa_onr' => 'RI Digital: RPA',
        'rpa_ridigital_vm' => 'RI Digital: visualização própria',
        'rpa_ridigital_certidao' => 'RI Digital: certidão própria',
        'skynet' => 'Bot do Telegram (Skynet)',
        'sollos' => 'Sollos Consultas',
        'iproyal_residencial' => 'IPRoyal residencial (Proxy BR)',
        'iproyal_isp' => 'IPRoyal ISP (Proxy fixo .gov)',
        'capsolver' => 'CapSolver / Captcha',
        '2captcha' => '2Captcha',
        'outro' => 'Outro / Infraestrutura',
    ],

    /*
    | Provedor cobrado por ASSINATURA, não por chamada.
    |
    | 🔴 É outro eixo de caixa, e ignorá-lo custou o lote 629 (2026-09-13): o saldo pré-pago acima
    | responde "quanto ainda temos"; aqui a pergunta é "até quando podemos consultar". O bot do
    | Telegram não tem saldo nenhum — tem MENSALIDADE, e no dia em que ela vence ele responde um
    | aviso de texto no lugar da ficha. Sem esta tabela, a plataforma seguia vendendo as cinco
    | fontes dele e estornando uma a uma, sem que ninguém soubesse que a única ação possível era
    | pagar.
    |
    | `dias` é a validade contada do PAGAMENTO, e não do dia 1º: o fornecedor conta 30 dias
    | corridos a partir de quando o dinheiro entra.
    |
    | ⚠️ O vencimento por DATA avisa; quem TRAVA é o aviso do próprio bot. O plano de lá pode durar
    | algumas horas a mais, e travar por calendário tiraria da venda uma origem que ainda responde.
    */
    // Lista fechada de fornecedores para despesas avulsas em reais.
    'custos_manuais' => [
        'ridigital' => 'RI Digital (ONR)',
        'infosimples' => 'InfoSimples',
        'iproyal_residencial' => 'IPRoyal residencial (Proxy BR)',
        'iproyal_isp' => 'IPRoyal ISP (Proxy fixo .gov)',
        'openai' => 'OpenAI',
        'sollos' => 'Sollos Consultas',
        'capsolver' => 'CapSolver / Captcha',
        '2captcha' => '2Captcha',
        'skynet' => 'Bot do Telegram (Skynet)',
        'outro' => 'Outro / Infraestrutura',
    ],

    'pos_pago' => [
        // Sollos Consultas (2026-10-07): conta pós-paga, sem fatura nem data combinada. Decisão do
        // Felipe: fecha no DIA 1 — todo dia 1 o painel mostra o mês anterior como "a pagar" e os
        // admins recebem o valor para pagar ou acertar com a Sollos.
        //
        // O valor de verdade é o da PRÓPRIA Sollos (`GET /consultas/faturamento`): ela conta toda
        // chamada da conta, inclusive smoke e teste feitos fora do sistema. O nosso ledger
        // (`provedor_custos`) só vê o que passou pelo motor — a diferença entre os dois é mostrada,
        // não escondida.
        'sollos' => [
            'rotulo' => 'Sollos Consultas',
            'dia_fechamento' => (int) env('PROVEDOR_SOLLOS_DIA_FECHAMENTO', 1),
        ],
    ],

    /*
    | Provedor cobrado por ASSINATURA, não por chamada (ver acima o pós-pago, outro eixo).
    */
    'mensalidades' => [
        'skynet' => [
            'rotulo' => 'Bot do Telegram (Skynet)',
            'valor_reais' => (float) env('PROVEDOR_MENSALIDADE_SKYNET', 40),
            'dias' => 30,
            // A partir de quantos dias do vencimento o lembrete começa a tocar.
            'avisar_dias_antes' => 5,
        ],
        // Proxies do IPRoyal (2026-09-28): os dois que a plataforma USA. O mobile não entra — não há
        // consumidor (docs/plataforma/egresso-e-proxies.md §1). `egresso` liga o cartão às fontes que
        // saem por aquela saída (derivadas do `App\Support\Egresso`, nunca listadas à mão).
        'iproyal_residencial' => [
            'rotulo' => 'IPRoyal residencial (proxy BR, por GB)',
            'valor_reais' => (float) env('PROVEDOR_MENSALIDADE_IPROYAL_RESIDENCIAL', 7),
            'moeda' => 'US$',
            'dias' => 30,
            'avisar_dias_antes' => 5,
            'egresso' => 'residencial',
            // O plano soma GB por mês; quem corta é o GB acabar (a origem devolve 402), não a data.
            'franquia_mb' => (int) env('PROVEDOR_IPROYAL_RESIDENCIAL_MB', 1024),
            'avisar_consumo_pct' => 80,
            // Com o token da API, o cartão lê o tráfego RESTANTE na IPRoyal (`/v1/me`) e ignora a
            // data: o tráfego residencial não expira. Abaixo deste saldo (GB) o cartão avisa; a
            // recarga automática da conta dispara em 1 GB, então 0,5 GB = a recarga falhou.
            'api_iproyal' => 'trafego',
            'avisar_trafego_gb' => (float) env('PROVEDOR_IPROYAL_RESIDENCIAL_AVISAR_GB', 0.5),
        ],
        'iproyal_isp' => [
            'rotulo' => 'IPRoyal ISP (IP fixo, sites .gov: CRF FGTS)',
            'valor_reais' => (float) env('PROVEDOR_MENSALIDADE_IPROYAL_ISP', 2.80),
            'moeda' => 'US$',
            'dias' => 30,
            'avisar_dias_antes' => 5,
            'egresso' => 'isp',
            // Com o token, a validade sai do PEDIDO na IPRoyal (`expire_date`), não do pagamento
            // registrado; renovação automática ligada dispensa o lembrete de "vence em breve".
            'api_iproyal' => 'pedido_isp',
        ],
    ],

    /*
    | API do painel da IPRoyal (01/12/2026): saldo REAL no lugar da data do último pagamento
    | registrado, que deixou o lembrete gritando "vencida" por um mês com tudo no ar.
    | Um token só serve as duas APIs: `resi-api` (Bearer) e `apid` (X-Access-Token).
    | 🔴 Esse token também COMPRA proxy pela API de revenda: só leitura aqui, e o app-test o
    | recebe falso (docker-compose.yml).
    */
    'iproyal' => [
        'token' => env('IPROYAL_API_TOKEN', ''),
        'cache_minutos' => (int) env('IPROYAL_API_CACHE_MINUTOS', 10),
        'produto_isp_id' => (int) env('IPROYAL_PRODUTO_ISP_ID', 9),
    ],

    /*
    | Quantos dias sem conferir antes de a tela pedir uma conferência.
    |
    | Vale só para saldo DERIVADO: ele envelhece a cada chamada, e a estimativa
    | é sempre otimista (só desconta o que o ledger viu). O do ONR é lido no
    | portal e não envelhece.
    */
    'conferencia_valida_dias' => (int) env('PROVEDOR_CONFERENCIA_DIAS', 7),

];
