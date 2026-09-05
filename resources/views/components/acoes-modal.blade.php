@props([
    // Expressão JS do "cancelar". Sem ela o botão de saída não aparece — modal informativo tem só
    // o X da faixa e o slot principal.
    'fechar' => null,
    'fecharId' => null,
    'rotuloCancelar' => 'Cancelar',
])

{{-- Fileira canônica do rodapé: saída à esquerda (encolhe), ação à direita (ocupa o resto).
     Ordem invertida em relação ao desktop clássico de propósito — no celular a ação principal fica
     onde o polegar já está, e a saída é o alvo que NÃO se quer acertar sem querer. --}}
<div {{ $attributes->merge(['class' => 'flex items-center gap-2']) }}>
    {{-- ⚠️ A escolha entre `id` e `onclick` sai daqui como ARRAY (`:attributes`): diretiva Blade
         (`@if`) dentro da lista de atributos de um `<x-...>` não compila — o compilador de tags
         casa o atributo por regex e o `@endif` sobra solto no arquivo gerado. --}}
    @if($fechar || $fecharId)
        <x-botao-modal variante="saida"
            :attributes="new Illuminate\View\ComponentAttributeBag($fecharId ? ['id' => $fecharId] : ['onclick' => $fechar])">
            {{ $rotuloCancelar }}
        </x-botao-modal>
    @endif
    {{ $slot }}
</div>
