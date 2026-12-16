<?php

use App\Models\FichaPedido;
use App\Models\FichaPessoa;
use App\Models\FichaPessoaPedido;
use App\Models\User;
use App\Services\Ficha\PessoasFicha;
use Illuminate\Support\Str;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * Página Pessoas da Ficha (docs/superpowers/specs/2026-12-15-pessoas-pagina-design.md, local): todo CPF/CNPJ que entra
 * num pedido vira uma pessoa da conta, com cada vez que apareceu e o que foi consultado naquela vez.
 */

const PF_VENDEDOR = '11144477735';
const PF_CODONO = '52998224725';
const PF_FIADOR = '39053344705';

function pfPedido(User $conta, array $dados, string $produto = 'posso-comprar', string $status = FichaPedido::EM_PRODUCAO): FichaPedido
{
    return FichaPedido::create(['token' => Str::random(40), 'produto' => $produto, 'user_id' => $conta->id, 'status' => $status, 'valor' => 129, 'dados' => $dados]);
}

function pfDadosCompra(): array
{
    return ['modo' => 'compra', 'imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campinas', 'uf' => 'SP'],
        'vendedores' => [['documento' => PF_VENDEDOR, 'nome' => 'MARIA DA SILVA', 'nascimento' => '1970-03-14']]];
}

function pfFonte(string $chave, string $grupo, string $situacao): array
{
    return ['chave' => $chave, 'rotulo' => $chave, 'grupo' => $grupo, 'tema' => App\Services\Relatorios\LeitorResultados::temaDe($grupo), 'situacao' => $situacao, 'status_texto' => null];
}

function pfResultadoCompra(): array
{
    return ['semaforo' => 'amarelo', 'pessoas' => [
        ['documento' => PF_VENDEDOR, 'nome' => 'MARIA DA SILVA', 'tipo_pessoa' => 'PF', 'papel' => 'vendedor', 'origem' => 'informado', 'vinculo' => null,
            'consultada' => true, 'motivo' => null, 'fontes' => [pfFonte('cndt', 'trabalhista', 'negativa'), pfFonte('protestos', 'protesto', 'positiva')],
            'processos' => [], 'protestos' => [['cartorio' => '1º TABELIÃO', 'cidade' => 'CAMPINAS', 'uf' => 'SP', 'data' => '05/08/2025', 'valor' => 12000.0]]],
        ['documento' => PF_CODONO, 'nome' => 'PEDRO LIMA', 'tipo_pessoa' => 'PF', 'papel' => 'co_dono', 'origem' => 'matricula', 'vinculo' => '50% do imóvel',
            'consultada' => true, 'motivo' => null, 'fontes' => [pfFonte('cndt', 'trabalhista', 'negativa')], 'processos' => [], 'protestos' => []],
        ['documento' => null, 'nome' => 'JOAO SEM CPF', 'tipo_pessoa' => null, 'papel' => 'conjuge', 'origem' => 'matricula', 'vinculo' => 'cônjuge de MARIA DA SILVA',
            'consultada' => false, 'motivo' => 'sem_documento', 'fontes' => [], 'processos' => []],
    ]];
}

beforeEach(function () {
    $this->conta = User::factory()->create(['origem_cadastro' => 'ficha']);
});

it('pedido pago: o vendedor digitado vira pessoa da conta, ainda sem consultas', function () {
    $p = pfPedido($this->conta, pfDadosCompra());

    expect(app(PessoasFicha::class)->recolher($p))->toBe(1);
    $pessoa = FichaPessoa::sole();
    expect($pessoa->only(['user_id', 'documento', 'tipo', 'nome']))->toBe(['user_id' => $this->conta->id, 'documento' => PF_VENDEDOR, 'tipo' => 'PF', 'nome' => 'MARIA DA SILVA'])
        ->and($pessoa->nascimento?->toDateString())->toBe('1970-03-14')
        ->and(FichaPessoaPedido::sole()->only(['ficha_pedido_id', 'papel', 'origem', 'consultas']))
        ->toBe(['ficha_pedido_id' => $p->id, 'papel' => 'vendedor', 'origem' => 'informado', 'consultas' => null]);
});

