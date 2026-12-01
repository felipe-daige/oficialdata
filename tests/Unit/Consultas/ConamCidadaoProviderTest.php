<?php

use App\Services\Consultas\Providers\ConamCidadaoProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Portal do cidadão da Conam (`portal.cidadao.conam.com.br/{cidade}`), certidão negativa de
 * tributos imobiliários pela inscrição ou pelo código do cadastro.
 *
 * Medido em 30/11/2026: Ferraz de Vasconcelos e Poá emitiram negativa, Caieiras emitiu positiva em
 * PDF; Ferraz, Poá e Caçapava responderam "Existem débitos/Consta Débito para este cadastro" sem
 * botão de imprimir. Fixtures com proprietário, inscrição, código e o JSON `dados` trocados.
 */
function conamPagina(string $nome): string
{
    return file_get_contents(base_path('tests/Fixtures/PrefeituraImovel/conam_'.$nome));
}

/** PDF mínimo com o texto num stream comprimido (literais separados por " | "). */
function conamPdf(string $texto = ''): string
{
    $texto = $texto !== '' ? $texto : 'Prefeitura Municipal de Ferraz de Vasconcelos | CERTIDÃO NEGATIVA DE TRIBUTOS IMOBILIÁRIOS Nro: 4160/2026'
        .' | Inscrição cadastral: | 1000100010000 | Controle: | 0012345 | Proprietário: | CONTRIBUINTE ANONIMIZADO'
        .' | certifica que NÃO CONSTAM, até a presente data, débitos | sua validade é de 180 dias.'
        .' | Ferraz de Vasconcelos 30/11/2026 às 04:24:19 | Número de controle : 1f7901639f1d737c1f74e9e0aff46bd0';
    $literais = implode(' ', array_map(fn (string $t) => '('.$t.') Tj', explode(' | ', $texto)));
    $stream = gzcompress(mb_convert_encoding($literais, 'Windows-1252', 'UTF-8'));

    return "%PDF-1.3\n1 0 obj\n<< /Length ".strlen($stream)." /Filter /FlateDecode >>\nstream\n".$stream."\nendstream\nendobj\n%%EOF";
}

/**
 * Portal falso. Opções: `formulario` (fixture da tela), `achados` (inscrição ou código → fixture
 * de resultado), `documento` (corpo do imprimir).
 *
 * @param  array<string, mixed>  $opcoes
 */
function conamPortal(array $opcoes = [], ?array &$registro = null): void
{
    $registro = ['buscas' => [], 'impressoes' => [], 'gets' => []];
    $achados = $opcoes['achados'] ?? ['1000100010000' => 'resultado_negativa.html'];
    $iso = ['Content-Type' => 'text/html; charset=ISO-8859-1'];

    Http::fake(function (Request $request) use ($opcoes, $achados, &$registro, $iso) {
        $caminho = (string) parse_url($request->url(), PHP_URL_PATH);
        $dados = $request->data();

        if ($request->method() === 'GET') {
            $registro['gets'][] = $request->url();

            if (preg_match('#^/teste/?$#', $caminho)) {
                return Http::response(conamPagina('home.html'), 200, $iso);
            }

            if (str_ends_with($caminho, '/certidao_imobiliario.php')) {
                return Http::response(conamPagina($opcoes['formulario'] ?? 'form.html'), 200, $iso);
            }
        }

        if ($request->method() === 'POST' && str_contains($caminho, 'certidao_imobiliario')) {
            if (($dados['comportamento'] ?? '') === 'imprimir') {
                $registro['impressoes'][] = $dados;

                return Http::response($opcoes['documento'] ?? conamPdf(), 200, ['Content-Type' => 'application/pdf']);
            }

            $registro['buscas'][] = $dados;
            $chave = (string) (($dados['frm_inscricao_imobiliaria'] ?? '') ?: ($dados['frm_codigo_imobiliario'] ?? ''));

            $pagina = conamPagina($achados[$chave] ?? 'resultado_nenhum.html');

            $pagina = $opcoes['pagina'] ?? $pagina;

            return Http::response(isset($opcoes['botao']) ? str_replace('Visualizar/Imprimir', $opcoes['botao'], $pagina) : $pagina, 200, $iso);
        }

        return Http::response('', 404);
    });
}

