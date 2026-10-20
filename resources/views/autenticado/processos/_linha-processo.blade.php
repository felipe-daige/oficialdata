@php
    // Prévia compartilhada: partes, identidade, contexto e última movimentação.
    // Prazos e teor de movimentações travadas mantêm a mesma regra da tela do processo.
    $ocultarParte = $ocultarParte ?? false;
    $compacto = $compacto ?? false;
    $leituraFoco = $leituraFoco ?? false;
    $mostrarArea = $mostrarArea ?? false;
    $mostrarGrau = $mostrarGrau ?? false;
    $prazo = $prazo ?? null;
    $verificadoRef = $verificadoRef ?? null;

    $travadas = $p->monitorado ? 0 : (int) ($p->travadas_count ?? 0);

    // Precedência participante > cliente mora no modelo (`Processo::nomeDaParte`), não aqui: o
    // painel nomeia a mesma parte na fila de movimentações não vistas, e duas cópias do mesmo
    // `instanceof` divergem.
    $nomeParte = $p->nomeDaParte();
    $cadastroVinculado = $p->cliente ?? $p->participante;
    $nomeVinculado = $p->cliente ? $p->cliente->nomeExibicao() : ($p->participante?->razao_social ?: $p->participante?->documento);
    $foro = trim(collect([$p->foro, $p->vara])->filter()->implode(' · '));

    $temParte = ! $ocultarParte && $nomeParte !== '';
    $polosLeitura = app(\App\Services\Monitoramento\PolosProcesso::class);
    $poloAtivo = $polosLeitura->autora($p);
    $poloPassivo = $polosLeitura->re($p);
    $partesResumo = collect([$poloAtivo, $poloPassivo])->filter()->implode(' × ');
    $titulo = $partesResumo !== '' ? $partesResumo : ($temParte ? $nomeParte : ($p->classe ?: 'Processo sem classe informada'));
    $subtitulo = ($temParte || $partesResumo !== '')
        ? trim(($p->classe ?: 'Classe não informada').($p->assunto ? ' · '.$p->assunto : ''))
        : trim((string) $p->assunto);
    if ($leituraFoco) {
        $titulo = $p->classe ?: 'Classe não informada';
        $subtitulo = trim((string) $p->assunto);
    }
    $metaContexto = collect([
            $mostrarArea ? $p->area : null,
            $foro,
            $temParte ? null : ($ocultarParte ? null : $nomeParte),
        ])->map(fn ($v) => trim((string) $v))->filter()->implode('  ·  ');

    // Dentro de "Em monitoramento" o selo verde repete o nome do bloco em todo cartão. No acervo,
    // onde convivem monitorado e não monitorado, ele continua distinguindo.
    $ocultarMonitorado = $ocultarMonitorado ?? false;

    $janela = now()->subDays(\App\Services\Monitoramento\AgendaPrazos::DIAS_ATRAS)->startOfDay();
    $mostrarPrazo = $prazo !== null
        && $travadas === 0
        && $prazo->copy()->startOfDay()->greaterThanOrEqualTo($janela);

    $prazoRel = $mostrarPrazo ? \App\Support\PrazoRelativo::de($prazo) : null;

    // Só divergência é notícia: a varredura roda em lote, então a data igual à da página não
    // informa nada e ocupava uma coluna em toda linha.
    $verificadoDiverge = $verificadoRef !== null
        && $p->ultima_verificacao_em?->toDateString() !== $verificadoRef->toDateString();
@endphp

