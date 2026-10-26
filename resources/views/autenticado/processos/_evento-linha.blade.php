@php
    /**
     * Um evento da linha do tempo do processo. Alimentado por LinhaDoTempoProcesso::montar().
     *
     * Três colunas: data (mono, só ≥sm), trilha com o marcador, e o card do evento. A data em
     * coluna própria é o que dá varredura vertical — com a data dentro do card, o olho tinha que
     * entrar em cada bloco para saber quando foi.
     *
     * Cor do marcador e do badge vem inline por regra dura do design system — Tailwind v4 compila
     * cor para `oklch()` e badge não renderiza em todos os browsers.
     */
    $cor = $ev['cor'] ?? '#4338ca';
    $texto = $ev['texto'] ?? null;
    $titulo = $ev['titulo'] ?? '—';
    // Teor completo só quando acrescenta algo ao título — em ato curto ("Conclusos para Sentença")
    // o texto É o título, e repetir criaria um "ler mais" que não abre nada.
    $temTeor = $texto !== null && trim($texto) !== '' && trim($texto) !== trim($titulo);
    $nova = ($ev['nova'] ?? false) === true;
    $novaPorAssinatura = ($ev['nova_por_assinatura'] ?? false) === true;
    // Marco de destaque (hoje só o "começamos a acompanhar"): é a fronteira entre o histórico que
    // herdamos da fonte e o que passamos a garantir, então ganha marcador maior com halo e card
    // tingido. Tudo por estilo inline — sem classe Tailwind nova, que exigiria rebuild do CSS.
    $destaque = ($ev['destaque'] ?? false) === true;
    // A TRAVA é o único card da trilha que não relata um fato do processo: relata que daqui para
    // cima não se sabe. Por isso é o único que carrega ação — e a ação é o que a remove.
    //
    // O card TRAVADO (novidade que existe mas não foi comprada) compartilha o tratamento inteiro:
    // mesma moldura vermelha, mesmo botão de assinatura, e o mesmo `data-trava` que o faz
    // sobreviver aos chips do filtro. Sobreviver importa mais nele do que na trava: filtrar
    // "Prazos e decisões" num processo cujo prazo está escondido devolveria uma lista vazia, e o
    // advogado concluiria que não há prazo — o erro mais caro que esta tela pode causar.
    $travado = ($ev['travado'] ?? false) === true;
    $trava = ($ev['trava'] ?? false) === true || $travado;
@endphp

{{-- `excedente`: evento além dos primeiros da trilha — nasce escondido e o "Mostrar mais" da ficha
     revela (show.blade.php). A trava nunca é excedente. --}}