function conamParams(string $inscricao = '1000100010000'): array
{
    return [
        'inscricao' => $inscricao,
        'inscricao_informada' => $inscricao,
        'sistema' => 'conam_cidadao',
        'base_url' => 'https://portal.cidadao.conam.com.br/teste',
        'municipio' => 'Ferraz de Vasconcelos',
        'uf' => 'SP',
    ];
}

it('emite a negativa: acha a página pela home, pesquisa a inscrição e imprime o PDF', function () {
    conamPortal([], $registro);

    $resposta = (new ConamCidadaoProvider)->consultar('cnd_imovel_municipal', conamParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->raw['emitida'])->toBeTrue()
        ->and($resposta->raw['status'])->toBe('Negativa')
        ->and($resposta->raw['numero_certidao'])->toBe('4160/2026')
        ->and($resposta->raw['emissao_data'])->toBe('30/11/2026')
        ->and($resposta->raw['data_validade'])->toBe('29/05/2027')
        ->and($resposta->raw['codigo_autenticidade'])->toBe('1f7901639f1d737c1f74e9e0aff46bd0')
        ->and($resposta->raw['codigo_imovel'])->toBe('0012345')
        ->and($resposta->raw['inscricao'])->toBe('1000100010000')
        ->and(base64_decode($resposta->raw['certidao_pdf_base64']))->toStartWith('%PDF');

    expect($registro['buscas'][0])->toMatchArray(['comportamento' => '', 'frm_inscricao_imobiliaria' => '1000100010000'])
        // O imprimir reenvia o formulário do resultado como veio: o JSON `dados` e a situação.
        ->and($registro['impressoes'][0]['comportamento'])->toBe('imprimir')
        ->and($registro['impressoes'][0]['frm_situacao'])->toBe('negativa')
        ->and($registro['impressoes'][0]['dados'])->not->toBe('');
});

it('botão "Imprimir" (Barra Bonita) vale como "Visualizar/Imprimir"', function () {
    conamPortal(['botao' => 'Imprimir'], $registro);

    $resposta = (new ConamCidadaoProvider)->consultar('cnd_imovel_municipal', conamParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['emitida'])->toBeTrue()
        ->and($registro['impressoes'])->toHaveCount(1);
});

it('"Imprimir" fora do formulário da certidão não libera nada', function () {
    $pagina = str_replace('</body>', '<form name="outro" action="/x" method="POST"><button type="submit">Imprimir</button></form></body>', conamPagina('resultado_debito.html'));
    conamPortal(['achados' => ['1000100020000' => 'resultado_debito.html'], 'pagina' => $pagina], $registro);

    expect($pagina)->toContain('<button type="submit">Imprimir</button>');

    $resposta = (new ConamCidadaoProvider)->consultar('cnd_imovel_municipal', conamParams('1000100020000'));

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['emitida'])->toBeFalse()
        ->and($registro['impressoes'])->toBe([]);
});

it('imóvel com débito sem botão de imprimir: positiva não emitida, com a frase da prefeitura', function () {
    conamPortal(['achados' => ['1000100020000' => 'resultado_debito.html']], $registro);

    $resposta = (new ConamCidadaoProvider)->consultar('cnd_imovel_municipal', conamParams('1000100020000'));

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->origemRespondeu)->toBeTrue()
        ->and($resposta->raw['emitida'])->toBeFalse()
        ->and($resposta->raw['status'])->toBe('Positiva')
        ->and($resposta->raw['mensagem'])->toBe('Existem débitos para este cadastro')
        ->and($registro['impressoes'])->toBe([]);
});

it('inscrição inexistente volta não encontrado, sem imprimir', function () {
    conamPortal(['achados' => []], $registro);

    $resposta = (new ConamCidadaoProvider)->consultar('cnd_imovel_municipal', conamParams('9999999999999'));

    expect($resposta->status)->toBe('nao_encontrado')
        ->and($resposta->mensagem)->toBe('Nenhum registro encontrado.')
        ->and($registro['impressoes'])->toBe([]);
});

it('inscrição não achada com até 7 dígitos tenta de novo como código do cadastro', function () {
    conamPortal(['achados' => ['0012345' => 'resultado_negativa.html']], $registro);

    $resposta = (new ConamCidadaoProvider)->consultar('cnd_imovel_municipal', conamParams('12345'));

    expect($resposta->status)->toBe('sucesso')
        ->and($registro['buscas'])->toHaveCount(2)
        ->and($registro['buscas'][0]['frm_inscricao_imobiliaria'])->toBe('12345')
        ->and($registro['buscas'][1]['frm_codigo_imobiliario'])->toBe('0012345')
        ->and($registro['buscas'][1])->not->toHaveKey('frm_inscricao_imobiliaria');
});

