<x-abas-produto familia="processos" atual="vigilancia" />
@php
    /**
     * Vigilância da parte: contratação e gestão.
     *
     * A cobertura real é CONTEÚDO da tela, exibido antes do preço — não nota de rodapé. É o
     * requisito bloqueante desta feature: quem não sabe que o processo existe também não percebe
     * que não foi avisado.
     *
     * Spec: docs/verticais/advocacia/feats/vigilancia-da-parte.md
     */
    $habilitada = $habilitada ?? false;
    $precoMensal = $precoMensal ?? 0;
    $vigilancias = $vigilancias ?? collect();
    $cobertura = $cobertura ?? [];
    $partes = $partes ?? [];
    $saldo = $saldo ?? 0;
    $jaVigiadas = $jaVigiadas ?? [];
    $loteMax = $loteMax ?? 200;
    // O preço da linha é o CRAVADO na compra e é debitado limpo: a vigilância não leva desconto de
    // plano (margem de ~R$ 1,00 — ver CobrancaMonitoramento). Aplicar fator aqui faria a tela
    // prometer um valor e a fatura cobrar outro.
    $precoDaAssinatura = fn ($v) => round((float) $v->preco_mensal, 2);

    // A cadência é o que define o preço: 4 linhas, 4 valores inteiros. A tela mostra a tabela
    // inteira porque é assim que o produto se explica numa frase.
    $cadencias = $cadencias ?? [];
    $cadenciaPadrao = $cadenciaPadrao ?? 1;
    $cotaPartes = $cotaPartes ?? ['limite' => 0, 'usadas' => 0, 'disponiveis' => 0];
    $contadorSemanal = $cotaPartes['disponiveis'].' de '.$cotaPartes['limite'].' vagas disponíveis';
    $rotuloPorDias = array_column($cadencias, 'rotulo', 'dias');
    // Assinatura numa cadência que saiu da tabela continua legível — "a cada N dias" nunca mente.
    $rotuloCadencia = fn ($dias) => $rotuloPorDias[(int) $dias] ?? 'a cada '.(int) $dias.' dias';

    // Um item por CHAMADA (tribunal + grau), que é a unidade real de cobrança — no TJSP, 1º e 2º
    // grau são acervos separados, dois endpoints, duas assinaturas.
    $destinos = [];
    foreach ($cobertura as $item) {
        foreach ($item['graus'] as $grau) {
            $destinos[] = [
                'chave' => $item['segmento'].'|'.$grau,
                'rotulo' => $item['sigla'].' — '.$grau.'º grau',
                'sigla' => $item['sigla'],
                'descricao' => $item['descricao'],
            ];
        }
    }
    $chavesCobertas = array_column($destinos, 'chave');

    // Preço por DESTINO (`segmento|grau`) e cadência — a mensalidade segue a fonte desde
    // 2026-09-02 (robô próprio custa R$ 0,00 e tem tabela própria; InfoSimples segue em 7/3/2/1).
    // Sem destino conhecido cai no `precoMensal` genérico, que é o da tabela PAGA: default barato
    // precificaria de graça um tribunal caro.
    $precosPorDestino = $precosPorDestino ?? [];
    $precoDoDestino = function (?string $chave, ?int $dias = null) use ($precosPorDestino, $precoMensal, $cadenciaPadrao) {
        $tabela = $precosPorDestino[$chave] ?? null;

        if ($tabela === null) {
            return (float) $precoMensal;
        }

        $dias = $dias !== null && isset($tabela[$dias]) ? $dias : $cadenciaPadrao;

        return (float) ($tabela[$dias] ?? $precoMensal);
    };
    // "Grátis" é preço, e escrever "R$ 0,00" onde o plano cobre o tribunal faz o cliente reler
    // duas vezes para entender que não paga nada.
    $rotuloPreco = fn (float $valor) => $valor <= 0 ? 'grátis' : 'R$ '.number_format($valor, 2, ',', '.');
    // Faixa da tela: o menor e o maior mês possível entre os destinos cobertos. Um número só
    // deixou de existir quando o preço passou a depender do tribunal.
    $todosPrecos = [];
    foreach ($precosPorDestino as $tabela) {
        foreach ($tabela as $valor) {
            $todosPrecos[] = (float) $valor;
        }
    }
    $precoMin = $todosPrecos !== [] ? min($todosPrecos) : (float) $precoMensal;
    $precoMax = $todosPrecos !== [] ? max($todosPrecos) : (float) $precoMensal;

    // A faixa de UMA cadência entre os destinos cobertos, no plano deste usuário. É o único jeito
    // honesto de imprimir preço fora do modal: desde 2026-09-02 o mesmo "todo dia útil" custa
    // R$ 7,00 no tribunal que sai pela InfoSimples e R$ 0,00 no de robô próprio quando o plano
    // cobre — e no Corporativo custa zero em todos. Um número só faz a tela mentir em ao menos um
    // desses casos, e é sempre para MAIS (a tabela sem destino é a paga).
    // Devolve [min, max]; iguais quando o plano zera tudo ou quando só há destino pago.
    $faixaCadencia = function (int $dias, float $fallback) use ($precosPorDestino) {
        $valores = [];

        foreach ($precosPorDestino as $tabela) {
            if (isset($tabela[$dias])) {
                $valores[] = (float) $tabela[$dias];
            }
        }

        return $valores === [] ? [$fallback, $fallback] : [min($valores), max($valores)];
    };

    // A carteira vigiada é agrupada por PARTE, não por assinatura: a pergunta que o usuário faz
    // é "o que estou vigiando do fulano?", e uma lista plana repete o mesmo nome em 1 linha por
    // tribunal. Cada tribunal/grau vira um interruptor dentro do bloco da parte.
    $porParte = [];
    foreach ($vigilancias as $v) {
        $chave = $v->chaveParte();
        $porParte[$chave]['nome'] ??= $v->nomeDaParte();
        $porParte[$chave]['itens'][$v->tribunal.'|'.$v->grau] = $v;
    }

    foreach ($porParte as $chave => $grupo) {
        $porParte[$chave]['mensal'] = array_sum(array_map($precoDaAssinatura, $grupo['itens']));
        $porParte[$chave]['pausadas'] = count(array_filter($grupo['itens'], fn ($v) => $v->pausada_motivo !== null));

        // Onde a parte é vigiada, à vista, sem abrir o bloco: "TJSP 1º · TJRJ 2º" responde a
        // pergunta do usuário ("o que estou vigiando do fulano?") no próprio cabeçalho. Contar
        // "2 tribunais/graus" diz o tamanho da conta, não o alcance — e alcance é o produto.
        //
        // Desde 2026-09-06 o chip é também a PORTA para o acervo daquele tribunal e grau — esta
        // tela não tinha um único link para processo nenhum, e o cliente pagava a mensalidade sem
        // ter onde ver o que foi encontrado. O recorte é o da própria assinatura (parte × tribunal
        // × grau): mandar para o acervo inteiro da parte devolveria a lista indistinguível que o
        // filtro veio resolver (medido no INSS: 1.246 processos, 1.106 do 1º grau).
        $chips = array_map(fn ($v) => [
            'ordem' => \App\Support\Monitoramento\TribunalCnj::sigla($v->tribunal).' '.$v->grau,
            'rotulo' => \App\Support\Monitoramento\TribunalCnj::sigla($v->tribunal).' '.$v->grau.'º',
            'pausada' => $v->pausada_motivo !== null,
            'achados' => (int) ($achadosPorVigilancia[$v->chaveParte().'|'.$v->tribunal.'|'.$v->grau] ?? 0),
            'url' => route('app.processos.acervo', [
                'alvo' => $v->chaveParte(),
                'tribunal' => $v->tribunal,
                'grau' => $v->grau,
                'modo' => 'lista',
            ]),
        ], array_values($grupo['itens']));
        usort($chips, fn ($a, $b) => strcmp($a['ordem'], $b['ordem']));
        $porParte[$chave]['chips'] = $chips;
        // Total encontrado por esta PARTE, somando as assinaturas dela. Zero é resposta legítima e
        // precisa aparecer: vigilância que dá certo fica calada, e sem o número "ainda não achou"
        // e "está quebrada" ficam indistinguíveis na tela.
        $porParte[$chave]['achados'] = array_sum(array_column($chips, 'achados'));

        // A varredura mais recente da parte. Vigilância se manifesta pelo SILÊNCIO: sem esta
        // data, "nunca me avisaram" e "nunca rodou" ficam indistinguíveis na tela.
        $datas = array_filter(array_map(fn ($v) => $v->tjsp_ultima_tentativa_em?->copy()->timezone('America/Sao_Paulo') ?? $v->ultima_varredura_em, $grupo['itens']));
        $porParte[$chave]['ultima'] = $datas ? max($datas) : null;
        $porParte[$chave]['tem_tjsp'] = count(array_filter($grupo['itens'], fn ($v) => app(\App\Services\Monitoramento\EstadoVigilanciaTjsp::class)->apresentar($v) !== null)) > 0;

        $primeiro = reset($grupo['itens']);
        $porParte[$chave]['documento'] = $primeiro?->documento();
        $porParte[$chave]['busca'] = mb_strtolower($grupo['nome']).' '.($primeiro?->documento() ?? '');

        // Destino que a parte assina e que saiu da cobertura continua listado: sem a linha, a
        // assinatura vira cobrança sem interruptor para desligar.
        $linhas = $destinos;
        foreach ($grupo['itens'] as $par => $v) {
            if (! in_array($par, $chavesCobertas, true)) {
                $linhas[] = [
                    'chave' => $par,
                    'rotulo' => \App\Support\Monitoramento\TribunalCnj::sigla($v->tribunal).' — '.$v->grau.'º grau',
                    'descricao' => 'fora da cobertura atual',
                ];
            }
        }
        $porParte[$chave]['linhas'] = $linhas;
    }

    // Ordem alfabética: a carteira é consultada por NOME ("cadê o fulano?"), nunca por ordem de
    // contratação — que é o que vinha do banco (`orderByDesc('id')`).
    uasort($porParte, fn ($a, $b) => strcmp($a['nome'], $b['nome']));

    // O compromisso mensal INTEIRO da carteira. É a pergunta de dinheiro da tela, e antes só dava
    // para respondê-la somando bloco por bloco na mão.
    $carteiraMensal = array_sum(array_column($porParte, 'mensal'));
    $carteiraItens = array_sum(array_map(fn ($g) => count($g['itens']), $porParte));
    $carteiraPausadas = array_sum(array_column($porParte, 'pausadas'));
    $pausadasSaldo = 0;
    foreach ($porParte as $grupo) {
        $pausadasSaldo += count(array_filter($grupo['itens'], fn ($v) => $v->pausada_motivo === 'saldo'));
    }
@endphp

