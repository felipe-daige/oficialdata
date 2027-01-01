<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTjpaCivelFonte;
use App\Services\Consultas\Providers\RpaTjpaCertidoesProvider;
use Dompdf\Dompdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

const TJPA_PORTA = 'http://tjpa-rpa.test/tjpa/certidao/';

beforeEach(function () {
    config([
        'advocacia.fontes_publicas_liberadas' => [CertidaoTjpaCivelFonte::CHAVE],
        'rpa.tjpa_processos.base_url' => 'http://tjpa-rpa.test',
        'rpa.token' => 'teste',
        'consultas.comprovantes.arquivar' => true,
    ]);
    Http::preventStrayRequests();
});

function tjpaRoboSimulado(mixed $emissao): void
{
    Http::fake([
        TJPA_PORTA.'abrir' => Http::response(['estado' => 'SUCESSO', 'sessao' => 'sessao-teste']),
        TJPA_PORTA.'desafio' => Http::response(['estado' => 'SUCESSO', 'pronto' => true]),
        TJPA_PORTA.'pesquisar' => Http::response(['estado' => 'SUCESSO']),
        TJPA_PORTA.'emitir' => is_array($emissao) ? Http::response($emissao) : $emissao,
        TJPA_PORTA.'descartar' => Http::response(['estado' => 'SUCESSO', 'descartada' => true]),
    ]);
}

function tjpaNegativaSimulada(
    string $nome,
    string $documento,
    string $titulo = CertidaoTjpaCivelFonte::TITULO,
    string $veredito = 'NÃO CONSTA',
    ?string $rotulo = null,
): array {
    $rotulo ??= strlen(preg_replace('/\D/', '', $documento)) === 11 ? 'CPF' : 'CNPJ';
    $texto = "PODER JUDICIÁRIO\nTRIBUNAL DE JUSTIÇA DO ESTADO DO PARÁ\n{$titulo}\n"
        ."CERTIFICAMOS que {$veredito} distribuição em nome de: {$nome}, inscrito no {$rotulo} sob nº {$documento}.";
    $pdf = new Dompdf;
    $pdf->loadHtml('<meta charset="utf-8">'.nl2br(e($texto)));
    $pdf->render();

    return [
        'estado' => 'SUCESSO',
        'bruto' => ['erro' => 0],
        'idTipoCertidaoFinal' => 1,
        'codigoValidacao' => 'VALIDACAO-TESTE',
        'dataEmissao' => '15/12/2026',
        'dataValidade' => '14/01/2027',
        'textoPdf' => $texto,
        'documentoBase64' => base64_encode($pdf->output()),
    ];
}

function tjpaRodarConsulta(array $alvo): array
{
    $fonte = app(FonteRegistry::class)->get(CertidaoTjpaCivelFonte::CHAVE);
    $resposta = app(RpaTjpaCertidoesProvider::class)->consultar($fonte->slug(), $fonte->params($alvo));
    $dados = $fonte->normalizar($resposta->raw, $resposta->status);

    return [$dados[$fonte->chave()], new ResultadoFonte($fonte->chave(), $dados, $resposta->status, billable: $resposta->billable)];
}

function tjpaConsultaNoMotor(array $alvo): array
{
    [$lote, $participante, $usuario] = montarLoteParticipante();
    ProcessarConsultaJob::dispatchSync(
        loteId: $lote, alvoTipo: 'participante', alvoId: $participante, userId: $usuario,
        tabId: 'tab-test', consultasIncluidas: [CertidaoTjpaCivelFonte::CHAVE], alvo: $alvo,
        etapas: ['Preparando consulta', 'Certidões'],
    );

    return (array) ConsultaResultado::where('consulta_lote_id', $lote)->firstOrFail()->resultado_dados;
}

