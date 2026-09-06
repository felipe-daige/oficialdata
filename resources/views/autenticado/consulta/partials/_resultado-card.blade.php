@php
    $indice = $indice ?? 0;
    $detalheAberto = $detalheAberto ?? false;
    $exibirStatusResultado = $exibirStatusResultado ?? true;
    $detalheId = 'consulta-detalhe-r-'.$indice;
    $ehCpf = (bool) ($resultado['is_cpf'] ?? false);
    $regimeTributario = trim((string) ($resultado['regime_tributario'] ?? ''));
    $certidoesResultado = $resultado['certidoes'] ?? [];
    $parecerResultado = $resultado['parecer'] ?? [];
    $resumoResultado = trim((string) ($resultado['resumo_texto'] ?? ''));
    $mensagemResultado = trim((string) ($resultado['mensagem_exibivel'] ?? ''));
@endphp

<article class="rounded border border-gray-300 bg-white overflow-hidden" data-resultado-card>
    <div class="px-4 py-4 sm:px-5 sm:py-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-gray-500">Resultado consultado</p>
                <h3 class="mt-1 text-base font-semibold text-gray-900 leading-snug">
                    @include('autenticado.consulta.partials._alvo-nome')
                </h3>
                <p class="mt-1 text-sm text-gray-600 font-mono">
                    {{ $resultado['documento_formatado'] ?: 'Documento não informado' }}@if(!empty($resultado['uf'])) <span class="font-sans text-gray-500">·</span> <span class="font-sans">{{ $resultado['uf'] }}</span>@endif
                </p>
            </div>

            @if($exibirStatusResultado)
                <span class="self-start whitespace-nowrap px-2.5 py-1 rounded text-sm font-semibold text-white"
                      style="background-color: {{ $resultado['status_hex'] }}"
                      data-status-resultado-card>
                    {{ $resultado['status_label'] }}
                </span>
            @endif
        </div>

        @if($resumoResultado !== '')
            <div class="mt-4 rounded border border-gray-200 px-3.5 py-3" style="background-color:var(--ui-surface-muted)">
                <p class="text-sm font-semibold text-gray-500">Leitura rápida</p>
                <p class="mt-1 text-sm leading-relaxed text-gray-800">{{ $resumoResultado }}</p>
            </div>
        @endif

        <dl class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
            @if(!empty($resultado['situacao_cadastral']))
                <div class="min-w-0">
                    <dt class="text-sm font-medium text-gray-500">Situação cadastral</dt>
                    <dd class="mt-0.5 text-sm font-semibold text-gray-900 break-words">{{ $resultado['situacao_cadastral'] }}</dd>
                </div>
            @endif
            @if(! $ehCpf && $regimeTributario !== '')
                <div class="min-w-0">
                    <dt class="text-sm font-medium text-gray-500">Regime tributário</dt>
                    <dd class="mt-0.5 text-sm font-semibold text-gray-900 break-words">{{ $regimeTributario }}</dd>
                </div>
            @endif
            @if(!empty($resultado['consultado_em_label']))
                <div class="min-w-0">
                    <dt class="text-sm font-medium text-gray-500">Consultado em</dt>
                    <dd class="mt-0.5 text-sm font-semibold text-gray-900">{{ $resultado['consultado_em_label'] }}</dd>
                </div>
            @endif
        </dl>

        @if(!empty($certidoesResultado))
            <div class="mt-4">
                <p class="text-sm font-semibold text-gray-500">Respostas das fontes</p>
                <div class="mt-2 grid grid-cols-1 gap-2 lg:grid-cols-2">
                    @foreach($certidoesResultado as $cert)
                        <div class="rounded border border-gray-200 px-3 py-2.5" style="border-left: 3px solid {{ $cert['hex'] }}">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                                <p class="text-sm font-semibold text-gray-900">{{ $cert['titulo'] }}</p>
                                <p class="text-sm font-semibold" style="color: {{ $cert['hex'] }}">{{ $cert['label'] }}</p>
                            </div>
                            @if(!empty($cert['descricao']))
                                <p class="mt-1 text-sm leading-relaxed text-gray-600">{{ $cert['descricao'] }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if(!empty($parecerResultado))
            <div class="mt-4">
                <p class="text-sm font-semibold text-gray-500">Sinalizações</p>
                <div class="mt-2 space-y-2">
                    @foreach($parecerResultado as $parecer)
                        <div class="flex items-start gap-2 text-sm text-gray-700">
                            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full"
                                  style="background-color: {{ $parecer['hex'] ?? '#374151' }}"></span>
                            <p class="leading-relaxed">
                                <strong class="font-semibold text-gray-900">{{ $parecer['badge_label'] ?? ($parecer['titulo'] ?? ($parecer['chave'] ?? 'Sinalização')) }}</strong>@if(!empty($parecer['descricao'])) — {{ $parecer['descricao'] }}@endif
                            </p>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if($mensagemResultado !== '' && $mensagemResultado !== $resumoResultado)
            <p class="mt-4 text-sm leading-relaxed text-gray-600" style="overflow-wrap:anywhere">
                {{ Illuminate\Support\Str::limit($mensagemResultado, 260) }}
            </p>
        @endif

        @unless($detalheAberto)
            <button type="button"
                    data-detalhe-toggle="{{ $detalheId }}"
                    class="auth-control mt-4 inline-flex items-center justify-center rounded border border-gray-300 bg-white px-4 font-semibold text-gray-700 hover:bg-gray-50"
                    aria-expanded="false">
                <span data-detalhe-label>Ver resultado completo</span>
            </button>
        @endunless
    </div>

    <div id="{{ $detalheId }}" class="{{ $detalheAberto ? '' : 'hidden ' }}border-t border-gray-200 px-4 py-4 sm:px-5 sm:py-5" data-resultado-detalhe>
        <p class="mb-3 text-sm font-semibold text-gray-900">Informações completas</p>
        @include('autenticado.consulta.partials.detalhe-blocos', [
            'blocos' => $resultado['detalhe_blocos'] ?? [],
            // Resumo e chips já aparecem acima, em forma legível e sem depender de hover.
            'resumo' => null,
            'certidoes' => [],
            'ocultarComprovantes' => true,
            'cabecalho' => [
                'razao' => $resultado['razao_social'] ?? null,
                'documento' => $resultado['documento_formatado'] ?? null,
                'uf' => $resultado['uf'] ?? null,
                'situacao' => $resultado['situacao_cadastral'] ?? null,
            ],
        ])
        @include('autenticado.consulta.partials.relacionamento-fiscal', [
            'fiscal' => $resultado['fiscal_resumo'] ?? null,
            'cabecalho' => [
                'razao' => $resultado['razao_social'] ?? null,
                'documento' => $resultado['documento_formatado'] ?? null,
                'uf' => $resultado['uf'] ?? null,
            ],
        ])
    </div>
</article>
