@push('structured-data')
@include('landing_page.partials.breadcrumb-schema', ['trail' => [
    ['name' => 'Início', 'url' => url('/')],
    ['name' => 'Processos', 'url' => url('/solucoes/monitoramento')],
]])
@endpush
<link rel="stylesheet" href="{{ asset('css/solucoes-processos.css') }}?v={{ filemtime(public_path('css/solucoes-processos.css')) }}">
<div class="od-processos">
    <div class="pr-shell">
        <section class="pr-intro" aria-labelledby="pr-title">
            <div><p class="pr-kicker">Processos · OficialData</p><h1 id="pr-title">O caso avança.<br><em>O contexto acompanha.</em></h1></div>
            <div class="pr-intro-copy">
                <p>Acompanhe o que mudou, abra o teor da movimentação e retome o histórico do caso.</p>
                <div class="pr-actions"><a class="pr-cta" href="{{ route('signup') }}">Criar conta grátis <span aria-hidden="true">↗</span></a><a class="pr-link" href="#condicoes">Cobertura e condições ↓</a></div>
                <p class="pr-small">Acompanhamento periódico nos tribunais cobertos.</p>
            </div>
        </section>
        <section id="recursos" class="pr-video-section" aria-labelledby="pr-video-title">
            <div class="pr-section-heading"><p class="pr-kicker">Veja o fluxo · 44 segundos</p><h2 id="pr-video-title">Do processo<br> ao próximo compromisso.</h2><p>Encontrar, acompanhar, revisar e compartilhar o histórico.</p><a class="pr-link" href="#processos">Explorar um caso abaixo ↓</a></div>
            <figure class="pr-video-frame">
                <video controls playsinline preload="none" width="1920" height="1080" poster="{{ asset($demo['poster']) }}" aria-label="Demonstração de Processos: busca, movimentações, audiência e relatório" data-processos-video data-poster-desktop="{{ asset($demo['poster']) }}" data-poster-mobile="{{ asset($demo['poster_mobile']) }}">
                    <source src="{{ asset($demo['video_mobile']) }}" media="(max-width: 700px)" type="video/mp4">
                    <source src="{{ asset($demo['video']) }}" type="video/mp4">
                </video>
                <figcaption>Ilustração do fluxo · dados fictícios. Audiência demonstrativa, sem cálculo de prazo.</figcaption>
            </figure>
        </section>
        <section id="processos" class="pr-case" aria-labelledby="pr-case-title">
            <div class="pr-case-bar"><span>Acervo <span aria-hidden="true">/</span> Pasta do cliente <span aria-hidden="true">/</span> Processo</span><span class="pr-fiction">Demonstração · dados fictícios</span></div>
            <div class="pr-case-context">
                <div><p class="pr-kicker">Um caso para acompanhar</p><h2 id="pr-case-title">Marina Alves × Horizonte Serviços</h2><p>Ação de cobrança · exemplo ilustrativo de um processo cível</p></div>
                <div class="pr-case-state"><span class="pr-badge" style="background-color: #dcf3e9; color: #15563f">Em acompanhamento</span><span>Início em 21 set 2026</span></div>
            </div>
            <fieldset class="pr-timeline">
                <legend>Movimentações <span>Selecione uma data para ler o contexto</span></legend>
                @php
                    $eventos = [
                        ['data' => '02 out 2026', 'iso' => '2026-10-02', 'titulo' => 'Intimação', 'tipo' => 'Atualização em destaque', 'teor' => 'Intime-se a parte autora para se manifestar sobre os documentos juntados pela parte ré.', 'contexto' => 'A intimação se refere aos documentos juntados em 30 de setembro. O histórico permite retomar esse registro antes de revisar o ato.', 'nota' => 'Este exemplo não informa vencimento. A data acima é a da movimentação; confira o teor e as condições de contagem na origem.'],
                        ['data' => '30 set 2026', 'iso' => '2026-09-30', 'titulo' => 'Juntada de documentos', 'tipo' => 'Andamento anterior', 'teor' => 'Juntada de petição intermediária acompanhada de documentos apresentados pela parte ré.', 'contexto' => 'O registro situa a entrada dos documentos no processo. Na movimentação seguinte, a parte autora é intimada a se manifestar.', 'nota' => 'A existência do registro não garante acesso aos anexos. O conteúdo disponível depende da fonte e das permissões na origem.'],
                        ['data' => '24 set 2026', 'iso' => '2026-09-24', 'titulo' => 'Conclusos para despacho', 'tipo' => 'Histórico do caso', 'teor' => 'Autos conclusos para despacho.', 'contexto' => 'Este registro indica o encaminhamento dos autos ao juízo. Ele permanece no histórico para situar os acontecimentos posteriores.', 'nota' => 'Uma movimentação interna não representa, por si só, uma decisão ou a abertura de um prazo.'],
                    ];
                @endphp
                @foreach($eventos as $evento)
                    <div class="pr-event">
                        <input class="pr-radio" type="radio" name="pr-movimentacao" id="pr-event-{{ $loop->index }}" aria-controls="pr-detail-{{ $loop->index }}" @checked($loop->first)>
                        <label class="pr-event-label" for="pr-event-{{ $loop->index }}"><time datetime="{{ $evento['iso'] }}">{{ $evento['data'] }}</time><strong>{{ $evento['titulo'] }}</strong><span>{{ $loop->first ? 'Ler a atualização' : 'Retomar o histórico' }} <span aria-hidden="true">↗</span></span></label>
                        <article class="pr-detail" id="pr-detail-{{ $loop->index }}" aria-labelledby="pr-detail-title-{{ $loop->index }}">
                            <div class="pr-detail-meta"><span>{{ $evento['tipo'] }}</span><time datetime="{{ $evento['iso'] }}">{{ $evento['data'] }}</time></div>
                            <h3 id="pr-detail-title-{{ $loop->index }}">{{ $evento['titulo'] }}</h3>
                            <p class="pr-caption">Teor ilustrativo da movimentação</p><blockquote>{{ $evento['teor'] }}</blockquote>
                            <div class="pr-context-note"><h4>Onde isso entra no caso</h4><p>{{ $evento['contexto'] }}</p></div>
                            <p class="pr-detail-note">{{ $evento['nota'] }}</p>
                        </article>
                    </div>
                @endforeach
                <p class="pr-start"><span aria-hidden="true">●</span> 21 set 2026 · início do acompanhamento</p>
            </fieldset>
            <div class="pr-case-foot"><span>Movimentações</span><p>Na sua conta, a ficha reúne os registros disponíveis e identifica a origem. Aqui, nomes, textos e datas são fictícios.</p></div>
        </section>
        <section id="condicoes" class="pr-conditions" aria-labelledby="pr-conditions-title">
            <div class="pr-section-heading"><p class="pr-kicker">Antes de começar</p><h2 id="pr-conditions-title">Escolha o que acompanhar.<br>Confira o alcance.</h2><p>Cobertura por fonte, verificações periódicas e condições da sua conta.</p></div>
            <div class="pr-faq">
                <details><summary>Busca e acompanhamento são a mesma coisa?</summary><p>A busca localiza processos por número CNJ, CPF/CNPJ ou OAB, conforme a fonte. Encontrar ou importar um processo não ativa, por si só, o acompanhamento. Você escolhe quais acompanhar e consulta a frequência disponível na ficha.</p></details>
                <details><summary>Quais tribunais e registros posso acompanhar?</summary><p>A cobertura varia por tribunal, sistema e grau. Confira “Cobertura e limites” na área de Processos antes de executar a busca. Sigilo, restrições da origem e janelas de histórico podem limitar o retorno; não há promessa de cobertura universal ou de todos os documentos.</p></details>
                <details><summary>Quando as atualizações aparecem?</summary><p>O acompanhamento faz verificações periódicas, não instantâneas. A frequência escolhida, a fila e a disponibilidade da origem influenciam a chegada dos registros. Confira a última verificação e eventuais pausas na conta.</p></details>
                <details><summary>Como funcionam preços e cotas?</summary><p>Busca e acompanhamento têm condições próprias. Valores variam conforme a fonte, o plano e a franquia disponível. Confira a prévia na conta antes de confirmar; assinatura e saldo para cobranças avulsas são distintos.</p><a class="pr-link" href="{{ route('precos') }}">Ver planos, preços e cotas atuais ↗</a></details>
                <details><summary>Publicações e agenda: o que cada data significa?</summary><p>A busca por OAB reúne publicações do DJEN e processos nas fontes disponíveis. Publicação no diário e movimentação no tribunal são registros distintos. A agenda reúne eventos do acervo: para prazos, indica início, não vencimento. A conferência jurídica continua com o profissional.</p></details>
                <details id="parte"><summary>Vigilância da parte: e se surgir outro processo?</summary><p>A vigilância procura novos processos de uma pessoa ou empresa nos tribunais selecionados, comparando com a relação já conhecida. É diferente de acompanhar as movimentações de um processo específico.</p></details>
                <details id="regularidade"><summary>Regularidade fiscal também fica aqui?</summary><p>O monitoramento da carteira de CNPJs é um fluxo separado. Para conhecer as consultas cadastrais e certidões, acesse a página de Consultas.</p><a class="pr-link" href="{{ url('/solucoes/consultas') }}">Conhecer Consultas ↗</a></details>
            </div>
        </section>
        <section class="pr-closing" aria-label="Começar a usar"><div><h2>Seu próximo caso, com contexto.</h2><p>Crie sua conta e confira a cobertura para a sua carteira.</p></div><a class="pr-cta" href="{{ route('signup') }}">Criar conta grátis <span aria-hidden="true">↗</span></a></section>
    </div>
</div>

<script src="{{ asset('js/solucoes-processos.js') }}?v={{ filemtime(public_path('js/solucoes-processos.js')) }}" defer></script>
