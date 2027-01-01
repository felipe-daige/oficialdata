<?php

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\ProvedorCusto;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTjpaCivelFonte;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte;
use App\Services\Consultas\Fontes\Advocacia\TjscCivelEprocFonte;
use App\Services\Relatorios\CoberturaRelatorio;
use App\Services\Relatorios\ComposicaoImovel;
use App\Services\Relatorios\ExecutarRelatorioImovel;
use App\Services\Relatorios\MontarRelatorioEscritura;
use App\Services\Relatorios\PagamentoCartorioRelatorio;
use App\Services\Relatorios\PedidoRelatorioImovel;
use App\Services\Rpa\SessaoEprocGovbr;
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

    /**
     * Kit pronto para montar: inteiro teor arquivado e um lote do vendedor com `$vendedor` (chave => bloco|null;
     * null = a fonte não respondeu). `$opcoesVendedor` sobrepõe o vendedor das opções (ex.: `uf` do domicílio).
     */
    function kitParaMontar(User $dono, array $vendedor, array $opcoesVendedor = []): RelatorioPedido
    {
        $pdf = fn (string $nome) => tap("comprovantes/{$dono->id}/2026/12/{$nome}-".uniqid().'.pdf', fn ($p) => Storage::disk('local')->put($p, '%PDF-1.4 '.$nome));
        $inteiro = $pdf('inteiro-teor');
        $docLote = kitLoteDocumento($dono, ['status_consulta' => 'SUCESSO', 'comprovante_arquivo' => $inteiro]);
        $dados = ['_fontes_meta' => []];
        foreach ($vendedor as $chave => $bloco) {
            if ($bloco === null) {
                $dados['_fontes_meta'][$chave] = ['status' => 'fatal', 'billable' => false];
                $dados['_fontes_erros'][$chave] = ['mensagem' => 'Fora do ar'];

                continue;
            }
            $dados[$chave] = $bloco + ($chave === 'protestos' ? [] : ['comprovante_arquivo' => $pdf($chave)]);
            $dados['_fontes_meta'][$chave] = ['status' => 'nao_encontrado'];
        }
        $loteV = ConsultaLote::create(['user_id' => $dono->id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1, 'creditos_cobrados' => 0,
            'tab_id' => 'kit-v-'.uniqid(), 'fontes_selecionadas' => array_keys($vendedor)]);
        ConsultaResultado::create(['consulta_lote_id' => $loteV->id, 'status' => ConsultaResultado::STATUS_SUCESSO, 'alvo_documento' => R2_CPF,
            'resultado_dados' => $dados, 'consultado_em' => now()]);
        $vendedorOpcoes = array_replace(['documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'nome' => 'MARIA DA SILVA', 'uf' => null], $opcoesVendedor);
        $imovel = ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'São Paulo', 'uf' => 'SP'];
        $cobertura = app(CoberturaRelatorio::class)->planejar('imovel', 'PF', ['SP'], 'SP', R2_CPF, ['vendedores' => [$vendedorOpcoes], 'imovel' => $imovel, 'modo' => 'escritura']);

        return kitPedido($dono, RelatorioPedido::ETAPA_MONTAGEM, ['identificacao' => [$docLote->id], 'processos' => [$loteV->id]], [
            'documento' => ['path' => $inteiro, 'resultado_id' => 1, 'fonte' => 'registradores_certidao'],
            'conferencia' => ['vendedores' => [['documento' => R2_CPF, 'nome' => 'MARIA DA SILVA', 'resultado' => 'confere', 'por' => 'CPF']], 'nao_informados' => []],
            'pessoas' => [['papel' => 'vendedor', 'indice' => 0, 'documento' => R2_CPF, 'nome' => 'MARIA DA SILVA', 'tipo_pessoa' => 'PF',
                'fontes' => ['SP' => array_keys($vendedor)], 'lotes' => [$loteV->id]]],
            'prefeitura_lotes' => ['fontes' => [], 'lotes' => []],
            'cobertura_prometida' => $cobertura,
            'preco' => ['nosso' => 99.0, 'emolumento' => 76.98, 'total' => 175.98],
            'opcoes' => ['vendedores' => [$vendedorOpcoes]],
        ]);
    }

    /** A cópia sem o requerente "funciona": devolve o próprio arquivo (o descartar não apaga o original). */
    function kitSemRequerente(): void
    {
        $sem = Mockery::mock(App\Services\Consultas\Cartorio\DocumentoSemRequerente::class);
        $sem->shouldReceive('paraEntrega')->andReturnUsing(fn ($caminho) => $caminho);
        app()->instance(App\Services\Consultas\Cartorio\DocumentoSemRequerente::class, $sem);
    }

    function kitDados(array $sobrepor = []): array
    {
        return r2Dados(array_replace(['modo' => 'escritura', 'imovel' => ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'São Paulo', 'uf' => 'SP']], $sobrepor));
    }
}

