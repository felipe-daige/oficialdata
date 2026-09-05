<?php

use App\Jobs\EmitirFichaJucespJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O job da 2ª chamada. O que importa aqui é dinheiro: entregou a ficha, cobra; não entregou,
 * estorna integral. Não há entrega parcial nesta operação (1 chamada, 1 documento).
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('consultas.govbr.login_cpf', '08403652178');
    config()->set('consultas.govbr.login_senha', 'segredo');
    // A emissão passou a produzir a ficha COMPLETA em 2026-07-30 (a simples saiu da vitrine); a
    // simples segue liberada porque o resultado de ORIGEM pode ser um bloco antigo `jucesp_ficha`.
    config()->set('advocacia.fontes_publicas_liberadas', ['jucesp_completa', 'jucesp_ficha']);
    config()->set('consultas.comprovantes.arquivar', false);
});

function cenarioFichaJucesp(): array
{
    $user = User::factory()->create();
    app(SaldoService::class)->add($user, 10.0, 'manual_add', 'saldo');

    $origem = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 1.0,
        'fontes_selecionadas' => ['jucesp_ficha'],
    ]);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $origem->id,
        'participante_id' => null, 'cliente_id' => null, 'status' => 'sucesso',
        'resultado_dados' => [
            'jucesp_ficha' => [
                'status_consulta' => 'INDETERMINADO',
                'identificadores' => ['nire' => '35300158814', 'nome' => 'ACME LTDA'],
                'outras_empresas' => [['nire' => '35500030081', 'nome' => 'ACME FILIAL']],
                'total_encontradas' => 2,
            ],
            '_alvo_contexto' => ['documento' => '02558157000162', 'tipo_pessoa' => 'PJ'],
        ],
    ]);

    // Lote da emissão, como o serviço cria (o saldo já sai debitado).
    app(SaldoService::class)->deduct($user, 0.50, 'consulta_lote', 'Ficha JUCESP');
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null, 'status' => 'processando',
        'total_participantes' => 1, 'creditos_cobrados' => 0.50,
        'fontes_selecionadas' => ['jucesp_ficha'],
        'resultado_resumo' => [
            'modo' => 'emissao_ficha_jucesp', 'engine' => 'laravel',
            'resultado_origem_id' => $resultado->getKey(), 'fonte' => 'jucesp_ficha',
            'nire' => '35300158814',
        ],
    ]);

    return [$user, $resultado, $lote];
}

test('ficha emitida substitui o bloco e preserva os outros NIREs', function () {
    [$user, $resultado, $lote] = cenarioFichaJucesp();

    Http::fake(['*' => Http::response([
        'code' => 200,
        'code_message' => 'A requisição foi processada com sucesso.',
        'data' => [[
            'nome' => 'ACME LTDA',
            'nire' => '35300158814',
            'objeto_social' => 'HOLDING',
            'empresa' => ['tipo' => 'SOCIEDADE LIMITADA', 'cnpj' => '02.558.157/0001-62'],
            'capital' => ['moeda' => 'R$', 'normalizado_valor' => 1000.0],
            'endereco' => ['logradouro' => 'AV PAULISTA', 'uf' => 'SP'],
            'participantes' => [['campos_extraidos' => ['nome' => 'SOCIO UM', 'cpf' => '123.456.789-01', 'cutis' => 'BRANCA']]],
            'site_receipt' => 'https://x.test/ficha.pdf',
        ]],
        'site_receipts' => ['https://x.test/ficha.pdf'],
    ], 200)]);

    (new EmitirFichaJucespJob(
        loteId: (int) $lote->getKey(), resultadoId: (int) $resultado->getKey(),
        nire: '35300158814', userId: (int) $user->id, preco: 0.50,
    ))->handle(
        app(App\Services\Consultas\FonteRegistry::class),
        app(App\Services\Consultas\ProviderResolver::class),
        app(App\Services\Consultas\ThrottleProvider::class),
        app(SaldoService::class),
        app(App\Services\Consultas\ComprovanteArquivador::class),
        app(App\Services\Consultas\FichaJucespService::class),
    );

    // A ficha emitida entra no bloco da fonte REALMENTE consultada (`jucesp_completa`), não no da
    // busca antiga: cada bloco é rotulado pela sua fonte no detalhe, e escrever conteúdo de uma sob
    // a chave da outra mentiria o rótulo. O bloco de origem fica como está, e a oferta de emissão
    // some porque a completa passou a ter ficha.
    $bloco = (array) ($resultado->fresh()->resultado_dados['jucesp_completa'] ?? []);

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['dados']['tipo_societario'])->toBe('SOCIEDADE LIMITADA')
        ->and($bloco['participantes'][0]['nome'])->toBe('SOCIO UM')
        // Marca de procedência: distingue ficha emitida por NIRE de ficha que já veio pelo CNPJ.
        ->and($bloco['ficha_emitida_por_nire'])->toBe('35300158814')
        // Os outros NIREs sobrevivem — perdê-los obrigaria a refazer a busca (chamada paga).
        ->and($bloco['outras_empresas'][0]['nire'])->toBe('35500030081')
        ->and($bloco['total_encontradas'])->toBe(2)
        // Dado sensível continua descartado no caminho da emissão.
        ->and(json_encode($bloco))->not->toContain('cutis');

    // Entregou: não estorna.
    expect(app(SaldoService::class)->getBalance($user->fresh()))->toBe(9.5)
        ->and($lote->fresh()->status)->toBe('concluido')
        ->and($lote->fresh()->resultado_resumo['entregue'])->toBeTrue();
});

