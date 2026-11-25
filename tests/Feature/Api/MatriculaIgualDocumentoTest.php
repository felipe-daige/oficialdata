<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\Cartorio\CaixaOnr;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * Matrícula igual ao CPF/CNPJ consultado: erro de preenchimento, recusado de graça e antes da rede.
 *
 * Caso real (lote #1151, 20/11/2026): o integrador mandou o CPF do consulente também em
 * `imovel_matricula`. O pedido foi aceito, debitado, levado até a tela de confirmação do ONR, que
 * mostrou outro imóvel (`imóvel divergente`), e só então estornado — com uma mensagem genérica que
 * não dizia o que corrigir. Número de matrícula nunca é o documento de quem consulta.
 */
function alvoMatriculaIgualDocumento(array $sobrepor = []): array
{
    return array_merge([
        'documento' => '02733891065',
        'tipo_pessoa' => 'PF',
        'imovel_matricula' => '02733891065',
        'imovel_cartorio' => '1',
        'imovel_municipio' => 'Palhoça',
        'imovel_uf' => 'SC',
    ], $sobrepor);
}

it('recusa a matrícula igual ao CPF/CNPJ, dizendo o que corrigir', function (string $classe) {
    $motivo = app($classe)->recusaDefinitiva(alvoMatriculaIgualDocumento());

    expect($motivo)->toBeString()
        ->toContain('imovel_matricula')
        ->toContain('CPF/CNPJ')
        ->toContain('nada foi cobrado');
})->with([RegistradoresMatriculaFonte::class, RegistradoresCertidaoFonte::class]);

it('compara só os dígitos, sem zeros à esquerda', function (string $classe, string $matricula) {
    expect(app($classe)->recusaDefinitiva(alvoMatriculaIgualDocumento(['imovel_matricula' => $matricula])))
        ->toBeString();
})->with([RegistradoresMatriculaFonte::class, RegistradoresCertidaoFonte::class])
    ->with(['027.338.910-65', '2733891065', ' 02733891065 ']);

it('não recusa matrícula de verdade, nem alvo sem documento', function (string $classe, array $alvo) {
    expect(app($classe)->recusaDefinitiva(alvoMatriculaIgualDocumento($alvo)))->toBeNull();
})->with([RegistradoresMatriculaFonte::class, RegistradoresCertidaoFonte::class])
    ->with([
        'matrícula comum' => [['imovel_matricula' => '43919']],
        'matrícula com pontuação' => [['imovel_matricula' => '70.459']],
        // Matrícula curta: a de 11 dígitos a visualização recusa por outro motivo (`MatriculaVm`).
        'sem documento' => [['documento' => null, 'imovel_matricula' => '2733891']],
        'matrícula vazia' => [['imovel_matricula' => '']],
    ]);

it('sem documento não há igualdade a acusar, qualquer que seja a matrícula', function () {
    expect(\App\Support\Consultas\MatriculaIgualDocumento::motivo(alvoMatriculaIgualDocumento(['documento' => null])))
        ->toBeNull();
});

it('a API devolve 602 sem cobrar, sem lote e sem sair para a rede', function () {
    Http::preventStrayRequests();
    Bus::fake();

    // A visualização pronta pelo caminho PRÓPRIO. Sem isto a matriz excluiria por INDISPONÍVEL e o
    // `602` passaria pelo motivo errado (fonte desligada), não pela matrícula igual ao documento.
    config([
        'rpa.ativo' => true,
        'rpa.token' => 'token-de-teste',
        'rpa.onr.base_url' => 'http://rpa-onr:3000',
        'consultas.registradores.direta.protocolo.matricula' => true,
        // O catálogo julga a fonte BASE (`registradores_matricula`): gate do provedor, credencial do
        // RI Digital e liberação pública. Valores falsos — a rede está proibida acima.
        'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 'token-falso',
        'consultas.registradores.login' => 'login-falso',
        'consultas.registradores.senha' => 'senha-falsa',
        'advocacia.fontes_publicas_liberadas' => ['registradores_matricula', 'registradores_matricula_direta'],
    ]);
    // Cotação é rede (portal do ONR). Com o duplo, o pedido sem a guarda seria ACEITO — e a guarda
    // tem de decidir antes de cotar, então a cotação nem pode ser chamada.
    $cotacao = $this->mock(CotacaoRiDigital::class);
    $cotacao->shouldReceive('municipios')->andReturn(['PALHOÇA']);
    $cotacao->shouldReceive('municipioParecido')->andReturnNull();
    $cotacao->shouldNotReceive('emolumento');
    $cotacao->shouldNotReceive('cotacao');
    $this->mock(CaixaOnr::class)->shouldReceive('motivoSemCaixa')->andReturnNull();

    $owner = User::factory()->create(['empresa' => 'Matrícula Igual Documento']);
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();
    Cliente::create([
        'user_id' => $owner->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'nome' => 'Integrador', 'razao_social' => 'Integrador', 'is_empresa_propria' => true, 'ativo' => true,
    ]);
    // Saldo de COMPRA: libera as fontes de emolumento (`ExigeDeposito`), e é o que torna "nenhuma
    // transação nova" uma asserção de dinheiro, não de conta vazia.
    app(SaldoService::class)->add($owner, 500.0, type: 'purchase', description: 'Teste');
    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'ERP', ['consultas:visualizacao-matricula'])['texto'];
    $antes = SaldoTransacao::count();

    $r = $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/consultas/visualizacao-matricula', [
            'cpf_cnpj' => '02733891065',
            'imovel_matricula' => '02733891065',
            'imovel_cartorio' => 1,
            'imovel_municipio' => 'Palhoça',
            'imovel_uf' => 'SC',
        ]);

    expect($r->json('code'))->toBe(602)
        ->and($r->json('header.billable'))->toBeFalse()
        ->and(implode("\n", (array) $r->json('errors')))->toContain('imovel_matricula')
        ->and(SaldoTransacao::count())->toBe($antes)
        ->and(ConsultaLote::count())->toBe(0);
});
