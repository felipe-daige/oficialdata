<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Cria usuário: sem transação, as linhas ficavam no banco para os testes seguintes da suíte.
uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('consultas.fontes_pausadas', []);
});

function estadoDaFonte(string $chave): array
{
    return collect(app(CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn (array $grupo) => $grupo['fontes'])
        ->firstWhere('chave', $chave) ?? [];
}

test('fonte vendavel fica disponivel', function () {
    expect(estadoDaFonte('cadastro')['estado'])->toBe('disponivel')
        ->and(estadoDaFonte('cadastro')['estado_label'])->toBe('Disponível');
});

test('pausa na origem produz INDISPONIVEL, nao manutencao', function () {
    // A distinção existe para o operador conseguir gerenciar: pausada pelo provedor volta sozinha
    // e não depende de trabalho nosso — dizer "em manutenção" mentiria sobre quem destrava.
    expect(estadoDaFonte('cndt')['estado'])->toBe('disponivel');

    config()->set('consultas.fontes_pausadas', ['cndt']);

    $fonte = estadoDaFonte('cndt');
    expect($fonte['estado'])->toBe('indisponivel')
        ->and($fonte['estado_label'])->toBe('Indisponível')
        ->and($fonte['selecionavel'])->toBeFalse()
        ->and($fonte['pausada'])->toBeTrue();
});

test('gate interno pendente produz MANUTENCAO', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    $fonte = estadoDaFonte('tse_processos');
    expect($fonte['estado'])->toBe('manutencao')
        ->and($fonte['estado_label'])->toBe('Em manutenção')
        ->and($fonte['pausada'])->toBeFalse();
});

test('estado e sempre um dos tres valores conhecidos', function () {
    $estados = collect(app(CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn (array $grupo) => $grupo['fontes'])
        ->pluck('estado')
        ->unique();

    expect($estados->diff(array_keys(CatalogoFontesAvulsas::ESTADO_LABEL))->all())->toBe([]);
});

test('pausar fonte a tira da selecao vendavel', function () {
    config()->set('consultas.fontes_pausadas', ['cnd_federal']);
    $catalogo = app(CatalogoFontesAvulsas::class);

    // `estado` é rótulo de VITRINE e não substitui a trava: quem barra é `chavesDisponiveis`
    // (a validação do controller recusa 422 fora dela) e `FonteRegistry::fontesDe`, que não
    // devolve fonte pausada nem para lote criado ANTES da pausa.
    $fontesExecutaveis = app(\App\Services\Consultas\FonteRegistry::class)
        ->fontesDe(['cnd_federal'], 'PJ');

    expect($catalogo->chavesDisponiveis())->not->toContain('cnd_federal')
        ->and($fontesExecutaveis)->toBe([]);
});

test('fonte sem integracao escrita produz EM BREVE', function () {
    $registry = app(\App\Services\Consultas\FonteRegistry::class);
    $semClasse = collect(app(CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn (array $grupo) => $grupo['fontes'])
        ->first(fn (array $f) => $registry->get((string) $f['chave']) === null);

    if ($semClasse === null) {
        $this->markTestSkipped('Catálogo sem fonte de roadmap no momento.');
    }

    expect($semClasse['estado'])->toBe('em_breve')
        ->and($semClasse['estado_label'])->toBe('Em breve')
        ->and($semClasse['selecionavel'])->toBeFalse();
});

test('modo roadmap poe as EM BREVE no topo da grade', function () {
    $total = app(CatalogoFontesAvulsas::class)->totalSemIntegracao();
    if ($total === 0) {
        $this->markTestSkipped('Catálogo sem fonte de roadmap no momento.');
    }

    $html = $this->actingAs(\App\Models\User::factory()->create())
        ->get('/app/consultas?roadmap=1')->assertOk()->getContent();

    preg_match_all('/data-estado="([a-z_]+)"/', $html, $m);

    expect(array_slice($m[1], 0, $total))->each->toBe('em_breve')
        ->and(array_slice($m[1], $total))->not->toContain('em_breve')
        ->and($html)->toContain('Em breve');
});
