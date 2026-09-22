<?php

// tests/Unit/Whatsapp/ExtratorMidiaTest.php
use App\Support\Whatsapp\ExtratorMensagem;

it('lê nome, mimetype e tamanho de um documento', function () {
    $midia = ExtratorMensagem::midia([
        'documentMessage' => [
            'fileName' => 'Contrato Social.pdf',
            'mimetype' => 'application/pdf',
            'fileLength' => '1642489',
        ],
    ]);

    expect($midia)->not->toBeNull()
        ->and($midia['nome'])->toBe('Contrato Social.pdf')
        ->and($midia['mime'])->toBe('application/pdf')
        ->and($midia['tamanho'])->toBe(1642489);
});

it('aceita fileLength como objeto {low,high} — é assim que a Evolution devolve no findMessages', function () {
    $midia = ExtratorMensagem::midia([
        'audioMessage' => [
            'mimetype' => 'audio/ogg; codecs=opus',
            'fileLength' => ['low' => 99175, 'high' => 0, 'unsigned' => true],
            'seconds' => 12,
        ],
    ]);

    expect($midia['tamanho'])->toBe(99175)
        ->and($midia['duracao'])->toBe(12);
});

it('devolve a miniatura embutida como data URI, sem ida à origem', function () {
    $jpeg = base64_encode('bytes-da-miniatura');

    $midia = ExtratorMensagem::midia([
        'imageMessage' => [
            'mimetype' => 'image/jpeg',
            'fileLength' => '204800',
            'jpegThumbnail' => $jpeg,
            'caption' => 'olha isso',
        ],
    ]);

    expect($midia['miniatura'])->toBe('data:image/jpeg;base64,'.$jpeg);
});

it('nome ausente vira um nome derivado do tipo, nunca vazio', function () {
    $midia = ExtratorMensagem::midia([
        'audioMessage' => ['mimetype' => 'audio/ogg; codecs=opus', 'fileLength' => '10'],
    ]);

    expect($midia['nome'])->toBe('audio.ogg');
});

it('mensagem de texto não tem mídia', function () {
    expect(ExtratorMensagem::midia(['conversation' => 'oi']))->toBeNull();
    expect(ExtratorMensagem::midia([]))->toBeNull();
});

it('miniatura já em binário cru também vira data URI', function () {
    // O payload que vem do webhook às vezes traz os bytes crus em vez de base64.
    $midia = ExtratorMensagem::midia([
        'videoMessage' => ['mimetype' => 'video/mp4', 'jpegThumbnail' => "\xFF\xD8\xFFcru"],
    ]);

    expect($midia['miniatura'])->toBe('data:image/jpeg;base64,'.base64_encode("\xFF\xD8\xFFcru"));
});
