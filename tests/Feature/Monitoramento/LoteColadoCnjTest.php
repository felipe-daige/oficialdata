<?php

use App\Jobs\VarrerLoteMonitoradoJob;
use App\Models\Cliente;
use App\Models\Processo;
use App\Models\ProcessoColagem;
use App\Models\ProcessoGaveta;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Monitoramento\AcompanhamentoColagem;
use App\Services\Monitoramento\CobrancaMonitoramento;
use App\Services\Monitoramento\LoteColadoCnj;
use App\Services\Monitoramento\ProgressoVarredura;
use App\Services\Monitoramento\TribunalRouter;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_primeiro_grau', 'tjsp_segundo_grau']);

    Bus::fake([VarrerLoteMonitoradoJob::class]);

    $this->user = User::factory()->create();
    app(SaldoService::class)->add($this->user, 100, 'manual_add');
    $this->servico = app(LoteColadoCnj::class);
});

/** Número CNJ com DV correto. Segmento 8.26 = TJSP (coberto); 3.00 = STJ (não atendido). */
function loteColadoCnj(int $seq, string $jtr = '8.26', string $ano = '2024', string $origem = '0019'): string
{
    $j = substr($jtr, 0, 1);
    $tr = substr($jtr, 2, 2);
    $base = str_pad((string) $seq, 7, '0', STR_PAD_LEFT);
    $dv = str_pad((string) (98 - (int) bcmod($base.$ano.$j.$tr.$origem.'00', '97')), 2, '0', STR_PAD_LEFT);

    return "{$base}-{$dv}.{$ano}.{$j}.{$tr}.{$origem}";
}

/** Garante preço não nulo: sem franquia nem desconto de plano a primeira verificação custa algo. */
function loteColadoTexto(int ...$seqs): string
{
    return implode("\n", array_map(fn ($s) => loteColadoCnj($s), $seqs));
}

test('conferir separa os grupos e não escreve nada', function () {
    $monitorado = loteColadoCnj(30);
    Processo::create([
        'user_id' => $this->user->id, 'numero_cnj' => Processo::normalizarNumero($monitorado),
        'monitorado' => true,
    ]);

    $naoAtendido = loteColadoCnj(5, '3.00', '2024', '0000');
    expect(app(TribunalRouter::class)->motivoNaoCobre(Processo::normalizarNumero($naoAtendido)))->not->toBeNull();

    $saldoAntes = app(SaldoService::class)->getBalance($this->user->fresh());
    $texto = implode("\n", [loteColadoCnj(10), loteColadoCnj(20), $monitorado, $naoAtendido, '0000000-00.2024.8.26.0019']);

    $r = $this->servico->conferir($this->user, $texto);

    expect($r['ok'])->toBeTrue()
        ->and($r['contagem'])->toBe(['buscar' => 2, 'no_acervo' => 1, 'nao_atendido' => 1, 'invalido' => 1])
        ->and(Processo::count())->toBe(1)
        ->and(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldoAntes);
});

test('confirmar debita o total, cria sem cliente, enche a gaveta e despacha pré-pago', function () {
    $monitorado = loteColadoCnj(30);
    Processo::create([
        'user_id' => $this->user->id, 'numero_cnj' => Processo::normalizarNumero($monitorado),
        'monitorado' => true,
    ]);
    $texto = implode("\n", [loteColadoCnj(10), loteColadoCnj(20), $monitorado]);

    $conf = $this->servico->conferir($this->user, $texto);
    $saldoAntes = app(SaldoService::class)->getBalance($this->user);

    $r = $this->servico->confirmar($this->user, $this->user, $texto, 'Lote A', null, null, null, $conf['custo_agora']);
    $saldoDepois = app(SaldoService::class)->getBalance($this->user->fresh());

    expect($r['ok'])->toBeTrue()
        ->and($conf['custo_agora'])->toBeGreaterThan(0.0)
        ->and(round($saldoAntes - $saldoDepois, 2))->toBe(round($conf['custo_agora'], 2))
        ->and($r['cobrado'])->toBe(round($conf['custo_agora'], 2))
        ->and(Processo::whereNull('cliente_id')->whereNull('participante_id')->count())->toBe(3)
        ->and(Processo::where('monitorado', true)->count())->toBe(3)
        ->and(ProcessoGaveta::first()->processos()->count())->toBe(3)
        ->and(DB::table('processo_gaveta_itens')->whereNull('created_at')->count())->toBe(0);

    Bus::assertDispatched(VarrerLoteMonitoradoJob::class, fn ($j) => $j->prepago);
});

