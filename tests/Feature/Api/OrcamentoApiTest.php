<?php

use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * `POST /v1/orcamento/{slug}` — §3.1 de docs/plataforma/api/padrao-de-implementacao.md.
 *
 * O que estes testes protegem é uma regra de dinheiro, não um formato: o orçamento tem de sair
 * da MESMA matriz e do MESMO `precificar()` que debitam. No dia em que divergirem, o cliente
 * integra por um preço e recebe outro na fatura — e é ele quem descobre.
 */
function contaOrcamento(array $escopos = ['consultas:pesquisa-previa-bens'], string $plano = 'profissional'): array
{
    $owner = User::factory()->create(['empresa' => 'Conta Orçamento']);
    assinarPlanoTeste($owner, $plano);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();
    $emitido = app(TokenApiService::class)->emitir($conta, $owner, 'ERP', $escopos);

    return [$conta, $owner, $emitido['texto']];
}

beforeEach(function () {
    // A fonte só é vendável com o container configurado (`PesquisaPreviaBensFonte::pronta()`).
    // Sem isto o orçamento responderia, corretamente, "indisponível" — e o teste do preço não
    // estaria testando preço nenhum.
    config()->set('rpa.ativo', true);
    config()->set('rpa.token', 'token-de-teste');
});

it('mantém taxa fixa ONR independente do volume mensal cobrado da conta', function (int $volume) {
    [, $owner, $texto] = contaOrcamento();
    zerarCotaOrcamento($owner);
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-10-05 12:00:00', 'America/Sao_Paulo'));

    for ($i = 0; $i < $volume; $i++) {
        $id = \Illuminate\Support\Facades\DB::table('consulta_lotes')->insertGetId([
            'user_id' => $owner->id,
            'origem' => 'api',
            'fontes_selecionadas' => json_encode(['registradores_matricula']),
            'status' => 'processando',
            'total_participantes' => 1,
            'creditos_cobrados' => 10,
            'tab_id' => (string) \Illuminate\Support\Str::uuid(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        \App\Models\SaldoTransacao::create([
            'user_id' => $owner->id, 'amount' => -10, 'balance_after' => 100,
            'type' => 'consulta_lote', 'source_type' => (new \App\Models\ConsultaLote)->getMorphClass(),
            'source_id' => $id,
        ]);
    }

    $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS'])
        // Emolumento de MS + a taxa do canal (`api.onr_taxas`, R$ 9,90 desde 31/10/2026).
        ->assertOk()->assertJsonPath('data.0.preco.total', round((float) config('rpa.onr.cobertura_por_uf.MS.valor') + (float) config('api.onr_taxas.pesquisa_previa_bens'), 2));

})->with([0, 249, 250, 499, 500]);

it('orça o alvo real com o preço que a venda cobraria', function () {
    [, $owner, $texto] = contaOrcamento();
    zerarCotaOrcamento($owner);

    $r = $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/orcamento/pesquisa-previa-bens', [
            'cpf_cnpj' => '19131243000197',
            'uf' => 'MS',
        ]);

    $r->assertOk()
        ->assertJsonPath('code', 200)
        ->assertJsonPath('header.billable', false)
        ->assertJsonPath('header.price', 0.0)
        ->assertJsonPath('header.api_version', 'v1')
        ->assertJsonPath('data.0.disponivel', true)
        ->assertJsonPath('data.0.consulta.slug', 'pesquisa-previa-bens')
        ->assertJsonPath('data.0.preco.moeda', 'BRL');

    // Emolumento medido de MS (R$ 16,90) + margem do CANAL API (10%, decisão de 2026-09-01) =
    // R$ 18,59. O número sai de `precoPara()`, o mesmo método que a execução usa para debitar —
    // e é o que faz o orçamento bater com a fatura.
    //
    // ⚠️ Era R$ 21,13 (margem do tier "demais", 25%) até a margem virar eixo de CANAL: quem compra
    // por API é revendedor e paga 10%, qualquer que seja o plano. Na TELA a escada por tier
    // continua valendo — ver `MargemOnrResolver`.
    // Emolumento de MS + a taxa do canal (`api.onr_taxas`, R$ 9,90 desde 31/10/2026).
    expect($r->json('data.0.preco.total'))->toBe(round((float) config('rpa.onr.cobertura_por_uf.MS.valor')
        + (float) config('api.onr_taxas.pesquisa_previa_bens'), 2));
    // Invariante 7: o que não foi medido é `null`. O p95 da Pesquisa Prévia foi medido na tela
    // (11 pedidos, máximo 126 s, publicado arredondado para 130 s).
    expect($r->json('data.0.limites.latencia_p95_s'))->toBe(130);
    expect($r->json('data.0.limites.teto_hora'))->toBe(50);
});

it('assinante com cota sobrando orça o cartório como a venda cobra', function (string $plano, float $total) {
    // Cartório ONR na cota (2026-10-15): pela API também, dentro da cota sai o emolumento puro
    // (MS R$ 16,90), sem a taxa do canal e sem o piso de R$ 0,30 — quem paga a operação é a cota
    // (2026-10-16). Orçar com a taxa seria anunciar R$ 10 a mais que a fatura. Desde 2026-10-27,
    // a cota cobra a taxa reduzida do degrau: Essencial 6, Profissional 3, Escritório+ 2
    // (pesquisa prévia reajustada em 29/10/2026; antes era 5/2/1).
    [, , $texto] = contaOrcamento(plano: $plano);

    $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS'])
        ->assertOk()->assertJsonPath('data.0.preco.total', $total);
})->with([
    // Reajuste de 31/10/2026 (`planos.onr.taxas_por_degrau`): Profissional 3 → 4 e Escritório
    // 2 → 2,90, que empata com o Integrador de propósito. Emolumento de MS: R$ 16,90.
    'Essencial: emolumento + R$ 6' => ['essencial', 22.90],
    'Profissional: emolumento + R$ 4' => ['profissional', 20.90],
    // Cota diária (08/12/2026): o Escritório tem 3 atos de cartório por dia sem taxa, também na API.
    'Escritório: só o emolumento, na cota de cartório do dia' => ['escritorio', 16.90],
]);

/**
 * Plano do teste sem cota: o preço volta a ser emolumento + taxa fixa do canal. Zera a cota do dia
 * também (08/12/2026): é dela que sai o degrau do cartório.
 */
function zerarCotaOrcamento(User $owner): void
{
    $plano = $owner->fresh()->subscription->plan;
    $plano->update(['capabilities' => array_merge((array) $plano->capabilities, ['consultas_inclusas_mes' => 0, 'consultas_inclusas_dia' => 0, 'cartorio_inclusos_dia' => 0])]);
}

it('não devolve o documento inteiro na resposta', function () {
    [, , $texto] = contaOrcamento();

    $r = $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS']);

    expect($r->json('data.0.alvo.documento'))->toBe('***0197');
    expect($r->getContent())->not->toContain('19131243000197');
});

it('recusa documento inválido antes de qualquer efeito', function () {
    [, , $texto] = contaOrcamento();

    $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '11111111111111', 'uf' => 'MS'])
        ->assertStatus(422)
        ->assertJsonPath('code', 422)
        ->assertJsonPath('header.billable', false);
});

