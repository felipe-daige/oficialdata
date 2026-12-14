<?php

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ProvedorCusto;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Relatorios\ExecutarFiadorLocacao;
use App\Services\Relatorios\ExecutarRelatorioInquilino;
use App\Services\Relatorios\RelatorioPedidoService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FiadorTeste;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * R4 com fiador, Task 2: a matrícula e as consultas do fiador andam DENTRO do pedido do inquilino
 * (docs/produtos/relatorios/r4-inquilino.md). Sem chamada paga: lotes, leitor e catálogo falsos.
 */

beforeEach(function () {
    Bus::fake([GerarRelatorioJob::class]);
    Storage::fake('local');
    FiadorTeste::catalogo();
    FiadorTeste::lotes();
});

if (! function_exists('fiadorEstado')) {
    function fiadorEstado(RelatorioPedido $pedido): ?string
    {
        return data_get($pedido->fresh()->composicao, 'fiador.estado');
    }

    /** Pedido com o fiador já iniciado e a matrícula num lote próprio. */
    function fiadorEmDocumento(User $dono, $loteMatricula, array $fiador = []): RelatorioPedido
    {
        $pessoa = App\Models\ConsultaLote::create(['user_id' => $dono->id, 'status' => App\Models\ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'fiador-p-'.uniqid()]);

        return FiadorTeste::pedidoR4($dono,
            ['fiador' => $fiador + ['estado' => ExecutarFiadorLocacao::ESTADO_DOCUMENTO, 'iniciado_em' => now()->toIso8601String(), 'fontes' => ['MS' => ['credito_score_pf']]]],
            [ExecutarFiadorLocacao::LOTES_MATRICULA => [$loteMatricula->id], ExecutarFiadorLocacao::LOTES_PESSOA => [$pessoa->id]],
            RelatorioPedido::ETAPA_PROCESSOS);
    }
}

it('iniciar abre a matrícula e a pessoa do fiador uma vez só', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = FiadorTeste::pedidoR4($dono);
    $fiador = app(ExecutarFiadorLocacao::class);

    $fiador->iniciar($pedido);
    $fiador->iniciar($pedido->fresh());
    $pedido->refresh();

    $matricula = App\Models\ConsultaLote::find($pedido->lotesDa(ExecutarFiadorLocacao::LOTES_MATRICULA)[0]);
    $pessoa = App\Models\ConsultaLote::find($pedido->lotesDa(ExecutarFiadorLocacao::LOTES_PESSOA)[0]);
    expect($pedido->lotesDa(ExecutarFiadorLocacao::LOTES_MATRICULA))->toHaveCount(1)
        ->and($pedido->lotesDa(ExecutarFiadorLocacao::LOTES_PESSOA))->toHaveCount(1)
        ->and($matricula->fontes_selecionadas)->toBe(['registradores_matricula'])
        ->and($pessoa->fontes_selecionadas)->toContain('credito_score_pf', 'renda_presumida', 'tjms_esaj_primeiro_grau')
        ->and(data_get($pedido->composicao, 'fiador.estado'))->toBe('documento')
        ->and(array_keys((array) data_get($pedido->composicao, 'fiador.fontes')))->toBe(['MS'])
        // Os lotes do fiador não entram nos do inquilino: o PDF dele lê só `todosLotes()`.
        ->and($pedido->todosLotes())->toBe([]);
});

it('pedido sem fiador não abre nada', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = FiadorTeste::pedidoR4($dono, comFiador: false);

    app(ExecutarFiadorLocacao::class)->iniciar($pedido);

    expect($pedido->fresh()->lotes)->toBeEmpty()
        ->and(app(ExecutarFiadorLocacao::class)->avancar($pedido->fresh()))->toBeTrue();
});

it('matrícula entregue: pede a leitura e libera a montagem quando a pessoa fecha', function () {
    FiadorTeste::leitor('concluida', ['proprietarios_atuais' => [['nome' => 'JOAO FIADOR DA SILVA', 'documento' => FiadorTeste::FIADOR, 'ato' => 'R.2']], 'onus_vigentes' => []]);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = fiadorEmDocumento($dono, FiadorTeste::loteMatricula($dono, pdf: true));

    expect(app(ExecutarFiadorLocacao::class)->avancar($pedido))->toBeTrue();
    $comp = $pedido->fresh()->composicao;

    expect(data_get($comp, 'fiador.estado'))->toBe('pronto')
        ->and(data_get($comp, 'fiador.leitura_id'))->not->toBeNull()
        ->and(data_get($comp, 'fiador.documento.path'))->toStartWith("comprovantes/{$dono->id}/")
        ->and((float) $dono->fresh()->credits)->toBe(0.0);
});

