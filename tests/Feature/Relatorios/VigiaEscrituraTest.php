<?php

use App\Jobs\EnviarAvisoWhatsappJob;
use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MatriculaLeitura;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\Relatorios\ComposicaoImovel;
use App\Services\Relatorios\ExecutarRelatorioImovel;
use App\Services\Relatorios\LoteRelatorio;
use App\Services\Relatorios\MontarRelatorioVigia;
use App\Services\Relatorios\PedidoRelatorioImovel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * Vigia até a escritura: modo `vigia` do relatório do imóvel (spec local 2026-12-08-vigia-escritura-design.md).
 * Sem chamada paga: catálogo, fontes, leitor e lotes são falsos.
 */

require_once __DIR__.'/../../Support/RelatorioImovelHelpers.php';

if (! function_exists('vigiaMatricula')) {
    /** Matrícula falsa: cotada em `$emolumento`; `$bloqueios` é a sequência de `motivoVendaBloqueada`. */
    function vigiaMatricula(?float $emolumento = 30.00, array $bloqueios = [null]): RegistradoresMatriculaFonte
    {
        $fonte = Mockery::mock(RegistradoresMatriculaFonte::class);
        $fonte->shouldReceive('contextoPedido')->andReturn($emolumento === null ? [] : ['preco' => ['emolumento' => $emolumento]]);
        $fonte->shouldReceive('motivoVendaBloqueada')->andReturn(...$bloqueios);
        $original = app(FonteRegistry::class);
        $reg = Mockery::mock(FonteRegistry::class);
        $reg->shouldReceive('get')->andReturnUsing(fn ($c) => $c === 'registradores_matricula' ? $fonte : $original->get($c));
        app()->instance(FonteRegistry::class, $reg);

        return $fonte;
    }

    function vigiaDados(string $escrituraEm, array $sobrepor = []): array
    {
        return array_replace(r2Dados(['modo' => 'vigia', 'escritura_em' => $escrituraEm,
            'imovel' => ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'Belo Horizonte', 'uf' => 'MG']]), $sobrepor);
    }
}

