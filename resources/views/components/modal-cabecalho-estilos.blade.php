{{-- CSS do cabeçalho canônico de modal (`.mc-*`). O `x-modal-cabecalho` já inclui; modal montado
     à mão cujo JS preenche título/rótulo por `data-*` (admin, catálogo) usa as classes direto e
     inclui esta peça. `@once`: sai uma vez por página. --}}
@once
    <style>
        .mc-caixa { border-radius: 16px 16px 0 0; overflow: hidden; }
        .mc-caixa--centro { max-width: 480px; border-radius: 12px; }
        .mc-topo { flex-shrink: 0; background-color: var(--ui-action-solido, #1e4679); padding: 10px 16px 16px; }
        .mc-topo--sem-alca { padding-top: 16px; }
        .mc-alca { display: block; width: 40px; height: 4px; border-radius: 2px; background: rgba(255,255,255,.45); margin: 0 auto 10px; }
        .mc-linha { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; }
        /* Só o título (sem rótulo nem subtítulo): centra no X, senão sobra vão embaixo do texto. */
        .mc-linha:has(> div > .mc-titulo:only-child) { align-items: center; }
        .mc-rotulo { font-size: 12px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: #bfd4ec; }
        .mc-titulo { margin: 0; font-size: 18px; font-weight: 700; line-height: 1.3; color: #fff; word-break: break-word; }
        .mc-rotulo + .mc-titulo { margin-top: 4px; }
        .mc-subtitulo { margin-top: 4px; font-size: 14px; line-height: 1.5; color: #bfd4ec; }
        .mc-x { flex-shrink: 0; width: 44px; height: 44px; display: inline-flex; align-items: center; justify-content: center; border: 1px solid rgba(255,255,255,.3); border-radius: 8px; color: #fff; background: transparent; cursor: pointer; transition: background-color .15s; }
        .mc-x:hover { background: rgba(255,255,255,.1); }
        .mc-x:focus-visible { outline: 2px solid #fff; outline-offset: 2px; }
        @media (min-width: 640px) {
            .mc-caixa { border-radius: 12px; }
            .mc-topo { padding: 18px 24px; }
            .mc-alca { display: none; }
            .mc-titulo { font-size: 20px; }
        }
    </style>
@endonce
