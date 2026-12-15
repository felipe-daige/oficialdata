<?php

use App\Services\Relatorios\PessoasDaMatricula;

uses(Tests\TestCase::class);

/*
 * Quem a matrícula mostra e o pedido não informou (docs/superpowers/specs/2026-12-14-pessoas-da-matricula-design.md,
 * local). Regra pura: sem banco, sem rede, sem IA.
 */

if (! function_exists('pmCpf')) {
    /** CPF com DV válido a partir dos 9 primeiros dígitos. */
    function pmCpf(string $nove): string
    {
        $d = array_map('intval', str_split($nove));
        foreach ([10, 11] as $peso) {
            $soma = 0;
            foreach ($d as $i => $n) {
                $soma += $n * ($peso - $i);
            }
            $resto = ($soma * 10) % 11;
            $d[] = $resto === 10 ? 0 : $resto;
        }

        return implode('', $d);
    }

    function pmDono(string $nome, ?string $doc, array $extra = []): array
    {
        return array_replace(['nome' => $nome, 'documento' => $doc, 'fracao' => null, 'ato' => 'R.4', 'conjuge' => null, 'regime_bens' => null], $extra);
    }

    function pmPlano(array $donos, array $informados, array $onus = []): array
    {
        return (new PessoasDaMatricula)->planejar(['proprietarios_atuais' => $donos, 'onus_vigentes' => $onus], $informados);
    }
}

beforeEach(function () {
    config()->set('relatorios.imovel.pessoas_matricula_max', 3);
    config()->set('relatorios.imovel.processos_onus_max', 5);
});

it('co-dono não informado entra; o informado não duplica, nem por CPF nem por nome', function () {
    $maria = pmCpf('529982247');
    $pedro = pmCpf('111444777');
    $plano = pmPlano([
        pmDono('MARIA DA SILVA', $maria, ['fracao' => '50%']),
        pmDono('PEDRO LIMA', $pedro, ['fracao' => '50%']),
    ], [['documento' => $maria, 'nome' => 'MARIA DA SILVA']]);

    expect($plano['pessoas'])->toHaveCount(1)
        ->and($plano['pessoas'][0])->toMatchArray(['documento' => $pedro, 'nome' => 'PEDRO LIMA', 'papel' => 'co_dono',
            'vinculo' => '50% do imóvel', 'tipo_pessoa' => 'PF', 'ato' => 'R.4'])
        ->and($plano['fora'])->toBe([]);

    // Dono sem CPF na leitura casa com o vendedor informado pelo nome completo: não vira co-dono nem "sem documento".
    $porNome = pmPlano([pmDono('MARIA DA SILVA', null), pmDono('PEDRO LIMA', $pedro)], [['documento' => $maria, 'nome' => 'Maria da Silva']]);
    expect(array_column($porNome['pessoas'], 'documento'))->toBe([$pedro])
        ->and($porNome['fora'])->toBe([])
        ->and($porNome['pessoas'][0]['vinculo'])->toBe('também é dono');
});

it('cônjuge em comunhão ou sem regime escrito entra; em separação fica fora com separacao_de_bens', function () {
    $maria = pmCpf('529982247');
    $joao = pmCpf('111444777');
    $conjuge = ['nome' => 'JOAO PRADO', 'documento' => $joao, 'documento_ilegivel' => false];
    $informados = [['documento' => $maria, 'nome' => 'MARIA DA SILVA']];

    foreach (['comunhão parcial de bens', 'comunhão universal', null] as $regime) {
        $plano = pmPlano([pmDono('MARIA DA SILVA', $maria, ['conjuge' => $conjuge, 'regime_bens' => $regime])], $informados);
        expect($plano['pessoas'])->toHaveCount(1)
            ->and($plano['pessoas'][0])->toMatchArray(['documento' => $joao, 'papel' => 'conjuge', 'vinculo' => 'cônjuge de MARIA DA SILVA']);
    }

    $separados = pmPlano([pmDono('MARIA DA SILVA', $maria, ['conjuge' => $conjuge, 'regime_bens' => 'separação total de bens'])], $informados);
    expect($separados['pessoas'])->toBe([])
        ->and($separados['fora'])->toHaveCount(1)
        ->and($separados['fora'][0])->toMatchArray(['nome' => 'JOAO PRADO', 'documento' => $joao, 'papel' => 'conjuge', 'motivo' => 'separacao_de_bens']);

    expect(PessoasDaMatricula::consultaConjuge('SEPARAÇÃO OBRIGATÓRIA'))->toBeTrue()
        ->and(PessoasDaMatricula::consultaConjuge(''))->toBeTrue();
});

