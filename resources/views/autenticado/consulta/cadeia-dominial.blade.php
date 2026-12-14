@include('autenticado.consulta.partials._tjgo-atendimento-estilos')
<div class="tjgo-atendimento">
    <a href="{{ route('app.consulta.nova') }}" data-link>Voltar ao catálogo</a>
    <h1>Certidão de cadeia dominial <span style="display:inline-block;vertical-align:middle;margin-left:6px;padding:1px 8px;border-radius:999px;font-size:13px;font-weight:600;line-height:22px;background-color:var(--ui-tint-action-bg);color:var(--ui-tint-action-text);border:1px solid var(--ui-tint-action-border)">Beta</span></h1>
    <p>A sequência de proprietários do imóvel, certificada pelo cartório. O pedido é gratuito: o cartório informa o valor, em geral em até 3 dias úteis, e você aprova antes de qualquer cobrança.</p>
    <p class="tjgo-muted">Depois da aprovação pagamos o cartório e a certidão sai em até {{ \App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte::PRAZO_DIAS_UTEIS }} dias úteis após o pagamento. Fins de semana e feriados sem expediente ficam fora da contagem. Se o cartório não oferecer este tipo, o pedido é encerrado sem cobrança.</p>
    @if(session('status'))<div class="tjgo-box" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="tjgo-box" role="alert" style="border-color:var(--ui-tint-red-text)">{{ $errors->first() }}</div>@endif
    @if($podeAgir)
        <form method="POST" action="{{ route('app.consulta.cadeia-dominial.solicitar') }}" class="tjgo-box">
            @csrf
            <h2>Pedir sem cobrança</h2>
            <div class="tjgo-grid">
                <label>Matrícula <input name="imovel_matricula" required maxlength="20" inputmode="numeric" value="{{ old('imovel_matricula') }}" placeholder="Ex.: 1000"></label>
                <label>Número do cartório <input name="imovel_cartorio" required type="number" min="1" max="99" value="{{ old('imovel_cartorio', 1) }}"></label>
                <label>Município <input name="imovel_municipio" required maxlength="120" value="{{ old('imovel_municipio') }}" placeholder="Ex.: Taquaritinga"></label>
                <label>UF <input name="imovel_uf" required maxlength="2" value="{{ old('imovel_uf') }}" placeholder="SP" style="text-transform:uppercase"></label>
                <label>Finalidade declarada ao cartório
                    <select name="imovel_finalidade" required>
                        <option value="2" @selected(old('imovel_finalidade', '2') == '2')>Investigação jurídica sobre o imóvel</option>
                        <option value="1" @selected(old('imovel_finalidade') == '1')>Avaliação de crédito ou solvência</option>
                        <option value="3" @selected(old('imovel_finalidade') == '3')>Sou titular de direito real sobre o imóvel</option>
                    </select>
                </label>
            </div>
            <button type="submit">Pedir orçamento ao cartório</button>
            <p class="tjgo-muted">Nenhum valor é debitado ao enviar. Você recebe o orçamento por e-mail e WhatsApp.</p>
        </form>
    @endif
    <h2>Seus pedidos</h2>
    @forelse($pedidos as $pedido)
        @php
            $o = $pedido->correlacao['orcamento'] ?? null;
            $i = $pedido->alvo_contexto['imovel'] ?? [];
            $humano = (bool) ($pedido->correlacao['cadeia_conferencia_humana'] ?? false);
            $estado = match(true) {
                $pedido->estado === 'orcamento' => 'Aguardando o valor do cartório',
                $pedido->estado === 'aguarda_aprovacao' => 'Aguardando sua aprovação',
                $pedido->estado === 'quitando' => $humano ? 'Pagamento ao cartório em conferência pela equipe' : 'Pagando o cartório',
                in_array($pedido->estado, ['solicitada', 'processando', 'disponivel'], true) => 'Em emissão no cartório',
                $pedido->estado === 'baixada' => 'Certidão entregue',
                $pedido->estado === 'cancelado' => 'Encerrado sem cobrança',
                default => 'Em acompanhamento',
            };
        @endphp
        <article class="tjgo-box">
            <h2>#{{ $pedido->id }} · Matrícula {{ $i['matricula'] ?? '' }}</h2>
            <p>{{ $i['cartorio'] ?? '' }}º Registro de Imóveis de {{ $i['municipio'] ?? '' }}/{{ $i['uf'] ?? '' }}@if(isset($pedido->correlacao['numero_pedido'])) · protocolo {{ $pedido->correlacao['numero_pedido'] }}@endif</p>
            <p><strong>{{ $estado }}</strong></p>
            @if($o)
                <dl class="tjgo-grid">
                    <div><dt>Emolumento do cartório</dt><dd>{{ \App\Support\Dinheiro::brl((float) $o['emolumento']) }}</dd></div>
                    <div><dt>Taxa de serviço</dt><dd>{{ \App\Support\Dinheiro::brl((float) $o['taxa']) }}</dd></div>
                    <div><dt>Total a debitar do saldo</dt><dd><strong>{{ \App\Support\Dinheiro::brl((float) $o['total']) }}</strong></dd></div>
                    <div><dt>Aprove até</dt><dd>{{ \Carbon\Carbon::parse($o['vence_em'])->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}</dd></div>
                    <div><dt>Prazo depois do pagamento</dt><dd>até {{ \App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte::PRAZO_DIAS_UTEIS }} dias úteis</dd></div>
                </dl>
                @if($pedido->estado === 'aguarda_aprovacao' && $podeAgir && now()->lt(\Carbon\Carbon::parse($o['vence_em'])))
                    <form method="POST" action="{{ route('app.consulta.cadeia-dominial.aprovar', $pedido) }}">
                        @csrf<input type="hidden" name="versao" value="{{ $o['versao'] }}">
                        <label><input type="checkbox" name="aceite" value="1" required>Autorizo o débito de {{ \App\Support\Dinheiro::brl((float) $o['total']) }} do meu saldo e o pagamento do emolumento ao cartório.</label>
                        <button type="submit">Aprovar e debitar {{ \App\Support\Dinheiro::brl((float) $o['total']) }}</button>
                    </form>
                @endif
            @endif
            @if(in_array($pedido->estado, ['orcamento', 'aguarda_aprovacao'], true) && $podeAgir)
                <form method="POST" action="{{ route('app.consulta.cadeia-dominial.cancelar', $pedido) }}">@csrf<button type="submit" class="tjgo-secondary">Cancelar pedido</button></form>
            @endif
            @if($pedido->consulta_lote_id)<a class="tjgo-button tjgo-secondary" href="{{ route('app.consulta.lote.show', $pedido->consulta_lote_id) }}" data-link>Ver acompanhamento e documento</a>@endif
        </article>
    @empty<p class="tjgo-muted">Você ainda não pediu nenhuma certidão de cadeia dominial.</p>@endforelse
    {{ $pedidos->links() }}
</div>
