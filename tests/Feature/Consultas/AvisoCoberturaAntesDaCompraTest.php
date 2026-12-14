<?php

use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Matriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\Consultas\Fontes\CndMunicipalFonte;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * 🔴 Lote 517: a cliente comprou `cnd_municipal` para um CNPJ de Maceió/AL. Nada quebrou e nada
 * foi cobrado — a fonte cai em INDISPONÍVEL dentro do job —, mas ela só descobriu isso na tela do
 * resultado, olhando uma célula vazia de um lote pelo qual esperou.
 *
 * A cobertura por município é MAPA, não estado: dá para responder de graça, antes do débito. Estes
 * testes travam as três pernas que fazem o aviso chegar à etapa 3:
 *   1. a fonte sabe responder (`FonteCoberturaAlvo`), e se cala quando não sabe;
 *   2. a matriz consulta essa resposta em TODOS os modos, preview inclusive;
 *   3. o preview relê UF/município do CADASTRO — ninguém digita o município da sede.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
});

it('a CND Municipal declara fora de cobertura o município que nenhum caminho atende', function () {
    $fonte = new CndMunicipalFonte;

    $maceio = ['documento' => '11222333000181', 'cnpj' => '11222333000181', 'municipio' => 'Maceió', 'uf' => 'AL'];

    expect($fonte->aplicavelPara($maceio))->toBeFalse()
        ->and($fonte->foraDeCobertura($maceio))->toContain('Maceió/AL');
});

it('município coberto — pelo provedor OU pelo caminho direto — não vira aviso', function () {
    $fonte = new CndMunicipalFonte;

    // Piumhi/MG não tem slug no provedor: quem atende é a integração própria na prefeitura. Se o
    // aviso olhasse só o provedor, a tela recusaria uma consulta que o motor entrega.
    expect($fonte->foraDeCobertura(
        ['documento' => '07464960000151', 'cnpj' => '07464960000151', 'municipio' => 'Piumhi', 'uf' => 'MG']
    ))->toBeNull();
});

it('sem município conhecido a fonte se CALA — "não sei" nunca vira aviso', function () {
    $fonte = new CndMunicipalFonte;

    // Alvo sintético do preview (só o tipo) e alvo com UF mas sem cidade: nos dois o cadastro
    // grátis ainda vai preencher a cidade dentro do lote. Avisar aqui tiraria da venda uma
    // consulta que teria rodado.
    expect($fonte->foraDeCobertura(['tipo_pessoa' => 'PJ']))->toBeNull()
        ->and($fonte->foraDeCobertura(['uf' => 'AL']))->toBeNull();
});

it('a matriz reprova a célula fora de cobertura em TODOS os modos, preview inclusive', function () {
    $matriz = app(AplicabilidadeMatriz::class);
    $alvo = [
        'tipo' => 'participante', 'id' => 1, 'tipo_pessoa' => 'PJ',
        'documento' => '11222333000181', 'cnpj' => '11222333000181',
        'municipio' => 'Maceió', 'uf' => 'AL',
    ];

    foreach ([Modo::PREVIEW, Modo::OFERTA] as $modo) {
        $resultado = $matriz->montar(['cnd_municipal'], [$alvo], $modo);
        $porFonte = collect($resultado->porFonte())->keyBy('chave');

        expect($porFonte['cnd_municipal']['aplicaveis'])->toBe(0)
            ->and($porFonte['cnd_municipal']['motivos'])->toHaveKey(Matriz::FORA_DE_COBERTURA)
            ->and($porFonte['cnd_municipal']['detalhes'][0])->toContain('Maceió/AL');
    }
});

