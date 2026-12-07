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
