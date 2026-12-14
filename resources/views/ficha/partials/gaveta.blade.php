{{--
    Gaveta dos pedidos (public/js/ficha-painel.js), em certidões e em relatórios. O topo mostra o documento ou o
    relatório escolhido (selo, nome e para que serve); o corpo recebe o resumo ou o formulário. `$fechar` diz para
    onde o X leva, para quem usa leitor de tela.
--}}
<dialog data-form-painel class="pedido-painel" aria-labelledby="pedido-titulo">
    <header class="pedido-painel__topo">
        <button type="button" class="pedido-painel__acao" data-painel-voltar hidden>
            @include('ficha.partials.icone', ['nome' => 'voltar'])<span class="a-sr">Voltar ao resumo</span>
        </button>
        <span class="pedido-painel__selo" data-painel-selo aria-hidden="true"></span>
        <div class="pedido-painel__titulos">
            <h2 id="pedido-titulo"></h2>
            <p data-painel-apoio></p>
        </div>
        <button type="button" class="pedido-painel__acao" data-painel-fechar autofocus>
            @include('ficha.partials.icone', ['nome' => 'x'])<span class="a-sr">{{ $fechar }}</span>
        </button>
    </header>
    <div class="pedido-painel__corpo" data-painel-corpo></div>
</dialog>
