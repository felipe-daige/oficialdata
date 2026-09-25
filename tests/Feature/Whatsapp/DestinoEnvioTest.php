<?php

// tests/Feature/Whatsapp/DestinoEnvioTest.php
//
// O número que sai para a Evolution. Medido contra a instância real em 2026-09-24 com
// `POST /chat/whatsappNumbers` (chamada de leitura, não envia nada):
//
//   "67999844366"    -> exists:false   <- a forma canônica que guardamos
//   "5567999844366"  -> exists:true    (a Evolution devolve o jid já normalizado)
//
// `TelefoneBr::canonico()` devolve DDD+número SEM o `55` por desenho (o código do país é do LINK,
// diz o docblock de `linkWhatsapp`), e todo envio passava esse canônico cru adiante — 400
// `exists:false` em cima de todo contato com telefone guardado.
use App\Services\Whatsapp\EvolutionWhatsappService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    // `base_url` explícito: sem ele o `Http::baseUrl('')` monta URL relativa e o fake não casa.
    config([
        'services.evolution.base_url' => 'http://evolution-api:8080',
        'services.evolution.instance' => 'Instancia Teste',
        'services.evolution.api_key' => 'chave-de-teste',
    ]);
});

/** O `number` (ou `audio`/`media` irmão) que de fato saiu no corpo da requisição. */
function numeroEnviado(): ?string
{
    $capturado = null;

    Http::assertSent(function (Request $request) use (&$capturado) {
        if (! str_contains($request->url(), '/message/')) {
            return false;
        }

        $capturado = $request['number'] ?? null;

        return true;
    });

    return $capturado;
}

it('põe o código do país no celular antes de mandar para a Evolution', function () {
    Http::fake(['*/message/sendText/*' => Http::response(['key' => ['remoteJid' => 'x@lid', 'id' => 'M1']], 200)]);

    app(EvolutionWhatsappService::class)->enviarTexto('67999844366', 'oi');

    expect(numeroEnviado())->toBe('5567999844366');
});

it('põe o código do país também no fixo de 10 dígitos', function () {
    // `TelefoneBr::canonico` não enfia o nono dígito num fixo (faixa 2-5 do assinante), e o `55`
    // vale para os dois — o país não depende de ser celular.
    Http::fake(['*/message/sendText/*' => Http::response(['key' => ['remoteJid' => 'x@lid', 'id' => 'M1']], 200)]);

    app(EvolutionWhatsappService::class)->enviarTexto('1132654789', 'oi');

    expect(numeroEnviado())->toBe('551132654789');
});

it('acrescenta o nono dígito do celular antigo junto com o país', function () {
    Http::fake(['*/message/sendText/*' => Http::response(['key' => ['remoteJid' => 'x@lid', 'id' => 'M1']], 200)]);

    app(EvolutionWhatsappService::class)->enviarTexto('(67) 9984-4366', 'oi');

    expect(numeroEnviado())->toBe('5567999844366');
});

it('não duplica o código do país de um número que já veio com ele', function () {
    Http::fake(['*/message/sendText/*' => Http::response(['key' => ['remoteJid' => 'x@lid', 'id' => 'M1']], 200)]);

    app(EvolutionWhatsappService::class)->enviarTexto('5567999844366', 'oi');

    expect(numeroEnviado())->toBe('5567999844366');
});

it('manda o jid cru quando o destino é um jid, sem inventar código de país', function () {
    // 🔴 Contato `@lid` não tem telefone nenhum (4 dos 5 chats da instância), e `enviar()` cai no
    // `remote_jid`. Tratar os dígitos do lid como telefone faria um `55` + 15 dígitos que não é
    // ninguém — e é exatamente o caminho que hoje funciona por acaso.
    Http::fake(['*/message/sendText/*' => Http::response(['key' => ['remoteJid' => 'x@lid', 'id' => 'M1']], 200)]);

    app(EvolutionWhatsappService::class)->enviarTexto('281251671978230@lid', 'oi');

    expect(numeroEnviado())->toBe('281251671978230@lid');
});

it('manda o jid clássico cru, sem mexer no número que já está dentro dele', function () {
    Http::fake(['*/message/sendText/*' => Http::response(['key' => ['remoteJid' => 'x@lid', 'id' => 'M1']], 200)]);

    app(EvolutionWhatsappService::class)->enviarTexto('556799844366@s.whatsapp.net', 'oi');

    expect(numeroEnviado())->toBe('556799844366@s.whatsapp.net');
});

it('o país vale para mídia e para áudio, não só para texto', function () {
    // Três endpoints diferentes (`sendText`, `sendMedia`, `sendWhatsAppAudio`) e um destino só:
    // a regra mora na classe, não em cada chamador.
    Http::fake([
        '*/message/sendMedia/*' => Http::response(['key' => ['remoteJid' => 'x@lid', 'id' => 'M2']], 200),
        '*/message/sendWhatsAppAudio/*' => Http::response(['key' => ['remoteJid' => 'x@lid', 'id' => 'M3']], 200),
    ]);

    $servico = app(EvolutionWhatsappService::class);

    $servico->enviarMidia('67999844366', 'image', 'bytes-falsos', 'foto.png', 'image/png', null);
    expect(numeroEnviado())->toBe('5567999844366');

    Http::fake([
        '*/message/sendWhatsAppAudio/*' => Http::response(['key' => ['remoteJid' => 'x@lid', 'id' => 'M3']], 200),
    ]);

    $servico->enviarAudio('67999844366', 'bytes-falsos');
    expect(numeroEnviado())->toBe('5567999844366');
});
