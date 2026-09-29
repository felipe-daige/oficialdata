@props(['id', 'titulo' => ''])
{{--
    Caixa CURTA do design system: aviso, confirmação de uma linha, menu de export. Conteúdo que
    cabe de uma vez, sem rolagem e sem rodapé de compromisso.

    ⚠️ Para o modal que pede uma DECISÃO (formulário, lista, preço e botão que executa) o esqueleto
    canônico é o `modal-painel`: faixa navy, corpo rolável e rodapé fixo, folha no celular. Sem ele
    o conteúdo passa da viewport e o botão que executa sai da tela — medido no 390px em 2026-09-02.

    Modal padrão do design system. Cache-robusto: abre/fecha por onclick inline
    togglando `hidden` — sem dependência de JS-file (imune ao cache de 1h do bi.js
    e afins). Abrir: onclick="document.getElementById('ID').classList.remove('hidden')".
    Fechar: × no header, clique no overlay, ou tecla Esc.

    O movimento entra por CSS puro (`.motion-modal` / `.motion-painel` em `motion.css`, via
    `@starting-style` + `allow-discrete`) justamente para não tocar neste contrato: continua
    sendo um `classList.toggle('hidden')`, e navegador sem suporte abre seco como antes.
--}}
<div id="{{ $id }}"
     class="motion-modal hidden fixed inset-0 z-50 flex items-center justify-center px-4"
     style="background-color: rgba(0,0,0,0.5);"
     onclick="if(event.target===this)this.classList.add('hidden')"
     onkeydown="if(event.key==='Escape')this.classList.add('hidden')"
     tabindex="-1">
    {{-- Cabeçalho no padrão do `modal-painel` (2026-09-29): faixa navy, título 18px, X de 44px com
         borda, cantos 12px. --}}
    <div class="motion-painel bg-white w-full max-w-md overflow-hidden"
         role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-titulo"
         style="border-radius: 12px; box-shadow: 0 20px 50px rgba(15, 23, 42, 0.28);">
        <div class="flex items-center justify-between gap-3" style="background-color: var(--ui-action); padding: 14px 16px 14px 20px">
            <h3 id="{{ $id }}-titulo" class="min-w-0" style="font-size: 18px; font-weight: 700; line-height: 1.3; color: #fff; word-break: break-word">{{ $titulo }}</h3>
            <button type="button" aria-label="Fechar"
                    class="motion-pressiona shrink-0 inline-flex items-center justify-center"
                    style="width: 44px; height: 44px; border: 1px solid rgba(255,255,255,.3); border-radius: 8px; color: #fff"
                    onclick="document.getElementById('{{ $id }}').classList.add('hidden')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/>
                </svg>
            </button>
        </div>
        <div class="p-4">
            {{ $slot }}
        </div>
    </div>
</div>
