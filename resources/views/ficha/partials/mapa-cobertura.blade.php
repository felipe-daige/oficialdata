@php
    use App\Support\Ficha\CoberturaFicha;

    // Uma casa por UF na grade 6x9. Estado de cada uma: atende, sob orçamento, algumas cidades (IPTU),
    // conforme o cartório (sem levantamento) ou ainda não.
    $estadoDe = function (string $uf) use ($cobertura): string {
        return match (true) {
            $cobertura['modo'] === 'cotacao' => 'cotacao',
            in_array($uf, $cobertura['atende'], true) => 'sim',
            in_array($uf, $cobertura['orcamento'], true), isset($cobertura['cidades'][$uf]) => 'parte',
            default => 'nao',
        };
    };
    $legenda = $cobertura['modo'] === 'cotacao' ? ['cotacao' => 'Confirmado na cotação'] : array_filter([
        'sim' => $cobertura['atende'] !== [] ? 'Atende' : null,
        'parte' => $cobertura['cidades'] !== [] ? 'Algumas cidades' : ($cobertura['orcamento'] !== [] ? 'Sob orçamento do cartório' : null),
        'nao' => count($cobertura['atende']) + count($cobertura['orcamento']) < 27 ? 'Ainda não' : null,
    ]);
@endphp
<div class="fi-mapa">
    <p class="fi-mapa__titulo"><span>Onde atende</span><strong>{{ $cobertura['resumo'] }}</strong></p>
    <div class="fi-mapa__grade" role="img" aria-label="Mapa do Brasil: {{ $cobertura['resumo'] }}. {{ $cobertura['nota'] }}">
        @foreach (CoberturaFicha::GRADE as $uf => [$coluna, $linha])
            <span class="fi-mapa__uf fi-mapa__uf--{{ $estadoDe($uf) }}" style="grid-column: {{ $coluna }}; grid-row: {{ $linha }}" aria-hidden="true">{{ $uf }}</span>
        @endforeach
    </div>
    <ul class="fi-mapa__legenda">
        @foreach ($legenda as $estado => $rotulo)
            <li><span class="fi-mapa__amostra fi-mapa__uf--{{ $estado }}"></span>{{ $rotulo }}</li>
        @endforeach
    </ul>
    <p class="fi-mapa__nota">{{ $cobertura['nota'] }}</p>
</div>
