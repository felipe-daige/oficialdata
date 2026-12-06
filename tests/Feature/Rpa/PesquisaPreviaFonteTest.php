<?php

use App\Models\PesquisaPreviaPedido;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte;
use App\Services\Consultas\Providers\RpaOnrProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O bloco DA FONTE, desembrulhado da chave.
 *
 * `normalizar()` devolve `[chave => bloco]` como toda fonte do catálogo — `PersistenciaCnpj::gravar`
 * faz `array_merge` no `resultado_dados`, então bloco solto derramaria `status`/`imoveis` na raiz e
 * sumiria do detalhe, que lê `$dados[$chave]`.
 */
function blocoPrevia(array $raw, string $status = 'sucesso'): array
{
    return (new PesquisaPreviaBensFonte)->normalizar($raw, $status)['pesquisa_previa_bens'] ?? [];
}

/**
 * A fonte no catálogo. O que estes testes protegem é comercial, não técnico: esta é a única fonte
 * que gasta dinheiro NOSSO no ato, e o preço dela varia 16x por estado.
 */
beforeEach(function () {
    config()->set('rpa.token', 'tok');
    config()->set('rpa.ativo', true);
    config()->set('rpa.base_url', 'http://rpa:3000');
    config()->set('rpa.onr.cobertura_por_uf', [
        'SP' => ['cartorios' => 320, 'indisponiveis' => 6, 'valor' => 7.62],
        'RJ' => ['cartorios' => 167, 'indisponiveis' => 0, 'valor' => 122.39],
        'MA' => ['cartorios' => 212, 'indisponiveis' => 0, 'valor' => 0.0],
    ]);
});

/**
 * Sem `user_id` no alvo (chamada sem contexto de comprador), vale a tabela do Gratuito: emolumento
 * da UF + taxa da tela da pesquisa prévia (`PrecoOnr`).
 */
it('o preço acompanha o emolumento da UF — não existe preço único nesta fonte', function () {
    $fonte = new PesquisaPreviaBensFonte;

    // Cartório é extraordinário desde 31/10/2026: emolumento + taxa da tela do Gratuito, R$ 29,90
    // desde 25/11/2026 (era R$ 30). SP 7,62 + 29,90; RJ 122,39 + 29,90.
    expect($fonte->precoPara(['uf' => 'SP']))->toBe(37.52)
        ->and($fonte->precoPara(['uf' => 'RJ']))->toBe(152.29)
        // Piso REAL para a vitrine: a UF mais barata medida, nunca um número inventado.
        ->and($fonte->precoReferencia())->toBe(37.52);
});

/** Usuário com plano caro paga margem menor sobre o MESMO emolumento. */
it('usuário com plano de assinatura paga a margem do próprio tier', function () {
    $this->seed(\Database\Seeders\SubscriptionPlanSeeder::class);

    $user = \App\Models\User::factory()->create();
    \App\Models\AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => \App\Models\SubscriptionPlan::where('codigo', 'enterprise')->firstOrFail()->id,
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    $fonte = new PesquisaPreviaBensFonte;

    // 🔴 Corporativo tem `margem_onr_pct` = **0** desde 2026-09-02: quem paga R$ 3.000/mês recebe o
    // repasse de cartório pelo custo real da origem, sem markup — cobrar margem ali seria cobrar
    // duas vezes o mesmo cliente. Então o preço É o emolumento de SP, 7,62. (Era 5% até então, e
    // esta linha esperava 8,00.) O tier segue sendo o que decide: ver o caso do plano de entrada.
    expect($fonte->precoPara(['uf' => 'SP', 'user_id' => $user->id]))->toBe(7.62);
});

/**
 * 🔴 MA volta R$ 0,00 da origem. Zero não é grátis, é desconhecido — vender por zero seria pagar o
 * emolumento do próprio bolso.
 */
