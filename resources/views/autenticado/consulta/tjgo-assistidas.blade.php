@include('autenticado.consulta.partials._tjgo-atendimento-estilos')
<div class="tjgo-atendimento">
    <a href="{{ route('app.consulta.nova') }}" data-link>Voltar ao catálogo</a>
    <h1>Certidões TJGO com atendimento</h1>
    <p>Solicite o orçamento. A equipe confere o pedido e informa as custas, o serviço e o prazo. Você aprova o total antes da cobrança e da emissão.</p>
    <p class="tjgo-muted">As negativas automáticas gratuitas no tribunal continuam no catálogo. Este atendimento cobre solicitações com guia ou análise do distribuidor. Uma análise manual não significa certidão positiva.</p>
    @if(session('status'))<div class="tjgo-box" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="tjgo-box" role="alert" style="border-color:var(--ui-tint-red-text)">{{ $errors->first() }}</div>@endif
    <form method="POST" action="{{ route('app.consulta.tjgo-assistidas.solicitar') }}" class="tjgo-box">
        @csrf
        <h2>Solicitar orçamento sem cobrança</h2>
        <div class="tjgo-grid">
            <label>Certidão
                <select name="fonte" required>
                    @foreach($modalidades as $chave => $m)
                        <option value="{{ $chave }}" @selected(old('fonte', $fonteEscolhida) === $chave)>{{ $m['nome'] }}</option>
                    @endforeach
                </select>
            </label>
            <label>Pessoa ou empresa do seu cadastro
                <select name="alvo" required>
                    <option value="">Escolha um cadastro</option>
                    @foreach($alvos as $alvo)
                        <option value="{{ $alvo['id'] }}" @selected(old('alvo') === $alvo['id'])>{{ $alvo['nome'] }} · {{ \App\Support\Documento::formatar($alvo['documento']) }}</option>
                    @endforeach
                </select>
            </label>
            <label>Comarca ou unidade competente <input name="comarca" required maxlength="160" value="{{ old('comarca') }}" placeholder="Informe a comarca pretendida"></label>
            <label>Área, para certidões de análise manual
                <select name="area"><option value="">Conforme a modalidade escolhida</option><option @selected(old('area') === 'Cível')>Cível</option><option @selected(old('area') === 'Criminal')>Criminal</option></select>
            </label>
            <label>Nome da mãe: nas modalidades exclusivas PF <input name="nome_mae" maxlength="200" value="{{ old('nome_mae') }}"></label>
            <label>Nascimento: nas modalidades exclusivas PF <input name="nascimento" type="date" value="{{ old('nascimento') }}"></label>
            <label>Número do processo: narrativa ou execução <input name="processo" maxlength="120" value="{{ old('processo') }}"></label>
            <label>OAB/UF, complemento, período e tipo: prática forense <input name="oab_periodo" maxlength="500" value="{{ old('oab_periodo') }}" placeholder="Quantitativa ou normal/detalhada"></label>
        </div>
        <label style="margin-top:14px">Finalidade e conteúdo necessário
            <textarea name="finalidade" data-sem-contador data-sem-atalhos required maxlength="1000" rows="3" placeholder="Descreva o conteúdo pretendido; em processo físico, informe também a serventia.">{{ old('finalidade') }}</textarea>
        </label>
        <button type="submit">Solicitar orçamento</button>
        <p class="tjgo-muted">Nenhuma guia é emitida e nenhum valor é debitado ao enviar esta solicitação.</p>
    </form>
    <h2>Seus pedidos</h2>
    @forelse($pedidos as $pedido)
        @php
            $o = $pedido->correlacao['orcamento'] ?? null;
            $expirou = $o && now()->gte(\Carbon\Carbon::parse($o['expira_em']));
            $estado = match($pedido->estado) {
                'orcamento' => 'Aguardando orçamento', 'aguarda_aprovacao' => $expirou ? 'Orçamento expirado' : 'Aguardando sua aprovação',
                'solicitada', 'processando', 'disponivel' => 'Em atendimento', 'baixada' => 'Documento entregue',
                'cancelado' => 'Cancelado sem cobrança', 'falhou' => 'Emissão encerrada: confira o resultado', default => 'Em acompanhamento',
            };
        @endphp
        <article class="tjgo-box">
            <h2>#{{ $pedido->id }} · {{ $modalidades[$pedido->tipo]['nome'] }}</h2>
            <p>{{ $pedido->alvo_contexto['pedido']['nome'] ?? '' }} · {{ \App\Support\Documento::formatar($pedido->alvo_documento) }}</p>
            <p><strong>{{ $estado }}</strong></p>
            @if($o)
                <dl class="tjgo-grid">
                    <div><dt>Custas do TJGO</dt><dd>{{ \App\Support\Dinheiro::brl($o['custas_centavos'] / 100) }}</dd></div>
                    <div><dt>Serviço</dt><dd>{{ \App\Support\Dinheiro::brl($o['servico_centavos'] / 100) }}</dd></div>
                    <div><dt>Total a debitar do saldo</dt><dd><strong>{{ \App\Support\Dinheiro::brl($o['total_centavos'] / 100) }}</strong></dd></div>
                    <div><dt>Prazo estimado após aprovação</dt><dd>{{ $o['prazo_dias'] }} dias corridos</dd></div>
                    <div><dt>Distribuidor / unidade</dt><dd>{{ $o['distribuidor'] }}</dd></div>
                    <div><dt>Validade do orçamento</dt><dd>{{ \Carbon\Carbon::parse($o['expira_em'])->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}</dd></div>
                </dl>
                <p>{{ $o['escopo'] }}</p>
                @if($pedido->estado === 'aguarda_aprovacao' && ! $expirou)
                    <form method="POST" action="{{ route('app.consulta.tjgo-assistidas.aprovar', $pedido) }}">
                        @csrf<input type="hidden" name="versao" value="{{ $o['versao'] }}">
                        <label><input type="checkbox" name="aceite" value="1" required>Autorizo o débito de {{ \App\Support\Dinheiro::brl($o['total_centavos'] / 100) }} do meu saldo e a emissão com as custas e o escopo acima.</label>
                        <button type="submit">Aprovar e debitar {{ \App\Support\Dinheiro::brl($o['total_centavos'] / 100) }}</button>
                    </form>
                @endif
            @endif
            @if(in_array($pedido->estado, \App\Services\Consultas\Tjgo\OrcamentoCertidao::PREVIOS, true))
                <form method="POST" action="{{ route('app.consulta.tjgo-assistidas.cancelar', $pedido) }}">@csrf<button type="submit" class="tjgo-secondary">Cancelar solicitação</button></form>
            @endif
            @if($pedido->consulta_lote_id)<a class="tjgo-button tjgo-secondary" href="{{ route('app.consulta.lote.show', $pedido->consulta_lote_id) }}" data-link>Ver acompanhamento e documento</a>@endif
        </article>
    @empty<p class="tjgo-muted">Você ainda não solicitou atendimento.</p>@endforelse
    {{ $pedidos->links() }}
</div>