test('saldo que não cobre o total não cria nada', function () {
    $pobre = User::factory()->create();
    $texto = loteColadoTexto(10, 20);
    $conf = $this->servico->conferir($pobre, $texto);

    $r = $this->servico->confirmar($pobre, $pobre, $texto, 'X', null, null, null, $conf['custo_agora']);

    expect($r['codigo'])->toBe('sem_saldo')->and($conf['saldo_suficiente'])->toBeFalse()
        ->and(Processo::count())->toBe(0)->and(ProcessoGaveta::count())->toBe(0);
});

test('preço diferente do conferido devolve preco_mudou e não cria nada', function () {
    $texto = loteColadoTexto(10);
    $conf = $this->servico->conferir($this->user, $texto);

    $r = $this->servico->confirmar($this->user, $this->user, $texto, 'X', null, null, null, $conf['custo_agora'] + 0.01);

    expect($r['codigo'])->toBe('preco_mudou')->and(Processo::count())->toBe(0)->and(ProcessoGaveta::count())->toBe(0);
});

test('101 números distintos devolve limite e não cria nada', function () {
    $texto = loteColadoTexto(...range(1, 101));

    $r = $this->servico->confirmar($this->user, $this->user, $texto, 'X', null, null, null, 0.0);

    expect($r['codigo'])->toBe('limite')->and($r['erro'])->toContain('Esta lista tem 101')
        ->and(Processo::count())->toBe(0);
});

test('texto sem número devolve vazio', function () {
    expect($this->servico->conferir($this->user, 'nada aqui')['codigo'])->toBe('vazio');
});

test('confirmar duas vezes o mesmo texto cobra uma vez só', function () {
    $texto = loteColadoTexto(10, 20);
    $conf = $this->servico->conferir($this->user, $texto);
    $this->servico->confirmar($this->user, $this->user, $texto, 'X', null, null, null, $conf['custo_agora']);
    $saldo = app(SaldoService::class)->getBalance($this->user->fresh());

    $conf2 = $this->servico->conferir($this->user, $texto);
    $r = $this->servico->confirmar($this->user, $this->user, $texto, 'X', null, null, null, $conf2['custo_agora']);

    expect($conf2['custo_agora'])->toBe(0.0)->and($r['cobrado'])->toBe(0.0)
        ->and(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldo);
});

test('número excluído pelo usuário volta ao acervo e entra na gaveta', function () {
    $cnj = loteColadoCnj(10);
    Processo::create([
        'user_id' => $this->user->id, 'numero_cnj' => Processo::normalizarNumero($cnj),
        'monitorado' => false, 'arquivado_em' => now(), 'excluido_em' => now(),
    ]);
    $conf = $this->servico->conferir($this->user, $cnj);

    $r = $this->servico->confirmar($this->user, $this->user, $cnj, 'X', null, null, null, $conf['custo_agora']);

    $p = Processo::where('numero_cnj', Processo::normalizarNumero($cnj))->first();
    expect($conf['itens'][0]['grupo'])->toBe('religar')->and($r['ok'])->toBeTrue()
        ->and($p->excluido_em)->toBeNull()->and($p->arquivado_em)->toBeNull()->and($p->monitorado)->toBeTrue()
        ->and(ProcessoGaveta::first()->processos()->pluck('processos.id')->all())->toBe([$p->id]);
});

test('mesmo nome de gaveta acrescenta à existente', function () {
    foreach ([[10], [20, 21]] as $seqs) {
        $texto = loteColadoTexto(...$seqs);
        $conf = $this->servico->conferir($this->user, $texto);
        $this->servico->confirmar($this->user, $this->user, $texto, '  Mesmo ', null, null, null, $conf['custo_agora']);
    }

    expect(ProcessoGaveta::count())->toBe(1)->and(ProcessoGaveta::first()->processos()->count())->toBe(3);
});

