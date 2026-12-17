<?php

use App\Models\Account;
use App\Models\User;
use App\Support\Consultas\EixoFranquia;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;
use App\Support\Planos\EscadaPlanos;
use Database\Seeders\SubscriptionPlanSeeder;

/*
 * Cartório ONR é EXTRAORDINÁRIA (Felipe, 2026-10-31).
 *
 * A cota é escolhida por PREÇO: `EscadaPlanos::ordinaria()` exige a chave em `planos.ordinarias`
 * E custo ≤ R$ 0,05 (`planos.reserva_ordinaria`). Medido no registry, 176 fontes entram na cota e
 * 174 ficam fora — e as 143 de fora que não são repasse nem sensíveis ficam de fora só por serem
 * caras (`cnd_federal` custa R$ 0,30).
 *
 * As três do ONR nunca passaram nesse teste: são repasse, com emolumento de R$ 10 a R$ 77. Elas
 * estavam na cota por uma exceção posta à mão em 15/10/2026, via o parâmetro `$cartorio` que o
 * `EixoFranquia` recebia de fora. Tirá-las não muda a regra — para a exceção, e deixa o critério
 * de preço valer para todas as 350 fontes.
 *
 * O plano continua pesando no preço: ele dá a TAXA (`planos.onr.taxas_por_degrau`), agora em
 * qualquer canal e sem depender de cota, com a execução por nossa conta.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Http::preventStrayRequests();
});

/** Conta no plano, com Account criada (é ela que carrega as exceções por conta). */
function usuarioExtraordinario(string $codigo): User
{
    $user = usuarioNoPlano($codigo);
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);

    return $user->fresh();
}

test('cartório não gasta a cota de consultas de plano nenhum', function (string $codigo, bool $cotaDeCartorio) {
    (new SubscriptionPlanSeeder)->run();
    $caps = EscadaPlanos::caps(usuarioExtraordinario($codigo));

    // Escritório e Comercial têm cota DIÁRIA de cartório (08/12/2026), num eixo próprio: nunca o de consultas.
    expect(EscadaPlanos::cartorioNaCota($caps))->toBe($cotaDeCartorio);
    foreach (PrecoOnr::FONTES as $fonte) {
        expect(EixoFranquia::de($fonte, true, false, EscadaPlanos::cartorioNaCota($caps), EscadaPlanos::diaria($caps)))
            ->not->toBe(EixoFranquia::CONSULTAS);
    }
})->with([['essencial', false], ['profissional', false], ['escritorio', true], ['corporativo', true]]);

/**
 * 🔴 `null`, não apenas "diferente de CONSULTAS": sair do eixo de consultas e cair em OUTRO eixo
 * passaria a consumir a cota de localização ou de crédito — o mesmo defeito com outro nome.
 */
test('ONR não entra em eixo de cota nenhum, nas três formas de plano', function () {
    (new SubscriptionPlanSeeder)->run();
    // Profissional: sem cota diária de cartório (Escritório e Comercial têm eixo próprio, acima).
    $caps = EscadaPlanos::caps(usuarioExtraordinario('profissional'));
    expect($caps['escada_ordinarias'] ?? false)->toBeTrue()
        ->and((int) ($caps['consultas_inclusas_mes'] ?? 0))->toBeGreaterThan(0);

    foreach (PrecoOnr::FONTES as $fonte) {
        // Única exceção, de propósito (PR #495, 16/12/2026): a pesquisa prévia por estado entra na
        // cota de LOCALIZAÇÃO dos planos de investigação e cobra só o emolumento.
        $noInvestigativo = in_array($fonte, (array) config('planos.cartorio_na_localizacao', []), true)
            ? EixoFranquia::LOCALIZACAO
            : null;
        expect(EixoFranquia::de($fonte, true, false, EscadaPlanos::cartorioNaCota($caps)))->toBeNull()
            ->and(EixoFranquia::de($fonte, false, true, false))->toBe($noInvestigativo)
            ->and(EixoFranquia::de($fonte, false, false, false))->toBeNull();
    }
});

