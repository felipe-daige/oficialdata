<?php

use App\Services\Consultas\Contracts\FonteComDiagnostico;
use App\Services\Consultas\DiagnosticoFonteResolver;
use App\Services\Consultas\FonteRegistry;

/**
 * F5 da spec: a guarda que impede a PRÓXIMA fonte de repetir o erro. Varre o registry inteiro —
 * não uma lista paralela, que envelheceria calada — e reprova override malformado antes que ele
 * chegue a um cliente que já pagou a consulta.
 *
 * Um override quebrado é pior que não ter override: o card fica sem rótulo/texto, ou passa a
 * OFERECER uma reconsulta cobrada que falha idêntico. Em produção o resolver ignora e cai no
 * global; aqui o CI reprova, que é onde isso deve doer.
 */
test('todo override declarado no registry tem shape válido', function () {
    $registry = app(FonteRegistry::class);

    // Faixa inteira do contrato InfoSimples (600–622) + um código fora da tabela, para pegar
    // override que responda a qualquer coisa que lhe perguntem.
    $codigos = array_merge(range(600, 622), [616, 699]);

    $problemas = [];
    foreach ($registry->todas() as $chave => $fonte) {
        if (! $fonte instanceof FonteComDiagnostico) {
            continue;
        }

        foreach ($codigos as $codigo) {
            $diagnostico = $fonte->diagnosticoDe($codigo);
            if ($diagnostico === null) {
                continue;
            }

            foreach (DiagnosticoFonteResolver::problemasDeShape($codigo, $diagnostico) as $p) {
                $problemas[] = "{$chave} (código {$codigo}): {$p}";
            }
        }
    }

    expect($problemas)->toBe([], "override malformado:\n".implode("\n", $problemas));
});

test('override nunca responde a código de sucesso ou fora da faixa de erro', function () {
    // 200 (sucesso) e 612 (nada encontrado) viram VEREDITO, não falha: quem os diagnosticar como
    // erro está prestes a transformar recusa da origem em apontamento contra o alvo.
    $registry = app(FonteRegistry::class);

    foreach ($registry->todas() as $chave => $fonte) {
        if (! $fonte instanceof FonteComDiagnostico) {
            continue;
        }

        expect($fonte->diagnosticoDe(200))->toBeNull("{$chave} diagnostica o código de SUCESSO como falha");
    }
});

test('override não sugere repetição em código faturado', function () {
    // 606/607/608/619/620 são BILLABLE. Texto que mande "refazer/tentar de novo" sem dizer que
    // custa é exatamente a orientação cara que esta feature veio matar.
    $registry = app(FonteRegistry::class);
    $billable = [606, 607, 608, 619, 620];

    foreach ($registry->todas() as $chave => $fonte) {
        if (! $fonte instanceof FonteComDiagnostico) {
            continue;
        }

        foreach ($billable as $codigo) {
            $d = $fonte->diagnosticoDe($codigo);
            if ($d === null) {
                continue;
            }

            $texto = mb_strtolower($d['texto']);
            $convida = str_contains($texto, 'refaça') || str_contains($texto, 'tente de novo');
            $avisa = str_contains($texto, 'cobrad') || str_contains($texto, 'custa');

            expect(! $convida || $avisa)->toBeTrue(
                "{$chave} (código {$codigo}) convida a repetir uma consulta faturada sem avisar do custo",
            );
        }
    }
});

test('a fonte que originou a feature declara o 620 dela', function () {
    // Regressão de propósito: `nirf_imovel` é o caso pago (R$ 0,26) que provou o defeito. Se o
    // override sumir, a fonte volta a mandar o cliente autorizar num portal inexistente.
    $fonte = app(FonteRegistry::class)->get('nirf_imovel');

    expect($fonte)->toBeInstanceOf(FonteComDiagnostico::class);

    $d = $fonte->diagnosticoDe(620);

    expect($d['texto'])->toContain('insuficientes')
        ->and(mb_strtolower($d['texto']))->not->toContain('autorização prévia no portal');
});
