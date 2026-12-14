@extends('ficha.layout')

@php
    use App\Services\Ficha\AdminFontesFicha as F;

    $selo = fn (string $status) => '<span class="a-admin-selo" style="background-color: '.F::CORES[$status][0].'; color: '.F::CORES[$status][1].'">'.e(F::ROTULOS[$status]).'</span>';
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
        <p class="a-fontes-resumo">
            <strong>{{ $resumo['total'] }} produtos</strong> ·
            {{ $resumo['ok'] }} ok · {{ $resumo['atencao'] }} em atenção · {{ $resumo['fora'] }} fora
        </p>
    @endif

    <section class="a-admin-bloco" aria-labelledby="fontes-produtos">
        <h2 id="fontes-produtos">Produtos à venda</h2>
        <ul class="a-fontes-produtos">
            @foreach ($produtos as $p)
                <li class="a-admin-caixa a-fontes-produto">
                    <div class="a-fontes-produto-cab">
                        <h3>{{ $p['nome'] }}</h3>
                        {!! $selo($p['status']) !!}
                    </div>
                    @if ($p['fora_para'] !== [])
                        <p class="a-fontes-fora-para">Não sai para {{ implode(' nem para ', array_map(fn ($t) => F::PESSOA[$t] ?? $t, $p['fora_para'])) }}.</p>
                    @endif
                    @if ($p['problemas'] !== [])
                        <ul class="a-fontes-problemas">
                            @foreach ($p['problemas'] as $f)
                                <li>{{ $f['nome'] }}: {{ mb_strtolower(F::ROTULOS[$f['status']] ?? $f['status']) }}</li>
                            @endforeach
                            @if ($p['mais_problemas'] > 0)
                                <li class="a-fina">e mais {{ $p['mais_problemas'] }}</li>
                            @endif
                        </ul>
                    @elseif ($p['status'] === 'sem_dado')
                        <p class="a-fina">A API não trouxe este produto.</p>
                    @endif
                    @if ($p['parados'] > 0)
                        <p class="a-fontes-parados"><a class="a-link" href="{{ route('ficha.admin.hoje') }}">{{ $p['parados'] }} {{ $p['parados'] === 1 ? 'pedido parado' : 'pedidos parados' }}</a></p>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>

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
                    <thead>
                        <tr>
                            <th scope="col">Fonte</th>
                            <th scope="col">Situação</th>
                            <th scope="col">Desde</th>
                            <th scope="col">24 h (ok/total)</th>
                            <th scope="col">Tempo típico</th>
                            <th scope="col">Usada em</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($fontes as $f)
                            <tr>
                                <th scope="row">
                                    {{ $f['nome'] }}
                                    @if ($f['mensagem'])
                                        <span class="a-fontes-mensagem">{{ $f['mensagem'] }}</span>
                                    @endif
                                    @if ($f['previsao'])
                                        <span class="a-fina">Previsão: {{ \Carbon\CarbonImmutable::parse($f['previsao'])->format('d/m') }}</span>
                                    @endif
                                </th>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Situação</span>{!! $selo(isset(F::ROTULOS[$f['status']]) ? $f['status'] : 'sem_dado') !!}</td>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Desde</span>{{ F::quando($f['desde']) ?? '-' }}</td>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">24 h</span>{{ $f['ultimas_24h'] === null ? '-' : $f['ultimas_24h']['ok'].'/'.$f['ultimas_24h']['total'] }}</td>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Tempo típico</span>{{ F::tempo($f['tempo_mediano_s']) }}</td>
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
