<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjalEprocPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjalEprocSegundoGrauFonte;
use App\Services\Monitoramento\ComposicaoVarreduraJudicial;

/*
 * A fonte do eproc do TJAL nasceu FECHADA em 02/11/2026: o balanceador do tribunal devolve 403 em
 * todo caminho para o nosso egresso. Estes testes existem para que a abertura seja uma DECISÃO —
 * ligar gate e liberar a chave — e nunca um efeito colateral de deploy.
 */

test('eproc do TJAL esta registrado, declara o tribunal e nasce fechado', function () {
    foreach ([new TjalEprocPrimeiroGrauFonte, new TjalEprocSegundoGrauFonte] as $fonte) {
        expect(app(FonteRegistry::class)->get($fonte->chave()))->not->toBeNull()
            ->and($fonte->tribunaisAtendidos())->toBe(['8.02'])
            ->and($fonte->aceitaBuscaPorDocumento())->toBeTrue();
    }
    expect((new TjalEprocPrimeiroGrauFonte)->grausAtendidos())->toBe([1])
        ->and((new TjalEprocSegundoGrauFonte)->grausAtendidos())->toBe([2]);

    // Gate desligado no config versionado: `pronta()` falsa mesmo com a chave liberada.
    config()->set('advocacia.fontes_publicas_liberadas', ['tjal_eproc_primeiro_grau', 'tjal_eproc_segundo_grau']);
    expect((new TjalEprocPrimeiroGrauFonte)->pronta())->toBeFalse()
        ->and((new TjalEprocSegundoGrauFonte)->pronta())->toBeFalse();

    // 🔴 E a asserção acima só vale se puder virar: com o gate ligado a fonte FICA pronta, o que
    // prova que o freio é a decisão (gate + chave) e que o resto da classe está íntegro.
    config()->set('consultas.providers.eproc.portais.tjal.primeiro-grau.habilitado', true);
    config()->set('egresso.sobrepor', 'tjal_eproc_primeiro_grau=residencial');
    // A saída residencial é do `.env` de produção; sem ela ativa a fonte não fica pronta no CI.
    config()->set('rpa.proxy_residencial.ativo', true);
    expect((new TjalEprocPrimeiroGrauFonte)->pronta())->toBeTrue();
});

test('liberar a chave sem ligar o gate nao coloca o eproc do TJAL na varredura', function () {
    config()->set('varredura_judicial.pessoas_lancamento', ['PF', 'PJ']);
    config()->set('advocacia.fontes_publicas_liberadas', array_merge(
        (array) config('advocacia.fontes_publicas_liberadas', []),
        ['tjal_eproc_primeiro_grau', 'tjal_eproc_segundo_grau'],
    ));

    foreach (['PF', 'PJ'] as $pessoa) {
        $r = app(ComposicaoVarreduraJudicial::class)->paraPessoa($pessoa, 1);
        expect($r['fontes'])->not->toContain('tjal_eproc_primeiro_grau')
            ->and($r['fontes'])->not->toContain('tjal_eproc_segundo_grau');
    }
});

test('o gate ligado nao basta: sem prova no ledger a varredura segue sem o TJAL eproc', function () {
    config()->set('consultas.providers.eproc.portais.tjal.primeiro-grau.habilitado', true);
    config()->set('advocacia.fontes_publicas_liberadas', array_merge(
        (array) config('advocacia.fontes_publicas_liberadas', []),
        ['tjal_eproc_primeiro_grau'],
    ));
    config()->set('varredura_judicial.pessoas_lancamento', ['PF', 'PJ']);

    // Com gate e chave, a fonte PODE ficar pronta — mas a varredura exige prova medida, que não existe.
    expect(config('varredura_judicial.fontes.tjal_eproc_primeiro_grau'))->toBeNull();
    expect(app(ComposicaoVarreduraJudicial::class)->paraPessoa('PJ', 1)['fontes'])
        ->not->toContain('tjal_eproc_primeiro_grau');
});