test('cliente de outra conta recusa o lote inteiro', function () {
    $outro = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $outro->id, 'tipo_pessoa' => 'PJ', 'documento' => '00000000000191', 'razao_social' => 'Outro',
    ]);
    $texto = loteColadoTexto(10);
    $conf = $this->servico->conferir($this->user, $texto);

    $r = $this->servico->confirmar($this->user, $this->user, $texto, 'X', $cliente->id, null, null, $conf['custo_agora']);

    expect($r['codigo'])->toBe('outra_conta')->and(Processo::count())->toBe(0)->and(ProcessoGaveta::count())->toBe(0);
});

test('nome de gaveta vazio ou longo demais devolve gaveta e não cria nada', function () {
    $texto = loteColadoTexto(10);
    $conf = $this->servico->conferir($this->user, $texto);

    foreach (['   ', str_repeat('a', 121)] as $nome) {
        $r = $this->servico->confirmar($this->user, $this->user, $texto, $nome, null, null, null, $conf['custo_agora']);
        expect($r['codigo'])->toBe('gaveta');
    }
    expect(Processo::count())->toBe(0)->and(ProcessoGaveta::count())->toBe(0);
});

/** Franquia de $inclusos processos e $n já monitorados (mais antigos que qualquer ligado agora). */
function loteColadoFranquia(object $teste, int $inclusos, int $n): void
{
    $m = Mockery::mock(app(EntitlementService::class))->makePartial();
    $m->shouldReceive('processosMonitoradosInclusos')->andReturn($inclusos);
    $m->shouldReceive('mensalidadeProcesso')->andReturn(null);
    app()->instance(EntitlementService::class, $m);
    $teste->servico = app(LoteColadoCnj::class);

    for ($i = 1; $i <= $n; $i++) {
        Processo::create([
            'user_id' => $teste->user->id, 'numero_cnj' => loteColadoSoDigitos(900 + $i),
            'monitorado' => true, 'monitorado_desde' => now()->subDays(10), 'frequencia_dias' => 1,
        ]);
    }
}

function loteColadoSoDigitos(int $seq): string
{
    return Processo::normalizarNumero(loteColadoCnj($seq));
}

test('religar com histórico ocupa a última vaga da franquia e o total mostrado é o debitado', function () {
    loteColadoFranquia($this, 3, 2);

    $a = Processo::create([
        'user_id' => $this->user->id, 'numero_cnj' => loteColadoSoDigitos(10), 'monitorado' => false,
        'ultima_verificacao_em' => now()->subDay(), 'frequencia_dias' => 1,
    ]);
    ProcessoMovimentacao::create([
        'processo_id' => $a->id, 'data' => now()->subDays(2), 'texto' => 'Juntada', 'hash' => sha1('a'),
        'tier' => 'RELEVANTE', 'detectada_em' => now()->subDay(),
    ]);
    // A vem DEPOIS de B no texto de propósito: a ordem de ligar põe o religar primeiro.
    $texto = loteColadoCnj(20)."\n".loteColadoCnj(10);

    $conf = $this->servico->conferir($this->user, $texto);
    $precoB = collect($conf['itens'])->firstWhere('grupo', 'buscar')['preco'];
    $saldoAntes = app(SaldoService::class)->getBalance($this->user->fresh());

    $r = $this->servico->confirmar($this->user, $this->user, $texto, 'X', null, null, null, $conf['custo_agora']);
    $debitado = round($saldoAntes - app(SaldoService::class)->getBalance($this->user->fresh()), 2);

    expect($precoB)->toBeGreaterThan(0.0)
        ->and($conf['custo_agora'])->toBe($precoB)
        ->and($r['ok'])->toBeTrue()
        ->and($debitado)->toBe($conf['custo_agora'])
        ->and($r['cobrado'])->toBe($conf['custo_agora']);
});

