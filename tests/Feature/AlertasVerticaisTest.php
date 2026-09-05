<?php

use App\Models\Alerta;
use App\Models\User;
use App\Services\AlertaCentralService;
use App\Support\Alertas\CatalogoAlertas;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function alertaDoTipo(User $user, string $tipo, string $severidade = 'media'): Alerta
{
    return Alerta::create([
        'user_id' => $user->id,
        'tipo' => $tipo,
        'categoria' => CatalogoAlertas::classeDe($tipo),
        'severidade' => $severidade,
        'status' => 'ativo',
        'titulo' => 'Alerta '.$tipo,
        'descricao' => 'Descrição de teste',
        'total_afetados' => 1,
        'hash' => hash('sha256', $user->id.':'.$tipo),
    ]);
}

// ─────────────────────────────────────────────────────────── catálogo

it('mantém todo tipo emitido dentro do catálogo', function () {
    // Rede de auditoria: é assim que a taxonomia divergiu da última vez — um gerador novo passou
    // a emitir um tipo e ninguém o registrou, então ele sumiu das abas sem erro nenhum.
    $emitidos = [];

    foreach ([
        app_path('Services/AlertaCentralService.php'),
        app_path('Services/NotasFiscaisAlertService.php'),
        app_path('Services/SaldoBaixoNotifier.php'),
        app_path('Support/Monitoramento/AlertaCentralNotifier.php'),
        app_path('Services/Monitoramento/NotificadorMovimentacoes.php'),
        app_path('Services/Monitoramento/NotificadorAlteracoes.php'),
        app_path('Services/Monitoramento/VigilanciaPartes.php'),
    ] as $arquivo) {
        preg_match_all("/'(?:tipo|id)' => '([a-z0-9_]+)'/", file_get_contents($arquivo), $m);
        $emitidos = array_merge($emitidos, $m[1]);
    }

    // No NotasFiscaisAlertService, a chave do tipo de alerta é `id` — o campo `tipo` ali significa
    // outra coisa: o TIER DE PLANO ('free'/'paid') que decide se o alerta é exibido ou fica atrás
    // do gate. Homônimo, não taxonomia; o que vira `Alerta::tipo` é o `id`.
    $emitidos = array_diff(array_unique($emitidos), ['free', 'paid']);
    $foraDoCatalogo = array_values(array_diff($emitidos, array_keys(CatalogoAlertas::TIPOS)));

    expect($foraDoCatalogo)->toBe([]);
});

it('dá classe e ao menos uma vertical a todo tipo do catálogo', function () {
    $classesInvalidas = [];
    $semVertical = [];
    $verticaisInvalidas = [];

    foreach (CatalogoAlertas::TIPOS as $tipo => $meta) {
        if (! array_key_exists($meta['classe'], CatalogoAlertas::CLASSES)) {
            $classesInvalidas[] = $tipo;
        }

        if ($meta['verticais'] === []) {
            $semVertical[] = $tipo;
        }

        foreach ($meta['verticais'] as $vertical) {
            if (! in_array($vertical, User::VISOES, true)) {
                $verticaisInvalidas[] = "{$tipo}:{$vertical}";
            }
        }
    }

    // Acumula e reporta de uma vez: falhar no primeiro tipo esconderia os outros erros do catálogo.
    expect($classesInvalidas)->toBe([])
        ->and($semVertical)->toBe([])
        ->and($verticaisInvalidas)->toBe([]);
});

it('cobre os alertas de processo, que antes não tinham aba', function () {
    // A família `processo_*` não constava de `tabTipos` e só aparecia em "Todos" — justamente o
    // produto de advocacia.
    foreach (['processo_movimentado', 'processo_dados_alterados', 'processo_novo_contra_parte'] as $tipo) {
        expect(CatalogoAlertas::classeDe($tipo))->toBe('processos')
            ->and(CatalogoAlertas::verticaisDe($tipo))->toBe(['advogado']);
    }
});

// ─────────────────────────────────────────────────────────── filtro por vertical