it('UF com preço zero na origem NÃO é vendida', function () {
    $fonte = new PesquisaPreviaBensFonte;

    expect($fonte->precoPara(['uf' => 'MA']))->toBeNull()
        ->and($fonte->aplicavelPara(['documento' => '44227304873', 'uf' => 'MA']))->toBeFalse()
        ->and($fonte->motivoIndisponivel(['uf' => 'MA']))->toContain('MA');
});

it('sem UF a fonte se declara indisponível — cada UF é um pedido e uma cobrança', function () {
    $fonte = new PesquisaPreviaBensFonte;

    expect($fonte->aplicavelPara(['documento' => '44227304873']))->toBeFalse()
        ->and($fonte->motivoIndisponivel(['documento' => '44227304873']))->toContain('UF');
});

/**
 * 🔴 A invariante mais perigosa desta fonte: `itens[]` são os cartórios CONSULTADOS, não achados.
 * Uma pesquisa em SP varre 328 serventias; só as com `gerou_ocorrencias: true` têm matrícula.
 * Contar itens como imóveis anunciaria centenas de matrículas para um alvo com uma.
 */
it('conta como imóvel só o cartório que gerou ocorrência, nunca a lista de consultados', function () {
    $bloco = blocoPrevia([
        'protocolo' => 'PB260800060888',
        'total_itens' => 3,
        'itens' => [
            ['uf' => 'SP', 'cartorio' => '4º RI SP', 'matricula' => '173267', 'cns' => '113498', 'gerou_ocorrencias' => true],
            ['uf' => 'SP', 'cartorio' => 'RI COTIA', 'matricula' => '', 'gerou_ocorrencias' => false],
            ['uf' => 'SP', 'cartorio' => 'RI LINS', 'matricula' => '', 'gerou_ocorrencias' => false],
        ],
    ]);

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['total_registros'])->toBe(1)
        ->and($bloco['imoveis'])->toHaveCount(1)
        ->and($bloco['imoveis'][0]['matricula'])->toBe('173267')
        // A prova de alcance vive junto: 3 consultados é o que dá sentido a 1 achado.
        ->and($bloco['cobertura']['cartorios_consultados'])->toBe(3)
        // INDÍCIO, nunca titularidade confirmada — a prévia não diz a que título o nome aparece.
        ->and($bloco['confianca'])->toBe('INDICIO');
});

it('lista cheia sem nenhuma ocorrência é NEGATIVA, não positiva', function () {
    $bloco = blocoPrevia([
        'total_itens' => 2,
        'itens' => [
            ['cartorio' => 'RI A', 'gerou_ocorrencias' => false],
            ['cartorio' => 'RI B', 'gerou_ocorrencias' => false],
        ],
    ]);

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['mensagem'])->toContain('2 cartórios consultados');
});

it('ausência é ausência NA BASE consultada, e o texto diz isso', function () {
    $bloco = blocoPrevia(['total_itens' => 0, 'itens' => []]);

    expect($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['mensagem'])->toContain('ausência NA BASE');
});

/**
 * 🔴 O defeito que só aparece em produção: a origem pagina de 100 em 100. Ler uma página e concluir
 * "nada consta" seria mentir com o cliente já pago — o bloco tem de DECLARAR a leitura parcial.
 */
it('declara leitura parcial quando leu menos cartórios do que a origem tem', function () {
    $bloco = blocoPrevia([
        'total_itens' => 328,
        'itens' => array_fill(0, 100, ['cartorio' => 'RI X', 'gerou_ocorrencias' => false]),
    ]);

    expect($bloco['cobertura']['leitura_parcial'])->toBeTrue()
        ->and($bloco['cobertura']['cartorios_na_origem'])->toBe(328)
        ->and($bloco['mensagem'])->toContain('incompleta');
});

