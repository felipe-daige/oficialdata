<?php

use App\Services\Consultas\Providers\CetilCidadaoProvider;
use App\Support\Consultas\InscricaoImobiliaria;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Cetil (Portal do Cidadão), certidão de débitos pelo número do cadastro imobiliário (Araruama,
 * 30/11/2026). Páginas reais, sem dado pessoal.
 */
function cetilPagina(string $nome): string
{
    return file_get_contents(base_path('tests/Fixtures/PrefeituraImovel/cetil_'.$nome));
}

function cetilPdf(string $frase = 'constatamos NÃO EXISTIR débitos referentes a tributos municipais', string $cadastro = '106964-0', string $cabecalho = 'EMISSAO: 30/11/2026 VALIDADE: 28/02/2027 NUMERO: 2026 / 346155'): string
{
    $texto = "{$cabecalho} | Nº CADASTRO : {$cadastro} | PROPRIETARIO: CONTRIBUINTE ANONIMIZADO | CPF : 00000000000"
        .' | LOGRADOURO : RUA EXEMPLO 2 | BAIRRO : CENTRO | INSCRIÇÃO : 1.07.1R.002.0002.00'
        ." | Certificamos que {$frase} no cadastro municipal acima identificado."
        .' | Araruama - RJ, 30 de Novembro de 2026 | CÓDIGO DE CONTROLE: 327131572327131';
    $literais = implode(' ', array_map(fn (string $t) => '('.$t.') Tj', explode(' | ', $texto)));
    $stream = gzcompress(mb_convert_encoding($literais, 'Windows-1252', 'UTF-8'));

    return "%PDF-1.4\n1 0 obj\n<< /Length ".strlen($stream)." /Filter /FlateDecode >>\nstream\n".$stream."\nendstream\nendobj\n%%EOF";
}

/**
 * Portal falso. Opções: `formulario` (página da certidão), `inexistentes` (cadastros não achados),
 * `resposta` (página do POST), `documento` (corpo do download).
 */
function cetilPortal(array $opcoes = [], ?array &$registro = null): void
{
    $registro = ['envios' => [], 'gets' => []];
    $utf = ['Content-Type' => 'text/html;charset=utf-8'];

    Http::fake(function (Request $request) use ($opcoes, &$registro, $utf) {
        $caminho = (string) parse_url($request->url(), PHP_URL_PATH);

        if ($request->method() === 'GET') {
            $registro['gets'][] = $caminho;
        }

        if (str_ends_with($caminho, '/download.jsp')) {
            return Http::response($opcoes['documento'] ?? cetilPdf(), 200, ['Content-Type' => 'application/pdf']);
        }

        if (str_ends_with($caminho, '.hatendimento')) {
            return Http::response('<html>atendimento</html>', 200, $utf);
        }

        if (str_ends_with($caminho, '.hcertidao')) {
            if ($request->method() === 'GET') {
                return Http::response($opcoes['formulario'] ?? cetilPagina('form.html'), 200, $utf);
            }

            $dados = $request->data();
            $registro['envios'][] = $dados;

            if (isset($opcoes['resposta'])) {
                return Http::response($opcoes['resposta'], 200, $utf);
            }

            return in_array((string) $dados['_CADASTROS'], $opcoes['inexistentes'] ?? ['999999'], true)
                ? Http::response(cetilPagina('inexistente.html'), 200, $utf)
                : Http::response(cetilPagina('download.html'), 200, $utf);
        }

        return Http::response('', 404);
    });
}

function cetilParams(string $inscricao = '106964'): array
{
    return [
        'inscricao' => $inscricao,
        'inscricao_informada' => $inscricao,
        'sistema' => 'cetil_cidadao',
        'base_url' => 'https://webapp1-araruama.cidade360.cloud:8443/cidadao',
        'municipio' => 'Araruama',
        'uf' => 'RJ',
    ];
}

