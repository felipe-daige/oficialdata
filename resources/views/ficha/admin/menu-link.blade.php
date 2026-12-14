<a href="{{ route('ficha.admin.'.$chave) }}" @if ($adminAba === $chave) aria-current="page" @endif>
    @include('ficha.partials.icone', ['nome' => $icone]){{ $nome }}
    @if ($chave === 'hoje' && $totalFila > 0)
        <span class="a-conta" style="background-color: #E2EC6E">
            <span aria-hidden="true">{{ $totalFila }}</span><span class="a-sr">, {{ $totalFila }} pendências</span>
        </span>
    @endif
    @if ($chave === 'fontes' && ($fontesFora ?? false))
        <span class="a-admin-ponto" style="background-color: #C2410C"><span class="a-sr">, produto com fonte fora</span></span>
    @endif
</a>
