{{-- Quem a matrícula mostrou e foi consultado, e quem ficou de fora (R2 e fiador do R4). Recebe
     $achados (com linhas, processos e semáforo do R1), $fora (com motivo_texto), $nota e $tagNome
     (h3 no R2, h4 dentro da seção do fiador). Quem inclui põe o título. Texto sem travessão. --}}
@php
    $tagNome ??= 'h3';
    $docAchado = fn ($v) => \App\Support\Documento::formatar((string) $v) ?? $v;
    $sitAchado = fn (string $s) => match ($s) {
        'negativa' => 'Nada consta', 'positiva' => 'Consta', 'indeterminada' => 'Indeterminada',
        'nao_respondeu' => 'Não respondeu', default => 'Não consultada',
    };
@endphp
<p class="nota">{{ $nota }}</p>
@foreach($achados as $v)
    <{{ $tagNome }}>{{ $v['nome'] ?: $docAchado($v['documento']) }}</{{ $tagNome }}>
    <p class="linha-status"><span class="linha-status-texto"><x-documento-pdf :valor="$v['documento']" /> · {{ $v['vinculo'] ?? '' }}</span><span class="badge" style="background-color: #4d7c0f">Achado na matrícula</span> <span class="badge" style="background-color: {{ \App\Services\Relatorios\Semaforo::hex($v['semaforo']['cor']) }}">{{ \App\Services\Relatorios\Semaforo::rotulo($v['semaforo']['cor']) }}</span></p>
    <table class="table"><thead><tr><th style="width:45%">Fonte</th><th style="width:8%">UF</th><th style="width:25%">Resultado</th><th style="width:22%">Data da consulta</th></tr></thead><tbody>
    @foreach($v['linhas'] as $l)
        <tr><td>{{ $l['rotulo'] }}</td><td>{{ $l['uf'] ?? '-' }}</td><td>{{ $l['status_texto'] ?: $sitAchado($l['situacao']) }}</td><td>{{ \App\Support\DataBr::formatar($l['em'] ?? null) ?: 'Não informada' }}</td></tr>
    @endforeach
    </tbody></table>
    @if($v['processos'] !== [])
        <table class="table"><thead><tr><th style="width:36%">Número</th><th style="width:22%">Tribunal</th><th style="width:26%">Classe</th><th style="width:16%">Distribuição</th></tr></thead><tbody>
        @foreach($v['processos'] as $p)<tr><td class="mono">{{ $p['numero'] }}</td><td>{{ $p['tribunal'] }}</td><td>{{ $p['classe'] }}</td><td>{{ $p['distribuicao'] }}</td></tr>@endforeach
        </tbody></table>
    @endif
@endforeach
@if($fora !== [])
    <{{ $tagNome }}>Ficaram de fora</{{ $tagNome }}>
    @foreach($fora as $f)
        @php
            $quemFora = $f['nome'].(filled($f['documento'] ?? null) ? ' ('.$docAchado($f['documento']).')' : '').(filled($f['vinculo'] ?? null) ? ', '.$f['vinculo'] : '');
        @endphp
        <p class="nota">{{ $quemFora }}: {{ $f['motivo_texto'] }}.</p>
    @endforeach
@endif
