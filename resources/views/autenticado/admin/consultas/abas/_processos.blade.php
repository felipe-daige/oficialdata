@use('App\Support\Dinheiro')
@use('App\Support\Documento')
@use('App\Support\HoraBr')
        {{-- Processos, partes e OAB monitorados — UMA lista (redesenho de 21/10/2026): um monitoramento
             por linha, em monitoramento primeiro, com as verificações dele no expandir. Antes eram duas
             listas (monitoramentos e verificações) que pareciam a mesma coisa. --}}
            <section class="bg-white rounded border border-gray-300 overflow-hidden trilha-caixa" aria-labelledby="trilha-monitoramentos-titulo">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="trilha-monitoramentos-titulo" class="text-base font-semibold text-gray-900">Monitoramentos — processos, partes e OAB <span class="font-normal text-gray-500">· em monitoramento primeiro</span></h2>
                    <span class="text-sm text-gray-500">Clique num monitoramento para ver quando ele rodou · verificações registradas desde 20/10/2026</span>
                </div>
                <div class="overflow-x-auto">
                <table class="w-full text-sm trilha-monitorados">
                    <thead class="bg-gray-50 text-sm text-gray-500">
                        <tr>
                            <th class="px-3 py-2.5"><span class="sr-only">Abrir</span></th>
                            <th class="px-3 py-2.5 text-left">Situação</th>
                            <th class="px-3 py-2.5 text-left">Quem ativou</th>
                            <th class="px-3 py-2.5 text-left">Alvo</th>
                            <th class="px-3 py-2.5 text-left">Início</th>
                            <th class="px-3 py-2.5 text-left">Encerramento</th>
                            <th class="px-3 py-2.5 text-left">Última verificação</th>
                            <th class="px-3 py-2.5 text-right" title="Soma do cobrado nas verificações do período, menos o estornado.">Cobrado</th>
                        </tr>
                    </thead>
                    @forelse($monitoramentos as $mon)
                        @php([$_corSit, $_fundoSit, $_rotSit] = $_tomSituacao($mon->situacao))
                        @php($_chave = $mon->tipo.':'.$mon->alvo_id)
                        @php($_verificacoes = $verificacoesPorAlvo->get($_chave) ?? collect())
                        @php($_aberto = filled($filtros['alvo'] ?? null))
                        <tbody class="border-t border-gray-200" data-monitoramento-alvo="{{ $_chave }}" data-aberto="{{ $_aberto ? '1' : '0' }}">
                            <tr class="trilha-monitorado-cab" style="cursor:pointer"
                                onclick="if(event.target.closest('a'))return;var g=this.closest('tbody'),b=this.querySelector('button[aria-expanded]'),f=g.dataset.aberto==='1';g.dataset.aberto=f?'0':'1';g.querySelector('.trilha-detalhe').hidden=f;b.setAttribute('aria-expanded',f?'false':'true');b.firstElementChild.textContent=f?'▸':'▾';">
                                <td class="px-3 py-2 align-top trilha-mcel--seta">
                                    <button data-admin-control="selection" type="button" class="trilha-seta" aria-controls="trilha-verificacoes-{{ $mon->tipo }}-{{ $mon->alvo_id }}"
                                            aria-expanded="{{ $_aberto ? 'true' : 'false' }}" aria-label="Ver as verificações de {{ $mon->rotulo }}"><span aria-hidden="true">{{ $_aberto ? '▾' : '▸' }}</span></button>
                                </td>
                                <td class="px-3 py-2 align-top whitespace-nowrap trilha-mcel--situacao" data-col="situacao">
                                    <span class="inline-block px-2 py-0.5 rounded text-sm font-semibold" style="color:{{ $_corSit }};background-color:{{ $_fundoSit }}">{{ $_rotSit }}</span>
                                </td>
                                {{-- Quem ativou, não só a conta: a requisição do membro roda como dono (21/10/2026). --}}
                                <td class="px-3 py-2 align-top trilha-mcel--conta" data-col="quem">
                                    @include('autenticado.admin.consultas._quem', ['ator' => $mon->ator_id ? (object) ['id' => $mon->ator_id, 'nome' => $mon->ator_nome, 'email' => $mon->ator_email, 'membro' => $mon->ator_membro] : null,
                                        'dono' => (object) ['id' => $mon->user_id, 'nome' => $mon->user_nome, 'email' => $mon->user_email], 'semAutor' => 'quem ativou não registrado', 'aba' => 'processos'])
                                </td>
                                <td class="px-3 py-2 align-top trilha-mcel--alvo" data-col="alvo">
                                    <div class="text-gray-900 {{ $mon->tipo === 'processo' ? 'font-mono whitespace-nowrap' : '' }}">{{ $mon->rotulo ?: '—' }}</div>
                                    <div class="text-sm text-gray-500">{{ $mon->tipo_rotulo }}{{ $mon->fonte_nome ? ' · '.$mon->fonte_nome : '' }}</div>
                                </td>
                                <td class="px-3 py-2 align-top whitespace-nowrap tabular-nums trilha-mcel--inicio" data-col="inicio">
                                    <div class="text-gray-700">{{ $_fmt($mon->inicio, 'd/m/Y') ?? '—' }}</div>
                                    <div class="text-sm text-gray-500">{{ $_fmt($mon->inicio, 'H:i') }}</div>
                                    <span class="sr-only">{{ $_fmt($mon->inicio) }}</span>
                                </td>
                                <td class="px-3 py-2 align-top whitespace-nowrap tabular-nums trilha-mcel--fim" data-col="fim">
                                    @if($mon->fim)
                                        <div class="text-gray-700" @if($mon->fim_aproximado) title="Cancelada antes de 20/10/2026, quando o encerramento passou a ser gravado: é a última alteração da vigilância." @endif>{{ $mon->fim_aproximado ? '≈ ' : '' }}{{ $_fmt($mon->fim, 'd/m/Y') }}</div>
                                        <div class="text-sm text-gray-500">{{ $_fmt($mon->fim, 'H:i') }}</div>
                                        <span class="sr-only">{{ $_fmt($mon->fim) }}</span>
                                    @elseif($mon->situacao === 'pausado')
                                        <div style="color:var(--ui-tint-amber-text)">pausado</div>
                                    @else
                                        <div class="text-gray-500">em andamento</div>
                                    @endif
                                </td>
                                <td class="px-3 py-2 align-top trilha-mcel--ultima" data-col="ultima">
                                    @if($mon->ultima_verificacao)
                                        @php([$_cor, $_fundo] = $_tomMonitor($mon->ultimo_desfecho))
                                        <div class="text-gray-700 tabular-nums whitespace-nowrap">{{ $_fmt($mon->ultima_verificacao, 'd/m H:i') }}</div>
                                        <div class="mt-0.5"><span class="inline-block px-2 py-0.5 rounded text-sm font-semibold" style="color:{{ $_cor }};background-color:{{ $_fundo }}">{{ $mon->ultimo_rotulo }}</span>
                                            <span class="text-sm text-gray-500 whitespace-nowrap">· {{ number_format((int) $mon->verificacoes, 0, ',', '.') }} no período</span></div>
                                    @else
                                        <div class="text-gray-500">nenhuma no período</div>
                                    @endif
                                </td>
                                <td class="px-3 py-2 align-top text-right whitespace-nowrap tabular-nums trilha-mcel--cobrado" data-col="cobrado">
                                    <div class="font-semibold text-gray-900">{{ Dinheiro::brl($mon->cobrado) }}</div>
                                    @if($mon->cobranca_rotulo)
                                        <div class="text-sm text-gray-500">{{ $mon->cobranca_rotulo }}</div>
                                    @endif
                                </td>
                            </tr>
                            <tr id="trilha-verificacoes-{{ $mon->tipo }}-{{ $mon->alvo_id }}" class="trilha-detalhe" @if(! $_aberto) hidden @endif>
                                <td colspan="8" class="px-3 pb-3 pt-0 trilha-fontes__celula">
                                    @include('autenticado.admin.consultas._verificacoes', ['verificacoes' => $_verificacoes, 'comAlvo' => false])
                                    @if(! $_aberto && (int) $mon->verificacoes > $_verificacoes->count())
                                        <a href="{{ route('app.admin.consultas', array_filter(['aba' => 'processos', 'alvo' => $_chave, 'user' => $filtros['user'] ?? null, 'de' => $filtros['de'] ?? null, 'ate' => $filtros['ate'] ?? null])) }}"
                                           data-link data-no-active class="inline-block mt-2 text-sm hover:underline" style="color:var(--ui-tint-action-text)">Ver todas as {{ number_format((int) $mon->verificacoes, 0, ',', '.') }} verificações deste alvo</a>
                                    @endif
                                </td>
                            </tr>
                        </tbody>
                    @empty
                        <tbody><tr><td colspan="8" class="px-3 py-6 text-center text-gray-500 text-sm">Nenhum monitoramento com estes filtros.</td></tr></tbody>
                    @endforelse
                    {{-- Verificação de alvo que não está em monitoramento nenhum (consulta avulsa de processo,
                         OAB apagada antes do encerramento ser gravado): sem esta linha ela sumiria da trilha. --}}
                    @if($semMonitoramento !== null && $semMonitoramento->total > 0)
                        <tbody class="border-t border-gray-200" data-monitoramento-alvo="sem-monitoramento" data-aberto="0">
                            <tr class="trilha-monitorado-cab" style="cursor:pointer"
                                onclick="if(event.target.closest('a'))return;var g=this.closest('tbody'),b=this.querySelector('button[aria-expanded]'),f=g.dataset.aberto==='1';g.dataset.aberto=f?'0':'1';g.querySelector('.trilha-detalhe').hidden=f;b.setAttribute('aria-expanded',f?'false':'true');b.firstElementChild.textContent=f?'▸':'▾';">
                                <td class="px-3 py-2 align-top trilha-mcel--seta">
                                    <button data-admin-control="selection" type="button" class="trilha-seta" aria-controls="trilha-verificacoes-avulsas" aria-expanded="false"
                                            aria-label="Ver as verificações sem monitoramento"><span aria-hidden="true">▸</span></button>
                                </td>
                                <td colspan="7" class="px-3 py-2 align-top text-gray-700">
                                    <div class="font-semibold">Verificações sem monitoramento</div>
                                    <div class="text-sm text-gray-500">{{ number_format($semMonitoramento->total, 0, ',', '.') }} no recorte — consulta avulsa de processo, ou alvo que não existe mais{{ $semMonitoramento->total > $semMonitoramento->itens->count() ? ' (as '.$semMonitoramento->itens->count().' mais recentes)' : '' }}</div>
                                </td>
                            </tr>
                            <tr id="trilha-verificacoes-avulsas" class="trilha-detalhe" hidden>
                                <td colspan="8" class="px-3 pb-3 pt-0 trilha-fontes__celula">
                                    @include('autenticado.admin.consultas._verificacoes', ['verificacoes' => $semMonitoramento->itens, 'comAlvo' => true])
                                </td>
                            </tr>
                        </tbody>
                    @endif
                </table>
                </div>
            </section>
            <div class="mt-4">{{ $monitoramentos->links() }}</div>
