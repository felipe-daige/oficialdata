@php
    /**
     * Campo de segredo que se vê de novo sob demanda: token da API, segredo do webhook.
     *
     * 🔴 Nasce MASCARADO pelo servidor e o texto NUNCA vem neste HTML. "Mostrar" e "Copiar" pedem
     * o texto ao `data-revelar-url` do `[data-revelavel-raiz]` mais próximo (POST, senha confirmada
     * nos últimos 15 min); o script da tela desenha por 30 s ou manda direto para a área de
     * transferência. docs/plataforma/api/tela-tokens.md §3.
     *
     * @param string $mascara    o que aparece no lugar do segredo
     * @param string $rotulo     o que ele é, para leitor de tela ("Token ERP")
     * @param bool   $habilitado false desliga os dois botões (token só com hash)
     */
    $habilitado = $habilitado ?? true;
@endphp
<div class="tk-campo" data-revelavel-campo>
    <code class="tk-campo__texto" data-revelavel-texto data-mascara="{{ $mascara }}"
          aria-label="{{ $rotulo }}" aria-live="polite">{{ $mascara }}</code>
    <div class="tk-campo__acoes">
        <button type="button" class="tk-botao tk-botao--campo" data-revelavel-acao="mostrar"
                aria-pressed="false" @disabled(! $habilitado)>
            <svg data-icone="mostrar" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>
            </svg>
            <svg data-icone="ocultar" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display: none;">
                <path d="M3 3l18 18"/><path d="M10.6 5.1A10.8 10.8 0 0 1 12 5c6.5 0 10 7 10 7a17.6 17.6 0 0 1-3.2 4.1"/>
                <path d="M6.6 6.6C3.8 8.4 2 12 2 12s3.5 7 10 7a10.6 10.6 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>
            </svg>
            <span data-rotulo>Mostrar</span>
        </button>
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
