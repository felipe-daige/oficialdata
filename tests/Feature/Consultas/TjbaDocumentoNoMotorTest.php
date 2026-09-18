<?php

use App\Jobs\BaixarDocumentoTjbaJob;
use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Services\Rpa\RpaClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * O documento oficial do TJBA pelo MOTOR inteiro (`ProcessarConsultaJob`), não pela fonte isolada.
 *
 * Os testes de unidade provam cada peça; estes provam as duas costuras que só existem no motor e
 * que, quebradas, fazem o cliente ver o papel ERRADO: o sintético de "nada consta" (documento NOSSO)
 * nascendo no lugar do PDF do tribunal, e o job de busca não sendo despachado.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjba_civel']);
    config()->set('consultas.providers.tjba_certidoes.url', 'https://portalcertidoesws.tjba.jus.br');
    config()->set('consultas.providers.tjba_certidoes.documento_prazo_s', 20);
    Storage::fake('local');

    Http::fake(['portalcertidoesws.tjba.jus.br/*' => Http::response([
        'numCertidao' => '01385492E', 'situacao' => '0', 'dataCriacaoString' => '17/09/2026',
        'cnpj' => '19131243000197', 'razaoSocial' => 'PART', 'tipoParticipacao' => '3',
        'viewCertidaoCivelUnijudList' => [],
    ])]);
});

/**
 * ⚠️ `Queue::fake([BaixarDocumentoTjbaJob::class])`, nunca `Queue::fake()` total: o `dispatchSync`
 * do motor passa pela conexão `sync` da FILA, e o fake total o engolia — o motor não rodava, nada
 * era gravado e nenhum erro aparecia.
 */
function rodarTjbaNoMotor(array $loteParticipante): array
{
    [$loteId, $participanteId, $userId] = $loteParticipante;

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['certidao_tjba_civel'],
        alvo: [
            'cnpj' => '19131243000197', 'documento' => '19131243000197', 'tipo_pessoa' => 'PJ',
            'razao_social' => 'PART', 'municipio' => 'SALVADOR', 'uf' => 'BA',
        ],
        etapas: ['Preparando consulta', 'Certidões'],
    );

    return (array) (ConsultaResultado::where('consulta_lote_id', $loteId)->first()?->resultado_dados ?? []);
}

it('🔴 PDF que não saiu no prazo: botão pendente, SEM sintético, e o job vai para a fila rpa', function () {
    Queue::fake([BaixarDocumentoTjbaJob::class]);
    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldReceive('tjbaDocumento')->andReturn(['estado' => 'FALHA', 'codigo' => 'TIMEOUT']);
    app()->instance(RpaClient::class, $rpa);

    $bloco = rodarTjbaNoMotor(montarLoteParticipante())['certidao_tjba_civel'] ?? [];

    expect($bloco['status'] ?? null)->toBe('Negativa')
        ->and($bloco['comprovante_pendente'] ?? null)->toBeTrue()
        // A costura que importa: sem a trava, a evidência NOSSA de "nada consta" nascia aqui e o
        // botão ficava ATIVO mostrando o papel errado — o "a caminho" nunca aparecia.
        ->and($bloco)->not->toHaveKey('comprovante_arquivo')
        ->and($bloco)->not->toHaveKey('comprovante_sintetico');

    Queue::assertPushedOn('rpa', BaixarDocumentoTjbaJob::class);
});

it('PDF que saiu no prazo: o motor ADOTA o documento do tribunal e não despacha job nenhum', function () {
    Queue::fake([BaixarDocumentoTjbaJob::class]);
    $relativo = 'rpa/tjba/teste-motor.pdf';
    @mkdir(storage_path('app/rpa/tjba'), 0775, true);
    file_put_contents(storage_path('app/'.$relativo), "%PDF-1.4\n% teste\n");

    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldReceive('tjbaDocumento')->andReturn([
        'estado' => 'SUCESSO', 'arquivo' => $relativo,
        'texto' => str_replace('51.093.616/0001-95', '19.131.243/0001-97',
            (string) file_get_contents(base_path('tests/Fixtures/Tjba/civel-negativa-pj.txt'))),
    ]);
    app()->instance(RpaClient::class, $rpa);

    try {
        $bloco = rodarTjbaNoMotor(montarLoteParticipante())['certidao_tjba_civel'] ?? [];
    } finally {
        @unlink(storage_path('app/'.$relativo));
    }

    expect($bloco['comprovante_arquivo'] ?? null)->not->toBeEmpty()
        ->and($bloco)->not->toHaveKey('comprovante_pendente')
        ->and($bloco)->not->toHaveKey('comprovante_sintetico');

    Queue::assertNotPushed(BaixarDocumentoTjbaJob::class);
});
