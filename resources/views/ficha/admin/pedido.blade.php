@extends('ficha.layout')

@php
    use App\Services\Ficha\AdminPedidosFicha;
    use App\Support\Cadastro\OrigemUtm;
    use App\Support\Documento;
    use App\Support\Ficha\AreaFicha;
    $dono = $pedido->user;
    $autor = $pedido->autor;
    $origem = (array) data_get($pedido->dados, 'origem');
    if (array_intersect_key($origem, array_flip(OrigemUtm::CHAVES)) === []) {
        $origem = (array) $dono?->origem_utm;
    }
    $campanha = collect(['utm_source', 'utm_medium', 'utm_campaign'])
        ->map(fn ($chave) => $origem[$chave] ?? null)->filter(fn ($valor) => is_string($valor) && trim($valor) !== '')->implode(' / ');
    $documentoCliente = Documento::formatar($dono?->cnpj ?: $dono?->cpf);
    $imovel = data_get($pedido->dados, 'imovel') ?? data_get($pedido->dados, 'fiador.imovel') ?? data_get($pedido->dados, 'certidao') ?? data_get($pedido->dados, 'iptu') ?? data_get($pedido->dados, 'eprotocolo');
    $matricula = data_get($imovel, 'matricula') ?? data_get($imovel, 'campos.matricula');
    $local = implode(', ', array_filter([data_get($imovel, 'municipio'), data_get($imovel, 'uf')]));
    $expiraEm = $pedido->pdfExpiraEm();
    $formulario = $errors->any() ? old('formulario') : null;
    $valorAnterior = is_scalar(old('valor')) ? old('valor') : '';
    $motivoAnterior = is_string(old('motivo')) ? AdminPedidosFicha::mascarar(old('motivo')) : '';
@endphp

