{{--
    Painel de código da doc de API — o "lado direito" do padrão de documentação.

    É incluído DUAS vezes na mesma página de propósito: grudado na coluna da direita a partir de
    `xl`, e inline no fluxo abaixo disso. A alternativa (um painel só, movido por `order`) empurraria
    o código para DEPOIS de ~4.000px de prosa no tablet — que é justamente onde ele deixa de servir.
    Nenhum dos dois usa `id`, então a duplicação não colide; o JS varre por `data-*`.

    Contrato: $curl, $curlHtml, $respostaJson, $respostaHtml, $grudado (bool).

    As cores saem por `var(--api-*, #hex)`: o hex é o DANFE da área logada e continua sendo o que
    pinta ali (nenhum token é declarado naquele host), enquanto a doc pública repinta o painel pela
    paleta dela em `api_docs/partials/estilo.blade.php`. Sem isto o painel ficava azul-marinho no
    meio de um documento de tom teal — dois escuros de família diferente encostados.
--}}
<div class="rounded overflow-hidden border" style="background-color: var(--api-codigo-bg, #0f172a); border-color: var(--api-codigo-borda, #1e293b)"
     data-painel-codigo>

    <div class="flex items-center gap-1 px-2 py-1.5 border-b" style="border-color: var(--api-codigo-borda, #1e293b); background-color: var(--api-codigo-cabecalho, #131f36)">
        <button type="button" data-aba-codigo="curl"
                class="text-[11px] font-semibold rounded px-2 py-1 transition-colors">Requisição</button>
        <button type="button" data-aba-codigo="resposta"
                class="text-[11px] font-semibold rounded px-2 py-1 transition-colors">Resposta</button>
        <button type="button" data-copiar-ativo data-copiar="{{ $curl }}"
                class="ml-auto text-[11px] font-semibold text-slate-400 hover:text-white border rounded px-2 py-1 transition-colors"
                style="border-color: var(--api-codigo-borda-forte, #334155)">Copiar</button>
    </div>

    {{-- `max-h` + rolagem interna: grudado, o painel não pode passar da viewport, senão o fim do
         JSON fica inalcançável enquanto a página rola por baixo dele. --}}
    <div data-pane-codigo="curl"
         class="overflow-auto {{ $grudado ? 'max-h-[calc(100vh-13rem)]' : 'max-h-[26rem]' }}">
        <pre class="text-[11.5px] leading-relaxed font-mono text-slate-100 p-3 whitespace-pre-wrap break-words"><code>{!! $curlHtml !!}</code></pre>
    </div>

    <div data-pane-codigo="resposta" style="display: none"
         class="overflow-auto {{ $grudado ? 'max-h-[calc(100vh-13rem)]' : 'max-h-[26rem]' }}">
        <pre class="text-[11.5px] leading-relaxed font-mono text-slate-100 p-3 whitespace-pre-wrap break-words"><code>{!! $respostaHtml !!}</code></pre>
    </div>

    <p class="text-[11px] leading-relaxed text-slate-400 px-3 py-2 border-t" style="border-color: var(--api-codigo-borda, #1e293b)">
        O HTTP é sempre <code class="font-mono text-slate-200">200</code> quando a requisição chegou.
        O resultado real está em <code class="font-mono text-slate-200">code</code>, no corpo — trate
        <code class="font-mono text-slate-200">code</code>, nunca o status.
    </p>
</div>
