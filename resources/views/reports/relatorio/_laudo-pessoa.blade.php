{{-- Uma pessoa no laudo da Ficha: quem é, o sinal dela, o que consultamos e os processos. Recebe $v (com linhas,
     processos e semáforo), $papelPessoa ("Vendedor", "Outro dono") e o título no slot. A pessoa com até
     nove consultas fica inteira numa página; com mais, a tabela pode quebrar depois das quatro primeiras. Sem travessão. --}}
@php
    $laudoCoresPessoa = \App\Support\Reports\LaudoImovel::CORES;
    $corPessoa = $laudoCoresPessoa[$v['semaforo']['cor']] ?? $laudoCoresPessoa['cinza'];
    $nomesFontes = array_column((array) $v['linhas'], 'rotulo');
@endphp
<div class="laudo-junto">
{{ $slot }}
<table class="laudo-pessoa"><tr>
    <td>{{ $papelPessoa }} · {{ strlen((string) preg_replace('/\D/', '', (string) $v['documento'])) > 11 ? 'CNPJ' : 'CPF' }} <x-documento-pdf :valor="$v['documento']" /></td>
    <td class="laudo-pessoa-selo"><span class="pilula" style="background-color: {{ $corPessoa['fundo'] }}; color: {{ $corPessoa['texto'] }};">{{ $corPessoa['rotulo'] }}</span></td>
</tr></table>
@foreach(array_chunk(array_values($v['linhas']), count($v['linhas']) > 9 ? 4 : 9) as $bloco)
@if($loop->first)
<table class="table"><thead><tr><th style="width:66%">O que consultamos</th><th style="width:34%">Resultado</th></tr></thead><tbody>
@else
<table class="table table-resto"><tbody>
@endif
@foreach($bloco as $l)
    @php $corLinha = \App\Support\Reports\LaudoImovel::corDaLinha($l); @endphp
    <tr><td class="com-ponto" style="width:66%"><span class="ponto" style="background-color: {{ $laudoCoresPessoa[$corLinha]['ponto'] }};"></span>{{ \App\Support\Reports\LaudoImovel::fonte($l['rotulo'], $nomesFontes) }}</td><td style="width:34%" @class(['consta' => in_array($corLinha, ['consta', 'vermelho'], true), 'atencao' => $corLinha === 'amarelo'])>{{ \App\Support\Reports\LaudoImovel::resultado($l, (array) $v['processos']) }}</td></tr>
@endforeach
</tbody></table>
@if($loop->first)
</div>
@endif
@endforeach
@if((array) $v['processos'] !== [])
@include('reports.relatorio._laudo-processos', ['processos' => (array) $v['processos'], 'comVenda' => false])
@endif
