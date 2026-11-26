<?php

use App\Actions\Consultas\GuardarFiliais;
use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\Filiais\LocalizarFiliais;
use App\Services\Entitlements\EntitlementService;
use App\Services\Investigacao\FichaCadastralPublica;
use App\Services\Rfb\EstabelecimentosDaRaiz;
use App\Support\Cnpj;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Busca de filiais pelo radical do CNPJ. docs/produtos/consulta-cnpj/filiais.md
 * Petrobras (33.000.167) só como raiz de DV conhecido; nada aqui sai da máquina.
 */
const FILIAIS_RAIZ = '33000167';

beforeEach(function () {
    $this->seed(SubscriptionPlanSeeder::class);
    config(['consulta_alvo.publico' => true]);
});

function filiaisCnpj(int $ordem): string
{
    return Cnpj::daOrdem(FILIAIS_RAIZ, $ordem);
}

/** @param list<string> $cnpjs o que a base da Receita conhece */
function filiaisBase(array $cnpjs): void
{
    app()->instance(EstabelecimentosDaRaiz::class, new class($cnpjs) extends EstabelecimentosDaRaiz
    {
        public function __construct(private array $cnpjs) {}

        public function total(string $raiz): ?int
        {
            return count($this->cnpjs);
        }

        public function listar(string $raiz, int $limite, int $pular = 0): array
        {
            return array_slice($this->cnpjs, $pular, $limite);
        }
    });
}

/** @param array<int, string> $status ordem => status; ordem ausente = `nao_encontrado` */
function filiaisFichas(array $status, ?array &$pedidos = null): void
{
    $porCnpj = [];
    foreach ($status as $ordem => $s) {
        $porCnpj[filiaisCnpj($ordem)] = $s;
    }
    $pedidos = [];
    app()->instance(FichaCadastralPublica::class, new class($porCnpj, $pedidos) extends FichaCadastralPublica
    {
        public function __construct(private array $porCnpj, private array &$pedidos) {}

        public function respostasDeMuitas(array $cnpjs, int &$limite): array
        {
            $saida = [];
            foreach ($cnpjs as $cnpj) {
                if ($limite <= 0) {
                    break;
                }
                $limite--;
                $this->pedidos[] = $cnpj;
                $s = $this->porCnpj[$cnpj] ?? 'nao_encontrado';
                $saida[$cnpj] = ['status' => $s === 'baixada' ? 'sucesso' : $s, 'cnpj' => $cnpj, 'consultado_em' => null, 'do_cache' => false,
                    'dados' => in_array($s, ['sucesso', 'baixada'], true) ? [
                        'razao_social' => 'EMPRESA TESTE SA',
                        'situacao_cadastral' => $s === 'baixada' ? 'BAIXADA' : 'ATIVA',
                        'endereco' => ['uf' => 'BA', 'municipio' => 'SALVADOR'],
                    ] : []];
            }

            return $saida;
        }
    });
}

it('calcula o CNPJ de qualquer ordem, com o DV oficial', function () {
    expect(Cnpj::daOrdem('33000167', 1))->toBe('33000167000101')
        ->and(Cnpj::daOrdem('33.000.167', 1))->toBe('33000167000101')
        ->and(Cnpj::valido(Cnpj::daOrdem('33000167', 5)))->toBeTrue()
        ->and(substr(Cnpj::daOrdem('33000167', 5), 8, 4))->toBe('0005');
});

it('lista matriz e filiais da base, com situação, cidade e quem já está na carteira', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => filiaisCnpj(1), 'razao_social' => 'EMPRESA TESTE SA', 'nome' => 'EMPRESA TESTE SA', 'ativo' => true]);
    filiaisBase([filiaisCnpj(1), filiaisCnpj(2), filiaisCnpj(3)]);
    filiaisFichas([1 => 'sucesso', 2 => 'sucesso', 3 => 'baixada']);

    $r = app(LocalizarFiliais::class)->buscar($user, filiaisCnpj(2));

    expect($r['raiz'])->toBe(FILIAIS_RAIZ)
        ->and($r['total'])->toBe(3)
        ->and($r['completa'])->toBeTrue()
        ->and($r['empresa'])->toBe('EMPRESA TESTE SA')
        ->and(array_column($r['itens'], 'documento'))->toBe([filiaisCnpj(1), filiaisCnpj(2), filiaisCnpj(3)])
        ->and($r['itens'][0])->toMatchArray(['matriz' => true, 'ativa' => true, 'uf' => 'BA', 'municipio' => 'SALVADOR', 'ref' => 'cliente:'.$cliente->id])
        ->and($r['itens'][1])->toMatchArray(['matriz' => false, 'ref' => null])
        ->and($r['itens'][2])->toMatchArray(['ativa' => false, 'situacao' => 'BAIXADA']);
});

