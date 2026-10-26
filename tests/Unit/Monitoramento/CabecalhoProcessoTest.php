<?php

use App\Support\Monitoramento\PolosDoCabecalho;
use App\Support\Monitoramento\TextoProcessual;

/**
 * Texto do cabeçalho da ficha do processo (2026-10-26): área do direito, vara sem repetir a
 * comarca, advogado com a inscrição separada do nome e as colunas de cada lado do processo.
 * Exemplos tirados dos formatos reais da base.
 *
 * Spec: docs/produtos/monitoramento-processos/README.md (seção "Ficha redesenhada").
 */
dataset('ramos', [
    'folha → tronco' => ['ICMS/ Imposto sobre Circulação de Mercadorias, Impostos, DIREITO TRIBUTÁRIO', 'Direito Tributário'],
    'tronco → folha com códigos' => ['DIREITO TRIBUTÁRIO (14) - Impostos (5916) - ICMS/ Imposto sobre Circulação de Mercadorias (5946', 'Direito Tributário'],
    'civil' => ['Espécies de contratos, Obrigações, DIREITO CIVIL', 'Direito Civil'],
    'sem ramo publicado' => ['Práticas Abusivas', ''],
    'folha cortada' => ['ICMS / Incidência Sobre o Ativo Fixo -', ''],
    'vazio' => [null, ''],
]);

test('ramo do direito sai do assunto nos dois formatos', function (?string $assunto, string $esperado) {
    expect(TextoProcessual::ramo($assunto))->toBe($esperado);
})->with('ramos');

dataset('varas', [
    'tira juízo e comarca repetida' => ['Juízo da 1ª Vara Cível, Criminal e de Execuções Penais da Comarca de Ouro Fino', 'Ouro Fino', '1ª Vara Cível, Criminal e de Execuções Penais'],
    'sem juízo' => ['4ª Vara Cível da Comarca de Contagem', 'Contagem', '4ª Vara Cível'],
    'vara regional' => ['Juízo da Vara Regional de Falências e Rec. Judiciais e Extrajudiciais da Comarca de Concórdia', 'Concórdia', 'Vara Regional de Falências e Rec. Judiciais e Extrajudiciais'],
    'comarca diferente fica' => ['Juízo da 2ª Vara Cível da Comarca de Rio do Sul', 'Blumenau', '2ª Vara Cível da Comarca de Rio do Sul'],
    'ordinal do juízo fica' => ['2º Juízo da Vara Estadual de Direito Bancário', null, '2º Juízo da Vara Estadual de Direito Bancário'],
    'juízo federal fica' => ['Juízo Federal da 14ª VF de Porto Alegre', null, 'Juízo Federal da 14ª VF de Porto Alegre'],
    'caixa alta' => ['JUÍZO DA 1ª VARA CÍVEL DA COMARCA DE SALVADOR', 'SALVADOR', '1ª Vara Cível'],
    'foro com prefixo' => ['3ª Vara Cível do Foro de Americana', 'Foro de Americana', '3ª Vara Cível'],
    'vazio' => [null, 'Ouro Fino', ''],
]);

test('vara sai sem o juízo genérico e sem repetir a comarca', function (?string $vara, ?string $foro, string $esperado) {
    expect(TextoProcessual::vara($vara, $foro))->toBe($esperado);
})->with('varas');

dataset('advogados', [
    'OAB colada no fim' => ['GABRIEL MAGALHÃES BORGES PRATA SP229234', 'Gabriel Magalhães Borges Prata', 'OAB/SP 229.234'],
    'OAB com zeros' => ['DIOGO JOSE DE SOUZA SC019661', 'Diogo Jose de Souza', 'OAB/SC 19.661'],
    'OAB entre parênteses no começo' => ['(SP076544) JOSE LUIZ MATTHES', 'Jose Luiz Matthes', 'OAB/SP 76.544'],
    'registro que não é OAB fica cru' => ['FABIO MURILO NAZAR AGE10606119', 'Fabio Murilo Nazar', 'AGE10606119'],
    'sem inscrição' => ['JOSE LUIZ MATTHES', 'Jose Luiz Matthes', null],
    'caixa mista intacta' => ['Camilo Camargo Maganha', 'Camilo Camargo Maganha', null],
]);

test('advogado separa o nome da inscrição', function (string $bruto, string $nome, ?string $inscricao) {
    expect(TextoProcessual::advogado($bruto))->toBe(['nome' => $nome, 'inscricao' => $inscricao]);
})->with('advogados');

test('sufixo societário continua em caixa alta no nome', function () {
    expect(TextoProcessual::nome('TRANSLEG TRANSPORTES EXPRESSO LTDA'))->toBe('Transleg Transportes Expresso LTDA')
        ->and(TextoProcessual::nome('COMERCIO XYZ LTDA - ME'))->toBe('Comercio XYZ LTDA - ME')
        ->and(TextoProcessual::nome('ANTONIO PORFIRIO DE FREITAS FILHO'))->toBe('Antonio Porfirio de Freitas Filho')
        ->and(TextoProcessual::nome('CESAR AUGUSTO DA CUNHA PINOTTI'))->toBe('Cesar Augusto da Cunha Pinotti');
});

