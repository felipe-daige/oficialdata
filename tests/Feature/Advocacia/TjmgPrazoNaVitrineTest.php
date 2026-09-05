<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;

/**
 * O que este arquivo guarda: a tela do TJMG dizia "na maioria das vezes emitida na hora" e parava
 * aí. O caminho lento existe e não era anunciado em lugar nenhum ANTES da compra — e ele não é
 * "48 horas", são 2 DIAS ÚTEIS que o servidor ainda pode prorrogar. Pedido de sexta vence na terça.
 *
 * O número já morava em `rpa.tjmg.prazo_dias_uteis`, cujo próprio comentário dizia ser "o prazo que
 * a TELA promete antes da compra" — mas nada na tela o lia. Os testes abaixo existem para que ele
 * continue sendo UM número: mudar o env muda a vitrine junto, sem ninguém precisar lembrar.
 */
it('anuncia o prazo do TJMG antes da compra, nas duas naturezas', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);

    foreach (['certidao_tjmg_civel', 'certidao_tjmg_criminal'] as $chave) {
        $prazo = collect($catalogo->especificidades($chave))
            ->first(fn (array $e) => str_contains($e['rotulo'], 'Prazo'));

        expect($prazo)->not->toBeNull("A fonte {$chave} não anuncia prazo nenhum na vitrine.");

        // O chip do rodapé do card corta em ~20 caracteres: acima disso sai reticências justamente
        // na parte que informa.
        expect(mb_strlen($prazo['rotulo']))->toBeLessThanOrEqual(20);

        // 🔴 "dias úteis", nunca "horas". A cartilha da Corregedoria manda o sistema calcular em
        // DIAS ÚTEIS, e prometer 48h num pedido de sexta seria mentir na tela de cobrança.
        expect($prazo['texto'])->toContain('DIAS ÚTEIS')
            ->and($prazo['texto'])->not->toContain('48 horas')
            ->and($prazo['texto'])->not->toContain('48h');

        // O ramo que a automação NÃO fecha precisa estar dito antes de o dinheiro sair: o tribunal
        // pode exigir comparecimento ao Fórum com os documentos do consultado.
        expect($prazo['texto'])->toContain('Fórum')
            ->and($prazo['texto'])->toContain('volta para o seu saldo');
    }
});

it('a vitrine e o motor leem o MESMO número de dias', function () {
    $dias = (int) config('rpa.tjmg.prazo_dias_uteis');
    $catalogo = app(CatalogoFontesAvulsas::class);

    $prazo = collect($catalogo->especificidades('certidao_tjmg_civel'))
        ->first(fn (array $e) => str_contains($e['rotulo'], 'Prazo'));

    // Dois lugares com o número escrito à mão divergem no dia em que o tribunal mudar o prazo, e o
    // que ficar velho estará mentindo numa tela de cobrança.
    expect($prazo['rotulo'])->toContain((string) $dias)
        ->and($prazo['texto'])->toContain($dias.' DIAS ÚTEIS')
        ->and(config('advocacia.catalogo_fontes.certidao_tjmg_civel.descricao'))->toContain("até {$dias} dias úteis");
});

it('a pesquisa processual do TJMG não desaconselha a certidão que a plataforma vende', function () {
    // A frase era verdadeira até 2026-08-27 ("não existe certidão cível ou criminal estadual de MG
    // disponível") e virou o pior tipo de texto de vitrine quando as duas entraram no catálogo: o
    // que nega o produto vendido na mesma tela.
    $texto = (string) config('advocacia.catalogo_fontes.tjmg_processos.especificidades.0.texto');

    expect($texto)->not->toContain('Não existe certidão')
        ->and($texto)->toContain('outras consultas do catálogo');
});
