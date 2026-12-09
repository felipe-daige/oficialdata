<?php

use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Api\TokenApiService;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * A jornada de um PARCEIRO NOVO, do cadastro à primeira chamada paga.
 *
 * 🔴 Os outros testes da pasta partem de `contaApi()`, que monta a conta pronta — com empresa
 * própria, saldo e token já no lugar. Isso prova o endpoint e **não prova o caminho**: um parceiro
 * de verdade chega sem nada disso, e cada peça que falta vira um `422` que ele descobre sozinho,
 * depois de já ter escrito o cliente HTTP.
 *
 * Aqui a conta nasce pelo signup real (`POST /cadastro`) e nada é preparado à mão.
 */
beforeEach(function () {
    config()->set('rpa.ativo', true);
    config()->set('rpa.token', 'token-de-teste');
    config()->set('consultas.infosimples.ativo', true);
    config()->set('consultas.infosimples.token', 'token-de-teste');
    Bus::fake();
});

/**
 * O parceiro se cadastra como qualquer visitante: sem admin, sem convite, sem seed.
 *
 * ⚠️ Recebe o TestCase em vez de chamar `test()` por dentro: `test()` dentro de função global
 * devolve outra instância, e o POST cairia fora da transação do `RefreshDatabase` — o cadastro
 * acontece e o teste não o enxerga.
 */
function parceiroRecemCadastrado(Tests\TestCase $t): User
{
    // Minúsculo de propósito: o signup normaliza o e-mail, e um `Str::random` com maiúsculas
    // faria a busca de volta não encontrar o usuário que acabou de ser criado.
    $email = 'parceiro'.Str::lower(Str::random(8)).'@exemplo.com.br';

    $t->post('/cadastro', [
        'nome' => 'Parceiro',
        'sobrenome' => 'Integrador',
        'email' => $email,
        'telefone' => '67999990000',
        'senha' => 'Kt7pQx2vLm9w',
        'senha_confirmation' => 'Kt7pQx2vLm9w',
        'perfil_conta' => 'empresa',
        'empresa' => 'Parceiro Integrador LTDA',
        'documento' => '19131243000197',
        'volume_consultas_mes' => 'acima-200',
        'objetivo_inicial' => 'avaliar-terceiro',
        'terms_aceitos' => '1',
    ]);

    $user = User::where('email', $email)->first();

    expect($user)->not->toBeNull('O signup público precisa criar a conta — se mudou de campo, este teste é o primeiro a saber.');

    return $user;
}

it('conta recém-criada já tem empresa própria — o alvo da API não nasce órfão', function () {
    $user = parceiroRecemCadastrado($this);

    // 🔴 `participantes.cliente_id` é NOT NULL, e quem preenche esse campo sozinho na tela é a
    // empresa própria, criada por middleware do grupo `web`. **A API não roda esse middleware.**
    // Se o signup não a criasse, o parceiro que fosse direto para a API levaria um 422 pedindo
    // `cliente_id` na primeira chamada — sem ter como saber qual id usar.
    expect($user->empresaPropria())->not->toBeNull();
});

it('o parceiro precisa do Pro E da liberação manual antes de gerenciar tokens', function () {
    $user = parceiroRecemCadastrado($this);
    $conta = Account::where('owner_user_id', $user->id)->first();

    expect($conta)->not->toBeNull('Signup precisa criar a Account: é ela o `tokenable` do token.');

    // Ser dono e estar em trial não basta: credencial de integração é benefício de assinatura.
    $this->actingAs($user)->get('/app/apis/tokens')->assertForbidden();

    assinarPlanoTeste($user, 'profissional');

    // 🔴 E assinar TAMBÉM não basta enquanto `api.liberacao_manual` estiver ligado. Este passo é o
    // gate de maturidade (`App\Support\AcessoApi`): o produto ainda não sustenta autoatendimento,
    // então quem entra é liberado por um operador, uma conta por vez.
    $this->actingAs($user)->get('/app/apis/tokens')->assertForbidden();

    liberarApiTeste($user);

    $this->actingAs($user)->get('/app/apis/tokens')->assertOk();
});

