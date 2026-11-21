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

    <section class="bnp-faixa" aria-label="Andamento da busca">
        <div class="bnp-prog">
            <div class="bnp-prog__topo">
                <p class="bnp-prog__titulo">
                    <strong>{{ $p['feitas'] }} de {{ $p['previstas'] }}</strong> pesquisas
                    <span class="bnp-pilula" @if ($p['terminal']) data-fim @endif>{{ $p['terminal'] ? 'Concluída' : 'Em andamento' }}</span>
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
                    <span class="bnp-meta">Costuma levar até 30 min. Pode sair desta tela: o resultado fica no Histórico.</span>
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
                $grupos = [
                    ['chave' => 'sem_processo', 'rotulo' => 'Sem processo', 'estados' => ['nada']],
                    ['chave' => 'inconclusivos', 'rotulo' => 'Inconclusivas', 'estados' => ['inconclusivo']],
                    ['chave' => 'falhas', 'rotulo' => 'Não responderam, sem cobrança', 'estados' => ['falhou']],
                    ['chave' => 'na_fila', 'rotulo' => 'Na fila ou pesquisando', 'estados' => ['fila', 'pesquisando']],
                ];
            @endphp
            <section class="bnp-cartao bnp-grupos" aria-label="Demais pesquisas">
                @foreach ($grupos as $g)
                    @continue($p['grupos'][$g['chave']] === 0)
                    <details class="bnp-grupo" data-bnp-det="grupo:{{ $g['chave'] }}">
                        <summary>
                            <i class="bnp-grupo__marca" data-grupo="{{ $g['chave'] }}" aria-hidden="true"></i>
                            <span class="bnp-grupo__rotulo">{{ $g['rotulo'] }}</span>
                            <span class="bnp-grupo__n">{{ $p['grupos'][$g['chave']] }}</span>
                        </summary>
                        <ul class="bnp-grupo__lista">
                            @foreach ($p['pesquisas'] as $q)
                                @continue(! in_array($q['estado'], $g['estados'], true))
                                <li>
                                    <span class="bnp-linha__titulo">{{ $q['sigla'] ?? $q['fonte'] }} · {{ $alcance($q) }}</span>
                                    @if ($q['estado'] === 'falhou' && $q['mensagem'])
                                        <span class="bnp-linha__det">{{ $q['mensagem'] }}</span>
                                    @elseif ($q['estado'] === 'pesquisando')
                                        <span class="bnp-status" data-estado="pesquisando">pesquisando agora</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endforeach
            </section>

            <p class="bnp-nota">TJ e TRF em 1º e 2º grau; a Justiça do Trabalho entra pela CEAT de cada TRT. Tribunal que não responde não é cobrado.</p>
        </div>
    </div>
</div>