if (! function_exists('vigiaLote')) {
    /** Lote fechado com um resultado: `$dados` = resultado_dados, por chave de fonte. */
    function vigiaLote(User $dono, array $dados, array $fontes = ['tjmg_eproc_primeiro_grau', 'trf6_eproc_processos', 'protestos']): int
    {
        $lote = ConsultaLote::create(['user_id' => $dono->id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1,
            'creditos_cobrados' => 0, 'tab_id' => 'vigia-'.uniqid(), 'fontes_selecionadas' => $fontes]);
        ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => ConsultaResultado::STATUS_SUCESSO, 'resultado_dados' => $dados]);

        return $lote->id;
    }

    function vigiaRodadaDados(array $processos = [], array $protestos = [], bool $trfFora = false): array
    {
        return array_filter([
            'tjmg_eproc_primeiro_grau' => ['status' => 'sucesso', 'registros' => array_map(fn ($n) => ['processo' => $n, 'classe' => 'Execução', 'distribuicao' => '01/12/2026'], $processos)],
            'trf6_eproc_processos' => $trfFora ? null : ['status' => 'sucesso', 'registros' => []],
            'tjmg_eproc_segundo_grau' => ['status' => 'sucesso', 'registros' => []],
            'trf6_eproc_segundo_grau' => ['status' => 'sucesso', 'registros' => []],
            'protestos' => ['status' => 'sucesso', 'registros' => $protestos],
        ]);
    }

    /** Pedido do vigia já pago, numa etapa; `$comp` sobrepõe a composição. */
    function vigiaPedido(User $dono, string $etapa, array $comp = [], string $status = RelatorioPedido::STATUS_PROCESSANDO): RelatorioPedido
    {
        return RelatorioPedido::create(['user_id' => $dono->id, 'tipo' => 'imovel', 'documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'finalidade' => 'x',
            'status' => $status, 'etapa' => $etapa, 'etapa_iniciada_em' => now(), 'preco_cobrado' => 109.00,
            'composicao' => array_replace_recursive(['preco' => ['emolumento' => 60.0, 'total' => 109.0], 'opcoes' => ['modo' => 'vigia', 'escritura_em' => '2026-12-28',
                'aviso' => ['telefone' => '67999844366'], 'matricula_vespera' => true, 'emolumento_vespera' => 30.0,
                'imovel' => ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'Belo Horizonte', 'uf' => 'MG'],
                'vendedores' => [['documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'nome' => 'MARIA DA SILVA', 'uf' => null]]]], $comp)]);
    }
}

if (! function_exists('vigiaLotesFila')) {
    /** Lotes falsos: cada `abrir` cria um lote fechado com o próximo `resultado_dados` da fila. */
    function vigiaLotesFila(User $dono, array $fila): void
    {
        $lotes = Mockery::mock(LoteRelatorio::class);
        $lotes->shouldReceive('abrir')->andReturnUsing(function (RelatorioPedido $pedido, array $alvo, array $fontes, string $etapa) use (&$fila, $dono) {
            $id = vigiaLote($dono, (array) array_shift($fila), $fontes);
            $l = (array) $pedido->lotes;
            $l[$etapa][] = $id;
            $pedido->update(['lotes' => $l]);

            return ConsultaLote::find($id);
        });
        $lotes->shouldReceive('fechados')->andReturn(true);
        app()->instance(LoteRelatorio::class, $lotes);
    }

    /** Vigia já com a base feita (pelo caminho real do início), a partir dos dados da rodada zero. */
    function vigiaIniciado(User $dono, array $dadosBase, array $opcoes = []): RelatorioPedido
    {
        $lote = vigiaLote($dono, $dadosBase);
        $pedido = vigiaPedido($dono, RelatorioPedido::ETAPA_MONTAGEM, ['opcoes' => $opcoes,
            'pessoas' => [['papel' => 'vendedor', 'indice' => 0, 'nome' => 'MARIA DA SILVA', 'documento' => R2_CPF, 'tipo_pessoa' => 'PF',
                'fontes' => ['MG' => ['tjmg_eproc_primeiro_grau', 'trf6_eproc_processos', 'protestos']], 'lotes' => [$lote]]]]);
        app(ExecutarRelatorioImovel::class)->executar($pedido);

        return $pedido->fresh();
    }

    /** Uma passada do job: abre a rodada; a segunda, com os lotes fechados, apura. */
    function vigiaPassar(RelatorioPedido $pedido, int $vezes = 2): RelatorioPedido
    {
        for ($i = 0; $i < $vezes; $i++) {
            app(ExecutarRelatorioImovel::class)->executar($pedido->fresh());
        }

        return $pedido->fresh();
    }
}

if (! function_exists('vigiaNaVespera')) {
    /** Vigia iniciado em 08/12 com a matrícula do início arquivada e a base de atos com R-3. */
    function vigiaNaVespera(User $dono, array $opcoes = []): RelatorioPedido
    {
        $pedido = vigiaIniciado($dono, vigiaRodadaDados([VIGIA_PROC_A]), $opcoes);
        $inicio = "comprovantes/{$dono->id}/2026/12/matricula-inicio.pdf";
        Storage::disk('local')->put($inicio, '%PDF-1.4 matricula inicio');
        $comp = (array) $pedido->composicao;
        $comp['documento'] = ['path' => $inicio, 'resultado_id' => 1, 'origem' => 'pedido'];
        $comp['vigia']['base']['atos'] = ['R-3' => 'transmissao'];
        $comp['vigia']['vistos']['atos'] = ['R-3' => 'transmissao'];
        $pedido->update(['composicao' => $comp]);

        return $pedido->fresh();
    }

    function vigiaMatriculaDados(User $dono): array
    {
        $path = "comprovantes/{$dono->id}/2026/12/matricula-vespera.pdf";
        Storage::disk('local')->put($path, '%PDF-1.4 matricula vespera');

        return ['registradores_matricula' => ['status_consulta' => 'SUCESSO', 'comprovante_arquivo' => $path]];
    }

    function vigiaSemRequerente(): void
    {
        $sem = Mockery::mock(App\Services\Consultas\Cartorio\DocumentoSemRequerente::class);
        $sem->shouldReceive('paraEntrega')->andReturnUsing(fn ($caminho) => $caminho);
        app()->instance(App\Services\Consultas\Cartorio\DocumentoSemRequerente::class, $sem);
    }
}

const VIGIA_PROC_A = '5001234-56.2026.8.13.0024';
const VIGIA_PROC_B = '5009999-11.2026.8.13.0024';

const VIGIA_FONTES_MG = ['tjmg_eproc_primeiro_grau', 'tjmg_eproc_segundo_grau', 'trf6_eproc_processos', 'trf6_eproc_segundo_grau',
    'protestos', 'cndt', 'certidao_trf', 'registradores_matricula'];

it('vigia consulta só processos do TJ e da Justiça Federal da UF do imóvel e protestos', function () {
    r2Catalogo(VIGIA_FONTES_MG);
    $f = app(ComposicaoImovel::class)->pessoa('vigia', 'PF', 'MG');

    expect(array_keys($f))->toBe(['MG'])
        ->and($f['MG'])->toContain('protestos', 'tjmg_eproc_primeiro_grau', 'trf6_eproc_processos')
        ->and(array_values(array_intersect($f['MG'], ['cndt', 'certidao_trf', 'registradores_matricula'])))->toBe([]);
});

it('mapa do vigia acende só onde há matrícula, processos do TJ e protestos', function () {
    r2Catalogo(VIGIA_FONTES_MG);
    $c = app(ComposicaoImovel::class);
    expect($c->vigiaAcesa('MG'))->toBeTrue()
        ->and($c->mapaVigia()['MG'])->toBe(['acesa' => true]);

    r2Catalogo(array_values(array_diff(VIGIA_FONTES_MG, ['protestos'])));
    expect(app(ComposicaoImovel::class)->vigiaAcesa('MG'))->toBeFalse();
});

if (! function_exists('vigiaCatalogoReal')) {
    /**
     * Catálogo com as fontes REAIS do registro (tribunal, grau, busca por documento, tipo de pessoa) e a lista de
     * disponíveis fixa. Sem `$disponiveis`: matrícula, protestos e todo processo dos mapas do vigia, compartilhado e próprio.
     */
    function vigiaCatalogoReal(?array $disponiveis = null): void
    {
        $disponiveis ??= array_values(array_unique(array_merge(
            ['registradores_matricula', 'protestos'],
            ...array_values(array_map(fn ($tj) => (array) ($tj['processos'] ?? []), (array) config('relatorios.tj'))),
            ...array_values((array) config('relatorios.trf_processos')),
            ...[ComposicaoImovel::chavesProcessosVigia()],
        )));
        app()->instance(App\Services\Advocacia\CatalogoFontesAvulsas::class, new class(app(FonteRegistry::class), $disponiveis) extends App\Services\Advocacia\CatalogoFontesAvulsas
        {
            public function __construct(FonteRegistry $registry, private array $todas)
            {
                parent::__construct($registry);
            }

            public function chavesDisponiveis(?string $tipoPessoa = null, ?int $userId = null): array
            {
                return $this->todas;
            }
        });
    }
}

it('mapa próprio do vigia acende os 27 estados; sem ele, os estados novos apagam', function () {
    vigiaCatalogoReal();
    $acesas = array_keys(array_filter(app(ComposicaoImovel::class)->mapaVigia(), fn ($u) => $u['acesa']));
    expect($acesas)->toBe(App\Services\Relatorios\ComposicaoEssencial::UFS);

    // Só o mapa compartilhado com R1 a R4: os estados que dependem do mapa próprio ficam apagados.
    vigiaCatalogoReal(array_values(array_diff(array_merge(['registradores_matricula', 'protestos'], ...array_values(array_map(
        fn ($tj) => (array) ($tj['processos'] ?? []), (array) config('relatorios.tj')))), ComposicaoImovel::chavesProcessosVigia())));
    $c = app(ComposicaoImovel::class);
    foreach (['AP', 'ES', 'MA', 'MT', 'PA', 'PB', 'PE', 'PI', 'RN', 'RO', 'RR', 'RS'] as $uf) {
        expect($c->vigiaAcesa($uf))->toBeFalse("{$uf} não devia acender sem o mapa próprio");
    }
    expect($c->vigiaAcesa('SP'))->toBeTrue();
});

it('vigia em estado novo: TJ e Justiça Federal da região, PDPJ só onde a fonte própria não cobre o grau para o tipo', function () {
    vigiaCatalogoReal();
    $c = app(ComposicaoImovel::class);

    expect($c->pessoa('vigia', 'PF', 'PE'))->toBe(['PE' => ['tjpe_pje_primeiro_grau', 'tjpe_pje_segundo_grau', 'pdpj_processos_trf5_g1', 'trf5_pje_segundo_grau', 'protestos']])
        ->and($c->pessoa('vigia', 'PJ', 'PE'))->toBe(['PE' => ['tjpe_pje_primeiro_grau', 'tjpe_pje_segundo_grau', 'pdpj_processos_trf5_g1', 'trf5_pje_segundo_grau', 'protestos']])
        ->and($c->pessoa('vigia', 'PF', 'RS'))->toBe(['RS' => ['pdpj_processos_tjrs_g1', 'pdpj_processos_tjrs_g2', 'trf4_processos_primeiro_grau', 'trf4_processos_segundo_grau', 'protestos']])
        ->and($c->pessoa('vigia', 'PF', 'MT'))->toBe(['MT' => ['tjmt_processos_primeiro_grau', 'tjmt_processos_segundo_grau', 'trf1_pje_primeiro_grau', 'pdpj_processos_trf1_g2', 'protestos']]);

    // TJRN: o PJe tem prova só para CNPJ (mascara o CPF). Empresa vai pelo PJe; pessoa física, pelo PDPJ.
    expect($c->pessoa('vigia', 'PJ', 'RN')['RN'])->toBe(['tjrn_pje_primeiro_grau', 'tjrn_pje_segundo_grau', 'pdpj_processos_trf5_g1', 'trf5_pje_segundo_grau', 'protestos'])
        ->and($c->pessoa('vigia', 'PF', 'RN')['RN'])->toBe(['pdpj_processos_tjrn_g1', 'pdpj_processos_tjrn_g2', 'pdpj_processos_trf5_g1', 'trf5_pje_segundo_grau', 'protestos'])
        // TJPB: o PDPJ do 1º grau fica de reserva para empresa; o do 2º grau entra sempre (não há PJe de 2º grau por documento).
        ->and($c->processosVigia('PB', 'PJ'))->toBe(['tjpb_pje_primeiro_grau', 'pdpj_processos_tjpb_g2'])
        ->and($c->processosVigia('PB', 'PF'))->toBe(['pdpj_processos_tjpb_g1', 'pdpj_processos_tjpb_g2']);

    // Fonte própria fora do catálogo: o PDPJ assume o grau dela.
    vigiaCatalogoReal(['registradores_matricula', 'protestos', 'tjrn_pje_segundo_grau', 'pdpj_processos_tjrn_g1', 'pdpj_processos_tjrn_g2']);
    expect(app(ComposicaoImovel::class)->processosVigia('RN', 'PJ'))->toBe(['tjrn_pje_segundo_grau', 'pdpj_processos_tjrn_g1']);
});

it('estado antigo só ganha a Justiça Federal da região; R1 e Posso comprar? não mudam', function () {
    vigiaCatalogoReal();
    $c = app(ComposicaoImovel::class);
    $essencial = app(App\Services\Relatorios\ComposicaoEssencial::class);

    // SP: o TJ de antes e o TRF3 (CNPJ pelo PJe; CPF, sem prova no PJe, pelo PDPJ).
    expect($c->pessoa('vigia', 'PJ', 'SP')['SP'])->toBe([...$essencial->processosDaUf('SP', 'PJ'), 'trf3_pje_primeiro_grau', 'trf3_pje_segundo_grau', 'protestos'])
        ->and($c->pessoa('vigia', 'PF', 'SP')['SP'])->toBe([...$essencial->processosDaUf('SP', 'PF'), 'pdpj_processos_trf3_g1', 'pdpj_processos_trf3_g2', 'protestos'])
        ->and($c->pessoa('vigia', 'PF', 'MG')['MG'])->toBe(['tjmg_eproc_primeiro_grau', 'tjmg_eproc_segundo_grau', 'trf6_eproc_processos', 'trf6_eproc_segundo_grau', 'protestos']);

    // O mapa próprio do vigia não entra no mapa compartilhado: R1 a R4 seguem com o escopo e o preço de antes.
    $proprias = ComposicaoImovel::chavesProcessosVigia();
    foreach (['SP', 'PE', 'RS', 'RN'] as $uf) {
        foreach (['PF', 'PJ'] as $tipo) {
            $r2 = array_merge(...array_values($c->vendedor($tipo, $uf)));
            $r1 = array_merge(...array_values($essencial->principal($tipo, $uf, [$uf])));
            expect(array_intersect($r2, $proprias))->toBe([])
                ->and(array_intersect($r1, $proprias))->toBe([])
                ->and(array_intersect($essencial->processosDaUf($uf, $tipo), $proprias))->toBe([])
                ->and(array_intersect($essencial->processosFederais($uf, $tipo), $proprias))->toBe([]);
        }
    }
});

it('nenhuma fonte do vigia nos 27 estados fica sem custo conhecido, e a rodada custa o protesto', function () {
    vigiaCatalogoReal();
    $c = app(ComposicaoImovel::class);
    $precos = app(App\Services\Relatorios\PrecoRelatorioImovel::class);
    $essencial = app(App\Services\Relatorios\ComposicaoEssencial::class);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    foreach (App\Services\Relatorios\ComposicaoEssencial::UFS as $uf) {
        foreach (['PF', 'PJ'] as $tipo) {
            // Sem custo conhecido, o orçamento recusaria ("custo da fonte não definido").
            $preco = $precos->precificar($dono, [['tipo_pessoa' => $tipo]], $uf, false, 30.0, 'vigia', 9);
            $rodada = App\Services\Relatorios\CustoRelatorio::somar(array_merge(...array_values($c->pessoa('vigia', $tipo, $uf))));
            $antes = App\Services\Relatorios\CustoRelatorio::somar([...$essencial->processosDaUf($uf, $tipo), ...$essencial->processosFederais($uf, $tipo), 'protestos']);
            // O mapa próprio é de fontes a R$ 0, menos o captcha do TJPA (R$ 0,02) e do TJRR (R$ 0,04), só para empresa.
            expect(round($rodada - $antes, 2))->toBe(match (true) {
                $uf === 'PA' && $tipo === 'PJ' => 0.02,
                $uf === 'RR' && $tipo === 'PJ' => 0.04,
                default => 0.0,
            }, "{$tipo} {$uf}")->and($preco['nosso'])->toBeGreaterThanOrEqual($preco['custo_estimado']);
        }
    }
});

it('processo das fontes novas entra pelo número e o PDPJ de TRF é Justiça Federal na cobertura', function () {
    $registry = app(FonteRegistry::class);
    $dados = [];
    $fontes = ['pdpj_processos_tjrs_g1', 'pdpj_processos_trf1_g2', 'tjpe_pje_primeiro_grau', 'tjap_pje_segundo_grau', 'tjmt_processos_primeiro_grau',
        'tjpa_processos_primeiro_grau', 'tjrr_projudi_primeiro_grau', 'tjrn_pje_primeiro_grau', 'tjro_pje_segundo_grau', 'trf1_pje_primeiro_grau',
        'trf2_eproc_rj_primeiro_grau', 'trf3_pje_segundo_grau', 'trf5_pje_segundo_grau'];
    foreach ($fontes as $i => $chave) {
        $numero = sprintf('08%05d-11.2026.8.17.0001', $i);
        $dados += $registry->get($chave)->normalizar(['data' => [['processos' => [['processo' => $numero, 'classe' => 'Execução Fiscal']], 'total_encontrado' => 1]]]);
    }
    $r = app(App\Services\Relatorios\ChavesVigia::class)->processos($dados, [...$fontes, 'protestos']);
    expect($r['nao_responderam'])->toBe([])
        ->and(array_column($r['chaves'], 'fonte'))->toBe($fontes);

    $leitor = app(App\Services\Relatorios\LeitorResultados::class);
    expect($leitor->grupoDe('tjpe_pje_primeiro_grau'))->toBe('processos')->and($leitor->grupoDe('pdpj_processos_trf3_g1'))->toBe('processos');

    // PDF e alerta: toda fonte do mapa próprio tem nome legível (o "não conferida" do PDF) e órgão (a marca).
    foreach (ComposicaoImovel::chavesProcessosVigia() as $chave) {
        expect(config("consultas.fonte_nome.{$chave}"))->toBeString()->not->toBeEmpty()
            ->and(config("orgaos.por_fonte.{$chave}"))->toBeString()->not->toBeEmpty();
    }

    vigiaCatalogoReal();
    $plano = app(App\Services\Relatorios\CoberturaRelatorio::class)->planejar('imovel', 'PF', ['PE'], 'PE', R2_CPF, ['modo' => 'vigia',
        'imovel' => ['uf' => 'PE'], 'vendedores' => [['documento' => R2_CPF, 'tipo_pessoa' => 'PF']]]);
    expect(array_column($plano['blocos'], 'fontes', 'rotulo'))->toBe([
        'Vendedor 1 Justiça estadual PE' => ['tjpe_pje_primeiro_grau', 'tjpe_pje_segundo_grau'],
        'Vendedor 1 Justiça federal' => ['pdpj_processos_trf5_g1', 'trf5_pje_segundo_grau'],
        'Vendedor 1 Protestos' => ['protestos'],
    ]);
});

it('orça o vigia: 49 + 19 por vendedor extra + as duas matrículas', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    r2Catalogo(VIGIA_FONTES_MG);
    vigiaMatricula(30.00);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);

    $orc = app(PedidoRelatorioImovel::class)->orcar($dono, vigiaDados('2026-12-28', [
        'vendedores' => [['documento' => R2_CPF, 'nome' => 'MARIA DA SILVA'], ['documento' => R2_CPF2, 'nome' => 'JOSE DA SILVA']],
        'aviso' => ['telefone' => '(67) 99984-4366'],
    ]));

    expect($orc['preco']['nosso'])->toBe(68.0)
        ->and($orc['preco']['emolumento'])->toBe(60.0)
        ->and($orc['matricula_vespera'])->toBeTrue()
        ->and($orc['emolumento_vespera'])->toBe(30.0)
        ->and($orc['escritura_em'])->toBe('2026-12-28')
        ->and($orc['aviso'])->toBe(['telefone' => '67999844366']);
});

it('escritura a menos de 7 dias da véspera cobra uma matrícula só', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    r2Catalogo(VIGIA_FONTES_MG);
    vigiaMatricula(30.00);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);

    $orc = app(PedidoRelatorioImovel::class)->orcar($dono, vigiaDados('2026-12-13', ['aviso' => ['telefone' => '123']]));

    expect($orc['preco']['emolumento'])->toBe(30.0)
        ->and($orc['matricula_vespera'])->toBeFalse()
        ->and($orc['emolumento_vespera'])->toBe(0.0)
        ->and($orc['aviso'])->toBe(['telefone' => null]);
});

it('recusa data fora da janela e estado apagado, antes de qualquer débito', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    r2Catalogo(VIGIA_FONTES_MG);
    vigiaMatricula(30.00);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);
    $pedidos = app(PedidoRelatorioImovel::class);

    foreach (['2026-12-10', '2027-02-07', 'amanhã', null] as $data) {
        expect(fn () => $pedidos->abrir($dono, $dono, vigiaDados((string) $data)))
            ->toThrow(RuntimeException::class, 'A data da escritura precisa estar entre 11/12/2026 e 06/02/2027.');
    }
    $sp = vigiaDados('2026-12-28', ['imovel' => ['matricula' => '1', 'cartorio' => '1', 'municipio' => 'São Paulo', 'uf' => 'SP']]);
    expect(fn () => $pedidos->abrir($dono, $dono, $sp))->toThrow(RuntimeException::class, 'Ainda não vigiamos imóveis neste estado.');
    expect((float) $dono->fresh()->credits)->toBe(500.0)->and(RelatorioPedido::count())->toBe(0);
});

