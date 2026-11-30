<?php

use App\Services\Consultas\Providers\EcidadeImovelProvider;
use App\Support\Consultas\InscricaoImobiliaria;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * e-Cidade (DBSeller), certidão conjunta do imóvel pela matrícula municipal (Niterói, 30/11/2026).
 * Páginas reais, com o CPF/CNPJ e a matrícula trocados.
 */
function ecidadePagina(string $nome): string
{
    return file_get_contents(base_path('tests/Fixtures/PrefeituraImovel/ecidade_'.$nome));
}

function ecidadePdf(string $titulo = 'CERTIDÃO NEGATIVA', string $matricula = '1234567', string $validade = 'Esta certidão tem VALIDADE por 30 \\(trinta\\) dias a partir da data de emissão.'): string
{
    $texto = "ESTADO DO RIO DE JANEIRO | MUNICIPIO DE NITEROI | SECRETARIA MUNICIPAL DE FAZENDA | {$titulo}"
        .' | CGM: 1 - Nome: CONTRIBUINTE ANONIMIZADO - CNPJ/CPF: 000.***.***-00 | IDENTIFICAÇÃO DO IMÓVEL'
        ." | Matrícula:{$matricula} | Logradouro: RUA EXEMPLO, 47 | Bairro:CENTRO"
        ." | Certificamos para os devidos fins | {$validade} | Niterói, 30 de novembro de 2026"
        .' | Código de Autenticidade da Certidão | 12220103116202951000847125826190990 | Data: 30-11-2026 - 10:22:21';
    $literais = implode(' ', array_map(fn (string $t) => '('.$t.') Tj', explode(' | ', $texto)));
    $stream = gzcompress(mb_convert_encoding($literais, 'Windows-1252', 'UTF-8'));

    return "%PDF-1.4\n1 0 obj\n<< /Length ".strlen($stream)." /Filter /FlateDecode >>\nstream\n".$stream."\nendstream\nendobj\n%%EOF";
}

/**
 * Portal falso. Opções: `existentes` (matrículas que a busca acha), `tipo` (número do tipo no link da
 * certidão: 2 negativa, 1 positiva, 0 positiva com efeito de negativa), `linkDe` (matrícula que o portal devolve no link,
 * para simular outro imóvel), `documento`, `formulario`, `lista`.
 */
function ecidadePortal(array $opcoes = [], ?array &$registro = null): void
{
    $registro = ['buscas' => [], 'emissoes' => [], 'gets' => []];
    $existentes = $opcoes['existentes'] ?? ['1234567'];
    $iso = ['Content-Type' => 'text/html; charset=ISO-8859-1'];

    Http::fake(function (Request $request) use ($opcoes, $existentes, &$registro, $iso) {
        $caminho = (string) parse_url($request->url(), PHP_URL_PATH);
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        if ($request->method() === 'GET') {
            $registro['gets'][] = $request->url();
        }

        if (str_ends_with($caminho, '/certidaoimovel003.php')) {
            return Http::response($opcoes['formulario'] ?? ecidadePagina('form.html'), 200, $iso);
        }

        if (str_ends_with($caminho, '/opcoescertidao.php')) {
            $registro['buscas'][] = $request->data();
            $matricula = (string) ($request->data()['matricula1'] ?? '');

            if (! in_array($matricula, $existentes, true)) {
                $erro = base64_encode('erroscripts=Aviso: Os dados informados não conferem. Verifique o número da matrícula ou o CPF/CNPJ indicado!');

                return Http::response("<script>location.href='certidaoimovel003.php?{$erro}'</script>", 200, $iso);
            }

            return Http::response(str_replace('1234567', $opcoes['linkDe'] ?? $matricula, ecidadePagina('opcoes.html')), 200, $iso);
        }

        if (str_ends_with($caminho, '/cai3_certidao.php')) {
            $pagina = str_replace(["js_certidao(2,'MATRICULA','1234567'", '1234567'], ['js_certidao('.($opcoes['tipo'] ?? 2).",'MATRICULA','".($query['matricula'] ?? '')."'", $query['matricula'] ?? ''], ecidadePagina('lista.html'));

            return Http::response($opcoes['lista'] ?? $pagina, 200, $iso);
        }

        if (str_ends_with($caminho, '/cai2_emitecnd001.php')) {
            $registro['emissoes'][] = $query;

            return Http::response($opcoes['documento'] ?? ecidadePdf(), 200, ['Content-Type' => 'application/pdf']);
        }

        return Http::response('', 404);
    });
}

