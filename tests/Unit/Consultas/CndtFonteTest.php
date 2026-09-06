<?php

use App\Services\Consultas\Contracts\FonteComercial;
use App\Services\Consultas\Dto\CndtClasse;
use App\Services\Consultas\Dto\CndtResultadoV1;
use App\Services\Consultas\Fontes\CndtFonte;
use App\Services\Rpa\CndtDisponibilidade;

beforeEach(fn () => (new CndtDisponibilidade)->fechar());

it('expõe metadados da fonte CNDT', function () {
    $f = new CndtFonte;
    expect($f->chave())->toBe('cndt');
    expect($f->provider())->toBe('infosimples');
    expect($f->slug())->toBe('tribunal/tst/cndt');
    expect($f->fornece())->toBe(['cndt']);
    expect($f->custoCreditos())->toBeGreaterThan(0);
    expect($f->params(['cnpj' => '19.131.243/0001-97'])['cnpj'])->toBe('19131243000197');
});

it('normaliza sucesso e 611→INDETERMINADO', function () {
    $f = new CndtFonte;
    $ok = $f->normalizar(['data' => [[
        'tipo' => 'Negativa', 'numero_certidao' => 'TST123',
        'validade_data' => '01/12/2026', 'conseguiu_emitir_certidao_negativa' => true, 'mensagem' => 'm',
    ]]], 'sucesso');
    expect($ok['cndt']['status'])->toBe('Negativa');
    expect($ok['cndt']['certidao_codigo'])->toBe('TST123');
    expect($ok['cndt']['data_validade'])->toBe('01/12/2026');
    expect($ok['consultas_realizadas'])->toContain('cndt');

    $ind = $f->normalizar(['code' => 611, 'code_message' => 'sem dados'], 'indeterminado');
    expect($ind['cndt']['status'])->toBe('INDETERMINADO');
});

it('pronta() no ramo infosimples: só com InfoSimples ativo + token', function () {
    $f = new CndtFonte;
    config()->set('consultas.cndt_provider', 'infosimples');
    config()->set('consultas.infosimples_ativo', false);
    expect($f->pronta())->toBeFalse();

    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok-123');
    expect($f->pronta())->toBeTrue();
});

/**
 * ⚠️ **Regra invertida em 2026-09-05, de propósito.** Até aqui o ramo `rpa_cndt` exigia
 * `rpa.ativo` + `rpa.token`, porque a emissão saía pelo contêiner. O TST trocou o JSF por uma API
 * JSON e a fonte passou a falar HTTP direto: manter o gate do contêiner tirava a CNDT da venda
 * toda vez que o RPA caísse ou o token mudasse, por uma dependência que não existe mais.
 *
 * O que sobra como gate é o disjuntor próprio — coberto no teste seguinte.
 */
it('pronta() no ramo rpa_cndt não depende mais do contêiner de RPA', function () {
    $f = new CndtFonte;
    config()->set('consultas.cndt_provider', 'rpa_cndt');
    // Nem o InfoSimples nem o contêiner importam neste ramo.
    config()->set('consultas.infosimples_ativo', false);
    config()->set('consultas.providers.infosimples.token', null);
    config()->set('rpa.ativo', false);
    config()->set('rpa.token', '');

    expect($f->pronta())->toBeTrue();

    // provider() reflete a flip — o resto da fonte não muda
    expect($f->provider())->toBe('rpa_cndt')
        ->and($f->slug())->toBe('tribunal/tst/cndt')
        ->and($f->custoCreditos())->toBeGreaterThan(0);
});

it('pronta() no ramo rpa_cndt: o disjuntor próprio aberto tira a fonte do catálogo', function () {
    $f = new CndtFonte;
    config()->set('consultas.cndt_provider', 'rpa_cndt');
    config()->set('rpa.ativo', true);
    config()->set('rpa.token', 'rpa-tok');
    expect($f->pronta())->toBeTrue();

    // TST/2Captcha degradou → sem fallback automático, a fonte some do catálogo até reaprovar
    (new CndtDisponibilidade)->registrarCanarioReprovado('CAPTCHA_VISIVEL');
    expect($f->pronta())->toBeFalse();

    (new CndtDisponibilidade)->fechar();
    expect($f->pronta())->toBeTrue();
});

it('implementa FonteComercial e o manifesto() nasce completo (F4)', function () {
    $f = new CndtFonte;
    expect($f)->toBeInstanceOf(FonteComercial::class);

    $m = $f->manifesto();

    expect($m->chave)->toBe('cndt')
        ->and($m->versao)->toBe('v1')
        ->and($m->nomePublico)->not->toBe('')
        ->and($m->orgao)->toContain('Trabalho')
        ->and($m->descricao)->not->toBe('')
        ->and($m->jurisdicao)->toBe(['BR'])
        ->and(class_exists($m->entradaDto))->toBeTrue()
        ->and($m->saidaDto)->toBe(CndtResultadoV1::class)
        ->and($m->codigos)->not->toBeEmpty()
        ->and($m->marcadores)->not->toBeEmpty()
        ->and($m->latenciaP50Segundos)->toBeInt()
        ->and($m->latenciaP95Segundos)->toBeNull(); // medir no 1º lote real
});

