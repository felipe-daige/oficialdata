{{--
    Fecho compartilhado pelo hub e pelas páginas por vertical.

    Parâmetros:
    - $kicker, $titulo, $texto — copy da página.
    - $persona (opcional) — vai como ?persona= para /cadastro, que pré-seleciona o tipo de
      conta (users.persona). Sem ele o formulário abre no default 'empresa'.
--}}
@php
    $ctaSignup = isset($persona) && $persona !== null
        ? route('signup', ['persona' => $persona])
        : route('signup');
@endphp

<section class="sol-final sol-dark-grid" aria-labelledby="solutions-final-title">
    <div class="sol-shell" style="position:relative">
        <span class="sol-kicker sol-kicker--light">{{ $kicker }}</span>
        <h2 id="solutions-final-title">{{ $titulo }}</h2>
        <p>{{ $texto }}</p>
        <div class="sol-final-actions">
            <a href="{{ $ctaSignup }}" class="btn-cta">Criar conta grátis</a>
            <a href="{{ route('agendar') }}" class="sol-btn-secondary">Agendar demonstração</a>
        </div>
    </div>
</section>
