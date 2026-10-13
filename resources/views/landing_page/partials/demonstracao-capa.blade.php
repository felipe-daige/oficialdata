{{-- Ilustrações em HTML/CSS, com dados fictícios. Nenhuma captura privada ou função interativa. --}}
<div class="od-preview od-preview--{{ $tipo }}" aria-label="Ilustração de {{ $demo['nome'] }}">
    <div class="od-preview__window">
        <div class="od-preview__bar"><span class="od-preview__dots" aria-hidden="true">● ● ●</span><span>OficialData</span><span>{{ $demo['nome'] }}</span></div>
        <div class="od-preview__body">
            @switch($tipo)
                @case('consultas')
                    <div class="od-case" aria-label="Exemplo fictício: consulta de empresa e investigação de vínculos">
                        <div class="od-case__heading">
                            <div><span class="od-preview__eyebrow">EXEMPLO FICTÍCIO · INVESTIGAÇÃO</span><h4>Horizonte Participações</h4><p>Comece pela empresa. Entenda as relações. Guarde a origem.</p></div>
                            <span class="od-case__heading-tag">Visão do caso</span>
                        </div>
                        <div class="od-case__workspace">
                            <div class="od-case__sources">
                                <div class="od-case__section-head"><span>FONTES CONSULTADAS</span><strong>O que foi consultado</strong></div>
                                <div class="od-case__source"><span class="od-case__source-icon" aria-hidden="true">▤</span><div><strong>Cadastro da empresa</strong><small>Situação e dados cadastrais</small></div><span class="od-case__source-check" aria-hidden="true">✓</span></div>
                                <div class="od-case__source"><span class="od-case__source-icon" aria-hidden="true">◎</span><div><strong>Quadro societário</strong><small>Pessoas e empresas relacionadas</small></div><span class="od-case__source-check" aria-hidden="true">✓</span></div>
                                <div class="od-case__source"><span class="od-case__source-icon" aria-hidden="true">⌂</span><div><strong>Pesquisa de imóvel</strong><small>Matrícula para conferir</small></div><span class="od-case__source-check" aria-hidden="true">✓</span></div>
                                <div class="od-case__source od-case__source--alert"><span class="od-case__source-icon" aria-hidden="true">▧</span><div><strong>CND Federal</strong><small>Certidão positiva</small></div><span class="od-case__source-alert">Atenção</span></div>
                                <div class="od-case__evidence"><span aria-hidden="true">↗</span><div><strong>Resultado com origem</strong><small>Consulte a fonte e o comprovante</small></div></div>
                            </div>
                            <div class="od-case__graph">
                                <div class="od-case__section-head"><span>REDE DE VÍNCULOS</span><strong>Conexões do caso</strong></div>
                                <div class="od-case__canvas">
                                    <svg class="od-case__links--desktop" viewBox="0 0 600 270" preserveAspectRatio="none" aria-hidden="true"><path class="od-case__line" d="M300 135 C220 135 195 57 114 57M300 135 C380 135 405 57 486 57"/><path class="od-case__line od-case__line--pending" d="M300 135 C220 135 195 213 114 213M300 135 C380 135 405 213 486 213"/></svg>
                                    <svg class="od-case__links--mobile" viewBox="0 0 300 365" preserveAspectRatio="none" aria-hidden="true"><path class="od-case__line" d="M150 80 C150 140 75 150 75 204M150 80 C150 140 225 150 225 204"/><path class="od-case__line od-case__line--pending" d="M150 80 C150 170 150 235 150 314"/></svg>
                                    <div class="od-case__entity od-case__entity--main"><span class="od-case__avatar">HP</span><strong>Horizonte<br>Participações</strong><small>Empresa consultada</small><span class="od-case__risk">CND positiva</span></div>
                                    <div class="od-case__entity od-case__entity--person"><span class="od-case__avatar">ML</span><strong>Marina Lima</strong><small>Sócia indicada</small></div>
                                    <div class="od-case__entity od-case__entity--company"><span class="od-case__avatar">AS</span><strong>Atlas Serviços</strong><small>Empresa relacionada</small></div>
                                    <div class="od-case__entity od-case__entity--property"><span class="od-case__avatar">⌂</span><strong>Imóvel pesquisado</strong><small>Titularidade a verificar</small></div>
                                    <div class="od-case__entity od-case__entity--pending"><span class="od-case__avatar">?</span><strong>Novo caminho</strong><small>Vínculo a verificar</small></div>
                                </div>
                                <div class="od-case__legend"><span><i></i> Relação encontrada</span><span><i></i> A verificar</span></div>
                            </div>
                        </div>
                    </div>
                    @break
                @case('calculos')
                    <div class="od-story od-story--calculos">
                        <div class="od-story__head"><div><span class="od-story__kicker">EXEMPLO FICTÍCIO · ATUALIZAÇÃO JUDICIAL</span><h4>Do valor inicial à memória de cálculo.</h4><p>Parâmetros claros para conferir cada parcela.</p></div><span class="od-story__head-mark">Cálculo</span></div>
                        <div class="od-story__columns">
                            <div class="od-story__pane od-story__pane--muted"><div class="od-story__step"><span>01 / ENTRADA</span><strong>Defina os critérios</strong></div><div class="od-story__amount"><span>Valor original</span><strong>R$ 10.000,00</strong></div><div class="od-story__datum"><span>Período</span><strong>Jan/2025 → Jan/2026</strong></div><div class="od-story__datum"><span>Correção e juros</span><strong>Critérios selecionados</strong></div><p class="od-story__note">Você revisa os dados antes de calcular.</p></div>
                            <div class="od-story__pane"><div class="od-story__step"><span>02 / RESULTADO</span><strong>Confira a composição</strong></div><div class="od-story__result"><span>MEMÓRIA DO CÁLCULO</span><div><span>Valor original</span><strong>Identificado</strong></div><div><span>Correção monetária</span><strong>Discriminada</strong></div><div><span>Juros e adicionais</span><strong>Discriminados</strong></div><div class="od-story__result-total"><span>Total atualizado</span><strong>Pronto para revisão</strong></div></div><div class="od-story__callout"><span aria-hidden="true">▤</span><div><strong>Relatório em PDF</strong><small>Critérios e parcelas no mesmo documento</small></div></div></div>
                        </div>
                    </div>
                    @break
                @case('processos')
                    <div class="od-story od-story--processos">
                        <div class="od-story__head"><div><span class="od-story__kicker">EXEMPLO FICTÍCIO · PROCESSO MONITORADO</span><h4>Uma movimentação. Uma ação clara.</h4><p>Histórico do caso e próximo passo lado a lado.</p></div><span class="od-story__head-mark">Acompanhamento</span></div>
                        <div class="od-story__columns"><div class="od-story__pane od-story__pane--muted"><div class="od-story__step"><span>01 / PROCESSO</span><strong>Marina Lima · Ação cível</strong></div><div class="od-story__event-list"><div><span>Mais recente</span><strong>Documento juntado</strong><small>Movimentação disponível para análise</small></div><div><span>Anterior</span><strong>Conclusos para decisão</strong><small>Histórico preservado no caso</small></div><div><span>Antes</span><strong>Petição juntada</strong></div></div></div><div class="od-story__pane"><div class="od-story__step"><span>02 / SUA ROTINA</span><strong>Do aviso à providência</strong></div><div class="od-story__action"><span class="od-story__action-icon" aria-hidden="true">↗</span><div><small>PRÓXIMO PASSO</small><strong>Revisar a movimentação</strong><span>Confira o documento e defina a providência.</span></div></div><div class="od-story__datum"><span>Prazo cadastrado</span><strong>Visível na agenda</strong></div><div class="od-story__callout"><span aria-hidden="true">◎</span><div><strong>Histórico conectado</strong><small>Processo, movimentações e prazos</small></div></div></div></div>
                    </div>
                    @break
                @case('ia')
                    <div class="od-story od-story--future od-story--ia">
                        <div class="od-story__head"><div><span class="od-story__kicker">CONCEITO · EM DESENVOLVIMENTO</span><h4>Pesquise com contexto. Revise com critério.</h4><p>Prévia de como a pesquisa jurídica poderá apoiar seu trabalho.</p></div><span class="od-story__head-mark">Prévia</span></div>
                        <div class="od-story__columns"><div class="od-story__pane od-story__pane--muted"><div class="od-story__step"><span>01 / PERGUNTA</span><strong>Descreva o caso</strong></div><div class="od-story__quote">“Quero pesquisar fundamentos para um caso de responsabilidade civil.”</div><div class="od-story__callout"><span aria-hidden="true">✦</span><div><strong>Contexto para a pesquisa</strong><small>Questão jurídica e filtros escolhidos por você</small></div></div></div><div class="od-story__pane"><div class="od-story__step"><span>02 / REVISÃO HUMANA</span><strong>Veja o que merece leitura</strong></div><div class="od-story__review"><span>01</span><div><strong>Decisões para conferir</strong><small>Com referência e origem</small></div></div><div class="od-story__review"><span>02</span><div><strong>Argumentos a examinar</strong><small>Pontos favoráveis e contrários</small></div></div><div class="od-story__review"><span>03</span><div><strong>Texto para revisar</strong><small>Você decide o que usar</small></div></div><p class="od-story__note">Ilustração conceitual. Este recurso ainda não está disponível.</p></div></div>
                    </div>
                    @break
                @case('presenca')
                    <div class="od-story od-story--future od-story--presenca">
                        <div class="od-story__head"><div><span class="od-story__kicker">CONCEITO · EM DESENVOLVIMENTO</span><h4>Uma porta de entrada para conversar.</h4><p>Prévia de site e atendimento para um escritório fictício.</p></div><span class="od-story__head-mark">Prévia</span></div>
                        <div class="od-story__columns"><div class="od-story__pane od-story__pane--site"><div class="od-story__step"><span>01 / PRESENÇA DIGITAL</span><strong>Lima Advocacia</strong></div><div class="od-story__site-preview"><span>Áreas de atuação · Equipe · Contato</span><strong>Seu trabalho merece<br>ser encontrado.</strong><p>Informações claras para quem procura orientação.</p><span class="od-story__site-button">Iniciar conversa ↗</span></div></div><div class="od-story__pane"><div class="od-story__step"><span>02 / ATENDIMENTO</span><strong>Da mensagem à equipe</strong></div><div class="od-story__message">Olá! Gostaria de conversar sobre meu caso.</div><div class="od-story__message od-story__message--reply">Vou organizar seu pedido para a equipe.</div><div class="od-story__callout"><span aria-hidden="true">↗</span><div><strong>Encaminhamento humano</strong><small>Uma pessoa assume a conversa</small></div></div><p class="od-story__note">Ilustração conceitual. Site e atendimento ainda não estão disponíveis.</p></div></div>
                    </div>
                    @break
                @case('gestao')
                    <div class="od-story od-story--gestao">
                        <div class="od-story__head"><div><span class="od-story__kicker">EXEMPLO FICTÍCIO · ROTINA DO ESCRITÓRIO</span><h4>Cada pessoa e documento no seu lugar.</h4><p>Cadastro, equipe e arquivos no mesmo ambiente.</p></div><span class="od-story__head-mark">Organização</span></div>
                        <div class="od-story__columns"><div class="od-story__pane od-story__pane--muted"><div class="od-story__step"><span>01 / CLIENTES</span><strong>Cadastros com contexto</strong></div><div class="od-story__contact"><span>ML</span><div><strong>Marina Lima</strong><small>Cadastro e histórico</small></div></div><div class="od-story__contact"><span>HP</span><div><strong>Horizonte Participações</strong><small>Empresa relacionada</small></div></div></div><div class="od-story__pane"><div class="od-story__step"><span>02 / TRABALHO COMPARTILHADO</span><strong>Equipe e arquivos</strong></div><div class="od-story__resource"><span aria-hidden="true">▤</span><div><strong>Documentos organizados</strong><small>Arquivos e comprovantes da conta</small></div></div><div class="od-story__resource"><span aria-hidden="true">◎</span><div><strong>Pessoas da equipe</strong><small>Acesso conforme permissões</small></div></div><div class="od-story__planned"><span>EXPANSÃO PLANEJADA</span><strong>Tarefas · Estagiários · Produtividade</strong></div></div></div>
                    </div>
                    @break
            @endswitch
        </div>
    </div>
</div>
