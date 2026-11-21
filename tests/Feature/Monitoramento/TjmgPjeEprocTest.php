<?php

use App\Models\Processo;
use App\Models\User;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Monitoramento\TribunalRouter;
use App\Services\Monitoramento\VarreduraProcessos;
use App\Support\Monitoramento\MigracaoDeSistema;
use Illuminate\Support\Facades\DB;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * TJMG: PJe e eproc ao mesmo tempo, com o MESMO número `5…` nos dois (2026-10-23).
 *
 * O TJMG migra o PJe para o eproc comarca a comarca. O PJe numera `5…`; o eproc numera `1…` e
 * recebe o `5…` migrado com o mesmo número. Medido no PJe: `5003496-19.2025.8.13.0460` migrou em
 * 06/07/2026 ("Migrada a tramitação do processo do sistema eletrônico originário para o outro
 * sistema eletrônico") e `5001651-15.2026.8.13.0460` teve "erro de migração" e segue no PJe.
 * Sem o PJe, os `5…` não migrados voltavam "o tribunal não respondeu" para sempre.
 */
const TJMG_PJE = '50016511520268130460';      // segue no PJe
const TJMG_MIGRADO = '50034961920258130460';  // migrou do PJe para o eproc, mesmo número
const TJMG_EPROC = '10002833920268130460';    // nasce no eproc
const TJMG_LEGADO = '00000012320158130024';   // numeração antiga: fica com o eproc, como antes

const TJMG_FRASE_MIGRACAO = 'Migrada a tramitação do processo do sistema eletrônico originário para o outro sistema eletrônico';

beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjmg_eproc_primeiro_grau', 'tjmg_eproc_segundo_grau', 'tjmg_pje_processos']);
    config()->set('advocacia.fontes_em_manutencao', []);
    config()->set('consultas.providers.tjmg_pje.habilitado', true);
    config()->set('consultas.providers.eproc.pausa_ms', 0);
});

function tjmgDesligarPje(): void
{
    config()->set('advocacia.fontes_publicas_liberadas', ['tjmg_eproc_primeiro_grau', 'tjmg_eproc_segundo_grau']);
}

/** Fake que responde POR SLUG e anota quem foi chamado. */
function tjmgProvider(array $porSlug): object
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

/**
 * @param  list<array{0: string, 1: string}>  $movimentos
 * @param  array<string, mixed>  $ficha  campos a mais do registro (ex.: `situacao`, que vira `extras`)
 */
function tjmgAchado(string $numero, array $movimentos, string $sistema = 'PJe', array $ficha = []): Closure
{
    return fn () => new RespostaProvider('sucesso', 200, ['data' => [['processos' => [$ficha + [
        'processo' => Processo::formatarNumero($numero),
        'classe' => '[CÍVEL] EXECUÇÃO FISCAL (1116)',
        'vara' => '1ª Vara Cível, Criminal e de Execuções Penais da Comarca de Ouro Fino',
        'grau' => 1,
        'sistema_origem' => $sistema,
        'ultimas_movimentacoes' => array_map(fn ($m) => ['data' => $m[0], 'movimento' => $m[1]], $movimentos),
        'movimentacoes_nao_servidas' => false,
    ]], 'pagina_atual' => 1, 'paginas' => 1]]]);
}

function tjmgVazio(): Closure
{
    return fn () => new RespostaProvider('nao_encontrado', 200, ['data' => [['processos' => [], 'pagina_atual' => 1, 'paginas' => 1]]], 'Processo não localizado.');
}

function tjmgMonitorado(User $user, string $numero, array $extras = []): Processo
{
    return Processo::create([
        'user_id' => $user->id, 'numero_cnj' => $numero, 'tribunal' => '8.13',
        'monitorado' => true, 'monitorado_desde' => now()->subDays(10), 'extras' => $extras ?: null,
    ]);
}

// ------------------------------------------------------------------ roteador

test('o número decide o sistema: 5… vai ao PJe; 1… e a numeração antiga ficam no eproc', function () {
    $router = app(TribunalRouter::class);

    expect($router->resolver(TJMG_PJE)?->chave())->toBe('tjmg_pje_processos')
        ->and($router->resolver(TJMG_EPROC)?->chave())->toBe('tjmg_eproc_primeiro_grau')
        ->and($router->resolver(TJMG_LEGADO)?->chave())->toBe('tjmg_eproc_primeiro_grau');
});

test('o 5… que já migrou é lido no eproc', function () {
    expect(app(TribunalRouter::class)->resolver(TJMG_MIGRADO, 1, 'eproc')?->chave())->toBe('tjmg_eproc_primeiro_grau');
});

test('com o PJe desligado tudo volta ao eproc, como antes', function () {
    tjmgDesligarPje();

    expect(app(TribunalRouter::class)->resolver(TJMG_PJE)?->chave())->toBe('tjmg_eproc_primeiro_grau');
});

test('sem número, preço e cobertura do TJMG seguem com o eproc', function () {
    expect(app(TribunalRouter::class)->fonteDoDestino('8.13', 1)?->chave())->toBe('tjmg_eproc_primeiro_grau');
});