/** Cartório fora do ar ou com acervo incompleto enfraquece o "nada consta" — e a tela precisa dizer. */
it('as ressalvas dos cartórios acompanham o resultado', function () {
    $bloco = blocoPrevia([
        'total_itens' => 2,
        'itens' => [
            ['cartorio' => 'RI A', 'gerou_ocorrencias' => false, 'indisponivel' => true],
            ['cartorio' => 'RI B', 'gerou_ocorrencias' => false, 'acervo_incompleto' => true],
        ],
    ]);

    expect($bloco['cobertura']['indisponiveis'])->toBe(1)
        ->and($bloco['cobertura']['acervo_incompleto'])->toBe(1)
        ->and($bloco['mensagem'])->toContain('indisponível')
        ->and($bloco['mensagem'])->toContain('acervo incompleto');
});

/**
 * 🔴 O provider ENFILEIRA e devolve. Não pode segurar o worker do motor por ~1 min esperando o ONR,
 * e não pode falar com o portal em paralelo — a sessão é única por conta.
 */
it('o provider enfileira e responde retry, sem chamar o portal', function () {
    config()->set('rpa.onr.permitir_protocolo', true);
    Queue::fake();
    Http::fake();

    $user = User::factory()->create();
    $r = app(RpaOnrProvider::class)->consultar('onr/pesquisa-previa', [
        'documento' => '44227304873', 'uf' => 'SP', 'user_id' => $user->id,
    ]);

    expect($r->status)->toBe('retry')
        ->and($r->foiFaturada())->toBeFalse()
        ->and(PesquisaPreviaPedido::where('user_id', $user->id)->first()->estado)
        ->toBe(PesquisaPreviaPedido::ENFILEIRADO);

    Http::assertNothingSent();
});

/**
 * 🔴 Idempotência: o mesmo pedido pedido duas vezes é UM emolumento. Sem isto, clique duplo e retry
 * de worker viram duas cobranças no cartório.
 */
/**
 * 🔴 A finalidade é DECLARAÇÃO AO CARTÓRIO, e ela atravessa do payload da API até a linha do pedido.
 *
 * Até 2026-09-03 não atravessava: a spec publicava `finalidade` (integer), o
 * `ExecutarConsultaController` já usava esse nome para a declaração de LGPD do cadastro de pessoa
 * física (texto), e `CamposDeAlvo::PROPRIOS` o excluía do alvo. Resultado: o exemplo publicado
 * morria em `422` ("The finalidade field must be a string") e, mandado como texto, era lido como
 * LGPD — todo pedido saía no padrão 2, inclusive o de quem declarou 1 ou 3. É o mesmo defeito do
 * `imovel_finalidade` das duas do RI Digital, corrigido lá em 2026-08-31.
 */
it('a finalidade declarada chega ao pedido, e não ao default', function () {
    config()->set('rpa.onr.permitir_protocolo', true);
    Queue::fake();
    Http::fake();

    $user = User::factory()->create();
    $alvo = ['documento' => '44227304873', 'uf' => 'SP', 'user_id' => $user->id, 'imovel_finalidade' => 1];

    $params = (new PesquisaPreviaBensFonte)->params($alvo);
    expect($params['finalidade'])->toBe(1);

    app(RpaOnrProvider::class)->consultar('onr/pesquisa-previa', $params + ['user_id' => $user->id]);

    expect(PesquisaPreviaPedido::where('user_id', $user->id)->first()->finalidade)->toBe(1);
});

/**
 * O `3` afirma que quem pede É titular de direito real registrado. Due diligence de imóvel de
 * terceiro não é titularidade: declaração falsa feita em nome do cliente. Por isso ele só passa
 * explícito — valor inválido, vazio ou ausente cai no 2, nunca sobe para 3.
 */
it('finalidade inválida cai no padrão, e o 3 só passa explícito', function () {
    $fonte = new PesquisaPreviaBensFonte;
    $base = ['documento' => '44227304873', 'uf' => 'SP'];

    expect($fonte->params($base)['finalidade'])->toBe(2)
        ->and($fonte->params($base + ['imovel_finalidade' => 9])['finalidade'])->toBe(2)
        ->and($fonte->params($base + ['imovel_finalidade' => ''])['finalidade'])->toBe(2)
        ->and($fonte->params($base + ['imovel_finalidade' => 3])['finalidade'])->toBe(3);
});

