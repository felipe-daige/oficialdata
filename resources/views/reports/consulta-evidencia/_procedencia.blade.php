@if($procedencia->isNotEmpty())
    <div class="secao">
        <div class="secao-header">Procedência — endereços consultados na origem</div>
        <div class="secao-body">
            @foreach($procedencia as $pagina)
                @php
                    $params = collect($pagina['params'] ?? [])
                        ->filter(fn ($v) => trim((string) $v) !== '')
                        ->map(fn ($v, $k) => $k.'='.$v)->implode(' · ');
                @endphp
                <div class="evidencia-procedencia">
                    <div class="evidencia-lista-titulo">{{ trim((string) ($pagina['titulo'] ?? '')) !== '' ? $pagina['titulo'] : 'Página da origem' }}</div>
                    <div class="mono evidencia-url">{{ $pagina['metodo'] ?? '' }} {{ $pagina['url'] ?? '' }}</div>
                    @if($params !== '')<div class="evidencia-nota mono">{{ $params }}</div>@endif
                    <div class="evidencia-nota">
                        HTTP {{ $pagina['http'] ?? '—' }}
                        @if(!empty($pagina['bytes'])) · {{ number_format((int) $pagina['bytes'], 0, ',', '.') }} bytes @endif
                    </div>
                    <div class="evidencia-legenda">Impressão digital dos bytes recebidos (SHA-256)</div>
                    <div class="mono evidencia-hash">{{ $pagina['sha256'] ?? '—' }}</div>
                </div>
            @endforeach
            <p class="evidencia-nota">
                O SHA-256 identifica os bytes que a origem devolveu. A página arquivada junto a esta
                consulta produz exatamente esse valor — é o que permite conferir, depois, que a imagem
                e a tabela acima saíram dela.
            </p>
        </div>
    </div>
@endif
