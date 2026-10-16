@php
    /**
     * Campo de segredo que se copia de novo sob demanda: token da API, segredo do webhook.
     *
     * 🔴 Nasce MASCARADO pelo servidor e o texto NUNCA vem neste HTML. "Copiar" pede o texto ao
     * `data-revelar-url` do `[data-revelavel-raiz]` mais próximo (POST, senha confirmada nos últimos
     * 15 min) e o manda direto para a área de transferência; só se o navegador recusar a cópia o
     * texto aparece por 30 s, para copiar à mão. docs/plataforma/api/tela-tokens.md §3.
     *
     * Sem botão "Mostrar" desde 2026-10-16 (pedido do Felipe): copiar é o que o dono precisa, e o
     * segredo não chega a ser desenhado na tela.
     *
     * @param string $mascara    o que aparece no lugar do segredo
     * @param string $rotulo     o que ele é, para leitor de tela ("Token ERP")
     * @param bool   $habilitado false desliga o botão (token só com hash)
     */
    $habilitado = $habilitado ?? true;
@endphp
<div class="tk-campo" data-revelavel-campo>
    <code class="tk-campo__texto" data-revelavel-texto data-mascara="{{ $mascara }}"
          aria-label="{{ $rotulo }}" aria-live="polite">{{ $mascara }}</code>
    <div class="tk-campo__acoes">
        <button type="button" class="tk-botao tk-botao--campo" data-revelavel-acao="copiar" @disabled(! $habilitado)>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>
            </svg>
            <span data-rotulo>Copiar</span>
        </button>
    </div>
</div>
<p class="tk-legenda" data-revelavel-legenda hidden>
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex: none;">
        <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
    </svg>
    <span data-revelavel-legenda-texto></span>
</p>
