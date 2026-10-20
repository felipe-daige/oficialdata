@php
    $P = \App\Services\Rpa\PainelSessoes::class;
    $J = \App\Services\Consultas\Saude\PainelFontesProprias::class;
    $cores = ['funciona' => '#047857', 'acessivel' => '#1d4ed8', 'sem_prova' => '#4b5563', 'em_confirmacao' => '#b45309',
        'com_falha' => '#c2410c', 'fora' => '#b91c1c', 'desligada' => '#6b7280'];
    $rotulos = ['funciona' => 'funciona', 'acessivel' => 'acessível, consulta não comprovada', 'sem_prova' => 'sem prova',
        'em_confirmacao' => 'em confirmação', 'com_falha' => 'com falha', 'fora' => 'fora da venda', 'desligada' => 'desligada'];
    $titulos = ['funciona' => 'Funcionando', 'acessivel' => 'Só porta ou sessão', 'sem_prova' => 'Sem prova', 'em_confirmacao' => 'Em confirmação',
        'com_falha' => 'Com falha', 'fora' => 'Fora da venda', 'desligada' => 'Desligadas'];
    $venda = ['a_venda' => 'à venda', 'suspensa' => 'suspensa à mão', 'pausada' => 'pausada (env)', 'fora' => 'fora (breaker)', 'desligada' => 'não habilitada'];
    $comoPorta = ['automatico' => 'teste automático', 'tela' => 'tela conferida', 'manual' => 'teste manual'];
    $comoConsulta = ['consulta' => 'consulta real', 'canario' => 'canário de consulta'];
    $visiveis = $todas ? $linhas : array_values(array_filter($linhas, fn ($l) => ! in_array($l['estado'], ['funciona', 'desligada'], true)));
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6" data-admin-intro>
            <h1 class="sr-only" data-admin-title>Admin — Todas as fontes</h1>
<x-admin.ajuda>
Toda fonte própria, com quatro perguntas separadas: está à venda, a porta de entrada responde, há falha técnica
                (breaker ou sessão) e houve consulta funcional. "Funciona" exige consulta real ou canário de consulta nas últimas
                {{ $J::JANELA_CONSULTA_HORAS }} horas; porta respondendo ou sessão viva sozinhas não provam consulta. Nada aqui muda a venda.
