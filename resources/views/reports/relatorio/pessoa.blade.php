{{-- Consulta avulsa de pessoa da Ficha do Imóvel em formato de laudo (15/12/2026). Textos e cores: App\Support\Reports\LaudoPessoa;
     quem junta o original do órgão atrás é App\Services\Relatorios\LaudoPessoaPdf. O número do pedido fica só no rodapé. Sem travessão. --}}
@extends('reports.relatorio.layout')
@php
    $cores = \App\Support\Reports\LaudoImovel::CORES;
    $cor = $cores[$sinal['cor'] ?? 'info'];
    $icone = fn (string $nome, string $c = '#10422E') => \App\Support\Reports\IconePdf::uri($nome, $c);
    $nome = \App\Support\Reports\LaudoImovel::nome($nomePessoa);
    $junto = fn ($x) => \App\Support\Reports\TextoPdf::junto((string) $x);
@endphp
@section('titulo', $consulta)
@section('cobertura_no_conteudo', '1')
@section('rodape_identidade')
{{ implode(' · ', array_filter([$consulta, $nome !== '' ? \Illuminate\Support\Str::limit($nome, 40) : null, $documento !== '' ? $rotuloDocumento.' '.$documento : null, $marcaPdf->pedido ? 'Pedido #'.$marcaPdf->pedido : null])) }}
@endsection
@push('estilos')
@include('reports.relatorio._editorial-estilos')
<style>
/* O caso sem nada encontrado fecha em uma página, com a autenticidade junto. */
.laudo-meta, .laudo-sinal { margin-bottom: 4.5mm; }
.laudo-h-pontos { margin-top: 3.5mm; }
.fecho-editorial { margin-top: 2mm; }
</style>
@endpush
@section('fecho')
@include('reports.relatorio._editorial-fecho', ['hashEditorial' => $hashDoc])
@endsection
@section('conteudo')
@if (isset($empresas))
    <img src="{{ \App\Support\LogoPdf::doArquivo('receita-federal.jpg') }}" height="32" alt="Receita Federal">
    <p class="laudo-meta">{{ $sinal['rotulo'] }}</p>
@endif
<p class="laudo-kicker">{{ mb_strtoupper($consulta) }}</p>
<h1 class="laudo-nome" @style(['font-size: 19pt' => mb_strlen($nome) > 34])>{{ $nome ?: $rotuloDocumento.' '.$documento }}</h1>
@if($nome !== '' && $documento !== '')<p class="laudo-onde">{{ $rotuloDocumento }} {{ $documento }}</p>@endif
<p class="laudo-meta">{{ $onde }} · Emitido em {{ $emitidoEm }}</p>

@if(isset($creditoReunido))
    @include('reports.relatorio._credito-reunido', ['reunido' => $creditoReunido])
@else
<div class="laudo-sinal" style="background-color: {{ $cor['fundo'] }}; border-color: {{ $cor['borda'] }};"><table class="laudo-sinal-t"><tr>
    <td class="laudo-sinal-icone"><div class="laudo-circulo" style="background-color: {{ $cor['ponto'] }};">{{ $sinal['cor'] === 'verde' ? '✓' : ($sinal['cor'] === 'info' ? 'i' : '!') }}</div></td>
    <td class="laudo-sinal-corpo">
        <p class="laudo-rotulo" style="color: {{ $cor['texto'] }};">{{ mb_strtoupper($sinal['rotulo'] ?? $cor['rotulo']) }}</p>
        <p class="laudo-titulo" style="color: {{ $cor['texto'] }};">{{ $sinal['titulo'] }}</p>
        <p class="laudo-frase">{{ $junto($sinal['frase']) }}</p>
    </td>
</tr></table></div>

@if($quadros !== [])
<h2 class="laudo-h"><img class="laudo-h-icone" src="{{ $icone(isset($tituloQuadros) ? 'mapa' : 'certo-circulo') }}" alt="" width="17" height="17" style="width: 4.6mm; height: 4.6mm;"> {{ $tituloQuadros ?? 'O que conferimos' }}</h2>
<table class="laudo-quadros">
@foreach(array_chunk($quadros, 2) as $linha)
<tr>@foreach($linha as $i => [$ic, $pergunta, $c, $resposta])
<td class="{{ $loop->last ? 'ultimo' : '' }}"><div class="quadro"><table class="quadro-t"><tr>
    <td class="quadro-icone"><img src="{{ $icone($ic, '#56625B') }}" alt="" width="15" height="15" style="width: 4mm; height: 4mm;"></td>
    <td><p class="quadro-pergunta">{{ $pergunta }}</p>
    {{-- Sem cor: é um dado (rua, CEP), não um resultado. --}}
    <p class="quadro-resposta" style="color: {{ $c === null ? '#16241C' : $cores[$c]['texto'] }};">@if($c !== null)<span class="ponto" style="background-color: {{ $cores[$c]['ponto'] }};"></span>@endif{{ $resposta }}</p></td>
</tr></table></div></td>
@endforeach</tr>
@endforeach
</table>
@endif