/**
 * A spec publica o nome que o controller lê. Enquanto os dois divergiram, o cliente que copiasse o
 * exemplo da documentação tomava `422` — e nenhum teste via, porque nenhum comparava as duas listas.
 */
it('o parâmetro publicado pela spec vira campo de alvo de verdade', function () {
    $spec = app(App\Services\Api\CatalogoApisProprias::class)->porSlug('pesquisa-previa-bens');

    $publicados = array_column($spec->parametros(), 'nome');
    expect($publicados)->toContain('imovel_finalidade');

    // 🔴 `finalidade` voltou à tabela em 29/10/2026, mas como o que ela sempre foi no controller:
    // o TEXTO de LGPD do cadastro de PF nova. O defeito de 2026-09-03 era publicá-la como o
    // *integer* da declaração ao cartório — esse é `imovel_finalidade`, e é o que estas duas
    // asserções guardam: tipo string, e fora dos campos de alvo.
    // Desde 09/11/2026 o texto de LGPD (`finalidade`) não existe mais na API: só o código ao
    // cartório é publicado, e ele nunca vira o `finalidade` do cadastro.
    expect($publicados)->not->toContain('finalidade')
        ->and(App\Support\Api\CamposDeAlvo::nomes($spec))->not->toContain('finalidade');

    $request = Illuminate\Http\Request::create('/v1/consultas/pesquisa-previa-bens', 'POST', [
        'cpf_cnpj' => '44227304873', 'uf' => 'SP', 'imovel_finalidade' => 3,
    ]);

    expect(App\Support\Api\CamposDeAlvo::daRequisicao($request, $spec)['imovel_finalidade'])->toBe('3');
});

it('pedir duas vezes o mesmo alvo não cria dois pedidos', function () {
    config()->set('rpa.onr.permitir_protocolo', true);
    Queue::fake();
    Http::fake();

    $user = User::factory()->create();
    $params = ['documento' => '44227304873', 'uf' => 'SP', 'user_id' => $user->id,
        'referencia_tipo' => 'participante', 'referencia_id' => 7];

    app(RpaOnrProvider::class)->consultar('onr/pesquisa-previa', $params);
    app(RpaOnrProvider::class)->consultar('onr/pesquisa-previa', $params);

    expect(PesquisaPreviaPedido::count())->toBe(1);
});

it('pedido divergente vira fatal — estorna o cliente e não repete', function () {
    config()->set('rpa.onr.permitir_protocolo', true);
    Queue::fake();

    $user = User::factory()->create();
    PesquisaPreviaPedido::create([
        'user_id' => $user->id, 'conta' => 'principal', 'documento' => '44227304873', 'uf' => 'SP',
        'estado' => PesquisaPreviaPedido::DIVERGENTE, 'valor_orcado' => 7.62, 'protocolo' => 'PB2608000D',
        'idempotency_key' => PesquisaPreviaPedido::chaveIdempotencia($user->id, '44227304873', 'SP', null, null),
    ]);

    $r = app(RpaOnrProvider::class)->consultar('onr/pesquisa-previa', [
        'documento' => '44227304873', 'uf' => 'SP', 'user_id' => $user->id,
    ]);

    expect($r->status)->toBe('fatal')
        ->and($r->foiFaturada())->toBeTrue()
        ->and($r->mensagem)->toContain('não repita');
});

/**
 * Regressão do lote 353 (MS, 2026-08-21): 76 linhas para 59 cartórios.
 *
 * A serventia que ACHA volta repetida — uma linha por matrícula. Contávamos linha como cartório, e
 * a tela anunciava um alcance de 76 enquanto o relatório oficial do ONR arquivado no mesmo pedido
 * imprimia "Total de cartórios pesquisados: 59". Divergir do documento que o cliente baixa é pior
 * que não mostrar número nenhum — e num negativo o alcance inflado é a diferença entre uma ausência
 * auditável e uma mentira.
 */
