<?php

use App\Services\Consultas\Cetesb\LicenciamentoParser;
use App\Services\Consultas\Fontes\Advocacia\CetesbLicenciamentoFonte;
use App\Services\Consultas\Providers\CetesbProvider;
use Illuminate\Support\Facades\Http;

/**
 * CETESB — licenciamento ambiental de São Paulo. Contrato medido em 2026-08-23 (R$ 0, HTTP direto).
 *
 * Os testes miram o que a origem tem de traiçoeiro, e cada caso aqui foi um bug real durante a
 * construção, não hipótese:
 *   1. o HTML é **ISO-8859-1 sem declarar charset**, e a querystring dos links vem MISTA — `razao`
 *      percent-encoded, `muni` com o acento cru E com espaço no meio;
 *   2. `<b>RÓTULO</b></font> - valor` põe uma TAG entre o rótulo e o hífen;
 *   3. rótulo de valor VAZIO deixava o separador guloso atravessar a célula e roubar o cabeçalho
 *      da tabela seguinte;
 *   4. "Nenhuma Ocorrência" é `200` e é NEGATIVA legítima — nunca falha;
 *   5. licenciamento é DADO, não veredito: ter licença é o estado normal de quem opera.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cetesb_licenciamento']);
    config()->set('advocacia.fontes_pf_liberadas', []);
    config()->set('consultas.providers.cetesb.base_url', 'https://cetesb.test/cetesb');
    config()->set('consultas.providers.cetesb.pausa_ms', 0);
    config()->set('consultas.providers.cetesb.max_unidades', 12);
});

/** Nível 1 como a origem devolve: latin1, `muni` cru com espaço, e o anchor repetido num comentário. */
function cetesbListaHtml(): string
{
    $linha = '<a href="processo_resultado2.asp?razao=TELECOMUNICA%C7%D5ES+DE+S%C3O+PAULO&muni=SÃO PAULO'
        .'&logrd=RUA+CARLOS+MARCHAIS&nmuncp=100&nseqnc=705405&cgc=2558157000162">X</a>';

    return mb_convert_encoding(
        '<html><body><table><tr><td>'.$linha.'</td></tr></table>'
        .'<!--'.$linha.'-->'
        .'</body></html>',
        'ISO-8859-1',
        'UTF-8',
    );
}

/** Nível 2: `</font>` entre `</b>` e o hífen, e "Descrição da Atividade" com valor VAZIO. */
function cetesbFichaHtml(string $atividade = ''): string
{
    return mb_convert_encoding(
        '<table>'
        .'<tr><td><font><b>Razão Social</b></font> - TELECOMUNICAÇÕES DE SÃO PAULO</td></tr>'
        .'<tr><td><font><b>Logradouro</b></font> - RUA CARLOS MARCHAIS</td>'
        .'<td><font><b>Nº</b></font> 101</td></tr>'
        .'<tr><td><font><b>Bairro</b></font> - PARQUE DO LAGO</td>'
        .'<td><font><b>CEP</b></font> - 04945-040</td></tr>'
        .'<tr><td><font><b>Município</b></font> - SÃO PAULO</td>'
        .'<td><font><b>CNPJ</b></font> - 02.558.157/0001-62</td></tr>'
        .'<tr><td><font><b>Nº do Cadastro na CETESB</b></font> - 100-0705405</td></tr>'
        .'<tr><td><font><b>Descrição da Atividade - </b></font> '.$atividade.'</td></tr>'
        .'</table><table>'
        .'<tr><td>SD Nº</td><td>Data da SD</td><td>Nº Processo</td><td>Objeto</td>'
        .'<td>Nº Documento</td><td>Situação</td><td>Desde</td></tr>'
        .'<tr><td>33002695</td><td>25/04/2001</td><td>33/00086/01</td><td>PARECER TÉCNICO</td>'
        .'<td>33100124</td><td>Emitida</td><td>19/07/2001</td></tr>'
        .'</table>',
        'ISO-8859-1',
        'UTF-8',
    );
}

it('lê a querystring latin1 mista e não conta duas vezes o anchor comentado', function () {
    $unidades = (new LicenciamentoParser)->unidades(cetesbListaHtml());

    // Um anchor vivo + um dentro de comentário HTML = UMA unidade.
    expect($unidades)->toHaveCount(1)
        // `razao` vem percent-encoded sobre latin1; `muni` vem com o acento CRU e com espaço.
        ->and($unidades[0]['razao_social'])->toBe('TELECOMUNICAÇÕES DE SÃO PAULO')
        ->and($unidades[0]['municipio'])->toBe('SÃO PAULO')
        // 🔴 A regressão que o espaço em "SÃO PAULO" causava: cortar no primeiro branco perdia
        // `nmuncp`/`nseqnc` e a unidade era descartada por não ter como abrir a ficha.
        ->and($unidades[0]['municipio_codigo'])->toBe('100')
        ->and($unidades[0]['sequencia'])->toBe('705405');
});

it('extrai o cadastro sem o hífen separador e sem invadir a célula seguinte', function () {
    $ficha = (new LicenciamentoParser)->unidade(cetesbFichaHtml());

    expect($ficha['cadastro'])
        // O `</font>` entre `</b>` e ` - ` deixava o `- ` colado no valor.
        ->toMatchArray([
            'razao_social' => 'TELECOMUNICAÇÕES DE SÃO PAULO',
            'logradouro' => 'RUA CARLOS MARCHAIS',
            'numero' => '101',
            'cep' => '04945-040',
            'municipio' => 'SÃO PAULO',
            'cadastro_cetesb' => '100-0705405',
        ])
        // 🔴 Com a atividade VAZIA o separador guloso atravessava `</td>` e o valor saía "SD Nº",
        // o cabeçalho da tabela de solicitações. Ausente é o certo — nunca o lixo da célula ao lado.
        ->not->toHaveKey('atividade');

    expect($ficha['solicitacoes'])->toHaveCount(1)
        ->and($ficha['solicitacoes'][0]['situacao'])->toBe('Emitida')
        ->and($ficha['solicitacoes'][0]['processo'])->toBe('33/00086/01');
});