it('cidade que só pede o código do cadastro manda o código com 7 casas', function () {
    conamPortal(['formulario' => 'form_codigo.html', 'achados' => ['0012345' => 'resultado_negativa.html']], $registro);

    $resposta = (new ConamCidadaoProvider)->consultar('cnd_imovel_municipal', conamParams('12345'));

    expect($resposta->status)->toBe('sucesso')
        ->and($registro['buscas'])->toHaveCount(1)
        ->and($registro['buscas'][0]['frm_codigo_imobiliario'])->toBe('0012345');
});

it('resultado de outro imóvel nunca é impresso', function () {
    // A busca devolve o imóvel 1000100010000; o pedido foi de 1000100099999.
    conamPortal(['achados' => ['1000100099999' => 'resultado_negativa.html']], $registro);

    $resposta = (new ConamCidadaoProvider)->consultar('cnd_imovel_municipal', conamParams('1000100099999'));

    expect($resposta->status)->toBe('retry')
        ->and($registro['impressoes'])->toBe([]);
});

it('cidade com reCAPTCHA não pesquisa (fechada até ter o caminho do token)', function () {
    conamPortal(['formulario' => 'form_recaptcha.html'], $registro);

    $resposta = (new ConamCidadaoProvider)->consultar('cnd_imovel_municipal', conamParams());

    expect($resposta->status)->toBe('fatal')
        ->and($resposta->mensagem)->toContain('reCAPTCHA')
        ->and($registro['buscas'])->toBe([]);
});

it('lê a positiva em PDF (Caieiras): N.º, data por extenso, validade em dias e link de veracidade', function () {
    $pdf = conamPdf('Prefeitura Municipal de Caieiras | CERTIDÃO POSITIVA DE DÉBITOS IMOBILIÁRIO | N.º 59693/ 2026'
        .' | certifica a | EXISTÊNCIA DE DÉBITOS | Identificação/ BC: 1000100010000'
        .' | Veracidade: https://autenticidade.cidadao.conam.com.br/caieiras/8efa7a92-1d7d-415a-a0d8-aaa86cd6fdd3'
        // Parênteses escapados, como o gerador do PDF real escreve dentro do literal.
        .' | Caieiras, 30 de Novembro de 2026 às \\(hora\\) | sua validade é de 30 \\(trinta\\) dias após sua emissão.');
    conamPortal(['documento' => $pdf]);

    $resposta = (new ConamCidadaoProvider)->consultar('cnd_imovel_municipal', conamParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['emitida'])->toBeTrue()
        ->and($resposta->raw['status'])->toBe('Positiva')
        ->and($resposta->raw['numero_certidao'])->toBe('59693/2026')
        ->and($resposta->raw['emissao_data'])->toBe('30/11/2026')
        ->and($resposta->raw['data_validade'])->toBe('30/12/2026')
        ->and($resposta->raw['codigo_autenticidade'])->toBe('8efa7a92-1d7d-415a-a0d8-aaa86cd6fdd3');
});

it('aceita o PDF que imprime a inscrição com pontos (Poá) e sem validade fixa', function () {
    $pdf = conamPdf('Prefeitura do Município de Poá | CERTIDÃO NEGATIVA DE TRIBUTOS IMOBILIÁRIOS Nro: 2984/2026'
        .' | Inscrição Cadastral 10001.00.01.0000 Registro : 0012345 | CERTIDÃO EMITIDA NO DIA 30/11/2026 às 04:25:17 horas.'
        .' | As informações prestadas têm validade dentro do exercicio fiscal quando pago em cota única'
        .' | Número de controle : c8160b64b74010173196d14e872b0028');
    conamPortal(['documento' => $pdf]);

    $resposta = (new ConamCidadaoProvider)->consultar('cnd_imovel_municipal', conamParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['numero_certidao'])->toBe('2984/2026')
        ->and($resposta->raw['emissao_data'])->toBe('30/11/2026')
        ->and($resposta->raw['data_validade'])->toBeNull();
});

