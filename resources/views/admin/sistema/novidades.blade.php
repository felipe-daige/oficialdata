{{--
    Gaveta novidades: a lista de /app/admin/novidades. Publicar e excluir postam nas rotas de lá com
    _gaveta=novidades; editar e escrever abrem o editor (?novidade=<id> ou ?novidade=nova).
--}}
@component('admin.partials.gaveta', ['id' => 'novidades', 'titulo' => 'Novidades', 'icone' => 'estrela', 'larga' => true])
    <p class="adm-nota">Publicada, a novidade aparece no foguete de todo mundo e conta no badge por {{ \App\Models\Novidade::JANELA_BADGE_DIAS }} dias. Rascunho fica só aqui.</p>
    @forelse ($novidades['novidades'] as $itemNovidade)
        <section class="bloco adm-item">
            <div class="adm-acoes">
                <span class="chip adm-chip-texto {{ $itemNovidade->publicada ? 'ok' : 'ci' }}">{{ $itemNovidade->publicada ? 'Publicada' : 'Rascunho' }}</span>
                <span class="chip adm-chip-texto az">{{ $itemNovidade->tipo_rotulo }}</span>
            </div>
            <h3>{{ $itemNovidade->titulo }}</h3>
            <p>{{ $itemNovidade->resumo }}</p>
            @if ($itemNovidade->url)
                <p class="rt">Saiba mais: {{ $itemNovidade->url }}</p>
            @endif
            <p class="rt">{{ implode('. ', array_filter([
                'Escrita por '.($itemNovidade->criadoPor?->name ?? '-').' em '.$itemNovidade->created_at->format('d/m/Y'),
                $itemNovidade->publicada ? 'Publicada em '.\App\Support\HoraBr::de($itemNovidade->publicado_em).', '.$itemNovidade->leitores_count.' '.($itemNovidade->leitores_count === 1 ? 'leitura' : 'leituras') : null,
            ])) }}.</p>
            <div class="adm-acoes">
                <a class="odBotao" href="{{ route('app.admin.sistema', ['novidade' => $itemNovidade->id]) }}">Editar</a>
                <form method="post" action="{{ route('app.admin.novidades.publicar', $itemNovidade) }}">
                    @csrf
                    <input type="hidden" name="_gaveta" value="novidades">
                    <button type="submit" class="odBotao">{{ $itemNovidade->publicada ? 'Despublicar' : 'Publicar' }}</button>
                </form>
                <form method="post" action="{{ route('app.admin.novidades.destroy', $itemNovidade) }}" data-confirmar="Excluir esta novidade? A ação não tem volta.">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="_gaveta" value="novidades">
                    <button type="submit" class="odBotao perigo">Excluir</button>
                </form>
            </div>
        </section>
    @empty
        <p class="vazio">Nenhuma novidade escrita ainda. O foguete fica sem badge até a primeira publicação.</p>
    @endforelse
    @slot('rodape')
        <a class="odBotao principal" href="{{ route('app.admin.sistema', ['novidade' => 'nova']) }}">Nova Novidade</a>
    @endslot
@endcomponent