test('processo com histórico não é cobrado, é agendado, e só os cobrados têm marca e progresso', function () {
    $this->travelTo(now()->startOfSecond());
    loteColadoFranquia($this, 1, 1);

    $a = Processo::create([
        'user_id' => $this->user->id, 'numero_cnj' => loteColadoSoDigitos(10), 'monitorado' => false,
        'ultima_verificacao_em' => now()->subDay(), 'frequencia_dias' => 1,
    ]);
    ProcessoMovimentacao::create([
        'processo_id' => $a->id, 'data' => now()->subDays(2), 'texto' => 'Juntada', 'hash' => sha1('a'),
        'tier' => 'RELEVANTE', 'detectada_em' => now()->subDay(),
    ]);
    $texto = loteColadoCnj(10)."\n".loteColadoCnj(20);
    $conf = $this->servico->conferir($this->user, $texto);
    $precoA = collect($conf['itens'])->firstWhere('grupo', 'religar')['preco'];

    $r = $this->servico->confirmar($this->user, $this->user, $texto, 'X', null, null, null, $conf['custo_agora']);

    $a->refresh();
    $b = Processo::where('numero_cnj', loteColadoSoDigitos(20))->first();

    expect(ProgressoVarredura::ler($this->user->id, $a->id))->toBeNull()
        ->and(ProgressoVarredura::ler($this->user->id, $b->id))->not->toBeNull();

    // O pré-pago mora no banco: um `cache:clear` não pode fazer a leitura ser cobrada de novo.
    Cache::flush();

    expect($precoA)->toBe(0.0)
        ->and($a->proxima_varredura_em->equalTo($a->momentoDaVarredura(now()->addDays(1))))->toBeTrue()
        ->and($a->prepago_valor)->toBeNull()
        ->and((float) $b->fresh()->prepago_valor)->toBe($r['cobrado'])->and($r['cobrado'])->toBeGreaterThan(0.0)
        ->and($b->fresh()->prepago_mensalidade)->toBeFalse();
    Bus::assertDispatched(VarrerLoteMonitoradoJob::class, fn ($j) => $j->prepago && $j->processoIds === [$b->id]);
});

test('processo com pré-pago ainda não lido reaproveita o que já foi pago', function () {
    // Pago numa confirmação anterior, desligado antes da leitura e colado de novo antes do job.
    $p = Processo::create([
        'user_id' => $this->user->id, 'numero_cnj' => loteColadoSoDigitos(10), 'monitorado' => false,
        'frequencia_dias' => 1,
    ]);
    VarrerLoteMonitoradoJob::marcarPrepago($p, 1.25, false);
    $texto = loteColadoCnj(10);
    $conf = $this->servico->conferir($this->user, $texto);
    $saldoAntes = app(SaldoService::class)->getBalance($this->user->fresh());

    $r = $this->servico->confirmar($this->user, $this->user, $texto, 'X', null, null, null, $conf['custo_agora']);

    expect($r['ok'])->toBeTrue()->and($r['cobrado'])->toBe(0.0)
        ->and(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldoAntes)
        ->and((float) $p->fresh()->prepago_valor)->toBe(1.25);
    Bus::assertDispatched(VarrerLoteMonitoradoJob::class, fn ($j) => $j->prepago && $j->processoIds === [$p->id]);
});

test('guarda pós-ativação: soma real acima do mostrado desfaz a chamada e não cobra', function () {
    loteColadoFranquia($this, 2, 0);
    $texto = loteColadoTexto(10, 20);
    $conf = $this->servico->conferir($this->user, $texto);
    expect($conf['custo_agora'])->toBe(0.0);   // os dois cabem na franquia
    $saldoAntes = app(SaldoService::class)->getBalance($this->user->fresh());

    // Outra requisição liga um processo mais antigo no meio desta: ocupa uma vaga.
    $injetado = false;
    Processo::created(function (Processo $p) use (&$injetado) {
        if ($injetado) {
            return;
        }
        $injetado = true;
        Processo::create([
            'user_id' => $p->user_id, 'numero_cnj' => loteColadoSoDigitos(900),
            'monitorado' => true, 'monitorado_desde' => now()->subDays(5), 'frequencia_dias' => 1,
        ]);
    });

    $r = $this->servico->confirmar($this->user, $this->user, $texto, 'X', null, null, null, 0.0);

    expect($r['codigo'])->toBe('preco_mudou')
        ->and(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldoAntes)
        ->and(Processo::whereIn('numero_cnj', [loteColadoSoDigitos(10), loteColadoSoDigitos(20)])->where('monitorado', true)->count())->toBe(0)
        ->and(ProcessoGaveta::first()->processos()->count())->toBe(0);
    Bus::assertNotDispatched(VarrerLoteMonitoradoJob::class);
});