it('pronto: o resultado traz as consultas do vendedor e o co-dono achado; sem documento não entra; recolher de novo não duplica', function () {
    $p = pfPedido($this->conta, pfDadosCompra());
    app(PessoasFicha::class)->recolher($p);
    $p->update(['status' => FichaPedido::PRONTO, 'dados' => pfDadosCompra() + ['motor' => ['resultado' => pfResultadoCompra()]]]);

    app(PessoasFicha::class)->recolher($p->fresh());
    app(PessoasFicha::class)->recolher($p->fresh());

    expect(FichaPessoa::orderBy('id')->pluck('documento')->all())->toBe([PF_VENDEDOR, PF_CODONO])
        ->and(FichaPessoaPedido::count())->toBe(2);
    $vendedor = FichaPessoaPedido::whereRelation('pessoa', 'documento', PF_VENDEDOR)->sole();
    $codono = FichaPessoaPedido::whereRelation('pessoa', 'documento', PF_CODONO)->sole();
    expect(collect($vendedor->consultas['fontes'])->pluck('chave')->all())->toEqualCanonicalizing(['cndt', 'protestos'])
        ->and($vendedor->consultas['protestos'][0]['valor'])->toEqual(12000.0)
        ->and($codono->only(['papel', 'origem', 'vinculo']))->toBe(['papel' => 'co_dono', 'origem' => 'matricula', 'vinculo' => '50% do imóvel']);
});

it('mesma pessoa em dois pedidos da conta é uma pessoa com duas aparições; em outra conta é outra pessoa', function () {
    app(PessoasFicha::class)->recolher(pfPedido($this->conta, pfDadosCompra()));
    app(PessoasFicha::class)->recolher(pfPedido($this->conta, pfDadosCompra(), 'kit-da-escritura'));
    app(PessoasFicha::class)->recolher(pfPedido(User::factory()->create(['origem_cadastro' => 'ficha']), pfDadosCompra()));

    expect(FichaPessoa::where('documento', PF_VENDEDOR)->count())->toBe(2)
        ->and(FichaPessoa::where('user_id', $this->conta->id)->sole()->aparicoes()->count())->toBe(2);
});

it('Posso alugar?: inquilino, fiador e quem a matrícula do fiador mostrou', function () {
    $dados = ['tipo' => 'locacao', 'uf' => 'SP', 'aluguel' => 2500, 'pessoa' => ['documento' => PF_VENDEDOR, 'nome' => 'ANA ROCHA'],
        'fiador' => ['documento' => PF_FIADOR, 'nome' => 'CARLOS MENDES', 'nascimento' => '1960-01-01']];
    $p = pfPedido($this->conta, $dados + ['motor' => ['resultado' => [
        'pessoas' => [
            ['documento' => PF_VENDEDOR, 'nome' => 'ANA ROCHA', 'tipo_pessoa' => 'PF', 'papel' => 'inquilino', 'origem' => 'informado', 'vinculo' => null, 'consultada' => true,
                'motivo' => null, 'fontes' => [pfFonte('pgfn_devedores', 'divida', 'negativa')], 'processos' => [], 'protestos' => []],
            ['documento' => PF_FIADOR, 'nome' => 'CARLOS MENDES', 'tipo_pessoa' => 'PF', 'papel' => 'fiador', 'origem' => 'informado', 'vinculo' => null, 'consultada' => true,
                'motivo' => null, 'fontes' => [pfFonte('pgfn_devedores', 'divida', 'positiva')], 'processos' => [], 'protestos' => []],
        ],
        'fiador' => ['pessoas' => [['documento' => PF_CODONO, 'nome' => 'PEDRO IRMAO', 'tipo_pessoa' => 'PF', 'papel' => 'co_dono', 'origem' => 'matricula',
            'vinculo' => '50% do imóvel', 'consultada' => true, 'motivo' => null, 'fontes' => [], 'processos' => []]]],
    ]]], 'posso-alugar', FichaPedido::PRONTO);

    expect(app(PessoasFicha::class)->recolher($p))->toBe(3);
    expect(FichaPessoaPedido::with('pessoa')->get()->mapWithKeys(fn ($a) => [$a->pessoa->documento => $a->papel])->all())
        ->toBe([PF_VENDEDOR => 'inquilino', PF_FIADOR => 'fiador', PF_CODONO => 'co_dono'])
        ->and(FichaPessoa::where('documento', PF_FIADOR)->sole()->nascimento?->toDateString())->toBe('1960-01-01');
});

it('consulta avulsa de pessoa e Imóveis da pessoa: a pessoa entra com o papel do pedido', function () {
    app(PessoasFicha::class)->recolher(pfPedido($this->conta, ['pessoa' => ['documento' => PF_VENDEDOR, 'nome' => 'MARIA', 'uf' => 'SP', 'nascimento' => '1970-03-14']], 'certidao-trabalhista'));
    app(PessoasFicha::class)->recolher(pfPedido($this->conta, ['tipo' => 'bens', 'ufs' => ['SP'], 'pessoa' => ['documento' => '11222333000181', 'nome' => 'EMPRESA X', 'finalidade' => 'x']], 'imoveis-da-pessoa'));

    expect(FichaPessoaPedido::with('pessoa')->get()->map(fn ($a) => [$a->pessoa->documento, $a->pessoa->tipo, $a->papel])->all())
        ->toBe([[PF_VENDEDOR, 'PF', 'pessoa'], ['11222333000181', 'PJ', 'pessoa']]);
});

