{{-- Resultado da busca processual nacional, quando ela termina (24/11/2026, protótipo aprovado pelo Felipe).
     Dados de `ResultadoBuscaNacional::montar()`: cada processo conta uma vez, no tribunal do próprio número.
     Cores só por token no CSS (`busca-nacional-lote.css`); o HTML diz o estado em `data-*`.
     A lista de processos vem sob demanda (`busca-nacional/processos`), 100 por vez. --}}
@php
    use App\Support\MapaBrasil;
    $r = $painel['resultado'];
    $num = fn (int $n): string => number_format($n, 0, ',', '.');
    $plural = fn (int $n, string $um, string $mais): string => $num($n).' '.($n === 1 ? $um : $mais);
    $desenho = MapaBrasil::desenho();
    $maior = MapaBrasil::maior($r['ufs']);
    $anos = \App\Services\Api\BuscaNacional\ResultadoBuscaNacional::anosResumidos($r['anos']);
    // Pedido do Felipe (25/11/2026): lista com poucos dias faltando é ressalva pequena, não aviso âmbar.
    $falhas = array_values(array_filter($r['avisos'], fn ($a) => ($a['tipo'] ?? 'falhou') === 'falhou'));
    $ressalvas = array_values(array_filter($r['avisos'], fn ($a) => ($a['tipo'] ?? 'falhou') !== 'falhou'));
    $maiorAno = max([1, ...array_values($anos)]);
    $semResposta = count($r['sem_resposta']);
    $complementos = collect($painel['pesquisas'])->filter(fn ($q) => ! empty($q['complemento']))->groupBy('sigla');
    $rotuloUf = fn (string $uf, array $u): string => $u['nome'].': '.($u['n'] > 0 ? $plural($u['n'], 'processo', 'processos') : 'sem processo').($u['aviso'] ? ', com tribunal que não respondeu' : '');
@endphp
<section class="bnr-topo" aria-label="Resultado da busca">
    <div class="bnr-topo__texto">
        @if ($r['total'] > 0)
            <p class="bnr-total">{{ $plural($r['total'], 'processo', 'processos') }}</p>
            <p class="bnr-total__det">
                em {{ $num($r['com_processo']) }} de {{ $plural($r['tribunais_total'], 'tribunal', 'tribunais') }}.
                @if (count($r['sem_processo']) > 0) Em {{ $num(count($r['sem_processo'])) }} a busca não achou processo{{ $semResposta > 0 ? '' : '.' }}@endif
                @if ($semResposta > 0){{ count($r['sem_processo']) > 0 ? 'e' : '' }} {{ $plural($semResposta, 'não respondeu', 'não responderam') }}.@endif
                @if ($r['nao_listados'] > 0) {{ $plural($r['nao_listados'], 'deles o tribunal só contou, sem listar', 'deles os tribunais só contaram, sem listar') }}.@endif
            </p>
        @else
            <p class="bnr-total">Nenhum processo</p>
            <p class="bnr-total__det">nos tribunais que responderam.@if ($semResposta > 0) {{ $plural($semResposta, 'não respondeu', 'não responderam') }}.@endif</p>
        @endif
    </div>
    <div class="bnr-acoes">
        <a class="bnr-botao" data-cheio href="{{ route('app.consulta.lote.baixar', ['id' => $lote->id], false) }}" data-download data-no-active>Baixar relatório em PDF</a>
        <a class="bnr-botao" href="{{ route('app.consulta.lote.busca-nacional.planilha', ['id' => $lote->id], false) }}" data-download data-no-active>Baixar planilha</a>
    </div>
    @if ($r['total'] > 0)
        <div class="bnr-esferas" role="group" aria-label="Filtrar por justiça">
            @foreach ($r['esferas'] as $chave => $e)
                <button type="button" class="bnr-esfera" data-bnr-esfera="{{ $chave }}" aria-pressed="false" @disabled($e['n'] === 0)>
                    <span class="bnr-esfera__nome"><i data-esfera="{{ $chave }}" aria-hidden="true"></i>{{ $e['nome'] }}</span>
                    <span class="bnr-esfera__n">{{ $num($e['n']) }}</span>
                </button>
            @endforeach
        </div>
    @endif
</section>

@if ($falhas !== [])
    <section class="bnr-avisos" aria-label="O que não foi confirmado">
        <h2 class="bnp-h2">O que esta busca não conseguiu confirmar</h2>
        <ul>
            @foreach ($falhas as $a)
                <li><strong>{{ $a['sigla'] }}{{ str_starts_with($a['sigla'], 'TRT') ? '' : ', '.$a['origem'] }}:</strong> {{ $a['texto'] }}{{ $a['tipo'] === 'falhou' && ! str_contains($a['texto'], 'cobrad') ? ' Não foi cobrado.' : '' }}</li>
            @endforeach
        </ul>
    </section>
