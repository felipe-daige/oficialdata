@php
    $brl = fn ($cents) => 'R$ '.number_format(((int) $cents) / 100, 2, ',', '.');
    $retorno = !empty($processoVinculado) ? route('app.processos.show', $processoVinculado['id']) : route('app.calculos.index');
@endphp
<div id="calculo-memoria-registrada" class="w-full px-4 sm:px-6 py-6" style="max-width:900px;margin:auto;color:var(--ui-text)">
    <a href="{{ $retorno }}" data-link data-calculo-retorno class="inline-flex items-center underline mb-4" style="min-height:44px;color:var(--ui-action)">
        {{ !empty($processoVinculado) ? 'Voltar ao processo' : 'Voltar aos cálculos' }}
    </a>
    <header class="rounded p-6 mb-4" style="background:#1e293b;color:#fff">
        <h1 class="text-xl font-bold">{{ $calculo->titulo ?: 'Memória registrada' }}</h1>
        <p class="mt-2 text-sm">Memória preservada com os parâmetros originais. Para fazer outro cálculo, use o assistente.</p>
    </header>
    @if(!empty($processoVinculado))
        <p class="mb-4">Processo no seu acervo: <span style="white-space:nowrap">{{ $processoVinculado['numero'] }}</span></p>
    @endif
    <section class="rounded border p-6" style="background:var(--ui-surface);border-color:var(--ui-border)">
        @if($memoria && !$calculo->rascunho)
            <h2 class="font-semibold">Total devido</h2>
            <p class="text-2xl font-bold mt-2">{{ $brl($memoria['total_devido_cents'] ?? $memoria['total_geral_cents'] ?? 0) }}</p>
            <p class="mt-2">{{ $memoria['regime_label'] ?? '' }}</p>
            @foreach($memoria['avisos'] ?? [] as $aviso)
                <p class="mt-3 text-sm">{{ $aviso }}</p>
            @endforeach
            <div class="flex flex-wrap gap-3 mt-4">
                @foreach(['pdf' => 'Baixar memória em PDF', 'excel' => 'Baixar planilha'] as $formato => $rotulo)
                    <form method="POST" action="{{ route('app.atualizacao-judicial.exportar.'.$formato) }}">
                        @csrf
                        <input type="hidden" name="calculo_id" value="{{ $calculo->id }}">
                        @foreach(\Illuminate\Support\Arr::dot($estado) as $chave => $valor)
                            @if($valor !== null && is_scalar($valor))
                                @php
                                    $partes = explode('.', $chave);
                                    $nome = array_shift($partes).implode('', array_map(fn ($parte) => '['.$parte.']', $partes));
                                @endphp
                                <input type="hidden" name="{{ $nome }}" value="{{ is_bool($valor) ? (int) $valor : $valor }}">
                            @endif
                        @endforeach
                        <button type="submit" class="rounded px-4 py-3 border" style="border-color:var(--ui-border);color:var(--ui-action)">{{ $rotulo }}</button>
                    </form>
                @endforeach
            </div>
        @else
            <p>{{ $calculo->rascunho ? 'Esta memória não tem resultado concluído.' : 'Não foi possível atualizar os índices agora. Seus parâmetros continuam preservados.' }}</p>
        @endif
        <a href="{{ route('app.atualizacao-judicial.create', ['fluxo' => 'atualizacao'] + (!empty($processoVinculado) ? ['processo' => $processoVinculado['id']] : [])) }}" data-link
           class="inline-flex items-center underline mt-4" style="min-height:44px;color:var(--ui-action)">Começar outro cálculo no assistente</a>
    </section>
</div>
