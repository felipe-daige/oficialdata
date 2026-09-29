<?php

use App\Models\CertidaoEmailQuarentena;
use App\Models\CertidaoPedido;
use App\Models\User;
use App\Services\Consultas\Inbox\CertidaoEmailIngestor;
use App\Services\Consultas\Inbox\EmailRecebido;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);

beforeEach(function () {
    Storage::fake('local');
    Notification::fake();
    config()->set('consultas.inbox.remetentes_permitidos', ['cjf.jus.br', 'trf3.jus.br']);
});

function pedidoEmail(int $userId, array $over = []): CertidaoPedido
{
    // Um participante por user (unique user_id+cnpj); pedidos extras do mesmo alvo reusam-no.
    $pid = \DB::table('participantes')->where('user_id', $userId)->where('documento', '19131243000197')->value('id')
        ?? \DB::table('participantes')->insertGetId([
            'cliente_id' => donoTeste($userId),
            'user_id' => $userId, 'documento' => '19131243000197', 'razao_social' => 'ACME',
            'created_at' => now(), 'updated_at' => now(),
        ]);

    return CertidaoPedido::create(array_merge([
        'user_id' => $userId, 'participante_id' => $pid, 'alvo_tipo' => 'participante',
        'alvo_documento' => '19131243000197', 'tipo' => 'certidao_trf',
        'entrega' => CertidaoPedido::ENTREGA_EMAIL, 'slug_obter' => null,
        'estado' => CertidaoPedido::SOLICITADA, 'correlacao' => ['tribunal' => 'trf', 'documento' => '19131243000197'],
        'solicitado_em' => now(),
    ], $over));
}

function emailComPdf(string $remetente, string $assunto, string $corpo, string $msgId = 'm-1'): EmailRecebido
{
    return new EmailRecebido(
        $msgId, $remetente, $assunto, $corpo,
        [['nome' => 'certidao.pdf', 'conteudo' => '%PDF-1.7 conteudo', 'mime' => 'application/pdf']],
        now(),
    );
}

test('e-mail que casa por documento finaliza o pedido (PDF arquivado + notifica)', function () {
    $user = User::factory()->create();
    $pedido = pedidoEmail($user->id);

    $desfecho = app(CertidaoEmailIngestor::class)->processar(
        emailComPdf('sistema@cjf.jus.br', 'Certidão emitida', 'Segue a certidão do CNPJ 19.131.243/0001-97. Nada consta.')
    );

    expect($desfecho)->toBe('finalizado');
    $pedido->refresh();
    expect($pedido->estado)->toBe(CertidaoPedido::BAIXADA)
        ->and($pedido->status_certidao)->toBe('Negativa')
        ->and($pedido->arquivo_path)->toEndWith('.pdf');
    Storage::disk('local')->assertExists($pedido->arquivo_path);
    Notification::assertSentTo($user, \App\Notifications\CertidaoProntaNotification::class);
    expect(CertidaoEmailQuarentena::count())->toBe(0);
});

test('remetente fora da allowlist vai pra quarentena (motivo remetente) sem tocar o pedido', function () {
    $user = User::factory()->create();
    $pedido = pedidoEmail($user->id);

    $desfecho = app(CertidaoEmailIngestor::class)->processar(
        emailComPdf('golpista@evil.com', 'Certidão', 'CNPJ 19131243000197')
    );

    expect($desfecho)->toBe('quarentena');
    $pedido->refresh();
    expect($pedido->estado)->toBe(CertidaoPedido::SOLICITADA); // intacto
    $q = CertidaoEmailQuarentena::first();
    expect($q->motivo)->toBe(CertidaoEmailQuarentena::MOTIVO_REMETENTE)
        ->and($q->remetente)->toBe('golpista@evil.com');
    Notification::assertNothingSent();
});

test('sem pedido correspondente vai pra quarentena (sem_match)', function () {
    $user = User::factory()->create();
    pedidoEmail($user->id); // documento 19131243000197

    $desfecho = app(CertidaoEmailIngestor::class)->processar(
        emailComPdf('sistema@cjf.jus.br', 'Certidão', 'CNPJ 00.000.000/0001-91 nada consta') // outro doc
    );

    expect($desfecho)->toBe('quarentena');
    expect(CertidaoEmailQuarentena::first()->motivo)->toBe(CertidaoEmailQuarentena::MOTIVO_SEM_MATCH);
});

