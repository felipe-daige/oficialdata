<section class="acervo-cadastro" data-acervo-cadastro hidden
    data-opcoes="{{ route('app.vigilancia.opcoes-acervo') }}"
    data-previa="{{ route('app.vigilancia.previa-acervo') }}"
    data-ativar="{{ route('app.vigilancia.assinar-lote') }}"
    data-recibo="{{ route('app.vigilancia.recibo-acervo') }}"
    data-status="{{ route('app.vigilancia.status') }}">
    <button type="button" class="acervo-botao" data-cadastro-sair>← Voltar ao acervo</button>
    <h2 tabindex="-1">Quem você quer monitorar?</h2>
    <p>Busque novos processos para uma parte nos tribunais e graus escolhidos.</p>
    <ol class="acervo-etapas" aria-label="Etapas do cadastro">
        <li><button type="button" data-etapa="parte">1 · Parte</button></li>
        <li><button type="button" data-etapa="cobertura" disabled>2 · Cobertura</button></li>
        <li><button type="button" data-etapa="revisao" disabled>3 · Revisão</button></li>
    </ol>
    <p data-cadastro-mensagem role="status" aria-live="polite"></p>
    <div data-cadastro-corpo></div>
    <p class="acervo-cadastro__aviso"><strong>Acompanhar movimentações é uma contratação separada.</strong> A vigilância procura novos processos; não ativa o acompanhamento dos processos encontrados. A cobertura é limitada aos destinos contratados e a busca usa amostragem com rodízio de páginas.</p>
    <div class="acervo-cadastro__rodape">
        <button type="button" class="acervo-botao" data-cadastro-voltar>Voltar</button>
        <button type="button" class="acervo-botao acervo-botao--principal" data-cadastro-avancar>Escolher cobertura</button>
    </div>
    <a href="{{ route('app.vigilancia') }}" data-link class="acervo-cadastro__gestao">Gerenciar vigilâncias e contratação em lote →</a>
</section>