it('aceita o radical de 8 posições, com ou sem máscara, e recusa o resto', function () {
    $l = app(LocalizarFiliais::class);

    expect($l->raizDe('33.000.167'))->toBe(FILIAIS_RAIZ)
        ->and($l->raizDe('33000167'))->toBe(FILIAIS_RAIZ)
        ->and($l->raizDe('33.000.167/0001-01'))->toBe(FILIAIS_RAIZ)
        ->and($l->raizDe('33000167000199'))->toBeNull()
        ->and($l->raizDe('52998224725'))->toBeNull()
        ->and($l->raizDe('00000958000105'))->toBeNull()
        ->and($l->raizDe(''))->toBeNull();
});

it('completa pela conta do DV a ordem que a base não tem e o cadastro confirma', function () {
    $user = User::factory()->create();
    filiaisBase([filiaisCnpj(1), filiaisCnpj(4)]);
    // 2 existe e não tem contato; 3 nunca existiu; 5 existe além da maior ordem conhecida.
    filiaisFichas([1 => 'sucesso', 2 => 'sucesso', 4 => 'sucesso', 5 => 'sucesso']);

    $r = app(LocalizarFiliais::class)->buscar($user, FILIAIS_RAIZ);

    expect(array_column($r['itens'], 'documento'))->toBe([filiaisCnpj(1), filiaisCnpj(2), filiaisCnpj(4), filiaisCnpj(5)])
        ->and($r['total'])->toBe(4)
        ->and($r['completa'])->toBeTrue();
});

it('🔴 origem fora do ar não vira "não existe": a lista sai marcada como incompleta', function () {
    $user = User::factory()->create();
    filiaisBase([filiaisCnpj(1), filiaisCnpj(3)]);
    filiaisFichas([1 => 'sucesso', 2 => 'indisponivel', 3 => 'sucesso']);

    $r = app(LocalizarFiliais::class)->buscar($user, FILIAIS_RAIZ);

    expect(array_column($r['itens'], 'documento'))->toBe([filiaisCnpj(1), filiaisCnpj(3)])
        ->and($r['completa'])->toBeFalse();
});

it('base da Receita vazia: cai no cálculo e avisa que pode faltar', function () {
    $user = User::factory()->create();
    filiaisBase([]);
    filiaisFichas([1 => 'sucesso', 2 => 'sucesso']);

    $r = app(LocalizarFiliais::class)->buscar($user, filiaisCnpj(1));

    expect(array_column($r['itens'], 'documento'))->toBe([filiaisCnpj(1), filiaisCnpj(2)])
        ->and($r['completa'])->toBeFalse();
});

it('empresa grande vem em páginas de 20, sem completar lacunas, e nunca gasta mais de 20 idas novas', function () {
    $user = User::factory()->create();
    $todas = array_map('filiaisCnpj', range(1, 300));
    filiaisBase($todas);
    filiaisFichas(array_fill_keys(range(1, 300), 'sucesso'), $pedidos);

    $r = app(LocalizarFiliais::class)->buscar($user, FILIAIS_RAIZ, 2);

    expect($r['total'])->toBe(300)
        ->and($r['itens'])->toHaveCount(20)
        ->and($r['itens'][0]['documento'])->toBe(filiaisCnpj(21))
        ->and($r['tem_mais'])->toBeTrue()
        ->and($pedidos)->toHaveCount(20);
});

it('filial entra como participante ligado ao cliente da mesma raiz, sem gastar o teto de clientes', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => filiaisCnpj(1), 'razao_social' => 'EMPRESA TESTE SA', 'nome' => 'EMPRESA TESTE SA', 'ativo' => true]);
    filiaisFichas([2 => 'sucesso', 3 => 'sucesso']);

    $r = app(GuardarFiliais::class)->execute($user, [filiaisCnpj(1), filiaisCnpj(2), filiaisCnpj(3)]);

    $p = Participante::where('user_id', $user->id)->orderBy('documento')->get();
    expect(array_column($r, 'status'))->toBe(['existente', 'criado', 'criado'])
        ->and($r[0]['item'])->toMatchArray(['tipo' => 'cliente', 'id' => $cliente->id])
        ->and($r[1]['item'])->toMatchArray(['tipo' => 'participante', 'id' => $p[0]->id, 'uf' => 'BA'])
        ->and($p->pluck('cliente_id')->all())->toBe([$cliente->id, $cliente->id])
        ->and($p[0]->razao_social)->toBe('EMPRESA TESTE SA')
        ->and($p[0]->origem_ref['filial_da_raiz'])->toBe(FILIAIS_RAIZ)
        ->and(Cliente::where('user_id', $user->id)->count())->toBe(1);
});

