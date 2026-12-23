{{-- Gerar relatório: modal canônico x-export-menu, só PDF. Sem resultado não há o que gerar, então o botão
     nem aparece. Acima de Resultado::DOCUMENTOS_NO_PDF alvos o lote sai em ZIP, montado na fila; o botão da
     tela conta o andamento pela rota de situação. --}}
@if($lote->hasResultados())
@php
    $alvosNoPdf = \App\Services\Api\BuscaNacional\PainelBuscaNacional::ehBuscaNacional($lote) ? 1 : max(1, (int) $lote->total_participantes);
    $loteZip = $alvosNoPdf > \App\Support\Pdf\Resultado::DOCUMENTOS_NO_PDF;
@endphp
                        <x-export-menu id="modal-export-lote" label="Gerar relatório" titulo="Resultado da consulta"
                                       :descricao="$alvosNoPdf === 1 ? '1 alvo' : $alvosNoPdf.' alvos'" senha
                                       class="consulta-resultado__exportar whitespace-nowrap">
                            <x-slot:icone>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9l-6-6ZM14 3v6h6M8 13h8M8 17h5" />
                                </svg>
                            </x-slot:icone>
                            {{-- Perfil resolvido no servidor pela visão atual do usuário; não há escolha de modelo. --}}
                            <x-export-option format="pdf" senha
                                path="/app/consulta/lote/{{ $lote->id }}/baixar" query="formato=pdf"
                                situacao="/app/consulta/lote/{{ $lote->id }}/baixar/situacao"
                                :chip="$loteZip ? 'ZIP com '.$alvosNoPdf.' PDFs' : '1 PDF'"
                                :acao="$loteZip ? 'Gerar ZIP' : 'Baixar PDF'"
                                :acao-pronta="$loteZip ? 'Baixar ZIP' : 'Baixar PDF'" />
                        </x-export-menu>
@endif
