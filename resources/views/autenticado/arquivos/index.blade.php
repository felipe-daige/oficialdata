@php
    $percentual = (float) ($resumoArquivos['percentual'] ?? 0);
    $quotaIlimitada = ($resumoArquivos['quota_bytes'] ?? null) === null;
    $corUso = $percentual >= 95 ? '#dc2626' : ($percentual >= 80 ? '#b45309' : '#1e4679');
    $accept = collect($extensoesArquivos)->map(fn ($ext) => '.'.$ext)->implode(',');
    $badgeOrigem = [
        'upload' => ['Upload', '#1e4679'],
        'comprovante' => ['Sistema', '#047857'],
        'importacao' => ['Importação', '#7c3aed'],
        'relatorio' => ['Relatório', '#1e4679'],
    ];
@endphp

<div class="min-h-screen bg-gray-100" id="arquivos-container">
    {{-- Largura TOTAL do shell: com a sidebar retrátil, o espaço que ela devolve ao recolher
         tem que virar conteúdo, não margem morta. O respiro fica no padding. --}}
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8 space-y-5">

        <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
            <div>
                <h1 class="text-xl sm:text-2xl font-bold text-gray-900">Meus Arquivos</h1>
                <p class="text-sm text-gray-500 mt-1">Envie documentos e acesse os comprovantes preservados pela sua conta.</p>
            </div>
            <span class="inline-flex self-start items-center px-2.5 py-1 rounded text-sm font-semibold text-white" style="background-color: #0b1f3a">
                Plano {{ $planoArquivos->nome ?? 'Gratuito' }}
            </span>
        </div>

        @if(session('success'))
            <div class="rounded border px-3 py-2.5 text-sm" style="background-color: var(--ui-tint-green-bg); border-color: var(--ui-tint-green-border); color: var(--ui-tint-green-text)">
                {{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div class="rounded border px-3 py-2.5 text-sm" style="background-color: var(--ui-tint-red-bg); border-color: var(--ui-tint-red-border); color: var(--ui-tint-red-text)">
                {{ session('error') }}
            </div>
        @endif
        @if($errors->any())
            <div class="rounded border px-3 py-2.5 text-sm" style="background-color: var(--ui-tint-red-bg); border-color: var(--ui-tint-red-border); color: var(--ui-tint-red-text)">
                <ul class="list-disc pl-4 space-y-0.5">
                    @foreach($errors->all() as $erro)
                        <li>{{ $erro }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Uso e quota --}}
        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="px-4 py-4 sm:px-5 sm:py-5">
                <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
                    <div>
                        <p class="text-base font-semibold text-gray-900">Armazenamento da conta</p>
                        <p class="mt-1 text-2xl font-bold text-gray-900">
                            {{ $resumoArquivos['usado_formatado'] }}
                            <span class="text-sm font-normal text-gray-500">de {{ $resumoArquivos['quota_formatada'] }}</span>
                        </p>
                        <p class="text-sm text-gray-500 mt-1">
                            @if($quotaIlimitada)
                                Seu plano não possui limite de armazenamento.
                            @else
                                {{ $resumoArquivos['disponivel_formatado'] }} disponíveis para novos uploads e importações.
                            @endif
                        </p>
                    </div>
                    @if(($espacoAddon['is_owner'] ?? false) && ($espacoAddon['tem_assinatura'] ?? false) && !$quotaIlimitada)
                        <div class="self-start text-right">
                            @if(($espacoAddon['pacotes'] ?? 0) > 0)
                                <p class="text-sm text-gray-500 mb-1">{{ $espacoAddon['pacotes'] }} pacote(s) extra(s) ativo(s)</p>
                            @endif
                            <input type="number" min="0" max="99" id="espaco-alvo" value="{{ $espacoAddon['pacotes'] }}"
                                data-preco="{{ $espacoAddon['preco_mensal'] }}" data-fracao="{{ $espacoAddon['fracao'] }}"
                                data-pacotes="{{ $espacoAddon['pacotes'] }}" data-saldo="{{ $espacoAddon['saldo'] }}"
                                data-mb="{{ $espacoAddon['pacote_mb'] }}"
                                class="w-16 text-sm border border-gray-300 rounded px-2 py-1.5 text-center align-middle mr-1">
                            <button type="button" onclick="abrirModalEspaco()" class="inline-flex items-center justify-center px-3 py-2 rounded text-sm font-semibold text-white" style="background-color:var(--ui-action)">
                                Contratar espaço
                            </button>
                            <p class="text-sm text-gray-500 mt-1">+{{ number_format($espacoAddon['pacote_mb'] / 1024, 0) }} GB por R$ {{ number_format($espacoAddon['preco_mensal'], 2, ',', '.') }}/mês</p>
                        </div>
                    @else
                        <a href="{{ route('app.planos') }}" data-link class="inline-flex self-start items-center justify-center px-3 py-2 rounded border border-gray-300 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                            Ver opções de espaço
                        </a>
                    @endif
                </div>

                @unless($quotaIlimitada)
                    <div class="mt-4">
                        <div class="flex items-center justify-between text-sm text-gray-500 mb-1.5">
                            <span>Uso atual</span>
                            <span class="font-semibold" style="color: {{ $corUso }}">{{ number_format($percentual, 1, ',', '.') }}%</span>
                        </div>
                        <div class="h-2 w-full rounded-full bg-gray-200 overflow-hidden" role="progressbar" aria-valuenow="{{ $percentual }}" aria-valuemin="0" aria-valuemax="100">
                            <div class="h-full rounded-full" style="width: {{ $percentual }}%; background-color: {{ $corUso }}"></div>
                        </div>
                    </div>
                @endunless
            </div>

            <div class="grid grid-cols-4 border-t border-gray-200 divide-x divide-gray-200">
                <div class="px-3 py-3 sm:px-5">
                    <p class="text-sm text-gray-500">Total</p>
                    <p class="text-base font-bold text-gray-900 mt-0.5">{{ number_format($resumoArquivos['total_arquivos'], 0, ',', '.') }}</p>
                </div>
                <div class="px-3 py-3 sm:px-5">
                    <p class="text-sm text-gray-500">Uploads</p>
                    <p class="text-base font-bold text-gray-900 mt-0.5">{{ number_format($resumoArquivos['total_uploads'], 0, ',', '.') }}</p>
                </div>
                <div class="px-3 py-3 sm:px-5">
                    <p class="text-sm text-gray-500">Comprovantes</p>
                    <p class="text-base font-bold text-gray-900 mt-0.5">{{ number_format($resumoArquivos['total_comprovantes'], 0, ',', '.') }}</p>
                </div>
                <div class="px-3 py-3 sm:px-5">
                    <p class="text-sm text-gray-500">Importados</p>
                    <p class="text-base font-bold text-gray-900 mt-0.5">{{ number_format($resumoArquivos['total_importados'] ?? 0, 0, ',', '.') }}</p>
                </div>
            </div>
        </div>

        {{-- Upload compacto --}}
        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200">
                <span class="text-base font-semibold text-gray-900">Enviar arquivos</span>
            </div>
            <form action="{{ route('app.arquivos.store') }}" method="POST" enctype="multipart/form-data" class="p-3 sm:px-4 flex flex-col sm:flex-row sm:items-center gap-3">
                @csrf
                <label class="flex-1 flex items-center gap-3 rounded border border-dashed border-gray-300 px-3 py-2 cursor-pointer hover:border-gray-400 hover:bg-gray-50 transition-colors min-w-0">
                    <svg class="w-5 h-5 shrink-0 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M12 16V4m0 0L8 8m4-4l4 4M4 15v4a1 1 0 001 1h14a1 1 0 001-1v-4"></path>
                    </svg>
                    <div class="min-w-0 flex-1">
                        <input type="file" name="arquivos[]" multiple required accept="{{ $accept }}" class="block w-full text-sm text-gray-500 file:mr-3 file:rounded file:border-0 file:px-3 file:py-1 file:text-sm file:font-semibold file:text-gray-700 file:bg-gray-100">
                        <span class="block text-sm text-gray-500 mt-0.5 break-words">até {{ $uploadMaximoMb }} MB cada · máx. {{ $uploadMaximoPorLote }} por envio · PDF, XML, TXT, CSV, XLS, XLSX, ZIP, JPG, PNG</span>
                    </div>
                </label>
                <button type="submit" class="shrink-0 px-4 py-2 rounded text-sm font-semibold text-white hover:opacity-90" style="background-color: var(--ui-action)">
                    Enviar para o OficialData
                </button>
            </form>
        </div>

        {{-- Listagem --}}
        <div class="space-y-3">
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <form method="GET" data-filtros-auto action="{{ route('app.arquivos.index') }}" class="p-3 sm:p-4 flex flex-col sm:flex-row gap-2">
                        <div class="relative flex-1">
                            <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35m2.35-5.65a8 8 0 11-16 0 8 8 0 0116 0z"></path>
                            </svg>
                            <input type="search" name="q" value="{{ $buscaArquivos }}" aria-label="Buscar arquivo, cliente ou documento" placeholder="Nome, CPF/CNPJ ou arquivo" class="w-full rounded border border-gray-300 py-2 pl-9 pr-3 text-sm focus:border-gray-700 focus:ring-0">
                        </div>
                        <select name="origem" aria-label="Origem do arquivo" class="rounded border border-gray-300 px-3 py-2 text-sm text-gray-700 focus:border-gray-700 focus:ring-0">
                            <option value="todos" @selected($origemArquivos === 'todos')>Todos os arquivos</option>
                            <option value="upload" @selected($origemArquivos === 'upload')>Enviados por mim</option>
                            <option value="comprovante" @selected($origemArquivos === 'comprovante')>Comprovantes</option>
                            <option value="importacao" @selected($origemArquivos === 'importacao')>Importados (EFD/XML)</option>
                        </select>
                        <button type="submit" class="rounded px-4 py-2 text-sm font-semibold text-white" style="background-color: #374151">Filtrar</button>
                        <a href="{{ route('app.arquivos.index') }}" class="rounded border border-gray-300 px-4 py-2 text-sm text-gray-700 text-center">Limpar</a>
                    </form>
                </div>

                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex items-center justify-between gap-3">
                        <span class="text-base font-semibold text-gray-900">Arquivos armazenados</span>
                        <span class="text-sm text-gray-500">{{ number_format($arquivos->total(), 0, ',', '.') }} resultado(s)</span>
                    </div>

                    @if($arquivos->isEmpty())
                        <div class="px-5 py-12 text-center">
                            <svg class="w-10 h-10 mx-auto text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z"></path>
                            </svg>
                            <p class="text-sm font-semibold text-gray-700 mt-3">Nenhum arquivo encontrado</p>
                            <p class="text-sm text-gray-500 mt-1">Envie um documento ou ajuste os filtros da busca.</p>
                        </div>
                    @else
                        {{-- Desktop --}}
                        <div class="hidden md:block overflow-x-auto">
                            <table class="w-full table-fixed">
                                <colgroup>
                                    <col style="width: 45%">
                                    <col style="width: 20%">
                                    <col style="width: 12%">
                                    <col style="width: 15%">
                                    <col style="width: 8%">
                                </colgroup>
                                <thead>
                                    <tr class="border-b border-gray-200 bg-white">
                                        <th class="px-4 py-2 text-left text-sm font-semibold text-gray-600">Arquivo</th>
                                        <th class="px-3 py-2 text-left text-sm font-semibold text-gray-600">Origem</th>
                                        <th class="px-3 py-2 text-left text-sm font-semibold text-gray-600">Tamanho</th>
                                        <th class="px-3 py-2 text-left text-sm font-semibold text-gray-600">Data</th>
                                        <th class="px-3 py-2 text-right text-sm font-semibold text-gray-600">Ações</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @foreach($arquivos as $arquivo)
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-4 py-3">
                                                <div class="flex items-center gap-3 min-w-0">
                                                    <span class="w-9 h-9 shrink-0 rounded border border-gray-200 bg-gray-50 flex items-center justify-center text-sm font-bold text-gray-600">{{ $arquivo['extensao'] }}</span>
                                                    <div class="min-w-0 flex-1">
                                                        @if($arquivo['previewavel'])
                                                            <a href="{{ route('app.arquivos.preview', $arquivo['id']) }}" target="_blank" rel="noopener"
                                                                data-preview-url="{{ route('app.arquivos.preview', $arquivo['id']) }}"
                                                                data-preview-nome="{{ $arquivo['nome'] }}"
                                                                data-download-url="{{ route('app.arquivos.download', $arquivo['id']) }}"
                                                                onclick="return window.abrirPreviewArquivo ? window.abrirPreviewArquivo(event, this) : true"
                                                                class="block w-full max-w-full text-left group" title="Visualizar {{ $arquivo['nome'] }}">
                                                                <span class="block text-sm font-medium text-gray-900 truncate group-hover:underline" style="color: var(--ui-action)">{{ $arquivo['nome'] }}</span>
                                                            </a>
                                                        @else
                                                            <p class="text-sm font-medium text-gray-900 truncate" title="{{ $arquivo['nome'] }}">{{ $arquivo['nome'] }}</p>
                                                        @endif
                                                        @if($arquivo['dono_documento'])
                                                            <p class="text-sm text-gray-500 truncate" title="CNPJ do documento">
                                                                <span class="font-semibold">{{ $arquivo['dono_documento'] }}</span>@if($arquivo['dono_nome']) · {{ $arquivo['dono_nome'] }}@endif
                                                            </p>
                                                        @else
                                                            <p class="text-sm text-gray-500 truncate">{{ $arquivo['mime_type'] }}</p>
                                                        @endif
                                                        @include('autenticado.arquivos._filhos-relatorio')
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-3 py-3">
                                                <span class="inline-flex px-2 py-0.5 rounded text-sm font-semibold text-white" title="{{ $arquivo['origem_label'] }}" style="background-color: {{ $badgeOrigem[$arquivo['origem']][1] ?? '#047857' }}">
                                                    {{ $badgeOrigem[$arquivo['origem']][0] ?? 'Sistema' }}
                                                </span>
                                                {{-- A referência é o que responde "de onde veio este arquivo?". O badge sozinho dizia
                                                     apenas que o sistema o gerou, e o único caminho de volta era um ícone de relógio
                                                     escondido entre as ações. Upload não tem o que citar — quem subiu foi o usuário. --}}
                                                @if($arquivo['origem'] !== 'upload')
                                                    @if($arquivo['historico_url'])
                                                        <a href="{{ $arquivo['historico_url'] }}" data-link
                                                           class="mt-1 block text-sm font-medium truncate hover:underline" style="color: var(--ui-action)"
                                                           title="Abrir a origem: {{ $arquivo['origem_ref'] ?? 'consulta que gerou este arquivo' }}">{{ $arquivo['origem_ref'] ?? 'Ver origem' }}</a>
                                                    @elseif($arquivo['origem_ref'])
                                                        <span class="mt-1 block text-sm text-gray-500 truncate" title="{{ $arquivo['origem_ref'] }}">{{ $arquivo['origem_ref'] }}</span>
                                                    @else
                                                        <span class="mt-1 block text-sm text-gray-500 truncate" title="O registro da consulta que gerou este arquivo não existe mais — o arquivo continua seu e pode ser baixado.">Origem não localizada</span>
                                                    @endif
                                                @endif
                                            </td>
                                            <td class="px-3 py-3 text-sm text-gray-600">{{ $arquivo['tamanho_formatado'] }}</td>
                                            <td class="px-3 py-3 text-sm text-gray-600">{{ $arquivo['modificado_em']->format('d/m/Y H:i') }}</td>
                                            <td class="px-3 py-3">
                                                <div class="flex items-center justify-end gap-1">
                                                    @if($arquivo['historico_url'])
                                                        <a href="{{ $arquivo['historico_url'] }}" data-link class="p-1.5 rounded text-gray-500 hover:text-blue-700 hover:bg-gray-100" title="Abrir consulta de origem" aria-label="Abrir consulta de origem de {{ $arquivo['nome'] }}">
                                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l2.5 2.5M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                                        </a>
                                                    @endif
                                                    @if($arquivo['baixavel'] ?? true)
                                                        <a href="{{ route('app.arquivos.download', $arquivo['id']) }}" class="p-1.5 rounded text-gray-500 hover:text-blue-700 hover:bg-gray-100" title="Baixar arquivo" aria-label="Baixar {{ $arquivo['nome'] }}">
                                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v12m0 0l-4-4m4 4l4-4M5 20h14"></path></svg>
                                                        </a>
                                                    @else
                                                        <span class="p-1.5 text-gray-300" title="Original não retido — as notas extraídas estão no seu acervo">
                                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v12m0 0l-4-4m4 4l4-4M5 20h14M4 4l16 16"></path></svg>
                                                        </span>
                                                    @endif
                                                    @if($arquivo['pode_excluir'])
                                                        @php
                                                            /* A confirmação muda com o que está em jogo. Apagar um comprovante é reversível — refazer a
                                                               consulta traz outro (cobrando de novo). Apagar a matrícula ou a certidão de inteiro teor NÃO
                                                               é: a origem só reemite mediante outro emolumento de cartório, que não volta. Uma pergunta
                                                               genérica ("Excluir permanentemente?") trata as duas como a mesma decisão, e não são. */
                                                            $ehEntrega = ! empty($arquivo['entrega']);
                                                            $ehComprovante = ($arquivo['origem'] ?? null) === 'comprovante';
                                                            $exclusao = match (true) {
                                                                $ehEntrega => [
                                                                    'tarja' => 'Documento comprado',
                                                                    'titulo' => 'Excluir um documento que você comprou?',
                                                                    'corpo' => 'Este arquivo é a entrega de um pedido pago — não o comprovante de uma consulta. '
                                                                        .'Excluir libera '.$arquivo['tamanho_formatado'].', e esta é a única cópia guardada aqui.',
                                                                    // O que custa dinheiro fica em negrito, numa linha só. Enterrada no meio do parágrafo,
                                                                    // era a frase mais cara da tela na tipografia mais fraca dela.
                                                                    'destaque' => 'Para ter outra, o cartório cobra o emolumento de novo — e esse valor não é estornável.',
                                                                    'acao' => 'Excluir documento',
                                                                ],
                                                                $ehComprovante => [
                                                                    'tarja' => 'Comprovante de consulta',
                                                                    'titulo' => 'Excluir este comprovante?',
                                                                    'corpo' => 'Ele libera '.$arquivo['tamanho_formatado'].' do seu armazenamento.',
                                                                    'destaque' => 'Se precisar dele outra vez, refazer a consulta gera um novo comprovante — e cobra a consulta de novo.',
                                                                    'acao' => 'Excluir comprovante',
                                                                ],
                                                                default => [
                                                                    'tarja' => 'Arquivo enviado por você',
                                                                    'titulo' => 'Excluir este arquivo?',
                                                                    'corpo' => 'Ele sai do seu armazenamento e libera '.$arquivo['tamanho_formatado'].'.',
                                                                    'destaque' => 'A OficialData não guarda outra cópia deste arquivo.',
                                                                    'acao' => 'Excluir arquivo',
                                                                ],
                                                            };
                                                        @endphp
                                                        {{-- Continua sendo um <form> de verdade: sem JS o clique submete direto, como o
                                                             `confirm()` desligado já fazia. O modal é um degrau, não uma dependência. --}}
                                                        <form action="{{ route('app.arquivos.destroy', $arquivo['id']) }}" method="POST">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="p-1.5 rounded text-gray-500 hover:text-red-700 hover:bg-gray-100" title="Excluir arquivo" aria-label="Excluir {{ $arquivo['nome'] }}"
                                                                data-exclusao-nome="{{ $arquivo['nome'] }}"
                                                                    data-exclusao-tamanho="{{ $arquivo['tamanho_formatado'] }}"
                                                                    data-exclusao-extensao="{{ $arquivo['extensao'] }}"
                                                                    data-exclusao-tarja="{{ $exclusao['tarja'] }}"
                                                                    data-exclusao-titulo="{{ $exclusao['titulo'] }}"
                                                                    data-exclusao-corpo="{{ $exclusao['corpo'] }}"
                                                                    data-exclusao-destaque="{{ $exclusao['destaque'] }}"
                                                                    data-exclusao-acao="{{ $exclusao['acao'] }}"
                                                                    @if($ehEntrega) data-exclusao-entrega="1" @endif
                                                                    @if($arquivo['baixavel'] ?? true) data-exclusao-download="{{ route('app.arquivos.download', $arquivo['id']) }}" @endif
                                                                    onclick="return window.abrirExclusaoArquivo ? window.abrirExclusaoArquivo(event, this) : true">
                                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 7h12m-10 0l1 12h6l1-12m-6 0V4h4v3"></path></svg>
                                                            </button>
                                                        </form>
                                                    @else
                                                        <span class="p-1.5 text-gray-300" title="{{ ($arquivo['origem'] ?? null) === 'relatorio' ? 'O PDF do relatório fica guardado para download em Relatórios' : 'Exclusão pela tela de importações' }}">
                                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V8a4 4 0 018 0v3m-9 0h10v9H7v-9z"></path></svg>
                                                        </span>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        {{-- Mobile --}}
                        <div class="md:hidden divide-y divide-gray-100">
                            @foreach($arquivos as $arquivo)
                                <div class="p-4">
                                    <div class="flex items-start gap-3">
                                        <span class="w-9 h-9 shrink-0 rounded border border-gray-200 bg-gray-50 flex items-center justify-center text-sm font-bold text-gray-600">{{ $arquivo['extensao'] }}</span>
                                        <div class="min-w-0 flex-1">
                                            <p class="text-sm font-semibold text-gray-900 break-words">{{ $arquivo['nome'] }}</p>
                                            @if($arquivo['dono_documento'])
                                                <p class="text-sm text-gray-500 mt-0.5 break-words">
                                                    <span class="font-semibold">{{ $arquivo['dono_documento'] }}</span>@if($arquivo['dono_nome']) · {{ $arquivo['dono_nome'] }}@endif
                                                </p>
                                            @endif
                                            <div class="flex items-center gap-2 mt-1.5 flex-wrap">
                                                <span class="inline-flex px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color: {{ $badgeOrigem[$arquivo['origem']][1] ?? '#047857' }}">{{ $badgeOrigem[$arquivo['origem']][0] ?? 'Sistema' }}</span>
                                                <span class="text-sm text-gray-500">{{ $arquivo['tamanho_formatado'] }}</span>
                                                <span class="text-sm text-gray-500">{{ $arquivo['modificado_em']->format('d/m/Y H:i') }}</span>
                                            </div>
                                            @if($arquivo['origem'] !== 'upload')
                                                <p class="mt-1 text-sm {{ $arquivo['origem_ref'] ? 'text-gray-500' : 'text-gray-500' }} break-words">
                                                    {{ $arquivo['origem_ref'] ?? 'Origem não localizada' }}
                                                </p>
                                            @endif
                                            @include('autenticado.arquivos._filhos-relatorio')
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2 mt-3">
                                        @if($arquivo['previewavel'])
                                            <a href="{{ route('app.arquivos.preview', $arquivo['id']) }}" target="_blank" rel="noopener"
                                                data-preview-url="{{ route('app.arquivos.preview', $arquivo['id']) }}"
                                                data-preview-nome="{{ $arquivo['nome'] }}"
                                                data-download-url="{{ route('app.arquivos.download', $arquivo['id']) }}"
                                                onclick="return window.abrirPreviewArquivo ? window.abrirPreviewArquivo(event, this) : true"
                                                class="flex-1 text-center rounded border px-3 py-2 text-sm font-semibold text-white" style="background-color: var(--ui-action); border-color: var(--ui-action)">Visualizar</a>
                                        @endif
                                        @if($arquivo['baixavel'] ?? true)
                                            <a href="{{ route('app.arquivos.download', $arquivo['id']) }}" class="flex-1 text-center rounded border border-gray-300 px-3 py-2 text-sm font-semibold text-gray-700">Baixar</a>
                                        @else
                                            <span class="flex-1 text-center rounded border border-gray-200 px-3 py-2 text-sm font-semibold text-gray-500" title="Original não retido — as notas extraídas estão no seu acervo">Sem original</span>
                                        @endif
                                        @if($arquivo['historico_url'])
                                            <a href="{{ $arquivo['historico_url'] }}" data-link class="flex-1 text-center rounded border border-gray-300 px-3 py-2 text-sm font-semibold text-gray-700">Ver origem</a>
                                        @endif
                                        @if($arquivo['pode_excluir'])
                                            @php
                                                /* A confirmação muda com o que está em jogo. Apagar um comprovante é reversível — refazer a
                                                   consulta traz outro (cobrando de novo). Apagar a matrícula ou a certidão de inteiro teor NÃO
                                                   é: a origem só reemite mediante outro emolumento de cartório, que não volta. Uma pergunta
                                                   genérica ("Excluir permanentemente?") trata as duas como a mesma decisão, e não são. */
                                                $ehEntrega = ! empty($arquivo['entrega']);
                                                $ehComprovante = ($arquivo['origem'] ?? null) === 'comprovante';
                                                $exclusao = match (true) {
                                                    $ehEntrega => [
                                                        'tarja' => 'Documento comprado',
                                                        'titulo' => 'Excluir um documento que você comprou?',
                                                        'corpo' => 'Este arquivo é a entrega de um pedido pago — não o comprovante de uma consulta. '
                                                            .'Excluir libera '.$arquivo['tamanho_formatado'].', e esta é a única cópia guardada aqui.',
                                                        // O que custa dinheiro fica em negrito, numa linha só. Enterrada no meio do parágrafo,
                                                        // era a frase mais cara da tela na tipografia mais fraca dela.
                                                        'destaque' => 'Para ter outra, o cartório cobra o emolumento de novo — e esse valor não é estornável.',
                                                        'acao' => 'Excluir documento',
                                                    ],
                                                    $ehComprovante => [
                                                        'tarja' => 'Comprovante de consulta',
                                                        'titulo' => 'Excluir este comprovante?',
                                                        'corpo' => 'Ele libera '.$arquivo['tamanho_formatado'].' do seu armazenamento.',
                                                        'destaque' => 'Se precisar dele outra vez, refazer a consulta gera um novo comprovante — e cobra a consulta de novo.',
                                                        'acao' => 'Excluir comprovante',
                                                    ],
                                                    default => [
                                                        'tarja' => 'Arquivo enviado por você',
                                                        'titulo' => 'Excluir este arquivo?',
                                                        'corpo' => 'Ele sai do seu armazenamento e libera '.$arquivo['tamanho_formatado'].'.',
                                                        'destaque' => 'A OficialData não guarda outra cópia deste arquivo.',
                                                        'acao' => 'Excluir arquivo',
                                                    ],
                                                };
                                            @endphp
                                            <form action="{{ route('app.arquivos.destroy', $arquivo['id']) }}" method="POST">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="rounded border border-gray-300 px-3 py-2 text-sm font-semibold" style="color: var(--ui-tint-red-text)"
                                                    data-exclusao-nome="{{ $arquivo['nome'] }}"
                                                        data-exclusao-tamanho="{{ $arquivo['tamanho_formatado'] }}"
                                                        data-exclusao-extensao="{{ $arquivo['extensao'] }}"
                                                        data-exclusao-tarja="{{ $exclusao['tarja'] }}"
                                                        data-exclusao-titulo="{{ $exclusao['titulo'] }}"
                                                        data-exclusao-corpo="{{ $exclusao['corpo'] }}"
                                                                    data-exclusao-destaque="{{ $exclusao['destaque'] }}"
                                                        data-exclusao-acao="{{ $exclusao['acao'] }}"
                                                        @if($ehEntrega) data-exclusao-entrega="1" @endif
                                                        @if($arquivo['baixavel'] ?? true) data-exclusao-download="{{ route('app.arquivos.download', $arquivo['id']) }}" @endif
                                                        onclick="return window.abrirExclusaoArquivo ? window.abrirExclusaoArquivo(event, this) : true">Excluir</button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                @if($arquivos->hasPages())
                    <div>{{ $arquivos->withQueryString()->onEachSide(1)->links() }}</div>
                @endif
        </div>

        <div class="rounded border border-gray-300 bg-white px-4 py-3 text-sm text-gray-500 leading-relaxed">
            <strong class="text-gray-700">O que aparece aqui?</strong> Uploads manuais, comprovantes preservados pelo sistema e os arquivos das suas importações EFD/XML — o peso de todos conta no armazenamento do plano. O SPED original das importações EFD pode ser baixado; lotes XML guardam só as notas extraídas (o arquivo bruto não é retido). Certificados digitais permanecem protegidos na área da Empresa.
        </div>
    </div>

    {{-- Visualizador de arquivo — peça única, compartilhada com o comprovante da consulta.
         No desktop abre em modal; no celular o `<a target="_blank">` do gatilho leva ao
         visualizador nativo (navegador de celular não pinta PDF dentro de iframe). --}}
    <x-preview-arquivo />

    {{-- Confirmação de exclusão — peça única, no lugar do `confirm()` nativo. --}}
    <x-confirmar-exclusao-arquivo />

    @if(($espacoAddon['is_owner'] ?? false) && ($espacoAddon['tem_assinatura'] ?? false))
        <x-modal-painel id="modal-espaco" titulo="Confirmar espaço adicional" largura="28rem"
                        fechar="fecharModalEspaco()">
            <div class="space-y-3 text-sm">
                <div class="flex items-center justify-between"><span class="text-gray-600">Pacotes de espaço</span><strong id="modal-espaco-qtd" class="text-gray-900"></strong></div>
                <div class="flex items-center justify-between"><span class="text-gray-600">Espaço adicional</span><strong id="modal-espaco-gb" class="text-gray-900"></strong></div>
                <div class="flex items-center justify-between"><span class="text-gray-600">Cobrança de hoje (pró-rata)</span><strong id="modal-espaco-hoje" class="text-gray-900"></strong></div>
                <p id="modal-espaco-explica" class="text-sm text-gray-500 leading-relaxed"></p>
                <div class="flex items-center justify-between pt-2 border-t border-gray-100"><span class="text-gray-600">A partir do próximo ciclo</span><strong id="modal-espaco-mensal" class="text-gray-900"></strong></div>
                <div class="flex items-center justify-between"><span class="text-gray-600">Seu saldo</span><strong id="modal-espaco-saldo" class="text-gray-900"></strong></div>
                <p id="modal-espaco-erro" class="hidden text-sm leading-relaxed rounded px-2 py-1.5" style="color:var(--ui-tint-red-text);background-color:var(--ui-tint-red-bg)"></p>
            </div>

            <x-slot:rodape>
                <form id="modal-espaco-form" method="POST" action="{{ route('app.arquivos.espaco') }}" class="flex items-center gap-2">
                    @csrf
                    <input type="hidden" name="espaco_extra_pacotes" id="modal-espaco-input">
                    <x-botao-modal variante="saida" onclick="fecharModalEspaco()">Cancelar</x-botao-modal>
                    <x-botao-modal :href="route('app.saldo')" id="modal-espaco-recarga"
                                   style="background-color:#b45309; display:none">Adicionar saldo</x-botao-modal>
                    <x-botao-modal tipo="submit" id="modal-espaco-confirmar">Confirmar</x-botao-modal>
                </form>
            </x-slot:rodape>
        </x-modal-painel>

        <script>
            function brlEspaco(v) { return 'R$ ' + v.toFixed(2).replace('.', ','); }
            function abrirModalEspaco() {
                var el = document.getElementById('espaco-alvo');
                var alvo = Math.max(0, parseInt(el.value || '0', 10));
                var atual = parseInt(el.dataset.pacotes, 10);
                var preco = parseFloat(el.dataset.preco);
                var fracao = parseFloat(el.dataset.fracao);
                var saldo = parseFloat(el.dataset.saldo);
                var gbPorPacote = parseFloat(el.dataset.mb) / 1024;
                var delta = alvo - atual;

                document.getElementById('modal-espaco-qtd').textContent = atual + ' → ' + alvo;
                document.getElementById('modal-espaco-gb').textContent = (alvo * gbPorPacote).toFixed(0) + ' GB';
                document.getElementById('modal-espaco-mensal').textContent = brlEspaco(alvo * preco) + '/mês';
                document.getElementById('modal-espaco-saldo').textContent = brlEspaco(saldo);
                document.getElementById('modal-espaco-input').value = alvo;

                var hoje = document.getElementById('modal-espaco-hoje');
                var explica = document.getElementById('modal-espaco-explica');
                var erro = document.getElementById('modal-espaco-erro');
                var recarga = document.getElementById('modal-espaco-recarga');
                var confirmar = document.getElementById('modal-espaco-confirmar');
                // Botão do rodapé esconde por `style.display`: o `.inline-flex` do
                // `x-botao-modal` vence a classe `hidden` no CSS buildado.
                function mostrar(el, on) { el.style.display = on ? '' : 'none'; }
                erro.classList.add('hidden'); mostrar(recarga, false); mostrar(confirmar, true);

                if (delta > 0) {
                    var cobranca = Math.round(delta * preco * fracao * 100) / 100;
                    hoje.textContent = brlEspaco(cobranca);
                    explica.textContent = 'Proporcional aos dias restantes até a próxima renovação. As renovações seguintes cobram o valor mensal cheio.';
                    if (cobranca > saldo) {
                        erro.textContent = 'Saldo insuficiente para esta contratação. Adicione saldo e tente de novo.';
                        erro.classList.remove('hidden'); mostrar(recarga, true); mostrar(confirmar, false);
                    }
                } else if (delta < 0) {
                    hoje.textContent = brlEspaco(0);
                    explica.textContent = 'Redução aplicada no ato — nada é apagado, mas uploads acima da nova quota ficam bloqueados. Sem reembolso da fração já paga.';
                } else {
                    hoje.textContent = brlEspaco(0);
                    explica.textContent = 'Nenhuma mudança.';
                    mostrar(confirmar, false);
                }

                window.modalPainel('modal-espaco', true);
            }
            function fecharModalEspaco() {
                window.modalPainel('modal-espaco', false);
            }
        </script>
    @endif
</div>
