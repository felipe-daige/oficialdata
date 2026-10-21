@use('App\Support\Dinheiro')
@use('App\Support\Documento')
@use('App\Support\HoraBr')
        {{-- Certidões monitoradas: uma assinatura por alvo (renovação pelo vencimento ou consulta a
             cada N dias). Os disparos dela viram lote e aparecem logo abaixo, na mesma lista dos
             pedidos — clicar no alvo recorta os dois pelo documento. --}}
            <section class="bg-white rounded border border-gray-300 overflow-hidden mb-6" aria-labelledby="trilha-certidoes-titulo" data-trilha-certidoes>
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <h2 id="trilha-certidoes-titulo" class="text-lg font-semibold text-gray-900">Certidões monitoradas — CNPJ e CPF</h2>
                    <div class="text-sm text-gray-500 mt-0.5">
                        Um por alvo: renovação antes de vencer ou consulta periódica. Cada disparo vira um lote, listado abaixo.
                    </div>
                    @include('autenticado.admin.consultas._situacoes', ['situacoes' => $_situacoes($contagemCertidoes)])
                </div>
                <div class="overflow-x-auto">
                <table class="w-full text-sm tabela-cards">
                    <thead class="bg-gray-50 text-sm text-gray-500">
                        <tr>
                            <th class="px-3 py-2.5 text-left">Situação</th>
                            <th class="px-3 py-2.5 text-left">Conta</th>
                            <th class="px-3 py-2.5 text-left">Alvo</th>
                            <th class="px-3 py-2.5 text-left">O que acompanha</th>
                            <th class="px-3 py-2.5 text-left">Período</th>
                            <th class="px-3 py-2.5 text-right" title="Quantas vezes o monitoramento rodou e quanto cobrou no total.">Disparos</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                    @forelse($certidoes as $cert)
                        @php([$_corSit, $_fundoSit, $_rotSit] = $_tomSituacao($cert->situacao))
                        <tr data-certidao-monitorada="{{ $cert->id }}">
                            <td class="px-3 py-2 align-top whitespace-nowrap" data-label="Situação">
                                <div>
                                    <span class="inline-block px-2 py-0.5 rounded text-sm font-semibold" style="color:{{ $_corSit }};background-color:{{ $_fundoSit }}">{{ $_rotSit }}</span>
                                    @if($cert->situacao === 'pausado' && $cert->pausada_motivo)
                                        <div class="text-sm text-gray-500 mt-0.5">por {{ $cert->pausada_motivo }}</div>
                                    @endif
                                </div>
                            </td>
                            <td class="px-3 py-2 align-top" data-label="Conta">
                                <div>
                                    <a href="{{ route('app.admin.consultas', ['aba' => 'certidoes', 'user' => $cert->user_id]) }}" class="text-gray-900 hover:underline">{{ $cert->user_nome }}</a>
                                    <div class="text-sm text-gray-500">{{ $cert->user_email }}</div>
                                </div>
                            </td>
                            <td class="px-3 py-2 align-top text-gray-900" data-label="Alvo">
                                <div>
                                    @if($cert->documento)
                                        <a href="{{ route('app.admin.consultas', array_filter(['aba' => 'certidoes', 'user' => $filtros['user'] ?? null, 'q' => $cert->documento])) }}"
                                           class="hover:underline" title="Ver os disparos deste alvo">{{ $cert->rotulo }}</a>
                                        <div class="text-sm text-gray-500 font-mono whitespace-nowrap">{{ Documento::formatar($cert->documento) }}</div>
                                    @else
                                        {{ $cert->rotulo }}
                                    @endif
                                    <div class="text-sm text-gray-500">{{ $cert->alvo_tipo_rotulo }}</div>
                                </div>
                            </td>
                            <td class="px-3 py-2 align-top text-gray-700" data-label="O que acompanha">
                                <div>
                                    <div class="text-gray-900">{{ implode(', ', $cert->fontes_nomes) ?: '—' }}</div>
                                    <div class="text-sm text-gray-500">{{ $cert->modo_rotulo }}</div>
                                </div>
                            </td>
                            {{-- Início e fim numa coluna só: com as duas, a tabela não cabia ao lado da sidebar. --}}
                            <td class="px-3 py-2 align-top whitespace-nowrap tabular-nums" data-label="Período">
                                <div>
                                    <div class="text-gray-700">desde {{ $_fmt($cert->inicio) ?? '—' }}</div>
                                    @if($cert->fim)
                                        <div class="text-gray-700" title="O cancelamento não grava a hora: é a última alteração da assinatura.">até ≈ {{ $_fmt($cert->fim) }}</div>
                                    @elseif($cert->situacao === 'ativo' && $cert->proxima_execucao_em)
                                        <div class="text-sm text-gray-500">próximo {{ $_fmt($cert->proxima_execucao_em) }}</div>
                                    @else
                                        <div class="text-sm text-gray-500">em andamento</div>
                                    @endif
                                    @if($cert->ultima_execucao_em)
                                        <div class="text-sm text-gray-500">último {{ $_fmt($cert->ultima_execucao_em) }}</div>
                                    @endif
                                </div>
                            </td>
                            <td class="px-3 py-2 align-top text-right whitespace-nowrap" data-label="Disparos">
                                <div>
                                    <div class="font-semibold tabular-nums text-gray-900">{{ number_format($cert->disparos, 0, ',', '.') }}</div>
                                    @if($cert->cobrado > 0)
                                        <div class="text-sm text-gray-500">{{ Dinheiro::brl($cert->cobrado) }}</div>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-6 text-center text-gray-500 text-sm">Nenhuma certidão monitorada com estes filtros.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                </div>
            </section>
            <div class="mb-6 -mt-4">{{ $certidoes->links() }}</div>
            <h2 class="text-lg font-semibold text-gray-900 mb-2">Disparos — um lote por execução do monitoramento</h2>

        @include('autenticado.admin.consultas._lotes')
