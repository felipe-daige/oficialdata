<link rel="stylesheet" href="/css/regimes-tributarios.css?v={{ filemtime(public_path('css/regimes-tributarios.css')) }}">
<div id="regimes-tributarios" data-etapa-atual="1">
    <header class="rt-header">
        <div>
            <h1>Simulador de regimes tributários</h1>
            <p>Conte sobre a empresa e compare a carga anual de cada regime.</p>
        </div>
        <a href="/app/calculos" data-link class="rt-header-back">Voltar aos cálculos</a>
    </header>

    <nav class="rt-steps" aria-label="Etapas da simulação">
        @foreach([1 => 'Empresa', 2 => 'Valores', 3 => 'Condições', 4 => 'Resultado'] as $numero => $rotulo)
            <button type="button" data-passo="{{ $numero }}" aria-label="Etapa {{ $numero }}: {{ $rotulo }}"
                    @if($numero === 1) aria-current="step" @else disabled @endif>
                <span class="rt-step-number">{{ $numero }}</span>
                <span class="rt-step-label">{{ $rotulo }}</span>
                <span class="rt-step-note" data-resumo-passo="{{ $numero }}">{{ $numero === 1 ? 'Atividade da empresa' : ($numero === 2 ? 'Receita, lucro e custos' : ($numero === 3 ? 'Enquadramento e premissas' : 'Compare os regimes')) }}</span>
            </button>
        @endforeach
    </nav>

    <div class="rt-heading" tabindex="-1" data-etapa-titulo>
        <p class="rt-eyebrow" data-etapa-contador aria-live="polite">Etapa 1 de 4</p>
        <h2 data-etapa-heading>Qual é a atividade da empresa?</h2>
        <p class="rt-muted" data-etapa-descricao>Escolha o perfil que melhor representa a operação. O resultado compara todos os anos de 2026 a 2033.</p>
    </div>

    <form id="f" autocomplete="off" novalidate>
        <section class="rt-card rt-panel" data-etapa="1" aria-label="Empresa">
            <fieldset>
                <legend class="rt-label">Atividade principal</legend>
                <input type="hidden" id="ativ" value="">
                <div id="rt-atividades" class="rt-activity-grid"></div>
                <p id="rt-atividade-erro" class="rt-field-error" hidden>Escolha uma atividade para continuar.</p>
            </fieldset>
            <p class="rt-hospital-note rt-muted" data-hospital-nota hidden>Este perfil agrupa atividades diferentes no modelo. O enquadramento e o tributo local precisam ser conferidos com o contador.</p>
        </section>

        <section class="rt-panel" data-etapa="2" aria-label="Valores anuais" hidden>
            <div class="rt-values-layout">
                <div class="rt-card">
                    <div class="rt-revenue">
                        <label for="fat" class="rt-label">Faturamento anual</label>
                        <p class="rt-muted" id="fat-ajuda">Receita bruta de 12 meses, sem CBS e IBS.</p>
                        <div class="money rt-money-main"><span>R$</span><input id="fat" type="text" inputmode="decimal" placeholder="0,00" aria-describedby="fat-ajuda fat-erro"></div>
                        <p id="fat-erro" class="rt-field-error" hidden></p>
                    </div>
                    <div class="rt-value-grid">
                        <div>
                            <label for="luc" class="rt-label">Lucro anual</label>
                            <div class="money"><span>R$</span><input id="luc" type="text" inputmode="decimal" placeholder="0,00" aria-describedby="luc-ajuda luc-erro"></div>
                            <p class="rt-muted" id="luc-ajuda">Após custos, despesas e outros tributos; antes de IRPJ e CSLL. Use valor negativo para prejuízo.</p>
                            <p id="luc-erro" class="rt-field-error" hidden></p>
                        </div>
                        <div>
                            <label for="folha" class="rt-label">Salários e pró-labore</label>
                            <div class="money"><span>R$</span><input id="folha" type="text" inputmode="decimal" placeholder="0,00" aria-describedby="folha-ajuda folha-erro"></div>
                            <p class="rt-muted" id="folha-ajuda">Total anual de salários e remuneração dos sócios.</p>
                            <p id="folha-erro" class="rt-field-error" hidden></p>
                        </div>
                        <div class="rt-value-wide">
                            <label for="comp" class="rt-label">Compras com crédito tributário</label>
                            <div class="money"><span>R$</span><input id="comp" type="text" inputmode="decimal" placeholder="0,00" aria-describedby="comp-ajuda comp-erro"></div>
                            <p class="rt-muted" id="comp-ajuda">Mercadorias, insumos e serviços com direito a crédito. Informe zero se não houver.</p>
                            <p id="comp-erro" class="rt-field-error" hidden></p>
                        </div>
                    </div>
                </div>
                <aside class="rt-card rt-live-summary" aria-label="Resumo dos valores">
                    <h3>Seu cenário</h3>
                    <p class="rt-muted" data-resumo-empresa></p>
                    <dl>
                        <div><dt>Margem de lucro</dt><dd data-margem>—</dd></div>
                        <div><dt>Salários sobre faturamento</dt><dd data-fator-r>—</dd></div>
                        <div><dt>Compras sobre faturamento</dt><dd data-compras>—</dd></div>
                    </dl>
                    <p class="rt-summary-note" data-nota-fator>Os percentuais acompanham os valores informados.</p>
                </aside>
            </div>
        </section>

        <section class="rt-card rt-panel" data-etapa="3" aria-label="Condições e premissas" hidden>
            <p class="rt-soft-note">Marque apenas o que se aplica. Se nenhuma situação ocorrer, pode continuar.</p>
            <fieldset class="rt-conditions-group">
                <legend>Condições que podem impedir o Simples</legend>
                <div class="rt-check-grid">
                    @foreach([
                        'fSocioPJ' => ['Sócio pessoa jurídica ou S.A.', 'A empresa tem sócio pessoa jurídica ou é sociedade anônima.'],
                        'fExt' => ['Sócio no exterior', 'Há sócio domiciliado fora do Brasil.'],
                        'fGrupo' => ['Faturamento do grupo acima do limite', 'Um sócio tem outra empresa e a receita global passa de R$ 4,8 milhões.'],
                        'fDeb' => ['Débitos sem suspensão', 'Há débito com Receita, INSS, estado ou município sem exigibilidade suspensa.'],
                        'fVed' => ['Atividade vedada ao Simples', 'Ex.: incorporação, loteamento ou cessão de mão de obra fora das exceções.'],
                    ] as $id => [$titulo, $nota])
                        <label class="rt-option rt-check">
                            <input type="checkbox" id="{{ $id }}">
                            <span><strong>{{ $titulo }}</strong><span class="rt-option-note">{{ $nota }}</span></span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <fieldset class="rt-conditions-group">
                <legend>Condições que exigem lucro real</legend>
                <div class="rt-check-grid">
                    @foreach([
                        'fFin' => ['Atividade financeira', 'Banco, financeira, seguradora, factoring ou securitizadora.'],
                        'fLExt' => ['Rendimentos do exterior', 'Recebe lucros, rendimentos ou ganhos de capital do exterior.'],
                        'fBen' => ['Benefício de IRPJ', 'Usa isenção ou redução do IRPJ, como SUDAM ou SUDENE.'],
                    ] as $id => [$titulo, $nota])
                        <label class="rt-option rt-check">
                            <input type="checkbox" id="{{ $id }}">
                            <span><strong>{{ $titulo }}</strong><span class="rt-option-note">{{ $nota }}</span></span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <p class="rt-soft-note rt-finance-note" data-financeiro-nota hidden>O modelo sinaliza a obrigatoriedade do lucro real, mas atividades financeiras exigem uma apuração específica e não terão valores estimados.</p>
            <details class="rt-premises" data-premissas>
                <summary>Ajustar alíquotas e encargos <span>Opcional</span></summary>
                <p class="rt-muted">Os valores abaixo são premissas da simulação e podem ser ajustados.</p>
                <div class="rt-premise-grid">
                    <div>
                        <label for="aloc" class="rt-label" id="alocLabel">Alíquota de ISS</label>
                        <div class="money"><span>%</span><input id="aloc" type="text" inputmode="decimal" value="5" aria-describedby="aloc-erro"></div>
                        <p id="aloc-erro" class="rt-field-error" hidden></p>
                    </div>
                    @foreach([
                        'cbs' => ['CBS de referência', '8,8'],
                        'ibs' => ['IBS de referência', '17,7'],
                        'enc' => ['Encargos patronais', '27,8'],
                        'cpp4' => ['CPP no Anexo IV', '22'],
                    ] as $id => [$rotulo, $valor])
                        <div>
                            <label for="{{ $id }}" class="rt-label">{{ $rotulo }}</label>
                            <div class="money"><span>%</span><input id="{{ $id }}" type="text" inputmode="decimal" value="{{ $valor }}" aria-describedby="{{ $id }}-erro"></div>
                            <p id="{{ $id }}-erro" class="rt-field-error" hidden></p>
                        </div>
                    @endforeach
                </div>
            </details>
            <p class="rt-method-note">Simulação anual com receita uniforme. As referências de CBS/IBS e a carga do Simples híbrido são estimativas.</p>
        </section>

        <section class="rt-panel rt-results" data-etapa="4" aria-label="Comparação dos regimes" hidden>
            <section class="rt-card rt-annual" aria-labelledby="rt-annual-title">
                <h3 id="rt-annual-title">Quanto pagaria em cada ano?</h3>
                <p class="rt-muted">Total anual estimado de tributos e encargos em cada regime, de 2026 a 2033.</p>
                <p class="rt-muted">Mantemos o faturamento, lucro, folha, compras e condições informados iguais em todos os anos, sem crescimento ou inflação. Mudam apenas as regras de cada ano previstas no simulador. CBS/IBS e Simples híbrido usam aproximações.</p>
                <div id="annual"></div>
                <p class="rt-muted">“Menor estimativa” compara apenas regimes sem impedimento informado. Os valores não são guias de pagamento.</p>
            </section>
            <div class="rt-year-row">
                <div>
                    <label for="ano" class="rt-label">Ver composição de</label>
                    <select id="ano">
                        @foreach(range(2026, 2033) as $ano)
                            <option value="{{ $ano }}" @selected($ano === min(2033, max(2026, (int) now()->format('Y'))))>{{ $ano }}</option>
                        @endforeach
                    </select>
                </div>
                <p class="rt-year-note" data-ano-nota>Esta escolha altera apenas o detalhamento; a projeção acima mostra todos os anos.</p>
            </div>
            <div id="verdict" class="rt-verdict" aria-live="polite"></div>
            <div class="rt-results-heading">
                <div><h3>Detalhamento do ano escolhido</h3><p id="sub" class="rt-muted"></p></div>
                <button type="button" data-editar="2" class="rt-button rt-button-secondary">Editar valores</button>
            </div>
            <div id="list" class="rt-regime-grid"></div>
            <details class="rt-card rt-scenario">
                <summary>Parâmetros desta simulação</summary>
                <div data-parametros></div>
                <div class="rt-edit-links">
                    <button type="button" data-editar="1">Editar empresa</button>
                    <button type="button" data-editar="3">Editar condições e alíquotas</button>
                </div>
            </details>
            <p class="rt-method-note">Estimativa para comparar cenários. O enquadramento e os créditos dependem da atividade e precisam ser conferidos pelo contador. Esta simulação não é salva na conta.</p>
            <details class="rules rt-card"><summary>Como chegamos aos valores</summary>
  <h2>Quando cada regime pode ser escolhido</h2>

  <h3>Simples Nacional (LC 123/2006)</h3>
  <p>Podem optar microempresas e empresas de pequeno porte com receita bruta de até R$ 4,8 milhões no ano anterior (proporcional aos meses de atividade no ano de início). Acima de R$ 3,6 milhões a empresa continua no Simples para os tributos federais, mas ICMS e ISS passam a ser pagos fora do DAS, pelas regras normais. Se a receita do ano ultrapassar o limite em mais de 20% (R$ 5,76 milhões), a exclusão é imediata; se ultrapassar em até 20%, vale a partir do ano seguinte.</p>
  <p>Mesmo dentro do limite, a opção é vedada (art. 3º, §4º, e art. 17) para quem tem sócio pessoa jurídica, é sociedade anônima ou cooperativa (salvo de consumo), tem sócio domiciliado no exterior, tem sócio que participa de outra empresa com faturamento global acima de R$ 4,8 milhões, exerce atividade financeira ou de factoring, tem débitos sem exigibilidade suspensa, ou exerce atividades específicas vedadas. O MEI é um caso particular, com teto de R$ 81 mil por ano.</p>
  <p>A opção, para empresas já constituídas, era feita em janeiro; para 2027 ela foi antecipada para setembro de 2026, já sob as regras da reforma.</p>

  <h3>Lucro presumido (Lei 9.718/1998, art. 13)</h3>
  <p>Pode optar quem teve receita bruta de até R$ 78 milhões no ano anterior (ou R$ 6,5 milhões multiplicados pelos meses de atividade) e não está obrigado ao lucro real. A opção se manifesta com o pagamento da primeira quota do IRPJ do ano e vale para o ano inteiro. Desde 2026, a LC 224/2025 aumenta em 10% os percentuais de presunção sobre a parcela da receita que exceder R$ 5 milhões no ano (32% vira 35,2%; 8% vira 8,8%). A simulação não considera decisões judiciais individuais.</p>

  <h3>Lucro real (Lei 9.718/1998, art. 14)</h3>
  <p>Qualquer empresa pode optar. É obrigatório para quem teve receita acima de R$ 78 milhões no ano anterior, bancos e demais instituições financeiras, seguradoras e entidades de previdência, factoring, securitizadoras, quem tem lucros, rendimentos ou ganhos de capital do exterior, e quem usufrui de benefício fiscal de isenção ou redução do imposto de renda.</p>

  <h2>O que a reforma muda, ano a ano</h2>
  <div class="tl"><table>
    <tr><th>Ano</th><th>Tributos federais</th><th>Tributos estaduais e municipais</th></tr>
    <tr><td>2026</td><td>Ano-teste: CBS 0,9% e IBS 0,1% destacados, compensáveis com PIS/Cofins; sem aumento de carga. Simples fora do teste.</td><td>ICMS e ISS integrais</td></tr>
    <tr><td>2027–2028</td><td>PIS e Cofins extintos; CBS cobrada (referência menos 0,1 ponto). IPI zerado, exceto Zona Franca. Simples pode recolher CBS/IBS dentro ou fora do DAS.</td><td>IBS de 0,1%; ICMS e ISS integrais</td></tr>
    <tr><td>2029–2032</td><td>CBS integral</td><td>ICMS e ISS a 90%, 80%, 70% e 60%; IBS sobe na proporção inversa</td></tr>
    <tr><td>2033</td><td>CBS integral</td><td>ICMS e ISS extintos; IBS integral</td></tr>
  </table></div>
  <p>A CBS e o IBS não são cumulativos: cada etapa abate o imposto pago nas compras. Por isso a calculadora usa o campo de compras para calcular créditos. No Simples, quem recolhe CBS/IBS dentro do DAS paga pouco, mas transfere crédito pequeno a clientes empresas; quem opta pelo regime “híbrido” paga a alíquota cheia por fora, com créditos, e transfere crédito integral. A opção híbrida é semestral.</p>

  <p class="disc">Estimativa para estudo e simulação, não para decisão sem contador. Simplificações: lucro real sem adições e exclusões do LALUR nem compensação de prejuízos; PIS/Cofins sem exclusão do ISS da base (o ICMS é excluído, conforme o Tema 69 do STF); IPI e substituição tributária não modelados; FGTS ignorado por ser igual em todos os regimes; no Simples após 2027, carga do DAS mantida e parcelas de PIS/Cofins e ICMS/ISS da partilha usadas para estimar o regime híbrido; alíquotas de referência da CBS e do IBS ainda não definidas. Também não entram a tributação de dividendos acima de R$ 50 mil por mês por sócio (Lei 15.270/2025) ; o acréscimo da LC 224/2025 na CSLL de 2026 considera abril a dezembro, assumindo receita uniforme entre trimestres.</p>
</details>
        </section>
    </form>

    <div class="rt-nav" data-navegacao>
        <span class="rt-nav-note" data-nav-nota>Escolha uma atividade para continuar.</span>
        <div class="rt-nav-actions">
            <button type="button" data-acao="voltar" class="rt-button rt-button-secondary" disabled>Voltar</button>
            <button type="button" data-acao="continuar" class="rt-button rt-button-primary" disabled>Continuar <span aria-hidden="true">→</span></button>
        </div>
    </div>
    <noscript><p class="rt-card">Ative o JavaScript para preencher as etapas e executar a simulação.</p></noscript>
</div>
<script src="/js/regimes-tributarios.js?v={{ filemtime(public_path('js/regimes-tributarios.js')) }}"></script>
