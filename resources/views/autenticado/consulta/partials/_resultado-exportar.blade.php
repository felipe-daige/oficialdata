{{-- Export — padrão canônico x-export-menu (mesmo das telas de BI/Clearance). Só PDF: sem
     resultado não há o que exportar, então o botão nem aparece. --}}
@if($lote->hasResultados())
                        <x-export-menu id="modal-export-lote" titulo="Exportar consulta"
                                       descricao="Resultado deste lote de consultas — mesmo conteúdo da tela."
                                       overlay="download-overlay-lote"
                                       class="consulta-resultado__exportar whitespace-nowrap">
                            {{-- Modelo do relatório — RelatorioPresetRegistry (hoje: contador/advogado/
                                 imobiliária). Pré-selecionado pela visão do usuário (mesma regra da
                                 sidebar), trocável na hora do export. O bloco fiscal EFD some fora de
                                 "contador". Export é só PDF desde 2026-09-29 (planilha removida). --}}
                            <label class="block text-sm text-gray-500 mb-1">Modelo</label>
                            <select id="export-preset-lote" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded mb-3">
                                @foreach(\App\Support\Reports\RelatorioPresetRegistry::todos() as $presetOpcao)
                                    <option value="{{ $presetOpcao->slug }}" @selected($presetOpcao->slug === \App\Support\Reports\RelatorioPresetRegistry::padraoParaUsuario(auth()->user()))>
                                        {{ $presetOpcao->label }}{{ $presetOpcao->comFiscal ? '' : ' (sem movimentação EFD)' }}
                                    </option>
                                @endforeach
                            </select>
                            <x-export-option format="pdf"
                                path="/app/consulta/lote/{{ $lote->id }}/baixar" query="formato=pdf"
                                modalId="modal-export-lote"
                                overlay="download-overlay-lote"
                                :extras="['export-preset-lote' => 'preset']"
                                senha
                                descricao="Relatório do lote com o parecer por CNPJ — pronto para enviar." />
                        </x-export-menu>
@endif
