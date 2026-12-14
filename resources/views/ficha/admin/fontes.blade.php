@extends('ficha.layout')

@php
    use App\Services\Ficha\AdminFontesFicha as F;

    // Fora e em atenção viram cartões; o resto (OK e sem dado) fica numa lista compacta.
    $comProblema = array_values(array_filter($produtos, fn ($p) => in_array($p['status'], ['fora', 'manutencao', 'degradado'], true)));
    $semProblema = array_values(array_filter($produtos, fn ($p) => ! in_array($p['status'], ['fora', 'manutencao', 'degradado'], true)));
@endphp

@section('conteudo')
    <header class="a-cab">
        <h1>Fontes</h1>
        @if ($lido_em)
            <span class="a-fina">Atualizado às <time datetime="{{ $lido_em->toIso8601String() }}">{{ $lido_em->format('H:i') }}</time></span>
        @endif
    </header>

    @if ($erro)
        <p class="a-admin-caixa a-admin-retorno a-admin-erros" role="alert">
            Não deu para ler a saúde das fontes agora. {{ $erro }}
            @if ($lido_em)
                Abaixo, a última leitura, das {{ $lido_em->format('H:i') }} de {{ $lido_em->format('d/m') }}.
            @endif
        </p>
    @endif

    @if ($produtos !== [] && ($lido_em || ! $erro))
        <dl class="a-fontes-resumo">
            <div class="a-admin-caixa"><dt>Produtos</dt><dd>{{ $resumo['total'] }}</dd></div>
            <div class="a-admin-caixa"><dt>OK</dt><dd>{{ $resumo['ok'] }}</dd></div>
            <div class="a-admin-caixa"><dt>Em atenção</dt><dd>{{ $resumo['atencao'] }}</dd></div>
            <div class="a-admin-caixa"><dt>Fora</dt><dd>{{ $resumo['fora'] }}</dd></div>
        </dl>
    @endif

    @if ($comProblema !== [])
        <section class="a-admin-bloco" aria-labelledby="fontes-problema">
            <h2 id="fontes-problema">Produtos com problema <span class="a-fina">({{ count($comProblema) }})</span></h2>
            <ul class="a-fontes-grade">
                @foreach ($comProblema as $p)
                    <li class="a-admin-caixa a-fontes-cartao">
                        <div class="a-fontes-cartao-cab">
                            <h3>{{ $p['nome'] }}</h3>
                            @include('ficha.admin.fontes-selo', ['status' => $p['status']])
                        </div>
                        @if ($p['fora_para'] !== [])
                            <p class="a-fontes-alcance">
                                @include('ficha.partials.icone', ['nome' => 'alerta'])
                                <span>Não sai para {{ implode(' nem para ', array_map(fn ($t) => F::PESSOA[$t] ?? $t, $p['fora_para'])) }}.</span>
                            </p>
                        @endif
                        @if ($p['problemas'] !== [])
                            <ul class="a-fontes-itens" aria-label="Fontes com problema em {{ $p['nome'] }}">
                                @foreach ($p['problemas'] as $f)
                                    <li>
                                        @include('ficha.partials.orgaos', ['logos' => [\App\Support\Ficha\OrgaosFicha::daFonte($f['chave'], $f['nome'])], 'tam' => 'p'])
                                        <span class="a-fontes-item-nome" title="{{ $f['nome'] }}">{{ $f['nome'] }}</span>
                                        @include('ficha.admin.fontes-selo', ['status' => $f['status']])
                                    </li>
                                @endforeach
                            </ul>
                            @if ($p['mais_problemas'] > 0)
                                <p class="a-fontes-mais">e mais {{ $p['mais_problemas'] }} {{ $p['mais_problemas'] === 1 ? 'fonte' : 'fontes' }} com problema</p>
                            @endif
                        @endif
                        <p class="a-fontes-cartao-pe">
                            @if ($p['parados'] > 0)
                                <a class="a-link" href="{{ route('ficha.admin.hoje') }}">{{ $p['parados'] }} {{ $p['parados'] === 1 ? 'pedido parado' : 'pedidos parados' }}</a>
                            @else
                                <span>Nenhum pedido parado</span>
                            @endif
                        </p>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($semProblema !== [])
        <section class="a-admin-bloco" aria-labelledby="fontes-ok">
            <h2 id="fontes-ok">Funcionando <span class="a-fina">({{ count($semProblema) }})</span></h2>
            <ul class="a-admin-caixa a-fontes-ok">
                @foreach ($semProblema as $p)
                    <li>
                        <span class="a-fontes-item-nome" title="{{ $p['nome'] }}">{{ $p['nome'] }}</span>
                        @include('ficha.admin.fontes-selo', ['status' => $p['status']])
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="a-admin-bloco" aria-labelledby="fontes-lista">
        <div class="a-admin-subcab">
            <h2 id="fontes-lista">{{ $todas ? 'Fontes que nossos produtos usam' : 'Fontes com problema' }} <span class="a-fina">({{ count($fontes) }})</span></h2>
            <a class="a-btn a-btn--linha" href="{{ route('ficha.admin.fontes', $todas ? [] : ['todas' => 1]) }}">{{ $todas ? 'Só as com problema' : 'Mostrar todas' }}</a>
        </div>
        @if ($fontes === [])
            <p class="a-admin-caixa a-admin-vazio">{{ $todas ? 'Nenhuma fonte para mostrar.' : 'Nenhuma fonte com problema.' }}</p>
        @else
            <div class="a-admin-caixa a-clientes-tabela a-fontes-tabela">
                <table>
                    <colgroup>
                        <col class="a-fontes-col-fonte">
                        <col class="a-fontes-col-selo">
                        <col class="a-fontes-col-desde">
                        <col class="a-fontes-col-24h">
                        <col class="a-fontes-col-tempo">
                        <col>
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col">Fonte</th>
                            <th scope="col">Situação</th>
                            <th scope="col">Desde</th>
                            <th scope="col">Ok em 24 h</th>
                            <th scope="col">Tempo típico</th>
                            <th scope="col">Usada em</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($fontes as $f)
                            <tr>
                                <th scope="row" class="a-fontes-fonte">
                                    @include('ficha.partials.orgaos', ['logos' => [\App\Support\Ficha\OrgaosFicha::daFonte($f['chave'], $f['nome'])], 'tam' => 'p'])
                                    <span>
                                    {{ $f['nome'] }}
                                    @if ($f['mensagem'])
                                        <span class="a-fontes-mensagem">{{ $f['mensagem'] }}</span>
                                    @endif
                                    @if ($f['previsao'])
                                        <span class="a-fontes-mensagem">Previsão: {{ \Carbon\CarbonImmutable::parse($f['previsao'])->format('d/m') }}</span>
                                    @endif
                                    </span>
                                </th>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Situação</span>@include('ficha.admin.fontes-selo', ['status' => $f['status']])</td>
                                <td class="a-fontes-num"><span class="a-clientes-rotulo" aria-hidden="true">Desde</span>{{ F::quando($f['desde']) ?? '-' }}</td>
                                <td class="a-fontes-num"><span class="a-clientes-rotulo" aria-hidden="true">Ok em 24 h</span>{{ $f['ultimas_24h'] === null ? '-' : $f['ultimas_24h']['ok'].' de '.$f['ultimas_24h']['total'] }}</td>
                                <td class="a-fontes-num"><span class="a-clientes-rotulo" aria-hidden="true">Tempo típico</span>{{ F::tempo($f['tempo_mediano_s']) }}</td>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Usada em</span>{{ implode(', ', array_slice($f['usada_em'], 0, 3)) }}{{ count($f['usada_em']) > 3 ? ' e mais '.(count($f['usada_em']) - 3) : '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="a-fina a-origem-criterio">O status é o mesmo da página de status da OficialData. Para mudar, use o admin de integrações de lá.</p>
        @endif
    </section>
@endsection
