<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjmsCrimeMilitarFonte;
use App\Services\Consultas\Fontes\Advocacia\TjmsCriminalFonte;
use App\Services\Consultas\Fontes\Advocacia\TjmsFalenciaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjmsInventariosFonte;
use App\Support\JanelaFonte;

/**
 * Os 4 modelos do TJMS que faltavam (2026-09-22): criminal (92), falência (93), crime militar (94)
 * e inventários (95) — o cível (91) já vendia. Medidos por `consultarCamposPorModeloSelecionado.do`
 * (grátis, sem captcha), NÃO por protocolo real: `natureza()` fica `null` até o primeiro PDF de
 * cada um ser aberto, mesmo rito do TJAL/TJMS-cível.
 */
it('declara o modelo que o portal do TJMS publica para cada um', function () {
    $esperado = [
        TjmsCriminalFonte::class => ['certidao_tjms_criminal', '92'],
        TjmsFalenciaFonte::class => ['certidao_tjms_falencia', '93'],
        TjmsCrimeMilitarFonte::class => ['certidao_tjms_crime_militar', '94'],
        TjmsInventariosFonte::class => ['certidao_tjms_inventarios', '95'],
    ];

    foreach ($esperado as $classe => [$chave, $modelo]) {
        $fonte = new $classe;
        $espelho = new ReflectionClass($fonte);

        expect($fonte->chave())->toBe($chave);
        expect($espelho->getMethod('modelo')->invoke($fonte))->toBe($modelo);
        expect($espelho->getMethod('tribunal')->invoke($fonte))->toBe('tjms');
        // Nenhum PDF foi aberto ainda: inventar a frase faria TODA certidão do modelo voltar
        // INDETERMINADO — mesma trava do TJAL/TJMS-cível antes do primeiro protocolo.
        expect($espelho->getMethod('natureza')->invoke($fonte))->toBeNull();
    }
});

it('é produto próprio, não caminho direto de uma revenda', function () {
    // Só o cível tem slug `tribunal/tjms/*` na InfoSimples — não há vendida para os outros 4.
    foreach (['certidao_tjms_criminal', 'certidao_tjms_falencia', 'certidao_tjms_crime_militar', 'certidao_tjms_inventarios'] as $chave) {
        expect(CaminhoDiretoResolver::CAMINHOS_DIRETOS)->not->toHaveKey($chave);
        expect(array_search($chave, CaminhoDiretoResolver::CAMINHOS_DIRETOS, true))->toBeFalse();
    }
});

it('vende a R$ 1,00, mas fica em JANELA DE ADMIN até o primeiro protocolo real', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);

    foreach (['certidao_tjms_criminal', 'certidao_tjms_falencia', 'certidao_tjms_crime_militar', 'certidao_tjms_inventarios'] as $chave) {
        expect($catalogo->precoDe($chave))->toBe(1.00);
        expect(config("advocacia.catalogo_fontes.{$chave}.tipos_pessoa"))->toBe(['PF', 'PJ']);
        expect(config("advocacia.catalogo_fontes.{$chave}.uf_escopo"))->toBe(['MS']);
        expect(config("advocacia.catalogo_fontes.{$chave}.uf_escopo_bloqueia"))->toBeTrue();
        // Ninguém protocolou ainda: fica só pro admin selecionar/executar.
        expect(JanelaFonte::emJanelaFechada($chave))->toBeTrue();
    }
});

it('só PJ por enquanto: PF está declarada na classe mas não liberada', function () {
    $registry = app(FonteRegistry::class);

    foreach (['certidao_tjms_criminal', 'certidao_tjms_falencia', 'certidao_tjms_crime_militar', 'certidao_tjms_inventarios'] as $chave) {
        expect($registry->get($chave)->aceitaPessoa())->toBe(['PJ']);
    }
});

