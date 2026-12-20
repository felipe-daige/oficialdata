<?php

use App\Models\ConsultaPergunta;
use App\Models\IntegracaoStatus;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Advocacia\CatalogoPerguntas;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\StatusIntegracoesService;
use App\Support\Api\FaixaPrecoApi;
use App\Support\Consultas\EixoFranquia;
use Database\Seeders\ConsultaPerguntaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('mantém a escolha de protestos explícita em pergunta nova ou gravada com o padrão antigo', function () {
    $this->seed(ConsultaPerguntaSeeder::class);
    $pergunta = ConsultaPergunta::where('chave', 'protestos')->firstOrFail();
    expect($pergunta->fontes)->toBe(['protestos', 'cenprot_sp_protestos'])
        ->and($pergunta->padrao)->toBe([]);

    $pergunta->update(['fontes' => ['protestos_resumo', 'protestos', 'cenprot_sp_protestos'], 'padrao' => ['protestos_resumo']]);
    $publicada = app(CatalogoPerguntas::class)->de('protestos');
    expect($publicada->fontes)->toBe(['protestos', 'cenprot_sp_protestos'])
        ->and($publicada->padrao)->toBe([]);
});

it('mantém o status histórico sem contar como problema ou publicar em status e saúde', function () {
    $antes = IntegracaoStatus::problemasCount();
    $antiga = IntegracaoStatus::updateOrCreate(['chave' => 'protestos_resumo'], [
        'nome' => 'Resumo antigo', 'grupo' => IntegracaoStatus::GRUPO_CONSULTAS,
        'origem' => IntegracaoStatus::ORIGEM_MANUAL, 'status' => IntegracaoStatus::STATUS_MANUTENCAO,
    ]);

    expect(IntegracaoStatus::problemasCount())->toBe($antes)
        ->and(app(StatusIntegracoesService::class)->listar(['protestos_resumo'])->pluck('chave'))->not->toContain('protestos_resumo')
        ->and($antiga->fresh()->status)->toBe(IntegracaoStatus::STATUS_MANUTENCAO);

    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $this->get('/app/admin/fontes?q=Resumo+antigo')->assertOk()->assertDontSee('protestos_resumo');
    $this->get('/app/admin/fontes/protestos_resumo/edicao')->assertNotFound();
    $this->post('/app/admin/fontes/protestos_resumo', ['ativo' => true])->assertNotFound();
});

it('impede que um pedido explícito ou salvo cobre preço genérico, gere cota ou chame a origem', function (string $chave) {
    Http::fake();
    $catalogo = app(CatalogoFontesAvulsas::class);
    $user = User::factory()->create();
    expect(fn () => $catalogo->precificar([$chave], $user->id))->toThrow(ValidationException::class)
        ->and(fn () => $catalogo->precoDe($chave))->toThrow(ValidationException::class)
        ->and(fn () => FaixaPrecoApi::precoDe($chave))->toThrow(ValidationException::class)
        ->and(FaixaPrecoApi::contaNoVolume($chave))->toBeFalse()
        ->and(EixoFranquia::de($chave))->toBeNull()
        ->and($catalogo->fontesExecutaveisPara([$chave], 'PJ'))->toBe([])
        ->and($catalogo->fontesExecutaveisPara([$chave, 'cnd_federal'], 'PF'))->toBe(['cnd_federal']);
    Http::assertNothingSent();
})->with(['protestos_resumo', 'protestos-resumo']);

it('uma lista antiga de fontes conferidas não autoriza a fonte retirada no lote', function () {
    $alvo = ['tipo' => 'cliente', 'id' => 1, 'tipo_pessoa' => 'PF'];
    $matriz = app(AplicabilidadeMatriz::class)
        ->montar(['protestos_resumo'], [$alvo], conferidas: ['protestos_resumo']);

    expect($matriz->fontesDe($alvo))->toBe([])
        ->and($matriz->fontesSelecionadas())->toBe([]);
});
