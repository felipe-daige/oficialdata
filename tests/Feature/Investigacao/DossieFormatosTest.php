<?php

use App\Models\Investigacao;
use App\Services\Investigacao\DossieDados;
use App\Services\Investigacao\DossieDocx;

/**
 * Os formatos do B5. O que se testa é a promessa de cada um: o CSV leva a confiança junto do
 * vínculo, o JSON leva os limites junto do dado, e o .docx é um OOXML que abre.
 */
function payloadDeFormatos(): array
{
    return [
        'investigacao' => new Investigacao([
            'id' => 3,
            'nome' => 'Caso Teste',
            'alvo_nome' => 'FULANO DE TAL',
            'alvo_documento' => '01073199185',
            'finalidade_lgpd' => 'EXECUCAO',
        ]),
        'emitidoEm' => '28/08/2026 09:00',
        'hashDoc' => 'ABC123',
        'totais' => ['documentos' => 1, 'bens' => 1, 'processos' => 0, 'consultas' => 1, 'certidoes' => 0, 'correlacoes' => 0, 'gasto' => 3.6],
        'rede' => [
            'nos' => [
                ['id' => 'pf_01073199185', 'estado' => 'raiz', 'rotulo' => 'FULANO DE TAL', 'documento' => '01073199185', 'tipo_pessoa' => 'PF'],
                ['id' => 'pj_26407350000160', 'rotulo' => 'ACME LTDA', 'documento' => '26407350000160'],
            ],
            'arestas' => [[
                'de' => 'pf_01073199185', 'para' => 'pj_26407350000160',
                'vinculo_rotulo' => 'Sócio', 'confianca_rotulo' => 'Cadastro oficial',
                'fonte_rotulo' => 'Receita Federal', 'desde' => '02/02/2006',
                'confianca_explicacao' => 'A Receita publica o quadro, não a fração de capital.',
            ]],
        ],
        'arestas' => [],
        'cronologia' => [[
            'ordem' => '2006-02-02', 'quando' => '02/02/2006', 'natureza' => 'fato',
            'titulo' => 'Entrada na sociedade', 'detalhe' => 'ACME LTDA', 'documento' => 'FULANO DE TAL', 'ficha' => 1,
        ]],
        'fichas' => [[
            'documento' => '01073199185',
            'documento_formatado' => '010.731.991-85',
            'rotulo' => 'FULANO DE TAL',
            'numero' => 1,
            'raiz' => true,
            'peso' => 'completa',
            'totais' => ['bens' => 1, 'processos' => 0, 'consultas' => 1],
            'bens' => [['tipo' => 'Empresa', 'identificador' => 'ACME LTDA', 'confianca' => 'Cadastro oficial', 'fonte_rotulo' => 'Receita Federal', 'onde' => 'Campo Grande/MS']],
            'cobertura' => ['fontes' => [
                ['nome' => 'Veículos por CPF/CNPJ', 'ja_consultada' => false, 'preco' => 3.0],
                ['nome' => 'Participação societária', 'ja_consultada' => true, 'preco' => 1.0],
            ]],
        ]],
    ];
}

it('exporta entidades e vínculos com a confiança e a fonte em coluna própria', function () {
    $saida = app(DossieDados::class)->gerar(payloadDeFormatos());

    expect($saida['entidades'])->toContain('id;tipo;rotulo')
        ->and($saida['entidades'])->toContain('pf_01073199185')
        ->and($saida['entidades'])->toContain('Alvo')
        ->and($saida['vinculos'])->toContain('confianca')
        // 🔴 Sem estas duas colunas, quem importar no i2 desenha um grafo onde apontamento e
        // registro oficial pesam igual — e não tem como saber.
        ->and($saida['vinculos'])->toContain('Cadastro oficial')
        ->and($saida['vinculos'])->toContain('Receita Federal');
});

it('manda os limites junto com o dado no JSON', function () {
    $json = json_decode(app(DossieDados::class)->gerar(payloadDeFormatos())['json'], true);

    expect($json['caso']['alvo_raiz'])->toBe('01073199185')
        ->and($json['entidades'])->toHaveCount(2)
        ->and($json['vinculos'])->toHaveCount(1)
        ->and($json['limites'])->toHaveKeys(['confianca', 'mascara', 'cobertura'])
        ->and($json['limites']['cobertura'])->toContain('não é prova de inexistência');
});

it('monta um .docx que é OOXML válido e traz o aviso de qual peça é a de referência', function () {
    $arquivo = tempnam(sys_get_temp_dir(), 'docx-teste');
    file_put_contents($arquivo, app(DossieDocx::class)->gerar(payloadDeFormatos()));

    $zip = new ZipArchive;
    expect($zip->open($arquivo))->toBeTrue();

    $partes = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i));

    expect($partes)->toContain('[Content_Types].xml', '_rels/.rels', 'word/document.xml', 'word/styles.xml')
        // Sem esta relação o Word abre sem estilo — ou recusa o arquivo, conforme a versão.
        ->and($partes)->toContain('word/_rels/document.xml.rels');

    foreach ($partes as $parte) {
        expect(simplexml_load_string((string) $zip->getFromName($parte)))->not->toBeFalse("parte inválida: {$parte}");
    }

    $documento = (string) $zip->getFromName('word/document.xml');

    expect($documento)->toContain('FULANO DE TAL')
        ->and($documento)->toContain('ESTA É A VERSÃO EDITÁVEL')
        ->and($documento)->toContain('Entrada na sociedade')
        // A cobertura declarada acompanha o texto editável: quem cola na petição leva o limite.
        ->and($documento)->toContain('Veículos por CPF/CNPJ');

    $zip->close();
    @unlink($arquivo);
});

// Caractere de controle não é escapável em XML 1.0: ele invalida o documento inteiro, e o Word
// recusa sem dizer onde. Texto de origem traz isso mais do que se imagina.
it('remove caractere de controle que invalidaria o XML', function () {
    $payload = payloadDeFormatos();
    $payload['fichas'][0]['rotulo'] = "FULANO\x07 DE TAL";

    $arquivo = tempnam(sys_get_temp_dir(), 'docx-controle');
    file_put_contents($arquivo, app(DossieDocx::class)->gerar($payload));

    $zip = new ZipArchive;
    $zip->open($arquivo);

    expect(simplexml_load_string((string) $zip->getFromName('word/document.xml')))->not->toBeFalse();

    $zip->close();
    @unlink($arquivo);
});
