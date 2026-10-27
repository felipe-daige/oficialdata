{{-- IDs preservados para o controlador em processos.js. --}}
<x-modal-painel id="modal-chave-eproc"
                titulo="Chave de acesso do eproc"
                subtitulo="Consulte mais detalhes com a autorização da parte."
                largura="40rem"
                fechar-id="btn-fechar-chave"
                :esc-externo="true"
                fundo="confirma">
    <x-slot:chip>
        <span class="ml-2 text-sm font-semibold rounded px-2 py-0.5"
              style="background-color: var(--ui-tint-action-bg); color: var(--ui-tint-action-text)">Beta</span>
    </x-slot:chip>

    <div class="space-y-5">
        <div class="flex items-center gap-3 rounded border border-gray-200 bg-gray-50 p-4">
            <span class="shrink-0 inline-flex items-center justify-center w-10 h-10 rounded"
                  style="background-color: var(--ui-tint-action-bg); color: var(--ui-action)">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h5"/>
                </svg>
            </span>
            <div class="min-w-0">
                <p class="text-sm text-gray-500">Processo</p>
                <p class="font-mono text-base font-semibold text-gray-900 break-all" id="chave-numero">…</p>
            </div>
        </div>

        <div>
            <h3 class="text-base font-semibold text-gray-900">Amplie o histórico disponível</h3>
            <p class="mt-1 text-sm text-gray-600 leading-relaxed">
                A consulta pública pode mostrar apenas os eventos mais recentes. A chave permite
                tentar acessar outros atos deste processo, conforme as permissões do tribunal.
            </p>
        </div>

        <div class="rounded border border-gray-200 p-4 space-y-3">
            <div>
                <label for="input-chave-eproc" class="block text-base font-semibold text-gray-900 mb-2">Chave de acesso</label>
                <input type="text" id="input-chave-eproc" autocomplete="off" spellcheck="false" autocapitalize="none"
                       aria-describedby="chave-ajuda chave-existente"
                       placeholder="Cole a chave deste processo"
                       class="w-full font-mono text-base border border-gray-300 rounded py-3 px-3 bg-white text-gray-900 focus:ring-2 focus:ring-gray-400 focus:border-gray-400">
                <p id="chave-ajuda" class="text-sm text-gray-500 mt-2 leading-relaxed">
                    Você encontra a chave na intimação ou no painel do eproc. Solicite-a à parte ou ao advogado responsável.
                </p>
                <p id="chave-existente" class="hidden text-sm mt-2 leading-relaxed" style="color: var(--ui-tint-amber-text)">
                    Já existe uma chave salva. Cole outra para substituí-la ou salve o campo vazio para removê-la.
                </p>
            </div>
            <div class="flex items-start gap-2 border-t border-gray-200 pt-3">
                <svg class="w-5 h-5 shrink-0 text-gray-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                    <rect x="5" y="10" width="14" height="11" rx="2"/><path stroke-linecap="round" d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/>
                </svg>
                <p class="text-sm text-gray-600 leading-relaxed">
                    Guardada criptografada e usada apenas para consultar este processo. Depois de salva, seu valor não é exibido novamente.
                </p>
            </div>
        </div>

        <div class="rounded p-4 text-sm leading-relaxed"
             style="background-color: var(--ui-tint-action-bg); border: 1px solid var(--ui-tint-action-border); color: var(--ui-tint-action-text)">
            <p class="font-semibold">O que acontece ao salvar</p>
            <p class="mt-1">Testamos a chave no tribunal e mostramos o resultado aqui. O recurso está em beta e ainda não foi validado com uma chave real. Se o acesso não for liberado, a consulta pública continua disponível.</p>
        </div>

        <div id="chave-resultado" role="status" aria-live="polite" class="hidden rounded px-3 py-3 text-sm leading-relaxed"></div>
    </div>

    <x-slot:rodape>
        <div class="flex items-center gap-3">
            <button type="button" id="btn-cancelar-chave"
                    class="shrink-0 inline-flex items-center justify-center rounded border border-gray-300 bg-white text-gray-600 hover:bg-gray-50 text-sm font-medium px-4"
                    style="min-height: 2.75rem">Cancelar</button>
            <button type="button" id="btn-salvar-chave"
                    class="flex-1 inline-flex items-center justify-center rounded text-white text-sm font-semibold px-4 transition-opacity hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed"
                    style="background-color: var(--ui-action); min-height: 2.75rem">Salvar e testar</button>
        </div>
    </x-slot:rodape>
</x-modal-painel>
