{{-- Cobertura da busca processual nacional na documentação da API (12/11/2026; refeita em 20/11/2026).

     Desde 20/11 o mapa é o MESMO do catálogo de consultas (`partials/cobertura-busca-nacional-mapa`,
     "estado primeiro": quadrado por UF + painel com Estadual · Federal · Trabalho), a pedido do
     Felipe — as duas telas desenhavam a mesma cobertura de jeitos diferentes. O mapa IBGE verde com
     a alternância CNPJ/CPF saiu (e voltou no mesmo dia, dentro do mapa compartilhado); a TABELA completa continua aqui embaixo, porque o modal do catálogo
     manda para esta seção ("Ver lista completa de tribunais") e ela traz CNPJ e CPF lado a lado.

     O dado vem de `CoberturaBuscaNacional`, a MESMA composição que o aceite roda — a página não
     promete tribunal que a busca não pesquisa. Cores por token `--ui-*`, que os dois layouts (app e
     portal da API) trocam no escuro.

     Spec: docs/plataforma/api/busca-processual-nacional.md. --}}
@php
    $cob = $coberturaTribunais;
    $tituloSecao ??= 'text-sm font-bold text-gray-900';
    $legendaSecao ??= 'text-sm text-gray-500 mt-0.5 leading-relaxed';
    use Illuminate\Support\Str;

    $chips = ['estadual' => 'TJ', 'federal' => 'TRF', 'trabalhista' => 'TRT'];
    $ordemEsfera = array_flip(array_keys($chips));
    $porUf = collect($cob['linhas'])
        ->sortBy(fn ($l) => [$l['estado'], $ordemEsfera[$l['esfera']] ?? 9, $l['tribunal']])
        ->groupBy('uf');
@endphp

@once
<link rel="stylesheet" href="/css/cobertura-tribunais.css?v={{ filemtime(public_path('css/cobertura-tribunais.css')) }}">
@endonce

{{-- Desde 21/11/2026 é a subseção Cobertura de "Como funciona" na página canônica: sem moldura
     própria e com h3, para não abrir uma seção que as outras APIs não têm. --}}
<div id="cobertura" class="epd-cobertura" data-cobertura>
    <h3 class="epd-h3">Cobertura</h3>
    <p class="epd-nota">Escolha um estado para ver os tribunais pesquisados nele.</p>

    <div class="space-y-5">
        @include('autenticado.partials.cobertura-busca-nacional-mapa', ['cobnacComLinkDoc' => false, 'cobnacClasse' => 'cobnac--secao'])

        {{-- Lista completa (20/11/2026): agrupada por estado, com o chip da justiça na cor do mapa.
             Antes eram 82 linhas soltas com a UF repetida em cada uma. Um `<tbody>` por estado
             (grupo de linhas acessível) e filtro por texto que esconde o grupo inteiro. --}}
        <div class="cobl" data-cobl>
            <div class="cobl-topo">
                <h3 class="cobl-titulo">Lista completa de tribunais</h3>
                <div class="cobl-busca">
                    <input type="search" class="cobl-busca__campo" data-cobl-busca autocomplete="off"
                           aria-label="Filtrar por estado ou tribunal" placeholder="Filtrar por estado ou tribunal">
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="cob-tabela">
                    <thead>
                        <tr>
                            <th scope="col">Tribunal</th>
                            <th scope="col">CNPJ</th>
                            <th scope="col">CPF</th>
                        </tr>
                    </thead>
                    @foreach ($porUf as $uf => $doEstado)
                        @php
                            $ativas = $doEstado->where('fora', false)->pluck('esfera')->unique()->count();
                            $busca = Str::lower(Str::ascii($uf.' '.$doEstado->first()['estado'].' '.$doEstado->pluck('tribunal')->implode(' ')));
                        @endphp
                        <tbody data-cobl-uf="{{ $uf }}" data-cobl-texto="{{ $busca }}">
                            <tr class="cobl-estado">
                                <th scope="rowgroup" colspan="3">
                                    <span class="cob-uf">{{ $uf }}</span>
                                    <span class="cobl-estado__nome">{{ $doEstado->first()['estado'] }}</span>
                                    <span class="cobl-estado__qtd">{{ $ativas }} de 3 justiças</span>
                                </th>
                            </tr>
                            @foreach ($doEstado as $linha)
                                <tr>
                                    <th scope="row" class="cobl-tribunal">
                                        <span class="cobnac-chip" data-esfera="{{ $linha['esfera'] }}" aria-hidden="true">{{ $chips[$linha['esfera']] ?? '' }}</span>
                                        {{ $linha['tribunal'] }}
                                    </th>
                                    @if ($linha['fora'])
                                        <td colspan="2" class="text-center"><span class="cob-selo">Temporariamente fora</span></td>
                                    @else
                                        @foreach (['PJ', 'PF'] as $tipo)
                                            <td @if ($linha[$tipo] === null) class="cobl-ausente" @endif>{{ $linha[$tipo] ?? 'Não pesquisado' }}</td>
                                        @endforeach
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    @endforeach
                </table>
            </div>
            <p class="cobl-vazio" data-cobl-vazio hidden>Nenhum estado ou tribunal com esse nome.</p>
        </div>

        <p class="cob-nota">
            @if (collect($cob['linhas'])->contains('esfera', 'trabalhista'))
                A Justiça do Trabalho entra pela CEAT Digital de cada TRT: a certidão lista as ações do CPF/CNPJ
                no acervo eletrônico (PJe), em 1º e 2º graus, e não alcança processo físico nem arquivado.
                Não entram, por enquanto: tribunais superiores e as justiças sem ponto no mapa.
            @else
                Não entram, por enquanto: Justiça do Trabalho, tribunais superiores e as justiças sem ponto no mapa.
            @endif
            Ou o tribunal não aceita busca por CPF/CNPJ, ou ainda está em teste com a gente.
            “Temporariamente fora” é tribunal que a busca deixou de pesquisar até o conserto, sem cobrar por ele.
        </p>
    </div>
</div>
<script>
    // Filtro da lista: esconde o estado inteiro (o `<tbody>`). Sem acento, como no texto pré-montado
    // no servidor. Idempotente: o `spa.js` reexecuta `<script>` inline a cada navegação.
    document.querySelectorAll('[data-cobl]').forEach(function (raiz) {
        if (raiz.dataset.coblLigado === '1') return;
        raiz.dataset.coblLigado = '1';
        var campo = raiz.querySelector('[data-cobl-busca]');
        var vazio = raiz.querySelector('[data-cobl-vazio]');
        campo.addEventListener('input', function () {
            var termo = campo.value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
            var visiveis = 0;
            raiz.querySelectorAll('[data-cobl-uf]').forEach(function (g) {
                var mostra = !termo || g.getAttribute('data-cobl-texto').indexOf(termo) !== -1;
                g.hidden = !mostra;
                if (mostra) visiveis++;
            });
            vazio.hidden = visiveis > 0;
        });
    });
</script>
