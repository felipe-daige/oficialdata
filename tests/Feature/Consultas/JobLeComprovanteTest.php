<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Contracts\FonteLeComprovante;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjalEsajSegundoGrauFonte;
use App\Services\Consultas\Providers\EsajProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O job entrega o comprovante arquivado à fonte que declara `FonteLeComprovante` — é o que põe na
 * tela os processos que a CEAT do TRT15 só imprime no documento (lote 763, 2026-09-24).
 */
class EsajProviderComComprovante implements ConsultaProvider
{
    public function nome(): string
    {
        return 'esaj';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        return new RespostaProvider(status: 'sucesso', httpCode: 200, raw: [], billable: false, price: 0.0);
    }
}

class FonteQueLeComprovante extends TjalEsajSegundoGrauFonte implements FonteLeComprovante
{
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        return [$this->chave() => [
            'status' => 'Positiva',
            'comprovante' => 'https://comprovante.test/certidao.pdf',
            'processos_cnpj' => [],
        ]];
    }

    public function completarComComprovante(array $bloco, string $caminhoArquivo): array
    {
        return $bloco + ['lido_de' => is_file($caminhoArquivo) ? 'arquivo' : 'nada'];
    }
}

it('o job preserva o resultado e o original se a composição falhar ou o lote for da API', function (string $caso) {
    Storage::fake('local');
    Cache::flush();
    Http::preventStrayRequests();
    $dom = new \Dompdf\Dompdf;
    $dom->loadHtml('Documento da origem');
    $dom->render();
    $original = $dom->output();
    Http::fake(['comprovante.test/*' => Http::response($original, 200, ['Content-Type' => 'application/pdf'])]);
    if ($caso === 'falha') {
        $this->mock(\App\Support\Pdf\Comprovante::class)->shouldReceive('gerar')->once()->andThrow(new RuntimeException('Falha de teste'));
    }

    app()->bind(EsajProvider::class, fn () => new EsajProviderComComprovante);
    app()->singleton(FonteRegistry::class, fn () => new FonteRegistry([new FonteQueLeComprovante]));

    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    if ($caso === 'api') {
        \App\Models\ConsultaLote::whereKey($loteId)->update(['origem' => 'api']);
    }

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-test',
        consultasIncluidas: ['tjal_esaj_segundo_grau'],
        alvo: ['documento' => '19919062000120', 'cnpj' => '19919062000120', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta'],
    );

    $bloco = ConsultaResultado::where('consulta_lote_id', $loteId)->first()->resultado_dados['tjal_esaj_segundo_grau'] ?? [];

    expect($bloco['comprovante_arquivo'] ?? null)->not->toBeNull()
        ->and($bloco['lido_de'] ?? null)->toBe('arquivo')
        ->and(Storage::disk('local')->get($bloco['comprovante_arquivo']))->toBe($original)
        ->and($bloco['status'])->toBe('Positiva');
    Http::assertSentCount(1);

    if ($caso !== 'compõe') {
        // Na API, a cópia composta não teria leitor e só ocuparia o armazenamento do cliente.
        expect($bloco)->not->toHaveKey('comprovante_consulta_arquivo');
        expect(Storage::disk('local')->allFiles())->toHaveCount(1);
    } else {
        $pdf = Storage::disk('local')->get($bloco['comprovante_consulta_arquivo']);
        expect(\App\Support\Reports\AnexosPdf::contar($pdf))->toBe(2);
    }
})->with(['compõe', 'falha', 'api']);
