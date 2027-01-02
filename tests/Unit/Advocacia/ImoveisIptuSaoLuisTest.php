<?php

use App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte;
use App\Services\Consultas\Fontes\Advocacia\ImoveisIptuFonte;
use App\Services\Consultas\Providers\StmSaoLuisProvider;
use App\Services\Patrimonio\PatrimonioService;
use App\Support\Bem;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** As telas repetem a marcação real do STM (JSF com RichFaces 3), medida em 02/01/2027, com dados fictícios. */
const STM = 'https://stm.semfaz.saoluis.ma.gov.br';

function stmDesafio(): array
{
    return ['parameters' => ['algorithm' => 'PBKDF2/SHA-256', 'cost' => 1, 'expiresAt' => time() + 600, 'keyLength' => 32,
        'keyPrefix' => '00', 'nonce' => '93d4f49e0ab7995e2f1d1a2187dc0462', 'salt' => '1470ef0ad0b745c84f7a1c360f3837e7'], 'signature' => 'x'];
}

function stmLista(array $linhas, array $paginas = []): string
{
    $trs = implode('', array_map(fn ($l, $i) => "<tr><td id=\"formIptu:itImoveis:{$i}:a\">{$l[0]}</td><td>{$l[1]}</td><td>Imprimir</td></tr>", $linhas, array_keys($linhas)));
    $links = implode('', array_map(fn ($p) => "<td onclick=\"Event.fire(this, 'rich:datascroller:onscroll', {'page': '{$p}'});\">{$p}</td>", $paginas));

    return '<html><body><div class="pf-messages"></div><table id="formIptu:itImoveis"><tfoot><tr>'.$links.'</tr></tfoot>'
        .'<tbody id="formIptu:itImoveis:tb">'.$trs.'</tbody></table>'
        ."<script>new Richfaces.Datascroller('formIptu:itImoveis:j_id66', function(event){});</script></body></html>";
}

function stmMensagem(string $texto): string
{
    return '<html><body><div class="pf-messages"><div class="pf-messages-warn"><span class="pf-messages-warn-detail">'.$texto.'</span></div></div></body></html>';
}

/** Responde a busca de imóveis: a 1ª página é a resposta do botão, as demais vêm pelo paginador. */
function stmBusca(string $resposta, array $outras = []): void
{
    Http::fake(function (Request $r) use ($resposta, $outras) {
        if (str_contains($r->url(), 'altcha/desafio')) {
            return Http::response(stmDesafio());
        }
        if ($r->method() === 'GET') {
            return Http::response('<form id="formIptu"><input type="hidden" name="formIptu" value="formIptu">'
                .'<input type="radio" checked="checked" name="formIptu:cmbTipoPessoa" id="formIptu:cmbTipoPessoa:0" value="1">'
                .'<input type="radio" name="formIptu:cmbTipoPessoa" id="formIptu:cmbTipoPessoa:1" value="2" onchange="A4J.AJAX.Submit(\'formIptu\',event,{\'parameters\':{\'formIptu:j_id17\':\'formIptu:j_id17\'} } )">'
                .'<input type="text" name="formIptu:j_id22"><input type="hidden" name="javax.faces.ViewState" value="j_id1">'
                .'<a id="formIptu:j_id42"> Consultar Imóvel</a></form>');
        }
        $d = $r->data();

        return match (true) {
            isset($d['formIptu:j_id17']) => Http::response('<html><body><input type="text" name="formIptu:j_id29"></body></html>'),
            isset($d['formIptu:itImoveis:j_id66']) => Http::response($outras[$d['formIptu:itImoveis:j_id66']] ?? ''),
            isset($d['formIptu:j_id42']) => Http::response($d['formIptu:j_id29'] === '11222333000181' && $d['formIptu:cmbTipoPessoa'] === '2'
                && filled($d['altcha']) && $d['altcha'] === $d['formIptu:altchaPayload'] ? $resposta : 'pedido errado'),
        };
    });
}