it('o exemplo do manifesto aponta para um arquivo real — fixture E doc no mesmo arquivo', function () {
    $m = (new CndtFonte)->manifesto();
    expect(is_file(base_path($m->exemplo)))->toBeTrue();
});

it('todo código do manifesto declara classe conhecida e significado próprio', function () {
    foreach ((new CndtFonte)->manifesto()->codigos as $c) {
        expect($c->classe)->toBeIn(['sucesso', 'retry', 'fatal', 'nao_encontrado', 'indeterminado', 'erro_participante'])
            ->and($c->significado)->not->toBe('');
    }
});

it('a CNDT NÃO se declara FonteNaoIdempotente — reemitir é grátis, reteste é permitido', function () {
    expect(new CndtFonte)->not->toBeInstanceOf(App\Services\Consultas\Contracts\FonteNaoIdempotente::class);
});

it('implementa FonteCodigoNoPdf: extrai o Certidão nº do texto do PDF e aponta o validador do TST (F5)', function () {
    $f = new CndtFonte;
    expect($f)->toBeInstanceOf(App\Services\Consultas\Contracts\FonteCodigoNoPdf::class);

    // como o número aparece no corpo do PDF do TST
    expect($f->codigoValidador('CERTIDÃO NEGATIVA DE DÉBITOS TRABALHISTAS ... Certidão nº: 73893848/2026 ... expedida em 01/09/2026'))
        ->toBe('73893848/2026');
    // tolera espaço em volta da barra e o número sem rótulo
    expect($f->codigoValidador('73869460 / 2026'))->toBe('73869460/2026');
    // a referência legal "Lei nº 12.440/2011" não é número de certidão (5 dígitos)
    expect($f->codigoValidador('nos termos da Lei nº 12.440/2011'))->toBeNull();
    // sem número reconhecível → null, nunca um palpite
    expect($f->codigoValidador('documento sem número de certidão'))->toBeNull();

    expect($f->urlValidador('73893848/2026'))->toBe('https://cndt-certidao.tst.jus.br/consultarCertidao');
});

it('anexa validador_url ao bloco quando a certidão tem número (F5)', function () {
    config()->set('consultas.cndt_provider', 'rpa_cndt');

    $dto = CndtResultadoV1::de(
        CndtClasse::NEGATIVA,
        certidaoCodigo: '73893848/2026',
        emissaoData: '2026-09-01',
        dataValidade: '2027-02-28',
        mensagem: CndtClasse::NEGATIVA->mensagemPadrao(),
        arquivoComprovante: 'rpa/cndt/x.pdf',
    );

    $bloco = (new CndtFonte)->normalizar(['data' => [$dto->paraProvider()]], 'sucesso')['cndt'];

    expect($bloco['certidao_codigo'])->toBe('73893848/2026')
        ->and($bloco['validador_url'])->toBe('https://cndt-certidao.tst.jus.br/consultarCertidao');
});

it('sem número de certidão o bloco não ganha validador_url (F5)', function () {
    config()->set('consultas.cndt_provider', 'infosimples');

    $bloco = (new CndtFonte)->normalizar(['data' => [[
        'tipo' => 'Negativa', 'conseguiu_emitir_certidao_negativa' => true, 'mensagem' => 'm',
    ]]], 'sucesso')['cndt'];

    expect($bloco)->not->toHaveKey('validador_url');
});

it('no ramo rpa_cndt o bloco de resultado_dados É a projeção do CndtResultadoV1 (F4)', function () {
    config()->set('consultas.cndt_provider', 'rpa_cndt');

    $dto = CndtResultadoV1::de(
        CndtClasse::POSITIVA_COM_EFEITO_NEGATIVA,
        certidaoCodigo: '73871745/2026',
        emissaoData: '2026-09-01',
        dataValidade: '2027-02-28',
        mensagem: CndtClasse::POSITIVA_COM_EFEITO_NEGATIVA->mensagemPadrao(),
        arquivoComprovante: 'rpa/cndt/x.pdf',
    );

    // o que o RpaCndtProvider serializa em raw['data'][0]
    $raw = ['data' => [$dto->paraProvider()]];

    $bloco = (new CndtFonte)->normalizar($raw, 'sucesso')['cndt'];

    // a projeção do próprio DTO, mais o `comprovante` que a base injeta e o `arquivo_rpa` do override
    expect($bloco)->toMatchArray($dto->projetarBloco())
        ->and($bloco['status'])->toBe('Positiva com Efeitos de Negativa')
        ->and($bloco['conseguiu_emitir'])->toBeFalse()
        ->and($bloco['data_validade'])->toBe('28/02/2027')
        ->and($bloco['arquivo_rpa'])->toBe('rpa/cndt/x.pdf');
});
