<section class="tjsp-documentos" aria-label="Identidade das partes descobertas">
    <h2>Confirme o vínculo de cada documento</h2>
    <p>Um nome ou documento mascarado é apenas um indício. A confirmação vale somente para o documento escolhido; a posição na ação precisa de prova própria.</p>
    @foreach($processo->documentosDescobertos as $vinculo)
        <article class="tjsp-documentos__item" data-tjsp-vinculo="{{ $vinculo->id }}">
            <div><strong class="tjsp-documentos__numero">{{ \App\Support\Documento::formatar($vinculo->documento) }}</strong>
                <p data-tjsp-identidade>{{ match($vinculo->identidade) { 'confirmada' => 'Identidade confirmada', 'descartada' => 'Vínculo descartado', default => 'Identidade pendente' } }}</p>
                @php
                    $papeisPublicados = collect((array) $vinculo->evidencias)
                        ->filter(fn ($prova) => is_array($prova) && !empty($prova['papel_documental']) && in_array((int) ($prova['grau'] ?? 0), [1, 2], true))
                        ->map(fn ($prova) => $prova['grau'].'º grau: '.$prova['papel_documental'])->unique();
                @endphp
                <p>{{ $papeisPublicados->isEmpty() ? 'Polo não comprovado para este documento.' : 'Papéis publicados — '.$papeisPublicados->implode('; ').'.' }}</p>
            </div>
            <div class="tjsp-documentos__acoes">
                <button type="button" data-tjsp-decisao="sim" data-processo="{{ $processo->id }}" data-vinculo="{{ $vinculo->id }}">Confirmar vínculo</button>
                <button type="button" data-tjsp-decisao="nao" data-processo="{{ $processo->id }}" data-vinculo="{{ $vinculo->id }}">Descartar vínculo</button>
            </div>
            <p class="tjsp-documentos__feedback" data-tjsp-feedback aria-live="polite"></p>
        </article>
    @endforeach
</section>
<link rel="stylesheet" href="{{ asset('css/tjsp-vigilancia.css') }}?v={{ filemtime(public_path('css/tjsp-vigilancia.css')) }}">
<script src="{{ asset('js/tjsp-conferencia.js') }}?v={{ filemtime(public_path('js/tjsp-conferencia.js')) }}" defer></script>
