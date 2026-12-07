<?php

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\ProvedorCusto;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte;
use App\Services\Relatorios\ComposicaoImovel;
use App\Services\Relatorios\ExecutarRelatorioImovel;
use App\Services\Relatorios\PagamentoCartorioRelatorio;
use App\Services\Relatorios\PedidoRelatorioImovel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * Kit da escritura: modo `escritura` do relatório do imóvel (docs/superpowers/specs local
 * 2026-12-07-kit-escritura-design.md). Sem chamada paga: catálogo, fontes, leitor e lotes são falsos.
 */

require_once __DIR__.'/../../Support/RelatorioImovelHelpers.php';

const KIT_NUCLEO_SP = ['registradores_certidao', 'certidao_tjsp_civel', 'certidao_trf', 'cndt', 'protestos'];

if (! function_exists('kitFontes')) {
    /** Fontes do cartório falsas: inteiro teor cotado em `$inteiro`; ônus cotado em `$onus` (null = sem cotação). */
    function kitFontes(?float $inteiro = 76.98, ?float $onus = null, ?string $bloqueio = null): void
    {
        $certidao = Mockery::mock(RegistradoresCertidaoFonte::class);
        $certidao->shouldReceive('contextoPedido')->andReturn($inteiro === null ? [] : ['preco' => ['emolumento' => $inteiro]]);
        $certidao->shouldReceive('motivoVendaBloqueada')->andReturn($bloqueio);
        $tipo = Mockery::mock(App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoTipoFonte::class);
        $tipo->shouldReceive('contextoPedido')->andReturn($onus === null ? [] : ['preco' => ['emolumento' => $onus]]);
        $original = app(FonteRegistry::class);
        $reg = Mockery::mock(FonteRegistry::class);
        $reg->shouldReceive('get')->andReturnUsing(fn ($c) => match ($c) {
            'registradores_certidao' => $certidao,
            'registradores_certidao_onus' => $tipo,
            default => $original->get($c),
        });
        app()->instance(FonteRegistry::class, $reg);
    }

    /** Pedido do kit já pago, numa etapa; `$lotes` por etapa, `$comp` sobrepõe a composição. */
    function kitPedido(User $dono, string $etapa, array $lotes = [], array $comp = [], ?CarbonImmutable $inicio = null): RelatorioPedido
    {
        return RelatorioPedido::create(['user_id' => $dono->id, 'tipo' => 'imovel', 'documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'finalidade' => 'x',
            'status' => RelatorioPedido::STATUS_PROCESSANDO, 'etapa' => $etapa, 'etapa_iniciada_em' => $inicio ?? now(), 'preco_cobrado' => 175.98,
            'lotes' => $lotes,
            'composicao' => array_replace_recursive(['opcoes' => ['modo' => 'escritura', 'onus' => false,
                'imovel' => ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'São Paulo', 'uf' => 'SP'],
                'vendedores' => [['documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'nome' => 'MARIA DA SILVA', 'uf' => null]]]], $comp)]);
    }

    /** Lote do inteiro teor com o bloco `$bloco` (e `$meta`, se houver). */
    function kitLoteDocumento(User $dono, array $bloco, array $meta = [], string $status = ConsultaLote::STATUS_CONCLUIDO): ConsultaLote
    {
        $lote = ConsultaLote::create(['user_id' => $dono->id, 'status' => $status, 'total_participantes' => 1, 'creditos_cobrados' => 0,
            'tab_id' => 'kit-'.uniqid(), 'fontes_selecionadas' => ['registradores_certidao']]);
        ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => ConsultaResultado::STATUS_SUCESSO,
            'resultado_dados' => ['registradores_certidao' => $bloco] + ($meta === [] ? [] : ['_fontes_meta' => ['registradores_certidao' => $meta]]),
            'consultado_em' => now()]);

        return $lote;
    }

    function kitDados(array $sobrepor = []): array
    {
        return r2Dados(array_replace(['modo' => 'escritura', 'imovel' => ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'São Paulo', 'uf' => 'SP']], $sobrepor));
    }
}

beforeEach(function () {
    Storage::fake('local');
    config()->set('relatorios.imovel.liberado_para', 'admin');
    r2Catalogo(KIT_NUCLEO_SP);
});

// ── Task 1: composição e mapa ────────────────────────────────────────────────────────────────

it('mapa acende SP com o núcleo e deixa MS em breve sem a cível do TJ', function () {
    $mapa = app(ComposicaoImovel::class)->mapaEscritura();

    expect($mapa)->toHaveCount(27)
        ->and($mapa['SP']['acesa'])->toBeTrue()
        ->and($mapa['MS']['acesa'])->toBeFalse()
        ->and($mapa['MS']['nao_vem_agora'])->toContain('Certidão cível do Tribunal de Justiça')
        ->and($mapa['SP']['vem'])->toContain('Certidão de inteiro teor da matrícula', 'Consulta nacional de protestos')
        ->and($mapa['SP']['nao_vem_agora'])->toContain('Certidão de ônus', 'Vendedor empresa');
});

it('vendedor PF leva cível do TJ, Justiça Federal, CNDT e protestos na UF do imóvel', function () {
    expect(app(ComposicaoImovel::class)->vendedorEscritura('PF', 'SP'))
        ->toBe(['SP' => ['certidao_tjsp_civel', 'certidao_trf', 'cndt', 'protestos']])
        ->and(app(ComposicaoImovel::class)->pessoa('escritura', 'PF', 'SP'))
        ->toBe(['SP' => ['certidao_tjsp_civel', 'certidao_trf', 'cndt', 'protestos']]);
});

it('domicílio em estado aceso soma a cível de lá; apagado não abre nada', function () {
    r2Catalogo([...KIT_NUCLEO_SP, 'certidao_tjrj_civel']);

    expect(app(ComposicaoImovel::class)->vendedorEscritura('PF', 'SP', 'RJ')['RJ'])->toBe(['certidao_tjrj_civel'])
        ->and(app(ComposicaoImovel::class)->vendedorEscritura('PF', 'SP', 'MS'))->not->toHaveKey('MS');
});

it('ônus entra no imóvel só quando o catálogo o libera', function () {
    expect(app(ComposicaoImovel::class)->imovelEscritura())->toBe(['registradores_certidao']);

    r2Catalogo([...KIT_NUCLEO_SP, 'registradores_certidao_onus']);

    expect(app(ComposicaoImovel::class)->imovelEscritura())->toBe(['registradores_certidao', 'registradores_certidao_onus']);
});

it('PJ só acende com a CND Federal', function () {
    expect(app(ComposicaoImovel::class)->escrituraAcesa('SP', 'PJ'))->toBeFalse();

    r2Catalogo([...KIT_NUCLEO_SP, 'cnd_federal']);

    expect(app(ComposicaoImovel::class)->escrituraAcesa('SP', 'PJ'))->toBeTrue()
        ->and(app(ComposicaoImovel::class)->vendedorEscritura('PJ', 'SP')['SP'])->toContain('cnd_federal');
});

it('o kit não consulta donos anteriores no custo do pedido', function () {
    $todas = app(ComposicaoImovel::class)->todasDoPedido([['tipo_pessoa' => 'PF']], 'SP', false, 'escritura');

    expect($todas)->toBe(['certidao_tjsp_civel', 'certidao_trf', 'cndt', 'protestos']);
});

// ── Task 2: orçamento e pedido ───────────────────────────────────────────────────────────────

it('kit cobra 99 mais o inteiro teor cotado', function () {
    kitFontes(76.98);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);

    $orc = app(PedidoRelatorioImovel::class)->orcar($dono, kitDados());

    expect($orc['preco']['total'])->toBe(175.98)->and($orc['preco']['emolumento'])->toBe(76.98)
        ->and($orc['preco']['nosso'])->toBe(99.0)->and($orc['onus'])->toBeFalse();
});

it('segundo vendedor soma 29', function () {
    kitFontes(76.98);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);

    $orc = app(PedidoRelatorioImovel::class)->orcar($dono, kitDados(['vendedores' => [
        ['documento' => R2_CPF, 'nome' => 'MARIA DA SILVA'], ['documento' => R2_CPF2, 'nome' => 'JOAO DA SILVA'],
    ]]));

    expect($orc['preco']['total'])->toBe(204.98);
});

it('estado apagado recusa antes de cobrar', function () {
    Bus::fake([GerarRelatorioJob::class]);
    kitFontes(76.98);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);

    expect(fn () => app(PedidoRelatorioImovel::class)->abrir($dono, $dono, kitDados(['imovel' => ['matricula' => '1', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS']])))
        ->toThrow(RuntimeException::class, 'Ainda não emitimos o kit da escritura neste estado.');
    expect((float) $dono->fresh()->credits)->toBe(500.0);
});

it('vendedor empresa recusa enquanto a CND Federal estiver fora', function () {
    Bus::fake([GerarRelatorioJob::class]);
    kitFontes(76.98);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);

    expect(fn () => app(PedidoRelatorioImovel::class)->abrir($dono, $dono, kitDados(['vendedores' => [['documento' => R2_CNPJ, 'nome' => 'EMPRESA VENDEDORA LTDA']]])))
        ->toThrow(RuntimeException::class, 'Vendedor empresa ainda não entra no kit da escritura.');
    expect((float) $dono->fresh()->credits)->toBe(500.0);
});

it('ônus liberado sem cotação fica fora do pedido e do preço', function () {
    r2Catalogo([...KIT_NUCLEO_SP, 'registradores_certidao_onus']);
    kitFontes(76.98, null);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);

    $orc = app(PedidoRelatorioImovel::class)->orcar($dono, kitDados());

    expect($orc['onus'])->toBeFalse()->and($orc['preco']['total'])->toBe(175.98);
});

it('ônus cotado soma ao cartório', function () {
    r2Catalogo([...KIT_NUCLEO_SP, 'registradores_certidao_onus']);
    kitFontes(76.98, 40.00);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);

    $orc = app(PedidoRelatorioImovel::class)->orcar($dono, kitDados());

    expect($orc['onus'])->toBeTrue()->and($orc['preco']['emolumento'])->toBe(116.98)->and($orc['preco']['total'])->toBe(215.98);
});

it('venda bloqueada do inteiro teor não debita', function () {
    Bus::fake([GerarRelatorioJob::class]);
    kitFontes(76.98, null, 'Esta certidão já foi pedida nesta plataforma.');
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);

    expect(fn () => app(PedidoRelatorioImovel::class)->abrir($dono, $dono, kitDados()))
        ->toThrow(RuntimeException::class, 'já foi pedida');
    expect((float) $dono->fresh()->credits)->toBe(500.0);
});

it('kit aberto grava o modo, o ônus e a finalidade da escritura, e debita uma vez', function () {
    Bus::fake([GerarRelatorioJob::class]);
    kitFontes(76.98);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);

    $pedido = app(PedidoRelatorioImovel::class)->abrir($dono, $dono, kitDados());

    expect(data_get($pedido->composicao, 'opcoes.modo'))->toBe('escritura')
        ->and(data_get($pedido->composicao, 'opcoes.onus'))->toBeFalse()
        ->and($pedido->finalidade)->toBe('Documentos para a escritura de compra e venda de imóvel')
        ->and((float) $dono->fresh()->credits)->toBe(324.02);
});