beforeEach(function () {
    Storage::fake('local');
    config()->set('relatorios.imovel.liberado_para', 'admin');
    // SP como estado aceso de laboratório: em produção a cível do TJSP exige gênero e RG, e SP fica
    // apagado (teste próprio no fim deste arquivo, com as exigências reais).
    config()->set('advocacia.requisitos_pf.certidao_tjsp_civel', ['nome']);
    config()->set('advocacia.requisitos_pf_alternativos.certidao_tjsp_civel', []);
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
    config()->set('relatorios.imovel.escritura.onus', true);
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

    // O vendedor e, no pior caso, 3 pessoas achadas na matrícula com o mesmo pacote; nenhum dono anterior.
    expect(array_values(array_unique($todas)))->toBe(['certidao_tjsp_civel', 'certidao_trf', 'cndt', 'protestos'])
        ->and($todas)->toHaveCount(4 * (1 + 3));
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

it('o custo estimado do kit soma o pior caso de quem a matrícula mostra, sem mudar o preço', function () {
    kitFontes(76.98);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);
    $preco = fn () => app(App\Services\Relatorios\PrecoRelatorioImovel::class)->precificar($dono, [['documento' => R2_CPF, 'tipo_pessoa' => 'PF']], 'SP', false, 76.98, 'escritura');
    $com = $preco();
    config()->set('relatorios.imovel.pessoas_matricula_max', 0);
    config()->set('relatorios.imovel.processos_onus_max', 0);
    $sem = $preco();
    $pacote = App\Services\Relatorios\CustoRelatorio::somar(array_merge(...array_values(app(ComposicaoImovel::class)->pessoa('escritura', 'PF', 'SP'))));

    expect($pacote)->toBeGreaterThan(0.0)
        ->and($com['custo_estimado'])->toBe(round($sem['custo_estimado'] + 3 * $pacote + 5 * 0.30, 2))
        ->and($com['bruto'])->toBe($sem['bruto'])->and($com['bruto'])->toBe(99.0);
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
    config()->set('relatorios.imovel.escritura.onus', true);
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

// ── Task 4: a pasta em PDF ───────────────────────────────────────────────────────────────────

it('pasta junta inteiro teor sem requerente, certidões na ordem e marca protestos como consulta', function () {
    $sem = Mockery::mock(App\Services\Consultas\Cartorio\DocumentoSemRequerente::class);
    $sem->shouldReceive('paraEntrega')->once()->with(Mockery::any(), 'registradores_certidao')->andReturnUsing(fn ($caminho) => $caminho);
    app()->instance(App\Services\Consultas\Cartorio\DocumentoSemRequerente::class, $sem);
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = kitParaMontar($dono, ['certidao_tjsp_civel' => ['status_consulta' => 'SUCESSO'], 'certidao_trf' => ['status_consulta' => 'SUCESSO'],
        'cndt' => ['status_consulta' => 'SUCESSO'], 'protestos' => ['status_consulta' => 'SUCESSO', 'registros' => []]]);

    $docs = app(MontarRelatorioEscritura::class)->documentos($pedido);
    app(MontarRelatorioEscritura::class)->gerar($pedido);
    $pedido->refresh();

    expect(array_column($docs, 'chave'))->toBe(['registradores_certidao', 'certidao_tjsp_civel', 'certidao_trf', 'cndt', 'protestos'])
        ->and($docs[4]['documento'])->toBe('Consulta nacional de protestos')->and($docs[4]['path'])->toBeNull()
        ->and($docs[4]['resultado'])->toBe('Nada consta')
        ->and(array_column($docs, 'emitida'))->toBe([true, true, true, true, true])
        ->and($pedido->status)->toBe(RelatorioPedido::STATUS_PRONTO)
        ->and($pedido->semaforo)->toBeNull()
        ->and($pedido->arquivo_path)->toContain('kit-escritura-')
        ->and(data_get($pedido->achados, 'documentos.0.documento'))->toBe('Certidão de inteiro teor da matrícula');
});

it('certidão que não saiu vira linha não emitida e a compensação devolve o bloco', function () {
    kitSemRequerente();
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = kitParaMontar($dono, ['certidao_tjsp_civel' => ['status_consulta' => 'SUCESSO'], 'certidao_trf' => ['status_consulta' => 'SUCESSO'],
        'cndt' => null, 'protestos' => ['status_consulta' => 'SUCESSO', 'registros' => []]]);

    $docs = collect(app(MontarRelatorioEscritura::class)->documentos($pedido))->keyBy('chave');
    app(MontarRelatorioEscritura::class)->gerar($pedido);

    expect($docs['cndt']['emitida'])->toBeFalse()->and($docs['cndt']['orientacao'])->toContain('Peça')
        ->and($pedido->fresh()->devolvido())->toBeGreaterThan(0.0);
});

it('domicílio em estado apagado orienta pedir no TJ de lá', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = kitParaMontar($dono, ['certidao_tjsp_civel' => ['status_consulta' => 'SUCESSO'], 'certidao_trf' => ['status_consulta' => 'SUCESSO'],
        'cndt' => ['status_consulta' => 'SUCESSO'], 'protestos' => ['status_consulta' => 'SUCESSO', 'registros' => []]], ['uf' => 'MS']);

    $linha = collect(app(MontarRelatorioEscritura::class)->documentos($pedido))->firstWhere('orientacao', 'Peça no Tribunal de Justiça de MS.');

    expect($linha)->not->toBeNull()->and($linha['emitida'])->toBeFalse();
});

it('capa diz que não é análise de risco e não tem travessão', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = kitParaMontar($dono, ['certidao_tjsp_civel' => ['status_consulta' => 'SUCESSO'], 'certidao_trf' => ['status_consulta' => 'SUCESSO'],
        'cndt' => ['status_consulta' => 'SUCESSO'], 'protestos' => ['status_consulta' => 'SUCESSO', 'registros' => []]]);

    $html = view('reports.relatorio.escritura', app(MontarRelatorioEscritura::class)->dados($pedido))->render();

    expect($html)->toContain('Este kit reúne documentos. Não é análise de risco.')
        ->and($html)->toContain('não é certidão do tabelionato de protestos')
        ->and($html)->not->toContain('—');
});

// ── Dados do vendedor: o estado só acende se a cível do TJ sai com o que o kit pede ──────────

it('estado com cível do TJ que exige RG ou gênero só acende com esses dados; o que sai com nome e CPF acende', function () {
    // Exigências reais do TJSP (config/advocacia.php): gênero e RG ou CIN. Sem eles no pedido, a origem recusa e cobra.
    config()->set('advocacia.requisitos_pf.certidao_tjsp_civel', ['nome', 'genero']);
    config()->set('advocacia.requisitos_pf_alternativos.certidao_tjsp_civel', [['rg'], ['cin_expedicao']]);
    config()->set('advocacia.requisitos_pf.certidao_tjgo_civel_1g_pf', ['nome', 'nome_mae', 'birthdate']);
    r2Catalogo([...KIT_NUCLEO_SP, 'certidao_tjrj_civel', 'certidao_tjgo_civel_1g_pf']);
    $composicao = app(ComposicaoImovel::class);
    $mapa = $composicao->mapaEscritura();

    expect($mapa['SP']['acesa'])->toBeFalse()
        ->and($mapa['SP']['acesa_com_dados'])->toBeTrue()
        ->and($mapa['GO']['acesa'])->toBeFalse()
        ->and($mapa['RJ']['acesa'])->toBeTrue()
        ->and($composicao->vendedorEscritura('PF', 'RJ', 'SP'))->toBe(['RJ' => ['certidao_tjrj_civel', 'certidao_trf', 'cndt', 'protestos']])
        ->and(fn () => app(PedidoRelatorioImovel::class)->orcar(User::factory()->create(), kitDados()))
        ->toThrow(RuntimeException::class, 'Para o kit em SP, informe também');
});

// ── Revisão final ────────────────────────────────────────────────────────────────────────────

it('ônus liberado e cotado fica fora do kit enquanto a chave do ônus estiver desligada', function () {
    r2Catalogo([...KIT_NUCLEO_SP, 'registradores_certidao_onus']);
    kitFontes(76.98, 40.00);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);

    $orc = app(PedidoRelatorioImovel::class)->orcar($dono, kitDados());

    expect($orc['onus'])->toBeFalse()->and($orc['preco']['total'])->toBe(175.98)
        ->and(app(ComposicaoImovel::class)->imovelEscritura())->toBe(['registradores_certidao'])
        ->and(app(ComposicaoImovel::class)->mapaEscritura()['SP']['nao_vem_agora'])->toContain(ComposicaoImovel::ROTULOS_ESCRITURA['onus']);
});

