{{-- Mapa "estado primeiro" da busca processual nacional (Modal A, 19/11/2026; compartilhado em 20/11).

     Uma peça só para o catálogo de consultas (dentro do modal `cobertura-busca-nacional`) e para a
     documentação da API (`apis/partials/cobertura-tribunais`, acima da tabela completa): o Felipe
     pediu as duas telas iguais. Fonte única `CoberturaBuscaNacional`.

     Parâmetros: `$cobnacComLinkDoc` (default true; a doc passa false, a lista está logo abaixo) e
     `$cobnacClasse` (modificador do contêiner). Tudo sai pintado do servidor; o JS só troca qual
     painel aparece e é idempotente por raiz (o `spa.js` reexecuta `<script>` inline).

     Seletor CNPJ | CPF (20/11/2026, pedido do Felipe): a cobertura difere por documento (o TJ de PA,
     PB, RN, RR e TO e o TRF de ES, RJ, SP e MS pesquisam só CNPJ). Pontos, resumo, selo e painel saem
     em DUAS versões (`data-cobnac-tipo`), e o atributo `data-cobnac-ver` da raiz escolhe qual o CSS
     mostra. Sem JS, a tela mostra o CNPJ inteiro — nunca a mistura dos dois. --}}
@php
    use App\Support\Uf;

    $cob = app(\App\Services\Api\BuscaNacional\CoberturaBuscaNacional::class)->montar();
    $linhas = collect($cob['linhas']);

    // Quadrado de cada UF na grade 6×8 [coluna, linha], na posição aproximada do mapa.
    $grade = [
        'RR' => [1, 0], 'AP' => [2, 0], 'AM' => [1, 1], 'PA' => [2, 1], 'MA' => [3, 1], 'CE' => [4, 1], 'RN' => [5, 1],
        'AC' => [0, 2], 'RO' => [1, 2], 'TO' => [2, 2], 'PI' => [3, 2], 'PE' => [4, 2], 'PB' => [5, 2],
        'MT' => [1, 3], 'GO' => [2, 3], 'BA' => [3, 3], 'AL' => [4, 3], 'MS' => [1, 4], 'DF' => [2, 4], 'MG' => [3, 4],
        'SE' => [4, 4], 'PR' => [1, 5], 'SP' => [2, 5], 'RJ' => [3, 5], 'ES' => [4, 5], 'SC' => [1, 6], 'RS' => [1, 7],
    ];
    $esferas = [
        'estadual' => ['chip' => 'TJ', 'nome' => 'Justiça Estadual', 'curto' => 'Estadual'],
        'federal' => ['chip' => 'TRF', 'nome' => 'Justiça Federal', 'curto' => 'Federal'],
        'trabalhista' => ['chip' => 'TRT', 'nome' => 'Justiça do Trabalho', 'curto' => 'Trabalho'],
    ];
    // Documento pesquisado: cada estado é montado uma vez por tipo, com o grau DAQUELE documento.
    $documentos = ['PJ' => ['doc' => 'CNPJ', 'quem' => 'Empresa'], 'PF' => ['doc' => 'CPF', 'quem' => 'Pessoa']];

    $estados = [];
    foreach ($grade as $uf => [$col, $lin]) {
        $daUf = $linhas->where('uf', $uf);
        $porTipo = [];
        foreach ($documentos as $tipo => $d) {
            $outro = $tipo === 'PJ' ? 'PF' : 'PJ';
            $blocos = [];
            foreach ($esferas as $esfera => $rotulo) {
                $ls = $daUf->where('esfera', $esfera);
                $ativas = $ls->where('fora', false)->whereNotNull($tipo);
                $blocos[$esfera] = $rotulo + [
                    'tem' => $ativas->isNotEmpty(),
                    'tribunais' => $ativas->pluck('tribunal')->implode(', '),
                    'detalhe' => $ativas->pluck($tipo)->unique()->implode(' · '),
                    // Tribunal que roda para o OUTRO documento e não para este: a diferença com nome.
                    'so_outro' => $ls->where('fora', false)->whereNull($tipo)->whereNotNull($outro)->pluck('tribunal')->implode(', '),
                    'fora' => $ls->where('fora', true)->pluck('tribunal')->implode(', '),
                ];
            }
            $porTipo[$tipo] = ['blocos' => $blocos, 'qtd' => collect($blocos)->where('tem', true)->count()];
        }
        $estados[$uf] = [
            'nome' => Uf::nome($uf),
            'col' => $col + 1,
            'lin' => $lin + 1,
            'tipos' => $porTipo,
        ];
    }
    $porNome = collect($estados)->sortBy('nome', SORT_LOCALE_STRING);
    $resumo = [];
    foreach ($documentos as $tipo => $d) {
        $resumo[$tipo] = [
            'comAlguma' => collect($estados)->filter(fn ($e) => $e['tipos'][$tipo]['qtd'] > 0)->count(),
            'comTodas' => collect($estados)->filter(fn ($e) => $e['tipos'][$tipo]['qtd'] === count($esferas))->count(),
            'pesquisas' => (int) ($cob['tipos'][$tipo]['pesquisas'] ?? 0),
            'tribunais' => isset($cob['tipos'][$tipo]['tribunais']) ? (int) $cob['tipos'][$tipo]['tribunais'] : null,
        ];
    }
    // Na própria documentação a lista completa está logo abaixo: o link só faz sentido fora dela.
    $docUrl = ($cobnacComLinkDoc ?? true) && Route::has('api.docs.show')
        ? route('api.docs.show', 'busca-processual-nacional').'#cobertura' : null;
    // id do rótulo do seletor: único por inclusão (a página pode ter o modal e outra cópia).
    $cobnacId = 'cobnac-tipo-'.substr(md5(uniqid('', true)), 0, 8);
