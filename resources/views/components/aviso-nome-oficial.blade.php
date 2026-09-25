{{-- Aviso de nome trocado pelo oficial da Receita (App\Services\Consultas\NomeOficialNaFicha).
     Só aparece quando o nome digitado era MUITO diferente do oficial — no CPF, isso costuma ser
     documento digitado errado. Some quando o usuário salva a ficha. --}}
@props(['ficha', 'pf' => false])

@php
    $troca = (array) data_get($ficha, 'origem_ref.nome_substituido', []);
@endphp

@if(! empty($troca['informado']) && ! empty($troca['oficial']))
    <div class="mb-4 rounded border border-gray-300 border-l-4 p-4 text-sm text-gray-700" style="border-left-color: #b45309" data-aviso-nome-oficial>
        @if($pf)
            <p>
                O nome desta ficha foi trocado pelo da Receita Federal: <strong>{{ $troca['oficial'] }}</strong>.
                Antes estava <strong>{{ $troca['informado'] }}</strong>.
            </p>
            <p class="mt-1 text-gray-500">
                Se não for a mesma pessoa, confira o CPF. As próximas consultas usam o nome da Receita.
            </p>
        @else
            <p>
                A razão social foi atualizada pela da Receita Federal: <strong>{{ $troca['oficial'] }}</strong>.
                Antes estava <strong>{{ $troca['informado'] }}</strong>.
            </p>
            <p class="mt-1 text-gray-500">As próximas consultas usam a razão social da Receita.</p>
        @endif
    </div>
@endif
