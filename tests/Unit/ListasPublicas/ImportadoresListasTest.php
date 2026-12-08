<?php

use App\Services\ListasPublicas\Importadores\ImportadorIcij;
use App\Services\ListasPublicas\Importadores\ImportadorOfac;
use App\Services\ListasPublicas\Importadores\ImportadorOnu;

/**
 * Formato dos arquivos conferido contra os downloads reais de 07/12/2026; os registros daqui são
 * fictícios.
 */
beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/listas_t'.bin2hex(random_bytes(4));
    mkdir($this->dir);
});

afterEach(function () {
    foreach (glob($this->dir.'/*') as $f) {
        unlink($f);
    }
    rmdir($this->dir);
});

function arquivoLista(string $dir, string $nome, string $conteudo): string
{
    file_put_contents($dir.'/'.$nome, $conteudo);

    return $dir.'/'.$nome;
}

it('OFAC: registro do SDN com endereço, apelido do ALT com o nome principal, e descarta o fim de arquivo', function () {
    $arquivos = [
        'SDN.CSV' => arquivoLista($this->dir, 'SDN.CSV', implode("\r\n", [
            '101,"EXEMPLO TRADING CO.",-0- ,"SDGT",-0- ,-0- ,-0- ,-0- ,-0- ,-0- ,-0- ,"Website www.exemplo.test."',
            '102,"TESTADOR, Fulano","individual","IRAN",-0- ,-0- ,-0- ,-0- ,-0- ,-0- ,-0- ,"DOB 01 Jan 1970."',
            "\x1A",
        ])),
        'ALT.CSV' => arquivoLista($this->dir, 'ALT.CSV', implode("\r\n", [
            '102,201,"aka","TESTADOR, Fulaninho",-0-',
            '999,202,"aka","ORFAO",-0-',
        ])),
        'ADD.CSV' => arquivoLista($this->dir, 'ADD.CSV', '101,301,"Rua Um, 1","Cidade",-0- ,-0-'),
    ];

    $linhas = iterator_to_array((new ImportadorOfac)->linhas($arquivos), false);

    expect($linhas)->toHaveCount(3)
        ->and($linhas[0])->toMatchArray(['origem_id' => '101', 'nome' => 'EXEMPLO TRADING CO.', 'documento' => null])
        ->and($linhas[0]['dados'])->toMatchArray([
            'url' => 'https://sanctionssearch.ofac.treas.gov/Details.aspx?id=101',
            'type' => 'Entity',
            'program' => 'SDGT',
            'list' => 'SDN',
            'address' => 'Rua Um, 1, Cidade',
            'remarks' => 'Website www.exemplo.test.',
        ])
        ->and($linhas[1]['dados']['type'])->toBe('Individual')
        ->and($linhas[2])->toMatchArray(['origem_id' => '102', 'nome' => 'TESTADOR, Fulaninho'])
        ->and($linhas[2]['dados'])->toMatchArray(['name' => 'TESTADOR, Fulano', 'alias' => 'TESTADOR, Fulaninho']);
});

