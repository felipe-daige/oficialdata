@if(!$confirmado)
    <p class="text-base mt-3 leading-relaxed">A origem não confirmou uma relação de publicações para esta página. Isso não comprova ausência de atos; confira também o portal oficial.</p>
@else
    <p class="text-sm mt-3">Página {{ $pagina }} de {{ $paginas }} · {{ count($publicacoes) }} {{ count($publicacoes) === 1 ? 'publicação nesta página' : 'publicações nesta página' }}</p>
    @foreach($publicacoes as $publicacao)
        <article class="mt-3 pt-3" style="border-top:1px solid var(--ui-border);overflow-wrap:anywhere">
            <h3 class="text-base font-semibold">{{ $publicacao['tipo'] }}</h3>
            <p class="text-sm mt-1">Publicado em {{ $publicacao['publicado_em_origem'] }} · {{ $publicacao['unidade'] }}</p>
            <p class="text-sm mt-1">Magistrado: {{ $publicacao['magistrado'] }}</p>
            <details class="mt-2">
                <summary class="text-sm font-semibold">Ler texto publicado</summary>
                <p class="text-base leading-relaxed mt-2" style="white-space:pre-wrap">{{ $publicacao['texto_relacao'] }}</p>
            </details>
        </article>
    @endforeach
    <nav aria-label="Páginas de publicações" class="flex flex-wrap gap-3 mt-4">
        @if($pagina > 1)
            <button type="button" onclick="carregarPublicacoesTjgo(this, {{ $pagina - 1 }})" class="px-4 py-2 rounded text-sm font-semibold" style="border:1px solid var(--ui-border);color:var(--ui-text)">Página anterior</button>
        @endif
        @if($pagina < $paginas)
            <button type="button" onclick="carregarPublicacoesTjgo(this, {{ $pagina + 1 }})" class="px-4 py-2 rounded text-sm font-semibold" style="border:1px solid var(--ui-border);color:var(--ui-text)">Próxima página</button>
        @endif
    </nav>
@endif
