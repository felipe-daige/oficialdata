<?php

use App\Models\FichaPedido;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Notifications\Ficha\RelatorioFichaProntoNotification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function retencaoPedido(string $status, $criado, array $s = []): FichaPedido
{
    $p = FichaPedido::create($s + ['token' => Str::random(40), 'produto' => 'posso-comprar', 'user_id' => User::factory()->create(['origem_cadastro' => 'ficha'])->id, 'status' => $status, 'valor' => 173.10,
        'dados' => ['imovel' => ['matricula' => '555', 'municipio' => 'Campinas', 'uf' => 'SP'], 'iptu_inscricao' => '123',
            'vendedores' => [['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'nascimento' => '1970-01-01']]]]);
    FichaPedido::whereKey($p->id)->update(['created_at' => $criado]);

    return $p;
}

function retencaoRelatorio(FichaPedido $p, ?string $arquivo, ?string $expira): void
{
    $r = RelatorioPedido::create(['user_id' => $p->user_id, 'tipo' => 'imovel', 'documento' => '11144477735', 'tipo_pessoa' => 'PF', 'finalidade' => 'x', 'status' => RelatorioPedido::STATUS_PRONTO,
        'arquivo_path' => $arquivo, 'composicao' => $expira === null ? [] : ['retencao' => ['expira_em' => $expira]]]);
    $p->update(['relatorio_pedido_id' => $r->id]);
}

it('apaga os dados do vendedor depois de 6 meses, guarda o resto e roda de novo sem efeito', function (string $status) {
    $p = retencaoPedido($status, now()->subMonthsNoOverflow(6)->subMinute());
    $this->artisan('ficha:apagar-dados-vencidos')->assertSuccessful()->expectsOutputToContain('1 pedido');
    $this->artisan('ficha:apagar-dados-vencidos')->assertSuccessful()->expectsOutputToContain('0 pedido');
    $p->refresh();

    $cru = (string) json_encode($p->getAttributes());
    expect($cru)->not->toContain('11144477735')->not->toContain('MARIA')->not->toContain('1970')
        ->and($p->dados['imovel']['matricula'])->toBe('555')->and($p->valor)->toBe(173.1)->and($p->status)->toBe($status);
})->with([FichaPedido::PRONTO, FichaPedido::EXPIRADO, FichaPedido::ATENCAO]);

it('na Busca de bens apaga a pessoa pesquisada e a finalidade', function () {
    $p = retencaoPedido(FichaPedido::PRONTO, now()->subMonths(7));
    $p->update(['produto' => 'imoveis-da-pessoa', 'dados' => ['tipo' => 'bens', 'ufs' => ['SP'], 'pessoa' => ['documento' => '11144477735', 'nome' => 'MARIA', 'finalidade' => 'inventário']]]);
    $this->artisan('ficha:apagar-dados-vencidos')->assertSuccessful();

    expect((string) json_encode($p->fresh()->getAttributes()))->not->toContain('11144477735')->not->toContain('MARIA')->not->toContain('inventário')
        ->and($p->fresh()->dados['ufs'])->toBe(['SP']);
});

it('não apaga antes do prazo nem pedido que ainda está em andamento', function (string $status, int $dias) {
    $p = retencaoPedido($status, now()->subMonthsNoOverflow(6)->addDays($dias));
    $this->artisan('ficha:apagar-dados-vencidos')->assertSuccessful();

    expect(data_get($p->fresh()->dados, 'vendedores.0.documento'))->toBe('11144477735');
})->with([[FichaPedido::PRONTO, 1], [FichaPedido::EM_PRODUCAO, -30], [FichaPedido::AGUARDANDO_PAGAMENTO, -30]]);

it('apaga mesmo com a Ficha desligada, e sem a tabela não quebra', function () {
    config(['app.ficha_url' => '', 'app.ficha_compra' => false]);
    $p = retencaoPedido(FichaPedido::PRONTO, now()->subMonths(7));
    $this->artisan('ficha:apagar-dados-vencidos')->assertSuccessful();
    expect($p->fresh()->dados)->not->toHaveKey('vendedores');

    Schema::drop('ficha_pessoa_pedidos'); // depende de ficha_pedidos (página Pessoas, 15/12/2026)
    Schema::drop('ficha_pedidos');
    $this->artisan('ficha:apagar-dados-vencidos')->assertSuccessful();
});

it('roda todo dia', function () {
    $eventos = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())->filter(fn ($e) => str_contains((string) $e->command, 'ficha:apagar-dados-vencidos'));

    expect($eventos)->toHaveCount(1)->and($eventos->first()->expression)->toBe('40 3 * * *');
});

it('a página do pedido diz até quando o PDF fica e, depois, que foi apagado', function () {
    Storage::fake('local');
    Storage::disk('local')->put('arquivos/1/a.pdf', '%PDF');
    $p = retencaoPedido(FichaPedido::PRONTO, now());
    retencaoRelatorio($p, 'arquivos/1/a.pdf', '2027-06-01T12:00:00+00:00');
    $url = 'https://fichadoimovel.com.br/pedidos/'.$p->token;
    $this->get($url)->assertOk()->assertSee('Baixar o PDF')->assertSee('01/06/2027');

    $p->relatorio->update(['arquivo_path' => null]);
    $this->get($url)->assertOk()->assertDontSee('Baixar o PDF')->assertSee('foi apagado');
});

it('PDF sem prazo registrado não inventa data', function () {
    Storage::fake('local');
    Storage::disk('local')->put('arquivos/1/a.pdf', '%PDF');
    $p = retencaoPedido(FichaPedido::PRONTO, now());
    retencaoRelatorio($p, 'arquivos/1/a.pdf', null);
    $this->get('https://fichadoimovel.com.br/pedidos/'.$p->token)->assertOk()->assertSee('Baixar o PDF')->assertDontSee('Disponível até');
});

it('o e-mail de pronto avisa o prazo', function () {
    $p = retencaoPedido(FichaPedido::PRONTO, now());

    expect((new RelatorioFichaProntoNotification($p))->toMail($p->user)->viewData['texto'])->toContain('6 meses')->not->toContain('—');
});

it('na certidão por tipo apaga os campos, que podem ter CPF e nome de terceiros, e guarda o cartório', function () {
    $p = retencaoPedido(FichaPedido::PRONTO, now()->subMonths(7), ['produto' => 'documento-certidao-propriedade',
        'dados' => ['tipo' => 'documento', 'documento' => 'certidao-propriedade', 'certidao' => ['chave' => 'registradores_certidao_propriedade', 'uf' => 'SP',
            'municipio' => 'São Paulo', 'cartorio' => 1, 'pedido_por' => '6', 'campos' => ['tipo_pessoa' => 'PF', 'nome' => 'MARIA', 'documento' => '11144477735']]]]);

    $this->artisan('ficha:apagar-dados-vencidos')->assertSuccessful();

    $d = $p->fresh()->dados;
    expect($d['certidao'])->not->toHaveKey('campos')->and($d['certidao']['cartorio'])->toBe(1)->and($d['certidao']['chave'])->toBe('registradores_certidao_propriedade');
});

it('retenção apaga pessoa e fiador depois de 6 meses', function () {
    $p = retencaoPedido(FichaPedido::PRONTO, now()->subMonths(7));
    $p->update(['produto' => 'posso-alugar', 'dados' => ['tipo' => 'locacao', 'uf' => 'MS', 'aluguel' => 2500.0, 'aceite' => true,
        'pessoa' => ['documento' => '52998224725', 'nome' => 'PEDRO INQUILINO', 'finalidade' => 'locação'],
        'fiador' => ['documento' => '11144477735', 'nome' => 'JOAO FIADOR', 'nascimento' => '1970-01-01', 'imovel' => ['matricula' => '555', 'uf' => 'MS']],
        'motor' => ['resultado' => ['semaforo' => 'amarelo', 'gatilhos' => [['texto' => 'PEDRO INQUILINO: 1 protesto']],
            'fiador' => ['cor' => 'verde', 'gatilhos' => [['texto' => 'JOAO FIADOR também é dono']]]]]]]);
    $this->artisan('ficha:apagar-dados-vencidos')->assertSuccessful()->expectsOutputToContain('1 pedido');

    $cru = (string) json_encode($p->fresh()->getAttributes());
    expect($cru)->not->toContain('52998224725')->not->toContain('PEDRO')->not->toContain('11144477735')->not->toContain('JOAO')->not->toContain('1970')
        ->and($p->fresh()->dados['uf'])->toBe('MS')->and($p->fresh()->dados['motor']['resultado']['semaforo'])->toBe('amarelo')
        ->and($p->fresh()->dados['motor']['resultado']['fiador']['cor'])->toBe('verde');
});

it('na certidão de IPTU apaga o dono do imóvel e guarda a inscrição e a cidade', function () {
    $p = retencaoPedido(FichaPedido::PRONTO, now()->subMonths(7));
    $p->update(['produto' => 'documento-certidao-iptu', 'dados' => ['tipo' => 'documento', 'documento' => 'certidao-iptu',
        'iptu' => ['prefeitura' => 'es:vila-velha', 'inscricao' => '01.02', 'municipio' => 'Vila Velha', 'uf' => 'ES'],
        'proprietario' => ['documento' => '11144477735', 'nome' => 'MARIA DA SILVA']]]);
    $this->artisan('ficha:apagar-dados-vencidos')->assertSuccessful();

    $p->refresh();
    expect((string) json_encode($p->getAttributes()))->not->toContain('11144477735')->not->toContain('MARIA')
        ->and($p->dados['iptu']['inscricao'])->toBe('01.02')->and($p->descricao())->toBe('IPTU, inscrição 01.02, Vila Velha, ES');
});

it('no kit da escritura apaga os vendedores e a lista de documentos, que cita os nomes', function () {
    $p = retencaoPedido(FichaPedido::PRONTO, now()->subMonthsNoOverflow(7), ['produto' => 'kit-da-escritura']);
    $p->update(['dados' => array_merge((array) $p->dados, ['modo' => 'escritura', 'motor' => ['etapa' => 'montagem', 'resultado' => ['paginas' => 9,
        'documentos' => [['chave' => 'cndt', 'documento' => 'Certidão trabalhista (CNDT)', 'pessoa' => 'MARIA DA SILVA', 'emitida' => true]]]]])]);

    $this->artisan('ficha:apagar-dados-vencidos')->assertSuccessful()->expectsOutputToContain('1 pedido');
    $p->refresh();
    expect((string) json_encode($p->getAttributes()))->not->toContain('MARIA')
        ->and($p->dados['motor']['resultado']['paginas'])->toBe(9);
});

/* Página Pessoas (15/12/2026): o pedido vencido apaga também quem a API devolveu; a pessoa segue a guarda da conta. */

it('o pedido vencido apaga as pessoas e os processos dos ônus que a API devolveu, também os do fiador', function () {
    $p = retencaoPedido(FichaPedido::PRONTO, now()->subMonths(7));
    $pessoa = ['documento' => '52998224725', 'nome' => 'PEDRO LIMA', 'papel' => 'co_dono', 'fontes' => []];
    $onus = ['numero' => '00012345620198120001', 'partes' => ['BANCO X', 'PEDRO LIMA']];
    $p->update(['dados' => ['imovel' => ['matricula' => '555'], 'motor' => ['resultado' => ['semaforo' => 'amarelo', 'pessoas' => [$pessoa], 'processos_onus' => [$onus],
        'fiador' => ['cor' => 'verde', 'pessoas' => [$pessoa], 'processos_onus' => [$onus]]]]]]);

    $this->artisan('ficha:apagar-dados-vencidos')->assertSuccessful();

    expect((string) json_encode($p->fresh()->dados))->not->toContain('52998224725')->not->toContain('PEDRO')->not->toContain('BANCO X')
        ->and(data_get($p->fresh()->dados, 'motor.resultado.semaforo'))->toBe('amarelo');
});

function retencaoPessoa(User $conta, $ultimoPedido, $guardarAte = null): App\Models\FichaPessoa
{
    $pedido = FichaPedido::create(['token' => Str::random(40), 'produto' => 'posso-comprar', 'user_id' => $conta->id, 'status' => FichaPedido::PRONTO, 'valor' => 1, 'dados' => []]);
    FichaPedido::whereKey($pedido->id)->update(['created_at' => $ultimoPedido]);
    $pessoa = App\Models\FichaPessoa::create(['user_id' => $conta->id, 'documento' => (string) random_int(10000000000, 99999999999), 'tipo' => 'PF', 'nome' => 'X', 'guardar_ate' => $guardarAte]);
    App\Models\FichaPessoaPedido::create(['ficha_pessoa_id' => $pessoa->id, 'ficha_pedido_id' => $pedido->id, 'papel' => 'vendedor']);

    return $pessoa;
}

it('sem plano, a pessoa fica 6 meses depois do último pedido e depois é apagada', function () {
    $conta = User::factory()->create(['origem_cadastro' => 'ficha']);
    $recente = retencaoPessoa($conta, now()->subMonth());
    $velha = retencaoPessoa($conta, now()->subMonths(8));

    $this->artisan('ficha:apagar-dados-vencidos')->assertSuccessful()->expectsOutputToContain('1 pessoa');

    expect(App\Models\FichaPessoa::find($velha->id))->toBeNull()
        ->and($recente->fresh()->guardar_ate->toDateString())->toBe(now()->subMonth()->addMonthsNoOverflow(6)->toDateString());
});

it('com plano vigente a pessoa fica sem prazo; o plano acabou, ganha 6 meses a partir dali', function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $conta = User::factory()->create(['origem_cadastro' => 'ficha']);
    $plano = App\Models\SubscriptionPlan::where('codigo', 'ficha_imobiliaria')->firstOrFail();
    $sub = App\Models\AccountSubscription::create(['user_id' => $conta->id, 'subscription_plan_id' => $plano->id, 'status' => App\Models\AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal', 'renova_em' => now()->addMonth()]);
    $pessoa = retencaoPessoa($conta, now()->subYears(2), now()->subDay());
    $manual = App\Models\FichaPessoa::create(['user_id' => $conta->id, 'tipo' => 'PF', 'documento' => '11144477735', 'nome' => 'Ana Silva', 'guardar_ate' => now()->subDay()]);
    $manual->created_at = now()->subYear();
    $manual->save();

    $this->artisan('ficha:apagar-dados-vencidos')->assertSuccessful();
    expect($pessoa->fresh()->guardar_ate)->toBeNull();
    expect($manual->fresh()->guardar_ate)->toBeNull();

    $sub->update(['status' => App\Models\AccountSubscription::STATUS_CANCELADA]);
    $this->artisan('ficha:apagar-dados-vencidos')->assertSuccessful();
    expect($pessoa->fresh()->guardar_ate->toDateString())->toBe(now()->addMonthsNoOverflow(6)->toDateString());
});

it('guarda o cadastro sem pedido por seis meses desde a criação', function () {
    $conta = User::factory()->create(['origem_cadastro' => 'ficha']);
    $pessoa = App\Models\FichaPessoa::create(['user_id' => $conta->id, 'tipo' => 'PF', 'documento' => '11144477735', 'nome' => 'Ana Silva']);
    $fim = $pessoa->created_at->addMonthsNoOverflow(6);
    $this->travel(1)->day();
    $this->artisan('ficha:apagar-dados-vencidos')->assertSuccessful();
    $this->assertModelExists($pessoa);
    expect($pessoa->fresh()->guardar_ate->equalTo($fim))->toBeTrue();
    $this->travelTo($fim->addDay());
    $this->artisan('ficha:apagar-dados-vencidos')->assertSuccessful();
    $this->assertModelMissing($pessoa);
});