/** Responde a certidão: o resultado muda conforme o modelo pedido. */
function stmCertidao(array $porModelo, ?string $pdf = null): void
{
    Http::fake(function (Request $r) use ($porModelo, $pdf) {
        if (str_contains($r->url(), 'altcha/desafio')) {
            return Http::response(stmDesafio());
        }
        if (str_contains($r->url(), 'emissaoSucesso')) {
            return Http::response($r->method() === 'POST' ? $pdf
                : '<form id="j_id10" action="/credenciamento/jsp/emissaoCertidao/emissaoSucesso.jsf"><input type="hidden" name="j_id10" value="j_id10"><a id="j_id10:btImprimirCertidao">Imprimir Certidão</a></form>');
        }
        if ($r->method() === 'GET') {
            return Http::response('<form id="j_id4" action="/credenciamento/jsp/emissaoCertidao/emissaoPublicaCertidao.jsf"></form><form id="j_id11">'
                .'<input type="radio" checked="checked" name="j_id11:j_id19" id="j_id11:j_id19:0" value="1">'
                .'<input type="radio" name="j_id11:j_id19" id="j_id11:j_id19:2" value="3" onchange="A4J.AJAX.Submit(\'j_id11\',event,{\'parameters\':{\'j_id11:j_id23\':\'j_id11:j_id23\'} } )">'
                .'<input type="hidden" name="javax.faces.ViewState" value="j_id1"><a id="j_id11:j_id58"> Emitir certidão</a></form>');
        }
        $d = $r->data();
        $tela = '<html><body>Inscrição Imobiliária*: <input type="text" name="j_id11:j_id30"><a class="btn btn-success add-on" href="#" id="j_id11:j_id31"></a>'
            .'<select name="j_id11:colecaoModelos"><option value="40">CERTIDÃO POSITIVA COM EFEITO DE NEGATIVA DO CADASTRO IMOBILIÁRIO</option><option value="39">CERTIDÃO NEGATIVA DO CADASTRO IMOBILIÁRIO</option></select>'
            .'<input type="text" name="j_id11:j_id48" maxlength="280"></body></html>';

        return match (true) {
            isset($d['j_id11:j_id23']) => Http::response($tela),
            isset($d['j_id11:j_id31']) => Http::response($porModelo['lupa'] ?? '<html><body>ok</body></html>'),
            default => ($porModelo[$d['j_id11:colecaoModelos']] ?? null) === 'emitida'
                ? Http::response('<html></html>', 200, ['Ajax-Response' => 'redirect', 'Location' => 'emissaoSucesso.jsf'])
                : Http::response($porModelo[$d['j_id11:colecaoModelos']] ?? ''),
        };
    });
}

it('junta todas as páginas da lista', function () {
    stmBusca(stmLista([['00000000000000001', 'RUA A 1'], ['00000000000000002', 'RUA B 2']], [2]),
        ['2' => stmLista([['00000000000000003', 'RUA C 3']])]);

    $r = (new StmSaoLuisProvider)->consultar('x', ['documento' => '11.222.333/0001-81']);

    expect($r->status)->toBe('sucesso')->and($r->billable)->toBeFalse()
        ->and(array_column($r->raw['imoveis'], 'inscricao'))->toBe(['00000000000000001', '00000000000000002', '00000000000000003'])
        ->and($r->raw['parcial'])->toBeFalse();
});

it('não entrega lista pela metade quando uma página falha', function () {
    stmBusca(stmLista([['00000000000000001', 'RUA A 1']], [2]));

    expect((new StmSaoLuisProvider)->consultar('x', ['documento' => '11222333000181'])->status)->toBe('retry');
});

it('só diz que não há imóvel quando a prefeitura diz', function (string $tela, string $status) {
    stmBusca($tela);

    expect((new StmSaoLuisProvider)->consultar('x', ['documento' => '11222333000181'])->status)->toBe($status);
})->with([
    'a prefeitura disse' => [stmMensagem('Nenhum resultado foi encontrado'), 'nao_encontrado'],
    'tela em branco' => ['<html><body><div class="pf-messages"></div><span id="formIptu:resultadoConsulta"></span></body></html>', 'retry'],
    'outro aviso' => [stmMensagem('Sistema em atualização'), 'retry'],
]);

it('lê débito e inscrição inexistente sem inventar certidão', function () {
    $debito = stmMensagem('CERO013-003: Certidão não pode ser emitida. Existem débitos para o contribuinte');
    stmCertidao(['39' => $debito, '40' => $debito]);
    $r = (new StmSaoLuisProvider)->consultar('x', ['inscricao' => '00000000000000001']);
    expect($r->status)->toBe('sucesso')->and($r->raw)->toMatchArray(['emitida' => false, 'status' => 'Positiva',
        'mensagem' => 'Certidão não pode ser emitida. Existem débitos para o contribuinte']);
});

it('reconhece a inscrição que não existe mesmo com o acento quebrado do site', function () {
    stmCertidao(['lupa' => stmMensagem('ImÃ³vel nÃ£o encontrado')]);
    $r = (new StmSaoLuisProvider)->consultar('x', ['inscricao' => '00000000000000001']);
    expect($r->status)->toBe('nao_encontrado')->and($r->mensagem)->toBe('Imóvel não encontrado');
});