test('texto só com inválidos mostra os itens e confirmar devolve vazio sem criar gaveta', function () {
    $texto = "0000000-00.2024.8.26.0019\n1111111-11.2024.8.26.0019";

    $conf = $this->servico->conferir($this->user, $texto);
    $r = $this->servico->confirmar($this->user, $this->user, $texto, 'X', null, null, null, 0.0);

    expect($conf['ok'])->toBeTrue()->and($conf['contagem']['invalido'])->toBe(2)
        ->and($r['codigo'])->toBe('vazio')->and(ProcessoGaveta::count())->toBe(0);
});

test('conferir diz se falta saldo da conta ou cota do membro', function () {
    $texto = loteColadoTexto(10, 20);

    $pobre = User::factory()->create();
    $semSaldo = $this->servico->conferir($pobre, $texto);

    // Caixa cheio, mas o teto do membro que está agindo acabou: recarregar não resolve.
    $cota = Mockery::mock(\App\Services\Accounts\CotaMembroService::class);
    $cota->shouldReceive('bloqueia')->andReturn(true);
    $cota->shouldReceive('membroAtual')->andReturn(null);
    app()->instance(\App\Services\Accounts\CotaMembroService::class, $cota);
    $semCota = $this->servico->conferir($this->user, $texto);

    expect($semSaldo['saldo_suficiente'])->toBeFalse()
        ->and($semSaldo['saldo_motivo'])->toBe('saldo')
        ->and($semSaldo['saldo_mensagem'])->toBe('O saldo da conta não cobre este total.')
        ->and($semCota['saldo_suficiente'])->toBeFalse()
        ->and($semCota['saldo_motivo'])->toBe('cota')
        ->and($semCota['saldo_mensagem'])->toContain('limite de gasto');
});

// Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-conferencia.md (detalhe 2)
test('saldo da conta curto diz quanto falta, o saldo e a recarga mínima; cota e saldo cheio não', function () {
    $texto = loteColadoTexto(10, 20);

    $pobre = User::factory()->create();
    app(SaldoService::class)->add($pobre, 0.10, 'manual_add');
    $curto = $this->servico->conferir($pobre, $texto);

    expect($curto['saldo_motivo'])->toBe('saldo')
        ->and($curto['custo_agora'])->toBeGreaterThan(0.10)
        ->and($curto['saldo_atual'])->toBe(0.10)
        ->and($curto['saldo_falta'])->toBe(round($curto['custo_agora'] - 0.10, 2))
        ->and($curto['recarga_minima'])->toBe(app(\App\Services\PricingCatalogService::class)->getMinimumDeposit());

    $cheio = $this->servico->conferir($this->user, $texto);
    expect($cheio['saldo_suficiente'])->toBeTrue()
        ->and($cheio)->not->toHaveKey('saldo_falta');

    $cota = Mockery::mock(\App\Services\Accounts\CotaMembroService::class);
    $cota->shouldReceive('bloqueia')->andReturn(true);
    $cota->shouldReceive('membroAtual')->andReturn(null);
    app()->instance(\App\Services\Accounts\CotaMembroService::class, $cota);
    $semCota = $this->servico->conferir($this->user, $texto);
    expect($semCota['saldo_motivo'])->toBe('cota')
        ->and($semCota)->not->toHaveKey('saldo_falta');
});

// ── Registro da colagem (acompanhamento em tela própria, 2026-10-24) ──────────────────────────────
// Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-acompanhamento.md