it('responde 200 dizendo que NÃO vende quando falta a UF, com motivo e sem preço', function () {
    [, , $texto] = contaOrcamento();

    $r = $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197']);

    // 200 porque a PERGUNTA foi respondida — o desfecho está no corpo, não no status (invariante 2).
    $r->assertOk()
        ->assertJsonPath('data.0.disponivel', false)
        // `null`, nunca `0`: zero seria "de graça", que é a leitura errada. É a mesma confusão do
        // emolumento R$ 0,00 do MA, que significa DESCONHECIDO.
        ->assertJsonPath('data.0.preco.total', null);

    expect($r->json('data.0.motivo'))->toContain('UF');
});

it('não vende UF sem emolumento medido — R$ 0,00 é desconhecido, não grátis', function () {
    [, , $texto] = contaOrcamento();

    // MA é o caso real: a origem devolve R$ 0,00 e a fonte recusa a venda por isso.
    expect((float) config('rpa.onr.cobertura_por_uf.MA.valor'))->toBe(0.0);

    $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MA'])
        ->assertOk()
        ->assertJsonPath('data.0.disponivel', false)
        ->assertJsonPath('data.0.preco.total', null);
});

it('recusa com 403 o token sem o escopo daquela fonte', function () {
    // Token válido, escopo de outra coisa: 403, e não 401 — o cliente se identificou.
    [$conta, $owner] = contaOrcamento();
    $token = $conta->createToken('sem escopo', ['consultas:outra-coisa']);

    $this->withHeader('Authorization', "Bearer {$token->plainTextToken}")
        ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS'])
        ->assertStatus(403)
        ->assertJsonPath('code', 403);
});

it('recusa com 401 sem token', function () {
    $this->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS'])
        ->assertStatus(401);
});
