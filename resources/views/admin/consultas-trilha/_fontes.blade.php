@use('App\Support\Dinheiro')
@use('App\Support\Documento')
{{-- A tabela das fontes de um pedido da trilha: o pedido inteiro, ou um grupo dele (`GruposDeFontes`).
     Espera `$lote`, `$_linhas`, `$_assinc` e os formatadores da tela (`$_tom`, `$_rotulo`, `$_fmt`). --}}
<table class="w-full text-sm trilha-pedidos-fontes">
    <thead class="text-sm adm-secundario">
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
            <td class="px-2 py-1.5 adm-tinta trilha-fcel--fonte" data-label="Fonte">
                <div>
                    <div>{{ $linha->fonte_nome }}</div>
                    @if($linha->automatica ?? false)
                        <div class="text-sm adm-secundario" data-fonte-automatica>incluída automaticamente, não escolhida</div>
                    @endif
                    <div class="text-sm adm-secundario font-mono">{{ $linha->fonte_chave }}</div>
                </div>
            </td>
            @if($lote->alvos > 1)
                <td class="px-2 py-1.5 text-sm trilha-fcel--alvo" data-label="Alvo">
                    <div class="trilha-alvo-fonte">
                        <div class="adm-tinta">{{ $linha->alvo_nome ?: '-' }}</div>
                        <div class="text-sm adm-secundario font-mono">{{ $linha->alvo_documento ? Documento::formatar($linha->alvo_documento) : '' }}</div>
                    </div>
                </td>
            @endif
            <td class="px-2 py-1.5 trilha-fcel--resultado" data-label="Resultado">
                <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold"
                      style="color:{{ $_cor }};background-color:{{ $_fundo }}">
                    {{ $_rotulo[$linha->status] ?? ($linha->status ?: 'sem registro') }}
                </span>
                @if($linha->error_message)
                    <div class="text-sm adm-secundario mt-0.5">{{ $linha->error_message }}</div>
                @endif
                @if($linha->detalhe ?? null)
                    <div class="text-sm adm-secundario mt-0.5" data-trilha-detalhe>{{ $linha->detalhe }}</div>
                @endif
                {{-- Com mais de uma chamada no ledger, a coluna Código já diz quantas: dois números
                     diferentes para a mesma coisa (4 tentativas, 6 chamadas) confundiam. --}}
                @if($linha->tentativas && ! $linha->chamadas_rotulos)
                    <div class="text-sm adm-secundario mt-0.5">{{ $linha->tentativas }} tentativa(s)</div>
                @endif
                {{-- 🔴 Re-execução não pode se passar por consulta normal. Sem este selo, a
                     linha da CEAT do lote 622 dizia "sucesso 200 às 23:55" e escondia que a
                     primeira chamada queimou R$ 0,24 num 607, o cliente foi estornado e a
                     certidão saiu numa SEGUNDA chamada, paga por nós. Âmbar de atenção
                     (#b45309) porque é desvio do fluxo normal, não erro atual. --}}
                @if($linha->reexecutada)
                    <div class="text-sm mt-0.5" style="color:#b45309"
                         title="Fonte re-executada por consultas:backfill-fonte @if($linha->reexecucao_motivo), {{ $linha->reexecucao_motivo }}@endif. O cliente não foi cobrado de novo; a chamada foi paga por nós.">
                        re-executada{{ $linha->reexecucao_em ? ' em '.$_fmt($linha->reexecucao_em) : '' }}
                        @if($linha->reexecucao_status_anterior)
                            <span class="adm-sep">,</span> <span class="adm-secundario">antes: {{ $linha->reexecucao_status_anterior }}</span>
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
                @php($_antes = $linha->chamadas_rotulos
                        ? array_slice($linha->chamadas_rotulos, 0, -1)
                        : array_filter([$linha->reexecucao_codigo_anterior]))
                {{-- `falha ×6`: seis chamadas iguais são um rótulo só. --}}
                @php($_ultimo = $linha->chamadas_rotulos ? $linha->chamadas_rotulos[array_key_last($linha->chamadas_rotulos)] : '')
                @php($_agora = str_starts_with($_ultimo.' ', $linha->codigo_rotulo.' ') ? $_ultimo : $linha->codigo_rotulo)
                @if($_antes)
                    <span style="color:#b45309"
                          title="Código que a origem devolveu antes do retry. A chamada que falhou também foi cobrada.">{{ implode(' → ', $_antes) }}</span>
                    <span class="text-gray-400">→</span>
                @endif
                <span class="whitespace-nowrap {{ is_numeric($_agora) ? '' : 'font-sans font-semibold' }}" style="color:{{ $_cor }}">{{ $_agora }}</span>
                @if($linha->codigo_http)
                    <div class="font-sans text-sm adm-secundario" title="O {{ $linha->codigo_http }} é do transporte: a página da origem respondeu, mas a pesquisa não fechou. Não é o resultado da consulta.">HTTP {{ $linha->codigo_http }}</div>
                @endif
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
                    <div class="text-sm adm-secundario" title="Resultado anterior ao registro do código; inferido do desfecho.">derivado</div>
                {{-- Com custo no ledger (captcha, proxy) a frase contradiria a coluna Custo ao lado. --}}
                @elseif($linha->billable === false && ! ((float) $linha->custo > 0))
                    <div class="text-sm adm-secundario" title="A origem não faturou esta chamada.">não faturada</div>
                @endif
            </td>
            <td class="px-2 py-1.5 align-top trilha-fcel--tempo" data-label="Tempo"
                title="{{ $_tempoFonte->completa ?? ('Consultada em '.($_fmt($linha->consultado_em, 'd/m/Y H:i:s') ?? '-').(($linha->tempo_ms ?? null) !== null ? ', soma das chamadas à origem (medido desde 25/09/2026)' : '')) }}">
                <div class="font-semibold adm-tinta tabular-nums whitespace-nowrap">@if($_tempoFonte->correndo_ms !== null)em andamento, <span data-trilha-decorrido-ms="{{ $_tempoFonte->correndo_ms }}">{{ \App\Support\Duracao::humana($_tempoFonte->correndo_ms) }}</span>@else{{ $_tempoFonte->texto }}@endif</div>
                @if($_tempoFonte->legenda)
                    <div class="text-sm adm-secundario">{{ $_tempoFonte->legenda }}</div>
                @endif
            </td>
            {{-- O ledger tem a chave (lote, fonte), não o alvo: num lote de
                 vários alvos a mesma fonte gerou N chamadas e a linha fica
                 em "—". O total honesto está no cabeçalho do pedido. --}}
            <td class="px-2 py-1.5 text-right text-sm adm-secundario whitespace-nowrap trilha-fcel--custo" data-label="Custo provedor"
                @if($linha->custo === null) title="Sem custo atribuível a esta linha: ou a origem não faturou, ou o lote tem vários alvos e o ledger não guarda qual chamada foi de qual." @endif>
                {{ $linha->custo === null ? '-' : Dinheiro::brl($linha->custo) }}
                {{-- Duas chamadas na mesma fonte do mesmo pedido = a origem faturou duas
                     vezes. Somar em silêncio esconderia metade do custo de um defeito nosso. --}}
                @if(($linha->custo_chamadas ?? 0) > 1)
                    <div class="text-sm" style="color:#b45309"
                         title="A origem faturou {{ $linha->custo_chamadas }} chamadas desta fonte neste pedido, o valor acima é a soma.">
                        {{ $linha->custo_chamadas }} chamadas
                    </div>
                @endif
            </td>
            <td class="px-2 py-1.5 text-right text-sm adm-tinta whitespace-nowrap trilha-fcel--cobrado" data-label="Cobrado"
                @if($linha->cobrado === null) title="Preço por fonte não registrado: pedido anterior a 30/09/2026 ou lote de plano. O total cobrado está no cabeçalho do pedido." @endif>
                {{ $linha->cobrado === null ? '-' : Dinheiro::brl($linha->cobrado) }}
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="px-2 py-3 text-sm adm-secundario">Nenhuma fonte concluída ainda.</td></tr>
    @endforelse
    </tbody>
</table>
