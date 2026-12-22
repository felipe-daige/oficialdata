<?php

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Comercial\ResumoOperacao;
use App\Services\Whatsapp\EvolutionWhatsappService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * Resumo diário/semanal no WhatsApp do admin (2026-10-16): onde as consultas foram feitas, o dinheiro
 * real dos clientes, quem mais usou, falhas e só o que pede ação. Contas internas ficam fora do dinheiro.
 */
function loteResumo(int $userId, ?string $origem, string $criadoUtc, float $cobrado = 0.0, array $fontes = ['cndt']): int
{
    return ConsultaLote::forceCreate([
        'user_id' => $userId, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1,
        'creditos_cobrados' => $cobrado, 'tab_id' => (string) Str::uuid(), 'origem' => $origem,
        'fontes_selecionadas' => $fontes, 'created_at' => $criadoUtc, 'updated_at' => $criadoUtc,
    ])->id;
}

function movimentoResumo(int $userId, string $tipo, float $valor, string $criadoUtc, ?int $loteId = null, float $promo = 0.0): void
{
    DB::table('credit_transactions')->insert([
        'user_id' => $userId, 'amount' => $valor, 'balance_after' => 0, 'type' => $tipo, 'description' => $tipo,
        'source_type' => $loteId ? ConsultaLote::class : null, 'source_id' => $loteId,
        'valor_promocional' => $promo, 'created_at' => $criadoUtc, 'updated_at' => $criadoUtc,
    ]);
}

beforeEach(function () {
    $this->admin = User::factory()->create(['is_admin' => true, 'name' => 'Felipe']);
    $this->jose = User::factory()->create(['name' => 'José Vitor']);
    $this->dia = CarbonImmutable::parse('2026-10-15', 'America/Sao_Paulo');
});

it('separa as consultas por onde foram feitas e tira as internas do dinheiro', function () {
    // 23:30 de 15/10 em SP = 02:30 UTC de 16/10: é do dia 15.
    $falhou = loteResumo($this->jose->id, 'api', '2026-10-16 02:30:00', 25.52, ['registradores_matricula']);
    loteResumo($this->jose->id, 'consultas', '2026-10-15 13:00:00');
    loteResumo($this->admin->id, 'consultas', '2026-10-15 14:00:00', 9.45);
    loteResumo($this->jose->id, 'api', '2026-10-16 03:30:00'); // 00:30 de 16/10 em SP: fica fora
    movimentoResumo($this->jose->id, 'consulta_lote', -25.52, '2026-10-16 02:30:00', $falhou);
    movimentoResumo($this->jose->id, 'consulta_refund', 25.52, '2026-10-16 02:31:00', $falhou);
    movimentoResumo($this->jose->id, 'monitoramento_processo', -0.40, '2026-10-15 15:00:00');
    movimentoResumo($this->jose->id, 'purchase', 50.00, '2026-10-15 16:00:00');
    movimentoResumo($this->admin->id, 'consulta_lote', -9.45, '2026-10-15 14:00:00');
    DB::table('consulta_resultados')->insert(['consulta_lote_id' => $falhou, 'status' => 'sucesso', 'created_at' => now(), 'updated_at' => now(),
        'resultado_dados' => json_encode(['_fontes_erro' => ['registradores_matricula_direta' => ['status' => 'retry']]])]);
    DB::table('provedor_custos')->insert(['provedor' => 'ridigital', 'slug' => 'emolumento', 'fonte_chave' => 'registradores_matricula',
        'custo_reais' => 25.52, 'billable' => true, 'code' => 200, 'status' => 'sucesso', 'consulta_lote_id' => $falhou,
        'origem' => 'consulta', 'created_at' => '2026-10-16 02:31:00']);

    $texto = app(ResumoOperacao::class)->texto(ResumoOperacao::DIARIO, $this->dia);

    expect($texto)
        ->toContain('quinta, 15/10')
        ->toContain('*Consultas: 3* (2 de clientes · 1 interna)')
        ->toContain('API 1')
        ->toContain('Tela de consulta 2')
        ->toContain('Receita líquida R$ 0,40')
        ->toContain('Depósitos R$ 50,00 (1)')
        ->toContain('José Vitor')
        ->toContain('Visualização da matrícula')
        ->toContain('pagamos R$ 25,52 ao cartório e devolvemos ao cliente')
        ->not->toContain('Felipe');
});

/**
 * Conta interna é a regra do `/app/admin` (`AuditoriaReceitaService::usuariosInternos()`), não só
 * `is_admin`: a demonstração (`demo.video@<domínio próprio>`) não é admin e entrava como cliente.
 */
