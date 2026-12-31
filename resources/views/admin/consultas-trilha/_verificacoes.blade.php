@use('App\Support\Dinheiro')
{{-- As verificações de um monitoramento (ou as sem monitoramento, com `comAlvo`): quando, fonte,
     resultado, tempo, custo e cobrado — redesenho de 21/10/2026. --}}
<table class="w-full text-sm trilha-pedidos-fontes trilha-verificacoes">
    <thead class="text-sm adm-secundario">
        <tr>
            <th class="px-2 py-1.5 text-left">Quando</th>
            @if($comAlvo)
                <th class="px-2 py-1.5 text-left">Conta</th>
                <th class="px-2 py-1.5 text-left">Alvo</th>
            @endif
            <th class="px-2 py-1.5 text-left">Fonte</th>
            <th class="px-2 py-1.5 text-center">Resultado</th>
            <th class="px-2 py-1.5 text-left" title="Da primeira chamada à origem até o registro. Medido desde 21/10/2026.">Tempo</th>
            <th class="px-2 py-1.5 text-right" title="O que o ledger provedor_custos gravou durante a verificação. Numa consulta que cobre vários processos, rateado entre eles.">Custo</th>
            <th class="px-2 py-1.5 text-right" title="Débito da verificação e o motivo. R$ 0 por franquia, mês pago ou cota do plano não deixa linha no extrato, por isso o motivo aparece aqui.">Cobrado</th>
        </tr>
    </thead>
    <tbody>
    @forelse($verificacoes as $exec)
        @php([$_cor, $_fundo] = $_tomMonitor($exec->desfecho))
        <tr data-verificacao="{{ $exec->id }}">
            <td class="px-2 py-1.5 whitespace-nowrap tabular-nums adm-tinta trilha-fcel--fonte" data-label="Quando">{{ $_fmt($exec->created_at) }}</td>
            @if($comAlvo)
                <td class="px-2 py-1.5 trilha-fcel--alvo" data-label="Conta">
                    <a href="{{ route('app.admin.consultas', ['gaveta' => 'trilha'] + ['aba' => 'processos', 'user' => $exec->user_id]) }}" class="adm-tinta hover:underline">{{ $exec->user_nome }}</a>
                    <div class="text-sm adm-secundario">{{ $exec->user_email }}</div>
                </td>
                <td class="px-2 py-1.5 trilha-fcel--alvo" data-label="Alvo">
                    <div class="adm-tinta {{ $exec->tipo === 'processo' ? 'font-mono' : '' }}">{{ $exec->alvo_rotulo ?: '-' }}</div>
                    <div class="text-sm adm-secundario">{{ $exec->tipo_rotulo }}</div>
                    {{-- Situação de HOJE: a linha é história, o selo diz que o acompanhamento acabou. --}}
                    @if(($exec->situacao_alvo ?? null) === 'encerrado')
                        <div class="mt-0.5"><span class="inline-block px-2 py-0.5 rounded text-sm font-semibold" style="color:var(--ui-text-muted);background-color:var(--ui-surface-muted);border:1px solid var(--ui-border)" data-situacao-alvo="encerrado">monitoramento encerrado{{ $exec->encerrado_em ? ' em '.$_fmt($exec->encerrado_em) : '' }}</span></div>
                    @elseif(($exec->situacao_alvo ?? null) === 'pausado')
                        <div class="mt-0.5"><span class="inline-block px-2 py-0.5 rounded text-sm font-semibold" style="color:var(--ui-tint-amber-text);background-color:var(--ui-tint-amber-bg)" data-situacao-alvo="pausado">monitoramento pausado</span></div>
                    @endif
                </td>
            @endif
            <td class="px-2 py-1.5 text-sm adm-tinta trilha-fcel--fonte" data-label="Fonte">{{ $exec->fonte_nome }}</td>
            <td class="text-center px-2 py-1.5 trilha-fcel--resultado" data-label="Resultado">
                <span class="inline-block px-2 py-0.5 rounded text-sm font-semibold" style="color:{{ $_cor }};background-color:{{ $_fundo }}">{{ $exec->desfecho_rotulo }}</span>
            </td>
            <td class="px-2 py-1.5 whitespace-nowrap tabular-nums adm-tinta trilha-fcel--tempo" data-label="Tempo">{{ $exec->tempo_texto }}</td>
            <td class="px-2 py-1.5 text-right whitespace-nowrap tabular-nums adm-tinta trilha-fcel--custo" data-label="Custo">{{ $exec->custo_provedor === null ? '-' : Dinheiro::brl($exec->custo_provedor) }}</td>
            <td class="px-2 py-1.5 text-right whitespace-nowrap trilha-fcel--cobrado" data-label="Cobrado">
                <div class="tabular-nums adm-tinta">{{ $exec->valor_cobrado === null ? '-' : Dinheiro::brl($exec->valor_cobrado) }}</div>
                <div class="text-sm adm-secundario">{{ $exec->cobranca_rotulo }}</div>
                @if($exec->valor_estornado > 0)
                    <div class="text-sm font-semibold" style="color:var(--ui-tint-green-text)">estornado {{ Dinheiro::brl($exec->valor_estornado) }}</div>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="{{ $comAlvo ? 8 : 6 }}" class="px-2 py-3 text-sm adm-secundario">Nenhuma verificação no período.</td></tr>
    @endforelse
    </tbody>
</table>