it('ONU: pessoa e entidade, nome em partes, apelidos como linhas do mesmo registro e a data da lista', function () {
    $xml = <<<'XML'
        <?xml version="1.0" encoding="utf-8"?>
        <CONSOLIDATED_LIST dateGenerated="2026-12-05T10:00:00.000Z">
          <INDIVIDUALS>
            <INDIVIDUAL>
              <DATAID>6900001</DATAID>
              <FIRST_NAME>FULANO</FIRST_NAME>
              <SECOND_NAME>DE</SECOND_NAME>
              <THIRD_NAME>TESTES</THIRD_NAME>
              <UN_LIST_TYPE>Al-Qaida</UN_LIST_TYPE>
              <REFERENCE_NUMBER>QDi.999</REFERENCE_NUMBER>
              <LISTED_ON>2001-01-01</LISTED_ON>
              <NATIONALITY><VALUE>Exemplolândia</VALUE></NATIONALITY>
              <INDIVIDUAL_ALIAS><QUALITY>Good</QUALITY><ALIAS_NAME>Fulano Testador</ALIAS_NAME></INDIVIDUAL_ALIAS>
              <INDIVIDUAL_ALIAS><QUALITY>Low</QUALITY><ALIAS_NAME></ALIAS_NAME></INDIVIDUAL_ALIAS>
              <INDIVIDUAL_DOCUMENT><TYPE_OF_DOCUMENT>Passport</TYPE_OF_DOCUMENT><NUMBER>X123</NUMBER></INDIVIDUAL_DOCUMENT>
            </INDIVIDUAL>
          </INDIVIDUALS>
          <ENTITIES>
            <ENTITY>
              <DATAID>6900002</DATAID>
              <FIRST_NAME>EXEMPLO FOUNDATION</FIRST_NAME>
              <UN_LIST_TYPE>DPRK</UN_LIST_TYPE>
            </ENTITY>
          </ENTITIES>
        </CONSOLIDATED_LIST>
        XML;
    $arquivos = ['consolidated.xml' => arquivoLista($this->dir, 'consolidated.xml', $xml)];
    $importador = new ImportadorOnu;

    $linhas = iterator_to_array($importador->linhas($arquivos), false);

    expect($importador->versao($arquivos))->toBe('2026-12-05')
        ->and(array_column($linhas, 'nome'))->toBe(['FULANO DE TESTES', 'Fulano Testador', 'EXEMPLO FOUNDATION'])
        ->and(array_column($linhas, 'origem_id'))->toBe(['6900001', '6900001', '6900002'])
        ->and($linhas[0]['dados'])->toMatchArray([
            'type' => 'Individual',
            'first_name' => 'FULANO',
            'reference_number' => 'QDi.999',
            'nationality' => 'Exemplolândia',
            'aliases' => 'Fulano Testador',
            'document_number' => 'X123',
        ])
        ->and($linhas[2]['dados']['type'])->toBe('Entity');
});

it('ICIJ: os quatro tipos de nó do zip, com descrição, país, vazamento e link', function () {
    $zip = new ZipArchive;
    $caminho = $this->dir.'/full-oldb.zip';
    $zip->open($caminho, ZipArchive::CREATE);
    $cabecalho = "node_id,name,original_name,former_name,jurisdiction,jurisdiction_description,company_type,address,internal_id,incorporation_date,inactivation_date,struck_off_date,dorm_date,status,service_provider,ibcRUC,country_codes,countries,sourceID,valid_until,note\n";
    $zip->addFromString('nodes-entities.csv', $cabecalho.'10000001,"EXEMPLO HOLDINGS LIMITED","","","BVI","British Virgin Islands","","","","","","","","Active","","","BRA","Brazil","Panama Papers","",""'."\n");
    $zip->addFromString('nodes-officers.csv', "node_id,name,countries,country_codes,sourceID,valid_until,note\n12000001,\"FULANO TESTADOR\",\"Brazil\",\"BRA\",\"Pandora Papers\",\"\",\"\"\n,\"SEM ID\",\"\",\"\",\"\",\"\",\"\"\n");
    $zip->addFromString('nodes-intermediaries.csv', "node_id,name,status,internal_id,address,countries,country_codes,sourceID,valid_until,note\n");
    $zip->addFromString('nodes-others.csv', "node_id,name,type,incorporation_date,struck_off_date,closed_date,jurisdiction,jurisdiction_description,countries,country_codes,sourceID,valid_until,note\n");
    $zip->addFromString('GENERATED_ON_20261120', '');
    $zip->close();
    $importador = new ImportadorIcij;

    $linhas = iterator_to_array($importador->linhas(['full-oldb.zip' => $caminho]), false);

    expect($importador->versao(['full-oldb.zip' => $caminho]))->toBe('2026-11-20')
        ->and($linhas)->toHaveCount(2)
        ->and($linhas[0]['dados'])->toBe([
            'descricao' => 'EXEMPLO HOLDINGS LIMITED (Entidade offshore, British Virgin Islands)',
            'endereco_pais' => 'Brazil',
            'origem' => 'Panama Papers (ICIJ Offshore Leaks Database, licença ODbL)',
            'url' => 'https://offshoreleaks.icij.org/nodes/10000001',
            'tipo' => 'Entidade offshore',
        ])
        ->and($linhas[1]['dados']['descricao'])->toBe('FULANO TESTADOR (Pessoa ou empresa vinculada)');
});