test('dois pedidos abertos casando pelo mesmo documento = ambiguidade → quarentena (nunca chuta)', function () {
    $user = User::factory()->create();
    pedidoEmail($user->id);
    pedidoEmail($user->id); // 2º pedido aberto, mesmo documento, sem protocolo p/ desambiguar

    $desfecho = app(CertidaoEmailIngestor::class)->processar(
        emailComPdf('sistema@cjf.jus.br', 'Certidão', 'CNPJ 19131243000197')
    );

    expect($desfecho)->toBe('quarentena');
    expect(CertidaoEmailQuarentena::first()->motivo)->toBe(CertidaoEmailQuarentena::MOTIVO_AMBIGUO);
    expect(CertidaoPedido::where('estado', CertidaoPedido::BAIXADA)->count())->toBe(0);
});

test('protocolo na correlação desambigua entre dois pedidos do mesmo documento', function () {
    $user = User::factory()->create();
    $p1 = pedidoEmail($user->id, ['correlacao' => ['tribunal' => 'trf', 'documento' => '19131243000197', 'protocolo' => 'cjf-aaa']]);
    $p2 = pedidoEmail($user->id, ['correlacao' => ['tribunal' => 'trf', 'documento' => '19131243000197', 'protocolo' => 'cjf-bbb']]);

    app(CertidaoEmailIngestor::class)->processar(
        emailComPdf('sistema@cjf.jus.br', 'Certidão CJF-BBB', 'CNPJ 19131243000197 protocolo CJF-BBB')
    );

    expect($p2->refresh()->estado)->toBe(CertidaoPedido::BAIXADA)
        ->and($p1->refresh()->estado)->toBe(CertidaoPedido::SOLICITADA);
});

test('e-mail sem PDF anexo é ARQUIVADO, não vira fila (nunca finaliza sem o comprovante)', function () {
    $user = User::factory()->create();
    pedidoEmail($user->id);

    $semPdf = new EmailRecebido('m-x', 'sistema@cjf.jus.br', 'Recebemos seu pedido', 'CNPJ 19131243000197 em processamento', [], now());
    $desfecho = app(CertidaoEmailIngestor::class)->processar($semPdf);

    // A ação da revisão é casar o PDF com um pedido pago; sem anexo não há o que casar. A linha
    // fica como evidência (já resolvida), fora da fila e fora do badge — foi o que deixava a
    // quarentena de produção com 18 pendentes e nenhum acionável.
    $linha = CertidaoEmailQuarentena::first();

    expect($desfecho)->toBe('arquivado')
        ->and($linha->motivo)->toBe(CertidaoEmailQuarentena::MOTIVO_SEM_ANEXO)
        ->and($linha->resolvido_em)->not->toBeNull()
        ->and(CertidaoEmailQuarentena::acionaveis()->count())->toBe(0);
});

test('e-mail COM PDF que não casa continua virando fila acionável', function () {
    $semDono = emailComPdf('sistema@cjf.jus.br', 'Certidão Unificada', 'sem documento reconhecível aqui');
    $desfecho = app(CertidaoEmailIngestor::class)->processar($semDono);

    expect($desfecho)->toBe('quarentena')
        ->and(CertidaoEmailQuarentena::acionaveis()->count())->toBe(1);
});

test('assunto MIME do IMAP é decodificado para leitura', function () {
    $email = new EmailRecebido('m-mime', 'fora@escavador.com', '=?utf-8?Q?Certid=C3=A3o?= n. 123 gerada', 'corpo', [], now());
    app(CertidaoEmailIngestor::class)->processar($email);

    expect(CertidaoEmailQuarentena::first()->assunto_legivel)->toBe('Certidão n. 123 gerada');
});

test('idempotência: message_id já quarentenado é ignorado', function () {
    $user = User::factory()->create();
    pedidoEmail($user->id);
    CertidaoEmailQuarentena::create(['message_id' => 'dup-1', 'motivo' => CertidaoEmailQuarentena::MOTIVO_SEM_MATCH, 'recebido_em' => now()]);

    $desfecho = app(CertidaoEmailIngestor::class)->processar(
        emailComPdf('sistema@cjf.jus.br', 'x', 'CNPJ 19131243000197', 'dup-1')
    );

    expect($desfecho)->toBe('ignorado')
        ->and(CertidaoEmailQuarentena::where('message_id', 'dup-1')->count())->toBe(1);
});

test('allowlist vazia = trava fechada: tudo vai pra quarentena', function () {
    config()->set('consultas.inbox.remetentes_permitidos', []);
    $user = User::factory()->create();
    pedidoEmail($user->id);

    $desfecho = app(CertidaoEmailIngestor::class)->processar(
        emailComPdf('sistema@cjf.jus.br', 'Certidão', 'CNPJ 19131243000197')
    );

    expect($desfecho)->toBe('quarentena')
        ->and(CertidaoEmailQuarentena::first()->motivo)->toBe(CertidaoEmailQuarentena::MOTIVO_REMETENTE);
});