it('separação obrigatória e legal consultam o cônjuge; convencional e total não', function (?string $regime, bool $consulta) {
    expect(PessoasDaMatricula::consultaConjuge($regime))->toBe($consulta);
})->with([
    'obrigatória' => ['separação obrigatória de bens', true],
    'legal' => ['separação legal de bens', true],
    'total' => ['separação total de bens', false],
    'convencional' => ['separação convencional de bens', false],
    'absoluta' => ['separação absoluta de bens', false],
    'sem regime' => [null, true],
]);

it('modo fiador não consulta o cônjuge de outro dono', function () {
    $joao = pmCpf('529982247');
    $ana = pmCpf('111444777');
    $pedro = pmCpf('123456789');
    $lucia = pmCpf('987654321');
    $donos = [
        pmDono('JOAO FIADOR', $joao, ['fracao' => '50%', 'conjuge' => ['nome' => 'ANA FIADOR', 'documento' => $ana, 'documento_ilegivel' => false], 'regime_bens' => 'comunhão parcial de bens']),
        pmDono('PEDRO IRMAO', $pedro, ['fracao' => '50%', 'conjuge' => ['nome' => 'LUCIA IRMAO', 'documento' => $lucia, 'documento_ilegivel' => false], 'regime_bens' => 'comunhão parcial de bens']),
    ];
    $informados = [['documento' => $joao, 'nome' => 'JOAO FIADOR']];

    $fiador = (new PessoasDaMatricula)->planejar(['proprietarios_atuais' => $donos, 'onus_vigentes' => []], $informados, 'fiador');
    $compra = pmPlano($donos, $informados);

    expect(array_column($fiador['pessoas'], 'documento'))->toBe([$pedro, $ana])
        ->and(array_column($fiador['fora'], 'documento'))->toBe([])
        ->and(array_column($compra['pessoas'], 'documento'))->toBe([$pedro, $ana, $lucia]);
});

it('outorgaConjugal diz se o cônjuge precisa assinar', function (array $dono, ?string $esperado) {
    expect(PessoasDaMatricula::outorgaConjugal($dono))->toBe($esperado);
})->with([
    'casado em comunhão parcial' => [['estado_civil' => 'casado', 'regime_bens' => 'comunhão parcial de bens'], 'exigida'],
    'casado em separação total' => [['estado_civil' => 'casado', 'regime_bens' => 'separação total de bens'], 'dispensada'],
    'casado em separação obrigatória' => [['estado_civil' => 'casada', 'regime_bens' => 'separação obrigatória de bens'], 'exigida'],
    'só o regime escrito' => [['estado_civil' => null, 'regime_bens' => 'comunhão universal de bens'], 'exigida'],
    'só o cônjuge escrito' => [['estado_civil' => null, 'conjuge' => ['nome' => 'ANA', 'documento' => null]], 'exigida'],
    'casado sem regime' => [['estado_civil' => 'casado'], 'exigida'],
    'solteiro' => [['estado_civil' => 'solteiro'], null],
    'viúva' => [['estado_civil' => 'viúva'], null],
    'divorciado' => [['estado_civil' => 'divorciado'], null],
    'separada judicialmente' => [['estado_civil' => 'separada judicialmente'], null],
    'união estável' => [['estado_civil' => 'convivente em união estável'], null],
    'nada escrito' => [[], null],
]);