@section('conteudo')
    <a class="a-link a-admin-lista-link" href="{{ route('ficha.admin.pedidos') }}">@include('ficha.partials.icone', ['nome' => 'voltar']) Pedidos</a>
    <header class="a-cab">
        <h1>#{{ $pedido->id }} · {{ AdminPedidosFicha::produto($pedido->produto) }}</h1>
        @include('ficha.admin.selo')
    </header>

    @if (session('status'))
        <p class="a-admin-caixa a-admin-retorno" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <ul class="a-admin-caixa a-admin-retorno a-admin-erros" role="alert">
            @foreach ($errors->all() as $erro)<li>{{ $erro }}</li>@endforeach
        </ul>
    @endif

    <div class="a-admin-caixa a-admin-resumo">
        <div>
            <strong>Cliente</strong>
            <p>{{ $dono?->email ?? 'Conta indisponível' }}@if ($documentoCliente) · {{ $documentoCliente }}@endif</p>
            @if ($autor && ! $autor->is($dono))
                <p class="a-fina">Pedido por {{ $autor->email }}</p>
            @endif
            @if ($campanha !== '')
                <p class="a-fina">Origem {{ AdminPedidosFicha::mascarar($campanha) }}</p>
            @endif
        </div>
        <dl>
            <div><dt>Valor</dt><dd>{{ AreaFicha::brl($pedido->valor) }}</dd></div>
            <div><dt>Emolumento</dt><dd>{{ AreaFicha::brl($pedido->emolumento) }}</dd></div>
            <div><dt>Devolvido</dt><dd>{{ AreaFicha::brl($pedido->devolvido) }}</dd></div>
            <div><dt>Pagamento</dt><dd>{{ $pedido->pago_em ? ($pedido->pagamento_id ? 'Pix' : 'Saldo ou crédito') : ($pedido->pagamento_id ? 'Pix aguardando confirmação' : 'Sem pagamento') }}</dd></div>
        </dl>
    </div>

    <div class="a-admin-detalhe">
        <div class="a-admin-coluna">
            <section class="a-admin-caixa" aria-labelledby="linha-do-tempo">
                <h2 id="linha-do-tempo">Linha do tempo</h2>
                <ol class="a-admin-eventos">
                    @foreach ($eventos as $evento)
                        <li>
                            @if ($evento['em'])
                                <time class="a-fina" datetime="{{ $evento['em']->toIso8601String() }}">{{ $evento['em']->timezone(AdminPedidosFicha::FUSO)->format('d/m H:i') }}</time>
                            @else
                                <span class="a-fina">Data indisponível</span>
                            @endif
                            <div>
                                <strong>{{ $evento['texto'] }}</strong>
                                @if (filled($evento['detalhe']))<p class="a-fina">{{ $evento['detalhe'] }}</p>@endif
                                @if ($evento['protocolo'] !== null)
                                    <div class="a-admin-protocolo">
                                        <code>{{ $evento['protocolo'] }}</code>
                                        <button class="a-link" type="button" data-copiar="{{ $evento['protocolo'] }}" aria-label="Copiar protocolo" hidden>Copiar</button>
                                        <span class="a-fina" role="status"></span>
                                    </div>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            </section>

            @include('ficha.admin.acompanhamento')
        </div>
        <div class="a-admin-coluna">
            <section class="a-admin-caixa" aria-labelledby="acoes-do-pedido">
                <h2 id="acoes-do-pedido">Ações</h2>
                <div class="a-admin-acoes">
                    @foreach ($acoes as $acao => $rotulo)
                        <details @if ($formulario === $acao) open @endif>
                            <summary>{{ $rotulo }}</summary>
                            <form method="POST" action="{{ route('ficha.admin.pedido.acao', [$pedido, $acao]) }}" data-acao-admin>
                                @csrf
                                <input type="hidden" name="formulario" value="{{ $acao }}">
                                @if ($acao === 'devolver')
                                    <input type="hidden" name="devolvido_esperado" value="{{ $pedido->devolvido }}">
                                    <label class="a-campo">Valor a devolver em reais
                                        <input name="valor" type="number" inputmode="decimal" min="0.01" max="{{ $devolucao }}" step="0.01" required value="{{ $formulario === $acao ? $valorAnterior : '' }}" aria-describedby="devolucao-limite">
                                    </label>
                                    <p id="devolucao-limite" class="a-fina">Disponível {{ AreaFicha::brl($devolucao) }}.</p>
                                @endif
                                @if (in_array($acao, ['nota', 'resolver', 'devolver'], true))
                                    <label class="a-campo">{{ match ($acao) { 'devolver' => 'Motivo', 'resolver' => 'Nota opcional', default => 'Nota' } }}
                                        <textarea name="motivo" maxlength="1000" @required($acao !== 'resolver')>{{ $formulario === $acao ? $motivoAnterior : '' }}</textarea>
                                    </label>
                                @endif
                                <button class="a-btn" type="submit">{{ $acao === 'nota' ? 'Registrar nota' : 'Confirmar' }}</button>
                            </form>
                        </details>
                    @endforeach
                </div>
            </section>

            <section class="a-admin-caixa a-admin-imovel-detalhe" aria-labelledby="imovel-do-pedido">
                <h2 id="imovel-do-pedido">Imóvel</h2>
                @if ($imovel)
                    @if (filled($matricula))<p>Matrícula {{ AdminPedidosFicha::mascarar((string) $matricula) }}</p>@endif
                    @if (filled(data_get($imovel, 'cartorio')))<p>Cartório {{ AdminPedidosFicha::mascarar((string) $imovel['cartorio']) }}</p>@endif
                    @if ($local !== '')<p>{{ AdminPedidosFicha::mascarar($local) }}</p>@endif
                    @if (data_get($pedido->dados, 'fiador.imovel') === $imovel)<p class="a-fina">Imóvel do fiador</p>@endif
                @else
                    <p class="a-fina">Sem imóvel individualizado.</p>
                @endif
                <h3>Pessoas</h3>
                @forelse ($pessoas as $pessoa)
                    <p><strong>{{ $pessoa['papel'] }}</strong> {{ $pessoa['nome'] }} @if ($pessoa['documento']) · {{ $pessoa['documento'] }} @endif</p>
                @empty
                    <p class="a-fina">{{ $retencao ? 'Dados de terceiros, apagados pela retenção.' : 'Sem dados de terceiros.' }}</p>
                @endforelse
            </section>

            <section class="a-admin-caixa a-admin-pdf" aria-labelledby="pdf-do-pedido">
                <h2 id="pdf-do-pedido">PDF</h2>
                @if ($pdf)
                    <a class="a-link" href="{{ route('ficha.admin.pedido.pdf', $pedido) }}">Baixar PDF</a>
                    @if ($expiraEm)
                        <p class="a-fina">Vence em {{ $expiraEm->timezone(AdminPedidosFicha::FUSO)->format('d/m/Y') }}.</p>
                    @endif
                @else
                    <p class="a-fina">{{ $expiraEm?->isPast() ? 'PDF apagado pela retenção.' : 'PDF indisponível.' }}</p>
                @endif
            </section>
        </div>
    </div>
@endsection
