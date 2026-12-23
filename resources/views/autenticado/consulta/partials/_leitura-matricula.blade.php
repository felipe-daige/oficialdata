{{-- Leitura da matrícula por IA (docs/produtos/leitura-matricula.md §2). Fica logo abaixo do PDF
     da matrícula/certidão no card da fonte, e também é o corpo devolvido pelo polling (AJAX).

     Espera: $leitura (?MatriculaLeitura) e, sem leitura, $resultadoId para o botão de compra.
     Comportamento em `public/js/leitura-matricula.js` (global no layout: o card chega por AJAX em
     telas onde script de view não roda). 🔴 Nunca escrever "livre de ônus". --}}
@php
    $leitura = $leitura ?? null;
    $resultadoId = $resultadoId ?? $leitura?->consulta_resultado_id;
    $preco = \App\Services\Cartorio\LeituraMatriculaService::preco();
    $precoLabel = 'R$ '.number_format($preco, 2, ',', '.');
    $L = \App\Services\Cartorio\LeituraMatricula::class;
    $d = (array) ($leitura?->leitura ?? []);
    $alertas = (array) ($leitura?->alertas ?? []);
    $doc = fn ($v) => filled($v) ? (\App\Support\Documento::formatar((string) $v) ?? $v) : null;
    $pessoas = fn ($lista) => collect((array) $lista)->map(fn ($p) => trim(($p['nome'] ?? '').(filled($p['documento'] ?? null) ? ' ('.$doc($p['documento']).')' : (!empty($p['documento_ilegivel']) ? ' (documento ilegível no documento)' : ''))))->filter()->implode('; ');
    $visualizacao = $leitura ? \App\Http\Controllers\Dashboard\MatriculaLeituraController::ehVisualizacao($leitura) : false;
