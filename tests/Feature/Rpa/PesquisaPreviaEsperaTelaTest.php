<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Models\PesquisaPreviaPedido;
use App\Models\User;
use App\Notifications\PesquisaPreviaProntaNotification;
use App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte;
use App\Services\Consultas\Providers\RpaOnrProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

/**
 * A ESPERA DE TELA da Pesquisa Prévia — e o que acontece quando ela estoura.
 *
 * O defeito de origem (2026-08-19, lote 339): *"não teve a tela de processamento que as outras têm,
 * foi direto pro resultado"*. A fonte aceita o pedido na hora e responde em ~1 min; devolver `retry`
 * na primeira volta fechava o lote em 1 segundo e mandava o cliente para um card vazio de uma
 * consulta que ia ficar pronta.
 *
 * Regra de produto (Felipe): até 3 minutos o cliente fica na tela de processamento; passou disso,
 * vale o caminho das assíncronas — card de acompanhamento com linha do tempo, como a certidão de
 * inteiro teor.
 *
 * O que estes testes protegem é dinheiro, não pixel: os dois desfechos do estouro se separam por
 * QUEM já pagou o quê.
 */
uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('rpa.token', 'tok');
    config()->set('rpa.ativo', true);
    config()->set('rpa.base_url', 'http://rpa:3000');
    config()->set('rpa.onr.permitir_protocolo', true);
    config()->set('rpa.onr.cobertura_por_uf.SP', ['valor' => 7.62]);
    // Espera curta no teste: o comportamento é o mesmo, e 180s de suíte não protege ninguém.
    config()->set('rpa.onr.espera_tela_segundos', 2);
    config()->set('rpa.onr.espera_intervalo_segundos', 1);

    // 🔴 Sem `Queue::fake()` de propósito: ele engole o `dispatchSync` do motor, e o que estes
    // testes medem é justamente o que o job FAZ. Com a fila `sync` dos testes, o job do RPA roda
    // em seguida e para sozinho em `SEM_SALDO` — o portal está mockado e nada é protocolado.
    Http::fake();
});

/** CPF do alvo dos testes, válido — `aplicavelPara` recusa documento inválido antes de tudo. */
const DOC_ALVO = '44227304873';

function pedidoDoAlvo(User $user, int $participanteId, array $attrs): PesquisaPreviaPedido
{
    return PesquisaPreviaPedido::create(array_merge([
        'user_id' => $user->id,
        'conta' => 'principal',
        'documento' => DOC_ALVO,
        'uf' => 'SP',
        'valor_orcado' => 7.62,
        'idempotency_key' => PesquisaPreviaPedido::chaveIdempotencia(
            $user->id, DOC_ALVO, 'SP', 'participante', $participanteId,
        ),
    ], $attrs));
}

function rodarLote(int $loteId, int $participanteId, int $userId, array $precos = ['pesquisa_previa_bens' => 12.19]): void
{
    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['pesquisa_previa_bens'],
        alvo: ['documento' => DOC_ALVO, 'tipo_pessoa' => 'PF', 'uf' => 'SP', 'nome' => 'ALVO'],
        etapas: ['Preparando consulta', 'Pesquisa de matrículas'],
        precosVenda: $precos,
    );
}

function blocoDoLote(int $loteId): array
{
    $dados = (array) ConsultaResultado::where('consulta_lote_id', $loteId)->first()?->resultado_dados;

    return (array) ($dados['pesquisa_previa_bens'] ?? []);
}

/**
 * 🔴 A causa REAL do lote 339, e ela não era a UF (o alvo tinha `uf: MS` gravado no contexto): o
 * `user_id` nunca chegava ao provider, que barrava a consulta ANTES de enfileirar. R$ 27,04
 * debitados, nenhum pedido no ONR, nenhum estorno, lote fechado como `concluido`.
 */
it('o motor injeta usuário e referência no alvo — sem isso a fonte nem chega a pedir', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    rodarLote($loteId, $participanteId, $userId);

    $pedido = PesquisaPreviaPedido::first();

    expect($pedido)->not->toBeNull()
        ->and($pedido->user_id)->toBe($userId)
        ->and($pedido->referencia_tipo)->toBe('participante')
        ->and($pedido->referencia_id)->toBe($participanteId);
});