it('exige de PF o que o modelo declara — mãe, pai e nascimento só no criminal/crime militar', function () {
    // Lido de `consultarCamposPorModeloSelecionado.do?cdModelo=N` (2026-09-22), não de recusa de
    // validação (diferente do TJAL): o TJMS publica a obrigatoriedade real por modelo.
    expect(config('advocacia.requisitos_pf.certidao_tjms_falencia'))->toBe(['nome', 'genero']);
    expect(config('advocacia.requisitos_pf.certidao_tjms_inventarios'))->toBe(['nome', 'genero']);
    expect(config('advocacia.requisitos_pf.certidao_tjms_criminal'))
        ->toBe(['nome', 'genero', 'nome_mae', 'nome_pai', 'birthdate']);
    expect(config('advocacia.requisitos_pf.certidao_tjms_crime_militar'))
        ->toBe(['nome', 'genero', 'nome_mae', 'nome_pai', 'birthdate']);

    // `rg` é RG × CIN (o mesmo OU exclusivo herdado de `SajDistribuicaoDiretaFonteBase`) — vive à
    // parte, em `requisitos_pf_alternativos`, não na lista E acima.
    foreach (['certidao_tjms_criminal', 'certidao_tjms_falencia', 'certidao_tjms_crime_militar', 'certidao_tjms_inventarios'] as $chave) {
        expect(config("advocacia.requisitos_pf_alternativos.{$chave}"))->toBe([['rg'], ['cin_expedicao']]);
    }

    $campos = fn ($f) => array_keys((new ReflectionClass($f))->getMethod('camposPfDoModelo')->invoke($f));

    expect($campos(new TjmsCriminalFonte))->toContain('nome_mae')->toContain('nome_pai')->toContain('birthdate');
    expect($campos(new TjmsCrimeMilitarFonte))->toContain('nome_mae')->toContain('nome_pai')->toContain('birthdate');
    expect($campos(new TjmsFalenciaFonte))->not->toContain('nome_mae')->not->toContain('birthdate');
    expect($campos(new TjmsInventariosFonte))->not->toContain('nome_mae')->not->toContain('birthdate');

    // O baseline (RG + gênero) vale para os 4 — nenhum modelo do TJMS dispensa RG nem gênero.
    foreach ([new TjmsCriminalFonte, new TjmsFalenciaFonte, new TjmsCrimeMilitarFonte, new TjmsInventariosFonte] as $fonte) {
        expect($campos($fonte))->toContain('rg')->toContain('genero');
    }
});

/**
 * 🔴 O modelo 95 (Inventários) do TJMS DECLARA CNPJ — diferente do gêmeo `54` do TJSP, que é
 * PF-only. Achado em 2026-09-22: não presumir simetria entre tribunais.
 */
it('inventários do TJMS aceita PJ, ao contrário do gêmeo PF-only do TJSP', function () {
    $espelho = new ReflectionClass(TjmsInventariosFonte::class);

    expect($espelho->getMethod('modeloAceitaPj')->invoke(new TjmsInventariosFonte))->toBeTrue();
});

it('só MS: UF fora do escopo é recusada antes de cobrar, para os 4', function () {
    $pjMs = ['tipo_pessoa' => 'PJ', 'documento' => '63112970000107', 'cnpj' => '63112970000107', 'razao_social' => 'F. D. D. SERVICOS LTDA', 'uf' => 'MS'];
    $pjSp = ['tipo_pessoa' => 'PJ', 'documento' => '19131243000197', 'cnpj' => '19131243000197', 'razao_social' => 'ACME LTDA', 'uf' => 'SP'];

    foreach ([new TjmsCriminalFonte, new TjmsFalenciaFonte, new TjmsCrimeMilitarFonte, new TjmsInventariosFonte] as $fonte) {
        expect($fonte->aplicavelPara($pjMs))->toBeTrue();
        expect($fonte->aplicavelPara($pjSp))->toBeFalse();
        expect($fonte->motivoIndisponivel($pjSp))->toContain('só distribui processo em MS');
    }
});

it('está registrada e pronta pelo registry (a janela de admin trava a SELEÇÃO, não a leitura)', function () {
    $registry = app(FonteRegistry::class);

    foreach (['certidao_tjms_criminal', 'certidao_tjms_falencia', 'certidao_tjms_crime_militar', 'certidao_tjms_inventarios'] as $chave) {
        $fonte = $registry->get($chave);

        expect($fonte)->not->toBeNull();
        expect($fonte->provider())->toBe('saj_certidoes');
        expect($fonte->pronta())->toBeTrue();
    }
});
