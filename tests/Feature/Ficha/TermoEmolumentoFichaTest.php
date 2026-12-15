<?php

/*
 * Felipe, 14/12/2026: o valor do cartório se chama emolumento em todo texto da Ficha lido pelo cliente.
 * "Taxa do cartório" e "+ cartório" não voltam. Comentário de código não conta.
 */

it('a Ficha chama o valor do cartório de emolumento, nunca de taxa do cartório', function () {
    $raiz = base_path();
    $arquivos = array_merge(
        glob($raiz.'/resources/views/ficha/{,*/,*/*/}*.blade.php', GLOB_BRACE),
        glob($raiz.'/app/Support/Ficha/*.php'),
        glob($raiz.'/app/Notifications/Ficha/*.php'),
        glob($raiz.'/public/js/ficha-*.js'),
    );
    $proibido = '/taxa\s+d[oa]s?\s+cart[óo]rios?|taxa\s+de\s+cart[óo]rio|\+\s*cart[óo]rio\b|cart[óo]rio\s+à\s+parte|valor\s+dos\s+cart[óo]rios/iu';

    $achados = [];
    foreach ($arquivos as $arquivo) {
        foreach (file($arquivo) as $n => $linha) {
            $codigo = trim($linha);
            if (str_starts_with($codigo, '//') || str_starts_with($codigo, '*') || str_starts_with($codigo, '/*') || str_starts_with($codigo, '{{--')) {
                continue;
            }
            if (preg_match($proibido, $linha)) {
                $achados[] = str_replace($raiz.'/', '', $arquivo).':'.($n + 1);
            }
        }
    }

    expect($achados)->toBe([]);
});