it('emite a negativa: escolhe o cadastro imobiliário e a finalidade, e baixa o PDF', function () {
    cetilPortal([], $registro);

    $resposta = (new CetilCidadaoProvider)->consultar('cnd_imovel_municipal', cetilParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0)
        ->and($resposta->raw['emitida'])->toBeTrue()
        ->and($resposta->raw['status'])->toBe('Negativa')
        ->and($resposta->raw['numero_certidao'])->toBe('346155/2026')
        ->and($resposta->raw['emissao_data'])->toBe('30/11/2026')
        ->and($resposta->raw['data_validade'])->toBe('28/02/2027')
        ->and($resposta->raw['codigo_autenticidade'])->toBe('327131572327131')
        ->and($resposta->raw['inscricao'])->toBe('106964')
        ->and(base64_decode($resposta->raw['certidao_pdf_base64']))->toStartWith('%PDF');

    expect($registro['envios'])->toHaveCount(1)
        ->and($registro['envios'][0])->toMatchArray([
            '_EventName' => 'EENTER.', '_TIPOCERTIDAO' => '1', '_TIPOCADASTRO' => '1',
            '_CADASTROS' => '106964', '_CADASTRO' => '106964', '_FINALIDADE' => '1', '_CONTRIBUINTE' => '',
        ])
        // Sem exigência do portal, o nome do requerente não vai.
        ->and($registro['envios'][0]['_NOMEREQUERENTE'])->toBe('');
});

it('a positiva também sai em PDF', function () {
    cetilPortal(['documento' => cetilPdf('constatamos A EXISTÊNCIA de débitos referentes a tributos municipais, em')]);

    $resposta = (new CetilCidadaoProvider)->consultar('cnd_imovel_municipal', cetilParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['emitida'])->toBeTrue()
        ->and($resposta->raw['status'])->toBe('Positiva');
});

it('texto sem negativa nem positiva legível fica sem status, sem supor negativa', function () {
    cetilPortal(['documento' => cetilPdf('constatamos algo que não se lê')]);

    $resposta = (new CetilCidadaoProvider)->consultar('cnd_imovel_municipal', cetilParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['status'])->toBeNull();
});

it('portal que pede o nome do requerente recebe um texto genérico, nunca dado de alguém', function () {
    cetilPortal(['formulario' => str_replace('var nomeresponsavel1 = ["1","N"];', 'var nomeresponsavel1 = ["1","S"];', cetilPagina('form.html'))], $registro);

    $resposta = (new CetilCidadaoProvider)->consultar('cnd_imovel_municipal', cetilParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($registro['envios'][0]['_NOMEREQUERENTE'])->toBe('INTERESSADO');
});

it('cadastro inexistente é não encontrado, com a frase da prefeitura e sem baixar nada', function () {
    cetilPortal([], $registro);

    $resposta = (new CetilCidadaoProvider)->consultar('cnd_imovel_municipal', cetilParams('999999'));

    expect($resposta->status)->toBe('nao_encontrado')
        ->and($resposta->origemRespondeu)->toBeTrue()
        ->and($resposta->raw['mensagem'])->toBe('Cadastro inexistente na base de dados.')
        ->and($registro['gets'])->not->toContain('/cidadao/download.jsp');
});

it('outra recusa da prefeitura é fatal com a frase e sem cobrar', function () {
    $pagina = str_replace('Cadastro inexistente na base de dados.', 'Cadastro com pendência cadastral.', cetilPagina('inexistente.html'));
    cetilPortal(['resposta' => $pagina]);

    $resposta = (new CetilCidadaoProvider)->consultar('cnd_imovel_municipal', cetilParams());

    expect($resposta->status)->toBe('fatal')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->mensagem)->toBe('Cadastro com pendência cadastral.');
});

function cetilPdfMontesClaros(string $frase = 'NÃO HÁ DÉBITOS DE TRIBUTOS', string $cadastro = '1069640'): string
{
    $texto = 'CERTIDÃO Nº 252214/2026 | Consultando nossos arquivos da Secretaria de Finanças do Município de Montes Claros,'
        ." | constatamos que {$frase} em nome de CONTRIBUINTE ANONIMIZADO, | inscrito no CPF/CNPJ 00000000000 , relativo ao IPTU"
        ." | Inscrição Imobiliária.: 01.28.514.0110.001 | Número de Cadastro....: {$cadastro} | FINALIDADE.: Transf. de Imóvel / Financia."
        .' | mandei expedir a presente certidão no dia  30/11/2026 a qual será entregue ao requerente. | Esta certidão é valida até.:30/12/2026'
        .' | Prefeitura de Montes Claros,30 de Novembro de 2026 | 939359729939359 | Código Autenticidade:';
    $literais = implode(' ', array_map(fn (string $t) => '('.$t.') Tj', explode(' | ', $texto)));
    $stream = gzcompress(mb_convert_encoding($literais, 'Windows-1252', 'UTF-8'));

    return "%PDF-1.4\n1 0 obj\n<< /Length ".strlen($stream)." /Filter /FlateDecode >>\nstream\n".$stream."\nendstream\nendobj\n%%EOF";
}