it('conta serventias distintas, não linhas — o cartório que acha volta repetido', function () {
    $bloco = blocoPrevia([
        'total_itens' => 5,
        'itens' => [
            ['uf' => 'MS', 'cartorio' => 'RI DOURADOS 1ª', 'cns' => '062661', 'matricula' => '9732', 'gerou_ocorrencias' => true],
            ['uf' => 'MS', 'cartorio' => 'RI DOURADOS 1ª', 'cns' => '062661', 'matricula' => '9733', 'gerou_ocorrencias' => true],
            ['uf' => 'MS', 'cartorio' => 'RI DOURADOS 1ª', 'cns' => '062661', 'matricula' => '10142', 'gerou_ocorrencias' => true],
            ['uf' => 'MS', 'cartorio' => 'RI MARACAJU', 'cns' => '062700', 'matricula' => '', 'gerou_ocorrencias' => false],
            ['uf' => 'MS', 'cartorio' => 'RI ANGÉLICA', 'cns' => '062701', 'matricula' => '', 'gerou_ocorrencias' => false],
        ],
    ]);

    // 3 matrículas, mas UM cartório com ocorrência: 3 serventias no total, não 5.
    expect($bloco['total_registros'])->toBe(3)
        ->and($bloco['cobertura']['cartorios_consultados'])->toBe(3)
        ->and($bloco['mensagem'])->toContain('em 3 cartórios consultados')
        // As linhas cruas seguem disponíveis — é contra elas que a paginação se confere.
        ->and($bloco['cobertura']['linhas_na_origem'])->toBe(5)
        ->and($bloco['cobertura']['leitura_parcial'])->toBeFalse();
});

/** A ressalva também é por serventia: um cartório com acervo incompleto que devolve 3 matrículas é UM. */
it('ressalva de acervo incompleto conta serventia, não matrícula', function () {
    $bloco = blocoPrevia([
        'total_itens' => 3,
        'itens' => [
            ['uf' => 'MS', 'cartorio' => 'RI X', 'cns' => '1', 'matricula' => '10', 'gerou_ocorrencias' => true, 'acervo_incompleto' => true],
            ['uf' => 'MS', 'cartorio' => 'RI X', 'cns' => '1', 'matricula' => '11', 'gerou_ocorrencias' => true, 'acervo_incompleto' => true],
            ['uf' => 'MS', 'cartorio' => 'RI Y', 'cns' => '2', 'matricula' => '', 'gerou_ocorrencias' => false],
        ],
    ]);

    expect($bloco['cobertura']['acervo_incompleto'])->toBe(1)
        ->and($bloco['cobertura']['cartorios_consultados'])->toBe(2);
});

/**
 * 🔴 O aviso mais caro do produto. Um cliente que lê "18 matrículas" e para de ler conclui "18
 * imóveis" — e decide errado nos dois sentidos: executa bem que não é do devedor, ou desmente uma
 * pessoa que sabe quantos imóveis tem. A causa é o Indicador Pessoal (Lei 6.015/73, art. 180), que
 * guarda o nome de todos que figuraram nos livros, ativa ou passivamente, e nunca o apaga.
 */
it('o positivo avisa, no próprio texto, que apontamento não é propriedade', function () {
    $bloco = blocoPrevia([
        'total_itens' => 1,
        'itens' => [
            ['uf' => 'SP', 'cartorio' => '4º RI SP', 'cns' => '113498', 'matricula' => '173267', 'gerou_ocorrencias' => true],
        ],
    ]);

    expect($bloco['mensagem'])
        ->toContain('NÃO quer dizer que ele seja dono')
        ->toContain('nem que sejam dele hoje')
        ->toContain('ex-proprietário')
        ->toContain('não traz a data do ato')
        ->toContain('Pesquisa Qualificada')
        ->and($bloco['confianca'])->toBe('INDICIO');
});