@endif

@if ($r['total'] > 0)
    <div class="bnr-linha">
        <section class="bnp-cartao bnr-mapa" aria-label="Processos por estado" data-bnr-mapa>
            <div class="bnp-cartao__topo">
                <h2 class="bnp-h2">Por estado</h2>
                <button type="button" class="bnr-botao" data-bnr-limpar hidden>Ver todos</button>
            </div>
            <svg class="bnr-brasil" width="{{ $desenho['largura'] }}" height="{{ $desenho['altura'] }}" viewBox="0 0 {{ $desenho['largura'] }} {{ $desenho['altura'] }}" role="group" aria-label="Mapa do Brasil com o total de processos por estado">
                @foreach ($desenho['ufs'] as $uf => $e)
                    <path d="{{ $e['d'] }}" data-tom="{{ MapaBrasil::tom($r['ufs'][$uf]['n'], $maior) }}" data-bnr-uf="{{ $uf }}" role="button" tabindex="0" aria-pressed="false" aria-label="{{ $rotuloUf($uf, $r['ufs'][$uf]) }}"></path>
                @endforeach
                @foreach ($desenho['ufs'] as $uf => $e)
                    @if ($e['fora'])
                        <line x1="{{ $e['linha'][0] }}" y1="{{ $e['linha'][1] }}" x2="{{ $e['linha'][2] }}" y2="{{ $e['linha'][3] }}" aria-hidden="true"></line>
                        <text x="{{ $e['x'] }}" y="{{ $e['y'] }}" text-anchor="{{ $e['ancora'] }}" aria-hidden="true"><tspan>{{ $uf }}</tspan><tspan class="bnr-brasil__n" dx="6">{{ MapaBrasil::texto($r['ufs'][$uf]) }}</tspan></text>
                    @else
                        <text text-anchor="middle" aria-hidden="true"><tspan x="{{ $e['x'] }}" y="{{ $e['y'] - 3 }}">{{ $uf }}</tspan><tspan class="bnr-brasil__n" x="{{ $e['x'] }}" y="{{ $e['y'] + 14 }}">{{ MapaBrasil::texto($r['ufs'][$uf]) }}</tspan></text>
                    @endif
                @endforeach
            </svg>
            {{-- Tela estreita: no mapa os números ficariam ilegíveis; a grade é a do mapa ao vivo. --}}
            <div class="bnr-quadros" role="group" aria-label="Estados do Brasil">
                @foreach ($painel['ufs'] as $uf => $q)
                    <button type="button" class="bnr-quadro" data-bnr-uf="{{ $uf }}" data-tom="{{ MapaBrasil::tom($r['ufs'][$uf]['n'], $maior) }}" @if ($r['ufs'][$uf]['aviso'] && $r['ufs'][$uf]['n'] === 0) data-aviso @endif aria-pressed="false"
                            style="grid-column: {{ $q['col'] }}; grid-row: {{ $q['lin'] }}" aria-label="{{ $rotuloUf($uf, $r['ufs'][$uf]) }}">
                        <span aria-hidden="true">{{ $uf }}</span><span class="bnr-quadro__n" aria-hidden="true">{{ $r['ufs'][$uf]['n'] > 0 ? MapaBrasil::curto($r['ufs'][$uf]['n']) : ($r['ufs'][$uf]['aviso'] ? '!' : '') }}</span>
                    </button>
                @endforeach
            </div>
            <p class="bnr-nota">
                O número soma o TJ e o TRT do estado. Toque num estado para filtrar a lista.
                @if ($r['fora_do_mapa'] !== []) Fora do mapa, por não serem de um estado só: {{ implode(', ', array_map(fn ($f) => $f['nome'].' '.$num($f['n']), $r['fora_do_mapa'])) }}.@endif
                @if (array_filter($r['ufs'], fn ($u) => $u['aviso']) !== []) O sinal ! marca estado com tribunal que não respondeu.@endif
            </p>
        </section>

        @if ($anos !== [])
            <section class="bnp-cartao bnr-anos" aria-label="Processos por ano">
                <h2 class="bnp-h2">Por ano do processo</h2>
                <ul>
                    @foreach ($anos as $ano => $n)
                        <li><span>{{ $ano }}</span><span class="bnr-anos__trilho" aria-hidden="true"><span style="width: {{ max(2, (int) round($n / $maiorAno * 100)) }}%"></span></span><span class="bnr-anos__n">{{ $num($n) }}</span></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>

    <section class="bnp-cartao" aria-label="Tribunais com processo">
        <div class="bnp-cartao__topo bnr-lista__topo">
            <h2 class="bnp-h2" data-bnr-titulo aria-live="polite">Onde há processo</h2>
            <p class="bnr-nota">Cada processo conta uma vez, no tribunal de origem.</p>
        </div>
        <div class="bnr-lista">
            @foreach ($r['tribunais'] as $t)
                <details class="bnr-trib" data-bnr-linha data-uf="{{ $t['uf'] }}" data-esfera="{{ $t['esfera'] }}" data-bnp-det="trib:{{ $t['sigla'] }}"
                         data-bnr-url="{{ route('app.consulta.lote.busca-nacional.processos', ['id' => $lote->id, 'tribunal' => $t['sigla']], false) }}">
                    <summary>
                        <span class="bnr-trib__sigla" data-esfera="{{ $t['esfera'] }}">{{ $t['sigla'] }}</span>
                        <span class="bnr-trib__texto">
                            <span class="bnr-trib__nome">{{ $t['nome'] }}</span>
                            <span class="bnr-trib__det">{{ implode(', ', $t['origens']) ?: 'listado por outro tribunal' }}</span>
                        </span>
                        <span class="bnr-trib__n">{{ $num($t['n']) }}</span>
                    </summary>
                    @foreach ($complementos[$t['sigla']] ?? [] as $q)
                        @include('autenticado.consulta.partials._complemento-periodos-oferta', ['comp' => $q['complemento']])
                    @endforeach
                    <ul class="bnr-procs" data-bnr-procs></ul>
                    @if ($t['nao_listados'] > 0)
                        <p class="bnr-nota">O tribunal contou mais {{ $plural($t['nao_listados'], 'processo', 'processos') }} além dos listados. <a href="{{ route('app.consulta.lote.show', ['id' => $lote->id, 'visao' => 'completa']) }}" data-link data-no-active>Ver na visão completa</a></p>
                    @endif
                </details>
            @endforeach
        </div>
        @foreach ($ressalvas as $a)
            <p class="bnr-nota">Ressalva, {{ $a['sigla'] }}{{ str_starts_with($a['sigla'], 'TRT') ? '' : ' '.$a['origem'] }}: {{ $a['texto'] }}</p>
        @endforeach
        @if ($r['bndt'] > 0)
            <p class="bnr-nota">No cadastro de devedores trabalhistas (BNDT) {{ $r['bndt'] === 1 ? 'consta 1 processo, já somado' : 'constam '.$num($r['bndt']).' processos, já somados' }} no tribunal de origem.</p>
        @endif
    </section>
