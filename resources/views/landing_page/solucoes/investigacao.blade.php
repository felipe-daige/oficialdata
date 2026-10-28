@push('structured-data')
@include('landing_page.partials.breadcrumb-schema', ['trail' => [
    ['name' => 'Início', 'url' => url('/')],
    ['name' => 'Investigação', 'url' => url('/solucoes/investigacao')],
]])
@endpush
@include('landing_page.solucoes._investigacao-estilos')
<div class="od-investigacao">
    <section class="iv-intro iv-shell">
        <div><p class="iv-eyebrow">Investigação OficialData</p><h1>{{ $produto['titulo'] }}</h1></div>
        <div class="iv-intro-copy"><p>Parta de uma pessoa ou empresa. Explore os vínculos, confira de onde vieram e registre o que ainda precisa ser apurado.</p><a class="iv-cta" href="{{ route('signup') }}">Criar conta grátis <span aria-hidden="true">↗</span></a><a class="iv-text-link" href="#vinculos">Explore um caso de exemplo ↓</a></div>
    </section>

    <section id="vinculos" class="iv-shell iv-case" aria-labelledby="iv-case-title">
        <div class="iv-case-head"><div><p class="iv-eyebrow">Vínculos societários · Telefone · Família · Imóveis</p><h2 id="iv-case-title">O que conecta estas pessoas?</h2></div><span class="iv-demo">Demonstração · dados fictícios</span></div>
        <p class="iv-case-question">Caso exemplo: o telefone de uma empresa leva a uma pessoa que também aparece como possível familiar da sócia. Uma pesquisa em seu CPF aponta um imóvel. O que vale aprofundar?</p>
        <fieldset class="iv-example">
            <legend>Selecione uma evidência para entender a relação</legend>
            <div class="iv-selectors">
                <label><input type="radio" name="iv-evidencia" value="telefone" checked aria-controls="iv-detail-telefone"> Telefone em comum</label>
                <label><input type="radio" name="iv-evidencia" value="familia" aria-controls="iv-detail-familia"> Relação familiar</label>
                <label><input type="radio" name="iv-evidencia" value="imovel" aria-controls="iv-detail-imovel"> Imóvel encontrado</label>
                <label><input type="radio" name="iv-evidencia" value="qsa" aria-controls="iv-detail-qsa"> Sociedade</label>
                <label><input type="radio" name="iv-evidencia" value="nota" aria-controls="iv-detail-nota"> Anotação manual</label>
            </div>
            <div class="iv-workspace">
                <div class="iv-map" aria-label="Mapa fictício: Aurora tem Ana como sócia e informa um telefone. A base aponta Bruno como titular desse número e possível filho de Ana. Uma pesquisa no CPF de Bruno aponta um imóvel.">
                    <div class="iv-node iv-company"><span class="iv-node-type">Empresa · alvo inicial</span><strong>Aurora Projetos</strong><span>Cadastro da empresa</span></div>
                    <div class="iv-link iv-society"><span>Sócia-administradora</span></div>
                    <div class="iv-node iv-person"><span class="iv-node-type">Pessoa · sócia</span><strong>Ana Martins</strong><span>Identidade conferida no exemplo</span></div>
                    <div class="iv-link iv-contact-link"><span>Telefone cadastral</span></div>
                    <div class="iv-node iv-contact"><span class="iv-node-type">Telefone · demonstrativo</span><strong>(11) 9XXXX-0042</strong><span>Informado pela empresa</span></div>
                    <div class="iv-link iv-phone-owner"><span>Titular da linha*</span></div>
                    <div class="iv-link iv-family"><span><span class="iv-mobile-origin">Ana → Bruno · </span>Possível filho*</span></div>
                    <div class="iv-node iv-candidate"><span class="iv-node-type">Pessoa · cruzamento</span><strong>Bruno Martins</strong><span>Telefone + possível parentesco</span></div>
                    <div class="iv-link iv-property-link"><span>Apontamento no CPF</span></div>
                    <div class="iv-node iv-property"><span class="iv-node-type">Imóvel · pesquisa prévia</span><strong>Matrícula 12.345</strong><span>Cartório demonstrativo · SP</span></div>
                    <div class="iv-map-note"><strong>Duas pistas chegam a Bruno.</strong> O telefone conecta seu cadastro à empresa; a relação familiar sugerida conecta-o a Ana. O imóvel é um resultado da pesquisa em seu CPF.</div>
                </div>
                <div class="iv-evidence">
                    <article id="iv-detail-telefone" class="iv-detail iv-detail-telefone">
                        <p class="iv-eyebrow">Cruzamento / Telefone</p><h3>Um número.<br>Dois contextos.</h3>
                        <dl><dt>O que se cruza</dt><dd>Aurora informa o número no cadastro. A busca de titular aponta <strong>Bruno Martins</strong> para a mesma linha.</dd><dt>Origens</dt><dd>Cadastro CNPJ · Receita Federal via Minha Receita<br>Busca de titular de telefone · base privada</dd><dt>Limite da informação</dt><dd>A base não informa desde quando. O número pode ter sido portado ou reaproveitado.</dd></dl>
                        <p class="iv-takeaway">O cruzamento orienta a próxima checagem. Não demonstra que Bruno é sócio ou responsável pela empresa.</p>
                    </article>
                    <article id="iv-detail-familia" class="iv-detail iv-detail-familia">
                        <p class="iv-eyebrow">Cruzamento / Família</p><h3>A mesma pessoa.<br>Outra pista para conferir.</h3>
                        <dl><dt>Relação sugerida</dt><dd>Ana → Bruno<br><strong>Possível filho</strong></dd><dt>Origem</dt><dd>Consulta investigativa de CPF · base agregada privada</dd><dt>Como o exemplo conecta</dt><dd>O CPF retornado para o familiar é o mesmo do titular da linha. A ligação não foi feita apenas pelo sobrenome.</dd></dl>
                        <p class="iv-takeaway">Parentesco sugerido é indício. Confira documentos oficiais; o telefone em comum não confirma a relação familiar.</p>
                    </article>
                    <article id="iv-detail-imovel" class="iv-detail iv-detail-imovel">
                        <p class="iv-eyebrow">Aprofundamento / Imóveis</p><h3>Uma matrícula.<br>Um documento a examinar.</h3>
                        <dl><dt>Resultado da pesquisa</dt><dd>CPF de Bruno → matrícula 12.345<br><strong>Apontamento</strong></dd><dt>Origem</dt><dd>Pesquisa prévia de bens · Registro de Imóveis</dd><dt>Próxima verificação</dt><dd>Consultar a matrícula ou solicitar a certidão de inteiro teor, conforme disponibilidade e cotação.</dd></dl>
                        <p class="iv-takeaway">O apontamento não confirma propriedade atual. A relação com Bruno não transforma o imóvel em patrimônio de Ana ou da empresa.</p>
                    </article>
                    <article id="iv-detail-qsa" class="iv-detail iv-detail-qsa">
                        <p class="iv-eyebrow">Relação / Sociedade</p><h3>Comece pelo que<br>a fonte publica.</h3>
                        <dl><dt>Relação publicada</dt><dd>Ana → Aurora Projetos<br><strong>Sócia-administradora</strong></dd><dt>Origem</dt><dd>Ficha cadastral · Receita Federal via Minha Receita</dd><dt>Identificação no exemplo</dt><dd>O QSA publica CPF mascarado. Neste caso fictício, a identidade de Ana já foi conferida antes das consultas de telefone e família.</dd></dl>
                        <p class="iv-takeaway">Nome ou sobrenome iguais não bastam para unir pessoas no quadro.</p>
                    </article>
                    <article id="iv-detail-nota" class="iv-detail iv-detail-nota">
                        <p class="iv-eyebrow">Registro do analista / Manual</p><h3>O próximo passo<br>fica registrado.</h3>
                        <div class="iv-written-note">“Conferir o uso atual do telefone, validar o parentesco e examinar o vínculo de Bruno na matrícula.”</div>
                        <dl><dt>Origem</dt><dd>Anotação manual do caso fictício</dd><dt>O que fica salvo</dt><dd>Notas e organização do quadro para retomar a investigação.</dd></dl>
                        <p class="iv-takeaway">A anotação organiza a diligência. Não substitui documentos nem vira resultado de consulta.</p>
                    </article>
                </div>
            </div>
        </fieldset>
        <p class="iv-caption">* Titularidade e parentesco apontados por bases privadas: indícios sujeitos a conferência. Dados fictícios. Nenhum vínculo, isoladamente, comprova irregularidade, responsabilidade ou propriedade.</p>
    </section>

    <section id="canvas" class="iv-shell iv-continuity">
        <div><p class="iv-eyebrow">Canvas relacional</p><h2>O caso continua.<br>Seu contexto fica.</h2><p>Organize os nós, salve suas notas e retome o quadro. Abra o painel de uma pessoa ou empresa para examinar os resultados e escolher onde aprofundar.</p><div class="iv-inline-note"><strong>A próxima consulta é uma escolha sua.</strong><span>Confira disponibilidade, requisitos e preço antes de executar. Fontes sensíveis exigem finalidade de uso.</span></div></div>
        <div class="iv-film"><video controls playsinline preload="none" width="1280" height="720" poster="{{ asset($demo['poster']) }}" data-iv-video data-poster-desktop="{{ asset($demo['poster']) }}" data-poster-mobile="{{ asset($demo['poster_mobile']) }}" aria-label="Vídeo de Investigação com dados fictícios"><source src="{{ asset($demo['video_mobile']) }}" media="(max-width: 640px)" type="video/mp4"><source src="{{ asset($demo['video']) }}" type="video/mp4">Seu navegador não reproduz este vídeo. <a href="{{ asset($demo['video']) }}">Abrir demonstração de Investigação</a></video><p>Demonstração de Investigação · dados fictícios · com áudio</p></div>
    </section>

    <section id="bens" class="iv-shell iv-assets">
        <div><p class="iv-eyebrow">Busca de bens</p><h2>Encontrar um apontamento<br>é o início da análise.</h2><p>Os bens encontrados nas fontes consultadas entram no contexto do alvo. Examine o vínculo e a origem antes de concluir o que aquele resultado representa.</p><a class="iv-text-link" href="{{ route('signup') }}">Começar minha investigação ↗</a></div>
        <div class="iv-reading"><p class="iv-eyebrow">Na leitura de um imóvel</p><div><strong>Apontamento na pesquisa</strong><p>Indica um caminho para aprofundar. Não confirma, por si só, a propriedade atual.</p></div><div><strong>Documento do registro</strong><p>Visualização de matrícula e certidão de inteiro teor são pedidos distintos, com cotação antes da solicitação.</p></div><a class="iv-text-link" href="{{ route('precos') }}">Conhecer planos e condições ↗</a></div>
    </section>

    {{-- 🔴 Localização e renda anunciadas pelo RESULTADO, nunca pela fonte nem pelo campo devolvido,
         e com a trava na mesma tela que a capacidade — é o que separa ferramenta profissional de
         venda de dado pessoal ao público. As duas ficam em seções SEPARADAS porque têm bases
         legais diferentes: localização vem de agregador privado e exige liberação por conta
         (`advocacia.fontes_liberacao_por_conta`); renda vem de bureau com contrato e exige só
         finalidade e depósito. Âncoras `#localizacao` e `#renda` são citadas pelo `llms.txt`, que
         deriva de `FerramentasPublicas` — renomear uma aqui quebra o link lá. Decisão 2026-10-28. --}}
    <section id="localizacao" class="iv-shell iv-assets">
        <div><p class="iv-eyebrow">Localização da parte</p><h2>Saber quem é não basta.<br>É preciso alcançar.</h2><p>Reúna contato, endereço e pessoas relacionadas à parte do caso, para citação, cobrança, due diligence ou conferência antes de fechar negócio. O resultado entra no mesmo quadro da investigação, com origem e data.</p><a class="iv-text-link" href="{{ route('signup') }}">Criar conta grátis ↗</a></div>
        <div class="iv-reading"><p class="iv-eyebrow">Como o acesso funciona</p><div><strong>Conta aprovada para esse uso</strong><p>A liberação é individual, por conta, com motivo registrado. Não é liberada por plano nem por compra.</p></div><div><strong>Finalidade declarada a cada consulta</strong><p>Você informa para que vai usar, e isso fica na trilha junto de quem consultou e quando.</p></div><div><strong>Uso profissional</strong><p>Destinada a advogados, imobiliárias e contadores. Não atendemos uso pessoal nem consulta sobre terceiros sem finalidade legítima.</p></div></div>
    </section>

    <section id="renda" class="iv-shell iv-assets">
        <div><p class="iv-eyebrow">Renda presumida</p><h2>Capacidade de pagamento,<br>antes de assinar.</h2><p>Estime faixa de renda e classe econômica de um CPF para avaliar inquilino, fiador ou devedor, e decida com um número na mão em vez de impressão.</p><a class="iv-text-link" href="{{ route('precos') }}">Conhecer planos e condições ↗</a></div>
        <div class="iv-reading"><p class="iv-eyebrow">O que o número é, e o que não é</p><div><strong>Estimativa, não renda declarada</strong><p>É um indicador estatístico de faixa e classe. Não substitui holerite, declaração nem análise de crédito.</p></div><div><strong>A cobertura varia</strong><p>Há CPF sem informação na base. A consulta é cobrada mesmo quando a resposta é "sem informação", e isso é dito antes de executar.</p></div><div><strong>Requisitos</strong><p>Finalidade declarada e primeiro depósito na conta.</p></div></div>
    </section>
</div>

<script>
(function () {
    const video = document.querySelector('[data-iv-video]');
    const mobile = window.matchMedia('(max-width: 640px)');
    function update(event) {
        if (!video.isConnected) { mobile.removeEventListener('change', update); return; }
        video.poster = mobile.matches ? video.dataset.posterMobile : video.dataset.posterDesktop;
        if (event) { video.pause(); video.load(); }
    }
    update();
    mobile.addEventListener('change', update);
})();
</script>
