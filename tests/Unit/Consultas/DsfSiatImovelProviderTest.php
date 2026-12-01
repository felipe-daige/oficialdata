<?php

use App\Services\Consultas\Providers\DsfSiatImovelProvider;
use App\Support\Consultas\InscricaoImobiliaria;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Portal SIAT da DSF, certidão negativa imobiliária pela inscrição (Sorocaba, 01/12/2026). Páginas reais com
 * o endereço do imóvel e a sessão trocados; o PDF é sintético, com as frases da certidão emitida naquele dia.
 */
const DSF_BASE = 'https://portalsiat.sorocaba.sp.gov.br';
const DSF_INSCRICAO = '362110049901004';

function dsfPagina(string $nome): string
{
    return file_get_contents(base_path('tests/Fixtures/PrefeituraImovel/dsf_'.$nome));
}

function dsfPdf(string $titulo = 'CERTIDÃO NEGATIVA IMOBILIÁRIO', string $inscricao = '36.21.10.0499.01.004'): string
{
    $texto = "Prefeitura de Sorocaba | {$titulo} | CERTIDÃO Nº: 0.639.468/26-07 | Certidão via web"
        ." | Inscrição Imobiliária: {$inscricao}"
        .' | existentes, que NÃO há débitos vinculados ao cadastro fiscal acima até a presente data'
        .' | Certidão emitida às 09:51:27 h, do dia 01/12/2026. | Válida até 01/02/2027.'
        .' | Código de autenticidade: 918DF326D6E7DBC7';
    $literais = implode(' ', array_map(fn (string $t) => '('.$t.') Tj', explode(' | ', $texto)));
    $stream = gzcompress(mb_convert_encoding($literais, 'Windows-1252', 'UTF-8'));

    return "%PDF-1.4\n1 0 obj\n<< /Length ".strlen($stream)." /Filter /FlateDecode >>\nstream\n".$stream."\nendstream\nendobj\n%%EOF";
}

/** Portal falso. `pesquisa` e `emissao`: corpos das respostas; `formulario`: a tela. */
function dsfPortal(array $opcoes = [], ?array &$registro = null): void
{
    $registro = ['eventos' => [], 'corpos' => []];
    Http::swap(new \Illuminate\Http\Client\Factory);

    Http::fake(function (Request $request) use ($opcoes, &$registro) {
        $caminho = (string) parse_url($request->url(), PHP_URL_PATH);
        $query = (string) parse_url($request->url(), PHP_URL_QUERY);
        $html = ['Content-Type' => 'text/html;charset=UTF-8'];

        if (! str_contains($caminho, '/dsf_sod_gtm/por/emitircertidaoportalcon.do')) {
            return Http::response('', 404);
        }

        if ($request->method() === 'GET') {
            return Http::response($opcoes['formulario'] ?? dsfPagina('form.html'), 200, $html);
        }

        $registro['eventos'][] = $query;
        $registro['corpos'][] = $request->data();

        if (str_contains($query, 'evento=pesquisaCadastro')) {
            return Http::response($opcoes['pesquisa'] ?? dsfPagina('pesquisa.html'), 200, $html);
        }

        $corpo = $opcoes['emissao'] ?? dsfPdf();

        return Http::response($corpo, 200, ['Content-Type' => str_starts_with($corpo, '%PDF') ? 'application/pdf;charset=UTF-8' : $html['Content-Type']]);
    });
}

function dsfConsultar(array $params = [])
{
    return (new DsfSiatImovelProvider)->consultar('x', $params + [
        'inscricao' => DSF_INSCRICAO, 'base_url' => DSF_BASE.'/', 'municipio' => 'Sorocaba', 'uf' => 'SP', 'sistema' => 'dsf_siat',
    ]);
}

