{{-- R1 — Relatório de pessoa ou empresa (Essencial). Payload: App\Services\Relatorios\MontarRelatorio::dados.
     Spec: docs/produtos/relatorios/r1-pessoa-empresa.md §9. --}}
@extends('reports.layout')

@section('titulo', 'Relatório de '.($alvo['tipo_pessoa'] === 'PF' ? 'pessoa' : 'empresa'))
@section('rodape_hash', $hash)
@section('rodape_doc_tipo', 'rel')
@section('meta')
    <div>{{ $alvo['documento'] }}</div>
@endsection
@section('rodape_nota', 'Ausência de registro significa ausência na base consultada, na data da consulta. Dados de base privada são indício, não registro oficial.')

@push('estilos')
<style>
    .capa-semaforo { border:1px solid #e5e7eb; border-left:8px solid {{ $semaforo['hex'] }}; padding:10px 12px; margin-bottom:12px; }
    .capa-cor { display:inline-block; color:#fff; font-weight:bold; font-size:12pt; padding:3px 10px; border-radius:3px; background-color:{{ $semaforo['hex'] }}; }
    .capa-nome { font-size:15pt; font-weight:bold; color:#111827; margin-top:6px; }
    .capa-doc { font-size:11pt; color:#374151; }
    .achados li { margin:0 0 3px 16px; font-size:11pt; }
    .gatilho { font-size:10pt; margin-bottom:2px; }
    .leitura p { margin-bottom:7px; font-size:11pt; text-align:justify; }
    .proc-num { font-family:"DejaVu Sans Mono", monospace; font-size:9pt; }
    .aviso { border:1px solid #f59e0b; background:#fffbeb; color:#78350f; padding:5px 7px; font-size:10pt; margin:4px 0 6px; }
    .privada { border:1px dashed #9ca3af; padding:8px 10px; }
    .tag-privada { display:inline-block; background-color:#4b5563; color:#fff; font-size:9pt; font-weight:bold; padding:1px 6px; border-radius:3px; }
    h3.sub { font-size:11pt; font-weight:bold; margin:8px 0 3px; color:#1f2937; }
</style>
@endpush

@section('conteudo')
@php
    $badge = fn (string $s) => \App\Services\Relatorios\MontarRelatorio::badge($s);
@endphp

{{-- 1. Capa: semáforo, gatilhos e achados --}}
<div class="capa-semaforo">
    <span class="capa-cor">{{ $semaforo['rotulo'] }}</span>
    <div class="capa-nome">{{ $alvo['nome'] ?: 'Nome não identificado' }}</div>
    <div class="capa-doc">
        {{ $alvo['tipo_pessoa'] === 'PF' ? 'CPF' : 'CNPJ' }} <span class="pdf-documento">{{ $alvo['documento'] }}</span>
        @if(!empty($alvo['ufs'])) · UFs consultadas: {{ implode(', ', $alvo['ufs']) }} @endif
    </div>
    <div class="small muted" style="margin-top:3px;">Emitido em {{ $emitidoEm }} · Finalidade declarada: {{ $alvo['finalidade'] }}</div>
</div>

<div class="secao">
    <div class="secao-header">Principais achados</div>
    <div class="secao-body">
        <ul class="achados">
            @foreach($achados as $achado)
                <li>{{ $achado }}</li>
            @endforeach
        </ul>
        @if(!empty($semaforo['gatilhos']))
            <div class="small muted" style="margin-top:6px;">A classificação é feita por regra. Acenderam a cor:</div>
            @foreach($semaforo['gatilhos'] as $g)
                <div class="gatilho"><span class="badge" style="background-color:{{ \App\Services\Relatorios\Semaforo::hex($g['cor']) }}">{{ \App\Services\Relatorios\Semaforo::rotulo($g['cor']) }}</span> {{ $g['texto'] }}</div>
            @endforeach
        @endif
    </div>
</div>

{{-- 2. Leitura escrita --}}
<div class="secao">
    <div class="secao-header">Leitura <span class="meta">{{ $leitura['origem'] === 'ia' ? 'redigida com apoio de IA sobre os fatos abaixo' : 'redigida por regra a partir dos achados' }}</span></div>
    <div class="secao-body leitura">
        @foreach(preg_split('/\n\s*\n/', trim($leitura['texto'])) as $paragrafo)
            <p>{{ $paragrafo }}</p>
        @endforeach
    </div>
</div>

{{-- 3. Identificação e vínculos --}}
<div class="secao">
    <div class="secao-header">Identificação</div>
    <div class="secao-body">
        <table class="ident">
            @foreach(array_chunk($identificacao, 2, true) as $par)
                <tr>
                    @foreach($par as $rotulo => $valor)
                        <td><div class="ident-k">{{ $rotulo }}</div><div class="ident-v">{{ is_array($valor) ? implode('; ', $valor) : $valor }}</div></td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    </div>
</div>

<div class="secao">
    <div class="secao-header">{{ $alvo['tipo_pessoa'] === 'PF' ? 'Empresas em que é sócio' : 'Sócios e administradores' }} <span class="meta">{{ count($vinculos) }}</span></div>
    <div class="secao-body">
        @if(empty($vinculos))
            <div class="muted small">Nenhum vínculo societário encontrado na base da Receita Federal.</div>
        @else
            <table class="table">
                <thead><tr><th style="width:42%">Nome</th><th style="width:22%">Documento</th><th>Qualificação</th><th style="width:14%">Desde</th></tr></thead>
                <tbody>
                @foreach($vinculos as $v)
                    <tr><td>{{ $v['nome'] }}</td><td>{{ $v['documento'] }}</td><td>{{ $v['qualificacao'] }}@if(!empty($v['situacao'])) · {{ $v['situacao'] }}@endif</td><td>{{ $v['desde'] }}</td></tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>

{{-- 4. Certidões --}}
<div class="secao">
    <div class="secao-header">Certidões <span class="meta">{{ count($certidoes) }}</span></div>
    <div class="secao-body">
        <table class="table">
            <thead><tr><th style="width:40%">Certidão</th><th style="width:8%">UF</th><th style="width:17%">Resultado</th><th>Status na origem</th><th style="width:13%">Comprovante</th></tr></thead>
            <tbody>
            @foreach($certidoes as $c)
                @php [$rot, $hex] = $badge($c['situacao']); @endphp
                <tr>
                    <td>{{ $c['rotulo'] }}</td>
                    <td>{{ in_array($c['grupo'], ['tj_civel', 'tj_criminal', 'tj_falencia'], true) || in_array($c['chave'], ['cnd_estadual', 'cnd_municipal'], true) ? $c['uf'] : '—' }}</td>
                    <td><span class="badge" style="background-color:{{ $hex }}">{{ $rot }}</span></td>
                    <td class="small">{{ $c['status_texto'] ?? ($c['motivo_exclusao'] ?? '—') }}@if(!empty($c['bloco']['emissao_data'])) · emitida em {{ $c['bloco']['emissao_data'] }}@endif @if(!empty($c['bloco']['certidao_codigo'])) · código {{ $c['bloco']['certidao_codigo'] }}@endif</td>
                    <td class="small">{{ $c['comprovante'] ? 'Arquivado' : '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @if(collect($certidoes)->contains(fn ($c) => ($c['status_texto'] ?? null) === \App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO))
            <div class="aviso">Certidões “Em andamento” foram pedidas ao tribunal, que emite depois (de horas a alguns dias úteis). O resultado chega em Consultas e não está avaliado neste relatório; por isso a pesquisa processual daquele tribunal foi feita.</div>
        @endif
        <div class="small muted" style="margin-top:4px;">Os comprovantes arquivados ficam em Meus Arquivos da conta que pediu o relatório.</div>
    </div>
</div>

{{-- 5. Processos --}}
<div class="secao">
    <div class="secao-header">Processos <span class="meta">{{ array_sum(array_column($processos, 'total')) }} listados</span></div>
    <div class="secao-body">
        @if(empty($processos))
            <div class="muted small">A pesquisa processual roda nos tribunais cuja certidão não saiu negativa e nas UFs sem certidão online. Nenhum tribunal precisou dela neste relatório.</div>
        @endif
        @foreach($processos as $p)
            <h3 class="sub">{{ $p['rotulo'] }} @if($p['uf'])({{ $p['uf'] }})@endif — {{ $p['total'] }} {{ $p['total'] === 1 ? 'processo' : 'processos' }}</h3>
            @if($p['aviso'])
                <div class="aviso">{{ $p['aviso'] }}</div>
            @endif
            @if($p['situacao'] === 'nao_respondeu')
                <div class="small muted">O tribunal não respondeu a tempo.</div>
            @elseif(empty($p['mostrados']))
                <div class="small muted">Nenhum processo encontrado.</div>
            @else
                <table class="table">
                    <thead><tr><th style="width:27%">Número</th><th style="width:33%">Classe e assunto</th><th style="width:14%">Distribuição</th><th style="width:12%">Valor</th><th>Local</th></tr></thead>
                    <tbody>
                    @foreach($p['mostrados'] as $proc)
                        <tr>
                            <td class="proc-num">{{ $proc['numero'] }}</td>
                            <td>{{ $proc['classe'] }}@if($proc['assunto'] !== '')<br><span class="small muted">{{ $proc['assunto'] }}</span>@endif @if($proc['partes'] !== '')<br><span class="small muted">{{ $proc['partes'] }}</span>@endif</td>
                            <td class="small">{{ $proc['distribuicao'] ?: '—' }}</td>
                            <td class="small">{{ $proc['valor'] ?: '—' }}</td>
                            <td class="small">{{ $proc['local'] ?: '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        @endforeach
    </div>
</div>

{{-- 6. Dívidas e 7. Sanções --}}
@foreach([['Dívidas e protestos', $dividas], ['Sanções e listas restritivas', $sancoes]] as [$titulo, $linhas])
<div class="secao">
    <div class="secao-header">{{ $titulo }}</div>
    <div class="secao-body">
        <table class="table">
            <thead><tr><th style="width:45%">Fonte</th><th style="width:17%">Resultado</th><th>Detalhe</th></tr></thead>
            <tbody>
            @foreach($linhas as $l)
                @php [$rot, $hex] = $badge($l['situacao']); $b = $l['bloco']; @endphp
                <tr>
                    <td>{{ $l['rotulo'] }}</td>
                    <td><span class="badge" style="background-color:{{ $hex }}">{{ $rot }}</span></td>
                    <td class="small">
                        @if(isset($b['total_divida']) && (float) $b['total_divida'] > 0)
                            Total inscrito: R$ {{ number_format((float) $b['total_divida'], 2, ',', '.') }}@if(!empty($b['posicao'])) (posição {{ $b['posicao'] }})@endif ·
                        @endif
                        @if(isset($b['quantidade_titulos']))
                            {{ (int) $b['quantidade_titulos'] }} título(s) protestado(s) ·
                        @endif
                        {{ $l['motivo_exclusao'] ?? ($b['mensagem'] ?? $l['status_texto'] ?? '—') }}
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endforeach

{{-- 8. Base privada --}}
@if($alvo['tipo_pessoa'] === 'PF')
<div class="secao">
    <div class="secao-header">Base privada <span class="meta">{{ $rotuloPrivada }}</span></div>
    <div class="secao-body privada">
        <span class="tag-privada">{{ $rotuloPrivada }}</span>
        <div class="small muted" style="margin:4px 0 6px;">Dados agregados de fonte não oficial, usados para localizar a pessoa e conferidos com a Receita Federal quando possível. Não pesam na classificação de risco.</div>
        @if(empty($privada))
            <div class="small muted">A base privada não devolveu dados para este CPF.</div>
        @else
            @foreach($privada as $rotulo => $valor)
                <div><span class="ident-k">{{ $rotulo }}:</span> {{ is_array($valor) ? implode(' | ', $valor) : $valor }}</div>
            @endforeach
        @endif
    </div>
</div>
@endif

{{-- 9. O que não foi possível verificar --}}
<div class="secao">
    <div class="secao-header">Fontes que não responderam ou não foram consultadas</div>
    <div class="secao-body">
        @if(empty($nao_responderam) && empty($nao_consultadas) && empty($ufs_sem_cobertura))
            <div class="small muted">Todas as fontes pedidas responderam.</div>
        @endif
        @if(!empty($nao_responderam))
            <div class="small" style="margin-bottom:4px;"><strong>Não responderam a tempo:</strong> {{ implode('; ', array_map(fn ($l) => $l['rotulo'].($l['uf'] ? ' ('.$l['uf'].')' : ''), $nao_responderam)) }}.</div>
        @endif
        @foreach($nao_consultadas as $l)
            <div class="small">{{ $l['rotulo'] }}@if(!empty($l['uf'])) ({{ $l['uf'] }})@endif: {{ $l['motivo_exclusao'] ?? 'não se aplica a este alvo' }}</div>
        @endforeach
        @if(!empty($ufs_sem_cobertura))
            <div class="small" style="margin-top:4px;"><strong>UFs sem cobertura online do Tribunal de Justiça:</strong> {{ implode(', ', $ufs_sem_cobertura) }}.</div>
        @endif
    </div>
</div>

{{-- 10. Metodologia --}}
<div class="secao">
    <div class="secao-header">Metodologia e limites</div>
    <div class="secao-body small">
        <p style="margin-bottom:5px;">Este relatório reúne consultas automáticas a fontes oficiais feitas em {{ $emitidoEm }}. Cada resultado indica a fonte e, quando a origem emite documento, o comprovante foi arquivado na conta.</p>
        <p style="margin-bottom:5px;">A classificação de risco segue regra fixa: sanção, falência ou recuperação judicial, situação cadastral irregular e certidão criminal positiva indicam alto risco; processos, protestos, dívida ativa, certidões positivas ou sem veredito e fontes que não responderam indicam atenção. Dados da base privada não entram na classificação.</p>
        <p style="margin-bottom:5px;">A pesquisa processual roda nos tribunais cuja certidão não saiu negativa e nas UFs sem certidão online, até {{ (int) config('relatorios.paginas_max_por_tribunal', 20) }} páginas por tribunal.</p>
        <p>Ausência de registro significa ausência na base consultada, na data da consulta. Homônimos e atualizações posteriores podem alterar o resultado; confira os comprovantes antes de decisões relevantes.</p>
    </div>
</div>
@endsection