/** Pré-condição faltando é defeito NOSSO: `fatal` estorna, `erro_participante` fica com o dinheiro. */
it('pedido sem usuário volta como falha estornável, não como culpa do cliente', function () {
    $r = app(RpaOnrProvider::class)->consultar('onr/pesquisa-previa', [
        'documento' => DOC_ALVO, 'uf' => 'SP', 'user_id' => null,
    ]);

    expect($r->status)->toBe('fatal')
        ->and($r->mensagem)->toContain('Nenhum emolumento foi gasto')
        ->and(PesquisaPreviaPedido::count())->toBe(0);
});

/** Resposta dentro do teto: o cliente vê o resultado sair na própria tela de processamento. */
it('resultado que chega dentro da espera sai como consulta normal', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $user = User::find($userId);

    pedidoDoAlvo($user, $participanteId, [
        'estado' => PesquisaPreviaPedido::RESPONDIDO,
        'protocolo' => 'PB260800065387',
        'valor_pago' => 7.62,
        'resultado' => [
            'protocolo' => 'PB260800065387',
            'total_itens' => 2,
            'itens' => [
                ['uf' => 'SP', 'cartorio' => '4º RI SP', 'matricula' => '173267', 'gerou_ocorrencias' => true],
                ['uf' => 'SP', 'cartorio' => 'RI COTIA', 'gerou_ocorrencias' => false],
            ],
        ],
    ]);

    rodarLote($loteId, $participanteId, $userId);

    $bloco = blocoDoLote($loteId);

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['imoveis'][0]['matricula'])->toBe('173267')
        ->and($bloco['status_consulta'])->toBe('SUCESSO');
});

/**
 * 🔴 Estouro COM emolumento pago: o valor FICA e a entrega segue por fora. O card vira
 * acompanhamento — é o mesmo desfecho da certidão de inteiro teor.
 */
it('estourou a espera com pedido pago: card de acompanhamento, cliente não estornado', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $user = User::find($userId);

    pedidoDoAlvo($user, $participanteId, [
        'estado' => PesquisaPreviaPedido::PAGO,
        'protocolo' => 'PB260800065387',
        'pago_em' => now()->subMinute(),
    ]);

    rodarLote($loteId, $participanteId, $userId);

    $bloco = blocoDoLote($loteId);

    expect($bloco['status_consulta'])->toBe('EM_EMISSAO')
        ->and($bloco['identificadores']['numero_pedido'])->toBe('PB260800065387')
        ->and($bloco['previsao_entrega_em'])->not->toBeNull()
        // O preço congelado é o que a entrega tardia devolve se o ONR não responder. Sem ele, o
        // estorno de um pedido encalhado seria zero. `rodarLote()` passa `precosVenda` como
        // fixture fixa (12,19) — não recalcula via `precoPara()`, então é independente da fórmula.
        ->and((float) $bloco['preco_cobrado'])->toBe(12.19)
        ->and($bloco['mensagem'])->toContain('Não peça de novo');

    // Nada reservado para estorno: a consulta foi entregue como "em andamento", não como falha.
    expect((float) Cache::get("consulta_estorno:{$loteId}:participante:{$participanteId}", 0))->toBe(0.0);
});

/**
 * 🔴 O espelho do teste acima, e o que separa os dois é de quem é o dinheiro: sem nada protocolado
 * na origem, esperar não comprou coisa alguma — o valor volta.
 */
it('estourou a espera sem nada protocolado: falha estornável', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $user = User::find($userId);

    // Já tentou e foi recusado (portal em manutenção): não está só esperando a vez.
    $pedido = pedidoDoAlvo($user, $participanteId, [
        'estado' => PesquisaPreviaPedido::ENFILEIRADO,
        'tentativas' => 1,
        'erro' => ['codigo' => 'FONTE_EM_MANUTENCAO', 'mensagem' => 'em manutenção'],
    ]);

    rodarLote($loteId, $participanteId, $userId);

    expect(blocoDoLote($loteId)['status_consulta'] ?? null)->not->toBe('EM_EMISSAO')
        ->and((float) Cache::get("consulta_estorno:{$loteId}:participante:{$participanteId}", 0))
        ->toBe(12.19);

    // Devolveu ao cliente, saiu da fila: senão o pedido reserva caixa e ainda pode ser pago.
    expect($pedido->refresh()->estado)->toBe(PesquisaPreviaPedido::FALHA);
});

