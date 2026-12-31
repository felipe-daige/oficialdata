{{-- Corpo do modal "Reconsultar fontes com falha". Chega por fetch quando o modal abre
     (`ConsultaController::retryPendentes?html=1`): a lista e o preço saem do estado da HORA do
     clique, não do carregamento da página — uma fonte pendurada pode ter entregado nesse meio.
     Espera: $lote, $retryPendentes (já com `valor_total_reais` e `alvos.*.valor_reais`). --}}
<style>
    .retry-corpo { padding: 16px; }
    .retry-corpo .retry-h { font-size: 12px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--ui-text-muted, #6b7280); }
    @media (min-width: 640px) { .retry-corpo { padding: 20px 24px; } }
</style>
@php
    $retryPorFonte = (bool) ($retryPendentes['por_fonte'] ?? false);
    $retryDescontoPct = $retryPendentes['desconto_pct_efetivo'] ?? 50;
    $alvosRetry = $retryPendentes['alvos'] ?? [];
    $inelegiveisRetry = $retryPendentes['inelegiveis'] ?? [];
    $docFmt = fn ($doc) => \App\Support\Documento::formatar($doc) ?: $doc;
@endphp
<form id="form-retry-{{ $lote->id }}" class="retry-corpo space-y-4">
    {{-- "preço atual da fonte", não "o que você pagou": o unitário é recalculado no clique
         (preço/kit vigentes), então prometer o valor histórico seria falso se o admin mexer na tabela. --}}
    <div class="flex items-start gap-2.5 px-3 py-2.5 text-sm leading-relaxed border"
         style="border-radius: 10px; border-color: var(--ui-tint-green-border); background-color: var(--ui-tint-green-bg, #ecfdf5); color: var(--ui-tint-green-text, #065f46)">
        <svg class="w-4 h-4 mt-0.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h5M20 20v-5h-5M5.1 15A7 7 0 0 0 18 17.9M18.9 9A7 7 0 0 0 6 6.1"/>
        </svg>
        @if($retryPorFonte)
            <p>Só as fontes que falharam, com <strong>{{ $retryDescontoPct }}% de desconto</strong>. O que já veio não é cobrado.</p>
        @else
            <p>Só as fontes que falharam, no plano <strong>{{ $lote->plano?->nome ?? 'da consulta' }}</strong> com <strong>{{ $retryDescontoPct }}% de desconto</strong>.</p>
        @endif
    </div>

    @if(!empty($alvosRetry))
        <section class="space-y-2">
            <h3 class="retry-h">Vai reconsultar</h3>
            @foreach($alvosRetry as $a)
                <div class="border border-gray-300 bg-white overflow-hidden" style="border-radius: 10px">
                    {{-- Cabeçalho do alvo: nome em cima, documento embaixo. Sem razão social (CPF sem
                         cadastro) o documento sobe para o lugar do nome — nada de "()" vazio. --}}
                    <div class="min-h-12 flex items-start justify-between gap-3 px-4 py-3 bg-gray-50 border-b border-gray-200">
                        <div class="min-w-0">
                            @if(filled($a['razao'] ?? null))
                                <p class="text-sm font-semibold text-gray-900 leading-snug break-words">{{ $a['razao'] }}</p>
                                <p class="mt-1 text-xs text-gray-500">{{ $docFmt($a['cnpj']) }}</p>
                            @else
                                <p class="text-sm font-semibold text-gray-900 leading-snug">{{ $docFmt($a['cnpj']) }}</p>
                            @endif
                        </div>
                        <span class="pt-0.5 text-sm font-semibold whitespace-nowrap text-gray-900">{{ \App\Support\Dinheiro::brl($a['valor_reais']) }}</span>
                    </div>
                    {{-- Preço por fonte: no lote à la carte o total do alvo é uma soma, e sem o
                         detalhe o usuário não confere de onde veio. --}}
                    <ul class="divide-y divide-gray-100">
                        @if($retryPorFonte && !empty($a['fontes_detalhe']))
                            @foreach($a['fontes_detalhe'] as $fd)
                                <li class="flex items-center justify-between gap-3 px-4 py-2.5 text-sm">
                                    <span class="text-gray-700 min-w-0">{{ $fd['titulo'] }}</span>
                                    @if((float) $fd['preco_creditos'] <= 0)
                                        <span class="w-24 shrink-0 text-center"><span class="inline-flex px-1.5 py-0.5 rounded text-xs font-semibold text-white" style="background-color: #047857">Sem custo</span></span>
                                    @else
                                        <span class="w-24 shrink-0 text-center text-gray-600 whitespace-nowrap">{{ \App\Support\Dinheiro::brl($fd['preco_creditos']) }}</span>
                                    @endif
                                </li>
                            @endforeach
                        @else
                            @foreach($a['fontes'] as $f)
                                <li class="px-4 py-2.5 text-sm text-gray-700">{{ $f }}</li>
                            @endforeach
                        @endif
                    </ul>
                </div>
            @endforeach
        </section>
    @endif

    @if(!empty($inelegiveisRetry))
        <section class="space-y-2">
            <h3 class="retry-h">Fora desta reconsulta</h3>
            <ul class="border border-gray-300 bg-white divide-y divide-gray-200 overflow-hidden" style="border-radius: 10px">
                @foreach($inelegiveisRetry as $i)
                    @php
                        $motivo = $i['motivo'] ?? null;
                        [$selo, $corSelo, $explica] = match ($motivo) {
                            // Pendurada ≠ "tente mais tarde": o valor já está retido e o reteste
                            // automático está rodando. Cobrar de novo seria pagar 2× pelo mesmo dado.
                            'pendurada' => ['Retestando sozinho', '#b45309', 'Sem custo. O valor fica retido até a origem entregar.'],
                            // Repetir GASTARIA na origem (emolumento de cartório). O texto vem da
                            // própria fonte: diz que o dinheiro voltou e que não ficou pedido pela metade.
                            'nao_idempotente' => ['Não repetimos sozinho', '#b45309', $i['motivo_detalhe'] ?? null],
                            // "Tente mais tarde" é falso nestes dois: esperar nunca resolve.
                            'sem_entrada' => ['Não adianta repetir', '#6b7280', 'Precisa de dados extras. Refaça pela tela de consulta.'],
                            'reconsulta_inutil' => ['Não adianta repetir', '#6b7280', 'A origem devolveria o mesmo resultado.'],
                            default => ['Tente mais tarde', '#6b7280', null],
                        };
                    @endphp
                    <li class="px-4 py-3 text-sm flex flex-col sm:flex-row sm:items-start gap-1.5 sm:gap-3">
                        <span class="shrink-0 sm:w-36 sm:text-center"><span class="inline-flex px-1.5 py-0.5 rounded text-xs font-semibold text-white whitespace-nowrap" style="background-color: {{ $corSelo }}">{{ $selo }}</span></span>
                        <div class="min-w-0 space-y-0.5">
                            <p class="font-semibold text-gray-900 leading-snug">{{ $i['titulo'] }}</p>
                            <p class="text-xs text-gray-500">{{ $docFmt($i['cnpj']) }}@if($explica) · {{ $explica }}@endif</p>
                            {{-- "Não repetimos SOZINHO" nunca quis dizer "você não pode repetir". Repetir é
                                 COMPRA NOVA (preço cheio), por isso sai da reconsulta e vai para "Consultar
                                 novamente" — o modal da página quando existe, senão a tela de nova consulta. --}}
                            @if($motivo === 'nao_idempotente')
                                <a href="{{ $reconsultaUrl ?? route('app.consulta.nova') }}" data-link
                                   onclick="var m = document.getElementById('modal-reconsulta-{{ $lote->id }}'); if (m) { event.preventDefault(); event.stopPropagation(); modalPainel('modal-retry-{{ $lote->id }}', false); modalPainel('modal-reconsulta-{{ $lote->id }}', true); }"
                                   class="inline-block text-xs underline font-semibold" style="color: var(--ui-tint-amber-text)">Consultar novamente</a>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</form>
