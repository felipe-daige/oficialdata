<?php

use App\Services\Consultas\Tjmt\TjmtProcessoMapper;
use App\Support\Oab;

/**
 * TJMT — Consulta Processual unificada, medida em 2026-10-15. Fixtures = JSON REAL da origem, com
 * nome/CPF/nascimento/filiação de pessoa física anonimizados (PJ e OAB intactas).
 * Contrato: docs/provedores/tjmt/consulta-processual.md.
 */
if (! function_exists('tjmtFixture')) {
    function tjmtFixture(string $nome): array
    {
        return json_decode(file_get_contents(base_path("tests/Fixtures/Tjmt/{$nome}.json")), true);
    }
}

if (! function_exists('tjmtTrocarOab')) {
    /** Troca a grafia de uma OAB de advogado dentro do item, sem mexer no resto. */
    function tjmtTrocarOab(array $item, string $de, string $para): array
    {
        $item['partes'] = array_map(function (array $parte) use ($de, $para) {
            $parte['advogados'] = array_map(function (array $adv) use ($de, $para) {
                $adv['documentos'] = array_map(
                    fn (array $d) => ($d['descricaoTipo'] ?? '') === 'OAB' && ($d['numero'] ?? '') === $de ? ['numero' => $para] + $d : $d,
                    $adv['documentos'] ?? [],
                );

                return $adv;
            }, $parte['advogados'] ?? []);

            return $parte;
        }, $item['partes']);

        return $item;
    }
}

it('mapeia o item de 2º grau do PJe com os polos da origem e a parte consultada', function () {
    $r = (new TjmtProcessoMapper)->registro(tjmtFixture('busca_documento_bb')['itens'][0], null, '00000000000191');

    expect($r['processo'])->toBe('1043342-56.2026.8.11.0000')
        ->and($r['codigo_processo'])->toBe('15278007')
        ->and($r['grau'])->toBe(2)
        ->and($r['sistema_origem'])->toBe('PJe')
        ->and($r['classe'])->toBe('AGRAVO DE INSTRUMENTO')
        ->and($r['vara'])->toBe('Gabinete 3 - Quinta Câmara de Direito Privado')
        ->and($r)->not->toHaveKey('foro')
        ->and($r['distribuicao'])->toBe('14/09/2026 14:05')
        ->and($r['valor_acao'])->toBe('R$ 2.486.909,50')
        ->and($r['normalizado_valor_acao'])->toBe(2486909.5)
        ->and($r['agravado'])->toBe('PESSOA FISICA 1; PESSOA FISICA 2')
        ->and($r['agravante'])->toBe('BANCO DO BRASIL SA')
        ->and($r['partes_rotulos'])->toBe(['agravado', 'agravante'])
        ->and($r['parte_consultada'])->toBe('BANCO DO BRASIL SA')
        ->and($r['parte_consultada_polo'])->toBe('Agravante')
        ->and($r['identidade_confirmada'])->toBeTrue()
        // Sem a ficha a trilha não foi servida: nunca "0 movimentações".
        ->and($r['leitura_rasa'])->toBeTrue()
        ->and($r['movimentacoes_nao_servidas'])->toBeTrue()
        ->and($r)->not->toHaveKey('ultimas_movimentacoes');
});

it('mascara o CPF de pessoa física e mantém CNPJ e OAB como a origem publica', function () {
    $r = (new TjmtProcessoMapper)->registro(tjmtFixture('busca_documento_bb')['itens'][0]);
    $docs = collect($r['partes_documentos'])->keyBy('nome');

    expect($docs['PESSOA FISICA 1']['documentos'])->toBe(['CPF' => '***.000.000-**'])
        ->and($docs['BANCO DO BRASIL SA']['documentos'])->toBe(['CNPJ' => '00000000000191'])
        ->and($docs['BANCO DO BRASIL SA']['advogados'])->toBe([['nome' => 'ADVOGADO 4', 'oab' => '31764']])
        ->and($docs['PESSOA FISICA 1'])->not->toHaveKey('advogados')
        ->and(collect($r['partes_documentos'])->pluck('documentos.CPF')->filter()->every(fn ($c) => str_starts_with($c, '***.')))->toBeTrue();
});

it('mapeia o Apolo arquivado: grau 1, comarca como foro, rótulos com parênteses', function () {
    $r = (new TjmtProcessoMapper)->registro(tjmtFixture('busca_oab_apolo')['itens'][0]);

    expect($r['processo'])->toBe('0001592-26.2019.8.11.0004')
        ->and($r['grau'])->toBe(1)
        ->and($r['sistema_origem'])->toBe('Apolo')
        ->and($r['foro'])->toBe('Barra do Garças')
        ->and($r['vara'])->toBe('Segunda Vara Criminal')
        ->and($r['classe'])->toBe('Inquérito Policial')
        ->and($r['situacao'])->toBe('Arquivado')
        ->and($r['distribuicao'])->toBe('14/02/2019 00:00')
        // valorCausa 0.0 é "não informado", não R$ 0,00.
        ->and($r)->not->toHaveKey('valor_acao')
        ->and($r['indiciado(a)'])->toBe('PESSOA FISICA 13')
        ->and($r['vítima'])->toBe('PESSOA FISICA 17')
        ->and($r['partes_rotulos'])->toBe(['indiciado(a)', 'vítima']);
});

it('declara os dois polos quando a parte consultada está nos dois', function () {
    $r = (new TjmtProcessoMapper)->registro(tjmtFixture('busca_documento_bb')['itens'][1], null, '00000000000191');

    expect($r['parte_consultada_polo'])->toBe('Apelado e apelante')
        ->and($r['apelado'])->toBe('BANCO DO BRASIL SA; PESSOA FISICA 5')
        ->and($r['apelante'])->toBe('PESSOA FISICA 5; BANCO DO BRASIL SA');
});

