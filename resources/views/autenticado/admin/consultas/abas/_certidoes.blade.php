@use('App\Support\Dinheiro')
@use('App\Support\Documento')
@use('App\Support\HoraBr')
        {{-- Certidões monitoradas — UMA lista (redesenho de 21/10/2026): uma assinatura por linha
             (renovação pelo vencimento ou consulta a cada N dias), em monitoramento primeiro, com os
             disparos dela no expandir. Antes a lista de disparos vinha separada, abaixo. --}}
            <section class="bg-white rounded border border-gray-300 overflow-hidden trilha-caixa" aria-labelledby="trilha-certidoes-titulo" data-trilha-certidoes>
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="trilha-certidoes-titulo" class="text-base font-semibold text-gray-900">Certidões monitoradas — CNPJ e CPF <span class="font-normal text-gray-500">· em monitoramento primeiro</span></h2>
                    <span class="text-sm text-gray-500">Clique numa assinatura para ver os disparos dela</span>
                </div>
                <div class="overflow-x-auto">
                <table class="w-full text-sm trilha-monitorados trilha-certidoes">
                    <thead class="bg-gray-50 text-sm text-gray-500">
                        <tr>
                            <th class="px-3 py-2.5"><span class="sr-only">Abrir</span></th>
                            <th class="px-3 py-2.5 text-left">Situação</th>
                            <th class="px-3 py-2.5 text-left">Quem ativou</th>
                            <th class="px-3 py-2.5 text-left">Alvo</th>
                            <th class="px-3 py-2.5 text-left">O que acompanha</th>
                            <th class="px-3 py-2.5 text-left">Período</th>
                            <th class="px-3 py-2.5 text-right" title="Quantas vezes o monitoramento rodou e quanto cobrou no total.">Disparos</th>
                        </tr>
                    </thead>
                    @forelse($certidoes as $cert)
                        @php([$_corSit, $_fundoSit, $_rotSit] = $_tomSituacao($cert->situacao))
                        @php($_disparos = $disparosPorAssinatura->get($cert->id) ?? collect())
                        @php($_aberto = (int) ($assinaturaAberta ?? 0) === (int) $cert->id)
                        <tbody class="border-t border-gray-200" data-certidao-monitorada="{{ $cert->id }}" data-aberto="{{ $_aberto ? '1' : '0' }}">
                            <tr class="trilha-monitorado-cab" style="cursor:pointer"
                                onclick="if(event.target.closest('a'))return;var g=this.closest('tbody'),b=this.querySelector('button[aria-expanded]'),f=g.dataset.aberto==='1';g.dataset.aberto=f?'0':'1';g.querySelector('.trilha-detalhe').hidden=f;b.setAttribute('aria-expanded',f?'false':'true');b.firstElementChild.textContent=f?'▸':'▾';">
                                <td class="px-3 py-2 align-top trilha-mcel--seta">
                                    <button data-admin-control="selection" type="button" class="trilha-seta" aria-controls="trilha-disparos-{{ $cert->id }}"
                                            aria-expanded="{{ $_aberto ? 'true' : 'false' }}" aria-label="Ver os disparos de {{ $cert->rotulo }}"><span aria-hidden="true">{{ $_aberto ? '▾' : '▸' }}</span></button>
                                </td>
                                <td class="px-3 py-2 align-top whitespace-nowrap trilha-mcel--situacao" data-col="situacao">
                                    <span class="inline-block px-2 py-0.5 rounded text-sm font-semibold" style="color:{{ $_corSit }};background-color:{{ $_fundoSit }}">{{ $_rotSit }}</span>
                                    @if($cert->situacao === 'pausado' && $cert->pausada_motivo)
                                        <div class="text-sm text-gray-500 mt-0.5">por {{ $cert->pausada_motivo }}</div>
                                    @endif
                                </td>
                                {{-- Quem ativou, não só a conta: a requisição do membro roda como dono (21/10/2026). --}}
                                <td class="px-3 py-2 align-top trilha-mcel--conta" data-col="quem">
                                    @include('autenticado.admin.consultas._quem', ['ator' => $cert->ator_id ? (object) ['id' => $cert->ator_id, 'nome' => $cert->ator_nome, 'email' => $cert->ator_email, 'membro' => $cert->ator_membro] : null,
                                        'dono' => (object) ['id' => $cert->user_id, 'nome' => $cert->user_nome, 'email' => $cert->user_email], 'semAutor' => 'quem ativou não registrado', 'aba' => 'certidoes'])
                                </td>
                                <td class="px-3 py-2 align-top trilha-mcel--alvo" data-col="alvo">
                                    <div class="text-gray-900">{{ $cert->rotulo }}</div>
                                    @if($cert->documento)
                                        <div class="text-sm text-gray-500 font-mono whitespace-nowrap">{{ Documento::formatar($cert->documento) }}</div>
                                    @endif
                                    <div class="text-sm text-gray-500">{{ $cert->alvo_tipo_rotulo }}</div>
                                </td>
                                <td class="px-3 py-2 align-top text-gray-700 trilha-mcel--acompanha" data-col="acompanha">
                                    <div class="text-gray-900">{{ implode(', ', $cert->fontes_nomes) ?: '—' }}</div>
                                    <div class="text-sm text-gray-500">{{ $cert->modo_rotulo }}</div>
                                </td>
                                {{-- Início e fim numa coluna só: com as duas, a tabela não cabia ao lado da sidebar. --}}
                                <td class="px-3 py-2 align-top whitespace-nowrap tabular-nums trilha-mcel--periodo" data-col="periodo">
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
                                </td>
                                <td class="px-3 py-2 align-top text-right whitespace-nowrap trilha-mcel--cobrado" data-col="disparos">
                                    <div class="font-semibold tabular-nums text-gray-900">{{ number_format($cert->disparos, 0, ',', '.') }} {{ $cert->disparos === 1 ? 'disparo' : 'disparos' }}</div>
                                    @if($cert->cobrado > 0)
                                        <div class="text-sm text-gray-500">{{ Dinheiro::brl($cert->cobrado) }}</div>
                                    @endif
                                </td>
                            </tr>
                            <tr id="trilha-disparos-{{ $cert->id }}" class="trilha-detalhe" @if(! $_aberto) hidden @endif>
                                <td colspan="7" class="px-3 pb-3 pt-0 trilha-fontes__celula">
                                    @include('autenticado.admin.consultas._disparos', ['disparos' => $_disparos])
                                </td>
                            </tr>
                        </tbody>
                    @empty
                        <tbody><tr><td colspan="7" class="px-3 py-6 text-center text-gray-500 text-sm">Nenhuma certidão monitorada com estes filtros.</td></tr></tbody>
                    @endforelse
                    {{-- Disparo de monitoramento que não liga a assinatura nenhuma: sem esta linha ele sumiria. --}}
                    @if($disparosSemAssinatura->isNotEmpty())
                        <tbody class="border-t border-gray-200" data-certidao-monitorada="sem-assinatura" data-aberto="0">
                            <tr class="trilha-monitorado-cab" style="cursor:pointer"
                                onclick="if(event.target.closest('a'))return;var g=this.closest('tbody'),b=this.querySelector('button[aria-expanded]'),f=g.dataset.aberto==='1';g.dataset.aberto=f?'0':'1';g.querySelector('.trilha-detalhe').hidden=f;b.setAttribute('aria-expanded',f?'false':'true');b.firstElementChild.textContent=f?'▸':'▾';">
                                <td class="px-3 py-2 align-top trilha-mcel--seta">
                                    <button data-admin-control="selection" type="button" class="trilha-seta" aria-controls="trilha-disparos-sem-assinatura" aria-expanded="false"
                                            aria-label="Ver os disparos sem assinatura"><span aria-hidden="true">▸</span></button>
                                </td>
                                <td colspan="6" class="px-3 py-2 align-top text-gray-700">
                                    <div class="font-semibold">Disparos sem assinatura</div>
                                    <div class="text-sm text-gray-500">{{ $disparosSemAssinatura->count() }} {{ $disparosSemAssinatura->count() === 1 ? 'disparo' : 'disparos' }} de monitoramento que não ligam a uma assinatura</div>
                                </td>
                            </tr>
                            <tr id="trilha-disparos-sem-assinatura" class="trilha-detalhe" hidden>
                                <td colspan="7" class="px-3 pb-3 pt-0 trilha-fontes__celula">
                                    @include('autenticado.admin.consultas._disparos', ['disparos' => $disparosSemAssinatura])
                                </td>
                            </tr>
                        </tbody>
                    @endif
                </table>
                </div>
            </section>
            <div class="mt-4">{{ $certidoes->links() }}</div>

            {{-- "Ver fontes" de um disparo: o lote dele, aberto, com cada fonte. --}}
            @if(isset($lotes))
                <div class="mt-6">
                    @include('autenticado.admin.consultas._lotes')
                </div>
            @endif
