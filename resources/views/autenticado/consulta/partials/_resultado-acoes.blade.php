<x-proximos-passos
                class="consulta-resultado__acoes mt-6"
                descricao="Consulte novamente ou acompanhe mudanças ao longo do tempo."
                data-consulta-acoes
            >
                        <a href="/app/consultas" data-link
                           class="auth-control inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded text-white transition-opacity hover:opacity-90 xl:w-auto"
                           style="background-color: var(--ui-action)">
                            <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14m-7-7h14" />
                            </svg>
                            <span>Nova consulta</span>
                        </a>

                        @if(($reconsultaTudo['modo'] ?? null) === 'tela')
                            @php
                                $telaMotivo = [
                                    'indisponivel' => 'está fora do ar agora',
                                    'incompativel_tipo' => 'não atende o tipo de documento deste lote',
                                    'incompativel' => 'não atende o tipo de documento deste lote',
                                    'falta_dado' => 'precisa de dados que este lote não guardou',
                                    'sem_entrada' => 'precisa de dados que este lote não guardou',
                                    'fora_de_cobertura' => 'não cobre o município deste alvo',
                                ][$reconsultaTudo['fontes_removidas'][0]['motivo'] ?? ''] ?? 'não pode ser repetida automaticamente';
                            @endphp
                            <a href="{{ $reconsultaTudo['url'] }}" data-link
                               title="{{ implode(' · ', $reconsultaTudo['fontes_nomes']) }} — {{ $telaMotivo }}. A tela de consulta abre com a mesma seleção marcada."
                               class="auth-control inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded border bg-white font-medium transition-colors hover:bg-gray-50 xl:w-auto"
                               style="border-color: var(--ui-tint-action-border); color: var(--ui-action)">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M21 12a9 9 0 1 1-2.64-6.36" />
                                    <polyline points="21 3 21 9 15 9" />
                                </svg>
                                <span>Consultar novamente</span>
                            </a>
                        @elseif(!empty($reconsultaTudo))
                            <button type="button"
                                onclick="modalPainel('modal-reconsulta-{{ $lote->id }}', true)"
                                class="auth-control inline-flex w-full cursor-pointer items-center justify-center gap-2 whitespace-nowrap rounded border bg-white font-medium transition-colors hover:bg-gray-50 xl:w-auto"
                                style="border-color: var(--ui-tint-action-border); color: var(--ui-action)">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M21 12a9 9 0 1 1-2.64-6.36" />
                                    <polyline points="21 3 21 9 15 9" />
                                </svg>
                                <span>Consultar novamente</span>
                            </button>
                        @endif

                        @if(($reconsultaTudo['modo'] ?? null) === 'fontes')
                            <a href="/app/monitoramento/contratar?{{ http_build_query($monQuery) }}" data-link
                               class="auth-control inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded border font-medium transition-colors hover:opacity-90 xl:w-auto"
                               style="background-color: var(--ui-tint-action-bg); border-color: var(--ui-tint-action-border); color: var(--ui-action)">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M18 8a6 6 0 1 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" />
                                    <path d="M10 21h4" />
                                </svg>
                                <span>{{ $monLevaAlvos ? 'Monitorar esta seleção' : 'Monitorar estas consultas' }}</span>
                            </a>
                        @endif

                        {{-- Ponte para o produto PROCESSUAL. Vizinha do "Monitorar estas consultas" e
                             deliberadamente com outro rótulo: aquele contrata monitoramento de CNPJ
                             (regularidade, certidões); este leva aos PROCESSOS que esta consulta
                             acabou de trazer para o acervo.

                             🔴 É um LINK para `/app/processos/busca/{lote}`, não uma segunda seleção
                             múltipla dentro do card. Aquela tela já sabe recortar exatamente o que
                             ESTE lote trouxe (janela `ultima_vez_visto_em` × `processado_em`) e já tem
                             o "Monitorar selecionados". Duplicar o controle aqui criaria dois lugares
                             para ligar a mesma assinatura — o defeito que já custou a troca de visão
                             da sidebar e o sino de alertas. --}}
                        @if($temProcessual)
                            <a href="{{ route('app.processos.busca', ['loteId' => $lote->id]) }}" data-link
                               title="Abre os processos que esta consulta trouxe, com seleção múltipla para monitorar."
                               class="auth-control inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded border bg-white font-medium transition-colors hover:bg-gray-50 xl:w-auto"
                               style="border-color: var(--ui-tint-action-border); color: var(--ui-action)">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M12 3v18" />
                                    <path d="M5 7h14" />
                                    <path d="M5 7 2 13h6L5 7Z" />
                                    <path d="M19 7l-3 6h6l-3-6Z" />
                                </svg>
                                <span>Monitorar processos encontrados</span>
                            </a>
                        @endif


                        <x-colaboracao-acoes tipo="lote" :id="$lote->id" />
            </x-proximos-passos>
