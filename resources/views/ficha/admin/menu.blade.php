@php
    $itensAdmin = [
        ['hoje', 'Hoje', 'relogio'],
        ['pedidos', 'Pedidos', 'lista'],
        ['clientes', 'Clientes', 'equipe'],
    ];
@endphp
<aside class="a-rail a-admin-rail">
    <div class="a-rail__topo">
        <a class="a-marca" href="{{ route('ficha.admin.hoje') }}" aria-label="Admin da Ficha do Imóvel">
            @include('ficha.partials.logo')
        </a>
        @include('ficha.partials.tema')
    </div>
    <span class="a-admin-faixa">@include('ficha.partials.icone', ['nome' => 'escudo']) Admin</span>
    <nav class="a-nav" aria-label="Admin">
        @foreach ($itensAdmin as [$chave, $nome, $icone])
            @include('ficha.admin.menu-link')
        @endforeach
    </nav>
    <div class="a-rail__pe">
        <a class="a-admin-voltar" href="{{ route('ficha.conta.relatorios') }}">
            @include('ficha.partials.icone', ['nome' => 'voltar']) Voltar à minha área
        </a>
    </div>
</aside>
<header class="a-topo-cel a-admin-topo">
    <a class="a-marca" href="{{ route('ficha.admin.hoje') }}" aria-label="Admin da Ficha do Imóvel">
        @include('ficha.partials.logo')
        <span class="a-admin-faixa">Admin</span>
    </a>
    @include('ficha.partials.tema')
</header>
<nav class="a-nav-cel a-admin-nav-cel" aria-label="Admin, atalhos">
    @foreach ($itensAdmin as [$chave, $nome, $icone])
        @include('ficha.admin.menu-link')
    @endforeach
    <details class="a-admin-mais">
        <summary>@include('ficha.partials.icone', ['nome' => 'menu']) Mais</summary>
        <a href="{{ route('ficha.conta.relatorios') }}">Voltar à minha área</a>
    </details>
</nav>