it('certidão do vendedor com o arquivo apagado sai como não emitida e devolve o bloco', function () {
    kitSemRequerente();
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = kitParaMontar($dono, ['certidao_tjsp_civel' => ['status_consulta' => 'SUCESSO'], 'certidao_trf' => ['status_consulta' => 'SUCESSO'],
        'cndt' => ['status_consulta' => 'SUCESSO'], 'protestos' => ['status_consulta' => 'SUCESSO', 'registros' => []]]);
    $resultado = ConsultaResultado::where('alvo_documento', R2_CPF)->latest('id')->firstOrFail();
    Storage::disk('local')->delete($resultado->resultado_dados['cndt']['comprovante_arquivo']);

    $docs = collect(app(MontarRelatorioEscritura::class)->documentos($pedido))->keyBy('chave');
    app(MontarRelatorioEscritura::class)->gerar($pedido);
    $pedido->refresh();

    expect($docs['cndt']['emitida'])->toBeFalse()->and($docs['cndt']['resultado'])->toBe('Não emitida')
        ->and(collect($pedido->achados['documentos'])->firstWhere('chave', 'cndt')['emitida'])->toBeFalse()
        ->and($pedido->devolvido())->toBeGreaterThan(0.0);
});

it('inteiro teor sem a cópia limpa não monta o kit', function () {
    $sem = Mockery::mock(App\Services\Consultas\Cartorio\DocumentoSemRequerente::class);
    $sem->shouldReceive('paraEntrega')->andReturnNull();
    app()->instance(App\Services\Consultas\Cartorio\DocumentoSemRequerente::class, $sem);
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = kitParaMontar($dono, ['certidao_tjsp_civel' => ['status_consulta' => 'SUCESSO'], 'certidao_trf' => ['status_consulta' => 'SUCESSO'],
        'cndt' => ['status_consulta' => 'SUCESSO'], 'protestos' => ['status_consulta' => 'SUCESSO', 'registros' => []]]);

    expect(fn () => app(MontarRelatorioEscritura::class)->gerar($pedido))->toThrow(RuntimeException::class);
    $pedido->refresh();
    expect($pedido->status)->not->toBe(RelatorioPedido::STATUS_PRONTO)->and($pedido->arquivo_path)->toBeNull();
});

it('leitura que falha no kit não devolve o que o kit não cobrou', function () {
    Bus::fake([GerarRelatorioJob::class]);
    r2Leitor('falhou');
    r2Lotes();
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $path = "comprovantes/{$dono->id}/2026/12/Registradores Certidao 48213.pdf";
    Storage::disk('local')->put($path, '%PDF-1.4 inteiro teor '.uniqid());
    $pedido = kitPedido($dono, RelatorioPedido::ETAPA_PRINCIPAL, ['processos' => [901]], ['documento' => ['path' => $path, 'resultado_id' => 1]]);

    app(ExecutarRelatorioImovel::class)->executar($pedido);
    $pedido->refresh();

    expect($pedido->etapa)->toBe(RelatorioPedido::ETAPA_PROCESSOS)
        ->and(data_get($pedido->composicao, 'estornos_ufs.leitura'))->toBeNull()
        ->and((float) $dono->fresh()->credits)->toBe(0.0);
});

it('data de emissão da capa sai em dia, mês e ano', function () {
    kitSemRequerente();
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = kitParaMontar($dono, ['certidao_tjsp_civel' => ['status_consulta' => 'SUCESSO', 'data_emissao' => '07/12/2026'],
        'certidao_trf' => ['status_consulta' => 'SUCESSO', 'data_consulta' => '2026-12-07T16:03:11.000000Z'],
        'cndt' => ['status_consulta' => 'SUCESSO', 'data_emissao' => '2026-12-06'], 'protestos' => ['status_consulta' => 'SUCESSO', 'registros' => []]]);

    $docs = collect(app(MontarRelatorioEscritura::class)->documentos($pedido))->keyBy('chave');

    expect($docs['certidao_tjsp_civel']['emissao'])->toBe('07/12/2026')
        ->and($docs['certidao_trf']['emissao'])->toBe('07/12/2026')
        ->and($docs['cndt']['emissao'])->toBe('06/12/2026');
});

it('inteiro teor com o arquivo apagado não monta o kit', function () {
    kitSemRequerente();
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = kitParaMontar($dono, ['certidao_tjsp_civel' => ['status_consulta' => 'SUCESSO'], 'certidao_trf' => ['status_consulta' => 'SUCESSO'],
        'cndt' => ['status_consulta' => 'SUCESSO'], 'protestos' => ['status_consulta' => 'SUCESSO', 'registros' => []]]);
    Storage::disk('local')->delete(data_get($pedido->composicao, 'documento.path'));

    expect(fn () => app(MontarRelatorioEscritura::class)->gerar($pedido))->toThrow(RuntimeException::class);
    expect($pedido->fresh()->arquivo_path)->toBeNull();
});

/*
 * Pessoas da matrícula no Kit (14/12/2026): as certidões do outro dono e dos cônjuges vão na pasta, sem
 * cobrar, e o que não sai deles não gera devolução.
 */
