<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\SpuDadosImoveisFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Providers\SpuCadastroProvider;
use App\Services\Consultas\Spu\SpuCadastroParser;
use Illuminate\Support\Facades\Http;

/**
 * Caminho próprio da `spu_dados_imoveis`: o ASP legado do SPUnet. As três páginas são as REAIS,
 * em bytes, colhidas em 2026-09-30 (docs/provedores/spu/spu-dados-imoveis.md): a relação dos 14
 * imóveis da Petrobras, a ficha do primeiro RIP e a tela do erro 6020. O mojibake é da origem.
 */
function paginaSpu(string $arquivo): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/Spu/{$arquivo}"));
}

function fakeSpuPetrobras(): void
{
    Http::fake([
        '*/Cadastro/Cad_ListaCNPJ.asp*' => Http::response(paginaSpu('lista-cnpj-petrobras.html'), 200),
        '*/Cadastro/Cad_DadosBasicos.asp*' => Http::response(paginaSpu('ficha-rip-09210004188.html'), 200),
    ]);
}

beforeEach(function () {
    config()->set('consultas.providers.spu_cadastro.base_url', 'https://spu.test');
    config()->set('consultas.providers.spu_cadastro.pausa_ms', 0);
    config()->set('advocacia.fontes_publicas_liberadas', ['spu_dados_imoveis']);
});

it('parser: a relação traz os 14 imóveis com RIP e endereço', function () {
    $parser = new SpuCadastroParser;
    $lista = $parser->lista($parser->decodificar(paginaSpu('lista-cnpj-petrobras.html')));

    expect($lista['total'])->toBe(14)
        ->and($lista['imoveis'])->toHaveCount(14)
        ->and($lista['imoveis'][0])->toBe([
            'rip' => '0921 0004188-62',
            'rip_digitos' => '09210004188',
            'endereco' => 'DO ITAQUI,S/N,ITAQUI',
        ]);
});

it('parser: a ficha sai com os campos do data[0] da revenda, mojibake incluso', function () {
    $parser = new SpuCadastroParser;
    $ficha = $parser->ficha($parser->decodificar(paginaSpu('ficha-rip-09210004188.html')));

    expect($ficha)->toMatchArray([
        'grpu_responsavel' => 'GRPU - MARANHAO',
        'rip_imovel' => '0921 0004188-62',
        'situacao' => 'EM USO',
        'conceituacao' => 'MARINHA COM ACRESCIDO',
        'numero_processo' => '10388.004342/93-55',
        'tipo_terreno' => 'LOTE INDUSTRIAL',
        'natureza_terreno' => 'URBANO',
        'normalizado_area_terreno_total' => 64802.58,
        'normalizado_area_terreno_uniao' => 64802.58,
        'normalizado_fracao_terreno' => 1.0,
        'denominacao_area' => 'GLEBA ITAQUI BACANGA',
        'tipo_ocupacao' => 'Aterro',
        'endereco_prefeitura' => 'PORTO DO ITAQUI, S/N, AREA S2, ITAQUI, CEP: 65085-370 - SAO LUIS, MA',
        'testadas' => [['logradouro' => '009033 - ITAQUI BACANGA', 'trecho' => '00 - TODA GLEBA']],
        'cpf_cnpj_responsavel' => '033000167/0001-01',
        'nome_responsavel' => 'PETROLEO BRASILEIRO S A PETROBRAS',
    ])
        // "Não informado" da origem é ausência, não dado.
        ->and($ficha)->not->toHaveKeys(['quantidade_fotos_terreno', 'numero_cartografia_spu', 'numero_coordenadas_utm'])
        // "Igual ao Endereço Oficial" não é um segundo endereço.
        ->and($ficha)->not->toHaveKey('endereco_comunidade')
        ->and($ficha['situacao_area'])->toHaveCount(2);
});

it('provider: CNPJ com imóveis vira sucesso com relação + ficha, R$ 0 e páginas para o comprovante', function () {
    fakeSpuPetrobras();

    $resp = (new SpuCadastroProvider)->consultar('sefaz/spu/dados-imoveis', ['cnpj' => '33000167000101']);

    expect($resp->status)->toBe('sucesso')
        ->and($resp->price)->toBe(0.0)
        ->and($resp->billable)->toBeFalse()
        ->and($resp->origemRespondeu)->toBeTrue()
        ->and($resp->raw['data'][0]['rip_imovel'])->toBe('0921 0004188-62')
        ->and($resp->raw['data'][0]['lista_imoveis'])->toHaveCount(14)
        ->and($resp->raw['header']['carimbo_origem'])->toBe('30/09/2026 14:13')
        ->and($resp->paginas)->toHaveCount(2);

    Http::assertSent(fn ($r) => str_contains($r->url(), 'Cad_ListaCNPJ.asp') && str_contains($r->url(), 'CNPJ=33000167000101'));
});

it('provider: o rip pedido escolhe a ficha, quando está na relação', function () {
    fakeSpuPetrobras();

    (new SpuCadastroProvider)->consultar('x', ['cnpj' => '33000167000101', 'rip' => '7071 0106508-89']);

    Http::assertSent(fn ($r) => str_contains($r->url(), 'Cad_DadosBasicos.asp') && str_contains($r->url(), 'RIP=70710106508'));
});

