{{-- Rail do admin no computador. No celular (até 760 px) ele some e a faixa de atalhos do cabeçalho assume. Recebe $abas de MenuAdmin::itens(). --}}
<nav class="adm-rail" aria-label="Admin">
    <a class="adm-marca" href="{{ route('app.admin.index') }}"><i aria-hidden="true">i</i>OficialData</a>
    <span class="adm-faixa">@include('admin.partials.icone', ['nome' => 'escudo', 'tamanho' => 14]) Admin</span>
    @foreach ($abas as $item)
        <a href="{{ $item['href'] }}" @if ($item['atual']) aria-current="page" @endif>
            @include('admin.partials.icone', ['nome' => $item['icone'], 'tamanho' => 20])
            {{ $item['rotulo'] }}
            @if ($item['contagem'] > 0)
                <span class="adm-n">{{ $item['contagem'] }}</span>
            @endif
        </a>
    @endforeach
    <div class="adm-rail-pe">
        <a href="{{ route('app.investigacao.estudio.index') }}">
            @include('admin.partials.icone', ['nome' => 'voltar', 'tamanho' => 20])
            Voltar ao Estúdio
        </a>
        @if (auth()->user()?->podeAcessarWhatsapp())
            <a href="/app/whatsapp">
                @include('admin.partials.icone', ['nome' => 'whatsapp', 'tamanho' => 18])
                Comunicação
            </a>
        @endif
    </div>
</nav>