it('abre o vigia uma vez: mesmo imóvel, vendedor e modo devolvem o pedido aberto', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    Bus::fake([GerarRelatorioJob::class]);
    r2Catalogo(VIGIA_FONTES_MG);
    vigiaMatricula(30.00);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);
    $pedidos = app(PedidoRelatorioImovel::class);

    $a = $pedidos->abrir($dono, $dono, vigiaDados('2026-12-28', ['aviso' => ['telefone' => '67999844366']]));
    $b = $pedidos->abrir($dono, $dono, vigiaDados('2026-12-28'));

    expect($b->id)->toBe($a->id)
        ->and((float) $dono->fresh()->credits)->toBe(391.0)
        ->and($a->finalidade)->toBe(config('relatorios.imovel.finalidade_vigia'))
        ->and(data_get($a->composicao, 'opcoes'))->toMatchArray(['modo' => 'vigia', 'escritura_em' => '2026-12-28',
            'aviso' => ['telefone' => '67999844366'], 'matricula_vespera' => true, 'emolumento_vespera' => 30.0]);
    Bus::assertDispatchedTimes(GerarRelatorioJob::class, 1);
});

it('início: matrícula, leitura e rodada zero viram a base e o pedido fica vigiando', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    r2Catalogo(VIGIA_FONTES_MG);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $leitura = MatriculaLeitura::create(['user_id' => $dono->id, 'account_id' => app(App\Services\Accounts\AccountService::class)->ensureForOwner($dono)->account_id, 'status' => MatriculaLeitura::STATUS_CONCLUIDA, 'arquivo_path' => 'x.pdf', 'arquivo_sha256' => str_repeat('a', 64),
        'leitura' => ['cadeia' => [['ato' => 'R-3']], 'onus_vigentes' => [], 'onus_cancelados' => []]]);
    $lote = vigiaLote($dono, vigiaRodadaDados(['5001234-56.2026.8.13.0024'], [['uf' => 'MG', 'cidade' => 'Belo Horizonte', 'data_protesto' => '2026-11-30', 'valor_protestado' => 100]], trfFora: true));
    $pedido = vigiaPedido($dono, RelatorioPedido::ETAPA_MONTAGEM, ['leitura_id' => $leitura->id,
        'pessoas' => [['papel' => 'vendedor', 'indice' => 0, 'nome' => 'MARIA DA SILVA', 'documento' => R2_CPF, 'tipo_pessoa' => 'PF',
            'fontes' => ['MG' => ['tjmg_eproc_primeiro_grau', 'trf6_eproc_processos', 'protestos']], 'lotes' => [$lote]]]]);

    app(ExecutarRelatorioImovel::class)->executar($pedido);

    $pedido->refresh();
    $v = (array) data_get($pedido->composicao, 'vigia');
    expect($pedido->status)->toBe(RelatorioPedido::STATUS_VIGIANDO)
        ->and($pedido->etapa)->toBe(RelatorioPedido::ETAPA_VIGIA)
        ->and($pedido->aberto())->toBeTrue()
        ->and(array_keys($v['base']['vendedores'][0]['processos']))->toBe(['50012345620268130024'])
        ->and($v['base']['vendedores'][0]['protestos'])->toHaveCount(1)
        ->and($v['base']['atos'])->toBe(['R-3' => 'transmissao'])
        ->and($v['vistos'])->toBe($v['base'])
        ->and($v['alertas'])->toBe([])
        ->and($v['rodadas'][0])->toMatchArray(['n' => 0, 'situacao' => 'base', 'nao_conferidas' => ['trf6_eproc_processos']])
        ->and($v['escritura_em'])->toBe('2026-12-28')
        ->and(CarbonImmutable::parse($v['vespera_em'])->setTimezone('America/Sao_Paulo')->format('Y-m-d H:i'))->toBe('2026-12-24 07:00')
        ->and(CarbonImmutable::parse($v['proxima_rodada'])->toDateString())->toBe('2026-12-15');
});