/**
 * Sem crédito NOSSO no ONR (Felipe, 11/12/2026): a prévia espera até 24 h, então estourar a espera de tela é
 * acompanhamento, não devolução (EsperaCaixaOnr). Com a espera desligada, devolve como antes.
 */
it('estourou a espera com a prévia esperando crédito nosso no ONR: acompanhamento, sem estorno', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $user = User::find($userId);
    $pedido = pedidoDoAlvo($user, $participanteId, [
        'estado' => PesquisaPreviaPedido::ENFILEIRADO,
        'tentativas' => 3,
        'erro' => ['codigo' => 'SEM_SALDO', 'mensagem' => 'sem saldo'],
    ]);

    rodarLote($loteId, $participanteId, $userId);

    expect(blocoDoLote($loteId)['status_consulta'] ?? null)->toBe('EM_EMISSAO')
        ->and((float) Cache::get("consulta_estorno:{$loteId}:participante:{$participanteId}", 0))->toBe(0.0)
        ->and($pedido->refresh()->estado)->toBe(PesquisaPreviaPedido::ENFILEIRADO);
});

/**
 * 🔴 Vários estados pedidos juntos (Caio: BA, SE, SP e RJ pela API): a conta do ONR faz um de cada
 * vez, e o último esperava a vez além dos 180 s da tela e voltava como ERRO. Esperar a vez não é
 * falha: o card vira acompanhamento, o valor fica, e o pedido segue na fila.
 */
it('estourou a espera com o pedido só esperando a vez na fila: acompanhamento, sem estorno', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $user = User::find($userId);

    $pedido = pedidoDoAlvo($user, $participanteId, ['estado' => PesquisaPreviaPedido::ENFILEIRADO, 'tentativas' => 0]);

    rodarLote($loteId, $participanteId, $userId);

    $bloco = blocoDoLote($loteId);

    expect($bloco['status_consulta'])->toBe('EM_EMISSAO')
        ->and($bloco['pedido_id'])->toBe($pedido->id)
        ->and((float) $bloco['preco_cobrado'])->toBe(12.19)
        ->and($bloco['identificadores']['numero_pedido'])->toBeNull()
        ->and($bloco['mensagem'])->toContain('na fila')
        ->and($bloco['mensagem'])->not->toContain('protocolado')
        ->and((float) Cache::get("consulta_estorno:{$loteId}:participante:{$participanteId}", 0))->toBe(0.0)
        ->and($pedido->refresh()->estado)->toBe(PesquisaPreviaPedido::ENFILEIRADO);
});

/** Duplicata de verdade (mesma UF): erro claro na hora, sem esperar a tela inteira. */
it('pedido encerrado por duplicata responde na hora, com o motivo e estorno', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $user = User::find($userId);
    config()->set('rpa.onr.espera_tela_segundos', 30);

    pedidoDoAlvo($user, $participanteId, [
        'estado' => PesquisaPreviaPedido::FALHA,
        'erro' => ['codigo' => 'DUPLICATA_NA_ORIGEM', 'mensagem' => 'protocolo PB1'],
    ]);
    // A idempotência só reaproveita pedido vivo: um FALHA faria pedido novo. Este teste mede a
    // leitura do desfecho, então o provider lê direto a linha.
    $r = app(RpaOnrProvider::class)->reconferir(['pedido_id' => PesquisaPreviaPedido::first()->id]);

    expect($r->status)->toBe('fatal')
        ->and($r->mensagem)->toContain('duas vezes')
        ->and($r->mensagem)->not->toContain('PB1')
        ->and($r->semRetentativa)->toBeTrue()
        ->and($r->origemRespondeu)->toBeTrue()
        ->and($r->billable)->toBeFalse();
});