it('provider: CPF usa a lista de CPF', function () {
    Http::fake(['*' => Http::response('', 302, ['Location' => '../Erro.asp?Erro=6020&DataGP=30/09/2026'])]);

    (new SpuCadastroProvider)->consultar('x', ['cpf' => '111.444.777-35']);

    Http::assertSent(fn ($r) => str_contains($r->url(), 'Cad_ListaCPF.asp') && str_contains($r->url(), 'CPF=11144477735'));
});

it('provider: erro 6020 é nada consta, com a tela do erro como evidência', function () {
    Http::fake([
        '*/Cadastro/Cad_Lista*' => Http::response('', 302, ['Location' => '../Erro.asp?Erro=6020&DataGP=30/09/2026']),
        '*/Erro.asp*' => Http::response(paginaSpu('erro-6020-sem-imovel.html'), 200),
    ]);

    $resp = (new SpuCadastroProvider)->consultar('x', ['cnpj' => '11222333000181']);

    expect($resp->status)->toBe('nao_encontrado')
        ->and($resp->raw['code'])->toBe(612)
        ->and($resp->price)->toBe(0.0)
        ->and($resp->paginas)->toHaveCount(1);
});

it('provider: outro código de erro da origem é retry, nunca nada consta', function () {
    Http::fake(['*' => Http::response('', 302, ['Location' => '../Erro.asp?Erro=9999&DataGP=30/09/2026'])]);

    expect((new SpuCadastroProvider)->consultar('x', ['cnpj' => '11222333000181'])->status)->toBe('retry');
});

it('provider: página que não se reconhece é retry', function () {
    Http::fake(['*' => Http::response('<html><body>manutenção</body></html>', 200)]);

    expect((new SpuCadastroProvider)->consultar('x', ['cnpj' => '11222333000181'])->status)->toBe('retry');
});

it('provider: origem fora do ar é retry', function () {
    Http::fake(['*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout')]);

    expect((new SpuCadastroProvider)->consultar('x', ['cnpj' => '11222333000181'])->status)->toBe('retry');
});

it('provider: documento inválido é fatal sem cobrança e não sai para a rede', function () {
    Http::fake();

    $resp = (new SpuCadastroProvider)->consultar('x', ['cnpj' => '123']);

    expect($resp->status)->toBe('fatal')->and($resp->billable)->toBeFalse();
    Http::assertNothingSent();
});

it('provider: ficha que não abre não derruba a relação', function () {
    Http::fake([
        '*/Cadastro/Cad_ListaCNPJ.asp*' => Http::response(paginaSpu('lista-cnpj-petrobras.html'), 200),
        '*/Cadastro/Cad_DadosBasicos.asp*' => Http::response('', 500),
    ]);

    $resp = (new SpuCadastroProvider)->consultar('x', ['cnpj' => '33000167000101']);

    expect($resp->status)->toBe('sucesso')
        ->and($resp->raw['data'][0]['rip_imovel'])->toBe('0921 0004188-62')
        ->and($resp->raw['data'][0]['lista_imoveis'])->toHaveCount(14);
});

it('parser: ficha com o cabeçalho "Incluído CAD MASSA" (imóvel do BB, lote 814) é lida', function () {
    $parser = new SpuCadastroParser;
    $ficha = $parser->ficha($parser->decodificar(paginaSpu('ficha-rip-00770100193-cad-massa.html')));

    expect($ficha)->toMatchArray([
        'rip_imovel' => '0077 0100193-06',
        'grpu_responsavel' => 'GRPU - GOIAS',
        'conceituacao' => 'MARGINAL DE RIO',
        'normalizado_area_terreno_uniao' => 1360.5,
    ]);
});

it('provider: a ficha que falha uma vez é pedida de novo (lote 814)', function () {
    Http::fake([
        '*/Cadastro/Cad_ListaCNPJ.asp*' => Http::response(paginaSpu('lista-cnpj-petrobras.html'), 200),
        '*/Cadastro/Cad_DadosBasicos.asp*' => Http::sequence()
            ->push('', 503)
            ->push(paginaSpu('ficha-rip-09210004188.html'), 200),
    ]);

    $resp = (new SpuCadastroProvider)->consultar('x', ['cnpj' => '33000167000101']);

    expect($resp->raw['data'][0]['situacao'])->toBe('EM USO')
        ->and($resp->raw['data'][0])->not->toHaveKey('mensagem')
        ->and($resp->paginas)->toHaveCount(2);
});

it('contrato: ficha que não abriu aparece na mensagem, ao lado do total', function () {
    Http::fake([
        '*/Cadastro/Cad_ListaCNPJ.asp*' => Http::response(paginaSpu('lista-cnpj-petrobras.html'), 200),
        '*/Cadastro/Cad_DadosBasicos.asp*' => Http::response('', 500),
    ]);
    $fonte = new SpuDadosImoveisFonte;

    $resp = (new SpuCadastroProvider)->consultar($fonte->slug(), ['cnpj' => '33000167000101']);
    $bloco = $fonte->normalizar($resp->raw, $resp->status)['spu_dados_imoveis'];

    expect($bloco['mensagem'])->toContain('14 imóveis')->toContain('ficha do imóvel principal não abriu');
});

