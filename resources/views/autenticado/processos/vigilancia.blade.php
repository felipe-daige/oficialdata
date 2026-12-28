<link rel="stylesheet" href="{{ asset('css/vigilancia.css') }}?v={{ filemtime(public_path('css/vigilancia.css')) }}">
@php
    /**
     * Vigilância de partes: carteira com detalhe + contratação em três etapas na própria página.
     *
     * Vigilância DESCOBRE processo novo contra a parte nos tribunais contratados; o monitoramento de
     * processo acompanha movimentações de um número já conhecido. São produtos distintos e a tela
     * diz isso perto do botão e na revisão.
     *
     * A cobertura real fica visível antes do preço: quem não sabe que o processo existe também não
     * percebe que não foi avisado. Preço, inclusão na cota e recusas da contratação são calculados
     * no servidor (`PreviaVigilancia`) e a ativação exige o token daquela revisão.
     *
     * Spec: docs/verticais/advocacia/feats/vigilancia-da-parte.md
     */
    $habilitada = $habilitada ?? false;
    $cobrancaPorVerificacao = $cobrancaPorVerificacao ?? false;
    $precoMensal = $precoMensal ?? 0;
    $vigilancias = $vigilancias ?? collect();
    $cobertura = $cobertura ?? [];
    $partes = $partes ?? [];
    $saldo = $saldo ?? 0;
    $jaVigiadas = $jaVigiadas ?? [];
    $loteMax = $loteMax ?? 200;
    $cadencias = $cadencias ?? [];
    $cadenciaPadrao = $cadenciaPadrao ?? 1;
    $cotaPartes = $cotaPartes ?? ['limite' => 0, 'usadas' => 0, 'disponiveis' => 0];
    $precosPorDestino = $precosPorDestino ?? [];
    $precosAssinatura = $precosAssinatura ?? [];
    $processosRecentes = $processosRecentes ?? [];
    $achadosPorVigilancia = $achadosPorVigilancia ?? collect();
    $elegiveisCota = $elegiveisCota ?? [];
    $ufsSegmento = $ufsSegmento ?? [];
    // Nome curto da cadência no cartão da etapa 2; o rótulo completo fica no `title`.
    $nomeCadencia = fn (array $c) => match ((int) $c['dias']) { 1 => 'Todo dia útil', 7 => 'Semanal', 30 => 'Mensal', default => ucfirst($c['rotulo']) };
    // Usadas sobre o total, como o selo de consumo em toda a plataforma (Felipe, 24/12/2026).
    $contadorSemanal = $cotaPartes['usadas'].' de '.$cotaPartes['limite'].' Usadas';
    $rotuloPorDias = array_column($cadencias, 'rotulo', 'dias');
    // Assinatura numa cadência que saiu da tabela continua legível — "a cada N dias" nunca mente.
    $rotuloCadencia = fn ($dias) => $rotuloPorDias[(int) $dias] ?? 'a cada '.(int) $dias.' dias';
    $brl = fn (float $valor) => 'R$ '.number_format($valor, 2, ',', '.');
    $rotuloPreco = fn (float $valor) => $valor <= 0 ? 'sem custo' : 'R$ '.number_format($valor, 2, ',', '.').'/mês';

    // Cobertura por DOCUMENTO (a vigilância só consulta CPF/CNPJ). Estaduais e federais contados à
    // parte: "N de 27 tribunais estaduais" com federal dentro da conta prometeria alcance que não há.
    $estaduais = count(array_filter($cobertura, fn ($c) => str_starts_with((string) $c['segmento'], '8.')));
    $federais = count($cobertura) - $estaduais;

    // Um destino por CHAMADA (tribunal + grau): no TJSP, 1º e 2º grau são acervos separados.
    $destinosCobertos = [];
    foreach ($cobertura as $item) {
        foreach ($item['graus'] as $grau) {
            $destinosCobertos[$item['segmento'].'|'.$grau] = $item;
        }
    }

    // Faixa [min, max] de UMA cadência entre os destinos: o mesmo "toda semana" custa diferente
    // conforme o tribunal (robô próprio × InfoSimples) e o plano. Um número só mentiria.
    $faixaCadencia = function (int $dias, float $fallback) use ($precosPorDestino) {
        $valores = [];
        foreach ($precosPorDestino as $tabela) {
            if (isset($tabela[$dias])) {
                $valores[] = (float) $tabela[$dias];
            }
        }

        return $valores === [] ? [$fallback, $fallback] : [min($valores), max($valores)];
    };

    $motivoPausa = [
        'saldo' => 'Pausada por saldo insuficiente, sem verificação até a recarga.',
        'cobertura' => 'Tribunal indisponível no momento, verificação suspensa até a origem voltar.',
        'documento' => 'Documento inválido para consulta, corrija o cadastro da parte.',
        'cota_plano' => 'Fora da cota do plano, verificação suspensa.',
    ];

    // A carteira é agrupada por PARTE: a pergunta é "o que estou vigiando do fulano?".
    $porParte = [];
    foreach ($vigilancias as $v) {
        $chave = $v->chaveParte();
        $porParte[$chave]['nome'] ??= $v->nomeDaParte();
        $porParte[$chave]['documento'] ??= $v->documento();
        $porParte[$chave]['tipo'] = str_starts_with($chave, 'cliente:') ? 'Cliente' : 'Participante';
        $porParte[$chave]['itens'][] = $v;
    }

    foreach ($porParte as $chave => $grupo) {
        $linhas = [];
        foreach ($grupo['itens'] as $v) {
            $par = $v->tribunal.'|'.$v->grau;
            $sigla = \App\Support\Monitoramento\TribunalCnj::sigla($v->tribunal);
            $pausada = $v->pausada_motivo !== null || $v->status === \App\Models\VigilanciaParte::STATUS_PAUSADA;
            $coberto = isset($destinosCobertos[$par]);
            $achados = (int) ($achadosPorVigilancia[$chave.'|'.$par] ?? 0);
            $escopoTjsp = app(\App\Services\Monitoramento\EstadoVigilanciaTjsp::class)->apresentar($v);

            if ($pausada) {
                $estado = ['tipo' => 'pausada', 'texto' => $motivoPausa[$v->pausada_motivo] ?? 'Pausada, sem verificação no momento.'];
            } elseif (! $coberto) {
                $estado = ['tipo' => 'pausada', 'texto' => 'Fora da cobertura atual, não há verificação neste tribunal e grau.'];
            } elseif ($escopoTjsp) {
                $estado = ['tipo' => 'parcial', 'texto' => $escopoTjsp['titulo'].', consulte os acervos e datas acima.'];
            } elseif ($v->ultima_varredura_em === null) {
                $estado = ['tipo' => 'aguardando', 'texto' => 'Aguardando a primeira verificação.'];
            } else {
                $estado = ['tipo' => 'ativa', 'texto' => 'Última tentativa em '.$v->ultima_varredura_em->format('d/m/Y').' às '.$v->ultima_varredura_em->format('H:i').'.'];
            }

            $linhas[] = [
                'v' => $v,
                'ordem' => $sigla.' '.$v->grau,
                'sigla' => $sigla,
                'rotulo' => $sigla.' · '.$v->grau.'º grau',
                'descricao' => $destinosCobertos[$par]['descricao'] ?? 'fora da cobertura atual',
                'estado' => $estado,
                'pausada' => $pausada || ! $coberto,
                'achados' => $achados,
                'escopo_tjsp' => $escopoTjsp,
                // O recorte da própria assinatura (parte × tribunal × grau) no acervo.
                'url' => route('app.processos.acervo', ['alvo' => $chave, 'tribunal' => $v->tribunal, 'grau' => $v->grau, 'modo' => 'lista']),
                'custo' => $v->inclusa_plano ? 'Na cota do plano' : ($v->cobranca_por_verificacao
                    ? (isset($precosAssinatura[$v->id][$v->frequencia_dias])
                        ? $brl($precosAssinatura[$v->id][$v->frequencia_dias] / app(\App\Services\Monitoramento\VigilanciaPartes::class)->verificacoesNoMes($v->frequencia_dias)).'/verificação'
                        : 'Por verificação, conforme tabela avulsa')
                    : $rotuloPreco((float) $v->preco_mensal)),
                'precos' => $precosAssinatura[$v->id] ?? [],
            ];
        }
        usort($linhas, fn ($a, $b) => strcmp($a['ordem'], $b['ordem']));

        $datas = array_filter(array_map(fn ($v) => $v->tjsp_ultima_tentativa_em?->copy()->timezone('America/Sao_Paulo') ?? $v->ultima_varredura_em, $grupo['itens']));
        $pausadas = count(array_filter($linhas, fn ($l) => $l['pausada']));
        $porParte[$chave]['linhas'] = $linhas;
        $porParte[$chave]['mensal'] = array_sum(array_map(fn ($v) => (float) $v->preco_mensal, $grupo['itens']));
        $porParte[$chave]['achados'] = array_sum(array_column($linhas, 'achados'));
        $porParte[$chave]['ultima'] = $datas ? max($datas) : null;
        $porParte[$chave]['tem_tjsp'] = count(array_filter($linhas, fn ($l) => $l['escopo_tjsp'] !== null)) > 0;
        $porParte[$chave]['pausadas'] = $pausadas;
        // Estado da PARTE: pausa vence (é onde o cliente acha que está vigiado e não está); sem
        // nenhuma verificação ainda não é sucesso, é espera.
        $porParte[$chave]['estado'] = $pausadas > 0 ? 'pausada' : ($porParte[$chave]['tem_tjsp'] ? 'parcial' : ($datas ? 'ativa' : 'aguardando'));
        $porParte[$chave]['documento_formatado'] = $grupo['documento'] ? \App\Support\Documento::formatar($grupo['documento']) : null;
    }
    // A carteira é consultada por NOME ("cadê o fulano?"), nunca por ordem de contratação.
    uasort($porParte, fn ($a, $b) => strcmp(mb_strtolower($a['nome']), mb_strtolower($b['nome'])));

    $rotuloEstado = [
        'ativa' => 'Vigilância ativa',
        'aguardando' => 'Aguardando 1ª verificação',
        'pausada' => 'Com pausa',
        'parcial' => 'Verificação parcial',
    ];

    $carteiraMensal = array_sum(array_column($porParte, 'mensal'));
    $carteiraItens = $vigilancias->count();
    $pausadasSaldo = $vigilancias->where('pausada_motivo', 'saldo')->count();
    $vigiadasPorParte = array_map(fn ($g) => count($g['itens']), $porParte);

    $dadosJs = [
        'habilitada' => (bool) $habilitada,
        'porVerificacao' => (bool) $cobrancaPorVerificacao,
        'usuario' => (int) auth()->id(),
        'loteMax' => (int) $loteMax,
        'cadenciaPadrao' => (int) $cadenciaPadrao,
        'cadencias' => $cadencias,
        'precosDestino' => $precosPorDestino,
        'precoFallback' => (float) $precoMensal,
        'jaVigiadas' => array_values($jaVigiadas),
        'cota' => $cotaPartes,
        'elegiveisCota' => (object) $elegiveisCota,
        'ufsSegmento' => (object) $ufsSegmento,
        'saldo' => (float) $saldo,
        'rotas' => [
            'previa' => route('app.vigilancia.previa'),
            'ativar' => route('app.vigilancia.assinar-lote'),
            'recibo' => route('app.vigilancia.recibo-acervo'),
            'status' => route('app.vigilancia.status'),
            'base' => route('app.vigilancia'),
            'acervo' => route('app.processos.acervo'),
            'saldo' => route('app.saldo'),
        ],
    ];
