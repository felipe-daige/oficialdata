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
@if($f['outros_donos'] !== [])<tr><td>Outros donos</td><td>{{ implode(', ', $f['outros_donos']) }}: só a parte do fiador responde pela dívida</td></tr>@endif
@if($f['outorga'] === 'exigida')<tr><td>Assinatura do cônjuge</td><td>Precisa assinar a fiança: {{ $f['conjuge_nome'] ?: 'o cônjuge do fiador' }} (Súmula 332 do STJ)</td></tr>
@elseif($f['outorga'] === 'dispensada')<tr><td>Assinatura do cônjuge</td><td>Casamento com separação convencional de bens: a fiança pode dispensar a assinatura do cônjuge</td></tr>@endif
<tr><td>Ônus em vigor</td><td>@if($f['onus'] !== []){{ implode('; ', array_map(fn ($o) => $o['tipo'].' ('.$o['ato'].')', $f['onus'])) }}@elseif($f['leitura_concluida'])Nenhum na leitura da matrícula @else Sem leitura da matrícula @endif</td></tr>
</tbody></table>
@if($f['tipo_pessoa'] === 'PF' && $f['outorga'] === null)<p class="nota">{{ \App\Services\Relatorios\ParecerFiador::AVISO_CONJUGE }}</p>@endif
@if($f['documento_path'])<p class="nota">Leitura automática da matrícula, sem fé pública: a matrícula vai anexa ao fim deste relatório. Só a certidão de inteiro teor tem fé pública.</p>@endif

@if($f['achados'] !== [] || $f['pessoas_fora'] !== [])
<h3>Cônjuge e outros donos</h3>
@include('reports.relatorio._pessoas-achadas', ['achados' => $f['achados'], 'fora' => $f['pessoas_fora'], 'tagNome' => 'h4',
    'nota' => 'O cônjuge do fiador e os outros donos que a matrícula mostra, consultados em certidões e processos no estado do imóvel.'])
@endif
@if($f['processos_onus'] !== [])
<h3>Processos dos ônus</h3>
@include('reports.relatorio._processos-onus', ['processosOnus' => $f['processos_onus']])
@endif

<h3>Crédito, dívidas e processos do fiador</h3>
<table class="table"><tbody>
<tr><td>Score e negativações</td><td class="center">@if($pessoa['credito']['score'] !== null)Score {{ $pessoa['credito']['score'] }}@if($pessoa['credito']['faixa']) ({{ $pessoa['credito']['faixa'] }})@endif · @endif{{ $pessoa['credito']['negativacoes'] }} negativação(ões)</td></tr>
@if($f['tipo_pessoa'] === 'PF')<tr><td>Renda presumida</td><td class="center">{{ \App\Support\Reports\ValorMonetarioPdf::formatar($pessoa['renda']['valor_texto'] ?? null, true) }}@if($pessoa['renda_multiplo'] !== null) · {{ number_format($pessoa['renda_multiplo'], 1, ',', '.') }}× o aluguel @endif</td></tr>@endif
@foreach(array_merge($pessoa['dividas'], $pessoa['certidoes']) as $l)
@php([$r, $h] = \App\Services\Relatorios\MontarRelatorio::badge((string) $l['situacao']))
<tr><td>{{ $l['rotulo'] }}</td><td class="center"><span class="badge" style="background-color: {{ $h }}">{{ $r }}</span></td></tr>
@endforeach
@foreach($pessoa['processos'] as $bloco)<tr><td>{{ $bloco['rotulo'] }}</td><td class="center">{{ $bloco['total'] }} processo(s) listado(s)</td></tr>@endforeach
<tr><td>Ações de locação como réu</td><td class="center">{{ count($pessoa['locacao']['reu']) }}@if($pessoa['locacao']['sem_polo'] !== []) · {{ count($pessoa['locacao']['sem_polo']) }} sem polo informado @endif</td></tr>
</tbody></table>
