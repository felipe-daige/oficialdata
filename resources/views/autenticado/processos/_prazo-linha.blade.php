@php
    /**
     * Uma linha de compromisso da agenda — usada pela lista por semana e pelo bloco "Em curso".
     *
     * Extraída porque os dois lugares mostram exatamente o mesmo item: duplicar a marcação faria
     * o selo de cobertura divergir entre eles, que é a informação que menos pode divergir.
     *
     * @var array<string,mixed> $item
     * @var \Illuminate\Support\Carbon $hoje
     * @var string $alerta
     */
    $passou = $item['data']->lt($hoje);
    $descoberto = ! ($item['monitorado'] ?? true);
    $semDono = ($item['parte'] ?? '') === 'Sem cliente vinculado';

    // Tudo que o filtro de texto varre, num atributo só: o JS compara contra ESTA string em vez
    // de sair lendo nós de texto da linha (que mudariam de forma a cada ajuste de marcação).
    $busca = mb_strtolower(trim(implode(' ', array_filter([
        $item['parte'] ?? null,
        $item['processo'] ?? null,
        $item['acao'] ?? $item['titulo'] ?? null,
        $item['classe'] ?? null,
        $item['detalhe'] ?? null,
    ]))));
@endphp

{{-- Faixa vermelha na borda esquerda: marca a lacuna de cobertura na varredura vertical da lista,
     sem roubar a linha do compromisso. Item monitorado fica com borda transparente da MESMA
     espessura — sem isso o texto dançaria 3px entre uma linha e outra.

     Os `data-*` são o contrato do filtro da tela: tipo, cobertura e data ficam legíveis para o JS
     sem que ele precise interpretar a aparência da linha. --}}
<li class="px-4 py-3 flex items-start gap-3"
    data-pz-item
    data-tipo="{{ $item['tipo'] }}"
    data-monitorado="{{ $descoberto ? '0' : '1' }}"
    data-data="{{ $item['data']->format('Y-m-d') }}"
    data-busca="{{ $busca }}"
    style="border-left: 3px solid {{ $descoberto ? $alerta : 'transparent' }}">
    {{-- Coluna de data: é por ela que se lê a agenda, então tem largura fixa e não disputa
         espaço com o título. --}}
    <div class="w-[52px] shrink-0 text-center">
        <div class="text-[17px] font-bold leading-none {{ $passou ? 'text-gray-400' : 'text-gray-900' }}">
            {{ $item['data']->format('d') }}
        </div>
        <div class="text-[10px] uppercase tracking-wide text-gray-400 mt-0.5">
            {{ $item['data']->locale('pt_BR')->isoFormat('MMM') }}
        </div>
        {{-- O dia da semana importa para prazo: o advogado que lê "sexta" já sabe que o fim de
             semana come dois dias da contagem. --}}
        <div class="text-[10px] uppercase tracking-wide text-gray-300 leading-none">
            {{ $item['data']->locale('pt_BR')->isoFormat('ddd') }}
        </div>
    </div>
    <div class="flex-1 min-w-0">
        <div class="flex items-center gap-1.5 flex-wrap">
            {{-- Cor inline: regra dura do design system. --}}
            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white"
                  style="background-color: {{ $item['cor'] }}">
                {{ $item['tipo'] === 'prazo' ? 'Prazo' : 'Audiência' }}
            </span>
            @if($passou)
                {{-- Prazo que já começou continua correndo: some da agenda só depois de duas
                     semanas. Marcar é diferente de esconder. --}}
                <span class="text-[10px] font-semibold text-gray-400 bg-gray-200 px-2 py-0.5 rounded uppercase tracking-wide">
                    Em curso
                </span>
            @endif
            @if($descoberto)
                {{-- Contorno e não preenchido: o badge cheio já é do tipo (Prazo/Audiência), e
                     dois sólidos lado a lado disputam o mesmo peso. Contorno lê como ressalva,
                     que é o que é. --}}
                <span class="text-[10px] font-bold px-2 py-0.5 rounded uppercase tracking-wide border bg-white"
                      style="color: {{ $alerta }}; border-color: {{ $alerta }}"
                      title="O tribunal não é reconsultado neste processo — movimentação e prazo novos não chegam.">
                    Sem monitoramento
                </span>
            @endif
        </div>
        {{-- DE QUEM é o compromisso vem primeiro: o advogado lê a agenda pensando em cliente, não
             em número. O número fica logo abaixo, em mono, porque é o que ele copia para o
             tribunal. --}}
        {{-- Navy, não preto: é link para o processo, e o design system usa #1e4679 como cor do
             que se aciona. Em preto ele não se distinguia da linha de texto abaixo, e nada dizia
             que o nome do cliente é onde se clica para abrir o caso. --}}
        <a href="{{ route('app.processos.show', $item['processo_id']) }}" data-link
           class="block text-[13px] font-semibold mt-1 hover:underline leading-snug break-words
                  {{ $semDono ? 'text-gray-400 italic font-normal' : '' }}"
           @if(! $semDono) style="color: var(--ui-action)" @endif>
            {{ $item['parte'] ?? 'Sem cliente vinculado' }}
        </a>
        <p class="text-[12px] text-gray-700 mt-0.5 leading-snug">
            {{ $item['acao'] ?? $item['titulo'] }}
        </p>
        {{-- Número em linha própria e `whitespace-nowrap`: no celular ele quebrava no meio
             (`0012718-` / `87.2010...`), e número de processo partido é o que o advogado copia
             errado. O botão de cópia existe pelo mesmo motivo — selecionar 25 dígitos com o dedo
             na tela do celular é onde o erro nasce. --}}
        <p class="flex items-center gap-1.5 mt-0.5">
            <span class="font-mono text-[11px] text-gray-500 leading-snug overflow-x-auto whitespace-nowrap">
                {{ $item['processo'] }}
            </span>
            <button type="button" class="pz-copiar" data-copiar="{{ $item['processo'] }}"
                    aria-label="Copiar número do processo" title="Copiar número">
                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="2.2" aria-hidden="true">
                    <rect x="9" y="9" width="12" height="12" rx="2"/>
                    <path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1"/>
                </svg>
            </button>
        </p>
        <p class="text-[11px] text-gray-500 mt-0.5 leading-snug break-words">
            {{-- A validade do dado entra AQUI, em cinza, e não numa linha âmbar própria: o selo já
                 deu o alerta, e repetir a cor de atenção em toda linha faz o olho parar de vê-la.
                 O que a data acrescenta é o que muda de processo para processo. --}}
            {{ trim(implode(' · ', array_filter([
                $item['detalhe'],
                $item['classe'],
                $descoberto
                    ? 'lido em '.(optional($item['lido_em'] ?? null)->format('d/m/Y') ?? 'data desconhecida')
                    : null,
            ]))) }}
        </p>
    </div>
</li>