it('pedido vigiando segue com o vigia no job, e a falha do job não devolve o que já foi feito', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = vigiaPedido($dono, RelatorioPedido::ETAPA_VIGIA, ['vigia' => ['alertas' => []]], RelatorioPedido::STATUS_VIGIANDO);
    $vigia = Mockery::mock(App\Services\Relatorios\VigiaImovel::class);
    $vigia->shouldReceive('andar')->once();
    app()->instance(App\Services\Relatorios\VigiaImovel::class, $vigia);

    app()->call([new GerarRelatorioJob($pedido->id), 'handle']);
    (new GerarRelatorioJob($pedido->id))->failed(new RuntimeException('x'));

    expect($pedido->fresh()->status)->toBe(RelatorioPedido::STATUS_VIGIANDO)
        ->and((float) $dono->fresh()->credits)->toBe(0.0);
});

it('processo que não estava na base vira um alerta, e só um', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    Bus::fake([EnviarAvisoWhatsappJob::class, GerarRelatorioJob::class]);
    r2Catalogo(VIGIA_FONTES_MG);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = vigiaIniciado($dono, vigiaRodadaDados([VIGIA_PROC_A]), ['escritura_em' => '2027-01-29']);

    vigiaLotesFila($dono, [vigiaRodadaDados([VIGIA_PROC_A, VIGIA_PROC_B]), vigiaRodadaDados([VIGIA_PROC_A, VIGIA_PROC_B])]);
    $this->travelTo(CarbonImmutable::parse('2026-12-15 13:01'));
    $pedido = vigiaPassar($pedido);

    $v = (array) data_get($pedido->composicao, 'vigia');
    expect($v['alertas'])->toHaveCount(1)
        ->and($v['alertas'][0])->toMatchArray(['id' => 'a1', 'tipo' => 'processo', 'vendedor' => 'MARIA DA SILVA'])
        ->and($v['alertas'][0]['texto'])->toContain('não aparecia na primeira consulta', VIGIA_PROC_B, '01/12/2026')
        ->and($v['alertas'][0]['texto'])->not->toContain(R2_CPF)->not->toContain('—')
        ->and($v['rodadas'][1])->toMatchArray(['n' => 1, 'situacao' => 'ok', 'nao_conferidas' => []])
        ->and(CarbonImmutable::parse($v['proxima_rodada'])->toDateString())->toBe('2026-12-22')
        ->and($pedido->status)->toBe(RelatorioPedido::STATUS_VIGIANDO);
    Bus::assertDispatchedTimes(EnviarAvisoWhatsappJob::class, 1);
    Bus::assertDispatched(EnviarAvisoWhatsappJob::class, fn ($j) => $j->aviso->chave === 'vigia-'.$pedido->id.'-a1'
        && $j->telefone === '67999844366' && $j->userId === $dono->id && ! str_contains($j->aviso->texto, R2_CPF));

    // A semana seguinte traz os mesmos: nada novo, nenhum WhatsApp a mais.
    $this->travelTo(CarbonImmutable::parse('2026-12-22 13:01'));
    $pedido = vigiaPassar($pedido);
    expect(data_get($pedido->composicao, 'vigia.alertas'))->toHaveCount(1);
    Bus::assertDispatchedTimes(EnviarAvisoWhatsappJob::class, 1);
});