@endphp
@once
<link rel="stylesheet" href="/css/cobertura-nacional-modal.css?v={{ filemtime(public_path('css/cobertura-nacional-modal.css')) }}">
@endonce
<div class="cobnac {{ $cobnacClasse ?? '' }}" data-cobnac data-cobnac-ver="PJ">
    <div class="cobnac-topo">
        <span class="cobnac-topo__rotulo" id="{{ $cobnacId }}">Pesquisa por</span>
        <div class="cobnac-tipo" role="group" aria-labelledby="{{ $cobnacId }}">
            @foreach ($documentos as $tipo => $d)
                <button type="button" class="cobnac-tipo__botao" data-cobnac-tipo-botao="{{ $tipo }}"
                        aria-pressed="{{ $tipo === 'PJ' ? 'true' : 'false' }}">{{ $d['quem'] }} <span class="cobnac-tipo__doc">{{ $d['doc'] }}</span></button>
            @endforeach
        </div>
    </div>

    <div class="cobnac-resumo">
        @foreach ($documentos as $tipo => $d)
            <p class="cobnac-resumo__linha" data-cobnac-tipo="{{ $tipo }}">
                <span><strong>{{ $resumo[$tipo]['comAlguma'] }} de {{ count($estados) }}</strong> estados</span>
                @if ($resumo[$tipo]['comTodas'] === count($estados))
                    <span><strong>3 justiças</strong> em cada estado</span>
                @endif
                <span><strong>{{ $resumo[$tipo]['pesquisas'] }}</strong> pesquisas por {{ $d['doc'] }}@if ($resumo[$tipo]['tribunais'] !== null) em <strong>{{ $resumo[$tipo]['tribunais'] }}</strong> tribunais @endif</span>
            </p>
        @endforeach
    </div>

    <div class="cobnac-corpo">
        <div class="cobnac-mapa">
            <div class="cobnac-grade" role="group" aria-label="Estados do Brasil">
                @foreach ($estados as $uf => $e)
                    <button type="button" class="cobnac-uf" data-cobnac-uf="{{ $uf }}" aria-pressed="false"
                            style="grid-column: {{ $e['col'] }}; grid-row: {{ $e['lin'] }}">
                        <span aria-hidden="true">{{ $uf }}</span>
                        @foreach ($documentos as $tipo => $d)
                            {{-- O nome acessível vem do texto visível ao leitor: a versão escondida
                                 por `display:none` sai do nome junto com os pontos. --}}
                            <span class="cobnac-sr" data-cobnac-tipo="{{ $tipo }}">{{ $e['nome'] }}: {{ $e['tipos'][$tipo]['qtd'] }} de 3 justiças por {{ $d['doc'] }}</span>
                            <span class="cobnac-pontos" data-cobnac-tipo="{{ $tipo }}" aria-hidden="true">
                                @foreach ($e['tipos'][$tipo]['blocos'] as $esfera => $b)
                                    <i class="cobnac-ponto" data-esfera="{{ $esfera }}"@if ($b['tem']) data-tem @endif></i>
                                @endforeach
                            </span>
                        @endforeach
                    </button>
                @endforeach
            </div>
            <div class="cobnac-legenda" aria-hidden="true">
                @foreach ($esferas as $esfera => $r)
                    <span><i class="cobnac-ponto" data-esfera="{{ $esfera }}" data-tem></i>{{ $r['curto'] }}</span>
                @endforeach
                <span><i class="cobnac-ponto"></i>Ainda não</span>
            </div>
        </div>

        <div class="cobnac-lado">
            <label class="cobnac-campo">Estado
                <select class="cobnac-select" data-cobnac-select>
                    <option value="">Escolha o estado</option>
                    @foreach ($porNome as $uf => $e)
                        <option value="{{ $uf }}">{{ $e['nome'] }}</option>
                    @endforeach
                </select>
            </label>

            <div aria-live="polite">
                <div class="cobnac-painel" data-cobnac-painel="">
                    <p class="cobnac-vazio">
                        Toque num estado do mapa ou escolha na lista.
                        @foreach ($documentos as $tipo => $d)
                            @if ($resumo[$tipo]['comTodas'] === count($estados))
                                <span data-cobnac-tipo="{{ $tipo }}">Por {{ $d['doc'] }}, em todos eles a busca pesquisa o Tribunal de Justiça, o TRF da região e o TRT.</span>
                            @endif
                        @endforeach
                    </p>
                </div>
                @foreach ($estados as $uf => $e)
                    <div class="cobnac-painel" data-cobnac-painel="{{ $uf }}" hidden>
                        @foreach ($documentos as $tipo => $d)
                            @php $t = $e['tipos'][$tipo]; @endphp
                            <div data-cobnac-tipo="{{ $tipo }}">
                                <div class="cobnac-painel__topo">
                                    <span class="cobnac-painel__nome">{{ $e['nome'] }}</span>
                                    <span class="cobnac-selo"@if ($t['qtd'] < 3) data-parcial @endif>{{ $t['qtd'] }} de 3 justiças</span>
                                </div>
                                @foreach ($t['blocos'] as $esfera => $b)
                                    <div class="cobnac-linha"@unless ($b['tem']) data-ausente @endunless>
                                        <span class="cobnac-chip" data-esfera="{{ $esfera }}" aria-hidden="true">{{ $b['chip'] }}</span>
                                        <div class="cobnac-linha__texto">
                                            <span class="cobnac-linha__esfera">{{ $b['nome'] }}</span>
                                            @if ($b['tem'])
                                                <span class="cobnac-linha__tribunal">{{ $b['tribunais'] }}</span>
                                                <span class="cobnac-linha__detalhe">{{ $b['detalhe'] }}</span>
                                            @elseif ($b['so_outro'] !== '')
                                                <span class="cobnac-linha__tribunal">Ainda não pesquisado por {{ $d['doc'] }}</span>
                                            @else
                                                <span class="cobnac-linha__tribunal">Ainda não pesquisado</span>
                                            @endif
                                            @if ($b['so_outro'] !== '')
                                                <span class="cobnac-linha__detalhe">{{ $b['so_outro'] }}: só por {{ $documentos[$tipo === 'PJ' ? 'PF' : 'PJ']['doc'] }}</span>
                                            @endif
                                            @if ($b['fora'] !== '')
                                                <span class="cobnac-fora">{{ $b['fora'] }}: temporariamente fora, sem cobrança</span>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                @endforeach
            </div>

            <p class="cobnac-nota">
                TJ e TRF em 1º e 2º grau; a Justiça do Trabalho entra pela CEAT de cada TRT.
                Tribunais superiores ainda não entram.
            </p>
            @if ($docUrl)
                <a class="cobnac-link" href="{{ $docUrl }}" target="_blank" rel="noopener">Ver lista completa de tribunais</a>
            @endif
        </div>
    </div>