@foreach($pontos as $p)
@php $c = $cores[$p['cor']]; @endphp
@if($loop->first)<div class="laudo-junto"><h2 class="laudo-h laudo-h-pontos"><img class="laudo-h-icone" src="{{ $icone('lupa') }}" alt="" width="17" height="17" style="width: 4.6mm; height: 4.6mm;"> {{ $tituloPontos }}</h2>@endif
<div class="laudo-card"><table class="laudo-card-t"><tr>
    <td class="laudo-card-icone"><div class="laudo-bola" style="background-color: {{ $c['fundo'] }};"><img src="{{ $icone($p['icone'], $c['ponto']) }}" alt="" width="19" height="19" style="width: 5mm; height: 5mm;"></div></td>
    <td class="laudo-card-corpo">
        <table class="laudo-card-topo"><tr><td><p class="laudo-ponto-t">{{ $p['titulo'] }}</p></td>
            <td class="laudo-card-selo"><span class="pilula" style="background-color: {{ $c['fundo'] }}; color: {{ $c['texto'] }};">{{ $p['selo'] ?? $c['rotulo'] }}</span></td></tr></table>
        @foreach($p['detalhe'] as $d)<p class="laudo-ponto-d">{{ $d }}</p>@endforeach
        @if($p['significa'])<p class="laudo-ponto-s">{{ $junto($p['significa']) }}</p>@endif
        @if($p['fazer'] ?? null)<table class="laudo-fazer"><tr><td class="laudo-fazer-icone"><img src="{{ $icone('seta') }}" alt="" width="13" height="13" style="width: 3.6mm; height: 3.6mm;"></td>
            <td><strong>O que fazer:</strong> {{ $junto($p['fazer']) }}</td></tr></table>@endif
    </td>
</tr></table></div>
@if($loop->first)</div>@endif
@endforeach

@foreach([[$tituloOutros ?? '', 'Endereço', $outrosEnderecos ?? [], 'casa'], ['Telefones', 'Telefone', $telefones ?? [], 'perfil'], ['E-mails', 'E-mail', $emails ?? [], 'enviar']] as [$tituloTabela, $coluna, $linhasTabela, $iconeTabela])
@if($linhasTabela !== [])
<h2 class="laudo-h laudo-h-pontos"><img class="laudo-h-icone" src="{{ $icone($iconeTabela) }}" alt="" width="17" height="17" style="width: 4.6mm; height: 4.6mm;"> {{ $tituloTabela }}</h2>
{{-- Base que não diz data nenhuma não tem a coluna da data. --}}
@php $comData = array_filter(array_column($linhasTabela, 1)) !== []; @endphp
<table class="table"><thead><tr><th style="width:{{ $comData ? 74 : 100 }}%">{{ $coluna }}</th>@if($comData)<th style="width:26%">Visto na base em</th>@endif</tr></thead><tbody>
@foreach($linhasTabela as [$valor, $visto])
<tr><td>{{ $valor }}</td>@if($comData)<td>{{ $visto }}</td>@endif</tr>
@endforeach
</tbody></table>
@endif
@endforeach

@if(($dividas ?? []) !== [])
<h2 class="laudo-h laudo-h-pontos"><img class="laudo-h-icone" src="{{ $icone('alerta') }}" alt="" width="17" height="17" style="width: 4.6mm; height: 4.6mm;"> Cada dívida</h2>
<table class="table"><thead><tr><th style="width:40%">Quem informou</th><th style="width:20%">Data da dívida</th><th style="width:20%">Incluída em</th><th style="width:20%">Valor</th></tr></thead><tbody>
@foreach($dividas as $d)
<tr><td>{{ $d['informante'] ?? 'Não informado' }}{{ filled($d['uf'] ?? null) ? ' ('.$d['uf'].')' : '' }}</td><td>{{ $d['data'] ?? '-' }}</td><td>{{ $d['incluida_em'] ?? '-' }}</td><td>{{ $d['valor'] ?? '-' }}</td></tr>
@endforeach
</tbody></table>
@if(($maisDividas ?? 0) > 0)<p class="laudo-meta">A base informa mais {{ $maisDividas }}, sem detalhe.</p>@endif
@endif
@foreach ($empresas ?? [] as $empresa)
    <div class="laudo-junto">
        <h2 class="laudo-h">{{ $empresa['nome'] }}</h2>
        <p class="laudo-meta">{{ $empresa['vinculo'] }}</p>
        <table class="table">
        @foreach ($empresa['campos'] as $campo)
            <tr><td style="width:35%">{{ $campo['rotulo'] }}</td><td>{{ $campo['valor'] }}</td></tr>
        @endforeach
        </table>
    </div>
@endforeach
@if(($candidatos ?? []) !== [])
<h2 class="laudo-h laudo-h-pontos"><img class="laudo-h-icone" src="{{ $icone('perfil') }}" alt="" width="17" height="17" style="width: 4.6mm; height: 4.6mm;"> Quem tem este nome</h2>
<table class="table"><thead><tr><th style="width:42%">Nome</th><th style="width:24%">CPF</th><th style="width:17%">Nascimento</th><th style="width:17%">Sexo</th></tr></thead><tbody>
@foreach($candidatos as $c)
<tr><td>{{ $c['nome'] ?? '-' }}</td><td>{{ $c['cpf'] }}</td><td>{{ $c['nascimento'] ?? '-' }}</td><td>{{ $c['sexo'] ?? '-' }}</td></tr>
@endforeach
</tbody></table>
@endif