if (! function_exists('kitComAchado')) {
    /** PEDRO LIMA (outro dono, achado) com `$blocos` (chave => bloco|null), ANA de fora sem CPF e a penhora lida. */
    function kitComAchado(RelatorioPedido $pedido, array $blocos): void
    {
        $dados = ['_fontes_meta' => []];
        foreach ($blocos as $chave => $bloco) {
            if ($bloco === null) {
                $dados['_fontes_meta'][$chave] = ['status' => 'fatal', 'billable' => false];
                $dados['_fontes_erros'][$chave] = ['mensagem' => 'Fora do ar'];

                continue;
            }
            $arquivo = "comprovantes/{$pedido->user_id}/2026/12/achado-{$chave}-".uniqid().'.pdf';
            Storage::disk('local')->put($arquivo, '%PDF-1.4 achado '.$chave);
            $dados[$chave] = $bloco + ($chave === 'protestos' ? [] : ['comprovante_arquivo' => $arquivo]);
            $dados['_fontes_meta'][$chave] = ['status' => 'nao_encontrado'];
        }
        $lote = ConsultaLote::create(['user_id' => $pedido->user_id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1, 'creditos_cobrados' => 0,
            'tab_id' => 'kit-a-'.uniqid(), 'fontes_selecionadas' => array_keys($blocos)]);
        ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => ConsultaResultado::STATUS_SUCESSO, 'alvo_documento' => R2_CPF2,
            'resultado_dados' => $dados, 'consultado_em' => now()]);
        $comp = (array) $pedido->composicao;
        $comp['pessoas'][] = ['papel' => 'co_dono', 'origem' => 'matricula', 'vinculo' => '50% do imóvel', 'ato' => 'R.4', 'documento' => R2_CPF2,
            'nome' => 'PEDRO LIMA', 'tipo_pessoa' => 'PF', 'fontes' => ['SP' => array_keys($blocos)], 'lotes' => [$lote->id]];
        $comp['conferencia']['nao_informados'] = [['nome' => 'PEDRO LIMA', 'documento' => R2_CPF2]];
        $comp['pessoas_fora'] = [['nome' => 'ANA SEM CPF', 'documento' => null, 'papel' => 'co_dono', 'vinculo' => 'também é dono', 'motivo' => 'sem_documento']];
        $comp['processos_onus'] = [['numero' => '00012345620198260001', 'tribunal' => '8.26', 'consultado' => true, 'motivo' => null, 'classe' => 'Execução',
            'situacao' => 'arquivado', 'valor' => null, 'partes' => [], 'ultima_movimentacao' => ['data' => '2026-11-02', 'texto' => 'Arquivado Definitivamente'],
            'ato' => 'Av.5', 'tipo_onus' => 'penhora', 'credor' => 'BANCO X']];
        $comp['processos_onus_status'] = 'pronto';
        $lotes = (array) $pedido->lotes;
        $lotes['processos'][] = $lote->id;
        $pedido->update(['composicao' => $comp, 'lotes' => $lotes]);
        $pedido->refresh();
    }

    function kitVendedorLimpo(): array
    {
        return ['certidao_tjsp_civel' => ['status_consulta' => 'SUCESSO'], 'certidao_trf' => ['status_consulta' => 'SUCESSO'],
            'cndt' => ['status_consulta' => 'SUCESSO'], 'protestos' => ['status_consulta' => 'SUCESSO', 'registros' => []]];
    }
}

it('pasta junta as certidões de quem a matrícula mostrou, com o vínculo e sem o alvo da compensação', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = kitParaMontar($dono, kitVendedorLimpo());
    kitComAchado($pedido, ['certidao_tjsp_civel' => ['status_consulta' => 'SUCESSO'], 'cndt' => ['status_consulta' => 'SUCESSO'], 'protestos' => ['status_consulta' => 'SUCESSO', 'registros' => []]]);

    $achado = collect(app(MontarRelatorioEscritura::class)->documentos($pedido))->where('pessoa', 'PEDRO LIMA');

    expect($achado)->toHaveCount(3)
        ->and($achado->pluck('vinculo')->unique()->values()->all())->toBe(['50% do imóvel'])
        ->and($achado->every(fn ($d) => ! array_key_exists('alvo', $d)))->toBeTrue()
        ->and($achado->where('emitida', true))->toHaveCount(3);
});

it('certidão de achado que não saiu não entra no sem_pdf nem gera devolução', function () {
    kitSemRequerente();
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = kitParaMontar($dono, kitVendedorLimpo());
    kitComAchado($pedido, ['certidao_tjsp_civel' => null, 'cndt' => ['status_consulta' => 'SUCESSO']]);

    app(MontarRelatorioEscritura::class)->gerar($pedido);
    $pronto = $pedido->fresh();

    expect(collect(data_get($pronto->composicao, 'sem_pdf', []))->filter(fn ($s) => str_starts_with((string) $s, R2_CPF2)))->toBeEmpty()
        ->and($pronto->devolvido())->toBe(0.0)
        ->and(collect(data_get($pronto->achados, 'documentos'))->where('pessoa', 'PEDRO LIMA')->where('emitida', false))->toHaveCount(1);
});

it('PDF do kit mostra o vínculo, quem ficou de fora, os processos dos ônus e que juntamos as certidões do dono não informado', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = kitParaMontar($dono, kitVendedorLimpo());
    kitComAchado($pedido, ['cndt' => ['status_consulta' => 'SUCESSO']]);

    $html = view('reports.relatorio.escritura', app(MontarRelatorioEscritura::class)->dados($pedido))->render();

    expect($html)->toContain('PEDRO LIMA')->toContain('50% do imóvel')
        ->toContain('Ficaram de fora')->toContain('ANA SEM CPF')->toContain('CPF ou CNPJ ilegível na matrícula')
        ->toContain('Processos dos ônus')->toContain('0001234-56.2019.8.26.0001')->toContain('Arquivado Definitivamente')
        ->toContain('Juntamos as certidões dele nesta pasta.')
        ->not->toContain('—');
});

it('achados do kit guardam pessoas e processos dos ônus no formato do R2', function () {
    kitSemRequerente();
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = kitParaMontar($dono, kitVendedorLimpo());
    kitComAchado($pedido, ['cndt' => ['status_consulta' => 'SUCESSO']]);

    app(MontarRelatorioEscritura::class)->gerar($pedido);
    $achados = (array) $pedido->fresh()->achados;
    $pessoas = collect($achados['pessoas']);
    $chaves = fn (array $a) => collect(array_keys($a))->sort()->values()->all();

    expect($pessoas->map($chaves)->unique()->values()->all())
        ->toBe([$chaves(array_flip(['documento', 'nome', 'tipo_pessoa', 'papel', 'origem', 'vinculo', 'consultada', 'motivo', 'fontes', 'processos', 'protestos']))])
        ->and($pessoas->map(fn ($p) => [$p['papel'], $p['origem'], $p['consultada']])->all())
        ->toBe([['vendedor', 'informado', true], ['co_dono', 'matricula', true], ['co_dono', 'matricula', false]])
        ->and($achados['processos_onus'][0])->toMatchArray(['numero' => '00012345620198260001', 'situacao' => 'arquivado'])
        ->and(json_encode($achados))->not->toContain('"lotes"');
});

it('kit montado sem o plano (relatório antigo) não grava pessoas', function () {
    kitSemRequerente();
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = kitParaMontar($dono, kitVendedorLimpo());

    app(MontarRelatorioEscritura::class)->gerar($pedido);

    expect(array_keys((array) $pedido->fresh()->achados))->toEqualCanonicalizing(['documentos', 'conferencia']);
});

// ── MT e DF (20/12/2026): cíveis só do Kit, sem mexer em R1, R3 e R4 ─────────────────────────

const KIT_NUCLEO_MT_DF = ['registradores_certidao', 'certidao_trf', 'cndt', 'protestos', 'cnd_federal',
    'certidao_tjmt_civel', 'certidao_tjmt_civel_2g', 'certidao_tjmt_criminal', 'certidao_tjdft_civel', 'certidao_tjdft_criminal'];

