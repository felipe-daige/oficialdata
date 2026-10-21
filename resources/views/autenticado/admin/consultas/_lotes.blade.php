@use('App\Support\Dinheiro')
@use('App\Support\Documento')
@use('App\Support\HoraBr')
        <div class="bg-white rounded border border-gray-300 overflow-hidden trilha-caixa">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="text-base font-semibold text-gray-900">{{ $aba === 'certidoes' ? 'Disparos' : 'Pedidos' }} <span class="font-normal text-gray-500">· mais recentes primeiro</span></h2>
                <span class="text-sm text-gray-500">
                    {{ number_format($lotes->total(), 0, ',', '.') }} {{ $aba === 'certidoes' ? 'disparo(s)' : 'pedido(s)' }} ·
                    {{ number_format($resumo->alvos, 0, ',', '.') }} alvo(s) em {{ number_format($resumo->lotes, 0, ',', '.') }} lote(s) · clique para ver cada fonte
                </span>
            </div>
            <div class="overflow-x-auto">
            {{-- `trilha-pedidos` (redesenho de 21/10/2026): uma linha por pedido, de altura fixa, com as
                 cinco respostas — resultado, tempo, quem, custo, cobrado. O detalhe de cada fonte mora no
                 expandir; no celular a linha vira cartão (`admin-console.css`). --}}
            <table class="w-full text-sm trilha-pedidos">
                <thead class="bg-gray-50 text-sm text-gray-500">
                    <tr>
                        <th class="px-3 py-2.5"><span class="sr-only">Abrir</span></th>
                        <th class="px-3 py-2.5 text-left">Quando</th>
                        <th class="px-3 py-2.5 text-left">Pedido</th>
                        <th class="px-3 py-2.5 text-left">Quem pediu</th>
                        <th class="px-3 py-2.5 text-left">Resultado</th>
                        <th class="px-3 py-2.5 text-left">Tempo</th>
                        <th class="px-3 py-2.5 text-right" title="O que a OficialData pagou aos provedores nas fontes deste pedido (ledger provedor_custos).">Custo</th>
                        <th class="px-3 py-2.5 text-right" title="O débito do lote inteiro, menos o estornado.">Cobrado</th>
                        <th class="px-3 py-2.5 text-right" title="Receita (cobrado sem bônus) menos custo. Contas internas ficam fora.">Margem</th>
                    </tr>
                </thead>
                @forelse($lotes as $lote)
                    @php($_linhas = $linhasPorLote[$lote->id] ?? collect())
                    @php($_assinc = $temposPorLote->get($lote->id) ?? collect())
                    @php($_tempo = \App\Support\Trilha\TempoResumido::doPedido($lote->duracao_ms, $_assinc))
                    @php($_outrosExecutores = $lote->executores->reject(fn ($e) => (int) $e->id === (int) $lote->user_id))
                    <tbody class="border-t border-gray-200" data-consulta-lote="{{ $lote->id }}" data-aberto="{{ $_expandir ? '1' : '0' }}">
                        {{-- A linha inteira abre: mirar num chevron de 44px com o polegar é o que faz uma tela
                             "ter mobile" no papel e não no uso. O handler mora aqui e NÃO no botão — nos dois, o
                             clique no chevron borbulharia e o lote abriria e fecharia no mesmo toque. O
                             `closest('a')` deixa os links (usuário) navegarem sem abrir o lote. --}}
                        <tr class="trilha-lote-cab" style="cursor:pointer"
                            onclick="if(event.target.closest('a'))return;var g=this.closest('tbody'),b=this.querySelector('button[aria-expanded]'),f=g.dataset.aberto==='1';g.dataset.aberto=f?'0':'1';g.querySelector('.trilha-fontes').hidden=f;b.setAttribute('aria-expanded',f?'false':'true');b.firstElementChild.textContent=f?'▸':'▾';">
                            <td class="px-3 py-2 align-top trilha-pcel--seta">
                                {{-- Pelo teclado e pelo leitor de tela: Enter no botão dispara o click, que sobe para a linha. --}}
                                <button data-admin-control="selection" type="button" class="trilha-seta" aria-controls="trilha-fontes-{{ $lote->id }}"
                                        aria-expanded="{{ $_expandir ? 'true' : 'false' }}" aria-label="Ver as fontes do pedido #{{ $lote->id }}"><span aria-hidden="true">{{ $_expandir ? '▾' : '▸' }}</span></button>
                            </td>
                            <td class="px-3 py-2 align-top whitespace-nowrap trilha-pcel--quando" data-col="quando">
                                <div class="font-semibold text-gray-900 tabular-nums">{{ $_fmt($lote->criado_em ?? $lote->ultima, 'H:i') ?? '—' }}</div>
                                <div class="text-sm text-gray-500 tabular-nums">{{ $_fmt($lote->criado_em ?? $lote->ultima, 'd/m/Y') }}</div>
                            </td>
                            {{-- O alvo é o ASSUNTO do pedido: no celular vira o destaque do cartão. --}}
                            <td class="px-3 py-2 align-top trilha-pcel--pedido" data-col="pedido">
                                <div class="trilha-alvo">
                                    @if($lote->alvos === 1)
                                        {{-- Sem razão social o documento é o que identifica: um "—" na primeira
                                             linha e o CPF embaixo parecia alvo vazio. --}}
                                        @if(filled($lote->alvo_nome) || ! $lote->alvo_documento)
                                            <div class="font-semibold text-gray-900">{{ $lote->alvo_nome ?: '—' }}</div>
                                        @endif
                                        @if($lote->alvo_documento)
                                            <div class="text-sm font-mono {{ filled($lote->alvo_nome) ? 'text-gray-500' : 'font-semibold text-gray-900' }}">{{ Documento::formatar($lote->alvo_documento) }}</div>
                                        @endif
                                    @else
                                        <div class="font-semibold text-gray-900">{{ $lote->alvos }} alvos</div>
                                    @endif
                                </div>
                                <div class="text-sm text-gray-600 mt-0.5">
                                    <span class="font-mono">#{{ $lote->id }}</span> · <span class="trilha-status">{{ $lote->status_label }}</span>
                                    · {{ $lote->fontes }} {{ $lote->fontes === 1 ? 'fonte' : 'fontes' }} · <span title="Tela de onde o pedido saiu">via {{ $lote->tela }}</span>
                                </div>
                            </td>
                            {{-- Quem apertou, e de quem é a conta: o lote é cobrado do dono e executado por qualquer assento. --}}
                            <td class="px-3 py-2 align-top trilha-pcel--quem" data-col="quem">
                                @if($_outrosExecutores->isNotEmpty())
                                    <div>
                                        @foreach($_outrosExecutores as $executor)
                                            <a href="{{ route('app.admin.consultas', ['user' => $executor->id]) }}" class="text-gray-900 hover:underline" title="{{ $executor->email }}">{{ $executor->name }}</a>@if(! $loop->last), @endif
                                        @endforeach
                                    </div>
                                    <div class="text-sm text-gray-500">membro · conta de <a href="{{ route('app.admin.consultas', ['user' => $lote->user_id]) }}" class="hover:underline" title="{{ $lote->user_email }}">{{ $lote->user_nome }}</a></div>
                                @else
                                    <div><a href="{{ route('app.admin.consultas', ['user' => $lote->user_id]) }}" class="text-gray-900 hover:underline" title="{{ $lote->user_email }}">{{ $lote->user_nome }}</a></div>
                                    <div class="text-sm text-gray-500">{{ $lote->interna ? 'conta interna' : 'dono da conta' }}</div>
                                @endif
                            </td>
                            {{-- A quebra por desfecho faz a linha valer sozinha: sem ela o operador abriria todos os lotes para achar a falha. --}}
                            <td class="px-3 py-2 align-top trilha-pcel--resultado" data-col="resultado">
                                <div class="flex flex-wrap gap-1">
                                    @foreach($lote->desfechos as $_status => $_quantas)
                                        @php([$_cor, $_fundo] = $_tom($_status))
                                        <span class="whitespace-nowrap px-1.5 py-0.5 rounded text-sm font-semibold"
                                              style="color:{{ $_cor }};background-color:{{ $_fundo }}">{{ $_quantas }} {{ $_rotulo[$_status] ?? $_status }}</span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="px-3 py-2 align-top trilha-pcel--tempo" data-col="tempo">
                                {{-- Etapa ainda correndo: o número anda na tela a partir do decorrido do servidor. --}}
                                <div class="font-semibold text-gray-900 tabular-nums whitespace-nowrap">@if($_tempo->correndo_ms !== null)em andamento · <span data-trilha-decorrido-ms="{{ $_tempo->correndo_ms }}">{{ \App\Support\Duracao::humana($_tempo->correndo_ms) }}</span>@else{{ $_tempo->texto }}@endif</div>
                                @if($_tempo->legenda)
                                    <div class="text-sm text-gray-500">{{ $_tempo->legenda }}</div>
                                @endif
                            </td>
                            <td class="px-3 py-2 align-top text-right whitespace-nowrap tabular-nums trilha-pcel--custo" data-col="custo">
                                @if($lote->custo_medido)
                                    <div class="text-gray-900">{{ Dinheiro::brl($lote->custo) }}</div>
                                @else
                                    <div class="text-gray-500" title="Este pedido queimou chamada faturada pela origem e não tem linha em provedor_custos (vínculo gravado só a partir de 08/09/2026). Zero aqui seria invenção.">não medido</div>
                                @endif
                            </td>
                            <td class="px-3 py-2 align-top text-right whitespace-nowrap tabular-nums trilha-pcel--cobrado" data-col="cobrado">
                                <div class="font-semibold text-gray-900">{{ Dinheiro::brl($lote->cobrado) }}@if($lote->estornado > 0)<span class="font-normal text-gray-500" title="Bruto de {{ Dinheiro::brl($lote->cobrado + $lote->estornado) }} menos {{ Dinheiro::brl($lote->estornado) }} estornados por fonte que não entregou."> líq.</span>@endif</div>
                                {{-- Cobrado não é receita: o que saiu de saldo promocional não trouxe dinheiro. --}}
                                @if($lote->receita === null && $lote->cobrado > 0)
                                    <div class="text-sm text-gray-500" title="Lote cobrado sem débito rateado no ledger: não dá para separar dinheiro de bônus.">receita não medida</div>
                                @elseif($lote->bonus > 0)
                                    <div class="text-sm" style="color:var(--ui-tint-action-text)" title="Parte do cobrado que saiu de saldo promocional (trial, ajuste do admin, saldo do plano).">{{ Dinheiro::brl($lote->bonus) }} em bônus</div>
                                @endif
                            </td>
                            <td class="px-3 py-2 align-top text-right whitespace-nowrap tabular-nums trilha-pcel--margem" data-col="margem">
                                @if($lote->interna)
                                    <div class="text-gray-500" title="Conta interna (admin, e-mail do domínio próprio ou smoke): fora da margem.">interno</div>
                                @elseif($lote->custo_medido && $lote->margem !== null)
                                    <div class="font-semibold" style="color:{{ $lote->margem < 0 ? 'var(--ui-tint-red-text)' : 'var(--ui-tint-green-text)' }}">{{ Dinheiro::brl($lote->margem) }}</div>
                                @else
                                    <div class="text-gray-500">—</div>
                                @endif
                            </td>
                        </tr>
                        <tr id="trilha-fontes-{{ $lote->id }}" class="trilha-fontes" @if(! $_expandir) hidden @endif>
                            <td colspan="9" class="px-3 pb-3 pt-0 trilha-fontes__celula">
                                <table class="w-full text-sm trilha-pedidos-fontes">
                                    <thead class="text-sm text-gray-500">
                                        <tr>
                                            <th class="px-2 py-1.5 text-left">Fonte</th>
                                            @if($lote->alvos > 1)<th class="px-2 py-1.5 text-left">Alvo</th>@endif
                                            <th class="px-2 py-1.5 text-left">Resultado</th>
                                            <th class="px-2 py-1.5 text-left">Código</th>
                                            <th class="px-2 py-1.5 text-left">Tempo</th>
                                            <th class="px-2 py-1.5 text-right">Custo</th>
                                            <th class="px-2 py-1.5 text-right" title="O que o cliente pagou por esta fonte no pedido, antes de estorno. Registrado desde 30/09/2026, só em consulta avulsa.">Cobrado</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-200">
                                    @forelse($_linhas as $linha)
                                        @php([$_cor, $_fundo] = $_tom($linha->status))
                                        {{-- O tempo da fonte é um número só; a sequência de etapas vai no title. A fonte
                                             assíncrona liga ao pedido de documento pelo id; a pesquisa prévia, pelo documento. --}}
                                        @php($_tempoFonte = \App\Support\Trilha\TempoResumido::daFonte($linha->tempo_ms ?? null, $_assinc->first(fn ($t) => ($linha->pedido_id !== null && (string) $t->id === (string) $linha->pedido_id) || ($linha->fonte_chave === 'pesquisa_previa_bens' && str_starts_with((string) $t->id, 'pesquisa-') && $t->documento === $linha->alvo_documento))))
                                        <tr>
                                            <td class="px-2 py-1.5 text-gray-700 trilha-fcel--fonte" data-label="Fonte">
                                                <div>
                                                    <div>{{ $linha->fonte_nome }}</div>
                                                    <div class="text-sm text-gray-500 font-mono">{{ $linha->fonte_chave }}</div>
                                                </div>
                                            </td>
                                            @if($lote->alvos > 1)
                                                <td class="px-2 py-1.5 text-sm trilha-fcel--alvo" data-label="Alvo">
                                                    <div class="trilha-alvo-fonte">
                                                        <div class="text-gray-900">{{ $linha->alvo_nome ?: '—' }}</div>
                                                        <div class="text-sm text-gray-500 font-mono">{{ $linha->alvo_documento ? Documento::formatar($linha->alvo_documento) : '' }}</div>
                                                    </div>
                                                </td>
                                            @endif
                                            <td class="px-2 py-1.5 trilha-fcel--resultado" data-label="Resultado">
                                                <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold"
                                                      style="color:{{ $_cor }};background-color:{{ $_fundo }}">
                                                    {{ $_rotulo[$linha->status] ?? ($linha->status ?: 'sem registro') }}
                                                </span>
                                                @if($linha->error_message)
                                                    <div class="text-sm text-gray-500 mt-0.5">{{ $linha->error_message }}</div>
                                                @endif
                                                @if($linha->tentativas)
                                                    <div class="text-sm text-gray-500 mt-0.5">{{ $linha->tentativas }} tentativa(s)</div>
                                                @endif
                                                {{-- 🔴 Re-execução não pode se passar por consulta normal. Sem este selo, a
                                                     linha da CEAT do lote 622 dizia "sucesso 200 às 23:55" e escondia que a
                                                     primeira chamada queimou R$ 0,24 num 607, o cliente foi estornado e a
                                                     certidão saiu numa SEGUNDA chamada, paga por nós. Âmbar de atenção
                                                     (#b45309) porque é desvio do fluxo normal, não erro atual. --}}
                                                @if($linha->reexecutada)
                                                    <div class="text-sm mt-0.5" style="color:#b45309"
                                                         title="Fonte re-executada por consultas:backfill-fonte @if($linha->reexecucao_motivo)— {{ $linha->reexecucao_motivo }}@endif. O cliente não foi cobrado de novo; a chamada foi paga por nós.">
                                                        re-executada{{ $linha->reexecucao_em ? ' em '.$_fmt($linha->reexecucao_em) : '' }}
                                                        @if($linha->reexecucao_status_anterior)
                                                            <span class="text-gray-500">· antes: {{ $linha->reexecucao_status_anterior }}</span>
                                                        @endif
                                                    </div>
                                                @endif
                                            </td>
                                            <td class="px-2 py-1.5 font-mono text-sm trilha-fcel--codigo" data-label="Código">
                                                {{-- 🔴 Houve retry: mostrar só o 200 de agora apagaria o código que
                                                     falhou — no lote 622, o 607 que custou R$ 0,24 e não entregou
                                                     certidão. A sequência vem do ledger (uma linha por chamada, que
                                                     sobrevive à limpeza do `_fontes_erro`); o `codigo_anterior` do
                                                     meta cobre o lote velho, sem vínculo no ledger. --}}
                                                @php($_antes = $linha->codigos_chamadas
                                                        ? array_slice($linha->codigos_chamadas, 0, -1)
                                                        : array_filter([$linha->reexecucao_codigo_anterior]))
                                                @if($_antes)
                                                    <span style="color:#b45309"
                                                          title="Código que a origem devolveu antes do retry. A chamada que falhou também foi cobrada.">{{ implode(' → ', $_antes) }}</span>
                                                    <span class="text-gray-400">→</span>
                                                @endif
                                                <span style="color:{{ $_cor }}">{{ $linha->codigo ?? '—' }}</span>
                                                {{-- Um número inferido citado à InfoSimples como se tivesse sido lido é
                                                     uma discussão perdida: a linha diz quando não viu o código. --}}
                                                {{-- 🔴 O código é da CHAMADA. Fonte com partes (TRF1–TRF5 do CJF) pode
                                                     voltar 200 com só algumas emitidas — a linha diz quais. --}}
                                                @if(!empty($linha->partes))
                                                    @php($_ok = count(array_filter($linha->partes, fn ($p) => $p['entregou'])))
                                                    <div class="mt-0.5 font-sans text-sm" style="color:{{ $_ok === count($linha->partes) ? '#047857' : '#b45309' }}">
                                                        {{ $_ok }} de {{ count($linha->partes) }} emitidas
                                                    </div>
                                                    <div class="flex flex-wrap gap-1 font-sans">
                                                        @foreach($linha->partes as $_p)
                                                            <span class="rounded px-1 text-xs font-semibold"
                                                                  style="color:{{ $_p['entregou'] ? '#047857' : '#b45309' }};background-color:{{ $_p['entregou'] ? '#ecfdf5' : '#fffbeb' }}"
                                                                  title="{{ $_p['sigla'] }}: {{ str_replace('_', ' ', $_p['resultado']) }}">{{ $_p['sigla'] }} {{ $_p['entregou'] ? '✓' : '✗' }}</span>
                                                        @endforeach
                                                    </div>
                                                @endif
                                                @if($linha->codigo_derivado)
                                                    <div class="text-sm text-gray-500" title="Resultado anterior ao registro do código; inferido do desfecho.">derivado</div>
                                                @elseif($linha->billable === false)
                                                    <div class="text-sm text-gray-500" title="A origem não faturou esta chamada.">não faturada</div>
                                                @endif
                                            </td>
                                            <td class="px-2 py-1.5 align-top trilha-fcel--tempo" data-label="Tempo"
                                                title="{{ $_tempoFonte->completa ?? ('Consultada em '.($_fmt($linha->consultado_em, 'd/m/Y H:i:s') ?? '—').(($linha->tempo_ms ?? null) !== null ? ' · soma das chamadas à origem (medido desde 25/09/2026)' : '')) }}">
                                                <div class="font-semibold text-gray-900 tabular-nums whitespace-nowrap">@if($_tempoFonte->correndo_ms !== null)em andamento · <span data-trilha-decorrido-ms="{{ $_tempoFonte->correndo_ms }}">{{ \App\Support\Duracao::humana($_tempoFonte->correndo_ms) }}</span>@else{{ $_tempoFonte->texto }}@endif</div>
                                                @if($_tempoFonte->legenda)
                                                    <div class="text-sm text-gray-500">{{ $_tempoFonte->legenda }}</div>
                                                @endif
                                            </td>
                                            {{-- O ledger tem a chave (lote, fonte), não o alvo: num lote de
                                                 vários alvos a mesma fonte gerou N chamadas e a linha fica
                                                 em "—". O total honesto está no cabeçalho do pedido. --}}
                                            <td class="px-2 py-1.5 text-right text-sm text-gray-600 whitespace-nowrap trilha-fcel--custo" data-label="Custo provedor"
                                                @if($linha->custo === null) title="Sem custo atribuível a esta linha: ou a origem não faturou, ou o lote tem vários alvos e o ledger não guarda qual chamada foi de qual." @endif>
                                                {{ $linha->custo === null ? '—' : Dinheiro::brl($linha->custo) }}
                                                {{-- Duas chamadas na mesma fonte do mesmo pedido = a origem faturou duas
                                                     vezes. Somar em silêncio esconderia metade do custo de um defeito nosso. --}}
                                                @if(($linha->custo_chamadas ?? 0) > 1)
                                                    <div class="text-sm" style="color:#b45309"
                                                         title="A origem faturou {{ $linha->custo_chamadas }} chamadas desta fonte neste pedido — o valor acima é a soma.">
                                                        {{ $linha->custo_chamadas }} chamadas
                                                    </div>
                                                @endif
                                            </td>
                                            <td class="px-2 py-1.5 text-right text-sm text-gray-900 whitespace-nowrap trilha-fcel--cobrado" data-label="Cobrado"
                                                @if($linha->cobrado === null) title="Preço por fonte não registrado: pedido anterior a 30/09/2026 ou lote de plano. O total cobrado está no cabeçalho do pedido." @endif>
                                                {{ $linha->cobrado === null ? '—' : Dinheiro::brl($linha->cobrado) }}
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="7" class="px-2 py-3 text-sm text-gray-500">Nenhuma fonte concluída ainda.</td></tr>
                                    @endforelse
                                    </tbody>
                                </table>
                            </td>
                        </tr>
                    </tbody>
                @empty
                    <tbody>
                        <tr><td colspan="9" class="px-3 py-6 text-center text-gray-500 text-sm">Nenhuma consulta com esses filtros.</td></tr>
                    </tbody>
                @endforelse
            </table>
            </div>
        </div>

        <div class="mt-4">{{ $lotes->links() }}</div>
