{{-- Certidões avulsas da ONR, de dentro da conta: cada cartão abre o pedido do documento, que já usa o crédito, o saldo e o desconto do plano.
     Desenho de 10/12/2026: os documentos em grade de ícones com o prazo, em duas abas (rádio + :has(), sem JavaScript;
     sem :has() os dois grupos aparecem), e o escolhido ao lado (computador) ou na gaveta (celular), por js/ficha-painel.js. --}}
@extends('ficha.layout', ['area' => 'documentos'])
@php
    use App\Support\Ficha\AreaFicha;
    use App\Support\Ficha\DocumentosFicha;
    use App\Support\Ficha\DocumentosFichaPagina;
    use App\Support\Ficha\MarcaFicha;
    // Consultas avulsas de pessoa (11/12/2026): aba própria; o preço depende do estado e do tipo, então vai "a partir de".
    [$consultas, $resto] = collect($documentos)->partition(fn (array $d) => $d['campos'] === 'consulta-pessoa');
    [$porPessoa, $doImovel] = $resto->partition(fn (array $d) => in_array($d['campos'], ['pessoa', 'nacional', 'qualificada'], true));
    $grupos = array_values(array_filter([['imovel', 'Do imóvel', 'casa', $doImovel], ['pessoa', 'Por CPF ou CNPJ', 'lupa', $porPessoa],
        ['consulta', 'Consultas da pessoa', 'perfil', $consultas->values()]], fn (array $g) => $g[3]->isNotEmpty()));
    // ?aba= abre numa aba pedida (o "Ver todas" das consultas da pessoa); aba que não existe cai na primeira.
    $abaInicial = in_array(request()->query('aba'), array_column($grupos, 0), true) ? request()->query('aba') : ($grupos[0][0] ?? null);
@endphp

