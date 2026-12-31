<?php

/**
 * Trava da marca nos ícones da RAIZ do `public/`.
 *
 * Estes quatro arquivos não são citados por nenhum HTML nosso: são o FALLBACK que o navegador
 * pede sozinho quando a tela não declara `<link rel="icon">`. É o caso da aba de um documento
 * (PDF/comprovante) aberto pelo app — quem pinta aquela aba é o visualizador do navegador, e ele
 * só tem o /favicon.ico para consultar. Enquanto a imagem Docker serviu os ícones do FiscalDock,
 * era a âncora que aparecia ali (corrigido em 2026-08-25 com bind-mount no serviço `app`).
 *
 * O discriminador é o canto: a marca da OficialData sangra até a borda em navy OPACO, enquanto a
 * âncora legada ficava num círculo com o canto TRANSPARENTE. Comparar hash seria mais frágil —
 * quebraria só de reexportar o ícone.
 */
it('serve os ícones da raiz com a marca da OficialData, não com a âncora do FiscalDock', function () {
    $navy = [0x0B, 0x14, 0x24];

    foreach (['favicon-16x16.png' => 16, 'favicon-32x32.png' => 32, 'apple-touch-icon.png' => 180] as $arquivo => $lado) {
        $caminho = public_path($arquivo);
        expect($caminho)->toBeFile();

        $dim = getimagesize($caminho);
        expect($dim[0])->toBe($lado)
            ->and($dim[1])->toBe($lado);

        $im = imagecreatefrompng($caminho);
        $cor = imagecolorat($im, 0, 0);

        $alpha = ($cor >> 24) & 0x7F;
        $rgb = [($cor >> 16) & 0xFF, ($cor >> 8) & 0xFF, $cor & 0xFF];

        // Canto opaco: a âncora legada tinha alpha 127 (totalmente transparente) aqui.
        expect($alpha)->toBe(0, "canto de {$arquivo} deveria ser opaco");

        foreach ($rgb as $i => $canal) {
            expect(abs($canal - $navy[$i]))->toBeLessThanOrEqual(8, "canto de {$arquivo} fora do navy da marca");
        }
    }

    // O .ico não passa pelo GD: basta provar que existe e que carrega os 3 tamanhos declarados
    // (o cabeçalho ICONDIR guarda a contagem no 3º campo de 16 bits).
    $ico = public_path('favicon.ico');
    expect($ico)->toBeFile();

    $cabecalho = unpack('vreservado/vtipo/vqtd', file_get_contents($ico, false, null, 0, 6));
    expect($cabecalho['tipo'])->toBe(1)
        ->and($cabecalho['qtd'])->toBe(3);
});

it('declara o favicon que acompanha o tema do navegador', function () {
    $html = view('components.favicon')->render();

    expect($html)->toContain('oficialdata-favicon.svg')->toContain('oficialdata-favicon-32.png')
        ->and(file_get_contents(public_path('binary_files/logo/oficialdata-favicon.svg')))
        ->toContain('prefers-color-scheme:dark');

    // A haste do i vazada deixava só o pingo visível na aba escura.
    $im = imagecreatefrompng(public_path('binary_files/logo/oficialdata-favicon-32.png'));
    expect(imagecolorat($im, 16, 20))->toBe(0xFFFFFF);
});