it('empresa que é só participante: a filial herda o cliente dela', function () {
    $user = User::factory()->create();
    $dono = Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => '00000000000191', 'razao_social' => 'OUTRO', 'nome' => 'OUTRO', 'ativo' => true]);
    Participante::create(['user_id' => $user->id, 'documento' => filiaisCnpj(1), 'razao_social' => 'EMPRESA TESTE SA', 'cliente_id' => $dono->id]);
    filiaisFichas([2 => 'sucesso']);

    app(GuardarFiliais::class)->execute($user, [filiaisCnpj(2)]);

    expect(Participante::where('documento', filiaisCnpj(2))->value('cliente_id'))->toBe($dono->id);
});

it('ninguém da raiz na carteira: a matriz vira cliente e as filiais ficam ligadas a ela', function () {
    $user = User::factory()->create();
    filiaisFichas([1 => 'sucesso', 2 => 'sucesso']);

    $r = app(GuardarFiliais::class)->execute($user, [filiaisCnpj(2), filiaisCnpj(1)]);

    $cliente = Cliente::where('user_id', $user->id)->where('documento', filiaisCnpj(1))->first();
    expect($cliente)->not->toBeNull()
        ->and(array_column($r, 'documento'))->toBe([filiaisCnpj(2), filiaisCnpj(1)])
        ->and(Participante::where('documento', filiaisCnpj(2))->value('cliente_id'))->toBe($cliente->id);
});

it('no teto de clientes a filial fica ligada à empresa própria, e o pedido não se perde', function () {
    $user = User::factory()->create();
    $propria = Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => '00000000000191', 'razao_social' => 'ESCRITORIO', 'nome' => 'ESCRITORIO', 'ativo' => true, 'is_empresa_propria' => true]);
    filiaisFichas([1 => 'sucesso', 2 => 'sucesso']);
    $teto = Mockery::mock(EntitlementService::class)->makePartial();
    $teto->shouldReceive('podeAdicionarCliente')->andReturn(false);
    app()->instance(EntitlementService::class, $teto);

    $r = app(GuardarFiliais::class)->execute($user, [filiaisCnpj(1), filiaisCnpj(2)]);

    expect(array_column($r, 'status'))->toBe(['criado', 'criado'])
        ->and(Participante::where('user_id', $user->id)->pluck('cliente_id')->unique()->all())->toBe([$propria->id]);
});

it('sem ficha da Receita usa a razão social da empresa; CNPJ inexistente não entra', function () {
    $user = User::factory()->create();
    Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => filiaisCnpj(1), 'razao_social' => 'EMPRESA TESTE SA', 'nome' => 'EMPRESA TESTE SA', 'ativo' => true]);
    filiaisFichas([2 => 'indisponivel']);

    $r = app(GuardarFiliais::class)->execute($user, [filiaisCnpj(2), filiaisCnpj(3)]);

    expect($r[0]['status'])->toBe('criado')
        ->and($r[0]['item']['nome'])->toBe('EMPRESA TESTE SA')
        ->and($r[1]['status'])->toBe('inexistente')
        ->and(Participante::where('documento', filiaisCnpj(3))->exists())->toBeFalse();
});

it('🔴 não grava nem enxerga a carteira de outra conta', function () {
    $user = User::factory()->create();
    $outro = User::factory()->create();
    Cliente::create(['user_id' => $outro->id, 'tipo_pessoa' => 'PJ', 'documento' => filiaisCnpj(1), 'razao_social' => 'EMPRESA TESTE SA', 'nome' => 'EMPRESA TESTE SA', 'ativo' => true]);
    filiaisBase([filiaisCnpj(1)]);
    filiaisFichas([1 => 'sucesso']);

    $r = app(LocalizarFiliais::class)->buscar($user, FILIAIS_RAIZ);

    expect($r['itens'][0]['ref'])->toBeNull();
});

it('🔴 recusa documentos de raízes diferentes e mais que o lote', function () {
    $user = User::factory()->create();
    filiaisFichas([]);

    expect(fn () => app(GuardarFiliais::class)->execute($user, [filiaisCnpj(1), '00000000000191']))->toThrow(InvalidArgumentException::class)
        ->and(fn () => app(GuardarFiliais::class)->execute($user, array_map('filiaisCnpj', range(1, 21))))->toThrow(InvalidArgumentException::class);
});