if (! function_exists('kitCatalogoTiposReais')) {
    /** Catálogo com as disponíveis dadas e o tipo de pessoa das certidões de TJ lido das fontes reais (o resto aceita os dois). */
    function kitCatalogoTiposReais(array $disponiveis = KIT_NUCLEO_MT_DF): void
    {
        $reg = app(FonteRegistry::class);
        $cat = Mockery::mock(App\Services\Advocacia\CatalogoFontesAvulsas::class);
        $cat->shouldReceive('chavesDisponiveis')->andReturn($disponiveis);
        $cat->shouldReceive('aceitaTipo')->andReturnUsing(fn (string $c, string $t) => str_starts_with($c, 'certidao_tj') ? $reg->aceitaTipo($c, $t) : true);
        $cat->shouldReceive('fonteDe')->andReturnUsing(fn (string $c) => $reg->get($c));
        app()->instance(App\Services\Advocacia\CatalogoFontesAvulsas::class, $cat);
    }
}

it('MT acende com as duas cíveis do SEC e o DF com a cível do NUCER quando a PF está provada', function () {
    config()->set('advocacia.fontes_pf_liberadas', ['certidao_tjdft_civel']);
    kitCatalogoTiposReais();
    $composicao = app(ComposicaoImovel::class);
    $mapa = $composicao->mapaEscritura();

    expect($mapa['MT']['acesa'])->toBeTrue()
        ->and($mapa['DF']['acesa'])->toBeTrue()
        ->and($mapa['MT']['vem'])->toContain('Certidão cível do Tribunal de Justiça')
        ->and($mapa['DF']['vem'])->toContain('Certidão cível do Tribunal de Justiça')
        ->and($composicao->escrituraAcesa('DF'))->toBeTrue()
        ->and($composicao->vendedorEscritura('PF', 'MT'))
        ->toBe(['MT' => ['certidao_tjmt_civel', 'certidao_tjmt_civel_2g', 'certidao_trf', 'cndt', 'protestos']])
        ->and($composicao->vendedorEscritura('PF', 'DF'))
        ->toBe(['DF' => ['certidao_tjdft_civel', 'certidao_trf', 'cndt', 'protestos']])
        // Domicílio em estado aceso soma a cível de lá, sem a criminal.
        ->and($composicao->vendedorEscritura('PF', 'DF', 'MT')['MT'])->toBe(['certidao_tjmt_civel', 'certidao_tjmt_civel_2g'])
        // O SEC do TJMT é só pessoa física: vendedor empresa não acende MT; no DF a cível PJ já existia.
        ->and($composicao->escrituraAcesa('MT', 'PJ'))->toBeFalse()
        ->and($composicao->escrituraAcesa('DF', 'PJ'))->toBeTrue()
        ->and($composicao->vendedorEscritura('PJ', 'DF')['DF'])->toBe(['certidao_tjdft_civel', 'certidao_trf', 'cndt', 'protestos', 'cnd_federal']);
});

it('sem a prova real da PF o DF segue apagado; o MT não depende dela', function () {
    config()->set('advocacia.fontes_pf_liberadas', []);
    kitCatalogoTiposReais();
    $mapa = app(ComposicaoImovel::class)->mapaEscritura();

    expect($mapa['DF']['acesa'])->toBeFalse()
        ->and($mapa['DF']['nao_vem_agora'])->toContain('Certidão cível do Tribunal de Justiça')
        ->and($mapa['MT']['acesa'])->toBeTrue();
});

it('R1, Posso comprar? e R4 não mudam em MT e DF: as cíveis novas são só do Kit', function () {
    config()->set('advocacia.fontes_pf_liberadas', ['certidao_tjdft_civel']);
    kitCatalogoTiposReais();
    $essencial = app(App\Services\Relatorios\ComposicaoEssencial::class);
    $r1Df = $essencial->principal('PF', 'DF', ['DF']);
    $r1Mt = $essencial->principal('PF', 'MT', ['MT']);

    expect($essencial->certidoesTj('DF', 'PF'))->toBe(['civel' => [], 'criminal' => []])
        ->and($essencial->certidoesTj('MT', 'PF'))->toBe(['civel' => [], 'criminal' => []])
        ->and($r1Df['DF'])->not->toContain('certidao_tjdft_civel')
        ->and($r1Mt['MT'])->not->toContain('certidao_tjmt_civel')->not->toContain('certidao_tjmt_civel_2g')
        ->and($essencial->indisponiveis())->not->toContain('certidao_tjdft_civel')
        // CNPJ segue igual: a cível do TJDFT continua no R1 de empresa.
        ->and($essencial->certidoesTj('DF', 'PJ')['civel'])->toBe(['certidao_tjdft_civel'])
        // Posso comprar? usa o R1 para o vendedor.
        ->and(app(ComposicaoImovel::class)->vendedor('PF', 'DF')['DF'])->not->toContain('certidao_tjdft_civel');
});

it('as cíveis só do Kit contam como cível estadual na leitura e na cobertura', function () {
    $leitor = app(App\Services\Relatorios\LeitorResultados::class);

    expect($leitor->grupoDe('certidao_tjmt_civel'))->toBe('tj_civel')
        ->and($leitor->grupoDe('certidao_tjmt_civel_2g'))->toBe('tj_civel')
        ->and($leitor->grupoDe('certidao_tjdft_civel'))->toBe('tj_civel');
});

it('pasta do kit no MT e no DF nomeia cada cível e o tribunal; TJMT sem a negativa online vira não emitida', function () {
    kitSemRequerente();
    $dono = User::factory()->create(['is_admin' => true]);
    $mt = ['certidao_tjmt_civel' => ['status' => 'Negativa', 'nada_consta' => true],
        // Constam processos: o SEC não emite a negativa online e o bloco vem sem PDF da origem.
        'certidao_tjmt_civel_2g' => ['status' => 'Positiva', 'nada_consta' => false, 'comprovante_sintetico' => true],
        'certidao_trf' => ['status_consulta' => 'SUCESSO'], 'cndt' => ['status_consulta' => 'SUCESSO'],
        'protestos' => ['status_consulta' => 'SUCESSO', 'registros' => []]];
    $pedido = kitParaMontar($dono, $mt);
    $comp = (array) $pedido->composicao;
    $comp['pessoas'][0]['fontes'] = ['MT' => array_keys($mt)];
    $comp['opcoes']['imovel']['uf'] = 'MT';
    $pedido->update(['composicao' => $comp]);

    $docs = collect(app(MontarRelatorioEscritura::class)->documentos($pedido))->keyBy('chave');

    expect($docs['certidao_tjmt_civel'])->toMatchArray(['documento' => 'Certidão Cível de 1º Grau (TJMT)',
        'orgao' => 'Tribunal de Justiça de MT', 'emitida' => true, 'resultado' => 'Negativa'])
        ->and($docs['certidao_tjmt_civel_2g'])->toMatchArray(['documento' => 'Certidão Cível de 2º Grau (TJMT)',
            'emitida' => false, 'resultado' => 'Não emitida', 'orientacao' => 'Peça em Tribunal de Justiça de MT.']);

    app(MontarRelatorioEscritura::class)->gerar($pedido);
    expect(data_get($pedido->fresh()->composicao, 'sem_pdf'))->toBe([R2_CPF.'|certidao_tjmt_civel_2g']);

    $comp = (array) $pedido->fresh()->composicao;
    $comp['pessoas'][0]['fontes'] = ['DF' => ['certidao_tjdft_civel']];
    $pedido->update(['composicao' => $comp]);
    $df = collect(app(MontarRelatorioEscritura::class)->documentos($pedido))->firstWhere('chave', 'certidao_tjdft_civel');

    expect($df['documento'])->toBe('Certidão de Distribuição Cível (TJDFT)')
        ->and($df['orgao'])->toBe('Tribunal de Justiça do Distrito Federal e dos Territórios');
});

