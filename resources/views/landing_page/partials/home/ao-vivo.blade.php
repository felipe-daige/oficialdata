@php($ficha = \App\Support\Landing\FichaFechamento::para('home'))
<div class="home-live" data-home-live>

@include('landing_page.partials.home.icones-assuntos')
@include('landing_page.partials.home.topo')
@include('landing_page.partials.home.fontes-oficiais')
@include('landing_page.partials.home.fechamento', ['casoInterativo' => true])
@include('landing_page.partials.home.como-funciona', ['casoMaria' => true])
@include('landing_page.partials.home.consultas')
@include('landing_page.partials.home.para-quem')
@include('landing_page.partials.home.processos')
@include('landing_page.partials.home.api')
@include('landing_page.partials.home.planos')
@include('landing_page.partials.home.duvidas')

<section id="iniciar" class="convite-final" aria-labelledby="iniciar-titulo" data-cta-final>
  <div class="wrap">
    @include('landing_page.partials.home.pasta-investigacao')
    <h2 id="iniciar-titulo">Comece sua primeira investigação.</h2>
    <p>Conta grátis, sem cartão. Veja o preço antes de consultar.</p>
    @include('landing_page.partials.home.acoes-investigacao')
  </div>
</section>

@include('landing_page.partials.home.barra-fixa')
@include('landing_page.partials.modal-catalogo', ['id' => 'modal-catalogo', 'fontes' => $catalogoFontes, 'semPreco' => true])
</div>
