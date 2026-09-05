<?php

use App\Services\Consultas\Cartorio\CotacaoRiDigital;

/**
 * O parser da tabela de taxas do serviço CERTIDÃO, contra o HTML REAL do portal.
 *
 * Existe porque o review de `dfb1ab7e` apontou que todo teste de preço mockava a `CotacaoRiDigital`
 * inteira — ou seja, `valorDoTipo()`/`linhasDaTabela()`/`reais()` não tinham nenhuma prova contra
 * markup de verdade, e é justamente esse código que decide **quanto cobrar** e **se dá para vender**.
 *
 * A fixture é um recorte do resultado capturado em Taquaritinga/SP 1º RI em 2026-08-12 — a tabela
 * completa tem 49 linhas (`Tipo × Pedido Por × Prazo × Valor`).
 */
function htmlTaxasCertidao(): string
{
    return file_get_contents(base_path('tests/Fixtures/consultataxas-certidao-taquaritinga.html'));
}

function linhaDoTipoReal(string $tipo): ?array
{
    $m = new ReflectionMethod(CotacaoRiDigital::class, 'linhaDoTipo');
    $m->setAccessible(true);

    return $m->invoke(app(CotacaoRiDigital::class), htmlTaxasCertidao(), $tipo);
}

function valorDoTipoReal(string $tipo): ?float
{
    return linhaDoTipoReal($tipo)['valor'] ?? null;
}

it('lê o preço do inteiro teor pela via da matrícula', function () {
    expect(valorDoTipoReal('Matricula - Inteiro Teor'))->toBe(76.98);
});

it('casa a grafia SEM ACENTO da API contra o rótulo ACENTUADO do portal', function () {
    // A API exige "Matricula - Inteiro Teor"; a tela mostra "Matrícula - Inteiro Teor". Se a
    // normalização de acento sair, a cotação devolve null e a fonte some da vitrine inteira.
    expect(valorDoTipoReal('Matricula - Inteiro Teor'))
        ->toBe(valorDoTipoReal('Matrícula - Inteiro Teor'));
});

it('devolve null em CÁLCULO CARTÓRIO — não é vendável a preço fechado', function () {
    expect(valorDoTipoReal('Vintenaria'))->toBeNull();
});

it('devolve null em INATIVO P/ ESSE CARTÓRIO', function () {
    // Vender o que o cartório não emite é recusa FATURADA.
    expect(valorDoTipoReal('Onus e Alienacoes'))->toBeNull();
});

it('devolve null para tipo que não está na tabela', function () {
    expect(valorDoTipoReal('Certidao Que Nao Existe'))->toBeNull();
});

it('🔴 NÃO cai para a linha de endereço quando a de matrícula está inativa', function () {
    // O caso que o review pegou: o `certid/pedido` só sabe mandar `matricula`. Se o cartório
    // desativa a via da matrícula mas mantém preço na de Endereço, cotar por essa linha fecharia
    // uma venda que o portal recusa — FATURADA. Sem preço na via da matrícula, a resposta certa é
    // null, que deixa a fonte indisponível.
    $html = <<<'HTML'
    <table>
      <tr><td>Tipo de Certidão</td><td>Pedido Por</td><td>Prazo de Resposta</td><td>Valor</td></tr>
      <tr><td>Matrícula - Inteiro Teor</td><td>Matrícula</td><td>4 HORA(S) ÚTIL(EIS)</td><td>INATIVO P/ ESSE CARTÓRIO</td></tr>
      <tr><td>Matrícula - Inteiro Teor</td><td>Endereço</td><td>5 DIA(S) ÚTIL(EIS)</td><td>R$ 76,98</td></tr>
    </table>
    HTML;

    $m = new ReflectionMethod(CotacaoRiDigital::class, 'linhaDoTipo');
    $m->setAccessible(true);

    // A linha de Endereço continua valendo R$ 76,98 na fixture — e mesmo assim não pode ser usada.
    expect($m->invoke(app(CotacaoRiDigital::class), $html, 'Matricula - Inteiro Teor'))->toBeNull();
});

it('lê o PRAZO da mesma linha do preço, e só o da via da matrícula', function () {
    // A tabela publica prazo por tipo E por via: o inteiro teor por matrícula sai em 4 h úteis, o
    // mesmo tipo por endereço em 5 dias. Ler o prazo errado promete ao cliente uma data que o
    // cartório não assumiu.
    expect(linhaDoTipoReal('Matricula - Inteiro Teor')['prazo'])->toContain('4 HORA');
});

it('🔴 devolve prazo null na linha que não tem célula de prazo', function () {
    // Medido em 2026-08-13, na mesma tabela: há linhas com 3 células, sem prazo nenhum
    // (`Convenção de Condomínio` por Nº do Registro do Livro 3, `Ações Reipersecutórias`,
    // `Ônus Reais`). Lendo a 3ª coluna às cegas, o VALOR viraria prazo e a previsão de entrega
    // sairia de "R$ 76,98".
    $html = <<<'HTML'
    <table>
      <tr><td>Tipo de Certidão</td><td>Pedido Por</td><td>Prazo de Resposta</td><td>Valor</td></tr>
      <tr><td>Ônus Reais</td><td>Matrícula</td><td>R$ 76,98</td></tr>
    </table>
    HTML;

    $m = new ReflectionMethod(CotacaoRiDigital::class, 'linhaDoTipo');
    $m->setAccessible(true);

    $linha = $m->invoke(app(CotacaoRiDigital::class), $html, 'Onus Reais');

    expect($linha['valor'])->toBe(76.98)
        ->and($linha['prazo'])->toBeNull();
});