it('recusa a certidão de outro imóvel', function () {
    stmCertidao(['39' => 'emitida'], '%PDF-1.5 certidao de outro imovel');

    expect((new StmSaoLuisProvider)->consultar('x', ['inscricao' => '00000000000000001'])->status)->toBe('retry');
});

it('São Luís entra na lista de cidades da certidão de IPTU', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_imovel_municipal']);
    $alvo = ['documento' => '11222333000181', 'imovel_prefeitura' => 'ma:sao-luis', 'inscricao_imobiliaria' => '11.01.0001.0001.000-01'];

    expect((new CndImovelMunicipalFonte)->foraDeCobertura($alvo))->toBeNull()
        ->and((new CndImovelMunicipalFonte)->params($alvo))->toMatchArray(['sistema' => 'stm_sao_luis', 'inscricao' => '11010001000100001']);
});

it('cada inscrição vira um bem, com a certidão pronta para pedir', function () {
    $bloco = (new ImoveisIptuFonte)->normalizar(['imoveis' => [
        ['inscricao' => '00000000000000001', 'endereco' => "AVENIDA DOS HOLANDESES 12 OLHO D' AGUA - 65071380 COND:RESIDENCIAL TAROA;APTO:101;PAVMTO:1°;"],
        ['inscricao' => '00000000000000002', 'endereco' => 'RUA RIO AMAZONAS 17 CONJUNTO RES. GENIPARANA - 65058762 QUADRA:R;'],
    ]], 'sucesso');
    $bens = app(PatrimonioService::class)->extrair($bloco, '11222333000181');

    expect($bens)->toHaveCount(2)
        ->and($bens[1])->toMatchArray(['tipo' => Bem::TIPO_IMOVEL_IPTU, 'identificador' => 'ma:sao-luis:00000000000000002', 'vinculo' => 'contribuinte',
            'descricao' => 'RUA RIO AMAZONAS 17 CONJUNTO RES. GENIPARANA, CEP 65058-762, QUADRA R', 'municipio' => 'São Luís', 'uf' => 'MA', 'fonte' => 'imoveis_iptu'])
        ->and($bens[0]['detalhes'])->toMatchArray(['tipo_imovel' => 'apartamento', 'inscricao_imobiliaria' => '00000000000000001'])
        ->and($bloco['imoveis_iptu']['mensagem'])->toContain('Constam 2 imóveis', 'quem confirma o dono é a matrícula');
});

it('separa o endereço em rua, bairro, complemento e CEP', function (string $bruto, array $partes) {
    $bloco = (new ImoveisIptuFonte)->normalizar(['imoveis' => [['inscricao' => '00000000000000001', 'endereco' => $bruto]]]);

    expect(ImoveisIptuFonte::partes($bloco['imoveis_iptu']['imoveis'][0]['endereco']))->toBe($partes);
})->with([
    'casa' => ['RUA RIO AMAZONAS 17 CONJUNTO RES. GENIPARANA - 65058762 QUADRA:R;',
        ['logradouro' => 'RUA RIO AMAZONAS, 17', 'bairro' => 'CONJUNTO RES. GENIPARANA', 'complemento' => 'QUADRA R', 'cep' => '65058-762']],
    'apartamento' => ['AVENIDA DOS HOLANDESES/CONS.HILTON 12 CALHAU - 65071380 COND:TAROA;APTO:101;PAVMTO:1;',
        ['logradouro' => 'AVENIDA DOS HOLANDESES / CONS. HILTON, 12', 'bairro' => 'CALHAU', 'complemento' => 'COND TAROA, APTO 101, PAVIMENTO 1', 'cep' => '65071-380', 'unidade' => '101']],
    'sem CEP' => ['AVENIDA UM 999 CENTRO - COND PARQUE, TORRE2, AP.302',
        ['logradouro' => 'AVENIDA UM, 999', 'bairro' => 'CENTRO', 'complemento' => 'COND PARQUE, TORRE 2, AP. 302', 'unidade' => '302']],
    'número no nome da rua' => ['RUA 7 DE SETEMBRO 100 CENTRO - 65000000 S/N', ['logradouro' => 'RUA 7 DE SETEMBRO, 100', 'bairro' => 'CENTRO', 'cep' => '65000-000']],
    'fora do formato' => ['ESTRADA SEM NUMERO', []],
]);

it('sem imóvel a consulta conclui e não cria bem', function () {
    $bloco = (new ImoveisIptuFonte)->normalizar([], 'nao_encontrado');

    expect($bloco['imoveis_iptu']['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and(app(PatrimonioService::class)->extrair($bloco))->toBe([])
        ->and((new ImoveisIptuFonte)->normalizar([], 'retry'))->toBe([]);
});
