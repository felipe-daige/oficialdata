{{--
    Cabeçalho do admin: título e subtítulo da tela, busca de conta e troca de tema. No celular a
    busca e o subtítulo saem e a faixa de atalhos (as sete abas, rolando na horizontal) entra.
    A busca vai para a aba Clientes, então segue a rota que o MenuAdmin der a ela; na própria aba
    Clientes o campo já vem com o termo buscado. Recebe $abas.
--}}
@php
    $abaClientes = collect($abas)->firstWhere('chave', 'clientes');
    // Mesmo corte de 120 caracteres que a tela Clientes aplica à busca.
    $termoBuscado = $abaClientes['atual'] && is_string(request()->query('q')) ? trim(mb_substr(trim(request()->query('q')), 0, 120)) : '';
@endphp
<header class="adm-cab">
    <div class="adm-cab-titulos">
        <h1>@yield('titulo', 'Admin')</h1>
        @hasSection('subtitulo')
            <p class="adm-cab-sub">@yield('subtitulo')</p>
        @endif
    </div>
    <form class="adm-busca" role="search" method="get" action="{{ $abaClientes['href'] }}">
        @include('admin.partials.icone', ['nome' => 'lupa', 'tamanho' => 18])
        <input type="search" name="q" value="{{ $termoBuscado }}" placeholder="Buscar conta, CPF, CNPJ ou e-mail" aria-label="Buscar conta, CPF, CNPJ ou e-mail" autocomplete="off">
    </form>
    <button type="button" class="adm-quadrado" data-tema aria-pressed="false" aria-label="Tema escuro" title="Tema escuro">
        @include('admin.partials.icone', ['nome' => 'lua', 'tamanho' => 20])
    </button>
</header>
<nav class="adm-atalhos" aria-label="Admin, atalhos">
    @foreach ($abas as $item)
        <a href="{{ $item['href'] }}" @if ($item['atual']) aria-current="page" @endif>
            @include('admin.partials.icone', ['nome' => $item['icone'], 'tamanho' => 18])
            {{ $item['rotulo'] }}
            @if ($item['contagem'] > 0)
                <span class="adm-n">{{ $item['contagem'] }}</span>
            @endif
        </a>
    @endforeach
    @if (auth()->user()?->podeAcessarWhatsapp())
        <a href="/app/whatsapp">
            @include('admin.partials.icone', ['nome' => 'whatsapp', 'tamanho' => 18])
            <span>Comunicação</span>
        </a>
    @endif
    <a href="{{ route('app.investigacao.estudio.index') }}">
        @include('admin.partials.icone', ['nome' => 'voltar', 'tamanho' => 18])
        Voltar ao Estúdio
    </a>
</nav>
