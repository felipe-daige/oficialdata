{{-- Rodapé do modal de reconsulta: o custo fica COLADO no botão que cobra. O `submit` alcança o
     formulário do corpo por `form=` (são divs irmãs no esqueleto do x-modal-painel).
     Espera: $lote, $retryPendentes, $saldoReais. --}}
@php
    $valorRetryReais = (float) ($retryPendentes['valor_total_reais'] ?? 0);
    $saldoAposReais = (float) $saldoReais - $valorRetryReais;
@endphp
@if(empty($retryPendentes['elegiveis']))
    {{-- Nada a comprar (a pendurada entregou entre o carregamento e o clique): o modal só informa. --}}
    <x-acoes-modal fechar="modalPainel('modal-retry-{{ $lote->id }}', false)"
                   rotulo-cancelar="Fechar" class="justify-end" />
@else
    {{-- Blocos de preço no padrão do "Cotar monitoramento" (`.mdc-preco`): rótulo pequeno, valor
         grande. O saldo depois fica em vermelho quando não cobre. --}}
    <style>
        .retry-precos { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; margin-bottom: 12px; }
        .retry-preco { border: 1px solid var(--ui-border-soft, #e5e7eb); border-radius: 10px; padding: 8px 10px; background: var(--ui-surface, #fff); min-width: 0; }
        .retry-preco dt { font-size: 12px; font-weight: 600; color: var(--ui-text-muted, #6b7280); }
        .retry-preco dd { margin-top: 2px; font-size: 15px; font-weight: 700; color: var(--ui-text, #111827); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        @media (min-width: 640px) { .retry-preco { padding: 10px 12px; } .retry-preco dd { font-size: 18px; } }
    </style>
    <dl class="retry-precos">
        <div class="retry-preco">
            <dt>Custo</dt>
            <dd>{{ \App\Support\Dinheiro::brl($valorRetryReais) }}</dd>
        </div>
        <div class="retry-preco">
            <dt>Saldo atual</dt>
            <dd style="font-weight: 500">{{ \App\Support\Dinheiro::brl($saldoReais) }}</dd>
        </div>
        <div class="retry-preco">
            <dt>Saldo depois</dt>
            <dd style="color: {{ $saldoAposReais < 0 ? 'var(--ui-tint-red-text)' : 'var(--ui-tint-green-text)' }}">{{ \App\Support\Dinheiro::brl($saldoAposReais) }}</dd>
        </div>
    </dl>
    <x-acoes-modal fechar="modalPainel('modal-retry-{{ $lote->id }}', false)">
        <x-botao-modal tipo="submit" form="form-retry-{{ $lote->id }}"
                       style="background-color: #047857">Confirmar reconsulta</x-botao-modal>
    </x-acoes-modal>
@endif
