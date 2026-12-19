<?php

use App\Models\FichaPedido;
use App\Models\FichaPessoa;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Ficha\PedidoFichaService;
use App\Services\Ficha\PessoasFicha;
use App\Support\Ficha\AreaFicha;
use App\Support\Ficha\PedidoTela;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config(['app.papel' => 'ficha', 'app.ficha_compra' => true, 'app.ficha_motor.url' => 'https://motor.teste', 'app.ficha_motor.token' => 'tok']);
    Notification::fake();
    $this->h = 'https://fichadoimovel.com.br';
    $this->u = User::factory()->create(['origem_cadastro' => 'ficha', 'name' => 'Ana Lima', 'credits' => 0]);
    app(AccountService::class)->ensureForOwner($this->u);
    Http::preventStrayRequests();
    $resposta = fn ($dados, $status = 200) => Http::response(['code' => $status, 'header' => ['price' => 0, 'billable' => false], 'data' => [$dados], 'errors' => []], $status);
    Http::fake([
        'motor.teste/v1/relatorios/opcoes' => $resposta(['consultas_pessoa' => [
            'empresas-socio' => ['SP' => ['PF' => 2.9, 'PJ' => 2.9]],
            'certidao-trabalhista' => ['SP' => ['PF' => 4.9, 'PJ' => null]],
        ]]),
        'motor.teste/v1/orcamento/documento/empresas-socio' => $resposta(['nosso' => 2.9, 'total' => 2.9, 'emolumento' => 0, 'desconto_sobre' => 0, 'piso' => 0, 'liberado' => true]),
        'motor.teste/v1/orcamento/documento/certidao-trabalhista' => $resposta(['nosso' => 4.9, 'total' => 4.9, 'emolumento' => 0, 'desconto_sobre' => 4.9, 'piso' => 0.4, 'liberado' => true]),
        'motor.teste/v1/documentos/empresas-socio' => $resposta(['protocolo' => '903', 'status' => 'processando'], 202),
        'motor.teste/v1/documentos/903' => $resposta(['protocolo' => '903', 'status' => 'processando']),
    ]);
});

function empresasPedido(User $u, string $status = FichaPedido::PRONTO): FichaPedido
{
    return FichaPedido::create(['user_id' => $u->id, 'autor_user_id' => $u->id, 'token' => Str::random(40), 'produto' => 'documento-empresas-socio', 'status' => $status,
        'pago_em' => now(), 'valor' => 2.90, 'protocolo_oficialdata' => 903, 'arquivo_path' => 'arquivos/1/teste.pdf', 'avisado_pronto_em' => now(),
        'dados' => ['tipo' => 'documento', 'documento' => 'empresas-socio', 'uf' => '', 'pessoa' => ['nome' => 'Ana Lima', 'documento' => '11144477735'],
            'motor' => ['resultado' => ['empresas' => ['situacao' => 'achou', 'competencia' => '2026-10', 'confianca' => 'INDICIO',
                'ativas' => [['cnpj' => '11222333000181', 'razao_social' => 'Empresa Aurora', 'situacao' => 'Ativa', 'qualificacao' => 'Sócia', 'entrada' => '2019-10-01', 'municipio' => 'Santos', 'uf' => 'SP', 'socios' => [['nome' => 'SEGREDO']]]],
                'encerradas' => [['cnpj' => '04252011000110', 'saida_detectada_em' => '2026-08']]]]]]]);
}

it('empresas na vitrine e na gaveta sem UF, nascimento nem liberação', function ($doc) {
    $this->get($this->h.'/documentos/empresas-socio')->assertOk()->assertSee('Receita Federal')->assertSee('nenhuma empresa');
    $this->actingAs($this->u)->get($this->h.'/app/consultas')->assertOk()->assertSee('empresas-socio/pedir')->assertSee('R$ 2,90');
    $this->get($this->h.'/app/certidoes/empresas-socio/pedir?painel=1')->assertOk()->assertSee('nenhuma empresa')->assertDontSee('name="uf"', false)->assertDontSee('pessoa[nascimento]', false);
    $dados = ['pessoa' => ['nome' => 'Ana Lima', 'documento' => $doc], 'aceite_termos' => '1'];
    $this->postJson($this->h.'/documentos/empresas-socio/cotar', $dados)->assertOk()->assertJsonPath('total', 'R$ 2,90');
    app(App\Services\SaldoService::class)->add($this->u, 10, 'manual_add', 'teste');
    $this->postJson($this->h.'/documentos/empresas-socio/pagar', $dados)->assertOk();
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/documentos/empresas-socio') && $r['documento'] === $doc && ! isset($r['uf']) && ! isset($r['nascimento']));
})->with(['11144477735', '11222333000181']);

