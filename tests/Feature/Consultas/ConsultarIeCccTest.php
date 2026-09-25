<?php

use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\Ccc\CccConsultaService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Botão "Consultar IE" da ficha do alvo: IE de qualquer UF pelo CCC (SVRS), atendida pelo
 * `ccc-atendente.mjs` no Chrome logado do `rpa-1`. Janela fechada — só admin executa.
 */
function cccDuble(array $resposta): void
{
    app()->instance(CccConsultaService::class, new class($resposta) extends CccConsultaService
    {
        public array $pedidos = [];

        public function __construct(private array $resposta) {}

        public function consultar(string $uf, string $documento, int $esperaSegundos = 40): array
        {
            $this->pedidos[] = [$uf, $documento];

            return $this->resposta;
        }
    });
}

function alvoPjComUf(User $user, ?string $ie = null, ?string $uf = 'SP'): Participante
{
    return Participante::create([
        'user_id' => $user->id,
        'cliente_id' => donoTeste($user->id),
        'documento' => '61301776000136',
        'razao_social' => 'P PLAS INDUSTRIA E COMERCIO LTDA',
        'uf' => $uf,
        'inscricao_estadual' => $ie,
    ]);
}

function registroCcc(string $ie = '105506330112'): array
{
    return [
        'status' => 'sucesso',
        'mensagem' => null,
        'registros' => [[
            'uf' => 'SP', 'documento' => '61301776000136', 'ie' => $ie, 'tipo_ie' => 'IE Normal',
            'situacao_ie' => 'Habilitado', 'situacao_documento' => 'Sem restrição', 'uf_endereco' => 'SP', 'dfe_habilitados' => 'NFe',
        ]],
    ];
}

it('admin consulta a IE no CCC e ela é gravada quando o campo está vazio', function () {
    cccDuble(registroCcc());
    $admin = User::factory()->create(['is_admin' => true]);
    $p = alvoPjComUf($admin);

    $this->actingAs($admin)
        ->postJson(route('app.consulta.alvo.ie', ['tipo' => 'participante', 'id' => $p->id]))
        ->assertOk()
        ->assertJson(['success' => true, 'inscricao_estadual' => '105506330112', 'gravou' => true, 'uf' => 'SP']);

    expect($p->fresh()->inscricao_estadual)->toBe('105506330112');
});

it('IE já preenchida e diferente não é sobrescrita; a divergência volta na resposta', function () {
    cccDuble(registroCcc('999999999'));
    $admin = User::factory()->create(['is_admin' => true]);
    $p = alvoPjComUf($admin, '105506330112');

    $this->actingAs($admin)
        ->postJson(route('app.consulta.alvo.ie', ['tipo' => 'participante', 'id' => $p->id]))
        ->assertOk()
        ->assertJson(['success' => true, 'gravou' => false, 'divergente' => true]);

    expect($p->fresh()->inscricao_estadual)->toBe('105506330112');
});

it('usuário comum não executa: a janela é só de admin', function () {
    cccDuble(registroCcc());
    $user = User::factory()->create(['is_admin' => false]);
    $p = alvoPjComUf($user);

    $this->actingAs($user)
        ->postJson(route('app.consulta.alvo.ie', ['tipo' => 'participante', 'id' => $p->id]))
        ->assertForbidden();

    expect($p->fresh()->inscricao_estadual)->toBeNull();
});

it('sem UF no cadastro não consulta — o CCC exige a UF', function () {
    cccDuble(registroCcc());
    $admin = User::factory()->create(['is_admin' => true]);
    $p = alvoPjComUf($admin, null, null);

    $this->actingAs($admin)
        ->postJson(route('app.consulta.alvo.ie', ['tipo' => 'participante', 'id' => $p->id]))
        ->assertStatus(422);

    expect(app(CccConsultaService::class)->pedidos)->toBe([]);
});

it('não localizado no CCC volta como aviso, sem gravar nada', function () {
    cccDuble(['status' => 'nao_encontrado', 'registros' => [], 'mensagem' => 'x']);
    $admin = User::factory()->create(['is_admin' => true]);
    $p = alvoPjComUf($admin);

    $this->actingAs($admin)
        ->postJson(route('app.consulta.alvo.ie', ['tipo' => 'participante', 'id' => $p->id]))
        ->assertOk()
        ->assertJson(['success' => false, 'status' => 'nao_encontrado']);

    expect($p->fresh()->inscricao_estadual)->toBeNull();
});

it('a ficha mostra o botão ativo para admin e "Em breve" para os demais', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $pa = alvoPjComUf($admin);
    $htmlAdmin = $this->actingAs($admin)
        ->getJson(route('app.consulta.alvo.certidoes', ['tipo' => 'participante', 'id' => $pa->id]))
        ->json('ficha_html');
    expect($htmlAdmin)->toContain('data-ficha-consultar-ie')->not->toContain('Em breve');

    $user = User::factory()->create(['is_admin' => false]);
    $pu = alvoPjComUf($user);
    $htmlUser = $this->actingAs($user)
        ->getJson(route('app.consulta.alvo.certidoes', ['tipo' => 'participante', 'id' => $pu->id]))
        ->json('ficha_html');
    expect($htmlUser)->not->toContain('data-ficha-consultar-ie')->toContain('Em breve');
});

it('IE ambígua (várias sem Normal clara) não é gravada; a resposta traz as opções', function () {
    cccDuble(['status' => 'sucesso', 'mensagem' => null, 'registros' => [
        ['uf' => 'MS', 'ie' => '283269480', 'tipo_ie' => 'IE Substituto Tributário', 'situacao_ie' => 'Habilitado'],
        ['uf' => 'MS', 'ie' => '288437152', 'tipo_ie' => 'IE de Produtor Rural', 'situacao_ie' => 'Habilitado'],
    ]]);
    $admin = User::factory()->create(['is_admin' => true]);
    $p = alvoPjComUf($admin, null, 'MS');

    $this->actingAs($admin)
        ->postJson(route('app.consulta.alvo.ie', ['tipo' => 'participante', 'id' => $p->id]))
        ->assertOk()
        ->assertJson(['success' => true, 'gravou' => false, 'ambiguo' => true, 'inscricao_estadual' => '288437152'])
        ->assertJsonCount(2, 'registros');

    expect($p->fresh()->inscricao_estadual)->toBeNull();
});
