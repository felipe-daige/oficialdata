<dialog id="rel-conteudo-modal" class="rel-conteudo-modal" aria-labelledby="rel-conteudo-titulo">
    <div class="rel-conteudo-modal__cabecalho">
        <div><p class="rel-conteudo-modal__rotulo">Conteúdo do relatório</p><h2 id="rel-conteudo-titulo"></h2></div>
        <button type="button" class="rel-conteudo-fechar" aria-label="Fechar detalhes do relatório" data-rel-conteudo-fechar autofocus><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 6 12 12M6 18 18 6"/></svg></button>
    </div>
    <div class="rel-conteudo-modal__corpo" id="rel-conteudo-corpo" tabindex="0" role="region" aria-label="O que está incluído e condições do relatório"></div>
    <div class="rel-conteudo-modal__rodape"><span>Confira o total antes de contratar.</span><button type="button" class="rel-btn rel-btn--primario" data-rel-conteudo-fechar>Entendi</button></div>
</dialog>
<script src="{{ asset('js/relatorios-conteudo.js') }}?v={{ filemtime(public_path('js/relatorios-conteudo.js')) }}"></script>