// ── Task 3: execução e espera do inteiro teor ────────────────────────────────────────────────

it('kit abre inteiro teor, certidões do vendedor e IPTU no primeiro passo', function () {
    Bus::fake([GerarRelatorioJob::class]);
    r2Catalogo([...KIT_NUCLEO_SP, 'cnd_imovel_municipal']);
    r2Lotes();
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = kitPedido($dono, RelatorioPedido::ETAPA_IDENTIFICACAO, [], ['opcoes' => ['iptu' => ['prefeitura' => 'sp:sao-paulo', 'inscricao' => '00000000001']]]);

    app(ExecutarRelatorioImovel::class)->executar($pedido);
    $pedido->refresh();

    $identificacao = ConsultaLote::find($pedido->lotes['identificacao'][0]);
    expect($pedido->lotes['identificacao'])->toHaveCount(1)
        ->and($identificacao->fontes_selecionadas)->toBe(['registradores_certidao'])
        ->and($pedido->lotes['processos'])->toHaveCount(2)
        ->and(data_get($pedido->composicao, 'pessoas.0.fontes'))->toBe(['SP' => ['certidao_tjsp_civel', 'certidao_trf', 'cndt', 'protestos']])
        ->and(data_get($pedido->composicao, 'prefeitura_lotes.fontes'))->toBe(['cnd_imovel_municipal']);
});

