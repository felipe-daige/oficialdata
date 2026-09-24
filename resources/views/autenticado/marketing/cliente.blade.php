{{-- Marketing — ficha do cliente novo.

     Três blocos: como falar (com os modelos de mensagem prontos), o que a pessoa respondeu no
     cadastro e o registro do que já foi conversado. A mensagem sai do WhatsApp ou do e-mail de
     quem clica — o sistema monta o texto e guarda o desfecho.
     Ver docs/plataforma/perfil-marketing.md --}}
@php
    $nome = \App\Support\TextoOficial::nomePessoa($cliente->name.' '.$cliente->sobrenome);
    $telefoneFmt = $cliente->telefone ? \App\Support\TelefoneBr::formatar($cliente->telefone) : null;
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4">
            <a href="{{ route('app.marketing.index') }}" data-link class="text-sm font-semibold text-gray-500 hover:text-gray-800">&larr; Clientes novos</a>
            {{-- Título de página canônico (`text-xl sm:text-2xl`), e é ELE que diz o nome: o card
                 de identidade abaixo não o repete quando `origem="ficha"`. --}}
            <h1 class="text-xl sm:text-2xl font-bold text-gray-900 mt-1">{{ $nome ?: 'Sem nome' }} <span class="text-sm font-mono text-gray-500">#{{ $cliente->id }}</span></h1>
        </div>

        @include('autenticado.marketing.partials.nav', ['tab' => 'clientes'])

        @include('autenticado.marketing.partials.avisos')

        <div class="max-w-3xl">
            <x-marketing.painel-lead
                :cliente="$cliente"
                :perfil-declarado="$perfilDeclarado"
                :historico="$historico"
                :modelos="$modelos"
                origem="ficha" />
        </div>
    </div>
</div>