function ecidadeParams(string $inscricao = '1234567'): array
{
    return [
        'inscricao' => $inscricao,
        'inscricao_informada' => $inscricao,
        'sistema' => 'ecidade_matricula',
        'base_url' => 'https://portais.niteroi.rj.gov.br/e-cidadeonline',
        'municipio' => 'Niterói',
        'uf' => 'RJ',
    ];
}

it('emite a negativa: busca a matrícula, escolhe a certidão e baixa o PDF', function () {
    ecidadePortal([], $registro);

    $resposta = (new EcidadeImovelProvider)->consultar('cnd_imovel_municipal', ecidadeParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0)
        ->and($resposta->raw['emitida'])->toBeTrue()
        ->and($resposta->raw['status'])->toBe('Negativa')
        ->and($resposta->raw['inscricao'])->toBe('1234567')
        ->and($resposta->raw['emissao_data'])->toBe('30/11/2026')
        ->and($resposta->raw['data_validade'])->toBe('30/12/2026')
        ->and($resposta->raw['codigo_autenticidade'])->toBe('12220103116202951000847125826190990')
        ->and(base64_decode($resposta->raw['certidao_pdf_base64']))->toStartWith('%PDF');

    expect($registro['buscas'][0])->toMatchArray(['matricula1' => '1234567', 'opcao' => 'm'])
        ->and($registro['emissoes'][0])->toMatchArray(['titulo' => 'MATRICULA', 'origem' => '1234567', 'tipo' => '2', 'indconj' => '1']);
});

it('lê a positiva e a positiva com efeito de negativa pelo título do PDF', function () {
    ecidadePortal(['tipo' => 1, 'documento' => ecidadePdf('CERTIDÃO POSITIVA DE DÉBITO')], $registro);
    $positiva = (new EcidadeImovelProvider)->consultar('cnd_imovel_municipal', ecidadeParams());

    Http::swap(new \Illuminate\Http\Client\Factory);
    ecidadePortal(['tipo' => 0, 'documento' => ecidadePdf('CERTIDÃO POSITIVA COM EFEITO DE NEGATIVA')], $registro);
    $regular = (new EcidadeImovelProvider)->consultar('cnd_imovel_municipal', ecidadeParams());

    expect($positiva->raw['status'])->toBe('Positiva')
        ->and($positiva->raw['emitida'])->toBeTrue()
        ->and($regular->raw['status'])->toBe('Positiva com efeito de negativa')
        ->and($registro['emissoes'][0]['tipo'])->toBe('0');
});

it('matrícula que a prefeitura não conhece é não encontrada, com a frase dela e sem emitir', function () {
    ecidadePortal(['existentes' => []], $registro);

    $resposta = (new EcidadeImovelProvider)->consultar('cnd_imovel_municipal', ecidadeParams('9999999'));

    expect($resposta->status)->toBe('nao_encontrado')
        ->and($resposta->origemRespondeu)->toBeTrue()
        ->and($resposta->raw['mensagem'])->toContain('Os dados informados não conferem')
        ->and($resposta->raw['mensagem'])->not->toContain('erroscripts')
        ->and($registro['emissoes'])->toBe([]);
});

it('portal que devolve outro imóvel nunca emite', function () {
    ecidadePortal(['linkDe' => '7654321'], $registro);

    $resposta = (new EcidadeImovelProvider)->consultar('cnd_imovel_municipal', ecidadeParams());

    expect($resposta->status)->toBe('retry')
        ->and($registro['emissoes'])->toBe([]);
});