/** Reperguntar não pode custar: uma espera de 3 min a cada 3 s viraria dezenas de emolumentos. */
it('reconferir lê a linha e não toca no portal', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $user = User::find($userId);

    $pedido = pedidoDoAlvo($user, $participanteId, [
        'estado' => PesquisaPreviaPedido::PAGO, 'protocolo' => 'PB1',
    ]);

    $r = app(RpaOnrProvider::class)->reconferir(['pedido_id' => $pedido->id]);

    expect($r->status)->toBe('retry')
        ->and($r->raw['tocou_origem'])->toBeTrue();

    Http::assertNothingSent();
});

/** Bloco vazio é card mudo: o lote 339 fechou "concluído" sem uma palavra sobre o que houve. */
it('desfecho sem consulta na origem sempre explica o motivo no card', function () {
    $fonte = new PesquisaPreviaBensFonte;
    $bloco = $fonte->normalizar(['_motivo' => 'A Pesquisa Prévia é por estado: informe a UF.'], 'nao_aplicavel');

    expect($bloco['pesquisa_previa_bens']['status_consulta'])->toBe('INDISPONIVEL')
        ->and($bloco['pesquisa_previa_bens']['mensagem'])->toContain('informe a UF');
});

/**
 * A entrega tardia fecha o ciclo. Sem ela o "passou de 3 minutos" é dinheiro cobrado por um
 * resultado que ninguém vai buscar — `buscarResultado` não tinha um único chamador no código.
 */
it('a entrega tardia projeta o resultado no card que ficou esperando', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $user = User::find($userId);
    Notification::fake();

    $pedido = pedidoDoAlvo($user, $participanteId, [
        'estado' => PesquisaPreviaPedido::RESPONDIDO,
        'protocolo' => 'PB260800065387',
        'resultado' => [
            'total_itens' => 1,
            'itens' => [['uf' => 'SP', 'cartorio' => '4º RI SP', 'matricula' => '173267', 'gerou_ocorrencias' => true]],
        ],
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $loteId,
        'participante_id' => $participanteId,
        'status' => 'sucesso',
        'resultado_dados' => ['pesquisa_previa_bens' => [
            'status_consulta' => 'EM_EMISSAO',
            'pedido_id' => $pedido->id,
            'preco_cobrado' => 12.19,
        ]],
    ]);

    $this->artisan('rpa:pesquisa-previa-entregar')->assertSuccessful();

    $bloco = blocoDoLote($loteId);

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['imoveis'][0]['matricula'])->toBe('173267')
        ->and($bloco['entregue_em'])->not->toBeNull();

    Notification::assertSentTo($user, PesquisaPreviaProntaNotification::class);
});

/**
 * 🔴 A ENTREGA TARDIA TAMBÉM PRECISA DE DOCUMENTO — e o e-mail precisa carregar o desfecho.
 *
 * O caminho síncrono monta o comprovante inline; a entrega tardia não montava nada, e quem esperou
 * ALÉM da tela recebia o resultado no card sem peça nenhuma — tendo pago o emolumento do ONR. O
 * aviso, por sua vez, dizia só "chegou, clique para ver": obrigava a abrir o sistema para descobrir
 * a única coisa que importa, se achou imóvel ou não.
 */
