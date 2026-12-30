@extends('autenticado.investigacao._painel-estudio', ['titulo' => 'Planos e Preços'])

@php
    use App\Models\AccountSubscription;
    use App\Support\Planos\MatrizPlanos;

    $dono = auth()->user()->accountOwner();
    $emTeste = $dono->hasActiveTrial();
    $temAssinatura = $assinatura && in_array($assinatura->status, [AccountSubscription::STATUS_ATIVA, AccountSubscription::STATUS_INADIMPLENTE], true);
    $cancelada = $temAssinatura && $assinatura->cancelamentoAgendado();
    $atrasada = $temAssinatura && $assinatura->status === AccountSubscription::STATUS_INADIMPLENTE;
    $renova = $temAssinatura && ! $cancelada && $assinatura->renova_em?->isFuture() ? $assinatura->renova_em : null;
    // Acordo sem cobrança pelo Asaas não se cancela por aqui.
    $podeCancelar = $temAssinatura && ! $cancelada && $assinatura->asaas_subscription_id;
    // Só o plano assinado trava o botão: quem está em teste pode assinar o próprio plano do teste.
    $assinado = $temAssinatura ? $assinatura->plan?->codigo : null;

    // Quem está num plano de Investigação gasta localizações, não a cota de consultas.
    [$uso, $unidade] = $planoAtual->categoria() === 'investigativo' ? [$cota['localizacao'], 'Localizações'] : [$cota['consultas'], 'Consultas'];

    $categorias = array_filter(MatrizPlanos::categorias($colunas), fn ($c) => $c !== 'integrador', ARRAY_FILTER_USE_KEY);
    $grupoAtivo = isset($categorias[$planoAtual->categoria()]) ? $planoAtual->categoria() : array_key_first($categorias);
    $ofertas = collect($colunas)->reject(fn ($c) => $c['is_free'] || ! isset($categorias[$c['categoria']]) || $c['preco_mes'] <= 0);
    $destaque = $ofertas->first(fn ($c) => $c['is_recomendado'] && $c['codigo'] !== $assinado)
        ?? $ofertas->first(fn ($c) => $c['is_melhor_custo'] && $c['codigo'] !== $assinado);

    $dados = [
        'atual' => ['nome' => $plano, 'assina' => $temAssinatura, 'categoria' => $planoAtual->categoria(), 'linhas' => MatrizPlanos::linhasEstudio($planoAtual),
            'renova' => $renova?->format('d/m/Y'), 'dias' => $renova ? (int) ceil(now()->diffInDays($renova)) : 0],
        'cartao' => $cartao?->rotulo(),
        'documento' => $pedirDocumento,
        'gratuito' => isset($colunas['free']) ? MatrizPlanos::linhasEstudio($colunas['free']['plano']) : [],
        'ofertas' => $ofertas->map(fn ($c) => ['nome' => $c['nome'], 'categoria' => $c['categoria'], 'mensal' => $c['preco_mes'], 'anual' => $c['preco_ano'],
            'linhas' => MatrizPlanos::linhasEstudio($c['plano'])]),
    ];
@endphp

@push('painel-head')
    <link rel="stylesheet" href="/css/estudio-conta.css?v={{ filemtime(public_path('css/estudio-conta.css')) }}">
    <script id="planosDados" defer src="/js/estudio-planos.js?v={{ filemtime(public_path('js/estudio-planos.js')) }}" data-planos="{{ json_encode($dados) }}"></script>
@endpush

