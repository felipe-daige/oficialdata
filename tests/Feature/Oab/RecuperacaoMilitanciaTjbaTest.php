<?php

use App\Models\OabMonitorada;
use App\Models\User;
use App\Services\Djen\ImportarMilitanciaTjba;
use App\Services\Djen\TjbaMilitanciaCarteira;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->oab = OabMonitorada::create([
        'user_id' => User::factory()->create()->id, 'numero' => '12345', 'uf' => 'BA', 'estados' => ['BA'],
    ]);
});

it('refaz só a Militância após perder um bloco e rejeita a geração antiga antes do PJe', function () {
    $leitor = $this->mock(TjbaMilitanciaCarteira::class);
    $processo = ['processo' => '80000010020268050001', 'atuacoes' => []];
    $leitor->shouldReceive('consultar')->twice()->andReturn(
        ['relacao_integral' => true, 'nome' => 'NOME ANTIGO', 'blocos' => 3],
        ['relacao_integral' => true, 'nome_pje' => 'NOME ATUAL', 'processos' => [$processo]],
    );
    $leitor->shouldReceive('lerBloco')->twice()->andReturn([$processo]);
    $leitor->shouldReceive('lerBloco')->once()->andThrow(new UnexpectedValueException('Bloco expirado.'));
    $leitor->shouldReceive('limpar')->once();
    $servico = app(ImportarMilitanciaTjba::class);
    $primeira = $servico->executar($this->oab, null, microtime(true));
    $nova = $servico->executar($this->oab, $primeira['geracao'], microtime(true));

    expect($nova['continuar'])->toBeTrue()
        ->and($nova['geracao'])->not->toBe($primeira['geracao'])
        ->and($servico->executar($this->oab, $primeira['geracao'], microtime(true)))->toBeNull();
    foreach ([$primeira['geracao'], $nova['geracao']] as $id) {
        expect($servico->consultarGrau($this->oab, $id, 1, fn () => throw new LogicException('PJe prematuro')))->toBe([0, true]);
    }
    $fim = $servico->executar($this->oab, $nova['geracao'], microtime(true));
    expect($fim)->toMatchArray(['novos' => 0, 'continuar' => false, 'nome' => 'NOME ATUAL'])
        ->and($this->oab->processos()->count())->toBe(1)
        ->and($servico->consultarGrau($this->oab, $nova['geracao'], 1, fn () => [1, false]))->toBe([1, false])
        ->and($servico->consultarGrau($this->oab, $nova['geracao'], 1, fn () => throw new LogicException('Recompra')))->toBe([0, false]);
});

it('limita a uma nova coleta gratuita quando a página da geração expira novamente', function () {
    $leitor = $this->mock(TjbaMilitanciaCarteira::class);
    $leitor->shouldReceive('consultar')->twice()->andThrow(new UnexpectedValueException('Página expirada.'));
    $leitor->shouldReceive('limpar')->twice();
    $servico = app(ImportarMilitanciaTjba::class);
    $nova = $servico->executar($this->oab, null, microtime(true));
    expect($nova['continuar'])->toBeTrue()
        ->and(fn () => $servico->executar($this->oab, $nova['geracao'], microtime(true)))->toThrow(UnexpectedValueException::class)
        ->and(Cache::has('oab:'.$this->oab->id.':tjba:importacao'))->toBeFalse()
        ->and($servico->executar($this->oab, $nova['geracao'], microtime(true)))->toBeNull()
        ->and($this->oab->fresh()->carteira_buscada_em)->toBeNull();
});

it('descarta páginas de contagens divergentes e valida a coleção nova desde a primeira página', function () {
    $antigo = ['numProcesso' => '80000010020268050001', 'numOAB' => '12345', 'ufOAB' => 'BA', 'nome' => 'NOME ANTIGO'];
    $novo = array_replace($antigo, ['numProcesso' => '80000020020268050001', 'nome' => 'NOME NOVO']);
    Http::fakeSequence()
        ->push(['paginaAtual' => 0, 'totalItens' => 1001, 'totalPaginas' => 2, 'itens' => array_fill(0, 1000, $antigo)])
        ->push(['paginaAtual' => 1, 'totalItens' => 1002, 'totalPaginas' => 2, 'itens' => [$antigo, $novo]])
        ->push(['paginaAtual' => 0, 'totalItens' => 1, 'totalPaginas' => 1, 'itens' => [$novo]]);

    $servico = app(ImportarMilitanciaTjba::class);
    $nova = $servico->executar($this->oab, null, microtime(true));
    expect($nova['continuar'])->toBeTrue()->and($this->oab->processos()->count())->toBe(0);
    $fim = $servico->executar($this->oab, $nova['geracao'], microtime(true));

    expect($fim)->toMatchArray(['nome' => 'NOME NOVO', 'continuar' => false, 'novos' => 1])
        ->and($this->oab->processos()->pluck('numero_cnj')->all())->toBe([$novo['numProcesso']]);
    Http::assertSentCount(3);
});

it('reentrega a mesma continuação se a fila falhar depois de trocar uma geração expirada', function () {
    config(['monitoramento_oab.tjba_militancia' => true]);
    $leitor = $this->mock(TjbaMilitanciaCarteira::class);
    $leitor->shouldReceive('consultar')->once()->andReturn([
        'relacao_integral' => false, 'paginas' => 151, 'paginas_lidas' => 20,
    ]);
    $leitor->shouldReceive('consultar')->once()->andThrow(new UnexpectedValueException('Página expirada.'));
    $leitor->shouldReceive('limpar')->once();
    $carteira = app(App\Services\Djen\CarteiraTribunalOab::class);
    $antiga = $carteira->buscar($this->oab, [], 'primeira')['fontes_pendentes'];
    $nova = $carteira->buscar($this->oab, $antiga, 'segunda');
    expect($nova['fontes_pendentes'])->not->toBe($antiga)
        ->and($carteira->buscar($this->oab, $antiga, 'segunda'))->toBe($nova);
    Http::assertNothingSent();
});
