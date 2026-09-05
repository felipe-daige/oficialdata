{{-- Zona e domínio de UM imóvel: o que se sabe, quem disse, e o formulário para declarar.

     🔴 Existe porque o registro de imóveis NÃO publica zona. A Pesquisa Nacional de Bens devolve
     matrícula, cartório e CNS — nada mais. Até 2026-08-29 a projeção carimbava "Imóvel urbano" em
     toda linha da prévia (722 delas em produção, várias no 1º RI de Dourados/MS, região agro), o
     que é a tela concluindo o que a fonte calou. Hoje ela diz "zona não informada" e OFERECE onde
     gravar: quem leu a matrícula — emitida aqui ou no balcão — sabe o que o sistema não sabe.

     🔴 Zona e domínio são EIXOS SEPARADOS, e é por isso que não há um `<select>` de três valores.
     Terreno de marinha é quase sempre urbano (a orla das capitais é o caso típico): amarrar
     "União" como terceiro valor de zona faria o apartamento de frente para o mar perder o "urbana"
     ao ganhar o "União", e as duas coisas são verdadeiras ao mesmo tempo.

     Peça ÚNICA: o dossiê `/app/bens/{tipo}/{id}` e o drawer do canvas de investigação mostram e
     gravam a mesma coisa, pelo mesmo endpoint (`app.bens.classificar`). Duas cópias divergiriam no
     vocabulário, e o produto passaria a chamar de "rural" numa tela o que a outra chama de outra
     coisa ([[feedback-fonte-unica-entre-features]]).

     Espera: `$bem` (BemEncontrado). Autossuficiente — nada a preparar no controller. --}}
@php
    $cls = $bem->classificacao();
    $temAlgo = $cls['zona'] !== null || $cls['dominio'] !== null;
    // Um id por bem: a tela lista dezenas de imóveis, e o formulário de um não pode abrir o do outro.
    $clsId = 'classif-'.$bem->id;
