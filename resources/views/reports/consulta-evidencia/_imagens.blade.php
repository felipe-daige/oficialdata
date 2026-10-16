    @foreach($localizacoes as $local)
        @php $imagens = collect($local['imagens'] ?? [])->filter(); @endphp
        @if($imagens->isNotEmpty() || !empty($local['aviso']))
            <div class="secao" @if($imagens->isNotEmpty()) style="page-break-before:always;" @endif>
                <div class="secao-header">
                    Localização do endereço informado
                    @if(trim((string) ($local['endereco'] ?? '')) !== '')
                        <div class="evidencia-subtitulo">{{ $local['endereco'] }}</div>
                    @endif
                </div>
                <div class="secao-body">
                    @if(!empty($local['aviso']))
                        <p class="muted" style="font-size:10pt;">{{ $local['aviso'] }}</p>
                    @endif
                    @foreach($imagens as $img)
                        <div class="evidencia-imagem">
                            <div class="muted" style="font-size:7.5px; margin-bottom:2px;">
                                {{ $img['titulo'] ?? 'Imagem' }}
                                @if(trim((string) ($img['capturada_em'] ?? '')) !== '')
                                    — imagem de {{ $img['capturada_em'] }}
                                @endif
                            </div>
                            <img src="{{ $img['dados'] }}" class="evidencia-foto">
                        </div>
                    @endforeach
                    <p class="muted" style="font-size:7px;">
                        Imagens obtidas por nós a partir do endereço que a origem informou, e não
                        fornecidas por ela. Mostram como é o imóvel naquele endereço na data da
                        captura — não comprovam residência, posse nem vínculo do consultado com o
                        local. O endereço vem de base agregada privada, que não declara desde quando
                        nem como o vinculou à pessoa.
                    </p>
                </div>
            </div>
        @endif
    @endforeach

    @foreach($capturas as $captura)
        @php $imagens = collect($captura['imagens'] ?? []); @endphp
        @if($imagens->isNotEmpty())
            
            <div class="secao" @if(! $loop->first) style="page-break-before:always;" @endif>
                <div class="secao-header">
                    Imagem da tela da origem
                    @if(trim((string) ($captura['titulo'] ?? '')) !== '')
                        <div class="evidencia-subtitulo">{{ $captura['titulo'] }}</div>
                    @endif
                </div>
                <div class="secao-body">
                    @foreach($imagens as $imagem)
                        <img src="{{ $imagem }}" class="evidencia-captura">
                    @endforeach
                    @if(!empty($captura['cortado']))
                        <p class="muted" style="font-size:7.5px;">
                            A tela da origem é mais longa que o espaço reproduzido aqui. A relação completa
                            do que ela devolveu está na tabela de registros deste comprovante.
                        </p>
                    @endif
                </div>
            </div>
        @endif
    @endforeach

