{{-- Vitrine do catálogo pago, em modal, na página pública.

     ⚠️ O parcial é AUTOSSUFICIENTE (estilo + comportamento vêm junto) porque desde 2026-08-19 ele
     é usado em mais de uma página (`/consulta` e `/precos`). Enquanto o CSS e o IIFE moravam
     inline na `/consulta`, incluir o modal em outra página rendia um `<dialog>` sem estilo e sem
     abrir. Quem incluir o parcial não precisa lembrar de mais nada.

     A LISTA em si não mora aqui: é `partials/catalogo-vitrine`, a mesma peça que a home renderiza
     direto na página. O que este arquivo acrescenta é o invólucro `<dialog>` e o abre/fecha —
     manter duas listas, uma para o modal e outra para a home, divergiria no primeiro slug novo.

     Modal ÚNICO, não um por tipo de documento. Sócio pode ser CPF ou CNPJ (holding no quadro
     societário é o caso comum), então separar em duas janelas obrigava o visitante a adivinhar
     em qual delas está o que ele procura. Aqui a mesma lista filtra: cada fonte aparece uma vez
     e declara quais documentos aceita — o que também tira 41 cartões duplicados do HTML.

     Parâmetros: $id, $fontes (catálogo completo), $totalPj, $totalPf e $semPreco (opcional; a
     home usa true desde 09/12/2026: preço avulso de fonte pública assusta quem ainda não assinou). --}}
@php($semPreco = $semPreco ?? false)
<dialog id="{{ $id }}" class="od-cat-modal" aria-labelledby="{{ $id }}-titulo">
    <header class="od-cat-modal__head">
        <div>
            <h2 id="{{ $id }}-titulo">Consultas disponíveis no catálogo</h2>
            <p>Fontes oficiais que a plataforma consulta por você{{ $semPreco ? '.' : ', com preço por consulta.' }}</p>
        </div>
        <button type="button" class="od-cat-modal__close" data-fechar="{{ $id }}" aria-label="Fechar">&times;</button>
    </header>

    {{-- Sem `$limite`: dentro do modal a lista já nasce inteira — quem abriu a janela do catálogo
         pediu o catálogo. O corte com botão é da home, onde a lista divide a página com o resto. --}}
    @include('landing_page.partials.catalogo-vitrine', [
        'id' => $id,
        'fontes' => $fontes,
        'totalPj' => $totalPj,
        'totalPf' => $totalPf,
        'semPreco' => $semPreco,
    ])

    <footer class="od-cat-modal__foot">
        @if($semPreco)
            <strong>Nos planos, as consultas do dia são de graça, inclusive certidões.</strong>
            <span class="od-cat-modal__foot-resto">Cartórios e fontes de terceiros têm preço próprio, informado antes da consulta. Clicar em qualquer fonte leva ao cadastro.</span>
        @else
            Preço por consulta, cobrado do saldo. Clicar em qualquer fonte leva ao cadastro, 
            a consulta paga acontece dentro da plataforma, com comprovante arquivado.
        @endif
    </footer>
</dialog>