<li @class(['relative flex gap-2 sm:gap-3', 'hidden' => ! empty($excedente)]) data-evento data-grupo="{{ $ev['grupo'] }}"
    @if($trava) data-trava @endif @if(! empty($excedente)) data-excedente @endif>
    {{-- Coluna de data. Dia/mês em cima do ano: a maioria dos eventos de um processo cai no mesmo
         ano, e repetir "2026" em negrito 20 vezes rouba a atenção do que muda. --}}
    <div class="hidden sm:flex flex-col items-end w-[64px] shrink-0 pt-2.5 leading-none">
        <span class="text-sm font-mono font-bold text-gray-700">{{ $ev['data']->format('d/m') }}</span>
        <span class="text-sm font-mono text-gray-500 mt-0.5">{{ $ev['data']->format('Y') }}</span>
    </div>

    {{-- Trilha: o segmento vive em CADA evento, então a linha se forma sozinha ao empilhar e
         desaparece junto com o item quando o filtro o esconde. Rail absoluto no container tinha o
         defeito oposto — sobrava traço pendurado sob a lista filtrada. --}}
    <div class="relative flex justify-center shrink-0 w-4">
        <span class="absolute inset-y-0 w-px bg-gray-200"></span>
        {{-- O anel usa a cor do FUNDO da trilha (`--ui-surface`) para recortar a linha atrás do
             ponto; no marco de destaque vem um segundo anel tingido por fora, que é o que faz o olho
             parar ali sem precisar de ícone. --}}
        <span class="relative mt-[13px] w-[13px] h-[13px] rounded-full shrink-0"
              style="background-color: {{ $cor }};
                     @if($destaque) width:15px;height:15px;margin-top:12px;box-shadow: 0 0 0 3px var(--ui-surface), 0 0 0 6px rgba(4,120,87,.28);
                     @elseif($trava) width:15px;height:15px;margin-top:12px;box-shadow: 0 0 0 3px var(--ui-surface), 0 0 0 6px rgba(185,28,28,.28);
                     @else box-shadow: 0 0 0 4px var(--ui-surface);
                     @endif"></span>
    </div>

    <div class="flex-1 min-w-0 pb-1">
        {{-- Linha leve (redesenho de 2026-10-25): 45 cartões "Andamento" seguidos eram ruído. O
             cartão tingido, com borda inteira, fica só para o que pede atenção — novo, marco do
             acompanhamento e trava. --}}
        <div @class(['pf-evento', 'pf-evento--simples' => ! ($nova || $destaque || $trava)])
             @if($trava) style="border-color: var(--ui-tint-red-border); background-color: var(--ui-tint-red-bg)"
             @elseif($nova) style="border-color: var(--ui-tint-amber-border); background-color: var(--ui-tint-amber-bg)"
             @elseif($destaque) style="border-color: var(--ui-tint-green-border); background-color: var(--ui-tint-green-bg)"
             @endif>

            <div class="flex items-center gap-2 flex-wrap mb-1">
                {{-- No mobile a coluna de data some, então a data volta para dentro do card. --}}
                <span class="sm:hidden text-sm font-mono font-bold text-gray-700">
                    {{ $ev['data']->format('d/m/Y') }}
                </span>

                {{-- O tipo vira rótulo discreto: a cor já está no ponto da trilha. A trava mantém a
                     tarja cheia, porque ela não é um tipo de ato — é a fronteira do que se sabe. --}}
                @if($trava)
                    <span class="px-2 py-0.5 rounded text-sm font-semibold text-white"
                          style="background-color: {{ $cor }}">{{ $ev['badge'] ?? '' }}</span>
                @else
                    <span class="text-sm font-semibold" style="color: var(--ui-text-soft)">{{ $ev['badge'] ?? '' }}</span>
                @endif

                @if($nova)
                    {{-- A marca some quando o usuário LÊ, e o que estava atrás da trava comercial
                         ele nunca leu: assinar revela seis atos de uma vez, e sem isto todos
                         chegavam cinzas, indistinguíveis do histórico que já estava na tela. O
                         `title` diz de onde vieram sem gastar uma segunda tarja na linha. --}}
                    <span class="text-sm font-bold" style="color: var(--ui-tint-amber-text)"
                          @if($novaPorAssinatura) title="Estava bloqueada até você assinar o monitoramento" @endif>
                        Nova
                    </span>
                @endif

                {{-- A publicação é FUTURA e é quando o prazo começa a correr: o valor está em avisar
                     antes, não depois. Sem `uppercase` de propósito — é frase, não rótulo. --}}
                @if(!empty($ev['prazo_em']))
                    <span class="px-2 py-0.5 rounded text-sm font-semibold text-white"
                          style="background-color: #b45309">
                        Prazo a partir de {{ $ev['prazo_em']->format('d/m/Y') }}
                    </span>
                @endif

                {{-- Alteração é datada pela varredura que a viu, não pelo ato do tribunal (que esta
                     fonte não expõe). Dizer isso na linha evita que a data seja lida como oficial. --}}
                @if(!empty($ev['data_e_deteccao']))
                    <span class="text-sm text-gray-500">detectado nesta data</span>
                @endif
            </div>

            <p class="pf-evento__titulo">{{ $titulo }}</p>

            @if($travado && !empty($ev['faixa_de']) && !empty($ev['faixa_ate']))
                {{-- ── A FAIXA QUE O CARTÃO COBRE ───────────────────────────────────────────────
                     O cartão substitui atos espalhados por meses, e sem esta linha ele parecia um
                     evento de um dia só — ficava datado na novidade mais recente e o usuário lia
                     as movimentações abertas em volta como se a trava não tivesse segurado nada.
                     Dizer o período responde "andou quando?" sem entregar o que está à venda. --}}
                <p class="mt-1 text-sm text-gray-500 leading-snug">
                    @if($ev['faixa_de']->isSameDay($ev['faixa_ate']))
                        Em {{ $ev['faixa_de']->format('d/m/Y') }}
                    @else
                        Entre {{ $ev['faixa_de']->format('d/m/Y') }} e {{ $ev['faixa_ate']->format('d/m/Y') }}
                    @endif
                </p>
            @endif

            @if(isset($ev['de']) || isset($ev['para']))
                <div class="mt-1.5 flex items-start gap-2 flex-wrap text-sm leading-snug">
                    <span class="px-2 py-0.5 rounded bg-gray-100 text-gray-500 line-through break-words">
                        {{ \Illuminate\Support\Str::limit($ev['de'] ?? '—', 120) }}
                    </span>
                    <span class="text-gray-500">&rarr;</span>
                    <span class="px-2 py-0.5 rounded text-gray-900 font-semibold break-words"
                          style="background-color: var(--ui-tint-green-bg)">
                        {{ \Illuminate\Support\Str::limit($ev['para'] ?? '—', 120) }}
                    </span>
                </div>
            @endif

            @if($temTeor)
                {{-- O teor do ato vem inteiro e às vezes passa de 300 palavras (decisão completa).
                     Sem o corte, uma única linha domina a tela e enterra as demais. `<details>`
                     mantém o texto acessível a um clique, sem JS. --}}
                {{-- A trava nunca colapsa: o texto dela NÃO é teor de ato, é a explicação inteira
                     do porquê a trilha para. Escondê-la atrás de "Ler o teor completo" enterraria
                     justamente a frase que precisa ser lida — e prometeria um teor que não existe. --}}
                {{-- Aberto, o teor ganha um painel largo de leitura e as ações do ato (copiar, abrir
                     no tribunal) — o "teor espremido em coluna estreita" era a queixa da tela antiga.
                     Continua `<details>`: abre sem JS, com teclado, e sobrevive ao histórico do SPA. --}}
                @if(mb_strlen($texto) > 220 && ! $trava)
                    <details class="pf-teor" data-teor>
                        <summary>
                            <span class="pf-teor__previa">{{ mb_substr($texto, 0, 220) }}…</span>
                            <span class="pf-teor__abrir">
                                <span class="pf-teor__rotulo-abrir">Ler o teor completo</span>
                                <span class="pf-teor__rotulo-fechar">Recolher o teor</span>
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                            </span>
                        </summary>
                        <div class="pf-teor__painel" data-teor-texto>{{ $texto }}</div>
                        <div class="pf-teor__acoes">
                            <button type="button" class="pf-btn pf-btn--neutro pf-btn--pequeno"
                                    onclick="window.copiarTextoProcesso && window.copiarTextoProcesso(this, this.closest('[data-teor]').querySelector('[data-teor-texto]').innerText, 'Teor copiado.')">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg>
                                Copiar teor
                            </button>
                            @if(! empty($portalTribunal))
                                <a href="{{ $portalTribunal }}" target="_blank" rel="noopener noreferrer"
                                   class="pf-btn pf-btn--secundario pf-btn--pequeno">Abrir no tribunal ↗</a>
                            @endif
                        </div>
                    </details>
                @else
                    <p class="pf-evento__texto">{{ $texto }}</p>
                @endif
            @endif

            @if($travado && !empty($ev['previa']['linhas']))
                {{-- ── PRÉVIA TARJADA ──────────────────────────────────────────────────────────
                     A silhueta do que está escondido: data real, tipo do ato e uma tarja no lugar
                     do texto. Só a frase da oferta ficava pobre — "9 novidades" não dá ao advogado
                     nada para julgar se vale R$ 15. Aqui ele VÊ que são quatro atos, de que tipo e
                     de quando, e continua sem saber o que dizem.

                     ⚠️ O teor não está no DOM. Blur em CSS seria falso: o texto viajaria no HTML e
                     qualquer um leria pelo código-fonte. A tarja é a AUSÊNCIA do dado. --}}
                <div class="mt-2.5 space-y-1.5" aria-label="Novidades bloqueadas: assine para ver">
                    @foreach($ev['previa']['linhas'] as $linha)
                        <div class="flex items-center gap-2">
                            <span class="shrink-0 text-sm font-mono text-gray-500" style="width:38px">
                                {{ $linha['data']?->format('d/m') ?? '—' }}
                            </span>

                            {{-- Ponto na cor do grupo: mesmo vocabulário dos chips do filtro, então
                                 o tipo é reconhecido sem precisar do rótulo escrito por extenso. --}}
                            <span class="shrink-0 rounded-full" aria-hidden="true"
                                  style="width:6px;height:6px;background-color: {{ $linha['cor'] }}"></span>
                            <span class="shrink-0 text-sm font-semibold"
                                  style="color: {{ $linha['cor'] }}">{{ $linha['tipo'] }}</span>

                            {{-- A tarja. Largura variável para a silhueta não parecer gerada —
                                 comprimento de texto não é informação recuperável. --}}
                            <span class="rounded" aria-hidden="true"
                                  style="height:8px; width:{{ $linha['largura'] }}%; background-color: var(--ui-tint-red-bg); opacity:.55"></span>
                        </div>
                    @endforeach

                    @if($ev['previa']['restantes'] > 0)
                        <p class="text-sm text-gray-500 pl-[38px]">
                            + {{ $ev['previa']['restantes'] }}
                            {{ $ev['previa']['restantes'] === 1 ? 'outra' : 'outras' }}
                        </p>
                    @endif
                </div>
            @endif

            @if($trava && !empty($ev['numero_cnj']))
                {{-- Mesmo `data-monitorar` do botão do cabeçalho: o handler já existe e faz o
                     fluxo inteiro (custo, saldo, ativação). Um segundo caminho de assinatura seria
                     duas verdades sobre preço. --}}
                <button type="button" data-monitorar="{{ $ev['numero_cnj'] }}"
                        class="inline-flex items-center gap-1 mt-2 px-3 py-1.5 rounded text-sm font-semibold text-white transition-opacity hover:opacity-90"
                        style="background-color: {{ $cor }}">
                    {{-- No card travado o rótulo nomeia o que o clique DESTRAVA, não o serviço:
                         "Monitorar este processo" descreve a assinatura, "Ver as 3 novidades"
                         descreve o que o usuário quer agora. O produto é o mesmo. --}}
                    @if($travado)
                        Ver {{ ($ev['quantas'] ?? 1) === 1 ? 'a novidade' : 'as '.$ev['quantas'].' novidades' }}
                    @else
                        Monitorar este processo
                    @endif
                    @if(!empty($ev['preco_varredura']))
                        — R$ {{ number_format($ev['preco_varredura'], 2, ',', '.') }} por {{ $ev['unidade_varredura'] ?? 'verificação' }}
                    @endif
                </button>
            @endif

            @if(!empty($ev['ressalva']))
                {{-- Depois do botão e em corpo menor: explica POR QUE a trilha está assim, mas não
                     disputa atenção com a oferta. Era a terceira frase do parágrafo, onde empurrava
                     o botão para fora da primeira leitura. --}}
                <p class="text-sm text-gray-500 leading-snug mt-2">{{ $ev['ressalva'] }}</p>
            @endif
        </div>
    </div>
</li>