it('pesquisa o imóvel, emite a negativa e lê número, datas e autenticidade', function () {
    dsfPortal([], $registro);

    $r = dsfConsultar();

    expect($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        ->and($r->raw['emitida'])->toBeTrue()
        ->and($r->raw['status'])->toBe('Negativa')
        ->and($r->raw['numero_certidao'])->toBe('0.639.468/26-07')
        ->and($r->raw['emissao_data'])->toBe('01/12/2026')
        ->and($r->raw['data_validade'])->toBe('01/02/2027')
        ->and($r->raw['codigo_autenticidade'])->toBe('918DF326D6E7DBC7')
        ->and(base64_decode($r->raw['certidao_pdf_base64']))->toStartWith('%PDF')
        // A sessão vem no action do formulário.
        ->and($registro['eventos'])->toBe(['evento=pesquisaCadastro', 'evento=Emitir%20Certid%E3o'])
        ->and($registro['corpos'][0])->toMatchArray(['cadastroTipoCadastro' => 'I', 'cadastroCodigoPesquisa' => DSF_INSCRICAO])
        // O tipo é lido da lista pelo nome, e quem emite é a casa, nunca o cliente.
        ->and($registro['corpos'][1])->toMatchArray(['tipoCertidaoImo' => '1085', 'responsavelEmissao_cpfCnpj' => '63112970000107', 'cadastroCodigoPesquisa' => DSF_INSCRICAO]);
});

it('o CPF/CNPJ de quem emite vem da configuração, não do alvo', function () {
    config()->set('consultas.providers.dsf_siat.responsavel_emissao', '11222333000181');
    dsfPortal([], $registro);

    dsfConsultar(['documento_proprietario' => '12345678909']);

    expect($registro['corpos'][1]['responsavelEmissao_cpfCnpj'])->toBe('11222333000181');
});

it('cadastro inexistente é nao_encontrado, sem pedir a emissão', function () {
    dsfPortal(['pesquisa' => dsfPagina('nao_encontrado.html')], $registro);

    $r = dsfConsultar();

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->mensagem)->toContain('Cadastro Imobiliário não encontrado')
        ->and($registro['eventos'])->toBe(['evento=pesquisaCadastro']);
});

it('certidão negada sem motivo é fatal com a frase da prefeitura, sem afirmar débito', function () {
    dsfPortal(['emissao' => dsfPagina('negada.html')]);

    $r = dsfConsultar();

    expect($r->status)->toBe('fatal')
        ->and($r->billable)->toBeFalse()
        ->and($r->origemRespondeu)->toBeTrue()
        ->and($r->mensagem)->toContain('Não é possível emitir a certidão de forma automática')
        ->and($r->raw)->not->toHaveKey('status');
});

it('lê a positiva e a positiva com efeito de negativa pelo título', function (string $titulo, string $status) {
    dsfPortal(['emissao' => dsfPdf($titulo)]);

    expect(dsfConsultar()->raw['status'])->toBe($status);
})->with([
    ['CERTIDÃO POSITIVA IMOBILIÁRIO', 'Positiva'],
    ['CERTIDÃO POSITIVA COM EFEITO DE NEGATIVA IMOBILIÁRIO', 'Positiva com efeito de negativa'],
]);

it('certidão de outra inscrição nunca é entregue', function () {
    dsfPortal(['emissao' => dsfPdf(inscricao: '36.21.10.0499.01.005')]);

    $r = dsfConsultar();

    expect($r->status)->toBe('retry')->and($r->raw)->not->toHaveKey('certidao_pdf_base64');
});

it('sem o tipo negativo na lista, ou tela mudada, é retry sem emitir', function () {
    dsfPortal(['pesquisa' => str_replace('CERTIDÃO NEGATIVA IMOBILIÁRIO', 'OUTRA COISA', dsfPagina('pesquisa.html'))], $registro);
    expect(dsfConsultar()->status)->toBe('retry')->and($registro['eventos'])->toBe(['evento=pesquisaCadastro']);

    dsfPortal(['formulario' => '<html>manutenção</html>'], $registro);
    expect(dsfConsultar()->status)->toBe('retry')->and($registro['eventos'])->toBe([]);
});

it('emissão sem PDF e sem frase conhecida é retry; portal fora também', function () {
    dsfPortal(['emissao' => '<html><body>nada</body></html>']);
    expect(dsfConsultar()->status)->toBe('retry');

    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(fn () => Http::response('', 503));
    expect(dsfConsultar()->status)->toBe('retry');
});

it('a inscrição vai só com dígitos', function () {
    expect(InscricaoImobiliaria::normalizar('dsf_siat', '46.24.44.0263.01.001'))->toBe('462444026301001')
        ->and(InscricaoImobiliaria::normalizar('dsf_siat', '362110049901004'))->toBe('362110049901004')
        ->and(InscricaoImobiliaria::normalizar('dsf_siat', '46.24.44.0263.01.0A1'))->toBeNull()
        ->and(InscricaoImobiliaria::normalizar('dsf_siat', '000'))->toBeNull();
});
