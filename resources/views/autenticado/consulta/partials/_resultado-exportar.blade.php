{{-- Export — padrão canônico x-export-menu (mesmo das telas de BI/Clearance). Só PDF: sem
     resultado não há o que exportar, então o botão nem aparece. --}}
@if($lote->hasResultados())
                        <x-export-menu id="modal-export-lote" label="Gerar relatório" titulo="Gerar relatório da consulta"
                                       descricao="Resultado deste lote de consultas: mesmo conteúdo da tela."
                                       overlay="download-overlay-lote"
                                       class="consulta-resultado__exportar whitespace-nowrap">
                            <x-slot:icone>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9l-6-6ZM14 3v6h6M8 13h8M8 17h5" />
                                </svg>
                            </x-slot:icone>
                            {{-- Perfil resolvido no servidor pela visão atual do usuário; não há escolha de modelo. --}}
                            <x-export-option format="pdf"
                                path="/app/consulta/lote/{{ $lote->id }}/baixar" query="formato=pdf"
                                modalId="modal-export-lote"
                                overlay="download-overlay-lote"
                                senha
                                descricao="Resultado por fonte e o comprovante de cada uma. Lote grande sai em ZIP, em Meus Arquivos." />
                        </x-export-menu>
@endif
