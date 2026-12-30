<?php

use App\Support\Ficha\FichaDaPessoa;

uses(Tests\TestCase::class);

/*
 * Página Pessoas da Ficha: a lista dos 5 temas (opção C do canvas de 11/12) e o selo da pessoa (canvas de 14/12).
 * Regra pura, sem banco.
 */

function fdpFonte(string $chave, string $tema, string $situacao, ?string $status = null): array
{
    return ['chave' => $chave, 'rotulo' => strtoupper($chave), 'grupo' => 'x', 'tema' => $tema, 'situacao' => $situacao, 'status_texto' => $status];
}

it('os 5 temas saem sempre, na mesma ordem; sem fonte do tema é "não consultado"', function () {
    $temas = FichaDaPessoa::temas([fdpFonte('cndt', 'certidoes', 'negativa')], [], []);

    expect(array_column($temas, 'rotulo'))->toBe(['Processos', 'Protestos', 'Dívidas', 'Certidões', 'Sanções'])
        ->and(array_column($temas, 'icone', 'tema'))->toBe(['processos' => '-', 'protestos' => '-', 'dividas' => '-', 'certidoes' => 'ok', 'sancoes' => '-'])
        ->and($temas[0]['texto'])->toBe('não consultado')
        ->and($temas[3]['texto'])->toBe('1 ok');
});

it('processo de execução ou cobrança pode alcançar o imóvel (✕); outro processo é atenção (!)', function () {
    $fontes = [fdpFonte('tjsp', 'processos', 'positiva')];
    $execucao = FichaDaPessoa::temas($fontes, [['classe' => 'Execução de Título Extrajudicial', 'numero' => '1'], ['classe' => 'Indenização', 'numero' => '2']], []);
    $outro = FichaDaPessoa::temas($fontes, [['classe' => 'Indenização', 'numero' => '2']], []);

    expect($execucao[0])->toMatchArray(['icone' => 'x', 'texto' => '1 pode alcançar o imóvel'])
        ->and($outro[0])->toMatchArray(['icone' => 'atencao', 'texto' => '1 processo'])
        ->and(FichaDaPessoa::temas([fdpFonte('tjsp', 'processos', 'negativa')], [], [])[0])->toMatchArray(['icone' => 'ok', 'texto' => 'nada consta']);
});

it('protesto positivo mostra quantos e o total; dívida positiva é ✕ e sanção é atenção, a conferir', function () {
    $temas = FichaDaPessoa::temas([fdpFonte('protestos', 'protestos', 'positiva'), fdpFonte('pgfn', 'dividas', 'positiva'), fdpFonte('ceis', 'sancoes', 'positiva')], [],
        [['valor' => 12000.0], ['valor' => 4920.0], ['valor' => 1500.0]]);

    expect($temas[1])->toMatchArray(['icone' => 'x', 'texto' => '3 · R$ 18.420,00'])
        ->and($temas[2])->toMatchArray(['icone' => 'x', 'texto' => 'consta'])
        ->and($temas[4])->toMatchArray(['icone' => 'atencao', 'texto' => 'a conferir']);
});

it('fonte que não respondeu, sem positiva, é atenção; não consultada não conta', function () {
    $temas = FichaDaPessoa::temas([fdpFonte('cndt', 'certidoes', 'negativa'), fdpFonte('trf', 'certidoes', 'nao_respondeu'),
        fdpFonte('pgfn', 'dividas', 'nao_consultada')], [], []);

    expect($temas[3])->toMatchArray(['icone' => 'atencao', 'texto' => '1 ok · 1 sem resposta'])
        ->and($temas[2])->toMatchArray(['icone' => '-', 'texto' => 'não consultado']);
});

it('fonte gravada antes do tema (sem a chave) cai no tema pelo grupo', function () {
    $temas = FichaDaPessoa::temas([['chave' => 'protestos', 'rotulo' => 'P', 'grupo' => 'protesto', 'situacao' => 'negativa', 'status_texto' => null]], [], []);

    expect($temas[1]['icone'])->toBe('ok');
});

it('selo: algum ✕ = Pendência; só ! = Atenção; tudo ✓ = Sem pendência; nada = Sem resumo; sem resultado ainda = Consultando', function () {
    $t = fn (array $fontes) => FichaDaPessoa::temas($fontes, [], []);

    expect(FichaDaPessoa::selo($t([fdpFonte('a', 'dividas', 'positiva'), fdpFonte('b', 'certidoes', 'nao_respondeu')]), false)['texto'])->toBe('Pendência')
        ->and(FichaDaPessoa::selo($t([fdpFonte('b', 'certidoes', 'nao_respondeu'), fdpFonte('c', 'certidoes', 'negativa')]), false)['texto'])->toBe('Atenção')
        ->and(FichaDaPessoa::selo($t([fdpFonte('c', 'certidoes', 'negativa')]), false)['texto'])->toBe('Sem pendência')
        ->and(FichaDaPessoa::selo($t([]), false)['texto'])->toBe('Sem resumo')
        ->and(FichaDaPessoa::selo($t([]), true)['texto'])->toBe('Consultando')
        ->and(FichaDaPessoa::selo($t([fdpFonte('a', 'dividas', 'positiva')]), true)['texto'])->toBe('Pendência');
});

it('documento mascarado na tela: CPF e CNPJ', function () {
    expect(FichaDaPessoa::mascarar('11144477735'))->toBe('•••.444.777-••')
        ->and(FichaDaPessoa::mascarar('11222333000181'))->toBe('••.222.333/0001-••');
});

it('a fonte mais nova de cada chave vale; processos juntam sem repetir o número', function () {
    $novo = ['fontes' => [fdpFonte('cndt', 'certidoes', 'positiva')], 'processos' => [['numero' => '1', 'classe' => 'A']], 'protestos' => []];
    $velho = ['fontes' => [fdpFonte('cndt', 'certidoes', 'negativa'), fdpFonte('pgfn', 'dividas', 'negativa')], 'processos' => [['numero' => '1', 'classe' => 'A'], ['numero' => '2', 'classe' => 'B']],
        'protestos' => [['valor' => 1.0]]];

    $j = FichaDaPessoa::juntar([$novo, null, $velho]);

    expect(collect($j['fontes'])->pluck('situacao', 'chave')->all())->toBe(['cndt' => 'positiva', 'pgfn' => 'negativa'])
        ->and(array_column($j['processos'], 'numero'))->toBe(['1', '2'])
        ->and($j['protestos'])->toBe([['valor' => 1.0]]);
});