it('PDF de outra matrícula ou arquivo que não é PDF nunca vira certidão', function () {
    ecidadePortal(['documento' => ecidadePdf(matricula: '7654321')]);
    $outra = (new EcidadeImovelProvider)->consultar('cnd_imovel_municipal', ecidadeParams());

    Http::swap(new \Illuminate\Http\Client\Factory);
    ecidadePortal(['documento' => '<html>erro</html>']);
    $naoPdf = (new EcidadeImovelProvider)->consultar('cnd_imovel_municipal', ecidadeParams());

    expect($outra->status)->toBe('retry')
        ->and($outra->mensagem)->toContain('não traz a matrícula')
        ->and($naoPdf->status)->toBe('retry')
        ->and($naoPdf->raw)->not->toHaveKey('certidao_pdf_base64');
});

it('matrícula com zero à esquerda a mais ainda confere', function () {
    ecidadePortal(['existentes' => ['01234567']]);

    $resposta = (new EcidadeImovelProvider)->consultar('cnd_imovel_municipal', ecidadeParams('01234567'));

    expect($resposta->status)->toBe('sucesso');
});

it('prefeitura que exige o CPF/CNPJ do dono não é atendida: fatal, sem buscar', function () {
    $formulario = str_replace('var parmdbpref = "f"', 'var parmdbpref = "t"', ecidadePagina('form.html'));
    ecidadePortal(['formulario' => $formulario], $registro);

    $resposta = (new EcidadeImovelProvider)->consultar('cnd_imovel_municipal', ecidadeParams());

    expect($resposta->status)->toBe('fatal')
        ->and($resposta->mensagem)->toContain('CPF/CNPJ')
        ->and($registro['buscas'])->toBe([]);
});

it('imóvel achado sem certidão na lista é fatal com a frase, sem cobrar', function () {
    ecidadePortal(['lista' => '<html><body>Nenhuma certidão disponível</body></html>']);

    $resposta = (new EcidadeImovelProvider)->consultar('cnd_imovel_municipal', ecidadeParams());

    expect($resposta->status)->toBe('fatal')
        ->and($resposta->billable)->toBeFalse();
});

it('o CPF/CNPJ do dono que o portal mostra na tela não é guardado nas páginas coletadas', function () {
    ecidadePortal();

    $resposta = (new EcidadeImovelProvider)->consultar('cnd_imovel_municipal', ecidadeParams());

    $paginas = serialize($resposta->paginas);

    // A tela da busca traz o CPF/CNPJ sem máscara: nem ela nem o que se guarda do resultado.
    expect(ecidadePagina('opcoes.html'))->toContain('00000000000')
        ->and($paginas)->toContain('Certidão liberada para o imóvel')
        ->and($paginas)->not->toContain('00000000000')
        ->and(serialize($resposta->raw))->not->toContain('00000000000');
});

it('sem matrícula ou sem base não chama o portal; portal fora do ar é retry', function () {
    ecidadePortal([], $registro);
    $vazia = (new EcidadeImovelProvider)->consultar('cnd_imovel_municipal', ecidadeParams(''));

    expect($vazia->status)->toBe('fatal')
        ->and($registro['gets'])->toBe([]);

    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(fn () => Http::response('', 503));
    $foraDoAr = (new EcidadeImovelProvider)->consultar('cnd_imovel_municipal', ecidadeParams());

    expect($foraDoAr->status)->toBe('retry');
});

it('a matrícula é só dígitos: o separador sai e o que não é número não roda', function () {
    expect(InscricaoImobiliaria::normalizar('ecidade_matricula', '126.462-1'))->toBe('1264621')
        ->and(InscricaoImobiliaria::normalizar('ecidade_matricula', ' 1264621 '))->toBe('1264621')
        ->and(InscricaoImobiliaria::normalizar('ecidade_matricula', '01264621'))->toBe('01264621')
        ->and(InscricaoImobiliaria::normalizar('ecidade_matricula', '12A4621'))->toBeNull()
        ->and(InscricaoImobiliaria::normalizar('ecidade_matricula', '12345678901'))->toBeNull()
        ->and(InscricaoImobiliaria::normalizar('ecidade_matricula', '0'))->toBeNull();
});