it('cônjuge que também é proprietário vira um co_dono só, com vínculo "cônjuge de"', function () {
    $maria = pmCpf('529982247');
    $joao = pmCpf('111444777');
    $plano = pmPlano([
        pmDono('MARIA DA SILVA', $maria, ['fracao' => '50%', 'conjuge' => ['nome' => 'JOAO PRADO', 'documento' => $joao, 'documento_ilegivel' => false]]),
        pmDono('JOAO PRADO', $joao, ['fracao' => '50%', 'conjuge' => ['nome' => 'MARIA DA SILVA', 'documento' => $maria, 'documento_ilegivel' => false]]),
    ], [['documento' => $maria, 'nome' => 'MARIA DA SILVA']]);

    expect($plano['pessoas'])->toHaveCount(1)
        ->and($plano['pessoas'][0])->toMatchArray(['documento' => $joao, 'papel' => 'co_dono', 'vinculo' => '50% do imóvel, cônjuge de MARIA DA SILVA'])
        ->and($plano['fora'])->toBe([]);
});

it('pessoa sem CPF válido fica fora com sem_documento e nunca entra por nome', function () {
    $maria = pmCpf('529982247');
    $plano = pmPlano([
        pmDono('MARIA DA SILVA', $maria, ['conjuge' => ['nome' => 'JOAO PRADO', 'documento' => null, 'documento_ilegivel' => true]]),
        pmDono('PEDRO LIMA', null),
        pmDono('ANA COSTA', '12345678900'),
    ], [['documento' => $maria, 'nome' => 'MARIA DA SILVA']]);

    expect($plano['pessoas'])->toBe([])
        ->and(array_column($plano['fora'], 'motivo', 'nome'))->toBe(['PEDRO LIMA' => 'sem_documento', 'ANA COSTA' => 'sem_documento', 'JOAO PRADO' => 'sem_documento'])
        ->and(array_column($plano['fora'], 'documento'))->toBe([null, null, null]);
});

it('3 extras digitados mais 1 achado: o achado fica fora com acima_do_limite', function () {
    $docs = array_map(fn ($n) => pmCpf($n), ['529982247', '111444777', '222333444', '333444555', '444555666']);
    $informados = array_map(fn ($i) => ['documento' => $docs[$i], 'nome' => 'VENDEDOR '.$i], [0, 1, 2, 3]);
    $plano = pmPlano([pmDono('VENDEDOR ZERO', $docs[0]), pmDono('NOVA DONA', $docs[4])], $informados);

    expect($plano['pessoas'])->toBe([])
        ->and($plano['fora'])->toHaveCount(1)
        ->and($plano['fora'][0])->toMatchArray(['nome' => 'NOVA DONA', 'documento' => $docs[4], 'papel' => 'co_dono', 'motivo' => 'acima_do_limite']);

    // Com 1 vendedor só, cabem 3 achados; o 4º sai.
    $muitos = pmPlano([pmDono('VENDEDOR ZERO', $docs[0]), pmDono('A', $docs[1]), pmDono('B', $docs[2]), pmDono('C', $docs[3]), pmDono('D', $docs[4])],
        [['documento' => $docs[0], 'nome' => 'VENDEDOR ZERO']]);
    expect(array_column($muitos['pessoas'], 'nome'))->toBe(['A', 'B', 'C'])
        ->and(array_column($muitos['fora'], 'motivo', 'nome'))->toBe(['D' => 'acima_do_limite']);
});

