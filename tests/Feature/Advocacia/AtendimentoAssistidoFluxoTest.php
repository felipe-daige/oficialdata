<?php

use App\Models\Certidao;
use App\Models\CertidaoPedido;
use App\Models\ConsultaResultado;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\Fontes\Advocacia\CertidaoFlorestalMgFonte;
use App\Support\CertidaoBadge;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * O CAMINHO REAL do atendimento assistido — o que a UTAM vai percorrer quando comprar a Certidão de
 * Regularidade Florestal do IEF.
 *
 * A fonte é a primeira cuja etapa 1 é humana: não há endpoint, o requerimento é protocolado no SEI
 * e a origem responde em até 30 dias (art. 12 da Portaria IEF 114/2017). Isso põe o produto num
 * regime que nenhuma outra fonte tinha — semanas entre a compra e a entrega, com uma pessoa no meio
 * —, e cada teste aqui trava um jeito específico de o cliente ficar sem documento ou sem dinheiro.
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_florestal_mg']);
    config()->set('advocacia.florestal_mg.dae_ufemg', 6.873962);
    config()->set('advocacia.florestal_mg.ufemg_valor', 5.7899);
    config()->set('advocacia.florestal_mg.margem_piso_reais', 40.0);
    config()->set('advocacia.florestal_mg.prazo_dias', 30);
    Storage::fake('local');
});

/** O card da certidão florestal como a tela o monta (`blocos()` devolve LISTA, não mapa). */
function blocoFlorestal(ConsultaResultado $resultado): array
{
    foreach (app(\App\Services\Consultas\ResultadoDetalhePresenter::class)->blocos($resultado) as $bloco) {
        if (($bloco['chave'] ?? null) === 'certidao_florestal_mg') {
            return $bloco;
        }
    }

    return [];
}

/** Pedido do jeito que o motor o cria: pago, aceito, aguardando o documento. */
function pedidoAssistido(array $extra = []): CertidaoPedido
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ConsultaResultado::create([
        'consulta_lote_id' => $loteId,
        'participante_id' => $participanteId,
        'user_id' => $userId,
        'resultado_dados' => ['certidao_florestal_mg' => [
            'status' => CertidaoBadge::STATUS_EM_ANDAMENTO,
            'status_consulta' => 'EM_EMISSAO',
            'mensagem' => 'Pedido recebido. A Certidão de Regularidade Florestal é emitida pelo IEF em até 30 dias.',
        ]],
    ]);

    return CertidaoPedido::create(array_merge([
        'user_id' => $userId,
        'participante_id' => $participanteId,
        'alvo_tipo' => 'participante',
        'alvo_documento' => '19131243000197',
        'tipo' => 'certidao_florestal_mg',
        'entrega' => CertidaoPedido::ENTREGA_EMAIL,
        'slug_obter' => null,
        'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['orgao' => 'ief_mg', 'documento' => '19131243000197', 'protocolo' => 'AS-01J'],
        'alvo_contexto' => ['preco' => ['total' => 79.80]],
        'tentativas' => 0,
        'consulta_lote_id' => $loteId,
        'solicitado_em' => now()->subDays(30),
        'proxima_verificacao_em' => now()->subMinute(),
    ], $extra));
}

test('🔴 prazo estourado: o card do cliente PARA de prometer o documento', function () {
    // O guard de `marcarBlocoComoFalho` era `instanceof FonteDuasEtapas` — e `FonteEntregaEmail`
    // NÃO estende aquela interface. As fontes de prazo mais longo, justamente as que mais expiram,
    // eram as únicas que não tinham o card corrigido: o dinheiro voltava, e a tela seguia dizendo
    // "Aguardando emissão" para sempre, com uma promessa de entrega numa data já vencida.
    $pedido = pedidoAssistido();

    app(CertidaoPedidoService::class)->verificar($pedido);

    $bloco = ConsultaResultado::where('consulta_lote_id', $pedido->consulta_lote_id)
        ->first()->resultado_dados['certidao_florestal_mg'];

    expect($pedido->fresh()->estado)->toBe(CertidaoPedido::FALHOU)
        ->and($bloco['status_consulta'])->toBe('INDISPONIVEL')
        ->and($bloco['mensagem'])->toContain('já voltou integralmente para o seu saldo');
});

