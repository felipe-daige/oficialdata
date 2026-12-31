{{-- Corpo da tela da busca processual nacional (20/11/2026, desenho "A · mapa por estado" aprovado
     pelo Felipe). Dados de `PainelBuscaNacional::montar()`; o mesmo HTML serve a página e o polling
     (`app.consulta.lote.busca-nacional`), que troca este bloco inteiro a cada 5 s enquanto a busca roda.
     Sem cor no HTML: estado e esfera saem em `data-*` e o CSS (`busca-nacional-lote.css`) pinta com
     os tokens `--ui-*`, então claro e escuro vêm do tema. --}}
@php
    $p = $painel;
    $pct = $p['previstas'] > 0 ? (int) round($p['feitas'] / $p['previstas'] * 100) : 0;
    $num = fn (int $n): string => number_format($n, 0, ',', '.');
    $processos = fn (int $n): string => $num($n).($n === 1 ? ' processo' : ' processos');
    $statusTxt = fn (array $q): string => match ($q['estado']) {
        'processo' => $processos($q['n']),
        'nada' => 'Nenhum processo',
        'inconclusivo' => 'Inconclusiva',
        'pesquisando' => 'Pesquisando agora',
        'fila' => 'Na fila',
        default => 'Não respondeu · sem cobrança',
    };
    $chip = ['estadual' => 'TJ', 'federal' => 'TRF', 'trabalhista' => 'TRT', 'superior' => 'STJ'];
    $esferaNome = ['estadual' => 'Justiça Estadual', 'federal' => 'Justiça Federal', 'trabalhista' => 'Justiça do Trabalho', 'superior' => 'Tribunal superior'];
    $alcance = function (array $q): string {
        if (str_starts_with($q['fonte'], 'ceat_trt_digital_nacional')) {
            return 'CEAT Digital';
        }
        if (str_starts_with($q['fonte'], 'ceat_trt_nacional')) {
            return 'CEAT física, acervo antigo';
        }

        return $q['grau'] ? $q['grau'].'º grau' : '1º e 2º grau';
    };
    $ufsTxt = fn (array $q): string => count($q['ufs']) === 1 ? \App\Support\Uf::nome($q['ufs'][0]) : implode(', ', $q['ufs']);
    $resumoUf = fn (array $u): string => match ($u['classe']) {
        'processo' => $u['n'] > 0 ? $processos($u['n']) : 'com processo',
        'pesquisando' => 'pesquisando',
        'fila' => 'na fila',
        'parcial' => 'em parte pesquisado',
        'ausente' => 'não pesquisado',
        default => 'sem processo',
    };
    $seloUf = fn (array $u): string => match ($u['classe']) {
        'processo' => $u['n'] > 0 ? $processos($u['n']) : 'Com processo',
        'pesquisando', 'parcial', 'fila' => 'Em andamento',
        default => 'Nenhum processo',
    };
    $agora = implode(', ', $p['agora']);
    $duracao = $p['minutos'] < 60
        ? $p['minutos'].' min'
        : intdiv($p['minutos'], 60).' h'.($p['minutos'] % 60 > 0 ? ' '.($p['minutos'] % 60).' min' : '');
@endphp
<div class="bnp-corpo" data-bnp-corpo data-terminal="{{ $p['terminal'] ? '1' : '0' }}">
@if ($p['resultado'] !== null)
    @include('autenticado.consulta.partials.busca-nacional-resultado')
