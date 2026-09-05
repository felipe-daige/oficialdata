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
    <div class="motion-painel bg-white rounded border border-gray-300 w-full max-w-md"
         role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-titulo"
         style="box-shadow: 0 10px 25px rgba(0,0,0,0.15);">
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-200 bg-gray-50">
            <h3 id="{{ $id }}-titulo" class="text-[11px] font-semibold text-gray-600 uppercase tracking-widest">{{ $titulo }}</h3>
            <button type="button" aria-label="Fechar"
                    class="motion-pressiona text-gray-400 hover:text-gray-700 text-xl leading-none"
                    onclick="document.getElementById('{{ $id }}').classList.add('hidden')">&times;</button>
        </div>
        <div class="p-4">
            {{ $slot }}
        </div>
    </div>
</div>