it('inteiro teor em emissão espera sem conferência antes de 72 h e não reabre o lote', function () {
    Bus::fake([GerarRelatorioJob::class]);
    r2Lotes();
    $dono = User::factory()->create(['is_admin' => true]);
    $lote = kitLoteDocumento($dono, ['status_consulta' => 'EM_EMISSAO', 'numero_pedido' => 'P1']);
    $pedido = kitPedido($dono, RelatorioPedido::ETAPA_IDENTIFICACAO, ['identificacao' => [$lote->id]], [], CarbonImmutable::now()->subHours(5));

    app(ExecutarRelatorioImovel::class)->executar($pedido);
    $pedido->refresh();

    expect($pedido->status)->toBe(RelatorioPedido::STATUS_PROCESSANDO)
        ->and(data_get($pedido->composicao, 'documento_reconciliacao'))->toBeNull()
        ->and($pedido->lotes['identificacao'])->toBe([$lote->id]);
    Bus::assertDispatched(GerarRelatorioJob::class);
});

it('depois de 72 h pago vai para conferência', function () {
    Bus::fake([GerarRelatorioJob::class]);
    r2Lotes();
    $dono = User::factory()->create(['is_admin' => true]);
    $lote = kitLoteDocumento($dono, ['status_consulta' => 'EM_EMISSAO', 'numero_pedido' => 'P1']);
    ProvedorCusto::create(['provedor' => 'onr', 'slug' => 'x', 'fonte_chave' => 'registradores_certidao', 'custo_reais' => 76.98, 'billable' => true,
        'consulta_lote_id' => $lote->id, 'created_at' => now()]);
    $pedido = kitPedido($dono, RelatorioPedido::ETAPA_IDENTIFICACAO, ['identificacao' => [$lote->id]], [], CarbonImmutable::now()->subHours(73));

    app(ExecutarRelatorioImovel::class)->executar($pedido);
    $pedido->refresh();

    expect(data_get($pedido->composicao, 'documento_reconciliacao'))->toBeTrue()
        ->and($pedido->status)->not->toBe(RelatorioPedido::STATUS_FALHOU);
});

