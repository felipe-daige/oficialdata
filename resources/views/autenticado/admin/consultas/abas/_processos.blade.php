@use('App\Support\Dinheiro')
@use('App\Support\Documento')
@use('App\Support\HoraBr')
        {{-- Monitoramentos: um por alvo, com início e encerramento, em monitoramento primeiro
             (20/10/2026). Responde "o que está sendo acompanhado"; o histórico abaixo responde "o que
             rodou". Os dois na aba de processos e OAB. --}}
            <section class="bg-white rounded border border-gray-300 overflow-hidden" aria-labelledby="trilha-monitoramentos-titulo">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <h2 id="trilha-monitoramentos-titulo" class="text-lg font-semibold text-gray-900">Monitoramentos — processos, partes e OAB</h2>
                    <div class="text-sm text-gray-500 mt-0.5">
                        Um por alvo, com início e encerramento. Em monitoramento primeiro, depois pausados e encerrados.
                    </div>
                    @include('autenticado.admin.consultas._situacoes', ['situacoes' => $_situacoes($contagemMonitoramentos)])
                </div>
                <div class="overflow-x-auto">
                <table class="w-full text-sm tabela-cards">
                    <thead class="bg-gray-50 text-sm text-gray-500">
                        <tr>
                            <th class="px-3 py-2.5 text-left">Situação</th>
                            <th class="px-3 py-2.5 text-left">Conta</th>
                            <th class="px-3 py-2.5 text-left">Alvo</th>
                            <th class="px-3 py-2.5 text-left">Início</th>
                            <th class="px-3 py-2.5 text-left">Encerramento</th>
                            <th class="px-3 py-2.5 text-right" title="Verificações registradas desde 20/10/2026">Verificações</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                    @forelse($monitoramentos as $mon)
                        @php([$_corSit, $_fundoSit, $_rotSit] = $_tomSituacao($mon->situacao))
                        <tr data-monitoramento-alvo="{{ $mon->tipo }}:{{ $mon->alvo_id }}">
                            <td class="px-3 py-2 align-top whitespace-nowrap" data-label="Situação">
                                <span class="inline-block px-2 py-0.5 rounded text-sm font-semibold" style="color:{{ $_corSit }};background-color:{{ $_fundoSit }}">{{ $_rotSit }}</span>
                            </td>
                            <td class="px-3 py-2 align-top" data-label="Conta">
                                <div>
                                    <a href="{{ route('app.admin.consultas', ['user' => $mon->user_id]) }}" class="text-gray-900 hover:underline">{{ $mon->user_nome }}</a>
                                    <div class="text-sm text-gray-500">{{ $mon->user_email }}</div>
                                </div>
                            </td>
                            {{-- O alvo filtra o histórico de verificações abaixo por ele. Tipo e fonte vão
                                 de legenda: numa coluna própria, o nome do tribunal espremia a tabela. --}}
                            <td class="px-3 py-2 align-top text-gray-900" data-label="Alvo">
                                <div>
                                    <a href="{{ route('app.admin.consultas', array_filter(['user' => $filtros['user'] ?? null, 'monitoramento_tipo' => $mon->tipo, 'q' => $mon->rotulo])) }}"
                                       class="hover:underline {{ $mon->tipo === 'processo' ? 'font-mono whitespace-nowrap' : '' }}" title="Ver as verificações deste alvo">{{ $mon->rotulo ?: '—' }}</a>
                                    <div class="text-sm text-gray-500">{{ $mon->tipo_rotulo }}{{ $mon->fonte_nome ? ' · '.$mon->fonte_nome : '' }}</div>
                                </div>
                            </td>
                            <td class="px-3 py-2 align-top text-gray-700 whitespace-nowrap tabular-nums" data-label="Início">{{ $_fmt($mon->inicio) ?? '—' }}</td>
                            <td class="px-3 py-2 align-top whitespace-nowrap tabular-nums" data-label="Encerramento">
                                @if($mon->fim)
                                    <span class="text-gray-700" @if($mon->fim_aproximado) title="Cancelada antes de 20/10/2026, quando o encerramento passou a ser gravado: é a última alteração da vigilância." @endif>{{ $mon->fim_aproximado ? '≈ ' : '' }}{{ $_fmt($mon->fim) }}</span>
                                @else
                                    <span class="text-gray-500">em andamento</span>
                                @endif
                            </td>
                            <td class="px-3 py-2 align-top text-right whitespace-nowrap" data-label="Verificações">
                                <div>
                                    <div class="font-semibold tabular-nums text-gray-900">{{ number_format((int) $mon->verificacoes, 0, ',', '.') }}</div>
                                    @if($mon->ultima_verificacao)
                                        <div class="text-sm text-gray-500">última {{ $_fmt($mon->ultima_verificacao) }}</div>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-6 text-center text-gray-500 text-sm">Nenhum monitoramento com estes filtros.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                </div>
            </section>
            <div class="mt-4">{{ $monitoramentos->links() }}</div>

        {{-- Verificações de processo, parte e OAB: rodam sozinhas e não viram lote, então a lista
             acima nunca as mostrou (20/10/2026). Uma linha por verificação, sem expansão — não há
             fontes dentro. Some quando o filtro é de lote, resultado ou código, que são do pedido. --}}
            <section class="bg-white rounded border border-gray-300 overflow-hidden mt-6" aria-labelledby="trilha-monitoramento-titulo">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <h2 id="trilha-monitoramento-titulo" class="text-lg font-semibold text-gray-900">Verificações do monitoramento</h2>
                    <div class="text-sm text-gray-500 mt-0.5">
                        Verificações automáticas do agendador, uma linha por verificação. Não viram pedido. Registro desde 20/10/2026.
                    </div>
                    {{-- O mesmo recorte da lista: pessoa, fonte, período, busca e tipo. --}}
                    <div class="text-sm text-gray-600 mt-1 flex flex-wrap gap-x-2 gap-y-0.5" data-monitoramento-resumo>
                        <span><strong class="text-gray-900">{{ number_format((int) $resumoMonitoramento->verificacoes, 0, ',', '.') }}</strong> verificações</span>
                        <span>·</span><span><strong class="text-gray-900">{{ (int) $resumoMonitoramento->com_novidade }}</strong> com novidade</span>
                        <span>·</span><span><strong style="color:{{ (int) $resumoMonitoramento->sem_resposta > 0 ? 'var(--ui-tint-red-text)' : 'var(--ui-text)' }}">{{ (int) $resumoMonitoramento->sem_resposta }}</strong> sem resposta ou adiadas</span>
                        <span>·</span><span>cobrado <strong class="text-gray-900">{{ Dinheiro::brl((float) $resumoMonitoramento->cobrado) }}</strong></span>
                        <span>·</span><span>estornado <strong class="text-gray-900">{{ Dinheiro::brl((float) $resumoMonitoramento->estornado) }}</strong></span>
                        <span>·</span><span>líquido <strong class="text-gray-900">{{ Dinheiro::brl($resumoMonitoramento->liquido) }}</strong></span>
                        {{-- O lado do fornecedor: a chamada da varredura saiu da aba "Fora de pedido". --}}
                        <span>·</span><span title="Ledger provedor_custos, origem monitoramento e vigilância de parte, no mesmo recorte de pessoa e período.">custo provedor <strong class="text-gray-900">{{ Dinheiro::brl($custoMonitoramento) }}</strong></span>
                        @if((int) $resumoMonitoramento->sem_valor > 0)
                            <span>·</span><span title="Verificações sem cobrança anotada: anteriores à anotação, ou cujo débito expirou antes de a varredura terminar.">{{ (int) $resumoMonitoramento->sem_valor }} sem valor registrado</span>
                        @endif
                    </div>
                </div>
                <div class="overflow-x-auto">
                <table class="w-full text-sm tabela-cards">
                    <thead class="bg-gray-50 text-sm text-gray-500">
                        <tr>
                            <th class="px-3 py-2.5 text-left">Quando</th>
                            <th class="px-3 py-2.5 text-left">Conta</th>
                            <th class="px-3 py-2.5 text-left">Tipo</th>
                            <th class="px-3 py-2.5 text-left">Alvo</th>
                            <th class="px-3 py-2.5 text-left">Fonte</th>
                            <th class="px-3 py-2.5 text-left">Resultado</th>
                            <th class="px-3 py-2.5 text-right" title="Débito da verificação e o motivo. R$ 0 por franquia, mês pago ou cota do plano não deixa linha no extrato, por isso o motivo aparece aqui.">Cobrado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                    @forelse($monitoramento as $exec)
                        @php([$_cor, $_fundo] = $_tomMonitor($exec->desfecho))
                        <tr data-monitoramento-execucao="{{ $exec->id }}">
                            <td class="px-3 py-2 align-top text-gray-700 whitespace-nowrap" data-label="Quando">{{ $_fmt($exec->created_at) }}</td>
                            <td class="px-3 py-2 align-top" data-label="Conta">
                                <a href="{{ route('app.admin.consultas', ['user' => $exec->user_id]) }}" class="text-gray-900 hover:underline">{{ $exec->user_nome }}</a>
                                <div class="text-sm text-gray-500">{{ $exec->user_email }}</div>
                            </td>
                            <td class="px-3 py-2 align-top text-gray-700" data-label="Tipo">{{ $exec->tipo_rotulo }}</td>
                            {{-- O alvo filtra a trilha por ele: o histórico de verificações de UM processo é a pergunta do suporte. --}}
                            <td class="px-3 py-2 align-top text-gray-900" data-label="Alvo">
                                {{-- Um item só: no celular o `td` vira flex, e o selo solto espremia o alvo. --}}
                                <div>
                                    @if(filled($exec->alvo_rotulo))
                                        <a href="{{ route('app.admin.consultas', array_filter(['user' => $filtros['user'] ?? null, 'monitoramento_tipo' => $exec->tipo, 'q' => $exec->alvo_rotulo])) }}"
                                           class="hover:underline {{ $exec->tipo === 'processo' ? 'font-mono' : '' }}" title="Ver todas as verificações deste alvo">{{ $exec->alvo_rotulo }}</a>
                                    @else
                                        —
                                    @endif
                                    {{-- Situação de HOJE: a linha é história, o selo diz que o acompanhamento acabou. --}}
                                    @if($exec->situacao_alvo === 'encerrado')
                                        <div class="mt-0.5"><span class="inline-block px-2 py-0.5 rounded text-sm font-semibold" style="color:var(--ui-text-muted);background-color:var(--ui-surface-muted);border:1px solid var(--ui-border)" data-situacao-alvo="encerrado">monitoramento encerrado{{ $exec->encerrado_em ? ' em '.$_fmt($exec->encerrado_em) : '' }}</span></div>
                                    @elseif($exec->situacao_alvo === 'pausado')
                                        <div class="mt-0.5"><span class="inline-block px-2 py-0.5 rounded text-sm font-semibold" style="color:var(--ui-tint-amber-text);background-color:var(--ui-tint-amber-bg)" data-situacao-alvo="pausado">monitoramento pausado</span></div>
                                    @endif
                                </div>
                            </td>
                            <td class="px-3 py-2 align-top text-gray-700" data-label="Fonte">{{ $exec->fonte_nome }}</td>
                            <td class="px-3 py-2 align-top" data-label="Resultado">
                                <span class="inline-block px-2 py-0.5 rounded text-sm font-semibold" style="color:{{ $_cor }};background-color:{{ $_fundo }}">{{ $exec->desfecho_rotulo }}</span>
                            </td>
                            <td class="px-3 py-2 align-top text-right whitespace-nowrap" data-label="Cobrado">
                                @if($exec->valor_cobrado !== null)
                                    <div class="font-semibold tabular-nums text-gray-900">{{ Dinheiro::brl($exec->valor_cobrado) }}</div>
                                @else
                                    <div class="text-gray-500">—</div>
                                @endif
                                <div class="text-sm text-gray-500">{{ $exec->cobranca_rotulo }}</div>
                                @if($exec->valor_estornado > 0)
                                    <div class="text-sm font-semibold" style="color:var(--ui-tint-green-text)">estornado {{ Dinheiro::brl($exec->valor_estornado) }}</div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-3 py-6 text-center text-gray-500 text-sm">Nenhuma verificação de monitoramento com estes filtros.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                </div>
            </section>
            <div class="mt-4">{{ $monitoramento->links() }}</div>
