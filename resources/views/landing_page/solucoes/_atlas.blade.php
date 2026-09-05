{{--
    Atlas de capacidades transversais — o que existe em QUALQUER vertical.

    Parâmetros:
    - $kicker, $titulo, $texto — cabeçalho da seção.
    - $cards — lista de [tag, título, texto]. Cada página escolhe o recorte; o que é comum a
      todas (LGPD, saldo, equipe) se repete de propósito, porque some da leitura de quem chega
      direto na página da vertical.
--}}
<section id="{{ $id ?? 'transversal' }}" class="sol-section">
    <div class="sol-shell">
        <header class="sol-section-head" data-sol-reveal>
            <div><span class="sol-kicker">{{ $kicker }}</span><h2 class="sol-heading">{{ $titulo }}</h2></div>
            <p>{{ $texto }}</p>
        </header>
        <div class="sol-atlas" data-sol-reveal>
            @foreach($cards as [$tag, $cardTitulo, $cardTexto])
                <article class="sol-atlas-card"><span>{{ $tag }}</span><h3>{{ $cardTitulo }}</h3><p>{{ $cardTexto }}</p></article>
            @endforeach
        </div>
    </div>
</section>
