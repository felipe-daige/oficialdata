<div class="cnd-ufs-cards" aria-label="Processamento por UF">
    @foreach($cndUfs['itens'] as $itemUf)
        <article class="cnd-uf-card" data-uf="{{ $itemUf['uf'] }}" data-estado="{{ $itemUf['estado'] }}">
            <header>
                @if($itemUf['marca'])<span class="cnd-ufs__marca"><img src="{{ asset(\App\Support\LogoMiniatura::caminho($itemUf['marca']['logo'])) }}" alt=""></span>@endif
                <div><strong>{{ $itemUf['uf'] === 'outras' ? 'Demais fontes' : $itemUf['uf'].' · '.$itemUf['nome'] }}</strong><span>{{ $itemUf['uf'] === 'outras' ? 'No local informado' : 'CND Estadual' }}</span></div>
            </header>
            <p class="cnd-uf-card__status"><span class="cnd-uf-indicador" aria-hidden="true"></span>{{ $itemUf['label'] }}</p>
            @if($itemUf['total'] > 0)
                <p>{{ $itemUf['processados'] }} de {{ $itemUf['total'] }} {{ $itemUf['total'] === 1 ? 'alvo processado' : 'alvos processados' }}</p>
            @endif
            @if($itemUf['detalhe'])<p>{{ $itemUf['detalhe'] }}</p>@endif
            @if($itemUf['url'])
                <a href="{{ $itemUf['url'] }}" data-link @if($itemUf['atual']) aria-current="page" @endif>
                    {{ $itemUf['atual'] ? 'Consulta aberta abaixo' : ($itemUf['estado'] === 'concluido' ? 'Ver resultado' : 'Acompanhar consulta') }}<span aria-hidden="true">→</span>
                </a>
            @endif
        </article>
    @endforeach
</div>