it('lê o modelo de Montes Claros: cadastro com o zero final que o portal manda omitir', function () {
    cetilPortal(['documento' => cetilPdfMontesClaros()]);

    $resposta = (new CetilCidadaoProvider)->consultar('cnd_imovel_municipal', cetilParams('106964'));

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['status'])->toBe('Negativa')
        ->and($resposta->raw['numero_certidao'])->toBe('252214/2026')
        ->and($resposta->raw['emissao_data'])->toBe('30/11/2026')
        ->and($resposta->raw['data_validade'])->toBe('30/12/2026')
        ->and($resposta->raw['codigo_autenticidade'])->toBe('939359729939359');
});

it('Montes Claros: "HÁ DÉBITOS" é positiva, e o cadastro vizinho nunca é aceito', function () {
    cetilPortal(['documento' => cetilPdfMontesClaros('HÁ DÉBITOS DE TRIBUTOS')]);
    $positiva = (new CetilCidadaoProvider)->consultar('cnd_imovel_municipal', cetilParams('106964'));

    Http::swap(new \Illuminate\Http\Client\Factory);
    // 1069641 não é 106964 com o zero final: é outro imóvel.
    cetilPortal(['documento' => cetilPdfMontesClaros(cadastro: '1069641')]);
    $vizinho = (new CetilCidadaoProvider)->consultar('cnd_imovel_municipal', cetilParams('106964'));

    expect($positiva->raw['status'])->toBe('Positiva')
        ->and($vizinho->status)->toBe('retry');
});

it('PDF de outro cadastro, ou que não é PDF, nunca vira certidão', function () {
    cetilPortal(['documento' => cetilPdf(cadastro: '555555-0')]);
    $outro = (new CetilCidadaoProvider)->consultar('cnd_imovel_municipal', cetilParams());

    Http::swap(new \Illuminate\Http\Client\Factory);
    cetilPortal(['documento' => '<html>erro</html>']);
    $naoPdf = (new CetilCidadaoProvider)->consultar('cnd_imovel_municipal', cetilParams());

    expect($outro->status)->toBe('retry')
        ->and($outro->mensagem)->toContain('não traz o cadastro')
        ->and($naoPdf->status)->toBe('retry')
        ->and($naoPdf->raw)->not->toHaveKey('certidao_pdf_base64');
});

it('prefeitura que só emite por CPF ou CNPJ (sem cadastro imobiliário) é fatal, sem enviar', function () {
    $pagina = str_replace('<option value="1">Imobiliário', '', cetilPagina('form.html'));
    cetilPortal(['formulario' => $pagina], $registro);

    $resposta = (new CetilCidadaoProvider)->consultar('cnd_imovel_municipal', cetilParams());

    expect($resposta->status)->toBe('fatal')
        ->and($resposta->mensagem)->toContain('CPF ou CNPJ')
        ->and($registro['envios'])->toBe([]);
});

it('portal que pede sequência numérica (São Pedro) não é atendido', function () {
    cetilPortal(['formulario' => str_replace('</form>', '<input type="text" name="_SEQUENCIAEM" value=""></form>', cetilPagina('form.html'))], $registro);

    $resposta = (new CetilCidadaoProvider)->consultar('cnd_imovel_municipal', cetilParams());

    expect($resposta->status)->toBe('fatal')
        ->and($registro['envios'])->toBe([]);
});

it('o número do cadastro sai só com dígitos e sem o dígito verificador', function () {
    expect(InscricaoImobiliaria::normalizar('cetil_cidadao', '106964'))->toBe('106964')
        ->and(InscricaoImobiliaria::normalizar('cetil_cidadao', '106964-0'))->toBe('106964')
        ->and(InscricaoImobiliaria::normalizar('cetil_cidadao', ' 106.964 '))->toBe('106964')
        ->and(InscricaoImobiliaria::normalizar('cetil_cidadao', '12A4621'))->toBeNull()
        ->and(InscricaoImobiliaria::normalizar('cetil_cidadao', '0'))->toBeNull()
        ->and(InscricaoImobiliaria::normalizar('cetil_cidadao', ''))->toBeNull();
});

it('sem cadastro não chama o portal; portal fora do ar é retry', function () {
    cetilPortal([], $registro);

    expect((new CetilCidadaoProvider)->consultar('cnd_imovel_municipal', cetilParams(''))->status)->toBe('fatal')
        ->and($registro['gets'])->toBe([]);

    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(fn () => Http::response('', 503));

    expect((new CetilCidadaoProvider)->consultar('cnd_imovel_municipal', cetilParams())->status)->toBe('retry');
});