@endphp
<div class="leitura-matricula mt-3 rounded border px-3 py-3" style="border-color: var(--ui-border); background-color: var(--ui-surface);"
     data-leitura-matricula
     @if($leitura) data-leitura-id="{{ $leitura->id }}" data-leitura-url="{{ route('app.matricula.leituras.show', $leitura) }}" @endif
     @if($leitura && $leitura->emAndamento()) data-leitura-polling="1" @endif>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="text-base font-semibold" style="color: var(--ui-text)">Leitura da matrícula</p>
        @if($leitura?->concluida())
            <a href="{{ route('app.matricula.leituras.pdf', $leitura) }}" target="_blank" rel="noopener"
               class="inline-flex items-center rounded border px-3 py-1.5 text-sm font-medium"
               style="border-color: var(--ui-border); color: var(--ui-action); min-height: 36px;">Baixar leitura (PDF)</a>
        @endif
    </div>

    @if(! $leitura)
        <p class="mt-1 text-sm leading-relaxed" style="color: var(--ui-text-muted)">
            A IA lê o documento e organiza dono atual, cadeia de donos e ônus, cada item com o ato do registro para você conferir.
        </p>
        <div class="mt-2 flex flex-wrap items-center gap-2">
            <button type="button" onclick="window.lerMatricula && window.lerMatricula(this)"
                    data-leitura-pedir="{{ route('app.matricula.leituras.store') }}" data-resultado-id="{{ $resultadoId }}"
                    class="inline-flex items-center rounded px-3 py-2 text-sm font-semibold"
                    style="background-color: var(--ui-action-solido, #1e4679); color: #ffffff; min-height: 40px;">
                Ler a matrícula com IA · {{ $precoLabel }}
            </button>
            <span class="text-sm" style="color: var(--ui-text-muted)">Cobra só se a leitura sair. Documento ilegível volta o valor.</span>
        </div>
        <p class="mt-2 hidden text-sm" data-leitura-erro role="alert" style="color: var(--ui-tint-red-text)"></p>
    @elseif($leitura->emAndamento())
        {{-- Cartão de espera padrão (docs/plataforma/design-system/progresso-card.md). Só etapas
             reais (fila → leitura pela IA) e barra indeterminada: a IA não informa percentual. --}}
        @php $espera = \App\Http\Controllers\Dashboard\MatriculaLeituraController::espera($leitura); @endphp
        <div class="mt-2">
            <x-progresso-card :prefixo="'leitura-'.$leitura->id" :titulo="$espera['frase'] ?? 'Lendo a matrícula…'"
                :detalhe="$espera['detalhe'] ?? ''" estado="Em andamento" />
        </div>
    @elseif($leitura->semLeitura())
        @php
            $falhaNossa = $leitura->status === \App\Models\MatriculaLeitura::STATUS_FALHOU;
            $suporteUrl = app(\App\Support\SystemCriticalError::class)->buildSupportUrl([
                'context' => 'Leitura da matrícula',
                'reference' => 'leitura #'.$leitura->id,
            ]);
        @endphp
        <div class="mt-2 rounded border px-3 py-2" style="border-color: var(--ui-tint-amber-border); background-color: var(--ui-tint-amber-bg);">
            @if($falhaNossa)
                {{-- O motivo gravado é técnico (fornecedor, conta, erro interno): não vai para a tela. --}}
                <p class="text-sm leading-relaxed" style="color: var(--ui-tint-amber-text)">{{ \App\Services\Cartorio\LeituraMatriculaService::MENSAGEM_FALHA }}</p>
            @else
                <p class="text-sm leading-relaxed" style="color: var(--ui-tint-amber-text)">{{ \App\Services\Cartorio\LeituraMatriculaService::MENSAGEM_ESTORNO }}</p>
                @if(filled($leitura->motivo))<p class="mt-1 text-sm" style="color: var(--ui-tint-amber-text)">Motivo: {{ $leitura->motivo }}</p>@endif
            @endif
        </div>
        <div class="mt-2 flex flex-wrap items-center gap-2">
            @if($falhaNossa && $resultadoId)
                <button type="button" onclick="window.lerMatricula && window.lerMatricula(this)"
                        data-leitura-pedir="{{ route('app.matricula.leituras.store') }}" data-resultado-id="{{ $resultadoId }}"
                        class="inline-flex items-center rounded px-3 py-2 text-sm font-semibold"
                        style="background-color: var(--ui-action-solido, #1e4679); color: #ffffff; min-height: 40px;">
                    Tentar de novo · {{ $precoLabel }}
                </button>
            @endif
            <a href="{{ $suporteUrl }}" target="_blank" rel="noopener noreferrer"
               class="inline-flex items-center rounded border px-3 py-2 text-sm font-medium"
               style="border-color: var(--ui-border); color: var(--ui-action); min-height: 40px;">Falar com o suporte no WhatsApp</a>
        </div>
        <p class="mt-2 hidden text-sm" data-leitura-erro role="alert" style="color: var(--ui-tint-red-text)"></p>
    @else
        {{-- Ressalva fixa em destaque (bloco azul, não rodapé cinza). --}}
        <div class="mt-2 rounded border px-3 py-2" style="border-color: var(--ui-tint-action-border); background-color: var(--ui-tint-action-bg);">
            <p class="text-sm font-medium leading-relaxed" style="color: var(--ui-tint-action-text)">{{ $L::RESSALVA }}@if($visualizacao) {{ $L::RESSALVA_VISUALIZACAO }}@endif</p>
        </div>

        @if($alertas !== [])
            <ul class="mt-3 space-y-1.5">
                @foreach($alertas as $a)
                    @php $vermelho = ($a['nivel'] ?? '') === 'vermelho'; @endphp
                    <li class="rounded border px-3 py-2 text-sm leading-relaxed"
                        style="border-color: var({{ $vermelho ? '--ui-tint-red-border' : '--ui-tint-amber-border' }}); background-color: var({{ $vermelho ? '--ui-tint-red-bg' : '--ui-tint-amber-bg' }}); color: var({{ $vermelho ? '--ui-tint-red-text' : '--ui-tint-amber-text' }});">
                        <strong>{{ $vermelho ? 'Atenção' : 'Confira' }}:</strong> {{ $a['texto'] }}
                    </li>
                @endforeach
            </ul>
        @endif

        @php $im = (array) ($d['imovel'] ?? []); @endphp
        <h4 class="mt-4 text-sm font-semibold uppercase tracking-wide" style="color: var(--ui-text-muted)">Imóvel</h4>
        <dl class="mt-1 space-y-1 text-sm" style="color: var(--ui-text)">
            @foreach(['matricula' => 'Matrícula', 'cartorio' => 'Cartório', 'descricao' => 'Descrição', 'area' => 'Área', 'endereco' => 'Endereço', 'alteracoes' => 'Numeração/desmembramento'] as $k => $rotulo)
                @if(filled($im[$k] ?? null))
                    <div class="sm:flex sm:gap-3"><dt class="shrink-0" style="color: var(--ui-text-muted); min-width: 10rem">{{ $rotulo }}</dt><dd style="overflow-wrap: anywhere">{{ $im[$k] }}</dd></div>
                @endif
            @endforeach
        </dl>

        <h4 class="mt-4 text-sm font-semibold uppercase tracking-wide" style="color: var(--ui-text-muted)">Dono atual</h4>
        @forelse((array) ($d['proprietarios_atuais'] ?? []) as $p)
            <p class="mt-1 text-sm leading-relaxed" style="color: var(--ui-text)">
                <strong>{{ $p['nome'] ?? (!empty($p['nome_nao_conferido']) ? 'Nome não conferido no documento' : 'Nome ilegível') }}</strong>
                @if(filled($p['documento'] ?? null)) · <span class="whitespace-nowrap">{{ $doc($p['documento']) }}</span>@elseif(!empty($p['documento_ilegivel'])) · documento ilegível no documento @endif
                @if(filled($p['fracao'] ?? null)) · fração {{ $p['fracao'] }}@endif
                @if(filled($p['forma_aquisicao'] ?? null)) · {{ $L::FORMAS[$p['forma_aquisicao']] ?? $p['forma_aquisicao'] }}@endif
                @if(filled($p['data_aquisicao'] ?? null)) · {{ $p['data_aquisicao'] }}@endif
                @if(filled($p['ato'] ?? null)) · <span class="font-mono">{{ $p['ato'] }}</span>@endif
            </p>
        @empty
            <p class="mt-1 text-sm" style="color: var(--ui-text-muted)">Não identificado no documento.</p>
        @endforelse

        <h4 class="mt-4 text-sm font-semibold uppercase tracking-wide" style="color: var(--ui-text-muted)">Ônus em vigor</h4>
        @forelse((array) ($d['onus_vigentes'] ?? []) as $o)
            <div class="mt-1 text-sm leading-relaxed" style="color: var(--ui-text)">
                <span class="font-mono">{{ $o['ato'] }}</span> · <strong>{{ $L::TIPOS_ONUS[$o['tipo']] ?? $o['tipo'] }}</strong>
                @if(filled($o['data'] ?? null)) · {{ $o['data'] }}@endif
                @if(filled($o['credor'] ?? null)) · {{ $o['credor'] }}@elseif(!empty($o['credor_nao_conferido'])) · credor não conferido no documento @endif
                @if(filled($o['credor_documento'] ?? null)) <span class="whitespace-nowrap">({{ $doc($o['credor_documento']) }})</span>@endif
                @if(filled($o['processo'] ?? null)) · processo <span class="font-mono" style="overflow-wrap:anywhere">{{ $o['processo'] }}</span>@endif
                @if(filled($o['valor'] ?? null)) · {{ $o['valor'] }}@endif
                @if(filled($o['observacao'] ?? null)) · <em>{{ $o['observacao'] }}</em>@endif
            </div>
        @empty
            <p class="mt-1 text-sm" style="color: var(--ui-text)">{{ $L::SEM_ONUS }}</p>
        @endforelse

        <details class="mt-4">
            <summary class="cursor-pointer text-sm font-semibold" style="color: var(--ui-action); min-height: 32px;">Cadeia de donos ({{ count((array) ($d['cadeia'] ?? [])) }}) e ônus cancelados ({{ count((array) ($d['onus_cancelados'] ?? [])) }})</summary>
            {{-- Celular: lista empilhada; a tabela de 6 colunas só a partir de `sm`. --}}
            <ul class="mt-2 space-y-2 sm:hidden">
                @forelse((array) ($d['cadeia'] ?? []) as $t)
                    <li class="border-t pt-2 text-sm leading-relaxed" style="border-color: var(--ui-border-soft); color: var(--ui-text)">
                        <span class="font-mono">{{ $t['ato'] }}</span> · {{ $t['data'] ?? 'sem data' }} · {{ $L::FORMAS[$t['forma']] ?? $t['forma'] }}@if(filled($t['valor'] ?? null)) · {{ $t['valor'] }}@endif
                        <br><span style="color: var(--ui-text-muted)">De:</span> {{ $pessoas($t['transmitentes'] ?? []) ?: '-' }}
                        <br><span style="color: var(--ui-text-muted)">Para:</span> {{ $pessoas($t['adquirentes'] ?? []) ?: '-' }}
                    </li>
                @empty
                    <li class="text-sm" style="color: var(--ui-text-muted)">Nenhuma transmissão identificada no documento.</li>
                @endforelse
            </ul>
            <div class="mt-2 hidden overflow-x-auto sm:block">
                <table class="w-full text-sm" style="color: var(--ui-text)">
                    <thead><tr style="color: var(--ui-text-muted)">
                        <th class="py-1 pr-3 text-left font-medium">Ato</th><th class="py-1 pr-3 text-left font-medium">Data</th>
                        <th class="py-1 pr-3 text-left font-medium">Forma</th><th class="py-1 pr-3 text-left font-medium">De</th>
                        <th class="py-1 pr-3 text-left font-medium">Para</th><th class="py-1 text-left font-medium">Valor</th>
                    </tr></thead>
                    <tbody>
                    @forelse((array) ($d['cadeia'] ?? []) as $t)
                        <tr class="border-t align-top" style="border-color: var(--ui-border-soft)">
                            <td class="py-1 pr-3 font-mono whitespace-nowrap">{{ $t['ato'] }}</td>
                            <td class="py-1 pr-3 whitespace-nowrap">{{ $t['data'] ?? '-' }}</td>
                            <td class="py-1 pr-3">{{ $L::FORMAS[$t['forma']] ?? $t['forma'] }}@if(filled($t['observacao'] ?? null)) <span style="color: var(--ui-text-muted)">({{ $t['observacao'] }})</span>@endif</td>
                            <td class="py-1 pr-3">{{ $pessoas($t['transmitentes'] ?? []) ?: '-' }}</td>
                            <td class="py-1 pr-3">{{ $pessoas($t['adquirentes'] ?? []) ?: '-' }}</td>
                            <td class="py-1 whitespace-nowrap">{{ $t['valor'] ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-1" style="color: var(--ui-text-muted)">Nenhuma transmissão identificada no documento.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if(!empty($d['onus_cancelados']))
                <p class="mt-3 text-sm font-semibold" style="color: var(--ui-text-muted)">Ônus cancelados</p>
                @foreach((array) $d['onus_cancelados'] as $o)
                    <p class="mt-1 text-sm" style="color: var(--ui-text)">
                        <span class="font-mono">{{ $o['ato'] }}</span> · {{ $L::TIPOS_ONUS[$o['tipo']] ?? $o['tipo'] }}@if(filled($o['credor'] ?? null)) · {{ $o['credor'] }}@endif
                        · cancelado em <span class="font-mono">{{ $o['ato_cancelamento'] ?? '-' }}</span>@if(filled($o['data_cancelamento'] ?? null)) ({{ $o['data_cancelamento'] }})@endif
                    </p>
                @endforeach
            @endif
        </details>

        @php $docsDonos = $L::documentos($d); @endphp
        @if($docsDonos !== [])
            <div class="mt-4">
                <p class="text-sm font-semibold" style="color: var(--ui-text)">Próximo passo: consultar os donos</p>
                <p class="text-sm" style="color: var(--ui-text-muted)">Abre a consulta já preenchida. Nada é cobrado até você escolher as fontes.</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach($docsDonos as $pd)
                        <a href="/app/consulta/nova?documento={{ $pd['documento'] }}" data-link
                           class="inline-flex items-center rounded border px-3 py-1.5 text-sm" style="border-color: var(--ui-border); color: var(--ui-action); min-height: 36px;">
                            Consultar {{ \Illuminate\Support\Str::limit($pd['nome'] ?: $doc($pd['documento']), 32) }}
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        @if($leitura->recusados > 0)
            <p class="mt-3 text-sm" style="color: var(--ui-text-muted)">{{ $leitura->recusados }} {{ $leitura->recusados === 1 ? 'campo ficou' : 'campos ficaram' }} em branco porque o número não pôde ser conferido no trecho do documento.</p>
        @endif
    @endif
    @if (! $leitura || $leitura->concluida())
        <x-convite-ficha :origem="$leitura ? 'leitura' : 'matricula'" />
    @endif
</div>
