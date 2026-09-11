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
    $fontesNavegaveis = collect($resultado['detalhe_blocos'] ?? [])
        ->filter(fn ($bloco) => !empty($bloco['chave']) && $bloco['chave'] !== 'cadastro');
@endphp

<article class="consulta-ficha" data-resultado-card>
    <div class="consulta-ficha__identidade">
        <div class="consulta-ficha__avatar" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                @if($ehCpf)
                    <circle cx="12" cy="8" r="4" /><path d="M4 21v-2a8 8 0 0 1 16 0v2" />
                @else
                    <path d="M4 21V3h12v18M16 9h4v12M2 21h20M8 7h4M8 11h4M8 15h4M9 21v-2h2v2" />
                @endif
            </svg>
        </div>
        <div class="consulta-ficha__nome">
            <p class="text-sm font-medium text-gray-500">{{ $ehCpf ? 'Pessoa física' : 'Pessoa jurídica' }}</p>
            <h3 class="text-lg font-semibold text-gray-900 leading-snug">
                @include('autenticado.consulta.partials._alvo-nome')
            </h3>
            <p class="consulta-ficha__documento text-base text-gray-600 font-mono">
                {{ $resultado['documento_formatado'] ?: 'Documento não informado' }}@if(!empty($resultado['uf'])) <span class="font-sans text-gray-500">· {{ $resultado['uf'] }}</span>@endif
            </p>
        </div>
        @if($exibirStatusResultado)
            <span class="consulta-ficha__status whitespace-nowrap px-2.5 py-1 rounded text-sm font-semibold text-white"
                  style="background-color: {{ $resultado['status_hex'] }}"
                  data-status-resultado-card>
                {{ $resultado['status_label'] }}
            </span>
        @endif
    </div>

    <div class="consulta-ficha__visao">
        <div class="consulta-ficha__sintese">
            @if($resumoResultado !== '')
                <h4 class="text-sm font-semibold text-gray-500">Leitura rápida</h4>
                <p class="consulta-ficha__leitura text-base leading-relaxed text-gray-900">{{ $resumoResultado }}</p>
            @endif

            @if(!empty($parecerResultado))
                <section class="consulta-ficha__sinalizacoes" aria-label="Sinalizações">
                    <h4 class="text-sm font-semibold" style="color:var(--ui-tint-amber-text)">Sinalizações</h4>
                    <ul class="mt-2 space-y-2">
                        @foreach($parecerResultado as $parecer)
                            <li class="flex items-start gap-2 text-sm text-gray-700">
                                <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full" style="background-color: {{ $parecer['hex'] ?? '#374151' }}"></span>
                                <p class="leading-relaxed">
                                    <strong class="font-semibold text-gray-900">{{ $parecer['badge_label'] ?? ($parecer['titulo'] ?? ($parecer['chave'] ?? 'Sinalização')) }}</strong>@if(!empty($parecer['descricao'])) — {{ $parecer['descricao'] }}@endif
                                </p>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if($mensagemResultado !== '' && $mensagemResultado !== $resumoResultado)
                <p class="mt-3 text-sm leading-relaxed text-gray-600" style="overflow-wrap:anywhere">{{ Illuminate\Support\Str::limit($mensagemResultado, 260) }}</p>
            @endif
        </div>

        <dl class="consulta-ficha__dados">
            @if(!empty($resultado['situacao_cadastral']))
                <div>
                    <dt>Situação cadastral</dt>
                    <dd>{{ $resultado['situacao_cadastral'] }}</dd>
                </div>
            @endif
            @if(! $ehCpf && $regimeTributario !== '')
                <div>
                    <dt>Regime tributário</dt>
                    <dd>{{ $regimeTributario }}</dd>
                </div>
            @endif
            @if(!empty($resultado['consultado_em_label']))
                <div>
                    <dt>Consultado em</dt>
                    <dd>{{ $resultado['consultado_em_label'] }}</dd>
                </div>
            @endif
        </dl>
    </div>

    {{-- Na ficha única as respostas completas já estão abertas logo abaixo. Em lote, esta
         prévia permite comparar alvos sem abrir todas as fichas. --}}
    @if(! $detalheAberto && !empty($certidoesResultado))
        <section class="consulta-ficha__respostas" aria-label="Respostas das fontes">
            <h4 class="mb-3 text-sm font-semibold text-gray-500">Respostas das fontes</h4>
            <div class="consulta-ficha__certidoes">
                @foreach($certidoesResultado as $cert)
                    <div class="consulta-ficha__certidao">
                        <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full" style="background-color: {{ $cert['hex'] }}" aria-hidden="true"></span>
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-gray-900">{{ $cert['titulo'] }}</p>
                            @if(!empty($cert['descricao']))
                                <p class="mt-1 text-sm leading-relaxed text-gray-600">{{ $cert['descricao'] }}</p>
                            @endif
                        </div>
                        <span class="text-sm font-semibold text-gray-700">{{ $cert['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <div class="consulta-ficha__detalhe-barra">
        <div>
            <h4 class="text-base font-semibold text-gray-900">Respostas das fontes</h4>
            <p class="mt-1 text-sm text-gray-500">Informações completas e comprovantes oficiais.</p>
        </div>
        <button type="button" data-detalhe-toggle="{{ $detalheId }}"
                class="auth-control consulta-ficha__toggle"
                aria-controls="{{ $detalheId }}" aria-expanded="{{ $detalheAberto ? 'true' : 'false' }}">
            <span data-detalhe-label>{{ $detalheAberto ? 'Ocultar resultado completo' : 'Ver resultado completo' }}</span>
            <svg class="consulta-ficha__chevron h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg>
        </button>
    </div>

    <div id="{{ $detalheId }}" class="{{ $detalheAberto ? '' : 'hidden ' }}consulta-ficha__detalhe" data-resultado-detalhe>
        @if($fontesNavegaveis->count() > 3)
            <div class="consulta-ficha__navegacao">
                <label for="consulta-fonte-nav-{{ $indice }}" class="text-sm font-medium text-gray-600">Ir para uma fonte</label>
                <select id="consulta-fonte-nav-{{ $indice }}" data-resultado-fonte-nav class="auth-control rounded border border-gray-300 bg-white text-sm text-gray-900">
                    <option value="">Selecione a fonte</option>
                    @foreach($fontesNavegaveis as $fonteNav)
                        <option value="{{ $fonteNav['chave'] }}">{{ $fonteNav['titulo'] }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        @include('autenticado.consulta.partials.detalhe-blocos', [
            'blocos' => $resultado['detalhe_blocos'] ?? [],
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
        @if(!empty($resultado['fiscal_resumo']))
        @include('autenticado.consulta.partials.relacionamento-fiscal', [
            'fiscal' => $resultado['fiscal_resumo'] ?? null,
        ])
        @endif
    </div>
</article>