it('não confirma identidade quando o documento do alvo não está nas partes', function () {
    $r = (new TjmtProcessoMapper)->registro(tjmtFixture('busca_documento_bb')['itens'][0], null, '11222333000181');

    expect($r['identidade_confirmada'])->toBeFalse()
        ->and($r)->not->toHaveKey('parte_consultada');
});

it('guarda a data da movimentação mais recente: do último evento da busca, ou da trilha da ficha', function () {
    $item = tjmtFixture('busca_numero_agravo')['itens'][0];
    $detalhe = tjmtFixture('detalhe_agravo');
    $detalhe['eventos'] = [
        ['data' => '2024-03-01T10:00:00-04:00', 'descricao' => 'Antigo'],
        ['data' => '2026-11-20T10:00:00-04:00', 'descricao' => 'Mais novo'],
    ];

    expect((new TjmtProcessoMapper)->registro($item)['ultimo_evento_em'])->toBe('2026-10-15')
        ->and((new TjmtProcessoMapper)->registro($item, $detalhe)['ultimo_evento_em'])->toBe('2026-11-20');
});

it('com a ficha: trilha inteira da mais nova para a mais antiga, assunto principal e localidade', function () {
    $r = (new TjmtProcessoMapper)->registro(tjmtFixture('busca_numero_agravo')['itens'][0], tjmtFixture('detalhe_agravo'));
    $movs = $r['ultimas_movimentacoes'];

    expect($movs)->toHaveCount(32)
        ->and($movs[0])->toMatchArray(['data' => '15/10/2026', 'movimento' => 'Juntada de Petição de manifestação'])
        ->and($movs[31])->toMatchArray(['data' => '28/07/2026', 'movimento' => 'Distribuído por sorteio'])
        ->and($r['assunto'])->toBe('Honorários Advocatícios')
        ->and($r['foro'])->toBe('CUIABÁ')
        ->and($r['vara'])->toBe('Gabinete 1 - Segunda Câmara de Direito Privado')
        // O detalhe não traz `dataHoraInicio`: a distribuição vem do item da busca.
        ->and($r['distribuicao'])->toBe('28/07/2026 20:45')
        ->and($r)->not->toHaveKey('leitura_rasa')
        ->and($r)->not->toHaveKey('movimentacoes_nao_servidas');
});

it('limpa quebras de linha da descrição do evento e guarda o id do evento ao lado', function () {
    $detalhe = tjmtFixture('detalhe_agravo');
    $detalhe['eventos'] = [['data' => '2023-11-07T10:00:00-04:00', 'descricao' => "De: Segunda Vara Criminal\r\nPara: CENTRAL DE ARQUIVO\r\n", 'idProcessoEvento' => 7]];

    $r = (new TjmtProcessoMapper)->registro(tjmtFixture('busca_numero_agravo')['itens'][0], $detalhe);

    expect($r['ultimas_movimentacoes'])->toBe([
        ['data' => '07/11/2023', 'movimento' => 'De: Segunda Vara Criminal Para: CENTRAL DE ARQUIVO', 'evento' => 7],
    ]);
});

it('processo em segredo de justiça sai só com número, grau e sistema', function () {
    $item = tjmtFixture('busca_documento_bb')['itens'][0];
    $item['segredo'] = true;

    expect((new TjmtProcessoMapper)->registro($item, null, '00000000000191'))->toBe([
        'processo' => '1043342-56.2026.8.11.0000',
        'codigo_processo' => '15278007',
        'grau' => 2,
        'sistema_origem' => 'PJe',
        'situacao' => 'Segredo de justiça',
        'ficha_restrita' => true,
        // Leitura rasa: a persistência só preenche o que falta (não apaga a ficha de quem já era
        // monitorado) e o card diz "não servidas", nunca "0 movimentações".
        'leitura_rasa' => true,
        'movimentacoes_nao_servidas' => true,
    ]);
});

it('casa a OAB nas grafias da origem e recusa a de outra UF', function (string $daOrigem, bool $casa) {
    expect(TjmtProcessoMapper::oabCasa($daOrigem, Oab::de('MT20607')))->toBe($casa);
})->with([
    ['20607', true],
    ['20.607', true],
    ['20607/MT', true],
    ['MT 20.607', true],
    ['OAB/MT 20.607', true],
    ['020607', true],
    ['GO 20.607', false],
    ['20607/SP', false],
    ['2060', false],
    ['206070', false],
]);

it('sufixo de uma letra só (27595/O) não é UF e não descarta', function () {
    expect(TjmtProcessoMapper::oabCasa('27595/O', Oab::de('MT27595')))->toBeTrue();
});

it('confere a OAB do item: confirmada pelo CPF do advogado, outra UF descartável, sem advogado = ausente', function () {
    $item = tjmtFixture('busca_oab_apolo')['itens'][0];

    expect(TjmtProcessoMapper::conferirOab($item, Oab::de('MT20607')))->toBe(['confirmada', ['00000000012']])
        ->and(TjmtProcessoMapper::conferirOab(tjmtTrocarOab($item, '20.607', 'GO 20.607'), Oab::de('MT20607'))[0])->toBe('outra_uf');

    $semAdvogado = $item;
    $semAdvogado['partes'] = array_map(fn (array $p) => ['advogados' => []] + $p, $item['partes']);

    expect(TjmtProcessoMapper::conferirOab($semAdvogado, Oab::de('MT20607'))[0])->toBe('ausente');
});
