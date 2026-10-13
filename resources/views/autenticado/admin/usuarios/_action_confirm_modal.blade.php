@php
    $adminActionConfirmMode = $adminActionConfirmMode ?? 'fixed';
    $adminActionConfirmId = $adminActionConfirmId ?? 'admin-action-confirm-'.uniqid();
    $adminActionConfirmTitleId = $adminActionConfirmId.'-title';
    $adminActionConfirmDescId = $adminActionConfirmId.'-desc';
    $adminActionConfirmClasses = $adminActionConfirmMode === 'absolute'
        ? 'absolute inset-0 hidden items-center justify-center p-2 sm:px-4 sm:py-6'
        : 'fixed inset-0 hidden items-center justify-center p-2 sm:px-4 sm:py-6';
@endphp

<div
    id="{{ $adminActionConfirmId }}"
    class="{{ $adminActionConfirmClasses }}"
    style="z-index:90; background-color:rgba(17,24,39,.62)"
    role="dialog"
    aria-modal="true"
    aria-labelledby="{{ $adminActionConfirmTitleId }}"
    aria-describedby="{{ $adminActionConfirmDescId }}"
    data-admin-action-confirm
>
    <x-modal-cabecalho-estilos />
    <div class="admin-modal-panel mc-caixa mc-caixa--centro w-full max-w-xl max-h-[calc(100dvh-1rem)] bg-white shadow-2xl flex flex-col">
        {{-- Cabeçalho canônico (`.mc-*`, ver x-modal-cabecalho). Rótulo, título e descrição são
             preenchidos pelo admin-usuarios-acoes.js pelos `data-*` — não trocar os atributos. --}}
        <div class="mc-topo mc-topo--sem-alca">
            <div class="mc-linha">
                <div class="min-w-0">
                    <p class="mc-rotulo" data-admin-action-confirm-kicker>Ação administrativa</p>
                    <h3 id="{{ $adminActionConfirmTitleId }}" class="mc-titulo" data-admin-action-confirm-title>Confirmar ação?</h3>
                    <p id="{{ $adminActionConfirmDescId }}" class="mc-subtitulo" data-admin-action-confirm-desc>
                        Revise os dados antes de aplicar a alteração.
                    </p>
                </div>
                <button type="button" class="mc-x" aria-label="Fechar" data-admin-action-confirm-close>
                    <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>
        </div>

        <div data-mp-corpo class="px-4 sm:px-5 py-4 space-y-4 overflow-y-auto">
            <div class="rounded border border-gray-200 bg-gray-50 p-3 text-sm text-gray-700">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <p class="text-sm font-semibold text-gray-600">ID</p>
                        <p class="mt-0.5 font-mono font-semibold text-gray-900" data-admin-action-confirm-user-id>—</p>
                    </div>
                    <div class="sm:col-span-2 min-w-0">
                        <p class="text-sm font-semibold text-gray-600">Conta</p>
                        <p class="mt-0.5 truncate font-semibold text-gray-900" data-admin-action-confirm-user-name>—</p>
                        <p class="truncate text-gray-500" data-admin-action-confirm-user-email>—</p>
                    </div>
                </div>
            </div>

            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm font-semibold text-gray-600">Resumo da alteração</p>
                <dl class="mt-2 space-y-2 text-sm" data-admin-action-confirm-summary></dl>
            </div>

            <div
                class="rounded border p-3 text-sm hidden"
                style="border-color:var(--ui-tint-amber-border); background-color:var(--ui-tint-amber-bg); color:var(--ui-tint-amber-text)"
                data-admin-action-confirm-warning
            ></div>
        </div>

        <div class="px-4 sm:px-5 py-3 sm:py-4 border-t border-gray-200 bg-gray-50 flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
            <button
                type="button"
                class="px-4 py-2.5 rounded border border-gray-300 bg-white text-sm font-semibold text-gray-700 hover:bg-gray-100"
                data-admin-action-confirm-close
            >
                Revisar campos
            </button>
            <button
                type="button"
                class="px-4 py-2.5 rounded text-white text-sm font-semibold hover:opacity-90 disabled:opacity-40 disabled:cursor-wait"
                style="background-color:#1e4679"
                data-admin-action-confirm-submit
            >
                Confirmar
            </button>
        </div>
    </div>
</div>