test('o PJe do TJMG não vira card de busca por documento', function () {
    $fonte = app(TribunalRouter::class)->resolver(TJMG_PJE);

    expect($fonte->aceitaBuscaPorDocumento())->toBeFalse()
        ->and((array) config('advocacia.grupos.processual.fontes'))->not->toContain('tjmg_pje_processos')
        ->and(array_map(fn ($f) => $f->chave(), app(TribunalRouter::class)->fontesPorDocumento()))->not->toContain('tjmg_pje_processos');
});

// ------------------------------------------------------------------ migração

test('a frase de migração do PJe do TJMG é reconhecida, e o eproc do TJMG lê o migrado', function () {
    expect(MigracaoDeSistema::detectar([['data' => '06/07/2026 17:47:05', 'movimento' => TJMG_FRASE_MIGRACAO]]))
        ->toBe(['sistema' => 'eproc', 'data' => '06/07/2026 17:47:05'])
        ->and(MigracaoDeSistema::temPortaDeDestino('8.13', 'eproc'))->toBeTrue();
});

// ------------------------------------------------------------------ varredura

test('o 5… que só existe no PJe passa a ser lido lá, sem chamar o eproc', function () {
    $fake = tjmgProvider(['tjmg-pje/primeiro-grau' => tjmgAchado(TJMG_PJE, [
        ['19/10/2026 17:55:10', 'Juntada de Petição de petição'],
        ['20/05/2026 14:30:29', 'Distribuído por sorteio'],
    ])]);
    $user = User::factory()->create();
    $processo = tjmgMonitorado($user, TJMG_PJE);

    app(VarreduraProcessos::class)->executar(collect([$processo]));

    $execucao = DB::table('monitoramento_execucoes')->where('tipo', 'processo')->where('alvo_id', $processo->id)->first();
    expect(array_column($fake->chamadas, 'slug'))->toBe(['tjmg-pje/primeiro-grau'])
        ->and($fake->chamadas[0]['processo'])->toBe(TJMG_PJE)
        ->and($processo->fresh()->movimentacoes()->count())->toBe(2)
        ->and($execucao->fonte_chave)->toBe('tjmg_pje_processos')
        ->and($execucao->desfecho)->toBe('sem_novidade');
});

test('o PJe que não tem o 5… pergunta ao eproc antes de desistir', function () {
    $fake = tjmgProvider([
        'tjmg-pje/primeiro-grau' => tjmgVazio(),
        'eproc/tjmg/primeiro-grau' => tjmgAchado(TJMG_MIGRADO, [['15/10/2026 10:00:00', 'Juntada de petição']], 'eproc'),
    ]);
    $user = User::factory()->create();
    $processo = tjmgMonitorado($user, TJMG_MIGRADO);

    app(VarreduraProcessos::class)->executar(collect([$processo]));

    expect(array_column($fake->chamadas, 'slug'))->toBe(['tjmg-pje/primeiro-grau', 'eproc/tjmg/primeiro-grau'])
        ->and($processo->fresh()->movimentacoes()->count())->toBe(1);
});

test('o PJe que mostra a migração marca o processo e a varredura seguinte vai ao eproc', function () {
    $fake = tjmgProvider([
        'tjmg-pje/primeiro-grau' => tjmgAchado(TJMG_MIGRADO, [
            ['16/07/2026 00:34:58', 'Decorrido prazo de EMPRESA EXEMPLO em 15/07/2026 23:59.'],
            ['06/07/2026 17:47:05', TJMG_FRASE_MIGRACAO],
            ['02/12/2025 10:27:39', 'Distribuído por dependência'],
        ]),
        'eproc/tjmg/primeiro-grau' => tjmgAchado(TJMG_MIGRADO, [['15/10/2026 10:00:00', 'Juntada de petição']], 'eproc'),
    ]);
    $user = User::factory()->create();
    $processo = tjmgMonitorado($user, TJMG_MIGRADO);

    app(VarreduraProcessos::class)->executar(collect([$processo]));
    $marcado = $processo->fresh();

    expect($marcado->extras['migrado_para'] ?? null)->toBe('eproc')
        ->and($marcado->monitoramento_pausado_motivo)->toBeNull();

    app(VarreduraProcessos::class)->executar(collect([$marcado]));

    expect(array_column($fake->chamadas, 'slug'))->toBe(['tjmg-pje/primeiro-grau', 'eproc/tjmg/primeiro-grau']);
});

