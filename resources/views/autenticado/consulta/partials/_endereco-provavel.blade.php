{{-- "Endereço mais provável" (17/12/2026): o que as fontes de contato já trouxeram para o mesmo
     CPF, juntado e ordenado pela data em que o bureau viu a pessoa ali. Monta-se em
     EnderecoMaisProvavel; aqui só se desenha. Cores por variável do tema (claro e escuro). --}}
@php $ep = $enderecoProvavel; @endphp
<div class="rounded border px-3 py-2.5" data-endereco-provavel
     style="border-color: var(--ui-tint-green-border); background-color: var(--ui-tint-green-bg)">
    <p class="text-sm font-semibold" style="color: var(--ui-tint-green-text)">Endereço mais provável</p>
    <p class="mt-1 text-base font-semibold text-gray-900 break-words select-text">{{ $ep['principal']['endereco'] }}</p>
    <p class="mt-0.5 text-sm text-gray-700">
        Visto em {{ $ep['principal']['visto_em'] }}
        · {{ $ep['principal']['bases'] === 1 ? 'aparece em 1 base' : 'aparece em '.$ep['principal']['bases'].' bases' }}
        ({{ implode(' e ', $ep['principal']['fontes']) }})
    </p>

    @if(! empty($ep['tambem_recentes']))
        <div class="mt-2 border-t pt-2" style="border-color: var(--ui-tint-green-border)">
            <p class="text-sm font-medium text-gray-700">Também recente</p>
            <ul class="mt-1 space-y-1">
                @foreach($ep['tambem_recentes'] as $outro)
                    <li class="text-sm text-gray-800 break-words select-text">
                        {{ $outro['endereco'] }}
                        <span class="text-gray-600">· visto em {{ $outro['visto_em'] }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <p class="mt-2 text-sm text-gray-600">
        {{ $ep['total'] === 1 ? '1 endereço encontrado' : $ep['total'].' endereços encontrados' }} nas fontes deste CPF.
        Base privada: confirme por diligência antes de citar.
    </p>
</div>
