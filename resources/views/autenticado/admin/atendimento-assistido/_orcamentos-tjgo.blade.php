@include('autenticado.consulta.partials._tjgo-atendimento-estilos')
<section class="tjgo-atendimento" style="padding:0;max-width:none">
    <h2>Orçamentos TJGO ({{ $orcamentosTjgo->count() }})</h2>
    <p class="tjgo-muted">Pedidos sem cobrança. Confira os dados e as custas antes de cotar. Emissão e pagamento aguardam a aprovação do cliente.</p>
    @foreach($orcamentosTjgo as $pedido)
        @php $o = $pedido->correlacao['orcamento'] ?? []; @endphp
        <article class="tjgo-box">
            <h2>#{{ $pedido->id }} · {{ $nomeFonte($pedido->tipo) }}</h2>
            <p>{{ $pedido->user?->name }} · {{ $pedido->alvo_contexto['pedido']['nome'] ?? '' }} · {{ \App\Support\Documento::formatar($pedido->alvo_documento) }}</p>
            <p class="tjgo-muted">{{ $pedido->estado === 'orcamento' ? 'Precisa de orçamento' : 'Aguarda aprovação do cliente' }}</p>
            <dl class="tjgo-grid">@foreach($pedido->alvo_contexto['pedido'] ?? [] as $rotulo => $valor)<div><dt>{{ str_replace('_', ' ', $rotulo) }}</dt><dd>{{ $valor }}</dd></div>@endforeach</dl>
            <a href="{{ \App\Services\Consultas\Tjgo\CertidoesAssistidas::portal($pedido->tipo) }}" target="_blank" rel="noopener">Conferir modalidade na origem</a>
            <form method="POST" action="{{ route('app.admin.atendimento-assistido.cotar-tjgo', $pedido) }}">
                @csrf
                <div class="tjgo-grid">
                    <label>Custas conferidas (R$)<input name="custas" type="number" min="0.01" max="100000" step="0.01" required value="{{ isset($o['custas_centavos']) ? number_format($o['custas_centavos'] / 100, 2, '.', '') : '' }}"></label>
                    <label>Serviço (R$)<input name="servico" type="number" min="0" max="100000" step="0.01" required value="{{ isset($o['servico_centavos']) ? number_format($o['servico_centavos'] / 100, 2, '.', '') : '' }}"></label>
                    <label>Distribuidor / unidade competente<input name="distribuidor" maxlength="250" required value="{{ $o['distribuidor'] ?? '' }}"></label>
                    <label>Referência da custa conferida (tabela, cálculo, data)<input name="referencia_custas" maxlength="1000" required value="{{ $o['referencia_custas'] ?? '' }}"></label>
                    <label>Prazo de entrega estimado (dias corridos)<input name="prazo_dias" type="number" min="1" max="90" required value="{{ $o['prazo_dias'] ?? '' }}"></label>
                    <label>Validade do orçamento (dias)<input name="validade_dias" type="number" min="1" max="30" required value="7"></label>
                </div>
                <label style="margin-top:14px">Escopo e condições para aprovação do cliente<textarea name="escopo" rows="3" required maxlength="2000">{{ $o['escopo'] ?? '' }}</textarea></label>
                <button data-admin-button="secondary" type="submit">Enviar orçamento para aprovação</button>
            </form>
        </article>
    @endforeach
</section>
