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

/**
 * Provider que responde igual ao de cima, mas SEM procedência — é o estado em que a origem
 * respondeu e não deixou prova. Serve para provar que o backfill NÃO troca o bloco nesse caso.
 */
class EsajProviderSemPaginas implements ConsultaProvider
{
    public function nome(): string
    {
        return 'esaj';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        return new RespostaProvider(
            status: 'sucesso', httpCode: 200, raw: [], mensagem: null, billable: false, price: 0.0,
        );
    }
}

/**
 * Monta o cenário do defeito: bloco ENTREGUE (veredito bom, comprovante no acervo) e sem
 * `origem_paginas`. É o estado dos 5 comprovantes das 4 fontes de sanção da CGU nos lotes 556 e
 * 565, emitidos entre a migração para a API oficial e o fix `a9afcfeb`.
 *
 * @return array{0: \App\Models\ConsultaLote, 1: \App\Models\ConsultaResultado}
 */
function cenarioSemProcedencia(): array
{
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
            'tjal_esaj_segundo_grau' => [
                'status' => 'Positiva',
                'status_consulta' => 'SUCESSO',
                'total_registros' => 1,
                'comprovante_sintetico' => true,
                'comprovante_arquivo' => 'comprovantes/1/2026/09/sem-procedencia.pdf',
            ],
        ],
    ]);

    return [$lote, $resultado];
}

it('SEM_PROCEDENCIA reemite o comprovante do bloco já entregue e guarda o anterior', function () {
    Storage::fake(config('consultas.comprovantes.disco', 'local'));

    app()->bind(EsajProvider::class, fn () => new EsajProviderFalso);
    app()->singleton(FonteRegistry::class, fn () => new FonteRegistry([new TjalSegundoGrauFalsa]));

    [$lote, $resultado] = cenarioSemProcedencia();

    Artisan::call('consultas:backfill-fonte', [
        'chave' => 'tjal_esaj_segundo_grau',
        '--status' => 'SEM_PROCEDENCIA',
        '--lote' => [$lote->id],
        '--no-interaction' => true,
    ]);

    $bloco = ConsultaResultado::find($resultado->id)->resultado_dados['tjal_esaj_segundo_grau'];

    expect($bloco['origem_paginas'][0]['arquivo'] ?? '')->not->toBe('')
        ->and($bloco['comprovante_arquivo'] ?? '')->not->toBe('comprovantes/1/2026/09/sem-procedencia.pdf')
        // O PDF velho continua rastreável: trocar o ponteiro sem isto deixa o arquivo sem dono,
        // pesando na cota e sem caminho de volta para a consulta.
        ->and($bloco['comprovantes_anteriores'] ?? [])->toContain('comprovantes/1/2026/09/sem-procedencia.pdf');
});

it('SEM_PROCEDENCIA preserva o bloco quando a re-execução também volta sem prova', function () {
    Storage::fake(config('consultas.comprovantes.disco', 'local'));

    app()->bind(EsajProvider::class, fn () => new EsajProviderSemPaginas);
    app()->singleton(FonteRegistry::class, fn () => new FonteRegistry([new TjalSegundoGrauFalsa]));

    [$lote, $resultado] = cenarioSemProcedencia();

    Artisan::call('consultas:backfill-fonte', [
        'chave' => 'tjal_esaj_segundo_grau',
        '--status' => 'SEM_PROCEDENCIA',
        '--lote' => [$lote->id],
        '--no-interaction' => true,
    ]);

    $bloco = ConsultaResultado::find($resultado->id)->resultado_dados['tjal_esaj_segundo_grau'];

    // Trocar aqui só mudaria a data do comprovante, mantendo o mesmo defeito.
    expect($bloco['comprovante_arquivo'])->toBe('comprovantes/1/2026/09/sem-procedencia.pdf')
        ->and($bloco['origem_paginas'] ?? [])->toBe([]);
});

it('SEM_PROCEDENCIA ignora o bloco cujo comprovante é o recibo do provedor', function () {
    Storage::fake(config('consultas.comprovantes.disco', 'local'));

    app()->bind(EsajProvider::class, fn () => new EsajProviderFalso);
    app()->singleton(FonteRegistry::class, fn () => new FonteRegistry([new TjalSegundoGrauFalsa]));

    [$lote, $resultado] = cenarioSemProcedencia();

    // Estado da REVENDA: o comprovante é o `site_receipt` do provedor, nunca teve procedência e não
    // está quebrado. Re-executar seria chamada paga para trocar papel que está certo.
    $dados = $resultado->resultado_dados;
    unset($dados['tjal_esaj_segundo_grau']['comprovante_sintetico']);
    $dados['tjal_esaj_segundo_grau']['comprovante'] = 'https://provedor.example/recibo.pdf';
    $resultado->resultado_dados = $dados;
    $resultado->save();

    Artisan::call('consultas:backfill-fonte', [
        'chave' => 'tjal_esaj_segundo_grau',
        '--status' => 'SEM_PROCEDENCIA',
        '--lote' => [$lote->id],
        '--no-interaction' => true,
    ]);

    $bloco = ConsultaResultado::find($resultado->id)->resultado_dados['tjal_esaj_segundo_grau'];

    expect($bloco['comprovante_arquivo'])->toBe('comprovantes/1/2026/09/sem-procedencia.pdf')
        ->and($bloco['origem_paginas'] ?? [])->toBe([]);
});

it('SEM_PROCEDENCIA recusa fonte cujo comprovante é da própria origem', function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');

    // `cnd_federal` entrega a certidão em PDF da Receita: nunca teve `origem_paginas`, e varrer por
    // ausência re-executaria consulta PAGA para trocar papel que está certo.
    $codigo = Artisan::call('consultas:backfill-fonte', [
        'chave' => 'cnd_federal',
        '--status' => 'SEM_PROCEDENCIA',
        '--no-interaction' => true,
    ]);

    expect($codigo)->toBe(1);
});
