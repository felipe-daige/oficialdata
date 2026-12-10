{{--
    Ponte entre as páginas por vertical. Existe por dois motivos:

    1. Interno: quem chega por busca cai direto na vertical e nunca vê o hub — sem isso, três
       páginas ficam órfãs uma da outra e a autoridade não circula.
    2. Real: a mesma conta atende mais de um papel (o escritório contábil que também toca
       contencioso, a imobiliária que consulta o mesmo CNPJ que o contador). A visão da sidebar
       já é trocável em `/app`; a landing precisa dizer isso antes do cadastro.

    Parâmetros: $atual — slug da vertical corrente, omitido da lista.
--}}
@php
    // Desde 09/12/2026 as outras portas são as páginas por público (`PaginasPublico`).
    $outras = collect(\App\Support\Landing\PaginasPublico::all())
        ->reject(fn (array $v) => $v['slug'] === ($atual ?? null));
@endphp

<section class="sol-section sol-section--soft">
    <div class="sol-shell">
        <header class="sol-section-head" data-sol-reveal>
            <div>
                <span class="sol-kicker">Uma conta, mais de um papel</span>
                <h2 class="sol-heading">O motor é o mesmo. A entrada é que muda.</h2>
            </div>
            <p>Consulta, carteira de clientes, equipe, saldo em reais e alertas são a mesma base em todas as operações. Trocar a visão da área logada não custa nada e não fecha porta nenhuma.</p>
        </header>
        <div class="sol-doors" data-sol-reveal>
            @foreach($outras as $outra)
                <a href="{{ route('publico', ['publico' => $outra['slug']]) }}" class="sol-door">
                    <span class="sol-door-tag">{{ $outra['nav'] }}</span>
                    <h3>{{ $outra['titulo'] }} {{ $outra['destaque'] }}</h3>
                    <p>{{ $outra['apoio'] }}</p>
                    <div class="sol-door-items">
                        @foreach(array_column($outra['fases'], 0) as $item)
                            <span class="sol-door-item">{{ $item }}</span>
                        @endforeach
                    </div>
                    <span class="sol-door-go">Ver a página
                        <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 5l7 7-7 7"/></svg>
                    </span>
                </a>
            @endforeach
            <a href="{{ url('/inicio') }}" class="sol-door">
                <span class="sol-door-tag">Visão geral</span>
                <h3>A plataforma inteira</h3>
                <p>O mapa completo: o que entra, o que é interpretado, o que é vigiado e o que vira evidência, sem recorte de vertical.</p>
                <div class="sol-door-items">
                    <span class="sol-door-item">{{ $totalFontes }} fontes mapeadas no catálogo</span>
                    <span class="sol-door-item">Saldo em reais, sem mensalidade obrigatória</span>
                    <span class="sol-door-item">Equipe, carteira e LGPD no mesmo lugar</span>
                </div>
                <span class="sol-door-go">Ver o mapa
                    <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 5l7 7-7 7"/></svg>
                </span>
            </a>
        </div>
    </div>
</section>