<div class="min-h-screen bg-gray-100">
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
    @include('autenticado.processos._vigilancia-tjsp-painel', ['vigilanciasTjsp' => $vigilancias ?? collect()])

    {{-- Molde do cartão de espera e o lugar onde ele nasce. Fica ANTES do header: a varredura de
         linha de base começa no instante da contratação, e a espera é a primeira coisa que a
         pessoa precisa ver ao voltar do modal — não algo abaixo da lista.
         Spec: docs/plataforma/design-system/progresso-card.md --}}
    <x-progresso-card-molde />
    <div id="vigilancia-espera"></div>

    {{-- ── HEADER ────────────────────────────────────────────────────────────────────────
         Faixa NAVY (#1e4679) — mesma âncora de `processos/index`, `processos/show` e do acervo.
         Spec: docs/plataforma/design-system/README.md §Faixa NAVY no cabeçalho da tela --}}
    <div class="rounded overflow-hidden mb-4">
        <div class="px-4 py-3 flex flex-wrap items-start justify-between gap-3"
             style="background-color: var(--ui-action)">
            <div class="min-w-0">
                <h1 class="text-lg sm:text-xl font-bold text-white">Vigilância de partes</h1>
                {{-- 12px é o subtítulo canônico (README §Página) e o que mantém a faixa nos 70px
                     de `processos/index`. O motivo de ela ter sido 14px — "em cinza claro lia como
                     legenda de rodapé" — some sobre o navy: aqui o contraste é da faixa. --}}
                <p class="text-sm max-w-3xl mt-0.5" style="color: #bfd4ec">
                    Descobre processo <strong class="text-white">novo</strong> contra seus clientes &mdash; o
                    que o monitoramento de processo, por definição, não vê.
                </p>
            </div>
            {{-- A MESMA fileira de ações das outras duas telas do produto — aqui só com a
                 cobertura: a vigilância assina PARTE, não cadastra processo. O atalho é fixo
                 porque "vocês pegam o meu estado?" reaparece a cada visita e não pode depender de
                 rolar até a faixa. Só o controle de abertura é desta view. --}}
            <x-processos.acoes-cabecalho :busca="false" :monitorar="false"
                                         cobertura-acao="vigilanciaCobertura(true)" />
        </div>
    </div>

    @unless($habilitada)
        <div class="mb-4 px-4 py-3 rounded text-sm leading-relaxed"
             style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
            <strong>Ainda não disponível para contratação.</strong>
            O motor está pronto e rodando em testes; o preço final ainda está sendo fechado com o
            custo real de cada varredura. Preferimos não vender antes de saber o número — subir
            preço com cliente dentro é a pior hora.
        </div>
    @endunless

    {{-- ═══ Cobertura — antes do preço, sempre; detalhe no modal ═══
         A cobertura continua CONTEÚDO (requisito bloqueante da feature), mas em faixa de duas
         linhas em vez de dois cards: a lista de tribunais é leitura de UMA vez, e ocupando meia
         tela ela empurrava a carteira vigiada — a parte da tela que se usa todo dia — para baixo
         da dobra. O que não pode sair da vista é o LIMITE, não o inventário: por isso a faixa
         carrega as siglas, o "N de 27" e a ressalva de amostragem, e o modal guarda o resto. --}}
    <x-faixa-cobertura :tribunais="$cobertura" acao="vigilanciaCobertura(true)">
        <strong>Ação fora desta lista não será detectada.</strong>
        São {{ count($cobertura) }} de 27 tribunais estaduais — é amostragem, não garantia de
        completude.
    </x-faixa-cobertura>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">

        <div class="lg:col-span-2 space-y-4">

            {{-- ═══ Assinaturas ativas ═══ --}}
            <div class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-2">
                    <span class="text-base font-semibold text-gray-900">Partes vigiadas</span>
                    <span class="text-sm font-semibold text-gray-500 bg-gray-200 px-2 py-0.5 rounded">{{ count($porParte) }}</span>
                </div>
                @if(empty($porParte))
                    {{-- Estado vazio com a AÇÃO junto: "Nenhuma parte vigiada." sozinho é um beco —
                         o botão de contratar mora na coluna lateral, que no celular vem depois de
                         toda a lista. --}}
                    <div class="px-4 py-12 text-center">
                        <div class="w-12 h-12 mx-auto mb-3 rounded-full flex items-center justify-center"
                             style="background-color: var(--ui-tint-action-bg)">
                            <svg class="w-6 h-6" style="color: var(--ui-action)" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M1.5 12S5 5 12 5s10.5 7 10.5 7-3.5 7-10.5 7S1.5 12 1.5 12Z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                        </div>
                        <p class="text-base font-semibold text-gray-900">Nenhuma parte vigiada ainda</p>
                        <p class="text-sm text-gray-600 mt-1 leading-relaxed max-w-sm mx-auto">
                            Escolha as partes e os tribunais onde quer ser avisado de processo novo.
                        </p>
                        @if($habilitada)
                            <button type="button" onclick="vigilanciaModal(true)"
                                    class="auth-control inline-flex items-center mt-4 rounded font-medium text-white hover:opacity-90"
                                    style="background-color: var(--ui-action)">
                                Escolher partes e tribunais
                            </button>
                        @endif
                    </div>
                @else
                    {{-- Barra da carteira: o compromisso MENSAL inteiro e o filtro. O total só
                         existia bloco a bloco — para saber quanto a vigilância custa por mês o
                         usuário tinha que abrir tudo e somar na mão. --}}
                    <div class="px-4 py-3 border-b border-gray-200 flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                        <span class="min-w-0 flex items-baseline flex-wrap gap-x-2 gap-y-1">
                            <span class="text-base text-gray-500"><span class="font-bold text-gray-900" id="vigilancia-carteira-total">R$ {{ number_format($carteiraMensal, 2, ',', '.') }}</span><span class="text-sm">/mês no total</span></span>
                            <span class="text-sm text-gray-500">·
                                <span id="vigilancia-carteira-itens">{{ $carteiraItens }}</span> {{ $carteiraItens === 1 ? 'assinatura' : 'assinaturas' }}
                            </span>
                            {{-- Contratado × pago: a soma dos `preco_mensal` é compromisso, não
                                 fatura. Assinatura nova ainda não teve ciclo e vigilância pausada
                                 por saldo não cobra o mês parado — sem esta linha o usuário lia o
                                 compromisso como se fosse o débito do mês. --}}
                            <span class="text-sm text-gray-500">·
                                <span class="font-semibold text-gray-700">{{ \App\Support\Dinheiro::brl($gastoVigilancia30 ?? 0) }}</span>
                                pagos nos últimos 30 dias
                            </span>
                            @if($carteiraPausadas > 0)
                                <span class="px-2 py-0.5 rounded text-sm font-semibold text-white"
                                      style="background-color: #b45309">
                                    {{ $carteiraPausadas }} pausada{{ $carteiraPausadas === 1 ? '' : 's' }}
                                </span>
                            @endif
                        </span>
                        @if(count($porParte) >= 6)
                            <input type="text" id="vigilancia-filtro-vigiadas"
                                   oninput="vigilanciaFiltrarVigiadas(this.value)" placeholder="Filtrar parte vigiada…"
                                   class="auth-control text-sm border border-gray-300 rounded bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        @endif
                    </div>

                    @if($pausadasSaldo > 0)
                        {{-- Pausa por saldo é o único estado em que o usuário PAGA a expectativa e
                             não recebe a varredura. Descobrir isso pelo silêncio seria o pior jeito
                             de saber — então o caminho da recarga fica aqui, não escondido no item. --}}
                        <div class="px-4 py-3 text-sm leading-relaxed"
                             style="background-color: var(--ui-tint-amber-bg); border-bottom: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
                            <strong>{{ $pausadasSaldo }} {{ $pausadasSaldo === 1 ? 'vigilância pausada' : 'vigilâncias pausadas' }} por saldo.</strong>
                            Enquanto estiver pausada, não varremos e você não é avisado de processo novo.
                            <a href="{{ route('app.saldo') }}" data-link class="underline font-medium">Recarregar saldo</a>
                        </div>
                    @endif

                    {{-- Carteira vigiada cresce por parte × tribunal: sem teto de altura, a tela
                         inteira vira uma rolagem só e o painel de contratação some do campo de visão.
                         Altura em `style`: classe arbitrária do Tailwind não existe no CSS servido. --}}
                    <ul class="divide-y divide-gray-100" style="max-height: 40rem; overflow-y: auto">
                        @foreach($porParte as $chave => $grupo)
                            <li data-parte-bloco data-chave="{{ $chave }}" data-busca="{{ $grupo['busca'] }}">
                                {{-- Hierarquia de TRÊS níveis, não cinco linhas do mesmo cinza: nome
                                     (14px, escuro) · onde se vigia (chips) · a linha de estado
                                     (12px). O valor mensal sai do meio do texto e vira número à
                                     direita — é a coluna que o olho percorre quando a pergunta é
                                     "quanto isto me custa". --}}
                                <button type="button" onclick="vigilanciaExpandir(this)" aria-expanded="false"
                                        class="w-full px-4 py-4 flex items-start justify-between gap-4 text-left hover:bg-gray-50 transition-colors">
                                    <span class="min-w-0 flex-1">
                                        <span class="flex items-center flex-wrap gap-x-2 gap-y-1">
                                            <span class="text-sm font-semibold text-gray-900 leading-snug break-words">{{ $grupo['nome'] }}</span>
                                            @if($grupo['pausadas'] > 0)
                                                <span class="px-2 py-0.5 rounded text-sm font-semibold text-white"
                                                      style="background-color: #b45309">
                                                    {{ $grupo['pausadas'] }} pausada{{ $grupo['pausadas'] === 1 ? '' : 's' }}
                                                </span>
                                            @endif
                                        </span>
                                        @if($grupo['documento'])
                                            <span class="block text-sm text-gray-500 font-mono mt-0.5">{{ $grupo['documento'] }}</span>
                                        @endif

                                        {{-- ONDE se vigia, à vista. Contar "2 tribunais/graus" diz o
                                             tamanho da conta; a sigla diz o alcance — que é o produto.
                                             Sigla e não o segmento CNJ: "8.26 · 8.19" não diz nada. --}}
                                        <span data-parte-chips class="flex flex-wrap items-center gap-1.5 mt-2">
                                            @foreach($grupo['chips'] as $chip)
                                                {{-- Com achados o chip é LINK para o acervo daquele
                                                     tribunal e grau; sem achados continua sendo um
                                                     rótulo, porque clicar levaria a uma tela vazia
                                                     sem explicação — que lê como defeito. --}}
                                                @php
                                                    $estiloChip = $chip['pausada']
                                                        ? 'background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)'
                                                        : 'background-color: var(--ui-tint-action-bg); border: 1px solid var(--ui-tint-action-border); color: var(--ui-action)';
                                                @endphp
                                                @if($chip['achados'] > 0)
                                                    <a href="{{ $chip['url'] }}" data-link
                                                       title="Ver no acervo os {{ $chip['achados'] }} processo(s) deste tribunal e grau"
                                                       class="px-2 py-1 rounded text-sm font-semibold hover:opacity-80"
                                                       style="{{ $estiloChip }}">
                                                        {{ $chip['rotulo'] }}
                                                        <span class="font-normal opacity-70">· {{ $chip['achados'] }}</span>
                                                    </a>
                                                @else
                                                    <span class="px-2 py-1 rounded text-sm font-semibold" style="{{ $estiloChip }}">
                                                        {{ $chip['rotulo'] }}
                                                    </span>
                                                @endif
                                            @endforeach
                                        </span>

                                        {{-- Vigilância que dá certo fica CALADA: sem esta data,
                                             "nada apareceu" e "nunca rodou" são a mesma tela. --}}
                                        <span class="block text-sm text-gray-500 mt-2 leading-relaxed">
                                            <span data-parte-resumo>{{ count($grupo['itens']) }} {{ count($grupo['itens']) === 1 ? 'tribunal/grau' : 'tribunais/graus' }} · R$ {{ number_format($grupo['mensal'], 2, ',', '.') }}/mês</span>
                                            <span class="text-gray-300 px-1">|</span>
                                            @if($grupo['achados'] > 0)
                                                {{ $grupo['achados'] }} {{ $grupo['achados'] === 1 ? 'processo encontrado' : 'processos encontrados' }}
                                            @else
                                                {{ $grupo['tem_tjsp'] ? 'Verificação parcial; não comprova ausência de ações.' : 'Nenhum processo encontrado ainda' }}
                                            @endif
                                            <span class="text-gray-300 px-1">|</span>
                                            @if($grupo['ultima'])
                                                {{ $grupo['tem_tjsp'] ? 'Última tentativa de verificação em' : 'Última verificação em' }} {{ $grupo['ultima']->format('d/m/Y') }} às {{ $grupo['ultima']->format('H:i') }}
                                            @else
                                                Aguardando a primeira verificação
                                            @endif
                                        </span>
                                    </span>

                                    {{-- Ação TEXTUAL, não seta solta: o chevron sozinho não diz o que
                                         há atrás dele (design system, "colapsado precisa de
                                         affordance"). --}}
                                    <span data-parte-seta class="shrink-0 mt-0.5 text-sm font-medium whitespace-nowrap"
                                          style="color: var(--ui-action)">Ver tribunais ▾</span>
                                </button>

                                {{-- Os tribunais da parte moram AQUI dentro: ligar e desligar acervo é
                                     manutenção da assinatura que já existe, não uma nova compra em
                                     lote. Cada caixa é uma assinatura mensal — por isso confirma. --}}
                                <div data-parte-painel class="hidden px-4 pb-4">
                                    <p class="text-sm text-gray-500 mb-2 leading-relaxed">
                                        {{-- A faixa é dos DESTINOS, não só das cadências: o mesmo "todo dia útil"
                                             custa R$ 7,00 no tribunal lido pela InfoSimples e nada no de robô
                                             próprio quando o plano cobre. Citar só a cadência escondia metade
                                             da variação. --}}
                                        Ligue ou desligue onde esta parte é vigiada. Cada tribunal e grau é uma
                                        assinatura mensal — @if($precoMax <= 0) hoje <strong>grátis no seu
                                        plano</strong>, em qualquer tribunal e frequência.@else de
                                        {{ $rotuloPreco($precoMin) }} a {{ $rotuloPreco($precoMax) }}/mês,
                                        conforme o tribunal e a frequência.@endif
                                    </p>
                                    <div class="border border-gray-200 rounded divide-y divide-gray-100">
                                        @foreach($grupo['linhas'] as $linha)
                                            @php $assinatura = $grupo['itens'][$linha['chave']] ?? null; @endphp
                                            <label class="flex items-center gap-3 px-3 py-2.5 hover:bg-gray-50 cursor-pointer">
                                                <input type="checkbox" data-vig-item
                                                       data-parte="{{ $chave }}" data-destino="{{ $linha['chave'] }}"
                                                       data-id="{{ $assinatura?->id }}"
                                                       data-preco="{{ $assinatura ? $precoDaAssinatura($assinatura) : $precoDoDestino($linha['chave']) }}"
                                                       data-nome="{{ $grupo['nome'] }}" data-rotulo="{{ $linha['rotulo'] }}"
                                                       @checked($assinatura) @disabled(! $habilitada)
                                                       onchange="vigilanciaAlternarTribunal(this)"
                                                       class="shrink-0 rounded border-gray-300">
                                                <span class="min-w-0 flex-1">
                                                    <span class="block text-sm text-gray-900 font-medium leading-snug">{{ $linha['rotulo'] }}</span>
                                                    <span data-item-estado class="block text-sm text-gray-500 leading-snug mt-0.5">
                                                        @if($assinatura)
                                                            R$ {{ number_format($precoDaAssinatura($assinatura), 2, ',', '.') }}/mês · {{ $rotuloCadencia($assinatura->frequencia_dias) }}
                                                            @if($assinatura->pausada_motivo === 'saldo')
                                                                · pausada por saldo
                                                            @elseif($assinatura->pausada_motivo === 'cobertura')
                                                                · tribunal indisponível
                                                            @elseif(app(\App\Services\Monitoramento\EstadoVigilanciaTjsp::class)->apresentar($assinatura))
                                                                · verificação parcial; consulte acervos e datas acima
                                                            @elseif($assinatura->ultima_varredura_em)
                                                                · última verificação {{ $assinatura->ultima_varredura_em->format('d/m/Y H:i') }}
                                                            @endif
                                                        @else
                                                            @php $precoSeLigar = $precoDoDestino($linha['chave']); @endphp
                                                            {{ $rotuloPreco($precoSeLigar) }}@if($precoSeLigar > 0)/mês @endif se ligar
                                                            ({{ $rotuloCadencia($cadenciaPadrao) }})
                                                        @endif
                                                    </span>
                                                </span>
                                                {{-- Selo do estado à direita: numa lista de caixas,
                                                     "pausada por saldo" perdido no meio do texto de
                                                     preço passa batido — e é exatamente o estado em
                                                     que o usuário acha que está sendo vigiado. --}}
                                                <span data-item-selo class="shrink-0 px-2 py-1 rounded text-sm font-semibold"
                                                      @if(! $assinatura)
                                                          style="background-color: var(--ui-surface-muted); border: 1px solid var(--ui-border-soft); color: var(--ui-text-muted)"
                                                      @elseif($assinatura->pausada_motivo)
                                                          style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)"
                                                      @else
                                                          style="background-color: var(--ui-tint-green-bg); border: 1px solid var(--ui-tint-green-border); color: var(--ui-tint-green-text)"
                                                      @endif>
                                                    @if(! $assinatura)
                                                        desligado
                                                    @elseif($assinatura->pausada_motivo === 'saldo')
                                                        pausada
                                                    @elseif($assinatura->pausada_motivo)
                                                        indisponível
                                                    @else
                                                        vigiando
                                                    @endif
                                                </span>
                                                {{-- Trocar de ritmo é ação PRÓPRIA, não
                                                     cancelar+reassinar: reassinar cobraria um ciclo
                                                     inteiro na hora e apagaria a linha de base do
                                                     acervo — quem quer pagar menos pagaria mais
                                                     para chegar lá.
                                                     Irmão do selo, nunca dentro dele: lá o select
                                                     herdava o fundo verde e a borda do badge.
                                                     `stopPropagation` porque ele vive dentro do
                                                     <label> do checkbox — sem isso, abrir a lista
                                                     alternaria a assinatura. --}}
                                                @if($assinatura)
                                                    <select data-item-cadencia data-id="{{ $assinatura->id }}"
                                                            data-anterior="{{ (int) $assinatura->frequencia_dias }}"
                                                            onclick="event.stopPropagation()"
                                                            onchange="vigilanciaTrocarCadencia(this)"
                                                            @disabled(! $habilitada)
                                                            aria-label="Frequência de verificação de {{ $linha['rotulo'] }}"
                                                            class="shrink-0 text-sm border border-gray-300 rounded py-1 pl-2 pr-6 bg-white text-gray-700">
                                                        {{-- Preço do DESTINO desta assinatura, não da tabela geral: trocar
                                                             a cadência de um TJSP (robô próprio) e de um TJRJ (InfoSimples)
                                                             leva a mensalidades diferentes, e o select é onde o usuário
                                                             decide. --}}
                                                        @foreach($cadencias as $cadencia)
                                                            <option value="{{ $cadencia['dias'] }}"
                                                                    @selected((int) $assinatura->frequencia_dias === $cadencia['dias'])>
                                                                {{ $cadencia['rotulo'] }} — {{ $rotuloPreco($precoDoDestino($linha['chave'], $cadencia['dias'])) }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                @endif
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            </li>
                        @endforeach
                        {{-- Filtro sem resultado precisa DIZER que não achou: lista vazia parece
                             carteira apagada, e aqui isso é susto de dinheiro. --}}
                        <li id="vigilancia-vigiadas-vazio" class="hidden px-4 py-8 text-sm text-gray-500 text-center">
                            Nenhuma parte vigiada com esse termo.
                        </li>
                    </ul>
                @endif
            </div>
        </div>

        {{-- ═══ Contratar ═══ --}}
        <aside class="lg:col-span-1 space-y-4">
            <div class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-base font-semibold text-gray-900">Vigiar partes em lote</span>
                </div>
                <div class="px-4 py-4 space-y-4">
                    {{-- O preço é a CADÊNCIA. Mostrar a tabela inteira aqui (e não só o valor
                         escolhido) é o que permite ao usuário entender por que custa o que custa:
                         cada linha é uma quantidade de verificações no mês. --}}
                    <div>
                        <p class="text-sm text-gray-500 mb-2 leading-relaxed">
                            <span class="block font-semibold text-gray-900">Inclusão do plano: verificação semanal</span>
                            <span class="block" data-cota-partes-painel>{{ $contadorSemanal }}</span>
                            <span class="block">Cada vaga = cliente × tribunal × grau, em fontes elegíveis.</span>
                            Preço das demais frequências por parte, em cada tribunal e grau
                            {{-- Duas coisas mexem no preço e as duas precisam estar escritas aqui: o
                                 PLANO (degrau R$ 7 · 6 · 5, e zero no Corporativo) e o TRIBUNAL (robô
                                 próprio não custa chamada). Sem a segunda, este card imprimia a tabela
                                 paga como se fosse a conta de todo mundo. --}}
                            <span class="text-gray-500">· no seu plano, varia por tribunal</span>
                        </p>
                        {{-- A linha escolhida usa o par navy do design system (borda #1e4679 +
                             fundo #f5f9fd), não um cinza a mais: numa tabela de 4 preços quase
                             iguais, `bg-gray-50` não distinguia nada. --}}
                        <ul class="border border-gray-200 rounded divide-y divide-gray-100 overflow-hidden">
                            @foreach($cadencias as $cadencia)
                                <li class="flex items-center justify-between gap-2 px-3 py-2.5"
                                    @if($cadencia['dias'] === $cadenciaPadrao)
                                        style="background-color: var(--ui-tint-action-bg); box-shadow: inset 3px 0 0 var(--ui-action)"
                                    @endif>
                                    @php [$liMin, $liMax] = $faixaCadencia($cadencia['dias'], (float) $cadencia['preco']); @endphp
                                    <span class="text-sm {{ $cadencia['dias'] === $cadenciaPadrao ? 'font-semibold text-gray-900' : 'text-gray-700' }}">{{ $cadencia['rotulo'] }}</span>
                                    <span class="text-sm text-gray-900 font-bold shrink-0 whitespace-nowrap">
                                        @if($liMin === $liMax)
                                            {{-- "grátis/mês" é ruído: de graça não tem periodicidade. --}}
                                            {{ $rotuloPreco($liMax) }}@if($liMax > 0)<span class="text-sm font-normal text-gray-500">/mês</span>@endif
                                        @else
                                            {{ $rotuloPreco($liMin) }}<span class="text-sm font-normal text-gray-500"> a </span>{{ $rotuloPreco($liMax) }}<span class="text-sm font-normal text-gray-500">/mês</span>
                                        @endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                        {{-- No plano AO CUSTO a explicação é OUTRA, e é a melhor que temos: o preço
                             não é tabela, é repasse. Quem paga R$ 3.000/mês precisa ver isso na hora
                             de contratar, não descobrir num comparativo de planos. --}}
                        @if(($aoCusto ?? false))
                            <p class="text-sm mt-2 leading-relaxed px-3 py-2 rounded"
                               style="background-color: var(--ui-tint-action-bg); border: 1px solid var(--ui-tint-action-border); color: var(--ui-text)">
                                <strong>No seu plano a vigilância é repasse.</strong> Você paga o que a consulta
                                custa e nada além: <strong>nada</strong> nos tribunais que lemos direto do portal,
                                e o preço da fonte nos demais — {{ $rotuloPreco($precoMax) }}/mês no mais caro que
                                você pode marcar, na cadência escolhida.
                            </p>
                        @endif
                        {{-- A faixa sem explicação vira suspeita: "grátis a R$ 7,00" faz o usuário
                             procurar a pegadinha. Só aparece quando há faixa — e nunca junto da frase
                             do repasse acima, que já explica por que os números diferem. --}}
                        @if($precoMin !== $precoMax && ! ($aoCusto ?? false))
                            <p class="text-sm text-gray-500 mt-2 leading-relaxed">
                                O tribunal decide: onde lemos o acervo com robô próprio a verificação não
                                tem custo de consulta, e a vigilância sai {{ $precoMin <= 0 ? 'de graça' : 'mais barata' }} no seu plano.
                                O valor exato de cada tribunal aparece na linha dele ao escolher.
                            </p>
                        @endif
                        <p class="text-sm text-gray-500 mt-2 leading-relaxed">
                            Escolhida: <strong id="vigilancia-cadencia-eco" class="text-gray-800">{{ $rotuloCadencia($cadenciaPadrao) }}</strong>
                            · Seu saldo: <strong class="text-gray-800">R$ {{ number_format((float) $saldo, 2, ',', '.') }}</strong>
                        </p>
                    </div>

                    @if(empty($partes))
                        {{-- Parte sem documento não entra na lista: nome não é chave de consulta. --}}
                        <p class="text-sm text-gray-500 leading-relaxed">
                            Nenhum cliente ou participante com CPF/CNPJ cadastrado.
                        </p>
                    @endif

                    {{-- As duas listas moram no MODAL: com dezenas de partes × tribunais elas
                         empurravam a página inteira para baixo e a conta do lote — a informação que
                         decide a compra — saía do campo de visão. --}}
                    <button type="button" onclick="vigilanciaModal(true)" @disabled(! $habilitada)
                            class="auth-control w-full inline-flex items-center justify-center rounded font-medium border transition-colors {{ $habilitada ? 'border-gray-300 text-gray-700 hover:bg-gray-50' : 'border-gray-200 text-gray-500 cursor-not-allowed' }}">
                        Escolher partes e tribunais
                    </button>

                    {{-- A conta do lote, ao vivo: o usuário vê o recorrente ANTES de clicar, não
                         depois de 40 assinaturas criadas. --}}
                    <div id="vigilancia-resumo" class="px-3 py-2.5 rounded text-sm leading-relaxed"
                         style="background-color: var(--ui-surface-muted); border: 1px solid var(--ui-border-soft); color: var(--ui-text-soft)">
                        Nenhuma combinação selecionada.
                    </div>

                    {{-- Ação principal em navy `#1e4679`, a cor de ação do design system desde
                         2026-08-16 — o `bg-gray-800` daqui era o padrão anterior e, ao lado da
                         logo, lia como preto sujo em vez de cor.
                         onclick inline: padrão do design system para interação nova (o nginx serve
                         os .js com 1h de cache e listener novo em arquivo ficaria inerte). --}}
                    <button type="button" id="vigilancia-botao" onclick="vigilanciaAssinarLote(this)" @disabled(! $habilitada)
                            class="auth-control w-full inline-flex items-center justify-center rounded font-medium text-white transition-opacity {{ $habilitada ? 'hover:opacity-90' : 'cursor-not-allowed' }}"
                            style="background-color: {{ $habilitada ? 'var(--ui-action)' : '#9ca3af' }}">
                        {{ $habilitada ? 'Vigiar as partes selecionadas' : 'Em breve' }}
                    </button>
                </div>
            </div>

            <p class="text-sm text-gray-500 leading-relaxed">
                Serviço auxiliar de acompanhamento. Não substitui a consulta ao Diário de Justiça
                nem ao sistema do tribunal, e não constitui aviso oficial de citação ou prazo.
            </p>
        </aside>
    </div>
</div>

{{-- ═══ Modal de seleção ═══
     Fica FORA da coluna, no fim do documento: a cobertura precisa continuar aparecendo antes do
     preço na ordem do documento, e um modal no meio do fluxo empurraria a leitura. --}}
{{-- ⚠️ Todas as alturas são `style` inline, não classe Tailwind: `max-h-[46vh]` e companhia NÃO
     existem no CSS servido (Tailwind só compila classe que já viu), e sem cap o card cresce até o
     tamanho do conteúdo — foi o que fez este modal virar uma parede. --}}
<style>
    /* No celular as duas listas empilham: com 34vh cada, a segunda nascia fora da área visível e
       "Onde vigiar" parecia não existir. Media query em <style> porque variante responsiva de
       valor arbitrário também precisaria de build do Tailwind. */
    @media (max-width: 639px) {
        /* Rolagem ÚNICA: a lista tinha altura fixa e barra própria DENTRO do corpo rolável do
           modal. No dedo isso é loteria — o toque ora rola a lista, ora o modal, e nas bordas
           não rola nada. Sem altura fixa, quem rola é só o corpo. */
        [data-vigilancia-lista] { max-height: none !important; min-height: 0 !important; overflow: visible !important }

        /* Uma lista por vez. Empilhadas, "Onde vigiar" nascia depois de 28 partes: quem não
           rolasse até lá comprava nada e não entendia por quê — a seleção exige as DUAS. */
        #vigilancia-modal[data-aba="partes"] [data-vig-painel="destinos"],
        #vigilancia-modal[data-aba="destinos"] [data-vig-painel="partes"] { display: none }

        #vigilancia-modal[data-aba="partes"] [data-vig-aba="partes"],
        #vigilancia-modal[data-aba="destinos"] [data-vig-aba="destinos"] {
            background-color: var(--ui-action-solido); border-color: var(--ui-action); color: #fff;
        }
    }

    /* ── Linha marcada se anuncia sozinha ──
       CSS puro no <style> da view, não utility: `:has()` não existe como classe do Tailwind e
       classe inédita exigiria `npm run build`. Onde `:has()` não houver suporte a linha só não
       pinta — a caixa marcada continua sendo a verdade. Fundo `#f5f9fd` + faixa navy é o par de
       "linha selecionada" do design system; sem ele, 3 marcadas entre 28 partes não se achavam. */
    .vig-linha:has(input:checked) {
        background-color: var(--ui-tint-action-bg);
        box-shadow: inset 3px 0 0 var(--ui-action);
    }
    .vig-linha:has(input:checked) .vig-linha-nome { color: var(--ui-action); font-weight: 600 }

    /* Cartão de cadência: o preço é a decisão, então ele cresce e o resto recua. O estado marcado
       vem por ESTILO INLINE (`vigilanciaEscolherCadencia`), que vence esta regra de propósito. */
    .vig-cadencia { transition: border-color .12s, background-color .12s, box-shadow .12s }
    .vig-cadencia:hover { box-shadow: 0 1px 3px rgba(30, 70, 121, .12) }
    .vig-selo { opacity: 0; transition: opacity .12s }
    .vig-cadencia:has(input:checked) .vig-selo { opacity: 1 }

    /* Rolagem das listas sem a barra cinza do sistema dentro de um card branco — o mesmo
       tratamento da sidebar. Quem avisa que há mais é a lista cortando na borda do card. */
    [data-vigilancia-lista] { scrollbar-width: thin; scrollbar-color: #cbd5e1 transparent }
    [data-vigilancia-lista]::-webkit-scrollbar { width: 6px }
    [data-vigilancia-lista]::-webkit-scrollbar-thumb { background: var(--ui-tint-action-bg); border-radius: 3px }
    [data-vigilancia-lista]::-webkit-scrollbar-track { background: transparent }

    /* Mesma anatomia dos modais de cobertura e busca: cabeçalho destacado, identificação
       lateral e catálogo em cards. Os seletores de estado continuam sob o controlador da tela. */
    #vigilancia-modal > div > div:first-child { padding: 20px 24px; background: var(--ui-action-solido) !important; }
    #vigilancia-modal-titulo { font-size: 24px; line-height: 1.25; }
    #vigilancia-modal-titulo + p { margin-top: 8px; color: #d4e2f3 !important; }
    #vigilancia-modal > div > div:first-child > button { width: 44px; height: 44px; margin: 0; border: 1px solid #ffffff45; border-radius: 6px; color: white !important; }
    .vig-frequencia { padding: 20px 24px; }
    .vig-passo { width: 24px; height: 24px; border-radius: 50%; background: var(--ui-action-solido); color: white; font-size: 14px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .vig-selecao { display: grid; grid-template-columns: 320px minmax(0, 1fr); gap: 0; padding: 0; }
    #vigilancia-modal [data-vig-painel] { border: 0; border-radius: 0; padding: 20px 24px; }
    #vigilancia-modal [data-vig-painel="partes"] { background: var(--ui-surface-muted); border-right: 1px solid var(--ui-border); }
    .vig-selecao-cabecalho { padding: 0 0 12px; flex-wrap: wrap; background: transparent; border: 0; }
    .vig-selecao-cabecalho > h3 { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; font-size: 16px; color: var(--ui-text); }
    #vigilancia-modal [data-vig-painel="partes"] [data-vigilancia-lista] { margin-top: 12px; border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface); }
    #vigilancia-filtro { font-size: 16px; }
    #vigilancia-modal .vig-linha-nome { font-size: 16px; white-space: normal; overflow-wrap: anywhere; }
    #vigilancia-modal input[type="checkbox"] { width: 18px; height: 18px; accent-color: var(--ui-action-solido); }
    #vigilancia-modal .vig-linha:focus-within, #vigilancia-modal .vig-cadencia:focus-within { outline: 2px solid var(--ui-action); outline-offset: -2px; }
    .vig-tribunais { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); align-content: start; gap: 10px; padding: 2px 3px 12px; scrollbar-gutter: stable; }
    #vigilancia-modal .vig-tribunais .vig-linha { flex-wrap: wrap; align-content: start; border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface); }
    #vigilancia-modal .vig-tribunais .vig-linha:has(input:checked) { border-color: var(--ui-action); background: var(--ui-tint-action-bg); }
    .vig-tribunais .vig-linha > span:nth-of-type(1) { flex-basis: calc(100% - 32px); }
    .vig-tribunais .vig-linha > span:nth-of-type(1) > span { white-space: normal; overflow-wrap: anywhere; }
    .vig-tribunais [data-destino-preco] { width: 100%; border-top: 1px solid var(--ui-border); padding-top: 10px; text-align: right; }
    #vigilancia-modal [data-vigilancia-lista] { overscroll-behavior: contain; }
    #vigilancia-resumo-modal { padding: 10px 12px; border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface); }
    #vigilancia-botao-modal { background: var(--ui-action-solido) !important; white-space: normal; }
    @media (min-width: 640px) and (max-width: 899px) {
        .vig-selecao { grid-template-columns: 280px minmax(0, 1fr); }
        .vig-tribunais { grid-template-columns: minmax(0, 1fr); }
    }
    @media (max-width: 639px) {
        #vigilancia-modal > div > div:first-child, .vig-frequencia { padding: 16px; }
        #vigilancia-modal-titulo { font-size: 20px; }
        .vig-selecao { grid-template-columns: minmax(0, 1fr); padding: 16px; gap: 16px; }
        #vigilancia-modal [data-vig-painel] { padding: 0; }
        #vigilancia-modal [data-vig-painel="partes"] { border: 0; background: transparent; }
        .vig-tribunais { grid-template-columns: minmax(0, 1fr); }
        #vigilancia-modal [data-vig-aba], #vigilancia-modal .vig-linha { min-height: 44px; }
    }
</style>
{{-- Chrome do componente canônico (`x-modal-painel`): a faixa navy, a folha no celular, o corpo
     rolável e o rodapé fixo são os mesmos das telas de processos. O que continua desta tela é o
     CONTROLADOR — `vigilanciaCaixa` coordena as três caixas (esta, a cobertura e a confirmação),
     devolve o scroll do corpo e desloca sobre a sidebar, então o componente entra em modo externo
     (`fechar`) e não registra o Esc dele. O corpo vai no slot `corpo`, sem padding: as faixas
     internas (frequência, abas, listas) desenham de ponta a ponta. --}}
<x-modal-painel id="vigilancia-modal" data-aba="partes"
                titulo="Escolher partes e tribunais"
                subtitulo="Escolha a frequência, as partes e os tribunais para acompanhar novos processos."
                largura="960px"
                fechar="vigilanciaModal(false)"
                :fundo="false"
                onclick="vigilanciaModalFundo(event)">

    <x-slot:corpo>

            {{-- ── Frequência: é ela que define o preço ──
                 Continua no topo e em cartão: as quatro opções e os quatro preços precisam estar à
                 vista de uma vez — é a tabela de preços, não uma preferência. --}}
            <div class="vig-frequencia border-b border-gray-200" style="background-color: var(--ui-surface)">
                <div class="flex items-baseline justify-between gap-3 mb-2.5">
                    <span class="flex items-center gap-2 text-base font-semibold text-gray-900">
                        <span class="vig-passo" aria-hidden="true">1</span>
                        <span class="sm:hidden">Frequência</span>
                        <span class="hidden sm:inline">Com que frequência verificamos</span>
                    </span>
                    <span class="text-sm text-gray-500 hidden sm:inline">por parte, em cada tribunal e grau</span>
                    <span class="text-sm text-gray-500 sm:hidden">valores por mês</span>
                </div>
                <p class="text-sm text-gray-600 mb-3" data-cota-partes-modal><strong>{{ $contadorSemanal }}</strong> no plano, com verificação semanal, a cada 7 dias. Cada vaga cobre cliente × tribunal × grau em fontes elegíveis.</p>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                    @foreach($cadencias as $cadencia)
                        @php
                            // Mesma faixa do card lateral, mesmo helper: card e modal divergirem em um
                            // centavo é o bastante para o usuário parar de confiar na conta.
                            [$cadMin, $cadMax] = $faixaCadencia($cadencia['dias'], (float) $cadencia['preco']);
                            // O preço POR VERIFICAÇÃO é o que torna as quatro linhas comparáveis: soltos,
                            // "R$ 4,50" e "R$ 1,00" parecem caro e barato, quando na verdade a diária é a
                            // mais barata por trabalho entregue (R$ 0,21 contra R$ 1,00). Sem esta linha o
                            // usuário escolhe pelo número menor, que é o pior negócio dos quatro.
                            $porVerificacao = $cadMax / max(1, $cadencia['varreduras']);
                        @endphp
                        <label class="vig-cadencia relative px-2 sm:px-3 py-2 sm:py-3 rounded-lg border bg-white cursor-pointer text-center {{ $cadencia['dias'] === $cadenciaPadrao ? '' : 'border-gray-200 hover:border-gray-300' }}"
                               data-cadencia-opcao="{{ $cadencia['dias'] }}"
                               @if($cadencia['dias'] === $cadenciaPadrao) style="border-color: var(--ui-action); background-color: var(--ui-tint-action-bg)" @endif>
                            <input type="radio" name="vigilancia_cadencia" class="sr-only"
                                   value="{{ $cadencia['dias'] }}" @checked($cadencia['dias'] === $cadenciaPadrao)
                                   @disabled(! $habilitada)
                                   onchange="vigilanciaEscolherCadencia(this.value)">
                            {{-- ⚠️ O rótulo é o PRIMEIRO <span> do cartão e precisa continuar sendo:
                                 `vigilanciaCadenciaRotulo()` e o eco do painel leem
                                 `[data-cadencia-opcao="N"] span`. Por isso o selo abaixo é <svg>, não
                                 <span> — um <span> antes daqui faria as duas funções lerem o texto errado. --}}
                            <span class="block text-sm text-gray-600 leading-tight" @if($cadencia['dias'] === 7) style="padding-right: 18px" @endif>{{ $cadencia['dias'] === 7 ? 'Semanal · a cada 7 dias' : $cadencia['rotulo'] }}</span>
                            @if($cadencia['dias'] === 7)
                                <span class="block text-sm font-semibold leading-tight mt-2" style="color: var(--ui-action)" data-cota-partes-semanal>{{ $contadorSemanal }}</span>
                                <span class="block text-sm text-gray-600 mt-1">Incluídas nas fontes elegíveis</span>
                                <span class="block text-sm text-gray-600 mt-2">Fora da inclusão:</span>
                            @endif
                            {{-- Faixa em UMA linha (`whitespace-nowrap` + corpo menor): em 20px o
                                 "R$ 2,00 a R$ 5,00" quebrava no meio do segundo valor e o cartão
                                 passava a mostrar dois preços empilhados sem hierarquia. --}}
                            <span class="block font-bold text-gray-900 leading-none mt-1.5 whitespace-nowrap {{ $cadMin === $cadMax ? 'text-lg sm:text-xl' : 'text-sm sm:text-base' }}">
                                @if($cadMin === $cadMax)
                                    {{-- "grátis/mês" é ruído: de graça não tem periodicidade. --}}
                                    {{ $rotuloPreco($cadMax) }}@if($cadMax > 0)<span class="text-sm font-normal text-gray-500 hidden sm:inline">/mês</span>@endif
                                @else
                                    {{ $rotuloPreco($cadMin) }}<span class="text-sm font-normal text-gray-500"> a </span>{{ $rotuloPreco($cadMax) }}<span class="text-sm font-normal text-gray-500 hidden sm:inline">/mês</span>
                                @endif
                            </span>
                            <span class="hidden sm:block text-sm text-gray-500 leading-tight mt-2 pt-2 border-t border-gray-100">
                                {{ $cadencia['varreduras'] }} {{ $cadencia['varreduras'] === 1 ? 'verificação' : 'verificações' }}
                                <span class="block font-semibold text-gray-600">
                                    @if($cadMax > 0)
                                        até R$ {{ number_format($porVerificacao, 2, ',', '.') }} cada
                                    @else
                                        {{ $cadencia['varreduras'] === 1 ? 'incluída' : 'incluídas' }} no seu plano
                                    @endif
                                </span>
                            </span>
                            {{-- Selo do escolhido. O design system pede SELO como sinal forte — com ele a
                                 borda pode ficar em 1px. Visibilidade por `:has(input:checked)` em CSS:
                                 o estado marcado do cartão é escrito pelo JS em estilo INLINE no <label>,
                                 que não alcança filho. Sem suporte a `:has()`, some — borda e fundo
                                 continuam dizendo o que está escolhido. --}}
                            <svg class="vig-selo absolute" style="top: .5rem; right: .5rem; width: 1rem; height: 1rem; color: var(--ui-action)"
                                 fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                                <path fill-rule="evenodd" clip-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.7-9.3a1 1 0 00-1.4-1.4L9 10.6 7.7 9.3a1 1 0 00-1.4 1.4l2 2a1 1 0 001.4 0l4-4z"/>
                            </svg>
                        </label>
                    @endforeach
                </div>
                {{-- O limite do serviço fica ao lado do preço, não em rodapé: "todo dia útil"
                     precisa dizer o que exclui. --}}
                <p class="text-sm text-gray-500 mt-2.5 leading-relaxed flex items-start gap-1.5">
                    <svg class="w-3.5 h-3.5 shrink-0 mt-0.5 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 16v-4m0-4h.01"/>
                    </svg>
                    <span>
                        <strong class="text-gray-700">Verificamos em dia útil</strong><span class="sm:hidden"> — sem fim de
                        semana nem feriado.</span><span class="hidden sm:inline"> — no fim de semana e no feriado o
                        tribunal não distribui e o Diário não publica. Vale para as assinaturas deste lote;
                        dá para trocar depois, parte por parte, sem comprar de novo.</span>
                    </span>
                </p>
            </div>

            <div class="vig-selecao items-stretch">

                {{-- Abas do celular. No desktop as duas listas ficam lado a lado e não há o que
                     alternar; aqui elas empilhariam, e a de baixo não existia para quem não
                     rolasse. O estado mora no `data-aba` do modal e o CSS faz o resto. --}}
                <div class="sm:hidden inline-flex rounded overflow-hidden border border-gray-300" role="group"
                     aria-label="O que escolher">
                    <button type="button" data-vig-aba="partes" aria-pressed="true"
                            onclick="vigilanciaAba('partes')"
                            class="flex-1 px-3 py-2 text-sm font-medium text-gray-600 bg-white transition-colors">
                        Partes
                    </button>
                    <button type="button" data-vig-aba="destinos" aria-pressed="false"
                            onclick="vigilanciaAba('destinos')"
                            class="flex-1 px-3 py-2 text-sm font-medium text-gray-600 bg-white border-l border-gray-300 transition-colors">
                        Onde vigiar
                    </button>
                </div>

                {{-- ── Partes: várias de uma vez ── --}}
                <div data-vig-painel="partes" class="min-w-0 border border-gray-200 rounded-lg overflow-hidden flex flex-col">
                    <div class="vig-selecao-cabecalho flex items-center justify-between gap-2">
                        <h3 class="font-semibold">
                            <span class="vig-passo" aria-hidden="true">2</span>
                            Partes <span id="vigilancia-conta-partes" class="font-normal normal-case tracking-normal text-gray-500">(0 de {{ count($partes) }})</span>
                        </h3>
                        <button type="button" onclick="vigilanciaMarcarTodas('parte', this)" @disabled(! $habilitada)
                                class="text-sm font-medium hover:underline disabled:opacity-50 disabled:cursor-not-allowed shrink-0" style="color: var(--ui-action)">
                            Marcar todas
                        </button>
                    </div>
                    @if(empty($partes))
                        <p class="px-3 py-4 text-sm text-gray-500 leading-relaxed">
                            Nenhum cliente ou participante com CPF/CNPJ cadastrado.
                        </p>
                    @else
                        <div class="px-3 py-2 border-b border-gray-200">
                            <div class="relative">
                                <svg class="w-4 h-4 absolute left-2.5 text-gray-400 pointer-events-none" style="top: 50%; transform: translateY(-50%)" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                    <circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="M20 20l-3.5-3.5"/>
                                </svg>
                                <input type="text" id="vigilancia-filtro" @disabled(! $habilitada)
                                       aria-label="Filtrar partes por nome ou documento"
                                       oninput="vigilanciaFiltrar(this.value)" placeholder="Filtrar por nome ou documento…"
                                       class="auth-control w-full text-sm border border-gray-300 rounded bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400"
                                       style="padding-left: 2rem">
                            </div>
                        </div>
                        <div data-vigilancia-lista class="divide-y divide-gray-100"
                             style="max-height: 34vh; min-height: 9rem; overflow-y: auto">
                            @foreach($partes as $parte)
                                <label data-parte-linha data-busca="{{ mb_strtolower($parte['nome']).' '.$parte['documento'] }}"
                                       class="vig-linha flex items-center gap-3 px-3 py-2.5 hover:bg-gray-50 cursor-pointer transition-colors">
                                    <input type="checkbox" data-vigilancia-parte value="{{ $parte['chave'] }}"
                                           onchange="vigilanciaResumo()" @disabled(! $habilitada)
                                           class="shrink-0 rounded border-gray-300">
                                    <span class="min-w-0">
                                        <span class="vig-linha-nome block text-sm text-gray-900 leading-snug truncate">{{ $parte['nome'] }}</span>
                                        <span class="block text-sm text-gray-500 font-mono leading-snug">{{ $parte['documento'] }}</span>
                                    </span>
                                </label>
                            @endforeach
                            <p id="vigilancia-filtro-vazio" class="hidden px-3 py-4 text-sm text-gray-500">
                                Nenhuma parte com esse termo.
                            </p>
                        </div>
                    @endif
                </div>

                {{-- ── Destinos: vários tribunais/graus de uma vez ── --}}
                <div data-vig-painel="destinos" class="min-w-0 border border-gray-200 rounded-lg overflow-hidden flex flex-col">
                    <div class="vig-selecao-cabecalho flex items-center justify-between gap-2">
                        <h3 class="font-semibold">
                            <span class="vig-passo" aria-hidden="true">3</span>
                            Onde vigiar <span id="vigilancia-conta-destinos" class="font-normal normal-case tracking-normal text-gray-500">(0 de {{ count($destinos) }})</span>
                        </h3>
                        <button type="button" onclick="vigilanciaMarcarTodas('destino', this)" @disabled(! $habilitada)
                                class="text-sm font-medium hover:underline disabled:opacity-50 disabled:cursor-not-allowed shrink-0" style="color: var(--ui-action)">
                            Marcar todos
                        </button>
                    </div>
                    <div data-vigilancia-lista class="vig-tribunais flex-1"
                         style="max-height: 34vh; min-height: 9rem; overflow-y: auto">
                        @foreach($destinos as $destino)
                            <label class="vig-linha flex items-center gap-3 px-3 py-2.5 hover:bg-gray-50 cursor-pointer transition-colors">
                                <input type="checkbox" data-vigilancia-destino value="{{ $destino['chave'] }}"
                                       onchange="vigilanciaResumo()" @disabled(! $habilitada)
                                       class="shrink-0 rounded border-gray-300">
                                <x-logo-tribunal :sigla="$destino['sigla']" />
                                <span class="min-w-0 flex-1">
                                    <span class="vig-linha-nome block text-sm text-gray-900 leading-snug">{{ $destino['rotulo'] }}</span>
                                    <span class="block text-sm text-gray-500 leading-snug truncate">{{ $destino['descricao'] }}</span>
                                </span>
                                {{-- O preço fica NA LINHA do tribunal porque é dele que depende: com a
                                     tabela por fonte, marcar TJSP e TJRJ no mesmo lote soma valores
                                     diferentes, e sem isto o usuário só descobriria no total. O texto é
                                     reescrito por `vigilanciaPrecosDestinos()` quando a cadência muda. --}}
                                <span data-destino-preco="{{ $destino['chave'] }}"
                                      class="shrink-0 text-sm font-semibold text-gray-600 whitespace-nowrap">
                                    @php $precoLinha = $precoDoDestino($destino['chave'], $cadenciaPadrao); @endphp
                                    {{ $rotuloPreco($precoLinha) }}@if($precoLinha > 0)/mês @endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                    {{-- Cada tribunal+grau é uma CHAMADA e uma assinatura. Deixar isso implícito
                         numa tela de lote seria vender multiplicação em silêncio. --}}
                    <p class="px-3 py-2 text-sm text-gray-500 leading-relaxed border-t border-gray-200 bg-gray-50">
                        Cada tribunal e grau é uma assinatura separada — são acervos diferentes,
                        com consulta e cobrança próprias.
                    </p>
                </div>
            </div>
    </x-slot:corpo>

    <x-slot:rodape>
        {{-- A conta acompanha a seleção DENTRO do modal: escolher 40 combinações e só descobrir o
             valor depois de fechar seria esconder o preço atrás de um clique. E a compra sai daqui,
             onde a escolha foi feita — mandar o usuário fechar para clicar noutro botão é um passo
             a mais entre a decisão e o ato. --}}
        {{-- Empilha no celular: com os botões lado a lado num viewport de 390px, a conta era
             espremida numa coluna de ~100px e quebrava palavra por palavra — justo o texto que
             informa quanto vai ser cobrado. --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div id="vigilancia-resumo-modal" class="text-sm text-gray-700 leading-relaxed min-w-0 w-full sm:flex-1">
                Nenhuma combinação selecionada.
            </div>
            {{-- No celular os dois empilham em largura cheia. Lado a lado, `flex-1` não iguala nada:
                 o piso é o min-content de cada um, e o rótulo do primário carrega o preço
                 ("Vigiar — R$ 1.470,00/mês"), então ele nasce maior que o "Fechar" ao lado. --}}
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 w-full sm:w-auto sm:shrink-0">
                <button type="button" onclick="vigilanciaModal(false)"
                        class="auth-control w-full sm:w-auto hidden sm:inline-flex items-center justify-center rounded font-medium border border-gray-300 text-gray-700 hover:bg-gray-50">
                    Fechar
                </button>
                <button type="button" id="vigilancia-botao-modal" onclick="vigilanciaAssinarLote(this)" @disabled(! $habilitada)
                        class="auth-control w-full sm:w-auto inline-flex items-center justify-center rounded font-medium text-white hover:opacity-90 disabled:opacity-50 disabled:cursor-not-allowed"
                        style="background-color: var(--ui-action)">
                    Vigiar
                </button>
            </div>
        </div>
    </x-slot:rodape>
</x-modal-painel>

{{-- ═══ Cobertura e limites ═══
     O inventário de tribunais e a explicação do produto vivem aqui; o LIMITE ("fora desta lista
     não será detectada", "é amostragem") fica na faixa da página, visível sem clique. Esconder o
     limite atrás do modal transformaria um limite conhecido em prejuízo do cliente — que é o que
     esta feature não pode fazer, porque ela se manifesta pelo silêncio.

     ⚠️ A lista é a `coberturaPorDocumento()`, NÃO a `coberturaDetalhada()` do monitoramento: aqui
     só entra tribunal que aceita busca por CPF/CNPJ. Trocar as duas venderia assinatura mensal
     para um acervo onde a varredura nunca encontraria nada.
     O `id` e o `fechar` são os que o JS desta tela já usa (`vigilanciaCaixa` devolve o scroll do
     corpo e desloca sobre a sidebar) — o componente só empresta o desenho. --}}
@php
    // Valor unitário da varredura por fonte e plano, sem multiplicar pela frequência mensal.
    $coberturaComPrecos = app(\App\Services\Monitoramento\PrecoMonitoramento::class)
        ->anotarCobertura(auth()->user(), $cobertura);
    $planoCobertura = app(\App\Services\Entitlements\EntitlementService::class)->planFor(auth()->user())->nome;
@endphp
{{-- MESMA variante do painel e do acervo (`denso`): quem abre isto quer a LISTA. Os dois cards do
     topo ("O que fazemos" / "Como cobramos") diziam em quatro parágrafos o que cabe na linha de
     resumo, e empurravam a lista e o limite para baixo da dobra do modal. O denso ainda traz a
     folha no celular e o chip de contagem na faixa — é o desenho canônico das TRÊS telas.
     Sem subtítulo: no denso ele repetia a linha de resumo logo abaixo. --}}
<x-modal-cobertura id="vigilancia-cobertura" :tribunais="$coberturaComPrecos"
                   :plano="$planoCobertura"
                   unidade-preco="varredura por parte e tribunal/instância"
                   titulo="Cobertura e limites"
                   variante="denso"
                   fechar="vigilanciaCobertura(false)">
    <x-slot:resumo>
        Alertamos sobre novos processos por CPF/CNPJ.
        Os valores abaixo são <strong>por varredura</strong>, conforme o tribunal, a instância e o seu plano. Sem cobrança por processo encontrado.
    </x-slot:resumo>

    <x-slot:limite>
        <p><strong>Fora da lista, não detectamos.</strong> Cobertura: {{ count($cobertura) }} de 27 tribunais estaduais, ampliada sem recontratar.</p>
        <p><strong>A busca é por amostragem:</strong> uma página por varredura. Processos podem demorar a aparecer ou não ser encontrados.</p>
    </x-slot:limite>

    <x-slot:nota>
        Cada varredura pesquisa uma parte no tribunal e na instância indicados.
    </x-slot:nota>
</x-modal-cobertura>

{{-- ═══ Confirmação da compra ═══
     Diálogo próprio no lugar do `confirm()` do navegador: é uma cobrança MENSAL, e a caixa nativa
     dá um parágrafo cru, sem hierarquia entre o valor e o resto. Pior: no iOS o Safari passa a
     suprimir diálogos depois de alguns seguidos — aí `confirm()` devolve `false` calado e o botão
     de contratar simplesmente não faz nada, sem erro nenhum na tela. --}}
{{-- Mesmo esqueleto das demais caixas, em `z` 60 porque ela abre POR CIMA do modal de escolha.
     Clique no fundo NÃO fecha: é a caixa que confirma uma cobrança mensal, e sair por fora dela
     seria a saída ambígua entre "desisti" e "cliquei fora sem querer". --}}
<x-modal-painel id="vigilancia-confirma"
                titulo="Confirmar"
                largura="26rem"
                :z="60"
                fechar="vigilanciaCaixa('vigilancia-confirma', false)"
                :fundo="false">
    <div id="vigilancia-confirma-corpo" class="text-sm text-gray-700 leading-relaxed"></div>

    <x-slot:rodape>
        <div class="flex items-center gap-2">
            <button type="button" id="vigilancia-confirma-nao"
                    class="shrink-0 inline-flex items-center justify-center rounded border border-gray-300 bg-white text-gray-600 hover:bg-gray-50 text-sm font-medium px-4"
                    style="min-height: 2.75rem">
                Voltar
            </button>
            <button type="button" id="vigilancia-confirma-sim"
                    class="flex-1 inline-flex items-center justify-center rounded text-white text-sm font-semibold px-4 transition-opacity hover:opacity-90"
                    style="background-color: var(--ui-action); min-height: 2.75rem">
                Confirmar
            </button>
        </div>
    </x-slot:rodape>
</x-modal-painel>
</div>

<script>
    // Combinações que o usuário JÁ paga (`parte|tribunal|grau`). Entram na conta como "já vigiadas",
    // nunca como novas: re-selecionar uma parte contratada não pode inflar o total mostrado.
    window.vigilanciaJaVigiadas = new Set(@json($jaVigiadas));
    // A tabela inteira, `dias => R$/mês`: o preço de uma assinatura nova depende da cadência
    // escolhida, então guardar um número só faria a conta do lote mentir na primeira troca.
    window.vigilanciaPrecos = @json(array_column($cadencias, 'preco', 'dias'));
    // Preço por DESTINO e cadência (`{"8.26|1": {"1": 3, ...}}`). A tabela geral acima virou
    // fallback: desde 2026-09-02 a mensalidade depende da fonte do tribunal, e o total de um lote
    // com TJSP e TJRJ juntos não é `quantidade × um preço`.
    window.vigilanciaPrecosDestino = @json($precosPorDestino);
    window.vigilanciaCadencia = {{ (int) $cadenciaPadrao }};
    window.vigilanciaPrecoAtual = function () {
        return Number(window.vigilanciaPrecos[window.vigilanciaCadencia] || 0);
    };
    // Preço de UM destino na cadência escolhida. Destino desconhecido cai na tabela geral (a PAGA):
    // errar para cima aqui é cobrar o que a tela mostrou; errar para baixo é vender de graça.
    window.vigilanciaPrecoDestino = function (destino) {
        const tabela = window.vigilanciaPrecosDestino[destino];

        if (!tabela) return window.vigilanciaPrecoAtual();

        const valor = tabela[window.vigilanciaCadencia];

        return valor === undefined ? window.vigilanciaPrecoAtual() : Number(valor);
    };
    window.vigilanciaRotuloPreco = function (valor) {
        return valor <= 0 ? 'grátis' : 'R$ ' + window.vigilanciaBrl(valor);
    };
    // Reescreve o preço na linha de cada tribunal quando a cadência muda.
    window.vigilanciaPrecosDestinos = function () {
        document.querySelectorAll('[data-destino-preco]').forEach((span) => {
            const preco = window.vigilanciaPrecoDestino(span.dataset.destinoPreco);
            span.textContent = window.vigilanciaRotuloPreco(preco) + (preco > 0 ? '/mês' : '');
        });
    };
    window.vigilanciaSaldo = {{ (float) $saldo }};
    window.vigilanciaLoteMax = {{ (int) $loteMax }};

    window.vigilanciaBrl = function (valor) {
        return valor.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };

    // Troca a aba do celular. Só escreve o estado — quem esconde e quem pinta é o CSS, dentro da
    // media query: no desktop as duas listas continuam visíveis mesmo com o atributo escrito.
    window.vigilanciaAba = function (nome) {
        const modal = document.getElementById('vigilancia-modal');

        if (!modal) return;

        modal.dataset.aba = nome;
        modal.querySelectorAll('[data-vig-aba]').forEach((botao) => {
            botao.setAttribute('aria-pressed', botao.dataset.vigAba === nome ? 'true' : 'false');
        });
        // Volta ao topo da lista: sem isto a aba nova abre na rolagem que a anterior tinha, e a
        // primeira coisa que aparece é o meio da lista.
        modal.querySelector('.flex-1.overflow-y-auto')?.scrollTo({ top: 0 });
    };

    window.vigilanciaSelecao = function () {
        const marcados = (attr) => Array.from(
            document.querySelectorAll('[' + attr + ']:checked')
        ).map((c) => c.value);

        const partes = marcados('data-vigilancia-parte');
        const destinos = marcados('data-vigilancia-destino');

        let novas = 0;
        let jaVigiadas = 0;
        let total = 0;

        partes.forEach((parte) => destinos.forEach((destino) => {
            if (window.vigilanciaJaVigiadas.has(parte + '|' + destino)) {
                jaVigiadas++;

                return;
            }

            novas++;
            // Soma DESTINO a destino: o mesmo lote pode misturar tribunal grátis e tribunal pago,
            // e `novas × preço` cobrava dos dois o preço do mais caro (ou do mais barato).
            total += window.vigilanciaPrecoDestino(destino);
        }));

        return { partes, destinos, novas, jaVigiadas, total: Math.round(total * 100) / 100 };
    };

    // Abre/fecha uma caixa desta tela (seleção, cobertura, confirmação).
    //
    // A mecânica é a do componente canônico (`window.modalPainel`, de `x-modal-painel`): trava o
    // scroll do corpo, centraliza sobre a ÁREA DE CONTEÚDO em vez da janela (a sidebar ocupa 256px
    // no desktop e "centro da viewport" cai torto) e só destrava quando nenhuma outra caixa
    // continua aberta — as três desta tela se abrem por cima umas das outras. Esta função sobrevive
    // como o NOME que a tela já usa em dezenas de `onclick`, e porque devolve o elemento.
    window.vigilanciaCaixa = function (id, abrir) {
        const caixa = document.getElementById(id);

        if (!caixa) return null;

        if (typeof window.modalPainel === 'function') {
            window.modalPainel(id, abrir);

            return caixa;
        }

        caixa.classList.toggle('hidden', !abrir);
        caixa.classList.toggle('flex', abrir);
        document.body.style.overflow = abrir ? 'hidden' : '';

        return caixa;
    };

    // Abre/fecha a seleção. As listas vivem no modal porque, com dezenas de partes × tribunais,
    // elas empurravam a conta do lote — o número que decide a compra — para fora da tela.
    window.vigilanciaModal = function (abrir) {
        if (!window.vigilanciaCaixa('vigilancia-modal', abrir)) return;

        if (abrir) {
            window.vigilanciaResumo();
            document.getElementById('vigilancia-filtro')?.focus();
        }
    };

    // Cobertura e limites. O inventário de tribunais é leitura de uma vez só; ocupando meia tela
    // ele empurrava a carteira vigiada — a parte que se usa todo dia — para baixo da dobra.
    window.vigilanciaCobertura = function (abrir) {
        window.vigilanciaCaixa('vigilancia-cobertura', abrir);
    };

    // Só o FUNDO fecha: clique dentro do card não pode descartar a seleção em construção.
    window.vigilanciaModalFundo = function (evento) {
        if (evento.target === evento.currentTarget) {
            window.vigilanciaModal(false);
        }
    };

    window.vigilanciaCoberturaFundo = function (evento) {
        if (evento.target === evento.currentTarget) {
            window.vigilanciaCobertura(false);
        }
    };

    // Nome de parte vem do cadastro do usuário (razão social importada de XML, entre outros) e
    // termina dentro de `innerHTML` — no diálogo daqui e no `showToast`, que monta a mensagem por
    // template string. Texto vindo de dado nunca entra cru.
    window.vigilanciaEscapar = function (texto) {
        const div = document.createElement('div');
        div.textContent = String(texto ?? '');

        return div.innerHTML;
    };

    // Recado curto (erro, confirmação de ação feita). Toast e não `alert()`: a caixa nativa
    // trava a tela e, no iOS, some depois de algumas seguidas.
    window.vigilanciaAvisar = function (texto, tipo) {
        if (typeof window.showToast === 'function') {
            window.showToast(window.vigilanciaEscapar(texto), tipo || 'info', tipo === 'error' ? 8000 : 5000);
            return;
        }

        alert(texto);
    };

    /**
     * Confirmação da compra, em diálogo próprio.
     *
     * `confirm()` nativo tem dois problemas aqui, e os dois custam dinheiro: joga o valor mensal
     * no meio de um parágrafo sem destaque, e no iOS o Safari passa a SUPRIMIR diálogos depois de
     * alguns seguidos — devolvendo `false` calado, o que faz o botão de contratar parecer morto.
     *
     * Devolve Promise<bool>. `somenteOk` transforma em aviso de uma via (sem "Voltar").
     */
    window.vigilanciaConfirmar = function (opcoes) {
        const caixa = document.getElementById('vigilancia-confirma');
        const corpo = document.getElementById('vigilancia-confirma-corpo');
        const titulo = document.getElementById('vigilancia-confirma-titulo');
        const sim = document.getElementById('vigilancia-confirma-sim');
        const nao = document.getElementById('vigilancia-confirma-nao');
        const linhas = opcoes.linhas || [];

        // Sem o diálogo no DOM (view velha em cache do SPA), NÃO seguir direto: confirmação que
        // some vira cobrança sem confirmação. Cai no nativo, que é pior mas ainda pergunta.
        if (!caixa || !corpo || !sim || !nao) {
            const texto = linhas.map((l) => l.replace(/<[^>]+>/g, '')).join('\n\n');

            return Promise.resolve(opcoes.somenteOk ? (alert(texto), true) : confirm(texto));
        }

        titulo.textContent = opcoes.titulo || 'Confirmar';
        corpo.innerHTML = linhas.map((l) => '<p style="margin-bottom: 0.5rem">' + l + '</p>').join('');
        sim.textContent = opcoes.acao || 'Confirmar';
        // Cor do botão em `style`, não em classe: `bg-red-700` e companhia NÃO existem no CSS
        // servido (o Tailwind só compila classe que já viu no build), e o resultado é texto branco
        // em fundo transparente — o botão de confirmar some da tela.
        // Navy é a cor de AÇÃO do design system desde 2026-08-16; `#1f2937` era o padrão anterior.
        sim.style.backgroundColor = opcoes.perigo ? '#b91c1c' : 'var(--ui-action)';
        nao.classList.toggle('hidden', !! opcoes.somenteOk);

        caixa.classList.remove('hidden');
        caixa.classList.add('flex');
        document.body.style.overflow = 'hidden';

        return new Promise((resolve) => {
            const encerrar = (valor) => {
                caixa.classList.add('hidden');
                caixa.classList.remove('flex');

                // Outra caixa pode estar aberta por baixo (seleção, cobertura): devolver o scroll
                // do corpo com ela aberta faz a página rolar atrás do modal.
                const aberta = ['vigilancia-modal', 'vigilancia-cobertura'].some(
                    (outro) => document.getElementById(outro)?.classList.contains('hidden') === false
                );
                document.body.style.overflow = aberta ? 'hidden' : '';

                sim.onclick = null;
                nao.onclick = null;
                caixa.onclick = null;
                window.vigilanciaConfirmaFechar = null;
                resolve(valor);
            };

            sim.onclick = () => encerrar(true);
            nao.onclick = () => encerrar(false);
            // Fundo e ESC = "não". Recusa é o padrão seguro quando a intenção não foi dita.
            caixa.onclick = (e) => { if (e.target === caixa) encerrar(!! opcoes.somenteOk); };
            window.vigilanciaConfirmaFechar = () => encerrar(!! opcoes.somenteOk);

            sim.focus();
        });
    };

    // Flag global: o listener vive em `document` e o SPA reinjeta a view sem recarregar a página —
    // sem ela, cada visita empilharia mais um handler de ESC.
    if (!window.vigilanciaEscLigado) {
        window.vigilanciaEscLigado = true;
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;

            // A confirmação está POR CIMA da seleção: fechar a de baixo primeiro deixaria um
            // diálogo órfão pedindo confirmação de uma escolha que já sumiu.
            if (typeof window.vigilanciaConfirmaFechar === 'function') {
                window.vigilanciaConfirmaFechar();
                return;
            }

            if (!document.getElementById('vigilancia-modal')?.classList.contains('hidden')) {
                window.vigilanciaModal(false);
                return;
            }

            if (!document.getElementById('vigilancia-cobertura')?.classList.contains('hidden')) {
                window.vigilanciaCobertura(false);
            }
        });
    }

    window.vigilanciaResumo = function () {
        const caixa = document.getElementById('vigilancia-resumo');
        const caixaModal = document.getElementById('vigilancia-resumo-modal');
        const botao = document.getElementById('vigilancia-botao');
        const botaoModal = document.getElementById('vigilancia-botao-modal');
        const s = window.vigilanciaSelecao();

        // Contadores por coluna: com a lista rolando, "quantas marquei" não se responde olhando.
        const conta = (id, marcadas, total) => {
            const alvo = document.getElementById(id);
            if (alvo) alvo.textContent = '(' + marcadas + ' de ' + total + ')';
        };
        conta('vigilancia-conta-partes', s.partes.length, document.querySelectorAll('[data-vigilancia-parte]').length);
        conta('vigilancia-conta-destinos', s.destinos.length, document.querySelectorAll('[data-vigilancia-destino]').length);

        if (!caixa) return s;

        if (s.partes.length === 0 || s.destinos.length === 0) {
            const falta = s.partes.length === 0 && s.destinos.length === 0
                ? 'Nenhuma combinação selecionada.'
                : (s.partes.length === 0 ? 'Falta escolher a parte.' : 'Falta escolher onde vigiar.');

            caixa.innerHTML = falta;
            caixa.style.backgroundColor = 'var(--ui-surface-muted)';
            caixa.style.borderColor = 'var(--ui-border-soft)';
            caixa.style.color = 'var(--ui-text-soft)';
            if (caixaModal) caixaModal.innerHTML = falta;
            if (botao) botao.textContent = 'Vigiar as partes selecionadas';
            // NÃO desabilita: botão cinza que não responde ao toque é indistinguível de botão
            // quebrado. Ele fica clicável e o clique diz o que falta escolher.
            if (botaoModal) { botaoModal.textContent = 'Vigiar'; botaoModal.disabled = false; }
            return s;
        }

        const linhas = [
            '<strong>' + s.partes.length + (s.partes.length === 1 ? ' parte' : ' partes') +
            ' × ' + s.destinos.length + (s.destinos.length === 1 ? ' tribunal/grau' : ' tribunais/graus') +
            '</strong>',
        ];

        if (s.novas > 0) {
            const cadencia = document.querySelector('[data-cadencia-opcao="' + window.vigilanciaCadencia + '"] span');

            linhas.push(s.novas + (s.novas === 1 ? ' assinatura nova' : ' assinaturas novas') +
                ' · <strong>R$ ' + window.vigilanciaBrl(s.total) + '/mês</strong>' +
                // Sem a cadência escrita, o mesmo total sai de duas escolhas diferentes e o
                // usuário não sabe qual serviço acabou de contratar.
                (cadencia ? ' · verificação ' + window.vigilanciaEscapar(cadencia.textContent.trim()) : ''));
        }

        if (s.jaVigiadas > 0) {
            linhas.push(s.jaVigiadas + (s.jaVigiadas === 1 ? ' já vigiada' : ' já vigiadas') + ' — não cobramos de novo');
        }

        // O aviso de saldo é sobre o CICLO: a cobrança é mensal e a que não couber pausa a
        // vigilância. Descobrir isso pelo silêncio da varredura seria o pior jeito de saber.
        if (s.novas > 0 && s.total > window.vigilanciaSaldo) {
            linhas.push('<span style="color: var(--ui-tint-amber-text)">Seu saldo é R$ ' + window.vigilanciaBrl(window.vigilanciaSaldo) +
                ' — as assinaturas que não couberem no ciclo ficam <strong>pausadas</strong> até você recarregar.</span>');
        }

        if (s.novas > window.vigilanciaLoteMax) {
            linhas.push('<span style="color: var(--ui-tint-amber-text)">Acima do limite de ' + window.vigilanciaLoteMax +
                ' por lote. Faça em levas menores.</span>');
        }

        caixa.innerHTML = linhas.join('<br>');
        if (caixaModal) caixaModal.innerHTML = linhas.join('<br>');

        const alerta = s.novas > window.vigilanciaLoteMax || (s.novas > 0 && s.total > window.vigilanciaSaldo);
        caixa.style.backgroundColor = alerta ? 'var(--ui-tint-amber-bg)' : 'var(--ui-surface-muted)';
        caixa.style.borderColor = alerta ? 'var(--ui-tint-amber-border)' : 'var(--ui-border-soft)';

        const rotulo = s.novas > 0
            ? 'Vigiar — R$ ' + window.vigilanciaBrl(s.total) + '/mês'
            : 'Nada novo a contratar';

        if (botao) botao.textContent = rotulo;
        if (botaoModal) { botaoModal.textContent = rotulo; botaoModal.disabled = false; }

        return s;
    };

    /**
     * Cadência escolhida para as assinaturas NOVAS deste lote.
     *
     * Repinta a moldura da opção porque o `<input type=radio>` está em `sr-only` (as quatro opções
     * são cartões com preço, não bolinhas) — sem a borda mudando, o clique não produz sinal nenhum.
     */
    window.vigilanciaEscolherCadencia = function (dias) {
        window.vigilanciaCadencia = Number(dias);

        // Par navy do design system (borda #1e4679 + fundo #f5f9fd) por ESTILO, não por classe:
        // a cor de ação não existe como utility do Tailwind e classe nova exigiria `npm run build`.
        document.querySelectorAll('[data-cadencia-opcao]').forEach((opcao) => {
            const escolhida = Number(opcao.dataset.cadenciaOpcao) === window.vigilanciaCadencia;
            opcao.classList.toggle('border-gray-200', !escolhida);
            opcao.classList.toggle('hover:border-gray-300', !escolhida);
            opcao.style.borderColor = escolhida ? 'var(--ui-action)' : '';
            opcao.style.backgroundColor = escolhida ? 'var(--ui-tint-action-bg)' : '';
        });

        const eco = document.getElementById('vigilancia-cadencia-eco');
        const rotulo = document.querySelector('[data-cadencia-opcao="' + window.vigilanciaCadencia + '"] span');
        if (eco && rotulo) eco.textContent = rotulo.textContent.trim();

        // O preço de quem está DESLIGADO na carteira é o da cadência escolhida — a linha diz
        // "R$ X/mês se ligar", e ligar cobra o valor de agora, não o de quando a tela carregou.
        // E é o preço do DESTINO daquela linha: o interruptor sabe em que tribunal ele liga.
        document.querySelectorAll('[data-vig-item]:not(:checked)').forEach((caixa) => {
            const preco = window.vigilanciaPrecoDestino(caixa.dataset.destino);
            caixa.dataset.preco = preco;

            const estado = caixa.closest('label')?.querySelector('[data-item-estado]');
            const rotulo = document.querySelector('[data-cadencia-opcao="' + window.vigilanciaCadencia + '"] span');

            if (estado) {
                estado.textContent = window.vigilanciaRotuloPreco(preco) + (preco > 0 ? '/mês' : '') + ' se ligar'
                    + (rotulo ? ' (' + rotulo.textContent.trim() + ')' : '');
            }
        });

        window.vigilanciaPrecosDestinos();
        window.vigilanciaResumo();
    };

    window.vigilanciaMarcarTodas = function (qual, botao) {
        const attr = qual === 'parte' ? 'data-vigilancia-parte' : 'data-vigilancia-destino';
        // Só o que está VISÍVEL: com filtro aplicado, "marcar todas" que pegasse a lista inteira
        // contrataria em silêncio quem o usuário filtrou para fora.
        const caixas = Array.from(document.querySelectorAll('[' + attr + ']'))
            .filter((c) => c.closest('label')?.style.display !== 'none');

        const marcar = caixas.some((c) => !c.checked);
        caixas.forEach((c) => { c.checked = marcar; });

        if (botao) botao.textContent = marcar ? 'Desmarcar' : (qual === 'parte' ? 'Marcar todas' : 'Marcar todos');

        window.vigilanciaResumo();
    };

    window.vigilanciaFiltrar = function (termo) {
        const busca = (termo || '').toLowerCase().trim();
        let visiveis = 0;

        document.querySelectorAll('[data-parte-linha]').forEach((linha) => {
            const bate = busca === '' || (linha.dataset.busca || '').includes(busca);
            linha.style.display = bate ? '' : 'none';
            if (bate) visiveis++;
        });

        // Filtro sem resultado precisa DIZER que não achou — caixa vazia parece lista quebrada.
        document.getElementById('vigilancia-filtro-vazio')?.classList.toggle('hidden', visiveis > 0);
    };

    window.vigilanciaAssinarLote = async function (botao) {
        const s = window.vigilanciaResumo();

        // Sem seleção, abrir a escolha é mais útil que um alerta dizendo o óbvio. E o toque tem
        // que produzir ALGO visível: silêncio aqui é o que faz o botão parecer morto.
        if (s.partes.length === 0 || s.destinos.length === 0) {
            window.vigilanciaModal(true);
            window.vigilanciaAvisar(
                s.partes.length === 0 && s.destinos.length === 0
                    ? 'Escolha ao menos uma parte e um tribunal.'
                    : (s.partes.length === 0 ? 'Falta escolher a parte.' : 'Falta escolher onde vigiar.'),
                'warning'
            );
            return;
        }

        if (s.novas === 0) {
            window.vigilanciaAvisar('Todas as combinações escolhidas já estão sendo vigiadas.', 'info');
            return;
        }

        // Confirmação com o VALOR e a recorrência escritos: é dinheiro mensal, e a multiplicação
        // parte × tribunal é justamente o que passa despercebido numa tela de lote.
        const ok = await window.vigilanciaConfirmar({
            titulo: 'Contratar vigilância',
            acao: 'Contratar — R$ ' + window.vigilanciaBrl(s.total) + '/mês',
            linhas: [
                '<strong>' + s.novas + (s.novas === 1 ? ' vigilância nova' : ' vigilâncias novas') + '</strong> — ' +
                s.partes.length + (s.partes.length === 1 ? ' parte' : ' partes') + ' × ' +
                s.destinos.length + (s.destinos.length === 1 ? ' tribunal/grau' : ' tribunais/graus') + '.',

                '<span class="block px-3 py-2 rounded" style="background-color: var(--ui-surface-muted); border: 1px solid var(--ui-border-soft)">' +
                'Total: <strong>R$ ' + window.vigilanciaBrl(s.total) + '/mês</strong>' +
                '<span class="block text-sm text-gray-500">cobrado do seu saldo a cada ciclo, enquanto estiver ligada</span>' +
                '</span>',

                s.jaVigiadas > 0
                    ? s.jaVigiadas + (s.jaVigiadas === 1 ? ' combinação já vigiada não entra' : ' combinações já vigiadas não entram') + ' na conta.'
                    : null,

                s.total > window.vigilanciaSaldo
                    ? '<span style="color: var(--ui-tint-amber-text)">Seu saldo é R$ ' + window.vigilanciaBrl(window.vigilanciaSaldo) +
                      ' — o que não couber no ciclo fica <strong>pausado</strong> até você recarregar.</span>'
                    : null,

                '<span class="text-sm text-gray-500">Cancelar a qualquer momento nesta tela.</span>',
            ].filter(Boolean),
        });

        if (!ok) return;

        botao.disabled = true;

        try {
            const r = await fetch('{{ route('app.vigilancia.assinar-lote') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    alvos: s.partes,
                    destinos: s.destinos,
                    frequencia_dias: window.vigilanciaCadencia,
                }),
            });

            const dados = await r.json();

            if (!r.ok) {
                // Recusa de negócio traz o motivo — o usuário precisa saber POR QUE não deu.
                window.vigilanciaAvisar(dados.erro || 'Não foi possível assinar.', 'error');
                return;
            }

            // O que o servidor RECUSOU tem que aparecer, e num diálogo que exige um toque: um lote
            // parcialmente aceito que recarrega em silêncio deixaria o usuário achando que vigia
            // partes que ninguém vigia.
            if ((dados.falhas || []).length > 0) {
                const motivos = Array.from(new Set(dados.falhas.map((f) => f.motivo)));

                await window.vigilanciaConfirmar({
                    titulo: 'Lote aceito em parte',
                    acao: 'Entendi',
                    somenteOk: true,
                    linhas: [
                        '<strong>' + dados.criadas + '</strong> vigilância(s) contratada(s).',
                        '<strong>' + dados.falhas.length + '</strong> combinação(ões) não foram aceitas:',
                        '<span class="block text-sm text-gray-600">' + motivos.join('<br>') + '</span>',
                    ],
                });
            }

            // A espera sai do reload cego. O lote despacha a varredura de linha de base num job
            // (`VarrerVigilanciasParteJob`) e até 2026-09-07 isso rodava invisível: o usuário
            // recarregava numa lista onde toda vigilância recém-contratada tinha acervo vazio, sem
            // uma linha dizendo por quê. Spec: docs/plataforma/design-system/progresso-card.md
            if (dados.tab_id && window.ProgressoCard) {
                const alvo = document.getElementById('vigilancia-espera');
                const cartao = window.ProgressoCard.montar(alvo, { prefixo: 'vig-progresso' });

                cartao.atualizar({
                    frase: 'Buscando os processos que já existem…',
                    detalhe: 'As ' + dados.criadas + ' vigilância(s) já estão ativas. Esta primeira '
                        + 'busca monta o acervo — daqui em diante você só recebe o que for NOVO.',
                    // Indeterminada até o primeiro tique: o job publica a posição real, e barra que
                    // anda sozinha enquanto não se sabe nada é a mentira que a spec veio matar.
                    fracao: null,
                    contador: { feitos: 0, total: dados.criadas, unidade: 'partes', decorrido: 0 },
                });

                alvo.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                esperarVigilancia(dados.tab_id, cartao, dados.criadas);

                return;
            }

            // Sem `tab_id` (lote 100% recusado) ou sem o módulo (layout em cache antigo): volta ao
            // comportamento de antes. `assign` no próprio caminho em vez de `reload()` porque
            // reload repete o POST em navegador que veio de submit.
            window.location.assign(window.location.pathname);
        } catch (e) {
            window.vigilanciaAvisar('Não foi possível assinar. Tente novamente.', 'error');
        } finally {
            botao.disabled = false;
        }
    };

    /**
     * Poll do status da varredura. 2,5 s porque cada parte é uma chamada paga de segundos — mais
     * rápido só gasta requisição para ver o mesmo número.
     *
     * O teto de tentativas existe para a aba que fica aberta a noite toda: 96 × 2,5 s = 4 min, bem
     * acima do pior lote observado, e sem ele o `setInterval` seguiria pedindo para sempre contra
     * uma chave de cache que expira em 600 s.
     */
    function esperarVigilancia(tab, cartao, total) {
        let tentativas = 0;

        const tique = window.setInterval(async () => {
            tentativas += 1;

            try {
                const r = await fetch('/app/vigilancia/status?tab=' + encodeURIComponent(tab), {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const d = await r.json();

                // `ausente` é o cache vencido (600 s) ou a aba que nunca existiu — não é erro, e
                // tratar como erro pintaria falha onde só houve o tempo passar.
                if (d.estado === 'concluido' || d.estado === 'ausente' || tentativas > 96) {
                    window.clearInterval(tique);
                    cartao.concluir({
                        estado: 'Concluída',
                        frase: 'Acervo montado.',
                        detalhe: 'A partir de agora você recebe alerta de processo NOVO contra estas partes.',
                        achados: d.achados > 0
                            ? '+' + d.achados + (d.achados === 1 ? ' processo encontrado' : ' processos encontrados')
                            : '',
                        acoes: [{ rotulo: 'Ver o acervo', href: '/app/processos/acervo' }],
                    });

                    return;
                }

                cartao.atualizar({
                    frase: d.mensagem || 'Buscando os processos que já existem…',
                    fracao: d.progresso === null || d.progresso === undefined ? null : d.progresso / 100,
                    contador: {
                        feitos: d.feitos || 0,
                        total: d.total || total,
                        unidade: d.unidade || 'partes',
                        decorrido: d.decorrido || 0,
                    },
                    // "+3 processos encontrados": o sinal de que a espera está PRODUZINDO. Sem ele,
                    // 20 partes em fila são 20 tiques de contador e nada mais.
                    achados: d.achados > 0
                        ? '+' + d.achados + (d.achados === 1 ? ' processo encontrado' : ' processos encontrados')
                        : '',
                });
            } catch (e) {
                // Rede intermitente não pode matar a espera: o próximo tique tenta de novo.
            }
        }, 2500);
    }

    // ═══ Manutenção do que já é vigiado ═══

    // Abre/fecha os tribunais de UMA parte. O bloco nasce fechado: a carteira cresce por
    // parte × tribunal, e tudo aberto de uma vez transforma a lista numa parede de caixas.
    window.vigilanciaExpandir = function (botao) {
        const bloco = botao.closest('[data-parte-bloco]');
        const painel = bloco?.querySelector('[data-parte-painel]');

        if (!painel) return;

        const abrindo = painel.classList.contains('hidden');
        painel.classList.toggle('hidden', !abrindo);
        botao.setAttribute('aria-expanded', String(abrindo));

        // Rótulo inteiro, não só a seta: "▴/▾" sozinho não diz o que abre nem o que fecha.
        const seta = bloco.querySelector('[data-parte-seta]');
        if (seta) seta.textContent = abrindo ? 'Ocultar tribunais ▴' : 'Ver tribunais ▾';
    };

    // Filtro da carteira vigiada. Com dezenas de partes a lista rola dentro de 26rem e achar o
    // cliente pelo olho vira caça — e é uma lista de cobrança mensal.
    window.vigilanciaFiltrarVigiadas = function (termo) {
        const busca = (termo || '').toLowerCase().trim();
        let visiveis = 0;

        document.querySelectorAll('[data-parte-bloco]').forEach((bloco) => {
            const bate = busca === '' || (bloco.dataset.busca || '').includes(busca);
            bloco.style.display = bate ? '' : 'none';
            if (bate) visiveis++;
        });

        document.getElementById('vigilancia-vigiadas-vazio')?.classList.toggle('hidden', visiveis > 0);
    };

    // As siglas do cabeçalho são o ALCANCE da parte — ligar um tribunal sem elas mudarem deixaria
    // o cabeçalho mentindo até o próximo reload.
    window.vigilanciaAtualizarChips = function (bloco) {
        const chips = bloco.querySelector('[data-parte-chips]');

        if (!chips) return;

        const marcados = Array.from(bloco.querySelectorAll('[data-vig-item]:checked'));

        chips.innerHTML = marcados.map((c) => {
            // O rótulo é "TJSP — 1º grau"; o chip mostra "TJSP 1º".
            const partes = (c.dataset.rotulo || '').split('—');
            const sigla = window.vigilanciaEscapar((partes[0] || '').trim());
            const grau = window.vigilanciaEscapar((partes[1] || '').trim().replace(' grau', ''));

            // Mesmo desenho do chip renderizado pelo Blade — divergir aqui faria o cabeçalho
            // trocar de aparência ao ligar um tribunal.
            return '<span class="px-2 py-1 rounded text-sm font-semibold" ' +
                'style="background-color: var(--ui-tint-action-bg); border: 1px solid var(--ui-tint-action-border); color: var(--ui-action)">' +
                sigla + ' ' + grau + '</span>';
        }).join('');
    };

    // O cabeçalho do bloco espelha os interruptores: quem liga um tribunal precisa ver o total
    // mensal daquela parte mudar na hora, sem recarregar a tela.
    window.vigilanciaAtualizarBloco = function (bloco) {
        const marcados = Array.from(bloco.querySelectorAll('[data-vig-item]:checked'));
        const total = marcados.reduce((soma, c) => soma + parseFloat(c.dataset.preco || '0'), 0);
        const resumo = bloco.querySelector('[data-parte-resumo]');

        window.vigilanciaAtualizarChips(bloco);
        window.vigilanciaAtualizarCarteira();

        if (!resumo) return;

        resumo.textContent = marcados.length === 0
            ? 'Nenhum tribunal ligado — nada é cobrado'
            : marcados.length + (marcados.length === 1 ? ' tribunal/grau · R$ ' : ' tribunais/graus · R$ ') +
              window.vigilanciaBrl(total) + '/mês';
    };

    // O compromisso mensal da carteira INTEIRA. É a pergunta de dinheiro da tela: desligar um
    // tribunal tem que baixar esse número na hora, senão o usuário não vê o efeito do que fez.
    window.vigilanciaAtualizarCarteira = function () {
        const marcados = Array.from(document.querySelectorAll('[data-vig-item]:checked'));
        const total = marcados.reduce((soma, c) => soma + parseFloat(c.dataset.preco || '0'), 0);
        const alvoTotal = document.getElementById('vigilancia-carteira-total');
        const alvoItens = document.getElementById('vigilancia-carteira-itens');

        if (alvoTotal) alvoTotal.textContent = 'R$ ' + window.vigilanciaBrl(total);
        if (alvoItens) alvoItens.textContent = marcados.length;
    };

    // Selo do item (vigiando / desligado). Marcação que não muda de estado depois do toggle é a
    // mesma mentira do cabeçalho: o usuário acha que está sendo vigiado.
    window.vigilanciaAtualizarSelo = function (caixa, ligada) {
        const selo = caixa.closest('label')?.querySelector('[data-item-selo]');

        if (!selo) return;

        selo.textContent = ligada ? 'vigiando' : 'desligado';
        selo.style.backgroundColor = ligada ? 'var(--ui-tint-green-bg)' : 'var(--ui-surface-muted)';
        selo.style.borderColor = ligada ? 'var(--ui-tint-green-border)' : 'var(--ui-border-soft)';
        selo.style.color = ligada ? 'var(--ui-tint-green-text)' : 'var(--ui-text-muted)';
    };

    /** Como a cadência escolhida se chama. Lê o rótulo do próprio cartão — uma fonte só. */
    window.vigilanciaCadenciaRotulo = function () {
        const cartao = document.querySelector('[data-cadencia-opcao="' + window.vigilanciaCadencia + '"] span');

        return cartao ? cartao.textContent.trim() : '';
    };

    /**
     * Troca a cadência de UMA assinatura viva — e com ela a mensalidade.
     *
     * Não passa por cancelar+reassinar: reassinar cobra um ciclo inteiro na hora e joga fora a
     * linha de base do acervo. O ciclo já pago não é refeito, e a tela precisa dizer isso — troca
     * silenciosa de preço é o que ninguém perdoa numa cobrança recorrente.
     */
    window.vigilanciaTrocarCadencia = async function (select) {
        const dias = Number(select.value);
        // Valor de onde a troca partiu, para desfazer a escolha se o usuário recusar (ou o servidor
        // recusar). Nasce no blade: sem ele, "Voltar" deixaria o select mostrando a cadência nova
        // que ninguém contratou.
        const anterior = select.dataset.anterior || String(dias);
        const rotulo = select.options[select.selectedIndex].textContent.trim();
        const preco = Number(window.vigilanciaPrecos[dias] || 0);

        const ok = await window.vigilanciaConfirmar({
            titulo: 'Trocar a frequência',
            acao: 'Trocar — R$ ' + window.vigilanciaBrl(preco) + '/mês',
            linhas: [
                'Esta vigilância passa a ser verificada <strong>' + window.vigilanciaEscapar(rotulo) + '</strong>.',
                '<span class="block px-3 py-2 rounded" style="background-color: var(--ui-surface-muted); border: 1px solid var(--ui-border-soft)">' +
                'Nova mensalidade: <strong>R$ ' + window.vigilanciaBrl(preco) + '/mês</strong>' +
                '<span class="block text-sm text-gray-500">o ciclo já pago não é refeito — o valor novo vale da próxima cobrança</span></span>',
                dias > 1
                    ? '<span style="color: var(--ui-tint-amber-text)">Verificando com menos frequência, um processo novo pode demorar mais para aparecer.</span>'
                    : null,
            ].filter(Boolean),
        });

        if (!ok) {
            select.value = anterior;
            return;
        }

        select.disabled = true;

        try {
            const r = await fetch('/app/vigilancia/' + select.dataset.id + '/cadencia', {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ frequencia_dias: dias }),
            });

            const dados = await r.json();

            if (!r.ok) throw new Error(dados.erro || 'Não foi possível trocar a frequência.');

            select.dataset.anterior = String(dias);

            // A caixa da assinatura carrega o preço que alimenta os totais do bloco e da carteira:
            // sem atualizá-la, o número da tela continuaria o de antes da troca.
            const caixa = select.closest('label')?.querySelector('[data-vig-item]');
            const estado = select.closest('label')?.querySelector('[data-item-estado]');

            if (caixa) caixa.dataset.preco = dados.preco_mensal;
            if (estado) {
                estado.textContent = 'R$ ' + window.vigilanciaBrl(parseFloat(dados.preco_mensal)) +
                    '/mês · ' + (dados.cadencia || '');
            }

            const bloco = select.closest('[data-parte-bloco]');
            if (bloco) window.vigilanciaAtualizarBloco(bloco);

            window.vigilanciaAvisar('Frequência trocada para ' + rotulo + '.', 'success');
        } catch (e) {
            select.value = anterior;
            window.vigilanciaAvisar(e.message || 'Não foi possível trocar a frequência.', 'error');
        } finally {
            select.disabled = false;
        }
    };

    /**
     * Liga/desliga UM tribunal de uma parte já vigiada.
     *
     * Cada caixa é uma assinatura mensal inteira, não uma preferência: por isso confirma antes,
     * com o valor escrito, e desfaz a marcação se o servidor recusar. Marcação que fica ligada
     * depois de um erro é a pior mentira possível aqui — o usuário acha que está sendo vigiado.
     */
    window.vigilanciaAlternarTribunal = async function (caixa) {
        const ligar = caixa.checked;
        const bloco = caixa.closest('[data-parte-bloco]');
        const estado = caixa.closest('label')?.querySelector('[data-item-estado]');
        const nome = caixa.dataset.nome;
        const rotulo = caixa.dataset.rotulo;
        // Versão para `innerHTML` do diálogo. O toast recebe o texto cru — quem escapa lá é o
        // `vigilanciaAvisar`, e escapar duas vezes mostraria "&amp;" no lugar do "&" do nome.
        const nomeHtml = window.vigilanciaEscapar(nome);
        const rotuloHtml = window.vigilanciaEscapar(rotulo);
        const [tribunal, grau] = (caixa.dataset.destino || '').split('|');
        const combinacao = caixa.dataset.parte + '|' + caixa.dataset.destino;

        const ok = ligar
            ? await window.vigilanciaConfirmar({
                titulo: 'Ligar vigilância',
                acao: 'Ligar — R$ ' + window.vigilanciaBrl(window.vigilanciaPrecoAtual()) + '/mês',
                linhas: [
                    '<strong>' + nomeHtml + '</strong> passa a ser vigiada em <strong>' + rotuloHtml + '</strong>.',
                    '<span class="block px-3 py-2 rounded" style="background-color: var(--ui-surface-muted); border: 1px solid var(--ui-border-soft)">' +
                    'Custo: <strong>R$ ' + window.vigilanciaBrl(window.vigilanciaPrecoAtual()) + '/mês</strong>' +
                    '<span class="block text-sm text-gray-500">verificação ' + window.vigilanciaCadenciaRotulo() +
                    ', cobrada do seu saldo a cada ciclo</span></span>',
                    '<span class="text-sm text-gray-500">Desligar a qualquer momento nesta tela.</span>',
                ],
            })
            : await window.vigilanciaConfirmar({
                titulo: 'Desligar vigilância',
                acao: 'Desligar',
                perigo: true,
                linhas: [
                    '<strong>' + nomeHtml + '</strong> deixa de ser vigiada em <strong>' + rotuloHtml + '</strong>.',
                    'Você para de ser avisado de processo <strong>novo</strong> contra ela nesse acervo — e não saber que o processo existe é justamente o risco que a vigilância cobre.',
                ],
            });

        if (!ok) {
            caixa.checked = !ligar;
            return;
        }

        caixa.disabled = true;

        try {
            if (ligar) {
                const r = await fetch('{{ route('app.vigilancia.assinar') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        alvo: caixa.dataset.parte,
                        tribunal,
                        grau: Number(grau),
                        frequencia_dias: window.vigilanciaCadencia,
                    }),
                });

                const dados = await r.json();

                if (!r.ok) throw new Error(dados.erro || 'Não foi possível ligar a vigilância.');

                caixa.dataset.id = dados.id;
                caixa.dataset.preco = dados.preco_mensal;
                window.vigilanciaJaVigiadas.add(combinacao);
                if (estado) {
                    estado.textContent = 'R$ ' + window.vigilanciaBrl(parseFloat(dados.preco_mensal)) +
                        '/mês · ' + (dados.cadencia || '') + ' · ligada agora';
                }
                window.vigilanciaAtualizarSelo(caixa, true);
                window.vigilanciaAvisar(rotulo + ' ligado para ' + nome + '.', 'success');
            } else if (!caixa.dataset.id) {
                // Sem id não há o que cancelar no servidor: a linha já estava desligada e o clique
                // é só ruído. Bater em /app/vigilancia/ sem id devolveria 405 e um erro mentiroso.
                window.vigilanciaAvisar(rotulo + ' já estava desligado.', 'info');
            } else {
                const r = await fetch('/app/vigilancia/' + caixa.dataset.id, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                        'Accept': 'application/json',
                    },
                });

                if (!r.ok) throw new Error('Não foi possível desligar a vigilância.');

                caixa.dataset.id = '';
                caixa.dataset.preco = window.vigilanciaPrecoAtual();
                window.vigilanciaJaVigiadas.delete(combinacao);
                if (estado) {
                    estado.textContent = 'R$ ' + window.vigilanciaBrl(window.vigilanciaPrecoAtual()) +
                        '/mês se ligar (' + window.vigilanciaCadenciaRotulo() + ')';
                }
                window.vigilanciaAtualizarSelo(caixa, false);
                window.vigilanciaAvisar(rotulo + ' desligado para ' + nome + '.', 'info');
            }

            if (bloco) window.vigilanciaAtualizarBloco(bloco);
            // A conta do lote usa a mesma lista de "já vigiadas" — sem isso ela cobraria de novo
            // o que acabou de ser ligado aqui.
            window.vigilanciaResumo();
        } catch (e) {
            caixa.checked = !ligar;
            window.vigilanciaAvisar(e.message || 'Não foi possível concluir. Tente novamente.', 'error');
        } finally {
            caixa.disabled = false;
        }
    };
</script>
