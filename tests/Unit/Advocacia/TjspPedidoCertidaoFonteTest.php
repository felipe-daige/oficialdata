<?php

use App\Services\Consultas\Fontes\Advocacia\TjspCertidaoCivelSegundoGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspCivelDistribuicaoFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspPedidoCertidaoFonte;

/**
 * A `certidao_tjsp` é a certidão do **eproc**, e a `certidao_tjsp_civel` é a do **SAJ**.
 *
 * 🔴 O arquivo nasceu VAZIO (0 bytes, desde o commit inicial) e assim ficou enquanto a fonte foi
 * desligada em 2026-07-31 e mantida fora da vitrine por um diagnóstico errado — o de que ela
 * duplicava a família `pedido-certidao`. Um teste vazio com nome de teste é pior que teste nenhum:
 * a busca por cobertura acha o arquivo e para. Ver docs/verticais/imobiliaria/anexo-antecessores-sp.md#eproc.
 */
beforeEach(function () {
    config()->set('advocacia.email_solicitante', 'certidoes@oficialdata.com.br');
    config()->set('advocacia.tjsp.finalidade', 'Confirmação');
    config()->set('advocacia.tjsp.pais', 'Brasil');
    config()->set('consultas.govbr.login_cpf', '11144477735');
    config()->set('consultas.govbr.login_senha', 'segredo');
});

$pj = fn () => [
    'tipo_pessoa' => 'PJ', 'documento' => '19131243000197', 'cnpj' => '19131243000197',
    'razao_social' => 'ACME LTDA', 'uf' => 'SP', 'municipio' => 'SÃO PAULO',
];
$pf = fn () => [
    'tipo_pessoa' => 'PF', 'documento' => '11144477735', 'cpf' => '11144477735',
    'nome' => 'FULANO DE TAL',
];

test('o pedido sai com instancia=1 EXPLICITA, em PJ e em PF', function () use ($pj, $pf) {
    // 🔴 O `instancia` é a identidade do produto: `1` = Comarcas/Turmas Recursais, que é o nome
    // que o TJSP dá à certidão do eproc de 1º grau. Deixá-lo implícito (contando com o default da
    // origem) faz o 1º grau depender de uma decisão de terceiro que ninguém observa — e o dia em
    // que o default mudar, o cliente recebe outra certidão sem um erro sequer aparecer.
    expect((new TjspPedidoCertidaoFonte)->params($pj()))->toHaveKey('instancia')
        ->and((new TjspPedidoCertidaoFonte)->params($pj())['instancia'])->toBe('1');

    expect((new TjspPedidoCertidaoFonte)->params($pf()))->toHaveKey('instancia')
        ->and((new TjspPedidoCertidaoFonte)->params($pf())['instancia'])->toBe('1');
});

test('a irma de 2º grau crava instancia=2 e nao e afetada pelo config', function () use ($pj) {
    config()->set('advocacia.tjsp.instancia', '1');

    expect((new TjspCertidaoCivelSegundoGrauFonte)->params($pj())['instancia'])->toBe('2');
});

test('eproc e SAJ sao fontes DIFERENTES: chave, slug e etapa 2 nao colidem', function () {
    $eproc = new TjspPedidoCertidaoFonte;
    $saj = new TjspCivelDistribuicaoFonte;

    // A confusão que manteve a fonte desligada por 6 semanas: as duas foram lidas como o "mesmo
    // documento por caminhos diferentes". São BASES diferentes — o TJSP manda complementar uma
    // com a outra desde 31/03/2025.
    expect($eproc->chave())->toBe('certidao_tjsp')
        ->and($saj->chave())->toBe('certidao_tjsp_civel')
        ->and($eproc->slug())->toBe('tribunal/tjsp/pedido-civel')
        ->and($saj->slug())->toBe('tribunal/tjsp/pedido-certidao')
        ->and($eproc->slugObter([]))->not->toBe($saj->slugObter([]));
});

test('o rotulo de venda distingue eproc de SAJ', function () {
    // Os dois cards ficam lado a lado no grupo "Certidões judiciais". Dois rótulos que só diferem
    // por "de Distribuição" mandam o comprador escolher no escuro — e ele precisa das DUAS.
    $eproc = (string) config('consultas.fonte_nome.certidao_tjsp');
    $saj = (string) config('consultas.fonte_nome.certidao_tjsp_civel');

    expect($eproc)->not->toBe($saj)
        ->and(mb_strtolower($eproc))->toContain('eproc');
});

test('a fonte esta LIBERADA para venda', function () {
    expect((array) config('advocacia.fontes_publicas_liberadas'))->toContain('certidao_tjsp');
});

test('sem credencial do solicitante a fonte fica INDISPONIVEL, nunca cobrando', function () use ($pj) {
    config()->set('consultas.govbr.login_cpf', '');
    config()->set('consultas.govbr.login_senha', '');

    $fonte = new TjspPedidoCertidaoFonte;

    expect($fonte->pronta())->toBeFalse()
        ->and($fonte->aplicavelPara($pj()))->toBeFalse();
});
