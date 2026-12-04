<section class="sec od-demo" id="consultar" aria-labelledby="demo-titulo">
    <div class="wrap od-demo__colunas">
        <div id="demo-consultar">
            <div class="sec__head"><h2 id="demo-titulo">Faça sua consulta</h2></div>
            @include('landing_page.partials.home.busca')
            <a class="link" href="{{ route('consulta') }}#catalogo" data-abrir="modal-catalogo">Ver fontes e preços</a>
        </div>
        <article class="od-demo__exemplo" id="demo-comprovante">
            <img src="{{ asset('images/landing/home/certidao-tjsp-civel-anonimizada.png') }}" alt="Prévia da certidão cível do TJSP com dados pessoais protegidos" width="1429" height="2021" loading="lazy">
            <div id="demo-resultado">
                <h3>Certidão cível do TJSP</h3>
                <p>Neste exemplo, o tribunal emitiu uma certidão de nada consta.</p>
                <a class="link" href="{{ asset('images/landing/home/certidao-tjsp-civel-anonimizada.png') }}" target="_blank" rel="noopener">Abrir comprovante <span aria-hidden="true">↗</span><span class="sr-only"> em nova aba</span></a>
            </div>
        </article>
    </div>
</section>
