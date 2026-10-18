@php
    $historicoPaginado = $historicoConsultasPerfil ?? null;
    $historicoItens = $historicoPaginado instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator
        ? $historicoPaginado->getCollection()
        : collect($historicoPaginado ?? []);
    $totalHistorico = $historicoPaginado instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator
        ? $historicoPaginado->total()
        : $historicoItens->count();
    $documentoPerfil = preg_replace('/\D/', '', (string) ($documentoPerfil ?? ''));
    $tituloDocumento = strlen($documentoPerfil) === 14 ? 'deste CNPJ' : 'deste cadastro';
@endphp

{{-- Cabeçalho próprio virou o cabeçalho da seção retrátil: o bloco entra na mesma gaveta dos
     vizinhos do perfil, senão a tela fica metade colapsada e metade não.

     🔴 A div com `id="historico-consultas-perfil"` continua existindo por dentro, intacta — a
     paginação por AJAX procura esse id. Envolver, nunca reescrever. --}}
<x-cockpit.secao
    :titulo="'Últimas consultas '.$tituloDocumento"
    subtitulo="Consultas cadastrais e verificações de documentos fiscais, da mais recente para a mais antiga."
    :contagem="$totalHistorico.' '.($totalHistorico === 1 ? 'consulta' : 'consultas')"
    :retratil="true"
    :aberto="$historicoAberto ?? false"
    body-class="p-0"
>
<div id="historico-consultas-perfil" data-perfil-card="historico">

    @if($historicoItens->isEmpty())
        <div class="px-6 py-10 text-center">
            <p class="text-sm text-gray-500">Nenhuma consulta encontrada para este cadastro.</p>
            <p class="text-sm leading-relaxed text-gray-500 mt-1">Consultas CNPJ e verificações NF-e/CT-e aparecerão aqui.</p>
        </div>
    @else
        <div class="divide-y divide-gray-200">
            @foreach($historicoItens as $consultaPerfil)
                <div class="px-4 py-4 sm:px-6">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="whitespace-nowrap px-2 py-1 rounded text-sm font-semibold text-white" style="background-color: {{ $consultaPerfil['origem_hex'] }}">
                                    {{ $consultaPerfil['origem_label'] }}
                                </span>
                                <span class="whitespace-nowrap px-2 py-1 rounded text-sm font-semibold text-white" style="background-color: {{ $consultaPerfil['status_hex'] }}">
                                    {{ $consultaPerfil['status_label'] }}
                                </span>
                                <span class="text-sm leading-relaxed text-gray-500">{{ $consultaPerfil['consultado_em']?->format('d/m/Y H:i') ?? '-' }}</span>
                            </div>
                            <p class="mt-2 text-base leading-relaxed font-semibold text-gray-900 break-words">{{ $consultaPerfil['titulo'] }}</p>
                            @if(!empty($consultaPerfil['descricao']))
                                <p class="mt-1 text-sm leading-relaxed text-gray-500">{{ $consultaPerfil['descricao'] }}</p>
                            @endif
                            @if(!empty($consultaPerfil['identificador']))
                                <p class="mt-1 text-sm leading-relaxed font-mono text-gray-500 break-all">{{ $consultaPerfil['identificador'] }}</p>
                            @endif
                        </div>
                        @if(!empty($consultaPerfil['url']))
                            <a href="{{ $consultaPerfil['url'] }}" data-link class="shrink-0 text-sm font-semibold text-gray-700 hover:text-gray-900 hover:underline">
                                Ver resultado
                            </a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        @if($historicoPaginado instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $historicoPaginado->hasPages())
            @php
                $paginaInicial = max(1, $historicoPaginado->currentPage() - 2);
                $paginaFinal = min($historicoPaginado->lastPage(), $historicoPaginado->currentPage() + 2);
            @endphp
            <nav class="flex flex-col gap-3 border-t border-gray-200 bg-gray-50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between" aria-label="Paginação das últimas consultas">
                <p class="text-sm leading-relaxed text-gray-500">
                    Exibindo {{ $historicoPaginado->firstItem() }}–{{ $historicoPaginado->lastItem() }} de {{ $historicoPaginado->total() }}
                </p>
                <div class="flex items-center gap-1">
                    @if($historicoPaginado->onFirstPage())
                        <span class="inline-flex h-10 items-center rounded border border-gray-200 px-3 text-sm font-semibold text-gray-300">Anterior</span>
                    @else
                        <a href="{{ $historicoPaginado->previousPageUrl() }}" data-link class="inline-flex h-10 items-center rounded border border-gray-300 bg-white px-3 text-sm font-semibold text-gray-600 hover:bg-gray-100 hover:text-gray-900">Anterior</a>
                    @endif

                    @foreach($historicoPaginado->getUrlRange($paginaInicial, $paginaFinal) as $pagina => $url)
                        @if($pagina === $historicoPaginado->currentPage())
                            <span aria-current="page" class="inline-flex h-10 min-w-10 items-center justify-center rounded px-2 text-sm font-bold text-white" style="background-color: #1e4679">{{ $pagina }}</span>
                        @else
                            <a href="{{ $url }}" data-link class="inline-flex h-10 min-w-10 items-center justify-center rounded border border-gray-300 bg-white px-2 text-sm font-semibold text-gray-600 hover:bg-gray-100 hover:text-gray-900">{{ $pagina }}</a>
                        @endif
                    @endforeach

                    @if($historicoPaginado->hasMorePages())
                        <a href="{{ $historicoPaginado->nextPageUrl() }}" data-link class="inline-flex h-10 items-center rounded border border-gray-300 bg-white px-3 text-sm font-semibold text-gray-600 hover:bg-gray-100 hover:text-gray-900">Próxima</a>
                    @else
                        <span class="inline-flex h-10 items-center rounded border border-gray-200 px-3 text-sm font-semibold text-gray-300">Próxima</span>
                    @endif
                </div>
            </nav>
        @endif
    @endif
</div>
</x-cockpit.secao>