it('contrato: a saída do provider passa pelo normalizar() da fonte sem ramo novo', function () {
    fakeSpuPetrobras();
    $fonte = new SpuDadosImoveisFonte;

    $resp = (new SpuCadastroProvider)->consultar($fonte->slug(), ['cnpj' => '33000167000101']);
    $bloco = $fonte->normalizar($resp->raw, $resp->status)['spu_dados_imoveis'];

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['identificadores']['rip'])->toBe('0921 0004188-62')
        ->and($bloco['dados']['area_terreno_uniao'])->toBe(64802.58)
        ->and($bloco['dados']['total_imoveis'])->toBe(14)
        ->and($bloco['imoveis'][1])->toBe(['rip' => '2785 0000436-50', 'endereco' => 'GENERAL LUIZ DE FRANCA ALBUQUERQUE RODOV,S/N,GUAXUMA'])
        ->and($bloco['mensagem'])->toContain('14 imóveis')
        ->and($bloco['tem_mais_paginas'])->toBeFalse()
        ->and($bloco['consultado_em'])->not->toBeNull()
        // Sem `site_receipt`: o comprovante é o nosso, gerado pelo job.
        ->and($bloco)->not->toHaveKey('comprovante')
        ->and($fonte->fichasComprovante($bloco)[0]['listas'][0]['linhas'])->toHaveCount(14);
});

it('contrato: a origem pagina de 60 — o total é o da SPU, e o corte fica declarado', function () {
    Http::fake([
        '*/Cadastro/Cad_ListaCNPJ.asp*' => Http::response(paginaSpu('lista-cnpj-caixa-pagina1.html'), 200),
        '*/Cadastro/Cad_DadosBasicos.asp*' => Http::response(paginaSpu('ficha-rip-09210004188.html'), 200),
    ]);
    $fonte = new SpuDadosImoveisFonte;

    $resp = (new SpuCadastroProvider)->consultar($fonte->slug(), ['cnpj' => '00360305000104']);
    $bloco = $fonte->normalizar($resp->raw, $resp->status)['spu_dados_imoveis'];

    expect($resp->raw['data'][0]['lista_imoveis'])->toHaveCount(60)
        ->and($bloco['dados']['total_imoveis'])->toBe(1976)
        ->and($bloco['tem_mais_paginas'])->toBeTrue()
        ->and($bloco['mensagem'])->toContain('1976 imóveis')->toContain('60 primeiros');
});

it('contrato: o nada consta vira NAO_ENCONTRADO com a mensagem da origem', function () {
    Http::fake([
        '*/Cadastro/Cad_Lista*' => Http::response('', 302, ['Location' => '../Erro.asp?Erro=6020']),
        '*/Erro.asp*' => Http::response(paginaSpu('erro-6020-sem-imovel.html'), 200),
    ]);
    $fonte = new SpuDadosImoveisFonte;

    $resp = (new SpuCadastroProvider)->consultar($fonte->slug(), ['cnpj' => '11222333000181']);
    $bloco = $fonte->normalizar($resp->raw, $resp->status)['spu_dados_imoveis'];

    expect($bloco['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($bloco['mensagem'])->toContain('Não existe imóvel da União');
});

it('troca por env: provider e gate seguem a chave, sem token da revenda', function () {
    config()->set('consultas.infosimples_ativo', false);

    config()->set('consultas.spu_dados_imoveis_provider', 'infosimples');
    expect((new SpuDadosImoveisFonte)->provider())->toBe('infosimples')
        ->and((new SpuDadosImoveisFonte)->pronta())->toBeFalse();

    config()->set('consultas.spu_dados_imoveis_provider', 'spu_cadastro');
    expect((new SpuDadosImoveisFonte)->provider())->toBe('spu_cadastro')
        ->and((new SpuDadosImoveisFonte)->pronta())->toBeTrue()
        ->and(app(ProviderResolver::class)->resolver('spu_cadastro')->nome())->toBe('spu_cadastro');

    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect((new SpuDadosImoveisFonte)->pronta())->toBeFalse();
});

it('registry: a chave da fonte não muda com o caminho', function () {
    config()->set('consultas.spu_dados_imoveis_provider', 'spu_cadastro');

    expect(app(FonteRegistry::class)->get('spu_dados_imoveis'))->toBeInstanceOf(SpuDadosImoveisFonte::class);
});

it('comprovante: SPU e INPI têm rótulo humano no cabeçalho (lote 814 saiu "Spu Dados Imoveis")', function () {
    expect(App\Services\Consultas\ComprovanteArquivador::rotuloFonte('spu_dados_imoveis', '00000000000191'))
        ->toBe('SPU Imóveis da União 00000000000191')
        ->and(App\Services\Consultas\ComprovanteArquivador::rotuloFonte('inpi_marcas_titular'))
        ->toBe('INPI Marcas do Titular');
});
