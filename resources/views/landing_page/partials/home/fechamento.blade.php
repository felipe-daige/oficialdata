{{-- Fechamento da home e das páginas por público: título e cadastro por página, o resto igual. --}}
<section class="od-fecho" aria-labelledby="fecho-titulo">
  <div class="wrap od-fecho__in">
    <div class="od-fecho__orbita" aria-hidden="true"><i></i><i></i></div>
    <svg class="od-fecho__pasta" viewBox="0 0 180 150" fill="none" aria-hidden="true"><path d="M28 39V24a8 8 0 0 1 8-8h39l16 17h55a8 8 0 0 1 8 8v82H28Z" fill="#132f55" stroke="#679bd5"/><path d="M13 48a8 8 0 0 1 8-8h45l15 16h74a8 8 0 0 1 8 8l-10 66a8 8 0 0 1-8 7H28a8 8 0 0 1-8-7Z" fill="#173d6c" stroke="#679bd5"/></svg>
    <div class="od-fecho__texto">
      <h2 id="fecho-titulo">{{ $fechoTitulo ?? 'Comece pela primeira consulta.' }}</h2>
      <p>Conta grátis, sem cartão. Nos planos, as consultas do dia são de graça.</p>
      <div class="od-fecho__acoes">
        <a class="btn od-fecho__cta" href="{{ $fechoCadastro ?? route('signup') }}">Começar grátis</a>
        <a class="btn od-fecho__cta od-fecho__cta--contorno" href="{{ config('support.comercial_whatsapp_url') }}" target="_blank" rel="noopener">Falar com especialista</a>
      </div>
    </div>
  </div>
</section>
