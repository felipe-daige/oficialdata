<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\ConcluirTelefoneDireto;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\TitularAutomatico;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);
beforeEach(fn () => Http::preventStrayRequests());

function telefoneDiretoResultado(array $bloco = [], array $loteExtra = []): ConsultaResultado
{
    $user = User::factory()->create();
    $propria = Cliente::forceCreate(['user_id' => $user->id, 'nome' => 'Solicitante', 'documento' => '39053344705', 'tipo_pessoa' => 'PF', 'is_empresa_propria' => true]);
    $lote = ConsultaLote::forceCreate(array_replace(['user_id' => $user->id, 'status' => 'concluido',
        'fontes_selecionadas' => ['titular_telefone'], 'resultado_resumo' => ['telefone_direto' => true],
        'total_participantes' => 1, 'creditos_cobrados' => 1, 'sensivel_finalidade' => 'Verificação de contrato do titular'], $loteExtra));

    return ConsultaResultado::forceCreate(['consulta_lote_id' => $lote->id, 'cliente_id' => $propria->id,
        'alvo_tipo' => 'cliente', 'alvo_documento' => $propria->documento, 'status' => 'sucesso', 'consultado_em' => now(),
        'resultado_dados' => ['_alvo_contexto' => ['documento' => $propria->documento, 'nome' => 'Solicitante', 'telefone' => '11987654321'],
            'titular_telefone' => array_replace(['titular_documento' => '52998224725', 'titular_nome' => 'Maria Titular', 'telefone' => '11987654321',
                'logradouro' => 'Rua das Flores', 'numero' => '15', 'complemento' => 'Casa', 'bairro' => 'Centro', 'municipio' => 'Campinas', 'uf' => 'SP', 'cep' => '13010000'], $bloco)]]);
}

it('telefone direto nao cria participante antes do fechamento', function () {
    $r = telefoneDiretoResultado();
    app(TitularAutomatico::class)->aposResultado($r->consulta_lote_id, 'cliente', $r->cliente_id,
        new ResultadoFonte('titular_telefone', ['titular_telefone' => $r->resultado_dados['titular_telefone']], 'sucesso'));
    expect(Participante::count())->toBe(0)->and(Cliente::count())->toBe(1);
});

it('cadastra titular por CPF com todos os dados retornados e associa o resultado sem nova chamada', function () {
    $r = telefoneDiretoResultado();
    $solicitanteId = $r->cliente_id;
    app(ConcluirTelefoneDireto::class)->execute($r->consulta_lote_id);
    $cliente = Cliente::where('documento', '52998224725')->sole();
    expect($cliente->nome)->toBe('Maria Titular')->and($cliente->endereco)->toBe('Rua das Flores')
        ->and($cliente->numero)->toBe('15')->and($cliente->complemento)->toBe('Casa')->and($cliente->bairro)->toBe('Centro')
        ->and($cliente->municipio)->toBe('Campinas')->and($cliente->uf)->toBe('SP')->and($cliente->cep)->toBe('13010000')
        ->and($cliente->telefone)->toBe('11987654321')
        ->and($cliente->origem_ref['lgpd']['finalidade'])->toBe('Verificação de contrato do titular');
    $r->refresh();
    expect($r->cliente_id)->toBe($cliente->id)->not->toBe($solicitanteId)
        ->and($r->alvo_documento)->toBe('52998224725')->and($r->resultado_dados['_alvo_contexto']['documento'])->toBe('52998224725')
        ->and($r->resultado_dados['_solicitacao_telefone']['nome'])->toBe('Solicitante')
        ->and(Participante::count())->toBe(0);
    app(ConcluirTelefoneDireto::class)->execute($r->consulta_lote_id);
    expect(Cliente::where('documento', '52998224725')->count())->toBe(1)->and(ConsultaResultado::count())->toBe(1)
        ->and(ConsultaLote::count())->toBe(1);
});

