<?php

use App\Models\Cliente;
use App\Models\Processo;
use App\Models\User;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\FonteRegistry;
use App\Services\Monitoramento\ProgressoVarredura;
use App\Services\Monitoramento\TribunalRouter;
use App\Services\Monitoramento\VarreduraProcessos;
use Illuminate\Support\Facades\DB;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Teste de monitoramento da conta Brasil Salomão, 19/10/2026 (u583, processos 17026–17042).
 *
 * Sete processos PJe do TJBA (`80…`) foram ao eproc — piloto de competência delegada do INSS — porque
 * as três fontes atuais da Bahia reconheciam qualquer número e o eproc é o primeiro registrado. A
 * busca por número no eproc não tem desfecho `nao_encontrado` (só `sucesso` ou `retry`), então a
 * cadeia de outros sistemas nunca chegou ao PJe, que tinha o processo (smoke pago 19/10).
 *
 * TJRJ/TJMT terminaram com o tribunal dizendo que não tinha o número, e a tela afirmou "o tribunal
 * não respondeu". TJSC `…0000` (competência originária, 2º grau) foi lido no 1º grau.
 */
const NFS_PJE = '80230503220228050001';       // PJe TJBA, achado no smoke de 19/10
const NFS_EPROC = '50000010320258050229';     // sequencial do eproc TJBA (vara piloto 0229)
const NFS_ORIGINARIO = '80000010020268050000'; // OOOO = 0000: competência originária do tribunal

beforeEach(function () {
    config([
        'consultas.providers.tjba_pje.habilitado' => true,
        'consultas.providers.tjba_pje.busca_partes_habilitada' => false,
        'consultas.providers.tjba_projudi.habilitado' => true,
        'services.twocaptcha.key' => 'teste',
        'consultas.providers.eproc.portais.tjba.primeiro-grau' => ['habilitado' => true, 'url' => 'https://eproc1g.tjba.test', 'app' => 'eproc'],
        'consultas.providers.eproc.pausa_ms' => 0,
        'advocacia.fontes_publicas_liberadas' => ['tjba_eproc_primeiro_grau', 'tjba_pje_primeiro_grau', 'tjba_pje_segundo_grau', 'tjba_projudi_primeiro_grau'],
        'advocacia.fontes_em_manutencao' => [],
        // O Projudi do TJBA só fica pronto com a saída residencial, que é do `.env` de produção
        // (sair direto ele recusa). Nenhuma chamada sai daqui: o provider é falso.
        'rpa.proxy_residencial.ativo' => true,
    ]);
});

/** Fake por slug; slug sem desfecho declarado devolve `retry`, como o eproc num número alheio. */
function nfsProvider(array $porSlug): object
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
            $this->chamadas[] = $slug;

            return ($this->porSlug[$slug] ?? fn () => new RespostaProvider('retry', 200, [], 'O eproc não respondeu num formato reconhecido.'))();
        }
    };

    app()->instance(ConsultaProvider::class, $fake);

    return $fake;
}

function nfsAchado(string $numero): Closure
{
    return fn () => new RespostaProvider('sucesso', 200, ['data' => [['processos' => [[
        'processo' => Processo::formatarNumero($numero),
        'classe' => 'Mandado de Segurança Cível',
        'ultimas_movimentacoes' => [['data' => '15/10/2026', 'movimento' => 'Conclusos para decisão']],
    ]], 'pagina_atual' => 1, 'paginas' => 1]]]);
}

function nfsVazio(): Closure
{
    return fn () => new RespostaProvider('nao_encontrado', 200, ['data' => [['processos' => [], 'pagina_atual' => 1, 'paginas' => 1]]], 'Processo não localizado.');
}

function nfsMonitorado(string $numero, ?int $grau = null): Processo
{
    return Processo::create([
        'user_id' => User::factory()->create()->id, 'numero_cnj' => $numero, 'grau' => $grau,
        'tribunal' => Processo::tribunalDoNumero($numero), 'monitorado' => true, 'monitorado_desde' => now(),
    ]);
}

function nfsChaves(array $fontes): array
{
    return array_map(fn ($f) => $f->chave(), $fontes);
}

// ------------------------------------------------------------------ A: sistema pelo número

test('número PJe do TJBA vai ao PJe, sequencial 5… ao eproc, sistema explícito manda', function () {
    $router = app(TribunalRouter::class);

    expect($router->resolver(NFS_PJE)?->chave())->toBe('tjba_pje_primeiro_grau')
        ->and($router->resolver(NFS_EPROC)?->chave())->toBe('tjba_eproc_primeiro_grau')
        ->and($router->resolver(NFS_PJE, 1, 'eproc')?->chave())->toBe('tjba_eproc_primeiro_grau');
});

test('quem não reconhece o número fica por último entre os outros sistemas', function () {
    $router = app(TribunalRouter::class);
    $pje = app(FonteRegistry::class)->get('tjba_pje_primeiro_grau');

    // O `retry` do eproc num número alheio encerraria a cadeia antes do Projudi.
    expect(nfsChaves($router->outrosSistemas($pje, NFS_PJE)))
        ->toBe(['tjba_pje_segundo_grau', 'tjba_projudi_primeiro_grau', 'tjba_eproc_primeiro_grau']);
});