it('fonte fora da rodada: sem alerta, não conferida, repete amanhã até 2 vezes', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    Bus::fake([EnviarAvisoWhatsappJob::class, GerarRelatorioJob::class]);
    r2Catalogo(VIGIA_FONTES_MG);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = vigiaIniciado($dono, vigiaRodadaDados([VIGIA_PROC_A]), ['escritura_em' => '2027-01-29']);

    vigiaLotesFila($dono, array_fill(0, 3, vigiaRodadaDados([VIGIA_PROC_A], trfFora: true)));
    $this->travelTo(CarbonImmutable::parse('2026-12-15 13:01'));
    $pedido = vigiaPassar($pedido);
    $v = (array) data_get($pedido->composicao, 'vigia');
    expect($v['alertas'])->toBe([])
        ->and(end($v['rodadas']))->toMatchArray(['situacao' => 'parcial', 'nao_conferidas' => ['trf6_eproc_processos']])
        ->and($v['tentativas'])->toBe(1)
        ->and(CarbonImmutable::parse($v['proxima_rodada'])->setTimezone('America/Sao_Paulo')->format('Y-m-d H:i'))->toBe('2026-12-16 07:00');

    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:01'));
    $pedido = vigiaPassar($pedido);
    expect(data_get($pedido->composicao, 'vigia.tentativas'))->toBe(2);

    // Esgotadas as repetições, volta à semana normal.
    $this->travelTo(CarbonImmutable::parse('2026-12-17 10:01'));
    $pedido = vigiaPassar($pedido);
    $v = (array) data_get($pedido->composicao, 'vigia');
    expect($v['tentativas'])->toBe(0)->and(CarbonImmutable::parse($v['proxima_rodada'])->toDateString())->toBe('2026-12-24')
        ->and($v['alertas'])->toBe([]);
    Bus::assertNotDispatched(EnviarAvisoWhatsappJob::class);
});

it('protesto novo e aumento de quantidade num cartório viram alerta; sem celular, sem WhatsApp', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    Bus::fake([EnviarAvisoWhatsappJob::class, GerarRelatorioJob::class]);
    r2Catalogo(VIGIA_FONTES_MG);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $p1 = ['uf' => 'MG', 'cidade' => 'Belo Horizonte', 'data_protesto' => '2026-11-30', 'valor_protestado' => 100];
    $p2 = ['uf' => 'MG', 'cidade' => 'Contagem', 'data_protesto' => '2026-12-12', 'valor_protestado' => 2500.75];
    $pedido = vigiaIniciado($dono, vigiaRodadaDados([], [$p1]), ['aviso' => ['telefone' => null]]);

    vigiaLotesFila($dono, [vigiaRodadaDados([], [$p1, $p2])]);
    $this->travelTo(CarbonImmutable::parse('2026-12-15 13:01'));
    $pedido = vigiaPassar($pedido);
    $alertas = (array) data_get($pedido->composicao, 'vigia.alertas');
    expect($alertas)->toHaveCount(1)->and($alertas[0]['tipo'])->toBe('protesto')
        ->and($alertas[0]['texto'])->toContain('Contagem/MG', 'R$ 2.500,75', '12/12/2026');
    Bus::assertNotDispatched(EnviarAvisoWhatsappJob::class);

    // Só cartórios (sem datas): quantidade que sobe é protesto novo.
    $cart = fn (int $q) => ['tjmg_eproc_primeiro_grau' => ['status' => 'sucesso', 'registros' => []], 'trf6_eproc_processos' => ['status' => 'sucesso', 'registros' => []],
        'tjmg_eproc_segundo_grau' => ['status' => 'sucesso', 'registros' => []], 'trf6_eproc_segundo_grau' => ['status' => 'sucesso', 'registros' => []],
        'protestos' => ['status' => 'sucesso', 'cartorios' => [['uf' => 'SP', 'cidade' => 'Campinas', 'quantidade' => $q]]]];
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    $outro = vigiaIniciado($dono, $cart(1));
    vigiaLotesFila($dono, [$cart(2)]);
    $this->travelTo(CarbonImmutable::parse('2026-12-15 13:01'));
    $outro = vigiaPassar($outro);
    expect(data_get($outro->composicao, 'vigia.alertas.0.texto'))->toContain('Campinas/SP', '2');
});

it('relatorios:vigiar acorda só o que venceu', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 13:01'));
    Bus::fake([GerarRelatorioJob::class]);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $vigia = fn (string $proxima) => ['vigia' => ['proxima_rodada' => $proxima, 'vespera_em' => '2026-12-24T10:00:00+00:00', 'alertas' => []]];
    $vencido = vigiaPedido($dono, RelatorioPedido::ETAPA_VIGIA, $vigia('2026-12-15T13:00:00+00:00'), RelatorioPedido::STATUS_VIGIANDO);
    vigiaPedido($dono, RelatorioPedido::ETAPA_VIGIA, $vigia('2026-12-22T13:00:00+00:00'), RelatorioPedido::STATUS_VIGIANDO);
    vigiaPedido($dono, RelatorioPedido::ETAPA_VIGIA, $vigia('2026-12-15T13:00:00+00:00'), RelatorioPedido::STATUS_PRONTO);

    $this->artisan('relatorios:vigiar')->assertSuccessful();

    Bus::assertDispatchedTimes(GerarRelatorioJob::class, 1);
    Bus::assertDispatched(GerarRelatorioJob::class, fn ($j) => $j->pedidoId === $vencido->id);
});

// ── Task 5: véspera e relatório final ───────────────────────────────────────────────────────

it('véspera com 7 dias de folga: pede a matrícula, ato novo vira alerta, PDF final pronto', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    Storage::fake('local');
    Bus::fake([EnviarAvisoWhatsappJob::class, GerarRelatorioJob::class]);
    r2Catalogo(VIGIA_FONTES_MG);
    vigiaMatricula(30.00);
    vigiaSemRequerente();
    r2Leitor('concluida', ['proprietarios_atuais' => [], 'cadeia' => [['ato' => 'R-3'], ['ato' => 'R-4']],
        'onus_vigentes' => [['ato' => 'AV-5']], 'onus_cancelados' => []]);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = vigiaNaVespera($dono);

    vigiaLotesFila($dono, [vigiaRodadaDados([VIGIA_PROC_A]), vigiaMatriculaDados($dono)]);
    $this->travelTo(CarbonImmutable::parse('2026-12-24 10:01'));
    $pedido = vigiaPassar($pedido, 8);

    $v = (array) data_get($pedido->composicao, 'vigia');
    $matricula = array_values(array_filter($v['alertas'], fn ($a) => $a['tipo'] === 'matricula'));
    expect($pedido->status)->toBe(RelatorioPedido::STATUS_PRONTO)
        ->and($pedido->arquivo_path)->toContain('vigia-escritura-')
        ->and(Storage::disk('local')->exists($pedido->arquivo_path))->toBeTrue()
        ->and(array_column($matricula, 'texto'))->toBe(['Matrícula: ato novo R-4 (transmissão) desde a primeira consulta.', 'Matrícula: ato novo AV-5 (ônus) desde a primeira consulta.'])
        ->and($v['matricula']['situacao'])->toBe('ok')
        ->and(end($v['rodadas']))->toMatchArray(['final' => true, 'situacao' => 'ok'])
        ->and(data_get($pedido->achados, 'vigia.alertas'))->toHaveCount(2)
        ->and((float) $dono->fresh()->credits)->toBe(0.0);
    Bus::assertDispatched(EnviarAvisoWhatsappJob::class, fn ($j) => $j->aviso->chave === 'vigia-'.$pedido->id.'-final' && $j->aviso->arquivoPath === $pedido->arquivo_path);
});