it('penhora vigente com número CNJ entra; tipo hipoteca não; número antigo fica fora com numero_antigo', function () {
    $plano = pmPlano([], [], [
        ['ato' => 'Av.5', 'tipo' => 'penhora', 'processo' => '0001234-56.2019.8.26.0100', 'credor' => 'BANCO X'],
        ['ato' => 'R.6', 'tipo' => 'hipoteca', 'processo' => '0009999-11.2020.8.26.0100', 'credor' => 'BANCO Y'],
        ['ato' => 'Av.7', 'tipo' => 'indisponibilidade', 'processo' => '583.00.2005.123456-7', 'credor' => null],
        ['ato' => 'Av.8', 'tipo' => 'arresto', 'processo' => null, 'credor' => 'FULANO'],
    ]);

    expect($plano['processos'])->toBe([['numero' => '00012345620198260100', 'ato' => 'Av.5', 'tipo_onus' => 'penhora', 'credor' => 'BANCO X']])
        ->and($plano['processos_fora'])->toBe([['numero' => '583.00.2005.123456-7', 'ato' => 'Av.7', 'tipo_onus' => 'indisponibilidade', 'motivo' => 'numero_antigo']]);
});

it('6 processos: 5 dentro, o 6º fora com acima_do_limite, na ordem dos atos', function () {
    $onus = array_map(fn ($i) => ['ato' => 'Av.'.$i, 'tipo' => 'penhora', 'processo' => sprintf('000%04d-56.2019.8.26.0100', $i), 'credor' => null], range(1, 6));
    $plano = pmPlano([], [], $onus);

    expect(array_column($plano['processos'], 'ato'))->toBe(['Av.1', 'Av.2', 'Av.3', 'Av.4', 'Av.5'])
        ->and($plano['processos_fora'])->toHaveCount(1)
        ->and($plano['processos_fora'][0])->toMatchArray(['ato' => 'Av.6', 'motivo' => 'acima_do_limite', 'numero' => '00000065620198260100']);
});

it('o mesmo processo em dois ônus vira um só', function () {
    $plano = pmPlano([], [], [
        ['ato' => 'Av.5', 'tipo' => 'penhora', 'processo' => '0001234-56.2019.8.26.0100', 'credor' => 'BANCO X'],
        ['ato' => 'Av.6', 'tipo' => 'indisponibilidade', 'processo' => '00012345620198260100', 'credor' => null],
    ]);

    expect($plano['processos'])->toHaveCount(1)
        ->and($plano['processos'][0]['ato'])->toBe('Av.5')
        ->and($plano['processos_fora'])->toBe([]);
});

it('modo escritura: vendedor digitado a mais (pago) não come vaga de achado', function () {
    $docs = array_map(fn ($n) => pmCpf($n), ['529982247', '111444777', '222333444', '333444555', '444555666']);
    $informados = array_map(fn ($i) => ['documento' => $docs[$i], 'nome' => 'VENDEDOR '.$i], [0, 1, 2, 3]);
    $leitura = ['proprietarios_atuais' => [pmDono('VENDEDOR ZERO', $docs[0]), pmDono('NOVA DONA', $docs[4])], 'onus_vigentes' => []];

    $kit = (new PessoasDaMatricula)->planejar($leitura, $informados, 'escritura');

    expect(array_column($kit['pessoas'], 'nome'))->toBe(['NOVA DONA'])
        ->and($kit['fora'])->toBe([])
        ->and(pmPlano($leitura['proprietarios_atuais'], $informados)['pessoas'])->toBe([]);
});

it('modo escritura consulta o cônjuge de todos os donos, como no Posso comprar?', function () {
    $joao = pmCpf('529982247');
    $pedro = pmCpf('123456789');
    $lucia = pmCpf('987654321');
    $donos = [pmDono('JOAO VENDEDOR', $joao, ['fracao' => '50%']),
        pmDono('PEDRO IRMAO', $pedro, ['fracao' => '50%', 'conjuge' => ['nome' => 'LUCIA IRMAO', 'documento' => $lucia, 'documento_ilegivel' => false], 'regime_bens' => 'comunhão parcial de bens'])];

    $kit = (new PessoasDaMatricula)->planejar(['proprietarios_atuais' => $donos, 'onus_vigentes' => []], [['documento' => $joao, 'nome' => 'JOAO VENDEDOR']], 'escritura');

    expect(array_column($kit['pessoas'], 'documento'))->toBe([$pedro, $lucia]);
});
