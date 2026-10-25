<x-abas-produto familia="processos" atual="vigilancia" />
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
    $contadorSemanal = $cotaPartes['disponiveis'].' de '.$cotaPartes['limite'].' vagas disponíveis';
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
        'saldo' => 'Pausada por saldo insuficiente — sem verificação até a recarga.',
        'cobertura' => 'Tribunal indisponível no momento — verificação suspensa até a origem voltar.',
        'documento' => 'Documento inválido para consulta — corrija o cadastro da parte.',
        'cota_plano' => 'Fora da cota do plano — verificação suspensa.',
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
                $estado = ['tipo' => 'pausada', 'texto' => $motivoPausa[$v->pausada_motivo] ?? 'Pausada — sem verificação no momento.'];
            } elseif (! $coberto) {
                $estado = ['tipo' => 'pausada', 'texto' => 'Fora da cobertura atual — não há verificação neste tribunal e grau.'];
            } elseif ($escopoTjsp) {
                $estado = ['tipo' => 'parcial', 'texto' => $escopoTjsp['titulo'].' — consulte os acervos e datas acima.'];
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

    {{-- ═══ Contratação em três etapas, na própria página ═══ --}}
    <section class="vig-contratar" data-vig-tela="contratar" hidden aria-labelledby="vig-contratar-titulo">
        <nav class="vig-trilha" aria-label="Caminho">
            <button type="button" class="vig-link" data-vig-sair>← Vigilância</button>
            <span aria-hidden="true">›</span>
            <span>Nova vigilância</span>
        </nav>
        <h2 id="vig-contratar-titulo" tabindex="-1" data-vig-titulo>Quem você quer vigiar?</h2>
        <p class="vig-contratar__sub" data-vig-subtitulo>Escolha um ou mais clientes. Você define os tribunais e a frequência na próxima etapa.</p>

        <ol class="vig-etapas" aria-label="Etapas da contratação">
            <li><button type="button" data-vig-ir="cliente" aria-current="step"><b>1</b><span>Cliente<small>Quem vigiar</small></span></button></li>
            <li><button type="button" data-vig-ir="cobertura" disabled><b>2</b><span>Cobertura e frequência<small>Tribunais, graus e ritmo</small></span></button></li>
            <li><button type="button" data-vig-ir="revisao" disabled><b>3</b><span>Revisão<small>Confirme e ative</small></span></button></li>
        </ol>

        <p class="vig-mensagem" data-vig-mensagem role="status" aria-live="polite"></p>

        {{-- Etapa 1 — Cliente --}}
        <div class="vig-etapa" data-vig-etapa="cliente">
            @if(empty($partes))
                <div class="vig-vazio vig-vazio--etapa">
                    <h3>Nenhum cliente ou participante com CPF/CNPJ</h3>
                    <p>A vigilância consulta por documento. Cadastre o CPF ou CNPJ da parte para vigiá-la.</p>
                    <a href="{{ route('app.clientes') }}" data-link data-no-active class="vig-botao">Ir aos clientes</a>
                </div>
            @else
                <div class="vig-filtro">
                    <label class="vig-busca vig-busca--grande">
                        <span class="sr-only">Buscar cliente, CPF ou CNPJ</span>
                        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="m20 20-3.5-3.5"/></svg>
                        <input type="search" data-vig-busca-parte placeholder="Busque um cliente, CPF ou CNPJ" autocomplete="off">
                    </label>
                    <div class="vig-filtro__acoes">
                        <span data-vig-conta-partes>0 selecionados</span>
                        <button type="button" class="vig-link" data-vig-marcar="parte">Selecionar os visíveis</button>
                        <button type="button" class="vig-link" data-vig-limpar="parte">Limpar</button>
                    </div>
                </div>
                <div class="vig-opcoes" role="group" aria-label="Clientes e partes com CPF/CNPJ">
                    @foreach($partes as $parte)
                        @php $jaTem = $vigiadasPorParte[$parte['chave']] ?? 0; @endphp
                        <label class="vig-opcao" data-vig-parte-linha
                               data-busca="{{ mb_strtolower($parte['nome'].' '.$parte['documento'].' '.($parte['documento_formatado'] ?? '')) }}">
                            <input type="checkbox" data-vig-parte-opcao value="{{ $parte['chave'] }}" data-nome="{{ $parte['nome'] }}">
                            <span class="vig-opcao__texto">
                                <strong>{{ $parte['nome'] }}</strong>
                                <small>{{ $parte['tipo'] ?? (str_starts_with($parte['chave'], 'cliente:') ? 'Cliente' : 'Participante') }} · {{ $parte['documento_formatado'] ?? $parte['documento'] }}</small>
                            </span>
                            @if($jaTem > 0)
                                <span class="vig-etiqueta">Já vigiada em {{ $jaTem }} {{ $jaTem === 1 ? 'tribunal/grau' : 'tribunais/graus' }}</span>
                            @endif
                        </label>
                    @endforeach
                </div>
                <p class="vig-lista__vazia" data-vig-partes-vazia hidden>Nenhum cliente com esse termo. Partes sem CPF/CNPJ não aparecem aqui.</p>
            @endif
        </div>

        {{-- Etapa 2 — Cobertura e frequência --}}
        <div class="vig-etapa" data-vig-etapa="cobertura" hidden>
            <div class="vig-config">
                <div class="vig-config__principal">
                    <section class="vig-bloco" aria-labelledby="vig-bloco-tribunais">
                        <div class="vig-bloco__topo">
                            <div>
                                <h3 id="vig-bloco-tribunais">Tribunais e graus</h3>
                                <p>Onde procurar processo novo. Selecione um ou mais.</p>
                            </div>
                            <button type="button" class="vig-link" data-vig-marcar="destino">Selecionar os visíveis</button>
                        </div>
                        <label class="vig-busca">
                            <span class="sr-only">Buscar tribunal</span>
                            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="m20 20-3.5-3.5"/></svg>
                            <input type="search" data-vig-busca-destino placeholder="Buscar tribunal (ex.: TJSP, Acre)" autocomplete="off">
                        </label>
                        <ul class="vig-tribunais">
                            @foreach($cobertura as $item)
                                <li class="vig-tribunal" data-vig-tribunal-linha data-busca="{{ mb_strtolower($item['sigla'].' '.$item['descricao']) }}">
                                    <div class="vig-tribunal__id">
                                        <x-logo-tribunal :sigla="$item['sigla']" />
                                        <span><strong>{{ $item['sigla'] }}</strong><small>{{ $item['descricao'] }}</small></span>
                                    </div>
                                    <div class="vig-tribunal__graus">
                                        @foreach($item['graus'] as $grau)
                                            @php $chaveDestino = $item['segmento'].'|'.$grau; @endphp
                                            <label class="vig-grau">
                                                <input type="checkbox" data-vig-destino-opcao value="{{ $chaveDestino }}"
                                                       data-rotulo="{{ $item['sigla'] }} · {{ $grau }}º grau">
                                                <span>
                                                    {{ $grau }}º grau
                                                    <small data-vig-preco-destino="{{ $chaveDestino }}"></small>
                                                    <small class="vig-grau__ja" data-vig-ja-destino="{{ $chaveDestino }}" hidden></small>
                                                </span>
                                            </label>
                                        @endforeach
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        <p class="vig-lista__vazia" data-vig-destinos-vazia hidden>Nenhum tribunal com esse termo.</p>
                        <p class="vig-aviso vig-aviso--info">
                            <strong>Fora dos tribunais e graus selecionados, processo novo não será detectado.</strong>
                            A vigilância consulta por CPF/CNPJ, por amostragem, e não garante completude.
                        </p>
                    </section>

                    <section class="vig-bloco" aria-labelledby="vig-bloco-frequencia">
                        <div class="vig-bloco__topo">
                            <div>
                                <h3 id="vig-bloco-frequencia">Com que frequência verificamos?</h3>
                                <p>{{ $cobrancaPorVerificacao ? 'Cada verificação custa o mesmo que a consulta avulsa do tribunal. Verificamos em dia útil.' : 'Valores por combinação, por mês. Verificamos em dia útil.' }}</p>
                            </div>
                        </div>
                        <div class="vig-frequencias" role="radiogroup" aria-labelledby="vig-bloco-frequencia">
                            @foreach($cadencias as $cadencia)
                                @php [$cadMin, $cadMax] = $faixaCadencia($cadencia['dias'], (float) $cadencia['preco']); @endphp
                                <label class="vig-frequencia" data-cadencia-opcao="{{ $cadencia['dias'] }}">
                                    <input type="radio" name="vig-frequencia" value="{{ $cadencia['dias'] }}" @checked($cadencia['dias'] === $cadenciaPadrao)>
                                    <span class="vig-frequencia__nome">{{ $cadencia['dias'] === 7 ? 'Semanal · a cada 7 dias' : ucfirst($cadencia['rotulo']) }}</span>
                                    <span class="vig-frequencia__info">Cerca de {{ $cadencia['varreduras'] }} {{ $cadencia['varreduras'] === 1 ? 'verificação' : 'verificações' }} por mês</span>
                                    <span class="vig-frequencia__preco" data-vig-faixa="{{ $cadencia['dias'] }}">
                                        @if($cadMin === $cadMax)
                                            {{ $rotuloPreco($cadMax) }}{{ $cobrancaPorVerificacao && $cadMax > 0 ? ' estimados' : '' }}
                                        @else
                                            {{ $cadMin <= 0 ? 'sem custo' : $brl($cadMin) }} a {{ $brl($cadMax) }}/mês{{ $cobrancaPorVerificacao ? ' estimados' : '' }}
                                        @endif
                                    </span>
                                    @if($cadencia['dias'] === 7 && $cotaPartes['limite'] > 0)
                                        <span class="vig-frequencia__cota" data-cota-partes-semanal>Cota do plano: {{ $contadorSemanal }}</span>
                                    @endif
                                </label>
                            @endforeach
                        </div>
                    </section>
                </div>

                <aside class="vig-selecao" aria-labelledby="vig-selecao-titulo">
                    <h3 id="vig-selecao-titulo">Sua seleção</h3>
                    <dl>
                        <div><dt>Clientes</dt><dd data-vig-sel-partes>—</dd></div>
                        <div><dt>Tribunais e graus</dt><dd data-vig-sel-destinos>—</dd></div>
                        <div><dt>Frequência</dt><dd data-vig-sel-frequencia>—</dd></div>
                        <div><dt>Combinações</dt><dd data-vig-sel-combinacoes>—</dd></div>
                    </dl>
                    <p class="vig-selecao__unidade">Combinação = cliente × tribunal × grau. {{ $cobrancaPorVerificacao ? 'Cobrança por verificação; o total mensal é estimado e depende das consultas realizadas.' : 'Cada uma é uma assinatura mensal própria.' }}</p>
                    <p class="vig-selecao__valor" data-vig-sel-valor></p>
                    @if($cotaPartes['limite'] > 0)
                        <p class="vig-selecao__cota">
                            <strong>Cota do plano:</strong> {{ $contadorSemanal }}. Vale para verificação semanal
                            ou mais espaçada em tribunais elegíveis.
                        </p>
                    @endif
                    <p class="vig-selecao__nota">Inclusão na cota, recusas e valor final são conferidos na revisão, antes de ativar.</p>
                </aside>
            </div>
        </div>

        {{-- Etapa 3 — Revisão (conteúdo calculado pelo servidor) --}}
        <div class="vig-etapa" data-vig-etapa="revisao" hidden>
            <div data-vig-revisao></div>
            <div class="vig-condicoes">
                <h3>Condições</h3>
                <ul>
                    <li>{{ $cobrancaPorVerificacao ? 'Cada verificação é debitada do saldo pelo preço avulso vigente do tribunal para sua conta, desde a primeira busca. A frequência define quando consultar; não concede verificações gratuitas.' : 'Cobrança mensal recorrente, debitada do saldo a partir da primeira verificação de cada combinação, enquanto estiver ativa.' }}</li>
                    <li>Combinações incluídas na cota do plano não são cobradas enquanto houver vaga; sem vaga, a verificação fica suspensa.</li>
                    <li>{{ $cobrancaPorVerificacao ? 'Sem saldo, a verificação não é feita e a combinação fica pausada. Encerrar interrompe as próximas verificações e cobranças. Combinações incluídas na cota do plano preservam seus benefícios.' : 'Sem saldo no ciclo, a combinação fica pausada até a recarga. Encerrar interrompe as próximas cobranças; o ciclo já pago não é refeito.' }}</li>
                    <li>Apenas os tribunais e graus selecionados, por amostragem: a vigilância não garante completude dos dados do Judiciário.</li>
                    <li><strong>Acompanhar movimentações é uma contratação separada.</strong> A vigilância procura processos novos; não monitora os processos encontrados.</li>
                </ul>
            </div>
            <label class="vig-aceite">
                <input type="checkbox" data-vig-aceite>
                <span>Conferi clientes, tribunais, frequência e valores e autorizo esta contratação recorrente, inclusive as combinações incluídas na cota.</span>
            </label>
        </div>

        {{-- Resultado --}}
        <div class="vig-etapa" data-vig-etapa="resultado" hidden>
            <div data-vig-resultado></div>
            <div id="vigilancia-espera"></div>
        </div>

        <div class="vig-contratar__rodape" data-vig-rodape>
            <button type="button" class="vig-botao" data-vig-voltar>Cancelar</button>
            <button type="button" class="vig-botao vig-botao--principal" data-vig-avancar>Continuar</button>
        </div>
    </section>

    {{-- Confirmação de gestão (troca de frequência e encerramento). A contratação NÃO passa por
         aqui: ela se confirma na etapa de revisão. --}}
    <x-modal-painel id="vigilancia-confirma"
                    titulo="Confirmar"
                    largura="28rem"
                    :z="60"
                    fechar="window.vigilanciaConfirmaFechar && window.vigilanciaConfirmaFechar()"
                    :fundo="false">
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
