{{-- Capa de parecer do dossiê de UM alvo (participante ou cliente). O selo é o score fiscal com a
     cor canônica de risco (`ReportTheme::riscoHex`); "médio" usa o âmbar da marca, como o
     "Atenção" do R1. Espera $alvo (Participante|Cliente), $score, $papel ('PARTICIPANTE'|'CLIENTE'). --}}
@php
    $doc = \App\Support\Documento::normalizar((string) $alvo->documento);
    $ehCpf = strlen($doc) === 11;
    $cls = $score['classificacao'] ?? 'nao_avaliado';
    $rotuloScore = app(\App\Services\RiskScoreService::class)->getLabelClassificacao($cls);
    [$fundo, $texto] = match ($cls) {
        'medio' => [\App\Support\Reports\ParecerPdf::AMBAR, \App\Support\Reports\ParecerPdf::NAVY],
        'baixo', 'alto', 'critico' => [\App\Support\Reports\ReportTheme::riscoHex($cls), '#ffffff'],
        default => ['#e6eaf0', \App\Support\Reports\ParecerPdf::NAVY],
    };
@endphp
@include('reports.partials._capa-parecer', [
    'eyebrow' => 'DOSSIÊ · '.$papel.' · '.($ehCpf ? 'PESSOA FÍSICA' : 'PESSOA JURÍDICA'),
    'nome' => $alvo->razao_social ?: ($alvo->nome_fantasia ?? null) ?: 'Documento '.$alvo->documento,
    'documento' => ($ehCpf ? 'CPF ' : 'CNPJ ').(\App\Support\Documento::formatar($doc) ?? $alvo->documento),
    'selo' => [
        'rotulo' => $ehCpf ? 'SCORE DE CRÉDITO' : 'SCORE FISCAL',
        'valor' => $rotuloScore,
        'resumo' => isset($score['score_total']) && $score['score_total'] !== null ? 'Pontuação '.$score['score_total'].' de 100' : 'Sem consultas suficientes para pontuar',
        'fundo' => $fundo,
        'texto' => $texto,
    ],
    'meta' => array_filter([
        'Emitido em' => \App\Support\HoraBr::agora(),
        'Situação cadastral' => $alvo->situacao_cadastral ?: null,
        'UF' => $alvo->uf ?: null,
    ]),
])
