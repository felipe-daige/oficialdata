@php
    $acordo = $acordoPersonalizado ?? [];
    $acordo = is_string($acordo) ? (json_decode($acordo, true) ?: []) : (array) $acordo;
    $mensalidade = isset($acordo['mensalidade_centavos']) ? number_format($acordo['mensalidade_centavos'] / 100, 2, '.', '') : '';
@endphp
<fieldset class="rounded border border-gray-300 p-3 space-y-3" data-acordo-personalizado>
    <legend class="px-1 text-base font-semibold text-gray-900">Condições do plano personalizado</legend>
    <p class="text-sm text-gray-600">Aplicável ao plano Personalizado da conta responsável e aos membros dela. Defina cobrança, benefícios e exceções do acordo.</p>
    <label class="block text-sm font-medium text-gray-600">
        Nome do acordo
        <input type="text" maxlength="60" name="condicoes[rotulo]" value="{{ old('condicoes.rotulo', $acordo['rotulo'] ?? '') }}" placeholder="Herdar “Personalizado”" class="mt-1 w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
        <span class="block text-sm text-gray-500 mt-1">É o nome que a conta vê no lugar de “Personalizado”. Vazio herda o rótulo do plano.</span>
    </label>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <label class="block text-sm font-medium text-gray-600">
            Mensalidade acordada (R$)
            <input type="number" step="0.01" min="0" name="mensalidade_reais" value="{{ old('mensalidade_reais', $mensalidade) }}" placeholder="Indeterminada" class="mt-1 w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
        </label>
        <label class="block text-sm font-medium text-gray-600">
            Duração em meses
            <input type="number" min="1" max="120" name="duracao_meses" value="{{ old('duracao_meses', $acordo['duracao_meses'] ?? '') }}" placeholder="Sem prazo definido" class="mt-1 w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
        </label>
    </div>
    <label class="block text-sm font-medium text-gray-600">
        Encerrar em (opcional, prevalece sobre a duração em meses)
        <input type="datetime-local" name="termina_em" value="{{ old('termina_em', ! empty($acordo['termina_em']) ? \Carbon\Carbon::parse($acordo['termina_em'])->format('Y-m-d\TH:i') : '') }}" class="mt-1 w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
    </label>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <label class="block text-sm font-medium text-gray-600">
            Cobrança padrão das consultas
            <select name="condicoes[modo_consultas]" class="mt-1 w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                @foreach(['normal' => 'Tabela normal', 'custo' => 'Preço de custo', 'cortesia' => 'Cortesia'] as $valor => $rotulo)
                    <option value="{{ $valor }}" @selected(old('condicoes.modo_consultas', $acordo['modo_consultas'] ?? ($acordo !== [] ? 'cortesia' : 'custo')) === $valor)>{{ $rotulo }}</option>
                @endforeach
            </select>
        </label>
        <label class="block text-sm font-medium text-gray-600">
            Cenprot Nacional durante o acordo
            <select name="condicoes[cenprot_liberado]" class="mt-1 w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                <option value="0" @selected(! old('condicoes.cenprot_liberado', $acordo['cenprot_liberado'] ?? false))>Indisponível</option>
                <option value="1" @selected(old('condicoes.cenprot_liberado', $acordo['cenprot_liberado'] ?? false))>Liberado conforme a cobrança escolhida</option>
            </select>
        </label>
    </div>
    <label class="flex items-start gap-2 text-sm text-gray-600">
        <input type="hidden" name="condicoes[custo_com_impostos]" value="0">
        <input type="checkbox" name="condicoes[custo_com_impostos]" value="1" class="mt-0.5" @checked(old('condicoes.custo_com_impostos', $acordo['custo_com_impostos'] ?? false))>
        <span>Preço de custo inclui imposto e taxa da venda ({{ number_format((float) config('advocacia.custo_impostos_taxas_pct'), 0, ',', '.') }}% sobre a venda). Interno: o cliente vê só o preço. Não se aplica ao emolumento de cartório.</span>
    </label>
    <p class="text-sm text-gray-600">Cortesia assume o custo do fornecedor, <strong>menos o emolumento de cartório</strong>: a fonte de repasse (matrícula, inteiro teor, pesquisa prévia de bens, certidão de óbito) sai ao custo com margem zero, porque o valor é do cartório e não nosso. Para zerá-la também, marque Cortesia na exceção daquela fonte. Preço de custo usa o custo conhecido ou a cotação do cartório; quando desconhecido, cobra a tabela. Regras por fonte valem também na API. Serviços fora deste catálogo seguem sua tabela, exceto na cortesia total sem exceções cobradas.</p>
    <label class="flex items-start gap-2 text-sm text-gray-600">
        <input type="hidden" name="condicoes[beneficios][escada_ordinarias]" value="0">
        <input type="checkbox" name="condicoes[beneficios][escada_ordinarias]" value="1" @checked(old('condicoes.beneficios.escada_ordinarias', $acordo['beneficios']['escada_ordinarias'] ?? false))>
        <span>Pacote de ordinárias: certidões na mesma cota, uma unidade por execução. Cortesias e partes semanais seguem as cotas abaixo.</span>
    </label>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <label class="block text-sm text-gray-600">Desconto nos relatórios (%)
            <input type="number" name="condicoes[beneficios][desconto_relatorios_pct]" min="0" max="100" value="{{ old('condicoes.beneficios.desconto_relatorios_pct', $acordo['beneficios']['desconto_relatorios_pct'] ?? '') }}" class="mt-1 w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
        </label>
        <label class="block text-sm text-gray-600">Margem fixa nas extraordinárias (centavos), além do custo e imposto
            <input type="number" name="condicoes[beneficios][extraordinarias_margem_centavos]" min="0" value="{{ old('condicoes.beneficios.extraordinarias_margem_centavos', $acordo['beneficios']['extraordinarias_margem_centavos'] ?? '') }}" class="mt-1 w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
        </label>
    </div>
    {{-- Cota diária (09/12/2026): o acordo só a tem se a gravar aqui (`EntitlementService::planoDaAssinatura`).
         A oferta do Parceiro a preenche com a do Comercial. --}}
    <details open class="rounded border border-gray-300 p-3">
        <summary class="cursor-pointer text-sm font-semibold text-gray-900">Cota diária</summary>
        <p class="mt-2 text-sm text-gray-500">Vazio mantém o acordo na cota mensal abaixo. Preenchida, a cota zera à meia-noite de São Paulo, como na escada.</p>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-3">
            <label class="block text-sm text-gray-600">Consultas por dia
                <input type="number" min="1" max="100000" name="condicoes[beneficios][consultas_inclusas_dia]" value="{{ old('condicoes.beneficios.consultas_inclusas_dia', $acordo['beneficios']['consultas_inclusas_dia'] ?? '') }}" placeholder="Cota mensal" class="mt-1 w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
            </label>
            <label class="block text-sm text-gray-600">Cartório sem taxa por dia
                <input type="number" min="0" max="100000" name="condicoes[beneficios][cartorio_inclusos_dia]" value="{{ old('condicoes.beneficios.cartorio_inclusos_dia', $acordo['beneficios']['cartorio_inclusos_dia'] ?? '') }}" placeholder="Nenhum" class="mt-1 w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
            </label>
            <label class="block text-sm text-gray-600">Preço além da cota (R$)
                <input type="text" inputmode="decimal" name="condicoes[beneficios][excedente_cota]" value="{{ old('condicoes.beneficios.excedente_cota', isset($acordo['beneficios']['excedente_cota']) ? number_format((float) $acordo['beneficios']['excedente_cota'], 2, ',', '') : '') }}" placeholder="Tabela" class="mt-1 w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
            </label>
        </div>
    </details>
    <details open class="rounded border border-gray-300 p-3">
        <summary class="cursor-pointer text-sm font-semibold text-gray-900">Cotas negociadas</summary>
        <p class="mt-2 text-sm text-gray-500">Vazio herda o Comercial. Zero desabilita a cota; um número define o limite deste acordo.</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-3">
            @foreach(['consultas_inclusas_mes' => 'Consultas por mês', 'certidoes_inclusas_mes' => 'Certidões por mês', 'protesto_divida_inclusas_mes' => 'Protesto e dívida ativa por mês', 'oabs_monitoradas' => 'OABs monitoradas', 'processos_monitorados_inclusos' => 'Processos de terceiros (legado)', 'partes_inclusas' => 'Combinações de partes semanais', 'relatorios_essencial_inclusos_mes' => 'Relatórios Essencial por mês', 'relatorios_completo_inclusos_mes' => 'Relatórios Completo por mês'] as $chave => $rotulo)
                <label class="block text-sm text-gray-600">{{ $rotulo }}
                    <input type="number" min="0" max="1000000" name="condicoes[cotas][{{ $chave }}]" value="{{ old('condicoes.cotas.'.$chave, $acordo['cotas'][$chave] ?? '') }}" placeholder="Herdar Comercial" class="mt-1 w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                </label>
            @endforeach
        </div>
    </details>
    <details class="rounded border border-gray-300 p-3">
        <summary class="cursor-pointer text-sm font-semibold text-gray-900">Benefícios e limites da conta</summary>
        <p class="mt-2 text-sm text-gray-500">Campos vazios herdam o plano Personalizado. A liberação manual da API continua necessária.</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-3">
            @foreach(['assentos' => 'Assentos', 'armazenamento_mb' => 'Armazenamento (MB)'] as $chave => $rotulo)
                <label class="block text-sm text-gray-600">{{ $rotulo }}
                    <input type="number" min="1" name="condicoes[beneficios][{{ $chave }}]" value="{{ old('condicoes.beneficios.'.$chave, $acordo['beneficios'][$chave] ?? '') }}" placeholder="Herdar plano" class="mt-1 w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                </label>
            @endforeach
            {{-- Teto de páginas por consulta (`ExpansaoPaginasService::tetoPaginas`): é aqui que o
                 admin atende o "fale com o suporte" do aviso de relação grande. 0 = sem teto. --}}
            <label class="block text-sm text-gray-600">Páginas por consulta (relação processual)
                <input type="number" min="0" name="condicoes[beneficios][teto_paginas]" value="{{ old('condicoes.beneficios.teto_paginas', $acordo['beneficios']['teto_paginas'] ?? '') }}" placeholder="Herdar ({{ (int) config('advocacia.paginacao.teto_paginas_por_consulta', 200) }})" class="mt-1 w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                <span class="mt-1 block text-sm text-gray-500">0 libera a relação completa, sem teto.</span>
            </label>
            @foreach(['api_tokens' => 'Integração por API', 'clearance_full' => 'Clearance completo', 'score_historico' => 'Histórico de score', 'agenda_ics' => 'Exportar agenda'] as $chave => $rotulo)
                <label class="block text-sm text-gray-600">{{ $rotulo }}
                    <select name="condicoes[beneficios][{{ $chave }}]" class="mt-1 w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                        @foreach(['' => 'Herdar plano', '1' => 'Liberado', '0' => 'Desabilitado'] as $valor => $label)
                            <option value="{{ $valor }}" @selected((string) old('condicoes.beneficios.'.$chave, isset($acordo['beneficios'][$chave]) ? (int) $acordo['beneficios'][$chave] : '') === (string) $valor)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
        </div>
    </details>
    <details class="rounded border border-gray-300 p-3">
        <summary class="cursor-pointer text-sm font-semibold text-gray-900">Exceções de cobrança por fonte</summary>
        <p class="mt-2 text-sm text-gray-500">Herdar usa a cobrança padrão acima. Preço fixo permite negociar um valor específico em R$, inclusive zero.</p>
        <input type="search" aria-label="Buscar fonte no acordo" placeholder="Buscar fonte…" data-busca-fonte-acordo class="mt-3 w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
        <div class="mt-3 space-y-3" style="max-height:360px;overflow-y:auto">
            @foreach(collect(app(\App\Services\Consultas\FonteRegistry::class)->todas())->sortBy(fn ($fonte, $chave) => \App\Support\NomeFonte::de($chave)) as $chave => $fonte)
                <div class="border-b border-gray-200 pb-3" data-fonte-acordo="{{ \App\Support\NomeFonte::de($chave) }} {{ $chave }}">
                    <p class="text-sm font-medium text-gray-900">{{ \App\Support\NomeFonte::de($chave) }}</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 mt-1">
                        <select aria-label="Cobrança de {{ \App\Support\NomeFonte::de($chave) }}" name="condicoes[fontes][{{ $chave }}][modo]" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                            @foreach(['herdar' => 'Herdar', 'normal' => 'Tabela normal', 'custo' => 'Preço de custo', 'cortesia' => 'Cortesia', 'fixo' => 'Preço fixo'] as $valor => $rotulo)
                                <option value="{{ $valor }}" @selected(old('condicoes.fontes.'.$chave.'.modo', $acordo['fontes'][$chave]['modo'] ?? 'herdar') === $valor)>{{ $rotulo }}</option>
                            @endforeach
                        </select>
                        <input aria-label="Preço fixo de {{ \App\Support\NomeFonte::de($chave) }} em reais" type="number" step="0.01" min="0" name="condicoes[fontes][{{ $chave }}][valor]" value="{{ old('condicoes.fontes.'.$chave.'.valor', $acordo['fontes'][$chave]['valor'] ?? '') }}" placeholder="Valor em R$ (preço fixo)" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                    </div>
                </div>
            @endforeach
        </div>
    </details>
    <p class="text-sm text-gray-500">Mensalidade: 0 concede sem cobrança; vazio deixa o preço indeterminado. O prazo conta da data de início. Ao terminar, o benefício encerra automaticamente. A mensalidade fica registrada para cobrança administrativa; salvar não debita saldo nem cartão.</p>
    @if(! empty($acordo['termina_em']))
        <p class="text-sm font-semibold text-gray-700">Fim da concessão: {{ \Carbon\Carbon::parse($acordo['termina_em'])->format('d/m/Y H:i') }}</p>
    @endif
</fieldset>
