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
                            <div class="muted" style="font-size:9pt; margin-bottom:2px;">
                                {{ $img['titulo'] ?? 'Imagem' }}
                                @if(trim((string) ($img['capturada_em'] ?? '')) !== '')
, imagem de {{ $img['capturada_em'] }}
                                @endif
                            </div>
                            <img src="{{ $img['dados'] }}" class="evidencia-foto">
                        </div>
                    @endforeach
                    <p class="muted" style="font-size:9pt;">
                        Imagens obtidas por nós a partir do endereço que a origem informou, e não
                        fornecidas por ela. Mostram como é o imóvel naquele endereço na data da
                        captura, não comprovam residência, posse nem vínculo do consultado com o
                        local. O endereço vem de base agregada privada, que não declara desde quando
                        nem como o vinculou à pessoa.
                    </p>
                </div>
            </div>
        @endif
    @endforeach
