{{-- ═══════════════════════════════════════════════════════════════════════════════════════════
     Linha visual dos modais de decisão — a que o Felipe aprovou em 2026-09-17 olhando os modais de
     `/app/processos` ("Cobertura e limites", "Buscar por CPF/CNPJ", "Buscar por número CNJ").

     Existe como COMPONENTE porque a alternativa é o que está lá: o mesmo bloco de regras repetido
     por `id`, em cada modal, livre para divergir. Aqui o gancho é o atributo `data-modal-linha` no
     esqueleto `x-modal-painel`, que repassa o bag de atributos para a raiz.

     ⚠️ Tag de componente NÃO se escreve com os sinais de menor/maior aqui dentro — nem em comentário
     Blade, nem em comentário de CSS: o compilador casa a tag por regex antes de qualquer comentário,
     abre um componente sem fechamento e a view inteira morre em "unexpected end of file".

     🔴 CSS inline (`<style>`), não `resources/css/`: classe/regra nova em folha do Tailwind só
     existe depois de `npm run build`, e classe ausente falha em SILÊNCIO.

     Cor fixa só onde o fundo é o navy sólido (a faixa) — o resto vem de token, para o dark mode
     seguir junto sem uma segunda paleta.
     ═══════════════════════════════════════════════════════════════════════════════════════════ --}}
@once
<style>
    /* ── Faixa navy: título grande, X de 44px ── */
    [data-modal-linha] > div > div:first-child { padding: 18px 24px; background-color: var(--ui-action-solido) !important; }
    [data-modal-linha] > div > div:first-child h2 { font-size: 24px; line-height: 1.25; }
    [data-modal-linha] > div > div:first-child h2 + p { margin-top: 6px; color: #d4e2f3 !important; }
    [data-modal-linha] > div > div:first-child button {
        width: 44px; height: 44px; margin: 0; cursor: pointer;
        border: 1px solid #ffffff45; border-radius: 6px; color: #ffffff !important;
    }
    [data-modal-linha] > div > div:first-child button:disabled { opacity: .4; cursor: not-allowed; }

    /* ── Sem rolagem POR DENTRO do card (pedido explícito do Felipe) ──
       Quem rola é o fundo, e o card inteiro desce junto. `margin: auto` no filho de um flex que
       rola centraliza quando cabe e encosta no topo quando não cabe; só `align-items: center`
       cortaria o topo do card, sem jeito de alcançar. --*/
    [data-modal-linha] { overflow-y: auto; overscroll-behavior: contain; align-items: flex-start !important; }
    [data-modal-linha] > div { max-height: none !important; overflow: visible !important; margin: auto 0; }
    [data-modal-linha] > div > div:nth-child(2) { overflow: visible !important; flex: none; }
    @media (min-width: 640px) { [data-modal-linha] > div { margin: auto; } }

    /* ── Rodapé: resumo/aviso à esquerda, ações à direita ── */
    [data-modal-linha] .modal-linha-acoes { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 12px 32px; align-items: center; }
    [data-modal-linha] .modal-linha-botoes { display: flex; align-items: center; gap: 8px; }
    [data-modal-linha] .modal-linha-botoes button { cursor: pointer; }

    /* ── Passo numerado das colunas ── */
    [data-modal-linha] .modal-linha-passo {
        width: 24px; height: 24px; border-radius: 50%; background: var(--ui-action-solido);
        color: #ffffff; font-size: 14px; font-weight: 700;
        display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;
    }

    @media (max-width: 767px) {
        [data-modal-linha] > div > div:first-child { padding: 16px; }
        [data-modal-linha] > div > div:first-child h2 { font-size: 20px; }
        [data-modal-linha] .modal-linha-acoes { grid-template-columns: minmax(0, 1fr); }
    }
</style>
@endonce
