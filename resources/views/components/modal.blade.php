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
@once
    <script>
        // O `onkeydown` da caixa só dispara com o foco DENTRO dela, e nada a foca ao abrir — o Esc
        // era só promessa de comentário. Listener em `document`, flag GLOBAL porque o SPA reinjeta
        // a view sem recarregar a página. Fecha a caixa curta mais recente do DOM, e sai de cena
        // quando há painel-modal aberto por cima — o Esc daquele é do `x-modal-painel`.
        if (!window.__modalCurtoEscLigado) {
            window.__modalCurtoEscLigado = true;
            document.addEventListener('keydown', function (e) {
                if (e.key !== 'Escape') return;
                if (document.querySelector('[data-trava-scroll]:not(.hidden)')) return;

                const abertos = document.querySelectorAll('[data-modal-curto]:not(.hidden)');
                if (!abertos.length) return;

                abertos[abertos.length - 1].classList.add('hidden');
            });
        }
    </script>
@endonce
<div id="{{ $id }}" data-modal-curto
     class="motion-modal hidden fixed inset-0 z-50 flex items-center justify-center px-4"
     style="background-color: rgba(0,0,0,0.5);"
     onclick="if(event.target===this)this.classList.add('hidden')"
     onkeydown="if(event.key==='Escape')this.classList.add('hidden')"
     tabindex="-1">
    {{-- Cabeçalho canônico (`x-modal-cabecalho`); caixa centralizada também no celular, sem alça. --}}
    <div class="motion-painel mc-caixa mc-caixa--centro bg-white w-full max-w-md"
         role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-titulo"
         style="box-shadow: 0 20px 50px rgba(15, 23, 42, 0.28);">
        <x-modal-cabecalho :titulo="$titulo" :titulo-id="$id.'-titulo'" :alca="false"
                           fechar="document.getElementById('{{ $id }}').classList.add('hidden')" />
        <div class="p-4">
            {{ $slot }}
        </div>
    </div>
</div>