test('a taxa do degrau do plano vale na tela E na API, sem cota', function (string $codigo, array $esperado) {
    (new SubscriptionPlanSeeder)->run();
    $user = usuarioExtraordinario($codigo);

    foreach ([null, MargemOnrResolver::CANAL_API] as $canal) {
        foreach (array_combine(PrecoOnr::FONTES, $esperado) as $fonte => $taxa) {
            $alvo = ['user_id' => $user->id] + ($canal !== null ? ['canal' => $canal] : []);
            $condicao = PrecoOnr::condicao($fonte, $alvo, $explicacao);

            expect($condicao['taxa'])->toBe($taxa)
                ->and($explicacao['motivo'])->toBe('taxa_do_plano')
                // Execução por nossa conta: era a promessa de quando o cartório estava na cota.
                ->and($condicao['execucao_absorvida'] ?? false)->toBeTrue();
        }
    }
})->with([
    ['essencial', [6.0, 8.0, 10.0]],
    ['profissional', [4.0, 5.0, 7.0]],
    ['escritorio', [2.90, 3.90, 4.90]],
]);

test('o integrador segue na taxa própria dele, nos dois canais', function (?string $canal) {
    (new SubscriptionPlanSeeder)->run();
    $user = usuarioExtraordinario('integrador');
    $esperado = ['pesquisa_previa_bens' => 2.90, 'registradores_matricula' => 3.90, 'registradores_certidao' => 4.90];

    foreach ($esperado as $fonte => $taxa) {
        $alvo = ['user_id' => $user->id] + ($canal !== null ? ['canal' => $canal] : []);
        expect(PrecoOnr::condicao($fonte, $alvo, $explicacao)['taxa'])->toBe($taxa)
            ->and($explicacao['motivo'])->toBe('taxa_integrador');
    }
})->with([null, MargemOnrResolver::CANAL_API]);

/**
 * A ordem da escada do cartório: Gratuito > Essencial > Profissional > **Escritório = Integrador**.
 *
 * O Escritório passou a ter a MESMA taxa do Integrador em 31/10/2026 (Felipe): 2,90/3,90/4,90. Os
 * dois são o piso da escada e empatam — por isso a asserção é `<=`, não `<`.
 *
 * O Integrador segue ABAIXO do Profissional, e isso é deliberado: o Profissional custa R$ 109,
 * mais que os R$ 99 do Integrador, e dominaria nos dois eixos se também fosse mais barato por ato.
 * Com o empate no piso, o que diferencia o Integrador do Escritório deixa de ser a taxa e passa a
 * ser o crédito de R$ 99 em saldo, a API aberta pelo plano e a ausência de cota.
 */
test('a escada do cartório preserva a ordem, com Escritório e Integrador empatados no piso', function () {
    $degraus = (array) config('planos.onr.taxas_por_degrau');
    $integrador = (array) config('planos.integradores.integrador.taxas');
    // Sem isto a tabela ausente faria o laço rodar vazio e o teste passar sem escada nenhuma.
    // A cadeia dominial (26/11/2026) tem taxa própria nas mesmas tabelas e segue a mesma escada.
    expect($degraus)->toHaveCount(3)->and($integrador)->toHaveCount(count(PrecoOnr::FONTES_COM_TAXA));

    foreach (PrecoOnr::FONTES_COM_TAXA as $fonte) {
        $tela = (float) config('planos.onr.taxas.'.$fonte);
        [$essencial, $profissional, $escritorio] = [
            (float) $degraus['essencial'][$fonte],
            (float) $degraus['profissional'][$fonte],
            (float) $degraus['escritorio'][$fonte],
        ];

        expect($essencial)->toBeLessThan($tela)
            ->and($profissional)->toBeLessThan($essencial)
            ->and((float) $integrador[$fonte])->toBeLessThan($profissional)
            ->and($escritorio)->toBeLessThanOrEqual((float) $integrador[$fonte]);
    }
});