</x-admin.ajuda>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'todas-fontes'])

        @foreach(['sucesso' => '#047857', 'erro' => '#b91c1c'] as $chave => $cor)
            @if(session($chave))
                <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700"
                     style="border-left-color:{{ $cor }}">{{ session($chave) }}</div>
            @endif
        @endforeach

        <section class="mb-6 grid gap-3 grid-cols-2 md:grid-cols-4">
            @foreach($titulos as $estado => $titulo)
                <div class="bg-white border border-gray-300 border-l-4 rounded p-4" style="border-left-color:{{ $cores[$estado] }}" data-contador="{{ $estado }}">
                    <p class="text-sm text-gray-500">{{ $titulo }}</p>
                    <p class="text-2xl font-bold text-gray-900">{{ $contadores[$estado] }}</p>
                </div>
            @endforeach
        </section>

        <section class="mb-6">
            <div class="flex flex-wrap items-baseline justify-between gap-2 mb-2">
                <h2 class="text-base font-bold text-gray-900">
                    {{ $todas ? 'Todas as '.$contadores['total'].' fontes próprias' : 'Precisam de atenção' }}
                </h2>
                @if($todas)
                    <a href="/app/admin/sessoes/fontes" data-link class="text-sm font-semibold underline text-gray-900">Só o que precisa de atenção</a>
                @else
                    <a href="/app/admin/sessoes/fontes?todas=1" data-link class="text-sm font-semibold underline text-gray-900">Mostrar todas ({{ $contadores['total'] }})</a>
                @endif
            </div>

            @if($visiveis === [])
                <div class="bg-white border border-gray-300 border-l-4 rounded p-3 text-sm text-gray-700" style="border-left-color:#047857">Nada precisa de atenção.</div>
            @else
                <div class="bg-white border border-gray-300 rounded p-4 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-gray-500">
                                <th class="py-1 pr-3 font-normal">Fonte e portal</th>
                                <th class="py-1 pr-3 font-normal">Estado</th>
                                <th class="py-1 pr-3 font-normal">Venda</th>
                                <th class="py-1 pr-3 font-normal whitespace-nowrap">Porta de entrada</th>
                                <th class="py-1 pr-3 font-normal whitespace-nowrap">Saúde técnica</th>
                                <th class="py-1 pr-3 font-normal whitespace-nowrap">Consulta funcional</th>
                                <th class="py-1 font-normal">Verificar</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($visiveis as $l)
                                <tr class="border-t border-gray-300 align-top" data-fonte="{{ $l['chave'] }}">
                                    <td class="py-2 pr-3 text-gray-900">
                                        {{ $l['nome'] }}
                                        <span class="block text-gray-500">{{ $l['chave'] }} · {{ $l['portal'] }}</span>
                                        @if($l['venda'] === 'suspensa' && $l['mensagem'])
                                            <span class="block mt-1 text-gray-700">Motivo: {{ $l['mensagem'] }}</span>
                                        @endif
                                    </td>
                                    <td class="py-2 pr-3">
                                        <span class="inline-block text-xs font-semibold rounded px-2 py-0.5" style="background-color:{{ $cores[$l['estado']] }};color:#ffffff">{{ $rotulos[$l['estado']] }}</span>
                                        @if($l['desde'] && $l['estado'] !== 'funciona')
                                            <span class="block text-gray-500 mt-1 whitespace-nowrap">desde {{ $P::hora($l['desde']) }}</span>
                                        @endif
                                    </td>
                                    <td class="py-2 pr-3 text-gray-700 whitespace-nowrap">{{ $venda[$l['venda']] }}</td>
                                    <td class="py-2 pr-3 text-gray-700">
                                        @if($l['porta']['estado'] === 'falha')
                                            <span class="font-semibold" style="color:#b91c1c">falha</span>
                                        @elseif($l['porta']['estado'] === 'ok')
                                            responde
                                        @else
                                            {{ $l['porta']['em'] ? 'teste vencido' : 'sem teste' }}
                                        @endif
                                        @if($l['porta']['em'])
                                            <span class="block text-gray-500">{{ $P::hora($l['porta']['em']) }} · {{ $comoPorta[$l['porta']['como']] ?? '' }}</span>
                                        @endif
                                    </td>
                                    <td class="py-2 pr-3 text-gray-700 whitespace-nowrap">
                                        @if($l['saude']['estado'] === 'falha')
                                            <span class="font-semibold" style="color:#b91c1c">{{ $l['saude']['como'] === 'sessao' ? 'sessão caída' : 'falha publicada' }}</span>
                                        @elseif($l['saude']['estado'] === 'instavel')
                                            instável
                                        @else
                                            {{ $l['saude']['como'] === 'sessao' ? 'sessão viva' : 'sem falha registrada' }}
                                        @endif
                                    </td>
                                    <td class="py-2 pr-3 text-gray-700">
                                        @if($l['consulta']['em'])
                                            {{ $P::hora($l['consulta']['em']) }}
                                            <span class="block text-gray-500">{{ $comoConsulta[$l['consulta']['como']] ?? '' }}{{ $l['consulta']['recente'] ? '' : ' · antiga' }}</span>
                                        @else
                                            nunca
                                        @endif
                                    </td>
                                    <td class="py-2 text-sm">
                                        @php($opcao = $verificacao->opcao($l['chave']))
                                        @php($pedida = $verificacao->emAndamento($l['chave']))
                                        @if($opcao['comando'] === null)
                                            <span class="text-gray-500">{{ $opcao['motivo'] }}</span>
                                        @elseif($pedida)
                                            <span class="text-gray-700 whitespace-nowrap">pedida às {{ $P::hora($pedida) }}</span>
                                        @else
                                            @php($pago = $opcao['pago'] ?? false)
                                            @php($custo = $opcao['custo_rotulo'] ?? ($opcao['custo'] > 0 ? 'até R$ '.number_format($opcao['custo'], 2, ',', '.') : 'grátis'))
                                            @php($aviso = $pago ? 'Teste de PORTA, não é consulta: um GET na API pelo proxy residencial pago ('.$custo.'). Rodar agora?' : 'Este teste gasta '.$custo.' de captcha. Rodar agora?')
                                            <form method="POST" action="{{ route('app.admin.sessoes.fontes.verificar', $l['chave']) }}"
                                                  @if($pago || $opcao['custo'] > 0) onsubmit="if (!confirm(@js($aviso))) { return false; } this.elements.confirmado.value = '1'; return true;" @endif>
                                                @csrf
                                                <input type="hidden" name="confirmado" value="0">
                                                <button data-admin-button="secondary" type="submit" class="min-h-9 text-sm whitespace-nowrap">{{ ($opcao['tipo'] ?? null) === 'porta' ? 'Testar porta' : 'Verificar agora' }}</button>
                                                <span class="block text-gray-500 mt-1">{{ $custo }}</span>
                                                @if(($opcao['tipo'] ?? null) === 'porta')
                                                    <span class="block text-gray-500">não prova consulta</span>
                                                @endif
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</div>
