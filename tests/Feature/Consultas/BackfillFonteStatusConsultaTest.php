<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjalEsajSegundoGrauFonte;
use App\Services\Consultas\Providers\EsajProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * 🔴 Veredito em `status_consulta` também é veredito.
 *
 * Parte das fontes (33 em 2026-09-24 — a JUCESP entre elas) grava o desfecho só em
 * `status_consulta`, sem `status`. O `--status=AUSENTE` lia apenas `status`, achava o bloco "sem
 * veredito" e preservava o furo: no backfill dos lotes 754/755 a JUCESP devolveu 200 com as
 * empresas do sócio em 3 alvos e as 3 linhas continuaram sem resultado.
 */
class EsajProviderEntregaSemStatus implements ConsultaProvider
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

class TjalSegundoGrauSoStatusConsulta extends TjalEsajSegundoGrauFonte
{
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        return [$this->chave() => [
            'status_consulta' => 'SUCESSO',
            'mensagem' => 'Consta em 1 empresa(s).',
            'empresas' => [['nire' => '35212345678', 'empresa' => 'ACME LTDA', 'municipio' => 'AMPARO']],
        ]];
    }
}

it('AUSENTE substitui quando o bloco novo traz o veredito só em status_consulta', function () {
    Storage::fake(config('consultas.comprovantes.disco', 'local'));

    app()->bind(EsajProvider::class, fn () => new EsajProviderEntregaSemStatus);
    app()->singleton(FonteRegistry::class, fn () => new FonteRegistry([new TjalSegundoGrauSoStatusConsulta]));

    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => 'concluido',
        'total_participantes' => 1,
        'creditos_cobrados' => 1,
        'fontes_selecionadas' => ['tjal_esaj_segundo_grau'],
    ]);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'status' => 'erro',
        'resultado_dados' => [
            '_alvo_contexto' => ['documento' => '23927194468', 'tipo_pessoa' => 'PF'],
            '_fontes_erro' => ['tjal_esaj_segundo_grau' => ['codigo' => 0, 'status' => 'fatal', 'origem' => 'integracao']],
        ],
    ]);

    Artisan::call('consultas:backfill-fonte', [
        'chave' => 'tjal_esaj_segundo_grau',
        '--status' => 'AUSENTE',
        '--lote' => [$lote->id],
        '--no-interaction' => true,
    ]);

    $dados = ConsultaResultado::find($resultado->id)->resultado_dados;

    expect($dados['tjal_esaj_segundo_grau']['status_consulta'] ?? null)->toBe('SUCESSO')
        ->and($dados['tjal_esaj_segundo_grau']['empresas'])->toHaveCount(1)
        ->and($dados['_fontes_erro']['tjal_esaj_segundo_grau'] ?? null)->toBeNull();
});

/** Linha em erro só com a fonte que o backfill vai entregar, mais o que mais estiver em `_fontes_erro`. */
function linhaEmErroParaBackfill(array $outrosErros = []): array
{
    Storage::fake(config('consultas.comprovantes.disco', 'local'));
    app()->bind(EsajProvider::class, fn () => new EsajProviderEntregaSemStatus);
    app()->singleton(FonteRegistry::class, fn () => new FonteRegistry([new TjalSegundoGrauSoStatusConsulta]));

    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => 'concluido',
        'total_participantes' => 1,
        'creditos_cobrados' => 1,
        'fontes_selecionadas' => ['tjal_esaj_segundo_grau'],
    ]);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'status' => 'erro',
        'error_message' => 'A origem recusou a emissão.',
        'resultado_dados' => [
            '_alvo_contexto' => ['documento' => '23927194468', 'tipo_pessoa' => 'PF'],
            '_fontes_erro' => ['tjal_esaj_segundo_grau' => ['codigo' => 0, 'status' => 'fatal', 'origem' => 'integracao']] + $outrosErros,
        ],
    ]);

    Artisan::call('consultas:backfill-fonte', [
        'chave' => 'tjal_esaj_segundo_grau',
        '--status' => 'AUSENTE',
        '--lote' => [$lote->id],
        '--no-interaction' => true,
    ]);

    return [$resultado->fresh()];
}

it('linha em erro vira sucesso quando o backfill entrega a única fonte que faltava', function () {
    // Sem isto a tela seguia "Não concluída" sobre um bloco já entregue (lotes 1010/1027).
    [$linha] = linhaEmErroParaBackfill();

    expect($linha->status)->toBe('sucesso')
        ->and($linha->error_message)->toBeNull();
});

it('linha continua em erro enquanto outra fonte da mesma linha segue falhando', function () {
    [$linha] = linhaEmErroParaBackfill(['cnd_federal' => ['codigo' => 615, 'status' => 'retry', 'origem' => 'integracao']]);

    expect($linha->status)->toBe('erro')
        ->and($linha->resultado_dados['_fontes_erro'])->toHaveKey('cnd_federal');
});

class TjalSegundoGrauComPdfDoRpa extends TjalEsajSegundoGrauFonte
{
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        return [$this->chave() => ['status' => 'Negativa', 'arquivo_rpa' => 'rpa/mte/certidao.pdf']];
    }

    public function arquivoDoRpa(array $bloco): ?string
    {
        return $bloco['arquivo_rpa'] ?? null;
    }
}

it('PDF gravado pelo robô é adotado como comprovante, igual ao job', function () {
    // Lotes 997/1030 (19/10): o backfill do MTE entregou o veredito e deixou o PDF órfão no volume.
    app()->bind(EsajProvider::class, fn () => new EsajProviderEntregaSemStatus);
    app()->singleton(FonteRegistry::class, fn () => new FonteRegistry([new TjalSegundoGrauComPdfDoRpa]));
    $arquivador = Mockery::mock(App\Services\Consultas\ComprovanteArquivador::class)->makePartial();
    $arquivador->shouldReceive('adotarArquivoDoRpa')->once()
        ->withArgs(fn ($user, $rotulo, $caminho) => $caminho === 'rpa/mte/certidao.pdf')
        ->andReturn(['path' => 'comprovantes/1/2026/10/certidao.pdf', 'arquivado_em' => now()->toIso8601String()]);
    app()->instance(App\Services\Consultas\ComprovanteArquivador::class, $arquivador);

    $user = User::factory()->create();
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 1, 'fontes_selecionadas' => ['tjal_esaj_segundo_grau']]);
    $resultado = ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => 'sucesso', 'resultado_dados' => [
        '_alvo_contexto' => ['documento' => '23927194468', 'tipo_pessoa' => 'PF'],
        'tjal_esaj_segundo_grau' => ['status' => 'INDISPONIVEL'],
    ]]);

    Artisan::call('consultas:backfill-fonte', ['chave' => 'tjal_esaj_segundo_grau', '--status' => 'INDISPONIVEL',
        '--lote' => [$lote->id], '--no-interaction' => true]);

    $bloco = $resultado->fresh()->resultado_dados['tjal_esaj_segundo_grau'];
    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['comprovante_arquivo'] ?? null)->toBe('comprovantes/1/2026/10/certidao.pdf')
        ->and($bloco['arquivo_path'] ?? null)->toBe('comprovantes/1/2026/10/certidao.pdf');
});
