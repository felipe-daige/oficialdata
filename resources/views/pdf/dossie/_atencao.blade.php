@php
    $pag = fn (?int $p) => $p ? '<span class="pag">Pág. '.$p.'</span>' : '<span class="sem-anexo">Sem Anexo</span>';
    $ico = fn (string $nome) => \App\Support\Reports\IconePdf::uri($nome, '#7e8b9d', '1.8');
@endphp
@include('pdf._secao', ['titulo' => 'Pedem Atenção', 'icone' => 'alerta', 'notaSecao' => $atencao ? 'O Mais Grave Primeiro' : 'Nada Grave no Acervo do Caso'])
@if ($atencao)
    <table class="lista-dossie">
        @foreach (array_slice($atencao, 0, $limiteAtencao) as $a)
            <tr class="inteiro">
                <td class="icone"><img src="{{ $ico($a['icone']) }}" width="16" height="16" alt="" style="margin-top: 2px"></td>
                <td><div class="titulo-linha">{{ $a['titulo'] }}</div><div class="apoio">{{ $a['detalhe'] }}</div></td>
                <td style="width: 120px; text-align: center">@include('pdf._selo', ['estado' => $a['selo'], 'tom' => $a['tom']])</td>
                <td style="width: 64px; text-align: right">{!! $pag($a['pagina']) !!}</td>
            </tr>
        @endforeach
    </table>
    @if (count($atencao) > $limiteAtencao)
        <div class="apoio" style="margin-top: 4px">Mais {{ number_format(count($atencao) - $limiteAtencao, 0, ',', '.') }} na Linha do Tempo e nos comprovantes.</div>
    @endif
@else
    <div class="apoio">Nenhuma transferência, dívida, protesto ou certidão positiva nas consultas do caso. Veja o que não foi consultado na página {{ $paginaLacunas }}.</div>
@endif
