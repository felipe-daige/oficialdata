@use('App\Support\Dinheiro')
@use('App\Support\Documento')
@use('App\Support\HoraBr')
        <div class="bg-white rounded border border-gray-300 overflow-hidden trilha-caixa">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2 trilha-resumo">
                <span class="text-base font-semibold text-gray-900 trilha-resumo__titulo">
                    {{ number_format($lotes->total(), 0, ',', '.') }} {{ $aba === 'certidoes' ? 'disparo(s)' : 'pedido(s)' }} ·
                    {{ number_format($resumo->alvos, 0, ',', '.') }} alvo(s) em {{ number_format($resumo->lotes, 0, ',', '.') }} lote(s)
                </span>
                {{-- Os dois lados do dinheiro na mesma faixa: o custo vem do ledger `provedor_custos`
                     (o que o fornecedor faturou), o cobrado é do LOTE inteiro e já LÍQUIDO de estorno. --}}
                <span class="text-sm text-gray-500 trilha-resumo__dinheiro"
                      title="Custo: ledger provedor_custos — o que o fornecedor faturou de nós. Lote anterior a 08/09/2026 não tem o vínculo gravado e entra como não medido. Cobrado: o débito do lote inteiro (não das linhas filtradas), menos o que foi estornado. Bônus: a parte do cobrado que saiu de saldo promocional (trial, ajuste do admin, saldo do plano). Receita: o resto — só o que entrou pelo Mercado Pago. Margem = receita − custo. Só clientes: contas internas (admin, e-mail do domínio próprio, smoke) ficam fora do dinheiro, como no painel admin.">
                    {{-- Cada par rótulo/valor num `trilha-kpi`: no celular os três viram blocos
                         lado a lado em vez de uma frase que quebrava no meio do valor. --}}
                    <span class="trilha-kpi">custo provedor <strong class="text-gray-900">{{ Dinheiro::brl($resumo->custo) }}</strong></span>
                    <span class="trilha-sep">·</span> <span class="trilha-kpi">cobrado nos lotes <strong class="text-gray-900">{{ Dinheiro::brl($resumo->cobrado) }}</strong></span>
                    {{-- Cobrado não é receita: consulta paga com trial ou ajuste do admin não trouxe
                         dinheiro. O bônus sai do cobrado antes da margem. --}}
                    <span class="trilha-sep">·</span> <span class="trilha-kpi">bônus <strong class="text-gray-900">{{ Dinheiro::brl($resumo->bonus) }}</strong></span>
                    <span class="trilha-sep">·</span> <span class="trilha-kpi">receita <strong class="text-gray-900">{{ Dinheiro::brl($resumo->receita) }}</strong></span>
                    <span class="trilha-sep">·</span> <span class="trilha-kpi">margem <strong style="color:{{ $resumo->margem < 0 ? 'var(--ui-tint-red-text)' : 'var(--ui-tint-green-text)' }}">{{ Dinheiro::brl($resumo->margem) }}</strong></span>
                    {{-- Uso nosso fica fora da margem (regra do /app/admin), mas não some: o custo
                         dele é dinheiro que saiu, e escondê-lo inflaria a operação. --}}
                    @if($resumo->lotes_internos > 0)
                        <span class="trilha-sep">·</span> <span class="trilha-kpi" title="Lotes de contas internas (admin, e-mail do domínio próprio, smoke): fora do custo, do cobrado e da margem acima.">uso interno <strong class="text-gray-900">{{ Dinheiro::brl($resumo->custo_interno) }}</strong> em {{ number_format($resumo->lotes_internos, 0, ',', '.') }} lote(s)</span>
                    @endif
                    {{-- Margem cheia por falta de medição é a mentira mais convincente que uma tela
                         de dinheiro conta. Enquanto houver lote faturado sem linha no ledger, a
                         faixa DIZ que o custo está subestimado. --}}
                    @if(! $resumo->custo_medido)
                        <span class="ml-1 px-1.5 py-0.5 rounded font-semibold trilha-resumo__alerta"
                              style="color:#b45309;background-color:#fef3c7"
                              title="Estes lotes têm chamada faturada pela origem e nenhuma linha em provedor_custos — o custo real é MAIOR que o exibido, e a margem, menor.">
                            {{ $resumo->lotes_sem_custo }} lote(s) sem custo medido
                        </span>
                    @endif
                    @if(! $resumo->receita_medida)
                        <span class="ml-1 px-1.5 py-0.5 rounded font-semibold trilha-resumo__alerta"
                              style="color:#b45309;background-color:#fef3c7"
                              title="Estes lotes cobraram e não têm débito rateado no ledger — não dá para separar receita de bônus, e ficam fora da receita e da margem.">
                            {{ $resumo->lotes_sem_receita }} lote(s) sem receita medida
                        </span>
                    @endif
                </span>
            </div>
            <div class="overflow-x-auto">
            {{-- `trilha-lotes`: no celular o <tr> do lote vira card em grid próprio, como o
                 `.admin-users-table`. O `tabela-cards` genérico rotula célula a célula e o
                 cabeçalho fechado media 284px — 25 lotes davam 8 telas de rolagem. --}}
            <table class="w-full text-sm tabela-cards trilha-lotes">
                <thead class="bg-gray-50 text-sm text-gray-500">
                    <tr>
                        <th class="px-3 py-2.5 text-left">Pedido</th>
                        <th class="px-3 py-2.5 text-left">Usuário</th>
                        <th class="px-3 py-2.5 text-left">Alvo</th>
                        <th class="px-3 py-2.5 text-left">Fontes</th>
                        <th class="px-3 py-2.5 text-right" title="Custo: o que a OficialData pagou aos provedores nas fontes deste pedido. Cobrado: o débito do lote inteiro.">Dinheiro</th>
                        <th class="px-3 py-2.5 text-left">Horários e tempos</th>
                    </tr>
                </thead>
                @forelse($lotes as $lote)
                    @php($_linhas = $linhasPorLote[$lote->id] ?? collect())
                    <tbody class="border-t border-gray-200" data-consulta-lote="{{ $lote->id }}" data-aberto="{{ $_expandir ? '1' : '0' }}">
                        {{-- O card inteiro abre: mirar num chevron de 44px com o polegar é o que
                             faz uma tela "ter mobile" no papel e não no uso. O handler mora aqui e
                             NÃO no botão — nos dois, o clique no chevron borbulharia e o lote
                             abriria e fecharia no mesmo toque. O `closest('a')` deixa os links
                             (usuário) navegarem sem abrir um lote que a navegação vai descartar. --}}
                        <tr class="trilha-lote-cab {{ $temposPorLote->has($lote->id) ? 'trilha-lote-cab--assincrona' : '' }}" style="cursor:pointer"
                            onclick="if(event.target.closest('a'))return;var g=this.closest('tbody'),b=this.querySelector('button[aria-expanded]'),f=g.dataset.aberto==='1';g.dataset.aberto=f?'0':'1';g.querySelector('.trilha-fontes').hidden=f;b.setAttribute('aria-expanded',f?'false':'true');b.firstElementChild.textContent=f?'▸':'▾';">
                            <td class="px-3 py-2 align-top trilha-cel--pedido" data-label="Pedido">
                                {{-- O botão fica pelo teclado e pelo leitor de tela: Enter nele
                                     dispara o mesmo click, que sobe para a linha. --}}
                                <button data-admin-control="selection" type="button" aria-controls="trilha-fontes-{{ $lote->id }}" aria-expanded="{{ $_expandir ? 'true' : 'false' }}"
                                        class="flex items-center gap-1 font-mono text-sm text-gray-900 hover:underline">
                                    <span style="width:.7rem;display:inline-block;color:#9ca3af">{{ $_expandir ? '▾' : '▸' }}</span>#{{ $lote->id }}
                                </button>
                                <div class="text-sm text-gray-500 trilha-status">{{ $lote->status_label }}</div>
                                <div class="text-sm text-gray-500" title="Tela de onde o pedido saiu">via {{ $lote->tela }}</div>
                            </td>
                            {{-- Autoria só acrescenta informação quando alguém além do titular
                                 executou. A conta responsável segue visível em todos os casos. --}}
                            @php($_outrosExecutores = $lote->executores->reject(fn ($e) => (int) $e->id === (int) $lote->user_id))
                            <td class="px-3 py-2 align-top trilha-cel--usuario" data-label="Usuário">
                                <div class="trilha-quem">
                                    @if($_outrosExecutores->isNotEmpty())
                                        <span class="trilha-quem__rotulo">Consultado por</span>
                                        @foreach($_outrosExecutores as $executor)
                                            <a href="{{ route('app.admin.consultas', ['user' => $executor->id]) }}" class="trilha-quem__nome hover:underline">{{ $executor->name }}</a>@if(! $loop->last),@endif
                                        @endforeach
                                    @else
                                        <span class="trilha-quem__rotulo">Conta responsável</span>
                                    @endif
                                    <div class="trilha-quem__conta">@if($_outrosExecutores->isNotEmpty())na conta de @endif<a href="{{ route('app.admin.consultas', ['user' => $lote->user_id]) }}" class="hover:underline">{{ $lote->user_nome }}</a></div>
                                </div>
                                <div class="trilha-quem-desktop">
                                    <a href="{{ route('app.admin.consultas', ['user' => $lote->user_id]) }}" class="text-gray-900 hover:underline">{{ $lote->user_nome }}</a>
                                    <div class="text-sm text-gray-500">{{ $lote->user_email }}</div>
                                    <div class="text-sm text-gray-500">Conta responsável</div>
                                    @foreach($_outrosExecutores as $executor)
                                        <div class="text-sm text-gray-600">Executor:
                                            <a href="{{ route('app.admin.consultas', ['user' => $executor->id]) }}" class="hover:underline">{{ $executor->name }} — {{ $executor->email }}</a>
                                        </div>
                                    @endforeach
                                </div>
                            </td>
                            {{-- O alvo é o ASSUNTO do pedido: no celular vira o bloco de destaque do
                                 card, com rótulo próprio (lá não existe cabeçalho de coluna). --}}
                            <td class="px-3 py-2 align-top trilha-cel--alvo" data-label="Alvo">
                                <div class="trilha-alvo">
                                    <div class="trilha-rotulo-mobile">{{ $lote->alvos === 1 ? 'Alvo' : 'Alvos' }}</div>
                                    @if($lote->alvos === 1)
                                        {{-- Sem razão social o documento é o que identifica: um "—" na
                                             primeira linha e o CPF embaixo parecia alvo vazio. --}}
                                        @if(filled($lote->alvo_nome) || ! $lote->alvo_documento)
                                            <div class="text-gray-900">{{ $lote->alvo_nome ?: '—' }}</div>
                                        @endif
                                        @if($lote->alvo_documento)
                                            <div class="text-sm font-mono {{ filled($lote->alvo_nome) ? 'text-gray-500' : 'text-gray-900 trilha-alvo__doc-principal' }}">{{ Documento::formatar($lote->alvo_documento) }}</div>
                                        @endif
                                    @else
                                        <div class="text-gray-900">{{ $lote->alvos }} alvos</div>
                                    @endif
                                </div>
                            </td>
                            <td class="px-3 py-2 align-top trilha-cel--fontes" data-label="Fontes">
                                <div class="text-gray-900">{{ $lote->fontes }} {{ $lote->fontes === 1 ? 'fonte' : 'fontes' }}</div>
                                {{-- A quebra por desfecho é o que faz o cabeçalho valer sozinho: sem
                                     ela o operador teria de abrir todos os lotes para achar a falha. --}}
                                <div class="flex flex-wrap gap-1 mt-0.5">
                                    @foreach($lote->desfechos as $_status => $_quantas)
                                        @php([$_cor, $_fundo] = $_tom($_status))
                                        <span class="whitespace-nowrap px-1.5 py-0.5 rounded text-sm font-semibold"
                                              style="color:{{ $_cor }};background-color:{{ $_fundo }}">
                                            {{ $_quantas }} {{ $_rotulo[$_status] ?? $_status }}
                                        </span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="px-3 py-2 align-top text-right text-sm whitespace-nowrap trilha-cel--dinheiro" data-label="Dinheiro">
                                {{-- Wrapper único: no card do celular a célula é flex e três divs
                                     irmãs entrariam na mesma linha, colando "cobrado" no valor. --}}
                                <div class="trilha-dinheiro">
                                    @if($lote->custo_medido)
                                        <div class="text-gray-600">{{ Dinheiro::brl($lote->custo) }} <span class="text-gray-500">custo</span></div>
                                    @else
                                        <div class="text-gray-500" title="Este pedido queimou chamada faturada pela origem e não tem linha em provedor_custos (vínculo gravado só a partir de 08/09/2026). Zero aqui seria invenção.">— <span>custo não medido</span></div>
                                    @endif
                                    <div class="text-gray-900">{{ Dinheiro::brl($lote->cobrado) }}
                                        <span class="text-gray-500">cobrado</span>
                                        @if($lote->estornado > 0)
                                            <span class="text-gray-500" title="Bruto de {{ Dinheiro::brl($lote->cobrado + $lote->estornado) }} menos {{ Dinheiro::brl($lote->estornado) }} estornados por fonte que não entregou.">(líq.)</span>
                                        @endif
                                    </div>
                                    {{-- A margem sai da RECEITA, não do cobrado: o que foi pago com
                                         trial/ajuste/saldo do plano não trouxe dinheiro. --}}
                                    @if($lote->receita === null)
                                        <div class="text-gray-500" title="Lote cobrado sem débito rateado no ledger: não dá para separar o que foi dinheiro do que foi bônus.">— <span>receita não medida</span></div>
                                    @elseif($lote->bonus > 0)
                                        <div class="text-gray-900">{{ Dinheiro::brl($lote->receita) }} <span class="text-gray-500">receita</span>
                                            <span class="px-1.5 rounded font-semibold" style="color:#1d4ed8;background-color:#dbeafe" title="Parte do cobrado que saiu de saldo promocional (trial, ajuste do admin, saldo do plano).">{{ Dinheiro::brl($lote->bonus) }} bônus</span>
                                        </div>
                                    @endif
                                    @if($lote->interna)
                                        <div class="text-gray-500" title="Conta interna (admin, e-mail do domínio próprio ou smoke): fora da margem.">— <span>conta interna</span></div>
                                    @elseif($lote->custo_medido && $lote->margem !== null)
                                        <div style="color:{{ $lote->margem < 0 ? 'var(--ui-tint-red-text)' : 'var(--ui-tint-green-text)' }}">{{ Dinheiro::brl($lote->margem) }} <span class="text-gray-500">margem</span></div>
                                    @else
                                        <div class="text-gray-500">— <span>margem</span></div>
                                    @endif
                                </div>
                            </td>
                            <td class="px-3 py-2 align-top text-sm text-gray-500 whitespace-nowrap trilha-cel--data" data-label="Horários e tempos">
                                @if(($temposPorLote->get($lote->id) ?? collect())->isNotEmpty())
                                    @include('autenticado.admin.consultas._tempos', ['tempos' => $temposPorLote->get($lote->id), 'identificarFonte' => $lote->fontes > 1])
                                @else
                                    {{ $_fmt($lote->ultima) ?? '—' }}
                                    @if($lote->duracao_ms !== null)
                                        <div title="Do início ao fechamento do processamento desta consulta.">Processamento: {{ \App\Support\Duracao::humana($lote->duracao_ms) }}</div>
                                    @endif
                                @endif
                            </td>
                        </tr>
                        <tr id="trilha-fontes-{{ $lote->id }}" class="trilha-fontes" @if(! $_expandir) hidden @endif>
                            <td colspan="6" class="px-3 pb-3 pt-0" style="background-color:#f9fafb">
                                <table class="w-full text-sm tabela-cards trilha-fontes-tabela">
                                    <thead class="text-sm text-gray-500">
                                        <tr>
                                            <th class="px-2 py-1.5 text-left">Data</th>
                                            @if($lote->alvos > 1)<th class="px-2 py-1.5 text-left">Alvo</th>@endif
                                            <th class="px-2 py-1.5 text-left">Fonte</th>
                                            <th class="px-2 py-1.5 text-left">Resultado</th>
                                            <th class="px-2 py-1.5 text-left">Código</th>
                                            <th class="px-2 py-1.5 text-right">Custo provedor</th>
                                            <th class="px-2 py-1.5 text-right" title="O que o cliente pagou por esta fonte no pedido, antes de estorno. Registrado desde 30/09/2026, só em consulta avulsa.">Cobrado</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-200">
                                    @foreach($_linhas as $linha)
                                        @php([$_cor, $_fundo] = $_tom($linha->status))
                                        <tr>
                                            <td class="px-2 py-1.5 text-sm text-gray-500 whitespace-nowrap trilha-fcel--data" data-label="Data">
                                                {{ $_fmt($linha->consultado_em) ?? '—' }}
                                                @if(($linha->tempo_ms ?? null) !== null)
                                                    <div title="Soma das chamadas desta fonte à origem neste pedido (medido desde 25/09/2026).">chamadas: {{ \App\Support\Duracao::humana($linha->tempo_ms) }}</div>
                                                @endif
                                            </td>
                                            @if($lote->alvos > 1)
                                                <td class="px-2 py-1.5 text-sm trilha-fcel--alvo" data-label="Alvo">
                                                    <div class="trilha-alvo-fonte">
                                                        <div class="text-gray-900">{{ $linha->alvo_nome ?: '—' }}</div>
                                                        <div class="text-sm text-gray-500 font-mono">{{ $linha->alvo_documento ? Documento::formatar($linha->alvo_documento) : '' }}</div>
                                                    </div>
                                                </td>
                                            @endif
                                            <td class="px-2 py-1.5 text-gray-700 trilha-fcel--fonte" data-label="Fonte">
                                                <div>
                                                    <div>{{ $linha->fonte_nome }}</div>
                                                    <div class="text-sm text-gray-500 font-mono">{{ $linha->fonte_chave }}</div>
                                                </div>
                                            </td>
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
                                    @endforeach
                                    </tbody>
                                </table>
                            </td>
                        </tr>
                    </tbody>
                @empty
                    <tbody>
                        <tr><td colspan="6" class="px-3 py-6 text-center text-gray-500 text-sm">Nenhuma consulta com esses filtros.</td></tr>
                    </tbody>
                @endforelse
            </table>
            </div>
        </div>

        <div class="mt-4">{{ $lotes->links() }}</div>
