<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Preço por VARREDURA de processo monitorado
    |--------------------------------------------------------------------------
    |
    | Preço ÚNICO, sem faixa de volume: R$ 0,60 por verificação de um processo. Redefinido em
    | 2026-08-18, substituindo a mensalidade regressiva de R$ 15/14/13/12 por processo/mês que
    | vigorava desde 2026-07-31.
    |
    | **Por que a unidade é a VARREDURA.** A mensalidade regressiva não era comparável com número
    | nenhum em tela, e obrigava o cliente a apostar um mês inteiro para descobrir o preço. Cobrar
    | por verificação diz o que o produto faz: uma consulta paga ao tribunal, e cadência mais lenta
    | custa menos de verdade. **Unidade confirmada em 2026-08-19**, depois do levantamento de
    | mercado abaixo.
    |
    | 🔴 **CORREÇÃO 2026-08-19 — o benchmark de "R$ 0,80" estava lido errado.** Este docblock dizia
    | "o concorrente cobra R$ 0,80 por processo VERIFICADO, ficamos 25% abaixo". Levantamento de
    | 2026-08-19: o R$ 0,80 é da tabela de API da Judit, na linha **Monitoramento Processual**, e a
    | unidade lá é **por processo, POR MÊS, com atualização diária inclusa** (R$ 1,50 no compromisso
    | de R$ 1 mil/mês, R$ 0,68 no de R$ 20 mil, R$ 0,45 no de R$ 35 mil). Não é preço de verificação.
    |
    | Comparando na MESMA unidade (R$ por processo/mês, ritmo diário, 21 dias úteis):
    |
    |   nós, R$ 0,60/verificação        R$ 12,60  (R$ 9,45 no plano de topo)
    |   Escavador (varejo)              R$  2,50 – 3,30   (planos de 3, 10 e 20 processos)
    |   Judit plataforma (varejo)       R$  4,24 – 4,99
    |   Judit API (atacado)             R$  0,45 – 1,50
    |   Jusfy (R$ 47–227/mês)           ilimitado ⇒ tende a zero
    |
    | Ou seja: **não estamos 25% abaixo do mercado, estamos acima** — 4x o varejo e ~15x o atacado
    | no ritmo diário. Só ficamos competitivos na cadência semanal (R$ 1,35–1,80/mês).
    |
    | ⚠️ **O problema não é a etiqueta, é o custo da fonte.** A Judit REVENDE consulta por
    | R$ 0,07–0,25 e a nossa CUSTA R$ 0,20 (InfoSimples). Quem cobra R$ 2/processo/mês tem raspagem
    | própria ou lê o DataJud/DJEN do CNJ, que é público — custo marginal perto de zero. Baixar o
    | preço sem trocar a fonte é vender abaixo do custo. A alavanca é a origem do dado; o benchmark
    | correto acima fica aqui para não reinventar a conclusão errada.
    |
    | Custo real por varredura: R$ 0,20 por chamada ao provedor — ⚠️ **não é uniforme**: a medição
    | de 2026-09-02 sobre o `header.price` real mostrou R$ 0,24 no TJRJ (20% acima do que esta
    | conta assume) e R$ 0,20 no TRT e no TJSP. Os números por fonte vivem em
    | `advocacia.custo_provedor`; as margens deste cabeçalho são as do caso R$ 0,20. Margem 66% no PIOR caso — um
    | processo, uma chamada. O agrupamento (`VarreduraProcessos`: uma consulta por documento cobre
    | até 25 processos da mesma parte) só melhora dali para cima, e agora ele é margem limpa:
    |
    |    1 processo,  1 chamada  ⇒ recebe R$  0,60 · custa R$ 0,20 ⇒ 66%
    |   25 processos, 1 chamada  ⇒ recebe R$ 15,00 · custa R$ 0,20 ⇒ 98%
    |
    | ⚠️ **O período agora É o preço.** Na mensalidade o valor era o mesmo em qualquer frequência,
    | e por isso `Processo::PERIODOS` removeu quinzenal e mensal em 2026-07-31: escolher intervalo
    | longo trocava risco por NADA. Isso deixou de valer — semanal custa 1/7 do diário. A remoção
    | continua de pé por outro motivo (o dano de perder uma intimação não é proporcional ao
    | percentual de risco), mas o argumento no docblock daquela constante mudou junto.
    |
    | ⚠️ **A cadência adaptativa mexe na conta do cliente.** No modo automático o motor afrouxa
    | 1 → 2 → 4 dias quando nada se move (`MonitorarProcessoService::agendarProxima`), e antes essa
    | economia ficava com a casa. Agora ela vai para o cliente — a fatura de um processo dormente
    | cai sozinha de ~R$ 18 para ~R$ 4,50/mês. É bom para o cliente e para a margem, mas significa
    | que QUEM ESCOLHE quantas cobranças acontecem é o motor. Toda tela que projeta valor mensal
    | precisa dizer "no ritmo atual", nunca prometer um número fechado.
    |
    | Fica em config (e não em constante) de propósito: o preço é hipótese comercial até haver
    | cliente pagante. Ajustar não deve exigir deploy.
    |
    | 🔴 **A partir de 2026-08-22 este valor NÃO é mais o cobrado.** `por_varredura` continua
    | sendo só o preço de TABELA/referência (usado onde não há usuário, e como base de exibição).
    | O preço efetivamente debitado por usuário virou uma escada FIXA por plano
    | (`capabilities.preco_varredura_processo`, lida por `EntitlementService::precoVarreduraProcesso`
    | e `PrecoMonitoramento::porVarreduraDe`) — MESMA escada da InfoSimples avulsa: Corporativo
    | R$0,40 · Escritório R$0,60 · Equipe R$0,80 · demais R$1,00. `desconto_pct` NÃO incide mais
    | nesta cobrança (o preço fixo substitui, não soma).
    |
    */

    'preco' => [

        // Preço de TABELA/referência — sem usuário, sem desconto. Não é mais o valor cobrado (ver
        // 🔴 acima): a cobrança real lê `capabilities.preco_varredura_processo` por plano.
        'por_varredura' => (float) env('MONITORAMENTO_PRECO_VARREDURA', 0.60),

    ],

    /*
    |--------------------------------------------------------------------------
    | Vigilância da PARTE (processo novo contra o cliente)
    |--------------------------------------------------------------------------
    |
    | Produto diferente do monitoramento de processo: aqui a unidade é a PARTE e a pergunta é
    | "entrou ação nova contra ela?". docs/verticais/advocacia/feats/vigilancia-da-parte.md
    |
    | **Preço MENSAL, escolhido pela CADÊNCIA** — reprecificado em 2026-08-18, de R$ 49 fixos para
    | uma tabela de números inteiros, e ajustado em 2026-08-19 quando a varredura passou a rodar
    | só em DIA ÚTIL (`App\Support\Monitoramento\CalendarioForense`):
    |
    |   todo dia útil   R$ 7 · 6 · 5 · 4,50/mês  ~21 varreduras  custo R$ 4,20  margem R$ 2,80 · 1,80 · 0,80 · 0,30
    |   a cada 3 dias   R$ 3/mês          ~10 varreduras   custo R$ 2,00   margem R$ 1,00
    |   toda semana     R$ 2/mês          ~4,3 varreduras  custo R$ 0,86   margem R$ 1,14
    |   1x por mês      R$ 1/mês           1 varredura     custo R$ 0,20   margem R$ 0,80
    |
    | Os valores da linha diária são o degrau por plano (`precos_por_plano`): R$ 7 no
    | Gratuito/Essencial, R$ 6 no Pro, R$ 5 do Equipe (R$ 799) ao Escritório (R$ 1.200) e
    | **R$ 4,50 no Corporativo (R$ 3.000, `codigo` = `enterprise`)**. Os três primeiros foram
    | decididos em 2026-08-19 junto com o dia útil; o quarto em 2026-09-01, a pedido do usuário:
    | *"quero dar pros meus usuários que pagam o plano Corporativo o preço de custo ou o mais
    | próximo"*.
    |
    | ⚠️ **O piso é o mês PIOR, não a média.** A diária custa `dias úteis × R$ 0,20`, e o número de
    | dias úteis varia de 18 a 23 — medido nos 84 meses de 2026 a 2032:
    |
    |   18 úteis  6 meses  custo R$ 3,60      21 úteis  24 meses  custo R$ 4,20
    |   19 úteis  9 meses  custo R$ 3,80      22 úteis  21 meses  custo R$ 4,40
    |   20 úteis 15 meses  custo R$ 4,00      23 úteis   9 meses  custo R$ 4,60
    |
    | Custo MÉDIO R$ 4,17 (20,8 úteis). Por isso R$ 4,50 é o mais perto do custo que dá para
    | cobrar: fica positivo em 75 dos 84 meses e **negativo em R$ 0,10 nos 9 meses de 23 dias
    | úteis** (ago/2026, jan+abr+set/2028, set/2029, ago+nov/2030, ago+nov/2031) — assumido, porque
    | é R$ 0,10 por parte contra uma assinatura de R$ 3.000/mês. R$ 4,60 seria o "nunca negativo",
    | com margem ZERO justamente nos meses caros. **R$ 4,00 é prejuízo em 78 dos 84 meses.**
    |
    | Custo por chamada confirmado no ledger (`provedor_custos`, 2026-09-01): 72 chamadas
    | `tribunal/tjsp/{primeiro,segundo}-grau` a R$ 0,2000, **todas billable** — `200`, `612` (nada
    | consta) e `607` (erro) custam igual. Não existe varredura grátis, então o custo do mês é
    | exatamente `dias úteis × R$ 0,20`.
    |
    | Custo real: R$ 0,20 por varredura (1 chamada de relação, 1 página), × dias ÚTEIS do mês ÷
    | `frequencia_dias`.
    | Todo o resto da tabela é multiplicação — é o que permite explicar o preço numa frase e o que
    | manteve os quatro valores em real inteiro. R$ 49 fixo não era caro: era um número que só
    | fazia sentido na cadência diária e cobrava o mesmo de quem aceitava olhar uma vez por mês.
    |
    | ⚠️ **`preco_mensal` continua CRAVADO na linha** (`VigilanciaPartes::assinarUma`): mudar esta
    | tabela precifica assinatura nova, nunca remarca quem já paga. Trocar de cadência é ação
    | explícita do usuário (`VigilanciaPartes::alterarCadencia`), e o ciclo já pago não é refeito.
    |
    | 🔴 **O desconto do plano NÃO incide aqui** (ver `EntitlementService::descontoPercentual`). Com
    | margem de R$ 1,00, os 25% do tier de topo levariam a diária a R$ 5,25 contra um custo de
    | R$ 6,00 — desconto pago do próprio caixa. E quebraria o preço em centavos justamente na tela
    | que precisa ser explicável: 7 / 3 / 2 / 1 é o produto.
    |
    | 🔴 **`paginas_por_varredura` fica em 1.** É teto de chamadas por varredura, e o teto de 3
    | triplica o custo (R$ 18,00/mês na diária) — prejuízo em todas as quatro cadências. A parte
    | grande (a Vivo tem 40 páginas) se resolve por cadência mais rápida no rodízio de amostragem
    | ou por cobrança de página, não subindo o teto em silêncio.
    |
    | Fica em env de propósito: preço é hipótese comercial até haver cliente pagante, e ajustar não
    | deve exigir deploy.
    |
    */

    'vigilancia_parte' => [

        // Cada consulta de uma nova contratação usa a tabela avulsa do comprador.
        // O modo fica persistido; contratos mensais anteriores não são reprecificados.
        'cobranca_por_verificacao' => (bool) env('VIGILANCIA_PARTE_POR_VERIFICACAO', true),

        // Delta de schema e homologação necessários antes da ativação. Envio externo tem gate
        // próprio; testes interceptam transportes. Contrato: docs/provedores/tjsp/README.md.
        'tjsp' => [
            'habilitado' => (bool) env('VIGILANCIA_TJSP_MOTOR', false),
            'enviar_alertas' => (bool) env('VIGILANCIA_TJSP_ALERTAS', false),
            'conferir_nominais' => (bool) env('VIGILANCIA_TJSP_CONFERIR_NOMINAIS', false),
            'max_conferencias' => 3,
        ],

        'habilitada' => (bool) env('VIGILANCIA_PARTE_HABILITADA', true),

        /*
         * Mensalidade por parte, por tribunal+grau, indexada pela CADÊNCIA em dias.
         *
         * A chave é o `frequencia_dias` gravado na assinatura — quem contrata escolhe a linha, e é
         * a mesma chave que a cobrança e a tela leem. Cadência fora desta tabela é recusada
         * (`VigilanciaPartes::cadenciaValida`): aceitar uma cadência sem preço definido cobraria o
         * valor de outra linha por um serviço diferente.
         *
         * 🔴 **15 dias entrou em 2026-10-28**, com preço próprio nas duas tabelas — antes ela era
         * recusada por não ter linha, e o comentário acima citava justamente ela como exemplo.
         * **60 dias continua FORA, e não por esquecimento:** `verificacoesNoMes()` devolve `int` e
         * `max(1, (int) floor(30 / 60))` dá **1**, então 60 dias seria precificado e exibido como
         * se fosse mensal — dois meses de serviço pelo preço de um mês, com a tela prometendo uma
         * varredura que não acontece. Entrar exige trocar aquele retorno para float e ajustar os
         * três pontos que multiplicam por ele.
         */
        'precos' => [
            1 => (float) env('VIGILANCIA_PARTE_PRECO_DIARIO', 7.00),
            3 => (float) env('VIGILANCIA_PARTE_PRECO_3DIAS', 3.00),
            7 => (float) env('VIGILANCIA_PARTE_PRECO_SEMANAL', 2.00),
            15 => (float) env('VIGILANCIA_PARTE_PRECO_QUINZENAL', 1.50),
            30 => (float) env('VIGILANCIA_PARTE_PRECO_MENSAL', 1.00),
        ],

        /*
         * Mesma tabela para o tribunal que lemos com ROBÔ PRÓPRIO (e-SAJ, PJe) — decisão de
         * 2026-09-02, o mesmo eixo da escada de `advocacia.precos_por_plano`.
         *
         * 🔴 A tabela de cima nasceu de um custo de R$ 0,20 por varredura, que é o da InfoSimples.
         * No robô próprio o custo é R$ 0,00 (portal público, captcha desligado): cobrar R$ 7,00
         * pela diária ali é cobrar do cliente um custo que não existe — o mesmo defeito que a
         * varredura de processo corrigiu neste dia. Como a vigilância assina por PARTE + TRIBUNAL,
         * a fonte já é conhecida na contratação e o preço pode seguir o destino.
         *
         *   todo dia útil   R$ 3,00   ~21 varreduras   custo R$ 0,00
         *   a cada 3 dias   R$ 1,50   ~10 varreduras   custo R$ 0,00
         *   toda semana     R$ 1,00   ~4,3 varreduras  custo R$ 0,00
         *   a cada 15 dias  R$ 0,75    2 varreduras    custo R$ 0,00
         *   1x por mês      R$ 0,50    1 varredura     custo R$ 0,00
         *
         * 🔴 A CEAT trabalhista entra AQUI, não na tabela paga: `fonteDe()` só devolve a
         * `CeatTrtDiretaFonte` para destino TRT, e `fonteComEscadaPropria()` reconhece certidão
         * por parte. O custo dela NÃO é zero (R$ 0,015 de solver, `advocacia.custo_maximo`), mas
         * fica muito abaixo do teto de R$ 0,08 do plano e não justifica a tabela da revenda.
         *
         * A margem aqui é INTEIRA, então o degrau por plano desce até zero — ver
         * `precos_por_plano_robo_proprio`. Onde o custo é real (InfoSimples: TJRJ, TRT2) nada muda.
         */
        'precos_robo_proprio' => [
            1 => (float) env('VIGILANCIA_PARTE_PRECO_DIARIO_ROBO', 3.00),
            3 => (float) env('VIGILANCIA_PARTE_PRECO_3DIAS_ROBO', 1.50),
            7 => (float) env('VIGILANCIA_PARTE_PRECO_SEMANAL_ROBO', 1.00),
            15 => (float) env('VIGILANCIA_PARTE_PRECO_QUINZENAL_ROBO', 0.75),
            30 => (float) env('VIGILANCIA_PARTE_PRECO_MENSAL_ROBO', 0.50),
        ],

        /*
         * Degrau por plano do robô próprio: 3,00 · 2,50 · 2,00 · 1,50 · grátis no Corporativo.
         *
         * ⚠️ Zero é VÁLIDO aqui, e só aqui: com custo R$ 0,00 o topo sai de graça, do mesmo jeito
         * que `advocacia.precos_por_plano` já zera a varredura de processo no `enterprise`. Na
         * tabela paga o zero continua sendo tratado como config quebrada (`VigilanciaPartes::precos`
         * cai no par canônico) — lá, de graça é prejuízo.
         *
         * ⚠️ `codigo` ≠ nome de tela: `escritorio` é o **Equipe** (R$ 799), `corporativo` é o
         * **Escritório** (R$ 1.200) e `enterprise` é o **Corporativo** (R$ 3.000).
         *
         * Só o `enterprise` zera as quatro cadências; nos outros o degrau é da linha diária, que é
         * onde mora a diferença de valor percebido (as demais já custam R$ 1,50 ou menos).
         */
        'precos_por_plano_robo_proprio' => [
            'profissional' => [1 => (float) env('VIGILANCIA_PARTE_PRECO_DIARIO_ROBO_PRO', 2.50)],
            'escritorio' => [1 => (float) env('VIGILANCIA_PARTE_PRECO_DIARIO_ROBO_EQUIPE', 2.00)],
            'corporativo' => [1 => (float) env('VIGILANCIA_PARTE_PRECO_DIARIO_ROBO_ESCRITORIO', 1.50)],
            // `enterprise` sai daqui pelo mesmo motivo da tabela paga: o Corporativo é AO CUSTO, e
            // no robô próprio o custo é R$ 0,00 — ele continua grátis, agora por consequência do
            // custo real e não por um zero escrito à mão que ninguém revisa.
        ],

        /*
         * Degrau por plano, em REAL INTEIRO — sobrepõe a tabela acima por `subscription_plans.codigo`.
         *
         * 🔴 **Não é `desconto_pct`.** O percentual devolveria centavo quebrado (R$ 5,68) numa tela
         * cujo valor inteiro é ser explicável, e é por isso que este produto continua fora do
         * desconto do tier (ver `EntitlementService::descontoPercentual`). Aqui o preço do degrau é
         * escrito à mão: 7 · 6 · 5 · 4,50.
         *
         * O R$ 4,50 do topo é a ÚNICA exceção ao real inteiro, e não a reabre como regra: veio do
         * custo (R$ 4,17 médio, R$ 4,60 no pior mês), não de um percentual. Continua explicável em
         * uma frase — "no Corporativo você paga o custo" —, que era o que a regra protegia.
         *
         * ⚠️ `codigo` NÃO é o rótulo (rebatismo de 2026-08-18): `escritorio` é o plano **Equipe**
         * (R$ 799), `corporativo` é o **Escritório** (R$ 1.200) e `enterprise` é o **Corporativo**
         * (R$ 3.000). Ler um pelo outro remarca o tier errado.
         *
         * Só a linha DIÁRIA tem degrau: nas outras não há folga. A cada 3 dias custa R$ 2,00 e a
         * semanal R$ 0,86 — descer um real ali zeraria a margem.
         */
        'precos_por_plano' => [
            'profissional' => [1 => (float) env('VIGILANCIA_PARTE_PRECO_DIARIO_PRO', 6.00)],
            'escritorio' => [1 => (float) env('VIGILANCIA_PARTE_PRECO_DIARIO_EQUIPE', 5.00)],
            'corporativo' => [1 => (float) env('VIGILANCIA_PARTE_PRECO_DIARIO_EQUIPE', 5.00)],
            // 🔴 **`enterprise` NÃO tem degrau aqui, de propósito.** O Corporativo (R$ 3.000) paga
            // AO CUSTO desde 2026-09-02 (`advocacia.planos_ao_custo`): a mensalidade dele é o custo
            // da consulta naquele tribunal × verificações do mês, calculado em
            // `VigilanciaPartes::precos()`, e não um número escrito aqui.
            //
            // Antes deste bloco sumir, o degrau zerava as quatro cadências em QUALQUER tribunal —
            // inclusive nos que saem pela InfoSimples a R$ 0,24 a chamada, onde uma parte vigiada
            // em diária custava R$ 5,04/mês do nosso caixa e era faturada a zero. Era também a
            // única divergência viva entre a tela de partes ("grátis") e a de processos
            // ("R$ 0,40") para o mesmo TJRJ.
            //
            // ⚠️ Reintroduzir `enterprise` aqui NÃO surte efeito quando há tribunal conhecido: o
            // caminho ao custo devolve antes. Ele só voltaria a valer na tela sem destino, onde a
            // regra é cair na tabela PAGA — e um zero ali venderia de graça o tribunal caro.
        ],

        // Teto de páginas por varredura. Página extra é chamada PAGA e a relação pode ter 40
        // páginas — sem teto, uma parte grande torraria o saldo do usuário num dia.
        // Nunca ultrapassa `VigilanciaParte::PAGINAS_MAX`, que é o teto duro no código.
        // ⚠️ Subir para 3 multiplica o custo por 3 e afunda as quatro cadências — ver o cabeçalho.
        'paginas_por_varredura' => (int) env('VIGILANCIA_PARTE_PAGINAS', 1),

        // Cadência PADRÃO da tela de contratação (a mais completa, e a que o preço de manchete
        // anuncia). Precisa ser uma chave de `precos`.
        'frequencia_dias' => (int) env('VIGILANCIA_PARTE_FREQUENCIA', 1),

    ],

    /*
    |--------------------------------------------------------------------------
    | Calendário forense — quando faz sentido perguntar ao tribunal
    |--------------------------------------------------------------------------
    |
    | Varredura em dia sem expediente é chamada PAGA com resposta idêntica à do dia anterior:
    | distribuição e autuação são em dia útil, e o DJE só publica em dia útil. Na cadência diária
    | isso eram ~9 das 30 varreduras do mês — 30% do custo gasto relendo o que já se sabia.
    |
    | Vale para os DOIS produtos processuais (vigilância da parte e monitoramento de processo).
    | No monitoramento, que cobra por varredura, a economia vai direto para a fatura do cliente:
    | R$ 18,00/mês no ritmo diário viram ~R$ 12,60.
    |
    | ⚠️ Empurra, nunca pula: cair no sábado significa varrer na segunda. E o recesso forense
    | (20/12–20/01) NÃO entra — ali prazo não corre, mas distribuição continua acontecendo.
    |
    */

    'calendario' => [

        'so_dia_util' => (bool) env('MONITORAMENTO_SO_DIA_UTIL', true),

        // Feriados EXTRA em `Y-m-d`, separados por vírgula. Os nacionais (fixos e móveis, via
        // Páscoa) já vêm do `CalendarioForense`; aqui entram feriado forense local e ponto
        // facultativo que a origem respeitar.
        'feriados_extra' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('MONITORAMENTO_FERIADOS_EXTRA', ''))
        ))),

    ],

];
