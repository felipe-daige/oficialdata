<?php

use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Djen\DjenClient;
use App\Services\Djen\VarreduraNumeroDjen;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// 🔴 Nomes com sufixo próprio: helper de Pest é GLOBAL e colide entre arquivos de teste.
function processoEsVarreduraNumero(array $extra = []): Processo
{
    $user = User::factory()->create();

    return Processo::create(array_merge([
        'user_id' => $user->id, 'numero_cnj' => '50004767420268080023',
        'numero_formatado' => '5000476-74.2026.8.08.0023',
        'tribunal' => '8.08', 'grau' => 1, 'monitorado' => true, 'ativo' => true,
    ], $extra));
}

function djenDubleVarreduraNumero(array ...$paginas): DjenClient
{
    return new class(...$paginas) extends DjenClient
    {
        public array $pedidos = [];

        private array $paginas;

        public function __construct(array ...$paginas)
        {
            $this->paginas = $paginas;
        }

        public function porNumero(string $numeroCnj, int $pagina = 1, ?string $inicio = null, ?string $fim = null): ?array
        {
            $this->pedidos[] = ['numero' => $numeroCnj, 'pagina' => $pagina, 'inicio' => $inicio, 'fim' => $fim];

            return $this->paginas[$pagina - 1] ?? null;
        }
    };
}

function publicacaoVarreduraNumero(string $id, string $data, string $tipo = 'Intimação', string $status = 'P'): array
{
    return ['id' => $id, 'data_disponibilizacao' => $data, 'tipoComunicacao' => $tipo, 'status' => $status,
        'nomeOrgao' => '1ª Vara Cível de Vitória', 'siglaTribunal' => 'TJES', 'texto' => 'Fica intimada a parte.'];
}

test('publicação do DJEN vira movimentação do processo, e intimação é CRÍTICA', function () {
    $processo = processoEsVarreduraNumero();
    $cliente = djenDubleVarreduraNumero(['count' => 2, 'items' => [
        publicacaoVarreduraNumero('901', '2026-11-05'),
        publicacaoVarreduraNumero('902', '2026-11-04', 'Comunicação'),
    ]]);

    $r = (new VarreduraNumeroDjen($cliente))->varrer($processo, 30);

    expect($r)->toMatchArray(['itens' => 2, 'novas' => 2, 'indisponivel' => false]);

    $movs = ProcessoMovimentacao::where('processo_id', $processo->id)->orderBy('data')->get();
    expect($movs)->toHaveCount(2)
        ->and($movs->last()->tier)->toBe(ProcessoMovimentacao::TIER_CRITICO)
        ->and($movs->first()->tier)->toBe(ProcessoMovimentacao::TIER_RELEVANTE)
        ->and($movs->last()->rotulo)->toBe('djen')
        // Quem avisa é o notificador de movimentação do processo monitorado, não o da OAB.
        ->and($movs->last()->notificada_em)->toBeNull()
        ->and($processo->fresh()->ultima_verificacao_em)->not->toBeNull();
});

test('🔴 rodar de novo não duplica a linha do tempo — o hash é o mesmo do caminho da OAB', function () {
    $processo = processoEsVarreduraNumero();
    $pagina = ['count' => 1, 'items' => [publicacaoVarreduraNumero('901', '2026-11-05')]];

    $primeira = (new VarreduraNumeroDjen(djenDubleVarreduraNumero($pagina)))->varrer($processo, 30);
    $segunda = (new VarreduraNumeroDjen(djenDubleVarreduraNumero($pagina)))->varrer($processo, 30);

    expect($primeira['novas'])->toBe(1)
        ->and($segunda['novas'])->toBe(0)
        ->and(ProcessoMovimentacao::where('processo_id', $processo->id)->count())->toBe(1)
        ->and(ProcessoMovimentacao::where('processo_id', $processo->id)->value('hash'))
        ->toBe(ProcessoMovimentacao::hashDe('2026-11-05', 'djen #901'));
});

test('publicação cancelada não entra, e rebaixa a que já existia', function () {
    $processo = processoEsVarreduraNumero();

    (new VarreduraNumeroDjen(djenDubleVarreduraNumero(['count' => 1, 'items' => [publicacaoVarreduraNumero('901', '2026-11-05')]])))->varrer($processo, 30);
    $r = (new VarreduraNumeroDjen(djenDubleVarreduraNumero(['count' => 1, 'items' => [publicacaoVarreduraNumero('901', '2026-11-05', 'Intimação', 'C')]])))->varrer($processo, 30);

    expect($r['novas'])->toBe(0)
        ->and(ProcessoMovimentacao::where('processo_id', $processo->id)->value('tier'))
        ->toBe(ProcessoMovimentacao::TIER_RUIDO);
});

test('🔴 DJEN sem resposta NÃO marca verificação — a janela não pode avançar sobre dia não lido', function () {
    $processo = processoEsVarreduraNumero();

    $r = (new VarreduraNumeroDjen(djenDubleVarreduraNumero()))->varrer($processo, 30);

    expect($r)->toMatchArray(['itens' => 0, 'novas' => 0, 'indisponivel' => true])
        ->and($processo->fresh()->ultima_verificacao_em)->toBeNull();
});

test('número que não é CNJ de 20 dígitos nem chega à origem', function () {
    $processo = processoEsVarreduraNumero(['numero_cnj' => '123']);
    $cliente = djenDubleVarreduraNumero(['count' => 0, 'items' => []]);

    $r = (new VarreduraNumeroDjen($cliente))->varrer($processo, 30);

    expect($r['indisponivel'])->toBeTrue()
        ->and($cliente->pedidos)->toBe([]);
});

test('a janela padrão parte da última verificação, com folga de 2 dias', function () {
    $processo = processoEsVarreduraNumero(['ultima_verificacao_em' => now()->subDays(10)]);
    $cliente = djenDubleVarreduraNumero(['count' => 0, 'items' => []]);

    (new VarreduraNumeroDjen($cliente))->varrer($processo);

    expect($cliente->pedidos[0]['inicio'])->toBe(now()->subDays(12)->toDateString())
        ->and($cliente->pedidos[0]['fim'])->toBe(now()->toDateString());
});

test('paginação só pede a próxima quando a página veio cheia', function () {
    $processo = processoEsVarreduraNumero();
    $cheia = ['count' => 60, 'items' => array_map(
        fn ($i) => publicacaoVarreduraNumero((string) (1000 + $i), '2026-11-0'.(($i % 9) + 1)),
        range(1, DjenClient::POR_PAGINA)
    )];
    $cliente = djenDubleVarreduraNumero($cheia, ['count' => 60, 'items' => [publicacaoVarreduraNumero('2001', '2026-10-30')]]);

    $r = (new VarreduraNumeroDjen($cliente))->varrer($processo, 30);

    expect($r['paginas'])->toBe(2)
        ->and(collect($cliente->pedidos)->pluck('pagina')->all())->toBe([1, 2]);
});
