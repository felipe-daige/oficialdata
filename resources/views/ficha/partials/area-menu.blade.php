{{-- Menu da área logada: lateral no computador; topo e barra de baixo no celular. `$aba` indica a tela atual. --}}
@php
    use App\Support\Ficha\AreaFicha;
    use App\Support\Ficha\MarcaFicha;
    $m = app(AreaFicha::class)->menu(auth()->user());
    $itens = [
        ['relatorios', '/app/relatorios', 'lista', 'Meus relatórios', 'Relatórios'],
        ['pessoas', '/app/pessoas', 'pessoas', 'Pessoas', 'Pessoas'],
        ['documentos', '/app/certidoes', 'documento', 'Certidões avulsas', 'Certidões'],
        ['pedidos', '/app/pedidos', 'historico', 'Meus pedidos', 'Pedidos'],
        ['plano', '/app/plano', 'cartao', 'Plano e crédito', 'Plano'],
        ['equipe', '/app/equipe', 'equipe', 'Equipe', 'Equipe'],
        ['perfil', '/app/perfil', 'perfil', 'Meu perfil', 'Perfil'],
    ];
    // Admin só existe na instalação própria da Ficha (papel ficha): os pedidos de todas as contas.
    $admin = app(\App\Services\Ficha\LoginFicha::class)->admin(auth()->user());
    $nova = MarcaFicha::url('/app/relatorios/posso-comprar/pedir');
    // "Já tenho a matrícula" (Felipe, 15/12/2026): ao lado de Nova ficha no computador e primeiro item de "Mais" no celular.
    $jaTenho = \App\Support\Ficha\DocumentosFicha::vende(\App\Support\Ficha\DocumentosFicha::buscar('leitura-matricula')) ? MarcaFicha::url('/app/certidoes/leitura-matricula/pedir') : null;
    $naLeitura = request()->is('app/certidoes/leitura-matricula/pedir');
    $esperando = $m['esperando'] > 0 ? ($m['esperando'] === 1 ? '1 pedido esperando o Pix' : $m['esperando'].' pedidos esperando o Pix') : null;
@endphp
<aside class="a-rail">
    <div class="a-rail__topo">
        <a class="a-marca" href="{{ MarcaFicha::url('/app/relatorios') }}">
            @include('ficha.partials.logo')
            <small>{{ MarcaFicha::ASSINATURA }}</small>
        </a>
        @include('ficha.partials.tema')
    </div>
    <div class="a-rail__acoes">
        <a class="a-btn" href="{{ $nova }}" @if ($aba === 'relatorios') data-relatorio @endif @if ($aba === 'nova') aria-current="page" @endif>@include('ficha.partials.icone', ['nome' => 'mais'])Nova ficha</a>
        @if ($jaTenho)<a class="a-btn a-btn--leve" href="{{ $jaTenho }}" @if ($naLeitura) aria-current="page" @endif>@include('ficha.partials.icone', ['nome' => 'lupa'])Já tenho a matrícula</a>@endif
    </div>
    <nav class="a-nav" aria-label="Minha conta">
        @foreach ($itens as [$chave, $rota, $icone, $longo])
            @continue($chave === 'perfil')
            <a href="{{ MarcaFicha::url($rota) }}" @if ($aba === $chave && ! $naLeitura) aria-current="page" @endif>
                @include('ficha.partials.icone', ['nome' => $icone]){{ $longo }}
                @if ($chave === 'relatorios' && $esperando)<span class="a-conta" title="{{ $esperando }}"><span aria-hidden="true">{{ $m['esperando'] }}</span><span class="a-sr">, {{ $esperando }}</span></span>@endif
            </a>
        @endforeach
        @if ($admin)
            <a href="{{ MarcaFicha::url('/app/admin') }}">@include('ficha.partials.icone', ['nome' => 'escudo'])Admin</a>
        @endif
    </nav>
    <div class="a-rail__pe">
        <a class="a-credito" href="{{ MarcaFicha::url('/app/plano') }}">
            <span class="a-saldo-titulo">@include('ficha.partials.icone', ['nome' => 'dinheiro'])Saldo da conta</span>
            <strong>{{ AreaFicha::brl($m['saldo']) }}</strong>
            @if ($m['plano'] || $m['credito'] > 0)
                <span>Crédito do plano: {{ AreaFicha::brl($m['credito']) }}</span>
                @if ($m['plano'])<span class="a-barra" aria-hidden="true"><span style="width: {{ $m['barra'] }}%"></span></span>@endif
            @endif
        </a>
        <div class="a-quem">
            @include('ficha.partials.perfil-menu')
            <form class="a-sair" method="POST" action="{{ MarcaFicha::url('/app/sair') }}">@csrf<button class="a-icone" type="submit" aria-label="Sair" title="Sair">@include('ficha.partials.icone', ['nome' => 'sair'])</button></form>
        </div>
    </div>
