<div class="od-home">
    <section class="od-hero od-hero--flow" aria-labelledby="od-hero-title">
        <div class="od-shell od-flow-hero">
            <div class="od-flow-hero__intro">
                <p class="od-flow-hero__eyebrow">Consultas, investigação, relatórios e rotina do escritório</p>
                <h1 id="od-hero-title">Consulte uma vez.<br><em>Acompanhe o que muda.</em></h1>
                <p class="od-hero__sub">Consulte CPF e CNPJ, investigue vínculos, monitore processos e prepare cálculos e relatórios. Organize clientes, tarefas, conversas e arquivos da equipe no mesmo lugar.</p>
            </div>

            @include('landing_page.partials.fluxograma')

            <div class="od-flow-hero__cta">
                <a href="{{ route('signup') }}" class="od-button od-button--primary">Criar conta grátis <span aria-hidden="true">→</span></a>
            </div>
        </div>
    </section>

    @include('landing_page.partials.demonstracoes')

    <section id="solucoes" class="od-section" aria-labelledby="od-solucoes-title">
        <div class="od-shell">
            <div class="od-simple-head"><h2 id="od-solucoes-title">Da consulta à rotina do escritório.</h2><p>Conheça o funcionamento, a cobertura e a disponibilidade de cada ferramenta.</p></div>
            @include('landing_page.partials.ferramentas-cards')
        </div>
    </section>

    <section id="catalogo" class="od-section od-home-catalog" aria-labelledby="od-catalogo-title">
        <div class="od-shell">
            <div class="od-simple-head">
                <h2 id="od-catalogo-title">Só precisa de uma consulta?</h2>
                <p>Escolha a fonte. Veja o preço. Consulte quando precisar.</p>
            </div>
            @include('landing_page.partials.catalogo-vitrine', [
                'id' => 'catalogo-home',
                'fontes' => $catalogoFontes,
                'totalPj' => $catalogoFontesPj,
                'totalPf' => $catalogoFontesPf,
                'limite' => 9,
                'limiteEstreito' => 6,
                'compacto' => true,
            ])
            <div class="od-home-catalog__foot">
                <div class="od-home-catalog__free-consultation">
                    <form action="{{ route('consulta') }}" method="GET" class="od-cnpj-form">
                        <label for="od-home-cnpj">Consulta CNPJ grátis, sem cadastro</label>
                        <div class="od-cnpj-form__fields">
                            <input id="od-home-cnpj" name="cnpj" type="text" inputmode="numeric" autocomplete="off" placeholder="00.000.000/0000-00" required>
                            <button type="submit">Consultar grátis</button>
                        </div>
                    </form>
                </div>
                <p>Consultas avulsas sem assinatura. Disponibilidade e valor final antes de confirmar.</p>
            </div>
        </div>
    </section>

    @include('landing_page.partials.planos-home')

    <section id="duvidas" class="od-section od-home-faq" aria-labelledby="od-faq-title">
        <div class="od-shell od-home-faq__inner">
            <div class="od-simple-head"><h2 id="od-faq-title">Dúvidas rápidas.</h2><a href="{{ route('duvidas') }}" class="od-link">Ver todas as dúvidas →</a></div>
            <div class="od-faq-list">
                <details class="od-faq-item">
                    <summary>Preciso ser advogado para usar?</summary>
                    <p>Não. Qualquer pessoa pode fazer consultas avulsas. A plataforma também organiza a rotina de advogados, contadores e imobiliárias.</p>
                </details>
                <details class="od-faq-item">
                    <summary>Como funcionam os planos e as consultas?</summary>
                    <p>A conta é gratuita. Assinaturas incluem recursos e cotas mensais de fontes elegíveis; consultas avulsas usam saldo em reais, com preço informado antes de confirmar. Você pode solicitar um trial Empresarial de {{ (int) config('trial.validade_dias') }} dias ao responder o formulário. A liberação depende da aprovação manual do administrador, sem bônus de saldo.</p>
                </details>
                <details class="od-faq-item">
                    <summary>O que já está disponível?</summary>
                    <p>Consultas de CPF/CNPJ, investigação, cálculos judiciais, monitoramento processual, relatórios das consultas e processos, clientes, tarefas, conversas, chat da equipe e arquivos. Os novos relatórios Essencial, Completo, Busca de Bens e Inquilino seguem restritos ao administrador. IA jurídica de jurisprudência, sites e atendimento estão em desenvolvimento. A cobertura e a disponibilidade são informadas antes da execução.</p>
                </details>
            </div>
        </div>
    </section>
</div>
