@php
    $movimentacoes = $movimentacoes ?? collect();
    $linhaDoTempo = $linhaDoTempo ?? collect();
    $contagensLinha = $contagensLinha ?? [];
    $precoVarredura = $precoVarredura ?? \App\Models\Processo::PRECO_VARREDURA;
    // "mês" no Gratuito (mensalidade por processo, 2026-10-08); "verificação" nos demais.
    $unidadeVarredura = $unidadeVarredura ?? app(\App\Services\Monitoramento\PrecoMonitoramento::class)->unidadeDe(auth()->user());
    $previaValor = $previaValor ?? null;
    $totalMovimentacoes = $totalMovimentacoes ?? $movimentacoes->count();
    $calculosDoProcesso = $calculosDoProcesso ?? collect();
    $brl = fn ($cents) => 'R$ '.number_format(((int) $cents) / 100, 2, ',', '.');

    $grupos = \App\Services\Monitoramento\LinhaDoTempoProcesso::GRUPOS;
    $novasNaTrilha = $linhaDoTempo->where('nova', true)->count();
    // Partes já vêm parseadas do controller (nome separado dos advogados + link do cadastro).
    $partes = $partes ?? [];
    $localizacao = \App\Support\Monitoramento\PortalProcessualOficial::localizacao($processo);
@endphp

{{-- `id="processos-page"` é requisito do initProcessosPage (ele sai cedo sem esse nó, e é nele que
     a delegação de clique/change é ligada). Sem o wrapper e sem o script abaixo, o seletor de
     período e o "Parar de monitorar" desta tela não faziam nada — nem em navegação SPA nem em
     carga direta. --}}