it('cartório recusou o inteiro teor sem pagar: falha e estorno total', function () {
    Bus::fake([GerarRelatorioJob::class]);
    r2Lotes();
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $lote = kitLoteDocumento($dono, ['status_consulta' => 'INDISPONIVEL', 'mensagem' => 'Cartório recusou'], ['billable' => false, 'status' => 'fatal'], ConsultaLote::STATUS_ERRO);
    $pedido = kitPedido($dono, RelatorioPedido::ETAPA_IDENTIFICACAO, ['identificacao' => [$lote->id]]);

    app(ExecutarRelatorioImovel::class)->executar($pedido);
    $pedido->refresh();

    expect($pedido->status)->toBe(RelatorioPedido::STATUS_FALHOU)
        ->and($pedido->erro)->toContain('inteiro teor')->and($pedido->erro)->toContain('Cartório recusou')
        ->and((float) $dono->fresh()->credits)->toBe(175.98);
});

it('leitura no kit não abre donos anteriores nem lotes novos', function () {
    Bus::fake([GerarRelatorioJob::class]);
    r2Leitor('concluida', ['imovel' => ['matricula' => '48213'], 'proprietarios_atuais' => [['nome' => 'MARIA DA SILVA', 'documento' => R2_CPF, 'ato' => 'R.3']],
        'cadeia' => [['data' => '01/06/2024', 'ato' => 'R.3', 'transmitentes' => [['nome' => 'JOAO DA SILVA', 'documento' => R2_CPF2]]]]]);
    r2Lotes();
    $dono = User::factory()->create(['is_admin' => true]);
    $path = "comprovantes/{$dono->id}/2026/12/Registradores Certidao 48213.pdf";
    Storage::disk('local')->put($path, '%PDF-1.4 inteiro teor '.uniqid());
    $pedido = kitPedido($dono, RelatorioPedido::ETAPA_PRINCIPAL, ['processos' => [901]], ['documento' => ['path' => $path, 'resultado_id' => 1]]);

    app(ExecutarRelatorioImovel::class)->executar($pedido);
    $pedido->refresh();

    expect($pedido->etapa)->toBe(RelatorioPedido::ETAPA_PROCESSOS)
        ->and($pedido->lotes['processos'])->toBe([901])
        ->and(data_get($pedido->composicao, 'conferencia'))->not->toBeNull();
});

it('pagamento do inteiro teor é reconhecido pelo ledger', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $lote = kitLoteDocumento($dono, ['status_consulta' => 'SUCESSO']);
    ProvedorCusto::create(['provedor' => 'onr', 'slug' => 'x', 'fonte_chave' => 'registradores_certidao', 'custo_reais' => 76.98, 'billable' => true,
        'consulta_lote_id' => $lote->id, 'created_at' => now()]);
    $pedido = kitPedido($dono, RelatorioPedido::ETAPA_IDENTIFICACAO, ['identificacao' => [$lote->id]]);

    expect(app(PagamentoCartorioRelatorio::class)->naoFoiPago($pedido))->toBeFalse();
});
