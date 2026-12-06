{{-- Seção do fiador no R4 (docs/produtos/relatorios/r4-inquilino.md). Sem telefone, e-mail,
     endereço ou profissão: só o que o parecer usa. Texto sem travessão. --}}
@php
    $f = $fiador;
    $im = $f['imovel'];
    $pessoa = $f['pessoa'];
    $gruposFiador = \App\Support\Reports\SinteseFontesPdf::gatilhos($f['parecer']['gatilhos']);
@endphp
@include('reports.relatorio._secao', ['numero' => $numeroSecao, 'titulo' => 'Fiador'])
<p class="linha-status"><span class="linha-status-texto">Parecer do fiador: {{ $f['nome'] }}, {{ $f['tipo_pessoa'] === 'PF' ? 'CPF' : 'CNPJ' }} {{ $f['documento'] }}</span><span class="badge" style="background-color: {{ $f['parecer']['hex'] }}">{{ $f['parecer']['rotulo'] }}</span></p>
@if($f['parecer']['gatilhos'] === [])
<p>O fiador consta como dono do imóvel, sem ônus em vigor na leitura da matrícula e sem apontamentos nas fontes consultadas.</p>
@else
    @foreach(['apontamentos' => 'Apontamentos', 'pendencias' => 'Pendências de confirmação'] as $grupo => $tituloGrupo)
        @if($gruposFiador[$grupo])
            <h3>{{ $tituloGrupo }}</h3>
            @foreach($gruposFiador[$grupo] as $g)<p>{{ $g['cor'] === 'vermelho' ? 'Grave' : 'Atenção' }}: {{ $g['texto'] }}</p>@endforeach
        @endif
    @endforeach
@endif

<h3>Imóvel dado em garantia</h3>
<table class="table"><tbody>
<tr><td>Matrícula</td><td>Matrícula {{ $im['matricula'] ?? '-' }} · {{ $im['cartorio'] ?? '-' }}º Registro de Imóveis · {{ $im['municipio'] ?? '-' }}/{{ $im['uf'] ?? '-' }}</td></tr>
<tr><td>Donos atuais</td><td>{{ $f['donos'] !== [] ? implode(', ', $f['donos']) : ($f['leitura_concluida'] ? 'A leitura não identificou o dono atual' : 'Sem leitura da matrícula') }}</td></tr>
@if($f['assinam'] !== [])<tr><td>Precisa assinar a fiança</td><td>{{ implode(', ', $f['assinam']) }}, também dono do imóvel</td></tr>@endif
<tr><td>Ônus em vigor</td><td>@if($f['onus'] !== []){{ implode('; ', array_map(fn ($o) => $o['tipo'].' ('.$o['ato'].')', $f['onus'])) }}@elseif($f['leitura_concluida'])Nenhum na leitura da matrícula @else Sem leitura da matrícula @endif</td></tr>
</tbody></table>
@if($f['tipo_pessoa'] === 'PF')<p class="nota">{{ \App\Services\Relatorios\ParecerFiador::AVISO_CONJUGE }}</p>@endif
@if($f['documento_path'])<p class="nota">Leitura automática da matrícula, sem fé pública: a matrícula vai anexa ao fim deste relatório. Só a certidão de inteiro teor tem fé pública.</p>@endif

<h3>Crédito, dívidas e processos do fiador</h3>
<table class="table"><tbody>
<tr><td>Score e negativações</td><td>@if($pessoa['credito']['score'] !== null)Score {{ $pessoa['credito']['score'] }}@if($pessoa['credito']['faixa']) ({{ $pessoa['credito']['faixa'] }})@endif · @endif{{ $pessoa['credito']['negativacoes'] }} negativação(ões)</td></tr>
@if($f['tipo_pessoa'] === 'PF')<tr><td>Renda presumida</td><td>{{ \App\Support\Reports\ValorMonetarioPdf::formatar($pessoa['renda']['valor_texto'] ?? null, true) }}@if($pessoa['renda_multiplo'] !== null) · {{ number_format($pessoa['renda_multiplo'], 1, ',', '.') }}× o aluguel @endif</td></tr>@endif
@foreach(array_merge($pessoa['dividas'], $pessoa['certidoes']) as $l)
@php([$r, $h] = \App\Services\Relatorios\MontarRelatorio::badge((string) $l['situacao']))
<tr><td>{{ $l['rotulo'] }}</td><td><span class="badge" style="background-color: {{ $h }}">{{ $r }}</span></td></tr>
@endforeach
@foreach($pessoa['processos'] as $bloco)<tr><td>{{ $bloco['rotulo'] }}</td><td>{{ $bloco['total'] }} processo(s) listado(s)</td></tr>@endforeach
<tr><td>Ações de locação como réu</td><td>{{ count($pessoa['locacao']['reu']) }}@if($pessoa['locacao']['sem_polo'] !== []) · {{ count($pessoa['locacao']['sem_polo']) }} sem polo informado @endif</td></tr>
</tbody></table>