it('recorta a lista pela vertical pedida', function () {
    $user = User::factory()->create();
    alertaDoTipo($user, 'notas_duplicadas');     // contador
    alertaDoTipo($user, 'processo_movimentado'); // advogado
    alertaDoTipo($user, 'certidao_vencendo');    // contador + imobiliária

    $servico = app(AlertaCentralService::class);

    $tipos = fn (?string $v) => collect($servico->obterAlertas($user->id, ['vertical' => $v])->items())
        ->pluck('tipo')->sort()->values()->all();

    expect($tipos('advogado'))->toBe(['processo_movimentado'])
        ->and($tipos('imobiliaria'))->toBe(['certidao_vencendo'])
        ->and($tipos('contador'))->toBe(['certidao_vencendo', 'notas_duplicadas'])
        // Sem vertical = tudo. A Central abre assim: nada pode se perder por padrão.
        ->and($tipos(null))->toHaveCount(3);
});

it('ignora vertical inválida em vez de esvaziar a tela', function () {
    $user = User::factory()->create();
    alertaDoTipo($user, 'notas_duplicadas');

    $dados = app(AlertaCentralService::class)->obterAlertas($user->id, ['vertical' => 'chute']);

    expect($dados->total())->toBe(1);
});

it('filtra por tipo e não pela categoria gravada, que já diverge', function () {
    $user = User::factory()->create();

    // Exatamente o registro que existe em produção: classe `fornecedores` no catálogo, mas
    // `categoria = compliance` gravada pelo gerador antigo.
    $alerta = alertaDoTipo($user, 'fornecedor_irregular');
    $alerta->update(['categoria' => 'compliance']);

    $dados = app(AlertaCentralService::class)->obterAlertas($user->id, ['vertical' => 'contador']);

    expect($dados->total())->toBe(1);
});

// ─────────────────────────────────────────────────────────── agrupamento

it('agrupa pelo catálogo, sem o balde "Outros"', function () {
    $user = User::factory()->create();
    alertaDoTipo($user, 'notas_duplicadas');
    alertaDoTipo($user, 'processo_movimentado');
    alertaDoTipo($user, 'saldo_baixo');

    $grupos = app(AlertaCentralService::class)->alertasAtivosAgrupados($user->id);
    $chaves = collect($grupos)->pluck('key')->all();

    expect($chaves)->toContain('notas_fiscais')
        ->and($chaves)->toContain('processos')
        ->and($chaves)->toContain('conta')
        // "Outros" existia porque tipo sem classe caía nele. Com catálogo, não há tipo sem classe.
        ->and($chaves)->not->toContain('outros');
});

it('classifica o alerta pelo tipo mesmo quando a categoria gravada discorda', function () {
    $user = User::factory()->create();
    $alerta = alertaDoTipo($user, 'fornecedor_irregular');
    $alerta->update(['categoria' => 'compliance']);

    $grupos = app(AlertaCentralService::class)->alertasAtivosAgrupados($user->id);

    // O agrupamento seguia a `categoria` e mostrava um número diferente do da aba.
    expect(collect($grupos)->pluck('key')->all())->toBe(['fornecedores']);
});

// ─────────────────────────────────────────────────────────── tela

it('monta as abas e os chips de área a partir do catálogo', function () {
    $user = User::factory()->create();
    alertaDoTipo($user, 'processo_movimentado');

    $html = $this->actingAs($user)->get('/app/alertas')->assertOk()->getContent();

    // Aba que o literal antigo não tinha.
    expect($html)->toContain('data-alerta-tab="processos"')
        ->and($html)->toContain('id="alertas-taxonomia"')
        ->and($html)->toContain('data-alerta-vertical="todas"');

    foreach (User::VISOES as $vertical) {
        expect($html)->toContain('data-alerta-vertical="'.$vertical.'"');
    }

    // A taxonomia embutida tem de bater com o catálogo, não ser uma cópia editada à mão.
    preg_match('/id="alertas-taxonomia">(.*?)<\/script>/s', $html, $m);
    $taxonomia = json_decode(html_entity_decode($m[1]), true);

    expect($taxonomia['classes'])->toBe(CatalogoAlertas::mapaClasseTipos())
        ->and($taxonomia['verticais'])->toBe(CatalogoAlertas::mapaVerticalTipos());
});