it('sem folga de 7 dias: nenhuma matrícula na véspera, o relatório diz que vale a do início', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    Storage::fake('local');
    Bus::fake([EnviarAvisoWhatsappJob::class, GerarRelatorioJob::class]);
    r2Catalogo(VIGIA_FONTES_MG);
    vigiaMatricula(30.00);
    vigiaSemRequerente();
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = vigiaNaVespera($dono, ['escritura_em' => '2026-12-14', 'matricula_vespera' => false, 'emolumento_vespera' => 0.0]);

    vigiaLotesFila($dono, [vigiaRodadaDados([VIGIA_PROC_A])]);
    $this->travelTo(CarbonImmutable::parse('2026-12-11 10:01'));
    $pedido = vigiaPassar($pedido, 6);

    expect($pedido->status)->toBe(RelatorioPedido::STATUS_PRONTO)
        ->and(array_keys((array) $pedido->lotes))->not->toContain('vigia-matricula')
        ->and(data_get($pedido->composicao, 'vigia.matricula.situacao'))->toBe('sem_vespera')
        ->and(app(MontarRelatorioVigia::class)->dados($pedido)['matricula']['texto'])->toContain('vale a matrícula do início');
});

it('matrícula da véspera bloqueada por pedido vigente devolve o emolumento dela', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    Storage::fake('local');
    Bus::fake([EnviarAvisoWhatsappJob::class, GerarRelatorioJob::class]);
    r2Catalogo(VIGIA_FONTES_MG);
    vigiaMatricula(30.00, ['Esta matrícula já foi pedida nesta plataforma em 20/12/2026.']);
    vigiaSemRequerente();
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = vigiaNaVespera($dono);

    vigiaLotesFila($dono, [vigiaRodadaDados([VIGIA_PROC_A])]);
    $this->travelTo(CarbonImmutable::parse('2026-12-24 10:01'));
    $pedido = vigiaPassar($pedido, 6);

    expect($pedido->status)->toBe(RelatorioPedido::STATUS_PRONTO)
        ->and(data_get($pedido->composicao, 'vigia.matricula.situacao'))->toBe('bloqueada')
        ->and((float) $dono->fresh()->credits)->toBe(30.0)
        ->and($pedido->devolvidoCartorio())->toBe(30.0)
        ->and(app(MontarRelatorioVigia::class)->dados($pedido)['matricula']['texto'])->toContain('voltou ao seu saldo');
});

it('cotação da véspera menor devolve a diferença', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    Storage::fake('local');
    Bus::fake([EnviarAvisoWhatsappJob::class, GerarRelatorioJob::class]);
    r2Catalogo(VIGIA_FONTES_MG);
    vigiaMatricula(27.50);
    vigiaSemRequerente();
    r2Leitor('concluida', ['proprietarios_atuais' => [], 'cadeia' => [['ato' => 'R-3']], 'onus_vigentes' => [], 'onus_cancelados' => []]);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = vigiaNaVespera($dono);

    vigiaLotesFila($dono, [vigiaRodadaDados([VIGIA_PROC_A]), vigiaMatriculaDados($dono)]);
    $this->travelTo(CarbonImmutable::parse('2026-12-24 10:01'));
    $pedido = vigiaPassar($pedido, 8);

    expect($pedido->status)->toBe(RelatorioPedido::STATUS_PRONTO)
        ->and((float) $dono->fresh()->credits)->toBe(2.5)
        ->and(data_get($pedido->composicao, 'vigia.alertas'))->toBe([]);
});

it('suporte cancela antes da véspera: emolumento da véspera volta e sai o PDF do que houve', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    Storage::fake('local');
    Bus::fake([EnviarAvisoWhatsappJob::class, GerarRelatorioJob::class]);
    r2Catalogo(VIGIA_FONTES_MG);
    vigiaSemRequerente();
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = vigiaNaVespera($dono);

    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00'));
    $this->artisan('relatorios:vigia', ['pedido' => $pedido->id, '--cancelar' => true])->assertSuccessful();

    $pedido->refresh();
    expect($pedido->status)->toBe(RelatorioPedido::STATUS_PRONTO)
        ->and(data_get($pedido->composicao, 'vigia.encerrado_em'))->not->toBeNull()
        ->and((float) $dono->fresh()->credits)->toBe(30.0)
        ->and(app(MontarRelatorioVigia::class)->dados($pedido)['matricula']['texto'])->toContain('encerrado antes da véspera');
});

it('suporte troca a data para perto demais: a matrícula da véspera sai do plano e o emolumento volta', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    Storage::fake('local');
    Bus::fake([EnviarAvisoWhatsappJob::class, GerarRelatorioJob::class]);
    r2Catalogo(VIGIA_FONTES_MG);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = vigiaNaVespera($dono);

    $this->travelTo(CarbonImmutable::parse('2026-12-09 12:00'));
    $this->artisan('relatorios:vigia', ['pedido' => $pedido->id, '--escritura' => '2026-12-14'])->assertSuccessful();

    $pedido->refresh();
    $v = (array) data_get($pedido->composicao, 'vigia');
    expect($v['escritura_em'])->toBe('2026-12-14')
        ->and(data_get($pedido->composicao, 'opcoes.escritura_em'))->toBe('2026-12-14')
        ->and(data_get($pedido->composicao, 'opcoes.matricula_vespera'))->toBeFalse()
        ->and(CarbonImmutable::parse($v['vespera_em'])->setTimezone('America/Sao_Paulo')->format('Y-m-d H:i'))->toBe('2026-12-11 07:00')
        ->and($v['proxima_rodada'])->toBeNull()
        ->and((float) $dono->fresh()->credits)->toBe(30.0)
        ->and($pedido->status)->toBe(RelatorioPedido::STATUS_VIGIANDO);
});

it('os lotes das rodadas contam como lotes do pedido', function () {
    $pedido = new RelatorioPedido(['lotes' => ['processos' => [3], 'vigia-r1' => [7], 'vigia-final' => [9], 'vigia-matricula' => [11]]]);
    expect($pedido->todosLotes())->toBe([3, 7, 9, 11]);
});

it('rodada final feita sem a matrícula da véspera resolvida: pede a matrícula antes do PDF', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    Storage::fake('local');
    Bus::fake([EnviarAvisoWhatsappJob::class, GerarRelatorioJob::class]);
    r2Catalogo(VIGIA_FONTES_MG);
    vigiaMatricula(30.00);
    vigiaSemRequerente();
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = vigiaNaVespera($dono);
    // A rodada final já apurada, e a abertura da matrícula caiu no meio (exceção depois da rodada).
    $comp = (array) $pedido->composicao;
    $comp['vigia']['rodadas'][] = ['n' => 1, 'data' => '2026-12-24T10:01:00+00:00', 'situacao' => 'ok', 'nao_conferidas' => [], 'final' => true];
    $pedido->update(['composicao' => $comp]);

    vigiaLotesFila($dono, [vigiaMatriculaDados($dono)]);
    $this->travelTo(CarbonImmutable::parse('2026-12-24 10:30'));
    $pedido = vigiaPassar($pedido, 1);

    expect($pedido->status)->toBe(RelatorioPedido::STATUS_VIGIANDO)
        ->and(data_get($pedido->composicao, 'vigia.matricula.situacao'))->toBe('pedida')
        ->and($pedido->lotesDa('vigia-matricula'))->toHaveCount(1);
});

