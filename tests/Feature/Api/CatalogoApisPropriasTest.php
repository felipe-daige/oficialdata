<?php

use App\Models\Cliente;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\Contracts\EspecificacaoApi;
use App\Services\Api\EspecificacaoPesquisaPreviaBens;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\FonteRegistry;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * O catálogo de APIs próprias — as specs publicadas em /app/apis.
 *
 * 🔴 Treze delas são CARD, não endpoint. O catálogo é o roteador de `/v1/consultas/{slug}`, então
 * antes de `integravel()` existir, publicar um card ligava a cobrança junto. Estes testes guardam
 * exatamente essa separação — é a que impede uma linha de catálogo virar uma porta de dinheiro.
 */
it('publica specs coerentes: slug estável, fonte real e estado válido', function () {
    $specs = app(CatalogoApisProprias::class)->todas();
    $registry = app(FonteRegistry::class);
    $estados = [EspecificacaoApi::EM_CONSTRUCAO, EspecificacaoApi::BETA, EspecificacaoApi::DISPONIVEL];

    expect($specs)->not->toBeEmpty();

    foreach ($specs as $slug => $spec) {
        // Slug é URL da doc e sufixo do escopo do token: kebab-case, e estável para sempre.
        expect($slug)->toMatch('/^[a-z0-9]+(-[a-z0-9]+)*$/');
        expect($spec->slug())->toBe($slug);
        expect($spec->caminho())->toBe('/v1/consultas/'.$slug);
        expect($estados)->toContain($spec->estado());

        // Fonte inventada aqui viraria card vendendo consulta que o motor não sabe rodar.
        expect($registry->get((string) $spec->chaveFonte()))->not->toBeNull();

        // Texto obrigatório: card sem resumo e doc sem campo de resposta é card que promete no
        // vazio — a Fase 7 do playbook de novo, agora na página de integração.
        expect($spec->nome())->not->toBe('');
        expect($spec->resumo())->not->toBe('');
        expect($spec->descricao())->not->toBeEmpty();
        expect($spec->parametros())->not->toBeEmpty();
        expect($spec->camposResposta())->not->toBeEmpty();
        expect($spec->precos())->not->toBeEmpty();
    }
});

/*
 * A lista é LITERAL de propósito: `integravel()` liga a cobrança (o catálogo é o roteador de
 * `/v1/consultas/{slug}`), então abrir uma porta nova tem de ser uma edição consciente aqui, não
 * um efeito colateral de publicar um card. Quem acrescentar uma API e vier corrigir este teste
 * está fazendo exatamente o gesto que ele existe para tornar visível.
 *
 * As três do registro de imóveis abriram em 2026-08-31; o CAR imóvel, em 2026-10-20, quando saiu da
 * revenda; as demais seguem card.
 */
it('pesquisa prévia, visualização, inteiro teor, CAR e TJGO estão abertas; CNDT, só admin', function () {
    $integraveis = array_keys(array_filter(
        app(CatalogoApisProprias::class)->todas(),
        fn (EspecificacaoApi $s) => $s->integravel(),
    ));

    expect($integraveis)->toBe([
        'pesquisa-previa-bens',
        'visualizacao-matricula',
        'certidao-inteiro-teor',
        'car-imovel',
        'car-demonstrativo',
        'processos-tjgo',
    ]);
    // Teste interno (2026-10-16): rota existe, cliente toma 404 (`CatalogoApisProprias::abertaPara`).
    expect(app(CatalogoApisProprias::class)->porSlug('certidao-inteiro-teor')->somenteAdmin())->toBeFalse()
        ->and(app(CatalogoApisProprias::class)->porSlug('cndt')->somenteAdmin())->toBeTrue();
    expect(app(EspecificacaoPesquisaPreviaBens::class)->integravel())->toBeTrue();
});

