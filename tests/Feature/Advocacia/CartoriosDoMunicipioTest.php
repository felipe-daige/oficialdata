<?php

use App\Models\User;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O endpoint que enche a lista de cartórios do campo "Cartório (nº do RI)".
 *
 * Era o ÚLTIMO dos quatro campos do imóvel sem lista: UF é select, município ganhou painel depois
 * do lote 302 ("Taquatiringa"), e o cartório seguia sendo um inteiro de 1 a 999 digitado no
 * escuro. A diferença é que errar o cartório NÃO devolve erro — devolve a matrícula de OUTRO
 * cartório, entregue e cobrada com emolumento que não estorna.
 *
 * Sai do dropdown público do ONR, sem login e sem custo. Nunca da `cnj/serventias-extrajud-lista`,
 * que cobra R$ 0,20 e devolve `cns` + texto em vez do ordinal que o pedido recebe — veredito em
 * `docs/provedores/infosimples/README.md` §4.9.
 */
beforeEach(function () {
    Http::preventStrayRequests();
    Cache::flush();

    $this->user = User::factory()->create();
});

function fakeDropdownDoMunicipio(): void
{
    $fixture = fn (string $nome) => file_get_contents(base_path("tests/Fixtures/ridigital/{$nome}.html"));

    Http::fake(['ridigital.org.br/*' => Http::sequence()
        ->push($fixture('taxas'), 200)
        ->push($fixture('taxas3'), 200)
        ->push($fixture('taxas_sp'), 200)
        ->push($fixture('taxas_taq'), 200),
    ]);
}

it('devolve os cartórios do município com ordinal e rótulo', function () {
    fakeDropdownDoMunicipio();

    $this->actingAs($this->user)
        ->getJson('/app/consulta/nova/fontes/cartorios-cartorio?uf=SP&municipio=Taquaritinga')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('cartorios.0.numero', 1)
        ->assertJsonPath('cartorios.0.rotulo', '01º RI - TAQUARITINGA - SP');
});

/**
 * Lista vazia é resposta LEGÍTIMA — município fora da cobertura, portal mudo, cascata que parou no
 * meio. A tela devolve o campo ao texto livre nesse caso; responder erro travaria a venda por
 * falta de autocomplete, que é pior que a adivinhação que ele substitui.
 */
it('responde 200 com lista vazia quando a origem não abre o dropdown', function () {
    Http::fake(['ridigital.org.br/*' => Http::response('', 500)]);

    $this->actingAs($this->user)
        ->getJson('/app/consulta/nova/fontes/cartorios-cartorio?uf=SP&municipio=Taquaritinga')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('cartorios', []);
});

it('exige autenticação — a lista é de tela autenticada, não de landing', function () {
    $this->getJson('/app/consulta/nova/fontes/cartorios-cartorio?uf=SP&municipio=Taquaritinga')
        ->assertUnauthorized();
});

it('recusa UF inválida antes de tocar na origem', function () {
    Http::fake(['ridigital.org.br/*' => Http::response('', 200)]);

    $this->actingAs($this->user)
        ->getJson('/app/consulta/nova/fontes/cartorios-cartorio?uf=XX&municipio=Taquaritinga')
        ->assertStatus(422);

    Http::assertNothingSent();
});

it('exige o município — sem ele não há dropdown para abrir', function () {
    Http::fake(['ridigital.org.br/*' => Http::response('', 200)]);

    $this->actingAs($this->user)
        ->getJson('/app/consulta/nova/fontes/cartorios-cartorio?uf=SP')
        ->assertStatus(422);

    Http::assertNothingSent();
});

/**
 * Município é texto livre, então o charset é o guard: nome com dígito ou pontuação não existe no
 * dropdown e só serviria para martelar a origem de que dependemos para cobrar.
 */
it('recusa município com caractere que o dropdown não tem', function () {
    Http::fake(['ridigital.org.br/*' => Http::response('', 200)]);

    $this->actingAs($this->user)
        ->getJson('/app/consulta/nova/fontes/cartorios-cartorio?uf=SP&municipio=Taquaritinga1')
        ->assertStatus(422);

    Http::assertNothingSent();
});

/**
 * A query string não escolhe fonte: `fonte` é allowlist, como nos dois endpoints vizinhos. Sem
 * isso, um valor qualquer decidiria qual cobertura é consultada.
 */
it('recusa fonte fora da allowlist', function () {
    Http::fake(['ridigital.org.br/*' => Http::response('', 200)]);

    $this->actingAs($this->user)
        ->getJson('/app/consulta/nova/fontes/cartorios-cartorio?uf=SP&municipio=Taquaritinga&fonte=cadastro_pf')
        ->assertStatus(422);

    Http::assertNothingSent();
});

/**
 * A cobertura da certidão de inteiro teor NÃO é a da visualização (257 municípios de diferença,
 * medidos em 2026-08-14). Servir uma lista pela outra esconderia cartório que atende — o mesmo
 * defeito que o endpoint de municípios já corrigiu.
 */
it('consulta a cobertura do serviço pedido, não sempre a da visualização', function () {
    Cache::put(
        CotacaoRiDigital::chaveCacheCartorios('SP', 'Taquaritinga', CotacaoRiDigital::SERVICO_CERTIDAO),
        [['numero' => 9, 'rotulo' => '09º RI - SÓ NA CERTIDÃO - SP']],
        now()->addHour(),
    );

    $this->actingAs($this->user)
        ->getJson('/app/consulta/nova/fontes/cartorios-cartorio?uf=SP&municipio=Taquaritinga&fonte=registradores_certidao')
        ->assertOk()
        ->assertJsonPath('cartorios.0.numero', 9);

    Http::assertNothingSent();
});
