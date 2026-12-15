{{-- A matrícula lida, no laudo da Ficha: o mesmo conteúdo de reports.matricula._leitura-corpo, com um dado por campo.
     Recebe $dados (leitura validada) e $alertas. 🔴 Nunca "livre de ônus": sem ônus, a frase é a SEM_ONUS. --}}
@php
    $LM = \App\Support\Reports\LaudoMatricula::class;
    $coresMatricula = \App\Support\Reports\LaudoImovel::CORES;
    $imovelLido = (array) ($dados['imovel'] ?? []);
    $donosLidos = $LM::donos($dados);
    $onusLidos = $LM::onus($dados);
    $canceladosLidos = $LM::cancelados($dados);
    $cadeiaLida = $LM::cadeia($dados);
    $t = fn ($x) => \App\Support\Reports\TextoPdf::junto((string) $x);
@endphp
@if($alertas !== [])
    @include('reports.relatorio._secao', ['numero' => 0, 'titulo' => 'Alertas da matrícula', 'icone' => 'triangulo'])
    <table class="laudo-alertas">
    @foreach($alertas as $a)
        <tr><td class="laudo-alertas-cor"><span class="ponto" style="background-color: {{ $coresMatricula[($a['nivel'] ?? '') === 'vermelho' ? 'vermelho' : 'amarelo']['ponto'] }};"></span></td><td>{{ $t($a['texto']) }}</td></tr>
    @endforeach
    </table>
@endif

<div class="laudo-junto">
@include('reports.relatorio._secao', ['numero' => 0, 'titulo' => 'Imóvel', 'icone' => 'casa'])
<table class="laudo-ficha">
@foreach(['endereco' => 'Endereço', 'descricao' => 'Descrição', 'area' => 'Área', 'matricula' => 'Matrícula', 'cartorio' => 'Cartório', 'alteracoes' => 'Numeração'] as $k => $rotulo)
    @if(filled($imovelLido[$k] ?? null))<tr><td class="laudo-ficha-k">{{ $rotulo }}</td><td>{{ $t($imovelLido[$k]) }}</td></tr>@endif
@endforeach
</table>
</div>

@include('reports.relatorio._secao', ['numero' => 0, 'titulo' => count($donosLidos) > 1 ? 'Donos atuais' : 'Dono atual', 'icone' => 'perfil'])
@if($donosLidos === [])
<p>Não identificado no documento.</p>
@else
<table class="table"><thead><tr><th style="width:46%">Nome</th><th style="width:14%">Parte</th><th style="width:26%">Dono desde</th><th style="width:14%">Ato</th></tr></thead><tbody>
@foreach($donosLidos as $p)
    <tr><td><strong>{{ $p['nome'] }}</strong>@if($p['documento'])<span class="sob">{{ $p['documento'] }}</span>@endif</td><td>{{ $p['parte'] ?? '-' }}</td>
        <td>{{ $p['desde'] ?? '-' }}@if($p['como'])<span class="sob">{{ $p['como'] }}</span>@endif</td><td>{{ $p['ato'] ?? '-' }}</td></tr>
@endforeach
</tbody></table>
@endif

@if($onusLidos === [])
@include('reports.relatorio._secao', ['numero' => 0, 'titulo' => 'Dívidas e bloqueios em vigor', 'icone' => 'cadeado'])
<p>{{ \App\Services\Cartorio\LeituraMatricula::SEM_ONUS }}</p>
@else
@foreach($onusLidos as $o)
<div class="laudo-junto">
@if($loop->first)
@include('reports.relatorio._secao', ['numero' => 0, 'titulo' => 'Dívidas e bloqueios em vigor', 'icone' => 'cadeado'])
@endif
<div class="laudo-registro">
    <table class="laudo-registro-topo"><tr><td><strong>{{ $o['tipo'] }}</strong></td><td class="laudo-registro-selo"><span class="pilula" style="background-color: {{ $coresMatricula[$o['cor']]['fundo'] }}; color: {{ $coresMatricula[$o['cor']]['texto'] }};">{{ $coresMatricula[$o['cor']]['rotulo'] }}</span></td></tr></table>
    @include('reports.relatorio._laudo-campos', ['campos' => $o['campos']])
    @if($o['observacao'])<p class="laudo-obs">{{ $t($o['observacao']) }}</p>@endif
</div>
</div>
@endforeach
@endif

@if($canceladosLidos !== [])
@include('reports.relatorio._secao', ['numero' => 0, 'titulo' => 'Já cancelados', 'icone' => 'certo-circulo'])
<table class="table"><thead><tr><th style="width:38%">Registro</th><th style="width:38%">Credor</th><th style="width:24%">Cancelado em</th></tr></thead><tbody>
@foreach($canceladosLidos as $o)
    <tr><td>{{ $o['tipo'] }}@if($o['ato'])<span class="sob">Ato {{ $o['ato'] }}</span>@endif</td><td>{{ $o['credor'] ?? '-' }}</td><td>{{ $o['cancelado'] ?? '-' }}@if($o['ato_cancelamento'])<span class="sob">Ato {{ $o['ato_cancelamento'] }}</span>@endif</td></tr>
@endforeach
</tbody></table>
@endif

@if($cadeiaLida === [])
@include('reports.relatorio._secao', ['numero' => 0, 'titulo' => 'História de vendas', 'icone' => 'historico'])
<p>Nenhuma transmissão identificada no documento.</p>
@else
@foreach($cadeiaLida as $v)
<div class="laudo-junto">
@if($loop->first)
@include('reports.relatorio._secao', ['numero' => 0, 'titulo' => 'História de vendas', 'icone' => 'historico'])
@endif
<table class="laudo-venda"><tr>
    <td class="laudo-venda-data"><strong>{{ $v['data'] ?? 'Sem data' }}</strong>@if($v['ato'])<span class="sob">Ato {{ $v['ato'] }}</span>@endif</td>
    <td>
        <table class="laudo-venda-topo"><tr><td><strong>{{ $v['forma'] }}</strong></td><td class="laudo-venda-valor">{{ $v['valor'] ?? 'Valor não informado' }}</td></tr></table>
        <table class="laudo-venda-quem">
        @foreach(['De' => $v['de'], 'Para' => $v['para']] as $lado => $pessoasVenda)
        @foreach($pessoasVenda as [$nomePessoa, $docPessoa])
            <tr><td class="laudo-venda-lado">{{ $loop->first ? $lado : '' }}</td><td>{{ $nomePessoa }}</td><td class="laudo-venda-doc">{{ $docPessoa }}</td></tr>
        @endforeach
        @endforeach
        </table>
        @if($v['observacao'])<p class="laudo-obs">{{ $t($v['observacao']) }}</p>@endif
    </td>
</tr></table>
</div>
@endforeach
@endif