test('💰 o estorno devolve o que o cliente PAGOU, não o preço de vitrine', function () {
    // O preço da fonte é repasse + margem por tier. O estorno lê o valor congelado no pedido; sem
    // ele cairia no catálogo, que sem alvo devolve a margem mais CARA da escada — e o cliente de
    // tier barato receberia de volta mais do que pagou, calado.
    $pedido = pedidoAssistido(['alvo_contexto' => ['preco' => ['total' => 61.30]]]);

    app(CertidaoPedidoService::class)->verificar($pedido);

    $estorno = SaldoTransacao::where('source_type', CertidaoPedido::class)
        ->where('source_id', $pedido->id)->where('type', 'consulta_refund')->first();

    expect((float) $estorno->amount)->toBe(61.30);
});

test('💰 o preço pago é CONGELADO no pedido no momento da compra', function () {
    $fonte = new CertidaoFlorestalMgFonte;
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    $pedido = app(CertidaoPedidoService::class)->criarEmail(
        $fonte,
        ['documento' => '19131243000197', 'uf' => 'MG'],
        ['status' => CertidaoBadge::STATUS_EM_ANDAMENTO, 'protocolo_interno' => 'AS-XYZ'],
        $userId,
        'participante',
        $participanteId,
        '19131243000197',
        $loteId,
    );

    expect($pedido->alvo_contexto['preco']['total'])->toBe($fonte->precoPara(['documento' => '19131243000197', 'uf' => 'MG']));
});

test('📬 cada pedido nasce com o SEU endereço de e-mail, que é a chave do ingestor', function () {
    // É o endereço que o operador digita no requerimento do SEI. Sem ele, a fila não tinha o que
    // mostrar e o ingestor só sabia casar por texto — com dois pedidos do mesmo alvo, no chute.
    config()->set('advocacia.catchall_pedidos', true);
    $fonte = new CertidaoFlorestalMgFonte;
    $alvo = ['documento' => '19131243000197', 'uf' => 'MG'];

    $um = $fonte->correlacaoEmail($alvo, ['protocolo_interno' => 'AS-1']);
    $dois = $fonte->correlacaoEmail($alvo, ['protocolo_interno' => 'AS-2']);

    expect($um['email_envio'])->toContain('@')
        ->and(\App\Support\EmailPedidoCertidao::ehSubEndereco($um['email_envio']))->toBeTrue()
        ->and($um['email_envio'])->not->toBe($dois['email_envio']);
});

test('⏱️ protocolar reinicia o relógio — o prazo do órgão conta do requerimento', function () {
    // Entre a compra e o protocolo há a fila do operador. Sem reiniciar, um pedido protocolado no
    // 10º dia teria 20, não 30 — e falharia com a origem ainda dentro do prazo dela.
    $admin = User::factory()->create(['is_admin' => true]);
    $pedido = pedidoAssistido(['proxima_verificacao_em' => now()->addDay()]);

    $this->actingAs($admin)
        ->post(route('app.admin.atendimento-assistido.protocolar', $pedido), [
            'protocolo' => '2090.01.0001234/2026-11',
        ])->assertRedirect();

    $pedido->refresh();

    expect($pedido->correlacao['protocolo'])->toBe('2090.01.0001234/2026-11')
        ->and($pedido->proxima_verificacao_em->greaterThan(now()->addDays(29)))->toBeTrue()
        ->and($pedido->estado)->toBe(CertidaoPedido::SOLICITADA);
});

test('📄 documento que chega DEPOIS do prazo ainda é entregue, e sem recobrar', function () {
    // O requerimento continua vivo no órgão depois de o prazo estourar, e a DAE já foi paga do
    // nosso bolso. Recusar a entrega aqui deixaria o operador com o PDF na mão e nenhuma porta.
    $admin = User::factory()->create(['is_admin' => true]);
    $pedido = pedidoAssistido();

    app(CertidaoPedidoService::class)->verificar($pedido);
    expect($pedido->fresh()->estado)->toBe(CertidaoPedido::FALHOU);

    $saldoAntes = SaldoTransacao::count();

    $this->actingAs($admin)
        ->post(route('app.admin.atendimento-assistido.entregar', $pedido), [
            'status' => 'Negativa',
            'certidao_codigo' => 'CRF-2026-0001',
            'arquivo' => UploadedFile::fake()->create('certidao.pdf', 12, 'application/pdf'),
        ])->assertRedirect();

    $pedido->refresh();

    expect($pedido->estado)->toBe(CertidaoPedido::BAIXADA)
        ->and($pedido->entregue_apos_estorno_em)->not->toBeNull()
        // Nenhuma cobrança nova: o cliente leu que o valor voltou, e cobrar depois disso é pior
        // que o prejuízo.
        ->and(SaldoTransacao::count())->toBe($saldoAntes)
        ->and(Certidao::where('tipo', 'certidao_florestal_mg')->exists())->toBeTrue();
});

