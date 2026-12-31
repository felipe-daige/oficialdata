<?php

use App\Support\Egresso\CadeiaIncompleta;

/**
 * 🔴 07/12/2026: o intermediário do Prescon (`prescon`) entrou na lista mas NÃO no repositório, porque o
 * `.gitignore` ignora `*.pem` (os anteriores foram adicionados com `git add -f`). Em produção o
 * `bundle()` devolveu `null` e a situação fiscal do imóvel em Itapecerica caiu em `ConnectionException`.
 * Worktree nova sai da `origin/main`: sem o arquivo versionado, este teste falha nela.
 */
it('o intermediário do Prescon monta o bundle', function () {
    expect(CadeiaIncompleta::bundle('prescon'))->not->toBeNull();
});

it('acrescenta o mesmo intermediário R36 do RPA ao bundle do sistema', function () {
    $nome = 'sectigo-public-server-authentication-ca-ov-r36.pem';
    $intermediario = file_get_contents(app_path('Support/Egresso/cadeias/'.$nome));
    expect($intermediario)->toBe(file_get_contents(base_path('docker/rpa/intermediarias/'.$nome)));

    $bundle = CadeiaIncompleta::bundle('funai');
    expect($bundle)->not->toBeNull();
    $conteudo = file_get_contents($bundle);
    expect(substr_count($conteudo, '-----BEGIN CERTIFICATE-----'))->toBeGreaterThan(1)
        ->and(rtrim($conteudo))->toEndWith(rtrim($intermediario));
});
