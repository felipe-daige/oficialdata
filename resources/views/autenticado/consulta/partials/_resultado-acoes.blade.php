@if(!empty($reconsultaTudo) || $temProcessual || (isset($accountContext) && $accountContext->permits('tarefas')))
<section class="consulta-resultado__acoes mt-6" aria-label="Ações da consulta" data-consulta-acoes data-proximos-passos>
    <div data-proximos-passos-acoes>
                        @if(($reconsultaTudo['modo'] ?? null) === 'tela')
                            <a href="{{ $reconsultaTudo['url'] }}" data-link
                               title="Abre a consulta com os mesmos alvos e fontes marcados e os dados usados desta vez. Desmarque o que não precisa repetir e confira antes de executar."
                               class="auth-control consulta-resultado__acao consulta-resultado__reconsultar">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M21 12a9 9 0 1 1-2.64-6.36" />
                                    <polyline points="21 3 21 9 15 9" />
                                </svg>
                                <span>Consultar novamente</span>
                            </a>
                        @elseif(!empty($reconsultaTudo))
                            <button type="button"
                                onclick="modalPainel('modal-reconsulta-{{ $lote->id }}', true)"
                                class="auth-control consulta-resultado__acao consulta-resultado__reconsultar">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M21 12a9 9 0 1 1-2.64-6.36" />
                                    <polyline points="21 3 21 9 15 9" />
                                </svg>
                                <span>Consultar novamente</span>
                            </button>
                        @endif

                        @if(($reconsultaTudo['modo'] ?? null) === 'tela')
                            <a href="/app/monitoramento/contratar?{{ http_build_query($monQuery) }}" data-link
                               title="{{ $monLevaAlvos ? 'Monitorar esta seleção' : 'Monitorar estas consultas' }}"
                               class="auth-control consulta-resultado__acao consulta-resultado__monitorar">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M18 8a6 6 0 1 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" />
                                    <path d="M10 21h4" />
                                </svg>
                                <span>Monitorar<span class="consulta-resultado__acao-complemento"> {{ $monLevaAlvos ? 'esta seleção' : 'estas consultas' }}</span></span>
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
                               class="auth-control consulta-resultado__acao consulta-resultado__processos">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M12 3v18" />
                                    <path d="M5 7h14" />
                                    <path d="M5 7 2 13h6L5 7Z" />
                                    <path d="M19 7l-3 6h6l-3-6Z" />
                                </svg>
                                <span>Monitorar processos encontrados</span>
                            </a>
                        @endif


                        @if(isset($accountContext) && $accountContext->permits('tarefas'))
                            <details class="consulta-resultado__organizar">
                                <summary class="consulta-resultado__acao" title="Organizar com a equipe">
                                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <circle cx="9" cy="7" r="3" /><path d="M3 21v-3a6 6 0 0 1 12 0v3H3ZM16 4a3 3 0 0 1 0 6M18 14a5 5 0 0 1 3 4v3" />
                                    </svg>
                                    <span>Organizar<span class="consulta-resultado__acao-complemento"> com a equipe</span></span>
                                </summary>
                                <x-colaboracao-acoes tipo="lote" :id="$lote->id" />
                            </details>
                        @endif
    </div>
</section>
@endif