it('achata unidade x solicitação em registros que o presenter consegue renderizar', function () {
    Http::fake([
        '*processo_resultado.asp' => Http::response(cetesbListaHtml()),
        '*processo_resultado2.asp*' => Http::response(cetesbFichaHtml('TELEFONIA')),
    ]);

    $fonte = new CetesbLicenciamentoFonte;
    $resposta = (new CetesbProvider)->consultar($fonte->slug(), ['documento' => '02558157000162']);
    $bloco = $fonte->normalizar($resposta->raw, $resposta->status)['cetesb_licenciamento'];

    expect($resposta->status)->toBe('sucesso')
        // Origem gratuita: nunca faturada, e o preço é zero — não é omissão, é declaração.
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0);

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['total_unidades'])->toBe(1)
        ->and($bloco['total_solicitacoes'])->toBe(1)
        // `registros[]` plano é o que `blocoConsultaPublica` lê. Aninhado, o presenter cairia no
        // `blocoCertidao` e descartaria a relação inteira.
        ->and($bloco['registros'])->toHaveCount(1)
        ->and($bloco['registros'][0])->toMatchArray([
            'unidade' => 'TELECOMUNICAÇÕES DE SÃO PAULO',
            'municipio' => 'SÃO PAULO',
            'endereco' => 'RUA CARLOS MARCHAIS 101 · PARQUE DO LAGO · 04945-040',
            'atividade' => 'TELEFONIA',
            'processo' => '33/00086/01',
            'situacao' => 'Emitida',
        ]);
});

it('trata nenhuma ocorrência como negativa legítima, e sem afirmar regularidade', function () {
    Http::fake(['*processo_resultado.asp' => Http::response(
        mb_convert_encoding('<table><tr><td>Nenhuma Ocorrência Encontrada</td></tr></table>', 'ISO-8859-1', 'UTF-8'),
    )]);

    $fonte = new CetesbLicenciamentoFonte;
    $resposta = (new CetesbProvider)->consultar($fonte->slug(), ['documento' => '44230464000160']);
    $bloco = $fonte->normalizar($resposta->raw, $resposta->status)['cetesb_licenciamento'];

    expect($resposta->status)->toBe('nao_encontrado')
        ->and($bloco['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($bloco['registros'])->toBe([])
        // 🔴 A fonte é de DADO. Dizer "regular" aqui inverteria o sentido: quem não consta pode
        // simplesmente não exercer atividade sujeita a licença — ou estar operando sem ela.
        ->and($bloco['mensagem'])->toContain('não atesta regularidade');
});

it('página irreconhecível vira retry, nunca nada consta', function () {
    Http::fake(['*processo_resultado.asp' => Http::response('<html><body>oops</body></html>')]);

    $resposta = (new CetesbProvider)->consultar('cetesb/licenciamento', ['documento' => '02558157000162']);

    // Layout mudado não pode virar negativa: seria acusar de "sem licença" quem tem.
    expect($resposta->status)->toBe('retry')
        ->and((new CetesbLicenciamentoFonte)->normalizar($resposta->raw, $resposta->status))->toBe([]);
});

it('WAF no caminho vira indisponibilidade, não resultado', function () {
    // 202 é a assinatura do AWS WAF Bot Control que já guarda o RESTO do domínio da CETESB.
    Http::fake(['*processo_resultado.asp' => Http::response('challenge', 202)]);

    expect((new CetesbProvider)->consultar('cetesb/licenciamento', ['documento' => '02558157000162'])->status)
        ->toBe('retry');
});

it('não abre ficha além do teto, e marca quem ficou de fora em vez de fingir que não tem processo', function () {
    config()->set('consultas.providers.cetesb.max_unidades', 0);
    Http::fake([
        '*processo_resultado.asp' => Http::response(cetesbListaHtml()),
        '*processo_resultado2.asp*' => Http::response(cetesbFichaHtml('TELEFONIA')),
    ]);

    $fonte = new CetesbLicenciamentoFonte;
    $resposta = (new CetesbProvider)->consultar($fonte->slug(), ['documento' => '02558157000162']);
    $bloco = $fonte->normalizar($resposta->raw, $resposta->status)['cetesb_licenciamento'];

    // A unidade continua na relação — o teto corta o DETALHE, não a existência.
    expect($bloco['total_unidades'])->toBe(1)
        ->and($bloco['fichas_omitidas'])->toBe(1)
        ->and($bloco['registros'][0]['situacao'])->toBe('Detalhamento não aberto (limite da consulta)');

    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'processo_resultado2.asp'));
});

it('PF fica atrás do gate de env enquanto não houver CPF real com processo', function () {
    expect((new CetesbLicenciamentoFonte)->aceitaPessoa())->toBe(['PJ']);

    config()->set('advocacia.fontes_pf_liberadas', ['cetesb_licenciamento_pf']);

    expect((new CetesbLicenciamentoFonte)->aceitaPessoa())->toBe(['PF', 'PJ']);
});

it('sem documento a fonte se recusa em vez de chamar a origem à toa', function () {
    $fonte = new CetesbLicenciamentoFonte;

    expect($fonte->aplicavelPara(['documento' => '']))->toBeFalse()
        ->and($fonte->aplicavelPara(['cnpj' => '02.558.157/0001-62']))->toBeTrue();
});