test('a leitura no eproc não apaga a marca de migrado, e a varredura seguinte segue no eproc', function () {
    // Produção, 26/10/2026 (id 11391): a ficha do eproc trouxe `situacao` e o `extras` inteiro foi
    // regravado sem `migrado_para` — a varredura seguinte voltaria ao PJe, de trilha congelada.
    $fake = tjmgProvider([
        'eproc/tjmg/primeiro-grau' => tjmgAchado(TJMG_MIGRADO, [['15/10/2026 10:00:00', 'Juntada de petição']], 'eproc', ['situacao' => 'MOVIMENTO']),
    ]);
    $user = User::factory()->create();
    $processo = tjmgMonitorado($user, TJMG_MIGRADO, ['migrado_para' => 'eproc', 'migrado_em' => '06/07/2026 17:47:05']);

    app(VarreduraProcessos::class)->executar(collect([$processo]));
    $lido = $processo->fresh();

    expect($lido->extras['situacao'] ?? null)->toBe('MOVIMENTO')
        ->and($lido->extras['migrado_para'] ?? null)->toBe('eproc')
        ->and($lido->extras['migrado_em'] ?? null)->toBe('06/07/2026 17:47:05');

    app(VarreduraProcessos::class)->executar(collect([$lido]));

    expect(array_column($fake->chamadas, 'slug'))->toBe(['eproc/tjmg/primeiro-grau', 'eproc/tjmg/primeiro-grau']);
});

test('o 1… nativo do eproc não passa pelo PJe quando o eproc acha', function () {
    $fake = tjmgProvider(['eproc/tjmg/primeiro-grau' => tjmgAchado(TJMG_EPROC, [['15/10/2026 10:00:00', 'Juntada de petição']], 'eproc')]);
    $user = User::factory()->create();

    app(VarreduraProcessos::class)->executar(collect([tjmgMonitorado($user, TJMG_EPROC)]));

    expect(array_column($fake->chamadas, 'slug'))->toBe(['eproc/tjmg/primeiro-grau']);
});

test('a troca do PJe para o eproc não vira mudança de vara nem devolve atos antigos como novidade', function () {
    // Produção, 27/10/2026 (ids 11403 e 11404): o mesmo processo lido pelo eproc e pelo PJe no
    // mesmo dia. Cada sistema escreve a ficha do seu jeito — "Juízo da 1ª Vara…" × "1ª Vara…",
    // "[CÍVEL] EXECUÇÃO FISCAL (1116)" × "EXECUÇÃO FISCAL", e o eproc reescreve cada ato do PJe
    // como "Juntado(a) - … - ID no PJe". Saíram 4 e-mails de "Mudança de vara" e 79 atos de
    // março a agosto voltaram como novidade.
    tjmgProvider([
        'tjmg-pje/primeiro-grau' => tjmgAchado(TJMG_MIGRADO, [
            ['16/07/2026 00:34:58', 'Decorrido prazo de EMPRESA EXEMPLO em 15/07/2026 23:59.'],
            ['06/07/2026 17:47:05', TJMG_FRASE_MIGRACAO],
            ['02/12/2025 10:27:39', 'Distribuído por dependência'],
        ], 'PJe', [
            'vara' => 'Juízo da 1ª Vara Cível, Criminal e de Execuções Penais da Comarca de Ouro Fino',
            'partes_rotulos' => ['ativo', 'passivo'],
            'ativo' => 'ANTONIO PORFIRIO DE FREITAS FILHO - CPF: 732.***.***-** (EMBARGANTE), GABRIEL MAGALHAES BORGES PRATA - OAB SP229234 - CPF: 294.***.***-** (ADVOGADO)',
            'passivo' => 'ESTADO DE MINAS GERAIS - CNPJ: 18.7**.***/****-** (EMBARGADO(A)) AGE Advocacia Geral do Estado',
        ]),
        'eproc/tjmg/primeiro-grau' => tjmgAchado(TJMG_MIGRADO, [
            ['20/10/2026 10:00:00', 'Juntada de petição'],
            ['16/07/2026 00:34:58', 'Juntado(a) - Decorrido prazo de EMPRESA EXEMPLO em 15/07/2026 23:59. - ID no PJe: 10714111382 (CERTIDAO1)'],
            ['02/12/2025 10:27:39', 'Juntado(a) - Distribuído por dependência'],
        ], 'eproc', [
            'classe' => 'EXECUÇÃO FISCAL',
            'partes_rotulos' => ['embargante', 'embargado'],
            'embargante' => 'ANTONIO PORFIRIO DE FREITAS FILHO Advogado: GABRIEL MAGALHÃES BORGES PRATA SP229234',
            'embargado' => 'ESTADO DE MINAS GERAIS Advogado: FABIO MURILO NAZAR AGE10606119',
        ]),
    ]);
    $user = User::factory()->create();
    $processo = tjmgMonitorado($user, TJMG_MIGRADO);

    app(VarreduraProcessos::class)->executar(collect([$processo]));
    app(VarreduraProcessos::class)->executar(collect([$processo->fresh()]));
    $lido = $processo->fresh();

    $novas = $lido->movimentacoes()->where('historica', false)->where('texto', 'like', 'Juntad%')->pluck('texto')->all();
    expect($lido->fonte_chave)->toBe('tjmg_eproc_primeiro_grau')
        ->and($lido->polos)->toHaveKeys(['embargante', 'embargado'])
        ->and($lido->alteracoes()->count())->toBe(0)
        ->and($novas)->toBe(['Juntada de petição'])
        ->and($lido->possivel_lacuna)->toBeFalse();
});
