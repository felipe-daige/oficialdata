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
