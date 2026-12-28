{{--
    Gaveta larga do plano (`?plano={id}`): os mesmos campos de /app/admin/planos/{id}/editar,
    postando em app.admin.planos.update. O controller valida, grava a trilha e volta para Ofertas
    quando recebe `_gaveta=editar-plano`. Recebe $plano.
--}}
@php
    $g = 'editar-plano';
    $caps = $plano->capabilities ?? [];
    $reais = fn ($centavos) => number_format(((int) $centavos) / 100, 2, '.', '');
    $exportAtual = is_array($caps['export'] ?? null) ? $caps['export'] : [];
    $exportMarcado = (array) $velho($g, 'cap_export', $exportAtual);
    $armazenamentoAtual = array_key_exists('armazenamento_mb', $caps)
        ? $caps['armazenamento_mb']
        : config("arquivos.quota_por_plano_mb.{$plano->codigo}", config('arquivos.quota_padrao_mb', 250));
    $marcado = fn (string $campo, bool $padrao) => (bool) $velho($g, $campo, $padrao);
    $profundidades = \App\Http\Controllers\Dashboard\AdminPlanosController::PROFUNDIDADES;
    $formatos = \App\Http\Controllers\Dashboard\AdminPlanosController::EXPORT_FORMATS;
@endphp
@component('admin.partials.gaveta', ['id' => $g, 'parametros' => ['plano'], 'titulo' => $plano->nome, 'icone' => 'estrela', 'larga' => true])
    @include('admin.ofertas.erros', ['gaveta' => $g])
    <p class="adm-aviso at">Preço novo vale para as assinaturas novas. Assinatura já aberta no Asaas segue cobrando o valor com que foi criada.</p>
    @if ($plano->codigo === \App\Models\SubscriptionPlan::CODIGO_PERSONALIZADO)
        <p class="adm-nota">Plano privado com condições individuais: mensalidade, prazo, benefícios e cobrança por fonte ficam no acordo da conta, na ficha do cliente.</p>
    @endif
    <form class="adm-form" id="form-plano" method="POST" action="{{ route('app.admin.planos.update', $plano->id) }}">
        @csrf
        <input type="hidden" name="_gaveta" value="{{ $g }}">

        <fieldset>
            <legend>Comercial</legend>
            <div class="adm-dois">
                <label>Nome
                    <input type="text" name="nome" value="{{ $velho($g, 'nome', $plano->nome) }}">
                </label>
                <label>Ordem de Exibição
                    <input type="number" name="ordem" value="{{ $velho($g, 'ordem', $plano->ordem) }}">
                </label>
            </div>
            <div class="adm-dois">
                <label>Preço Mensal, em R$
                    <input type="number" step="0.01" min="0" name="preco_mensal_reais" value="{{ $velho($g, 'preco_mensal_reais', $reais($plano->preco_mensal_centavos)) }}">
                </label>
                <label>Preço Anual, em R$
                    <input type="number" step="0.01" min="0" name="preco_anual_reais" value="{{ $velho($g, 'preco_anual_reais', $reais($plano->preco_anual_centavos)) }}">
                </label>
            </div>
            <label>Saldo Mensal Legado, em R$
                <input type="number" step="0.01" min="0" name="saldo_incluso_reais" value="{{ $velho($g, 'saldo_incluso_reais', number_format((float) $plano->creditos_inclusos, 2, '.', '')) }}">
                <span class="adm-ajuda">A oferta atual usa cotas, não saldo mensal. Mantenha zero nos planos novos; valor positivo ainda é concedido nas assinaturas legadas.</span>
            </label>
            <div class="adm-dois">
                <label>Faixa Comercial (Slug)
                    <input type="text" name="faixa_slug" value="{{ $velho($g, 'faixa_slug', $plano->faixa_slug) }}">
                </label>
                <label>Acúmulo Máximo, em Meses
                    <input type="number" step="0.01" min="0" name="rollover_cap_multiplicador" value="{{ $velho($g, 'rollover_cap_multiplicador', $plano->rollover_cap_multiplicador) }}">
                    <span class="adm-ajuda">Quanto do incluso pode acumular. 1 guarda um mês.</span>
                </label>
            </div>
            <input type="hidden" name="is_active" value="0">
            <label class="adm-caixa">
                <input type="checkbox" name="is_active" value="1" @checked($marcado('is_active', (bool) $plano->is_active))>
                <span>Plano Ativo<span class="adm-ajuda">Visível e assinável na vitrine.</span></span>
            </label>
        </fieldset>

        <fieldset>
            <legend>Limites</legend>
            <p class="adm-nota">Campo numérico vazio quer dizer ilimitado.</p>
            <div class="adm-dois">
                <label>Limite de Clientes
                    <input type="number" min="0" name="limite_clientes" value="{{ $velho($g, 'limite_clientes', $plano->limite_clientes) }}" placeholder="Ilimitado">
                </label>
                <label>Limite de CNPJs Monitorados
                    <input type="number" min="0" name="limite_cnpjs_monitorados" value="{{ $velho($g, 'limite_cnpjs_monitorados', $plano->limite_cnpjs_monitorados) }}" placeholder="Ilimitado">
                    <span class="adm-ajuda">Baixar este número obriga o usuário a escolher quais manter.</span>
                </label>
            </div>
            <div class="adm-dois">
                <label>Armazenamento Incluído, em MB
                    <input type="number" min="1" name="cap_armazenamento_mb" value="{{ $velho($g, 'cap_armazenamento_mb', $armazenamentoAtual) }}" placeholder="Ilimitado">
                    <span class="adm-ajuda">Cota da central Meus Arquivos. 1024 MB são 1 GB.</span>
                </label>
                <label>Frequência Padrão, em Dias
                    <input type="number" min="1" name="frequencia_padrao_dias" value="{{ $velho($g, 'frequencia_padrao_dias', $plano->frequencia_padrao_dias) }}">
                </label>
            </div>
            <div class="adm-dois">
                <label>Acessos Inclusos
                    <input type="number" min="1" name="assentos_inclusos" value="{{ $velho($g, 'assentos_inclusos', $plano->assentos_inclusos) }}">
                </label>
                <label>Acesso Extra por Mês, em R$
                    <input type="number" step="0.01" min="0" name="preco_assento_extra_reais" value="{{ $velho($g, 'preco_assento_extra_reais', $reais($plano->preco_assento_extra_centavos)) }}">
                    <span class="adm-ajuda">Referência para contratação assistida; não altera a cobrança sozinho.</span>
                </label>
            </div>
            <label>Profundidade do Monitoramento Automático
                <select name="profundidade_auto_monitor">
                    @foreach ($profundidades as $profundidade)
                        <option value="{{ $profundidade }}" @selected($velho($g, 'profundidade_auto_monitor', $plano->profundidade_auto_monitor) === $profundidade)>{{ $profundidade }}</option>
                    @endforeach
                </select>
                <span class="adm-ajuda">Da menor para a maior: cadastral, validação, licitação, compliance, due diligence.</span>
            </label>
        </fieldset>

        <fieldset>
            <legend>Cotas</legend>
            <div class="adm-dois">
                <label>Consultas por Mês, com Certidões
                    <input type="number" min="0" name="cap_consultas_inclusas_mes" value="{{ $velho($g, 'cap_consultas_inclusas_mes', $caps['consultas_inclusas_mes'] ?? null) }}" placeholder="Sem cota">
                </label>
                <label>Certidões de Tribunais por Mês
                    <input type="number" min="0" name="cap_certidoes_inclusas_mes" value="{{ $velho($g, 'cap_certidoes_inclusas_mes', $caps['certidoes_inclusas_mes'] ?? null) }}" placeholder="Sem cota">
                </label>
            </div>
            <div class="adm-dois">
                <label>CADIN Nacional por Mês
                    <input type="number" min="0" name="cap_protesto_divida_inclusas_mes" value="{{ $velho($g, 'cap_protesto_divida_inclusas_mes', $caps['protesto_divida_inclusas_mes'] ?? null) }}" placeholder="Sem cota">
                </label>
                <label>Processos de Terceiros Monitorados
                    <input type="number" min="0" name="cap_processos_monitorados_inclusos" value="{{ $velho($g, 'cap_processos_monitorados_inclusos', $caps['processos_monitorados_inclusos'] ?? null) }}" placeholder="Sem cota">
                </label>
            </div>
            <div class="adm-dois">
                <label>OABs Monitoradas
                    <input type="number" min="0" name="cap_oabs_monitoradas" value="{{ $velho($g, 'cap_oabs_monitoradas', $caps['oabs_monitoradas'] ?? null) }}" placeholder="Sem limite definido">
                </label>
                @foreach (['partes_inclusas' => 'Combinações de Partes Semanais', 'relatorios_essencial_inclusos_mes' => 'Relatórios Essencial por Mês', 'relatorios_completo_inclusos_mes' => 'Relatórios Completo por Mês', 'desconto_relatorios_pct' => 'Desconto em Relatórios, em %'] as $chave => $rotulo)
                    <label>{{ $rotulo }}
                        <input type="number" min="0" name="cap_{{ $chave }}" value="{{ $velho($g, 'cap_'.$chave, $caps[$chave] ?? 0) }}" @if ($chave === 'desconto_relatorios_pct') max="100" @endif>
                    </label>
                @endforeach
            </div>
            <p class="adm-nota">A escada usa uma cota só de consultas e certidões por ciclo. Partes e OABs são vagas simultâneas. Em OAB, 0 bloqueia e vazio tira o limite.</p>
        </fieldset>

        <fieldset>
            <legend>Preços e Permissões</legend>
            <div class="adm-dois">
                <label>Frequência Mínima do Monitoramento, em Dias
                    <input type="number" min="1" name="cap_frequencia_minima_dias" value="{{ $velho($g, 'cap_frequencia_minima_dias', $caps['frequencia_minima_dias'] ?? 30) }}">
                </label>
                <label>Retenção de Dados, em Meses
                    <input type="number" min="1" name="cap_retencao_meses" value="{{ $velho($g, 'cap_retencao_meses', $caps['retencao_meses'] ?? null) }}" placeholder="Ilimitado">
                </label>
            </div>
            <label>Desconto do Plano, em %
                <input type="number" min="0" max="50" step="0.5" name="cap_desconto_pct" value="{{ $velho($g, 'cap_desconto_pct', $caps['desconto_pct'] ?? 0) }}">
                <span class="adm-ajuda">Vale nas consultas avulsas e na mensalidade de monitoramento e vigilância. Não vale em matrícula nem em certidão de inteiro teor, que repassam emolumento.</span>
            </label>
            <label>Margem dos Outros Repasses, em %
                <input type="number" min="0" max="200" step="0.5" name="cap_margem_onr_pct" value="{{ $velho($g, 'cap_margem_onr_pct', $caps['margem_onr_pct'] ?? 25) }}">
                <span class="adm-ajuda">
                    Percentual das demais fontes de repasse. Pesquisa prévia, visualização e inteiro teor usam taxas fixas por produto e canal; este campo não muda os três produtos do registro de imóveis.
                    @php
                        $taxaPesquisa = \App\Support\Consultas\PrecoOnr::paraPlano('pesquisa_previa_bens', $plano->codigo);
                        $taxaVisualizacao = \App\Support\Consultas\PrecoOnr::paraPlano('registradores_matricula', $plano->codigo);
                        $taxaCertidao = \App\Support\Consultas\PrecoOnr::paraPlano('registradores_certidao', $plano->codigo);
                    @endphp
                    @if ($plano->codigo === \App\Models\SubscriptionPlan::CODIGO_PERSONALIZADO)
                        Acordos personalizados seguem as condições negociadas da conta.
                    @else
                        Taxas da tela: pesquisa {{ \App\Support\Dinheiro::brl($taxaPesquisa['taxa']) }}, visualização {{ \App\Support\Dinheiro::brl($taxaVisualizacao['taxa']) }} e inteiro teor {{ \App\Support\Dinheiro::brl($taxaCertidao['taxa']) }}.
                        @if ($taxaPesquisa['cobertura_pct'] > 0)
                            Cobertura de {{ number_format($taxaPesquisa['cobertura_pct'], 0) }}% e operacional de {{ \App\Support\Dinheiro::brl($taxaPesquisa['operacional']) }} por pedido.
                        @endif
                        Emolumento e execução à parte.
                    @endif
                </span>
            </label>
            <div class="adm-dois">
                <label>Preço da Consulta Avulsa InfoSimples, em R$
                    <input type="number" min="0.30" max="10" step="0.05" name="cap_preco_avulsa_infosimples" value="{{ $velho($g, 'cap_preco_avulsa_infosimples', $caps['preco_avulsa_infosimples'] ?? 1.00) }}">
                    <span class="adm-ajuda">Preço fixo por fonte da vitrine avulsa. Substitui o desconto acima nesta categoria, sem somar. Fora o repasse de cartório e os vínculos societários. Custo medido até R$ 0,30.</span>
                </label>
                <label>Preço da Varredura de Processo, em R$
                    <input type="number" min="0.25" max="10" step="0.05" name="cap_preco_varredura_processo" value="{{ $velho($g, 'cap_preco_varredura_processo', $caps['preco_varredura_processo'] ?? 1.00) }}">
                    <span class="adm-ajuda">Preço fixo por verificação do monitoramento processual. Substitui o desconto acima nesta cobrança, sem somar. Custo real de R$ 0,20 na maioria das fontes e R$ 0,24 no TJRJ.</span>
                </label>
            </div>
            <div>
                <span class="adm-subtitulo">Formatos de exportação</span>
                <div class="adm-acoes">
                    @foreach ($formatos as $formato)
                        <label class="adm-caixa">
                            <input type="checkbox" name="cap_export[]" value="{{ $formato }}" @checked(in_array($formato, $exportMarcado, true))>
                            <span>{{ strtoupper($formato) }}</span>
                        </label>
                    @endforeach
                </div>
                <span class="adm-ajuda">O PDF é sempre liberado. Sem nenhum formato marcado, ele sai com marca d'água, como no Gratuito. Hoje este plano gera {{ $exportAtual === [] ? "PDF com marca d'água" : 'PDF Limpo' }}.</span>
            </div>
            @foreach ([
                'cap_pdf_executivo' => ['pdf_executivo', 'PDF Executivo', 'Cabeçalho completo no relatório'],
                'cap_api_tokens' => ['api_tokens', 'Tokens de API', 'Emitir, usar e gerenciar integrações'],
                'cap_score_historico' => ['score_historico', 'Histórico de Score', 'Série do risco ao longo do tempo'],
                'cap_agenda_ics' => ['agenda_ics', 'Agenda no Calendário', 'Publicar prazos por feed .ics'],
            ] as $campo => [$capacidade, $rotulo, $ajuda])
                <input type="hidden" name="{{ $campo }}" value="0">
                <label class="adm-caixa">
                    <input type="checkbox" name="{{ $campo }}" value="1" @checked($marcado($campo, (bool) ($caps[$capacidade] ?? false)))>
                    <span>{{ $rotulo }}<span class="adm-ajuda">{{ $ajuda }}</span></span>
                </label>
            @endforeach
        </fieldset>
    </form>
    @slot('rodape')
        <button type="button" class="odBotao" data-fechar>Cancelar</button>
        <button type="submit" class="odBotao principal" form="form-plano">Salvar Plano</button>
    @endslot
@endcomponent