it('empresas sem outros sócios, cadastro só por clique e retenção também sem outro dado', function () {
    $p = empresasPedido($this->u);
    app(PessoasFicha::class)->recolher($p);
    $url = $this->h.'/app/pessoas/'.FichaPessoa::sole()->id;
    $this->actingAs($this->u)->get($url)->assertOk()->assertSee('Empresa Aurora')->assertSee('Sem resumo')->assertSee('Possível vínculo')->assertDontSee('SEGREDO');
    $this->get($p->naArea())->assertOk()->assertSee('resultado-empresas')->assertSee('Empresa Aurora')->assertDontSee('SEGREDO');
    expect(FichaPessoa::count())->toBe(1);
    $criar = $this->h.'/app/pessoas/pedido/'.$p->token.'/';
    $this->post($criar.'1')->assertNotFound();
    $this->post($criar.'0', ['cnpj' => '04252011000110'])->assertRedirect();
    $this->post($criar.'0')->assertRedirect();
    expect(FichaPedido::count())->toBe(1)->and(FichaPessoa::count())->toBe(2)->and(FichaPessoa::where('tipo', 'PJ')->sole()->documento)->toBe('11222333000181');
    $p->forceFill(['created_at' => now()->subYear(), 'dados' => ['motor' => ['resultado' => ['empresas' => data_get($p->dados, 'motor.resultado.empresas')]]]])->save();
    app(PedidoFichaService::class)->apagarDadosVencidos();
    expect(data_get($p->fresh()->dados, 'motor.resultado.empresas'))->toBeNull();
    $this->get($url)->assertDontSee('Empresa Aurora');
    $this->post($criar.'0')->assertNotFound();
});

it('a espera da consulta de empresas identifica a Receita Federal', function () {
    $p = empresasPedido($this->u, FichaPedido::EM_PRODUCAO);
    $tela = app(PedidoTela::class)->de($p, app(AreaFicha::class)->cartao($p));
    expect($tela['nome'])->toBe('processando-certidao')
        ->and($tela['dados']['consulta']['logo'])->toBe('/images/orgaos/mini/receita-federal.webp')
        ->and($tela['dados']['consulta']['procurando'])->toContain('Receita Federal');
});

it('mostra até cinco empresas na ficha e distingue o fim da espera', function (int $n) {
    $p = empresasPedido($this->u);
    $dados = $p->dados;
    $e = &$dados['motor']['resultado']['empresas'];
    $e['encerradas'] = [];
    $e['ativas'] = array_fill(0, $n, $e['ativas'][0]);
    $e['situacao'] = $n ? 'achou' : 'nada';
    $p->update(['dados' => $dados]);
    app(PessoasFicha::class)->recolher($p);
    $this->actingAs($this->u)->get($this->h.'/app/pessoas')->assertSee('Sem resumo');
    $ficha = $this->get($this->h.'/app/pessoas/'.FichaPessoa::sole()->id)->assertOk()->assertDontSee('Santos/SP');
    $fim = app(PedidoTela::class)->chegada($p, app(AreaFicha::class)->cartao($p));
    expect($fim['veredito'])->toBe($n ? 'achou' : 'vazio')
        ->and($fim['lista']['onde'])->toBe('Receita Federal')
        ->and($fim['quem']['nome'])->toBe('Ana Lima')
        ->and(substr_count($ficha->getContent(), 'class="pp-empresa"'))->toBe(min(5, $n));
    if ($n > 5) {
        $ficha->assertSee("Ver todas as $n empresas");
    } elseif (! $n) {
        $ficha->assertSee('Nenhum vínculo')->assertDontSee('Possível vínculo');
    }
})->with([0, 5, 12]);