test('📅 sem data digitada, a validade cai na regra do art. 13 — 120 dias', function () {
    // O campo "válida até" é opcional na tela. Sem fallback, o documento entrava no registro sem
    // validade — e sem validade não há alerta de vencimento, que é metade do que se compra.
    $admin = User::factory()->create(['is_admin' => true]);
    $pedido = pedidoAssistido(['proxima_verificacao_em' => now()->addDays(20)]);

    $this->actingAs($admin)
        ->post(route('app.admin.atendimento-assistido.entregar', $pedido), [
            'status' => 'Positiva com efeitos de negativa',
            'arquivo' => UploadedFile::fake()->create('certidao.pdf', 12, 'application/pdf'),
        ])->assertRedirect();

    $certidao = Certidao::where('tipo', 'certidao_florestal_mg')->first();

    expect($certidao->valida_ate->toDateString())->toBe(now()->startOfDay()->addDays(120)->toDateString())
        ->and($certidao->validade_origem)->toBe('regra_orgao')
        // "Positiva com efeitos de negativa" é REGULAR: reduzi-la a positiva marcaria como devedor
        // quem está em dia (art. 5º da portaria).
        ->and($certidao->status)->toBe('Positiva com efeitos de negativa');
});

test('📦 PDF maior que o teto do arquivador é RECUSADO na porta, não entregue vazio', function () {
    // O formulário aceitava 20 MB e o arquivador corta em 10: o arquivamento devolvia null e o
    // pedido concluía assim mesmo — cliente avisado de que a certidão ficou pronta, e nenhum
    // arquivo em Meus Arquivos. Certidão escaneada passa dos 10 MB sem esforço.
    $admin = User::factory()->create(['is_admin' => true]);
    $pedido = pedidoAssistido(['proxima_verificacao_em' => now()->addDays(10)]);

    $this->actingAs($admin)
        ->post(route('app.admin.atendimento-assistido.entregar', $pedido), [
            'status' => 'Negativa',
            'arquivo' => UploadedFile::fake()->create('gigante.pdf', 12 * 1024, 'application/pdf'),
        ])
        ->assertSessionHasErrors('arquivo');

    expect($pedido->fresh()->estado)->toBe(CertidaoPedido::SOLICITADA)
        ->and(Certidao::where('tipo', 'certidao_florestal_mg')->exists())->toBeFalse();
});

test('🔴 o bloco sai marcado EM_EMISSAO — é o que liga o painel e impede o "Sucesso" verde', function () {
    // Sem este campo a fonte quebrava calado em dois lugares: o card não ganhava painel nenhum (o
    // gate de `blocos()` lê daqui) e o lote se carimbava "Sucesso" sobre uma certidão que só existe
    // daqui a 30 dias — mandando o cliente procurar um download que não está lá.
    $bloco = (new CertidaoFlorestalMgFonte)->normalizar(
        ['data' => [['protocolo_interno' => 'AS-1']]],
        'sucesso',
    )['certidao_florestal_mg'];

    expect($bloco['status_consulta'])->toBe('EM_EMISSAO')
        ->and($bloco['status'])->toBe(CertidaoBadge::STATUS_EM_ANDAMENTO);

    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $r = ConsultaResultado::create([
        'consulta_lote_id' => $loteId, 'participante_id' => $participanteId, 'user_id' => $userId,
        'resultado_dados' => ['certidao_florestal_mg' => $bloco],
    ]);

    expect($r->temDocumentoEmEmissao())->toBeTrue();
});

test('⏳ card de pedido ANTIGO (sem status_consulta) também ganha o painel', function () {
    // Quem já estava esperando quando o painel entrou não pode ficar com o card mudo até o fim: o
    // badge "Em andamento" é a segunda porta do gate, para os blocos já persistidos.
    $pedido = pedidoAssistido(['proxima_verificacao_em' => now()->addDays(20)]);
    $resultado = ConsultaResultado::where('consulta_lote_id', $pedido->consulta_lote_id)->first();

    $dados = $resultado->resultado_dados;
    unset($dados['certidao_florestal_mg']['status_consulta']);
    $resultado->update(['resultado_dados' => $dados]);

    expect(blocoFlorestal($resultado->fresh())['acompanhamento'] ?? null)->not->toBeNull();
});

