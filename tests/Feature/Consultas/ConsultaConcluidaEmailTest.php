<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Notifications\ConsultaConcluidaNotification;
use App\Services\Consultas\AvisoConsultaConcluidaService;
use App\Services\Consultas\FecharLoteService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * A ENTREGA do lote síncrono por e-mail — o kit de documentos na caixa de entrada.
 *
 * 🔴 O que estes testes protegem não é o e-mail, é a PROMESSA dele. Um aviso que diz "consulta
 * concluída" com anexo é lido como "está tudo aqui": se ele sair antes da certidão de duas etapas
 * emitir, ou se o ZIP levar 40 de 162 documentos sem avisar, o cliente arquiva o parcial achando
 * que é o completo.
 */
uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O usuário que LIGOU o kit por e-mail.
 *
 * 🔴 `email_consulta_concluida` nasce `false`: a consulta síncrona acaba com o cliente olhando a
 * tela, e avisar por e-mail que acabou o que ele acabou de ver é flood. Todo teste que espera o
 * e-mail precisa ligar o opt-in — se um dia ele passar sem esta linha, o default vazou de volta.
 */
function userQueQuerOKit(int $userId): User
{
    $user = User::find($userId);
    $user->update(['email_consulta_concluida' => true]);

    return $user->refresh();
}

/** Grava uma linha de resultado com as fontes pedidas. `[chave => [status, temPdf]]`. */
function resultadoComFontes(int $loteId, int $participanteId, int $userId, array $fontes): ConsultaResultado
{
    $dados = ['consultas_realizadas' => array_keys($fontes)];

    foreach ($fontes as $chave => [$status, $temPdf]) {
        $bloco = ['status' => $status];

        if ($temPdf) {
            $path = "comprovantes/{$userId}/2026/09/{$chave}__X.pdf";
            Storage::disk('local')->put($path, '%PDF-1.7 '.$chave);
            $bloco['comprovante_arquivo'] = $path;
        }

        $dados[$chave] = $bloco;
    }

    return ConsultaResultado::create([
        'consulta_lote_id' => $loteId,
        'participante_id' => $participanteId,
        'status' => 'sucesso',
        'resultado_dados' => $dados,
    ]);
}

it('lote síncrono avisa o cliente com o kit em ZIP e o desfecho de cada fonte', function () {
    Storage::fake('local');
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $user = userQueQuerOKit($userId);

    resultadoComFontes($loteId, $participanteId, $userId, [
        'cnd_federal' => ['Negativa', true],
        'cndt' => ['Negativa', true],
        'pgfn_devedores' => ['Positiva', true],
    ]);

    Notification::fake();
    app(FecharLoteService::class)->fechar($loteId, resumo: []);
    Notification::assertSentTo($user, ConsultaConcluidaNotification::class);

    // O e-mail em si: assunto com o apontamento, ZIP com os 3 PDFs, e a armadilha da palavra
    // "positiva" desfeita na linha da PGFN.
    $alvos = (new ReflectionClass(AvisoConsultaConcluidaService::class))->getMethod('alvosDoLote');
    $alvos->setAccessible(true);
    $payload = $alvos->invoke(app(AvisoConsultaConcluidaService::class), $loteId);

    $mail = (new ConsultaConcluidaNotification($loteId, $payload))->toMail($user);
    $html = collect($mail->introLines)->map(fn ($l) => (string) $l)->implode("\n");

    expect($mail->subject)->toContain('1 apontamento')
        ->and($mail->rawAttachments)->toHaveCount(1)
        ->and($mail->rawAttachments[0]['name'])->toBe("Consulta OficialData - lote {$loteId}.zip")
        // 🔴 Positiva é a certidão RUIM, e quem lê rápido lê como boa notícia.
        ->and($html)->toContain('Positiva (Irregular)')
        // ...e "Negativa (Regular)" em toda linha é ruído que faz o olho pular a que importa.
        ->and($html)->not->toContain('Negativa (Regular)');

    // O ZIP carrega os 3 documentos, não o caminho do disco.
    $zipPath = tempnam(sys_get_temp_dir(), 'kit').'.zip';
    file_put_contents($zipPath, $mail->rawAttachments[0]['data']);
    $zip = new ZipArchive;
    expect($zip->open($zipPath))->toBeTrue()
        ->and($zip->numFiles)->toBe(3);
    $zip->close();
    @unlink($zipPath);
});

/**
 * 🔴 Fonte de duas etapas NÃO terminou quando o lote fechou. Um e-mail "concluída" com anexo,
 * chegando antes da certidão que o tribunal ainda vai emitir, faz o cliente achar que o kit está
 * completo — e quem avisa aquele documento é a `CertidaoProntaNotification`, horas depois.
 */
