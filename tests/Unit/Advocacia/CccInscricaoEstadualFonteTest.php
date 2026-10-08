<?php

use App\Services\Consultas\Ccc\CccConsultaService;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CccInscricaoEstadualFonte;
use App\Services\Consultas\Providers\CccProvider;
use App\Support\JanelaFonte;

/**
 * `ccc_ie`: IE de qualquer UF pelo CCC (SVRS), atendida no Chrome logado do rpa-1.
 * Contrato medido em 2026-09-24 (docs/provedores/sefaz-rs/sintegra.md).
 */
function cccServicoFixo(array $resposta): CccConsultaService
{
    return new class($resposta) extends CccConsultaService
    {
        public function __construct(private array $resposta) {}

        public function consultar(string $uf, string $documento, int $esperaSegundos = 40): array
        {
            return $this->resposta;
        }
    };
}

it('normaliza a IE principal e as linhas da tabela do CCC', function () {
    $bloco = (new CccInscricaoEstadualFonte)->normalizar([
        'uf' => 'SP',
        'registros' => [
            ['uf' => 'SP', 'documento' => '61301776000136', 'ie' => '999', 'tipo_ie' => 'IE Substituto', 'situacao_ie' => 'Não habilitado', 'situacao_documento' => 'Sem restrição', 'uf_endereco' => 'SP', 'dfe_habilitados' => ''],
            ['uf' => 'SP', 'documento' => '61301776000136', 'ie' => '105506330112', 'tipo_ie' => 'IE Normal', 'situacao_ie' => 'Habilitado', 'situacao_documento' => 'Sem restrição', 'uf_endereco' => 'SP', 'dfe_habilitados' => 'NFe'],
        ],
    ], 'sucesso');

    expect($bloco['consultas_realizadas'])->toBe(['ccc_ie'])
        ->and($bloco['ccc_ie']['inscricao_estadual'])->toBe('105506330112')
        ->and($bloco['ccc_ie']['situacao'])->toBe('Habilitado')
        ->and($bloco['ccc_ie']['registros'])->toHaveCount(2);
});