test('processo PJe do TJBA sem grau é lido no PJe, sem passar pelo eproc', function () {
    $fake = nfsProvider(['pje-consulta-publica/tjba/primeiro-grau' => nfsAchado(NFS_PJE)]);
    $processo = nfsMonitorado(NFS_PJE);

    app(VarreduraProcessos::class)->executar(collect([$processo]));

    expect($fake->chamadas)->not->toContain('eproc/tjba/primeiro-grau')
        ->and($fake->chamadas[0])->toBe('pje-consulta-publica/tjba/primeiro-grau')
        ->and($processo->fresh()->movimentacoes()->count())->toBe(1)
        ->and(ProgressoVarredura::ler($processo->user_id, $processo->id)['estado'])->toBe('concluido');
});

// ------------------------------------------------------------------ B: não localizado ≠ sem resposta

test('tribunal que responde sem o processo encerra como não localizado, não como sem resposta', function () {
    nfsProvider([
        'pje-consulta-publica/tjba/primeiro-grau' => nfsVazio(), 'pje-consulta-publica/tjba/segundo-grau' => nfsVazio(),
        'tjba-projudi/primeiro-grau' => nfsVazio(), 'eproc/tjba/primeiro-grau' => nfsVazio(),
    ]);
    $processo = nfsMonitorado(NFS_PJE);

    app(VarreduraProcessos::class)->executar(collect([$processo]));
    $p = ProgressoVarredura::ler($processo->user_id, $processo->id);

    expect($p['estado'])->toBe('nao_localizado')
        ->and($p['concluido'])->toBeTrue()
        ->and($p['mensagem'])->toContain('não localizou')
        ->and($p['mensagem'])->not->toContain('não respondeu');
});

test('sem resposta de verdade continua dizendo que o tribunal não respondeu', function () {
    nfsProvider([]);
    $processo = nfsMonitorado(NFS_PJE);

    app(VarreduraProcessos::class)->executar(collect([$processo]));
    $p = ProgressoVarredura::ler($processo->user_id, $processo->id);

    expect($p['estado'])->toBe('erro')->and($p['mensagem'])->toContain('não respondeu');
});

// Conta u583, 20–23/10/2026: o eproc respondia "nada consta" ao CNPJ do cliente e `retry` ao número,
// que estava em outro sistema do tribunal. A tela dizia "o tribunal não respondeu" e a colagem,
// "tribunal fora do ar", por um mês, com o tribunal no ar.
test('tribunal que diz "não tenho" num sistema e falha no outro não vira "não respondeu"', function () {
    nfsProvider(['pje-consulta-publica/tjba/primeiro-grau' => nfsVazio()]); // PJe 2º grau e os demais caem no `retry`
    $processo = nfsMonitorado(NFS_PJE);

    app(VarreduraProcessos::class)->executar(collect([$processo]));
    $p = ProgressoVarredura::ler($processo->user_id, $processo->id);
    $execucao = DB::table('monitoramento_execucoes')->where('alvo_id', $processo->id)->first();

    expect($p['estado'])->toBe('sem_leitura')
        ->and($p['concluido'])->toBeTrue()
        ->and($p['mensagem'])->toContain('outro sistema do tribunal')
        ->and($p['mensagem'])->not->toContain('não respondeu')
        ->and($execucao->desfecho)->toBe('sem_resposta')
        ->and(json_decode($execucao->detalhes, true)['tribunal_respondeu'] ?? null)->toBeTrue();
});

test('nada consta pelo CNPJ e retry pelo número (o caso do Marcello) também não é "não respondeu"', function () {
    $chamadas = 0;
    nfsProvider(['eproc/tjba/primeiro-grau' => function () use (&$chamadas) {
        return $chamadas++ === 0
            ? nfsVazio()()
            : new RespostaProvider('retry', 200, [], 'O eproc não respondeu num formato reconhecido.');
    }]);
    $processo = nfsMonitorado(NFS_EPROC);
    $cliente = Cliente::create(['user_id' => $processo->user_id, 'documento' => '44230464000321',
        'razao_social' => 'Cliente Exemplo Ltda.', 'ativo' => true]);
    $processo->update(['cliente_id' => $cliente->id]);

    app(VarreduraProcessos::class)->executar(collect([$processo->fresh()]));
    $p = ProgressoVarredura::ler($processo->user_id, $processo->id);

    expect($chamadas)->toBe(2, 'uma busca pelo CNPJ e uma pelo número')
        ->and($p['estado'])->toBe('sem_leitura')
        ->and($p['mensagem'])->not->toContain('não respondeu');
});

// ------------------------------------------------------------------ C: grau pela origem 0000

test('origem 0000 é competência originária: sem grau informado, lê o 2º grau', function () {
    expect(Processo::grauDoNumero(NFS_ORIGINARIO))->toBe(2)
        ->and(Processo::grauDoNumero(NFS_PJE))->toBeNull()
        ->and(Processo::grauDoNumero('123'))->toBeNull()
        ->and(app(TribunalRouter::class)->resolver(NFS_ORIGINARIO)?->chave())->toBe('tjba_pje_segundo_grau')
        // Grau informado vence a inferência.
        ->and(app(TribunalRouter::class)->resolver(NFS_ORIGINARIO, 1)?->chave())->toBe('tjba_pje_primeiro_grau');
});