it('lê a validade em meses (Itapeva: "06 (seis) meses a partir de sua emissão")', function () {
    $pdf = conamPdf('PREFEITURA MUNICIPAL DE ITAPEVA | CERTIDÃO NEGATIVA DE TRIBUTOS IMOBILIÁRIOS Nro: 4069/2026'
        .' | Inscrição cadastral: 1000100010000 Código: 0012345'
        .' | A presente Certidão tem validade de 06 \\(seis\\) meses a partir de sua emissão, conforme o art. 121,'
        .' | Itapeva 30/11/2026 às 08:38:05 | Número de controle : 5c2a1dcd3a40d9e02847d5d290998b08');
    conamPortal(['documento' => $pdf]);

    $resposta = (new ConamCidadaoProvider)->consultar('cnd_imovel_municipal', conamParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['status'])->toBe('Negativa')
        ->and($resposta->raw['numero_certidao'])->toBe('4069/2026')
        ->and($resposta->raw['emissao_data'])->toBe('30/11/2026')
        ->and($resposta->raw['data_validade'])->toBe('30/05/2027');
});

it('lê as positivas impressas de Porto Ferreira, Santa Rita e Igaraçu: número e validade de cada modelo', function () {
    $ler = function (string $texto) {
        conamPortal(['documento' => conamPdf($texto)]);

        return (new ConamCidadaoProvider)->consultar('cnd_imovel_municipal', conamParams())->raw;
    };

    // Porto Ferreira: número no cabeçalho, validade em dias a partir da emissão por extenso.
    Http::swap(new \Illuminate\Http\Client\Factory);
    $porto = $ler('CERTIDÃO POSITIVA DE DÉBITOS IMOBILIÁRIO | Número: 12745 | CERTIFICA-SE que encontra-se em DÉBITO'
        .' | Inscrição: 1000100010000 Código: 0012345 | Emitido em: 30 de Novembro de 2026 | Validade da Certidão: 30 \\(trinta\\) dias.');

    expect($porto['status'])->toBe('Positiva')
        ->and($porto['numero_certidao'])->toBe('12745')
        ->and($porto['emissao_data'])->toBe('30/11/2026')
        ->and($porto['data_validade'])->toBe('30/12/2026');

    // Santa Rita do Passa Quatro: sem número, "valido até 90 (noventa) dias".
    Http::swap(new \Illuminate\Http\Client\Factory);
    $santaRita = $ler('CERTIDÃO POSITIVA DE DÉBITOS MUNICIPAIS | Inscrição Cadastral: 1000100010000 Código: 0012345'
        .' | Data de emissão: 30 de Novembro de 2026 | Valido até 90 \\(noventa\\) dias apos a data de emissão');

    expect($santaRita['numero_certidao'])->toBeNull()
        ->and($santaRita['data_validade'])->toBe('28/02/2027');

    // Igaraçu do Tietê: Nº CERTIDÃO no cabeçalho e data de validade por extenso em dd/mm/aaaa.
    Http::swap(new \Illuminate\Http\Client\Factory);
    $igaracu = $ler('CERTIDÃO POSITIVA DE DÉBITOS | Nº CERTIDÃO 809/2026 | Inscrição Cadastral: 1000100010000 Código: 0012345'
        .' | Igaraçu, 30 de Novembro de 2026 | Válido até 31/12/2026');

    expect($igaracu['numero_certidao'])->toBe('809/2026')
        ->and($igaracu['data_validade'])->toBe('31/12/2026');
});

it('documento que não é PDF ou PDF de outro imóvel nunca vira certidão', function () {
    conamPortal(['documento' => '<html>erro</html>']);
    $naoPdf = (new ConamCidadaoProvider)->consultar('cnd_imovel_municipal', conamParams());

    conamPortal(['documento' => conamPdf('CERTIDÃO NEGATIVA DE TRIBUTOS IMOBILIÁRIOS Nro: 1/2026 | Inscrição cadastral: 7777777777777 | Controle: 0099999')]);
    $outro = (new ConamCidadaoProvider)->consultar('cnd_imovel_municipal', conamParams());

    expect($naoPdf->status)->toBe('retry')
        ->and($naoPdf->raw)->not->toHaveKey('certidao_pdf_base64')
        ->and($outro->status)->toBe('retry');
});

it('sem inscrição não chama o portal', function () {
    Http::fake();

    $resposta = (new ConamCidadaoProvider)->consultar('cnd_imovel_municipal', conamParams(''));

    expect($resposta->status)->toBe('fatal');
    Http::assertNothingSent();
});
