<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\ConsultaReportService;
use App\Services\Consultas\ComprovantesPdf;
use App\Services\Consultas\Fontes\Investigacao\InvestigativaCpfFonte;
use App\Services\Mapas\ImagensLocalizacaoComprovante;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
});

function investigativaParaRelatorio(): array
{
    $user = User::factory()->create(['persona' => 'advogado']);
    $cliente = Cliente::create(['user_id' => $user->id, 'nome' => 'Pessoa de exemplo', 'documento' => '52998224725']);
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1,
        'fontes_selecionadas' => ['investigativa_cpf']]);
    $enderecos = array_map(fn ($i) => 'R EXEMPLO, '.($i * 100).' -  - CENTRO, CAMPO GRANDE-MS 79000000', range(1, 6));
    $path = "comprovantes/{$user->id}/investigativa.pdf";
    Storage::disk('local')->put($path, Barryvdh\DomPDF\Facade\Pdf::loadHTML('<h1>COMPROVANTE INTEGRAL DA CONSULTA</h1><p>Arquivo guardado antes da exportação.</p>')->output());
    $resultado = ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'cliente_id' => $cliente->id,
        'status' => 'sucesso', 'consultado_em' => now(), 'resultado_dados' => ['investigativa_cpf' => [
            'status' => 'Positiva', 'status_consulta' => 'SUCESSO', 'nome' => 'Pessoa de exemplo',
            'enderecos' => $enderecos, 'telefones' => [['numero' => '6732531418']],
            'parentes' => [['nome' => 'Parente de exemplo', 'parentesco' => 'MAE']],
            'comprovante_arquivo' => $path, 'comprovante_sintetico' => true,
        ]]]);

    return [$user, $lote, $resultado, $enderecos, $path];
}

function imagemInvestigativaTeste(): string
{
    return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aL1sAAAAASUVORK5CYII=';
}

it('incorpora o comprovante privado desta consulta e preserva o filtro das demais fontes', function () {
    [$user, $lote, $resultado, , $path] = investigativaParaRelatorio();
    $original = Storage::disk('local')->get($path);
    $dados = $resultado->resultado_dados;
    $dados['titular_email'] = ['comprovante_arquivo' => $path, 'comprovante_sintetico' => true];
    $resultado->update(['resultado_dados' => $dados]);

    $anexos = app(ComprovantesPdf::class)->anexos($lote);

    expect($anexos)->toHaveCount(1)
        ->and($anexos[0]['paginas'])->toHaveCount(1)
        ->and($anexos[0]['sintetico'])->toBeTrue()
        ->and($anexos[0]['aviso'])->toContain('base privada', 'não é certidão oficial')
        ->and(Storage::disk('local')->get($path))->toBe($original);

    $dados['investigativa_cpf']['comprovante_excluido_em'] = now()->toIso8601String();
    $resultado->update(['resultado_dados' => $dados]);
    expect(app(ComprovantesPdf::class)->anexos($lote))->toBeEmpty();
});

