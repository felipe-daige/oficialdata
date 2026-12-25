<?php

use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;

// A Prévia do catálogo do Estúdio lê public/js/estudio-exemplos.js. Toda fonte que o catálogo
// pode mostrar tem exemplo, e nenhum exemplo sobra de fonte que saiu.
function exemplosEstudio(): array
{
    $js = file_get_contents(public_path('js/estudio-exemplos.js'));
    $json = trim(substr($js, strpos($js, 'window.estudioExemplos=') + strlen('window.estudioExemplos=')));

    return json_decode(rtrim($json, ';'), true, 512, JSON_THROW_ON_ERROR);
}

function chavesCatalogoEstudio(): array
{
    // Admin vê também as fontes em beta, que o catálogo do Estúdio mostra a ele.
    $user = User::factory()->create();
    $user->forceFill(['is_admin' => true])->save();
    $chaves = ['busca_processual_nacional' => true];
    foreach (['PF', 'PJ'] as $tipo) {
        foreach (app(CatalogoFontesAvulsas::class)->grupos($tipo, $user->id) as $grupo) {
            foreach ($grupo['fontes'] as $fonte) {
                $chaves[$fonte['chave']] = true;
            }
        }
    }

    return array_keys($chaves);
}

it('tem exemplo para cada fonte do catálogo do Estúdio e nenhum a mais', function () {
    $exemplos = array_keys(exemplosEstudio());
    $catalogo = chavesCatalogoEstudio();

    // Fonte com portão próprio (a cadeia dominial) some do catálogo de teste e continua registrada.
    $sobrando = array_filter(array_diff($exemplos, $catalogo), fn ($k) => app(FonteRegistry::class)->get($k) === null);

    expect(array_values(array_diff($catalogo, $exemplos)))->toBe([])
        ->and(array_values($sobrando))->toBe([]);
});

it('escreve os exemplos no formato da tela real, sem travessão', function () {
    foreach (exemplosEstudio() as $chave => $exemplo) {
        expect(array_intersect(array_keys($exemplo), ['title', 'facts', 'note', 'groups']))->toBe([], $chave);
        if (isset($exemplo['dados'])) {
            expect($exemplo['dados'])->toBeArray($chave);
        } else {
            expect($exemplo['titulo'] ?? null)->toBeString($chave)
                ->and($exemplo['campos'] ?? null)->toBeArray($chave)
                ->and($exemplo['nota'] ?? null)->toBeString($chave);
        }
        expect(json_encode($exemplo, JSON_UNESCAPED_UNICODE))->not->toContain('—', $chave);
    }
});

it('mostra nos processos só o tribunal ou órgão da própria fonte', function () {
    foreach (exemplosEstudio() as $chave => $exemplo) {
        if ($chave === 'busca_processual_nacional') {
            continue;
        }
        $semPrefixo = str_replace('_', '', preg_replace('/^pdpj_processos_/', '', $chave));
        foreach (['dados', 'pj'] as $variante) {
            foreach ($exemplo[$variante]['detalhe']['processos'] ?? [] as $processo) {
                $sigla = strtolower((string) ($processo['tribunal'] ?? ''));
                expect(str_starts_with($semPrefixo, $sigla))->toBeTrue("{$chave} mostra {$processo['tribunal']}");
            }
        }
    }
});

/** CPF ou CNPJ numérico com os dígitos verificadores certos: poderia ser de alguém. */
function exemploDocumentoValido(string $numero): bool
{
    $d = array_map('intval', str_split($numero));
    if (count(array_unique($d)) === 1) {
        return false;
    }
    $dv = function (array $base, array $pesos) {
        $soma = 0;
        foreach ($base as $i => $n) {
            $soma += $n * $pesos[$i];
        }
        $r = $soma % 11;

        return $r < 2 ? 0 : 11 - $r;
    };
    if (count($d) === 11) {
        return $dv(array_slice($d, 0, 9), range(10, 2)) === $d[9] && $dv(array_slice($d, 0, 10), range(11, 2)) === $d[10];
    }
    $p1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

    return $dv(array_slice($d, 0, 12), $p1) === $d[12] && $dv(array_slice($d, 0, 13), [6, ...$p1]) === $d[13];
}

/** Número CNJ (NNNNNNN-DD.AAAA.J.TR.OOOO) com dígito verificador certo: poderia existir. */
function exemploCnjValido(string $numero): bool
{
    $base = substr($numero, 0, 7).substr($numero, 9).substr($numero, 7, 2);
    $resto = 0;
    foreach (str_split($base) as $n) {
        $resto = ($resto * 10 + (int) $n) % 97;
    }

    return $resto === 1;
}

it('usa nomes e telefones que se veem fictícios', function () {
    $tudo = mb_strtolower(json_encode(exemplosEstudio(), JSON_UNESCAPED_UNICODE));
    foreach (['teles andrade', 'pedro lima', 'banco do brasil'] as $real) {
        expect($tudo)->not->toContain($real);
    }
    // Telefone de exemplo usa o DDD 00, que não existe.
    preg_match_all('/\((\d{2})\) 9?\d{4}-\d{4}/', $tudo, $fones);
    expect($fones[1])->not->toBeEmpty()->and(array_values(array_diff($fones[1], ['00'])))->toBe([]);
});

it('não usa CPF, CNPJ nem número de processo que possam existir', function () {
    $achados = [];
    $exemplos = exemplosEstudio();
    array_walk_recursive($exemplos, function ($v, $k) use (&$achados) {
        if (! is_string($v)) {
            return;
        }
        preg_match_all('/(?<![\d.\/-])(\d{3}\.\d{3}\.\d{3}-\d{2}|\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2})(?![\d])/', $v, $docs);
        $limpos = array_map(fn ($x) => preg_replace('/\D/', '', $x), $docs[1]);
        if (preg_match('/^\d{11}$|^\d{14}$/', $v)) {
            $limpos[] = $v;
        }
        foreach ($limpos as $doc) {
            if (exemploDocumentoValido($doc)) {
                $achados[] = "documento {$doc}";
            }
        }
        preg_match_all('/(?<!\d)(\d{7})-(\d{2})\.(\d{4})\.(\d)\.(\d{2})\.(\d{4})(?!\d)/', $v, $cnj, PREG_SET_ORDER);
        foreach ($cnj as $m) {
            if (exemploCnjValido($m[1].$m[2].$m[3].$m[4].$m[5].$m[6])) {
                $achados[] = "processo {$m[0]}";
            }
        }
    });

    expect(array_values(array_unique($achados)))->toBe([]);
});
