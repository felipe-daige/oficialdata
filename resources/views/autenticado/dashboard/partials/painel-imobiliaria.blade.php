{{-- Painel da visão IMOBILIÁRIA. Dados: App\Services\Dashboard\PainelImobiliariaService.

     Responde "o imóvel e as partes estão limpos para fechar?". Server-side puro, como o painel do
     advogado — sem Apex, sem pivot. --}}

<div id="dashboard-imobiliaria">
    @include('autenticado.dashboard.partials.atalhos')

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 sm:gap-6 mb-4 sm:mb-6">
        <div class="lg:col-span-2 bg-white rounded border border-gray-300 overflow-hidden flex flex-col">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Matrículas pedidas</span>
                <a href="/app/consultas" data-link class="text-[10px] font-semibold text-gray-500 hover:text-gray-900">Pedir outra</a>
            </div>
            <div class="divide-y divide-gray-100">
                @forelse($painel['pedidos'] as $pedido)
                    {{-- A linha abre o RESULTADO da consulta que pediu o documento: é lá que está o PDF
                         da matrícula. Pedido sem lote (bloqueio registrado por sonda administrativa)
                         vira <div>: link que não leva a lugar nenhum é pior que linha estática. --}}
                    @php($temLink = ! empty($pedido['url']))
                    <{{ $temLink ? 'a' : 'div' }}
                        @if($temLink) href="{{ $pedido['url'] }}" data-link title="Abrir o resultado da consulta" @endif
                        class="group flex items-start gap-3 px-4 py-3 {{ $temLink ? 'hover:bg-gray-50/50 transition-colors' : '' }}">
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm text-gray-800 truncate {{ $temLink ? 'group-hover:text-gray-900' : '' }}">
                                Matrícula {{ $pedido['matricula'] ?: '—' }}{{ $pedido['cartorio'] ? ' · '.$pedido['cartorio'] : '' }}
                            </span>
                            <span class="block text-[11px] text-gray-500 truncate">
                                {{ $pedido['documento'] }}{{ $pedido['local'] ? ' · '.$pedido['local'] : '' }}{{ $pedido['data'] ? ' · '.$pedido['data'] : '' }}
                            </span>
                        </span>
                        @if($pedido['vigente'])
                            {{-- Pedido recusado por duplicidade: o portal não cobrou emolumento porque o
                                 documento JÁ está vigente na conta. É informação de economia, não erro —
                                 esconder faria o usuário pagar de novo pelo que já tem. --}}
                            <span class="flex-shrink-0 text-[10px] font-semibold px-1.5 py-0.5 rounded" title="Documento já vigente na conta — o pedido não gastou emolumento novo" style="background-color:var(--ui-tint-green-bg);color:var(--ui-tint-green-text);">Já vigente</span>
                        @elseif($pedido['inteiro_teor'])
                            <span class="flex-shrink-0 text-[10px] font-semibold px-1.5 py-0.5 rounded" style="background-color:var(--ui-tint-purple-bg);color:var(--ui-tint-purple-text);">Certidão</span>
                        @endif
                        @if($temLink)
                            <svg class="flex-shrink-0 w-3.5 h-3.5 mt-0.5 text-gray-300 group-hover:text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                            </svg>
                        @endif
                    </{{ $temLink ? 'a' : 'div' }}>
                @empty
                    <div class="px-4 py-12 text-center">
                        <p class="text-sm font-semibold text-gray-700">Nenhuma matrícula pedida ainda</p>
                        <p class="text-xs text-gray-500 mt-1">A visualização e a certidão de inteiro teor saem do RI Digital (ONR), com emolumento do cartório embutido no preço.</p>
                        <a href="/app/consultas" data-link class="mt-4 inline-flex items-center justify-center min-h-[40px] px-4 py-2 border border-gray-300 rounded text-xs font-semibold text-gray-700 hover:bg-gray-50">Pedir uma matrícula</a>
                    </div>
                @endforelse
            </div>
        </div>

        <div class="bg-white rounded border border-gray-300 overflow-hidden flex flex-col">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Precisa de atenção</span>
            </div>
            <div class="flex-1 flex flex-col">
                @include('autenticado.dashboard.partials.triagem', [
                    'triagem' => $painel['triagem'],
                    'vazioTitulo' => 'Nada travando',
                    'vazioTexto' => 'Certidões em dia e nenhum vínculo pendente',
                ])
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 sm:gap-6 mb-4 sm:mb-6">
        <div class="lg:col-span-2 bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Imóveis localizados nas partes</span>
                <a href="/app/bens" data-link class="text-[10px] font-semibold text-gray-500 hover:text-gray-900">Busca de bens</a>
            </div>
            <div class="divide-y divide-gray-100">
                @forelse($painel['imoveis'] as $bem)
                    <a href="{{ $bem['url'] }}" data-link class="group flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50/50 transition-colors">
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm text-gray-800 truncate group-hover:text-gray-900">
                                {{ $bem['tipo'] }}{{ $bem['identificador'] ? ' · '.$bem['identificador'] : '' }}
                            </span>
                            <span class="block text-[11px] text-gray-500 truncate">
                                {{ $bem['descricao'] ?: 'Sem descrição na fonte' }}{{ $bem['local'] ? ' · '.$bem['local'] : '' }}
                            </span>
                        </span>
                        {{-- 🔴 O vínculo vai SEMPRE na linha: a existência do registro não afirma
                             propriedade (docs/produtos/busca-de-bens/README.md §1). Omitir viraria "achamos um
                             imóvel do vendedor" quando o dado pode ser de ex-proprietário. --}}
                        <span class="flex-shrink-0 text-[10px] font-semibold text-gray-600 px-1.5 py-0.5 rounded" style="background-color:var(--ui-canvas);">{{ $bem['vinculo'] }}</span>
                    </a>
                @empty
                    <div class="px-4 py-12 text-center">
                        <p class="text-sm font-semibold text-gray-700">Nenhum imóvel localizado</p>
                        <p class="text-xs text-gray-500 mt-1">A busca de bens procura patrimônio em base oficial no nome de um CPF ou CNPJ.</p>
                        <a href="/app/bens" data-link class="mt-4 inline-flex items-center justify-center min-h-[40px] px-4 py-2 border border-gray-300 rounded text-xs font-semibold text-gray-700 hover:bg-gray-50">Buscar bens de uma parte</a>
                    </div>
                @endforelse
            </div>
        </div>

        @include('autenticado.dashboard.partials.atividade')
    </div>
</div>
