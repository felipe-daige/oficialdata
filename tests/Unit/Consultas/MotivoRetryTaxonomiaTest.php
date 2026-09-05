<?php

use App\Services\Consultas\RetryConsultaService;

/**
 * A taxonomia de falha tem dois eixos independentes e ambos precisam estar corretos:
 * DE QUEM é o problema (`responsavel`) e SE adianta repetir (`reconsulta_util`).
 * Errar o segundo custa dinheiro do usuário — vários códigos são faturados e falham idêntico.
 */
test('todo codigo do contrato tem motivo mapeado, nunca so o fallback', function () {
    $service = app(RetryConsultaService::class);

    // Todos os códigos da tabela canônica (docs/provedores/infosimples/README.md), menos os que não
    // chegam aqui: 200 (sucesso), 611/612 (viram veredito, não falha) e 616 (não publicado).
    $codigos = [600, 601, 602, 603, 604, 605, 606, 607, 608, 609, 610, 613, 614, 615, 617, 618, 619, 620, 621, 622];

    foreach ($codigos as $codigo) {
        $motivo = $service->motivoDe($codigo);

        expect($motivo['rotulo'] ?? '')->not->toBe('', "código {$codigo} sem rótulo")
            ->and($motivo['orientacao'] ?? '')->not->toBe('', "código {$codigo} sem orientação")
            ->and($motivo['responsavel'] ?? '')->toBeIn(['origem', 'usuario', 'plataforma', 'provedor']);
    }
});

test('codigo faturado que falha identico nao convida a reconsultar', function () {
    $service = app(RetryConsultaService::class);

    // 606/607 (param ausente/inválido), 608/619 (dados recusados) e 620 (bloqueio na origem) são
    // BILLABLE. Enquanto a causa não muda, repetir só gasta.
    foreach ([606, 607, 608, 619, 620] as $codigo) {
        expect($service->reconsultaUtil($codigo))->toBeFalse("código {$codigo} não deveria oferecer reconsulta");
    }
});

test('falha de configuracao nossa nao e cobrada do usuario em retentativa', function () {
    $service = app(RetryConsultaService::class);

    foreach ([601, 602, 603, 604] as $codigo) {
        $motivo = $service->motivoDe($codigo);

        expect($motivo['responsavel'])->toBe('plataforma')
            ->and($motivo['reconsulta_util'])->toBeFalse();
    }
});

test('falha transitoria da origem continua oferecendo reconsulta', function () {
    $service = app(RetryConsultaService::class);

    foreach ([600, 605, 609, 610, 613, 614, 615, 618] as $codigo) {
        expect($service->reconsultaUtil($codigo))->toBeTrue("código {$codigo} é transitório e deveria permitir reconsulta");
    }
});

test('cada motivo tem icone proprio dentro do mesmo responsavel', function () {
    // Ícone repetido entre motivos de responsáveis diferentes confunde a leitura rápida.
    $motivos = collect(config('consultas.retry.motivos'));

    $porResponsavel = $motivos->groupBy('responsavel');
    foreach ($porResponsavel as $responsavel => $grupo) {
        $icones = $grupo->pluck('icone');
        expect($icones->unique()->count())->toBe(
            $icones->count(),
            "ícone duplicado entre motivos de responsável {$responsavel}",
        );
    }
});