<link rel="stylesheet" href="{{ asset('css/processo-ficha.css') }}?v={{ filemtime(public_path('css/processo-ficha.css')) }}">
<div class="min-h-screen bg-gray-100 pf-pagina" id="processos-page">
{{-- Largura total do shell, o container canônico do design system. A tela nasceu em `max-w-4xl`
     (leitura de documento) e ficava com metade do monitor vazia enquanto o teor dos atos quebrava
     em coluna estreita; passou por `max-w-7xl` e, com a sidebar retrátil, ocupa o shell inteiro —
     o espaço que o rail devolve é conteúdo, não margem. Spec: docs/plataforma/design-system/README.md --}}
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-6">

    {{-- No celular estas ações moram no atalho "Equipe", logo acima da trilha (2026-10-26): aqui
         elas ocupavam três linhas antes do número do processo. --}}
    <x-colaboracao-acoes tipo="processo" :id="$processo->id" class="mb-4 pf-colab-topo" />

    @php
        // ── Cabeçalho único (redesenho de 2026-10-25, prévias aprovadas pelo Felipe) ──────────────
        // A faixa navy repetia o tribunal, o bloco de localização repetia de novo e a lateral tinha
        // "Onde tramita" — três vezes o mesmo dado, enquanto as PARTES (quem é autor e quem é réu)
        // ficavam numa sanfona. Agora número, partes, resumo, selos e localização moram juntos.
        $numeroExibido = $processo->numero_formatado ?: $processo->numero_cnj;

        // Texto do cabeçalho (2026-10-26): sem caixa alta, sem códigos do CNJ e sem repetir a
        // comarca dentro da vara; o texto cru do tribunal fica no `title`. Mesmas regras da lista
        // do acervo (`TextoProcessual`), para a lista e a ficha escreverem igual.
        $classeTela = \App\Support\Monitoramento\TextoProcessual::classe($processo->classe);
        $assuntoTela = implode(' › ', array_unique(array_filter([
            \App\Support\Monitoramento\TextoProcessual::ramo($processo->assunto),
            \App\Support\Monitoramento\TextoProcessual::assunto($processo->assunto),
        ])));
        $ondeTela = implode(' · ', array_filter([
            \App\Support\Monitoramento\TextoProcessual::comarca($processo->foro),
            \App\Support\Monitoramento\TextoProcessual::vara($processo->vara, $processo->foro),
        ]));
        $ondeOriginal = implode(' — ', array_filter([$processo->foro, $processo->vara]));
        $juizTela = \App\Support\Monitoramento\TextoProcessual::nome($processo->juiz);
        // Uma coluna por lado, com o papel escrito em cima e os advogados embaixo.
        $polosCab = \App\Support\Monitoramento\PolosDoCabecalho::de($partes);

        // Selos do NOSSO acompanhamento. Montados uma vez e desenhados em dois lugares: junto dos
        // botões no desktop e na linha do tribunal no celular, onde os botões viram barra fixa.
        $selosEstado = array_values(array_filter([
            $processo->monitorado ? ['classe' => 'pf-selo--ok', 'cor' => '#10b981', 'texto' => 'Monitorado', 'title' => null] : null,
            match ($processo->monitoramento_pausado_motivo) {
                'saldo' => ['classe' => 'pf-selo--atencao', 'cor' => '#f59e0b', 'texto' => 'Pausado — sem saldo', 'title' => null],
                'cobertura' => ['classe' => '', 'cor' => '#9ca3af', 'texto' => 'Tribunal indisponível', 'title' => null],
                // O tribunal levou o processo para outro sistema, que ainda não lemos (2026-10-01).
                'migrado' => ['classe' => '', 'cor' => '#9ca3af',
                    'texto' => 'Pausado — migrou para o '.((($processo->extras['migrado_para'] ?? '') === 'pje') ? 'PJe' : 'eproc'),
                    'title' => 'O tribunal migrou este processo para outro sistema, que ainda não acompanhamos. Nada é cobrado enquanto isso.'],
                default => null,
            },
        ]));

        // Última e próxima verificação numa linha só, para o celular.
        $linhaVerificacao = implode(' · ', array_filter([
            $processo->ultima_verificacao_em ? 'Verificado em '.$processo->ultima_verificacao_em->format('d/m/Y H:i') : null,
            $processo->monitorado && $processo->proxima_varredura_em
                ? ($processo->ultima_verificacao_em ? 'próxima em ' : 'Próxima verificação em ').$processo->proxima_varredura_em->format('d/m/Y')
                : null,
        ]));

        // Resumo em uma frase, só com o que o tribunal publicou: o último ato do processo (não
        // marco, não alteração cadastral, não cartão comercial). Nada é interpretado.
        $ultimoAto = $linhaDoTempo->first(fn (array $ev) => in_array($ev['grupo'] ?? null, ['prazo', 'andamento', 'audiencia', 'peticao'], true)
            && empty($ev['trava']) && empty($ev['travado']));

        // Faixa de prazo: a publicação que abre prazo (`prazo_em`, a mesma data da agenda de
        // prazos). Mesma janela da agenda: 14 dias para trás, porque prazo que começou anteontem
        // ainda corre. O dia é o de São Paulo — o Laravel roda em UTC e o dia viraria às 21h.
        $hojeSp = now('America/Sao_Paulo')->toDateString();
        $inicioJanela = now('America/Sao_Paulo')->subDays(\App\Services\Monitoramento\AgendaPrazos::DIAS_ATRAS)->toDateString();
        $comPrazo = $linhaDoTempo->filter(fn (array $ev) => ! empty($ev['prazo_em']) && empty($ev['travado'])
            && $ev['prazo_em']->toDateString() >= $inicioJanela);
        $prazoAberto = $comPrazo->filter(fn (array $ev) => $ev['prazo_em']->toDateString() >= $hojeSp)
            ->sortBy(fn (array $ev) => $ev['prazo_em']->toDateString())->first()
            ?? $comPrazo->sortByDesc(fn (array $ev) => $ev['prazo_em']->toDateString())->first();
        // Mesmo vocabulário do acervo e do painel ("há 2 dias", "em 5 dias"), com o dia de São Paulo.
        $prazoRelativo = $prazoAberto
            ? \App\Support\PrazoRelativo::de(
                \Illuminate\Support\Carbon::parse($prazoAberto['prazo_em']->toDateString()),
                \Illuminate\Support\Carbon::parse($hojeSp),
            )
            : null;
    @endphp

    <section class="pf-cab" aria-label="Cabeçalho do processo">
        <div class="pf-cab__faixa"></div>
        <div class="pf-cab__topo">
            <div class="pf-cab__id">
                <p class="pf-cab__classe" @if($processo->assunto) title="{{ $processo->assunto }}" @endif>
                    <span class="pf-cab__classe-nome">{{ $classeTela ?: 'Classe não informada' }}</span>
                    @if($assuntoTela !== '')
                        {{-- No celular o assunto desce para a própria linha, sem o separador. --}}
                        <span class="pf-cab__classe-sep" aria-hidden="true"> · </span><span class="pf-cab__classe-assunto">{{ $assuntoTela }}</span>
                    @endif
                    @if($processo->area)<span class="pf-cab__area">{{ $processo->area }}</span>@endif
                </p>
                <div class="pf-cab__linha-numero">
                    <h1 class="pf-cab__numero">{{ $numeroExibido }}</h1>
                    <button type="button" class="pf-icone-btn" aria-label="Copiar o número do processo"
                            title="Copiar o número"
                            onclick="window.copiarTextoProcesso && window.copiarTextoProcesso(this, {{ \Illuminate\Support\Js::from($numeroExibido) }}, 'Número copiado.')">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg>
                    </button>
                </div>
                {{-- Um lado por coluna, com o papel ESCRITO em cima ("Embargante"): o "×" sozinho não
                     dizia quem é autor e quem é réu. O papel cru da fonte ("embargte") fica no
                     `title`. Advogados do lado embaixo, sem repetir e com a OAB separada; a lista
                     completa (litisconsortes, MP, perito) segue no bloco Partes da lateral. --}}
                @if($polosCab['colunas'] !== [])
                    <div class="pf-cab__polos" data-processo-partes>
                        @foreach($polosCab['colunas'] as $col)
                            <div class="pf-polo">
                                <p class="pf-polo__rotulo">{{ $col['rotulo'] }}</p>
                                <p class="pf-polo__nome">
                                    @if($col['url'])
                                        <a href="{{ $col['url'] }}" data-link title="{{ $col['papel'] }}">{{ $col['nome'] }}</a>
                                    @else
                                        <span title="{{ $col['papel'] }}">{{ $col['nome'] }}</span>
                                    @endif
                                    @if($col['outros'] > 0)
                                        <a href="#ficha-partes" class="pf-polo__mais">+ {{ $col['outros'] }} {{ $col['outros'] === 1 ? 'outro' : 'outros' }}</a>
                                    @endif
                                </p>
                                @if($col['advogados'] !== [])
                                    <p class="pf-polo__advogados">
                                        <svg class="pf-cab__icone" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/><path d="M3 13h18"/></svg>
                                        <span class="sr-only">{{ count($col['advogados']) + $col['advogados_extra'] === 1 ? 'Advogado' : 'Advogados' }}:</span>
                                        <span class="pf-polo__lista">
                                            @foreach($col['advogados'] as $i => $adv)
                                                <span class="pf-polo__advogado">
                                                    {{ $adv['nome'] }}
                                                    @if($adv['inscricao'])
                                                        <span class="pf-polo__oab">{{ $adv['inscricao'] }}</span>
                                                    @endif
                                                </span>
                                            @endforeach
                                            @if($col['advogados_extra'] > 0)
                                                <a href="#ficha-partes" class="pf-polo__mais">+ {{ $col['advogados_extra'] }}</a>
                                            @endif
                                        </span>
                                    </p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    @if($polosCab['sem_polo'] > 0)
                        <a href="#ficha-partes" class="pf-cab__mais">+ {{ $polosCab['sem_polo'] }} {{ $polosCab['sem_polo'] === 1 ? 'outro participante' : 'outros participantes' }}</a>
                    @endif
                @endif

                {{-- Numeração antiga: é como o processo vive na pasta do escritório. Sem isto o
                     advogado não reconhece que o feito da pasta de 1995 é este.
                     Ver docs/verticais/advocacia/feats/busca-por-numeracao-antiga.md. --}}
                @if(!empty($processo->numeros_alternativos))
                    <p class="pf-cab__alternativos">
                        <strong>Também consta como</strong>
                        @foreach($processo->numerosAlternativosDetalhados() as $i => $alt)
                            @if($i > 0)<span aria-hidden="true">·</span>@endif
                            <span class="font-mono ml-1">{{ $alt['numero'] }}</span>
                            {{-- Marca só quando o segmento J.TR difere: o número de outro tribunal não
                                 tem andamento nesta vara, e procurá-lo aqui é tempo perdido. --}}
                            @if($alt['outro_tribunal'])
                                <span class="px-1.5 py-0.5 rounded text-sm font-semibold text-white"
                                      style="background-color: #b45309">{{ $alt['sigla'] }}</span>
                            @endif
                        @endforeach
                    </p>
                @endif

                {{-- Onde tramita: tribunal e sistema com logo, depois comarca e vara numa linha só,
                     sem os rótulos "Comarca / foro" e "Vara / órgão julgador". O texto cru do
                     tribunal fica no `title`. --}}
                <div class="pf-cab__selos" aria-label="Onde tramita" data-processo-localizacao>
                    <x-logo-tribunal :sigla="$localizacao['sigla']" />
                    <span class="pf-selo" title="{{ $localizacao['descricao'] }}">{{ $localizacao['sigla'] }}</span>

                    {{-- Sistema do tribunal com o logo dele (2026-10-25): é a "fonte" que o cliente
                         reconhece. Nunca o fornecedor por trás. --}}
                    <span class="inline-flex" data-processo-sistema>
                        @if(\App\Support\Monitoramento\SistemaProcessual::info($localizacao['sistema_codigo'] ?? null))
                            <x-sistema-processual :codigo="$localizacao['sistema_codigo']" :detalhe="$processo->grau ? (int) $processo->grau.'º grau' : null" />
                        @else
                            <span class="pf-selo">
                                Sistema: {{ $localizacao['sistema'] ?? 'Não informado' }}
                                @if($processo->grau)
                                    · {{ (int) $processo->grau }}º grau
                                @endif
                            </span>
                        @endif
                    </span>
                    @foreach($selosEstado as $selo)
                        <span class="pf-selo pf-so-celular {{ $selo['classe'] }}" data-estado-celular @if($selo['title']) title="{{ $selo['title'] }}" @endif><span class="pf-selo__ponto" style="background-color: {{ $selo['cor'] }}" aria-hidden="true"></span>{{ $selo['texto'] }}</span>
                    @endforeach

                    @if($ondeTela !== '')
                        <span class="pf-cab__local" title="{{ $ondeOriginal }}">
                            <svg class="pf-cab__icone" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                            {{ $ondeTela }}
                        </span>
                    @endif
                </div>

                {{-- Juiz, colegiado e controle só quando a origem publica: são campos de UMA família
                     de origem, e traço onde o tribunal nunca preenche é lido como dado faltando por
                     nossa causa. --}}
                @php
                    $colegiado = $processo->extras['colegiado'] ?? null;
                    $controle = $processo->extras['controle'] ?? null;
                @endphp
                @if($juizTela !== '' || $colegiado || $controle)
                    <p class="pf-cab__onde">
                        @if($juizTela !== '')
                            <span class="pf-cab__onde-item">
                                <svg class="pf-cab__icone" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m14 13-7.5 7.5a2.12 2.12 0 0 1-3-3L11 10"/><path d="m16 16 6-6"/><path d="m8 8 6-6"/><path d="m9 7 8 8"/><path d="m21 11-8-8"/></svg>
                                <span class="pf-rotulo">Juiz</span> {{ $juizTela }}
                            </span>
                        @endif
                        @if($colegiado)<span class="pf-cab__onde-item"><span class="pf-rotulo">Colegiado</span> {{ $colegiado }}</span>@endif
                        @if($controle)<span class="pf-cab__onde-item"><span class="pf-rotulo">Controle</span> {{ $controle }}</span>@endif
                    </p>
                @endif

                {{-- Último ato publicado: a data e "há quanto tempo" no rótulo, o texto do tribunal
                     embaixo, sem reescrever. Antes ia numa frase só com duas datas grudadas
                     ("em 23/10: Publicado no DJEN - no dia 28/09…"). --}}
                @if($ultimoAto)
                    <div class="pf-cab__andamento" data-processo-ultimo-ato>
                        <p class="pf-cab__andamento-rotulo">
                            <svg class="pf-cab__icone" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                            Último andamento
                            <span aria-hidden="true">·</span>
                            <time datetime="{{ $ultimoAto['data']->toDateString() }}">{{ $ultimoAto['data']->format('d/m/Y') }}</time>
                            <span class="pf-cab__andamento-relativo">({{ \App\Support\Monitoramento\RecenciaMovimentacao::relativo($ultimoAto['data']) }})</span>
                        </p>
                        <p class="pf-cab__andamento-texto">{{ $ultimoAto['titulo'] }}</p>
                    </div>
                @endif
            </div>

            {{-- No celular esta caixa vira barra fixa no rodapé (2026-10-26): a ação fica ao alcance
                 do polegar e o cabeçalho encolhe. Mesmo padrão do perfil executivo. --}}
            <div class="pf-cab__acoes" data-processo-barra-acoes>
                {{-- Estado do NOSSO acompanhamento, junto dos botões que o mudam; antes ficava
                     misturado com tribunal e sistema. O ponto carrega a cor e o texto fica legível
                     nos dois temas. --}}
                @if($selosEstado !== [])
                    <div class="pf-cab__estado">
                        @foreach($selosEstado as $selo)
                            <span class="pf-selo {{ $selo['classe'] }}" @if($selo['title']) title="{{ $selo['title'] }}" @endif><span class="pf-selo__ponto" style="background-color: {{ $selo['cor'] }}" aria-hidden="true"></span>{{ $selo['texto'] }}</span>
                        @endforeach
                    </div>
                @endif
                <div class="pf-cab__botoes">
                    {{-- Leitura avulsa no tribunal, ao lado do monitoramento (2026-09-30). --}}
                    <x-processos.botao-consultar-agora :processo="$processo" />

                    {{-- Assinar/parar também aqui: quem chega pelo link do acervo liga o
                         monitoramento sem voltar à lista. --}}
                    @unless($processo->monitorado)
                        <x-processos.botao-monitorar :numero="$processo->numero_cnj" :grau="$processo->grau" />
                    @endunless
                </div>
                @if($localizacao['portal'])
                    <a href="{{ $localizacao['portal'] }}" target="_blank" rel="noopener noreferrer"
                       class="pf-cab__tribunal" title="Use o número acima na consulta pública do tribunal.">
                        <span class="pf-cab__tribunal-texto">Abrir no tribunal</span>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6"/><path d="M10 14 20 4"/><path d="M20 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1h5"/></svg>
                    </a>
                @endif
            </div>
        </div>

        {{-- Faixa de números do padrão DANFE: quanto vale, desde quando corre e se a vigilância
             está em dia. --}}
        <dl class="pf-cab__numeros">
            @foreach([
                'Valor da ação' => $processo->valor_acao
                    ? 'R$ '.number_format((float) $processo->valor_acao, 2, ',', '.')
                    : null,
                'Distribuição' => $processo->distribuicao_em?->format('d/m/Y'),
                'Última verificação' => $processo->ultima_verificacao_em?->format('d/m/Y H:i'),
                'Próxima verificação' => $processo->monitorado
                    ? $processo->proxima_varredura_em?->format('d/m/Y')
                    : null,
            ] as $rotulo => $valor)
                {{-- No celular as duas verificações saem da grade e viram a linha logo abaixo. --}}
                <div @class(['pf-cab__numero-verificacao' => in_array($rotulo, ['Última verificação', 'Próxima verificação'], true)])>
                    <dt>{{ $rotulo }}</dt>
                    <dd @class(['pf-vazio' => ! $valor])>{{ $valor ?: '—' }}</dd>
                </div>
            @endforeach
        </dl>
        @if($linhaVerificacao !== '')
            <p class="pf-cab__verificacao pf-so-celular" data-processo-verificacao>{{ $linhaVerificacao }}</p>
        @endif

        {{-- 🔴 O que a ORIGEM não publica, dito onde a falta aparece. Sem isto o "Valor da ação"
             sai "—" e se lê como defeito nosso (no TJDFT o tribunal não publica esse dado). A frase
             vem do MESMO chip que a vitrine mostra antes da compra (`especificidades[].leitura`). --}}
        @if(!empty($ressalvasFonte))
            <div class="pf-cab__faixa-extra">
                @foreach($ressalvasFonte as $ressalva)
                    <p class="pf-cab__ressalva">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex-shrink:0;margin-top:2px"><path d="M12 3 2 21h20L12 3Z"/><path d="M12 10v5M12 18h.01"/></svg>
                        <span class="min-w-0">{{ $ressalva }}</span>
                    </p>
                @endforeach
            </div>
        @endif

        @if(!empty($processo->extras['ressalva_origem']))
            <p class="pf-cab__faixa-extra text-sm" style="margin:0;color:var(--ui-text-muted)">{{ $processo->extras['ressalva_origem'] }}</p>
        @endif

        {{-- Quanto o valor da causa vale hoje. Não persiste e não cobra (IPEADATA e BCB são
             gratuitos). Ver docs/verticais/advocacia/feats/calculo-judicial-no-processo.md --}}
        @if($previaValor)
            @php
                // A base fica explícita: o que a fonte publica é o valor da causa NA DISTRIBUIÇÃO,
                // não o débito do processo.
                $valorBaseTexto = 'Partindo do valor da causa em '.$previaValor['data_base']->format('d/m/Y')
                    .', pelo '.$previaValor['indice_label']
                    .($previaValor['corrigido_ate'] ? ' até '.$previaValor['corrigido_ate'] : '')
                    .'. Sem juros, multa ou honorários.';
                $urlAtualizarValor = route('app.atualizacao-judicial.create', ['processo' => $processo->id, 'fluxo' => 'atualizacao']);
            @endphp
            <div class="pf-cab__valor pf-so-desktop">
                <div>
                    <p class="pf-cab__valor-rotulo">Valor da causa corrigido</p>
                    <p class="pf-cab__valor-total">
                        {{ $brl($previaValor['total_cents']) }}
                        <span>(+{{ $brl($previaValor['correcao_cents']) }})</span>
                    </p>
                    <p class="pf-cab__valor-base">{{ $valorBaseTexto }}</p>
                </div>
                <a href="{{ $urlAtualizarValor }}" data-link class="pf-btn pf-btn--secundario pf-btn--pequeno">
                    Atualizar este valor
                </a>
            </div>

            {{-- Celular: uma linha com o total; a base e o botão abrem ao toque. --}}
            <details class="pf-valor-cel pf-so-celular" data-processo-valor-celular>
                <summary>
                    <span class="pf-valor-cel__rotulo">Corrigido</span>
                    <strong>{{ $brl($previaValor['total_cents']) }}</strong>
                    <svg class="pf-valor-cel__seta" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </summary>
                <div class="pf-valor-cel__corpo">
                    <p class="pf-cab__valor-base">Correção de {{ $brl($previaValor['correcao_cents']) }}. {{ $valorBaseTexto }}</p>
                    <a href="{{ $urlAtualizarValor }}" data-link class="pf-btn pf-btn--secundario pf-btn--pequeno">
                        Atualizar este valor
                    </a>
                </div>
            </details>
        @endif
    </section>

    {{-- ── Faixa de prazo ───────────────────────────────────────────────────────────────────
         O prazo era a informação que o advogado mais procura e não tinha destaque: ficava num
         selo dentro da trilha. A data é a de INÍCIO da contagem que o tribunal publicou — não
         calculamos vencimento, porque isso depende de feriado local e do tipo de ato. --}}
    @if($prazoAberto)
        <section class="pf-prazo" aria-label="Prazo em aberto" data-processo-prazo>
            <svg class="pf-prazo__icone" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
            <div class="pf-prazo__texto">
                <p class="pf-prazo__titulo">
                    @if($prazoRelativo['em_curso'])
                        Prazo correndo desde {{ $prazoAberto['prazo_em']->format('d/m/Y') }} ({{ $prazoRelativo['rotulo'] }})
                    @else
                        Prazo começa a correr em {{ $prazoAberto['prazo_em']->format('d/m/Y') }} ({{ $prazoRelativo['rotulo'] }})
                    @endif
                </p>
                {{-- No celular o teor fica em duas linhas, com "ver mais"; o aviso de conferir a
                     contagem continua sempre à vista. --}}
                <p class="pf-prazo__detalhe">
                    <span class="pf-prazo__teor">{{ $prazoAberto['titulo'] }} — publicação de {{ $prazoAberto['data']->format('d/m/Y') }}.</span>
                    <span class="pf-prazo__rodape">
                        <span>Confira a contagem no sistema do tribunal.</span>
                        <button type="button" class="pf-prazo__ver-mais pf-so-celular" data-prazo-ver-mais aria-expanded="false"
                                onclick="var t = this.closest('.pf-prazo').querySelector('.pf-prazo__teor'); var aberto = t.classList.toggle('is-aberto'); this.textContent = aberto ? 'ver menos' : 'ver mais'; this.setAttribute('aria-expanded', aberto ? 'true' : 'false');">ver mais</button>
                    </span>
                </p>
            </div>
            <div class="pf-prazo__acoes">
                <button type="button" class="pf-btn pf-btn--prazo-contorno pf-btn--pequeno"
                        onclick="window.verPrazosNaLinha && window.verPrazosNaLinha()">
                    Ver na linha do tempo
                </button>
                <a href="{{ route('app.prazos') }}" data-link class="pf-btn pf-btn--prazo pf-btn--pequeno">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="5" width="16" height="16" rx="2"/><path d="M8 3v4M16 3v4M4 10h16"/></svg>
                    Agenda de prazos
                </a>
            </div>
        </section>
    @endif

    @if(strlen(preg_replace('/\D/', '', $processo->numero_cnj)) === 20 && substr(preg_replace('/\D/', '', $processo->numero_cnj), 13, 3) === '809')
        @include('autenticado.processos._tjgo-publicacoes')
    @endif

    {{-- Linha de base a caminho. Timeline vazia num processo que o usuário ACABOU de assinar é
         indistinguível de defeito — o banner é a diferença entre "está vindo" e "não funciona".
         Gatilho é NUNCA TER VERIFICADO (`ultima_verificacao_em` nulo), não timeline vazia: zero
         movimentação é desfecho legítimo e permanente (tribunal sem novidade), e com o gatilho
         antigo o banner "primeira consulta" voltava em TODO reload de um processo já verificado
         que simplesmente não tinha nada pra trazer. Progresso em curso também mantém a espera
         visível quando a ficha já começou a ser gravada. --}}
    @include('autenticado.processos._conferencia')

    @include('autenticado.processos._banner-progresso', [
        'bannerVisivel' => ($consultaEmAndamento ?? false) || ($desfechoSemHistorico ?? false)
            || ($processo->monitorado && $processo->ultima_verificacao_em === null),
        'bannerIds' => $processo->id,
        'bannerTitulo' => 'Buscando as movimentações no tribunal…',
        'bannerDetalhe' => 'Pode deixar esta página aberta — ela se atualiza sozinha quando a consulta terminar.',
    ])

    {{-- Lacuna declarada --}}
    @if($processo->possivel_lacuna && $processo->lacuna_de && $processo->lacuna_ate)
        <div class="mb-4 px-4 py-3 rounded text-sm leading-relaxed"
             style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
            <strong>Pode ter havido movimentação entre
            {{ $processo->lacuna_de->format('d/m/Y') }} e
            {{ $processo->lacuna_ate->format('d/m/Y') }}</strong>
            que não conseguimos listar. O tribunal devolve apenas as 5 últimas movimentações por
            consulta; passamos a verificar este processo diariamente para reduzir o risco.
            {{-- A lacuna sobrepõe o período escolhido. Sem dizer isso, o usuário veria "Mensal"
                 no seletor e o sistema verificando todo dia, sem entender por quê. --}}
            @if($processo->periodoFixadoPeloCliente() && $processo->frequencia_escolhida > 1)
                <strong>Isso substitui temporariamente o período que você escolheu</strong>
                ({{ \App\Models\Processo::PERIODOS[$processo->frequencia_escolhida]['label'] ?? '—' }});
                ele volta a valer quando não houver mais risco de lacuna.
            @endif
        </div>
    @endif

    {{-- Atalhos do celular: lá a ficha lateral vem DEPOIS da trilha (a trilha é a tela), e estes
         quatro links levam até cada bloco sem obrigar a rolar 64 eventos. Some no desktop. --}}
    <nav class="pf-atalhos" aria-label="Ir para a ficha do processo">
        @if(!empty($partes))
            <a href="#ficha-partes">Partes <span>{{ count($partes) }} {{ count($partes) === 1 ? 'parte' : 'partes' }}</span></a>
        @endif
        <a href="#ficha-monitoramento">Monitoramento <span>{{ $processo->monitorado ? 'Ativo' : 'Desligado' }}</span></a>
        <a href="#ficha-ferramentas">Ferramentas <span>Cálculos e relatório</span></a>
        <a href="#ficha-cadastro">
            {{ ($processo->cliente || $processo->participante) ? 'Cadastro' : 'Sem pasta' }}
            <span>{{ $processo->cliente?->nome ?? $processo->participante?->razao_social ?? 'Vincular a uma pasta' }}</span>
        </a>
        {{-- Conversar e criar tarefa: no desktop ficam acima do cabeçalho; no celular, aqui. Mesmo
             portão do componente, para o atalho não abrir vazio. --}}
        @if(isset($accountContext) && $accountContext->permits('tarefas'))
            <details class="pf-atalhos__equipe" data-atalho-equipe>
                <summary>Equipe <span>Conversas e tarefas</span></summary>
                <x-colaboracao-acoes tipo="processo" :id="$processo->id" class="pf-atalhos__equipe-acoes" />
            </details>
        @endif
    </nav>

    {{-- Duas colunas no desktop: a trilha é a tela (é onde o advogado trabalha) e a ficha é
         referência lateral. No celular a trilha vem PRIMEIRO e a ficha depois — antes eram oito
         sanfonas empurrando a trilha para o fim da página. --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">

        {{-- ═══ Linha do tempo ═══
             Trilha ÚNICA: movimentações, alterações cadastrais detectadas, petições, audiências,
             reclassificações e marcos, em ordem. Linhas leves; o cartão tingido fica para o que pede
             atenção (novo, marco do acompanhamento, trava). O teor abre na própria linha, largo.
             Spec: docs/produtos/monitoramento-processos/linha-do-tempo.md --}}
        <div class="lg:col-span-2 min-w-0">
            <section class="pf-trilha" id="linha-do-tempo" aria-label="Linha do tempo">
                <div class="pf-trilha__topo">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h2 class="pf-trilha__titulo">Linha do tempo</h2>
                        @if($novasNaTrilha > 0)
                            <span class="pf-trilha__novas">{{ $novasNaTrilha }} nova{{ $novasNaTrilha === 1 ? '' : 's' }}</span>
                        @endif
                    </div>
                    <span class="pf-trilha__contagem">{{ $linhaDoTempo->count() }} evento{{ $linhaDoTempo->count() === 1 ? '' : 's' }}</span>
                </div>

                @if($linhaDoTempo->isNotEmpty())
                    {{-- Filtro por tipo. Só entram os grupos que ESTE processo tem: chip com "0" ao
                         lado é ruído que promete conteúdo inexistente. O estado visual vem de
                         `aria-pressed` no CSS (`.pf-chip`), então o script só troca o atributo. --}}
                    <div class="pf-trilha__filtros" data-filtro-linha>
                        <button type="button" onclick="filtrarLinhaTempo(this, 'tudo')"
                                data-chip="tudo" aria-pressed="true" class="pf-chip">
                            Tudo ({{ $linhaDoTempo->count() }})
                        </button>
                        @foreach($grupos as $chave => $grupo)
                            @if(($contagensLinha[$chave] ?? 0) > 0)
                                <button type="button" onclick="filtrarLinhaTempo(this, '{{ $chave }}')"
                                        data-chip="{{ $chave }}" aria-pressed="false" class="pf-chip">
                                    <span class="pf-chip__ponto" aria-hidden="true" style="background-color: {{ $grupo['cor'] }}"></span>
                                    {{ $grupo['label'] }} ({{ $contagensLinha[$chave] }})
                                </button>
                            @endif
                        @endforeach
                    </div>

                    @php
                        // Os primeiros eventos aparecem; o resto fica atrás de "Mostrar mais". Num
                        // processo de 64 atos, 45 "Andamento" seguidos enterravam o que importa.
                        // Escolher um tipo no filtro mostra TODOS daquele tipo. A trava nunca recolhe.
                        $limiteTrilha = 15;
                        $excedentesTrilha = 0;
                        $posicaoTrilha = 0;
                        $anoCorrente = null;
                    @endphp
                    <div class="pf-trilha__corpo">
                        <ul data-linha-eventos>
                            @foreach($linhaDoTempo as $ev)
                                @php
                                    $eventoTrava = ! empty($ev['trava']) || ! empty($ev['travado']);
                                    $eventoExcedente = ! $eventoTrava && $posicaoTrilha >= $limiteTrilha;
                                    if (! $eventoTrava) {
                                        $posicaoTrilha++;
                                    }
                                    if ($eventoExcedente) {
                                        $excedentesTrilha++;
                                    }
                                @endphp
                                @if($ev['data']->format('Y') !== $anoCorrente)
                                    @php $anoCorrente = $ev['data']->format('Y'); @endphp
                                    {{-- Corte por ANO, não por mês: o histórico é esparso e o
                                         cabeçalho mensal produzia mais moldura que conteúdo.
                                         `data-mes` é o que o filtro usa para esconder cabeçalho
                                         que ficou órfão. --}}
                                    <li @class(['flex gap-2 sm:gap-3', 'hidden' => $eventoExcedente]) data-mes @if($eventoExcedente) data-excedente @endif>
                                        <div class="hidden sm:block w-[64px] shrink-0"></div>
                                        <div class="relative flex justify-center shrink-0 w-4">
                                            <span class="absolute inset-y-0 w-px bg-gray-200"></span>
                                        </div>
                                        <div class="flex-1 pt-2 pb-1.5">
                                            <span class="text-sm font-bold text-gray-500 tracking-[0.2em]">
                                                {{ $anoCorrente }}
                                            </span>
                                        </div>
                                    </li>
                                @endif

                                @include('autenticado.processos._evento-linha', [
                                    'ev' => $ev + ['preco_varredura' => $precoVarredura, 'unidade_varredura' => $unidadeVarredura],
                                    'excedente' => $eventoExcedente,
                                    'portalTribunal' => $localizacao['portal'] ?? null,
                                ])
                            @endforeach
                        </ul>

                        @if($excedentesTrilha > 0)
                            <div class="pf-trilha__mais" data-linha-mais>
                                <button type="button" class="pf-btn pf-btn--neutro pf-btn--pequeno"
                                        onclick="mostrarLinhaCompleta(this)">
                                    Mostrar mais {{ $excedentesTrilha }} {{ $excedentesTrilha === 1 ? 'evento' : 'eventos' }}
                                </button>
                            </div>
                        @endif

                        <p class="hidden text-sm text-gray-500 text-center py-8" data-linha-vazia>
                            Nenhum evento deste tipo neste processo.
                        </p>
                    </div>

                    {{-- Deixa explícito que a rasura do histórico é da FONTE, não nossa. Fica no
                         RODAPÉ porque é nota de método: no topo, era lido como aviso de erro. --}}
                    <p class="pf-trilha__rodape">
                        {{-- Contagem REAL (withCount), não a da coleção: a trilha carrega no
                             máximo 200 movimentações, e usar o tamanho dela mentiria o total num
                             feito antigo. --}}
                        {{ $totalMovimentacoes }}
                        {{ $totalMovimentacoes === 1 ? 'movimentação registrada' : 'movimentações registradas' }}
                        {{-- "Desde que começamos a acompanhar" só vale para quem assinou. Sem
                             assinatura o marco é a DESCOBERTA. --}}
                        @if($processo->monitorado && $processo->monitorado_desde)
                            desde que começamos a acompanhar, em
                            {{ $processo->monitorado_desde->format('d/m/Y') }}.
                        @elseif($processo->lidoDeCarona())
                            {{-- "Nada foi acrescentado depois dessa data" é FALSO na carona: o
                                 processo segue sendo relido junto com um irmão monitorado. --}}
                            até a leitura de
                            {{ ($processo->ultima_verificacao_em ?? $processo->primeira_vez_em)?->format('d/m/Y') ?? '—' }}.
                            Este processo não tem monitoramento próprio — ele é relido de carona com
                            outro processo monitorado da mesma parte, e essa leitura para sem aviso
                            quando o outro parar.
                        @else
                            na leitura de
                            {{ ($processo->ultima_verificacao_em ?? $processo->primeira_vez_em)?->format('d/m/Y') ?? '—' }}.
                            Este processo não está sendo monitorado, então nada foi acrescentado
                            depois dessa data.
                        @endif
                        {{-- 🔴 A profundidade é propriedade da ORIGEM, não uma constante do produto
                             (e-SAJ direto traz o processo inteiro; o eproc declara a janela). --}}
                        @if($processo->historicoTruncado())
                            O que veio antes disso está indicado na trilha, no limite da origem.
                        @endif
                    </p>
                @else
                    {{-- Com o banner de coleta acima, "nenhuma registrada" soa como veredito e
                         contradiz o "estamos buscando" logo ali — o vazio precisa concordar com ele. --}}
                    <p class="py-12 text-sm text-gray-500 text-center">
                        @if($processo->monitorado)
                            Aguardando a primeira consulta ao tribunal.
                        @else
                            Nenhum evento registrado ainda.
                        @endif
                    </p>
                @endif
            </section>
        </div>

        {{-- ═══ Coluna lateral: blocos sempre abertos (Partes, Monitoramento, Ferramentas, Cadastro)
             e recolhível só o que é raro ou longo (histórico do eproc, processos ligados). Eram dez
             sanfonas do mesmo peso, misturando dado e ferramenta. ═══ --}}
        <aside class="processo-ficha lg:col-span-1" aria-label="Ficha e ações do processo">

            {{-- Polos: o e-SAJ nomeia o campo conforme a classe processual (autor/reqte/reqdo/
                 exectdo…) e manda null nos não aplicáveis, então a lista é variável por processo.
                 O nome vem separado dos advogados e vira link quando bate com exatamente UM
                 cadastro do usuário. Ver docs/verticais/advocacia/feats/partes-do-processo.md --}}
            @if(!empty($partes))
                <section class="processo-ficha__bloco" id="ficha-partes" aria-labelledby="ficha-partes-titulo">
                    <h2 class="processo-ficha__titulo" id="ficha-partes-titulo">
                        Partes <span class="processo-ficha__contagem">{{ count($partes) }}</span>
                    </h2>
                    <dl class="divide-y divide-gray-100">
                        @foreach($partes as $parte)
                            @php
                                // Papel por extenso ("embargte" → "Embargante"); fora do vocabulário, o
                                // que o tribunal publicou. O cru fica no `title`.
                                $papelTela = \App\Services\Monitoramento\PolosProcesso::papelLegivel($parte['papel']) ?? trim($parte['papel']);
                                // Sigla curta fora do vocabulário ("mp", "mpf") é sigla, não palavra.
                                $papelTela = mb_strlen($papelTela) <= 3
                                    ? mb_strtoupper($papelTela)
                                    : mb_strtoupper(mb_substr($papelTela, 0, 1)).mb_substr($papelTela, 1);
                                $nomeTela = \App\Support\Monitoramento\TextoProcessual::nome($parte['nome']);
                            @endphp
                            <div class="px-4 py-2.5">
                                <dt class="flex items-center gap-1.5 flex-wrap">
                                    <span class="pf-parte__papel" title="{{ $parte['papel'] }}">{{ $papelTela }}</span>
                                    {{-- O PJe usa o próprio polo como papel ("ativo"): repetir "· polo ativo" ao lado era eco. --}}
                                    @if($parte['polo'] && ! str_starts_with(mb_strtolower($papelTela), 'polo '))
                                        <span class="pf-rotulo text-sm">
                                            · polo {{ $parte['polo'] }}
                                        </span>
                                    @endif
                                </dt>
                                <dd class="mt-0.5">
                                    @if($parte['url'])
                                        <a href="{{ $parte['url'] }}" data-link
                                           class="text-sm text-gray-900 font-medium leading-snug break-words hover:underline">
                                            {{ $nomeTela }}
                                        </a>
                                        <span class="ml-1 text-sm text-white px-1.5 py-0.5 rounded align-middle"
                                              style="background-color: #0f766e">No seu cadastro</span>
                                    @else
                                        <span class="text-sm text-gray-800 leading-snug break-words">{{ $nomeTela }}</span>
                                    @endif

                                    @if(!empty($parte['advogados']))
                                        {{-- Advogado da parte é dado de contexto, não a parte: um por linha,
                                             com a OAB separada do nome. --}}
                                        <ul class="pf-parte__advogados" aria-label="{{ count($parte['advogados']) === 1 ? 'Advogado' : 'Advogados' }}">
                                            @foreach($parte['advogados'] as $advBruto)
                                                @php $adv = \App\Support\Monitoramento\TextoProcessual::advogado($advBruto); @endphp
                                                <li>
                                                    <svg class="pf-cab__icone" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/><path d="M3 13h18"/></svg>
                                                    <span>
                                                        {{ $adv['nome'] }}
                                                        @if($adv['inscricao'])
                                                            <span class="pf-polo__oab">{{ $adv['inscricao'] }}</span>
                                                        @endif
                                                    </span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif

                                    {{-- "Consultar esta parte" só aparece com documento conhecido —
                                         consultar por nome cobraria por homônimo.
                                         Ver docs/verticais/advocacia/feats/partes-do-processo.md (F4). --}}
                                    @if($parte['consulta_url'])
                                        <a href="{{ $parte['consulta_url'] }}" data-link
                                           class="inline-block mt-1.5 px-2.5 py-1 rounded text-sm font-medium text-white transition-opacity hover:opacity-90"
                                           style="background-color: var(--ui-action-solido)">
                                            Consultar esta parte
                                        </a>
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            @endif

            <section class="processo-ficha__bloco" id="ficha-monitoramento" aria-labelledby="ficha-monitoramento-titulo">
                <h2 class="processo-ficha__titulo" id="ficha-monitoramento-titulo">
                    Monitoramento
                    @if($processo->monitorado)
                        <span class="processo-ficha__status"><span class="pf-selo__ponto" style="background-color: #10b981" aria-hidden="true"></span>Ativo</span>
                    @endif
                </h2>
                <div class="processo-ficha__corpo">
                    @if($processo->monitorado)
                        <label for="periodo-processo-{{ $processo->id }}" class="processo-ficha__subtitulo block">Frequência</label>
                        <select id="periodo-processo-{{ $processo->id }}" data-periodo-processo="{{ $processo->id }}"
                                class="w-full text-sm border border-gray-300 rounded py-2.5 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                            {{-- No automático a opção diz a frequência EM VIGOR ("Automático (semanal)"):
                                 ela afrouxa quando o processo para, e "Automático" sozinho não dizia
                                 com que ritmo o processo está sendo lido hoje. O `processos.js` refaz
                                 o rótulo com a frequência que o servidor devolve na troca. --}}
                            @php
                                $frequenciaAtual = $processo->frequencia_dias
                                    ? mb_strtolower(\App\Models\Processo::PERIODOS[$processo->frequencia_dias]['label'] ?? 'a cada '.$processo->frequencia_dias.' dias')
                                    : null;
                            @endphp
                            <option value="" @selected(! $processo->periodoFixadoPeloCliente())>
                                Automático{{ ! $processo->periodoFixadoPeloCliente() && $frequenciaAtual ? ' ('.$frequenciaAtual.')' : '' }}
                            </option>
                            @foreach(\App\Models\Processo::PERIODOS as $dias => $opt)
                                <option value="{{ $dias }}" @selected($processo->frequencia_escolhida === $dias)>
                                    {{ $opt['label'] }}
                                </option>
                            @endforeach
                        </select>
                        <p id="hint-periodo" class="text-sm text-gray-500 mt-1.5 leading-relaxed">
                            @if($processo->periodoFixadoPeloCliente())
                                Verificando a cada {{ $processo->frequencia_dias }}
                                {{ $processo->frequencia_dias === 1 ? 'dia' : 'dias' }}.
                            @else
                                Automático — começa diário e afrouxa se o processo ficar parado.
                            @endif
                        </p>
                        <p class="text-sm text-gray-500 mt-1">
                            R$ {{ number_format($precoVarredura, 2, ',', '.') }} por {{ $unidadeVarredura }}
                            @if($processo->cobrado_ate)
                                · pago até {{ $processo->cobrado_ate->format('d/m/Y') }}
                            @endif
                        </p>

                        {{-- Onde a verificação lê este processo, sem chamar origem nenhuma: o mesmo
                             roteamento da varredura (`FontesDoProcesso`). Migrado fica de fora: o
                             selo do cabeçalho já diz que esse sistema ainda não é lido. --}}
                        @php $fontesDoProcesso = app(\App\Services\Monitoramento\FontesDoProcesso::class)->para($processo); @endphp
                        @if($fontesDoProcesso['principal'] && $processo->monitoramento_pausado_motivo !== 'migrado')
                            @php
                                $principal = $fontesDoProcesso['principal'];
                                $rotuloPrincipal = \App\Support\Monitoramento\SistemaProcessual::rotulo($principal['codigo']);
                                $grausLidos = $principal['graus'];
                                $textoGraus = $grausLidos === [] ? null : implode(' e ', array_map(fn (int $g) => $g.'º', $grausLidos)).' grau';
                            @endphp
                            <div class="mt-3 pt-3 border-t border-gray-200" data-processo-fontes>
                                <p class="text-sm font-semibold text-gray-700">Fonte oficial consultada</p>
                                <div class="flex flex-wrap gap-1.5 mt-1.5">
                                    <x-sistema-processual :codigo="$principal['codigo']" :detalhe="$textoGraus" />
                                </div>
                                @if($principal['outro_grau'])
                                    <p class="text-sm text-gray-500 mt-1.5 leading-relaxed">
                                        Também verificamos o {{ in_array(2, $grausLidos, true) ? 1 : 2 }}º grau no {{ $rotuloPrincipal }} quando há remessa ou recurso.
                                    </p>
                                @endif
                                @if($fontesDoProcesso['alternativos'] !== [])
                                    <p class="text-sm text-gray-500 mt-1.5 leading-relaxed">Se o processo não for localizado no {{ $rotuloPrincipal }}, procuramos também em:</p>
                                    <div class="flex flex-wrap gap-1.5 mt-1.5">
                                        @foreach($fontesDoProcesso['alternativos'] as $alternativo)
                                            <x-sistema-processual :codigo="$alternativo" />
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endif

                        {{-- Saída do monitoramento no bloco dele, longe do botão do dia a dia. O modal
                             `_modal-parar-monitoramento` confirma; `data-desmonitorar` é o gatilho. --}}
                        <button type="button" data-desmonitorar="{{ $processo->id }}" class="pf-link-sutil mt-2">
                            Parar de monitorar
                        </button>
                    @else
                        <p class="text-sm text-gray-600 leading-relaxed">
                            Este processo não está sendo monitorado: movimentações novas não entram na
                            trilha nem geram aviso. Use o botão Monitorar no topo da página.
                        </p>
                    @endif
                </div>
            </section>

            {{-- ── CHAVE DO EPROC ────────────────────────────────────────────────────────────
                 🔴 Só aparece onde RESOLVE algo: processo cuja origem declarou janela rasa. No
                 e-SAJ a captura já traz o processo inteiro, e oferecer a chave ali seria pedir uma
                 credencial para comprar nada. --}}
            @if($processo->historicoTruncado() && (str_contains($processo->fonte_chave ?? '', 'eproc') || str_contains($processo->fonte_chave ?? '', 'esaj')))
                @php $contagemEventos = $processo->extras['eventos_janela'] ?? null; @endphp
                <details class="processo-ficha__secao">
                    <summary>Histórico completo
                        <span class="text-sm font-semibold px-2 py-0.5 rounded"
                              style="background-color: var(--ui-tint-action-bg); color: var(--ui-tint-action-text); border: 1px solid var(--ui-tint-action-border)">Beta</span>
                    </summary>
                    <div class="px-4 py-3">
                        <p class="text-sm text-gray-600 leading-relaxed">
                            @if(is_array($contagemEventos) && ($contagemEventos['total'] ?? 0) > ($contagemEventos['visiveis'] ?? 0))
                                O tribunal registra <strong>{{ $contagemEventos['total'] }}</strong> atos
                                neste processo e a consulta pública mostra
                                <strong>{{ $contagemEventos['visiveis'] }}</strong>.
                            @else
                                {{-- Sem numeração, a prova do corte é a data: há movimentação entre a
                                     distribuição e o ato mais antigo visível. Ver `historicoTruncado()`. --}}
                                Há atos anteriores ao mais antigo que a consulta pública mostra.
                            @endif
                            A chave de acesso do eproc pode ampliar o histórico, conforme as permissões do tribunal.
                        </p>
                        <button type="button" data-chave-eproc="{{ $processo->id }}"
                                data-numero="{{ $processo->numero_formatado }}"
                                data-tem-chave="{{ $processo->eproc_chave ? '1' : '0' }}"
                                class="filtro-acao mt-2.5 w-full rounded text-sm font-semibold px-3 py-2 transition-opacity hover:opacity-90"
                                style="background-color: var(--ui-tint-action-bg); border: 1px solid var(--ui-action); color: var(--ui-action)">
                            {{ $processo->eproc_chave ? 'Trocar a chave de acesso' : 'Informar chave de acesso' }}
                        </button>
                        @if($processo->eproc_chave)
                            <p class="text-sm text-gray-500 mt-1.5">Chave guardada para este processo.</p>
                        @endif
                    </div>
                </details>
            @endif

            @if($processo->vinculos->isNotEmpty())
                @php $semMonitoramento = $processo->apensosDescobertos()->count(); @endphp
                {{-- Abre sozinho quando há apenso fora do monitoramento: é o único caso em que a
                     lista pede uma ação. --}}
                <details class="processo-ficha__secao" @if($semMonitoramento) open @endif>
                    <summary>Processos ligados <span class="processo-ficha__contagem">{{ $processo->vinculos->count() }}</span>
                        @if($semMonitoramento)
                            <span class="processo-ficha__alerta">{{ $semMonitoramento }} sem monitoramento</span>
                        @endif
                    </summary>
                    <div class="processo-ficha__lista">
                        @include('autenticado.processos._vinculos', ['fichaCompacta' => true])
                    </div>
                </details>
            @endif

            {{-- Ferramentas: calculadoras, cálculos salvos e o relatório em PDF num bloco só. Eram
                 três sanfonas separadas para "fazer algo com este processo". --}}
            <section class="processo-ficha__bloco" id="ficha-ferramentas" aria-labelledby="ficha-ferramentas-titulo">
                <h2 class="processo-ficha__titulo" id="ficha-ferramentas-titulo">Ferramentas</h2>
                <div class="processo-ficha__corpo">
                    {{-- O link de atualização só aparece aqui quando NÃO houve prévia no cabeçalho —
                         senão seriam dois botões para a mesma tela na mesma página. --}}
                    <div class="processo-ficha__grupo">
                        <p class="processo-ficha__subtitulo">Calculadoras</p>
                        @unless($previaValor)
                            <a href="{{ route('app.atualizacao-judicial.create', ['processo' => $processo->id, 'fluxo' => 'atualizacao']) }}" data-link
                               class="processo-ficha__link">
                                Atualizar um valor deste processo
                            </a>
                        @endunless
                        <a href="{{ route('app.atualizacao-judicial.create', ['processo' => $processo->id, 'fluxo' => 'sentenca']) }}" data-link
                           class="processo-ficha__link">Calcular cumprimento de sentença</a>
                        {{-- Custo do processo não recebe o valor da causa: ela responde quanto o
                             escritório GASTA, e nenhum número cruza de uma calculadora para a outra. --}}
                        <a href="{{ route('app.custo-processo.create', ['processo' => $processo->id]) }}" data-link
                           class="processo-ficha__link">
                            Estimar o custo deste processo
                        </a>
                    </div>

                    {{-- Cálculos que apontam para este processo. O vínculo é por NÚMERO (dígitos),
                         não por FK: cálculo avulso, sem processo no acervo, continua existindo. --}}
                    @if($calculosDoProcesso->isNotEmpty())
                        <div class="processo-ficha__grupo">
                            <p class="processo-ficha__subtitulo">Cálculos deste processo ({{ $calculosDoProcesso->count() }})</p>
                            <ul class="space-y-2" style="max-height: 260px; overflow-y: auto">
                                @foreach($calculosDoProcesso as $calc)
                                    <li>
                                        <a href="{{ route($calc->tipo === 'custo' ? 'app.custo-processo.show' : 'app.atualizacao-judicial.show', $calc->id) }}" data-link
                                           class="text-sm text-gray-800 hover:underline leading-snug break-words">
                                            {{ $calc->titulo ?: ($calc->tipo === 'custo' ? 'Custo do processo' : 'Atualização de débito judicial') }}
                                        </a>
                                        <p class="text-sm text-gray-500 mt-0.5">
                                            @if($calc->data_correcao)
                                                Corrigido até {{ $calc->data_correcao->format('d/m/Y') }} ·
                                            @endif
                                            salvo em {{ $calc->updated_at?->format('d/m/Y') }}
                                        </p>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    {{-- Relatório PDF: o entregável que o escritório repassa ao cliente final. Links
                         puros (sem `data-link`): é download de arquivo, não navegação do SPA.
                         Ver docs/verticais/advocacia/feats/relatorio-pdf-do-processo.md --}}
                    <div class="processo-ficha__grupo">
                        <p class="processo-ficha__subtitulo">Relatório em PDF</p>
                        @foreach([
                            ['rotulo' => 'Trilha completa', 'params' => []],
                            ['rotulo' => 'Só prazos e decisões', 'params' => ['grupo' => 'prazo']],
                            ['rotulo' => 'Últimos 90 dias', 'params' => ['dias' => 90]],
                        ] as $opcao)
                            <a href="{{ route('app.processos.relatorio', array_merge(['id' => $processo->id], $opcao['params'])) }}"
                               class="processo-ficha__link">
                                {{ $opcao['rotulo'] }}&nbsp;<span class="text-gray-500">(PDF)</span>
                            </a>
                        @endforeach
                        {{-- Lote pela PARTE, na chave canônica do acervo. Participante vence cliente,
                             igual a AcervoAgrupado::chaveParteSql. --}}
                        @php
                            $parteDoLote = $processo->participante
                                ? ['chave' => 'participante:'.$processo->participante->id,
                                   'nome' => $processo->participante->razao_social ?: $processo->participante->documento]
                                : ($processo->cliente
                                    ? ['chave' => 'cliente:'.$processo->cliente->id,
                                       'nome' => $processo->cliente->nome ?: $processo->cliente->razao_social]
                                    : null);
                        @endphp
                        @if($parteDoLote)
                            <a href="{{ route('app.processos.relatorio-lote', ['alvo' => $parteDoLote['chave']]) }}"
                               class="processo-ficha__link">
                                Todos os processos de {{ $parteDoLote['nome'] }}&nbsp;<span class="text-gray-500">(PDF)</span>
                            </a>
                        @endif
                    </div>
                </div>
            </section>

            @if($processo->cliente || $processo->participante)
                <section class="processo-ficha__bloco" id="ficha-cadastro" aria-labelledby="ficha-cadastro-titulo">
                    <h2 class="processo-ficha__titulo" id="ficha-cadastro-titulo">No seu cadastro</h2>
                    <div class="processo-ficha__corpo">
                        <a href="{{ $processo->cliente
                                ? route('app.cliente.detalhes', $processo->cliente->id)
                                : route('app.participante', $processo->participante->id) }}" data-link
                           class="text-sm text-gray-900 font-medium leading-snug break-words hover:underline">
                            {{ $processo->cliente?->nome ?? $processo->participante?->razao_social ?? '—' }}
                        </a>
                        <p class="text-sm text-gray-500 mt-0.5">
                            {{ $processo->cliente ? 'Cliente' : 'Participante' }}
                        </p>
                    </div>
                </section>
            @else
                {{-- Processo sem pasta é legado: a porta que os criava fechou em 2026-09-16. Sem
                     parte, a `Processo::chaveDeVarredura()` manda o processo para `avulso{id}` e ele
                     é consultado sozinho, numa cobrança só dele. --}}
                <section class="processo-ficha__bloco" id="ficha-cadastro" aria-labelledby="ficha-cadastro-titulo"
                         style="border-color: var(--ui-tint-amber-border)">
                    <h2 class="processo-ficha__titulo" id="ficha-cadastro-titulo"
                        style="background-color: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text); border-radius: 9px 9px 0 0">Sem pasta</h2>
                    <div class="processo-ficha__corpo">
                        <p class="text-sm text-gray-600 leading-relaxed">
                            Este processo não está em nenhuma pasta, então é consultado sozinho —
                            uma cobrança só dele.
                        </p>
                        <button type="button" data-vincular-parte="{{ $processo->id }}"
                                class="pf-btn pf-btn--primario pf-btn--pequeno mt-2">
                            Vincular a uma pasta
                        </button>
                    </div>
                </section>
            @endif

            <p class="processo-ficha__rodape">
                Serviço auxiliar de acompanhamento. Não substitui a consulta ao Diário de Justiça nem
                ao sistema do tribunal, e não constitui aviso oficial de prazo.
            </p>

            {{-- Ação de saída no pé da coluna, longe dos botões do dia a dia. Confirma no
                 `_modal-excluir-processos`; processo já excluído não mostra o botão. --}}
            @if(! $processo->excluido_em)
                <button type="button"
                        data-excluir-processo="{{ $processo->id }}"
                        data-excluir-numero="{{ $processo->numero_formatado ?: $processo->numero_cnj }}"
                        data-excluir-classe="{{ collect([$processo->classe ?: 'Classe não informada', $processo->tribunal])->filter()->implode(' · ') }}"
                        data-excluir-monitorado="{{ $processo->monitorado ? '1' : '' }}"
                        class="processo-ficha__excluir">
                    Excluir processo
                </button>
            @endif
        </aside>
    </div>