/*
 * Pessoas da matrícula no Vigia (14/12/2026, decisão do Felipe): os achados no começo e na véspera; o
 * processo da penhora toda semana.
 */
const VIGIA_CONJUGE = '39053344705';
const VIGIA_ONUS = '00012345620198130024';

if (! function_exists('vigiaComAchados')) {
    function vigiaProcessoOnus(array $sobrepor = []): array
    {
        return array_replace(['numero' => VIGIA_ONUS, 'tribunal' => '8.13', 'consultado' => true, 'motivo' => null, 'classe' => 'Execução',
            'situacao' => 'em_andamento', 'valor' => null, 'partes' => [], 'ultima_movimentacao' => ['data' => '2026-11-02', 'texto' => 'Juntada de petição'],
            'ato' => 'Av.5', 'tipo_onus' => 'penhora', 'credor' => 'BANCO X'], $sobrepor);
    }

    /** Vigia iniciado com o cônjuge achado (base dele em `$dadosAchado`) e a penhora do Av.5 lida no TJMG. */
    function vigiaComAchados(User $dono, array $opcoes = [], array $dadosAchado = []): RelatorioPedido
    {
        $loteV = vigiaLote($dono, vigiaRodadaDados([VIGIA_PROC_A]));
        $loteA = vigiaLote($dono, $dadosAchado ?: vigiaRodadaDados());
        $fontes = ['MG' => ['tjmg_eproc_primeiro_grau', 'trf6_eproc_processos', 'protestos']];
        $pedido = vigiaPedido($dono, RelatorioPedido::ETAPA_MONTAGEM, ['opcoes' => $opcoes,
            'pessoas' => [
                ['papel' => 'vendedor', 'origem' => 'informado', 'indice' => 0, 'nome' => 'MARIA DA SILVA', 'documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'fontes' => $fontes, 'lotes' => [$loteV]],
                ['papel' => 'conjuge', 'origem' => 'matricula', 'vinculo' => 'cônjuge de MARIA DA SILVA', 'ato' => 'R.4', 'nome' => 'JOAO PRADO', 'documento' => VIGIA_CONJUGE,
                    'tipo_pessoa' => 'PF', 'fontes' => $fontes, 'lotes' => [$loteA]],
            ],
            'pessoas_fora' => [['nome' => 'ANA SEM CPF', 'documento' => null, 'papel' => 'co_dono', 'vinculo' => 'também é dono', 'motivo' => 'sem_documento']],
            'processos_onus' => [vigiaProcessoOnus()], 'processos_onus_status' => 'pronto']);
        app(ExecutarRelatorioImovel::class)->executar($pedido);

        return $pedido->fresh();
    }

    /** O processo do ônus lido de novo na rodada devolve `$resposta`. */
    function vigiaProcessoResponde(array $resposta): void
    {
        $processos = Mockery::mock(App\Services\Relatorios\ProcessoDoOnus::class);
        $processos->shouldReceive('consultar')->andReturn($resposta);
        app()->instance(App\Services\Relatorios\ProcessoDoOnus::class, $processos);
    }

    function vigiaRespostaOnus(array $sobrepor = []): array
    {
        return array_diff_key(vigiaProcessoOnus($sobrepor), ['ato' => 1, 'tipo_onus' => 1, 'credor' => 1]);
    }
}

it('início guarda na base os achados (por CPF) e os processos dos ônus (por número)', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    r2Catalogo(VIGIA_FONTES_MG);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);

    $pedido = vigiaComAchados($dono, [], vigiaRodadaDados([VIGIA_PROC_B]));
    $v = (array) data_get($pedido->composicao, 'vigia');

    expect(array_keys($v['base']['achados'][VIGIA_CONJUGE]['processos']))->toBe([preg_replace('/\D/', '', VIGIA_PROC_B)])
        ->and($v['base']['achados'][VIGIA_CONJUGE]['rotulo'])->toBe('JOAO PRADO, cônjuge de MARIA DA SILVA')
        ->and($v['base']['processos_onus'][VIGIA_ONUS])->toMatchArray(['situacao' => 'em_andamento', 'ultima_movimentacao' => ['data' => '2026-11-02', 'texto' => 'Juntada de petição']])
        ->and(array_column($v['pessoas_matricula'], 'documento'))->toBe([VIGIA_CONJUGE])
        ->and($v['vistos'])->toBe($v['base'])
        ->and($v['alertas'])->toBe([]);
});

it('rodada semanal relê só o processo da penhora; movimentação nova vira alerta e o cônjuge não é consultado', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    Bus::fake([EnviarAvisoWhatsappJob::class, GerarRelatorioJob::class]);
    r2Catalogo(VIGIA_FONTES_MG);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = vigiaComAchados($dono, ['escritura_em' => '2027-01-29']);
    vigiaProcessoResponde(vigiaRespostaOnus(['ultima_movimentacao' => ['data' => '2026-12-10', 'texto' => 'Decisão interlocutória']]));

    vigiaLotesFila($dono, [vigiaRodadaDados([VIGIA_PROC_A])]);
    $this->travelTo(CarbonImmutable::parse('2026-12-15 13:01'));
    $pedido = vigiaPassar($pedido);
    $v = (array) data_get($pedido->composicao, 'vigia');

    expect($pedido->lotesDa('vigia-r1'))->toHaveCount(1)
        ->and($v['alertas'])->toHaveCount(1)
        ->and($v['alertas'][0]['tipo'])->toBe('processo_onus_andou')
        ->and($v['alertas'][0]['texto'])->toBe('Processo da penhora (Av.5), nº 0001234-56.2019.8.13.0024: movimentação nova em 10/12/2026: Decisão interlocutória.')
        ->and($v['vistos']['processos_onus'][VIGIA_ONUS]['ultima_movimentacao']['texto'])->toBe('Decisão interlocutória')
        ->and($v['rodadas'][1])->toMatchArray(['n' => 1, 'situacao' => 'ok']);
    Bus::assertDispatchedTimes(EnviarAvisoWhatsappJob::class, 1);
});

it('processo da penhora arquivado vira alerta pedindo a baixa no cartório', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    Bus::fake([EnviarAvisoWhatsappJob::class, GerarRelatorioJob::class]);
    r2Catalogo(VIGIA_FONTES_MG);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = vigiaComAchados($dono, ['escritura_em' => '2027-01-29']);
    vigiaProcessoResponde(vigiaRespostaOnus(['situacao' => 'arquivado', 'ultima_movimentacao' => ['data' => '2026-12-11', 'texto' => 'Arquivado Definitivamente']]));

    vigiaLotesFila($dono, [vigiaRodadaDados([VIGIA_PROC_A])]);
    $this->travelTo(CarbonImmutable::parse('2026-12-15 13:01'));
    $v = (array) data_get(vigiaPassar($pedido)->composicao, 'vigia');

    expect($v['alertas'])->toHaveCount(1)
        ->and($v['alertas'][0]['tipo'])->toBe('processo_onus_arquivado')
        ->and($v['alertas'][0]['texto'])->toBe('Processo da penhora (Av.5), nº 0001234-56.2019.8.13.0024: foi arquivado. A penhora continua na matrícula até a baixa no cartório: peça a baixa antes da escritura.')
        ->and($v['alertas'][0]['texto'])->not->toContain('—');
});

