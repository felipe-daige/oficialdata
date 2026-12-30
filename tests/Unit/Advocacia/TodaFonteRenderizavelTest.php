<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Contracts\FonteCertidaoDireta;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Support\Consultas\FontesRetiradas;

/**
 * Chave do CARD em que cada fonte registrada aparece. Só o caminho direto que apenas CONFERE
 * (`FonteCertidaoDireta` com `protocoloPronto()` falso) entrega no card da vendida: o pedido é do produto
 * e o motor grava o bloco sob a chave vendida. Direta que protocola ou roda na etapa 1 grava sob a
 * própria chave, e tem de estar na ORDEM e nas siglas como qualquer fonte.
 */
$cardDaFonte = function (string $chave): string {
    $vendida = array_search($chave, CaminhoDiretoResolver::CAMINHOS_DIRETOS, true);
    $fonte = app(FonteRegistry::class)->get($chave);

    return $vendida !== false && $fonte instanceof FonteCertidaoDireta && ! $fonte->protocoloPronto()
        ? $vendida
        : $chave;
};

/**
 * Fonte que só existe dentro de um produto composto (`FonteForaDoCatalogo`: a CEAT por TRT da busca
 * nacional da API) não tem card nem linha na tabela da tela: quem a entrega é o resultado da busca
 * nacional, com formato próprio. Fica fora dos dois guards abaixo, derivado pela interface.
 */
$noCatalogo = fn (string $chave): bool => ! app(FonteRegistry::class)->get($chave) instanceof \App\Services\Consultas\Contracts\FonteForaDoCatalogo;

/**
 * Guard contra o bug do lote 275 (2026-07-30): 10 fontes foram escritas, registradas, precificadas e
 * **vendidas** — CEPIM, leniência e CEAF por mais de um dia — enquanto o detalhe do resultado não
 * mostrava nada. O dado estava certo no banco; faltava a chave em `ResultadoDetalhePresenter::ORDEM`,
 * e o loop de render percorre SÓ aquela constante, descartando chave desconhecida em silêncio.
 *
 * É a pior falha possível numa fonte paga: cobra, guarda, e não entrega. Este teste faz o registry
 * ser a autoridade — plugar fonte nova sem torná-la renderizável passa a quebrar a suíte.
 */
test('toda fonte registrada é renderizável no detalhe do resultado', function () use ($cardDaFonte, $noCatalogo) {
    $registry = app(FonteRegistry::class);
    $propriedade = new ReflectionProperty($registry, 'fontes');
    $propriedade->setAccessible(true);

    $registradas = array_values(array_filter(array_keys($propriedade->getValue($registry)), $noCatalogo));
    $ordem = (new ReflectionMethod(ResultadoDetalhePresenter::class, 'ordem'))->invoke(null);

    // `cadastro` e `analise_fiscal` têm card próprio (`blocoCadastro`), fora da ORDEM.
    // Direta que só confere entrega no card da chave vendida, sem duplicar produto.
    $registradas = array_map($cardDaFonte, $registradas);
    $faltando = array_values(array_diff($registradas, $ordem, ['cadastro', 'analise_fiscal']));

    expect($faltando)->toBe([], 'Fontes registradas que NÃO renderizam no detalhe (acrescente em '
        .'ResultadoDetalhePresenter::ORDEM): '.implode(', ', $faltando));
});

test('a ORDEM não tem chave órfã', function () {
    // O inverso: chave na ORDEM sem fonte registrada rende um "não consultada" fantasma quando o
    // plano a lista como esperada.
    $registry = app(FonteRegistry::class);
    $propriedade = new ReflectionProperty($registry, 'fontes');
    $propriedade->setAccessible(true);

    $registradas = array_keys($propriedade->getValue($registry));
    $ordem = (new ReflectionMethod(ResultadoDetalhePresenter::class, 'ordem'))->invoke(null);

    // Fonte retirada da venda continua aqui: os lotes antigos ainda precisam aparecer.
    $orfas = array_values(array_diff($ordem, $registradas, FontesRetiradas::CHAVES));

    expect($orfas)->toBe([], 'Chaves na ORDEM sem fonte registrada: '.implode(', ', $orfas));
});