it('a entrega tardia arquiva o comprovante e o e-mail leva o desfecho + anexo', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $user = User::find($userId);

    $pedido = pedidoDoAlvo($user, $participanteId, [
        'estado' => PesquisaPreviaPedido::RESPONDIDO,
        'protocolo' => 'PB260800065387',
        'resultado' => [
            'total_itens' => 2,
            'cpf_cnpj_pesquisado' => DOC_ALVO,
            'itens' => [
                ['uf' => 'SP', 'cartorio' => '4º RI SP', 'matricula' => '173267', 'gerou_ocorrencias' => true],
                ['uf' => 'SP', 'cartorio' => '9º RI SP', 'gerou_ocorrencias' => false],
            ],
        ],
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $loteId,
        'participante_id' => $participanteId,
        'status' => 'sucesso',
        'resultado_dados' => ['pesquisa_previa_bens' => [
            'status_consulta' => 'EM_EMISSAO',
            'pedido_id' => $pedido->id,
            'preco_cobrado' => 12.19,
        ]],
    ]);

    $this->artisan('rpa:pesquisa-previa-entregar')->assertSuccessful();

    // O documento existe e ficou apontado no bloco — é o que a central de arquivos lê.
    $bloco = blocoDoLote($loteId);
    expect($bloco['comprovante_arquivo'] ?? null)->not->toBeNull()
        ->and($bloco['comprovante_sintetico'] ?? null)->toBeTrue()
        ->and(Illuminate\Support\Facades\Storage::disk('local')->exists($bloco['comprovante_arquivo']))->toBeTrue();

    // O e-mail: desfecho no assunto, imóvel na ficha, carimbo de indício e o PDF anexo.
    $mail = (new PesquisaPreviaProntaNotification(
        $pedido->protocolo, $pedido->documento, $pedido->uf, $loteId, true, $bloco,
    ))->toMail($user);
    $html = collect($mail->introLines)->map(fn ($l) => (string) $l)->implode("\n");

    expect($mail->subject)->toContain('1 imóvel encontrado')
        ->and($mail->rawAttachments)->toHaveCount(1)
        ->and($mail->rawAttachments[0]['name'])->toContain('Busca de imóveis (ONR)')
        ->and($html)->toContain('173267')
        ->and($html)->toContain('4º RI SP')
        // indício ≠ propriedade: o carimbo do card e do comprovante vale no e-mail também.
        ->and($html)->toContain('indício, não prova de propriedade')
        // o alcance é o que dá valor ao resultado.
        ->and($html)->toContain('Alcance da busca');
});

/** Busca negativa: o e-mail diz "nada consta" no assunto, e o alcance é a prova da ausência. */
it('busca sem achado anuncia nada consta e não carimba indício', function () {
    $user = User::factory()->create();

    $mail = (new PesquisaPreviaProntaNotification('PB1', DOC_ALVO, 'SP', 99, true, [
        'ocorrencia' => false,
        'total_registros' => 0,
        'imoveis' => [],
        'cobertura' => ['cartorios_consultados' => 328, 'indisponiveis' => 2, 'numeros_da_origem' => true],
    ]))->toMail($user);
    $html = collect($mail->introLines)->map(fn ($l) => (string) $l)->implode("\n");

    expect($mail->subject)->toContain('nada consta')
        ->and($html)->toContain('Nada consta')
        ->and($html)->toContain('328')
        ->and($html)->not->toContain('indício, não prova de propriedade')
        // sem documento no bloco não há anexo — e o e-mail sai assim mesmo.
        ->and($mail->rawAttachments)->toBe([]);
});

/**
 * 🔴 Prazo estourado sem resposta: o cliente é estornado. O emolumento perdido é NOSSO — é o risco
 * da intermediação, e ficar com o dinheiro de quem não recebeu nada não é opção.
 */
it('pedido encalhado além do prazo devolve o valor ao cliente', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $user = User::find($userId);
    Notification::fake();
    config()->set('rpa.onr.prazo_devolucao_minutos', 60);

    $pedido = pedidoDoAlvo($user, $participanteId, [
        'estado' => PesquisaPreviaPedido::PAGO,
        'protocolo' => 'PB260800065387',
        'pago_em' => now()->subHours(3),
        'pesquisa_slug' => null, // sem slug: `buscarResultado` devolve a linha como está
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $loteId,
        'participante_id' => $participanteId,
        'status' => 'sucesso',
        'resultado_dados' => ['pesquisa_previa_bens' => [
            'status_consulta' => 'EM_EMISSAO',
            'pedido_id' => $pedido->id,
            'preco_cobrado' => 12.19,
        ]],
    ]);

    $this->artisan('rpa:pesquisa-previa-entregar')->assertSuccessful();

    expect(blocoDoLote($loteId)['status_consulta'])->toBe('INDISPONIVEL');

    $estorno = DB::table('credit_transactions')
        ->where('user_id', $user->id)->where('type', 'consulta_refund')->first();

    expect($estorno)->not->toBeNull()
        ->and((float) $estorno->amount)->toBe(12.19);

    Notification::assertSentTo($user, PesquisaPreviaProntaNotification::class);
});

/** Card de acompanhamento de um pedido que ainda esperava a vez (sem protocolo). */
function cardNaFila(int $loteId, int $participanteId, int $pedidoId): void
{
    ConsultaResultado::create([
        'consulta_lote_id' => $loteId,
        'participante_id' => $participanteId,
        'status' => 'sucesso',
        'resultado_dados' => ['pesquisa_previa_bens' => [
            'status_consulta' => 'EM_EMISSAO',
            'pedido_id' => $pedidoId,
            'preco_cobrado' => 12.19,
        ]],
    ]);
}

