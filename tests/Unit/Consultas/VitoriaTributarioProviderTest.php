<?php

use App\Services\Consultas\Providers\VitoriaTributarioProvider;
use App\Support\Consultas\InscricaoImobiliaria;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Prefeitura de Vitória (tributario.vitoria.es.gov.br, ASP.NET), certidão do imóvel pela INSCRIÇÃO FISCAL
 * (01/12/2026). Páginas reais com ViewState, chave do relatório e inscrição trocados; o PDF é sintético, com
 * as frases da certidão emitida naquele dia.
 */
const VIT_URL = 'https://tributario.vitoria.es.gov.br/Servicos/CertidaoNegativa/CertidaoNegativa.aspx';

function vitPagina(string $nome): string
{
    return file_get_contents(base_path('tests/Fixtures/PrefeituraImovel/vitoria_'.$nome));
}

function vitPdf(string $titulo = 'Certidão Negativa de Débitos', string $inscricao = '12345678'): string
{
    $texto = "Prefeitura Municipal de Vitória | Secretaria de Fazenda | {$titulo} | Emissão : 01/12/2026 - 11:15h"
        ." | TIPO CADASTRO....: Tributos Imobiliários | INSCR.FISCAL.........: {$inscricao}"
        .' | INSCR.IMOBILIÁRIA: 07.01.103.0159.004 FACE: 1'
        .' | Documento válido até o dia 30/01/2027 e abrange apenas a Inscrição Fiscal identificada.'
        .' | Entre com a chave: | ef77a6df-a466-44a6-97eb-82e9e28e8858';
    $literais = implode(' ', array_map(fn (string $t) => '('.$t.') Tj', explode(' | ', $texto)));
    $stream = gzcompress(mb_convert_encoding($literais, 'Windows-1252', 'UTF-8'));

    return "%PDF-1.4\n1 0 obj\n<< /Length ".strlen($stream)." /Filter /FlateDecode >>\nstream\n".$stream."\nendstream\nendobj\n%%EOF";
}

/** Portal falso. `busca`: a página depois do Enviar; `relatorio`: o corpo do PDF. */
function vitPortal(array $opcoes = [], ?array &$registro = null): void
{
    $registro = ['posts' => [], 'relatorios' => []];
    Http::swap(new \Illuminate\Http\Client\Factory);

    Http::fake(function (Request $request) use ($opcoes, &$registro) {
        $url = $request->url();
        $html = ['Content-Type' => 'text/html; charset=utf-8'];

        if (str_contains($url, '/ExibirRelatorioRetPDF.aspx')) {
            $registro['relatorios'][] = $url;
            $corpo = $opcoes['relatorio'] ?? vitPdf();

            return Http::response($corpo, 200, ['Content-Type' => str_starts_with($corpo, '%PDF') ? 'application/pdf; charset=utf-8' : $html['Content-Type']]);
        }

        if (! str_contains($url, '/CertidaoNegativa.aspx')) {
            return Http::response('', 404);
        }

        if ($request->method() === 'GET') {
            return Http::response($opcoes['formulario'] ?? vitPagina('form.html'), 200, $html);
        }

        $registro['posts'][] = $request->data();

        return Http::response($opcoes['busca'] ?? vitPagina('negativa.html'), 200, $html);
    });
}

function vitConsultar(array $params = [])
{
    return (new VitoriaTributarioProvider)->consultar('x', $params + [
        'inscricao' => '12345678', 'base_url' => 'https://tributario.vitoria.es.gov.br/Servicos', 'municipio' => 'Vitória', 'uf' => 'ES', 'sistema' => 'vitoria_tributario',
    ]);
}