@endphp
<div class="bem-classificacao" data-classificacao data-bem="{{ $bem->id }}"
     data-url="{{ route('app.bens.classificar', ['bemId' => $bem->id]) }}">

    {{-- ESTADO: o que se sabe hoje. Chip quando há valor; convite discreto quando não há. --}}
    <div data-classificacao-vista class="flex flex-wrap items-center gap-1.5">
        @if($temAlgo)
            @if($cls['zona_rotulo'])
                {{-- Hex inline, nunca classe Tailwind de cor em background de badge: a v4 compila
                     para oklch() e não renderiza em todo browser (regra dura do design system). --}}
                <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold"
                      style="background-color: var(--ui-tint-green-bg); border: 1px solid var(--ui-tint-green-border); color: var(--ui-tint-green-text)"
                      title="{{ \App\Support\Bem::ZONAS_EXPLICACAO[$cls['zona']] ?? '' }}">
                    {{ $cls['zona_rotulo'] }}
                </span>
            @endif
            @if($cls['dominio_rotulo'])
                <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold"
                      style="background-color: var(--ui-tint-action-bg); border: 1px solid var(--ui-tint-action-border); color: var(--ui-tint-action-text)"
                      title="{{ \App\Support\Bem::DOMINIOS_EXPLICACAO[$cls['dominio']] ?? '' }}">
                    {{ $cls['dominio_rotulo'] }}
                </span>
            @endif
            {{-- 🔴 A ORIGEM anda colada no valor. "Rural" dito pelo INCRA e "rural" digitado por
                 quem leu a matrícula não valem o mesmo em juízo, e uma tela que apresenta os dois
                 do mesmo jeito transforma declaração em registro oficial. --}}
            @if($cls['origem_rotulo'])
                <span class="text-[10px] text-gray-500"
                      title="{{ $cls['declarada_por'] ? $cls['declarada_por'].' declarou'.($cls['declarada_em'] ? ' em '.\App\Support\DataBr::formatar($cls['declarada_em']) : '') : 'Origem da classificação' }}">
                    {{ $cls['origem_rotulo'] }}
                </span>
            @endif
        @else
            {{-- Ausência DECLARADA, não silêncio: sem esta frase o leitor assume urbano, que é
                 exatamente o que a correção de 2026-08-29 tirou da tela. --}}
            <span class="text-[10px] text-gray-500"
                  title="O registro de imóveis não informa se o imóvel é urbano ou rural — a Pesquisa Nacional de Bens devolve matrícula e cartório, e nada além.">
                Zona não informada
            </span>
        @endif

        <button type="button" data-classificacao-abrir
                class="text-[10px] text-blue-700 underline underline-offset-2 hover:text-blue-900 cursor-pointer"
                title="Leu a matrícula e sabe o que é este imóvel? Grave aqui.">
            {{ $temAlgo ? 'Alterar' : 'Classificar' }}
        </button>
    </div>

    {{-- FORMULÁRIO. `hidden` + `[hidden]{display:none!important}` do layout; o toggle é por
         atributo, nunca por classe utilitária de display — `.flex` vence `[hidden]` no Tailwind v4
         ([[feedback-tailwind4-button-cursor-e-hidden]]). --}}
    <div data-classificacao-form hidden class="mt-1.5 rounded border border-gray-300 bg-gray-50 p-2">
        <p class="text-[11px] text-gray-600 leading-snug">
            O que a matrícula diz sobre este imóvel? Fica gravado como informação sua — não vira
            resposta de origem oficial.
        </p>
        <div class="mt-1.5 flex flex-wrap items-end gap-2">
            <label class="flex flex-col gap-0.5">
                <span class="text-[10px] font-semibold uppercase tracking-wide text-gray-500">Zona</span>
                {{-- `text-[13px]` e altura explícita: o CSS do app solta o select com tamanho
                     próprio, e o Chrome ignora line-height em select nativo
                     ([[project-select-tamanho-auth-ui]]). --}}
                <select data-classificacao-zona id="{{ $clsId }}-zona"
                        class="rounded border border-gray-300 bg-white px-2 text-[13px] text-gray-800"
                        style="height: 30px">
                    <option value="">Não informada</option>
                    @foreach(\App\Support\Bem::ZONAS as $valor => $rotulo)
                        <option value="{{ $valor }}" @selected($cls['zona'] === $valor)>{{ $rotulo }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex flex-col gap-0.5">
                <span class="text-[10px] font-semibold uppercase tracking-wide text-gray-500">Domínio</span>
                <select data-classificacao-dominio id="{{ $clsId }}-dominio"
                        class="rounded border border-gray-300 bg-white px-2 text-[13px] text-gray-800"
                        style="height: 30px">
                    <option value="">Não informado</option>
                    @foreach(\App\Support\Bem::DOMINIOS as $valor => $rotulo)
                        <option value="{{ $valor }}" @selected($cls['dominio'] === $valor)>{{ $rotulo }}</option>
                    @endforeach
                </select>
            </label>
            {{-- Tailwind v4 não dá `cursor:pointer` a `<button>` — vai explícito
                 ([[feedback-tailwind4-button-cursor-e-hidden]]). --}}
            <button type="button" data-classificacao-salvar
                    class="cursor-pointer rounded bg-blue-700 px-2.5 text-[12px] font-semibold text-white hover:bg-blue-800"
                    style="height: 30px">Salvar</button>
            <button type="button" data-classificacao-cancelar
                    class="cursor-pointer rounded border border-gray-300 bg-white px-2.5 text-[12px] text-gray-700 hover:bg-gray-100"
                    style="height: 30px">Cancelar</button>
            <span data-classificacao-erro hidden class="text-[11px] font-semibold" style="color: var(--ui-tint-red-text)"></span>
        </div>
    </div>
</div>
