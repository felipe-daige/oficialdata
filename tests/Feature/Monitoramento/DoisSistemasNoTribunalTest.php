<?php

use App\Models\Participante;
use App\Models\Processo;
use App\Models\User;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Monitoramento\TribunalRouter;
use App\Services\Monitoramento\VarreduraProcessos;
use App\Services\Monitoramento\VigilanciaPartes;
use App\Support\Monitoramento\MigracaoDeSistema;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * TJAC e TJMS rodam e-SAJ e eproc ao mesmo tempo (2026-10-01), com acervos diferentes.
 *
 * Medido no DJEN (29/09–01/10): no TJMS o eproc é 354 de 354 `5…` e o e-SAJ 65 de 65 `0…`; no
 * TJAC o eproc tem `5…` e alguns `0…` MIGRADOS do e-SAJ com o mesmo número. Sem decidir pelo
 * número, o roteador entregava o tribunal a quem estivesse registrado primeiro e metade dos
 * processos voltava "não localizado", sem erro.
 *
 * Spec: docs/produtos/monitoramento-processos/eproc-expansao-2026-10.md §decisão central.
 */
const DOIS_SIST_EPROC = '50004082520258010001';   // nasce no eproc do TJAC
const DOIS_SIST_ESAJ = '07068781920258010001';    // nasce no e-SAJ do TJAC
const DOIS_SIST_MIGRADO = '00010144120218010014'; // migrou do e-SAJ para o eproc, mesmo número

beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjac_esaj_primeiro_grau', 'tjac_eproc_primeiro_grau', 'tjsp_esaj_primeiro_grau']);
    config()->set('advocacia.fontes_em_manutencao', []);
    config()->set('consultas.providers.eproc.portais.tjac.primeiro-grau', [
        'habilitado' => true, 'url' => 'https://tjac1g.test', 'app' => 'eproc', 'teto_relacao' => 1000,
    ]);
    config()->set('consultas.providers.esaj.pausa_ms', 0);
    config()->set('consultas.providers.eproc.pausa_ms', 0);
});

function doisSistDesligarEproc(): void
{
    config()->set('consultas.providers.eproc.portais.tjac.primeiro-grau.habilitado', false);
}

/** Fake que responde POR SLUG — cada sistema com o seu desfecho — e anota quem foi chamado. */
function doisSistProvider(array $porSlug): object
{
    $fake = new class($porSlug) implements ConsultaProvider
    {
        public array $chamadas = [];

        public function __construct(private array $porSlug) {}

        public function nome(): string
        {
            return 'fake';
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            $this->chamadas[] = ['slug' => $slug] + $params;

            return ($this->porSlug[$slug] ?? fn () => new RespostaProvider('retry', 0, [], 'sem resposta'))($params);
        }
    };

    app()->instance(ConsultaProvider::class, $fake);

    return $fake;
}

function doisSistAchado(string $numero): Closure
{
    return fn () => new RespostaProvider('sucesso', 200, ['data' => [['processos' => [[
        'processo' => Processo::formatarNumero($numero),
        'classe' => 'Procedimento Comum Cível',
        'ultimas_movimentacoes' => [['data' => '20/08/2026', 'movimento' => 'Juntada de mandado', 'evento' => 2]],
    ]], 'pagina_atual' => 1, 'paginas' => 1]]]);
}

function doisSistVazio(): Closure
{
    return fn () => new RespostaProvider('nao_encontrado', 200, ['data' => [['processos' => [], 'pagina_atual' => 1, 'paginas' => 1]]], 'Processo não localizado neste tribunal.');
}

function doisSistMonitorado(User $user, string $numero, array $extras = [], ?int $participanteId = null): Processo
{
    return Processo::create([
        'user_id' => $user->id, 'numero_cnj' => $numero, 'grau' => 1, 'tribunal' => '8.01',
        'monitorado' => true, 'monitorado_desde' => now()->subDays(10),
        'participante_id' => $participanteId, 'extras' => $extras ?: null,
    ]);
}

// ------------------------------------------------------------------ roteador

test('o número decide o sistema: 5… vai ao eproc, 0… fica no e-SAJ', function () {
    $router = app(TribunalRouter::class);

    expect($router->resolver(DOIS_SIST_EPROC, 1)?->chave())->toBe('tjac_eproc_primeiro_grau')
        ->and($router->resolver(DOIS_SIST_ESAJ, 1)?->chave())->toBe('tjac_esaj_primeiro_grau');
});

