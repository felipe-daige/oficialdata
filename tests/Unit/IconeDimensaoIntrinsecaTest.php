<?php

/**
 * Ícone sem dimensão intrínseca pisca gigante antes do CSS chegar.
 *
 * Medido em Chrome real (2026-10-27, CSS servido com 600ms de atraso): um `<svg viewBox="0 0 24 24">`
 * sem `width`/`height`, cujo tamanho só existe numa folha de estilo, é pintado a **884×884px** e só
 * então encolhe para os 16/20px da regra. Dois caminhos levam lá, e os dois existem no produto:
 *
 *   1. `<link rel="stylesheet">` no FIM do `<body>` (ex.: `admin-console.css` em `app.blade.php`) —
 *      tudo que está acima dele já pintou quando o CSS chega. Acontece no F5.
 *   2. `app.innerHTML = html` do SPA: `<link>` injetado por innerHTML não segura pintura nenhuma.
 *      Acontece em toda navegação para uma das views que trazem o próprio CSS no corpo.
 *
 * (`<link>` ANTES do markup, no corpo, não pisca: ali o parser do Chrome segura. Conferido.)
 *
 * A rede é a dimensão no próprio markup — o mesmo que `x-brand-lockup` já faz com o PNG da marca.
 * O CSS continua autoritativo: `width="20"` perde para qualquer regra de largura.
 */
it('não deixa ícone sem width/height depender de CSS que chega tarde', function () {
    $raiz = dirname(__DIR__, 2);

    // Folhas que o `<head>` do layout autenticado carrega: essas bloqueiam a pintura e não piscam.
    $noHead = ['aviso-cadastro.css', 'layout-canonico.css', 'rede-oficial.css',
        'processos-acompanhamento.css', 'tipografia.css'];

    // classe -> folha que a dimensiona, só entre as que chegam tarde.
    $dimensionadasTarde = [];
    foreach (glob($raiz.'/public/css/*.css') as $css) {
        $arquivo = basename($css);
        if (in_array($arquivo, $noHead, true)) {
            continue;
        }
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', (string) file_get_contents($css), $regras, PREG_SET_ORDER);
        foreach ($regras as [, $seletor, $corpo]) {
            if (! preg_match('/\b(width|height)\s*:/i', $corpo)) {
                continue;
            }
            preg_match_all('/\.([a-zA-Z0-9_-]+)/', $seletor, $classes);
            foreach ($classes[1] as $classe) {
                $dimensionadasTarde[$classe] = $arquivo;
            }
        }
    }

    // Canário: o detector precisa acusar um caso sabidamente ruim, senão a asserção não prova nada.
    $classeCanario = array_key_first($dimensionadasTarde);
    expect(semDimensao('<svg class="'.$classeCanario.'" viewBox="0 0 24 24"></svg>', $dimensionadasTarde, []))
        ->toBeTrue('o detector parou de reconhecer ícone sem dimensão — o teste viraria sempre-verde');

    $faltando = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz.'/resources/views'));
    foreach ($it as $arquivo) {
        if (! str_ends_with($arquivo->getFilename(), '.blade.php')) {
            continue;
        }
        $caminho = $arquivo->getPathname();
        if (str_contains($caminho, '/landing_page/') || str_contains($caminho, '/_arquivo/')) {
            continue;
        }
        $texto = (string) file_get_contents($caminho);

        // `<style>` da própria view viaja junto no innerHTML e vale na hora — não pisca.
        preg_match_all('/<style[^>]*>(.*?)<\/style>/s', $texto, $estilos);
        preg_match_all('/\.([a-zA-Z0-9_-]+)/', implode(' ', $estilos[1]), $local);

        preg_match_all('/<svg[^>]*>/', $texto, $tags);
        foreach ($tags[0] as $tag) {
            if (semDimensao($tag, $dimensionadasTarde, $local[1])) {
                $relativo = str_replace($raiz.'/', '', $caminho);
                $faltando[$relativo] = ($faltando[$relativo] ?? 0) + 1;
            }
        }
    }

    expect($faltando)->toBe([], 'ícones sem width/height dependendo de CSS tardio: '.json_encode($faltando));
});

function semDimensao(string $tag, array $dimensionadasTarde, array $classesLocais): bool
{
    if (preg_match('/\s(width|height)=/', $tag)) {
        return false;
    }

    // Classe de tamanho do Tailwind (`w-5 h-5`) vem do bundle do `<head>`.
    if (preg_match('/class="[^"]*\b[wh]-\d/', $tag)) {
        return false;
    }

    if (! preg_match('/class="([^"]*)"/', $tag, $m)) {
        return false;
    }

    foreach (preg_split('/\s+/', trim($m[1])) ?: [] as $classe) {
        if (in_array($classe, $classesLocais, true)) {
            return false;
        }
    }

    foreach (preg_split('/\s+/', trim($m[1])) ?: [] as $classe) {
        if (isset($dimensionadasTarde[$classe])) {
            return true;
        }
    }

    return false;
}
