@php
    $caps = $plano->capabilities ?? [];
    $capBool = fn ($k) => (bool) ($caps[$k] ?? false);
    $exportAtual = is_array($caps['export'] ?? null) ? $caps['export'] : [];
    $lblInput = 'block text-sm font-medium text-gray-500 mb-1';
    $inputCls = 'w-full text-sm py-2.5 px-3 border border-gray-300 rounded focus:border-gray-800 focus:ring-0 focus:outline-none';
    $precos = app(\App\Services\PricingCatalogService::class);
    $reais = fn ($centavos) => number_format(((int) $centavos) / 100, 2, '.', '');
    $saldoInclusoBrl = \App\Support\Dinheiro::brl(($plano->creditos_inclusos));
    // Marca d'água = plano sem NENHUM formato de export pago (regra do RequiresEntitlement/composer).
    $temExportPago = ! empty($exportAtual);
    $armazenamentoAtual = array_key_exists('armazenamento_mb', $caps)
        ? $caps['armazenamento_mb']
        : config("arquivos.quota_por_plano_mb.{$plano->codigo}", config('arquivos.quota_padrao_mb', 250));
@endphp
<div class="min-h-screen bg-gray-100 pb-24">
    <div class="admin-page max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-4 sm:py-8">

        {{-- Trilha: só na topbar (`App\Support\Breadcrumb`); o nome do plano abre o cabeçalho. --}}

        {{-- Cabeçalho com resumo do estado atual --}}
        <div class="bg-white rounded border border-gray-300 border-t-2 mb-4 overflow-hidden" style="border-top-color: var(--ui-tint-action-text)">
            <div class="px-4 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h1 class="text-lg font-bold text-gray-900">{{ $plano->nome }}</h1>
                        @if($plano->is_active)
                            <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color: #047857">Ativo</span>
                        @else
                            <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color: #6b7280">Inativo</span>
                        @endif
                    </div>
                    <p class="text-sm text-gray-500 mt-0.5">código <code class="text-gray-600">{{ $plano->codigo }}</code></p>
                </div>
                {{-- Chips de resumo (estado salvo) --}}
                <div class="flex items-center gap-2 flex-wrap text-sm">
                    <span class="whitespace-nowrap px-2 py-1 rounded bg-gray-50 border border-gray-200 text-gray-700">{{ $plano->preco_mensal_centavos > 0 ? 'R$ '.$reais($plano->preco_mensal_centavos).'/mês' : 'sob consulta' }}</span>
                    @if($plano->creditos_inclusos > 0)
                        <span class="whitespace-nowrap px-2 py-1 rounded bg-gray-50 border border-gray-200 text-gray-700">{{ $saldoInclusoBrl }}/mês em saldo legado</span>
                    @endif
                    @if($temExportPago)
                        <span class="whitespace-nowrap px-2 py-1 rounded text-white" style="background-color: var(--ui-action)">export: {{ strtoupper(implode(' · ', $exportAtual)) }}</span>
                    @else
                        <span class="whitespace-nowrap px-2 py-1 rounded text-white" style="background-color: #b45309">PDF com marca d'água</span>
                    @endif
                </div>
            </div>
        </div>

        @if($errors->any())
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color: var(--ui-tint-red-text)">
                <ul class="list-disc pl-4">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        @if($plano->codigo === \App\Models\SubscriptionPlan::CODIGO_PERSONALIZADO)
            <p class="mb-4 rounded border border-gray-300 bg-white p-4 text-sm text-gray-700">Plano privado com condições individuais. Defina mensalidade, prazo, benefícios e cobrança por fonte em Admin → Usuários → Plano e assinatura. Cortesia, custo e preço fixo são definidos no acordo da conta.</p>
        @endif
        <form method="POST" action="{{ route('app.admin.planos.update', $plano->id) }}" class="space-y-4" id="form-plano">
            @csrf

            {{-- 1. Comercial --}}
            <div class="bg-white rounded border border-gray-300 border-l-2 overflow-hidden" style="border-left-color: var(--ui-tint-action-text)">
                <div class="px-4 py-2.5 border-b border-gray-200 bg-gray-50">
                    <h2 class="text-sm font-bold text-gray-900"><span class="text-gray-500">1.</span> Comercial</h2>
                    <p class="text-sm text-gray-500">Preço, visibilidade e configuração legada de saldo.</p>
                </div>
                <div class="p-4 grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="{{ $lblInput }}">Nome</label>
                        <input type="text" name="nome" value="{{ old('nome', $plano->nome) }}" class="{{ $inputCls }}">
                    </div>
                    <div>
                        <label class="{{ $lblInput }}">Ordem de exibição</label>
                        <input type="number" name="ordem" value="{{ old('ordem', $plano->ordem) }}" class="{{ $inputCls }}">
                    </div>
                    <div>
                        <label class="{{ $lblInput }}">Preço mensal</label>
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-sm text-gray-500">R$</span>
                            <input type="number" step="0.01" min="0" name="preco_mensal_reais" value="{{ old('preco_mensal_reais', $reais($plano->preco_mensal_centavos)) }}" class="{{ $inputCls }} pl-9">
                        </div>
                    </div>
                    <div>
                        <label class="{{ $lblInput }}">Preço anual</label>
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-sm text-gray-500">R$</span>
                            <input type="number" step="0.01" min="0" name="preco_anual_reais" value="{{ old('preco_anual_reais', $reais($plano->preco_anual_centavos)) }}" class="{{ $inputCls }} pl-9">
                        </div>
                    </div>
                    <div>
                        <label class="{{ $lblInput }}">Saldo mensal legado</label>
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-sm text-gray-500">R$</span>
                            <input type="number" step="0.01" min="0" name="saldo_incluso_reais" value="{{ old('saldo_incluso_reais', number_format(($plano->creditos_inclusos), 2, '.', '')) }}" class="{{ $inputCls }} pl-9">
                        </div>
                        <p class="text-sm text-gray-500 mt-1">A oferta atual usa cotas, não saldo mensal. Mantenha zero nos planos novos; valor positivo ainda é concedido nas assinaturas legadas.</p>
                    </div>
                    <div>
                        <label class="{{ $lblInput }}">Faixa comercial (slug)</label>
                        <input type="text" name="faixa_slug" value="{{ old('faixa_slug', $plano->faixa_slug) }}" class="{{ $inputCls }}">
                    </div>
                    <div>
                        <label class="{{ $lblInput }}">Rollover cap (×mensal)</label>
                        <input type="number" step="0.01" min="0" name="rollover_cap_multiplicador" value="{{ old('rollover_cap_multiplicador', $plano->rollover_cap_multiplicador) }}" class="{{ $inputCls }}">
                        <p class="text-sm text-gray-500 mt-1">Quanto do incluso pode acumular. 1 = banca 1 mês.</p>
                    </div>
                    <div class="flex items-end pb-2">
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $plano->is_active) ? 'checked' : '' }} class="h-4 w-4 rounded border-gray-300">
                            Plano ativo (visível/assinável)
                        </label>
                    </div>
                </div>
            </div>

            {{-- 2. Limites --}}
            <div class="bg-white rounded border border-gray-300 border-l-2 overflow-hidden" style="border-left-color: var(--ui-action)">
                <div class="px-4 py-2.5 border-b border-gray-200 bg-gray-50">
                    <h2 class="text-sm font-bold text-gray-900"><span class="text-gray-500">2.</span> Limites</h2>
                    <p class="text-sm text-gray-500">Campos numéricos em branco = <strong>ilimitado</strong>.</p>
                </div>
                <div class="p-4 grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="{{ $lblInput }}">Limite de clientes</label>
                        <input type="number" min="0" name="limite_clientes" value="{{ old('limite_clientes', $plano->limite_clientes) }}" placeholder="Ilimitado" class="{{ $inputCls }}">
                    </div>
                    <div>
                        <label class="{{ $lblInput }}">Limite de CNPJs monitorados</label>
                        <input type="number" min="0" name="limite_cnpjs_monitorados" value="{{ old('limite_cnpjs_monitorados', $plano->limite_cnpjs_monitorados) }}" placeholder="Ilimitado" class="{{ $inputCls }}">
                        <p class="text-sm text-gray-500 mt-1">Baixar isto força reconciliação (usuário escolhe quais manter).</p>
                    </div>
                    <div>
                        <label class="{{ $lblInput }}">Armazenamento incluído (MB)</label>
                        <input type="number" min="1" name="cap_armazenamento_mb" value="{{ old('cap_armazenamento_mb', $armazenamentoAtual) }}" placeholder="Ilimitado" class="{{ $inputCls }}">
                        <p class="text-sm text-gray-500 mt-1">Quota da central Meus Arquivos. 1024 MB = 1 GB.</p>
                    </div>
                    <div>
                        <label class="{{ $lblInput }}">Frequência padrão (dias)</label>
                        <input type="number" min="1" name="frequencia_padrao_dias" value="{{ old('frequencia_padrao_dias', $plano->frequencia_padrao_dias) }}" class="{{ $inputCls }}">
                    </div>
                    <div>
                        <label class="{{ $lblInput }}">Assentos inclusos</label>
                        <input type="number" min="1" name="assentos_inclusos" value="{{ old('assentos_inclusos', $plano->assentos_inclusos) }}" class="{{ $inputCls }}">
                    </div>
                    <div>
                        <label class="{{ $lblInput }}">Preço de referência do assento extra / mês</label>
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-sm text-gray-500">R$</span>
                            <input type="number" step="0.01" min="0" name="preco_assento_extra_reais" value="{{ old('preco_assento_extra_reais', $reais($plano->preco_assento_extra_centavos)) }}" class="{{ $inputCls }} pl-9">
                        </div>
                        <p class="text-sm text-gray-500 mt-1">Referência para contratação assistida; não altera a recorrência sozinho.</p>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="{{ $lblInput }}">Profundidade do auto-monitor</label>
                        <select name="profundidade_auto_monitor" class="{{ $inputCls }}">
                            @foreach($profundidades as $prof)
                                <option value="{{ $prof }}" {{ old('profundidade_auto_monitor', $plano->profundidade_auto_monitor) === $prof ? 'selected' : '' }}>{{ $prof }}</option>
                            @endforeach
                        </select>
                        <p class="text-sm text-gray-500 mt-1">Ranking: cadastral &lt; validação &lt; licitação &lt; compliance &lt; due diligence.</p>
                    </div>
                </div>
            </div>

            {{-- 3. Capabilities --}}
            <div class="bg-white rounded border border-gray-300 border-l-2 overflow-hidden" style="border-left-color: var(--ui-tint-green-text)">
                <div class="px-4 py-2.5 border-b border-gray-200 bg-gray-50">
                    <h2 class="text-sm font-bold text-gray-900"><span class="text-gray-500">3.</span> Capabilities (permissões)</h2>
                    <p class="text-sm text-gray-500">O que este plano libera. Lido pelo EntitlementService em toda a aplicação.</p>
                </div>
                <div class="p-4 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 rounded border border-gray-200 p-3">
                        <div>
                            <label class="{{ $lblInput }}">Consultas ordinárias por mês (inclui certidões)</label>
                            <input type="number" min="0" name="cap_consultas_inclusas_mes" value="{{ old('cap_consultas_inclusas_mes', $caps['consultas_inclusas_mes'] ?? null) }}" placeholder="Sem cota" class="{{ $inputCls }}">
                        </div>
                        <div>
                            <label class="{{ $lblInput }}">Certidões de tribunais por mês</label>
                            <input type="number" min="0" name="cap_certidoes_inclusas_mes" value="{{ old('cap_certidoes_inclusas_mes', $caps['certidoes_inclusas_mes'] ?? null) }}" placeholder="Sem cota" class="{{ $inputCls }}">
                        </div>
                        <div>
                            <label class="{{ $lblInput }}">Protesto e dívida ativa por mês</label>
                            <input type="number" min="0" name="cap_protesto_divida_inclusas_mes" value="{{ old('cap_protesto_divida_inclusas_mes', $caps['protesto_divida_inclusas_mes'] ?? null) }}" placeholder="Sem cota" class="{{ $inputCls }}">
                        </div>
                        <div>
                            <label class="{{ $lblInput }}">Processos de terceiros monitorados</label>
                            <input type="number" min="0" name="cap_processos_monitorados_inclusos" value="{{ old('cap_processos_monitorados_inclusos', $caps['processos_monitorados_inclusos'] ?? null) }}" placeholder="Sem cota" class="{{ $inputCls }}">
                        </div>
                        <div>
                            <label class="{{ $lblInput }}">OABs monitoradas</label>
                            <input type="number" min="0" name="cap_oabs_monitoradas" value="{{ old('cap_oabs_monitoradas', $caps['oabs_monitoradas'] ?? null) }}" placeholder="Sem limite definido" class="{{ $inputCls }}">
                        </div>
                        @foreach(['partes_inclusas' => 'Combinações de partes semanais', 'relatorios_essencial_inclusos_mes' => 'Relatórios Essencial por mês', 'relatorios_completo_inclusos_mes' => 'Relatórios Completo por mês', 'desconto_relatorios_pct' => 'Desconto em relatórios (%)'] as $chave => $rotulo)
                            <div>
                                <label class="{{ $lblInput }}">{{ $rotulo }}</label>
                                <input type="number" min="0" name="cap_{{ $chave }}" value="{{ old('cap_'.$chave, $caps[$chave] ?? 0) }}" class="{{ $inputCls }}" @if($chave === 'desconto_relatorios_pct') max="100" @endif>
                            </div>
                        @endforeach
                        <p class="sm:col-span-2 text-sm text-gray-500">A escada ordinária usa uma única cota de consultas e certidões por ciclo. Partes e OABs são vagas simultâneas. Campos legados separados ficam em0. Em OAB, 0 bloqueia e vazio remove o limite explícito.</p>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="{{ $lblInput }}">BI</label>
                            <select name="cap_bi" class="{{ $inputCls }}">
                                @foreach(['basico' => 'Básico', 'completo' => 'Completo'] as $v => $lbl)
                                    <option value="{{ $v }}" {{ old('cap_bi', $caps['bi'] ?? 'basico') === $v ? 'selected' : '' }}>{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="{{ $lblInput }}">Freq. mínima do monitor (dias)</label>
                            <input type="number" min="1" name="cap_frequencia_minima_dias" value="{{ old('cap_frequencia_minima_dias', $caps['frequencia_minima_dias'] ?? 30) }}" class="{{ $inputCls }}">
                        </div>
                        <div>
                            <label class="{{ $lblInput }}">Retenção de dados (meses)</label>
                            <input type="number" min="1" name="cap_retencao_meses" value="{{ old('cap_retencao_meses', $caps['retencao_meses'] ?? null) }}" placeholder="Ilimitado" class="{{ $inputCls }}">
                        </div>
                        <div>
                            <label class="{{ $lblInput }}">Desconto do tier (%)</label>
                            <input type="number" min="0" max="50" step="0.5" name="cap_desconto_pct" value="{{ old('cap_desconto_pct', $caps['desconto_pct'] ?? 0) }}" class="{{ $inputCls }}">
                            <p class="text-sm text-gray-500 mt-1">
                                Incide em consultas avulsas e mensalidade de monitoramento/vigilância.
                                <strong>Não</strong> incide em matrícula e certidão de inteiro teor (repasse de emolumento).
                            </p>
                        </div>
                        <div>
                            <label class="{{ $lblInput }}">Margem de outros repasses (%)</label>
                            <input type="number" min="0" max="200" step="0.5" name="cap_margem_onr_pct" value="{{ old('cap_margem_onr_pct', $caps['margem_onr_pct'] ?? 25) }}" class="{{ $inputCls }}">
                            <p class="text-sm text-gray-500 mt-1">
                                Percentual das demais fontes de repasse. Pesquisa Prévia, Visualização e Inteiro Teor
                                usam taxas fixas por produto e canal; este campo não altera os três produtos ONR.
                                @php
                                    $taxaOnr = \App\Support\Consultas\PrecoOnr::paraPlano('pesquisa_previa_bens', $plano->codigo);
                                    $taxaVisualizacao = \App\Support\Consultas\PrecoOnr::paraPlano('registradores_matricula', $plano->codigo);
                                    $taxaCertidao = \App\Support\Consultas\PrecoOnr::paraPlano('registradores_certidao', $plano->codigo);
                                @endphp
                                @if ($plano->codigo === 'personalizado')
                                    Acordos personalizados seguem as condições negociadas da conta.
                                @else
                                    Taxas da tela: Pesquisa R$ {{ number_format($taxaOnr['taxa'], 2, ',', '.') }};
                                    Visualização R$ {{ number_format($taxaVisualizacao['taxa'], 2, ',', '.') }};
                                    Inteiro Teor R$ {{ number_format($taxaCertidao['taxa'], 2, ',', '.') }}.
                                    @if ($taxaOnr['cobertura_pct'] > 0)
                                        Cobertura de {{ number_format($taxaOnr['cobertura_pct'], 0) }}% e operacional de
                                        R$ {{ number_format($taxaOnr['operacional'], 2, ',', '.') }} por pedido.
                                    @endif
                                    Emolumento e execução à parte.
                                @endif
                            </p>
                        </div>
                        <div>
                            <label class="{{ $lblInput }}">Preço avulsa InfoSimples (R$)</label>
                            <input type="number" min="0.30" max="10" step="0.05" name="cap_preco_avulsa_infosimples" value="{{ old('cap_preco_avulsa_infosimples', $caps['preco_avulsa_infosimples'] ?? 1.00) }}" class="{{ $inputCls }}">
                            <p class="text-sm text-gray-500 mt-1">
                                Preço FIXO por fonte da vitrine à la carte (<code>CatalogoFontesAvulsas</code>). Eixo
                                PRÓPRIO — SUBSTITUI o desconto acima nesta categoria, não soma. Exclui repasse ONR e
                                <code>vinculos_societarios</code>. Teto de custo medido: R$0,30. Escada atual: Corporativo
                                R$0,40 · Escritório R$0,60 · Equipe R$0,80 · demais R$1,00.
                            </p>
                        </div>
                        <div>
                            <label class="{{ $lblInput }}">Preço varredura processo (R$)</label>
                            <input type="number" min="0.25" max="10" step="0.05" name="cap_preco_varredura_processo" value="{{ old('cap_preco_varredura_processo', $caps['preco_varredura_processo'] ?? 1.00) }}" class="{{ $inputCls }}">
                            <p class="text-sm text-gray-500 mt-1">
                                Preço FIXO por verificação do monitoramento processual (<code>PrecoMonitoramento</code>).
                                Eixo PRÓPRIO — SUBSTITUI o desconto acima nesta cobrança, não soma. Custo real:
                                R$0,20/varredura na maioria das fontes, <strong>R$0,24 no TJRJ</strong> (medido no
                                <code>header.price</code>). MESMA escada da InfoSimples avulsa: Corporativo R$0,40 ·
                                Escritório R$0,60 · Equipe R$0,80 · demais R$1,00.
                                <strong>No Corporativo este número quase não é usado</strong>: o plano é AO CUSTO
                                (<code>advocacia.planos_ao_custo</code>) e paga o repasse da fonte — ele só vale ali
                                para fonte sem custo medido em <code>advocacia.custo_provedor</code>.
                            </p>
                        </div>
                    </div>

                    {{-- Formatos de export + aviso de marca d'água --}}
                    <div class="border border-gray-200 rounded p-3 bg-gray-50">
                        <label class="{{ $lblInput }}">Formatos de exportação</label>
                        <div class="flex flex-wrap gap-4 mt-1">
                            @foreach($exportFormats as $fmt)
                                <label class="inline-flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
                                    <input type="checkbox" name="cap_export[]" value="{{ $fmt }}" data-export-fmt {{ in_array($fmt, old('cap_export', $exportAtual), true) ? 'checked' : '' }} class="h-4 w-4 rounded border-gray-300">
                                    {{ strtoupper($fmt) }}
                                </label>
                            @endforeach
                        </div>
                        <p class="text-sm mt-2" id="hint-marca" style="color: var(--ui-tint-amber-text)">
                            PDF é sempre liberado. <strong>Sem nenhum formato marcado</strong>, o PDF sai com <strong>marca d'água</strong> (plano gratuito). Marque ≥1 formato para PDF limpo.
                        </p>
                    </div>

                    {{-- Flags booleanas --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        @foreach([
                            'cap_pdf_executivo' => ['pdf_executivo', 'PDF executivo', 'Header rico no relatório'],
                            'cap_api_tokens' => ['api_tokens', 'Tokens de API', 'Emitir, usar e gerenciar integrações'],
                            'cap_clearance_lote' => ['clearance_lote', 'Clearance em lote', 'Validar notas em massa'],
                            'cap_clearance_full' => ['clearance_full', 'Clearance completo', 'Tributos item-a-item (cert. A1)'],
                            'cap_score_historico' => ['score_historico', 'Histórico de score', 'Série temporal do risco'],
                            'cap_agenda_ics' => ['agenda_ics', 'Agenda no calendário', 'Publicar prazos via feed .ics'],
                        ] as $field => [$capKey, $label, $hint])
                            <label class="flex items-start gap-2 text-sm text-gray-700 border border-gray-200 rounded px-3 py-2 cursor-pointer hover:bg-gray-50">
                                <input type="hidden" name="{{ $field }}" value="0">
                                <input type="checkbox" name="{{ $field }}" value="1" {{ old($field, $capBool($capKey)) ? 'checked' : '' }} class="h-4 w-4 rounded border-gray-300 mt-0.5">
                                <span>
                                    <span class="block font-medium">{{ $label }}</span>
                                    <span class="block text-sm text-gray-500">{{ $hint }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- 4. Mercado Pago --}}
            <div class="bg-white rounded border border-gray-300 border-l-2 overflow-hidden" style="border-left-color: var(--ui-text-muted)">
                <div class="px-4 py-2.5 border-b border-gray-200 bg-gray-50">
                    <h2 class="text-sm font-bold text-gray-900"><span class="text-gray-500">4.</span> Mercado Pago</h2>
                    <p class="text-sm text-gray-500">IDs do <code>preapproval_plan</code> por ciclo.</p>
                </div>
                <div class="p-4">
                    <div class="bg-white border border-gray-200 border-l-4 rounded p-2.5 mb-3 text-sm text-gray-600" style="border-left-color: var(--ui-tint-amber-text)">
                        Trocar o preço acima <strong>não</strong> altera o valor cobrado — a cobrança segue o <code>preapproval_plan</code> do MP. Atualize o plano no painel do Mercado Pago e cole o novo ID aqui.
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="{{ $lblInput }}">preapproval_plan_id (mensal)</label>
                            <input type="text" name="mp_preapproval_plan_id_mensal" value="{{ old('mp_preapproval_plan_id_mensal', $plano->mp_preapproval_plan_id_mensal) }}" class="{{ $inputCls }}">
                        </div>
                        <div>
                            <label class="{{ $lblInput }}">preapproval_plan_id (anual)</label>
                            <input type="text" name="mp_preapproval_plan_id_anual" value="{{ old('mp_preapproval_plan_id_anual', $plano->mp_preapproval_plan_id_anual) }}" class="{{ $inputCls }}">
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    {{-- Barra de ação fixa: salvar sempre alcançável num form longo --}}
    <div class="admin-fixed-actions fixed bottom-0 left-0 right-0 bg-white border-t border-gray-300 z-30">
        <div class="admin-page max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-3 flex items-center justify-between gap-2">
            <a href="{{ route('app.admin.planos.index') }}" data-link class="hidden sm:inline-flex text-sm text-gray-500 hover:text-gray-800">← Voltar sem salvar</a>
            <div class="grid grid-cols-2 sm:flex sm:items-center gap-2 w-full sm:w-auto">
                <a href="{{ route('app.admin.planos.index') }}" data-link class="admin-action inline-flex items-center justify-center px-3 sm:px-4 py-2.5 rounded text-sm font-semibold text-white" style="background-color: #6b7280">Cancelar</a>
                <button type="submit" form="form-plano" class="w-full px-3 sm:px-5 py-2.5 rounded text-sm font-semibold text-white hover:opacity-90" style="background-color: #0b1f3a">Salvar plano</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    // Aviso de marca d'água reage aos formatos marcados (espelha a regra do backend).
    var boxes = Array.prototype.slice.call(document.querySelectorAll('[data-export-fmt]'));
    var hint = document.getElementById('hint-marca');
    function atualizar() {
        var algum = boxes.some(function (b) { return b.checked; });
        if (!hint) return;
        if (algum) {
            hint.style.color = 'var(--ui-tint-green-text)';
            hint.innerHTML = 'PDF <strong>limpo</strong> (sem marca d\'água) — este plano tem export pago.';
        } else {
            hint.style.color = 'var(--ui-tint-amber-text)';
            hint.innerHTML = 'PDF é sempre liberado. <strong>Sem nenhum formato marcado</strong>, o PDF sai com <strong>marca d\'água</strong> (plano gratuito). Marque ≥1 formato para PDF limpo.';
        }
    }
    boxes.forEach(function (b) { b.addEventListener('change', atualizar); });
    atualizar();
})();
</script>