it('toda spec de fonte sensível exige finalidade nos parâmetros documentados', function () {
    $sensiveis = app(CatalogoFontesAvulsas::class)->chavesSensiveis();
    $vistas = 0;

    foreach (app(CatalogoApisProprias::class)->todas() as $slug => $spec) {
        if (! in_array((string) $spec->chaveFonte(), $sensiveis, true)) {
            continue;
        }

        $vistas++;
        $finalidade = collect($spec->parametros())->firstWhere('nome', 'finalidade');

        // A doc é o contrato: se ela não disser que `finalidade` é obrigatória, o cliente descobre
        // no 422 — e o guard do controller vira armadilha em vez de regra declarada.
        expect($finalidade)->not->toBeNull("`{$slug}` é sensível e não documenta `finalidade`");
        expect($finalidade['obrigatorio'])->toBeTrue();
    }

    expect($vistas)->toBeGreaterThan(0);
});

/**
 * O irmão do teste acima, para o gate que NÃO é de fonte sensível: cadastrar pessoa física exige
 * `finalidade` declarada (passo 2b do padrão), e quem recusa é o `ExecutarConsultaController`,
 * valendo para QUALQUER fonte.
 *
 * 🔴 Escrito depois do 422 de cliente real de 2026-10-29 (conta 101, `pesquisa-previa-bens`): o
 * payload estava certo em tudo o que a tabela de parâmetros publicava, e o campo que faltava
 * existia só dentro de `notas()`. Nota não é contrato — o OpenAPI é gerado de `parametros()`.
 */
it('toda API aberta a cliente documenta `finalidade`, que o cadastro de PF nova exige', function () {
    $catalogo = app(CatalogoApisProprias::class);
    $vistas = 0;

    foreach ($catalogo->todas() as $slug => $spec) {
        if (! $catalogo->roteavel($spec)) {
            continue;
        }

        $nomes = collect($spec->parametros())->pluck('nome');

        // Toda consulta da API endereça o alvo por documento, e documento pode ser CPF.
        expect($nomes)->toContain('cpf_cnpj');

        $vistas++;

        // `toContain` é variádico no Pest — a segunda string viraria um segundo valor esperado, e o
        // teste falharia pela mensagem em vez do campo. Daí a asserção sobre o booleano.
        expect($nomes->contains('finalidade'))->toBeTrue(
            "`{$slug}` recusa com 422 o CPF novo sem `finalidade` e não publica o parâmetro",
        );
    }

    expect($vistas)->toBeGreaterThan(0);
});

it('token novo (todas as APIs) não abre card sem endpoint: a rota não existe', function () {
    [$conta, $owner] = contaComSaldo();

    // Desde 2026-10-16 o token não escolhe API (`consultas:todas`), então a defesa de card sem
    // endpoint é só a ROTA — e ela não é gerada para o card.
    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'ERP')['texto'];

    $this->postJson('/v1/consultas/certidao-tjmg-civel', ['cpf_cnpj' => '11222333000181'], [
        'Authorization' => "Bearer {$texto}",
        'Idempotency-Key' => (string) Str::uuid(),
    ])->assertStatus(404);
    expect(App\Models\ConsultaLote::where('user_id', $owner->id)->count())->toBe(0);
});

it('token ANTIGO de card sem endpoint continua sem abrir porta nenhuma', function () {
    [$conta, $owner] = contaComSaldo();

    // Token emitido ANTES da regra nova continua válido — revogar credencial de cliente por causa
    // de uma regra nova quebraria integração alheia sem aviso. Por isso a defesa da ROTA precisa
    // continuar de pé: é ela que segura este caso. Criado por `createToken()` para simular o que
    // já está no banco, sem passar pela validação de hoje.
    $texto = $conta->createToken('Legado', ['consultas:certidao-tjmg-civel'])->plainTextToken;

    $this->postJson('/v1/consultas/certidao-tjmg-civel', ['cpf_cnpj' => '11222333000181'], [
        'Authorization' => "Bearer {$texto}",
        'Idempotency-Key' => (string) Str::uuid(),
    ])
        // 404 do ROTEADOR: a rota nem existe. É isso que separa "card publicado" de "consulta
        // vendida", e não some porque a emissão ficou mais rígida.
        ->assertStatus(404);

    // O que este teste realmente guarda: ZERO lote. Card publicado não pode ter criado pedido,
    // porque pedido criado é dinheiro em movimento.
    expect(App\Models\ConsultaLote::count())->toBe(0);
});