test('ImapInboxReader: gating por creds + falha graciosa quando o servidor não existe', function () {
    $reader = new \App\Services\Consultas\Inbox\ImapInboxReader;

    // Sem creds → indisponível (ingestão no-op), mesmo com a lib presente.
    config()->set('consultas.inbox.imap', ['host' => null, 'username' => null, 'password' => null]);
    expect((new \App\Services\Consultas\Inbox\ImapInboxReader)->disponivel())->toBeFalse();

    // Com creds → disponível; mas host inexistente não estoura — falha graciosa devolve [].
    config()->set('consultas.inbox.imap', [
        'host' => 'imap.invalid.local', 'port' => 993, 'encryption' => 'ssl',
        'username' => 'x@oficialdata.com.br', 'password' => 'y', 'pasta' => 'INBOX',
    ]);
    $reader = new \App\Services\Consultas\Inbox\ImapInboxReader;
    expect($reader->disponivel())->toBeTrue()
        ->and(iterator_to_array((function () use ($reader) {
            yield from $reader->naoLidos(5);
        })()))->toBe([]);
})->skip(! class_exists(\Webklex\PHPIMAP\ClientManager::class), 'webklex/php-imap não instalado nesta imagem');

// ── Catch-all do domínio (docs/verticais/advocacia/certidoes-distribuicao-tjsp.md §3) ──────────
//
// Com o catch-all ligado, o domínio ACEITA e-mail para endereço inexistente: sem filtro, spam vira
// fila de quarentena — e um badge vermelho que nunca zera ensina o operador a ignorar o badge.

function emailPara(string $destino, string $remetente = 'sistema@cjf.jus.br', string $msgId = 'cat-1'): EmailRecebido
{
    return new EmailRecebido(
        $msgId, $remetente, 'Certidão', 'Segue documento.',
        [['nome' => 'certidao.pdf', 'conteudo' => '%PDF-1.7 conteudo', 'mime' => 'application/pdf']],
        now(),
        [$destino],
    );
}

test('sub-endereço do catch-all sem pedido conhecido é IGNORADO, sem virar quarentena', function () {
    config()->set('advocacia.email_solicitante', 'certidoes@oficialdata.com.br');

    $desfecho = app(CertidaoEmailIngestor::class)->processar(
        emailPara('certidoes-deadbeef@oficialdata.com.br', 'spam@evil.com')
    );

    expect($desfecho)->toBe('ignorado')
        ->and(CertidaoEmailQuarentena::count())->toBe(0);
});

test('endereço do pedido é a correlação: finaliza o pedido dono do endereço', function () {
    config()->set('advocacia.email_solicitante', 'certidoes@oficialdata.com.br');
    $user = User::factory()->create();
    $pedido = pedidoEmail($user->id, [
        'correlacao' => ['tribunal' => 'trf', 'email_envio' => 'certidoes-aa11bb22@oficialdata.com.br'],
    ]);

    // Nem protocolo nem documento no texto: só o endereço de destino diz de qual pedido é.
    $desfecho = app(CertidaoEmailIngestor::class)->processar(
        emailPara('certidoes-aa11bb22@oficialdata.com.br')
    );

    expect($desfecho)->toBe('finalizado');
    expect($pedido->refresh()->estado)->toBe(CertidaoPedido::BAIXADA);
});

test('pedido de PROTOCOLO não é finalizado pela cópia do tribunal — quem entrega é a etapa 2 paga', function () {
    config()->set('advocacia.email_solicitante', 'certidoes@oficialdata.com.br');
    $user = User::factory()->create();
    $pedido = pedidoEmail($user->id, [
        'tipo' => 'certidao_tjsp_falencias',
        'entrega' => CertidaoPedido::ENTREGA_PROTOCOLO,
        'slug_obter' => 'tribunal/tjsp/obter-certidao',
        'correlacao' => ['numero_pedido' => '7253495', 'pedido_data' => '2026-08-29', 'email_envio' => 'certidoes-cc33dd44@oficialdata.com.br'],
    ]);

    $desfecho = app(CertidaoEmailIngestor::class)->processar(
        emailPara('certidoes-cc33dd44@oficialdata.com.br')
    );

    expect($desfecho)->toBe('ignorado')
        ->and($pedido->refresh()->estado)->toBe(CertidaoPedido::SOLICITADA)
        ->and(CertidaoEmailQuarentena::count())->toBe(0);
});

// Lote 801 (2026-09-29): o eproc do TJSP avisa "Certidão n. X gerada" no endereço do pedido segundos
// depois de emitir, mas a conferência só rodava na hora marcada — até 1 h depois. O aviso não
// finaliza nada (quem entrega é a etapa 2), só puxa a próxima conferência para agora.

