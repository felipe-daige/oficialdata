{{-- A busca saiu do topo (09/12/2026) e mora aqui, logo abaixo das seis categorias: preserva a
     consulta de CNPJ grátis sem cadastro. É a única instância do campo na página. --}}
<section class="consulta-agora" id="consulta-agora" aria-labelledby="consulta-agora-titulo">
  <div class="wrap consulta-agora__in">
    <div class="consulta-agora__texto">
      <h2 id="consulta-agora-titulo">Faça uma consulta agora</h2>
      <p>CNPJ grátis, sem cadastro. CPF e matrícula com a sua conta.</p>
    </div>
    <div class="consulta-agora__campo">
      @include('landing_page.partials.home.busca', ['buscaId' => 'busca-agora'])
    </div>
  </div>
</section>
