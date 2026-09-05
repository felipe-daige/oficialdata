<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Services\Investigacao\FichaCadastralPublica;
use App\Services\PrivCpfDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();

    app()->instance(FichaCadastralPublica::class, new class extends FichaCadastralPublica
    {
        public function __construct() {}

        public function consultar(string $cnpj): array
        {
            return ['status' => 'indisponivel', 'cnpj' => $cnpj, 'dados' => [], 'consultado_em' => null, 'do_cache' => false];
        }

        public function emCache(string $cnpj): bool
        {
            return false;
        }
    });
});

const CPF_ABERTURA = '52998224725';

function usuarioAbertura(): User
{
    return User::factory()->create(['is_admin' => true, 'credits' => 10.00]);
}

function perfilAbertura(): PrivCpfDataService
{
    return app(PrivCpfDataService::class);
}

/**
 * 🔴 A data digitada na abertura não pertence ao cadastro — `priv_cpf_cadastro` é perfil do CPF.
 *
 * Enquanto o `lembrarIdentidade()` morava depois da criação do Cliente, quatro dos cinco caminhos
 * de `GuardarRaizComoCliente` jogavam fora o que o usuário tinha acabado de digitar. O pior era o
 * mais comum: o nome é OPCIONAL na tela, então quem preenchia só o nascimento saía por
 * `MOTIVO_NOME` e a data sumia — para o card da `Ficha da pessoa` pedir de novo, duas telas adiante.
 */
it('guarda o nascimento mesmo sem nome — o cadastro é que fica pendente', function () {
    $user = usuarioAbertura();

    actingAs($user)
        ->postJson('/app/investigacao', ['documento' => CPF_ABERTURA, 'nascimento' => '1978-11-02'])
        ->assertOk();

    expect(perfilAbertura()->identidadeConhecida(CPF_ABERTURA)['birthdate'])->toBe('1978-11-02');
    expect(Cliente::where('user_id', $user->id)->where('documento', CPF_ABERTURA)->exists())->toBeFalse();
});

it('guarda o nascimento mesmo quando a abertura é RECUSADA por falta de finalidade', function () {
    // Finalidade governa o CADASTRO (LGPD art. 11), e com nome digitado a abertura inteira é
    // recusada sem ela. A data continua sendo do próprio alvo que a pessoa acabou de digitar:
    // guardá-la não cadastra ninguém, e é o que evita repetir a pergunta na tentativa seguinte.
    $user = usuarioAbertura();

    actingAs($user)
        ->postJson('/app/investigacao', [
            'documento' => CPF_ABERTURA, 'nome' => 'Fulano de Tal', 'nascimento' => '1978-11-02',
        ])
        ->assertStatus(422);

    expect(perfilAbertura()->identidadeConhecida(CPF_ABERTURA)['birthdate'])->toBe('1978-11-02');
});

it('guarda o nascimento quando o alvo JÁ é cliente da conta', function () {
    $user = usuarioAbertura();
    Cliente::create([
        'user_id' => $user->id, 'documento' => CPF_ABERTURA, 'tipo_pessoa' => 'PF',
        'nome' => 'Fulano de Tal', 'ativo' => true,
    ]);

    actingAs($user)
        ->postJson('/app/investigacao', ['documento' => CPF_ABERTURA, 'nascimento' => '1978-11-02'])
        ->assertOk();

    expect(perfilAbertura()->identidadeConhecida(CPF_ABERTURA)['birthdate'])->toBe('1978-11-02');
});

it('guarda o nascimento quando o alvo já é participante', function () {
    $user = usuarioAbertura();
    $cliente = Cliente::create([
        'user_id' => $user->id, 'documento' => '00000000000100', 'tipo_pessoa' => 'PJ',
        'razao_social' => 'EMP', 'is_empresa_propria' => true, 'ativo' => true,
    ]);
    Participante::create([
        'user_id' => $user->id, 'cliente_id' => $cliente->id,
        'documento' => CPF_ABERTURA, 'razao_social' => 'FULANO',
    ]);

    actingAs($user)
        ->postJson('/app/investigacao', ['documento' => CPF_ABERTURA, 'nascimento' => '1978-11-02'])
        ->assertOk();

    expect(perfilAbertura()->identidadeConhecida(CPF_ABERTURA)['birthdate'])->toBe('1978-11-02');
});

// ── Prévia ──────────────────────────────────────────────────────────────────

it('a prévia devolve o nascimento que a conta já conhece', function () {
    $user = usuarioAbertura();
    perfilAbertura()->lembrarIdentidade(CPF_ABERTURA, ['birthdate' => '1978-11-02']);

    actingAs($user)
        ->getJson('/app/investigacao/previa?documento='.CPF_ABERTURA)
        ->assertOk()
        ->assertJsonPath('nascimento', '1978-11-02');
});

it('a prévia devolve nascimento nulo quando ninguém sabe, e nunca para CNPJ', function () {
    $user = usuarioAbertura();

    actingAs($user)
        ->getJson('/app/investigacao/previa?documento='.CPF_ABERTURA)
        ->assertOk()
        ->assertJsonPath('nascimento', null);

    actingAs($user)
        ->getJson('/app/investigacao/previa?documento=19131243000197')
        ->assertOk()
        ->assertJsonPath('nascimento', null);
});

it('a tela preenche o campo e ainda pergunta a data de um CPF com nome conhecido', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));

    expect($javascript)
        // O bloco deixa de sumir só porque o nome é conhecido: nome e nascimento são perguntas
        // separadas, e um CPF pode ter nome no acervo e data nenhuma.
        ->toContain('var precisa = !!d && !d.mascarado && !d.investigacao_id && (faltaNome || faltaNascimento);')
        ->toContain('if (identNascimento) { identNascimento.value = d.nascimento || \'\'; }')
        // Finalidade só onde vai haver cadastro: com o nome vindo preenchido do acervo, o gate
        // antigo (nome digitado) abriria a declaração para um alvo que já é cliente.
        ->toContain('var vaiCadastrar = !(previaAtual && previaAtual.cadastro);');
});