@section('conteudo')
    <div class="a-docs-tela">
        <header class="a-cab a-cab--linha">
            <h1>Certidões e pesquisas</h1>
            @if (count($grupos) > 1)
                <fieldset class="a-docs-abas">
                    <legend class="a-sr">Grupo de documentos</legend>
                    @foreach ($grupos as [$chave, $nome, $icone, $lista])
                        <label><input type="radio" name="a-docs-grupo" value="{{ $chave }}" @checked($chave === $abaInicial)><span>@include('ficha.partials.icone', ['nome' => $icone]){{ $nome }} · {{ $lista->count() }}</span></label>
                    @endforeach
                </fieldset>
            @endif
        </header>
        <div class="a-doc-catalogo">
            <div>
                @foreach ($grupos as [$chave, $nome, $icone, $lista])
                    <section class="a-docs-grupo" data-docs-grupo="{{ $chave }}" aria-label="{{ $nome }}">
                        <ul class="a-docs">
                            @foreach ($lista as $d)
                                @php($ic = DocumentosFichaPagina::ICONES[$d['slug']] ?? $icone)
                                <li>
                                    <a data-resumo="resumo-{{ $d['slug'] }}" class="a-doc-tile" href="{{ MarcaFicha::url('/app/certidoes/'.$d['slug'].'/pedir') }}">
                                        @if (($logosDoc = \App\Support\Ficha\OrgaosFicha::doDocumento($d['slug'])) !== [])@include('ficha.partials.orgaos', ['logos' => $logosDoc, 'tam' => 'g'])@else<span class="a-doc-tile__icone">@include('ficha.partials.icone', ['nome' => $ic])</span>@endif
                                        <strong>{{ $d['nome'] }}</strong>
                                        @if ($emissorDoc = \App\Support\Ficha\OrgaosFicha::emissor($d['slug']))<span class="a-doc-tile__emissor">{{ $emissorDoc }}</span>@endif
                                        <span class="a-doc-tile__prazo">@include('ficha.partials.icone', ['nome' => 'relogio']){{ DocumentosFichaPagina::PRAZOS[$d['slug']] ?? $d['prazo'] }}</span>
                                    </a>
                                    <template id="resumo-{{ $d['slug'] }}">
                                        <section class="a-doc-resumo">
                                            @if ($logosDoc !== [])<span class="a-doc-emblema-logos">@include('ficha.partials.orgaos', ['logos' => $logosDoc, 'tam' => 'xg', 'descrever' => true])</span>@else @include('ficha.partials.icone', ['nome' => $ic, 'classe' => 'a-doc-emblema']) @endif
                                            <h2 class="a-doc-nome">{{ $d['nome'] }}</h2>
                                            @if ($d['slug'] === 'inteiro-teor')<strong class="a-doc-fe">Com fé pública</strong>@endif
                                            <h3>O que você recebe</h3>
                                            <ul class="a-doc-beneficios">
                                                @foreach (DocumentosFichaPagina::de($d['slug'])['recebe'] as $item)
                                                    <li>@include('ficha.partials.icone', ['nome' => 'certo-circulo']){{ $item }}</li>
                                                @endforeach
                                            </ul>
                                            <dl class="a-doc-condicoes">
                                                <div><dt>@include('ficha.partials.icone', ['nome' => 'relogio'])Prazo</dt><dd>{{ $d['prazo'] }}</dd></div>
                                                @if ($d['campos'] === 'consulta-pessoa')
                                                    <div><dt>@include('ficha.partials.icone', ['nome' => 'recibo'])Valor</dt><dd>a partir de {{ AreaFicha::brl((float) DocumentosFicha::aPartirDe($d['slug'])) }}</dd></div>
                                                @elseif ($d['taxa'] !== null)
                                                    <div><dt>@include('ficha.partials.icone', ['nome' => 'recibo'])Valor</dt><dd>{{ AreaFicha::brl((float) $d['taxa']) }}{{ $d['cartorio'] ? ' + cartório' : '' }}</dd></div>
                                                @endif
                                            </dl>
                                            @if ($d['campos'] === 'consulta-pessoa')
                                                <p class="a-doc-nota">Sem taxa de cartório. {{ $d['slug'] === \App\Services\Api\DocumentosPessoaApi::NACIONAL ? 'Preço fechado, busca em todo o Brasil.' : 'O preço muda com o estado e com o tipo de pessoa.' }} O total, com o desconto do seu plano, aparece antes de pagar.</p>
                                            @elseif ($d['taxa'] !== null)
                                                <p class="a-doc-nota">
                                                    @if (! $d['cartorio'])
                                                        Sem taxa de cartório. A prefeitura não cobra.
                                                    @elseif ($d['campos'] === 'cadeia')
                                                        Você aprova o orçamento depois da resposta do cartório.
                                                    @elseif ($d['campos'] === 'qualificada')
                                                        Cada cartório escolhido cobra a sua parte.
                                                    @else
                                                        O total, com o desconto do seu plano, aparece antes de pagar.
                                                    @endif
                                                </p>
                                            @endif
                                            <button type="button" class="a-btn a-btn--cheio" data-solicitar>{{ match (true) {
                                                str_starts_with($d['slug'], 'pesquisa') => 'Solicitar pesquisa',
                                                in_array($d['slug'], ['protestos', 'processos'], true) => 'Solicitar consulta',
                                                $d['slug'] === 'inteiro-teor' || str_starts_with($d['slug'], 'certidao') || $d['slug'] === 'debitos-federais' => 'Solicitar certidão',
                                                default => 'Solicitar documento',
                                            } }}</button>
                                        </section>
                                    </template>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>
            <div class="a-doc-detalhe" data-doc-detalhe></div>
        </div>
    </div>
    @include('ficha.partials.gaveta', ['fechar' => 'Fechar e voltar às certidões'])
@endsection
@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-painel.js') }}?v={{ filemtime(public_path('js/ficha-painel.js')) }}" defer></script>
@endpush
