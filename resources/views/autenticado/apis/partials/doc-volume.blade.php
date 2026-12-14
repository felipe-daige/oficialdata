{{--
    Seção "Desconto por volume" de todo endpoint com faixa (Felipe, 08/12/2026: "em TODOS os endpoints
    uma seção na área de preços dedicada a explicar"). Os dados vêm de `PaginaEndpointApi::volume()`,
    que lê a mesma escada que cobra. Nenhum número é digitado aqui.
--}}
<div class="epd-volume" data-preco-volume>
    <h3 class="epd-h3" id="volume">{{ $volume['titulo'] }} <small>sem mensalidade, por mês</small></h3>
    @if ($volume['conta'] !== null)
        <p class="epd-volume__conta" data-preco-volume-conta><b>{{ $volume['conta'] }}</b></p>
    @endif

    <div class="epd-volume__grade">
        <div class="epd-tabela">
            <table class="epd-faixas">
                <thead><tr><th>Faixa</th><th>{{ $volume['coluna'] }}</th><th class="num">{{ $volume['preco_coluna'] }}</th></tr></thead>
                <tbody>
                    @foreach ($volume['faixas'] as $faixa)
                        <tr @if ($faixa['atual']) class="is-atual" data-faixa-atual @endif>
                            <td>{{ $faixa['nome'] }}@if ($faixa['atual']) <small>sua faixa</small>@endif</td>
                            <td>{{ $faixa['quantidade'] }}</td>
                            <td class="num">{{ $faixa['preco'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="epd-tabela">
            <table class="epd-faixas">
                <thead><tr><th>Quanto sai no mês</th><th class="num">Total</th><th class="num">Média</th></tr></thead>
                <tbody>
                    @foreach ($volume['exemplos'] as $exemplo)
                        <tr><td>{{ $exemplo['quantidade'] }}</td><td class="num">{{ $exemplo['total'] }}</td><td class="num">{{ $exemplo['media'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
            @if ($volume['exemplo_nota'] !== null)
                <p class="epd-nota">{{ $volume['exemplo_nota'] }}</p>
            @endif
        </div>
    </div>

    <ul class="epd-volume__regras">
        @foreach ($volume['regras'] as $regra)
            <li>{{ $regra }}</li>
        @endforeach
    </ul>
    <p class="epd-nota epd-volume__link"><a href="{{ $volume['link'] }}" target="_blank" rel="noopener">Tabela completa de preços por volume</a></p>
</div>
