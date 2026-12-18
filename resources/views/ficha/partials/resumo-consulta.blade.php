{{--
    Resumo de uma consulta na gaveta, antes do formulário: preço explicado, prazo, o que informar e o que recebe. `$c` é o card
    (`VitrineConsultas`) e `$cards`, todos os da tela por slug, para o atalho entre os parecidos.
--}}
@php
    use App\Support\Ficha\MarcaFicha;
    use App\Support\Ficha\OrgaosFicha;
    [$d, $pagina, $fe, $ic] = [$c['documento'], $c['pagina'], $c['fe'], $c['icone']];
    $preco = $c['valor'] ? trim($c['antes'].' '.$c['valor'].' '.$c['depois']) : null;
    $emissorDoc = OrgaosFicha::emissor($d['slug']);
    // Quem só quer ler não precisa do inteiro teor, e vice-versa.
    $atalho = ['matricula' => ['inteiro-teor', 'Precisa para a escritura?'], 'inteiro-teor' => ['matricula', 'Só quer ler?'],
        'pesquisa-previa' => ['pesquisa-nacional', 'Mais de um estado?'], 'pesquisa-nacional' => ['pesquisa-previa', 'Só um estado?']][$d['slug']] ?? null;
    $atalho = $atalho && isset($cards[$atalho[0]]) ? $atalho : null;
@endphp
<section class="a-doc-resumo">
    <div class="a-doc-resumo__topo">
        @include('ficha.partials.icone', ['nome' => $ic, 'classe' => 'a-doc-emblema'])
        @if ($fe)<strong class="a-doc-fe">Fé pública</strong>@endif
    </div>
    <h2 class="a-doc-nome">{{ $d['nome'] }}</h2>
    <p class="a-doc-desc">{{ $d['descricao'] }}</p>
    @if ($preco)
        <div class="a-doc-preco">
            <p class="a-doc-preco__valor">{{ $preco }}</p>
            <p class="a-doc-nota">
                @if ($d['slug'] === 'empresas-socio')
                    {{ $pagina['nota'] }}
                @elseif ($d['campos'] === 'consulta-pessoa')
                    Sem emolumento. {{ \App\Services\Api\DocumentosPessoaApi::semEstado($d['slug']) ? 'Consulta nacional.' : 'O preço muda com o estado e com o tipo de pessoa.' }} O total, com o desconto do seu plano, aparece antes de pagar.
                @elseif (! $d['cartorio'])
                    Sem emolumento. A prefeitura não cobra.
                @elseif ($d['campos'] === 'cadeia')
                    Emolumento é o valor oficial do cartório. Ele informa o valor e você aprova antes de pagar.
                @elseif ($d['campos'] === 'qualificada')
                    Emolumento é o valor oficial do cartório. Cada cartório escolhido cobra o seu.
                @else
                    Emolumento é o valor oficial do cartório, tabelado por estado. O total, com o desconto do seu plano, aparece antes de pagar.
                @endif
            </p>
        </div>
    @endif
    <ul class="a-doc-linhas">
        <li>@include('ficha.partials.icone', ['nome' => 'relogio'])<span><b>Prazo</b><span>{{ $d['prazo'] }}</span></span></li>
        <li>@include('ficha.partials.icone', ['nome' => 'lista'])<span><b>Você informa</b>@foreach ($pagina['precisa'] as $item)<span>{{ $item }}</span>@endforeach</span></li>
        <li>@include('ficha.partials.icone', ['nome' => 'certo-circulo'])<span><b>Você recebe</b><span>{{ $pagina['entrega'] }}</span>@foreach (array_diff($pagina['recebe'], ['Com fé pública', 'Sem emolumento']) as $item)<span>{{ $item }}</span>@endforeach</span></li>
    </ul>
    @if ($emissorDoc)
        <p class="a-doc-emissor">@include('ficha.partials.orgaos', ['logos' => OrgaosFicha::doDocumento($d['slug']), 'tam' => 'p']){{ \App\Support\Ficha\DocumentosFicha::exigeLogin($d['produto']) ? 'Fonte' : 'Emitido por' }}: {{ $emissorDoc }}</p>
    @endif
    @if ($atalho)
        @php($outro = $cards[$atalho[0]])
        <a class="a-doc-atalho" data-atalho="resumo-{{ $outro['slug'] }}" href="{{ MarcaFicha::url('/app/certidoes/'.$outro['slug'].'/pedir') }}">
            <span>{{ $atalho[1] }} <b>{{ $outro['titulo'] }}</b>: {{ mb_strtolower($outro['prazo']) }}, {{ $outro['valor'] }} {{ $outro['depois'] }}</span>
            @include('ficha.partials.icone', ['nome' => 'seta'])
        </a>
    @endif
    <button type="button" class="a-btn a-btn--cheio" data-solicitar>{{ match (true) {
        str_starts_with($d['slug'], 'pesquisa') => 'Pedir pesquisa',
        in_array($d['slug'], ['protestos', 'processos', 'dividas', 'sancoes', 'empresas-socio'], true) || \App\Services\Api\DocumentosPessoaApi::localiza($d['slug']) => 'Pedir consulta',
        $d['slug'] === 'inteiro-teor' || str_starts_with($d['slug'], 'certidao') || $d['slug'] === 'debitos-federais' => 'Pedir certidão',
        default => 'Pedir documento',
    } }}</button>
</section>
