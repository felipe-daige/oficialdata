@php
    $reais = fn ($valor) => 'R$ '.number_format((float) $valor, 2, ',', '.');
    $numero = fn ($valor) => number_format((float) $valor, 0, ',', '.');
    [$atual, $anterior] = $periodos;
    foreach ([&$atual, &$anterior] as &$p) {
        // Receita por comprador: o ticket do período, que os dois totais sozinhos não mostram.
        $p['ticket'] = $p['compradores'] > 0 ? round($p['receita'] / $p['compradores'], 2) : 0.0;
    }
    unset($p);

    // Variação contra o período anterior. Sem base (anterior zero) não existe percentual: dizer
    // "+100%" ou "infinito" inventaria um número.
    $variacao = function (float $agora, float $antes): array {
        if ($antes == 0.0) {
            return $agora == 0.0
                ? ['tom' => 'neutro', 'seta' => null, 'texto' => 'Sem variação']
                : ['tom' => 'neutro', 'seta' => null, 'texto' => 'Sem base anterior'];
        }
        $pct = ($agora - $antes) / $antes * 100;
        if (abs($pct) < 0.05) {
            return ['tom' => 'neutro', 'seta' => null, 'texto' => 'Sem variação'];
        }
        $casas = abs($pct) >= 10 ? 0 : 1;

        return [
            'tom' => $pct > 0 ? 'alta' : 'queda',
            'seta' => $pct > 0 ? 'alta' : 'queda',
            'texto' => ($pct > 0 ? '+' : '-').number_format(abs($pct), $casas, ',', '.').'%',
            'leitura' => ($pct > 0 ? 'Aumento de ' : 'Queda de ').number_format(abs($pct), $casas, ',', '.').'%',
        ];
    };

    $cards = [
        ['chave' => 'receita', 'rotulo' => 'Receita aprovada', 'fmt' => $reais, 'apoio' => 'Pagamentos confirmados de clientes'],
        ['chave' => 'compradores', 'rotulo' => 'Compradores únicos', 'fmt' => $numero, 'apoio' => 'Contas com ao menos um pagamento'],
        ['chave' => 'ticket', 'rotulo' => 'Receita por comprador', 'fmt' => $reais, 'apoio' => 'Receita aprovada ÷ compradores'],
        ['chave' => 'cadastros', 'rotulo' => 'Novos titulares', 'fmt' => $numero, 'apoio' => 'Contas de clientes criadas'],
    ];

    $unidade = $agrupar === 'semana' ? 'semana' : 'dia';
    $baldes = $serie['baldes'];
    $temParcial = collect($baldes)->contains('parcial', true);
    $pagamentosNoPeriodo = array_sum(array_column($baldes, 'pagamentos'));
    $porAssinante = $pagantes > 0 ? $mrr / $pagantes : 0;
@endphp

