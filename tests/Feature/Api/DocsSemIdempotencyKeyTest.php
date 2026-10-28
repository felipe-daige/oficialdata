<?php

use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\TokenApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Decisão do Felipe (18/10 e 27/10/2026): a chamada da API é `Authorization: Bearer` + corpo, e
 * ponto. O servidor ainda ACEITA `Idempotency-Key` de quem já manda (`ExigeIdempotencia`), mas
 * nada que o cliente lê pode pedir, oferecer ou citar o cabeçalho — nem como "opcional".
 */
const TERMOS_IDEMPOTENCIA_PROIBIDOS = ['Idempotency', 'identificador opcional', 'cabeçalho opcional'];

function semTermoDeIdempotencia(string $texto, string $onde): void
{
    foreach (TERMOS_IDEMPOTENCIA_PROIBIDOS as $termo) {
        expect(mb_stripos($texto, $termo))->toBeFalse("{$onde} cita \"{$termo}\"");
    }
}

it('nenhuma spec publica o cabeçalho nos parâmetros nem nas notas', function () {
    foreach (app(CatalogoApisProprias::class)->todas() as $slug => $spec) {
        semTermoDeIdempotencia(json_encode([$spec->parametros(), $spec->notas()], JSON_UNESCAPED_UNICODE), $slug);
    }
});

it('o OpenAPI, o guia e as páginas de cada API não citam o cabeçalho', function () {
    semTermoDeIdempotencia($this->get('https://api.oficialdata.com.br/openapi.json')->assertOk()->getContent(), 'openapi.json');
    semTermoDeIdempotencia($this->get('https://api.oficialdata.com.br/docs')->assertOk()->getContent(), 'índice da doc');
    semTermoDeIdempotencia($this->get('https://api.oficialdata.com.br/guia')->assertOk()->getContent(), 'guia');

    $paginas = 0;
    foreach (array_keys(app(CatalogoApisProprias::class)->publicas()) as $slug) {
        $r = $this->get("https://api.oficialdata.com.br/docs/{$slug}");
        if ($r->status() !== 200) {
            continue;
        }
        $paginas++;
        semTermoDeIdempotencia($r->getContent(), "docs/{$slug}");
    }

    expect($paginas)->toBeGreaterThan(0, 'nenhuma página de API abriu — o teste virou tautologia');
});

it('o orçamento não devolve bloco de idempotência', function () {
    config()->set('rpa.ativo', true);
    config()->set('rpa.token', 'token-de-teste');

    $owner = User::factory()->create(['empresa' => 'Conta Sem Chave']);
    assinarPlanoTeste($owner, 'profissional');
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $texto = app(TokenApiService::class)->emitir($conta->refresh(), $owner, 'ERP', ['consultas:pesquisa-previa-bens'])['texto'];

    $r = $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS'])
        ->assertOk();

    expect($r->json('data.0'))->not->toHaveKey('idempotencia');
    semTermoDeIdempotencia($r->getContent(), 'orçamento');
});
