{{-- ═══════════════════════════════════════════════════════════════════════════════════════════
     Modal compartilhado para associar CPF/CNPJ antes da primeira consulta.

     🔴 FONTE ÚNICA. Até 2026-09-17 este arquivo existia e não era incluído por ninguém: o
     `fontes.blade.php` trazia uma CÓPIA integral inline, e as duas já estavam livres para divergir.
     Superfície nova inclui este partial — não duplica o bloco.

     O contrato com o controlador (`consulta-fontes.js`) é só DOM, por id. A ordem e a pré-seleção
     do vínculo saem de `VinculoParticipante` — nunca escritas à mão aqui.

     Linha visual = os modais de /app/processos (Buscar por CPF/CNPJ, Buscar por número CNJ,
     Cobertura e limites), que o usuário escolheu como referência em 2026-09-17: faixa navy com
     título grande, duas colunas (contexto em fundo neutro | escolha), passos numerados, cards de
     opção com barra navy quando marcados, rodapé com resumo à esquerda e ações à direita.

     🔴 SEM ROLAGEM DENTRO DO CARD (pedido explícito). As duas colunas existem para o conteúdo caber
     na altura da tela; quando não cabe (celular, notebook baixo) quem rola é o FUNDO, e o card
     inteiro desce junto — nunca um corpo rolável de 300px com o botão escondido embaixo.

     `fundo="confirma"` porque clicar fora perde o documento já digitado; `:esc-externo` porque quem
     fecha é `fecharAssocModal()`, que recusa enquanto há chamada PAGA em voo.
     ═══════════════════════════════════════════════════════════════════════════════════════════ --}}
<x-estilo-modal />

<style>
    /* Layout PRÓPRIO deste modal. A faixa navy, o X de 44px, a ausência de rolagem interna, o
       rodapé e o passo numerado vivem no componente x-estilo-modal — mexer neles lá muda todos juntos.
       (Sem os sinais de menor/maior: o Blade compilaria a tag mesmo dentro deste comentário CSS.) */
    .aa-layout { display: grid; grid-template-columns: 320px minmax(0, 1fr); }
    .aa-parte { min-width: 0; padding: 24px; background: var(--ui-surface-muted); border-right: 1px solid var(--ui-border); }
    .aa-escolha { min-width: 0; padding: 24px; }

    /* Documento: é o assunto do modal — cartão branco, número grande, tipo ao lado. */
    .aa-doc { padding: 12px 14px; border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface); }
    #alvo-assoc-doc { font-size: 20px; line-height: 1.3; letter-spacing: .01em; color: var(--ui-text); overflow-wrap: anywhere; }

    .aa-parte input[type="text"], .aa-parte textarea { background: var(--ui-surface); }

    /* ── Opções do vínculo: mesma peça dos tribunais em "Buscar por CPF/CNPJ" ── */
    .aa-opcao { border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface); transition: background-color .12s ease, box-shadow .12s ease, border-color .12s ease; }
    .aa-opcao:hover { background: var(--ui-tint-action-bg); }
    .aa-opcao:has(input:checked) { border-color: var(--ui-action); background: var(--ui-tint-action-bg); box-shadow: inset 3px 0 0 var(--ui-action); }
    .aa-opcao:focus-within { outline: 2px solid var(--ui-action); outline-offset: 1px; }
    .aa-opcao input[type="radio"] { width: 18px; height: 18px; accent-color: var(--ui-action-solido); cursor: pointer; }

    /* Tailwind v4 não devolve `cursor: pointer` a `<button>`: chip e ação sem ele não parecem clicáveis. */
    #alvo-assoc-finalidade-exemplos button, #alvo-assoc-descobrir-cpf-btn { cursor: pointer; }
    #alvo-assoc-confirmar { background-color: var(--ui-action-solido) !important; min-width: 11rem; }

    @media (max-width: 767px) {
        .aa-layout { grid-template-columns: minmax(0, 1fr); }
        .aa-parte, .aa-escolha { padding: 16px; }
        .aa-parte { border-right: 0; border-bottom: 1px solid var(--ui-border); }
        .modal-linha-botoes > #alvo-assoc-confirmar { flex: 1; min-width: 0; }
    }
