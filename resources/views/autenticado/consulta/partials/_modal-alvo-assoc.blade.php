{{-- Modal compartilhado para associar CPF/CNPJ antes da primeira consulta.
     O contrato é deliberadamente só DOM: cada superfície fornece o seu controlador, mas a escolha
     obrigatória (própria | cliente | novo cliente) e o safeguard de PF não podem divergir. --}}
<div id="modal-alvo-assoc" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/50 overflow-y-auto">
        <div class="flex min-h-full items-start sm:items-center justify-center p-0 sm:p-4">
            <div class="relative w-full max-w-md bg-white sm:rounded-lg shadow-2xl flex flex-col" style="max-height: 88vh">
                <div class="flex items-start justify-between px-5 py-3.5 border-b border-gray-200 flex-shrink-0">
                    <div>
                        <h3 id="alvo-assoc-titulo" class="text-sm font-bold text-gray-900">Novo alvo de consulta</h3>
                        <p id="alvo-assoc-subtitulo" class="text-sm text-gray-500 mt-0.5">Este documento ainda não está na sua base. Escolha como guardá-lo.</p>
                    </div>
                    <button type="button" id="alvo-assoc-fechar" aria-label="Fechar" class="text-gray-500 hover:text-gray-700 text-2xl leading-none -mt-1 disabled:opacity-40">&times;</button>
                </div>

                <div class="overflow-y-auto px-5 py-4 space-y-4 flex-1">
                    <div class="rounded border border-gray-200 bg-gray-50 px-3 py-2">
                        <span id="alvo-assoc-doc" class="font-mono text-sm text-gray-900"></span>
                        <span id="alvo-assoc-tipo" class="ml-2 inline-flex items-center px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:#374151"></span>
                    </div>

                    <div id="alvo-assoc-promover-nota" class="hidden space-y-2.5 rounded-lg border p-3" style="border-color:var(--ui-tint-purple-border);background-color:var(--ui-tint-purple-bg);">
                        <p class="text-sm font-bold" style="color:var(--ui-tint-purple-text);">O que muda ao cadastrar como Cliente</p>
                        <p class="text-sm leading-snug" style="color:var(--ui-tint-purple-text);">
                            Hoje este documento é um <strong>participante</strong> — uma contraparte que aparece nas suas
                            consultas e notas. Como <strong>Cliente</strong>, ele vira uma empresa/pessoa que você
                            <strong>gerencia</strong>: aparece na aba Clientes, entra na sua carteira e pode ter dashboard
                            e monitoramento próprios.
                        </p>
                        <div class="space-y-1.5 border-t pt-2" style="border-color:var(--ui-tint-purple-border);">
                            <p class="text-sm font-semibold" style="color:#6366f1;">O sistema decide o caso sozinho:</p>
                            <div class="flex gap-2 items-start">
                                <span class="mt-px flex-shrink-0 inline-flex items-center rounded px-1.5 py-0.5 text-sm font-semibold text-white" style="background-color:#047857;">Sem notas</span>
                                <p class="text-sm leading-snug" style="color:var(--ui-tint-purple-text);">O participante <strong>vira</strong> o cliente (consolidado) e deixa de aparecer como contraparte.</p>
                            </div>
                            <div class="flex gap-2 items-start">
                                <span class="mt-px flex-shrink-0 inline-flex items-center rounded px-1.5 py-0.5 text-sm font-semibold text-white" style="background-color:#b45309;">Com notas</span>
                                <p class="text-sm leading-snug" style="color:var(--ui-tint-purple-text);">O participante <strong>é mantido</strong> (o movimento das notas sobrevive) e ganha <strong>também</strong> o vínculo de cliente.</p>
                            </div>
                        </div>
                        <p class="text-sm leading-snug" style="color:#6366f1;">Nada é apagado, e a consulta em si não muda — isto é só como o documento fica organizado na sua conta.</p>
                    </div>

                    <div id="alvo-assoc-nome-bloco">
                        <label class="block text-sm font-semibold text-gray-600 mb-1" for="alvo-assoc-nome">Nome / razão social <span class="text-red-600 font-normal">*</span></label>
                        <input type="text" id="alvo-assoc-nome" maxlength="200" autocomplete="off" required placeholder="Como identificar este alvo"
                               class="w-full border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400 focus:outline-none">
                        <p id="alvo-assoc-prefill-status" role="status" aria-live="polite" aria-busy="false"
                           class="hidden mt-1.5 text-sm leading-snug text-gray-500">
                            <span id="alvo-assoc-prefill-spinner" class="hidden mr-1.5 inline-block h-4 w-4 align-[-0.2em] animate-spin rounded-full border-2" style="border-color:#cbd5e1;border-top-color:#1e4679;" aria-hidden="true"></span>
                            <span id="alvo-assoc-prefill-texto"></span>
                        </p>

                        <div id="alvo-assoc-descobrir-cpf" class="hidden mt-2.5 rounded-lg border border-gray-200 p-3" style="background-color:#f8fafc;">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-gray-900">Não sabe o nome?</p>
                                    <p id="alvo-assoc-descobrir-cpf-ajuda" class="mt-0.5 text-sm leading-snug text-gray-600"></p>
                                </div>
                                <span class="flex-shrink-0 rounded px-1.5 py-0.5 text-sm font-semibold text-white" style="background-color:#1e4679;">Opcional</span>
                            </div>
                            <button type="button" id="alvo-assoc-descobrir-cpf-btn" aria-busy="false"
                                    class="mt-2.5 w-full rounded px-3 py-2 text-sm font-semibold text-white disabled:opacity-50" style="background-color:#1e4679;">
                                Buscar nome e dados básicos
                            </button>
                            <p class="mt-2 text-sm leading-snug text-gray-500">Base agregada privada. Serve para descoberta e pode estar desatualizada; não possui fé pública.</p>
                        </div>
                    </div>

                    <div id="alvo-assoc-opcoes" class="space-y-2">
                        <p class="text-sm font-semibold text-gray-600">{{ \App\Support\VinculoParticipante::tituloCampo() }}</p>
                        @foreach(\App\Support\VinculoParticipante::opcoes() as $opcao)
                            <label class="flex items-start gap-2.5 rounded border border-gray-300 p-2.5 cursor-pointer hover:bg-gray-50">
                                <input type="radio" name="alvo-assoc" value="{{ $opcao['valor'] }}" class="mt-0.5">
                                <span class="min-w-0 flex-1">
                                    <span class="block text-sm font-semibold text-gray-900">{{ $opcao['titulo'] }}</span>
                                    <span class="block text-sm text-gray-500">{{ $opcao['ajuda'] }}</span>
                                    @if($opcao['valor'] === \App\Support\VinculoParticipante::CLIENTE)
                                        <select id="alvo-assoc-cliente" class="mt-2 hidden w-full border border-gray-300 rounded text-sm px-2 py-1.5 focus:ring-1 focus:ring-gray-400 focus:outline-none">
                                            <option value="">Selecione o cliente…</option>
                                        </select>
                                    @endif
                                </span>
                            </label>
                        @endforeach
                    </div>

                    <div id="alvo-assoc-finalidade-bloco" class="hidden">
                        <label class="block text-sm font-semibold text-gray-600 mb-1">Finalidade da consulta <span class="text-red-600">*</span></label>
                        <textarea id="alvo-assoc-finalidade" rows="2" maxlength="2000" placeholder="Ex.: análise de contraparte para contrato; diligência do processo nº …"
                                  class="w-full border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400 focus:outline-none"></textarea>
                        <p class="mt-1 text-sm text-gray-500">Pessoa física é dado pessoal (LGPD) — declare a finalidade do tratamento (mín. 10 caracteres).</p>
                    </div>

                    <p id="alvo-assoc-erro" class="hidden rounded px-3 py-2 text-sm" style="background-color:var(--ui-tint-red-bg);color:var(--ui-tint-red-text);"></p>
                </div>

                <div class="flex items-center justify-end gap-2 px-5 py-3 border-t border-gray-200 flex-shrink-0">
                    <button type="button" id="alvo-assoc-cancelar" class="rounded border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-40">Cancelar</button>
                    <button type="button" id="alvo-assoc-confirmar" aria-busy="false" class="rounded bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-800 disabled:opacity-50" disabled>Adicionar alvo</button>
                </div>
            </div>
        </div>
    </div>
</div>
