{{-- Ligar uma PLACA a este alvo por decisão do usuário — inclusive quando ele não é o dono.

     🔴 Existe porque a base de veículos responde uma pergunta só: de quem é o registro hoje. O
     carro que o alvo dirige está no nome da mãe, o que ele vendeu no papel continua no nome dele,
     o do laranja nunca esteve. Nada disso cabe em `proprietario`/`ex_proprietario`, e até
     2026-09-04 o achado morria no caderno do advogado.

     🔴 O texto diz, antes do formulário, o que a linha VAI valer: informação do usuário, com nome
     e data, e substituída pelo veredito da origem assim que uma consulta paga rodar. Um formulário
     que só pergunta "vínculo" e cala sobre isso convida a tratar declaração como registro.

     Fica FORA da lista de bens de propósito: vale também com acervo vazio, que é justamente
     quando o usuário já sabe da placa e a máquina ainda não.

     Espera: `$alvoTipo`, `$alvoId`. --}}
<div class="bg-white rounded border border-gray-300 px-4 py-2.5 mb-3"
     data-associacao
     data-url="{{ route('app.bens.associar-placa') }}"
     data-alvo-tipo="{{ $alvoTipo }}"
     data-alvo-id="{{ $alvoId }}">

    <div data-associacao-vista class="flex flex-wrap items-center justify-between gap-2">
        <p class="text-[12px] text-gray-600 leading-snug">
            Sabe de um veículo que não apareceu nas buscas?
            <span class="text-gray-500">Associe a placa a este alvo, mesmo que o carro esteja no nome de outra pessoa.</span>
        </p>
        {{-- Tailwind v4 não dá `cursor:pointer` a `<button>` — vai explícito. --}}
        <button type="button" data-associacao-abrir
                class="cursor-pointer rounded border border-gray-300 bg-white px-2.5 text-[12px] font-semibold text-gray-700 hover:bg-gray-100 shrink-0"
                style="height: 30px">
            Associar placa
        </button>
    </div>

    {{-- `hidden` + `[hidden]{display:none!important}` do layout; o toggle é por atributo, nunca
         por classe utilitária de display — `.flex` vence `[hidden]` no Tailwind v4. --}}
    <div data-associacao-form hidden class="mt-2 rounded border border-gray-300 bg-gray-50 p-2.5">
        <p class="text-[11px] text-gray-600 leading-snug">
            Fica gravado como <strong>informação sua</strong>, com seu nome e a data — não vira
            resposta de origem oficial. Se uma consulta paga rodar depois nesta placa, o vínculo
            passa a ser o que o cadastro de veículos disser, e o seu motivo continua ao lado.
        </p>
        <div class="mt-2 flex flex-wrap items-end gap-2">
            <label class="flex flex-col gap-0.5">
                <span class="text-[10px] font-semibold uppercase tracking-wide text-gray-500">Placa</span>
                <input type="text" data-associacao-placa maxlength="10" placeholder="ABC1D23"
                       class="rounded border border-gray-300 bg-white px-2 text-[13px] uppercase text-gray-800"
                       style="height: 30px; width: 110px">
            </label>
            <label class="flex flex-col gap-0.5">
                <span class="text-[10px] font-semibold uppercase tracking-wide text-gray-500">Vínculo</span>
                {{-- `text-[13px]` e altura explícita: o CSS do app solta o select com tamanho
                     próprio, e o Chrome ignora line-height em select nativo. --}}
                <select data-associacao-vinculo
                        class="rounded border border-gray-300 bg-white px-2 text-[13px] text-gray-800"
                        style="height: 30px">
                    @foreach(\App\Services\Patrimonio\AssociarPlaca::VINCULOS as $valor)
                        <option value="{{ $valor }}"
                                title="{{ \App\Support\Bem::VINCULOS_EXPLICACAO[$valor] ?? '' }}"
                                @selected($valor === \App\Support\Bem::VINCULO_DETENTOR)>
                            {{ \App\Support\Bem::VINCULOS[$valor] ?? $valor }}
                        </option>
                    @endforeach
                </select>
            </label>
            <label class="flex flex-col gap-0.5 grow min-w-0" style="min-width: 200px">
                <span class="text-[10px] font-semibold uppercase tracking-wide text-gray-500">
                    Por que você associou (obrigatório)
                </span>
                <input type="text" data-associacao-nota maxlength="500"
                       placeholder="Visto na garagem do endereço da ficha"
                       class="w-full rounded border border-gray-300 bg-white px-2 text-[13px] text-gray-800"
                       style="height: 30px">
            </label>
            <button type="button" data-associacao-salvar
                    class="cursor-pointer rounded bg-blue-700 px-2.5 text-[12px] font-semibold text-white hover:bg-blue-800"
                    style="height: 30px">Associar</button>
            <button type="button" data-associacao-cancelar
                    class="cursor-pointer rounded border border-gray-300 bg-white px-2.5 text-[12px] text-gray-700 hover:bg-gray-100"
                    style="height: 30px">Cancelar</button>
            <span data-associacao-erro hidden class="text-[11px] font-semibold" style="color: var(--ui-tint-red-text)"></span>
        </div>
    </div>
</div>
