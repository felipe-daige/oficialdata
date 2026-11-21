{{-- Capa de parecer do dossiê de UM alvo (participante ou cliente). O selo é o Score de Risco com a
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
        'rotulo' => 'SCORE DE RISCO',
        // O selo tem altura fixa até a ficha: valor em 1 linha. O rótulo longo do inconclusivo
        // quebrava em 2 e jogava o resumo por baixo do traço; a ressalva desce para o resumo.
        'valor' => $cls === 'inconclusivo' ? 'Sem apontamentos' : $rotuloScore,
        'resumo' => ($cls === 'inconclusivo' ? 'No que foi consultado · ' : '')
            .(isset($score['score_total']) && $score['score_total'] !== null && $cls !== 'inconclusivo' ? 'Pontuação '.$score['score_total'].' de 100 · ' : '')
            .count((array) ($score['cobertura']['eixos_cobertos'] ?? [])).' de '.(count(\App\Services\Risco\Eixo::TODOS) - 1).' eixos cobertos',
        'fundo' => $fundo,
        'texto' => $texto,
    ],
    'meta' => array_filter([
        'Emitido em' => \App\Support\HoraBr::agora(),
        'Situação cadastral' => $alvo->situacao_cadastral ?: null,
        'UF' => $alvo->uf ?: null,
    ]),
])