<style>
    /* ── Modal do catálogo ── */
    .od-cat-modal {
        /* Centralização explícita. A folha do agente de usuário centra um `dialog` modal com
           `margin: auto` sobre `inset: 0`, mas basta `max-height` menor que a viewport para o
           bloco encostar no topo em parte dos navegadores. Fixar os quatro lados e devolver o
           `margin: auto` resolve nos dois eixos, sem transform. */
        position: fixed; inset: 0; margin: auto;
        width: min(72rem, 94vw); max-width: 94vw;
        height: fit-content; max-height: 88vh;
        padding: 0; border: 0; border-radius: 14px;
        background: #fff; color: #111827;
        box-shadow: 0 40px 80px -30px rgba(2, 8, 23, .6);
        display: flex; flex-direction: column;
    }
    .od-cat-modal:not([open]) { display: none; }
    .od-cat-modal::backdrop { background: rgba(7, 17, 31, .68); }

    /* Cabeçalho, barra de filtro e rodapé são itens rígidos do flex; só a lista rola. Com
       `position: sticky` o cabeçalho voltava a disputar espaço quando a lista filtrava para
       poucos cartões. A vitrine é o item elástico, e ela mesma vira uma coluna flex para que a
       barra de busca fique parada enquanto os cartões rolam. */
    .od-cat-modal__head, .od-cat-modal__foot { flex: 0 0 auto; }
    .od-cat-modal > .od-cat-vitrine { display: flex; flex-direction: column; flex: 1 1 auto; min-height: 0; }
    .od-cat-modal .od-cat-tools {
        flex: 0 0 auto;
        padding: .9rem 1.5rem; border-bottom: 1px solid #e5e7eb; background: #f8fbff;
    }
    .od-cat-modal .od-cat-vitrine__lista { flex: 1 1 auto; min-height: 0; padding: 1.25rem 1.5rem; overflow-y: auto; }

    .od-cat-modal__head {
        display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem;
        padding: 1.25rem 1.5rem; border-bottom: 1px solid #e5e7eb;
        background: #fff; border-radius: 14px 14px 0 0;
    }
    .od-cat-modal__head h2 { font-size: 1.05rem; font-weight: 700; }
    .od-cat-modal__head p { margin-top: .2rem; font-size: 0.875rem; color: #6b7280; }
    .od-cat-modal__close {
        border: 0; background: transparent; font-size: 1.75rem; line-height: 1;
        color: #6b7280; cursor: pointer; padding: 0 .25rem;
    }
    .od-cat-modal__foot strong { font-weight: 600; }
    .od-cat-modal__foot {
        padding: .9rem 1.5rem; border-top: 1px solid #e5e7eb;
        font-size: 0.875rem; color: #6b7280; background: #f9fafb; border-radius: 0 0 14px 14px;
    }

    /* Celular: o catálogo é a lista. Cabeçalho e rodapé encolhem para a lista ter espaço. */
    @media (max-width: 620px) {
        .od-cat-modal { max-height: 92vh; }
        .od-cat-modal__head { padding: 1rem; }
        .od-cat-modal__head p { display: none; }
        .od-cat-modal .od-cat-tools { padding: .75rem 1rem; }
        .od-cat-modal .od-cat-vitrine__lista { padding: 1rem; }
        .od-cat-modal__foot { padding: .6rem 1rem; font-size: 13px; }
        .od-cat-modal__foot-resto { display: none; }
    }

    /* ── Tema escuro ──
       As regras escuras da vitrine em resources/css/dark-theme.css só valem dentro de
       `.od-home-catalog` (a home). O modal é a mesma vitrine fora dela: sem estas linhas ficava
       branco, com o campo de busca escuro no meio (o campo pega o tema global). Moram aqui, e não
       no dark-theme.css, para valer sem `npm run build`. Mesmas cores da home, em token do tema. */
    [data-theme="dark"] .od-cat-modal { background: var(--ui-surface); color: var(--ui-text); }
    [data-theme="dark"] .od-cat-modal__head { background: var(--ui-surface); border-color: var(--ui-border-soft); }
    [data-theme="dark"] .od-cat-modal__head p,
    [data-theme="dark"] .od-cat-modal__close { color: var(--ui-text-muted); }
    [data-theme="dark"] .od-cat-modal .od-cat-tools,
    [data-theme="dark"] .od-cat-modal__foot {
        background: var(--ui-surface-muted); border-color: var(--ui-border-soft); color: var(--ui-text-muted);
    }
    [data-theme="dark"] .od-cat-modal .od-cat-busca,
    [data-theme="dark"] .od-cat-modal .od-cat-filtros button {
        border-color: var(--ui-border); background: var(--ui-surface); color: var(--ui-text);
    }
    [data-theme="dark"] .od-cat-modal .od-cat-filtros button span,
    [data-theme="dark"] .od-cat-modal .od-cat-card__tag { background: var(--ui-surface-strong); color: var(--ui-text-soft); }
    [data-theme="dark"] .od-cat-modal .od-cat-filtros button[aria-pressed="true"] {
        border-color: #42658b; background: #203752; color: #d9ebff;
    }
    [data-theme="dark"] .od-cat-modal .od-cat-filtros button[aria-pressed="true"] span { background: #315d8d; color: #fff; }
    [data-theme="dark"] .od-cat-modal .od-cat-card {
        border-color: var(--ui-border); background: var(--ui-surface-raised); color: var(--ui-text);
    }
    [data-theme="dark"] .od-cat-modal .od-cat-card:hover,
    [data-theme="dark"] .od-cat-modal .od-cat-card:focus-visible { border-color: var(--ui-action); box-shadow: none; }
    [data-theme="dark"] .od-cat-modal .od-cat-card__preco { color: #a9cdf7; }
    [data-theme="dark"] .od-cat-modal .od-cat-card__nome { color: var(--ui-text); }
    [data-theme="dark"] .od-cat-modal .od-cat-card__docs { color: var(--ui-text-soft); }
    [data-theme="dark"] .od-cat-modal .od-cat-card__marca,
    [data-theme="dark"] .od-cat-modal .od-cat-card__rodape { border-color: var(--ui-border); }
    [data-theme="dark"] .od-cat-modal .od-cat-card p,
    [data-theme="dark"] .od-cat-modal .od-cat-card__categoria,
    [data-theme="dark"] .od-cat-modal .od-cat-contador,
    [data-theme="dark"] .od-cat-modal .od-cat-vazio { color: var(--ui-text-muted); }
    [data-theme="dark"] .od-cat-modal .od-cat-card__tag--alerta { background: #3a2e1a; color: #f1d18b; }
</style>

<script>
    // `<dialog>` nativo: sem biblioteca, com foco preso e Esc já resolvidos pelo navegador.
    //
    // Só o abre/fecha vive aqui. Busca, filtro e contador são do `catalogo-vitrine`, que publica
    // `__odCat.filtrar()` no seu container — este arquivo comanda, não reimplementa.
    (function () {
        var modal = document.getElementById('modal-catalogo');
        if (!modal) { return; }

        var vitrine = modal.querySelector('[data-cat-vitrine]');

        // Este arquivo é um `<script>` inline dentro do `#app`, e o `executarScripts()` do spa.js
        // reexecuta esses blocos a cada render — inclusive no Back, que troca o `#app` pelo
        // snapshot guardado. Dois cuidados vêm daí, e um só não resolve sem o outro:
        //
        // 1. O listener de `document` é registrado UMA vez por aba (`__odCatalogoLigado`). Sem
        //    isso, acumula um a cada volta.
        // 2. Ele não pode fechar sobre `modal`/`vitrine`: essas referências apontam para o DOM
        //    daquele render, e depois de um Back o `<dialog>` que elas guardam já saiu do
        //    documento — `showModal()` nele lança `InvalidStateError`. Por isso cada render
        //    publica a sua instância em `__odCatalogo`, e o listener único sempre fala com a
        //    última.
        //
        // Mesmo padrão do `__coberturaTrfEsc` em `autenticado/consulta/fontes.blade.php`.
        window.__odCatalogo = {
            abrir: function (desejado) {
                // O botão diz com qual filtro abrir; quem aplica é a vitrine, então estado do
                // `aria-pressed` e lista nunca divergem.
                if (vitrine && vitrine.__odCat) { vitrine.__odCat.filtrar(desejado || ''); }
                if (typeof modal.showModal === 'function') { modal.showModal(); }
            },
            fechar: function () { modal.close(); },
            ehOModal: function (alvo) { return alvo === modal; },
        };

        if (! window.__odCatalogoLigado) {
            window.__odCatalogoLigado = true;

            document.addEventListener('click', function (evento) {
                var atual = window.__odCatalogo;
                if (! atual) { return; }

                var abrir = evento.target.closest('[data-abrir="modal-catalogo"]');
                if (abrir) {
                    evento.preventDefault();
                    atual.abrir(abrir.dataset.catAbrirAssunto || abrir.dataset.filtro || '');
                    return;
                }

                var fechar = evento.target.closest('[data-fechar]');
                if (fechar) { atual.fechar(); return; }

                // Clique no backdrop: o alvo é o próprio <dialog>, nunca um filho dele.
                if (atual.ehOModal(evento.target)) { atual.fechar(); }
            });
        }
    })();
</script>
