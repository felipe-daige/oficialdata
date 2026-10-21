<?php

use App\Jobs\VarrerLoteMonitoradoJob;
use App\Models\Cliente;
use App\Models\Processo;
use App\Models\ProcessoGaveta;
use App\Models\User;
use App\Services\Monitoramento\LoteColadoCnj;
use App\Services\Monitoramento\TribunalRouter;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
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
    expect(Processo::count())->toBe(0);
});