@endif

@php($alcance = $painel['alcance'] ?? [])
@if ($r['sem_processo'] !== [] || $r['inconclusivos'] !== [])
    <section class="bnp-cartao bnp-grupos" aria-label="Demais tribunais">
        @foreach ([['sem_processo', 'Nada encontrado'], ['inconclusivos', 'Sem conclusão']] as [$chave, $rotulo])
            @continue($r[$chave] === [])
            <details class="bnp-grupo" data-bnp-det="grupo:{{ $chave }}">
                <summary>
                    <i class="bnp-grupo__marca" data-grupo="{{ $chave }}" aria-hidden="true"></i>
                    <span class="bnp-grupo__rotulo">{{ $rotulo }}</span>
                    <span class="bnp-grupo__n">{{ $num(count($r[$chave])) }}</span>
                </summary>
                <div class="bnp-grupo__corpo"><ul class="bnp-tags">@foreach ($r[$chave] as $sigla)<li class="bnp-tag"><strong>{{ $sigla }}</strong></li>@endforeach</ul></div>
            </details>
        @endforeach
    </section>
@endif
<p class="bnp-nota">{{ $num($r['pesquisas']['respondidas']) }} de {{ $plural($r['pesquisas']['previstas'], 'pesquisa respondida', 'pesquisas respondidas') }}. TJ e TRF em 1º e 2º grau; a Justiça do Trabalho entra pela certidão de cada TRT. A busca alcança o que cada tribunal deixa pesquisar por CNPJ ou CPF: sistema antigo ou em migração, consultado só pelo número do processo, fica de fora.</p>
@if ($alcance !== [] || ($r['alvo']['tipo'] ?? null) === 'CNPJ')
    {{-- Nota discreta, com o mesmo texto do PDF (`AlcanceBuscaNacional::notas`): o resultado detalha o que a
         busca acha; o que ela não alcança fica à mão, sem disputar com os grupos (Felipe, 25/11/2026). --}}
    <details class="bnr-alcance-nota" data-bnp-det="nota:alcance">
        <summary>Alcance da busca</summary>
        @foreach (\App\Services\Api\BuscaNacional\AlcanceBuscaNacional::notas($alcance, ($r['alvo']['tipo'] ?? null) === 'CNPJ') as $nota)
            <p>{{ $nota }}</p>
        @endforeach
    </details>
@endif