test('quando a JUCESP não entrega a ficha, o valor volta integral', function () {
    [$user, $resultado, $lote] = cenarioFichaJucesp();

    // `200` que devolve só a busca — o mesmo resultado que o usuário já tinha antes de pagar.
    Http::fake(['*' => Http::response([
        'code' => 200,
        'code_message' => 'A requisição foi processada com sucesso.',
        'data' => [['nire' => '35300158814', 'nome' => 'ACME LTDA', 'site_receipt' => 'https://x.test/busca.html']],
    ], 200)]);

    (new EmitirFichaJucespJob(
        loteId: (int) $lote->getKey(), resultadoId: (int) $resultado->getKey(),
        nire: '35300158814', userId: (int) $user->id, preco: 0.50,
    ))->handle(
        app(App\Services\Consultas\FonteRegistry::class),
        app(App\Services\Consultas\ProviderResolver::class),
        app(App\Services\Consultas\ThrottleProvider::class),
        app(SaldoService::class),
        app(App\Services\Consultas\ComprovanteArquivador::class),
        app(App\Services\Consultas\FichaJucespService::class),
    );

    expect(app(SaldoService::class)->getBalance($user->fresh()))->toBe(10.0)
        ->and($lote->fresh()->resultado_resumo['entregue'])->toBeFalse()
        ->and($lote->fresh()->status)->toBe('concluido')
        // O bloco original não é corrompido por uma emissão que não veio.
        ->and($resultado->fresh()->resultado_dados['jucesp_ficha']['status_consulta'])->toBe('INDETERMINADO');
});

test('erro da origem também estorna integral', function () {
    [$user, $resultado, $lote] = cenarioFichaJucesp();

    Http::fake(['*' => Http::response(['code' => 611, 'errors' => ['Os dados não podem ser exibidos.']], 200)]);

    (new EmitirFichaJucespJob(
        loteId: (int) $lote->getKey(), resultadoId: (int) $resultado->getKey(),
        nire: '35300158814', userId: (int) $user->id, preco: 0.50,
    ))->handle(
        app(App\Services\Consultas\FonteRegistry::class),
        app(App\Services\Consultas\ProviderResolver::class),
        app(App\Services\Consultas\ThrottleProvider::class),
        app(SaldoService::class),
        app(App\Services\Consultas\ComprovanteArquivador::class),
        app(App\Services\Consultas\FichaJucespService::class),
    );

    expect(app(SaldoService::class)->getBalance($user->fresh()))->toBe(10.0)
        ->and($lote->fresh()->resultado_resumo['entregue'])->toBeFalse();
});
