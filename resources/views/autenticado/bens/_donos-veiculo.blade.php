{{-- Quem a base de veículos aponta como dono/possuidor da placa, e se ele já é gente sua.

     🔴 **Só aparece quando o dono NÃO é o alvo desta ficha.** Quando é, o vínculo da linha
     ("Proprietário") já disse tudo, e repetir o nome do próprio alvo ao lado dele é ruído.

     🔴 **O selo verde é do CRUZAMENTO, não do vínculo.** Quem afirma a propriedade é o cadastro
     de veículos; o cadastro do usuário só responde QUEM é aquele documento. Por isso a frase é
     "seu participante" e não "é dele" — o carro do alvo estar hoje no nome de outro cliente da
     mesma carteira é indício de desenho, não prova de fraude, e a tela não pode dizer mais que a
     origem. Spec: docs/superpowers/specs/2026-09-04-placa-cruzamento-e-associacao-design.md §2.1.

     Espera: `$donos` — uma entrada de `DonosDeVeiculo::paraBens()`. --}}
@php($visiveis = array_values(array_filter($donos, fn ($d) => ! $d['eh_o_alvo'])))
@if($visiveis !== [])
    <div class="mt-1 flex flex-col gap-0.5">
        @foreach($visiveis as $dono)
            <p class="text-[11px] text-gray-600 leading-snug">
                {{ $dono['papel_rotulo'] }} hoje:
                <span class="font-semibold text-gray-800">{{ $dono['nome'] ?? $dono['documento_formatado'] }}</span>
                <span class="text-gray-500">{{ $dono['documento_formatado'] }}</span>
                @if($dono['alvo'])
                    {{-- Hex por variável de tema, nunca classe Tailwind de cor em background de
                         badge: a v4 compila para oklch() e não renderiza em todo browser. --}}
                    <a href="{{ $dono['alvo']['url'] }}"
                       class="ml-1 px-1.5 py-0.5 rounded text-[10px] font-semibold no-underline whitespace-nowrap"
                       style="background-color: var(--ui-tint-green-bg); border: 1px solid var(--ui-tint-green-border); color: var(--ui-tint-green-text)"
                       title="Este documento também está no seu cadastro. Abrir o acervo dele.">
                        {{ $dono['alvo']['empresa_propria']
                            ? 'sua empresa'
                            : ($dono['alvo']['tipo'] === 'cliente' ? 'seu cliente' : 'seu participante') }}
                    </a>
                @endif
            </p>
        @endforeach
    </div>
@endif