it('rotas: lista, guarda e responde 422 ao documento inválido', function () {
    $user = User::factory()->create();
    filiaisBase([filiaisCnpj(1), filiaisCnpj(2)]);
    filiaisFichas([1 => 'sucesso', 2 => 'sucesso']);

    $this->actingAs($user)->getJson('/app/consultas/filiais?documento='.FILIAIS_RAIZ)
        ->assertOk()->assertJsonPath('success', true)->assertJsonPath('total', 2);
    $this->actingAs($user)->getJson('/app/consultas/filiais?documento=123')->assertStatus(422);
    $this->actingAs($user)->postJson('/app/consultas/filiais', ['documentos' => [filiaisCnpj(1), filiaisCnpj(2)]])
        ->assertOk()->assertJsonPath('resultados.1.item.tipo', 'participante');
    $this->actingAs($user)->postJson('/app/consultas/filiais', ['documentos' => [filiaisCnpj(1), '00000000000191']])->assertStatus(422);
});

it('rota: fechada para visitante e para conta sem a tela liberada', function () {
    config(['consulta_alvo.publico' => false]);

    $this->getJson('/app/consultas/filiais?documento='.FILIAIS_RAIZ)->assertStatus(401);
    $this->actingAs(User::factory()->create(['is_admin' => false]))->getJson('/app/consultas/filiais?documento='.FILIAIS_RAIZ)->assertStatus(403);
});

/** @param array<string, int>|null $totais raiz => estabelecimentos na base; null = base fora do ar */
function filiaisTotais(?array $totais, ?array &$pedidas = null): void
{
    $pedidas = [];
    app()->instance(EstabelecimentosDaRaiz::class, new class($totais, $pedidas) extends EstabelecimentosDaRaiz
    {
        public function __construct(private ?array $totais, private array &$pedidas) {}

        public function totaisDe(array $raizes): ?array
        {
            $this->pedidas = $raizes;

            return $this->totais === null ? null : array_intersect_key($this->totais, array_flip($raizes));
        }
    });
}

it('contagem da carteira: devolve só as empresas com mais de um estabelecimento', function () {
    $user = User::factory()->create();
    filiaisTotais([FILIAIS_RAIZ => 5, '00000000' => 1, '11222333' => 0], $pedidas);

    $this->actingAs($user)->getJson('/app/consultas/filiais/contagem?'.http_build_query(['raizes' => [FILIAIS_RAIZ, '00000000', '11222333']]))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('totais.'.FILIAIS_RAIZ, 5)
        ->assertJsonMissingPath('totais.00000000')
        ->assertJsonMissingPath('totais.11222333');

    expect($pedidas)->toBe([FILIAIS_RAIZ, '00000000', '11222333']);
});

it('contagem da carteira: repetida, minúscula ou com máscara não vai duas vezes à base', function () {
    $user = User::factory()->create();
    filiaisTotais(['12ABC345' => 3], $pedidas);

    $this->actingAs($user)->getJson('/app/consultas/filiais/contagem?'.http_build_query(['raizes' => ['12abc345', '12ABC345']]))
        ->assertOk()->assertJsonPath('totais.12ABC345', 3);

    expect($pedidas)->toBe(['12ABC345']);
});

it('🔴 contagem da carteira: base fora do ar não vira "sem filial"', function () {
    filiaisTotais(null);

    $this->actingAs(User::factory()->create())
        ->getJson('/app/consultas/filiais/contagem?'.http_build_query(['raizes' => [FILIAIS_RAIZ]]))
        ->assertStatus(503)->assertJsonPath('success', false)->assertJsonMissingPath('totais');
});

it('contagem da carteira: recusa raiz inválida e mais raízes que uma página', function () {
    $user = User::factory()->create();
    filiaisTotais([]);

    $this->actingAs($user)->getJson('/app/consultas/filiais/contagem?'.http_build_query(['raizes' => ['123']]))->assertStatus(422);
    $this->actingAs($user)->getJson('/app/consultas/filiais/contagem?'.http_build_query(['raizes' => [FILIAIS_RAIZ.'0001']]))->assertStatus(422);
    $this->actingAs($user)->getJson('/app/consultas/filiais/contagem')->assertStatus(422);
    $demais = array_map(fn (int $i) => str_pad((string) $i, 8, '0', STR_PAD_LEFT), range(1, 51));
    $this->actingAs($user)->getJson('/app/consultas/filiais/contagem?'.http_build_query(['raizes' => $demais]))->assertStatus(422);
});

it('contagem da carteira: fechada para visitante e para conta sem a tela liberada', function () {
    config(['consulta_alvo.publico' => false]);
    filiaisTotais([FILIAIS_RAIZ => 5]);
    $q = '/app/consultas/filiais/contagem?'.http_build_query(['raizes' => [FILIAIS_RAIZ]]);

    $this->getJson($q)->assertStatus(401);
    $this->actingAs(User::factory()->create(['is_admin' => false]))->getJson($q)->assertStatus(403);
});