it('envia os dados de PF e confere a negativa cível', function (string $estadoCivil, string $rotulo) {
    $alvo = ['documento' => '529.982.247-25', 'nome' => 'Ana Júlia de Lima', 'nome_mae' => 'Maria Lima',
        'birthdate' => '1980-05-17', 'estado_civil' => $estadoCivil, 'uf' => 'PA',
        'uf_nascimento' => 'sp', 'nacionalidade' => 'Brasileira'];
    $emissao = tjpaNegativaSimulada('ANA JÚLIA DE LIMA', $alvo['documento']);
    tjpaRoboSimulado($emissao);

    [$bloco, $resultado] = tjpaRodarConsulta($alvo);

    Http::assertSent(fn (Request $r) => $r->url() === TJPA_PORTA.'abrir' && $r->data() === [
        'documento' => '52998224725', 'tipo_pessoa' => 'CPF', 'nascimento' => '17/05/1980', 'exigir_emissao' => true,
    ]);
    Http::assertSent(fn (Request $r) => $r->url() === TJPA_PORTA.'emitir' && $r->data() === [
        'sessao' => 'sessao-teste', 'razao_social' => '', 'natureza' => 'Cível', 'tipo_certidao' => CertidaoTjpaCivelFonte::TITULO,
        'campos' => ['nomePessoa' => 'Ana Júlia de Lima', 'nomeMae' => 'Maria Lima'],
        'estado_civil' => $rotulo,
        'naturalidade' => 'São Paulo',
        'nacionalidade' => 'BRASIL',
    ]);
    Http::assertSent(fn (Request $r) => $r->url() === TJPA_PORTA.'descartar');
    expect($bloco)->toMatchArray([
        'status' => 'Negativa', 'nada_consta' => true, 'certidao_codigo' => 'VALIDACAO-TESTE',
        'emissao_data' => '2026-12-15', 'data_validade' => '2027-01-14', 'comprovante_bytes_base64' => $emissao['documentoBase64'],
    ])->and($resultado->ehFalhaEstornavel())->toBeFalse();
})->with([
    'casada' => ['Casada', 'CASADO'],
    'separado judicialmente' => ['Separado judicialmente', 'SEPARADO'],
    'união estável' => ['União estável', 'UNIÃO ESTÁVEL'],
]);

it('envia a razão social de PJ e arquiva o PDF oficial no motor', function () {
    Storage::fake('local');
    $alvo = ['documento' => '11.222.333/0001-81', 'razao_social' => 'Empresa Exemplo Ltda', 'nome' => 'Nome fantasia'];
    $emissao = tjpaNegativaSimulada('EMPRESA EXEMPLO LTDA', $alvo['documento']);
    tjpaRoboSimulado($emissao);

    $bloco = tjpaConsultaNoMotor($alvo)[CertidaoTjpaCivelFonte::CHAVE];

    Http::assertSent(fn (Request $r) => $r->url() === TJPA_PORTA.'emitir'
        && $r['razao_social'] === 'Empresa Exemplo Ltda' && $r['campos'] === []
        && ! array_intersect_key($r->data(), array_flip(['estado_civil', 'naturalidade', 'nacionalidade'])));
    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco)->not->toHaveKey('comprovante_bytes_base64')
        ->and(Storage::disk('local')->get($bloco['comprovante_arquivo']))->toBe(base64_decode($emissao['documentoBase64']));
});

it('estorna e não publica a negativa se o PDF não puder ser arquivado', function () {
    Storage::fake('local');
    config(['consultas.comprovantes.arquivar' => false]);
    $alvo = ['documento' => '11.222.333/0001-81', 'razao_social' => 'Empresa Exemplo Ltda'];
    tjpaRoboSimulado(tjpaNegativaSimulada($alvo['razao_social'], $alvo['documento']));

    $dados = tjpaConsultaNoMotor($alvo);
    $chave = CertidaoTjpaCivelFonte::CHAVE;

    expect($dados[$chave])->toMatchArray(['status' => 'INDISPONIVEL', 'nada_consta' => null])
        ->and($dados[$chave]['mensagem'])->toContain('guardar o PDF')
        ->and($dados[$chave])->not->toHaveKey('comprovante_arquivo')
        ->and($dados['_fontes_meta'][$chave]['status'])->toBe('fatal');
});