</div>
<script>
// Quadrado do mapa e select escolhem o mesmo estado; só troca `hidden`/`aria-pressed`
// (a cor é do CSS). Idempotente: o painel é carregado uma vez por página.
document.querySelectorAll('[data-cobnac]').forEach(function (raiz) {
    if (raiz.dataset.cobnacLigado === '1') return;
    raiz.dataset.cobnacLigado = '1';
    var select = raiz.querySelector('[data-cobnac-select]');
    var escolher = function (uf) {
        raiz.querySelectorAll('[data-cobnac-uf]').forEach(function (b) {
            b.setAttribute('aria-pressed', b.getAttribute('data-cobnac-uf') === uf ? 'true' : 'false');
        });
        raiz.querySelectorAll('[data-cobnac-painel]').forEach(function (p) {
            p.hidden = p.getAttribute('data-cobnac-painel') !== uf;
        });
        if (select.value !== uf) select.value = uf;
    };
    raiz.querySelectorAll('[data-cobnac-uf]').forEach(function (b) {
        b.addEventListener('click', function () {
            var uf = b.getAttribute('data-cobnac-uf');
            var novo = b.getAttribute('aria-pressed') === 'true' ? '' : uf;
            escolher(novo);
            // Celular: o painel fica abaixo do mapa; mostra o resultado do toque.
            var painel = novo && raiz.querySelector('[data-cobnac-painel="' + novo + '"]');
            if (painel && painel.getBoundingClientRect().top > window.innerHeight - 120) {
                painel.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            }
        });
    });
    select.addEventListener('change', function () { escolher(select.value); });
    // CNPJ | CPF: só troca o atributo da raiz; o CSS mostra a versão daquele documento. O estado
    // escolhido no mapa continua aberto.
    var botoesTipo = raiz.querySelectorAll('[data-cobnac-tipo-botao]');
    botoesTipo.forEach(function (b) {
        b.addEventListener('click', function () {
            raiz.setAttribute('data-cobnac-ver', b.getAttribute('data-cobnac-tipo-botao'));
            botoesTipo.forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
        });
    });
});
</script>