@endphp

<div class="vig" id="vigilancia-page">
    @include('autenticado.processos._vigilancia-tjsp-painel', ['vigilanciasTjsp' => $vigilancias ?? collect()])
    <script type="application/json" id="vigilancia-dados">{!! json_encode($dadosJs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    {{-- Molde do cartão de espera (varredura de linha de base). Nasce no resultado da contratação.
         Spec: docs/plataforma/design-system/progresso-card.md --}}
    <x-processos.acompanhamento-molde />

    <header class="vig-cabecalho">
        <div class="vig-cabecalho__texto">
            <h1>Vigilância de partes</h1>
            <p>
                Avisa quando surge processo <strong>novo</strong> contra seus clientes nos tribunais
                escolhidos. Para acompanhar movimentações de um processo já conhecido, use o
                <a href="{{ route('app.processos.index') }}" data-link data-no-active>monitoramento de processos</a>.
            </p>
        </div>
        <div class="vig-cabecalho__acoes">
            <button type="button" class="vig-botao" onclick="coberturaModal('vigilancia-cobertura', true)">
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 16v-4m0-4h.01"/></svg>
                Cobertura e limites
            </button>
            <button type="button" class="vig-botao vig-botao--principal" data-vig-nova @disabled(! $habilitada)>
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                {{ $habilitada ? 'Nova vigilância' : 'Em breve' }}
            </button>
        </div>
    </header>

    @unless($habilitada)
        <p class="vig-aviso vig-aviso--ambar">
            <strong>Ainda não disponível para contratação.</strong>
            O motor está pronto e rodando em testes; o preço final ainda está sendo fechado com o custo
            real de cada varredura. As vigilâncias já contratadas continuam na carteira.
        </p>
    @endunless

    {{-- O LIMITE fica à vista, sem clique: fora da lista não detectamos, e a busca é amostragem. --}}
    <p class="vig-limite">
        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
        <span>
            <strong>Onde vigiamos hoje:</strong> {{ $estaduais }} de 27 tribunais estaduais{{ $federais > 0 ? ' e '.$federais.' '.($federais === 1 ? 'federal' : 'federais') : '' }}, por CPF/CNPJ.
            Ação fora desses tribunais não será detectada. A busca é amostragem, não garantia de completude.
            <button type="button" class="vig-link" onclick="coberturaModal('vigilancia-cobertura', true)">Ver tribunais</button>
        </span>
    </p>

    {{-- ═══ Carteira e detalhe ═══ --}}
    <div data-vig-tela="carteira">
        @if(empty($porParte))
            <section class="vig-vazio">
                <span class="vig-vazio__icone" aria-hidden="true">
                    <svg width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M1.5 12S5 5 12 5s10.5 7 10.5 7-3.5 7-10.5 7S1.5 12 1.5 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                </span>
                <h2>Nenhuma parte vigiada ainda</h2>
                <p>Escolha clientes e os tribunais onde quer saber de processo novo contra eles.</p>
                @if($habilitada)
                    <button type="button" class="vig-botao vig-botao--principal" data-vig-nova>Nova vigilância</button>
                @endif
            </section>
        @else
            <p class="vig-resumo">
                <span><strong>{{ $brl($carteiraMensal) }}</strong>/mês {{ $vigilancias->contains('cobranca_por_verificacao', true) ? 'estimados' : 'contratados' }}</span>
                <span>{{ $carteiraItens }} {{ $carteiraItens === 1 ? 'combinação' : 'combinações' }} em {{ count($porParte) }} {{ count($porParte) === 1 ? 'parte' : 'partes' }}</span>
                {{-- Contratado × pago: assinatura nova ainda não teve ciclo e a pausada não cobra. --}}
                <span>{{ \App\Support\Dinheiro::brl($gastoVigilancia30 ?? 0) }} pagos nos últimos 30 dias</span>
                @if($cotaPartes['limite'] > 0)
                    <span data-cota-partes-painel>Cota do plano: {{ $contadorSemanal }}</span>
                @endif
            </p>

            @if($pausadasSaldo > 0)
                <p class="vig-aviso vig-aviso--ambar">
                    <strong>{{ $pausadasSaldo }} {{ $pausadasSaldo === 1 ? 'vigilância pausada' : 'vigilâncias pausadas' }} por saldo.</strong>
                    Enquanto estiver pausada, não verificamos e você não é avisado de processo novo.
                    <a href="{{ route('app.saldo') }}" data-link data-no-active>Recarregar saldo</a>
                </p>
            @endif

            <div class="vig-carteira">
                <aside class="vig-lista" aria-labelledby="vig-lista-titulo">
                    <div class="vig-lista__topo">
                        <h2 id="vig-lista-titulo">Sua carteira <span>{{ count($porParte) }}</span></h2>
                    </div>
                    {{-- No celular a lista vira um seletor: um botão com a parte atual que abre a
                         mesma lista, com busca — nunca duas colunas disputando 390 px. --}}
                    <button type="button" class="vig-seletor" data-vig-seletor aria-expanded="false" aria-controls="vig-lista-painel">
                        <span class="vig-seletor__rotulo">Parte selecionada</span>
                        <span class="vig-seletor__nome" data-vig-seletor-nome>{{ reset($porParte)['nome'] }}</span>
                        <span class="vig-seletor__acao">Trocar</span>
                    </button>
                    <div class="vig-lista__painel" id="vig-lista-painel" data-vig-lista-painel>
                        <label class="vig-busca">
                            <span class="sr-only">Buscar na carteira</span>
                            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="m20 20-3.5-3.5"/></svg>
                            <input type="search" data-vig-busca-carteira placeholder="Buscar cliente ou documento" autocomplete="off">
                        </label>
                        <ul class="vig-lista__itens">
                            @foreach($porParte as $chave => $grupo)
                                <li>
                                    <button type="button" class="vig-item" data-vig-parte="{{ $chave }}"
                                            data-busca="{{ mb_strtolower($grupo['nome'].' '.($grupo['documento'] ?? '').' '.($grupo['documento_formatado'] ?? '')) }}"
                                            aria-current="{{ $loop->first ? 'true' : 'false' }}">
                                        <span class="vig-item__nome">{{ $grupo['nome'] }}</span>
                                        @if($grupo['documento_formatado'])
                                            <span class="vig-item__doc">{{ $grupo['documento_formatado'] }}</span>
                                        @endif
                                        <span class="vig-item__estado">
                                            <span class="vig-ponto vig-ponto--{{ $grupo['estado'] }}" aria-hidden="true"></span>
                                            {{ $rotuloEstado[$grupo['estado']] }} · {{ count($grupo['linhas']) }} {{ count($grupo['linhas']) === 1 ? 'tribunal/grau' : 'tribunais/graus' }}
                                        </span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                        <p class="vig-lista__vazia" data-vig-carteira-vazia hidden>Nenhuma parte com esse termo.</p>
                    </div>
                </aside>

                <div class="vig-detalhes">
                    @foreach($porParte as $chave => $grupo)
                        <article class="vig-detalhe" data-vig-detalhe="{{ $chave }}" data-chave="{{ $chave }}"
                                 aria-labelledby="vig-detalhe-{{ $loop->index }}" @unless($loop->first) hidden @endunless>
                            <header class="vig-detalhe__topo">
                                <span class="vig-avatar" aria-hidden="true">
                                    @if($grupo['tipo'] === 'Cliente')
                                        <svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16m0-10h2a2 2 0 0 1 2 2v8M3 21h18M8 7h4m-4 4h4m-4 4h4"/></svg>
                                    @else
                                        <svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path stroke-linecap="round" d="M4 21a8 8 0 0 1 16 0"/></svg>
                                    @endif
                                </span>
                                <div class="vig-detalhe__id">
                                    <h2 id="vig-detalhe-{{ $loop->index }}">{{ $grupo['nome'] }}</h2>
                                    <p>
                                        {{ $grupo['tipo'] }}@if($grupo['documento_formatado']) · {{ $grupo['documento_formatado'] }}@endif
                                    </p>
                                    <p>
                                        @if($grupo['ultima'])
                                            Última tentativa de verificação em {{ $grupo['ultima']->format('d/m/Y') }} às {{ $grupo['ultima']->format('H:i') }}
                                        @else
                                            Aguardando a primeira verificação
                                        @endif
                                    </p>
                                </div>
                                <span class="vig-selo vig-selo--{{ $grupo['estado'] }}">
                                    {{ $grupo['estado'] === 'pausada' ? $grupo['pausadas'].' '.($grupo['pausadas'] === 1 ? 'pausada' : 'pausadas') : $rotuloEstado[$grupo['estado']] }}
                                </span>
                            </header>

                            <section class="vig-secao" aria-label="Tribunais vigiados">
                                <div class="vig-secao__topo">
                                    <h3>Tribunais vigiados</h3>
                                    <span class="vig-secao__meta">{{ $brl($grupo['mensal']) }}/mês{{ collect($grupo['itens'])->contains('cobranca_por_verificacao', true) ? ' estimados' : '' }}</span>
                                </div>
                                <ul class="vig-destinos">
                                    @foreach($grupo['linhas'] as $linha)
                                        @php $v = $linha['v']; @endphp
                                        <li class="vig-destino {{ $linha['pausada'] ? 'vig-destino--pausada' : '' }}" data-vig-assinatura="{{ $v->id }}">
                                            <div class="vig-destino__id">
                                                <x-logo-tribunal :sigla="$linha['sigla']" />
                                                <div>
                                                    <strong>{{ $linha['rotulo'] }}</strong>
                                                    <span class="vig-destino__estado vig-destino__estado--{{ $linha['estado']['tipo'] }}">
                                                        {{ $linha['estado']['texto'] }}
                                                        @if($v->pausada_motivo === 'saldo')
                                                            <a href="{{ route('app.saldo') }}" data-link data-no-active>Recarregar</a>
                                                        @endif
                                                    </span>
                                                </div>
                                            </div>
                                            <div class="vig-destino__dados">
                                                <label class="vig-campo-mini">
                                                    <span>Frequência</span>
                                                    <select data-vig-cadencia data-id="{{ $v->id }}"
                                                            data-anterior="{{ (int) $v->frequencia_dias }}"
                                                            data-rotulo="{{ $linha['rotulo'] }}" data-nome="{{ $grupo['nome'] }}"
                                                            data-precos='@json((object) $linha['precos'])'
                                                            data-por-verificacao="{{ $v->cobranca_por_verificacao ? 'true' : 'false' }}"
                                                            @disabled(! $habilitada)>
                                                        @unless(isset($rotuloPorDias[(int) $v->frequencia_dias]))
                                                            <option value="{{ (int) $v->frequencia_dias }}" selected disabled>{{ $rotuloCadencia($v->frequencia_dias) }}</option>
                                                        @endunless
                                                        @foreach($cadencias as $cadencia)
                                                            <option value="{{ $cadencia['dias'] }}" @selected((int) $v->frequencia_dias === $cadencia['dias'])>{{ ucfirst($cadencia['rotulo']) }}</option>
                                                        @endforeach
                                                    </select>
                                                </label>
                                                <span class="vig-destino__custo" data-vig-custo>{{ $linha['custo'] }}</span>
                                                @if($linha['achados'] > 0)
                                                    <a href="{{ $linha['url'] }}" data-link data-no-active class="vig-destino__processos"
                                                       title="Ver no acervo os processos desta parte em {{ $linha['rotulo'] }}">
                                                        {{ $linha['achados'] }} {{ $linha['achados'] === 1 ? 'processo encontrado' : 'processos encontrados' }} →
                                                    </a>
                                                @else
                                                    <span class="vig-destino__processos vig-destino__processos--zero">{{ $linha['escopo_tjsp'] ? 'Verificação parcial; não comprova ausência de ações.' : 'Nenhum processo encontrado ainda' }}</span>
                                                @endif
                                                <button type="button" class="vig-link vig-link--perigo" data-vig-encerrar data-id="{{ $v->id }}"
                                                        data-rotulo="{{ $linha['rotulo'] }}" data-nome="{{ $grupo['nome'] }}" data-chave="{{ $chave }}">
                                                    Encerrar
                                                </button>
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                                <div class="vig-secao__rodape">
                                    <p>Cada cliente × tribunal × grau é uma combinação, com verificação e cobrança próprias.</p>
                                    @if($habilitada)
                                        <button type="button" class="vig-link" data-vig-nova data-alvo="{{ $chave }}">+ Adicionar tribunal</button>
                                    @endif
                                </div>
                            </section>

                            <section class="vig-secao" aria-label="Processos encontrados">
                                <div class="vig-secao__topo">
                                    <h3>Processos encontrados</h3>
                                    <a class="vig-link" href="{{ route('app.processos.acervo', ['alvo' => $chave]) }}" data-link data-no-active>Ver todos no acervo →</a>
                                </div>
                                @php $recentes = $processosRecentes[$chave] ?? []; @endphp
                                @if($recentes === [])
                                    <p class="vig-secao__nota">
                                        @if($grupo['ultima'])
                                            Nenhum processo desta parte no acervo destes tribunais até agora.
                                        @else
                                            A primeira verificação ainda não aconteceu; os processos aparecem aqui depois dela.
                                        @endif
                                    </p>
                                @else
                                    <ul class="vig-processos">
                                        @foreach($recentes as $p)
                                            <li>
                                                <a href="{{ route('app.processos.show', $p['id']) }}" data-link data-no-active class="vig-processos__numero">{{ $p['numero'] }}</a>
                                                <span class="vig-processos__classe">{{ $p['classe'] ?: 'Classe não informada' }}@if($p['assunto']) · {{ $p['assunto'] }}@endif</span>
                                                <span class="vig-processos__meta">
                                                    {{ $p['destino'] }}
                                                    @if($p['desde']) · no acervo desde {{ $p['desde']->format('d/m/Y') }}@endif
                                                    · {{ $p['monitorado'] ? 'movimentações acompanhadas' : 'movimentações não acompanhadas' }}
                                                </span>
                                            </li>
                                        @endforeach
                                    </ul>
                                    <p class="vig-secao__nota">
                                        Lista do acervo nestes tribunais e graus, inclusive processos cadastrados por outros caminhos.
                                        Acompanhar movimentações é uma contratação separada, feita no processo.
                                    </p>
                                @endif
                            </section>
                        </article>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    {{-- ═══ Contratação em três etapas, na própria página ═══
         Desenho aprovado em 27/10/2026: cabe numa tela de notebook sem rolar a página (só as listas
         rolam por dentro; a altura vem de `ajustarAltura()` no JS) e, no celular, empilha com o
         rodapé preso. Cobertura e limite seguem à vista na etapa 2, antes do preço. --}}
    <section class="vig-contratar" data-vig-tela="contratar" hidden aria-labelledby="vig-contratar-titulo">
        <header class="vig-contratar__topo">
            <div class="vig-contratar__titulo">
                <button type="button" class="vig-voltar" data-vig-sair>
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 18l-6-6 6-6"/></svg>
                    <span class="vig-voltar__rotulo">Vigilância</span>
                </button>
                <span class="vig-contratar__sep" aria-hidden="true"></span>
                <h2 id="vig-contratar-titulo" tabindex="-1" data-vig-titulo>Nova vigilância</h2>
            </div>
            <ol class="vig-etapas" aria-label="Etapas da contratação">
                <li><button type="button" data-vig-ir="cliente" aria-current="step"><b>1</b><span>Quem vigiar</span></button></li>
                <li><button type="button" data-vig-ir="cobertura" disabled><b>2</b><span>Onde e quando</span></button></li>
                <li><button type="button" data-vig-ir="revisao" disabled><b>3</b><span>Revisar e ativar</span></button></li>
            </ol>
        </header>
        <p class="vig-contratar__etapa" data-vig-subtitulo>Etapa 1 de 3 · Quem vigiar</p>
        <p class="vig-mensagem" data-vig-mensagem role="status" aria-live="polite"></p>

        {{-- Etapa 1 — Quem vigiar --}}
        <div class="vig-etapa vig-etapa--cliente" data-vig-etapa="cliente">
            @if(empty($partes))
                <div class="vig-vazio vig-vazio--etapa">
                    <h3>Nenhum cliente ou participante com CPF/CNPJ</h3>
                    <p>A vigilância consulta por documento. Cadastre o CPF ou CNPJ da parte para vigiá-la.</p>
                    <a href="{{ route('app.clientes') }}" data-link data-no-active class="vig-botao">Ir aos clientes</a>
                </div>
            @else
                <div class="vig-ferramentas">
                    <label class="vig-busca vig-busca--grande">
                        <span class="sr-only">Buscar cliente, CPF ou CNPJ</span>
                        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="m20 20-3.5-3.5"/></svg>
                        <input type="search" data-vig-busca-parte placeholder="Nome, CPF ou CNPJ, com ou sem acento e pontuação" autocomplete="off">
                    </label>
                    <div class="vig-segmentos" role="group" aria-label="Filtrar a lista">
                        @foreach(['todos' => 'Todos', 'cliente' => 'Clientes', 'participante' => 'Participantes', 'livres' => 'Sem vigilância'] as $filtro => $rotuloFiltro)
                            <button type="button" data-vig-filtro="{{ $filtro }}" aria-pressed="{{ $filtro === 'todos' ? 'true' : 'false' }}">{{ $rotuloFiltro }}<span data-vig-filtro-n="{{ $filtro }}"></span></button>
                        @endforeach
                    </div>
                </div>
                <div class="vig-bandeja">
                    <span class="vig-bandeja__rotulo" data-vig-bandeja-rotulo hidden>Selecionados</span>
                    <div class="vig-chips" data-vig-chips hidden></div>
                    <span class="vig-dica" data-vig-dica>Marque um ou mais. Os tribunais e a frequência da próxima etapa valem para todos.</span>
                    <div class="vig-bandeja__acoes">
                        <span data-vig-conta-partes>{{ count($partes) }} com CPF/CNPJ</span>
                        <button type="button" class="vig-link" data-vig-marcar="parte">Marcar os visíveis</button>
                        <button type="button" class="vig-link" data-vig-limpar="parte" hidden>Limpar</button>
                    </div>
                </div>
                <div class="vig-opcoes" role="group" aria-label="Clientes e partes com CPF/CNPJ">
                    @foreach($partes as $parte)
                        @php
                            $jaTem = $vigiadasPorParte[$parte['chave']] ?? 0;
                            $tipoParte = str_starts_with($parte['chave'], 'cliente:') ? 'cliente' : 'participante';
                        @endphp
                        <label class="vig-opcao" data-vig-parte-linha data-tipo="{{ $tipoParte }}" data-ja="{{ $jaTem }}" data-doc="{{ $parte['documento'] }}">
                            <input type="checkbox" data-vig-parte-opcao value="{{ $parte['chave'] }}" data-nome="{{ $parte['nome'] }}">
                            <span class="vig-opcao__texto">
                                <strong data-vig-nome>{{ $parte['nome'] }}</strong>
                                <small>{{ strlen($parte['documento']) === 11 ? 'CPF' : 'CNPJ' }} {{ $parte['documento_formatado'] ?? $parte['documento'] }} · {{ $parte['tipo'] ?? ucfirst($tipoParte) }}</small>
                            </span>
                            @if($jaTem > 0)
                                <span class="vig-etiqueta" title="Já vigiada em {{ $jaTem }} {{ $jaTem === 1 ? 'tribunal/grau' : 'tribunais/graus' }}">Vigiada em {{ $jaTem }}</span>
                            @endif
                        </label>
                    @endforeach
                </div>
                <p class="vig-lista__vazia" data-vig-partes-vazia hidden>Nenhum resultado. Só aparecem partes com CPF ou CNPJ cadastrado.</p>
            @endif
        </div>

        {{-- Etapa 2 — Onde e quando: a frequência fica em cima porque é ela que decide a cota. --}}
        <div class="vig-etapa vig-etapa--cobertura" data-vig-etapa="cobertura" hidden>
            <section class="vig-secao-contratar" aria-labelledby="vig-bloco-frequencia">
                <div class="vig-secao-contratar__topo">
                    <h3 id="vig-bloco-frequencia">Com que frequência? <small>{{ $cobrancaPorVerificacao ? 'preço por combinação (cliente × tribunal × grau), verificação em dia útil' : 'valor por combinação (cliente × tribunal × grau), por mês; verificação em dia útil' }}</small></h3>
                    @if($cotaPartes['limite'] > 0)
                        <span class="vig-cota {{ $cotaPartes['disponiveis'] > 0 ? '' : 'vig-cota--esgotada' }}" data-cota-partes-semanal>Cota do plano: {{ $contadorSemanal }}</span>
                    @endif
                </div>
                <div class="vig-frequencias" role="radiogroup" aria-labelledby="vig-bloco-frequencia">
                    @foreach($cadencias as $cadencia)
                        @php [$cadMin, $cadMax] = $faixaCadencia($cadencia['dias'], (float) $cadencia['preco']); @endphp
                        {{-- Duas linhas: nome e ritmo, depois o preço. Faixa entre tribunais vira
                             "a partir de"; o detalhe (cota, preço fora dela) fica no `title`. --}}
                        <label class="vig-frequencia" data-cadencia-opcao="{{ $cadencia['dias'] }}" title="{{ ucfirst($cadencia['rotulo']) }}">
                            <input type="radio" name="vig-frequencia" value="{{ $cadencia['dias'] }}" @checked($cadencia['dias'] === $cadenciaPadrao)>
                            <span class="vig-frequencia__nome">{{ $nomeCadencia($cadencia) }}</span>
                            <span class="vig-frequencia__vezes"><span aria-hidden="true">{{ $cadencia['dias'] === 1 ? '~' : '' }}{{ $cadencia['varreduras'] }}×/mês</span><span class="sr-only">, {{ $cadencia['varreduras'] }} {{ $cadencia['varreduras'] === 1 ? 'verificação' : 'verificações' }} por mês</span></span>
                            <span class="vig-frequencia__preco" data-vig-faixa="{{ $cadencia['dias'] }}">{{ $cadMax <= 0 ? 'sem custo' : ($cadMin === $cadMax ? '' : 'a partir de ').$brl($cadMin).'/mês' }}</span>
                        </label>
                    @endforeach
                </div>
            </section>

            <section class="vig-secao-contratar vig-secao-contratar--cresce" aria-labelledby="vig-bloco-tribunais">
                <div class="vig-secao-contratar__topo">
                    <h3 id="vig-bloco-tribunais">Onde procurar? <small data-vig-conta-destinos>1º e 2º grau por tribunal</small></h3>
                    <div class="vig-tribunais__acoes">
                        <label class="vig-busca vig-busca--mini">
                            <span class="sr-only">Filtrar tribunais</span>
                            <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="m20 20-3.5-3.5"/></svg>
                            <input type="search" data-vig-busca-destino placeholder="Filtrar: TJSP, Bahia…" autocomplete="off">
                        </label>
                        {{-- Rótulo curto no celular, para os três atalhos caberem numa linha. --}}
                        <button type="button" class="vig-mini" data-vig-marcar="destino" data-grau="1" aria-label="Marcar 1º grau em todos"><span class="vig-mini__longo">1º grau em todos</span><span class="vig-mini__curto" aria-hidden="true">Todos no 1º</span></button>
                        <button type="button" class="vig-mini" data-vig-marcar="destino" aria-label="Marcar 1º e 2º grau em todos"><span class="vig-mini__longo">1º e 2º em todos</span><span class="vig-mini__curto" aria-hidden="true">Todos 1º e 2º</span></button>
                        <button type="button" class="vig-mini" data-vig-limpar="destino">Limpar</button>
                    </div>
                </div>
                {{-- Agrupado por Justiça, com o logo do tribunal: a sigla sozinha não se reconhece
                     de relance. O título do grupo some quando o filtro esvazia o grupo. --}}
                @php
                    $gruposTribunais = [
                        'Justiça Estadual' => array_values(array_filter($cobertura, fn ($i) => str_starts_with((string) $i['segmento'], '8.'))),
                        'Justiça Federal' => array_values(array_filter($cobertura, fn ($i) => ! str_starts_with((string) $i['segmento'], '8.'))),
                    ];
                @endphp
                <div class="vig-tribunais">
                    @foreach($gruposTribunais as $nomeGrupo => $itensGrupo)
                        @continue($itensGrupo === [])
                        <section class="vig-tribunais__grupo" data-vig-grupo aria-label="{{ $nomeGrupo }}">
                            <h4 class="vig-tribunais__titulo">{{ $nomeGrupo }} <span>{{ count($itensGrupo) }}</span></h4>
                            <ul class="vig-tribunais__lista">
                                @foreach($itensGrupo as $item)
                                    @php
                                        $foraCota = $cotaPartes['limite'] > 0
                                            && collect($item['graus'])->contains(fn ($g) => ! ($elegiveisCota[$item['segmento'].'|'.$g] ?? false));
                                        // No grupo federal o prefixo "Federal — " só repete o título.
                                        $jurisdicao = preg_replace('/^Federal(?: —|:)\s*/u', '', $item['descricao']);
                                    @endphp
                                    <li class="vig-tribunal" data-vig-tribunal-linha data-busca="{{ mb_strtolower($item['sigla'].' '.$item['descricao']) }}" title="{{ $item['sigla'] }}: {{ $item['descricao'] }}">
                                        <x-logo-tribunal :sigla="$item['sigla']" />
                                        <span class="vig-tribunal__id">
                                            <strong>{{ $item['sigla'] }}@if($foraCota)<span class="vig-ponto-cota"><span class="sr-only">, fora da cota do plano</span></span>@endif</strong>
                                            <small>{{ $jurisdicao }}</small>
                                        </span>
                                        <span class="vig-tribunal__graus">
                                            @foreach($item['graus'] as $grau)
                                                @php $chaveDestino = $item['segmento'].'|'.$grau; @endphp
                                                <label class="vig-grau" title="{{ $grau }}º grau">
                                                    <input type="checkbox" data-vig-destino-opcao value="{{ $chaveDestino }}"
                                                           data-rotulo="{{ $item['sigla'] }} · {{ $grau }}º grau" aria-label="{{ $item['sigla'] }} {{ $grau }}º grau">
                                                    <span aria-hidden="true">{{ $grau }}º<span class="vig-grau__extenso"> grau</span></span>
                                                    <small class="sr-only" data-vig-ja-destino="{{ $chaveDestino }}" hidden></small>
                                                </label>
                                            @endforeach
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                </div>
                <p class="vig-lista__vazia" data-vig-destinos-vazia hidden>Nenhum tribunal com esse termo.</p>
            </section>

            <p class="vig-nota-cobertura">
                @if($cotaPartes['limite'] > 0 && in_array(false, $elegiveisCota, true))
                    <span><span class="vig-ponto-cota" aria-hidden="true"></span>Fora da cota do plano: cobrado em qualquer frequência.</span>
                @endif
                <span>Fora dos tribunais marcados, processo novo não é detectado. Busca por CPF/CNPJ, por amostragem.
                    <button type="button" class="vig-link" onclick="coberturaModal('vigilancia-cobertura', true)">Cobertura e limites</button></span>
            </p>
        </div>

        {{-- Etapa 3 — Revisar e ativar: conteúdo calculado pelo servidor, pintado pelo JS. --}}
        <div class="vig-etapa vig-etapa--revisao" data-vig-etapa="revisao" hidden>
            <section class="vig-rev-painel" aria-labelledby="vig-rev-titulo">
                <div class="vig-rev-painel__topo">
                    <div>
                        <h3 id="vig-rev-titulo">O que será ativado</h3>
                        <p><span data-vig-rev-sub></span> <button type="button" class="vig-link" data-vig-foco-limpar hidden>Ver todos</button></p>
                    </div>
                </div>
                <div class="vig-rev-corpo">
                    <figure class="vig-rev-mapa">
                        @include('autenticado.processos._vigilancia-mapa')
                        <figcaption><ul class="vig-mapa-legenda" data-vig-mapa-legenda></ul></figcaption>
                    </figure>
                    <div class="vig-rev-lista" data-vig-revisao></div>
                </div>
            </section>

            {{-- Custo e condições numa coluna só, que rola sozinha quando a janela é baixa. No
                 celular o invólucro some (display: contents) e a ordem vira custo → mapa → condições. --}}
            <div class="vig-rev-lado">
            <aside class="vig-rev-conta" aria-labelledby="vig-rev-custo">
                <div class="vig-rev-total">
                    <span id="vig-rev-custo">{{ $cobrancaPorVerificacao ? 'Custo mensal estimado' : 'Total mensal adicional' }}</span>
                    <strong data-vig-rev-total>-</strong>
                    <small data-vig-rev-total-sub></small>
                </div>
                <dl class="vig-rev-linhas" data-vig-rev-linhas></dl>
                <p class="vig-aviso vig-aviso--ambar" data-vig-rev-saldo hidden></p>
            </aside>

            <div class="vig-rev-condicoes">
                <h3 class="sr-only">Condições</h3>
                <ul class="vig-condicoes">
                    <li>{{ $cobrancaPorVerificacao ? 'Cada verificação é debitada do saldo pelo preço avulso do tribunal, só em dia útil.' : 'Cobrança mensal recorrente, debitada do saldo a partir da primeira verificação.' }}</li>
                    <li>Sem saldo, a combinação pausa e não avisa de processo novo.</li>
                    <li><strong>Acompanhar movimentações é uma contratação separada.</strong> A vigilância procura processo novo; não monitora os encontrados.</li>
                </ul>
                <ul class="vig-condicoes" data-vig-condicoes-extra hidden>
                    <li>{{ $cobrancaPorVerificacao ? 'O preço é o avulso vigente do tribunal para sua conta, desde a primeira busca. A frequência define quando consultar; não concede verificações gratuitas.' : 'A mensalidade de cada combinação é debitada enquanto ela estiver ativa.' }}</li>
                    <li>Combinações incluídas na cota do plano não são cobradas enquanto houver vaga; sem vaga, a verificação fica suspensa.</li>
                    <li>{{ $cobrancaPorVerificacao ? 'Encerrar interrompe as próximas verificações e cobranças. Combinações incluídas na cota do plano preservam seus benefícios.' : 'Encerrar interrompe as próximas cobranças; o ciclo já pago não é refeito.' }}</li>
                    <li>Apenas os tribunais e graus selecionados, por amostragem: a vigilância não garante completude dos dados do Judiciário.</li>
                    <li>Serviço auxiliar de acompanhamento: não substitui o Diário de Justiça nem o sistema do tribunal, e não é aviso oficial de citação ou prazo.</li>
                </ul>
                <button type="button" class="vig-link" data-vig-condicoes aria-expanded="false">Todas as condições</button>
            </div>
            </div>
        </div>

        {{-- Resultado --}}
        <div class="vig-etapa vig-etapa--resultado" data-vig-etapa="resultado" hidden>
            <div data-vig-resultado></div>
            <div id="vigilancia-espera"></div>
        </div>

        <div class="vig-contratar__rodape" data-vig-rodape>
            <div class="vig-rodape__esq">
                <p class="vig-rodape__resumo" data-vig-resumo></p>
                <label class="vig-aceite" data-vig-aceite-caixa hidden>
                    <input type="checkbox" data-vig-aceite>
                    <span>Conferi clientes, tribunais, frequência e valores e autorizo esta contratação recorrente, inclusive as combinações na cota.</span>
                </label>
            </div>
            <div class="vig-rodape__acoes">
                <div class="vig-rodape__total" data-vig-total hidden><small>{{ $cobrancaPorVerificacao ? 'por mês, estimado' : 'por mês' }}</small><strong data-vig-total-valor></strong></div>
                <button type="button" class="vig-botao" data-vig-voltar>Cancelar</button>
                <button type="button" class="vig-botao vig-botao--principal" data-vig-avancar>Continuar</button>
            </div>
        </div>
    </section>

    {{-- Confirmação de gestão (troca de frequência e encerramento). A contratação NÃO passa por
         aqui: ela se confirma na etapa de revisão. --}}
    <x-modal-painel id="vigilancia-confirma"
                    titulo="Confirmar"
                    tamanho="pequena"
                    :z="60"
                    fechar="window.vigilanciaConfirmaFechar && window.vigilanciaConfirmaFechar()">
        <div id="vigilancia-confirma-corpo" class="vig-confirma"></div>

        <x-slot:rodape>
            <div class="vig-confirma__acoes">
                <button type="button" id="vigilancia-confirma-nao" class="vig-botao">Voltar</button>
                <button type="button" id="vigilancia-confirma-sim" class="vig-botao vig-botao--principal">Confirmar</button>
            </div>
        </x-slot:rodape>
    </x-modal-painel>

    {{-- ⚠️ `coberturaPorDocumento()`, NÃO a `coberturaDetalhada()` do monitoramento: aqui só entra
         tribunal que aceita busca por CPF/CNPJ. --}}
    @php
        $coberturaComPrecos = app(\App\Services\Monitoramento\PrecoMonitoramento::class)
            ->anotarCobertura(auth()->user(), $cobertura);
        $planoCobertura = app(\App\Services\Entitlements\EntitlementService::class)->planFor(auth()->user())->nome;
    @endphp
    <x-modal-cobertura id="vigilancia-cobertura" :tribunais="$coberturaComPrecos"
                       :plano="$planoCobertura"
                       unidade-preco="varredura por parte e tribunal/instância"
                       titulo="Cobertura e limites"
                       variante="denso">
        <x-slot:resumo>
            Alertamos sobre processos novos por CPF/CNPJ.
            Os valores abaixo são <strong>por varredura</strong>, conforme o tribunal, a instância e o seu plano. Sem cobrança por processo encontrado.
        </x-slot:resumo>

        <x-slot:limite>
            <p><strong>Fora da lista, não detectamos.</strong> Cobertura: {{ $estaduais }} de 27 tribunais estaduais{{ $federais > 0 ? ' e '.$federais.' '.($federais === 1 ? 'federal' : 'federais') : '' }}, ampliada sem recontratar.</p>
            <p><strong>A busca é por amostragem:</strong> uma página por varredura. Processos podem demorar a aparecer ou não ser encontrados.</p>
        </x-slot:limite>

        <x-slot:nota>
            Cada varredura pesquisa uma parte no tribunal e na instância indicados.
        </x-slot:nota>
    </x-modal-cobertura>

    <p class="vig-rodape-legal">
        Serviço auxiliar de acompanhamento. Não substitui a consulta ao Diário de Justiça nem ao sistema
        do tribunal, e não constitui aviso oficial de citação ou prazo.
    </p>
</div>

<script src="{{ asset('js/vigilancia.js') }}?v={{ filemtime(public_path('js/vigilancia.js')) }}"></script>
