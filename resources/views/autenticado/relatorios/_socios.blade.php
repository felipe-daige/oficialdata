<dialog id="rel-socios-modal" class="rel-conteudo-modal" aria-labelledby="rel-socios-titulo">
    <div class="rel-conteudo-modal__cabecalho">
        <div><p class="rel-conteudo-modal__rotulo">Análise opcional</p><h2 id="rel-socios-titulo">Aprofundar sócios</h2></div>
        <button type="button" class="rel-conteudo-fechar" aria-label="Fechar análise dos sócios" data-socios-fechar autofocus>×</button>
    </div>
    <div class="rel-conteudo-modal__corpo rel-socios-corpo">
        <p class="rel-ajuda">Patrimônio e vínculos em um PDF separado, sem pesquisa em cartórios.</p>
        <p id="rel-socios-mensagem" class="rel-ajuda" role="status"></p>
        <div id="rel-socios-anexos" class="rel-col"></div>
        <form id="rel-socios-busca" class="rel-col" hidden>
            <div class="rel-campo"><label for="rel-socios-escolha">Sócio</label><select id="rel-socios-escolha" required><option value="">Escolha um sócio</option></select></div>
            <div class="rel-campo"><label for="rel-socios-finalidade">Finalidade da pesquisa</label><textarea id="rel-socios-finalidade" required minlength="{{ $finalidadeMin }}" maxlength="2000" rows="2" placeholder="Ex.: apuração patrimonial para execução judicial"></textarea></div>
            <p class="rel-ajuda" id="rel-socios-preco-busca"></p>
            <button type="submit" class="rel-btn rel-btn--primario" id="rel-socios-identificar" disabled>Identificar sócio</button>
        </form>
        <form id="rel-socios-selecao" class="rel-col" hidden>
            <fieldset class="rel-socios-candidatos"><legend>Confira a identidade</legend><p class="rel-ajuda">Nomes iguais podem pertencer a pessoas diferentes. Confira o CPF e o nascimento antes de continuar.</p><div id="rel-socios-candidatos"></div></fieldset>
            <label class="rel-socios-aceite"><input type="checkbox" id="rel-socios-confirmacao" required><span>Conferi os dados e confirmo que o CPF escolhido pertence ao sócio.</span></label>
            <button type="submit" class="rel-btn rel-btn--secundario" id="rel-socios-orcar" disabled>Ver preço do anexo</button>
        </form>
        <div id="rel-socios-orcamento" class="rel-conteudo-nota rel-col" hidden>
            <p id="rel-socios-preco-anexo"></p>
            <p class="rel-ajuda">Inclui a Busca de bens do CPF e de até 5 empresas ativas vinculadas. Contatos e familiares não entram no PDF.</p>
            <button type="button" class="rel-btn rel-btn--primario" id="rel-socios-gerar">Pagar e gerar anexo</button>
        </div>
    </div>
</dialog>
<script src="{{ asset('js/relatorios-socios.js') }}?v={{ filemtime(public_path('js/relatorios-socios.js')) }}"></script>
