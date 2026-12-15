{{-- Processos dos ônus lidos pelo número (R2 e fiador do R4). Recebe $processosOnus já formatado por
     MontarRelatorioImovel::processosOnus(). Quem inclui põe o título. Texto sem travessão. --}}
@php
    $sitProcesso = fn (?string $s) => match ($s) {
        'arquivado' => 'Arquivado', 'suspenso' => 'Suspenso', 'em_andamento' => 'Em andamento', default => 'Sem movimentação informada',
    };
@endphp
<p class="nota">Processo citado em cada ônus da matrícula, lido uma vez pelo número. O tribunal não informa a situação: ela vem da movimentação mais recente.</p>
<table class="table"><thead><tr><th style="width:20%">Ato</th><th style="width:32%">Processo</th><th style="width:18%">Situação</th><th style="width:30%">Última movimentação</th></tr></thead><tbody>
@foreach($processosOnus as $p)
    <tr><td>{{ $p['ato'] ?? '-' }}<div class="nota">{{ \App\Services\Cartorio\LeituraMatricula::TIPOS_ONUS[$p['tipo_onus'] ?? ''] ?? ($p['tipo_onus'] ?? '') }}</div></td>
        <td><span class="mono">{{ $p['numero_formatado'] }}</span><div class="nota">{{ $p['tribunal_sigla'] ?? 'Tribunal não identificado' }}@if(filled($p['classe'] ?? null)) · {{ $p['classe'] }}@endif</div>
            @if(($p['valor'] ?? null) !== null)<div class="nota">Valor da causa: R$ {{ number_format((float) $p['valor'], 2, ',', '.') }}</div>@endif
            @if(! empty($p['partes']))<div class="nota">Partes: {{ implode(', ', (array) $p['partes']) }}</div>@endif</td>
        <td>{{ ($p['consultado'] ?? false) ? $sitProcesso($p['situacao'] ?? null) : ($p['motivo_texto'] ?? 'Não consultado') }}</td>
        <td>@if(! empty($p['ultima_movimentacao'])){{ \App\Support\DataBr::formatar($p['ultima_movimentacao']['data'] ?? null) ?: 'Sem data' }}: {{ $p['ultima_movimentacao']['texto'] }}@else - @endif</td></tr>
@endforeach
</tbody></table>