/** O empate é o desenho, não coincidência: se um dos dois mudar sozinho, este caso acusa. */
test('Escritório e Integrador têm exatamente a mesma taxa', function () {
    foreach (PrecoOnr::FONTES as $fonte) {
        expect((float) config('planos.onr.taxas_por_degrau.escritorio.'.$fonte))
            ->toBe((float) config('planos.integradores.integrador.taxas.'.$fonte));
    }
});

/**
 * 10/11/2026: o José cancelou o Escritório e voltou à tabela do Gratuito. A taxa zero da proposta
 * de 15/10 saiu da config; com o id REAL de produção, a conta paga a taxa do plano que tiver.
 */
test('a conta do José não tem mais preço negociado', function () {
    (new SubscriptionPlanSeeder)->run();
    // O `TestCase` zera os mapas por conta; aqui vale a config de produção, lida do arquivo.
    $producao = (require base_path('config/planos.php'))['onr'];
    config()->set('planos.onr.taxas_por_conta', $producao['taxas_por_conta']);
    config()->set('planos.onr.cota_sem_taxa_contas', $producao['cota_sem_taxa_contas']);
    $user = usuarioExtraordinario('escritorio');
    // Query builder porque `id` não é fillable.
    \App\Models\Account::whereKey($user->accountOwner()->ownedAccount()->first()->id)->update(['id' => 86]);

    foreach (PrecoOnr::FONTES as $fonte) {
        expect(PrecoOnr::condicao($fonte, ['user_id' => $user->id], $explicacao)['taxa'])
            ->toBe((float) config('planos.onr.taxas_por_degrau.escritorio.'.$fonte))
            ->and($explicacao['motivo'])->not->toBe('preco_negociado');
    }
});

test('a única promessa por conta escrita na config é a da 101', function () {
    // Lida do arquivo: o `TestCase` zera o mapa para nenhuma conta de teste herdar a promessa.
    expect(array_keys((array) (require base_path('config/planos.php'))['onr']['taxas_por_conta']))->toEqualCanonicalizing([101]);
});

// Felipe, 25/11/2026: o Gratuito paga pela API o mesmo da tela (antes, a tabela `api.onr_taxas`).
test('quem não tem plano paga a tabela da tela, na tela e na API', function () {
    $semPlano = User::factory()->create();

    foreach (PrecoOnr::FONTES as $fonte) {
        expect(PrecoOnr::condicao($fonte, ['user_id' => $semPlano->id])['taxa'])
            ->toBe((float) config('planos.onr.taxas.'.$fonte))
            ->and(PrecoOnr::condicao($fonte, ['user_id' => $semPlano->id, 'canal' => MargemOnrResolver::CANAL_API])['taxa'])
            ->toBe((float) config('planos.onr.taxas.'.$fonte));
    }
});

test('o total é emolumento + taxa do plano, sem execução', function () {
    (new SubscriptionPlanSeeder)->run();
    $alvo = ['user_id' => usuarioExtraordinario('profissional')->id];

    $detalhe = PrecoOnr::detalhar('registradores_matricula', 23.36, 0.48, $alvo);

    expect($detalhe['total'])->toBe(28.36)
        ->and($detalhe['custo_api'])->toBe(0.0)
        ->and($detalhe['taxa_servico'])->toBe(5.0)
        // O emolumento vai ao ledger como repasse PURO.
        ->and($detalhe['emolumento'])->toBe(23.36);
});

/**
 * Pedido protocolado antes da virada carrega `_cota_onr`/`_cota_onr_taxa` no alvo do job. O estorno
 * tem de devolver o que foi DEBITADO, então a marca congelada continua valendo.
 */
test('pedido em voo com a marca de cota antiga segue no preço que foi debitado', function () {
    (new SubscriptionPlanSeeder)->run();
    $alvo = [
        'user_id' => usuarioExtraordinario('escritorio')->id,
        '_cota_onr' => ['registradores_matricula'],
        '_cota_onr_taxa' => ['registradores_matricula' => 2.0],
    ];

    expect(PrecoOnr::condicao('registradores_matricula', $alvo, $explicacao)['taxa'])->toBe(2.0)
        ->and($explicacao['motivo'])->toBe('taxa_na_cota');
});