it('não registra rota de orçamento nem de consulta para os cards', function () {
    $rotas = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => $r->uri())->all();

    foreach (app(CatalogoApisProprias::class)->todas() as $slug => $spec) {
        // `roteavel()`: abertas + as de teste interno só para admin (2026-10-16).
        $roteavel = app(CatalogoApisProprias::class)->roteavel($spec);
        $tem = in_array("v1/consultas/{$slug}", $rotas, true);
        expect($tem)->toBe($roteavel, "rota de `{$slug}` não bate com roteavel()");
        expect(in_array("v1/orcamento/{$slug}", $rotas, true))->toBe($roteavel);
    }
});

it('recusa fonte sensível sem finalidade declarada, antes de qualquer efeito', function () {
    // 🔴 A regra é testada na ÚNICA fonte com endpoint, declarando-a sensível por config — que é
    // exatamente de onde `chavesSensiveis()` lê. Um dublê de spec não serviria: as rotas nascem do
    // catálogo no boot, então uma spec injetada depois não teria rota, e o teste passaria por 404
    // sem nunca exercitar o guard. Sem isto, a regra que sustenta a venda das investigativas por
    // API ficaria sem cobertura até o dia em que a primeira delas abrisse.
    config()->set('advocacia.fontes_sensiveis', ['pesquisa_previa_bens' => true]);

    [$conta, $owner] = contaComSaldo();
    $texto = app(TokenApiService::class)
        ->emitir($conta, $owner, 'ERP', ['consultas:pesquisa-previa-bens'])['texto'];

    // PJ de propósito: a exigência de finalidade do cadastro de PF (F5) é outra regra, e usá-la
    // aqui faria o teste passar sem que o guard de fonte sensível existisse.
    $semFinalidade = $this->postJson('/v1/consultas/pesquisa-previa-bens', [
        'cpf_cnpj' => '11222333000181',
        'uf' => 'SP',
    ], ['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => (string) Str::uuid()]);

    $semFinalidade->assertStatus(422);
    expect($semFinalidade->json('errors.0'))->toContain('finalidade');
    expect(App\Models\ConsultaLote::count())->toBe(0);

    // Finalidade curta é o mesmo que nenhuma: dez caracteres é o piso da tela, e aceitar um "ok"
    // de dois caracteres transformaria a exigência em campo de enfeite.
    $curta = $this->postJson('/v1/consultas/pesquisa-previa-bens', [
        'cpf_cnpj' => '11222333000181',
        'uf' => 'SP',
        'finalidade' => 'ok',
    ], ['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => (string) Str::uuid()]);

    $curta->assertStatus(422);
    expect(App\Models\ConsultaLote::count())->toBe(0);
});

it('renderiza o marketplace e a doc de TODAS as specs', function () {
    [, $owner] = contaComSaldo();
    $this->actingAs($owner);

    // O índice: 14 cards, e o do card em construção não pode sumir por causa do filtro de estado.
    $indice = $this->get('/app/apis');
    $indice->assertOk();

    foreach (app(CatalogoApisProprias::class)->todas() as $slug => $spec) {
        $indice->assertSee($spec->nome(), false);

        // 🔴 A doc é gerada da spec, então cada spec nova é uma página que NUNCA foi renderizada.
        // A view lê `cobertura()` por `method_exists` e faz `min()` sobre os preços — uma spec sem
        // cobertura ou com preço nulo quebra ali, e o erro só apareceria com o cliente na tela.
        $this->get("/app/apis/{$slug}")
            ->assertOk()
            ->assertSee($spec->nome(), false);
    }
});

/** @return array{0: App\Models\Account, 1: User} */
function contaComSaldo(float $saldo = 200.0): array
{
    $owner = User::factory()->create(['empresa' => 'Conta API catálogo']);
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();

    // Empresa própria nasce por middleware do grupo `web`, que não roda em rota de API.
    Cliente::create([
        'user_id' => $owner->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11222333000181',
        'nome' => 'Conta API catálogo',
        'razao_social' => 'Conta API catálogo',
        'is_empresa_propria' => true,
        'ativo' => true,
    ]);

    app(SaldoService::class)->add($owner, $saldo, type: 'purchase', description: 'Teste');

    return [$conta, $owner];
}