/**
 * Segundo buraco do mesmo bug, achado em 2026-07-30: a ORDEM governa o CARD do detalhe, mas a
 * FITA de siglas da tabela é governada por duas OUTRAS constantes — `SIGLAS` (fontes com veredito)
 * e `SIGLAS_DADOS` (fontes de cadastro, chip neutro). `blocoStrip` percorre só essas duas. Fonte
 * fora das duas roda, cobra e mostra o card, mas a linha da tabela não exibe etiqueta nenhuma:
 * para quem olha a lista, a consulta paga não aconteceu. O teste acima passava porque só cobre a
 * ORDEM.
 *
 * Estavam nesse estado 10 fontes, todas dormentes atrás do gate (nunca chegaram a cobrar
 * invisíveis): as 4 de imóvel/rural e 6 de certidão/processo.
 *
 * **Este teste NÃO decide QUAL das duas listas.** A herança de classe não é autoridade —
 * `SituacaoFiscalFonte` estende `FonteGovBrInfoSimples` (ramo certidão) e mesmo assim é fonte de
 * DADO, porque quem roteia é o arm do `match` em `blocos()`. Escolher a lista é decisão de
 * semântica (verde afirma regularidade; neutro não), tomada junto com o arm do match. O guard aqui
 * cobre a falha objetiva: estar fora das DUAS = invisível na linha.
 */
test('toda fonte registrada tem sigla na fita da tabela', function () use ($cardDaFonte, $noCatalogo) {
    $registry = app(FonteRegistry::class);
    $propriedade = new ReflectionProperty($registry, 'fontes');
    $propriedade->setAccessible(true);

    $reflexao = new ReflectionClass(ResultadoDetalhePresenter::class);
    $comSigla = array_merge(
        array_keys((new ReflectionMethod(ResultadoDetalhePresenter::class, 'siglas'))->invoke(null)),
        array_keys($reflexao->getConstant('SIGLAS_DADOS')),
    );

    // `cadastro` e `analise_fiscal` alimentam o card próprio do cadastro, não a fita.
    $registradas = array_diff(array_filter(array_keys($propriedade->getValue($registry)), $noCatalogo), ['cadastro', 'analise_fiscal']);

    $registradas = array_map($cardDaFonte, $registradas);
    $faltando = array_values(array_diff($registradas, $comSigla));

    expect($faltando)->toBe([], 'Fontes sem sigla na fita da tabela — rodam e cobram, mas a linha '
        .'do resultado não mostra que foram consultadas. Acrescente em SIGLAS (tem veredito) ou '
        .'SIGLAS_DADOS (cadastro, chip neutro): '.implode(', ', $faltando));
});

test('nenhuma sigla aponta para fonte inexistente', function () {
    $registry = app(FonteRegistry::class);
    $propriedade = new ReflectionProperty($registry, 'fontes');
    $propriedade->setAccessible(true);

    $reflexao = new ReflectionClass(ResultadoDetalhePresenter::class);
    $registradas = array_keys($propriedade->getValue($registry));

    $orfas = array_values(array_diff(
        array_merge(
            array_keys($reflexao->getConstant('SIGLAS')),
            array_keys($reflexao->getConstant('SIGLAS_DADOS')),
        ),
        $registradas,
        FontesRetiradas::CHAVES,
    ));

    expect($orfas)->toBe([], 'Siglas sem fonte registrada: '.implode(', ', $orfas));
});

test('nenhuma fonte aparece nas duas listas de sigla', function () {
    // Estar nas duas = chip duplicado na linha, um com veredito e outro neutro, contradizendo-se.
    $reflexao = new ReflectionClass(ResultadoDetalhePresenter::class);

    $duplicadas = array_values(array_intersect(
        array_keys($reflexao->getConstant('SIGLAS')),
        array_keys($reflexao->getConstant('SIGLAS_DADOS')),
    ));

    expect($duplicadas)->toBe([], 'Fontes em SIGLAS e SIGLAS_DADOS ao mesmo tempo: '.implode(', ', $duplicadas));
});