it('diz quantas fontes ainda estão sendo emitidas em vez de fingir kit completo', function () {
    Storage::fake('local');
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $user = userQueQuerOKit($userId);

    resultadoComFontes($loteId, $participanteId, $userId, [
        'cnd_federal' => ['Negativa', true],
        'certidao_trf' => [App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO, false],
    ]);

    $alvos = (new ReflectionClass(AvisoConsultaConcluidaService::class))->getMethod('alvosDoLote');
    $alvos->setAccessible(true);
    $payload = $alvos->invoke(app(AvisoConsultaConcluidaService::class), $loteId);

    $mail = (new ConsultaConcluidaNotification($loteId, $payload))->toMail($user);
    $html = collect($mail->introLines)->map(fn ($l) => (string) $l)->implode("\n");

    expect($html)->toContain('1 fonte ainda está sendo emitida')
        ->and($mail->rawAttachments)->toHaveCount(1);
});

/** Lote em que TUDO está em emissão não avisa nada: quem avisa é o aviso de cada certidão. */
it('lote só com pedidos em emissão não manda e-mail de conclusão', function () {
    Storage::fake('local');
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $user = userQueQuerOKit($userId);

    resultadoComFontes($loteId, $participanteId, $userId, [
        'certidao_trf' => [App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO, false],
    ]);

    Notification::fake();
    app(FecharLoteService::class)->fechar($loteId, resumo: []);

    Notification::assertNotSentTo($user, ConsultaConcluidaNotification::class);
});

/**
 * 🔴 O SILÊNCIO é o padrão. Quem não pediu o kit não recebe e-mail nenhum — o resultado já estava
 * na tela quando o lote fechou, e caixa de entrada que recebe o dispensável para de ser lida
 * quando chega o que importa.
 */
it('não manda e-mail a quem não ligou o kit (default é desligado)', function () {
    Storage::fake('local');
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $user = User::find($userId);

    expect((bool) $user->email_consulta_concluida)->toBeFalse();

    resultadoComFontes($loteId, $participanteId, $userId, ['cnd_federal' => ['Negativa', true]]);

    Notification::fake();
    app(FecharLoteService::class)->fechar($loteId, resumo: []);

    Notification::assertNotSentTo($user, ConsultaConcluidaNotification::class);
});

/** Lote de API é servido pelo webhook — o cliente que integrou não quer e-mail. */
it('lote de API não recebe o e-mail (quem avisa ali é o webhook)', function () {
    Storage::fake('local');
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $user = userQueQuerOKit($userId);
    ConsultaLote::whereKey($loteId)->update(['origem' => ConsultaLote::ORIGEM_API]);

    resultadoComFontes($loteId, $participanteId, $userId, ['cnd_federal' => ['Negativa', true]]);

    Notification::fake();
    app(FecharLoteService::class)->fechar($loteId, resumo: []);

    Notification::assertNotSentTo($user, ConsultaConcluidaNotification::class);
});

/**
 * 🔴 O bug que motivou esta rodada. A ficha investigativa grava `status: "Positiva"` para dizer
 * *encontrei* — é o produto, não uma dívida. O e-mail rodava `CertidaoBadge` em toda fonte e
 * mandava **"Apontamentos encontrados · Positiva (Irregular)"** sobre o dossiê que o cliente pagou
 * para receber. A lista canônica é a `FonteSemVeredito`, a mesma que a tela usa.
 */
it('fonte de dado não vira apontamento: achar a ficha do CPF é o produto', function () {
    Storage::fake('local');
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $user = userQueQuerOKit($userId);

    resultadoComFontes($loteId, $participanteId, $userId, [
        'investigativa_cpf' => ['Positiva', true],
    ]);

    $alvos = (new ReflectionClass(AvisoConsultaConcluidaService::class))->getMethod('alvosDoLote');
    $alvos->setAccessible(true);
    $payload = $alvos->invoke(app(AvisoConsultaConcluidaService::class), $loteId);

    $mail = (new ConsultaConcluidaNotification($loteId, $payload))->toMail($user);
    $html = collect($mail->introLines)->map(fn ($l) => (string) $l)->implode("\n");

    expect($mail->subject)->not->toContain('apontamento')
        ->and($html)->not->toContain('Irregular')
        ->and($html)->not->toContain('Apontamentos encontrados')
        // "Positiva" sozinha numa linha é a palavra que faz ler *certidão positiva = dívida*.
        ->and($html)->toContain('Encontrado')
        ->and($html)->not->toContain('Positiva')
        // ...e a inversão contrária também não: fonte que não certifica nada não declara "nada consta".
        ->and($mail->subject)->not->toContain('nada consta')
        ->and($html)->not->toContain('Nada consta')
        // Concordância: "Os 1 documento vai anexo" e "De 1 fontes consultadas" saíam assim ao vivo.
        ->and($html)->toContain('O **documento** vai anexo')
        ->and($html)->not->toContain('1 fontes');
});

/**
 * Sem documento não há entrega, e sem entrega o e-mail só repete a tela que o cliente acabou de
 * ver. O kit é a ÚNICA coisa que a caixa de entrada dá e a tela não.
 */
it('não manda e-mail quando o lote não arquivou documento nenhum', function () {
    Storage::fake('local');
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $user = userQueQuerOKit($userId);

    resultadoComFontes($loteId, $participanteId, $userId, [
        'cnd_federal' => ['Negativa', false],
    ]);

    Notification::fake();
    app(FecharLoteService::class)->fechar($loteId, resumo: []);

    Notification::assertNotSentTo($user, ConsultaConcluidaNotification::class);
});
