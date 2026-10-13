<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Support\PapelParticipante;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * A saída do titular que a busca REVERSA descobre: o dono do telefone e o dono da placa.
 *
 * Até aqui só a busca por nome oferecia "Guardar". O telefone e a placa nomeiam UMA pessoa — em
 * geral quem não é o alvo (o terceiro da petição, o adquirente do carro) — e esse documento morria
 * no card. O que estes testes vigiam, além do botão, é o que vai junto para a ficha: o endereço da
 * linha é o motivo de guardar a pessoa (citar, penhorar, oficiar), e ele só pode vir do resultado
 * gravado, nunca do corpo do POST.
 */
const TITULAR_CPF = '52998224725';
const ALVO_CNPJ_TITULAR = '11222333000181';

function titularAlvo(User $user): Cliente
{
    return Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => ALVO_CNPJ_TITULAR,
        'razao_social' => 'EMPRESA INVESTIGADA',
    ]);
}

function titularResultado(User $user, Cliente $alvo, array $dados): ConsultaResultado
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => ConsultaLote::STATUS_PROCESSANDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 1.00,
        'sensivel_finalidade' => 'Localizar devedor em cumprimento de sentença',
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $alvo->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(),
        'resultado_dados' => $dados,
    ]);
}

function titularTelefoneDados(): array
{
    return [
        'titular_telefone' => [
            'status' => 'Positiva',
            'telefone' => '67999999999',
            'titular_nome' => 'MARIA DE SOUZA',
            'titular_documento' => TITULAR_CPF,
            'logradouro' => 'R EXEMPLO',
            'numero' => '906',
            'complemento' => null,
            'bairro' => 'CENTRO',
            'municipio' => 'CAMPO GRANDE',
            'uf' => 'MS',
            'cep' => '79000000',
            'endereco' => 'R EXEMPLO, 906, CENTRO, CAMPO GRANDE/MS, 79000000',
        ],
    ];
}

function titularGuardar(User $user, ConsultaResultado $resultado, array $corpo)
{
    return actingAs($user)->postJson("/app/consulta/resultado/{$resultado->id}/guardar-documento", $corpo);
}

it('guarda o titular do telefone com o endereço da linha e a proveniência', function () {
    $user = User::factory()->create();
    $alvo = titularAlvo($user);
    $resultado = titularResultado($user, $alvo, titularTelefoneDados());

    titularGuardar($user, $resultado, [
        'documento' => TITULAR_CPF,
        'nome' => 'MARIA DE SOUZA',
        'associacao' => 'cliente',
        'cliente_id' => $alvo->id,
        // 🔴 Endereço no corpo é ignorado: quem manda é o resultado gravado.
        'endereco' => 'RUA INVENTADA PELO NAVEGADOR',
    ])->assertOk()->assertJson(['success' => true, 'status' => 'criado', 'tipo' => 'participante']);

    $criado = Participante::where('user_id', $user->id)->where('documento', TITULAR_CPF)->firstOrFail();

    expect($criado->papel)->toBe(PapelParticipante::INVESTIGADO)
        ->and($criado->cliente_id)->toBe($alvo->id)
        ->and($criado->endereco)->toBe('R EXEMPLO')
        ->and($criado->numero)->toBe('906')
        ->and($criado->complemento)->toBeNull()
        ->and($criado->bairro)->toBe('CENTRO')
        ->and($criado->municipio)->toBe('CAMPO GRANDE')
        ->and($criado->uf)->toBe('MS')
        ->and($criado->cep)->toBe('79000000')
        ->and($criado->telefone)->toBe('67999999999')
        ->and($criado->origem_ref['descoberta']['fonte'] ?? null)->toBe('titular_telefone')
        ->and($criado->origem_ref['descoberta']['resultado_id'] ?? null)->toBe($resultado->id)
        ->and($criado->origem_ref['descoberta']['indicio'] ?? null)->toBe('67999999999')
        ->and($criado->origem_ref['lgpd']['finalidade'] ?? null)->toBe('Localizar devedor em cumprimento de sentença');
});

