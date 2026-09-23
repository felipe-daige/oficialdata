{{-- Marketing — ficha do cliente novo.

     Três blocos: como falar (com os modelos de mensagem prontos), o que a pessoa respondeu no
     cadastro e o registro do que já foi conversado. A mensagem sai do WhatsApp ou do e-mail de
     quem clica — o sistema monta o texto e guarda o desfecho.
     Ver docs/plataforma/perfil-marketing.md --}}
@php
    use App\Support\HoraBr;

    $nome = trim($cliente->name.' '.$cliente->sobrenome);
    $telefoneFmt = $cliente->telefone ? \App\Support\TelefoneBr::formatar($cliente->telefone) : null;
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4">
            <a href="{{ route('app.marketing.index') }}" data-link class="text-sm font-semibold text-gray-500 hover:text-gray-800">&larr; Clientes novos</a>
            <h1 class="text-lg sm:text-xl font-bold text-gray-900 mt-1">{{ $nome ?: 'Sem nome' }} <span class="text-sm font-mono text-gray-500">#{{ $cliente->id }}</span></h1>
        </div>

        @include('autenticado.marketing.partials.nav', ['tab' => 'clientes'])

        @if(session('status'))
            <div class="mb-4 rounded border p-3 text-sm" style="border-color:var(--ui-tint-green-border); background-color:var(--ui-tint-green-bg); color:var(--ui-tint-green-text)" role="status">
                {{ session('status') }}
            </div>
        @endif

        @if($errors->any())
            <div class="mb-4 rounded border p-3 text-sm" style="border-color:var(--ui-tint-red-border); background-color:var(--ui-tint-red-bg); color:var(--ui-tint-red-text)" role="alert">
                <p class="font-bold">O contato não foi registrado.</p>
                <ul class="mt-1 list-disc pl-5 space-y-0.5">
                    @foreach($errors->all() as $erro)
                        <li>{{ $erro }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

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
