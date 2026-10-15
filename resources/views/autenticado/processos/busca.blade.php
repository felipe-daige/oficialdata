@php
    /**
     * Tela de resultado da BUSCA em tribunais — com o processamento rodando em cima dela.
     *
     * Toda consulta paga do produto termina numa tela reservada. A busca por CPF/CNPJ era a
     * exceção: aterrissava no acervo, onde a espera virava uma faixa espremida entre a oferta de
     * monitoramento e uma lista que já tinha 1219 linhas antes de o usuário clicar em nada.
     *
     * Progresso por fonte e relação parcial na mesma página. O poll atualiza só o fragmento
     * versionado da relação; seleção e ações continuam sob o controlador desta tela.
     *
     * Spec: docs/produtos/monitoramento-processos/espera-fora-do-modal.md §F10
     */
    $alvoSelecionado = $alvoSelecionado ?? null;
    $processos = $processos ?? collect();
    $ultimas = $ultimas ?? collect();
    $fontesDoLote = $fontesDoLote ?? [];
    $paginacao = $paginacao ?? ['total' => 0, 'page' => 1, 'per_page' => 25, 'total_pages' => 1];
    $concluido = $concluido ?? false;
    $jaNoAcervo = $jaNoAcervo ?? 0;
    $erroLote = $erroLote ?? false;
    $precoVarredura = $precoVarredura ?? \App\Models\Processo::PRECO_VARREDURA;
    $totaisTopo = $totaisTopo ?? ['monitorados' => 0];
    // Query que sobrevive à paginação: sem `alvo` e `tab` o poll perde o tribunal da vez, e sem
    // `lote` a segunda página vira uma tela de busca sem busca.
    $queryBusca = array_filter([
        'alvo' => $alvoSelecionado['chave'] ?? '',
        'tab' => $tabBusca ?? '',
    ]);
@endphp

<div class="min-h-screen bg-gray-100">
<div id="processos-page" class="processos-resultado w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8" data-filtro="">

    <header>
        <h1>{{ $concluido ? 'Resultados da busca' : 'Buscando seus processos' }}</h1>
        <p>{{ $alvoSelecionado['nome'] ?? 'Busca em fontes judiciais' }}
            @if($alvoSelecionado) · {{ \App\Support\Documento::formatar($alvoSelecionado['documento']) }} @endif
        </p>
        <a href="{{ route('app.processos.index') }}" data-link>← Voltar para Processos</a>
        <a href="{{ route('app.consulta.lote.show', $lote->id) }}" data-link>Comprovante e opções da consulta</a>
    </header>
    <nav class="processos-trilha" aria-label="Etapas da busca">
        <span><b aria-hidden="true">✓</b> Busca</span><span><b aria-hidden="true">✓</b> Revisão</span><span aria-current="step"><b>3</b> Resultados</span>
    </nav>
    @include('autenticado.processos._progresso-busca')
    <section id="processos-resultados" class="processos-parciais" aria-labelledby="processos-lista-titulo">
        <h2 id="processos-lista-titulo">{{ $concluido ? 'Processos encontrados' : 'Resultados disponíveis' }}</h2>
        <div id="processos-resultados-corpo">
            @include('autenticado.processos._resultados-busca')
        </div>
    </section>

</div>

{{-- A barra nasce oculta e acompanha a seleção dos resultados, inclusive durante a busca. --}}
    <div id="barra-lote" class="hidden fixed inset-x-0 bottom-0 z-40 border-t border-gray-300 bg-white px-4 py-3"
         style="box-shadow: 0 -4px 12px rgba(0,0,0,0.08)"
         data-preco-varredura="{{ $precoVarredura }}"
         data-varreduras-mes="{{ \App\Services\Monitoramento\PrecoMonitoramento::DIAS_DO_MES }}"
         data-monitorados="{{ $totaisTopo['monitorados'] }}"
         data-alvo-tipo="{{ $alvoSelecionado['tipo'] ?? '' }}"
         data-alvo-id="{{ $alvoSelecionado['id'] ?? '' }}">
        <div class="max-w-7xl mx-auto flex items-center justify-between gap-3 flex-wrap">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-gray-900" id="barra-lote-resumo"></p>
                <p class="text-sm text-gray-500 mt-0.5" id="barra-lote-detalhe"></p>
            </div>

            <div class="flex items-center gap-2">
                <select id="barra-lote-periodo"
                        class="text-sm border border-gray-300 rounded py-2 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    <option value="">Automático</option>
                    @foreach(\App\Models\Processo::PERIODOS as $dias => $opt)
                        <option value="{{ $dias }}">{{ $opt['label'] }}{{ $opt['recomendado'] ? ' (recomendado)' : '' }}</option>
                    @endforeach
                </select>
                <button type="button" id="barra-lote-limpar"
                        class="filtro-acao bg-white border border-gray-300 text-gray-600 hover:bg-gray-50 rounded text-sm font-medium px-4 py-2">
                    Limpar
                </button>
                <button type="button" id="barra-lote-confirmar"
                        class="filtro-acao text-white hover:opacity-90 rounded text-sm font-medium px-4 py-2 disabled:opacity-40 disabled:cursor-not-allowed"
                        style="background-color: var(--ui-action)">
                    Monitorar selecionados
                </button>
            </div>
        </div>
    </div>
@include('autenticado.processos._modais')
@include('autenticado.processos._modal-parar-monitoramento')
@include('autenticado.processos._modal-confirmar-monitoramento')
@include('autenticado.consulta.partials._expansao-paginas')
</div>

{{-- A reinicialização em navegação SPA vem do mapa `_spaScriptInitializers` em resources/js/spa.js
     (`/js/processos.js` → `initProcessosPage`), não de script inline. --}}
<script src="{{ asset('js/processos.js') }}?v={{ filemtime(public_path('js/processos.js')) }}"></script>
