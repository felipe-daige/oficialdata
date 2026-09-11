{{-- Export — padrão canônico x-export-menu (mesmo das telas de BI/Clearance). --}}
                        <x-export-menu id="modal-export-lote" titulo="Exportar consulta"
                                       descricao="Resultado deste lote de consultas — mesmo conteúdo da tela."
                                       overlay="download-overlay-lote"
                                       class="consulta-resultado__exportar whitespace-nowrap">
                            {{-- Modelo do relatório — RelatorioPresetRegistry (hoje: contador/advogado/
                                 imobiliária). Pré-selecionado pela visão do usuário (mesma regra da
                                 sidebar), trocável na hora do export. Só o PDF varia hoje (bloco fiscal
                                 EFD some fora de "contador"), mas todo formato já carrega o `preset` na
                                 querystring — modelo novo que precise mudar coluna de planilha não reabre
                                 esta view. --}}
                            <label class="block text-sm text-gray-500 mb-1">Modelo</label>
                            <select id="export-preset-lote" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded mb-3">
                                @foreach(\App\Support\Reports\RelatorioPresetRegistry::todos() as $presetOpcao)
                                    <option value="{{ $presetOpcao->slug }}" @selected($presetOpcao->slug === \App\Support\Reports\RelatorioPresetRegistry::padraoParaUsuario(auth()->user()))>
                                        {{ $presetOpcao->label }}{{ $presetOpcao->comFiscal ? '' : ' (sem movimentação EFD)' }}
                                    </option>
                                @endforeach
                            </select>
                            @if($lote->hasResultados())
                                <x-export-grupo label="Documento" />
                                <x-export-option format="pdf"
                                    path="/app/consulta/lote/{{ $lote->id }}/baixar" query="formato=pdf"
                                    modalId="modal-export-lote"
                                    overlay="download-overlay-lote"
                                    :extras="['export-preset-lote' => 'preset']"
                                    senha
                                    descricao="Relatório do lote com o parecer por CNPJ — pronto para enviar." />
                            @endif
                            <x-export-grupo label="Planilhas" />
                            @if($lote->hasResultados())
                                <x-export-option format="xlsx"
                                    path="/app/consulta/lote/{{ $lote->id }}/baixar" query="formato=xlsx"
                                    modalId="modal-export-lote"
                                    overlay="download-overlay-lote"
                                    :extras="['export-preset-lote' => 'preset']"
                                    descricao="Relatório completo do lote em planilha." />
                            @endif
                            <x-export-option format="csv"
                                path="/app/consulta/lote/{{ $lote->id }}/baixar" query="formato=csv"
                                modalId="modal-export-lote"
                                overlay="download-overlay-lote"
                                :extras="['export-preset-lote' => 'preset']"
                                descricao="Separador ; com BOM UTF-8 (compatível com Excel)." />
                        </x-export-menu>
