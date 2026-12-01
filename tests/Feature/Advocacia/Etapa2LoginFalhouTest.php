<?php

use App\Models\CertidaoPedido;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

/**
 * REGRESSÃO do pedido #8 (lote 303, 2026-08-12, 22h37).
 *
 * O `certid/download` devolveu:
 *
 *   code 608 · erro_participante · "Não foi possível realizar o login."
 *
 * Instabilidade pontual do portal, não horário — ele logou, protocolou e entregou PDF às 21h06,
 * 21h09, 19h48 e 05h16 nos dias vizinhos. Ou seja: isto pode acontecer a QUALQUER hora.
 *
 * O motor classificou como falha DETERMINÍSTICA ("re-tentar dá o mesmo erro e fatura"), encerrou o
 * pedido e estornou R$ 98,00 ao cliente. Só que o protocolo `P26080508027D` continuava vivo no
 * cartório, a certidão seria emitida e o **emolumento de R$ 76,98 já estava gasto e não é
 * estornável**. Resultado: prejuízo nosso e um documento pago que ninguém iria buscar — não existe
 * `certid/lista` para reencontrá-lo.
 *
 * Login que falha fala da NOSSA SESSÃO, não do documento.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    // A conferência de cartório só roda no expediente da origem (`ExpedienteCartorio`): fora dele
    // o pedido é reagendado sem chamada. O CI roda de madrugada; o relógio fica num dia útil às 14h.
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-03 14:00', 'America/Sao_Paulo'));
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.base_url', 'https://api.infosimples.com/api/v2/consultas');
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('consultas.registradores.login', 'conta@exemplo.com');
    config()->set('consultas.registradores.senha', 'segredo');
});

function pedidoAberto(User $user): CertidaoPedido
{
    return CertidaoPedido::create([
        'user_id' => $user->id,
        'cliente_id' => donoTeste($user->id),
        'alvo_tipo' => 'cliente',
        'alvo_documento' => '44227304873',
        'tipo' => 'registradores_certidao',
        'slug_obter' => 'registradores/certid/download',
        'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['numero_pedido' => 'P26080508027D'],
        'tentativas' => 0,
        'solicitado_em' => now()->subHours(4),
        'proxima_verificacao_em' => now()->subMinute(),
    ]);
}

function responderEtapa2(array $payload): void
{
    Http::fake(['api.infosimples.com/*' => Http::response($payload, 200)]);
}

it('login recusado NÃO mata o pedido nem estorna — o emolumento já foi gasto', function () {
    $user = User::factory()->create();
    $pedido = pedidoAberto($user);
    $saldoAntes = SaldoTransacao::where('user_id', $user->id)->count();

    // Forma EXATA medida em produção às 22h37.
    responderEtapa2([
        'code' => 608,
        'code_message' => 'Os parâmetros foram recusados pelo site ou aplicativo de origem que processou esta consulta.',
        'header' => ['billable' => true, 'price' => '0.2'],
        'errors' => ['Não foi possível realizar o login. Caso os dados informados estejam corretos e ainda assim o login não é feito, entre em contato com suporte@infosimples.com.br.'],
        'data' => [],
    ]);

    app(CertidaoPedidoService::class)->verificar($pedido);
    $pedido->refresh();

    expect($pedido->estado)->not->toBe(CertidaoPedido::FALHOU)
        ->and($pedido->concluido_em)->toBeNull()
        // Continua agendado: alguém ainda vai buscar o documento que já foi pago.
        ->and($pedido->proxima_verificacao_em)->not->toBeNull();

    // E ninguém foi estornado: o dinheiro do cliente comprou um documento que existe.
    expect(SaldoTransacao::where('user_id', $user->id)->count())->toBe($saldoAntes);
});

it('parâmetro realmente recusado continua sendo falha terminal', function () {
    $user = User::factory()->create();
    $pedido = pedidoAberto($user);

    // Mesmo código 608, outra causa: aqui repetir dá o mesmo erro E fatura de novo.
    responderEtapa2([
        'code' => 608,
        'code_message' => 'Os parâmetros foram recusados pelo site ou aplicativo de origem que processou esta consulta.',
        'header' => ['billable' => true, 'price' => '0.2'],
        'errors' => ['Apenas os tipos de certidão Matricula - Inteiro Teor, Transcricao são aceitos.'],
        'data' => [],
    ]);

    app(CertidaoPedidoService::class)->verificar($pedido);

    expect($pedido->refresh()->estado)->toBe(CertidaoPedido::FALHOU);
});

it('quando o pedido morre, a TELA para de prometer o documento', function () {
    // 🔴 `falhar()` estornava e marcava o pedido, mas nunca reescrevia o bloco do lote — só
    // `concluir()` fazia isso, e esse caminho não passa por aqui. O `status_consulta` ficava
    // `EM_EMISSAO` para sempre: semanas depois o cliente reabria a página e lia "Aguardando
    // emissão", com a linha do tempo prometendo "Devolvemos o valor" numa data futura sobre
    // dinheiro que já tinha voltado. Sem marco futuro nenhum, o painel ainda recarregava sozinho.
    $user = User::factory()->create();
    $pedido = pedidoAberto($user);

    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => (\App\Models\MonitoramentoPlano::porCodigo('gratuito') ?? \App\Models\MonitoramentoPlano::firstOrFail())->id,
        'status' => \App\Models\ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 98,
        'tab_id' => 'tab-falha',
    ]);

    $resultado = \App\Models\ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $pedido->cliente_id,
        'status' => \App\Models\ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'consultas_realizadas' => ['registradores_certidao'],
            'registradores_certidao' => [
                'status_consulta' => 'EM_EMISSAO',
                'identificadores' => ['numero_pedido' => 'P26080508027D'],
                'previsao_entrega_em' => now()->addHours(4)->toIso8601String(),
            ],
        ],
        'consultado_em' => now(),
    ]);

    $pedido->update(['consulta_lote_id' => $lote->id, 'tentativas' => 99]);

    // Erro determinístico: o motor desiste, estorna e encerra.
    responderEtapa2([
        'code' => 606,
        'code_message' => 'Parâmetros obrigatórios não foram enviados.',
        'header' => ['billable' => true, 'price' => '0.2'],
        'errors' => ["O parâmetro 'numero_pedido' deve estar preenchido."],
        'data' => [],
    ]);

    app(CertidaoPedidoService::class)->verificar($pedido);

    expect($pedido->refresh()->estado)->toBe(CertidaoPedido::FALHOU);

    $bloco = ((array) $resultado->refresh()->resultado_dados)['registradores_certidao'];

    expect($bloco['status_consulta'])->not->toBe('EM_EMISSAO')
        ->and($bloco['status_consulta'])->toBe('INDISPONIVEL')
        // E diz ao cliente, em português, que o dinheiro já voltou.
        ->and($bloco['mensagem'])->toContain('já voltou integralmente para o seu saldo')
        // O protocolo continua à vista: é por ele que se reconcilia um emolumento gasto.
        ->and($bloco['identificadores']['numero_pedido'])->toBe('P26080508027D');
});

it('a fonte sabe separar erro da nossa sessão de erro do pedido', function () {
    $fonte = new RegistradoresCertidaoFonte;

    expect($fonte)->toBeInstanceOf(\App\Services\Consultas\Contracts\FonteEtapa2FalhaTransitoria::class);

    expect($fonte->etapa2FalhaTransitoria(['errors' => ['Não foi possível realizar o login.']]))->toBeTrue()
        ->and($fonte->etapa2FalhaTransitoria(['errors' => ['Site indisponível no momento.']]))->toBeTrue()
        ->and($fonte->etapa2FalhaTransitoria(['errors' => ['Sistema em manutenção.']]))->toBeTrue()
        ->and($fonte->etapa2FalhaTransitoria(['errors' => ['Sessão expirada.']]))->toBeTrue()
        // O que fala do PEDIDO segue terminal.
        ->and($fonte->etapa2FalhaTransitoria(['errors' => ["O parâmetro 'numero_pedido' deve estar preenchido."]]))->toBeFalse()
        ->and($fonte->etapa2FalhaTransitoria(['errors' => ['Pedido não localizado.']]))->toBeFalse()
        ->and($fonte->etapa2FalhaTransitoria([]))->toBeFalse()
        // 🔴 Credencial errada NÃO melhora com o tempo: insistir só queima conferência paga.
        ->and($fonte->etapa2FalhaTransitoria(['errors' => ['Usuário ou senha inválida.']]))->toBeFalse();
});

it('TODA fonte de 2 etapas pesquisada por conferência tem a regra — não só a que quebrou', function () {
    // O defeito apareceu na certidão, mas é do desenho: qualquer uma delas morreria num login
    // falho, encerrando um pedido pago e estornando o cliente com o ato da origem já cobrado.
    $registry = app(\App\Services\Consultas\FonteRegistry::class);

    foreach (['registradores_matricula', 'registradores_certidao', 'certidao_tjsp', 'certidao_tjsc', 'certidao_tjms'] as $chave) {
        expect($registry->get($chave))
            ->toBeInstanceOf(\App\Services\Consultas\Contracts\FonteEtapa2FalhaTransitoria::class, $chave);
    }
});

/**
 * Lote #774 (2026-09-25): o `matric/download` entrou no ledger com `consulta_lote_id` nulo, e a
 * Trilha de consultas — que soma custo por lote — não mostrava a conferência da etapa 2.
 */
it('a conferência da etapa 2 grava o custo no ledger COM o lote do pedido', function () {
    $user = User::factory()->create();
    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 98.0, 'fontes_selecionadas' => ['registradores_certidao'],
    ]);
    $pedido = pedidoAberto($user);
    $pedido->update(['consulta_lote_id' => $lote->id]);

    responderEtapa2([
        'code' => 608,
        'header' => ['billable' => true, 'price' => '0.2'],
        'errors' => ['Não foi possível realizar o login.'],
        'data' => [],
    ]);

    app(CertidaoPedidoService::class)->verificar($pedido);

    expect(\App\Models\ProvedorCusto::where('slug', 'registradores/certid/download')->sole()->consulta_lote_id)
        ->toBe($lote->id);
});