test('processo migrado do e-SAJ é lido no eproc, apesar do número 0…', function () {
    expect(app(TribunalRouter::class)->resolver(DOIS_SIST_MIGRADO, 1, 'eproc')?->chave())->toBe('tjac_eproc_primeiro_grau')
        ->and(app(TribunalRouter::class)->resolver(DOIS_SIST_MIGRADO, 1)?->chave())->toBe('tjac_esaj_primeiro_grau');
});

test('com o eproc desligado tudo continua no e-SAJ, como antes da expansão', function () {
    doisSistDesligarEproc();
    $router = app(TribunalRouter::class);

    expect($router->resolver(DOIS_SIST_EPROC, 1)?->chave())->toBe('tjac_esaj_primeiro_grau')
        ->and($router->resolver(DOIS_SIST_MIGRADO, 1, 'eproc')?->chave())->toBe('tjac_esaj_primeiro_grau');
});

test('sem número, o destino segue com o e-SAJ (preço e cobertura não mudam)', function () {
    expect(app(TribunalRouter::class)->fonteDoDestino('8.01', 1)?->chave())->toBe('tjac_esaj_primeiro_grau');
});

test('o TJSP não muda: a porta eproc dele mora no próprio e-SAJ', function () {
    config()->set('consultas.providers.esaj.portais.tjsp', 'https://esaj.test');

    expect(app(TribunalRouter::class)->resolver('10034807520248260115', 1, 'eproc')?->chave())->toBe('tjsp_esaj_primeiro_grau');
});

// ------------------------------------------------------------------ migração

test('a frase de migração do TJAC é reconhecida', function () {
    // Texto real do e-SAJ do 0001014-41.2021.8.01.0014, ato de 21/09/2026 (Fase 1).
    $ato = 'Migração de Sistema Eletrônico Ficam as partes e seus respectivos(as) advogados(as) intimados(as) '
        .'de que o presente processo, sob o número: 00010144120218010014, passará a tramitar no sistema eproc '
        .'da Justiça Estadual do Acre. A partir desta data, todos os atos processuais deverão ser praticados '
        .'exclusivamente no sistema eproc, vedada qualquer movimentação no SAJ';

    expect(MigracaoDeSistema::detectar([['data' => '21/09/2026', 'movimento' => $ato]]))
        ->toBe(['sistema' => 'eproc', 'data' => '21/09/2026']);
});

test('o migrado do TJAC só é lido quando o eproc do TJAC está no ar', function () {
    expect(MigracaoDeSistema::temPortaDeDestino('8.01', 'eproc'))->toBeTrue()
        ->and(MigracaoDeSistema::temPortaDeDestino('8.12', 'eproc'))->toBeFalse()
        ->and(MigracaoDeSistema::temPortaDeDestino('8.26', 'eproc'))->toBeTrue()
        ->and(MigracaoDeSistema::temPortaDeDestino('8.01', 'pje'))->toBeFalse();

    doisSistDesligarEproc();

    expect(MigracaoDeSistema::temPortaDeDestino('8.01', 'eproc'))->toBeFalse();
});

// ------------------------------------------------------------------ varredura

test('a mesma parte nos dois sistemas vira duas chamadas, cada uma no seu', function () {
    $user = User::factory()->create();
    $parte = Participante::create(['user_id' => $user->id, 'cliente_id' => donoTeste($user->id), 'documento' => '29979036000140', 'razao_social' => 'INSS']);
    $eproc = doisSistMonitorado($user, DOIS_SIST_EPROC, participanteId: $parte->id);
    $esaj = doisSistMonitorado($user, DOIS_SIST_ESAJ, participanteId: $parte->id);

    expect($eproc->chaveDeVarredura())->not->toBe($esaj->chaveDeVarredura());

    // Desligado o eproc, os dois voltam ao mesmo grupo — a chave de antes, sem sufixo.
    doisSistDesligarEproc();

    expect($eproc->chaveDeVarredura())->toBe($esaj->chaveDeVarredura())
        ->and($esaj->chaveDeVarredura())->toBe("{$user->id}|p{$parte->id}|8.01|g1");
});

