<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

// 🔴 AS DUAS LISTAGENS SAÍRAM DO COCKPIT (2026-09-06) — e continuam gêmeas.
//
// As duas nasciam de `x-cadastro-lista-layout`, que empilhava quatro caixas brancas (identidade,
// filtros, ações em lote, lista) com a mesma borda e a mesma margem. Agora as duas seguem o
// desenho do acervo de bens (`autenticado/bens/index.blade.php`): cabeçalho nu sobre o cinza da
// página e UMA caixa branca, com título, contagem e filtros na faixa dela.
//
// O `foreach` sobre as duas URLs é o que impede as telas de divergirem de novo.
it('mantém o mesmo shell de lista (caixa única) nas listagens de clientes e participantes', function () {
    $user = User::factory()->trialAtivo()->create();

    $casos = [
        ['/app/clientes', 'clientes-container', 'clientes-lista-titulo'],
        ['/app/participantes', 'monitoramento-participantes-importados-container', 'participantes-lista-titulo'],
    ];

    foreach ($casos as [$url, $containerId, $tituloId]) {
        $html = actingAs($user)->get($url)->assertOk()->getContent();

        expect($html)
            // Raiz que o `<script>` da própria tela procura por id — renomear quebra a seleção
            // em lote, que é o que guarda os marcados entre páginas.
            ->toContain('id="'.$containerId.'"')
            // Uma caixa só: título e contagem moram na faixa dela, não num card de identidade.
            ->toContain('aria-labelledby="'.$tituloId.'"')
            ->toContain('id="'.$tituloId.'"')
            // O cockpit saiu inteiro — nem o layout, nem o `<nav>` de ações, nem o wrapper.
            ->not->toContain('data-cockpit-layout')
            ->not->toContain('data-cockpit-identidade')
            ->not->toContain('data-cadastro-lista-layout')
            ->not->toContain('data-cockpit-acoes')
            ->not->toContain('data-perfil-manchete')
            ->toContain('data-mobile-filters')
            ->toContain('data-cadastro-tabela');
        // A asserção antiga da classe do painel de modal saiu daqui: já estava vermelha em HEAD
        // (`git grep` não acha mais essa string em `resources/views/` — o `x-modal-painel` foi
        // redesenhado), e não é o assunto deste teste.
    }
});

it('aplica o cockpit vertical aos formulários e perfis de clientes e participantes', function () {
    $user = User::factory()->trialAtivo()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '12345678000195',
        'razao_social' => 'Cliente Estrutural Ltda',
        'ativo' => true,
    ]);
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '11444777000161',
        'razao_social' => 'Participante Estrutural Ltda',
        'origem_tipo' => 'MANUAL',
    ]);

    $formularios = [
        '/app/cliente/novo',
        '/app/cliente/'.$cliente->id.'/editar',
        '/app/participante/novo',
        '/app/participante/'.$participante->id.'/editar',
    ];

    foreach ($formularios as $url) {
        $html = actingAs($user)->get($url)->assertOk()->getContent();

        expect($html)
            ->toContain('data-cockpit-layout="stack"')
            ->toContain('data-cockpit-identidade')
            ->toContain('data-cockpit-form-flow');
    }

    foreach (['/app/cliente/'.$cliente->id, '/app/participante/'.$participante->id] as $url) {
        $html = actingAs($user)->get($url)->assertOk()->getContent();

        // Os perfis saíram do cockpit para o perfil executivo (`x-perfil.layout`, 18/10/2026); o
        // cockpit ficou só nos formulários.
        expect($html)
            ->toContain('data-perfil-executivo')
            ->toContain('data-perfil-tipo')
            ->toContain('data-perfil-manchete')
            ->not->toContain('data-cockpit-layout')
            ->not->toContain('perfil-grid');
    }
});

it('mantém a mesma grade-base e a mesma ordem das colunas nas duas listagens', function () {
    $user = User::factory()->trialAtivo()->create();

    $casos = [
        ['/app/clientes', 'clientes-list-view', ['Cliente', 'Movimentação', 'Regime', 'Consultas', 'Participantes', 'Ações']],
        ['/app/participantes', 'participantes-list-view', ['Participante', 'Movimentação', 'Regime', 'Consultas', 'Origem', 'Ações']],
    ];

    foreach ($casos as [$url, $listViewId, $esperados]) {
        $html = actingAs($user)->get($url)->assertOk()->getContent();
        $inicio = strpos($html, 'id="'.$listViewId.'"');
        $fim = strpos($html, '</table>', $inicio);
        $tabela = substr($html, $inicio, $fim - $inicio);

        preg_match_all('/<th\b[^>]*>(.*?)<\/th>/s', $tabela, $matches);
        $cabecalhos = array_values(array_filter(array_map(
            fn (string $th) => trim(preg_replace('/\s+/', ' ', strip_tags($th))),
            $matches[1]
        )));

        expect($cabecalhos)->toBe($esperados);
    }
});

it('usa as mesmas colunas essenciais para advogado e imobiliaria nas duas listas', function (string $visao) {
    $user = User::factory()->trialAtivo()->create(['persona' => $visao]);
    foreach (['clientes' => 'Cliente', 'participantes' => 'Participante'] as $rota => $identidade) {
        $html = actingAs($user)->get('/app/'.$rota, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();
        preg_match('/<table[^>]*data-cadastro-tabela.*?<thead>(.*?)<\/thead>/s', $html, $tabela);
        preg_match_all('/<th\b[^>]*>(.*?)<\/th>/s', $tabela[1], $cabecalhos);
        $titulos = array_values(array_filter(array_map(fn ($th) => trim(strip_tags($th)), $cabecalhos[1])));
        expect($titulos)->toBe([$identidade, 'Contato', 'Localização', 'Consultas', 'Ações']);
    }
})->with(['advogado', 'imobiliaria']);