<article class="processo-previa {{ $compacto ? 'processo-previa--compacta' : '' }} {{ $leituraFoco ? 'processo-previa--foco' : '' }}" aria-label="Processo {{ $p->numero_formatado ?: $p->numero_cnj }}">
    <div class="flex items-start gap-2.5">

        @if(! $leituraFoco || ! $p->monitorado)
        <span class="shrink-0 mt-1" style="width:18px; display:inline-block">
            @if(! $p->monitorado)
                <input type="checkbox" class="cursor-pointer block"
                       style="width:18px; height:18px"
                       data-selecionar-processo="{{ $p->numero_cnj }}"
                       data-processo-id="{{ $p->id }}"
                       data-parte-tipo="{{ $p->participante_id ? 'participante' : ($p->cliente_id ? 'cliente' : '') }}"
                       data-parte-id="{{ $p->participante_id ?: ($p->cliente_id ?: '') }}"

                       data-travadas="{{ $travadas }}"
                       aria-label="Selecionar {{ $p->numero_formatado ?: $p->numero_cnj }}">
            @endif
        </span>
        @endif

        <div class="min-w-0 flex-1">

            @if(! $leituraFoco || ! $cadastroVinculado)
            <div class="processo-previa__vinculo">
                @if($cadastroVinculado)
                    <span>{{ $p->cliente ? 'Cliente vinculado' : 'Participante vinculado' }}</span>
                    <strong>{{ $nomeVinculado ?: 'Cadastro #'.$cadastroVinculado->id }}</strong>
                @else
                    <span>Sem cliente vinculado</span>
                    <button type="button" data-vincular-parte="{{ $p->id }}">Vincular</button>
                @endif
            </div>
            @endif
            <div class="processo-previa__cabecalho">
                <div class="min-w-0 flex-1">

                    <a href="{{ route('app.processos.show', $p->id) }}" data-link
                       class="block text-base font-semibold hover:underline leading-snug break-words"
                       style="color: var(--acervo-link, var(--ui-action))">
                        {{ $titulo }}
                    </a>

                    <div class="flex items-center gap-2 flex-wrap mt-1.5">

                    @if($prazoRel)
                        <span class="px-2 py-0.5 rounded text-sm font-semibold text-white"
                              style="background-color: {{ $prazoRel['cor'] }}"
                              title="{{ $prazoRel['em_curso'] ? 'Prazo em curso' : 'Prazo ainda não começou' }}">

                            {{ 'Prazo '.$prazoRel['rotulo'] }}
                        </span>

                        <span class="font-mono text-sm text-gray-500">{{ $prazo->format('d/m/Y') }}</span>
                    @endif

                    @if($travadas > 0)

                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-sm font-semibold text-white"
                              style="background-color: #b91c1c"
                              title="Este processo movimentou depois que o encontramos. Assine o monitoramento para ver.">
                            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"
                                 style="width:9px;height:9px">
                                <path d="M12 1a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-9a2 2 0 0 0-2-2h-1V6a5 5 0 0 0-5-5Zm-3 8V6a3 3 0 1 1 6 0v3H9Z"/>
                            </svg>
                            {{ $travadas }} nova{{ $travadas > 1 ? 's' : '' }}
                        </span>
                    @elseif(($p->nao_vistas_count ?? 0) > 0)

                        <span class="px-2 py-0.5 rounded text-sm font-semibold text-white"
                              style="background-color: #b45309">
                            {{ $p->nao_vistas_count }} nova{{ $p->nao_vistas_count > 1 ? 's' : '' }}
                        </span>
                    @endif

                    @if($travadas === 0 && ($p->alteracoes_novas_count ?? 0) > 0)
                        <span class="px-2 py-0.5 rounded text-sm font-semibold text-white"
                              style="background-color: #0f766e">
                            Dados alterados
                        </span>
                    @endif

                    @if($p->monitoramento_pausado_motivo === 'saldo')
                        <span class="px-2 py-0.5 rounded text-sm font-semibold text-white"
                              style="background-color: #b45309">Pausado — sem saldo</span>
                    @elseif($p->monitoramento_pausado_motivo === 'cobertura')
                        <span class="px-2 py-0.5 rounded text-sm font-semibold text-white"
                              style="background-color: #9ca3af">Tribunal indisponível</span>
                    @elseif($p->monitoramento_pausado_motivo === 'migrado')
                        <span class="px-2 py-0.5 rounded text-sm font-semibold text-white"
                              title="O tribunal migrou este processo para outro sistema, que ainda não acompanhamos. Nada é cobrado enquanto isso."
                              style="background-color: #9ca3af">Pausado — migrou para o {{ (($p->extras['migrado_para'] ?? '') === 'pje') ? 'PJe' : 'eproc' }}</span>
                    @endif
                    </div>
                </div>

                <div class="shrink-0 flex items-center gap-2">

                    @if(! $p->monitorado && ! $leituraFoco)
                        <x-processos.botao-monitorar :numero="$p->numero_cnj" :grau="$p->grau" />
                    @elseif($p->monitorado && ! $ocultarMonitorado && ! $p->monitoramento_pausado_motivo)
                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-sm font-semibold"
                              style="background-color: var(--ui-tint-green-bg); color: var(--ui-tint-green-text); border: 1px solid var(--ui-tint-green-border)">
                            <span class="rounded-full" aria-hidden="true"
                                  style="width:6px;height:6px;background-color:#10b981"></span>
                            Monitorado
                        </span>
                    @endif
                </div>
            </div>

            @if($subtitulo !== '')
                <p class="processo-previa__assunto" title="{{ $subtitulo }}">
                    {{ $subtitulo }}
                </p>
            @endif

            <div class="processo-previa__numero">
                <a href="{{ route('app.processos.show', $p->id) }}" data-link class="font-mono">{{ $p->numero_formatado ?: $p->numero_cnj }}</a>
                <button type="button" data-copiar-cnj="{{ $p->numero_formatado ?: $p->numero_cnj }}" aria-label="Copiar número do processo" aria-live="polite">Copiar</button>
                @if($p->tribunal)
                    <span>{{ \App\Support\Monitoramento\TribunalCnj::sigla($p->tribunal) }}</span>
                @endif
                @if($p->grau)
                    <span>{{ (int) $p->grau }}º grau</span>
                @endif
            </div>
            @if($leituraFoco)
                <p class="processo-previa__partes">{{ $partesResumo ?: ($temParte ? $nomeParte : 'Partes não informadas pela fonte') }}</p>
            @endif
            @if($verificadoDiverge && ! $compacto)
                <p class="text-sm text-gray-500 mt-0.5 font-mono">
                    Verificado em {{ $p->ultima_verificacao_em?->format('d/m/Y H:i') ?? '—' }}
                </p>
            @endif

            @if($p->possivel_lacuna && $p->lacuna_de && $p->lacuna_ate)
                <div class="mt-2 px-2.5 py-1.5 rounded text-sm leading-relaxed"
                     style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
                    Pode ter havido movimentação entre
                    <strong>{{ $p->lacuna_de->format('d/m/Y') }}</strong> e
                    <strong>{{ $p->lacuna_ate->format('d/m/Y') }}</strong>
                    que não conseguimos listar — esta fonte devolve apenas as 5 últimas.
                </div>
            @endif
        </div>
    </div>

    @if($travadas > 0)

        <div class="mt-2.5 px-4 py-2 border-t"
             style="border-color: var(--ui-tint-amber-border); background-color: var(--ui-tint-amber-bg)">
            <p class="text-sm text-gray-700 leading-snug">
                <span class="font-semibold">Este processo movimentou depois que o encontramos.</span>
                Assine o monitoramento para ver o que aconteceu e ser avisado das próximas.
            </p>
        </div>
    @elseif($ultima)

        <div class="processo-previa__movimentacao"
             style="border-left-color: {{ \App\Services\Monitoramento\LinhaDoTempoProcesso::GRUPOS[match($ultima->tier ?? '') { 'CRITICO' => 'prazo', 'RUIDO' => 'interno', default => 'andamento' }]['cor'] }}">
            <div class="processo-previa__movimento-topo"><span>Última movimentação</span><time datetime="{{ $ultima->data->toDateString() }}">{{ $ultima->data->format('d/m/Y') }}</time></div>
            <p class="processo-previa__texto">{{ $ultima->texto }}</p>
            @if(mb_strlen($ultima->texto) > 180)
                <details><summary>Ler movimentação completa</summary><p>{{ $ultima->texto }}</p></details>
            @endif
        </div>
    @else
        <p class="processo-previa__sem-movimento">Nenhuma movimentação disponível no acervo.</p>
    @endif
    @if($leituraFoco)
        <details class="processo-previa__acervo">
            <summary>Dados do acervo</summary>
            @if($cadastroVinculado)
                <p class="processo-previa__pasta">Pasta: {{ $nomeVinculado ?: 'Cadastro #'.$cadastroVinculado->id }}</p>
            @endif
    @endif
    <div class="processo-previa__dados" @if(! $compacto && $metaContexto !== '') title="{{ $metaContexto }}" @endif>
        <div><span>Foro / vara</span><p>{{ $p->foro ?: 'Foro não informado' }}</p>@if($p->vara)<p>{{ $p->vara }}</p>@endif</div>
        @if($p->valor_acao !== null)
            <div><span>Valor da causa</span><p class="tabular-nums">{{ \App\Support\Dinheiro::brl((float) $p->valor_acao) }}</p></div>
        @endif
        @if($p->distribuicao_em)
            <div><span>Distribuição</span><p>{{ $p->distribuicao_em->format('d/m/Y') }}</p></div>
        @endif
        @if($mostrarArea && $p->area)
            <div><span>Área</span><p>{{ $p->area }}</p></div>
        @endif
    </div>

    @if($leituraFoco)</details>@endif

    <div class="processo-previa__rodape">
        @if($leituraFoco && ! $p->monitorado)
            <x-processos.botao-monitorar :numero="$p->numero_cnj" :grau="$p->grau" />
        @endif
        @if($mostrarRelatorioBusca ?? false)
            <a href="{{ route('app.processos.relatorio', ['id' => $p->id]) }}">Gerar relatório (PDF)</a>
        @endif
        <a href="{{ route('app.processos.show', $p->id) }}" data-link>Abrir processo →</a>
    </div>
</article>