it('pedido que esperava a vez e venceu o prazo sai da fila ANTES de devolver o valor', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $user = User::find($userId);
    Notification::fake();
    config()->set('rpa.onr.prazo_devolucao_minutos', 60);

    $pedido = pedidoDoAlvo($user, $participanteId, ['estado' => PesquisaPreviaPedido::ENFILEIRADO, 'tentativas' => 0]);
    $pedido->forceFill(['created_at' => now()->subHours(2)])->save();
    cardNaFila($loteId, $participanteId, $pedido->id);

    $this->artisan('rpa:pesquisa-previa-entregar')->assertSuccessful();

    // Fora da fila: o job que viesse depois não pode pagar um pedido já devolvido.
    expect($pedido->refresh()->estado)->toBe(PesquisaPreviaPedido::FALHA)
        ->and(blocoDoLote($loteId)['status_consulta'])->toBe('INDISPONIVEL')
        ->and(blocoDoLote($loteId)['mensagem'])->toContain('não chegou a ser pedida')
        ->and((float) DB::table('credit_transactions')->where('user_id', $user->id)
            ->where('type', 'consulta_refund')->value('amount'))->toBe(12.19);
});

it('pedido que espera a vez dentro do prazo segue aguardando, sem estorno', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $user = User::find($userId);
    config()->set('rpa.onr.prazo_devolucao_minutos', 60);

    $pedido = pedidoDoAlvo($user, $participanteId, ['estado' => PesquisaPreviaPedido::ENFILEIRADO, 'tentativas' => 0]);
    cardNaFila($loteId, $participanteId, $pedido->id);

    $this->artisan('rpa:pesquisa-previa-entregar')->assertSuccessful();

    expect($pedido->refresh()->estado)->toBe(PesquisaPreviaPedido::ENFILEIRADO)
        ->and(blocoDoLote($loteId)['status_consulta'])->toBe('EM_EMISSAO')
        ->and(DB::table('credit_transactions')->where('user_id', $user->id)->where('type', 'consulta_refund')->exists())->toBeFalse();
});

it('pedido da fila encerrado por duplicata devolve na hora, com o motivo e uma vez só', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $user = User::find($userId);
    Notification::fake();

    $pedido = pedidoDoAlvo($user, $participanteId, [
        'estado' => PesquisaPreviaPedido::FALHA,
        'tentativas' => 1,
        'erro' => ['codigo' => 'DUPLICATA_NA_ORIGEM', 'mensagem' => 'protocolo PB1'],
    ]);
    cardNaFila($loteId, $participanteId, $pedido->id);

    $this->artisan('rpa:pesquisa-previa-entregar')->assertSuccessful();
    $this->artisan('rpa:pesquisa-previa-entregar')->assertSuccessful();

    expect(blocoDoLote($loteId)['status_consulta'])->toBe('INDISPONIVEL')
        ->and(blocoDoLote($loteId)['mensagem'])->toContain('duas vezes')
        ->and(DB::table('credit_transactions')->where('user_id', $user->id)->where('type', 'consulta_refund')->count())->toBe(1);
});

it('estado da pesquisa nacional não manda e-mail próprio na entrega tardia', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $user = User::find($userId);
    Notification::fake();
    \App\Models\ConsultaLote::whereKey($loteId)->update(['origem' => \App\Models\ConsultaLote::ORIGEM_PREVIA_NACIONAL]);

    $pedido = pedidoDoAlvo($user, $participanteId, [
        'estado' => PesquisaPreviaPedido::FALHA,
        'tentativas' => 1,
        'erro' => ['codigo' => 'DUPLICATA_NA_ORIGEM', 'mensagem' => 'protocolo PB1'],
    ]);
    cardNaFila($loteId, $participanteId, $pedido->id);

    $this->artisan('rpa:pesquisa-previa-entregar')->assertSuccessful();

    expect(blocoDoLote($loteId)['status_consulta'])->toBe('INDISPONIVEL');
    Notification::assertNothingSent();
});
