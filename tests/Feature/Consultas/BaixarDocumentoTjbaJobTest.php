<?php

use App\Jobs\BaixarDocumentoTjbaJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\Tjba\ConferenciaDocumentoTjba;
use App\Services\Rpa\RpaClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

const TJBA_PDF_TESTE = 'rpa/tjba/teste-job-baixar-documento.pdf';

beforeEach(function () {
    Storage::fake('local');
    // O robô grava no volume compartilhado, e `adotarArquivoDoRpa` lê de lá pelo caminho REAL — não
    // pelo disco fake. O storage do app-test é do próprio contêiner (só `logs` é montado).
    @mkdir(storage_path('app/rpa/tjba'), 0775, true);
    file_put_contents(storage_path('app/'.TJBA_PDF_TESTE), "%PDF-1.4\n% certidão de teste\n");
});

afterEach(fn () => @unlink(storage_path('app/'.TJBA_PDF_TESTE)));

/** Um resultado com a cível do TJBA entregue SEM o PDF — o botão está "a caminho". */
function resultadoTjbaPendente(): array
{
    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => (MonitoramentoPlano::porCodigo('gratuito') ?? MonitoramentoPlano::firstOrFail())->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 1,
        'tab_id' => 'tab-tjba-doc',
    ]);
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '51093616000195',
        'razao_social' => 'DOM PUB PRODUCOES E ESTRUTURAS LTDA',
        'uf' => 'MG',
    ]);
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'certidao_tjba_civel' => [
                'status' => 'Negativa',
                'nada_consta' => true,
                'certidao_codigo' => '01385492E',
                'comprovante_do_tribunal' => true,
                'comprovante_pendente' => true,
                'documento_tribunal' => [
                    'instancia' => 'primeiro_grau', 'tipo_pessoa' => 'PJ', 'documento' => '51093616000195',
                    'numero' => '01385492E', 'situacao' => '0', 'natureza' => '/A..ES C.VEIS\s*.\s*1. GRAU/u',
                ],
            ],
            // Outra fonte do MESMO resultado: o job não pode apagá-la ao gravar.
            'cnd_federal' => ['status' => 'Negativa'],
        ],
        'consultado_em' => now(),
    ]);

    return [$user, $lote, $participante, $resultado];
}

function jobTjba(ConsultaLote $lote, Participante $participante, User $user): BaixarDocumentoTjbaJob
{
    return new BaixarDocumentoTjbaJob($lote->id, 'participante', $participante->id, $user->id, 'certidao_tjba_civel');
}

function rpaTjba(array $resposta): RpaClient
{
    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldReceive('tjbaDocumento')->andReturn($resposta);

    return $rpa;
}

it('anexa o PDF oficial que chegou depois e APAGA o "a caminho" — sem tocar nas outras fontes', function () {
    [$user, $lote, $participante, $resultado] = resultadoTjbaPendente();

    jobTjba($lote, $participante, $user)->handle(
        rpaTjba(['estado' => 'SUCESSO', 'arquivo' => TJBA_PDF_TESTE, 'texto' => textoTjbaJob()]),
        new ConferenciaDocumentoTjba,
        app(ComprovanteArquivador::class),
    );

    $dados = $resultado->fresh()->resultado_dados;

    expect($dados['certidao_tjba_civel']['comprovante_arquivo'])->not->toBeEmpty()
        ->and($dados['certidao_tjba_civel'])->not->toHaveKey('comprovante_pendente')
        ->and($dados['certidao_tjba_civel']['status'])->toBe('Negativa')
        ->and($dados['cnd_federal'])->toBe(['status' => 'Negativa']);
});

it('robô que falha LANÇA — é a exceção que aciona o backoff da fila', function () {
    [$user, $lote, $participante, $resultado] = resultadoTjbaPendente();

    expect(fn () => jobTjba($lote, $participante, $user)->handle(
        rpaTjba(['estado' => 'FALHA', 'codigo' => 'TIMEOUT', 'mensagem' => 'lento']),
        new ConferenciaDocumentoTjba,
        app(ComprovanteArquivador::class),
    ))->toThrow(RuntimeException::class);

    // Nada muda enquanto há tentativas: o botão segue "a caminho".
    expect($resultado->fresh()->resultado_dados['certidao_tjba_civel']['comprovante_pendente'])->toBeTrue();
});

it('🔴 PDF que contradiz a API: nada anexado, veredito rebaixado e o admin avisado', function () {
    [$user, $lote, $participante, $resultado] = resultadoTjbaPendente();
    // A API disse NEGATIVA; o PDF que chega é uma POSITIVA.
    $positiva = str_replace('verifiquei NÃO CONSTAR', 'verifiquei CONSTAR', textoTjbaJob());

    jobTjba($lote, $participante, $user)->handle(
        rpaTjba(['estado' => 'SUCESSO', 'arquivo' => TJBA_PDF_TESTE, 'texto' => $positiva]),
        new ConferenciaDocumentoTjba,
        app(ComprovanteArquivador::class),
    );

    $bloco = $resultado->fresh()->resultado_dados['certidao_tjba_civel'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco)->not->toHaveKey('comprovante_arquivo')
        ->and($bloco)->not->toHaveKey('nada_consta')
        ->and($bloco['comprovante_indisponivel'])->toContain('não conferiu')
        ->and(DB::table('admin_pendencias')->where('chave', 'like', 'tjba-documento:%')->count())->toBe(1);
});

it('esgotadas as tentativas, o botão deixa de prometer — e só UMA pendência por certidão', function () {
    [$user, $lote, $participante, $resultado] = resultadoTjbaPendente();
    $job = jobTjba($lote, $participante, $user);

    $job->failed(new RuntimeException('origem fora'));
    $job->failed(new RuntimeException('origem fora de novo'));

    $bloco = $resultado->fresh()->resultado_dados['certidao_tjba_civel'];

    expect($bloco)->not->toHaveKey('comprovante_pendente')
        ->and($bloco['comprovante_indisponivel'])->toContain('Consultar Certidão')
        ->and(DB::table('admin_pendencias')->where('chave', 'like', 'tjba-documento:%')->count())->toBe(1);
});

it('já resolvido por outra tentativa: não chama o robô de novo', function () {
    [$user, $lote, $participante, $resultado] = resultadoTjbaPendente();
    $dados = $resultado->resultado_dados;
    unset($dados['certidao_tjba_civel']['comprovante_pendente']);
    $resultado->update(['resultado_dados' => $dados]);

    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldNotReceive('tjbaDocumento');

    jobTjba($lote, $participante, $user)->handle($rpa, new ConferenciaDocumentoTjba, app(ComprovanteArquivador::class));
});

it('resultado ainda não persistido: devolve à fila em vez de perder o documento', function () {
    $job = (new BaixarDocumentoTjbaJob(999999, 'participante', 1, 1, 'certidao_tjba_civel'))->withFakeQueueInteractions();
    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldNotReceive('tjbaDocumento');

    $job->handle($rpa, new ConferenciaDocumentoTjba, app(ComprovanteArquivador::class));

    $job->assertReleased();
});

function textoTjbaJob(): string
{
    return (string) file_get_contents(base_path('tests/Fixtures/Tjba/civel-negativa-pj.txt'));
}