it('estorna quando o robô não confirma os dados de PF', function (string $campo) {
    tjpaRoboSimulado(['estado' => 'FALHA', 'codigo' => 'FORMA_INESPERADA', 'mensagem' => "Divergência de {$campo}."]);
    [$bloco, $resultado] = tjpaRodarConsulta([
        'documento' => '52998224725', 'nome' => 'Ana de Lima', 'nome_mae' => 'Maria Lima',
        'birthdate' => '1980-05-17', 'estado_civil' => 'Viúva',
        'uf_nascimento' => 'PA', 'nacionalidade' => 'Brasileira',
    ]);

    Http::assertSent(fn (Request $r) => $r->url() === TJPA_PORTA.'emitir' && $r['estado_civil'] === 'VIÚVO'
        && $r['naturalidade'] === 'Pará' && $r['nacionalidade'] === 'BRASIL');
    expect($resultado->ehFalhaEstornavel())->toBeTrue()
        ->and($bloco)->toMatchArray(['status' => 'INDISPONIVEL', 'nada_consta' => null]);
})->with(['estado civil', 'naturalidade', 'nacionalidade']);

it('informa processo encontrado e orientação de análise sem criar documento ou prometer retirada', function () {
    tjpaRoboSimulado(['estado' => 'SUCESSO', 'bruto' => ['erro' => 1, 'idSolicitacao' => 123]]);

    [$bloco, $resultado] = tjpaRodarConsulta(['documento' => '11222333000181', 'razao_social' => 'Empresa Exemplo Ltda']);

    expect($resultado->status)->toBe('sucesso')
        ->and($bloco)->toMatchArray([
            'status' => 'Em andamento', 'processo_encontrado' => true, 'prazo_dias_uteis' => 5,
            'nada_consta' => false, 'comprovante_bytes_base64' => null, 'certidao_codigo' => null,
        ])
        ->and($bloco['mensagem'])->toContain('processo encontrado', '5 dias úteis', 'Central de Certidão')
        ->and((new CertidaoTjpaCivelFonte)->blocoCertidao($bloco))->toBe([]);
});

it('recusa erro, timeout e PDF divergente sem cobrança ou veredito', function (string $caso) {
    $nome = 'Empresa Exemplo Ltda';
    $documento = '11.222.333/0001-81';
    $emissao = match ($caso) {
        'timeout' => Http::failedConnection('timeout'),
        'erro' => ['estado' => 'SUCESSO', 'bruto' => ['erro' => 2], 'temProcesso' => true],
        'sem código' => ['estado' => 'SUCESSO', 'temProcesso' => false],
        'sem PDF' => ['estado' => 'SUCESSO', 'bruto' => ['erro' => 0]],
        'PDF ilegível' => array_replace(tjpaNegativaSimulada($nome, $documento), ['textoPdf' => '']),
        'outro documento' => tjpaNegativaSimulada($nome, '63.112.970/0001-07'),
        'outro nome' => tjpaNegativaSimulada('Empresa Exemplo Ltda Dois', $documento),
        'outro tipo' => tjpaNegativaSimulada($nome, $documento, 'CERTIDÃO JUDICIAL CRIMINAL NEGATIVA'),
        'outro veredito' => tjpaNegativaSimulada($nome, $documento, veredito: 'CONSTA'),
        'veredito misto' => tjpaNegativaSimulada($nome, $documento, veredito: 'NÃO CONSTA falência, mas CONSTA'),
    };
    tjpaRoboSimulado($emissao);

    [$bloco, $resultado] = tjpaRodarConsulta(['documento' => $documento, 'razao_social' => $nome]);

    expect($resultado->ehFalhaEstornavel())->toBeTrue()
        ->and($resultado->ehPenduravel())->toBeFalse()
        ->and($bloco)->toMatchArray([
            'status' => 'INDISPONIVEL', 'nada_consta' => null, 'processo_encontrado' => null, 'comprovante_bytes_base64' => null,
        ]);
    Http::assertSent(fn (Request $r) => $r->url() === TJPA_PORTA.'descartar');
})->with(['timeout', 'erro', 'sem código', 'sem PDF', 'PDF ilegível', 'outro documento', 'outro nome', 'outro tipo', 'outro veredito', 'veredito misto']);