// ── Dados a mais do vendedor (31/12/2026) ────────────────────────────────────────────────────

/** SP com as exigências reais do TJSP: gênero e RG ou CIN. */
function kitSpReal(): void
{
    config()->set('advocacia.requisitos_pf.certidao_tjsp_civel', ['nome', 'genero']);
    config()->set('advocacia.requisitos_pf_alternativos.certidao_tjsp_civel', [['rg'], ['cin_expedicao']]);
}

it('publica o que cada estado pede e só acende com os dados', function (string $uf, array $fontes, array $obrigatorios, array $alternativos) {
    if ($uf === 'SP') {
        kitSpReal();
    }
    r2Catalogo([...KIT_NUCLEO_SP, ...$fontes]);
    $composicao = app(ComposicaoImovel::class);
    $mapa = $composicao->mapaEscritura()[$uf];
    $dados = array_fill_keys(['nascimento', ...$obrigatorios, ...($alternativos[0] ?? [])], 'x');

    expect($mapa['acesa'])->toBeFalse()
        ->and($mapa['acesa_com_dados'])->toBeTrue()
        ->and($mapa['pede'])->toBe(['obrigatorios' => $obrigatorios, 'alternativos' => $alternativos])
        ->and($mapa['vem'])->toContain('Certidão cível do Tribunal de Justiça')
        ->and($composicao->vendedorEscritura('PF', $uf)[$uf])->toBe(['certidao_trf', 'cndt', 'protestos'])
        ->and($composicao->vendedorEscritura('PF', $uf, null, $dados)[$uf])->toBe([...$fontes, 'certidao_trf', 'cndt', 'protestos'])
        ->and($composicao->dadosFaltandoEscritura($uf, $dados))->toBe([])
        ->and($composicao->dadosFaltandoEscritura($uf, []))->not->toBe([]);
})->with([
    'SP' => ['SP', ['certidao_tjsp_civel'], ['genero'], [['rg'], ['cin_expedicao']]],
    'AL' => ['AL', ['certidao_tjal_civel'], ['genero', 'nacionalidade', 'estado_civil'], [['rg'], ['cin_expedicao']]],
    'BA' => ['BA', ['certidao_tjba_civel'], ['nome_mae', 'rg', 'orgao_expedidor', 'nacionalidade', 'estado_civil', 'municipio'], []],
    'ES' => ['ES', ['certidao_tjes', 'certidao_tjes_civel_2g'], ['nome_mae'], []],
    'GO' => ['GO', ['certidao_tjgo_civel_1g_pf', 'certidao_tjgo_civel_2g_pf'], ['nome_mae'], []],
    'RS' => ['RS', ['certidao_tjrs_civel'], ['nome_mae', 'rg', 'orgao_expedidor', 'uf_rg'], []],
]);

it('estado que já sai com nome e nascimento não pede nada a mais', function () {
    r2Catalogo([...KIT_NUCLEO_SP, 'certidao_tjrj_civel']);
    $mapa = app(ComposicaoImovel::class)->mapaEscritura();

    expect($mapa['RJ'])->toMatchArray(['acesa' => true, 'acesa_com_dados' => true, 'pede' => ['obrigatorios' => [], 'alternativos' => []]])
        ->and($mapa['MS'])->toMatchArray(['acesa' => false, 'acesa_com_dados' => false, 'pede' => ['obrigatorios' => [], 'alternativos' => []]]);
});

it('PA só acende no Kit com a fonte liberada e todos os dados reais de PF', function (bool $aberta) {
    $chave = CertidaoTjpaCivelFonte::CHAVE;
    config([
        'advocacia.fontes_publicas_liberadas' => $aberta ? [$chave] : [],
        'advocacia.grupos' => ['judicial' => ['label' => 'Certidões judiciais', 'fontes' => [$chave]]],
        'rpa.tjpa_processos.base_url' => 'http://tjpa-rpa.test',
        'rpa.token' => 'teste',
    ]);
    // Este caso exercita a disponibilidade real do TJPA antes de simular o núcleo do Kit.
    app()->forgetInstance(CatalogoFontesAvulsas::class);
    $disponiveis = app(CatalogoFontesAvulsas::class)->chavesDisponiveis();
    expect(in_array($chave, $disponiveis, true))->toBe($aberta);
    r2Catalogo([...KIT_NUCLEO_SP, ...$disponiveis]);
    $composicao = app(ComposicaoImovel::class);
    $extras = ['nome_mae', 'nacionalidade', 'estado_civil', 'uf_nascimento'];
    $dados = ['nascimento' => '1980-05-17', 'nome_mae' => 'Maria Lima', 'estado_civil' => 'Casado',
        'nacionalidade' => 'Brasileira', 'uf_nascimento' => 'MG'];

    expect($composicao->mapaEscritura()['PA'])->toMatchArray([
        'acesa' => false,
        'acesa_com_dados' => $aberta,
        'pede' => ['obrigatorios' => $aberta ? $extras : [], 'alternativos' => []],
    ])->and($composicao->vendedorEscritura('PF', 'SP', 'PA', array_replace($dados, ['nacionalidade' => 'Argentina'])))
        ->not->toHaveKey('PA')
        ->and(in_array($chave, $composicao->vendedorEscritura('PF', 'PA', null, $dados)['PA'], true))->toBe($aberta)
        ->and(config('relatorios.imovel.escritura.civel.PA'))->toBe([$chave])
        ->and(config('relatorios.tj.PA'))->toBeNull();

    foreach (['nascimento', ...$extras] as $campo) {
        $parciais = array_diff_key($dados, [$campo => true]);
        expect($composicao->vendedorEscritura('PF', 'PA', null, $parciais)['PA'])->not->toContain($chave);
    }
})->with(['aberta' => [true], 'fechada' => [false]]);

