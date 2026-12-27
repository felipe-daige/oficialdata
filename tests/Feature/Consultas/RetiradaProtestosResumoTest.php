<?php

use App\Models\ConsultaKit;
use App\Models\ConsultaPergunta;
use App\Models\IntegracaoStatus;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Advocacia\CatalogoPerguntas;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\StatusIntegracoesService;
use App\Support\Api\FaixaPrecoApi;
use App\Support\Consultas\EixoFranquia;
use Database\Seeders\ConsultaKitSeeder;
use Database\Seeders\ConsultaPerguntaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('mantém a escolha de protestos explícita em pergunta nova ou gravada com o padrão antigo', function () {
    $this->seed(ConsultaPerguntaSeeder::class);
    $pergunta = ConsultaPergunta::where('chave', 'protestos')->firstOrFail();
    expect($pergunta->fontes)->toBe(['protestos'])
        ->and($pergunta->padrao)->toBe([]);

    $pergunta->update(['fontes' => ['protestos_resumo', 'protestos', 'cenprot_sp_protestos'], 'padrao' => ['protestos_resumo', 'cenprot_sp_protestos']]);
    $publicada = app(CatalogoPerguntas::class)->de('protestos');
    expect($publicada->fontes)->toBe(['protestos'])
        ->and($publicada->padrao)->toBe([]);
});

it('remove a consulta paulista do complemento SP e não a converte em uma compra nacional em kits antigos', function () {
    $this->seed(ConsultaKitSeeder::class);
    $kit = ConsultaKit::where('slug', 'complemento-sao-paulo')->firstOrFail();

    expect($kit->fontes)->toContain('pref_sp_cadin', 'pge_sp_divida_ativa', 'tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau')
        ->not->toContain('protestos', 'cenprot_sp_protestos')
        ->and($kit->descricao)->not->toContain('protesto')
        ->and($kit->getRawOriginal('fontes'))->not->toContain('cenprot_sp_protestos');

    $kit->update(['fontes' => ['cenprot_sp_protestos', 'pref_sp_cadin']]);
    expect($kit->fresh()->fontes)->toBe(['pref_sp_cadin'])
        ->and($kit->fresh()->toArray()['fontes'])->toBe(['pref_sp_cadin']);
});

it('mantém o status histórico sem contar como problema ou publicar em status e saúde', function (string $chave) {
    $antes = IntegracaoStatus::problemasCount();
    $antiga = IntegracaoStatus::updateOrCreate(['chave' => $chave], [
        'nome' => 'Resumo antigo', 'grupo' => IntegracaoStatus::GRUPO_CONSULTAS,
        'origem' => IntegracaoStatus::ORIGEM_MANUAL, 'status' => IntegracaoStatus::STATUS_MANUTENCAO,
    ]);

    expect(IntegracaoStatus::problemasCount())->toBe($antes)
        ->and(app(StatusIntegracoesService::class)->listar([$chave])->pluck('chave'))->not->toContain($chave)
        ->and($antiga->fresh()->status)->toBe(IntegracaoStatus::STATUS_MANUTENCAO);

    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $this->get('/app/admin/fontes?q=Resumo+antigo')->assertOk()->assertDontSee($chave);
    $this->followingRedirects()->get("/app/admin/fontes/{$chave}/edicao")->assertNotFound();
    $this->post("/app/admin/fontes/{$chave}", ['ativo' => true])->assertNotFound();
})->with(['protestos_resumo', 'cenprot_sp_protestos']);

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
})->with(['protestos_resumo', 'protestos-resumo', 'cenprot_sp_protestos', 'cenprot-sp-protestos', 'cenprot-sp/protestos']);

it('ignora chaves retiradas num grupo ainda em cache antes de calcular preço ou estado', function () {
    $antigas = ['cenprot_sp_protestos', 'protestos_resumo'];
    config(['advocacia.grupos' => ['antigo' => ['label' => 'Antigo', 'fontes' => $antigas]]]);
    $catalogo = app(CatalogoFontesAvulsas::class);
    $user = User::factory()->create(['is_admin' => true]);

    expect($catalogo->indiceHistorico($user, false))->toBe([])
        ->and($catalogo->gruposParaStatus($antigas))->toBe([])
        ->and($catalogo->gruposPorChave($user->id, $antigas))->toBe([]);
});

it('bloqueia o endereço retirado mesmo com a InfoSimples reativada', function () {
    Http::fake();
    config(['consultas.provedores_ativos.infosimples' => true, 'consultas.infosimples_ativo' => true]);
    $resposta = app(App\Services\Consultas\Providers\InfoSimplesProvider::class)
        ->consultar('cenprot-sp/protestos', []);

    expect($resposta->status)->toBe('fatal')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0);
    Http::assertNothingSent();
});

it('uma lista antiga de fontes conferidas não autoriza a fonte retirada no lote', function () {
    $alvo = ['tipo' => 'cliente', 'id' => 1, 'tipo_pessoa' => 'PF'];
    $matriz = app(AplicabilidadeMatriz::class)
        ->montar(['protestos_resumo', 'cenprot_sp_protestos'], [$alvo], conferidas: ['protestos_resumo', 'cenprot_sp_protestos']);

    expect($matriz->fontesDe($alvo))->toBe([])
        ->and($matriz->fontesSelecionadas())->toBe([]);
});