</style>

<x-modal-painel id="modal-alvo-assoc" data-modal-linha largura="960px" :z="50"
                fechar-id="alvo-assoc-fechar" fundo="confirma" :esc-externo="true">
    <x-slot:titulo>
        <span id="alvo-assoc-titulo">Novo alvo de consulta</span>
    </x-slot:titulo>
    <x-slot:subtitulo>
        <span id="alvo-assoc-subtitulo">Este documento ainda não está na sua base. Diga como quer guardá-lo.</span>
    </x-slot:subtitulo>

    <x-slot:corpo>
    <div class="aa-layout">

        {{-- ═════════ Coluna 1 · quem é ═════════ --}}
        <div class="aa-parte">
            <p class="flex items-center gap-2 mb-2">
                <span class="modal-linha-passo">1</span>
                <span class="text-base font-semibold text-gray-900">Quem é</span>
            </p>

            <div class="aa-doc flex flex-wrap items-center justify-between gap-2">
                <span id="alvo-assoc-doc" class="font-mono font-semibold"></span>
                <span id="alvo-assoc-tipo" class="whitespace-nowrap rounded px-2 py-0.5 text-sm font-semibold" style="background-color:var(--ui-action-solido);color:#ffffff"></span>
            </div>

            {{-- ── Nome ── --}}
            <div id="alvo-assoc-nome-bloco" class="mt-5">
                {{-- 🔴 Obrigatório desde 2026-08-20. Era opcional porque a razão social do PJ chega
                     de graça na 1ª consulta — mas só quando a consulta INCLUI a fonte cadastro, e na
                     à la carte ela pode nem ser comprada. O alvo nascia anônimo e assim ficava:
                     "Sem razão social" na lista do lote, no PDF e no e-mail de alerta. O guard de
                     verdade é no servidor (`ConsultaController::resolverAlvo`); aqui é só a tela. --}}
                <label class="block text-sm font-semibold text-gray-900" for="alvo-assoc-nome">
                    Nome ou razão social <span class="font-normal" style="color:var(--ui-tint-red-text)">*</span>
                </label>
                <input type="text" id="alvo-assoc-nome" maxlength="200" autocomplete="off" required
                       placeholder="Como este alvo vai aparecer"
                       class="mt-1.5 w-full rounded border border-gray-300 px-3 py-2 text-base focus:border-gray-400 focus:outline-none focus:ring-1 focus:ring-gray-400">

                {{-- ⚠️ O spinner NÃO pode ganhar classe de display (`inline-block`, `inline-flex`): no
                     CSS buildado elas vêm DEPOIS de `.hidden`, e a classe sozinha para de esconder —
                     ele girava em todo estado, inclusive nos que não esperam nada. Quem liga e
                     desliga é `style.display`, no `assocStatus()`. --}}
                <p id="alvo-assoc-prefill-status" role="status" aria-live="polite" aria-busy="false"
                   class="hidden mt-1.5 text-sm leading-relaxed text-gray-500">
                    <span id="alvo-assoc-prefill-spinner" class="mr-1.5 h-4 w-4 align-[-0.2em] animate-spin rounded-full border-2"
                          style="display:none;border-color:var(--ui-border);border-top-color:var(--ui-action);" aria-hidden="true"></span>
                    <span id="alvo-assoc-prefill-texto"></span>
                </p>

                {{-- Caminho OPCIONAL e PAGO: contorno, sob o campo. Como bloco sólido navy ele pesava
                     mais que o caminho principal (digitar o nome) e era a 1ª coisa que o olho via. --}}
                <div id="alvo-assoc-descobrir-cpf" class="hidden mt-3 border-t border-gray-200 pt-3">
                    <p class="text-sm font-semibold text-gray-700">Não sabe o nome?</p>
                    <p id="alvo-assoc-descobrir-cpf-ajuda" class="mt-0.5 text-sm leading-relaxed text-gray-600"></p>
                    <button type="button" id="alvo-assoc-descobrir-cpf-btn" aria-busy="false"
                            class="mt-2 inline-flex w-full items-center justify-center whitespace-nowrap rounded border bg-white px-3 py-2 text-sm font-semibold transition-opacity hover:opacity-80 disabled:opacity-50"
                            style="border-color:var(--ui-action);color:var(--ui-action)">
                        Buscar pelo CPF
                    </button>
                    <p class="mt-1.5 text-sm leading-relaxed text-gray-500">Base privada, sem fé pública; pode estar desatualizada.</p>
                </div>
            </div>
        </div>

        {{-- ═════════ Coluna 2 · como guardar ═════════ --}}
        <div class="aa-escolha">

            {{-- F4: explica o que a promoção faz (consolida sem nota / convive com movimento). --}}
            <div id="alvo-assoc-promover-nota" class="hidden space-y-3">
                <p class="flex items-center gap-2">
                    <span class="modal-linha-passo">2</span>
                    <span class="text-base font-semibold text-gray-900">O que muda ao salvar como Cliente</span>
                </p>
                <p class="text-sm leading-relaxed text-gray-700">
                    Hoje este documento é um <strong>participante</strong> — uma contraparte que aparece nas suas
                    consultas e notas. Como <strong>Cliente</strong>, ele vira uma empresa ou pessoa que você
                    <strong>gerencia</strong>: entra na aba Clientes, na sua carteira, e pode ter dashboard e
                    monitoramento próprios.
                </p>
                <div class="aa-doc space-y-2">
                    <p class="text-sm font-semibold text-gray-700">O sistema decide o caso sozinho:</p>
                    <div class="flex gap-2 items-start">
                        <span class="mt-px flex-shrink-0 whitespace-nowrap rounded px-2 py-0.5 text-sm font-semibold text-white" style="background-color:#047857;">Sem notas</span>
                        <p class="text-sm leading-relaxed text-gray-700">O participante <strong>vira</strong> o cliente e deixa de aparecer como contraparte.</p>
                    </div>
                    <div class="flex gap-2 items-start">
                        <span class="mt-px flex-shrink-0 whitespace-nowrap rounded px-2 py-0.5 text-sm font-semibold text-white" style="background-color:#b45309;">Com notas</span>
                        <p class="text-sm leading-relaxed text-gray-700">O participante <strong>é mantido</strong> (o movimento das notas sobrevive) e ganha <strong>também</strong> o vínculo de cliente.</p>
                    </div>
                </div>
                <p class="text-sm leading-relaxed text-gray-500">Nada é apagado, e a consulta em si não muda.</p>
            </div>

            {{-- Ordem e pré-seleção saem de `VinculoParticipante::opcoes()`/`padrao()`. --}}
            <div id="alvo-assoc-opcoes">
                <p class="flex items-center gap-2">
                    <span class="modal-linha-passo">2</span>
                    <span class="text-base font-semibold text-gray-900">{{ \App\Support\VinculoParticipante::tituloCampo() }}</span>
                </p>
                <p class="mt-1 mb-3 text-sm leading-relaxed text-gray-500">A escolha não muda a consulta — só onde o documento fica guardado na sua conta.</p>

                <div class="space-y-2.5">
                    @foreach(\App\Support\VinculoParticipante::opcoes() as $opcao)
                        <label class="aa-opcao flex items-start gap-3 px-4 py-3 cursor-pointer">
                            <input type="radio" name="alvo-assoc" value="{{ $opcao['valor'] }}" class="mt-0.5 flex-shrink-0"
                                   @checked($opcao['valor'] === \App\Support\VinculoParticipante::padrao())>
                            <span class="min-w-0 flex-1">
                                <span class="block text-base font-semibold leading-snug text-gray-900">{{ $opcao['titulo'] }}</span>
                                <span class="mt-0.5 block text-sm leading-relaxed text-gray-600">{{ $opcao['ajuda'] }}</span>
                                @if($opcao['valor'] === \App\Support\VinculoParticipante::CLIENTE)
                                    <select id="alvo-assoc-cliente" class="mt-2 hidden w-full rounded border border-gray-300 bg-white px-3 py-2 text-base sm:text-sm focus:outline-none focus:ring-1 focus:ring-gray-400">
                                        <option value="">Selecione o cliente…</option>
                                    </select>
                                @endif
                            </span>
                        </label>
                    @endforeach
                </div>
            </div>

            {{-- ═════ Passo 3 · Finalidade (LGPD, só PF nova) ═════
                 Na coluna da ESQUERDA ela empilhava com os chips (um por linha, a coluna é estreita)
                 e o modal passava de 860px: o rodapé saía da tela e o card rolava — o contrário do
                 pedido. Aqui ela fica AO LADO do "Buscar pelo CPF", que recusa sem ela
                 (não se trata dado pessoal sem finalidade declarada). Os chips são a MESMA peça do
                 card de fonte sensível (`EXEMPLOS_FINALIDADE`, montados pelo JS). --}}
            <div id="alvo-assoc-finalidade-bloco" class="hidden mt-6">
                <label class="flex items-center gap-2" for="alvo-assoc-finalidade">
                    <span class="modal-linha-passo">3</span>
                    <span class="text-base font-semibold text-gray-900">Finalidade da consulta <span class="font-normal" style="color:var(--ui-tint-red-text)">*</span></span>
                </label>
                <p class="mt-1 mb-2 text-sm leading-relaxed text-gray-500">Pessoa física é dado pessoal (LGPD): diga para que o dado será usado, com pelo menos 10 caracteres.</p>
                <textarea id="alvo-assoc-finalidade" rows="2" maxlength="2000"
                          placeholder="Ex.: diligência da parte contrária no processo nº …"
                          class="w-full rounded border border-gray-300 bg-white px-3 py-2 text-base sm:text-sm focus:border-gray-400 focus:outline-none focus:ring-1 focus:ring-gray-400"></textarea>
                <div class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1.5">
                    <span class="text-sm text-gray-500">Comece por:</span>
                    <div id="alvo-assoc-finalidade-exemplos" class="flex flex-wrap gap-1.5"></div>
                </div>
            </div>
        </div>
    </div>
    </x-slot:corpo>

    <x-slot:rodape>
        {{-- O erro mora no rodapé, colado no botão que ele trava — no corpo ele caía longe do
             campo e do clique, numa das duas colunas. --}}
        <p id="alvo-assoc-erro" class="hidden mb-3 rounded px-3 py-2.5 text-sm leading-relaxed"
           style="background-color:var(--ui-tint-red-bg);color:var(--ui-tint-red-text);"></p>
        <div class="modal-linha-acoes">
            {{-- Texto trocado pelo JS no modo promover, onde o desfecho é outro. --}}
            <p id="alvo-assoc-resumo" class="text-sm leading-relaxed text-gray-500">
                Depois de salvar, o alvo já entra selecionado na sua consulta.
            </p>
            <div class="modal-linha-botoes">
                <button type="button" id="alvo-assoc-cancelar"
                        class="shrink-0 inline-flex items-center justify-center rounded border border-gray-300 bg-white px-4 text-sm font-medium text-gray-600 hover:bg-gray-50 disabled:opacity-40"
                        style="min-height:2.75rem">Cancelar</button>
                <button type="button" id="alvo-assoc-confirmar" aria-busy="false" disabled
                        class="inline-flex items-center justify-center rounded px-5 text-sm font-semibold text-white transition-opacity hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed"
                        style="min-height:2.75rem">Adicionar alvo</button>
            </div>
        </div>
    </x-slot:rodape>
</x-modal-painel>