it('pessoa do fiador em aberto segura a montagem até o teto', function () {
    FiadorTeste::leitor('concluida', ['proprietarios_atuais' => [], 'onus_vigentes' => []]);
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = fiadorEmDocumento($dono, FiadorTeste::loteMatricula($dono, pdf: true));
    $pessoa = $pedido->lotesDa(ExecutarFiadorLocacao::LOTES_PESSOA);
    FiadorTeste::lotes(fn (array $ids) => $ids !== $pessoa);

    expect(app(ExecutarFiadorLocacao::class)->avancar($pedido))->toBeFalse()
        ->and(fiadorEstado($pedido))->toBe('pronto');

    $this->travel(61)->minutes();
    expect(app(ExecutarFiadorLocacao::class)->avancar($pedido->fresh()))->toBeTrue();
});

it('matrícula recusada sem ato devolve emolumento e leitura uma vez', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $lote = FiadorTeste::loteMatricula($dono, ['status_consulta' => 'INDISPONIVEL', 'mensagem' => 'Cartório recusou'], ['billable' => false, 'status' => 'fatal']);
    $pedido = fiadorEmDocumento($dono, $lote);
    $fiador = app(ExecutarFiadorLocacao::class);

    expect($fiador->avancar($pedido))->toBeTrue();
    expect($fiador->avancar($pedido->fresh()))->toBeTrue();

    expect(fiadorEstado($pedido))->toBe('sem_matricula')
        ->and((float) data_get($pedido->fresh()->composicao, 'estornos_ufs.fiador_matricula'))->toBe(37.85)
        ->and((float) $dono->fresh()->credits)->toBe(37.85);
});

it('matrícula paga ainda em emissão no teto fica em conferência sem devolver', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $lote = FiadorTeste::loteMatricula($dono, ['status_consulta' => 'EM_EMISSAO']);
    ProvedorCusto::create(['provedor' => 'ridigital', 'slug' => 'ri/vm/pedido/teste', 'fonte_chave' => 'registradores_matricula',
        'custo_reais' => 22.95, 'billable' => true, 'consulta_lote_id' => $lote->id, 'origem' => 'consulta', 'created_at' => now()]);
    $pedido = fiadorEmDocumento($dono, $lote);

    $this->travel(61)->minutes();
    expect(app(ExecutarFiadorLocacao::class)->avancar($pedido))->toBeTrue();

    expect(fiadorEstado($pedido))->toBe('conferencia')
        ->and(data_get($pedido->fresh()->composicao, 'estornos_ufs'))->toBeNull()
        ->and((float) $dono->fresh()->credits)->toBe(0.0);
});

it('EM_EMISSAO antes do teto espera', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = fiadorEmDocumento($dono, FiadorTeste::loteMatricula($dono, ['status_consulta' => 'EM_EMISSAO']));

    expect(app(ExecutarFiadorLocacao::class)->avancar($pedido))->toBeFalse()
        ->and(fiadorEstado($pedido))->toBe('documento');
});

it('leitura ilegível devolve 14,90 e segue', function () {
    FiadorTeste::leitor('ilegivel');
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = fiadorEmDocumento($dono, FiadorTeste::loteMatricula($dono, pdf: true));

    expect(app(ExecutarFiadorLocacao::class)->avancar($pedido))->toBeTrue();

    expect(fiadorEstado($pedido))->toBe('pronto')
        ->and((float) data_get($pedido->fresh()->composicao, 'estornos_ufs.fiador_leitura'))->toBe(14.9)
        ->and((float) $dono->fresh()->credits)->toBe(14.9);
});

it('montagem do R4 espera o fiador', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = fiadorEmDocumento($dono, FiadorTeste::loteMatricula($dono, ['status_consulta' => 'EM_EMISSAO']));
    $pedido->update(['composicao' => array_merge((array) $pedido->composicao, ['processos' => ['MS' => ['tjms_esaj_primeiro_grau']], 'paginacao' => []])]);

    app(ExecutarRelatorioInquilino::class)->executar($pedido->fresh());

    expect($pedido->fresh()->etapa)->toBe(RelatorioPedido::ETAPA_PROCESSOS);
    Bus::assertDispatched(GerarRelatorioJob::class);
});

it('pedido sem fiador vai direto para a montagem', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = FiadorTeste::pedidoR4($dono, ['processos' => ['MS' => ['tjms_esaj_primeiro_grau']], 'paginacao' => []], etapa: RelatorioPedido::ETAPA_PROCESSOS, comFiador: false);

    app(ExecutarRelatorioInquilino::class)->executar($pedido);

    expect($pedido->fresh()->etapa)->toBe(RelatorioPedido::ETAPA_MONTAGEM);
});