test('confirmar grava a colagem com a situação de cada número', function () {
    $monitorado = loteColadoCnj(30);
    $jaMon = Processo::create(['user_id' => $this->user->id, 'numero_cnj' => Processo::normalizarNumero($monitorado), 'monitorado' => true]);
    $naoAtendido = loteColadoCnj(5, '3.00', '2024', '0000');
    $texto = implode("\n", [loteColadoCnj(10), $monitorado, $naoAtendido, '0000000-00.2024.8.26.0019']);
    $conf = $this->servico->conferir($this->user, $texto);

    $r = $this->servico->confirmar($this->user, $this->user, $texto, 'Lista X', null, null, null, $conf['custo_agora']);

    $c = ProcessoColagem::findOrFail($r['colagem_id']);
    $por = collect($c->itens)->keyBy('numero');
    $buscar = Processo::normalizarNumero(loteColadoCnj(10));
    expect($c->user_id)->toBe($this->user->id)
        ->and($c->gaveta_id)->toBe($r['gaveta_id'])->and($c->gaveta_nome)->toBe('Lista X')
        ->and((float) $c->cobrado)->toBe($r['cobrado'])->and($c->confirmada_em)->not->toBeNull()
        ->and($por[$buscar]['situacao'])->toBe(ProcessoColagem::BUSCANDO)
        ->and($por[$buscar]['processo_id'])->toBe($r['processo_ids'][0])
        ->and($por[$buscar]['tribunal'])->toBe('TJSP')
        ->and($por[Processo::normalizarNumero($monitorado)]['situacao'])->toBe(ProcessoColagem::JA_MONITORADO)
        ->and($por[Processo::normalizarNumero($monitorado)]['processo_id'])->toBe($jaMon->id)
        ->and($por[Processo::normalizarNumero($naoAtendido)]['situacao'])->toBe(ProcessoColagem::FORA)
        ->and(collect($c->itens)->where('grupo', 'invalido')->first()['situacao'])->toBe(ProcessoColagem::FORA);
});

test('religado que já tem histórico entra como religado, sem leitura nova', function () {
    $cnj = loteColadoCnj(40);
    Processo::create(['user_id' => $this->user->id, 'numero_cnj' => Processo::normalizarNumero($cnj),
        'monitorado' => false, 'ultima_verificacao_em' => now()->subDay()]);
    $conf = $this->servico->conferir($this->user, $cnj);

    $r = $this->servico->confirmar($this->user, $this->user, $cnj, 'X', null, null, null, $conf['custo_agora']);

    expect(ProcessoColagem::find($r['colagem_id'])->itens[0]['situacao'])->toBe(ProcessoColagem::RELIGADO);
});

test('sem saldo no meio da cobrança o número fica pausado_saldo', function () {
    $this->mock(CobrancaMonitoramento::class, fn ($m) => $m->shouldReceive('cobrarProcesso')->andReturn(CobrancaMonitoramento::SEM_SALDO));
    $servico = app(LoteColadoCnj::class);
    $cnj = loteColadoCnj(41);
    $conf = $servico->conferir($this->user, $cnj);

    $r = $servico->confirmar($this->user, $this->user, $cnj, 'X', null, null, null, $conf['custo_agora']);

    expect($r['pausados_saldo'])->toBe(1)
        ->and(ProcessoColagem::find($r['colagem_id'])->itens[0]['situacao'])->toBe(ProcessoColagem::PAUSADO_SALDO);
});

test('recusa por preço não grava colagem', function () {
    $r = $this->servico->confirmar($this->user, $this->user, loteColadoCnj(42), 'X', null, null, null, 0.01);

    expect($r['ok'])->toBeFalse()->and($r['colagem_id'])->toBeNull()->and(ProcessoColagem::count())->toBe(0);
});

test('falha ao gravar a colagem não derruba a confirmação', function () {
    \Illuminate\Support\Facades\Schema::drop('processo_colagens');
    $cnj = loteColadoCnj(43);
    $conf = $this->servico->conferir($this->user, $cnj);

    $r = $this->servico->confirmar($this->user, $this->user, $cnj, 'X', null, null, null, $conf['custo_agora']);

    expect($r['ok'])->toBeTrue()->and($r['processo_ids'])->toHaveCount(1)->and($r['colagem_id'])->toBeNull();
});

test('confirmada_em é o início da confirmação, não o fim (leitura rápida não fica antes do carimbo)', function () {
    $this->freezeTime();
    $inicio = now()->toDateTimeString();
    $this->mock(CobrancaMonitoramento::class, fn ($m) => $m->shouldReceive('cobrarProcesso')->andReturnUsing(function () {
        \Illuminate\Support\Carbon::setTestNow(now()->addMinutes(5));

        return CobrancaMonitoramento::SEM_SALDO;
    }));
    $servico = app(LoteColadoCnj::class);
    $cnj = loteColadoCnj(44);
    $conf = $servico->conferir($this->user, $cnj);

    $r = $servico->confirmar($this->user, $this->user, $cnj, 'X', null, null, null, $conf['custo_agora']);

    expect(ProcessoColagem::find($r['colagem_id'])->confirmada_em->toDateTimeString())->toBe($inicio);
});

