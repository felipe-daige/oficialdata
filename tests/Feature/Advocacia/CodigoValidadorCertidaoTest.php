<?php

use App\Models\CertidaoPedido;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte;
use App\Support\Pdf\TextoPdf;
use Illuminate\Support\Facades\Http;

/**
 * O código do validador do ONR, extraído do PDF entregue e persistido.
 *
 * É a PROVA de fé pública do produto: quem recebe a certidão por fora (anexo de processo, e-mail
 * encaminhado) confere a assinatura por esse código, sem depender de nós. Até 2026-08-13 a
 * capacidade existia na fonte e ninguém a chamava — o dado ficava só dentro do PDF.
 *
 * É também o único dado estruturado que sai do documento **sem OCR**: o corpo da certidão é imagem
 * escaneada (matrícula, proprietário, validade), a camada de texto carrega só o link do validador.
 * Medido no PDF real de `P26080508027D` (1,06 MB): 50 streams, 40 inflam, código em 15 ms.
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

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

it('lê o código de dentro do stream comprimido, que é onde ele está no PDF real', function () {
    $texto = TextoPdf::de(pdfComValidador('GP4MD-3MDPV-HEDY6-L6XHN'));

    expect((new RegistradoresCertidaoFonte)->codigoValidador($texto))->toBe('GP4MD-3MDPV-HEDY6-L6XHN');
});

it('não quebra em PDF sem stream inflável — é a maioria das páginas escaneadas', function () {
    // Streams de imagem (JPEG) não inflam. Devolver o cru em vez de estourar é o que mantém a
    // entrega de pé: o documento vale por si, mesmo sem o código.
    $pdf = "%PDF-1.4\nstream\n".random_bytes(64)."\nendstream\n%%EOF";

    expect(TextoPdf::de($pdf))->toBeString()
        ->and((new RegistradoresCertidaoFonte)->codigoValidador(TextoPdf::de($pdf)))->toBeNull();
});

it('persiste o código na entrega e mostra onde conferir', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    \App\Models\ConsultaResultado::create([
        'consulta_lote_id' => $loteId,
        'participante_id' => $participanteId,
        'status' => \App\Models\ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['registradores_certidao' => ['status_consulta' => 'EM_EMISSAO']],
    ]);

    $pedido = CertidaoPedido::create([
        'user_id' => $userId,
        'participante_id' => $participanteId,
        'alvo_tipo' => 'participante',
        'alvo_documento' => '19131243000197',
        'tipo' => 'registradores_certidao',
        'slug_obter' => 'registradores/certid/download',
        'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['numero_pedido' => 'P26080508027D'],
        'alvo_contexto' => ['matricula' => '21916', 'cartorio' => '1', 'municipio' => 'Taquaritinga', 'uf' => 'SP'],
        'tentativas' => 1,
        'consulta_lote_id' => $loteId,
        'solicitado_em' => now()->subHours(5),
        'proxima_verificacao_em' => now()->subMinute(),
    ]);

    Http::fake([
        'api.infosimples.com/*' => Http::response([
            'code' => 200,
            'code_message' => 'A requisição foi processada com sucesso.',
            'header' => ['billable' => true, 'price' => '0.2', 'requested_at' => now()->toIso8601String()],
            'errors' => null,
            'data' => [['site_receipt' => 'https://exemplo.test/certidao.pdf']],
        ], 200),
        'exemplo.test/*' => Http::response(pdfComValidador('GP4MD-3MDPV-HEDY6-L6XHN'), 200, [
            'Content-Type' => 'application/pdf',
        ]),
    ]);

    app(\App\Services\Consultas\CertidaoPedidoService::class)->verificar($pedido);

    // Mesma coluna que as outras certidões do motor usam — não inventa lugar novo.
    expect($pedido->refresh()->certidao_codigo)->toBe('GP4MD-3MDPV-HEDY6-L6XHN');

    $dados = (array) \App\Models\ConsultaResultado::where('consulta_lote_id', $loteId)->first()->resultado_dados;
    $bloco = (array) $dados['registradores_certidao'];

    // 🔴 Carimbado DEPOIS do `enriquecerBloco()`: ele reescreve `identificadores` do zero, e
    // carimbar antes perdia o código exatamente aqui.
    expect($bloco['identificadores']['codigo_validador'])->toBe('GP4MD-3MDPV-HEDY6-L6XHN')
        ->and($bloco['identificadores']['validador_url'])
        ->toBe('https://assinador-web.onr.org.br/docs/GP4MD-3MDPV-HEDY6-L6XHN')
        // E o protocolo continua lá: o carimbo não pode comer o que o enriquecimento pôs.
        ->and($bloco['identificadores']['numero_pedido'])->toBe('P26080508027D');
});

it('PDF sem o código do validador NÃO é entregue — o pedido segue em emissão', function () {
    // 🔴 Decisão invertida em 2026-10-08 (pedido #85, 1º RI de Dourados/MS). Este teste dizia
    // "entrega mesmo sem código — o documento vale por si", e foi exatamente por essa porta que o
    // RECIBO do pedido saiu como certidão paga: o cartório anexou o próprio "Pedido de Certidão" e
    // o `certid/download` passou a responder `200` com ele. Sem o link do validador o PDF não é a
    // certidão; o pedido segue conferindo e a equipe é avisada.
    // Ver `tests/Feature/Advocacia/CertidaoDocumentoProvisorioTest.php`.
    \Illuminate\Support\Facades\Storage::fake('local');
    \Illuminate\Support\Facades\Notification::fake();
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    $pedido = CertidaoPedido::create([
        'user_id' => $userId,
        'participante_id' => $participanteId,
        'alvo_tipo' => 'participante',
        'alvo_documento' => '19131243000197',
        'tipo' => 'registradores_certidao',
        'slug_obter' => 'registradores/certid/download',
        'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['numero_pedido' => 'P26080508027D'],
        'tentativas' => 1,
        'consulta_lote_id' => $loteId,
        'solicitado_em' => now()->subHours(5),
        'proxima_verificacao_em' => now()->subMinute(),
    ]);

    Http::fake([
        'api.infosimples.com/*' => Http::response([
            'code' => 200,
            'code_message' => 'A requisição foi processada com sucesso.',
            'header' => ['billable' => true, 'price' => '0.2', 'requested_at' => now()->toIso8601String()],
            'errors' => null,
            'data' => [['site_receipt' => 'https://exemplo.test/certidao.pdf']],
        ], 200),
        'exemplo.test/*' => Http::response('%PDF-1.4 sem validador %%EOF', 200, ['Content-Type' => 'application/pdf']),
    ]);

    app(\App\Services\Consultas\CertidaoPedidoService::class)->verificar($pedido);

    expect($pedido->refresh()->estado)->toBe(CertidaoPedido::PROCESSANDO)
        ->and($pedido->certidao_codigo)->toBeNull()
        ->and($pedido->arquivo_path)->toBeNull()
        ->and($pedido->proxima_verificacao_em->isFuture())->toBeTrue();
});
