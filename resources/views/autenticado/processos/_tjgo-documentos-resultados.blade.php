@if($resultado === null)
    <p class="text-base mt-3">A origem não confirmou o acesso aos documentos. Isso não comprova ausência de arquivos.</p>
@elseif($movimento === null)
    <p class="text-sm mt-3">Escolha uma movimentação para conferir os arquivos públicos disponíveis. O acesso é verificado novamente antes de cada download.</p>
    @if(empty($resultado['movimentos']))
        <p class="text-base mt-3">Não foram identificados links de documentos nesta ficha pública.</p>
    @else
        <label for="tjgo-movimento-{{ $processo->id }}" class="block text-sm font-semibold mt-3">Movimentação</label>
        <select id="tjgo-movimento-{{ $processo->id }}" data-tjgo-movimento class="w-full rounded px-3 py-2 text-base mt-2" style="color:var(--ui-text);background-color:var(--ui-surface);border:1px solid var(--ui-border);min-height:44px">
            @foreach($resultado['movimentos'] as $item)
                <option value="{{ $item['id'] }}">{{ $item['evento'] }} · {{ $item['titulo'] }}</option>
            @endforeach
        </select>
        <button type="button" onclick="carregarDocumentosTjgo(this, this.closest('[data-tjgo-publicacoes]').querySelector('[data-tjgo-movimento]').value)" class="mt-3 px-4 py-2 rounded text-sm font-semibold" style="background-color:var(--ui-action-solido);color:#fff">Consultar arquivos</button>
    @endif
@else
    <button type="button" onclick="carregarDocumentosTjgo(this)" class="mt-3 px-4 py-2 rounded text-sm font-semibold" style="border:1px solid var(--ui-border);color:var(--ui-text)">Escolher outra movimentação</button>
    @forelse($resultado['documentos'] as $documento)
        <article class="mt-3 pt-3" style="border-top:1px solid var(--ui-border);overflow-wrap:anywhere">
            <h3 class="text-base font-semibold">{{ $documento['nome'] }}</h3>
            <p class="text-sm mt-1">{{ $documento['tipo'] }}</p>
            @if(empty($documento['formatos']))
                <p class="text-sm mt-2">Este formato ainda não está disponível para download.</p>
            @endif
            <div class="flex flex-wrap gap-3 mt-3">
                @foreach($documento['formatos'] as $formato)
                    <a href="{{ route('app.processos.documento-tjgo', ['id' => $processo->id, 'movimento' => $movimento, 'arquivo' => $documento['id'], 'formato' => $formato]) }}" class="px-4 py-2 rounded text-sm font-semibold" style="border:1px solid var(--ui-border);color:var(--ui-text);min-height:44px">{{ ['pdf' => 'PDF com selo', 'html' => 'Original HTML', 'recibo' => 'Recibo de assinatura'][$formato] }}</a>
                @endforeach
            </div>
        </article>
    @empty
        <p class="text-base mt-3">A origem não disponibilizou arquivos públicos válidos e acessíveis nesta movimentação. Documentos restritos não são exibidos.</p>
    @endforelse
    <p class="text-sm mt-3">O PDF com selo é uma reprodução da origem; o original assinado pode estar no recibo. O download não inclui validação da cadeia certificadora ou da revogação.</p>
@endif
