<?php

use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Contracts\FonteAtendimentoAssistido;
use App\Services\Consultas\FonteRegistry;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * 🔴 **Preço ÚNICO das certidões de tribunal** — decisão do Felipe em 2026-09-18: *"padroniza tudo um
 * real… fica bem consistente os preços do catálogo"*.
 *
 * O que este teste protege não é o número, é a CONSISTÊNCIA, e ela é medida no que o cliente PAGA
 * (`precificar`) e no que ele VÊ (card da vitrine). Até 30/11/2026 ele comparava
 * `custoCreditos()` com `advocacia.precos`, dois números que a escada deixou de usar: acusava o TJTO
 * e o TJGO de "anunciar R$ 1,00 e cobrar R$ 0,00" quando os dois lados diziam R$ 4,90.
 *
 * De fora: pedido sob orçamento (`FonteAtendimentoAssistido`), que não tem preço de catálogo, e o
 * que não tem card (caminho de execução de outra fonte). A fonte SENSÍVEL entra na comparação vitrine
 * × cobrança, mas não na do preço único: `categoriaDePreco()` a põe em `investigacao`. Hoje é uma só,
 * a `certidao_tjmg_criminal`, a R$ 9,90 contra R$ 4,90 das irmãs (levado ao Felipe em 30/11/2026).
 *
 * @return array<string, array{card: float, cobrado: float}>
 */
function precosDasCertidoesDeTribunal(?User $user, bool $comSensiveis = true): array
{
    $catalogo = new CatalogoFontesAvulsas(app(FonteRegistry::class));

    return collect($catalogo->grupos(null, $user?->id, true))->flatMap(fn (array $g) => $g['fontes'])
        ->filter(fn (array $f) => preg_match('/^certidao_(tj|trf|stj|trt|mp)/', $f['chave']) === 1
            && ! app(FonteRegistry::class)->get($f['chave']) instanceof FonteAtendimentoAssistido
            && ($comSensiveis || ! array_key_exists($f['chave'], (array) config('advocacia.fontes_sensiveis'))))
        ->mapWithKeys(fn (array $f) => [$f['chave'] => [
            'card' => (float) $f['preco'],
            'cobrado' => $user === null ? $catalogo->precoDe($f['chave'])
                : (float) $catalogo->precificar([$f['chave']], $user->id, ['user_id' => $user->id])['precos'][$f['chave']],
        ]])->all();
}

it('🔴 a vitrine anuncia o MESMO que a execução cobra, em todo plano', function (?string $plano) {
    $user = $plano === null ? null : usuarioNoPlano($plano);
    if ($user !== null) {
        $this->actingAs($user);
    }
    $precos = precosDasCertidoesDeTribunal($user);

    // Sem a vitrine carregada o laço abaixo não provaria nada.
    expect(count($precos))->toBeGreaterThan(40)
        ->and(array_filter($precos, fn (array $p) => abs($p['card'] - $p['cobrado']) > 0.001))->toBe([]);
})->with([[null], ['free'], ['essencial'], ['profissional'], ['escritorio'], ['corporativo'], ['enterprise']]);

it('toda certidão de tribunal custa o mesmo no Gratuito: a categoria, sem exceção por tribunal', function () {
    $fora = array_filter(precosDasCertidoesDeTribunal(null, comSensiveis: false),
        fn (array $p) => $p['cobrado'] !== (float) config('advocacia.preco_gratuito_por_categoria.certidoes'));

    expect(array_map(fn (array $p) => $p['cobrado'], $fora))->toBe([]);
});

it('na escada todas levam o mesmo desconto do plano, e nenhuma sai de graça', function (string $plano, int $desconto) {
    $user = usuarioNoPlano($plano);
    $this->actingAs($user);
    $esperado = round((float) config('advocacia.preco_gratuito_por_categoria.certidoes') * (1 - $desconto / 100), 2);
    $fora = array_filter(precosDasCertidoesDeTribunal($user, comSensiveis: false), fn (array $p) => abs($p['cobrado'] - $esperado) > 0.001);

    expect(array_map(fn (array $p) => $p['cobrado'], $fora))->toBe([]);
})->with([['essencial', 15], ['profissional', 30], ['escritorio', 50], ['corporativo', 80]]);

it('pedido sob orçamento não se executa pela consulta avulsa, então não tem preço de catálogo', function () {
    $sob = collect(app(FonteRegistry::class)->todas())
        ->filter(fn ($f) => preg_match('/^certidao_(tj|trf|stj|trt|mp)/', $f->chave()) === 1 && $f instanceof FonteAtendimentoAssistido)->keys();

    expect($sob)->not->toBeEmpty()
        ->and(array_intersect($sob->all(), app(CatalogoFontesAvulsas::class)->chavesDisponiveis()))->toBe([]);
});

it('a margem do TJSC é a pior do catálogo, e isso é sabido — não um acidente', function () {
    // R$ 0,66 de ciclo (a que mais confere antes de liberar) contra R$ 1,00 de venda: 34%. Medido e
    // aceito na mesma decisão; o SC é o candidato a virar fonte própria (pedir exige gov.br ouro).
    $custo = (float) config('advocacia.custo_provedor_ciclo.certidao_tjsc');

    expect($custo)->toBe(0.66)
        ->and($custo)->toBeLessThan(1.00);
});
