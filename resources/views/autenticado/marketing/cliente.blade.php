{{-- Marketing — ficha do cliente novo.

     Três blocos: como falar (com os modelos de mensagem prontos), o que a pessoa respondeu no
     cadastro e o registro do que já foi conversado. A mensagem sai do WhatsApp ou do e-mail de
     quem clica — o sistema monta o texto e guarda o desfecho.
     Ver docs/plataforma/perfil-marketing.md --}}
@php
    use App\Support\HoraBr;

    $nome = trim($cliente->name.' '.$cliente->sobrenome);
    $telefoneFmt = $cliente->telefone ? \App\Support\TelefoneBr::formatar($cliente->telefone) : null;
    $corResultado = [
        'pendente' => '#b45309',
        'respondeu' => '#1d4ed8',
        'sem_resposta' => '#6b7280',
        'agendado' => '#7c3aed',
        'convertido' => '#15803d',
        'descartado' => '#b91c1c',
    ];
    $trialAtivo = $cliente->trial_used && $cliente->trial_expires_at && \Carbon\Carbon::parse($cliente->trial_expires_at)->isFuture();
    $encerrado = in_array((string) $cliente->ultimo_contato_resultado, \App\Models\ContatoMarketing::RESULTADOS_ENCERRADOS, true);
    $retorno = $cliente->proximo_retorno_em && ! $encerrado ? \Carbon\Carbon::parse($cliente->proximo_retorno_em) : null;
    $atrasado = $retorno && $retorno->isPast();
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4">
            <a href="{{ route('app.marketing.index') }}" data-link class="text-sm font-semibold text-gray-500 hover:text-gray-800">&larr; Clientes novos</a>
            <h1 class="text-lg sm:text-xl font-bold text-gray-900 mt-1">{{ $nome ?: 'Sem nome' }} <span class="text-sm font-mono text-gray-500">#{{ $cliente->id }}</span></h1>
            <div class="mt-1 flex flex-wrap gap-1">
                @if($cliente->ultimo_contato_resultado)
                    <span class="px-1.5 py-0.5 rounded text-sm font-bold uppercase text-white" style="background-color:{{ $corResultado[$cliente->ultimo_contato_resultado] ?? '#6b7280' }}">{{ $resultados[$cliente->ultimo_contato_resultado] ?? $cliente->ultimo_contato_resultado }}</span>
                @else
                    <span class="px-1.5 py-0.5 rounded text-sm font-bold uppercase text-white" style="background-color:#b45309">nunca contatado</span>
                @endif
                @if($cliente->marketing_opt_in)
                    <span class="px-1.5 py-0.5 rounded text-sm font-bold uppercase text-white" style="background-color:#15803d">aceitou contato de marketing</span>
                @else
                    <span class="px-1.5 py-0.5 rounded text-sm font-bold uppercase text-white" style="background-color:#b45309">não aceitou marketing</span>
                @endif
                @if(! $cliente->email_verified_at)
                    <span class="px-1.5 py-0.5 rounded text-sm font-bold uppercase text-white" style="background-color:#b45309">e-mail não confirmado</span>
                @endif
                @if($trialAtivo)
                    <span class="px-1.5 py-0.5 rounded text-sm font-bold uppercase text-white" style="background-color:#7c3aed">em teste até {{ HoraBr::de($cliente->trial_expires_at, 'd/m/Y') }}</span>
                @endif
            </div>
        </div>

        @include('autenticado.marketing.partials.nav', ['tab' => 'clientes'])

        @if($retorno)
            <div class="mb-4 rounded border p-3 text-sm"
                 style="border-color:{{ $atrasado ? 'var(--ui-tint-red-border)' : 'var(--ui-tint-amber-border)' }}; background-color:{{ $atrasado ? 'var(--ui-tint-red-bg)' : 'var(--ui-tint-amber-bg)' }}; color:{{ $atrasado ? 'var(--ui-tint-red-text)' : 'var(--ui-tint-amber-text)' }}">
                <strong>{{ $atrasado ? 'Retorno atrasado' : 'Retorno combinado' }}:</strong>
                {{ HoraBr::de($retorno, 'd/m/Y H:i') }}. Registrar um contato novo substitui esta data.
            </div>
        @endif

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