function pedidoEprocProtocolo(int $userId): CertidaoPedido
{
    return pedidoEmail($userId, [
        'tipo' => 'certidao_tjsp_direta',
        'entrega' => CertidaoPedido::ENTREGA_PROTOCOLO,
        'slug_obter' => 'eproc-certidoes/tjsp/obter',
        'estado' => CertidaoPedido::PROCESSANDO,
        'tentativas' => 3,
        'proxima_verificacao_em' => now()->addHour(),
        'correlacao' => ['numero_pedido' => '2678940', 'email_envio' => 'certidoes-235a3d93@oficialdata.com.br'],
    ]);
}

function avisoEproc(string $assunto, string $msgId = 'eproc-1'): EmailRecebido
{
    return new EmailRecebido(
        $msgId, 'eproc@tjsp.jus.br', $assunto, 'Aviso do eproc.', [], now(),
        ['certidoes-235a3d93@oficialdata.com.br'],
    );
}

test('🔴 "Certidão n. X gerada" antecipa a conferência do pedido de protocolo, sem finalizá-lo', function () {
    config()->set('advocacia.email_solicitante', 'certidoes@oficialdata.com.br');
    config()->set('consultas.inbox.remetentes_permitidos', ['tjsp.jus.br']);
    $pedido = pedidoEprocProtocolo(User::factory()->create()->id);

    $desfecho = app(CertidaoEmailIngestor::class)->processar(avisoEproc('Certidão n. 2678940 gerada'));

    $pedido->refresh();
    expect($desfecho)->toBe('antecipado')
        ->and($pedido->estado)->toBe(CertidaoPedido::PROCESSANDO)
        ->and($pedido->tentativas)->toBe(3)
        ->and($pedido->proxima_verificacao_em->lte(now()))->toBeTrue()
        ->and(CertidaoEmailQuarentena::count())->toBe(0);
});

test('🔴 assunto chega codificado em MIME, como no log de produção — antecipa igual', function () {
    config()->set('advocacia.email_solicitante', 'certidoes@oficialdata.com.br');
    config()->set('consultas.inbox.remetentes_permitidos', ['tjsp.jus.br']);
    $pedido = pedidoEprocProtocolo(User::factory()->create()->id);

    // Copiado do laravel.log de 2026-09-29 09:35:14 (envio real #7).
    $desfecho = app(CertidaoEmailIngestor::class)->processar(avisoEproc('=?utf-8?Q?Certid=C3=A3o?= n. 2678909 gerada'));

    expect($desfecho)->toBe('antecipado')
        ->and($pedido->refresh()->proxima_verificacao_em->lte(now()))->toBeTrue();
});

test('"Pedido de Certidão Aceito" não antecipa — a certidão ainda não existe', function () {
    config()->set('advocacia.email_solicitante', 'certidoes@oficialdata.com.br');
    config()->set('consultas.inbox.remetentes_permitidos', ['tjsp.jus.br']);
    $pedido = pedidoEprocProtocolo(User::factory()->create()->id);
    $marcada = $pedido->proxima_verificacao_em;

    $desfecho = app(CertidaoEmailIngestor::class)->processar(avisoEproc('Pedido de Certidão Aceito'));

    expect($desfecho)->toBe('ignorado')
        ->and($pedido->refresh()->proxima_verificacao_em->equalTo($marcada))->toBeTrue();
});

test('aviso "gerada" de remetente fora da allowlist não antecipa', function () {
    config()->set('advocacia.email_solicitante', 'certidoes@oficialdata.com.br');
    config()->set('consultas.inbox.remetentes_permitidos', ['cjf.jus.br']);
    $pedido = pedidoEprocProtocolo(User::factory()->create()->id);
    $marcada = $pedido->proxima_verificacao_em;

    $desfecho = app(CertidaoEmailIngestor::class)->processar(avisoEproc('Certidão n. 2678940 gerada'));

    expect($desfecho)->toBe('ignorado')
        ->and($pedido->refresh()->proxima_verificacao_em->equalTo($marcada))->toBeTrue();
});

test('e-mail para a caixa fixa segue o fluxo antigo (casa por documento)', function () {
    config()->set('advocacia.email_solicitante', 'certidoes@oficialdata.com.br');
    $user = User::factory()->create();
    $pedido = pedidoEmail($user->id);

    $desfecho = app(CertidaoEmailIngestor::class)->processar(new EmailRecebido(
        'fixa-1', 'sistema@cjf.jus.br', 'Certidão emitida',
        'Segue a certidão do CNPJ 19.131.243/0001-97. Nada consta.',
        [['nome' => 'certidao.pdf', 'conteudo' => '%PDF-1.7 conteudo', 'mime' => 'application/pdf']],
        now(),
        ['certidoes@oficialdata.com.br'],
    ));

    expect($desfecho)->toBe('finalizado')
        ->and($pedido->refresh()->estado)->toBe(CertidaoPedido::BAIXADA);
});
