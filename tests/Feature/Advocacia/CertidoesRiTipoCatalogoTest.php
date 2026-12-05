<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoTipoFonte;
use App\Support\Onr\CertidoesRiTipo as C;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Padrões do código: o app-test herda o `.env` de produção, onde a família está aberta a todos desde 03/12/2026 e as três
// travadas abriram em 05/12/2026. Cada teste que precisa de outro estado liga o seu.
beforeEach(function () {
    config(['consultas.registradores.certidoes_tipo.habilitado' => false, 'consultas.registradores.certidoes_tipo.somente_admin' => true,
        'consultas.registradores.certidoes_tipo.fechadas' => ['registradores_certidao_quesitos', 'registradores_certidao_negativa_penhor', 'registradores_certidao_usucapiao']]);
});

const CRT_CHAVES = ['registradores_certidao_onus', 'registradores_certidao_vintenaria', 'registradores_certidao_transcricao',
    'registradores_documento_arquivado', 'registradores_certidao_propriedade', 'registradores_certidao_pacto',
    'registradores_certidao_condominio', 'registradores_certidao_livro3_garantias', 'registradores_certidao_livro3_auxiliar',
    'registradores_certidao_situacao_juridica', 'registradores_certidao_agronegocio'];

it('cada produto diz o tipo do ONR e as formas de pedir medidas', function () {
    // As 11 de 01/12/2026 e, desde 03/12/2026, quesitos, negativa de penhor e usucapião.
    expect(array_keys(C::PRODUTOS))->toBe([...CRT_CHAVES, 'registradores_certidao_quesitos', 'registradores_certidao_negativa_penhor', 'registradores_certidao_usucapiao'])
        ->and(C::produto('registradores_certidao_onus')['tipo'])->toBe('6')
        ->and(array_map('strval', array_keys(C::pedidosDe('registradores_certidao_onus'))))->toBe(['4', '5'])
        ->and(array_map('strval', array_keys(C::pedidosDe('registradores_documento_arquivado'))))->toBe(['4', '10', '11'])
        ->and(array_map('strval', array_keys(C::pedidosDe('registradores_certidao_agronegocio'))))->toBe(['15', '11'])
        ->and(C::pedidosDe('registradores_certidao_inexistente'))->toBe([]);
});

it('valida e normaliza os campos do par como o robô', function () {
    expect(C::validar('registradores_certidao_onus', '4', ['matricula' => '019.097']))->toBe(['matricula' => '19097'])
        ->and(C::validar('registradores_documento_arquivado', '4', ['matricula' => '19097', 'ato' => '3']))->toBe(['matricula' => '19097', 'ato' => '3'])
        ->and(C::validar('registradores_certidao_propriedade', '6', ['tipo_pessoa' => 'pf', 'nome' => ' Fulano  de Tal ', 'documento' => '529.982.247-25']))
        ->toBe(['tipo_pessoa' => 'PF', 'nome' => 'FULANO DE TAL', 'documento' => '52998224725'])
        ->and(C::validar('registradores_certidao_pacto', '7', ['registro' => '1234', 'data_casamento' => '2015-05-20']))
        ->toBe(['registro' => '1234', 'data_casamento' => '20/05/2015']);
});

it('recusa o que o robô recusaria', function (string $chave, string $pp, array $campos) {
    expect(C::validar($chave, $pp, $campos))->toBeNull();
})->with([
    'forma de pedir que o produto não tem' => ['registradores_certidao_onus', '6', ['nome' => 'X', 'documento' => '52998224725']],
    'campo estranho' => ['registradores_certidao_onus', '4', ['matricula' => '19097', 'hdnTags' => '1']],
    'obrigatório faltando' => ['registradores_documento_arquivado', '4', ['matricula' => '19097']],
    'ato com letra e barra' => ['registradores_documento_arquivado', '4', ['matricula' => '19097', 'ato' => 'R.3/19.097']],
    'CNM em tela sem CNS' => ['registradores_certidao_vintenaria', '4', ['matricula' => '1234561234567890']],
    'data impossível' => ['registradores_certidao_pacto', '7', ['registro' => '1', 'data_casamento' => '31/02/2020']],
    'safra torta' => ['registradores_certidao_agronegocio', '15', ['documento' => '52998224725', 'nome' => 'FULANO', 'produto' => 'Arroz', 'safra' => '2025/2027']],
    'CPF inválido' => ['registradores_certidao_propriedade', '6', ['tipo_pessoa' => 'PF', 'nome' => 'FULANO', 'documento' => '111.111.111-11']],
    'PF com CNPJ' => ['registradores_certidao_propriedade', '6', ['tipo_pessoa' => 'PF', 'nome' => 'EMPRESA', 'documento' => '63112970000107']],
    'Livro 3 por nome com CNPJ' => ['registradores_certidao_livro3_auxiliar', '6', ['nome' => 'EMPRESA', 'documento' => '63112970000107']],
    'pacto sem os CPFs' => ['registradores_certidao_pacto', '8', ['conjuge1_nome' => 'FULANO', 'conjuge2_nome' => 'BELTRANA', 'data_casamento' => '20/05/2015']],
]);

it('CNM de 16 dígitos só onde a tela mostra o CNS', function () {
    expect(C::validar('registradores_certidao_onus', '4', ['matricula' => '1234561234567890']))->toBe(['matricula' => '1234561234567890']);
});

it('cada produto tem fonte própria, fechada por padrão e fora do carrinho genérico', function () {
    $registry = app(FonteRegistry::class);
    foreach (CRT_CHAVES as $chave) {
        $f = $registry->get($chave);
        expect($f)->toBeInstanceOf(RegistradoresCertidaoTipoFonte::class)->and($f->chave())->toBe($chave)
            ->and($f->pronta())->toBeFalse()->and($f->aplicavelPara(['user_id' => 1]))->toBeFalse();
    }
    config(['consultas.registradores.certidoes_tipo.habilitado' => true]);
    expect($registry->get('registradores_certidao_onus')->pronta())->toBeTrue()
        ->and($registry->get('registradores_certidao_onus')->aplicavelPara(['user_id' => 1]))->toBeFalse();
});

it('portão fechado: a vitrine continua mostrando "Em breve"', function () {
    $cards = collect(app(CatalogoFontesAvulsas::class)->grupos())->pluck('fontes')->flatten(1)->keyBy('chave');
    foreach (CRT_CHAVES as $chave) {
        expect($cards[$chave]['estado'] ?? null)->toBe('em_breve', $chave);
    }
    expect(app(CatalogoFontesAvulsas::class)->totalSemIntegracao())->toBeGreaterThanOrEqual(count(CRT_CHAVES));
});