it('reusa cliente da conta, completa lacunas e preserva cadastro manual', function () {
    $r = telefoneDiretoResultado();
    $cliente = Cliente::forceCreate(['user_id' => $r->lote->user_id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725',
        'nome' => 'Nome mantido', 'endereco' => 'Endereço manual']);
    app(ConcluirTelefoneDireto::class)->execute($r->consulta_lote_id);
    expect($r->fresh()->cliente_id)->toBe($cliente->id)->and($cliente->fresh()->nome)->toBe('Nome mantido')
        ->and($cliente->fresh()->endereco)->toBe('Endereço manual')->and($cliente->fresh()->telefone)->toBe('11987654321')
        ->and(Cliente::count())->toBe(2);
});

it('CPF igual em outra conta nao cruza dono nem dados', function () {
    $r = telefoneDiretoResultado();
    $outro = Cliente::forceCreate(['user_id' => User::factory()->create()->id, 'nome' => 'Conta alheia', 'documento' => '52998224725']);
    app(ConcluirTelefoneDireto::class)->execute($r->consulta_lote_id);
    expect($r->fresh()->cliente_id)->not->toBe($outro->id)->and($r->fresh()->cliente->user_id)->toBe($r->lote->user_id)
        ->and($outro->fresh()->telefone)->toBeNull();
});

it('sem CPF valido ou nome preserva resultado e informa pendencia', function (array $bloco) {
    $r = telefoneDiretoResultado($bloco);
    app(ConcluirTelefoneDireto::class)->execute($r->consulta_lote_id);
    expect(Cliente::count())->toBe(1)->and($r->fresh()->resultado_dados['titular_telefone']['cadastro_titular'])->toContain('não devolveu');
    expect($r->fresh()->cliente_id)->toBeNull()->and($r->fresh()->alvo_documento)->toBeNull();
})->with([[['titular_documento' => '***982247**']], [['titular_documento' => '11111111111']], [['titular_nome' => '']]]);

it('respeita limite de clientes sem perder resultado pago', function () {
    $r = telefoneDiretoResultado();
    $entitlements = Mockery::mock(\App\Services\Entitlements\EntitlementService::class);
    $entitlements->shouldReceive('firstOrCreateClienteComCap')->once()->andReturnNull();
    app()->instance(\App\Services\Entitlements\EntitlementService::class, $entitlements);
    app(ConcluirTelefoneDireto::class)->execute($r->consulta_lote_id);
    expect(Cliente::count())->toBe(1)->and($r->fresh()->resultado_dados['titular_telefone']['cadastro_titular'])->toContain('limite de clientes');
});

it('API e consultas combinadas conservam contrato existente sem cadastro automatico como cliente', function (array $extra) {
    $r = telefoneDiretoResultado([], $extra);
    app(ConcluirTelefoneDireto::class)->execute($r->consulta_lote_id);
    expect(Cliente::count())->toBe(1)->and($r->fresh()->resultado_dados)->not->toHaveKey('_titular_cliente');
})->with([[['origem' => ConsultaLote::ORIGEM_API]], [['fontes_selecionadas' => ['titular_telefone', 'cndt']]]]);

it('fechamento preserva marcador, settle estorno e somente depois associa titular', function () {
    \Illuminate\Support\Facades\Bus::fake();
    \Illuminate\Support\Facades\Notification::fake();
    $r = telefoneDiretoResultado();
    $original = $r->cliente_id;
    \Illuminate\Support\Facades\Cache::put('consulta_estorno:'.$r->consulta_lote_id.':cliente:'.$original, 0.5);
    $webhook = Mockery::mock(\App\Services\Api\WebhookApiService::class);
    $webhook->shouldReceive('notificarConclusao')->once();
    app()->instance(\App\Services\Api\WebhookApiService::class, $webhook);
    $aviso = Mockery::mock(\App\Services\Consultas\AvisoConsultaConcluidaService::class);
    $aviso->shouldReceive('avisar')->once();
    app()->instance(\App\Services\Consultas\AvisoConsultaConcluidaService::class, $aviso);
    $antes = app(\App\Services\SaldoService::class)->getBalance($r->lote->user);
    app(\App\Services\Consultas\FecharLoteService::class)->fechar($r->consulta_lote_id, ['engine' => 'laravel']);
    expect($r->fresh()->cliente_id)->not->toBe($original)
        ->and($r->lote->fresh()->resultado_resumo['telefone_direto'])->toBeTrue()
        ->and((float) app(\App\Services\SaldoService::class)->getBalance($r->lote->user->fresh()))->toBe((float) $antes + 0.5);
});