it('mostra o processo encontrado pelo TJPA no Kit sem oferecer PDF', function () {
    Storage::fake('local');
    r2Catalogo(KIT_NUCLEO_SP);
    $dono = User::factory()->create();
    $chave = CertidaoTjpaCivelFonte::CHAVE;
    $mensagem = 'O TJPA informa 5 dias úteis para análise na Central de Certidão.';
    $pedido = kitParaMontar($dono, [$chave => [
        'status' => 'Em andamento', 'processo_encontrado' => true, 'mensagem' => $mensagem, 'comprovante_arquivo' => null,
    ]]);
    $comp = (array) $pedido->fresh()->composicao;
    $comp['pessoas'][0]['fontes'] = ['PA' => [$chave]];
    $pedido->update(['composicao' => $comp]);

    $linha = collect(app(MontarRelatorioEscritura::class)->documentos($pedido))->firstWhere('chave', $chave);

    expect($linha)->toMatchArray([
        'resultado' => 'Processo encontrado', 'emitida' => false, 'path' => null, 'orientacao' => $mensagem,
    ]);
});

it('recusa antes de cobrar quando falta dado do vendedor, e diz qual', function () {
    kitSpReal();
    kitFontes(76.98);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);

    expect(fn () => app(PedidoRelatorioImovel::class)->orcar($dono, kitDados()))
        ->toThrow(RuntimeException::class, 'Para o kit em SP, informe também de cada vendedor pessoa física: gênero, RG ou data de expedição da CIN.')
        // O CPF no lugar do RG não vale: o tribunal descarta o pedido.
        ->and(fn () => app(PedidoRelatorioImovel::class)->orcar($dono, kitDados(['vendedores' => [
            ['documento' => R2_CPF, 'nome' => 'MARIA DA SILVA', 'genero' => 'F', 'rg' => R2_CPF]]])))
        ->toThrow(RuntimeException::class, 'RG ou data de expedição da CIN');
});

it('o dado do vendedor chega à cobertura prometida e ao alvo da consulta', function () {
    kitSpReal();
    kitFontes(76.98);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);
    $orc = app(PedidoRelatorioImovel::class)->orcar($dono, kitDados(['vendedores' => [
        ['documento' => R2_CPF, 'nome' => 'MARIA DA SILVA', 'genero' => 'f', 'rg' => '12.345.678-9', 'estado_civil' => 'Enrolada']]]));

    expect($orc['vendedores'][0])->toMatchArray(['genero' => 'F', 'rg' => '123456789'])->not->toHaveKey('estado_civil')
        ->and(collect($orc['cobertura_prometida']['blocos'])->pluck('fontes')->flatten()->all())->toContain('certidao_tjsp_civel');

    $pedido = kitPedido($dono, RelatorioPedido::ETAPA_IDENTIFICACAO);
    $pedidos = app(PedidoRelatorioImovel::class);
    $alvo = $pedidos->alvoPessoa($pedido, $orc['vendedores'][0], 'SP', PedidoRelatorioImovel::alvoDadosKit($orc['vendedores'][0], 'SP'));

    // O lote do inteiro teor usa o mesmo vendedor e não leva RG nem filiação.
    expect($pedidos->alvoPessoa($pedido, $orc['vendedores'][0], 'SP'))->not->toHaveKey('rg');

    expect($alvo)->toMatchArray(['genero' => 'F', 'rg' => '123456789', 'nome_mae' => ''])
        ->and((new App\Services\Consultas\Fontes\Advocacia\TjspCivelDistribuicaoFonte)->aplicavelPara($alvo))->toBeTrue();
});

it('sem os dados do estado onde o vendedor mora, o kit segue e a cível de lá fica fora', function () {
    kitSpReal();
    r2Catalogo([...KIT_NUCLEO_SP, 'certidao_tjrj_civel']);
    $composicao = app(ComposicaoImovel::class);

    expect($composicao->vendedorEscritura('PF', 'RJ', 'SP'))->not->toHaveKey('SP')
        ->and($composicao->vendedorEscritura('PF', 'RJ', 'SP', ['genero' => 'F', 'rg' => '123'])['SP'])->toBe(['certidao_tjsp_civel']);
});

it('pessoa achada na matrícula sem os dados do TJ sai na pasta com onde pedir', function () {
    kitSpReal();
    $dono = User::factory()->create();
    $pedido = kitPedido($dono, RelatorioPedido::ETAPA_MONTAGEM, [], ['pessoas' => [['papel' => 'conjuge', 'documento' => R2_CPF2, 'nome' => 'JOAO DA SILVA',
        'tipo_pessoa' => 'PF', 'vinculo' => 'cônjuge de MARIA', 'fontes' => ['SP' => ['cndt']], 'lotes' => []]]]);
    $linha = collect(app(MontarRelatorioEscritura::class)->documentos($pedido))->firstWhere('chave', 'tj_sem_dados');

    expect($linha)->toMatchArray(['pessoa' => 'JOAO DA SILVA', 'resultado' => 'Não incluída', 'emitida' => false, 'vinculo' => 'cônjuge de MARIA'])
        ->and($linha['orientacao'])->toContain('Peça no Tribunal de Justiça de SP');
});

it('pasta pronta apaga do pedido os dados a mais do vendedor', function () {
    kitSemRequerente();
    $dono = User::factory()->create();
    $extras = ['rg' => '123456789', 'nome_mae' => 'ANA DA SILVA', 'genero' => 'F',
        'uf_nascimento' => 'SP', 'nacionalidade' => 'Brasileira', 'estado_civil' => 'Casado'];
    $pedido = kitParaMontar($dono, ['cndt' => ['status' => 'Negativa']], $extras);
    $resultado = ConsultaResultado::where('consulta_lote_id', $pedido->composicao['pessoas'][0]['lotes'][0])->sole();
    $resultado->update(['resultado_dados' => $resultado->resultado_dados + ['_alvo_contexto' => ['documento' => R2_CPF] + $extras]]);
    app(MontarRelatorioEscritura::class)->gerar($pedido);
    $vendedor = data_get($pedido->fresh()->composicao, 'opcoes.vendedores.0');

    expect($resultado->fresh()->resultado_dados['_alvo_contexto'])->toBe(['documento' => R2_CPF])
        ->and($resultado->fresh()->resultado_dados)->toHaveKey('cndt');

    expect($vendedor)->toHaveKeys(['documento', 'nome'])
        ->and(array_intersect_key($vendedor, $extras))->toBe([]);
});

