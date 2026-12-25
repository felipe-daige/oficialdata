<?php

use App\Jobs\Relatorios\ConsultarProcessosOnusJob;
use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\FonteRegistry;
use App\Services\Relatorios\ComposicaoImovel;
use App\Services\Relatorios\ConferenciaVendedor;
use App\Services\Relatorios\ExecutarRelatorioImovel;
use App\Services\Relatorios\LeitorResultados;
use App\Services\Relatorios\PedidoRelatorioImovel;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/RelatorioImovelHelpers.php';

const RURAL_CAR = 'MS-5002704-0123456789ABCDEF0123456789ABCDEF';
const RURAL_CCIR = ['codigo' => '123.456.789.012-3', 'uf' => 'MS', 'municipio' => 'Campo Grande'];
const RURAL_IMOVEL = ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS'];

function prepararRelatorioRural(): void
{
    Http::fake();
    Http::preventStrayRequests();
    Storage::fake('local');
    Bus::fake([GerarRelatorioJob::class, ConsultarProcessosOnusJob::class]);
    r2Catalogo(['registradores_matricula', 'protestos', ...ComposicaoImovel::PROPRIETARIO_GARANTIA]);
    config(['relatorios.imovel.liberado_para' => 'admin']);
}

function registrarFonteRuralFalsa(string $chave): void
{
    $fonte = Mockery::mock(Fonte::class);
    $fonte->shouldReceive('chave')->andReturn($chave);
    $fonte->shouldReceive('fornece')->andReturn([$chave]);
    app()->instance(FonteRegistry::class, new FonteRegistry([...array_values(app(FonteRegistry::class)->todas()), $fonte]));
}

function abrirRelatorioRural(string $modo, bool $ccir, string $documento = R2_CPF): RelatorioPedido
{
    $owner = User::factory()->create(['is_admin' => true, 'credits' => 500]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    config(["relatorios.{$modo}.contas" => [$conta->id]]);
    $acervo = r2Acervo($owner);
    r2Leitor('concluida', [
        'versao_esquema' => LeituraMatricula::VERSAO_ATUAL, 'imovel' => ['matricula' => '555'],
        'proprietarios_atuais' => [['documento' => $documento, 'nome' => 'MARIA DA SILVA']],
        'cadeia' => [], 'onus_vigentes' => [], 'onus_cancelados' => [],
    ]);
    r2Lotes();

    $pedido = app(PedidoRelatorioImovel::class)->abrir($owner, $owner, [
        'modo' => $modo, 'car' => strtolower(RURAL_CAR), 'acervo_resultado_id' => $acervo->id,
        'proprietarios' => [['documento' => $documento, 'nome' => 'MARIA DA SILVA']],
    ] + ($ccir ? ['ccir' => RURAL_CCIR] : []));
    $executor = app(ExecutarRelatorioImovel::class);
    $executor->executar($pedido->refresh());
    $executor->executar($pedido->refresh());
    $lotes = $pedido->fresh()->lotesDa(RelatorioPedido::ETAPA_PROCESSOS);
    $pedido->update(['etapa' => RelatorioPedido::ETAPA_PRINCIPAL]);
    $executor->executar($pedido->refresh());

    expect($pedido->fresh()->etapa)->toBe(RelatorioPedido::ETAPA_PROCESSOS)
        ->and($pedido->fresh()->lotesDa(RelatorioPedido::ETAPA_PROCESSOS))->toBe($lotes)
        ->and(data_get($pedido->composicao, 'opcoes.car'))->toBe(RURAL_CAR)
        ->and(data_get($pedido->composicao, 'conferencia.vendedores.0.resultado'))->toBe(ConferenciaVendedor::CONFERE);

    if ($ccir) {
        expect($pedido->composicao['opcoes']['ccir'])->toMatchArray([
            'codigo_imovel' => '1234567890123', 'uf_sede' => 'MS', 'municipio_sede' => 'Campo Grande',
        ]);
    }

    $pedido->refresh();
    $pedido->update(['composicao' => $pedido->composicao + ['leitura_guardada' => '']]);

    return $pedido->refresh();
}

function gravarResultadoRural(int $lote, array $dados): void
{
    ConsultaResultado::create([
        'consulta_lote_id' => $lote,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => $dados,
        'consultado_em' => now(),
    ]);
}

function ruralSemApontamentos(string $modo): array
{
    return [
        'modo' => $modo, 'imovel' => RURAL_IMOVEL, 'car' => RURAL_CAR,
        'leitura_status' => LeituraMatricula::STATUS_CONCLUIDA, 'recusados' => 0,
        'conferencia' => ['vendedores' => [['documento' => R2_CPF, 'nome' => 'Maria da Silva', 'resultado' => ConferenciaVendedor::CONFERE]]],
        'mapa_bruto' => ['imovel' => ['car' => RURAL_CAR, 'situacao_car' => 'AT'], 'temas' => array_fill_keys([
            'embargos', 'terras_indigenas', 'ucs', 'cars', 'sigef',
        ], ['total' => 0])],
        'vendedores' => [[
            'nome' => 'Maria da Silva',
            'linhas' => [
                'tribunal' => ['grupo' => 'processos', 'situacao' => LeitorResultados::NEGATIVA, 'rotulo' => 'TJMS'],
                'protestos' => ['grupo' => 'protesto', 'situacao' => LeitorResultados::NEGATIVA, 'rotulo' => 'Protestos'],
                'sit_trabalho_escravo' => ['grupo' => 'sancao', 'situacao' => LeitorResultados::NEGATIVA, 'rotulo' => 'Trabalho escravo'],
            ],
            'ambiental' => ['status_consulta' => 'SUCESSO', 'resumo' => ['embargos' => 0]],
            'cpr' => ['status_consulta' => 'SUCESSO', 'cedulas' => []],
        ]],
        'vinculos_registrados' => true, 'cpr_registrada' => true,
        'papeis' => ['ccir' => ['informado' => true]],
        'ccir_resultado' => ['encontrado' => true, 'situacao_ccir' => 'Emitido', 'situacao_pagamento' => 'Quitado'],
    ];
}