it('o preview relê o município do CADASTRO e avisa antes do débito', function () {
    $user = User::factory()->create(['credits' => 50.0]);
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '11222333000181',
        'razao_social' => 'ACME AL', 'uf' => 'AL', 'municipio' => 'Maceió',
    ]);

    // A tela manda `municipio` VAZIO — ninguém digita a cidade da sede, ela vem da Receita. Antes
    // desta perna o preview julgava um alvo sem município e passava calado.
    // Seleção MISTA de propósito: é o caso real do lote 517 (a CND Municipal ia junto com outras),
    // e o que se protege aqui é que a compra segue viva enquanto o aviso aparece.
    $resposta = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['cnd_municipal', 'cndt'],
        'quantidade' => 1,
        'tipos_pessoa' => ['PJ'],
        'dados_pf' => [[
            'tipo' => 'participante', 'id' => $participante->id,
            'tipo_pessoa' => 'PJ', 'uf' => '', 'municipio' => '',
        ]],
    ])->assertOk();

    $resumo = collect($resposta->json('fontes_resumo'))->keyBy('chave');

    expect($resumo['cnd_municipal']['aplicaveis'])->toBe(0)
        ->and($resumo['cnd_municipal']['motivos'])->toHaveKey(Matriz::FORA_DE_COBERTURA)
        ->and($resumo['cnd_municipal']['detalhes'][0])->toContain('Maceió/AL')
        // Aviso, nunca gate: a célula não roda e não entra no total, mas a CNDT continua vendida.
        ->and($resumo['cndt']['aplicaveis'])->toBe(1)
        // Só a CNDT entra no total, pelo preço de tabela do Gratuito (não um valor fixo).
        ->and((float) $resposta->json('custo_total_reais'))
        ->toBe((float) app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->precoDe('cndt', [], $user->id));
});

it('seleção inteiramente fora de cobertura devolve 422 COM o motivo — não um erro mudo', function () {
    $user = User::factory()->create(['credits' => 50.0]);
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '11222333000181',
        'razao_social' => 'ACME AL', 'uf' => 'AL', 'municipio' => 'Maceió',
    ]);

    $resposta = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['cnd_municipal'],
        'quantidade' => 1,
        'tipos_pessoa' => ['PJ'],
        'dados_pf' => [[
            'tipo' => 'participante', 'id' => $participante->id,
            'tipo_pessoa' => 'PJ', 'uf' => '', 'municipio' => '',
        ]],
    ])->assertStatus(422);

    // O 422 é o caso em que o usuário MAIS precisa do motivo — e ele vem no corpo, não só num
    // "nada a consultar" genérico.
    expect($resposta->json('error'))->toContain('Maceió/AL')
        ->and(collect($resposta->json('fontes_resumo'))->keyBy('chave')['cnd_municipal']['motivos'])
        ->toHaveKey(Matriz::FORA_DE_COBERTURA);
});

it('cadastro do OUTRO usuário não vaza para o preview', function () {
    $dono = User::factory()->create();
    $alheio = User::factory()->create(['credits' => 50.0]);
    $participante = Participante::create([
        'cliente_id' => donoTeste($dono->id),
        'user_id' => $dono->id, 'documento' => '11222333000181',
        'razao_social' => 'ACME AL', 'uf' => 'AL', 'municipio' => 'Maceió',
    ]);

    // Este endpoint roda a cada clique de checkbox: sem o `user_id` na query ele seria uma sonda
    // barata do cadastro alheio ("este id é de que cidade?").
    $resposta = $this->actingAs($alheio)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['cnd_municipal'],
        'quantidade' => 1,
        'tipos_pessoa' => ['PJ'],
        'dados_pf' => [[
            'tipo' => 'participante', 'id' => $participante->id,
            'tipo_pessoa' => 'PJ', 'uf' => '', 'municipio' => '',
        ]],
    ])->assertOk();

    // Sem município resolvido, a fonte se cala — nenhuma informação do alvo alheio atravessa.
    $resumo = collect($resposta->json('fontes_resumo'))->keyBy('chave');
    expect($resumo['cnd_municipal']['motivos'])->not->toHaveKey(Matriz::FORA_DE_COBERTURA);
});
