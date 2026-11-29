{{-- Cobertura por estado. Usa $comPrecos, $cobertura, $coberturaPrevia, $ufsAtendidas, $reais. --}}
    <div class="g-secao" style="page-break-before:always;">
        <h2 class="g-h2" id="guia-cobertura">Cobertura por estado</h2>
        <div class="g-regua"></div>
        @if($comPrecos)
            <p class="g-p">{{ number_format((int) ($coberturaPrevia['cartorios'] ?? 0), 0, ',', '.') }} cartórios em {{ $ufsAtendidas }} estados. <span class="semi" style="color:#9a5b00;">Valores estimados</span> do total no uso avulso: na visualização e no inteiro teor, pelo cartório de menor emolumento do estado. Outro cartório do mesmo estado pode custar mais; o orçamento mostra o valor exato.</p>
        @else
            <p class="g-p">{{ number_format((int) ($coberturaPrevia['cartorios'] ?? 0), 0, ',', '.') }} cartórios de registro de imóveis em {{ $ufsAtendidas }} estados.</p>
        @endif
        <table class="table g-uf">
            <thead><tr>
                <th style="width:16%;">Estado</th>
                <th class="right" style="width:28%;">Pesquisa Prévia</th>
                <th class="right" style="width:28%;">Visualização{{ $comPrecos ? ', a partir de' : '' }}</th>
                <th class="right" style="width:28%;">Inteiro teor{{ $comPrecos ? ', a partir de' : '' }}</th>
            </tr></thead>
            <tbody>
                @foreach($cobertura as $uf => $c)
                    <tr>
                        <td><span class="semi">{{ $uf }}</span></td>
                        @foreach(['previa', 'matricula', 'certidao'] as $col)
                            <td class="right">
                                @if($c[$col] === null)<span class="g-ind">Indisponível</span>
                                @elseif($comPrecos){{ $reais($c[$col]) }}
                                @else<span class="g-ok">Disponível</span>@endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="g-nota">"Indisponível": o cartório do estado não publica o valor antes do pedido, ou a origem não informa o emolumento, e não vendemos sem preço fechado. A cobertura cresce sem mudança na integração.</p>
    </div>