it('encerra a espera sem anunciar ausência de vínculos se a Receita falhar', function () {
    $p = empresasPedido($this->u, FichaPedido::ATENCAO);
    $p->update(['devolvido' => 2.90, 'arquivo_path' => null, 'dados' => ['pessoa' => $p->dados['pessoa']]]);
    $cartao = app(AreaFicha::class)->cartao($p);
    expect($cartao['estado'])->toBe('atencao')
        ->and(app(PedidoTela::class)->de($p, $cartao))->toBeNull();
});

function empresasAssinar(User $usuario, string $codigo): App\Models\AccountSubscription
{
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $plano = App\Models\SubscriptionPlan::where('codigo', $codigo)->firstOrFail();

    return App\Models\AccountSubscription::create(['user_id' => $usuario->id, 'subscription_plan_id' => $plano->id,
        'status' => App\Models\AccountSubscription::STATUS_ATIVA, 'ciclo' => 'mensal', 'creditos_inclusos_saldo' => 0,
        'saldo_mensal_contratado' => $plano->creditos_inclusos, 'asaas_subscription_id' => 'sub_f', 'iniciada_em' => now(), 'renova_em' => now()->addMonth()]);
}

it('preço exclusivo na vitrine, gaveta, cotação e débito sem alterar a referência do parceiro', function (string $codigo) {
    empresasAssinar($this->u, $codigo);
    $this->u->update(['credits' => 10, 'credito_campanha_restante' => 10, 'credito_campanha_expira_em' => now()->addMonth()]);
    $this->actingAs($this->u->fresh())->get($this->h.'/app/consultas')->assertOk()->assertSee('R$ 0,99')->assertSee('R$ 3,49');
    $this->get($this->h.'/app/certidoes/empresas-socio/pedir?painel=1')->assertOk()->assertSee('0.99');
    expect(App\Support\Ficha\DocumentosFicha::precoPessoa('certidao-trabalhista', 'SP', 'PJ'))->toBeNull();
    $dados = ['pessoa' => ['nome' => 'Ana Lima', 'documento' => '11144477735', 'nascimento' => '1990-01-01'], 'aceite_termos' => '1'];
    $this->postJson($this->h.'/documentos/certidao-trabalhista/cotar', $dados + ['uf' => 'SP'])->assertOk()->assertJsonPath('total', 'R$ 3,49');
    $this->postJson($this->h.'/documentos/empresas-socio/cotar', $dados)->assertOk()->assertJsonPath('total', 'R$ 0,99');
    $this->postJson($this->h.'/documentos/empresas-socio/pagar', $dados)->assertOk();
    expect((float) FichaPedido::sole()->valor)->toBe(0.99)->and((float) $this->u->fresh()->credito_campanha_restante)->toBe(9.01);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/documentos/empresas-socio') && $r['preco_cotado'] == 2.9);
})->with(App\Services\Ficha\AssinaturaFicha::PLANOS);

it('o preço exclusivo termina quando a assinatura vence', function () {
    empresasAssinar($this->u, 'ficha_corretor')->update(['cancela_em' => now()->subMinute()]);
    $this->actingAs($this->u)->get($this->h.'/app/consultas')->assertOk()->assertSee('R$ 2,90')->assertDontSee('R$ 0,99');
});

it('os quatro planos anunciam o mínimo disponível e indicam a consulta que custa esse valor', function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    foreach (['/', '/planos?plano=ficha_corretor', '/app/plano'] as $rota) {
        if ($rota === '/app/plano') {
            $this->actingAs($this->u);
        }
        $html = $this->get($this->h.$rota)->assertOk()->getContent();
        expect(substr_count($html, 'Consultas a partir de <strong class="fi-nowrap">R$ 0,99'))->toBe(4)
            ->and($html)->toContain('Empresas em que é sócio por', 'Certidão trabalhista por', 'R$ 3,49', '15% de desconto nos relatórios')
            ->and(Str::between($html, '<ul class="fi-assinaturas">', 'fi-vitrine__nota'))->not->toContain('Sem fidelidade');
    }
    app()->instance('ficha.consultas_pessoa', ['certidao-trabalhista' => ['SP' => ['PF' => 4.9]]]);
    $this->get($this->h.'/app/plano')->assertOk()->assertDontSee('R$ 0,99')->assertSee('R$ 3,49');
});