it('não incorpora arquivo de outra conta mesmo se a fonte declarar esse caminho', function () {
    [$user, $lote, $resultado] = investigativaParaRelatorio();
    $path = 'comprovantes/'.($user->id + 1).'/alheio.pdf';
    Storage::disk('local')->put($path, Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>Alheio</p>')->output());
    $dados = $resultado->resultado_dados;
    $dados['investigativa_cpf']['comprovante_arquivo'] = $path;
    $resultado->update(['resultado_dados' => $dados]);

    expect(app(ComprovantesPdf::class)->anexos($lote)[0]['paginas'])->toBeEmpty();
});

it('o relatório PDF contém imagens para além do segundo endereço e o comprovante incorporado', function () {
    [, $lote, , $enderecos] = investigativaParaRelatorio();
    $imagens = Mockery::mock(ImagensLocalizacaoComprovante::class)->makePartial();
    foreach ($enderecos as $i => $endereco) {
        $imagens->shouldReceive('para')->once()->with($endereco)->andReturn([
            'endereco' => $endereco, 'imagens' => [[
                'titulo' => 'Fachada do endereço '.($i + 1), 'dados' => imagemInvestigativaTeste(), 'capturada_em' => 'setembro de 2025',
            ]],
        ]);
    }
    app()->instance(ImagensLocalizacaoComprovante::class, $imagens);
    $service = app(ConsultaReportService::class);
    // Preparar os dados, inclusive para HTML, não compra imagens.
    expect($service->dadosRelatorio($lote, 'advogado')['detalhes'][0]['enderecos_investigativos'])->toBe($enderecos);
    $arquivo = tempnam(sys_get_temp_dir(), 'relatorio-investigativo-');
    try {
        file_put_contents($arquivo, $service->gerarPdf($lote, 'advogado')->output());
        $texto = (new Process(['pdftotext', '-layout', $arquivo, '-']))->mustRun()->getOutput();
        foreach (range(1, 6) as $i) {
            expect($texto)->toContain('Fachada do endereço '.$i);
        }
        expect($texto)->toContain('(67) 3253-1418', 'Parente de exemplo', 'Acessar comprovante da consulta',
            'base privada', 'não é certidão oficial', 'setembro de 2025');
        $lista = (new Process(['pdfimages', '-list', $arquivo]))->mustRun()->getOutput();
        // Além das imagens dos endereços, há pelo menos uma página rasterizada do comprovante.
        expect(preg_match_all('/^\s*\d+\s+\d+\s+image\s/m', $lista))->toBeGreaterThanOrEqual(7);
    } finally {
        unlink($arquivo);
    }
});

it('o comprovante inclui todos os endereços únicos e declara indisponibilidade sem cortar os demais', function () {
    [, , , $enderecos] = investigativaParaRelatorio();
    config(['consultas.comprovantes.max_localizacoes' => 2]);
    $imagens = Mockery::mock(ImagensLocalizacaoComprovante::class)->makePartial();
    foreach ($enderecos as $i => $endereco) {
        $imagens->shouldReceive('para')->once()->with($endereco)->andReturn($i === 2 ? null : [
            'endereco' => $endereco, 'imagens' => [['titulo' => 'Satélite', 'dados' => imagemInvestigativaTeste()]],
        ]);
    }
    app()->instance(ImagensLocalizacaoComprovante::class, $imagens);
    $job = new ProcessarConsultaJob(1, 'cliente', 1, 1, 'teste', [], [], []);
    $metodo = new ReflectionMethod($job, 'localizacoesDoComprovante');
    $saida = $metodo->invoke($job, new InvestigativaCpfFonte, ['enderecos' => [...$enderecos, $enderecos[0]]]);

    expect($saida)->toHaveCount(6)->and($saida[2]['aviso'])->toContain('Imagem indisponível')
        ->and($saida[5]['imagens'])->not->toBeEmpty();
    $html = view('reports.consulta-evidencia._imagens', ['localizacoes' => $saida, 'capturas' => []])->render();
    expect($html)->toContain($enderecos[2], 'Imagem indisponível', $enderecos[5]);
});

it('reutiliza as imagens do comprovante incorporado e complementa quando o arquivo não está disponível', function (bool $arquivoDisponivel) {
    [, $lote, $resultado, $enderecos, $path] = investigativaParaRelatorio();
    $dados = $resultado->resultado_dados;
    $dados['investigativa_cpf']['comprovante_enderecos_ilustrados'] = $enderecos;
    $resultado->update(['resultado_dados' => $dados]);
    if (! $arquivoDisponivel) {
        Storage::disk('local')->delete($path);
    }
    $imagens = Mockery::mock(ImagensLocalizacaoComprovante::class)->makePartial();
    $imagens->shouldReceive('para')->times($arquivoDisponivel ? 0 : 6)->andReturn(null);
    app()->instance(ImagensLocalizacaoComprovante::class, $imagens);

    expect(app(ConsultaReportService::class)->gerarPdf($lote, 'advogado')->output())->toStartWith('%PDF');
})->with([true, false]);
