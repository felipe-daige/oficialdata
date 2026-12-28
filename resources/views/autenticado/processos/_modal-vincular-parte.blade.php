{{-- Modal: pôr um processo SEM PARTE numa pasta.

     Existe por causa de um defeito medido em produção (2026-09-10): três processos monitorados de
     uma conta ficaram sem `cliente_id` e sem `participante_id`. Eram apensos do MESMO processo
     pai, que já estava na pasta de um participante — o botão "Monitorar também" mandava só o
     número, e o backend aceitava.

     A porta está fechada desde 2026-09-16 (`ParteDoProcesso`), mas o legado precisa de conserto, e
     o conserto é do humano: um script que adotasse órfão pela empresa própria arquivaria processo
     de terceiro na pasta do escritório. Por isso este modal ABRE COM A SUGESTÃO — a pasta do
     processo principal, que é a resposta certa no caso típico — e ainda assim pede o clique.

     Todo o conteúdo vem de `GET /app/processos/{id}/vincular-parte` (leitura de banco, sem custo),
     então o partial não exige variável nenhuma e serve ao acervo e ao detalhe. --}}
<x-modal-painel id="modal-vincular-parte"
                titulo="Vincular a um cliente"
                subtitulo="De quem é este processo."
                tamanho="pequena"
                fechar-id="btn-fechar-vincular"
                :esc-externo="false"
                fundo="confirma">

    <div class="space-y-3">
        <div class="border border-gray-200 rounded px-3 py-2 bg-gray-50">
            <p class="font-mono text-sm font-bold text-gray-900 break-all" id="vincular-numero">…</p>
        </div>

        {{-- Por que isso importa, em dinheiro: é o argumento honesto para o clique. --}}
        {{-- `data-lote` é o mesmo texto no plural, trocado pelo JS quando o modal abre em lote. --}}
        <p class="text-sm text-gray-600 leading-relaxed" data-vincular-texto
           data-lote="Sem cliente, cada um destes processos é consultado sozinho. Vinculados ao cliente, eles entram na mesma consulta dos outros processos dele. Quem já estiver vinculado não é alterado.">
            Sem cliente, este processo é consultado sozinho, uma cobrança só dele. Vinculado à parte,
            ele entra na mesma consulta dos outros processos dela.
        </p>

        {{-- A sugestão vem primeiro e é UM clique. Ela só aparece quando o processo é apenso de
             algo que já tem pasta. --}}
        <div id="vincular-sugestao" hidden class="rounded px-3 py-2.5"
             style="background-color: var(--ui-tint-green-bg); border: 1px solid var(--ui-tint-green-border)">
            <p class="text-sm leading-relaxed" style="color: var(--ui-tint-green-text)">
                Este processo é apenso de <strong id="vincular-sugestao-numero" class="font-mono"></strong>,
                que está na pasta de <strong id="vincular-sugestao-nome"></strong>.
            </p>
            <button type="button" id="btn-vincular-sugestao"
                    class="mt-2 inline-flex items-center justify-center rounded text-white text-sm font-semibold px-3 transition-opacity hover:opacity-90"
                    style="background-color: var(--ui-action); min-height: 2.25rem">
                Usar esta pasta
            </button>
        </div>

        <div>
            <label for="vincular-cliente" class="block text-base font-semibold text-gray-900 mb-1.5">
                Escolher um cliente
            </label>
            <select id="vincular-cliente"
                    class="w-full text-base border border-gray-300 rounded py-2.5 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                <option value="" disabled selected>Selecione o cliente</option>
            </select>
        </div>

        {{-- Cadastrar na hora: os nomes vêm dos polos do próprio feito, então o usuário não
             redigita "Sonho Real Viagens e Turismo Ltda Me" a partir da tela ao lado. O documento
             é obrigatório porque `clientes.documento` é NOT NULL + unique — cadastro sem documento
             não existe no schema, e inventar um envenenaria o agrupamento da varredura. --}}
        <details id="vincular-criar">
            <summary class="text-sm text-gray-600 hover:text-gray-900 cursor-pointer list-none flex items-center gap-1">
                <span class="text-gray-500">&#9656;</span>
                <span data-vincular-texto data-lote="Cadastrar um cliente novo para estes processos">Cadastrar um cliente novo para este processo</span>
            </summary>
            <div class="mt-2 space-y-2">
                <select id="vincular-criar-polo"
                        class="w-full text-sm border border-gray-300 rounded py-2 px-3 bg-white">
                    <option value="">Usar um nome do processo…</option>
                </select>
                <input type="text" id="vincular-criar-nome" placeholder="Nome ou razão social"
                       class="w-full text-sm border border-gray-300 rounded py-2 px-3">
                <input type="text" id="vincular-criar-documento" inputmode="numeric"
                       placeholder="CPF ou CNPJ (só números)"
                       class="w-full text-sm border border-gray-300 rounded py-2 px-3">
            </div>
        </details>

        <p id="vincular-erro" class="text-sm" style="color: var(--ui-tint-amber-text)"></p>
    </div>

    <x-slot:rodape>
        <div class="flex items-center gap-2">
            <button type="button" id="btn-cancelar-vincular"
                    class="shrink-0 inline-flex items-center justify-center rounded border border-gray-300 bg-white text-gray-600 hover:bg-gray-50 text-sm font-medium px-4"
                    style="min-height: 2.75rem">
                Cancelar
            </button>
            <button type="button" id="btn-confirmar-vincular"
                    class="flex-1 inline-flex items-center justify-center rounded text-white text-sm font-semibold px-4 transition-opacity hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed"
                    style="background-color: var(--ui-action-solido, var(--ui-action)); min-height: 2.75rem">
                Vincular
            </button>
        </div>
    </x-slot:rodape>
</x-modal-painel>
