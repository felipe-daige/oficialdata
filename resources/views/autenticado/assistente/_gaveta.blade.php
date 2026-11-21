{{--
    Gaveta de conversas. Por cima do conteúdo no celular (com véu); fixa ao lado a partir de 1024px.
    A lista vem por fetch de `/app/assistente/conversas` — o Blade entrega a casca, nunca as linhas,
    porque a mesma gaveta é repintada depois de renomear, arquivar e buscar.

    🔴 Visibilidade por CLASSE no `.assistente`, nunca pelo atributo `hidden`: o preflight do Tailwind v4
    traz `[hidden]{display:none!important}`, e o `!important` vencia a regra da gaveta fixa — no desktop
    (>=1024px) ela simplesmente não aparecia, medido em 390/1440 px em 08/11/2026.
--}}
<div class="assistente__veu" data-gaveta-veu></div>
<aside id="assistente-gaveta" class="assistente__gaveta" data-gaveta tabindex="-1" aria-label="Suas conversas">
    <header class="assistente__gaveta-topo">
        <strong>Conversas</strong>
        {{-- Recolher: só no desktop (≥1024px), onde a gaveta é faixa fixa e não tem o X. O ☰ da barra
             volta a aparecer recolhida e é o caminho de volta. --}}
        <button type="button" class="assistente__recolher" data-gaveta-recolher
                aria-controls="assistente-gaveta" aria-expanded="true" aria-label="Recolher conversas">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 4v16"/><path d="M20 12H9m0 0 4-4m-4 4 4 4"/></svg>
        </button>
        <button type="button" data-gaveta-fechar aria-label="Fechar conversas">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
        </button>
    </header>
    <div class="assistente__busca">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
        <label class="assistente__oculto" for="assistente-busca">Buscar conversa pelo título</label>
        <input id="assistente-busca" type="search" data-busca placeholder="Buscar pelo título" maxlength="80" autocomplete="off">
    </div>
    <button type="button" class="assistente__nova" data-nova>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
        Nova conversa
    </button>
    {{-- O rolo leva a lista, o estado e o "carregar mais": soltos fora dele, o botão descolava para o
         rodapé da gaveta, longe do último item. --}}
    <div class="assistente__rolo">
        <div data-lista></div>
        <p class="assistente__lista-estado" data-lista-estado role="status"></p>
        <button type="button" class="assistente__mais" data-mais hidden>Carregar mais</button>
    </div>
    <footer class="assistente__gaveta-pe">
        {{-- Saídas para o resto do app, só existem onde a topbar foi escondida (<1024px): a topbar do
             celular sai da tela com o chat em tela cheia (09/11) e leva junto o hambúrguer dela
             (`#sidebar-open-btn`), que é o único gatilho do menu lateral.
             Lado a lado, e não empilhadas: duas linhas de link azul com "… do OficialData" repetido
             liam como lista de links duplicados e comiam 88px do pé da gaveta (10/11/2026). Rótulo
             curto porque o par cabe em 160px cada num aparelho de 390 — a frase inteira fica no
             `aria-label`. O menu fecha a gaveta antes de abrir: duas gavetas empilhadas não se leem. --}}
        <div class="assistente__saidas">
            <button type="button" class="assistente__saida" data-abrir-menu-app
                    aria-label="Abrir o menu do OficialData">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
                Menu
            </button>
            <a href="{{ route('dashboard') }}" class="assistente__saida" data-link data-no-active
               aria-label="Voltar ao início do OficialData">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M19 12H5m0 0 7-7m-7 7 7 7"/></svg>
                Início
            </a>
        </div>
        <span>{{ $atorNome ?? 'Você' }}</span>
        <span>{{ $mensagensHoje ?? 0 }} de {{ $mensagensTeto ?? 0 }} mensagens hoje</span>
    </footer>
</aside>

<x-modal id="assistente-excluir" titulo="Excluir conversa">
    <p class="text-sm" style="color: var(--ui-text-soft, #374151);">
        Ela sai da sua lista e não abre mais. As mensagens continuam guardadas no sistema; para apagar
        de vez, use o Centro de Privacidade.
    </p>
    <p class="mt-3 text-sm font-semibold" data-excluir-nome></p>
    <div class="mt-4 flex flex-col gap-2 sm:flex-row sm:justify-end">
        <button type="button" class="assistente__botao-secundario"
                onclick="document.getElementById('assistente-excluir').classList.add('hidden')">Manter na lista</button>
        <button type="button" class="assistente__botao-perigo" data-excluir-confirmar>Excluir da lista</button>
    </div>
</x-modal>