it('recusa os dados ausentes ou inválidos antes de abrir o robô', function (array $alvo) {
    Http::fake();
    $alvo += ['uf_nascimento' => 'MG', 'nacionalidade' => 'Brasileira'];
    $fonte = new CertidaoTjpaCivelFonte;
    [$bloco, $resultado] = tjpaRodarConsulta($alvo);

    expect($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($resultado->ehFalhaEstornavel())->toBeTrue()
        ->and($bloco['status'])->toBe('INDISPONIVEL');
    Http::assertNothingSent();
})->with([
    'sem nome' => [['documento' => '52998224725', 'nome_mae' => 'Maria Lima', 'birthdate' => '1980-05-17', 'estado_civil' => 'Casado']],
    'sem mãe' => [['documento' => '52998224725', 'nome' => 'Ana de Lima', 'birthdate' => '1980-05-17', 'estado_civil' => 'Casado']],
    'sem nascimento' => [['documento' => '52998224725', 'nome' => 'Ana de Lima', 'nome_mae' => 'Maria Lima', 'estado_civil' => 'Casado']],
    'nascimento inválido' => [['documento' => '52998224725', 'nome' => 'Ana de Lima', 'nome_mae' => 'Maria Lima', 'birthdate' => '1980-02-31', 'estado_civil' => 'Casado']],
    'sem estado civil' => [['documento' => '52998224725', 'nome' => 'Ana de Lima', 'nome_mae' => 'Maria Lima', 'birthdate' => '1980-05-17']],
    'estado civil não informado' => [['documento' => '52998224725', 'nome' => 'Ana de Lima', 'nome_mae' => 'Maria Lima', 'birthdate' => '1980-05-17', 'estado_civil' => 'Não informado']],
    'sem naturalidade' => [['documento' => '52998224725', 'nome' => 'Ana de Lima', 'nome_mae' => 'Maria Lima', 'birthdate' => '1980-05-17', 'estado_civil' => 'Casado', 'uf_nascimento' => null, 'uf' => 'PA']],
    'UF inexistente' => [['documento' => '52998224725', 'nome' => 'Ana de Lima', 'nome_mae' => 'Maria Lima', 'birthdate' => '1980-05-17', 'estado_civil' => 'Casado', 'uf_nascimento' => 'XX']],
    'sem nacionalidade' => [['documento' => '52998224725', 'nome' => 'Ana de Lima', 'nome_mae' => 'Maria Lima', 'birthdate' => '1980-05-17', 'estado_civil' => 'Casado', 'nacionalidade' => null]],
    'outra nacionalidade' => [['documento' => '52998224725', 'nome' => 'Ana de Lima', 'nome_mae' => 'Maria Lima', 'birthdate' => '1980-05-17', 'estado_civil' => 'Casado', 'nacionalidade' => 'Portuguesa']],
    'sem razão social' => [['documento' => '11222333000181', 'nome' => 'Só nome fantasia']],
]);

it('exclui do orçamento avulso a nacionalidade sem opção medida antes de cobrar', function () {
    $chave = CertidaoTjpaCivelFonte::CHAVE;
    $alvo = ['documento' => '52998224725', 'tipo_pessoa' => 'PF', 'nome' => 'Ana de Lima', 'nome_mae' => 'Maria Lima',
        'birthdate' => '1980-05-17', 'estado_civil' => 'Casada', 'uf_nascimento' => 'SP', 'nacionalidade' => 'Portuguesa'];
    $matriz = app(AplicabilidadeMatriz::class)->montar([$chave], [$alvo], conferidas: [$chave]);

    expect($matriz->vazia())->toBeTrue()
        ->and($matriz->exclusoesDe($alvo)[$chave]['detalhe'])->toContain('nacionalidade brasileira');
});

it('fonte fechada não chama o robô', function () {
    config(['advocacia.fontes_publicas_liberadas' => []]);
    Http::fake();

    [$bloco, $resultado] = tjpaRodarConsulta(['documento' => '11222333000181', 'razao_social' => 'Empresa Exemplo Ltda']);

    expect((new CertidaoTjpaCivelFonte)->pronta())->toBeFalse()
        ->and($resultado->ehFalhaEstornavel())->toBeTrue()
        ->and($bloco['status'])->toBe('INDISPONIVEL');
    Http::assertNothingSent();
});

it('trava de ato no robô recusa antes de passar pelo captcha', function () {
    Http::fake([
        TJPA_PORTA.'abrir' => Http::response(['estado' => 'FALHA', 'codigo' => 'FONTE_EM_MANUTENCAO'], 503),
    ]);

    [$bloco, $resultado] = tjpaRodarConsulta(['documento' => '11222333000181', 'razao_social' => 'Empresa Exemplo Ltda']);

    expect($resultado->ehFalhaEstornavel())->toBeTrue()
        ->and($bloco['status'])->toBe('INDISPONIVEL');
    Http::assertSentCount(1);
});

/** Redação do PDF real de CPF (31/12/2026), com pessoa fictícia. */
function tjpaNegativaPfReal(string $nome, string $cpf, string $nascimento, string $natural, string $verbo = 'NÃO CONSTAM'): string
{
    return "                PODER JUDICIÁRIO\n       TRIBUNAL DE JUSTIÇA DO ESTADO DO PARÁ\n\n      CERTIDÃO DE DISTRIBUIÇÃO DE FEITOS CÍVEIS\n\n\n"
        ."CERTIFICAMOS, na forma da lei, que, consultando os sistemas processuais do\nTribunal de Justiça do Estado do Pará, até a presente data e hora, {$verbo}\nem nome de :\n\n"
        ."{$nome} , brasileiro(a), filho(a) de ANA EXEMPLO e\nJOSE EXEMPLO DA SILVA, nascido(a) aos {$nascimento}, natural de {$natural},\n"
        ."inscrito no CPF sob o n° {$cpf} distribuição de feitos cíveis.\n\nObservações:\n";
}

it('lê a negativa de CPF na redação real e recusa quando um dado do titular diverge', function (array $troca, string $esperado) {
    $alvo = ['documento' => '11144477735', 'nome' => 'Maria Exemplo', 'nome_mae' => 'Ana Exemplo', 'birthdate' => '1980-02-01',
        'estado_civil' => 'Casado', 'nacionalidade' => 'Brasileira', 'uf_nascimento' => 'MS'];
    $t = $troca + ['nome' => 'MARIA EXEMPLO', 'cpf' => '111.444.777-35', 'nascimento' => '01/02/1980', 'natural' => 'Mato Grosso do Sul', 'verbo' => 'NÃO CONSTAM'];
    $saida = ['textoPdf' => tjpaNegativaPfReal($t['nome'], $t['cpf'], $t['nascimento'], $t['natural'], $t['verbo'])] + tjpaNegativaSimulada('Maria Exemplo', '11144477735');
    $servico = Mockery::mock(App\Services\Tjpa\TjpaCertidaoService::class);
    $servico->shouldReceive('emitir')->once()->andReturn($saida);

    expect((new RpaTjpaCertidoesProvider($servico))->consultar(CertidaoTjpaCivelFonte::CHAVE, $alvo)->status)->toBe($esperado);
})->with([
    'confere' => [[], 'sucesso'],
    'CPF sem pontuação' => [['cpf' => '11144477735'], 'sucesso'],
    'outro nome' => [['nome' => 'MARIA EXEMPLO DE SOUZA'], 'fatal'],
    'outro CPF' => [['cpf' => '529.982.247-25'], 'fatal'],
    'outro nascimento' => [['nascimento' => '02/02/1980'], 'fatal'],
    'outra naturalidade' => [['natural' => 'Pará'], 'fatal'],
    'consta' => [['verbo' => 'CONSTAM'], 'fatal'],
]);