it('trata conta no domínio próprio como interna, fora do dinheiro e da lista de clientes', function () {
    $demo = User::factory()->create(['name' => 'Demo Vídeo', 'email' => 'demo.video@'.\App\Support\Marca::dominio()]);
    $lote = loteResumo($demo->id, 'consultas', '2026-10-15 14:00:00', 7.00);
    loteResumo($this->jose->id, 'consultas', '2026-10-15 13:00:00');
    movimentoResumo($demo->id, 'consulta_lote', -7.00, '2026-10-15 14:00:00', $lote);
    movimentoResumo($this->jose->id, 'monitoramento_processo', -0.40, '2026-10-15 15:00:00');
    DB::table('provedor_custos')->insert(['provedor' => 'infosimples', 'slug' => 'x', 'fonte_chave' => 'cndt',
        'custo_reais' => 1.20, 'billable' => true, 'code' => 200, 'status' => 'sucesso', 'consulta_lote_id' => $lote,
        'origem' => 'consulta', 'created_at' => '2026-10-15 14:00:00']);

    $dados = app(ResumoOperacao::class)->dados($this->dia, $this->dia->addDay());

    expect($dados['consultas_internas'])->toBe(1)
        ->and($dados['consultas_clientes'])->toBe(1)
        ->and($dados['receita'])->toBe(0.4)
        ->and($dados['custo_interno'])->toBe(1.2)
        ->and($dados['custo_clientes'])->toBe(0.0)
        ->and(collect($dados['clientes'])->pluck('nome')->all())->not->toContain('Demo Vídeo');
});

it('dia sem movimento não gera mensagem; a semanal sai sempre', function () {
    $resumo = app(ResumoOperacao::class);

    expect($resumo->texto(ResumoOperacao::DIARIO, $this->dia))->toBeNull()
        ->and($resumo->texto(ResumoOperacao::SEMANAL, $this->dia))->toContain('Semana de 12/10 a 18/10');
});

it('a semanal compara com a semana anterior', function () {
    $l1 = loteResumo($this->jose->id, 'api', '2026-10-14 12:00:00', 10.0);
    movimentoResumo($this->jose->id, 'consulta_lote', -10.0, '2026-10-14 12:00:00', $l1);
    $l0 = loteResumo($this->jose->id, 'api', '2026-10-07 12:00:00', 4.0);
    movimentoResumo($this->jose->id, 'consulta_lote', -4.0, '2026-10-07 12:00:00', $l0);

    expect(app(ResumoOperacao::class)->texto(ResumoOperacao::SEMANAL, $this->dia))
        ->toContain('Receita líquida R$ 10,00 (semana anterior R$ 4,00)');
});

it('o comando envia para o WhatsApp do admin só com --enviar', function () {
    config(['resumo.whatsapp' => '5567999990000']);
    loteResumo($this->jose->id, 'api', '2026-10-15 12:00:00');
    $whatsapp = $this->mock(EvolutionWhatsappService::class);
    $whatsapp->shouldReceive('enviarTexto')->once()->withArgs(fn ($numero, $texto) => $numero === '5567999990000' && str_contains($texto, 'API 1'))->andReturn([]);

    $this->artisan('resumo:operacao', ['tipo' => 'diario', '--data' => '2026-10-15'])->assertSuccessful();
    $this->artisan('resumo:operacao', ['tipo' => 'diario', '--data' => '2026-10-15', '--enviar' => true])->assertSuccessful();
});

/** e-CIB (22/12/2026): a sonda diária do atendente do CIB diz no batimento quando a Receita volta a entregar o PDF. */
it('avisa em Atenção quando a sonda do CIB achou o PDF oficial, e só nesse caso', function () {
    Storage::fake('local');
    loteResumo($this->jose->id, 'consultas', '2026-10-15 13:00:00');
    movimentoResumo($this->jose->id, 'purchase', 50.00, '2026-10-15 16:00:00');
    $resumo = fn () => app(ResumoOperacao::class)->texto(ResumoOperacao::DIARIO, $this->dia);

    expect($resumo())->not->toContain('e-CIB');

    Storage::disk('local')->put('rpa/cib/status.json', json_encode(['ts' => '2026-10-16T11:00:00Z',
        'ecib' => ['ts' => '2026-10-16T11:00:00Z', 'ok' => false, 'status' => 500, 'mensagem' => 'Ocorreu um erro inesperado!']]));
    expect($resumo())->not->toContain('e-CIB');

    Storage::disk('local')->put('rpa/cib/status.json', json_encode(['ts' => '2026-10-16T11:00:00Z',
        'ecib' => ['ts' => '2026-10-16T11:00:00Z', 'ok' => true, 'status' => 200, 'bytes' => 51234]]));
    expect($resumo())->toContain("*Atenção*\n• A Receita voltou a entregar o PDF oficial do CIB (e-CIB) em 16/10")
        ->not->toContain('—');

    // Dia parado: o aviso ainda sai (antes o diário sem movimento nem era montado).
    $parado = app(ResumoOperacao::class)->texto(ResumoOperacao::DIARIO, CarbonImmutable::parse('2026-10-20', 'America/Sao_Paulo'));
    expect($parado)->toContain('Sem consultas nem movimento de saldo no dia.')
        ->toContain("*Atenção*\n• A Receita voltou a entregar o PDF oficial do CIB (e-CIB)");

    Storage::disk('local')->delete('rpa/cib/status.json');
    expect(app(ResumoOperacao::class)->texto(ResumoOperacao::DIARIO, CarbonImmutable::parse('2026-10-20', 'America/Sao_Paulo')))->toBeNull();
});
