@if(\App\Services\Consultas\Cartorio\MatriculaCopiaLeitura::aceitaFonte($fonteMatricula ?? ''))
    @once
        <style>
            .matricula-copia-leitura summary { min-height:44px; padding:10px 4px; cursor:pointer; }
            .matricula-copia-leitura a.auth-control { min-height:44px; height:auto; padding:10px 12px; }
            .matricula-copia-leitura summary:hover, .matricula-copia-leitura a:hover { text-decoration:underline; }
            .matricula-copia-leitura :is(summary,a):focus-visible { outline:2px solid var(--ui-focus); outline-offset:3px; }
        </style>
    @endonce
    <details class="matricula-copia-leitura w-full rounded border p-3 text-sm" style="border-color:var(--ui-border);background:var(--ui-surface);color:var(--ui-text)">
        <summary class="font-semibold" style="color:var(--ui-text)">Opção de leitura do PDF</summary>
        <p class="mt-2 text-sm" style="color:var(--ui-text-soft)">Baixe uma cópia sem a tarja diagonal de consulta. A marca da ONR e o rodapé com a data são preservados. Continua sendo uma visualização, sem valor de certidão.</p>
        <a href="{{ $urlMatricula }}?remover_tarja_consulta=1" target="_blank" rel="noopener noreferrer"
           class="auth-control mt-3 inline-flex w-full items-center justify-center rounded border px-3 text-center text-sm font-semibold sm:w-auto"
           style="border-color:var(--ui-border);background:var(--ui-surface);color:var(--ui-text)"
           data-matricula-copia-leitura>Baixar cópia sem a tarja</a>
    </details>
@endif