</div>

{{-- O detalhe NÃO inclui `_modais` (aquele partial exige $clientes/$fontesBusca/$precoVarredura do
     acervo), mas o botão "Parar de monitorar" vive nas duas telas — então o modal dele é um
     partial próprio, sem dependência de variável. --}}
@include('autenticado.processos._modal-parar-monitoramento')
@include('autenticado.processos._modal-confirmar-monitoramento')

{{-- Também sem dependência de variável: carrega as pastas por fetch. --}}
@include('autenticado.processos._modal-vincular-parte')
@include('autenticado.processos._modal-excluir-processos')

{{-- Chave de acesso do eproc — só existe nesta tela: é ajuste POR PROCESSO, não do acervo. --}}
@include('autenticado.processos._modal-chave-eproc')
</div>

<script src="{{ asset('js/processos.js') }}?v={{ filemtime(public_path('js/processos.js')) }}"></script>

<script>
    /**
     * Filtro da linha do tempo. Inline e por `onclick` de propósito: o nginx serve os .js com 1h de
     * cache, então listener novo em arquivo externo fica inerte para quem já tem o bundle antigo —
     * o padrão do design system para interação nova é `onclick` na blade (memory
     * project_design_system_modal). Sem estado no servidor: filtrar é leitura, não navegação.
     */
    /**
     * "Consultar agora" / "Verificar agora" (`x-processos.botao-consultar-agora`). Inline pelo mesmo
     * motivo do filtro abaixo (cache de 1h dos .js). Deu certo → recarrega a tela, que já abre com
     * o cartão de espera (`consultaEmAndamento`) e acompanha até o desfecho.
     */
    window.consultarProcessoAgora = function (botao) {
        if (!botao || botao.disabled) return;
        const id = botao.dataset.consultarAgora;
        if (!/^\d+$/.test(id || '')) return;
        const rotulo = botao.textContent;
        const avisar = (msg, tipo) => {
            if (typeof window.showToast === 'function') window.showToast(msg, tipo);
            else window.alert(msg);
        };
        const token = document.querySelector('meta[name="csrf-token"]')?.content || '';

        botao.disabled = true;
        botao.textContent = 'Enviando ao tribunal…';

        fetch('/app/processos/' + id + '/consultar', {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        })
            .then((r) => r.json().catch(() => ({})).then((j) => ({ ok: r.ok, j })))
            .then(({ ok, j }) => {
                if (ok && j.ok) {
                    const destino = '/app/processos/' + id;
                    if (typeof window.navigateTo === 'function') window.navigateTo(destino);
                    else window.location.href = destino;
                    return;
                }
                avisar(j.erro || 'Não foi possível consultar agora. Tente novamente.', 'error');
                botao.disabled = false;
                botao.textContent = rotulo;
            })
            .catch(() => {
                avisar('Não foi possível consultar agora. Tente novamente.', 'error');
                botao.disabled = false;
                botao.textContent = rotulo;
            });
    };

    window.filtrarLinhaTempo = function (botao, grupo) {
        const raiz = botao.closest('#linha-do-tempo');
        if (!raiz) return;

        // O visual do chip ativo vem do CSS (`.pf-chip[aria-pressed="true"]`): basta o atributo.
        raiz.querySelectorAll('[data-chip]').forEach((chip) => {
            chip.setAttribute('aria-pressed', chip === botao ? 'true' : 'false');
        });

        // "Tudo" respeita o recorte dos primeiros eventos até o usuário pedir o resto; um tipo
        // escolhido mostra TODOS daquele tipo — esconder prazo antigo atrás do botão enganaria.
        const completa = raiz.dataset.completa === '1' || grupo !== 'tudo';
        const mais = raiz.querySelector('[data-linha-mais]');
        if (mais) mais.classList.toggle('hidden', completa);

        let visiveis = 0;
        let cabecalho = null;
        let noCabecalho = 0;

        // Percorre na ORDEM do DOM porque o cabeçalho de ano só pode ser escondido depois de saber
        // quantos eventos sobraram embaixo dele — senão o filtro deixa "2015" órfão.
        raiz.querySelectorAll('[data-linha-eventos] > li').forEach((item) => {
            if (item.hasAttribute('data-mes')) {
                if (cabecalho) cabecalho.classList.toggle('hidden', noCabecalho === 0);
                cabecalho = item;
                noCabecalho = 0;
                return;
            }

            // A TRAVA sobrevive a qualquer chip. Ela não é um tipo de evento — é a fronteira do que
            // se sabe, e some justamente no recorte em que a ausência mais engana: quem filtra
            // "Prazos e decisões" num processo não monitorado veria só os prazos já lidos e
            // concluiria que não há mais nada, que é a leitura errada que a trava existe para
            // impedir. Não entra na contagem de visíveis pelo mesmo motivo: sozinha ela não é
            // conteúdo, e contá-la esconderia o "nenhum evento deste tipo".
            if (item.hasAttribute('data-trava')) {
                item.classList.remove('hidden');
                noCabecalho++;

                return;
            }

            const mostrar = (grupo === 'tudo' || item.dataset.grupo === grupo)
                && (completa || !item.hasAttribute('data-excedente'));
            item.classList.toggle('hidden', !mostrar);

            if (mostrar) {
                visiveis++;
                noCabecalho++;
            }
        });

        if (cabecalho) cabecalho.classList.toggle('hidden', noCabecalho === 0);

        const vazio = raiz.querySelector('[data-linha-vazia]');
        if (vazio) vazio.classList.toggle('hidden', visiveis > 0);
    };

    /** "Mostrar mais N eventos": revela o resto da trilha mantendo o chip escolhido. */
    window.mostrarLinhaCompleta = function (botao) {
        const raiz = botao.closest('#linha-do-tempo');
        if (!raiz) return;
        raiz.dataset.completa = '1';
        const chip = raiz.querySelector('[data-chip][aria-pressed="true"]') || raiz.querySelector('[data-chip="tudo"]');
        if (chip) window.filtrarLinhaTempo(chip, chip.dataset.chip);
    };

    /** Botão da faixa de prazo: filtra "Prazos e decisões" e leva até a trilha. */
    window.verPrazosNaLinha = function () {
        const raiz = document.getElementById('linha-do-tempo');
        if (!raiz) return;
        const chip = raiz.querySelector('[data-chip="prazo"]');
        if (chip) window.filtrarLinhaTempo(chip, 'prazo');
        raiz.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    /** Copia número ou teor. Sem a API de área de transferência (HTTP/permissão), avisa em vez de falhar calado. */
    window.copiarTextoProcesso = function (botao, texto, aviso) {
        const avisar = (msg, tipo) => {
            if (typeof window.showToast === 'function') window.showToast(msg, tipo);
            else window.alert(msg);
        };
        const valor = (texto || '').trim();
        if (!valor) return;
        if (!navigator.clipboard || typeof navigator.clipboard.writeText !== 'function') {
            avisar('Não foi possível copiar neste navegador. Selecione o texto e copie manualmente.', 'error');
            return;
        }
        navigator.clipboard.writeText(valor)
            .then(() => avisar(aviso || 'Copiado.', 'success'))
            .catch(() => avisar('Não foi possível copiar. Selecione o texto e copie manualmente.', 'error'));
    };
</script>