test('não encontrado num sistema pergunta ao outro antes de desistir', function () {
    $fake = doisSistProvider([
        'esaj/tjac/primeiro-grau' => doisSistVazio(),
        'eproc/tjac/primeiro-grau' => doisSistAchado(DOIS_SIST_ESAJ),
    ]);
    $user = User::factory()->create();
    $processo = doisSistMonitorado($user, DOIS_SIST_ESAJ);

    $r = app(VarreduraProcessos::class)->executar(collect([$processo]));

    expect(array_column($fake->chamadas, 'slug'))->toBe(['esaj/tjac/primeiro-grau', 'eproc/tjac/primeiro-grau'])
        ->and($r['chamadas'])->toBe(2)
        ->and($processo->fresh()->movimentacoes()->count())->toBe(1);
});

test('achado no primeiro sistema não pergunta ao outro', function () {
    $fake = doisSistProvider(['eproc/tjac/primeiro-grau' => doisSistAchado(DOIS_SIST_EPROC)]);
    $user = User::factory()->create();

    app(VarreduraProcessos::class)->executar(collect([doisSistMonitorado($user, DOIS_SIST_EPROC)]));

    expect(array_column($fake->chamadas, 'slug'))->toBe(['eproc/tjac/primeiro-grau']);
});

test('o migrado vai direto ao eproc, sem passar pela trilha congelada do e-SAJ', function () {
    $fake = doisSistProvider(['eproc/tjac/primeiro-grau' => doisSistAchado(DOIS_SIST_MIGRADO)]);
    $user = User::factory()->create();
    $processo = doisSistMonitorado($user, DOIS_SIST_MIGRADO, ['migrado_para' => 'eproc', 'migrado_em' => '21/09/2026']);

    app(VarreduraProcessos::class)->executar(collect([$processo]));

    expect(array_column($fake->chamadas, 'slug'))->toBe(['eproc/tjac/primeiro-grau'])
        ->and($processo->fresh()->monitoramento_pausado_motivo)->toBeNull();
});

// ------------------------------------------------------------------ vigilância

test('a vigilância da parte lê os dois acervos do tribunal', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    $fake = doisSistProvider([
        'esaj/tjac/primeiro-grau' => doisSistAchado(DOIS_SIST_ESAJ),
        'eproc/tjac/primeiro-grau' => doisSistAchado(DOIS_SIST_EPROC),
    ]);
    $user = User::factory()->create();
    $parte = Participante::create(['user_id' => $user->id, 'cliente_id' => donoTeste($user->id), 'documento' => '29979036000140', 'razao_social' => 'INSS']);
    $vigilancia = app(VigilanciaPartes::class)->assinar($user, ['tipo' => 'participante', 'id' => $parte->id], '8.01', 1);

    app(VigilanciaPartes::class)->executar(collect([$vigilancia->fresh()]));

    expect(array_column($fake->chamadas, 'slug'))->toBe(['esaj/tjac/primeiro-grau', 'eproc/tjac/primeiro-grau'])
        ->and(Processo::where('user_id', $user->id)->pluck('numero_cnj')->sort()->values()->all())
        ->toBe([DOIS_SIST_ESAJ, DOIS_SIST_EPROC]);
});

// ------------------------------------------------------------------ mesmo acervo não é outro sistema

test('no TJSP a gêmea paga é o MESMO acervo: não encontrado no e-SAJ não vira chamada paga', function () {
    config([
        'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 'token-de-teste',
        'consultas.providers.esaj.portais.tjsp' => 'https://esaj.test',
        'advocacia.fontes_publicas_liberadas' => ['tjsp_esaj_primeiro_grau', 'tjsp_primeiro_grau'],
    ]);
    $fake = doisSistProvider(['esaj/tjsp/primeiro-grau' => doisSistVazio()]);
    $user = User::factory()->create();
    $processo = Processo::create([
        'user_id' => $user->id, 'numero_cnj' => '10034807520248260115', 'grau' => 1, 'tribunal' => '8.26',
        'monitorado' => true, 'monitorado_desde' => now()->subDays(10),
    ]);

    // A gêmea paga está de fato à venda — senão o teste passaria por vacuidade.
    expect(app(\App\Services\Consultas\FonteRegistry::class)->get('tjsp_primeiro_grau')->pronta())->toBeTrue();

    app(VarreduraProcessos::class)->executar(collect([$processo]));

    expect(array_column($fake->chamadas, 'slug'))->toBe(['esaj/tjsp/primeiro-grau'])
        ->and(app(TribunalRouter::class)->outrosAcervosPorDocumento(
            app(TribunalRouter::class)->fonteDoDestino('8.26', 1), '8.26', 1,
        ))->toBe([]);
});
