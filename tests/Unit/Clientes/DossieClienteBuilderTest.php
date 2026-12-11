<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoPlano;
use App\Models\User;
use App\Services\Clientes\DossieClienteBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->builder = app(DossieClienteBuilder::class);
    $this->user = User::factory()->create();
    $this->c = Cliente::create([
        'user_id' => $this->user->id, 'razao_social' => 'CLI DOSSIE', 'documento' => '33333333000133',
        'tipo_pessoa' => 'PJ', 'is_empresa_propria' => false, 'uf' => 'SP',
    ]);
});

function planoDossieCli(): MonitoramentoPlano
{
    return MonitoramentoPlano::ativos()->first() ?? MonitoramentoPlano::create([
        'nome' => 'Gratuito', 'codigo' => 'gratuito', 'ativo' => true,
        'creditos_por_consulta' => 0, 'consultas_incluidas' => [], 'etapas' => [],
    ]);
}

it('monta payload sem consulta: cliente, consulta.tem=false, score default, todos os eixos não consultados', function () {
    $d = $this->builder->montar($this->c);

    expect($d['cliente']->id)->toBe($this->c->id)
        ->and($d['consulta']['tem'])->toBeFalse()
        ->and($d)->not->toHaveKeys(['movimentacao', 'top_produtos', 'top_cfops'])
        ->and($d['score'])->toHaveKeys(['score_total', 'classificacao', 'scores', 'detalhamento'])
        ->and($d)->toHaveKey('gerado_em');
    expect($d['score']['detalhamento'])->toHaveCount(count(\App\Services\Risco\Eixo::TODOS))
        ->and(collect($d['score']['detalhamento'])->pluck('avaliado')->unique()->all())->toBe([false]);
});

it('cliente CPF sem consulta usa o Score de Risco comum, não avaliado', function () {
    $cpf = Cliente::create([
        'user_id' => $this->user->id,
        'razao_social' => 'CLIENTE PESSOA FISICA',
        'documento' => '12345678901',
        'tipo_pessoa' => 'PF',
        'is_empresa_propria' => false,
    ]);

    $d = $this->builder->montar($cpf);

    expect($d['score'])
        ->toMatchArray(['score_total' => null, 'classificacao' => 'nao_avaliado'])
        ->and($d['score'])->not->toHaveKey('tipo')
        ->and($d['score']['detalhamento'])->toHaveCount(count(\App\Services\Risco\Eixo::TODOS));
});

it('cliente CPF com consulta mostra os blocos de fontes no dossiê', function () {
    $cpf = Cliente::create([
        'user_id' => $this->user->id, 'razao_social' => 'CLIENTE PF', 'documento' => '12345678909',
        'tipo_pessoa' => 'PF', 'is_empresa_propria' => false,
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $this->user->id, 'plano_id' => planoDossieCli()->id,
        'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'tab_id' => 'tab-cpf-'.uniqid(), 'processado_em' => now(),
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'cliente_id' => $cpf->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['cnd_federal' => ['status' => 'NEGATIVA']],
        'consultado_em' => now(),
    ]);

    $d = $this->builder->montar($cpf);

    expect($d['consulta']['tem'])->toBeTrue()
        ->and($d['consulta']['blocos'])->not->toBeEmpty();
});

it('com consulta de sucesso inclui blocos e detalhamento avaliado', function () {
    $lote = ConsultaLote::create([
        'user_id' => $this->user->id, 'plano_id' => planoDossieCli()->id,
        'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'tab_id' => 'tab-cli-'.uniqid(), 'processado_em' => now(),
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'cliente_id' => $this->c->id, 'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['situacao_cadastral' => 'ATIVA', 'cnd_federal' => ['status' => 'Negativa']],
        'consultado_em' => now(),
    ]);

    $d = $this->builder->montar($this->c);

    expect($d['consulta']['tem'])->toBeTrue()
        ->and($d['consulta']['blocos'])->not->toBeEmpty();
    expect(array_keys($d['score']['detalhamento']))->toEqualCanonicalizing(\App\Services\Risco\Eixo::TODOS);
    expect($d['score']['detalhamento']['cadastral']['avaliado'])->toBeTrue();
});