it('documento inválido ou pedido sem pessoa não cria nada', function () {
    expect(app(PessoasFicha::class)->recolher(pfPedido($this->conta, ['vendedores' => [['documento' => '123', 'nome' => 'X']]])))->toBe(0)
        ->and(app(PessoasFicha::class)->recolher(pfPedido($this->conta, ['imovel' => ['matricula' => '1']], 'matricula')))->toBe(0)
        ->and(FichaPessoa::count())->toBe(0);
});

it('o acompanhamento recolhe as pessoas: em produção, sem consultas; pronto, com o resultado', function () {
    Illuminate\Support\Facades\Notification::fake();
    $p = pfPedido($this->conta, pfDadosCompra());
    $p->update(['protocolo_oficialdata' => 777, 'pago_em' => now()]);
    $s = ['status' => 'processando', 'resultado' => null];
    $motor = Mockery::mock(App\Services\Ficha\Motor\MotorRelatorios::class);
    $motor->shouldReceive('situacao')->andReturnUsing(function () use (&$s) {
        return $s + ['motivo' => null, 'em_conferencia' => false, 'fiador_conferencia' => false, 'fiador_tardio' => false, 'devolvido' => 0.0, 'preco' => 129.0,
            'devolvido_cartorio' => 0.0, 'etapa' => 'consultas', 'orcamento' => null, 'vigia' => null];
    });
    $motor->shouldReceive('receber')->andReturnNull();
    app()->instance(App\Services\Ficha\Motor\MotorRelatorios::class, $motor);

    app(App\Services\Ficha\PedidoFichaService::class)->conferir();
    expect(FichaPessoa::count())->toBe(1)->and(FichaPessoaPedido::sole()->consultas)->toBeNull();

    $s = ['status' => 'pronto', 'resultado' => pfResultadoCompra()];
    app(App\Services\Ficha\PedidoFichaService::class)->conferir();

    expect($p->fresh()->status)->toBe(FichaPedido::PRONTO)
        ->and(FichaPessoa::count())->toBe(2)
        ->and(FichaPessoaPedido::whereRelation('pessoa', 'documento', PF_VENDEDOR)->sole()->consultas)->not->toBeNull();
});

it('ficha:pessoas-recolher traz os pedidos que já existiam; sem Pix pago não entra; rodar de novo não duplica', function () {
    pfPedido($this->conta, pfDadosCompra() + ['motor' => ['resultado' => pfResultadoCompra()]], 'posso-comprar', FichaPedido::PRONTO);
    pfPedido($this->conta, ['pessoa' => ['documento' => PF_FIADOR, 'nome' => 'SEM PIX', 'uf' => 'SP']], 'certidao-trabalhista', FichaPedido::AGUARDANDO_PAGAMENTO);

    $this->artisan('ficha:pessoas-recolher')->assertSuccessful()->expectsOutputToContain('1 pedido');
    $this->artisan('ficha:pessoas-recolher')->assertSuccessful();

    expect(FichaPessoa::orderBy('id')->pluck('documento')->all())->toBe([PF_VENDEDOR, PF_CODONO])
        ->and(FichaPessoaPedido::count())->toBe(2)
        ->and(FichaPessoa::whereNull('guardar_ate')->count())->toBe(0);
});

it('matrícula lida: o dono de hoje e quem já foi dono entram; sem documento, não', function () {
    $leitura = ['estado' => 'concluida', 'donos' => [['nome' => 'BANCO EXEMPLO', 'documento' => '11222333000181', 'fracao' => 'totalidade do imóvel', 'conjuge' => null]],
        'donos_anteriores' => [['nome' => 'JOANA PRADO', 'documento' => PF_CODONO, 'ato' => 'R.-5/12.345', 'ate' => '14/11/2024'], ['nome' => 'FUNDO SEM CNPJ', 'documento' => null, 'ato' => 'R.-1/12.345', 'ate' => null]]];
    $p = pfPedido($this->conta, ['tipo' => 'documento', 'motor' => ['leitura' => $leitura]], 'documento-leitura-matricula', FichaPedido::PRONTO);

    app(PessoasFicha::class)->recolherSeMudou($p);

    expect(FichaPessoaPedido::orderBy('id')->get()->map(fn ($a) => [$a->pessoa->nome, $a->papel, $a->origem, $a->vinculo])->all())
        ->toBe([['BANCO EXEMPLO', 'dono', 'matricula', 'totalidade do imóvel'], ['JOANA PRADO', 'dono_anterior', 'matricula', 'até 14/11/2024']]);
});