it('busca pela inscrição fiscal, abre o relatório do botão Emitir e lê a certidão', function () {
    vitPortal([], $registro);

    $r = vitConsultar();

    expect($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        ->and($r->raw['emitida'])->toBeTrue()
        ->and($r->raw['status'])->toBe('Negativa')
        ->and($r->raw['emissao_data'])->toBe('01/12/2026')
        ->and($r->raw['data_validade'])->toBe('30/01/2027')
        ->and($r->raw['codigo_autenticidade'])->toBe('ef77a6df-a466-44a6-97eb-82e9e28e8858')
        ->and(base64_decode($r->raw['certidao_pdf_base64']))->toStartWith('%PDF')
        ->and($registro['posts'][0])->toMatchArray([
            'ctl00$conteudo$rblTipoDocumento' => 'Inscricao Fiscal',
            'ctl00$conteudo$txtTermoBusca' => '12345678',
            'ctl00$conteudo$btnEnviar' => 'Enviar',
            '__VIEWSTATE' => 'ESTADOFALSO',
        ])
        ->and($registro['relatorios'])->toBe(['https://tributario.vitoria.es.gov.br/Servicos/CertidaoNegativa/ExibirRelatorioRetPDF.aspx?qs=CHAVEFALSA']);
});

it('regularidade é positiva com efeito de negativa', function () {
    vitPortal(['relatorio' => vitPdf('Certidão de Regularidade de Tributos Imobiliários')]);

    expect(vitConsultar()->raw['status'])->toBe('Positiva com efeito de negativa');
});

it('inscrição fiscal inválida é nao_encontrado, sem pedir relatório', function () {
    vitPortal(['busca' => vitPagina('invalida.html')], $registro);

    $r = vitConsultar();

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->mensagem)->toContain('Inscrição Fiscal inválida')
        ->and($registro['relatorios'])->toBe([]);
});

it('recusa com pendência na caixa vermelha é positiva sem documento, com a frase', function () {
    vitPortal(['busca' => str_replace('Inscrição Fiscal inválida! Favor conferí-la.', 'Existem débitos para esta inscrição.', vitPagina('invalida.html'))]);

    $r = vitConsultar();

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['emitida'])->toBeFalse()
        ->and($r->raw['status'])->toBe('Positiva')
        ->and($r->raw['mensagem'])->toContain('Existem débitos');
});

it('outra frase na caixa vermelha é fatal com a frase, sem veredito', function () {
    vitPortal(['busca' => str_replace('Inscrição Fiscal inválida! Favor conferí-la.', 'Sistema indisponível no momento.', vitPagina('invalida.html'))]);

    $r = vitConsultar();

    expect($r->status)->toBe('fatal')->and($r->mensagem)->toContain('Sistema indisponível')->and($r->raw)->not->toHaveKey('status');
});

it('certidão de outra inscrição nunca é entregue', function () {
    vitPortal(['relatorio' => vitPdf(inscricao: '12345679')]);

    $r = vitConsultar();

    expect($r->status)->toBe('retry')->and($r->raw)->not->toHaveKey('certidao_pdf_base64');
});

it('erro de conversão do servidor, relatório sem PDF, tela mudada e portal fora são retry', function () {
    vitPortal(['busca' => str_replace('</form>', "<script>msgs.push('Input string was not in a correct format.');</script></form>", vitPagina('form.html'))]);
    expect(vitConsultar()->status)->toBe('retry');

    vitPortal(['relatorio' => '<html>erro</html>']);
    expect(vitConsultar()->status)->toBe('retry');

    vitPortal(['formulario' => '<html>manutenção</html>'], $registro);
    expect(vitConsultar()->status)->toBe('retry')->and($registro['posts'])->toBe([]);

    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(fn () => Http::response('', 503));
    expect(vitConsultar()->status)->toBe('retry');
});

it('a inscrição fiscal é um inteiro de até 10 dígitos: a imobiliária com pontos não serve', function () {
    expect(InscricaoImobiliaria::normalizar('vitoria_tributario', '17021474'))->toBe('17021474')
        ->and(InscricaoImobiliaria::normalizar('vitoria_tributario', '1.702.147-4'))->toBe('17021474')
        ->and(InscricaoImobiliaria::normalizar('vitoria_tributario', '07.01.103.0159.004'))->toBeNull()
        ->and(InscricaoImobiliaria::normalizar('vitoria_tributario', '2147483648'))->toBeNull()
        ->and(InscricaoImobiliaria::normalizar('vitoria_tributario', '0'))->toBeNull();
});
