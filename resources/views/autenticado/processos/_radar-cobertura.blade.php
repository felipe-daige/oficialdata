{{-- Modal "Selecionar cobertura": mapa à esquerda, lista pesquisável à direita, a mesma seleção
     nos dois. Só UF de RadarDistribuicaoService::COBERTURAS é marcável (hoje, SP); as demais
     aparecem indisponíveis, sem promessa de data. A seleção é TEMPORÁRIA: Cancelar descarta,
     Aplicar grava no campo do formulário ou envia o PATCH do radar aberto.

     O mapa reaproveita os contornos de relatorios/_mapa-ufs SEM mexer naquele arquivo: o SVG é
     renderizado e só as classes e a semântica são trocadas aqui. Fora a UF disponível, os estados
     saem do leitor de tela — a lista ao lado é a alternativa completa, com teclado. --}}
@php
    use App\Services\Monitoramento\RadarDistribuicaoService as Radar;
    use App\Support\Uf;

    $mapa = view('autenticado.relatorios._mapa-ufs')->render();
    $mapa = str_replace(
        ['class="rel-mapa"', 'role="group" aria-label="Selecione os estados do Brasil"'],
        ['class="rd-mapa" focusable="false"', 'role="group" aria-label="Mapa do Brasil: só São Paulo tem cobertura"'],
        $mapa,
    );
    $mapa = preg_replace_callback(
        '/<g class="rel-mapa__estado" data-mapa-uf="([A-Z]{2})"[^>]*>/',
        fn ($m) => isset(Radar::COBERTURAS[$m[1]])
            ? '<g class="rd-mapa-uf rd-mapa-uf--disponivel" data-rd-mapa-uf="'.$m[1].'" role="checkbox" tabindex="0" aria-checked="false" aria-label="'.e($m[1].' — '.Uf::nome($m[1])).'">'
            : '<g class="rd-mapa-uf" data-rd-mapa-uf="'.$m[1].'" aria-hidden="true">',
        $mapa,
    );
    $mapa = preg_replace('/<g class="rel-mapa__rotulo" data-mapa-rotulo="([A-Z]{2})"/', '<g class="rd-mapa-rotulo" data-rd-mapa-rotulo="$1"', $mapa);
    $mapa = str_replace(['rel-mapa__contorno', 'rel-mapa__linha'], ['rd-mapa-contorno', 'rd-mapa-linha'], $mapa);

    // Disponível primeiro, depois as demais por nome — é a ordem da referência aprovada.
    $ufs = collect(Uf::NOMES)->sortBy(fn ($nome, $sigla) => (isset(Radar::COBERTURAS[$sigla]) ? '0' : '1').\Illuminate\Support\Str::ascii($nome));
@endphp
<dialog class="rd-modal rd-modal-cobertura" id="rd-cobertura" aria-labelledby="rd-cob-titulo" aria-describedby="rd-cob-desc">
    <div class="rd-modal-caixa">
        <header class="rd-modal-topo">
            <div class="rd-modal-topo-texto">
                <h2 id="rd-cob-titulo" class="rd-modal-titulo">Selecionar cobertura</h2>
                <p id="rd-cob-desc" class="rd-apoio">Escolha o estado que este radar acompanha.</p>
            </div>
            <span class="rd-selo-teste" title="Radar em fase de teste, visível só para admin">
                <svg class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 3h6M10 3v6l-5 9a2 2 0 0 0 1.7 3h10.6a2 2 0 0 0 1.7-3l-5-9V3"/></svg>
                Em teste
            </span>
            <button type="button" class="rd-botao-icone" data-rd-modal-fechar aria-label="Fechar sem aplicar">
                <svg class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </header>

        <div class="rd-modal-corpo">
            <div class="rd-mapa-painel">
                {!! $mapa !!}
                <ul class="rd-mapa-legenda">
                    <li><span class="rd-legenda-ponto rd-legenda-disponivel" aria-hidden="true"></span>UF com cobertura disponível (eproc/TJSP)</li>
                    <li><span class="rd-legenda-ponto" aria-hidden="true"></span>UF indisponível</li>
                </ul>
                <p class="rd-cobertura-explica"><strong>{{ Radar::ROTULO_COBERTURA }}.</strong> {{ Radar::EXPLICACAO_COBERTURA }}</p>
            </div>

            <div class="rd-ufs-painel">
                <h3 class="rd-ufs-titulo" id="rd-cob-estados">Estados</h3>
                <div class="rd-busca">
                    <svg class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <input type="search" class="rd-campo-texto" id="rd-cob-busca" placeholder="Buscar UF (ex.: SP, Minas…)"
                           aria-label="Buscar estado pela sigla ou pelo nome" aria-controls="rd-cob-lista" autocomplete="off">
                </div>
                <ul class="rd-ufs" id="rd-cob-lista" aria-labelledby="rd-cob-estados">
                    @foreach($ufs as $sigla => $nome)
                        @php $cob = Radar::COBERTURAS[$sigla] ?? null; @endphp
                        <li data-rd-uf-item data-busca="{{ \Illuminate\Support\Str::lower($sigla.' '.\Illuminate\Support\Str::ascii($nome)) }}">
                            <label class="rd-uf {{ $cob ? '' : 'rd-uf--indisponivel' }}">
                                <input type="checkbox" value="{{ $sigla }}" data-rd-uf @disabled(! $cob) aria-describedby="rd-uf-{{ $sigla }}">
                                <span class="rd-uf-sigla">{{ $sigla }}</span>
                                <span class="rd-uf-nome">{{ $nome }}</span>
                                @if($cob)
                                    <span class="rd-uf-sub" id="rd-uf-{{ $sigla }}">{{ $cob['sistema'] }} · {{ $cob['graus'] }} · cobertura parcial<span class="rd-uf-sub-total" data-rd-uf-total="{{ $sigla }}"></span></span>
                                @else
                                    <span class="rd-uf-tag" id="rd-uf-{{ $sigla }}">Indisponível</span>
                                @endif
                            </label>
                        </li>
                    @endforeach
                </ul>
                <p class="rd-ufs-vazio" data-rd-cob-vazio role="status" hidden>Nenhum estado com esse nome ou sigla.</p>
            </div>
        </div>

        <footer class="rd-modal-rodape">
            <div class="rd-cob-selecao">
                <span data-rd-cob-chips></span>
                <span class="rd-cob-contagem" data-rd-cob-contagem role="status" aria-live="polite"></span>
            </div>
            <p class="rd-cob-nota">
                <svg class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
                Comarcas e foros são escolhidos nos filtros do radar.
            </p>
            <p class="rd-erro-campo" data-rd-cob-erro role="alert" hidden>Selecione uma UF disponível para aplicar.</p>
            <div class="rd-modal-botoes">
                <button type="button" class="rd-botao" data-rd-modal-fechar>Cancelar</button>
                <button type="button" class="rd-botao rd-botao-primario" data-rd-cob-aplicar>Aplicar cobertura</button>
            </div>
        </footer>
        <form method="POST" action="" data-rd-cob-form hidden>
            @csrf
            @method('PATCH')
            <input type="hidden" name="uf" value="">
        </form>
    </div>
</dialog>
