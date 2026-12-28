{{--
    Gaveta mapas: consumo do mês e o teto de /app/admin/mapas. O teto posta em app.admin.mapas.teto,
    que volta com back(); esta gaveta só existe com ?gaveta=mapas no endereço, então reabre.
--}}
@php
    $consumoMapas = $mapasDados;
    $tetoMensal = (float) $consumoMapas['teto'];
    $pctTetoMapas = $tetoMensal > 0 ? min(100, round($consumoMapas['custoMes'] / $tetoMensal * 100, 1)) : null;
@endphp
@component('admin.partials.gaveta', ['id' => 'mapas', 'parametros' => ['mes'], 'titulo' => 'Mapas e geolocalização', 'icone' => 'predio', 'larga' => true])
    <form class="adm-form" method="get" action="{{ route('app.admin.sistema') }}">
        <input type="hidden" name="gaveta" value="mapas">
        <div class="adm-campos">
            <label>Mês
                <select name="mes">
                    @foreach ($consumoMapas['meses'] as $chaveMes => $rotuloMes)
                        <option value="{{ $chaveMes }}" @selected($consumoMapas['mes']->format('Y-m') === $chaveMes)>{{ ucfirst($rotuloMes) }}</option>
                    @endforeach
                </select>
            </label>
            <button class="odBotao" type="submit">Ver mês</button>
        </div>
    </form>
    @if (! $consumoMapas['ativo'] || ! $consumoMapas['chaveWeb'] || ! $consumoMapas['chaveServidor'] || $consumoMapas['tetoAtingido'])
        <div class="adm-aviso at">
            @unless ($consumoMapas['ativo'])
                <p>Prévia desligada (MAPAS_ATIVO=false). Nenhuma imagem é emitida.</p>
            @endunless
            @unless ($consumoMapas['chaveWeb'])
                <p>Sem chave web. Nenhuma imagem pode ser servida.</p>
            @endunless
            @unless ($consumoMapas['chaveServidor'])
                <p>Sem chave de servidor. A geocodificação cai só no BrasilAPI, que dá o centro do CEP, e nessa precisão nenhuma fachada aparece. Só o satélite funciona.</p>
            @endunless
            @if ($consumoMapas['tetoAtingido'])
                <p>Teto do mês atingido. A prévia parou de emitir imagem e o nó de localização voltou a ser texto.</p>
            @endif
        </div>
    @endif
    <section class="bloco">
        <div class="bt"><h3>Consumo do mês por API</h3></div>
        @foreach ($consumoMapas['resumo'] as $linhaMapas)
            <div class="ln">
                <div class="tx">
                    <span class="dd">{{ $linhaMapas['rotulo'] }}</span>
                    <span class="rt">{{ $linhaMapas['gratis']
                        ? number_format($linhaMapas['usadas'], 0, ',', '.').' chamadas, sem cobrança'
                        : number_format($linhaMapas['usadas'], 0, ',', '.').' de '.number_format($linhaMapas['franquia'], 0, ',', '.').' da franquia, '.$linhaMapas['percentual'].'% usada' }}</span>
                </div>
                <span class="adm-valor">{{ $linhaMapas['gratis'] ? 'R$ 0,00' : \App\Support\Dinheiro::brl($linhaMapas['custo']) }}</span>
            </div>
        @endforeach
    </section>
    <section class="bloco adm-item">
        <h3>Teto de gasto mensal</h3>
        <div class="adm-dados">
            <div><span class="rt">Estimado neste mês</span><strong>{{ \App\Support\Dinheiro::brl($consumoMapas['custoMes']) }}</strong></div>
            <div><span class="rt">Teto</span><strong>{{ $tetoMensal > 0 ? \App\Support\Dinheiro::brl($tetoMensal) : 'Sem teto' }}</strong>@if ($pctTetoMapas !== null)<span class="rt">{{ number_format($pctTetoMapas, 1, ',', '.') }}% usado</span>@endif</div>
        </div>
        <form class="adm-form" id="form-mapas-teto" method="post" action="{{ route('app.admin.mapas.teto') }}">
            @csrf
            <input type="hidden" name="_gaveta" value="mapas">
            <label>Teto mensal, em R$
                <input type="number" name="teto_mensal_reais" step="0.01" min="0" max="100000" required inputmode="decimal" value="{{ $velho('mapas', 'teto_mensal_reais', $tetoMensal) }}">
                <span class="adm-ajuda">Atingido o teto, a prévia para de emitir imagem e o nó de localização volta a ser texto. Zero desliga o freio.</span>
            </label>
        </form>
    </section>
    <p class="adm-nota">É estimativa, não fatura: o valor vem da tabela pública do Google a R$ {{ number_format($consumoMapas['cambio'], 2, ',', '.') }} por dólar e conta o que o servidor emite. Fachada {{ $consumoMapas['fachadaAtiva'] ? 'ligada' : 'desligada' }}.</p>
    @slot('rodape')
        <button type="submit" class="odBotao principal" form="form-mapas-teto">Salvar teto</button>
    @endslot
@endcomponent
