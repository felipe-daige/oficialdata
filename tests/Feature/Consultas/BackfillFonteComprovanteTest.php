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
 * 🔴 O backfill entrega o DADO e a PEÇA — quem paga não pode receber um comprovante diferente por
 * causa de qual caminho executou a fonte. Medido em 2026-09-03 no lote 518: o
 * `tjal_esaj_segundo_grau` foi backfillado Positiva com 5 processos e comprovante nenhum, enquanto
 * o 1º grau do MESMO resultado — que rodou pelo job — saiu com PDF. Origem que não emite documento
 * (e-SAJ, CETESB, SIAM) só tem o comprovante sintético; sem ele o cliente fica sem o que arquivar.
 */
class EsajProviderFalso implements ConsultaProvider
{
    public function nome(): string
    {
        return 'esaj';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        return new RespostaProvider(
            status: 'sucesso', httpCode: 200, raw: [], mensagem: null, billable: false, price: 0.0,
            paginas: [['url' => 'https://esaj.tjal.jus.br/cposg5/search.do', 'html' => '<html>ficha</html>']],
        );
    }
}

class TjalSegundoGrauFalsa extends TjalEsajSegundoGrauFonte
{
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        return [$this->chave() => [
            'status' => 'Positiva',
            'status_consulta' => 'SUCESSO',
            'mensagem' => '1 processo(s) localizado(s).',
            'registros' => [[
                'processo' => '0000010-29.1994.8.02.0000',
                'classe' => 'Mandado de Segurança Cível',
                'foro' => 'Tribunal de Justiça',
                'vara' => 'Tribunal Pleno',
            ]],
            'total_registros' => 1,
            'nada_consta' => false,
        ]];
    }
}

it('backfill de fonte sem documento da origem sai com comprovante sintético', function () {
    Storage::fake(config('consultas.comprovantes.disco', 'local'));

    app()->bind(EsajProvider::class, fn () => new EsajProviderFalso);
    app()->singleton(FonteRegistry::class, fn () => new FonteRegistry([new TjalSegundoGrauFalsa]));

    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => 'concluido',
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'fontes_selecionadas' => ['tjal_esaj_segundo_grau'],
    ]);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'status' => 'sucesso',
        'resultado_dados' => [
            '_alvo_contexto' => ['documento' => '23927194468', 'tipo_pessoa' => 'PF'],
            'tjal_esaj_segundo_grau' => ['status' => 'INDETERMINADO', 'mensagem' => 'sem veredito'],
        ],
    ]);

    // `--no-interaction`: o comando só pergunta quando o terminal é interativo.
    Artisan::call('consultas:backfill-fonte', [
        'chave' => 'tjal_esaj_segundo_grau',
        '--status' => 'INDETERMINADO',
        '--lote' => [$lote->id],
        '--no-interaction' => true,
    ]);

    $bloco = ConsultaResultado::find($resultado->id)->resultado_dados['tjal_esaj_segundo_grau'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['comprovante_sintetico'] ?? null)->toBeTrue()
        ->and($bloco['comprovante_arquivo'] ?? '')->not->toBe('')
        // A página crua da origem é a procedência do PDF: sem ela o comprovante afirma sozinho.
        ->and($bloco['origem_paginas'][0]['arquivo'] ?? '')->not->toBe('');
});