@if($outros !== [])
<p class="laudo-processos-t">Os outros processos</p>
@foreach($outros as $o)
<table class="laudo-processo">
    <tr><td><strong>{{ $o['tipo'] }}</strong></td><td class="laudo-processo-valor">@if($o['valor'])<strong>{{ $o['valor'] }}</strong>@endif</td></tr>
    <tr class="laudo-processo-sob"><td>{{ $o['linha'] }}</td><td class="laudo-processo-valor">{{ $o['papel'] }}</td></tr>
</table>
@endforeach
@endif
@if($mais > 0)<p class="laudo-fonte">{{ $mais === 1 ? 'Há mais 1 processo que não coube aqui ou que o tribunal só contou.' : 'Há mais '.number_format($mais, 0, ',', '.').' processos que não couberam aqui ou que o tribunal só contou.' }}</p>@endif

@if($protestos !== [])
<table class="table"><thead><tr><th style="width:40%">Cartório</th><th style="width:26%">Cidade</th><th style="width:15%">Data</th><th class="right" style="width:19%">Valor</th></tr></thead><tbody>
@foreach($protestos as [$cartorio, $cidade, $data, $valor])
<tr><td>{{ $cartorio }}</td><td>{{ $cidade ?: '-' }}</td><td>{{ $data }}</td><td class="right">{{ $valor }}</td></tr>
@endforeach
</tbody></table>
@if($maisProtestos > 0)<p class="laudo-fonte">{{ $maisProtestos === 1 ? 'Há mais 1 protesto além destes.' : 'Há mais '.$maisProtestos.' protestos além destes.' }}</p>@endif
@endif

@if($tribunais !== [] || $semNada !== [])
<h2 class="laudo-h laudo-h-pontos"><img class="laudo-h-icone" src="{{ $icone('balanca') }}" alt="" width="17" height="17" style="width: 4.6mm; height: 4.6mm;"> Onde procuramos</h2>
@if($tribunais !== [])
<table class="table"><thead><tr><th style="width:66%">Tribunal</th><th style="width:34%">Resultado</th></tr></thead><tbody>
@foreach($tribunais as [$tribunal, $c, $resultado])
<tr><td class="com-ponto" style="width:66%"><span class="ponto" style="background-color: {{ $cores[$c]['ponto'] }};"></span>{{ $tribunal }}</td><td style="width:34%" @class(['consta' => $c === 'consta', 'atencao' => $c === 'amarelo'])>{{ $resultado }}</td></tr>
@endforeach
</tbody></table>
@endif
@if($semNada !== [])
<div class="laudo-card"><table class="laudo-card-t"><tr><td class="laudo-card-corpo" style="padding-left: 4mm;">
    <p class="laudo-ponto-t"><span class="ponto" style="background-color: {{ $cores['verde']['ponto'] }};"></span>Nada consta em {{ $semNadaTotal === 1 ? '1 tribunal' : ($tribunais !== [] ? 'outros ' : '').$semNadaTotal.' tribunais' }}</p>
    <p class="laudo-ponto-d">{{ implode(', ', $semNada) }}</p>
</td></tr></table></div>
@endif
@endif
<p class="laudo-fonte">{{ $junto($limite) }}</p>
@if(!empty($comprovantesSancoes))
<div style="page-break-inside: avoid; margin-top: 6mm;">
    <h2 class="laudo-h">Comprovantes de consulta</h2>
    <p class="laudo-ponto-t">{{ $rotuloDocumento }} {{ $documento }}</p>
    <p class="laudo-ponto-d">A Ficha do Imóvel registra abaixo os resultados obtidos nas bases de sanções. Estes registros não substituem certidões emitidas pelos órgãos.</p>
    <table class="table" style="margin-top: 5mm;">
        <thead><tr><th>Base de consulta</th><th>Data e hora de Brasília</th><th>Resultado</th></tr></thead>
        <tbody>
        @foreach($comprovantesSancoes as $registro)
            <tr>
                <td><strong>{{ $registro['nome'] }}</strong>
                    @if($registro['url'])
                        <br><a style="color: #10422E; font-size: 9pt;" href="{{ $registro['url'] }}">{{ parse_url($registro['url'], PHP_URL_HOST) }}</a>
                    @endif
                </td>
                <td>{{ $registro['hora'] ?? 'Sem horário registrado' }}</td>
                <td>{{ $registro['resultado'] }}@if($registro['anexo'])<br><strong>Documento em anexo</strong>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <p class="laudo-fonte">Os links abrem as bases públicas, que podem mudar após a pesquisa. Para conferir este relatório, use o QR Code ou o endereço abaixo.</p>
</div>
@endif
@endif
@endsection
