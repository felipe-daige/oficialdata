@use('App\Support\Dinheiro')

@component('admin.partials.gaveta', ['id' => 'notas-fiscais', 'titulo' => 'Notas Fiscais', 'icone' => 'doc', 'larga' => true])
    <form class="adm-form" method="GET" action="{{ route('app.admin.dinheiro') }}">
        <input type="hidden" name="gaveta" value="notas-fiscais">
        <div class="adm-campos">
            <label>Buscar Pagamento
                <input type="search" name="q" value="{{ $notas['q'] }}" placeholder="Nome, e-mail, CPF ou CNPJ">
            </label>
            <button class="odBotao principal" type="submit">Buscar</button>
            <a class="odBotao" href="{{ route('app.admin.dinheiro', ['gaveta' => 'notas-fiscais']) }}">Limpar</a>
        </div>
    </form>
    @if ($notas['notasIndisponiveis'])
        <p class="adm-aviso at">Notas indisponíveis. Aguarde a resposta do Asaas para confirmar o estado das emissões.</p>
    @endif
    <section class="bloco">
        <div class="bt"><h2>Pagamentos Aprovados no Asaas</h2></div>
        @forelse ($notas['pagamentos'] as $pagamento)
            @include('admin.partials.nota-pagamento')
        @empty
            <p class="vazio">Nenhum pagamento encontrado.</p>
        @endforelse
    </section>
    <section class="bloco">
        <div class="bt"><h2>Notas Emitidas</h2></div>
        @forelse ($notas['notas'] as $nota)
            <details class="ln">
                <summary class="odBotao">{{ $nota['number'] ?? $nota['id'] }}, {{ $notas['situacoes'][$nota['status']][0] ?? $nota['status'] }}</summary>
                <p class="rt">{{ $nota['effectiveDate'] ?? '' }}, {{ $nota['externalReference'] ?? $nota['id'] }}, {{ Dinheiro::brl((float) ($nota['value'] ?? 0)) }}</p>
                @if (! empty($nota['statusDescription']))
                    <p>{{ $nota['statusDescription'] }}</p>
                @endif
                @foreach (['pdfUrl' => 'PDF', 'xmlUrl' => 'XML'] as $campo => $rotulo)
                    @if (! empty($nota[$campo]))
                        <a class="odBotao" href="{{ $nota[$campo] }}" target="_blank" rel="noopener">{{ $rotulo }}</a>
                    @endif
                @endforeach
                @if (($nota['status'] ?? '') === 'AUTHORIZED')
                    <form class="adm-form" method="POST" action="{{ route('app.admin.notas-fiscais.cancelar', $nota['id']) }}"
                        onsubmit="return confirm('Pedir o cancelamento definitivo desta nota à prefeitura?')">
                        @csrf
                        <input type="hidden" name="_gaveta" value="notas-fiscais">
                        <label>Motivo <input name="motivo" maxlength="200" minlength="5" required></label>
                        <button type="submit" class="odBotao perigo">Pedir Cancelamento</button>
                    </form>
                @endif
            </details>
        @empty
            <p class="vazio">Nenhuma nota disponível.</p>
        @endforelse
    </section>
@endcomponent