it('certidões do inquilino abrem também o fiador', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = FiadorTeste::pedidoR4($dono);

    app(ExecutarRelatorioInquilino::class)->executar($pedido);
    $pedido->refresh();

    expect($pedido->lotesDa(ExecutarFiadorLocacao::LOTES_MATRICULA))->toHaveCount(1)
        ->and($pedido->lotesDa(ExecutarFiadorLocacao::LOTES_PESSOA))->toHaveCount(1)
        ->and($pedido->lotesDa(RelatorioPedido::ETAPA_PRINCIPAL))->not->toBeEmpty();
});

it('falha interna com a matrícula do fiador paga devolve só a parte nossa', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $lote = FiadorTeste::loteMatricula($dono, ['status_consulta' => 'EM_EMISSAO']);
    ProvedorCusto::create(['provedor' => 'ridigital', 'slug' => 'ri/vm/pedido/teste', 'fonte_chave' => 'registradores_matricula',
        'custo_reais' => 22.95, 'billable' => true, 'consulta_lote_id' => $lote->id, 'origem' => 'consulta', 'created_at' => now()]);
    $pedido = fiadorEmDocumento($dono, $lote);

    app(RelatorioPedidoService::class)->estornarTotal($pedido, 'falha interna');

    expect((float) $dono->fresh()->credits)->toBe(68.0)
        ->and($pedido->fresh()->erro)->toContain('em conferência');
});

it('falha antes da matrícula do fiador devolve tudo', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = FiadorTeste::pedidoR4($dono);

    app(RelatorioPedidoService::class)->estornarTotal($pedido, 'identificação não concluída');

    expect((float) $dono->fresh()->credits)->toBe(90.95);
});

it('a pessoa do fiador leva a identificação que o preço já cobra', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = FiadorTeste::pedidoR4($dono);

    app(ExecutarFiadorLocacao::class)->iniciar($pedido);
    $pessoa = App\Models\ConsultaLote::find($pedido->fresh()->lotesDa(ExecutarFiadorLocacao::LOTES_PESSOA)[0]);

    expect($pessoa->fontes_selecionadas)->toContain('cadastro_quod');
});

it('matrícula excluída na abertura do lote é prova de não pagamento', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $lote = App\Models\ConsultaLote::create(['user_id' => $dono->id, 'status' => App\Models\ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'tab_id' => 'fiador-x-'.uniqid(), 'fontes_selecionadas' => []]);
    App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => App\Models\ConsultaResultado::STATUS_PENDENTE, 'consultado_em' => now(),
        'resultado_dados' => ['_fontes_excluidas' => ['registradores_matricula' => ['motivo' => 'fora_cobertura', 'detalhe' => 'x', 'campos' => []]]]]);
    $pedido = fiadorEmDocumento($dono, $lote);

    expect(app(ExecutarFiadorLocacao::class)->avancar($pedido))->toBeTrue();

    expect(fiadorEstado($pedido))->toBe('sem_matricula')
        ->and((float) data_get($pedido->fresh()->composicao, 'estornos_ufs.fiador_matricula'))->toBe(37.85);
});

it('matrícula carimbada fora do ar na execução é prova de não pagamento', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $lote = FiadorTeste::loteMatricula($dono, ['status_consulta' => 'INDISPONIVEL', 'mensagem' => 'fora do ar'],
        ['status' => 'nao_aplicavel', 'billable' => null, 'codigo' => null, 'custo' => 0]);
    $pedido = fiadorEmDocumento($dono, $lote);

    expect(app(ExecutarFiadorLocacao::class)->avancar($pedido))->toBeTrue();

    expect(fiadorEstado($pedido))->toBe('sem_matricula')
        ->and((float) $dono->fresh()->credits)->toBe(37.85);
});

it('a leitura devolvida segue o desconto do plano', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $lote = FiadorTeste::loteMatricula($dono, ['status_consulta' => 'INDISPONIVEL'], ['billable' => false, 'status' => 'fatal']);
    $pedido = fiadorEmDocumento($dono, $lote);
    $comp = (array) $pedido->composicao;
    $comp['preco'] = ['bruto' => 68.0, 'fiador_bruto' => 39.0, 'nosso' => 13.6, 'emolumentos' => FiadorTeste::EMOLUMENTO, 'total' => 36.55];
    $pedido->update(['composicao' => $comp, 'preco_cobrado' => 36.55]);

    app(ExecutarFiadorLocacao::class)->avancar($pedido->fresh());

    // 22,95 de cartório + 14,90 × (13,60 / 68,00) da leitura.
    expect((float) data_get($pedido->fresh()->composicao, 'estornos_ufs.fiador_matricula'))->toBe(25.93);
});