test('⏳ o card do cliente mostra PRAZO e barra, não um "aguardando" mudo', function () {
    // O banner original dizia "Pedido em andamento — aguardando emissão" e mais nada, num pedido de
    // 30 DIAS. Espera cega em prazo longo é a que mais gera abandono e ticket: sem horizonte, quem
    // pagou conclui que travou e pede de novo. Agora o card responde "até quando" com data.
    $pedido = pedidoAssistido([
        'solicitado_em' => now()->subDays(6),
        'proxima_verificacao_em' => now()->addDays(24),
        'correlacao' => [
            'orgao' => 'ief_mg',
            'documento' => '19131243000197',
            'protocolo' => '2090.01.0001234/2026-11',
            'protocolado_em' => now()->subDays(4)->toIso8601String(),
        ],
    ]);

    $resultado = ConsultaResultado::where('consulta_lote_id', $pedido->consulta_lote_id)->first();
    $painel = blocoFlorestal($resultado)['acompanhamento'] ?? null;
    expect($painel)->not->toBeNull();

    $etapas = collect($painel['linha'])->pluck('label')->all();

    // 🔴 No fuso de SÃO PAULO, não em UTC. O presenter faz `setTimezone('America/Sao_Paulo')`
    // (é a convenção do projeto: Laravel guarda em UTC e exibe em BRT — ver `HoraBr`), e comparar
    // contra `now()` cru deixava o teste VERMELHO toda noite entre 21h e meia-noite, quando as duas
    // datas divergem. Falso vermelho achado em 2026-09-14, às 22h01 BRT.
    expect($painel['previsao_label'])->toBe(now()->addDays(24)->setTimezone('America/Sao_Paulo')->format('d/m/Y'))
        // 6 dias de 30 corridos: a barra tem de sair do zero e não estar cheia.
        ->and($painel['progresso'])->toBeGreaterThan(10)
        ->and($painel['progresso'])->toBeLessThan(30)
        ->and($painel['prazo_vencido'])->toBeFalse()
        // O protocolo do SEI vira marco — é o que prova que alguém agiu, e é dele que o prazo corre.
        ->and($etapas)->toContain('Pedido recebido')
        ->and($etapas)->toContain('Protocolado no IEF-MG')
        ->and($etapas)->toContain('Prazo do IEF-MG')
        ->and($painel['protocolo'])->toBe('2090.01.0001234/2026-11')
        // Origem sem balcão não anuncia expediente: "fechado" faria esperar o dia amanhecer por uma
        // caixa de e-mail.
        ->and($painel['expediente_label'])->toBe('');

    // Prazo e devolução são o MESMO instante nesta trilha — uma etapa só, não duas com a mesma data.
    expect(collect($painel['linha'])->where('label', 'Prazo do IEF-MG')->first()['nota'])
        ->toContain('volta ao seu saldo');
});

test('⏳ sem protocolo ainda, a trilha não inventa a etapa do órgão', function () {
    $pedido = pedidoAssistido([
        'solicitado_em' => now()->subDay(),
        'proxima_verificacao_em' => now()->addDays(29),
        'correlacao' => ['orgao' => 'ief_mg', 'documento' => '19131243000197', 'protocolo' => 'AS-01J'],
    ]);

    $resultado = ConsultaResultado::where('consulta_lote_id', $pedido->consulta_lote_id)->first();
    $painel = blocoFlorestal($resultado)['acompanhamento'] ?? [];

    expect(collect($painel['linha'])->pluck('label')->all())->not->toContain('Protocolado no IEF-MG')
        // `AS-…` é o número da NOSSA fila, não do órgão: exibi-lo como protocolo faria o cliente
        // citá-lo num balcão que nunca ouviu falar dele.
        ->and($painel['protocolo'])->toBeNull();
});

test('🖥️ a fila do operador renderiza, e mostra o pedido expirado com formulário de entrega', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $pedido = pedidoAssistido();
    app(CertidaoPedidoService::class)->verificar($pedido);

    $this->actingAs($admin)
        ->get(route('app.admin.index', ['fila' => 'assistido', 'detalhes' => 1]))
        ->assertOk()
        ->assertSee('Prazo vencido')
        ->assertSee('Entregar documento');
});
