{{-- Trilha de etapas — cartão de progresso + os passos clicáveis.

     Hoje serve `/app/consultas` (3 etapas: catálogo · alvos · revisão e frequência). Nasceu
     compartilhado com a vitrine do monitoramento, que tinha a MESMA anatomia com markup próprio e
     já havia perdido o "Etapa N de 3", o rótulo que muda de cor e o resumo que some quando está
     vazio. A F2 (2026-08-17) fundiu as duas telas; o partial fica porque a trilha é peça, não
     detalhe de uma view.

     Quem PINTA é `public/js/trilha-etapas.js` (também compartilhado, carregado pelo layout), a
     partir do mesmo `prefixo` daqui.

     Parâmetros:
       · `prefixo`  — prefixo de ids e classes. `etapa` na consulta, `mon` no monitoramento. São
                      dois porque cada tela tem seu JS dirigindo a própria trilha, e os prefixos
                      atuais já estão espalhados por ~3.300 linhas de `consulta-fontes.js`.
       · `etapas`   — mapa `numero => rótulo`. O total sai do count.
       · `curtos`   — opcional, `numero => rótulo` alternativo abaixo de `lg` (rótulo longo trunca
                      no celular; "Alvos e dados" virava "Alvos e d…").
       · `ajuda`    — linha de ajuda da etapa 1 (o JS troca nas outras).
       · `aria`     — `aria-label` da lista.
       · `classe`   — classes extras do cartão (margem, quando o container não usa `space-y`). --}}
@php
    $trilhaCurtos = $curtos ?? [];
    $trilhaTotal = count($etapas);
    $trilhaLarguraInicial = number_format(100 / max(1, $trilhaTotal), 3, '.', '');
@endphp
<div id="{{ $prefixo }}-progresso" class="rounded border border-gray-300 bg-white px-3 py-2 {{ $classe ?? '' }}">
    <div class="flex items-center justify-between gap-3">
        <p id="{{ $prefixo }}-progresso-titulo" class="min-w-0 truncate text-[12px] font-semibold text-gray-900">{{ $etapas[1] ?? '' }}</p>
        <p class="flex-shrink-0 text-[10px] font-medium text-gray-500">
            Etapa <strong id="{{ $prefixo }}-progresso-atual" class="text-gray-900">1</strong> de {{ $trilhaTotal }}
        </p>
    </div>
    {{-- Trilho e preenchimento com hex inline: `bg-*` do Tailwind v4 compila oklch. --}}
    <div class="mt-1.5 h-1 w-full overflow-hidden rounded-full" style="background-color:var(--ui-surface-strong)"
         role="progressbar" aria-valuemin="1" aria-valuemax="{{ $trilhaTotal }}" aria-valuenow="1" id="{{ $prefixo }}-progresso-trilho">
        <div id="{{ $prefixo }}-progresso-barra" class="h-full rounded-full transition-all duration-300"
             style="background-color:var(--ui-action);width:{{ $trilhaLarguraInicial }}%"></div>
    </div>
    {{-- A ajuda continua disponível para leitor de tela; visualmente os três passos já explicam
         a ação e repetir a frase custava uma linha inteira no cartão. --}}
    <p id="{{ $prefixo }}-progresso-ajuda" class="sr-only">{{ $ajuda ?? '' }}</p>

    {{-- Os passos, logo abaixo da barra que mede o avanço deles. Em linha nos dois tamanhos: são
         três, e empilhados no celular custariam mais altura do que a faixa horizontal que este
         desenho substituiu. --}}
    <ol id="{{ $prefixo }}-trilha" class="mt-2 flex gap-1.5 border-t border-gray-200 pt-2" aria-label="{{ $aria ?? 'Etapas' }}">
        @foreach($etapas as $numero => $rotulo)
            <li class="min-w-0 flex-1">
                {{-- Passo é BOTÃO (não link): navegar para trás não recarrega nada. Cor do estado
                     (atual/concluído/futuro) é pintada inline pelo JS — regra do design system,
                     `bg-*` do Tailwind compila oklch e some em browser antigo. --}}
                <button type="button" class="{{ $prefixo }}-passo flex w-full min-w-0 items-center gap-1.5 rounded border border-gray-300 bg-white px-2 py-1.5 text-left transition lg:py-1.5" data-ir-etapa="{{ $numero }}">
                    <span class="{{ $prefixo }}-passo-numero flex h-4 w-4 flex-shrink-0 items-center justify-center rounded-full text-[9px] font-bold lg:h-5 lg:w-5 lg:text-[10px]" style="background-color:var(--ui-surface-strong);color:var(--ui-text-muted)">{{ $numero }}</span>
                    <span class="flex min-w-0 flex-1 items-baseline gap-1.5">
                        <span class="{{ $prefixo }}-passo-rotulo min-w-0 truncate text-[10px] font-semibold text-gray-500 lg:text-[11px]">
                            @if(isset($trilhaCurtos[$numero]))
                                <span class="lg:hidden">{{ $trilhaCurtos[$numero] }}</span><span class="hidden lg:inline">{{ $rotulo }}</span>
                            @else
                                {{ $rotulo }}
                            @endif
                        </span>
                        <span class="{{ $prefixo }}-passo-resumo hidden min-w-0 truncate text-[9px] text-gray-400 lg:inline">—</span>
                    </span>
                </button>
            </li>
        @endforeach
    </ol>
</div>