<div class="admin-page ax w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
    <div class="ax-topo">
        <h1 data-admin-title>Analytics executivo</h1>
        <span>Atualizado em {{ \App\Support\HoraBr::agora() }}</span>
    </div>
    @include('autenticado.admin.partials.nav', ['tab' => 'analytics'])

    <section class="ax-dia ax-card" aria-labelledby="ax-lucro-titulo">
        <div class="ax-dia-resumo">
            <div>
                <h2 id="ax-lucro-titulo">Lucro do dia</h2>
                <p class="ax-card-valor">{{ $reais($hoje['total']['margem']) }}</p>
                <p class="ax-apoio">Margem bruta até agora · {{ $hoje['data'] }} · horário de Brasília</p>
            </div>
            <div>
                <h3>Receita do dia</h3>
                <p class="ax-dia-receita">{{ $reais($hoje['depositos'] + $hoje['planos']) }}</p>
                <p class="ax-apoio">Depósitos {{ $reais($hoje['depositos']) }} · Planos {{ $reais($hoje['planos']) }}</p>
            </div>
        </div>
        <p class="ax-dia-regra">O lucro considera o saldo pago consumido pelos clientes, desconta os estornos e os custos diretos registrados. Bônus, mensalidades, impostos e despesas fixas ficam fora da margem.</p>
        @if($hoje['total']['pendencias'])
            <p class="ax-dia-pendente">Apuração parcial · Há valores pendentes de medição nas origens indicadas.</p>
        @endif
        <div class="ax-dia-tabela">
            <table>
                <caption class="sr-only">Composição do lucro do dia por origem, em reais</caption>
                <thead><tr><th scope="col">Origem</th><th scope="col">Consumo pago</th><th scope="col">Custo direto</th><th scope="col">Margem</th></tr></thead>
                <tbody>
                    @foreach($hoje['linhas'] as $origem => $linha)
                        <tr><th scope="row">{{ $origem }} @if($linha['pendencias'])<small>(parcial)</small>@endif</th>
                            <td>{{ $reais($linha['consumo']) }}</td><td>{{ $reais($linha['custo']) }}</td><td>{{ $reais($linha['margem']) }}</td></tr>
                    @endforeach
                </tbody>
                <tfoot><tr><th scope="row">Total</th><td>{{ $reais($hoje['total']['consumo']) }}</td><td>{{ $reais($hoje['total']['custo']) }}</td><td>{{ $reais($hoje['total']['margem']) }}</td></tr></tfoot>
            </table>
        </div>
    </section>

    <section class="ax-hoje" aria-labelledby="ax-hoje-titulo">
        <div>
            <h2 id="ax-hoje-titulo">Receita recorrente mensal (MRR)</h2>
            <p class="ax-heroi">{{ $reais($mrr) }}</p>
            <p class="ax-apoio">Hoje · somente mensalidades confirmadas de clientes; contas internas, vencidas e sem pagamento ficam fora.</p>
        </div>
        <dl class="ax-hoje-lado">
            <div><dt>Assinaturas pagantes</dt><dd>{{ $numero($pagantes) }}</dd></div>
            <div><dt>Por assinante</dt><dd>{{ $pagantes > 0 ? $reais($porAssinante) : '-' }}</dd></div>
        </dl>
    </section>

    <div class="ax-filtros">
        <nav class="ax-segmento" aria-label="Período de análise">
            <span class="ax-segmento-rotulo" aria-hidden="true">Período</span>
            @foreach([7, 30, 90] as $opcao)
                <a data-link data-no-active href="{{ route('app.admin.analytics', ['periodo' => $opcao]) }}"
                   @if($opcao === $dias) aria-current="page" @endif>{{ $opcao }} dias</a>
            @endforeach
        </nav>
        <nav class="ax-segmento" aria-label="Agrupamento dos gráficos">
            <span class="ax-segmento-rotulo" aria-hidden="true">Gráficos</span>
            @foreach(['dia' => 'Por dia', 'semana' => 'Por semana'] as $codigo => $rotulo)
                @if(in_array($codigo, $agrupamentos, true))
                    <a data-link data-no-active href="{{ route('app.admin.analytics', ['periodo' => $dias, 'agrupar' => $codigo]) }}"
                       @if($codigo === $agrupar) aria-current="page" @endif>{{ $rotulo }}</a>
                @else
                    <span class="ax-segmento-off" title="Escolha 30 ou 90 dias para ver por semana">{{ $rotulo }}</span>
                @endif
            @endforeach
        </nav>
        <p class="ax-intervalo">
            {{ $atual['intervalo'] }}, comparado com {{ $anterior['intervalo'] }}
            <span>Dias completos até ontem, horário de Brasília</span>
        </p>
    </div>

    <section aria-labelledby="ax-desempenho-titulo">
        <h2 id="ax-desempenho-titulo" class="sr-only">Desempenho comercial nos últimos {{ $dias }} dias</h2>
        <div class="ax-cards">
            @foreach($cards as $card)
                @php
                    $agora = (float) $atual[$card['chave']];
                    $antes = (float) $anterior[$card['chave']];
                    $v = $variacao($agora, $antes);
                @endphp
                <article class="ax-card">
                    <h3>{{ $card['rotulo'] }}</h3>
                    <p class="ax-card-valor">{{ $card['chave'] === 'ticket' && $atual['compradores'] === 0 ? '-' : ($card['fmt'])($agora) }}</p>
                    <p class="ax-variacao ax-variacao--{{ $v['tom'] }}">
                        @if($v['seta'])
                            <svg viewBox="0 0 12 12" width="12" height="12" aria-hidden="true">
                                <path d="{{ $v['seta'] === 'alta' ? 'M6 2 11 9H1z' : 'M6 10 1 3h10z' }}" fill="currentColor"/>
                            </svg>
                            <span class="sr-only">{{ $v['leitura'] }}</span><span aria-hidden="true">{{ $v['texto'] }}</span>
                        @else
                            {{ $v['texto'] }}
                        @endif
                        <span class="ax-variacao-contra">vs. período anterior</span>
                    </p>
                    <p class="ax-card-anterior">Anterior: <span>{{ $card['chave'] === 'ticket' && $anterior['compradores'] === 0 ? '-' : ($card['fmt'])($antes) }}</span></p>
                    <p class="ax-card-apoio">{{ $card['apoio'] }}</p>
                </article>
            @endforeach
        </div>
    </section>

    <section class="ax-graficos" aria-label="Evolução no período">
        @include('autenticado.admin.partials.grafico-colunas', [
            'id' => 'ax-receita',
            'titulo' => 'Receita aprovada por '.$unidade,
            'resumo' => $reais($atual['receita']).' em '.$numero($pagamentosNoPeriodo).' '.($pagamentosNoPeriodo === 1 ? 'pagamento' : 'pagamentos'),
            'baldes' => $baldes,
            'series' => [
                ['chave' => 'assinaturas', 'rotulo' => 'Assinaturas', 'cor' => 1],
                ['chave' => 'saldo', 'rotulo' => 'Saldo pré-pago', 'cor' => 2],
            ],
            'formato' => 'reais',
            'unidade' => $unidade,
            'detalhe' => fn ($b) => $b['pagamentos'] > 0 ? $numero($b['pagamentos']).' '.($b['pagamentos'] === 1 ? 'pagamento' : 'pagamentos') : null,
            'vazio' => 'Nenhum pagamento aprovado no período.',
        ])
        @include('autenticado.admin.partials.grafico-colunas', [
            'id' => 'ax-cadastros',
            'titulo' => 'Novos titulares por '.$unidade,
            'resumo' => $numero($atual['cadastros']).' '.($atual['cadastros'] === 1 ? 'conta criada' : 'contas criadas').', sem contas internas',
            'baldes' => $baldes,
            'series' => [['chave' => 'cadastros', 'rotulo' => 'Novos titulares', 'cor' => 1]],
            'formato' => 'numero',
            'unidade' => $unidade,
            'vazio' => 'Nenhuma conta de cliente criada no período.',
        ])
    </section>
    @if($temParcial)
        <p class="ax-nota">Colunas esmaecidas são semanas parciais: entram só os dias do período. A dica e a tabela mostram quantos.</p>
    @endif