// ── Pendências (24/10/2026) ──────────────────────────────────────────────────────────────────────

test('ponta a ponta: o retrato da colagem conta a lista confirmada e conclui com a leitura do tribunal', function () {
    $monitorado = loteColadoCnj(50);
    Processo::create(['user_id' => $this->user->id, 'numero_cnj' => Processo::normalizarNumero($monitorado), 'monitorado' => true]);
    $naoAtendido = loteColadoCnj(5, '3.00', '2024', '0000');
    $texto = implode("\n", [loteColadoCnj(51), $monitorado, $naoAtendido]);
    $conf = $this->servico->conferir($this->user, $texto);

    $r = $this->servico->confirmar($this->user, $this->user, $texto, 'Ponta', null, null, null, $conf['custo_agora']);
    $colagem = ProcessoColagem::findOrFail($r['colagem_id']);
    $s = app(AcompanhamentoColagem::class)->snapshot($colagem);

    expect($s['estado'])->toBe('andamento')
        ->and($s['contagem'])->toMatchArray(['acompanhados' => 1, 'na_fila' => 1, 'ja_no_acervo' => 1, 'fora' => 1, 'prontos' => 0])
        ->and($s['gaveta']['id'])->toBe($r['gaveta_id'])
        ->and(end($s['eventos'])['texto'])->toBe('Lista confirmada: 2 processos, R$ '.number_format($r['cobrado'], 2, ',', '.'));

    $pid = $r['processo_ids'][0];
    DB::table('monitoramento_execucoes')->insert(['user_id' => $this->user->id, 'tipo' => 'processo', 'alvo_id' => $pid,
        'alvo_rotulo' => Processo::find($pid)->numero_formatado, 'desfecho' => 'sem_novidade', 'novidades' => 0,
        'valor_estornado' => 0, 'created_at' => now()->addMinute()]);
    $s = app(AcompanhamentoColagem::class)->snapshot($colagem->fresh());

    expect($s['estado'])->toBe('concluida')
        ->and($s['contagem']['prontos'])->toBe(1)
        ->and($s['eventos'][0]['texto'])->toBe('Busca concluída: 1 pronto, 1 não entrou');
});

// O drawer diz "volta a ser monitorado" sem prometer busca quando o processo já tem histórico: só
// quem é lido na confirmação leva `le_agora`. Spec: colar-varios-cnj-conferencia.md (etiquetas).
test('conferir marca le_agora: novo e religado sem histórico sim; religado com histórico e monitorado não', function () {
    Processo::create([
        'user_id' => $this->user->id, 'numero_cnj' => loteColadoSoDigitos(10), 'monitorado' => false,
        'ultima_verificacao_em' => now()->subDay(), 'frequencia_dias' => 1,
    ]);
    Processo::create(['user_id' => $this->user->id, 'numero_cnj' => loteColadoSoDigitos(30), 'monitorado' => false]);
    Processo::create(['user_id' => $this->user->id, 'numero_cnj' => loteColadoSoDigitos(40), 'monitorado' => true]);

    $conf = $this->servico->conferir($this->user, loteColadoTexto(10, 20, 30, 40));
    $porNumero = collect($conf['itens'])->keyBy('numero');

    expect($porNumero[loteColadoSoDigitos(10)]['grupo'])->toBe('religar')
        ->and($porNumero[loteColadoSoDigitos(10)]['le_agora'])->toBeFalse()
        ->and($porNumero[loteColadoSoDigitos(20)]['le_agora'])->toBeTrue()
        ->and($porNumero[loteColadoSoDigitos(30)]['grupo'])->toBe('religar')
        ->and($porNumero[loteColadoSoDigitos(30)]['le_agora'])->toBeTrue()
        ->and($porNumero[loteColadoSoDigitos(40)]['le_agora'])->toBeFalse();
});