</aside>
<header class="a-topo-cel">
    <a class="a-marca" href="{{ MarcaFicha::url('/app/relatorios') }}">@include('ficha.partials.logo')</a>
    @if ($admin)<a class="a-icone" href="{{ MarcaFicha::url('/app/admin') }}" aria-label="Admin" title="Admin">@include('ficha.partials.icone', ['nome' => 'escudo'])</a>@endif
    @include('ficha.partials.tema')
    <form class="a-sair" method="POST" action="{{ MarcaFicha::url('/app/sair') }}">@csrf<button class="a-icone" type="submit" aria-label="Sair" title="Sair">@include('ficha.partials.icone', ['nome' => 'sair'])</button></form>
    <div class="a-conta-cel">
        @include('ficha.partials.perfil-menu')
        <a class="a-saldo-cel" href="{{ MarcaFicha::url('/app/plano') }}"><span>Saldo da conta</span><strong>{{ AreaFicha::brl($m['saldo']) }}</strong></a>
    </div>
</header>
<nav class="a-nav-cel" aria-label="Minha conta, atalhos">
    {{-- Cinco lugares, como app de celular: "Nova ficha" redondo no meio; certidões, plano, equipe e perfil ficam em "Mais"
         (Pessoas tomou o lugar do Plano em 15/12/2026; o saldo no topo continua levando ao plano). --}}
    @foreach ($itens as [$chave, $rota, $icone, $longo, $curto])
        @continue(! in_array($chave, ['relatorios', 'pessoas', 'pedidos'], true))
        @if ($chave === 'pedidos')
            <a class="a-nav-cel__nova" href="{{ $nova }}" @if ($aba === 'relatorios') data-relatorio @endif @if ($aba === 'nova') aria-current="page" @endif>@include('ficha.partials.icone', ['nome' => 'mais'])Nova ficha</a>
        @endif
        <a href="{{ MarcaFicha::url($rota) }}" @if ($aba === $chave) aria-current="page" @endif>
            @include('ficha.partials.icone', ['nome' => $icone]){{ $curto }}
            @if ($chave === 'relatorios' && $esperando)<span class="a-conta"><span aria-hidden="true">{{ $m['esperando'] }}</span><span class="a-sr">, {{ $esperando }}</span></span>@endif
        </a>
    @endforeach
    <details class="a-nav-cel__mais">
        <summary @if (in_array($aba, ['documentos', 'plano', 'equipe', 'perfil'], true)) class="a-nav-cel__mais-atual" @endif>@include('ficha.partials.icone', ['nome' => 'menu'])Mais</summary>
        <div class="a-nav-cel__mais-lista">
            @if ($jaTenho)<a href="{{ $jaTenho }}" @if ($naLeitura) aria-current="page" @endif>@include('ficha.partials.icone', ['nome' => 'lupa'])Já tenho a matrícula</a>@endif
            @foreach ($itens as [$chave, $rota, $icone, $longo])
                @continue(! in_array($chave, ['documentos', 'plano', 'equipe', 'perfil'], true))
                <a href="{{ MarcaFicha::url($rota) }}" @if ($aba === $chave && ! $naLeitura) aria-current="page" @endif>@include('ficha.partials.icone', ['nome' => $icone]){{ $longo }}</a>
            @endforeach
        </div>
    </details>
</nav>
<script>
    // "Mais" fecha ao escolher um item, ao tocar fora e no Esc.
    (function () {
        var mais = document.querySelector('.a-nav-cel__mais');
        if (!mais) return;
        mais.addEventListener('click', function (e) { if (e.target.closest('a')) mais.open = false; });
        document.addEventListener('click', function (e) { if (mais.open && !mais.contains(e.target)) mais.open = false; });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && mais.open) { mais.open = false; mais.querySelector('summary').focus(); }
        });
    })();
</script>