function parteCabecalho(string $papel, string $nome, ?string $polo, array $advogados = [], ?string $url = null): array
{
    return ['papel' => $papel, 'nome' => $nome, 'advogados' => $advogados, 'polo' => $polo, 'url' => $url, 'cadastro' => null, 'consulta_url' => null];
}

test('colunas trazem o papel escrito, o nome limpo, os outros do lado e os advogados', function () {
    $adv = ['GABRIEL MAGALHÃES BORGES PRATA SP229234'];
    $polos = PolosDoCabecalho::de([
        parteCabecalho('embargado', 'ESTADO DE MINAS GERAIS', 'passivo', ['FABIO MURILO NAZAR AGE10606119']),
        parteCabecalho('embargante', 'ANTONIO PORFIRIO DE FREITAS FILHO', 'ativo', $adv),
        parteCabecalho('embargante', 'BIM DISTRIBUÍDORA LTDA.', 'ativo', $adv),
        parteCabecalho('embargante', 'IGOR VERONEZI BACCHI', 'ativo', $adv),
        parteCabecalho('mp', 'MINISTÉRIO PÚBLICO DO ESTADO DE MINAS GERAIS', null),
    ]);

    [$ativo, $passivo] = $polos['colunas'];

    expect($ativo['rotulo'])->toBe('Embargante')
        ->and($ativo['nome'])->toBe('Antonio Porfirio de Freitas Filho')
        ->and($ativo['outros'])->toBe(2)
        // O mesmo advogado nas três partes aparece uma vez só.
        ->and($ativo['advogados'])->toBe([['nome' => 'Gabriel Magalhães Borges Prata', 'inscricao' => 'OAB/SP 229.234']])
        ->and($ativo['advogados_extra'])->toBe(0)
        ->and($passivo['rotulo'])->toBe('Embargado')
        ->and($passivo['nome'])->toBe('Estado de Minas Gerais')
        ->and($passivo['outros'])->toBe(0)
        ->and($polos['sem_polo'])->toBe(1);
});

test('papel genérico do PJe usa o papel escrito entre parênteses no nome', function () {
    $polos = PolosDoCabecalho::de([
        parteCabecalho('polo ativo', 'BUNGE ALIMENTOS S/A (EMBARGANTE)', 'ativo'),
        parteCabecalho('polo passivo', 'DISTRITO FEDERAL (EMBARGADO)', 'passivo'),
        parteCabecalho('passivo', 'UNIAO FEDERAL (FAZENDA NACIONAL)', 'passivo'),
    ]);

    [$ativo, $passivo] = $polos['colunas'];

    expect($ativo['rotulo'])->toBe('Embargante')
        ->and($ativo['nome'])->toBe('Bunge Alimentos S/A')
        ->and($passivo['rotulo'])->toBe('Embargado')
        ->and($passivo['nome'])->toBe('Distrito Federal')
        ->and($passivo['outros'])->toBe(1);

    // Parêntese que não é papel faz parte do nome.
    $soUniao = PolosDoCabecalho::de([parteCabecalho('passivo', 'UNIAO FEDERAL (FAZENDA NACIONAL)', 'passivo')]);
    expect($soUniao['colunas'][0]['rotulo'])->toBe('Polo passivo')
        ->and($soUniao['colunas'][0]['nome'])->toBe('Uniao Federal (Fazenda Nacional)');
});

test('a parte que está no cadastro do usuário vai na frente do seu lado', function () {
    $polos = PolosDoCabecalho::de([
        parteCabecalho('reu', 'FULANO DE TAL', 'passivo'),
        parteCabecalho('reu', 'EMPRESA CLIENTE LTDA', 'passivo', [], '/app/clientes/7'),
    ]);

    expect($polos['colunas'][0]['nome'])->toBe('Empresa Cliente LTDA')
        ->and($polos['colunas'][0]['url'])->toBe('/app/clientes/7')
        ->and($polos['colunas'][0]['rotulo'])->toBe('Réu')
        ->and($polos['colunas'][0]['outros'])->toBe(1);
});

test('mais de dois advogados no lado mostram dois e contam o resto', function () {
    $polos = PolosDoCabecalho::de([
        parteCabecalho('autor', 'ANA', 'ativo', ['A UM SP1', 'B DOIS SP2', 'C TRES SP3', 'D QUATRO SP4']),
    ]);

    expect($polos['colunas'][0]['advogados'])->toHaveCount(2)
        ->and($polos['colunas'][0]['advogados_extra'])->toBe(2);
});

test('sem partes classificadas não há colunas', function () {
    expect(PolosDoCabecalho::de([parteCabecalho('perito', 'FULANO', null)]))
        ->toBe(['colunas' => [], 'sem_polo' => 1]);
});
