@include('autenticado.consulta.partials._tjgo-atendimento-estilos')
@php
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
@endphp
<style>
#pesquisa-nacional fieldset{border:0;padding:0;margin:16px 0 0}
#pesquisa-nacional legend{font-size:14px;font-weight:600;margin-bottom:8px}
#pesquisa-nacional .pn-lista{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:8px}
#pesquisa-nacional .pn-lista label{display:flex;justify-content:space-between;gap:8px;padding:8px 10px;border:1px solid var(--ui-border);border-radius:6px}
#pesquisa-nacional .pn-lista label span:last-child{white-space:nowrap;color:var(--ui-text-muted)}
#pesquisa-nacional .pn-acoes button{margin-right:8px}
#pesquisa-nacional table{width:100%;border-collapse:collapse;margin:8px 0;font-size:15px}
#pesquisa-nacional td{padding:8px 0;border-bottom:1px solid var(--ui-border);vertical-align:top}
#pesquisa-nacional td:last-child{text-align:right}
#pesquisa-nacional tr.pn-total td{font-weight:700;border-bottom:0}
#pesquisa-nacional button[disabled]{opacity:.55;cursor:not-allowed}
</style>
<div class="tjgo-atendimento" id="pesquisa-nacional" data-url-confirmar="{{ route('app.consulta.pesquisa-nacional.confirmar') }}"
     data-taxa="{{ $precos['taxa'] }}">
    <a href="{{ route('app.consulta.nova') }}" data-link>Voltar ao catálogo</a>
    <h1>Pesquisa prévia nacional</h1>
    <p>Procura imóveis em nome de um CPF ou CNPJ nos cartórios de vários estados de uma vez. Cada estado pode concluir em um momento diferente. {{ \App\Support\RegistroImoveisApresentacao::PRAZO_PREVIA }} O valor de um estado que não puder ser pesquisado volta ao seu saldo.</p>
    <p class="tjgo-muted">Você paga a nossa taxa uma vez ({{ $brl($precos['taxa']) }}) e o valor de cartório de cada estado escolhido. O total aparece antes de confirmar.</p>
    @if(session('status'))<div class="tjgo-box" role="status">{{ session('status') }}</div>@endif

    @if($podeAgir)
        <form class="tjgo-box" id="pn-form" novalidate>
            <h2>Nova pesquisa</h2>
            <input type="hidden" name="versao" value="{{ $precos['versao'] }}">
            <input type="hidden" name="chave" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
            <div class="tjgo-grid">
                <label>CPF ou CNPJ <input name="documento" required maxlength="20" autocomplete="off" placeholder="000.000.000-00"></label>
                <label>Nome (opcional) <input name="nome" maxlength="150" autocomplete="off"></label>
            </div>
            <fieldset>
                <legend>Estados</legend>
                <div class="pn-acoes">
                    <button type="button" class="tjgo-secondary" data-pn-todos>Marcar todos</button>
                    <button type="button" class="tjgo-secondary" data-pn-nenhum>Desmarcar todos</button>
                </div>
                <div class="pn-lista">
                    @foreach(collect($precos['ufs'])->sortBy(fn ($v, $uf) => \App\Support\Uf::nome($uf), SORT_LOCALE_STRING) as $uf => $valor)
                        <label><span><input type="checkbox" name="ufs[]" value="{{ $uf }}" data-valor="{{ $valor }}"> {{ \App\Support\Uf::nome($uf) }}</span><span>{{ $brl($valor) }}</span></label>
                    @endforeach
                </div>
            </fieldset>
            <table aria-live="polite">
                <tr><td>Nossa taxa (uma vez)</td><td>{{ $brl($precos['taxa']) }}</td></tr>
                <tr><td>Cartórios (<span data-pn-n>0</span> estados)</td><td data-pn-cartorios>R$ 0,00</td></tr>
                <tr class="pn-total"><td>Total</td><td data-pn-total>{{ $brl($precos['taxa']) }}</td></tr>
            </table>
            <label><input type="checkbox" name="aceite" value="1"> Declaro finalidade legítima para pesquisar este CPF ou CNPJ e entendo que o valor de cartório de um estado já pesquisado não volta.</label>
            <button type="submit" disabled data-pn-enviar>Escolha os estados</button>
            <p class="tjgo-muted" id="pn-aviso" role="status" aria-live="polite"></p>
        </form>
    @endif

    <h2>Seus pedidos</h2>
    @forelse($pedidos as $pedido)
        @php
            $ctx = (array) $pedido->alvo_contexto;
            $linhas = \App\Services\Consultas\Cartorio\PesquisaNacional::andamento($pedido);
            $devolvido = array_sum((array) ($pedido->correlacao['estornos'] ?? [])) + (float) ($pedido->correlacao['taxa_devolvida'] ?? 0);
        @endphp
        <article class="tjgo-box">
            <h2>#{{ $pedido->id }} · {{ \App\Support\Documento::formatar($pedido->alvo_documento) }}</h2>
            <p>{{ count($linhas) }} {{ count($linhas) === 1 ? 'estado' : 'estados' }} · {{ $brl($ctx['preco']['total'] ?? 0) }}@if($devolvido > 0) · {{ $brl($devolvido) }} devolvido @endif · <strong>{{ $pedido->estado === \App\Services\Consultas\Cartorio\PesquisaNacional::CONCLUIDA ? 'Concluída' : 'Em andamento' }}</strong></p>
            <table>
                @foreach($linhas as $l)
                    <tr>
                        <td>{{ $l['nome'] }}<br><span class="tjgo-muted">{{ $l['rotulo'] }}</span></td>
                        <td>@if($l['lote'] && $l['rotulo'] !== 'Não pesquisado, valor devolvido')<a href="{{ route('app.consulta.lote.show', $l['lote']) }}" data-link>Ver resultado</a>@else - @endif</td>
                    </tr>
                @endforeach
            </table>
        </article>
    @empty
        <p class="tjgo-muted">Nenhuma pesquisa ainda.</p>
    @endforelse
    {{ $pedidos->links() }}
</div>
<script src="{{ asset('js/pesquisa-nacional.js') }}?v={{ filemtime(public_path('js/pesquisa-nacional.js')) }}" data-spa-init="initPesquisaNacional"></script>
