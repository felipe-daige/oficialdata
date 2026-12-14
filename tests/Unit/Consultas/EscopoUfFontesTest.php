<?php

use App\Services\Consultas\FonteRegistry;
use App\Support\Uf;

/**
 * Escopo geográfico declarado (`advocacia.catalogo_fontes.*.uf_escopo`) — o que a vitrine avisa
 * ANTES do pagamento quando o alvo é de outra UF.
 *
 * Aviso não é bloqueio, e a diferença é deliberada: dívida inscrita em SP, processo no TRF5 e
 * inquérito no MP-SP existem contra empresa de qualquer estado, então recusar por domicílio
 * produziria falso negativo. Só recusa quem tem `uf_escopo_bloqueia`: a base é o registro DAQUELE
 * estado, e alvo de fora volta vazio — cobrado.
 */
it('declara escopo só com UF que existe', function () {
    $escopos = collect((array) config('advocacia.catalogo_fontes'))
        ->filter(fn ($meta) => ! empty($meta['uf_escopo']));

    expect($escopos)->not->toBeEmpty();

    // Junta os inválidos e compara com lista vazia: a falha já sai dizendo qual fonte e qual UF.
    $invalidas = [];
    foreach ($escopos as $chave => $meta) {
        foreach ((array) $meta['uf_escopo'] as $uf) {
            if (! in_array($uf, Uf::TODAS, true)) {
                $invalidas[] = "{$chave}: {$uf}";
            }
        }
    }

    expect($invalidas)->toBe([]);
});

it('quem promete bloquear realmente recusa alvo de outra UF, sem cobrar', function () {
    // A promessa da tela ("não roda para eles, e não é cobrada") só vale se `aplicavelPara` recusar
    // de verdade — é o gate que evita a chamada billable. Sem este teste, alguém tira o gate da
    // classe e a vitrine segue prometendo o que não acontece.
    $registry = app(FonteRegistry::class);
    $bloqueiam = collect((array) config('advocacia.catalogo_fontes'))
        ->filter(fn ($meta) => ! empty($meta['uf_escopo_bloqueia']));

    expect($bloqueiam->keys())->toContain('jucesp_completa');

    foreach ($bloqueiam as $chave => $meta) {
        $fonte = $registry->get($chave);
        expect($fonte)->not->toBeNull("{$chave} não tem classe registrada");

        // UF fora do escopo declarado, com o resto do alvo completo: só a UF pode reprovar.
        $forasteira = collect(Uf::TODAS)->first(fn ($uf) => ! in_array($uf, (array) $meta['uf_escopo'], true));
        $alvo = [
            'cnpj' => '19131243000197',
            'uf' => $forasteira,
            'municipio' => 'CIDADE QUALQUER',
            'razao_social' => 'EMPRESA DE FORA LTDA',
            'cpf_solicitante' => '08403652178',
        ];

        expect($fonte->aplicavelPara($alvo))->toBeFalse("{$chave} aceitou alvo de {$forasteira}")
            ->and($fonte->motivoIndisponivel($alvo))->not->toBe('');
    }
});

it('a ficha da JUCESP recusa fora de SP e também quando a UF não veio', function () {
    $fonte = app(FonteRegistry::class)->get('jucesp_completa');
    $base = ['cnpj' => '44314559000161', 'razao_social' => 'MS HIDRAULICA LTDA'];

    expect($fonte->aplicavelPara($base + ['uf' => 'SP']))->toBeTrue()
        ->and($fonte->aplicavelPara($base + ['uf' => 'ms']))->toBeFalse()
        // Recusar sem UF é o lado que não gasta: em PJ o cadastro grátis roda antes e traz a UF da
        // RFB, então cair aqui significa que a própria Receita não respondeu.
        ->and($fonte->aplicavelPara($base))->toBeFalse()
        ->and($fonte->motivoIndisponivel($base + ['uf' => 'MS']))->toContain('MS')
        ->and($fonte->motivoIndisponivel($base))->toContain('não veio no cadastro');
});

it('o bloqueio por UF sai do CATÁLOGO, e não de um if por fonte', function () {
    // 🔴 Achado em 2026-09-18: as 4 do SAJ direto (TJAL × 3, TJMS) declaravam
    // `uf_escopo_bloqueia => true` no catálogo e a classe NUNCA lia isso — só a JUCESP tinha o
    // gate, escrito à mão. A vitrine prometia "não roda para eles, e não é cobrada" e a consulta
    // saía assim mesmo: chamada billable para um alvo que a certidão não cobre, porque o tribunal
    // só distribui no próprio estado.
    //
    // O gate lê o catálogo, então fonte nova que declare o bloqueio nasce coberta — a promessa da
    // tela e o comportamento passam a ter UMA fonte só.
    //
    // Desde 30/09/2026 (lote #815) o TJAL não bloqueia mais: certidão estadual vale para empresa de
    // qualquer UF, e o escopo virou aviso. O bloqueio é ligado aqui, no catálogo, para medir que é
    // ELE quem manda; o fim do teste prova o lado de quem não declara (o config real).
    config()->set('advocacia.catalogo_fontes.certidao_tjal_civel.uf_escopo_bloqueia', true);
    $fonte = app(FonteRegistry::class)->get('certidao_tjal_civel');

    $base = [
        'cnpj' => '19131243000197',
        'razao_social' => 'EMPRESA DE FORA LTDA',
        'nome' => 'EMPRESA DE FORA LTDA',
    ];

    expect($fonte->aplicavelPara($base + ['uf' => 'AC']))->toBeFalse()
        ->and($fonte->motivoIndisponivel($base + ['uf' => 'AC']))->toContain('AL')
        // UF ausente também recusa: sem saber o estado não dá para prometer cobertura.
        ->and($fonte->aplicavelPara($base))->toBeFalse()
        // E o alvo do estado certo continua passando.
        ->and($fonte->aplicavelPara($base + ['uf' => 'AL']))->toBeTrue();

    // Sem o bloqueio declarado, a UF é só aviso: empresa do Acre consulta o TJAL.
    config()->set('advocacia.catalogo_fontes.certidao_tjal_civel.uf_escopo_bloqueia', false);
    expect($fonte->aplicavelPara($base + ['uf' => 'AC']))->toBeTrue();
});