</div>

<style>
    .ax {
        --ax-s1: #257de0;
        --ax-s2: #f47230;
        --ax-alta: var(--ui-tint-green-text);
        --ax-alta-bg: var(--ui-tint-green-bg);
        --ax-queda: var(--ui-tint-red-text);
        --ax-queda-bg: var(--ui-tint-red-bg);
        color: var(--ui-text);
    }
    :root[data-theme="dark"] .ax { --ax-s1: #338ced; --ax-s2: #e76624; }

    .ax-topo { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 4px 16px; margin-bottom: 16px; }
    .ax-topo h1 { font-size: 24px; font-weight: 650; letter-spacing: -.01em; color: var(--ui-text); }
    .ax-topo > span { font-size: 14px; color: var(--ui-text-muted); }

    .ax-hoje { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 20px 40px;
        margin: 0 0 24px; padding: 24px; border: 1px solid var(--ui-border); border-radius: 10px; background: var(--ui-surface); }
    .ax-hoje h2 { font-size: 16px; font-weight: 600; color: var(--ui-text-soft); }
    .ax-heroi { font-size: 48px; font-weight: 650; letter-spacing: -.03em; line-height: 1.1; margin: 8px 0; color: var(--ui-text); }
    .ax-apoio { font-size: 14px; color: var(--ui-text-muted); max-width: 60ch; }
    .ax-hoje-lado { display: flex; gap: 32px; }
    .ax-hoje-lado dt { font-size: 14px; color: var(--ui-text-muted); }
    .ax-hoje-lado dd { font-size: 24px; font-weight: 650; margin-top: 4px; color: var(--ui-text); }

    .ax-dia { margin-bottom: 24px; }
    .ax-dia-resumo { display: flex; flex-wrap: wrap; align-items: baseline; gap: 16px 56px; }
    .ax-dia h2 { font-size: 20px; font-weight: 650; }
    .ax-dia-receita { font-size: 24px; font-weight: 600; margin: 6px 0; }
    .ax-dia-regra, .ax-dia-pendente { margin-top: 16px; font-size: 14px; color: var(--ui-text-soft); }
    .ax-dia-pendente { color: var(--ui-tint-amber-text); }
    .ax-dia-tabela { margin-top: 12px; overflow-x: auto; }
    .ax-dia table { width: 100%; border-collapse: collapse; font-size: 16px; font-variant-numeric: tabular-nums; }
    .ax-dia th, .ax-dia td { padding: 8px; text-align: right; border-top: 1px solid var(--ui-border-soft); }
    .ax-dia th:first-child { text-align: left; padding-left: 0; }
    .ax-dia thead th { font-size: 14px; color: var(--ui-text-soft); }
    .ax-dia tbody th { font-weight: 500; }
    .ax-dia td { white-space: nowrap; }
    .ax-dia tfoot { font-weight: 650; }
    @media (max-width: 639px) {
        .ax-dia th, .ax-dia td { padding: 8px 4px; }
        .ax-dia table { font-size: 14px; }
    }

    .ax-filtros { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 20px; margin-bottom: 16px; }
    .ax-segmento { display: inline-flex; align-items: center; gap: 4px; padding: 4px; border: 1px solid var(--ui-border);
        border-radius: 10px; background: var(--ui-surface); }
    .ax-segmento-rotulo { font-size: 14px; color: var(--ui-text-muted); padding: 0 8px 0 6px; }
    .ax-segmento a, .ax-segmento-off { display: inline-flex; align-items: center; min-height: 36px; padding: 0 14px; border-radius: 7px;
        font-size: 15px; font-weight: 550; color: var(--ui-text-soft); text-decoration: none; white-space: nowrap; }
    .ax-segmento a:hover { background: var(--ui-surface-muted); color: var(--ui-text); }
    .ax-segmento a:focus-visible { outline: 2px solid var(--ui-focus); outline-offset: 2px; }
    .ax-segmento a[aria-current] { background: var(--ui-action-solido); color: #fff; }
    .ax-segmento-off { color: var(--ui-text-faint); cursor: not-allowed; }
    .ax-intervalo { font-size: 14px; color: var(--ui-text-soft); }
    .ax-intervalo span { display: block; color: var(--ui-text-muted); }

    .ax-cards { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; margin-bottom: 24px; }
    .ax-card { border: 1px solid var(--ui-border); border-radius: 10px; background: var(--ui-surface); padding: 20px; min-width: 0; }
    .ax-card h3 { font-size: 14px; font-weight: 600; color: var(--ui-text-soft); }
    .ax-card-valor { font-size: 30px; font-weight: 650; letter-spacing: -.03em; line-height: 1.2; margin: 10px 0 8px; color: var(--ui-text); overflow-wrap: anywhere; }
    .ax-variacao { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; font-size: 14px; }
    .ax-variacao > svg, .ax-variacao > span[aria-hidden] { color: inherit; }
    .ax-variacao--alta, .ax-variacao--queda, .ax-variacao--neutro { font-weight: 650; }
    .ax-variacao--alta { color: var(--ax-alta); }
    .ax-variacao--queda { color: var(--ax-queda); }
    .ax-variacao--neutro { color: var(--ui-text-soft); }
    .ax-variacao-contra { font-weight: 400; color: var(--ui-text-muted); }
    .ax-card-anterior { margin-top: 12px; padding-top: 12px; border-top: 1px solid var(--ui-border-soft); font-size: 14px; color: var(--ui-text-soft); }
    .ax-card-anterior span { white-space: nowrap; }
    .ax-card-apoio { margin-top: 8px; font-size: 14px; color: var(--ui-text-muted); }

    .ax-graficos { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
    .ax-grafico { margin: 0; min-width: 0; border: 1px solid var(--ui-border); border-radius: 10px; background: var(--ui-surface); padding: 20px; }
    .ax-grafico-cabeca { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 8px 20px; margin-bottom: 20px; }
    .ax-grafico h3 { font-size: 16px; font-weight: 650; color: var(--ui-text); }
    .ax-grafico figcaption p { font-size: 14px; color: var(--ui-text-muted); margin-top: 2px; }
    .ax-legenda { display: flex; flex-wrap: wrap; gap: 4px 16px; font-size: 14px; color: var(--ui-text-soft); list-style: none; margin: 0; padding: 0; }
    .ax-legenda li { display: inline-flex; align-items: center; gap: 6px; }
    .ax-chave { width: 12px; height: 12px; border-radius: 3px; }
    .ax-cor-1 { background: var(--ax-s1); }
    .ax-cor-2 { background: var(--ax-s2); }

    .ax-plot { display: grid; grid-template-columns: 40px minmax(0, 1fr); grid-template-rows: 220px auto; column-gap: 10px; }
    .ax-plot--reais { grid-template-columns: 72px minmax(0, 1fr); }
    .ax-eixo-y { position: relative; }
    .ax-eixo-y span { position: absolute; right: 0; transform: translateY(50%); font-size: 13px; line-height: 1; color: var(--ui-text-muted);
        font-variant-numeric: tabular-nums; white-space: nowrap; }
    .ax-area { position: relative; border-radius: 4px; }
    .ax-area:focus-visible { outline: 2px solid var(--ui-focus); outline-offset: 4px; }
    .ax-grade { position: absolute; left: 0; right: 0; height: 1px; background: var(--ui-border-soft); }
    .ax-grade--base { background: var(--ui-border); }
    .ax-colunas { position: absolute; inset: 0; display: grid; }
    .ax-coluna { position: relative; display: flex; align-items: flex-end; justify-content: center; border-radius: 4px; cursor: default; }
    .ax-coluna.is-ativa { background: color-mix(in srgb, var(--ui-text) 6%, transparent); }
    .ax-barra { display: flex; flex-direction: column-reverse; gap: 2px; width: min(24px, 72%); min-height: 2px;
        border-radius: 4px 4px 0 0; overflow: hidden; }
    .ax-barra > span { flex: 1 1 0; min-height: 2px; }
    .ax-coluna.is-ativa .ax-barra { filter: brightness(1.12); }
    .ax-coluna--parcial .ax-barra { opacity: .5; }
    .ax-vazio { position: absolute; inset: 0; display: grid; place-items: center; font-size: 14px; color: var(--ui-text-muted); pointer-events: none; }
    .ax-eixo-x { grid-column: 2; position: relative; height: 28px; }
    .ax-eixo-x span { position: absolute; top: 8px; transform: translateX(-50%); font-size: 13px; color: var(--ui-text-muted);
        font-variant-numeric: tabular-nums; white-space: nowrap; }

    .ax-dica { position: absolute; top: 0; z-index: 5; min-width: 168px; max-width: 240px; padding: 10px 12px; border-radius: 8px;
        border: 1px solid var(--ui-border); background: var(--ui-surface-raised); box-shadow: 0 6px 20px var(--ui-shadow);
        font-size: 14px; color: var(--ui-text-soft); pointer-events: none; }
    .ax-dica[hidden] { display: none; }
    .ax-dica-titulo { color: var(--ui-text-muted); margin-bottom: 4px; }
    .ax-dica-total { font-size: 18px; font-weight: 650; color: var(--ui-text); font-variant-numeric: tabular-nums; }
    .ax-dica-linha { display: flex; align-items: center; gap: 8px; margin-top: 4px; }
    .ax-dica-linha i { width: 12px; height: 2px; border-radius: 1px; flex: none; }
    .ax-dica-linha b { font-weight: 650; color: var(--ui-text); font-variant-numeric: tabular-nums; }
    .ax-dica-extra { margin-top: 6px; color: var(--ui-text-muted); }

    .ax-tabela { margin-top: 12px; border-top: 1px solid var(--ui-border-soft); }
    .ax-tabela summary { display: flex; align-items: center; min-height: 44px; font-size: 14px; font-weight: 550; color: var(--ui-action); cursor: pointer; }
    .ax-tabela summary:focus-visible { outline: 2px solid var(--ui-focus); outline-offset: 2px; border-radius: 4px; }
    .ax-tabela-rolagem { max-height: 320px; overflow: auto; }
    .ax-tabela table { width: 100%; border-collapse: collapse; font-size: 14px; }
    .ax-tabela th, .ax-tabela td { padding: 8px 10px; border-bottom: 1px solid var(--ui-border-soft); text-align: right; white-space: nowrap;
        font-variant-numeric: tabular-nums; color: var(--ui-text-soft); }
    .ax-tabela th:first-child { text-align: left; }
    .ax-tabela thead th { position: sticky; top: 0; background: var(--ui-surface); font-weight: 600; color: var(--ui-text-muted); }
    .ax-tabela tbody th { font-weight: 400; color: var(--ui-text); }
    .ax-nota { margin-top: 12px; font-size: 14px; color: var(--ui-text-muted); }

    @media (max-width: 1199px) { .ax-cards { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 1023px) { .ax-graficos { grid-template-columns: minmax(0, 1fr); } }
    @media (max-width: 639px) {
        .ax-hoje { padding: 18px; }
        .ax-heroi { font-size: 40px; }
        .ax-card { padding: 14px; }
        .ax-card-valor { font-size: 22px; }
        .ax-card-apoio { display: none; }
        .ax-grafico { padding: 14px; }
        .ax-plot { grid-template-rows: 180px auto; }
        .ax-eixo-x .ax-x--alt { display: none; }
        .ax-filtros { align-items: stretch; }
        .ax-segmento { width: 100%; }
        .ax-segmento a, .ax-segmento-off { flex: 1; justify-content: center; padding: 0 8px; min-height: 40px; }
    }
    @media (max-width: 379px) { .ax-cards { grid-template-columns: minmax(0, 1fr); } }
</style>

<script>
    // Dica das colunas: hover, toque e teclado (setas, Home/End, Esc). Os listeners moram nos
    // elementos do #app, que o SPA descarta na troca de página, então não há o que limpar.
    // Texto entra por textContent: rótulos e valores vêm de atributos, nunca viram HTML.
    (function () {
        document.querySelectorAll('[data-ax-grafico]').forEach(function (grafico) {
            if (grafico.dataset.ligado) return;
            grafico.dataset.ligado = '1';
            const area = grafico.querySelector('[data-ax-area]');
            const dica = grafico.querySelector('[data-ax-dica]');
            const colunas = Array.from(grafico.querySelectorAll('[data-ax-coluna]'));
            if (!area || !dica || colunas.length === 0) return;
            let ativa = -1;

            function el(tag, classe, texto) {
                const n = document.createElement(tag);
                if (classe) n.className = classe;
                if (texto !== undefined) n.textContent = texto;
                return n;
            }

            function mostrar(i) {
                if (i < 0 || i >= colunas.length) return;
                if (ativa >= 0) colunas[ativa].classList.remove('is-ativa');
                ativa = i;
                const c = colunas[i];
                c.classList.add('is-ativa');
                dica.replaceChildren(el('div', 'ax-dica-titulo', c.dataset.titulo), el('div', 'ax-dica-total', c.dataset.total));
                let linhas = [];
                try { linhas = JSON.parse(c.dataset.linhas || '[]'); } catch (e) { linhas = []; }
                linhas.forEach(function (l) {
                    const linha = el('div', 'ax-dica-linha');
                    const chave = el('i', 'ax-cor-' + Number(l[2]));
                    linha.append(chave, el('b', null, l[1]), el('span', null, l[0]));
                    dica.append(linha);
                });
                if (c.dataset.extra) dica.append(el('div', 'ax-dica-extra', c.dataset.extra));
                dica.hidden = false;
                const larguraArea = area.clientWidth;
                const centro = c.offsetLeft + c.offsetWidth / 2;
                const largura = dica.offsetWidth;
                const esquerda = Math.max(0, Math.min(larguraArea - largura, centro - largura / 2));
                dica.style.left = esquerda + 'px';
            }

            function esconder() {
                if (ativa >= 0) colunas[ativa].classList.remove('is-ativa');
                ativa = -1;
                dica.hidden = true;
            }

            area.addEventListener('pointermove', function (e) {
                const c = e.target.closest('[data-ax-coluna]');
                if (c) mostrar(colunas.indexOf(c));
            });
            area.addEventListener('pointerdown', function (e) {
                const c = e.target.closest('[data-ax-coluna]');
                if (c) mostrar(colunas.indexOf(c));
            });
            area.addEventListener('pointerleave', function (e) {
                if (e.pointerType === 'mouse' && document.activeElement !== area) esconder();
            });
            area.addEventListener('focus', function () { mostrar(ativa >= 0 ? ativa : colunas.length - 1); });
            area.addEventListener('blur', esconder);
            area.addEventListener('keydown', function (e) {
                const destino = { ArrowLeft: ativa - 1, ArrowRight: ativa + 1, Home: 0, End: colunas.length - 1 }[e.key];
                if (destino !== undefined) {
                    e.preventDefault();
                    mostrar(Math.max(0, Math.min(colunas.length - 1, destino)));
                } else if (e.key === 'Escape') {
                    esconder();
                }
            });
        });
    })();
</script>