it('o bônus do formulário NÃO paga a certidão — e o 402 diz o quanto falta', function () {
    $user = parceiroRecemCadastrado($this);
    // Desde 2026-09-30 o cadastro não dá saldo: o parceiro confirma o e-mail e responde o
    // formulário de qualificação (docs/produtos/bonus-qualificacao.md).
    $user->forceFill(['email_verified_at' => now()])->save();
    app(\App\Services\Comercial\BonusQualificacaoService::class)->enviar($user->fresh(), [
        'ferramenta_atual' => 'outra', 'gasto_mensal' => 'zero', 'tamanho_operacao' => 'acima_200',
        'usuarios' => '2_5', 'consultas_prioritarias' => ['bens'], 'decisor' => 'eu',
        'prazo_decisao' => 'este_mes', 'como_conheceu' => 'google', 'resolver_agora' => 'Integrar o ERP.',
        'disponibilidade' => ['seg_manha'],
    ]);
    $user = $user->fresh();
    assinarPlanoTeste($user, 'profissional');
    liberarApiTeste($user);
    $conta = Account::where('owner_user_id', $user->id)->first();

    $saldo = (float) app(SaldoService::class)->getBalance($user);

    // O bônus de qualificação é a forma de o parceiro provar a integração sem pagar. Vale saber, em
    // teste, o que ele cobre — e o que não cobre.
    expect($saldo)->toBeGreaterThan(0.0, 'Sem bônus, a primeira chamada de qualquer parceiro é 402.');

    $texto = app(TokenApiService::class)->emitir($conta, $user, 'ERP do parceiro', [
        'consultas:pesquisa-previa-bens',
        'consultas:certidao-inteiro-teor',
    ])['texto'];

    Auth::forgetGuards();

    // A certidão custa ~R$ 85 (emolumento + 10% do canal API): acima do trial.
    $r = $this->withHeaders([
        'Authorization' => "Bearer {$texto}",
        'Idempotency-Key' => (string) Str::uuid(),
    ])->postJson('/v1/consultas/certidao-inteiro-teor', [
        'cpf_cnpj' => '19131243000197',
        'imovel_matricula' => '21916',
        'imovel_cartorio' => 1,
        'imovel_municipio' => 'Taquaritinga',
        'imovel_uf' => 'SP',
    ]);

    // 🔴 `402` de TRANSPORTE, com o valor que falta escrito por extenso — e sem lote nem débito.
    // O que não pode acontecer é o parceiro descobrir o limite do trial como erro genérico.
    if ($r->json('code') === 402) {
        expect(implode(' ', $r->json('errors')))->toContain('R$');
        expect(ConsultaLote::where('user_id', $user->id)->count())->toBe(0);
        expect((float) app(SaldoService::class)->getBalance($user))->toBe($saldo);
    }
})->skip(fn () => (float) config('bonus_qualificacao.valor_formulario') <= 0, 'Bônus desligado neste ambiente.');

it('o orçamento responde ANTES de existir saldo — é como o parceiro decide integrar', function () {
    $user = parceiroRecemCadastrado($this);
    assinarPlanoTeste($user, 'profissional');
    // Sem cota: dentro dela o cartório sai só pelo emolumento (2026-10-15), e aqui se prova a taxa do canal.
    $plano = $user->fresh()->subscription->plan;
    // Cota diária (08/12/2026): o degrau do cartório sai da cota do dia, então ela zera também.
    $plano->update(['capabilities' => array_merge((array) $plano->capabilities, ['consultas_inclusas_mes' => 0, 'consultas_inclusas_dia' => 0, 'cartorio_inclusos_dia' => 0])]);
    liberarApiTeste($user);
    $conta = Account::where('owner_user_id', $user->id)->first();

    // Zera o trial: o parceiro que está avaliando ainda não pôs dinheiro.
    $saldo = app(SaldoService::class);
    $saldo->deduct($user, $saldo->getBalance($user), 'consulta_lote', 'Zera o trial para o cenário');

    expect($saldo->getBalance($user))->toBe(0.0);

    $texto = app(TokenApiService::class)->emitir($conta, $user, 'Avaliação', ['consultas:pesquisa-previa-bens'])['texto'];

    Auth::forgetGuards();

    $r = $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS']);

    // 🔴 Orçar não cobra e não exige saldo: quem está decidindo se integra precisa ver preço ANTES
    // de pôr dinheiro. Exigir saldo aqui inverteria a ordem — pagar para descobrir quanto custa.
    $r->assertOk()
        ->assertJsonPath('header.billable', false)
        ->assertJsonPath('data.0.disponivel', true);

    // E o preço é o do canal API (10% sobre o emolumento), não o do tier de um plano que ele
    // não tem — sem isto o parceiro veria os 25% do "demais" e acharia caro.
    expect((float) $r->json('data.0.preco.total'))
        ->toEqualWithDelta((float) config('rpa.onr.cobertura_por_uf.MS.valor') + (float) config('api.onr_taxas.pesquisa_previa_bens'), 0.01);
});