it('não localizado diz que não há IE, sem acusar irregularidade', function () {
    $bloco = (new CccInscricaoEstadualFonte)->normalizar(['uf' => 'SP', 'registros' => []], 'nao_encontrado');

    expect($bloco['ccc_ie']['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($bloco['ccc_ie']['mensagem'])->toContain('em SP');
});

it('sem UF válida a fonte não se aplica (o CCC exige a UF)', function () {
    $f = new CccInscricaoEstadualFonte;

    expect($f->aplicavelPara(['cnpj' => '61301776000136', 'uf' => 'SP']))->toBeTrue()
        ->and($f->aplicavelPara(['cnpj' => '61301776000136', 'uf' => '']))->toBeFalse()
        ->and($f->aplicavelPara(['cnpj' => '61301776000136', 'uf' => 'SP', 'domiciliada_exterior' => true]))->toBeFalse()
        ->and($f->aceitaPessoa())->toBe(['PJ']);
});

it('provider: sessão caída é fatal (retry não traz o login humano de volta) e nunca faturada', function () {
    $r = (new CccProvider(cccServicoFixo(['status' => 'sessao_expirada', 'registros' => [], 'mensagem' => 'x'])))
        ->consultar('svrs/ccc', ['cnpj' => '61301776000136', 'uf' => 'SP']);

    expect($r->status)->toBe('fatal')->and($r->billable)->toBeFalse()->and($r->mensagem)->toContain('gov.br');

    $ok = (new CccProvider(cccServicoFixo(['status' => 'sucesso', 'registros' => [['ie' => '1']], 'mensagem' => null])))
        ->consultar('svrs/ccc', ['cnpj' => '61301776000136', 'uf' => 'SP']);
    expect($ok->status)->toBe('sucesso')->and($ok->raw['uf'])->toBe('SP');
});

it('provider: erro passageiro do atendente é retry, não fatal — a sessão segue viva (lote 817)', function () {
    $r = (new CccProvider(cccServicoFixo(['status' => 'erro', 'registros' => [], 'mensagem' => 'Falha passageira ao consultar o CCC'])))
        ->consultar('svrs/ccc', ['cnpj' => '61301776000136', 'uf' => 'MS']);

    expect($r->status)->toBe('retry')->and($r->billable)->toBeFalse()->and($r->mensagem)->toContain('passageira');

    // Atendente parado ou CCC fora do ar seguem fatais: retentar não traz nada de volta.
    $fora = (new CccProvider(cccServicoFixo(['status' => 'indisponivel', 'registros' => [], 'mensagem' => 'fora'])))
        ->consultar('svrs/ccc', ['cnpj' => '61301776000136', 'uf' => 'MS']);
    expect($fora->status)->toBe('fatal');
});

it('está no registry, em janela de admin e com preço R$ 0', function () {
    expect(app(FonteRegistry::class)->get('ccc_ie'))->toBeInstanceOf(CccInscricaoEstadualFonte::class)
        ->and(JanelaFonte::emJanelaFechada('ccc_ie'))->toBeTrue()
        ->and((float) config('advocacia.precos.ccc_ie'))->toBe(0.0)
        ->and(config('advocacia.catalogo_fontes.ccc_ie.descricao'))->not->toBeEmpty();
});

it('várias IEs sem uma Normal clara: nenhuma vai para o cadastro e todas ficam à vista (lote 764)', function () {
    $bloco = (new CccInscricaoEstadualFonte)->normalizar([
        'uf' => 'MS',
        'registros' => [
            ['uf' => 'MS', 'ie' => '283269480', 'tipo_ie' => 'IE Substituto Tributário', 'situacao_ie' => 'Habilitado', 'situacao_documento' => 'Sem restrição', 'uf_endereco' => 'MS', 'dfe_habilitados' => 'NFe'],
            ['uf' => 'MS', 'ie' => '288437152', 'tipo_ie' => 'IE de Produtor Rural', 'situacao_ie' => 'Habilitado', 'situacao_documento' => 'Sem restrição', 'uf_endereco' => 'MS', 'dfe_habilitados' => 'NFe'],
        ],
    ], 'sucesso');

    expect($bloco['ccc_ie'])->not->toHaveKey('inscricao_estadual')
        ->and($bloco['ccc_ie']['multiplas_ies'])->toBeTrue()
        ->and($bloco['ccc_ie']['ie_sugerida'])->toBe('288437152')
        ->and($bloco['ccc_ie']['mensagem'])->toContain('2 inscrições estaduais')
        ->toContain('288437152')->toContain('283269480')->toContain('Nenhuma foi gravada');
});

it('inequívoca: uma habilitada, ou uma só Normal entre várias; o resto é ambíguo', function () {
    $hab = fn (string $ie, string $tipo) => ['ie' => $ie, 'tipo_ie' => $tipo, 'situacao_ie' => 'Habilitado'];

    expect(CccConsultaService::inequivoca([$hab('1', 'IE Normal')])['ie'])->toBe('1')
        ->and(CccConsultaService::inequivoca([$hab('1', 'IE Substituto Tributário'), ['ie' => '2', 'tipo_ie' => 'IE Normal', 'situacao_ie' => 'Não habilitado']])['ie'])->toBe('1')
        ->and(CccConsultaService::inequivoca([$hab('1', 'IE Normal'), $hab('2', 'IE de Produtor Rural')])['ie'])->toBe('1')
        ->and(CccConsultaService::inequivoca([$hab('1', 'IE Substituto Tributário'), $hab('2', 'IE de Produtor Rural')]))->toBeNull()
        ->and(CccConsultaService::inequivoca([$hab('1', 'IE Normal'), $hab('2', 'IE Normal')]))->toBeNull();
});

it('IE normal vence produtor rural, e habilitada vence não habilitada', function () {
    $p = CccConsultaService::principal([
        ['ie' => '1', 'tipo_ie' => 'IE Normal', 'situacao_ie' => 'Não habilitado'],
        ['ie' => '2', 'tipo_ie' => 'IE de Produtor Rural', 'situacao_ie' => 'Habilitado'],
        ['ie' => '3', 'tipo_ie' => 'IE Normal', 'situacao_ie' => 'Habilitado'],
    ]);
    expect($p['ie'])->toBe('3');
});

it('o card responde de cara: quantas IEs, qual a sugerida e o papel de cada uma (lote 765)', function () {
    $bloco = (new CccInscricaoEstadualFonte)->normalizar([
        'uf' => 'MS',
        'registros' => [
            ['uf' => 'MS', 'ie' => '283269480', 'tipo_ie' => 'IE Substituto Tributário', 'situacao_ie' => 'Habilitado'],
            ['uf' => 'MS', 'ie' => '288437152', 'tipo_ie' => 'IE de Produtor Rural', 'situacao_ie' => 'Habilitado'],
        ],
    ], 'sucesso')['ccc_ie'];

    // Os primeiros ~110 caracteres são o que sobra visível no card com clamp.
    expect(mb_substr($bloco['mensagem'], 0, 110))->toContain('2 inscrições estaduais')->toContain('288437152');
    expect($bloco['registros'][0]['inscricao_estadual'])->toBe('288437152')
        ->and($bloco['registros'][0]['observacao'])->toContain('Sugerida')
        ->and($bloco['registros'][1]['observacao'])->toContain('substituição tributária');
});

it('o card do resultado evidencia a IE sugerida: chip no cabeçalho, primeiro item e lista de todas', function () {
    $dados = (new CccInscricaoEstadualFonte)->normalizar([
        'uf' => 'MS',
        'registros' => [
            ['uf' => 'MS', 'ie' => '283269480', 'tipo_ie' => 'IE Substituto Tributário', 'situacao_ie' => 'Habilitado'],
            ['uf' => 'MS', 'ie' => '288437152', 'tipo_ie' => 'IE de Produtor Rural', 'situacao_ie' => 'Habilitado'],
        ],
    ], 'sucesso');
    $resultado = new \App\Models\ConsultaResultado(['resultado_dados' => $dados]);

    $bloco = collect(app(\App\Services\Consultas\ResultadoDetalhePresenter::class)->blocos($resultado))->keyBy('chave')['ccc_ie'];

    expect($bloco['badge']['label'])->toBe('IE 288437152')
        ->and($bloco['itens'][0])->toMatchArray(['label' => 'IE sugerida', 'valor' => '288437152'])
        ->and(collect($bloco['itens'])->firstWhere('label', 'Gravada no cadastro')['valor'])->toContain('Não')
        ->and($bloco['listas'][0]['linhas'])->toHaveCount(2)
        ->and($bloco['listas'][0]['linhas'][0])->toStartWith('288437152');
});
