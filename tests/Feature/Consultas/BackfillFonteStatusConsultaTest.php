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