@else

    <section class="bnp-faixa" aria-label="Andamento da busca">
        <div class="bnp-prog">
            <div class="bnp-prog__topo">
                <p class="bnp-prog__titulo">
                    <strong>{{ $p['feitas'] }} de {{ $p['previstas'] }}</strong> pesquisas
                    <span class="bnp-pilula" @if ($p['terminal']) data-fim @endif>{{ $p['terminal'] ? 'Concluída' : ($p['esperando'] ? 'Na fila' : 'Em andamento') }}</span>
                </p>
                <span class="bnp-meta">{{ $duracao }}</span>
            </div>
            <div class="bnp-barra" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $p['previstas'] }}" aria-valuenow="{{ $p['feitas'] }}" aria-label="Pesquisas concluídas">
                <div class="bnp-barra__cheia" @if ($p['terminal']) data-fim @endif style="width: {{ $pct }}%"></div>
            </div>
            @if ($p['terminal'])
                <p class="bnp-prog__texto">
                    Concluída em {{ $duracao }}.
                    @if ($p['resumo']['falhas'] > 0)
                        <span class="bnp-meta">{{ $p['resumo']['falhas'] }} {{ $p['resumo']['falhas'] === 1 ? 'pesquisa não respondeu e não foi cobrada' : 'pesquisas não responderam e não foram cobradas' }}.</span>
                    @endif
                </p>
            @else
                <p class="bnp-prog__texto">
                    @if ($agora !== '') Pesquisando agora: {{ $agora }}. @endif
                    <span class="bnp-meta">{{ $p['esperando'] ? 'Há outra busca na frente. A sua começa sozinha.' : 'Costuma levar até 30 min.' }} Pode sair desta tela: o resultado fica no Histórico.</span>
                </p>
            @endif
        </div>
        <div class="bnp-numeros">
            <div class="bnp-numero"><span class="bnp-numero__valor">{{ $num($p['resumo']['com_processo']) }}</span><span class="bnp-numero__rotulo">com processo</span></div>
            <div class="bnp-numero"><span class="bnp-numero__valor">{{ $num($p['resumo']['processos']) }}</span><span class="bnp-numero__rotulo">processos achados</span></div>
            <div class="bnp-numero"><span class="bnp-numero__valor" data-falha>{{ $num($p['resumo']['falhas']) }}</span><span class="bnp-numero__rotulo">não responderam</span></div>
        </div>
    </section>

    <div class="bnp-colunas">
        <section class="bnp-cartao bnp-mapa" aria-label="Mapa por estado">
            <div class="bnp-cartao__topo">
                <h2 class="bnp-h2">Por estado</h2>
                <span class="bnp-meta">toque num estado</span>
            </div>
            <div class="bnp-grade" role="group" aria-label="Estados do Brasil">
                @foreach ($p['ufs'] as $uf => $u)
                    <button type="button" class="bnp-uf" data-bnp-uf="{{ $uf }}" data-classe="{{ $u['classe'] }}" aria-pressed="false"
                            style="grid-column: {{ $u['col'] }}; grid-row: {{ $u['lin'] }}"
                            aria-label="{{ $u['nome'] }}: {{ $resumoUf($u) }}{{ $u['falha'] ? ', com tribunal que não respondeu' : '' }}"
                            @if ($u['classe'] === 'ausente') disabled @endif>
                        <span aria-hidden="true">{{ $uf }}</span>
                        <span class="bnp-pontos" aria-hidden="true">
                            @foreach ($u['esferas'] as $esfera => $estado)
                                <i class="bnp-ponto" data-esfera="{{ $esfera }}" data-estado="{{ $estado ?? 'ausente' }}"></i>
                            @endforeach
                        </span>
                        @if ($u['n'] > 0)
                            <span class="bnp-uf__n" aria-hidden="true">{{ $u['n'] > 999 ? number_format($u['n'] / 1000, 1, ',', '').'k' : $u['n'] }}</span>
                        @endif
                        @if ($u['falha'])
                            <span class="bnp-uf__falha" aria-hidden="true">!</span>
                        @endif
                    </button>
                @endforeach
            </div>
            <div class="bnp-legenda" aria-hidden="true">
                <span><i class="bnp-quad" data-classe="processo"></i>com processo</span>
                <span><i class="bnp-quad" data-classe="feito"></i>sem processo</span>
                <span><i class="bnp-quad" data-classe="pesquisando"></i>pesquisando</span>
                <span><i class="bnp-quad" data-classe="fila"></i>na fila</span>
                <span><i class="bnp-quad__falha">!</i>sem resposta</span>
            </div>
            <div class="bnp-legenda" aria-hidden="true">
                <span>pontos:</span>
                <span><i class="bnp-ponto" data-esfera="estadual" data-estado="nada"></i>TJ</span>
                <span><i class="bnp-ponto" data-esfera="federal" data-estado="nada"></i>TRF</span>
                <span><i class="bnp-ponto" data-esfera="trabalhista" data-estado="nada"></i>TRT</span>
            </div>
        </section>

        <div class="bnp-lado">
            <div aria-live="polite">
                @foreach ($p['ufs'] as $uf => $u)
                    @continue($u['pesquisas'] === [])
                    <section class="bnp-cartao bnp-painel" data-bnp-painel="{{ $uf }}" aria-label="{{ $u['nome'] }}" hidden>
                        <div class="bnp-painel__topo">
                            <div class="bnp-painel__nome">
                                <span>{{ $u['nome'] }}</span>
                                <span class="bnp-selo" data-classe="{{ $u['classe'] }}">{{ $seloUf($u) }}</span>
                            </div>
                            <button type="button" class="bnp-fechar" data-bnp-fechar aria-label="Fechar {{ $u['nome'] }}">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                            </button>
                        </div>
                        @foreach ($u['pesquisas'] as $q)
                            <div class="bnp-linha">
                                <span class="bnp-chip" data-esfera="{{ $q['esfera'] }}" aria-hidden="true">{{ $chip[$q['esfera']] }}</span>
                                <div class="bnp-linha__texto">
                                    <span class="bnp-linha__titulo">{{ $q['sigla'] ?? $q['fonte'] }} · {{ $alcance($q) }}</span>
                                    <span class="bnp-linha__det">{{ $esferaNome[$q['esfera']] }}</span>
                                    @if ($q['estado'] === 'processo')
                                        <details class="bnp-proc" data-bnp-det="uf:{{ $uf }}:{{ $q['fonte'] }}">
                                            <summary>Ver processos</summary>
                                            @include('autenticado.consulta.partials.busca-nacional-processos', ['q' => $q, 'lote' => $lote])
                                        </details>
                                    @endif
                                </div>
                                <span class="bnp-status" data-estado="{{ $q['estado'] }}">{{ $statusTxt($q) }}</span>
                            </div>
                        @endforeach
                    </section>
                @endforeach
            </div>

            <section class="bnp-cartao" aria-label="Onde achamos processo">
                <h2 class="bnp-h2">{{ $p['terminal'] ? 'Onde achamos processo' : 'Achados até agora' }}</h2>
                @forelse ($p['achados'] as $q)
                    <details class="bnp-achado" data-bnp-det="achado:{{ $q['fonte'] }}">
                        <summary>
                            <span class="bnp-chip" data-esfera="{{ $q['esfera'] }}" aria-hidden="true">{{ $chip[$q['esfera']] }}</span>
                            <span class="bnp-linha__texto">
                                <span class="bnp-linha__titulo">{{ $q['sigla'] ?? $q['fonte'] }} · {{ $alcance($q) }}</span>
                                <span class="bnp-linha__det">{{ $q['ufs'] !== [] ? $ufsTxt($q) : $esferaNome[$q['esfera']] }}</span>
                            </span>
                            <span class="bnp-achado__n">{{ $num($q['n']) }}</span>
                        </summary>
                        @include('autenticado.consulta.partials.busca-nacional-processos', ['q' => $q, 'lote' => $lote])
                    </details>
                @empty
                    <p class="bnp-vazio">{{ $p['terminal'] ? 'Nenhum processo em nenhum dos tribunais que responderam.' : 'Nenhum processo achado até agora.' }}</p>
                @endforelse
            </section>

            @php
                // "Sem processo" e "Na fila" chegam a 90 pesquisas: em vez de uma linha por pesquisa
                // ("TJSP · 1º grau", "TJSP · 2º grau", seis linhas de TJBA, uma por sistema), uma
                // etiqueta por TRIBUNAL, agrupada por esfera e com os graus juntos. Grau só aparece quando é
                // parcial ("TJMG 2º grau"): 1º e 2º é o padrão, dito na nota do rodapé, e repetido em toda
                // etiqueta virava ruído. "Não responderam" e "Inconclusivas" seguem em linhas porque cada
                // uma traz o seu motivo. O número do resumo conta o que aparece ao abrir (etiquetas ou
                // linhas), não as pesquisas. Rótulo e número não quebram linha (pedido do Felipe, 23/11).
                $grupos = [
                    ['chave' => 'sem_processo', 'rotulo' => 'Sem processo', 'estados' => ['nada'], 'etiquetas' => true],
                    ['chave' => 'inconclusivos', 'rotulo' => 'Inconclusivas', 'estados' => ['inconclusivo'], 'etiquetas' => false],
                    ['chave' => 'falhas', 'rotulo' => 'Não responderam', 'estados' => ['falhou'], 'etiquetas' => false, 'aviso' => true],
                    ['chave' => 'na_fila', 'rotulo' => 'Na fila ou pesquisando', 'estados' => ['fila', 'pesquisando'], 'etiquetas' => true],
                ];
                $grauTxt = function (string $esfera, array $graus): string {
                    if (! in_array($esfera, ['estadual', 'federal'], true)) {
                        return '';
                    }
                    $ambos = in_array('', $graus, true) || (in_array('1', $graus, true) && in_array('2', $graus, true));

                    return $ambos ? '' : (in_array('2', $graus, true) ? '2º grau' : (in_array('1', $graus, true) ? '1º grau' : ''));
                };
                $tribunaisDo = function (array $estados) use ($p, $grauTxt): array {
                    $porEsfera = array_fill_keys(['estadual', 'federal', 'trabalhista', 'superior'], []);
                    foreach ($p['pesquisas'] as $q) {
                        if (! in_array($q['estado'], $estados, true)) {
                            continue;
                        }
                        $sigla = $q['sigla'] ?? $q['fonte'];
                        $t = $porEsfera[$q['esfera']][$sigla] ?? ['sigla' => $sigla, 'graus' => [], 'pesquisando' => false];
                        $t['graus'][] = (string) ($q['grau'] ?? '');
                        $t['pesquisando'] = $t['pesquisando'] || $q['estado'] === 'pesquisando';
                        $porEsfera[$q['esfera']][$sigla] = $t;
                    }
                    foreach ($porEsfera as $esfera => $lista) {
                        uasort($lista, fn (array $a, array $b) => ($b['pesquisando'] <=> $a['pesquisando']) ?: strnatcmp($a['sigla'], $b['sigla']));
                        $porEsfera[$esfera] = array_map(fn (array $t) => $t + ['grau' => $grauTxt($esfera, $t['graus'])], $lista);
                    }

                    return array_filter($porEsfera);
                };
            @endphp
            <section class="bnp-cartao bnp-grupos" aria-label="Demais pesquisas">
                @foreach ($grupos as $g)
                    @continue($p['grupos'][$g['chave']] === 0)
                    @php
                        $tribunais = $g['etiquetas'] ? $tribunaisDo($g['estados']) : [];
                        $linhas = $g['etiquetas'] ? [] : array_values(array_filter($p['pesquisas'], fn (array $q) => in_array($q['estado'], $g['estados'], true)));
                        $qtd = $g['etiquetas'] ? array_sum(array_map('count', $tribunais)) : count($linhas);
                        $unidade = $g['etiquetas'] ? ($qtd === 1 ? 'tribunal' : 'tribunais') : ($qtd === 1 ? 'pesquisa' : 'pesquisas');
                    @endphp
                    <details class="bnp-grupo" data-bnp-det="grupo:{{ $g['chave'] }}">
                        <summary>
                            <i class="bnp-grupo__marca" data-grupo="{{ $g['chave'] }}" aria-hidden="true"></i>
                            <span class="bnp-grupo__rotulo">{{ $g['rotulo'] }}</span>
                            <span class="bnp-grupo__n" title="{{ $qtd }} {{ $unidade }}"><span aria-hidden="true">{{ $num($qtd) }}</span><span class="bnp-sr">{{ $qtd }} {{ $unidade }}</span></span>
                        </summary>
                        @if ($g['etiquetas'])
                            <div class="bnp-grupo__corpo">
                                @foreach ($tribunais as $esfera => $lista)
                                    <div class="bnp-esfera">
                                        <p class="bnp-esfera__nome"><i class="bnp-esfera__marca" data-esfera="{{ $esfera }}" aria-hidden="true"></i>{{ $esfera === 'superior' ? 'Tribunais superiores' : $esferaNome[$esfera] }}</p>
                                        <ul class="bnp-tags">
                                            @foreach ($lista as $t)
                                                <li class="bnp-tag" @if ($t['pesquisando']) data-pesquisando @endif>
                                                    @if ($t['pesquisando'])<i class="bnp-tag__pulso" aria-hidden="true"></i>@endif
                                                    <strong>{{ $t['sigla'] }}</strong>
                                                    @if ($t['grau'] !== '')<span>{{ $t['grau'] }}</span>@endif
                                                    @if ($t['pesquisando'])<span class="bnp-sr">, pesquisando agora</span>@endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            @if (! empty($g['aviso']))
                                <p class="bnp-grupo__aviso">{{ $qtd === 1 ? 'Não foi cobrada.' : 'Não foram cobradas.' }}</p>
                            @endif
                            <ul class="bnp-grupo__linhas">
                                @foreach ($linhas as $q)
                                    <li>
                                        <span class="bnp-chip" data-esfera="{{ $q['esfera'] }}" aria-hidden="true">{{ $chip[$q['esfera']] }}</span>
                                        <span class="bnp-linha__texto">
                                            <span class="bnp-linha__titulo">{{ $q['sigla'] ?? $q['fonte'] }} · {{ $alcance($q) }}</span>
                                            @if ($q['mensagem'])
                                                <span class="bnp-linha__det">{{ $q['mensagem'] }}</span>
                                            @endif
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </details>
                @endforeach
            </section>

            <p class="bnp-nota">TJ e TRF em 1º e 2º grau; a Justiça do Trabalho entra pela CEAT de cada TRT. Tribunal que não responde não é cobrado.</p>
        </div>
    </div>
@endif
</div>