it('os dados que a API aceita são os que a própria fonte do tribunal aceita', function (string $uf, string $classe, array $dados) {
    $dono = User::factory()->create();
    $v = ['documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'nome' => 'MARIA DA SILVA', 'nascimento' => '1970-01-01', 'uf' => null] + $dados;
    $alvo = app(PedidoRelatorioImovel::class)->alvoPessoa(kitPedido($dono, RelatorioPedido::ETAPA_IDENTIFICACAO), $v, $uf, PedidoRelatorioImovel::alvoDadosKit($v, $uf));

    config()->set('advocacia.fontes_pf_liberadas', array_merge((array) config('advocacia.fontes_pf_liberadas'), [app($classe)->chave()]));
    expect(app($classe)->aplicavelPara($alvo))->toBeTrue()
        ->and(app(ComposicaoImovel::class)->dadosFaltandoEscritura($uf, $v))->toBe([]);
})->with([
    'AL' => ['AL', App\Services\Consultas\Fontes\Advocacia\TjalCivelFonte::class, ['genero' => 'F', 'nacionalidade' => 'Brasileira', 'estado_civil' => 'Viúvo', 'rg' => '1234567']],
    'BA' => ['BA', App\Services\Consultas\Fontes\Advocacia\TjbaCivelFonte::class, ['nome_mae' => 'ANA', 'rg' => '1234567', 'orgao_expedidor' => 'SSP', 'nacionalidade' => 'Brasileira', 'estado_civil' => 'Casado', 'municipio' => 'Salvador']],
    'ES' => ['ES', App\Services\Consultas\Fontes\Advocacia\CertidaoTjesFonte::class, ['nome_mae' => 'ANA']],
    'PA' => ['PA', CertidaoTjpaCivelFonte::class, ['nome_mae' => 'ANA', 'nacionalidade' => 'Brasileira', 'estado_civil' => 'Casado', 'uf_nascimento' => 'SP']],
    'RS' => ['RS', App\Services\Consultas\Fontes\Advocacia\TjrsCivelFonte::class, ['nome_mae' => 'ANA', 'rg' => '1234567', 'orgao_expedidor' => 'SSP', 'uf_rg' => 'RS']],
]);

it('na Bahia o endereço é o de onde a pessoa mora, com a UF de lá', function () {
    expect(PedidoRelatorioImovel::alvoDadosKit(['municipio' => 'Campinas', 'uf' => 'SP'], 'BA'))->toBe(['endereco_domicilio' => 'Campinas/SP'])
        ->and(PedidoRelatorioImovel::alvoDadosKit(['municipio' => 'Salvador', 'uf' => null], 'BA'))->toBe(['endereco_domicilio' => 'Salvador/BA']);
});

it('GO sem data de nascimento é recusado antes de cobrar', function () {
    r2Catalogo([...KIT_NUCLEO_SP, 'certidao_tjgo_civel_1g_pf', 'certidao_tjgo_civel_2g_pf']);

    expect(app(ComposicaoImovel::class)->dadosFaltandoEscritura('GO', ['nome_mae' => 'ANA']))->toBe(['data de nascimento']);
});

it('nacionalidade que o tribunal não reconhece conta como não informada', function () {
    kitFontes(76.98);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);
    $orc = fn (string $n) => app(PedidoRelatorioImovel::class)->orcar($dono, kitDados(['vendedores' => [
        ['documento' => R2_CPF, 'nome' => 'MARIA DA SILVA', 'nacionalidade' => $n]]]))['vendedores'][0];

    expect($orc('BR'))->not->toHaveKey('nacionalidade')->and($orc('Brasileira'))->toHaveKey('nacionalidade');
});

it('Kit só inclui SC com as duas travas abertas e exige ambos os genitores apenas em SC', function () {
    $fontes = array_values(TjscCivelEprocFonte::CHAVES);
    config()->set('advocacia.fontes_pf_liberadas', $fontes);
    config()->set('advocacia.tjsc_eproc', ['fonte' => false, 'protocolo' => false]);
    $registro = app(FonteRegistry::class);
    app()->instance(FonteRegistry::class, new FonteRegistry([
        ...$registro->todas(), new TjscCivelEprocFonte(1), new TjscCivelEprocFonte(2),
    ]));
    kitCatalogoTiposReais([...KIT_NUCLEO_SP, ...$fontes]);
    $kit = app(ComposicaoImovel::class);
    expect($kit->mapaEscritura()['SC']['acesa_com_dados'])->toBeFalse();
    config()->set('advocacia.tjsc_eproc.fonte', true);
    expect($kit->escrituraAcesa('SC', 'PJ'))->toBeFalse();
    config()->set('advocacia.tjsc_eproc.protocolo', true);
    $pf = ['nome_mae' => 'Ana Exemplo', 'nome_pai' => 'João Exemplo', 'municipio' => 'Joinville', 'uf' => 'SC'];
    expect($kit->mapaEscritura()['SC']['acesa_com_dados'])->toBeTrue()
        ->and($kit->mapaEscritura()['SC']['prazo_certidao_dias_uteis'])->toBe(5)
        ->and($kit->dadosFaltandoEscritura('SC', ['nome_mae' => 'Ana Exemplo', 'municipio' => 'Joinville']))->toContain('nome do pai')
        ->and($kit->dadosFaltandoEscritura('SP', []))->not->toContain('nome do pai')
        ->and($kit->vendedorEscritura('PF', 'SC', null, $pf)['SC'])->toContain(...$fontes)
        ->and($kit->vendedorEscritura('PJ', 'SC')['SC'])->toContain(...$fontes)
        ->and(PedidoRelatorioImovel::alvoDadosKit($pf, 'SC'))->toMatchArray([
            'nome_pai' => 'João Exemplo', 'municipio_sede' => 'Joinville', 'uf_endereco' => 'SC',
            'finalidade' => config('relatorios.imovel.finalidade_escritura'),
        ]);

    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);
    $dados = kitDados();
    $dados['imovel']['uf'] = 'SC';
    $dados['vendedores'] = [['documento' => R2_CPF, 'nome' => 'Maria Exemplo'] + $pf];
    unset($dados['vendedores'][0]['nome_pai']);
    $pedido = app(PedidoRelatorioImovel::class);
    expect(fn () => $pedido->orcar($dono, $dados))->toThrow(RuntimeException::class, 'nome do pai');

    $dados['vendedores'][0]['nome_pai'] = $pf['nome_pai'];
    SessaoEprocGovbr::registrarCaida('tjsc');
    expect(fn () => $pedido->orcar($dono, $dados))->toThrow(RuntimeException::class, 'TJSC');
});
