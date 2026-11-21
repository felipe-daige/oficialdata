{{-- Marketing — ficha do cliente novo.

     Contato, cadastro e acompanhamento comercial. O WhatsApp abre o inbox interno.
     Ver docs/plataforma/perfil-marketing.md --}}
@php
    $nome = \App\Support\TextoOficial::nomePessoa($cliente->name.' '.$cliente->sobrenome);
    $telefoneFmt = $cliente->telefone ? \App\Support\TelefoneBr::formatar($cliente->telefone) : null;
    $ator = app()->bound(\App\Support\AccountContext::class)
        ? app(\App\Support\AccountContext::class)->actor()
        : auth()->user();
@endphp
<link rel="stylesheet" href="{{ asset('css/marketing-console.css') }}?v={{ filemtime(public_path('css/marketing-console.css')) }}">
<link rel="stylesheet" href="{{ asset('css/comunicacao.css') }}?v={{ filemtime(public_path('css/comunicacao.css')) }}">
<div id="mkt-page" class="mkt-record-page min-h-screen">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <a href="{{ route('app.marketing.index') }}" data-link class="mkt-record-back">&larr; Voltar à fila de contatos</a>
        <div class="mkt-record-heading">
            <div class="mkt-record-person">
                <span class="mkt-avatar mkt-record-avatar" aria-hidden="true">{{ collect(explode(' ', $nome))->filter()->take(2)->map(fn ($parte) => mb_substr($parte, 0, 1))->implode('') }}</span>
                <div>
                    <p class="mkt-eyebrow">Relacionamento · Contato #{{ $cliente->id }}</p>
                    <h1>{{ $nome ?: 'Sem nome' }}</h1>
                    <p class="mkt-record-subtitle">{{ $cliente->empresa ?: 'Empresa não informada' }}</p>
                </div>
            </div>
            @if($ator?->is_admin)
                <a href="{{ route('app.admin.usuarios.show', $cliente->id) }}" data-link class="mkt-record-profile">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m17-13v6m-3-3h6"/><circle cx="9" cy="7" r="4"/></svg>
                    Perfil completo <span aria-hidden="true">↗</span>
                </a>
            @endif
        </div>

        @include('autenticado.marketing.partials.nav', ['tab' => 'clientes'])

        @include('autenticado.marketing.partials.avisos')

        <dl class="mkt-record-summary" aria-label="Resumo do relacionamento">
            <div><dt>Cadastro</dt><dd>{{ \App\Support\HoraBr::de($cliente->created_at, 'd/m/Y') }}</dd></div>
            <div><dt>Último contato</dt><dd>{{ $cliente->ultimo_contato_em ? \App\Support\HoraBr::de($cliente->ultimo_contato_em, 'd/m/Y H:i') : 'Ainda não realizado' }}</dd></div>
            <div><dt>Contatos registrados</dt><dd>{{ $historico->count() }}</dd></div>
        </dl>

        <div id="mkt-painel" class="mkt-record-content" data-spa-init="initMarketingFila">
            <x-marketing.painel-lead
                :cliente="$cliente"
                :perfil-declarado="$perfilDeclarado"
                :historico="$historico"
                :modelos="$modelos"
                origem="ficha" />
        </div>
    </div>
</div>
<script src="{{ asset('js/marketing-fila.js') }}?v={{ filemtime(public_path('js/marketing-fila.js')) }}" defer data-spa-init="initMarketingFila"></script>