it('processo sem resposta não vira alerta nem faz a rodada repetir', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    Bus::fake([EnviarAvisoWhatsappJob::class, GerarRelatorioJob::class]);
    r2Catalogo(VIGIA_FONTES_MG);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = vigiaComAchados($dono, ['escritura_em' => '2027-01-29']);
    vigiaProcessoResponde(vigiaRespostaOnus(['consultado' => false, 'motivo' => 'sem_resposta', 'situacao' => null, 'ultima_movimentacao' => null]));

    vigiaLotesFila($dono, [vigiaRodadaDados([VIGIA_PROC_A])]);
    $this->travelTo(CarbonImmutable::parse('2026-12-15 13:01'));
    $v = (array) data_get(vigiaPassar($pedido)->composicao, 'vigia');

    expect($v['alertas'])->toBe([])
        ->and($v['rodadas'][1])->toMatchArray(['situacao' => 'ok', 'nao_conferidas' => []])
        ->and(CarbonImmutable::parse($v['proxima_rodada'])->toDateString())->toBe('2026-12-22')
        ->and($v['vistos']['processos_onus'][VIGIA_ONUS]['ultima_movimentacao']['texto'])->toBe('Juntada de petição');
});

it('processo que não volta em 20 minutos sai sem resposta e a rodada fecha', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    Bus::fake([EnviarAvisoWhatsappJob::class, GerarRelatorioJob::class, App\Jobs\Relatorios\ConsultarProcessosOnusJob::class]);
    r2Catalogo(VIGIA_FONTES_MG);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = vigiaComAchados($dono, ['escritura_em' => '2027-01-29']);

    vigiaLotesFila($dono, [vigiaRodadaDados([VIGIA_PROC_A])]);
    $this->travelTo(CarbonImmutable::parse('2026-12-15 13:01'));
    $pedido = vigiaPassar($pedido);
    expect(data_get($pedido->composicao, 'vigia.aberta'))->not->toBeNull();
    Bus::assertDispatched(App\Jobs\Relatorios\ConsultarProcessosOnusJob::class, fn ($j) => $j->caminho === 'vigia.aberta.processos_onus');

    $this->travelTo(CarbonImmutable::parse('2026-12-15 13:22'));
    $v = (array) data_get(vigiaPassar($pedido, 1)->composicao, 'vigia');

    expect($v)->not->toHaveKey('aberta')
        ->and($v['alertas'])->toBe([])
        ->and($v['rodadas'])->toHaveCount(2);
});

it('véspera consulta o cônjuge de novo; processo novo dele vira alerta com o vínculo', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    Bus::fake([EnviarAvisoWhatsappJob::class, GerarRelatorioJob::class]);
    r2Catalogo(VIGIA_FONTES_MG);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = vigiaComAchados($dono, ['matricula_vespera' => false]);
    vigiaProcessoResponde(vigiaRespostaOnus());

    vigiaLotesFila($dono, [vigiaRodadaDados([VIGIA_PROC_A]), vigiaRodadaDados([VIGIA_PROC_B])]);
    // Véspera às 7h de Brasília (10h UTC, o relógio do Laravel).
    $this->travelTo(CarbonImmutable::parse('2026-12-24 10:05'));
    $pedido = vigiaPassar($pedido);
    $v = (array) data_get($pedido->composicao, 'vigia');

    expect($pedido->lotesDa('vigia-final'))->toHaveCount(2)
        ->and($v['alertas'])->toHaveCount(1)
        ->and($v['alertas'][0])->toMatchArray(['tipo' => 'processo', 'vendedor' => 'JOAO PRADO, cônjuge de MARIA DA SILVA'])
        ->and($v['alertas'][0]['texto'])->toContain('JOAO PRADO, cônjuge de MARIA DA SILVA: processo que não aparecia na primeira consulta', VIGIA_PROC_B)
        ->and($v['alertas'][0]['texto'])->not->toContain(VIGIA_CONJUGE);
});

it('vigia aberto antes da mudança (base sem achados nem processos) segue nas rodadas', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    Bus::fake([EnviarAvisoWhatsappJob::class, GerarRelatorioJob::class]);
    r2Catalogo(VIGIA_FONTES_MG);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = vigiaIniciado($dono, vigiaRodadaDados([VIGIA_PROC_A]), ['escritura_em' => '2027-01-29']);
    $comp = (array) $pedido->composicao;
    foreach (['base', 'vistos'] as $k) {
        unset($comp['vigia'][$k]['achados'], $comp['vigia'][$k]['processos_onus']);
    }
    unset($comp['vigia']['pessoas_matricula']);
    $pedido->update(['composicao' => $comp]);

    vigiaLotesFila($dono, [vigiaRodadaDados([VIGIA_PROC_A])]);
    $this->travelTo(CarbonImmutable::parse('2026-12-15 13:01'));
    $v = (array) data_get(vigiaPassar($pedido)->composicao, 'vigia');

    expect($v['alertas'])->toBe([])->and($v['rodadas'])->toHaveCount(2)->and($v)->not->toHaveKey('aberta');
});

it('o custo estimado do vigia soma os achados no começo e na véspera e o processo em cada rodada, sem mudar o preço', function () {
    r2Catalogo(VIGIA_FONTES_MG);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);
    $preco = fn () => app(App\Services\Relatorios\PrecoRelatorioImovel::class)->precificar($dono, [['documento' => R2_CPF, 'tipo_pessoa' => 'PF']], 'MG', false, 60.0, 'vigia', 5);
    $com = $preco();
    config()->set('relatorios.imovel.pessoas_matricula_max', 0);
    config()->set('relatorios.imovel.processos_onus_max', 0);
    $sem = $preco();
    $pacote = App\Services\Relatorios\CustoRelatorio::somar(array_merge(...array_values(app(ComposicaoImovel::class)->pessoa('vigia', 'PF', 'MG'))));

    expect($pacote)->toBeGreaterThan(0.0)
        ->and($com['custo_estimado'])->toBe(round($sem['custo_estimado'] + 3 * $pacote * 2 + 5 * 0.30 * 5, 2))
        ->and($com['bruto'])->toBe($sem['bruto'])->and($com['bruto'])->toBe(49.0);
});

it('relatório final diz quem a matrícula mostrou e foi acompanhado, quem ficou de fora e a situação do processo da penhora', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    Bus::fake([EnviarAvisoWhatsappJob::class, GerarRelatorioJob::class]);
    r2Catalogo(VIGIA_FONTES_MG);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = vigiaComAchados($dono, ['escritura_em' => '2027-01-29']);
    vigiaProcessoResponde(vigiaRespostaOnus(['situacao' => 'arquivado', 'ultima_movimentacao' => ['data' => '2026-12-11', 'texto' => 'Arquivado Definitivamente']]));
    vigiaLotesFila($dono, [vigiaRodadaDados([VIGIA_PROC_A])]);
    $this->travelTo(CarbonImmutable::parse('2026-12-15 13:01'));
    $pedido = vigiaPassar($pedido);

    $html = view('reports.relatorio.vigia', app(MontarRelatorioVigia::class)->dados($pedido))->render();

    expect($html)->toContain('Pessoas da matrícula')->toContain('JOAO PRADO, cônjuge de MARIA DA SILVA')->toContain('no começo e na véspera')
        ->toContain('ANA SEM CPF')->toContain('CPF ou CNPJ ilegível na matrícula')
        ->toContain('Processos dos ônus')->toContain('0001234-56.2019.8.13.0024')->toContain('Arquivado Definitivamente')
        ->not->toContain(VIGIA_CONJUGE)->not->toContain('—');
});
