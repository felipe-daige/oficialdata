@php
    $reais = fn ($valor) => 'R$ '.number_format($valor, 2, ',', '.');
    [$atual, $anterior] = $periodos;
@endphp
<div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-6">
    <h1 data-admin-title class="text-2xl font-semibold text-gray-900 mb-4">Analytics executivo</h1>
    @include('autenticado.admin.partials.nav', ['tab' => 'analytics'])

    <section class="ac-business mb-6" aria-labelledby="recorrencia">
        <div class="ac-business-heading"><h2 id="recorrencia" class="text-lg font-semibold">Base de assinaturas hoje</h2></div>
        <dl class="grid sm:grid-cols-2 gap-4 p-4">
            <div><dt class="text-gray-600">Receita recorrente mensal (MRR)</dt><dd class="text-3xl font-semibold">{{ $reais($mrr) }}</dd></div>
            <div><dt class="text-gray-600">Assinaturas pagantes</dt><dd class="text-3xl font-semibold">{{ number_format($pagantes, 0, ',', '.') }}</dd></div>
        </dl>
    </section>

    <section class="ac-business" aria-labelledby="desempenho">
        <div class="p-4 flex flex-wrap items-center justify-between gap-3">
            <h2 id="desempenho" class="text-lg font-semibold">Desempenho comercial</h2>
            <nav aria-label="Período de análise" class="flex flex-wrap gap-2">
                @foreach([7, 30, 90] as $opcao)
                    <a data-link href="{{ route('app.admin.analytics', ['periodo' => $opcao]) }}"
                       @if($opcao === $dias) aria-current="true" @endif
                       @class(['px-3 py-2 rounded-lg border border-gray-300', 'font-bold underline' => $opcao === $dias])>{{ $opcao }} dias</a>
                @endforeach
            </nav>
        </div>
        <p class="px-4 pb-4 text-gray-600">Dias completos até ontem, no horário de Brasília.</p>
        <div class="grid lg:grid-cols-3 gap-4 px-4 pb-4">
            @foreach(['receita' => 'Receita aprovada', 'compradores' => 'Compradores únicos', 'cadastros' => 'Novos titulares de conta'] as $chave => $rotulo)
                @php
                    $formatar = $chave === 'receita' ? $reais : fn ($valor) => number_format($valor, 0, ',', '.');
                    $delta = $atual[$chave] - $anterior[$chave];
                @endphp
                <article class="rounded-lg border border-gray-200 p-4">
                    <h3 class="font-semibold">{{ $rotulo }}</h3>
                    <p class="text-2xl font-bold mt-2">{{ $formatar($atual[$chave]) }}</p>
                    <p class="text-sm text-gray-600">{{ $atual['intervalo'] }}</p>
                    <p class="mt-4">Anterior · {{ $formatar($anterior[$chave]) }}</p>
                    <p class="text-sm text-gray-600">{{ $anterior['intervalo'] }}</p>
                    <p class="mt-2 font-semibold">{{ $delta == 0 ? 'Sem variação' : ($delta > 0 ? 'Aumento de ' : 'Queda de ').$formatar(abs($delta)) }}</p>
                </article>
            @endforeach
        </div>
    </section>
</div>
