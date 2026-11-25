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
                        <th class="px-3 py-2.5 text-left">Quem pediu</th>
                        <th class="px-3 py-2.5 text-left">Pedido</th>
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
                                <div class="font-semibold text-gray-900 tabular-nums">{{ $_fmt($lote->criado_em ?? $lote->ultima, 'H:i') ?? '-' }}</div>
                                <div class="text-sm text-gray-500 tabular-nums">{{ $_fmt($lote->criado_em ?? $lote->ultima, 'd/m/Y') }}</div>
                            </td>
                            {{-- Quem apertou, por qual tela, e de quem é a conta: o lote é cobrado do dono e
                                 executado por qualquer assento. Vem antes do alvo (Felipe, 21/10/2026). --}}
                            <td class="px-3 py-2 align-top trilha-pcel--quem" data-col="quem">
                                @include('autenticado.admin.consultas._quem', [
                                    'ator' => $_outrosExecutores->isNotEmpty()
                                        ? (object) ['id' => $_outrosExecutores->first()->id, 'nome' => $_outrosExecutores->pluck('name')->implode(', '), 'email' => $_outrosExecutores->first()->email, 'membro' => true]
                                        : null,
                                    'dono' => (object) ['id' => $lote->user_id, 'nome' => $lote->user_nome, 'email' => $lote->user_email],
                                    'semAutor' => $lote->interna ? 'conta interna' : 'dono da conta', 'aba' => $aba])
                                <div class="text-sm text-gray-700 mt-0.5" title="Tela de onde o pedido saiu">via {{ $lote->tela }}</div>
                            </td>
                            {{-- O alvo sem destaque (Felipe, 21/10/2026): quem pediu e por qual tela importam mais. --}}
                            <td class="px-3 py-2 align-top trilha-pcel--pedido" data-col="pedido">
                                {{-- O que foi pedido, pelo nome: "70 fontes" não dizia que era a busca nacional (23/11/2026). --}}
                                @if($lote->produto)
                                    <div class="font-semibold text-gray-900 trilha-produto">{{ $lote->produto }}</div>
                                @endif
                                <div class="trilha-pedido-alvo">
                                    @if($lote->alvos === 1)
                                        {{-- Sem razão social o documento é o que identifica: um "—" na primeira
                                             linha e o CPF embaixo parecia alvo vazio. --}}
                                        @if(filled($lote->alvo_nome) || ! $lote->alvo_documento)
                                            <div class="text-gray-900">{{ $lote->alvo_nome ?: '-' }}</div>
                                        @endif
                                        @if($lote->alvo_documento)
                                            <div class="text-sm font-mono {{ filled($lote->alvo_nome) ? 'text-gray-500' : 'text-gray-900' }}">{{ Documento::formatar($lote->alvo_documento) }}</div>
                                        @endif
                                    @else
                                        <div class="text-gray-900">{{ $lote->alvos }} alvos</div>
                                    @endif
                                </div>
                                <div class="text-sm text-gray-600 mt-0.5">
                                    <span class="font-mono">#{{ $lote->id }}</span> · <span class="trilha-status">{{ $lote->status_label }}</span>
                                    · @if($lote->nacional){{ $lote->fontes }} de {{ $lote->nacional->total }} fontes @else{{ $lote->fontes }} {{ $lote->fontes === 1 ? 'fonte' : 'fontes' }}@endif

                                </div>
                            </td>
                            {{-- A quebra por desfecho faz a linha valer sozinha: sem ela o operador abriria todos os lotes para achar a falha. --}}
                            <td class="px-3 py-2 align-top trilha-pcel--resultado" data-col="resultado">
                                @php($_faltam = $lote->nacional && ! $lote->nacional->recortado ? count($lote->nacional->faltando) : 0)
                                @if($lote->nacional && ! $lote->nacional->recortado)
                                    <div class="text-sm font-semibold mb-1" style="color:{{ $_faltam > 0 && ! $lote->nacional->aberto ? 'var(--ui-tint-red-text)' : 'var(--ui-text)' }}">{{ $lote->nacional->responderam }} de {{ $lote->nacional->total }} responderam</div>
                                @endif
                                <div class="flex flex-wrap gap-1">
                                    @if($_faltam > 0)
                                        @php($_tomFalta = $lote->nacional->aberto ? 'amber' : 'red')
                                        <span class="whitespace-nowrap px-1.5 py-0.5 rounded text-sm font-semibold" style="color:var(--ui-tint-{{ $_tomFalta }}-text);background-color:var(--ui-tint-{{ $_tomFalta }}-bg)">{{ $_faltam }} {{ $lote->nacional->aberto ? 'na fila' : ($_faltam === 1 ? 'não consultada' : 'não consultadas') }}</span>
                                    @endif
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
                                    @if($lote->custo_falha > 0)
                                        <div class="text-sm trilha-maior-custo" style="color:var(--ui-tint-red-text)" title="Pago por chamadas que falharam e não entregaram resposta.">{{ Dinheiro::brl($lote->custo_falha) }} em falha</div>
                                    @endif
                                    @if($lote->maior_custo)
                                        <div class="text-sm text-gray-500 trilha-maior-custo" title="{{ Dinheiro::brl($lote->maior_custo->custo) }} em {{ $lote->maior_custo->nome }}">{{ $lote->maior_custo->pct }}% em {{ \Illuminate\Support\Str::before($lote->maior_custo->nome, ':') }}</div>
                                    @endif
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
                                    <div class="text-gray-500">-</div>
                                @endif
                            </td>
                        </tr>
                        <tr id="trilha-fontes-{{ $lote->id }}" class="trilha-fontes" @if(! $_expandir) hidden @endif>
                            <td colspan="9" class="px-3 pb-3 pt-0 trilha-fontes__celula">
                                @php($_grupos = \App\Support\Trilha\GruposDeFontes::de($_linhas))
                                @include('autenticado.admin.consultas._onde-custou', ['_onde' => \App\Support\Trilha\GruposDeFontes::ondeCustou($_linhas)])
                                @foreach($_grupos as $_grupo)
                                    @php([$_cor, $_fundo] = $_tom($_grupo->status))
                                    <details class="trilha-grupo" data-trilha-grupo="{{ $_grupo->chave }}" @if($_grupo->aberto) open @endif>
                                        <summary class="trilha-grupo__cab">
                                            <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold" style="color:{{ $_cor }};background-color:{{ $_fundo }}">{{ $_grupo->titulo }}</span>
                                            <span class="trilha-grupo__conta">{{ $_grupo->linhas->count() }} {{ $_grupo->linhas->count() === 1 ? 'fonte' : 'fontes' }}@if($_grupo->custo > 0) · custo {{ Dinheiro::brl($_grupo->custo) }}@endif</span>
                                        </summary>
                                        @include('autenticado.admin.consultas._fontes', ['_linhas' => $_grupo->linhas])
                                    </details>
                                    @if($loop->first)
                                        @include('autenticado.admin.consultas._nao-consultadas')
                                    @endif
                                @endforeach
                                @if($_grupos === [])
                                    @include('autenticado.admin.consultas._nao-consultadas')
                                    @include('autenticado.admin.consultas._fontes')
                                @endif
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