it('guarda o titular do telefone como Cliente novo com o mesmo endereço', function () {
    $user = User::factory()->create();
    $alvo = titularAlvo($user);
    $resultado = titularResultado($user, $alvo, titularTelefoneDados());

    titularGuardar($user, $resultado, [
        'documento' => TITULAR_CPF,
        'nome' => 'MARIA DE SOUZA',
        'associacao' => 'novo_cliente',
    ])->assertOk()->assertJson(['success' => true, 'status' => 'criado', 'tipo' => 'cliente']);

    $criado = Cliente::where('user_id', $user->id)->where('documento', TITULAR_CPF)->firstOrFail();

    expect($criado->municipio)->toBe('CAMPO GRANDE')
        ->and($criado->uf)->toBe('MS')
        ->and($criado->cep)->toBe('79000000');
});

it('guarda o proprietário e o possuidor da placa', function () {
    $user = User::factory()->create();
    $alvo = titularAlvo($user);
    $resultado = titularResultado($user, $alvo, [
        'confirmacao_veicular' => [
            'status' => 'Positiva',
            'placa' => 'OOU3291',
            'proprietario_nome' => 'BANCO FINANCIADOR SA',
            'proprietario_documento' => '11444777000161',
            'possuidor_nome' => 'MARIA DE SOUZA',
            'possuidor_documento' => TITULAR_CPF,
        ],
    ]);

    titularGuardar($user, $resultado, [
        'documento' => TITULAR_CPF,
        'nome' => 'MARIA DE SOUZA',
        'associacao' => 'cliente',
        'cliente_id' => $alvo->id,
    ])->assertOk()->assertJson(['status' => 'criado', 'tipo' => 'participante']);

    titularGuardar($user, $resultado, [
        'documento' => '11444777000161',
        'nome' => 'BANCO FINANCIADOR SA',
        'associacao' => 'cliente',
        'cliente_id' => $alvo->id,
    ])->assertOk()->assertJson(['status' => 'criado', 'tipo' => 'participante']);

    $possuidor = Participante::where('user_id', $user->id)->where('documento', TITULAR_CPF)->firstOrFail();

    expect($possuidor->origem_ref['descoberta']['fonte'] ?? null)->toBe('confirmacao_veicular')
        ->and($possuidor->origem_ref['descoberta']['indicio'] ?? null)->toBe('OOU3291')
        // A placa não traz endereço de ninguém — nada é inventado.
        ->and($possuidor->endereco)->toBeNull();
});

it('oferece guardar o titular do telefone e os donos da placa, nunca o próprio alvo', function () {
    $user = User::factory()->create();
    $alvo = titularAlvo($user);
    $resultado = titularResultado($user, $alvo, titularTelefoneDados() + [
        'confirmacao_veicular' => [
            'status' => 'Positiva',
            'placa' => 'OOU3291',
            'proprietario_nome' => 'EMPRESA INVESTIGADA',
            'proprietario_documento' => ALVO_CNPJ_TITULAR,
            'possuidor_nome' => 'MARIA DE SOUZA',
            'possuidor_documento' => TITULAR_CPF,
        ],
    ]);

    $blocos = collect(app(ResultadoDetalhePresenter::class)->blocos($resultado));

    $telefone = $blocos->firstWhere('chave', 'titular_telefone')['acoes_cadastro'];
    $placa = $blocos->firstWhere('chave', 'confirmacao_veicular')['acoes_cadastro'];

    expect($telefone['itens'])->toHaveCount(1)
        ->and($telefone['itens'][0]['documento'])->toBe(TITULAR_CPF)
        ->and($telefone['itens'][0]['documento_rotulo'])->toBe('CPF 529.982.247-25')
        // O alvo é o proprietário: só o possuidor vira botão.
        ->and($placa['itens'])->toHaveCount(1)
        ->and($placa['itens'][0]['documento'])->toBe(TITULAR_CPF);
});

it('não oferece guardar titular que já está no cadastro', function () {
    $user = User::factory()->create();
    $alvo = titularAlvo($user);
    Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $alvo->id,
        'documento' => TITULAR_CPF,
        'tipo_documento' => 'PF',
        'razao_social' => 'MARIA DE SOUZA',
    ]);
    $resultado = titularResultado($user, $alvo, titularTelefoneDados());

    $bloco = collect(app(ResultadoDetalhePresenter::class)->blocos($resultado))
        ->firstWhere('chave', 'titular_telefone');

    expect($bloco['acoes_cadastro'])->toBeNull();
});
