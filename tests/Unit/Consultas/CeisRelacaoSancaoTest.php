<?php

use App\Services\Consultas\Fontes\Advocacia\CeisFonte;
use App\Services\Consultas\Fontes\Advocacia\CnepFonte;
use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/**
 * Shape real medido no smoke pago de 2026-09-02 (`portal-transparencia/ceis`,
 * CNPJ 26.427.482/0001-54): a relação é o `data[]` do TOPO, uma sanção por item.
 */
function ceisRawPositivo(int $quantidade = 15): array
{
    $sancao = [
        'cadastro' => 'AGIL LTDA - 26.427.482/0001-54',
        'cadastro_receita' => 'AGIL LTDA - 26.427.482/0001-54',
        'nome_fantasia' => 'AGIL SERVICOS',
        'nome_informado' => 'AGIL SERVIÇOS EIRELI',
        'nome_sancionado' => '',
        'orgao_sancionador' => [
            'nome' => 'UNIVERSIDADE TECNOLOGICA FEDERAL DO PARANA',
            'complemento' => '',
            'uf' => 'PR',
        ],
        'sancao' => [
            'tipo' => 'Impedimento/proibição de contratar com prazo determinado',
            'fundamentacao_legal' => '',
            'inicio_data' => '02/04/2026',
            'fim_data' => '01/04/2029',
            'publicacao_data' => '**',
            'transito_julgado_data' => '**',
            'processo' => '23064000385202522',
            'valor_multa' => 'Não se aplica',
        ],
        'site_receipt' => 'https://exemplo/comprovante.html',
    ];

    return [
        'code' => 200,
        'data_count' => $quantidade,
        'data' => array_fill(0, $quantidade, $sancao),
    ];
}

it('lê a sanção do CEIS na relação do topo, achatando sancao{} e orgao_sancionador{}', function () {
    $bloco = (new CeisFonte)->normalizar(ceisRawPositivo(), 'sucesso')['ceis'];

    expect($bloco['status'])->toBe('Positiva');
    expect($bloco['nada_consta'])->toBeFalse();
    expect($bloco['total_registros'])->toBe(15);
    expect($bloco['nome'])->toBe('AGIL LTDA - 26.427.482/0001-54');
    expect($bloco['comprovante'])->toBe('https://exemplo/comprovante.html');

    $linha = $bloco['registros'][0];
    expect($linha['tipo'])->toBe('Impedimento/proibição de contratar com prazo determinado');
    expect($linha['orgao_sancionador'])->toBe('UNIVERSIDADE TECNOLOGICA FEDERAL DO PARANA');
    expect($linha['uf'])->toBe('PR');
    expect($linha['data_inicio'])->toBe('02/04/2026');
    expect($linha['data_termino'])->toBe('01/04/2029');
    expect($linha['processo'])->toBe('23064000385202522');
    expect($linha['nome_informado'])->toBe('AGIL SERVIÇOS EIRELI');

    // `**` e vazio são a mesma ausência: não viram "Trânsito em julgado: **" no card.
    expect($linha)->not->toHaveKey('data_transito_julgado');
    expect($linha)->not->toHaveKey('fundamentacao_legal');
});

it('declara a relação incompleta no teto de 15 e não afirma o total', function () {
    $bloco = (new CeisFonte)->normalizar(ceisRawPositivo(15), 'sucesso')['ceis'];
    expect($bloco['relacao_completa'])->toBeFalse();
    expect($bloco['mensagem'])->toContain('pelo menos 15');

    $poucas = (new CeisFonte)->normalizar(ceisRawPositivo(3), 'sucesso')['ceis'];
    expect($poucas['relacao_completa'])->toBeTrue();
    expect($poucas['mensagem'])->toBe('Constam 3 registros para este documento.');
});

it('612 do CEIS continua sendo nada consta', function () {
    $bloco = (new CeisFonte)->normalizar(
        ['code' => 612, 'data' => [['site_receipt' => 'https://exemplo/vazio.html']]],
        'nao_encontrado',
    )['ceis'];

    expect($bloco['status'])->toBe('Negativa');
    expect($bloco['nada_consta'])->toBeTrue();
    expect($bloco['total_registros'])->toBe(0);
    expect($bloco['comprovante'])->toBe('https://exemplo/vazio.html');
});

it('200 sem a relação NÃO absolve: vira INDETERMINADO', function () {
    $bloco = (new CeisFonte)->normalizar(['code' => 200, 'data_count' => 0], 'sucesso')['ceis'];

    expect($bloco['status'])->toBe('INDETERMINADO');
    expect($bloco)->not->toHaveKey('nada_consta');
});

it('relação presente e vazia é nada consta', function () {
    $bloco = (new CeisFonte)->normalizar(['code' => 200, 'data' => [], 'data_count' => 0], 'sucesso')['ceis'];

    expect($bloco['status'])->toBe('Negativa');
    expect($bloco['nada_consta'])->toBeTrue();
    expect($bloco)->not->toHaveKey('nome');
});

/**
 * Shape do smoke pago de 2026-09-02 (`portal-transparencia/cnep`, CNPJ 10.435.582/0001-92):
 * idêntico ao do CEIS, e multa/publicação extraordinária vêm SEM prazo de fim (`fim_data: '**'`).
 */
it('CNEP segue o mesmo caminho, traz a multa e não inventa prazo de fim', function () {
    $raw = ceisRawPositivo(2);
    $raw['data'][0]['sancao']['valor_multa'] = '800.000,00';
    $raw['data'][0]['sancao']['fim_data'] = '**';

    $bloco = (new CnepFonte)->normalizar($raw, 'sucesso')['cnep'];

    expect($bloco['status'])->toBe('Positiva');
    expect($bloco['registros'][0]['valor_multa'])->toBe('800.000,00');
    // Punição sem prazo de fim: a linha não sai com "Término: **".
    expect($bloco['registros'][0])->not->toHaveKey('data_termino');
    // "Não se aplica" é resposta da origem, não ausência: continua na linha.
    expect($bloco['registros'][1]['valor_multa'])->toBe('Não se aplica');
    expect($bloco['registros'][1]['data_termino'])->toBe('01/04/2029');
});

it('fonte de lista clássica (relação dentro do data[0]) segue intacta', function () {
    $fonte = new class extends FonteListaInfoSimples
    {
        public function chave(): string
        {
            return 'fonte_plana';
        }

        public function slug(): string
        {
            return 'exemplo/plana';
        }

        public function custoCreditos(): float
        {
            return 1.0;
        }

        protected function chavesLista(): array
        {
            return ['registros'];
        }

        protected function camposResumo(): array
        {
            return ['numero', 'valor'];
        }
    };

    $bloco = $fonte->normalizar(['data' => [[
        'total' => 2,
        'registros' => [
            ['numero' => '1', 'valor' => '10', 'ruido' => 'x'],
            ['numero' => '2'],
        ],
    ]]], 'sucesso')['fonte_plana'];

    expect($bloco['status'])->toBe('Positiva');
    expect($bloco['total_registros'])->toBe(2);
    expect($bloco['registros'][0])->toBe(['numero' => '1', 'valor' => '10']);
    // Campo ausente some da linha — mesmo efeito do array_intersect_key anterior.
    expect($bloco['registros'][1])->toBe(['numero' => '2']);
});