@section('painel')
    <section class="planoAtual" aria-label="Seu Plano">
        <div class="planoDados">
            <div class="planoNome"><span data-categoria-plano></span><div>Seu Plano<b>{{ $plano }}</b>
                @if($atrasada)<span class="odChip erro">Pagamento Pendente</span>
                @elseif($cancelada)<span class="odChip atencao">Cancelado</span>
                @elseif($emTeste && ! $temAssinatura)<span class="odChip">Em Teste</span>@endif
            </div></div>
            @if($uso['limite'] !== null)
                <div>{{ $uso['diaria'] ?? false ? 'Usado Hoje' : 'Usado no Ciclo' }}<b>{{ $uso['usado'] }} de {{ $uso['limite'] }} {{ $unidade }}</b>
                    <meter min="0" max="{{ $uso['limite'] ?: 1 }}" value="{{ $uso['usado'] }}" aria-label="{{ $unidade }} usadas"></meter></div>
            @endif
            @if($cancelada)
                <div>Vale Até<b>{{ $assinatura->cancela_em->format('d/m/Y') }}</b></div>
            @elseif($renova)
                <div>Próxima Cobrança<b>{{ $renova->format('d/m/Y') }}</b></div>
            @elseif($emTeste && ! $temAssinatura)
                <div>Teste Até<b>{{ $dono->trial_expires_at->format('d/m/Y') }}</b></div>
            @endif
            @if($temAssinatura && ! $cancelada && $assinatura->asaas_subscription_id)
                <div>Forma de Pagamento<b>{{ $assinatura->cartaoSalvo?->rotulo() ?? 'Pix, Boleto ou Cartão' }}</b></div>
            @endif
        </div>
        @if($podeCancelar)
            <div class="planoAcoes"><button type="button" class="odBotao" data-cancelar-plano aria-haspopup="dialog">Cancelar Assinatura</button></div>
        @endif
    </section>

    <div class="planoEscolha">
        <h2>Escolha o Plano</h2>
        <div class="odPilulas" role="group" aria-label="Tipo de Plano">
            @foreach($categorias as $chave => $nome)
                <button type="button" class="odPilula" data-grupo="{{ $chave }}" aria-pressed="{{ $chave === $grupoAtivo ? 'true' : 'false' }}">{{ $chave === 'investigativo' ? 'Investigação' : $nome }}</button>
            @endforeach
        </div>
    </div>

    @foreach($categorias as $chave => $nome)
        @php $doGrupo = $ofertas->where('categoria', $chave); @endphp
        <div class="studioPlans" data-planos="{{ $chave }}" style="--planos: {{ $doGrupo->count() }}" @if($chave !== $grupoAtivo) hidden @endif>
            @foreach($doGrupo as $oferta)
                @php $meu = $oferta['codigo'] === $assinado; @endphp
                <article @if($meu) aria-current="true" @endif>
                    <header><h3>{{ $oferta['nome'] }}</h3>@if($meu)<span class="odChip ok">Atual</span>@endif</header>
                    <p class="planoPreco"><b>R$ {{ number_format($oferta['preco_mes'], 0, ',', '.') }}</b> por mês</p>
                    <dl class="planoLinhas">
                        @foreach($dados['ofertas'][$oferta['codigo']]['linhas'] as $rotulo => $valor)
                            <div><dt>{{ $rotulo }}</dt><dd>{{ $valor }}</dd></div>
                        @endforeach
                    </dl>
                    @if($meu)
                        <button type="button" class="odBotao" disabled>Seu Plano</button>
                    @else
                        <button type="button" @class(['odBotao', 'principal' => $oferta['codigo'] === ($destaque['codigo'] ?? null)]) data-assinar-plano="{{ $oferta['codigo'] }}"
                            aria-haspopup="dialog" aria-label="{{ $temAssinatura ? 'Mudar para' : 'Assinar' }} {{ $oferta['nome'] }}">{{ $temAssinatura ? 'Mudar para Este' : 'Assinar' }}</button>
                    @endif
                </article>
            @endforeach
        </div>
    @endforeach
    <p class="planoNota">A cota do dia volta à meia-noite. Fora dela, você vê o preço antes de confirmar.</p>

    <details class="planoComparar" data-planos-comparar @if($grupoAtivo !== 'juridico') hidden @endif>
        <summary>Comparar Tudo</summary>
        <div tabindex="0" role="region" aria-label="Comparação dos Planos">
            @php $comparadas = MatrizPlanos::daCategoria($colunas, 'juridico'); @endphp
            <table>
                <thead><tr><th scope="col">Recurso</th>@foreach($comparadas as $c)<th scope="col">{{ $c['nome'] }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach(MatrizPlanos::grupos() as $grupo => $linhas)
                        <tr><th scope="colgroup" colspan="{{ count($comparadas) + 1 }}">{{ $grupo }}</th></tr>
                        @foreach($linhas as [$campo, $rotulo])
                            <tr><th scope="row">{{ $rotulo }}</th>
                                @foreach($comparadas as $c)
                                    @php $valor = $c['valores'][$campo]; @endphp
                                    <td>{{ $valor === true ? 'Sim' : ($valor === false ? '-' : str_replace(' · ', ', ', (string) $valor)) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
@endsection
