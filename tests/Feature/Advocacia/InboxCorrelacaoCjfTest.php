<?php

use App\Models\CertidaoEmailQuarentena;
use App\Models\CertidaoPedido;
use App\Models\User;
use App\Services\Consultas\Inbox\CertidaoEmailIngestor;
use App\Services\Consultas\Inbox\ImapInboxReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Webklex\PHPIMAP\Address;
use Webklex\PHPIMAP\Attribute;

uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);

beforeEach(function () {
    Storage::fake('local');
    Notification::fake();
    config()->set('consultas.inbox.remetentes_permitidos', ['cjf.jus.br']);
});

/**
 * Mensagem no formato que o webklex 6 entrega — o ponto onde a correlação se perdia. `getTo()`
 * devolve `Attribute` (lista em propriedade PROTEGIDA), e o corpo do CJF vem como PARTE text/html,
 * não como corpo. Medido na caixa real em 2026-09-09.
 */
function mensagemWebklex(array $to, string $textBody = '', array $anexos = [], string $rawExtra = '', string $msgId = 'cjf-1@backend-prod'): object
{
    return new class($to, $textBody, $anexos, $rawExtra, $msgId)
    {
        public array $flags = [];

        public function __construct(
            private array $to,
            private string $textBody,
            private array $anexos,
            private string $rawExtra,
            private string $msgId = 'cjf-1@backend-prod',
        ) {}

        private function atributo(string $nome, array $enderecos): Attribute
        {
            return new Attribute($nome, array_map(
                fn (string $mail) => new Address((object) ['mail' => $mail]),
                $enderecos,
            ));
        }

        public function getFrom(): Attribute
        {
            return $this->atributo('from', ['nao-responda@cjf.jus.br']);
        }

        public function getTo(): Attribute
        {
            return $this->atributo('to', $this->to);
        }

        public function getCc(): Attribute
        {
            return $this->atributo('cc', []);
        }

        public function getHeader(): object
        {
            return (object) ['raw' => "Delivered-To: certidoes@oficialdata.com.br\r\n".$this->rawExtra];
        }

        public function getAttachments(): array
        {
            return array_map(fn (array $a) => new class($a)
            {
                public function __construct(private array $a) {}

                public function getName(): string
                {
                    return (string) $this->a['nome'];
                }

                public function getContent(): string
                {
                    return (string) $this->a['conteudo'];
                }

                public function getMimeType(): string
                {
                    return (string) $this->a['mime'];
                }
            }, $this->anexos);
        }

        public function getDate(): ?object
        {
            return null;
        }

        public function getMessageId(): string
        {
            return $this->msgId;
        }

        public function getUid(): int
        {
            return 1;
        }

        public function getSubject(): string
        {
            return '=?UTF-8?Q?Certid=C3=A3o_Unificada_da_Justi=C3=A7a_Federal?=';
        }

        public function getTextBody(): string
        {
            return $this->textBody;
        }

        public function getHTMLBody(): string
        {
            return '';
        }

        public function setFlag(string $flag): void
        {
            $this->flags[] = $flag;
        }
    };
}

/**
 * Parte text/html do CJF como ela chega DE VERDADE (medido na caixa em 2026-09-09): a lib entrega
 * o pedaço cru — linha de boundary, cabeçalhos da própria parte, linha em branco e só então o HTML
 * em quoted-printable. O documento consultado está lá dentro.
 */
function parteHtmlCjf(string $documentoFormatado = '33.000.167/0001-01'): array
{
    return [
        'nome' => 'e53d642e',
        'mime' => 'text/html',
        'conteudo' => "------=_Part_119206_1037380467.1788876727978\r\n"
            ."X-ETP-DOMAIN-AUTH-TOKEN: 0dc0b511220c2eaf4f1cb3e8c3cb4d0f1499fb701e424a43c2fa05512fbc6329\r\n"
            ."Content-Type: text/html;charset=UTF-8\r\n"
            ."Content-Transfer-Encoding: quoted-printable\r\n"
            ."\r\n"
            .'<html><head><style>.footer { font-size: 10px; }</style></head>'
            ."<body><p>N=C3=BAmero da solicita=C3=A7=C3=A3o: 4255129/2026</p>\r\n"
            .'<p>CPF/CNPJ consultado: '.$documentoFormatado."</p></body></html>\r\n"
            ."------=_Part_119206_1037380467.1788876727978--\r\n",
    ];
}

function parteCertidaoPdf(): array
{
    return ['nome' => 'Certidão Unificada.pdf', 'mime' => 'application/pdf', 'conteudo' => '%PDF-1.7 certidao'];
}

test('sub-endereço do catch-all sobrevive à leitura IMAP (o To do webklex é Attribute, não array)', function () {
    $dto = (new ImapInboxReader)->montarDto(mensagemWebklex(
        ['certidoes-8cf50faf@oficialdata.com.br'],
        anexos: [parteHtmlCjf(), parteCertidaoPdf()],
    ));

    expect($dto)->not->toBeNull()
        ->and($dto->destinatarios)->toContain('certidoes-8cf50faf@oficialdata.com.br')
        ->and($dto->subEnderecoPedido())->toBe('certidoes-8cf50faf@oficialdata.com.br');
});

test('corpo do CJF vem como PARTE text/html: o documento consultado entra no texto de busca', function () {
    $dto = (new ImapInboxReader)->montarDto(mensagemWebklex(
        ['certidoes@oficialdata.com.br'],
        anexos: [parteHtmlCjf(), parteCertidaoPdf()],
    ));

    expect($dto)->not->toBeNull();
    $digitos = preg_replace('/\D/', '', $dto->textoBusca());
    expect($digitos)->toContain('33000167000101')
        ->and($dto->textoBusca())->toContain('4255129/2026')
        ->and($dto->corpo)->not->toContain('=C3=A3');   // quoted-printable decodificado
});

test('o corpo é o texto da parte, não o pedaço MIME cru (o resumo da fila é o que o operador lê)', function () {
    $dto = (new ImapInboxReader)->montarDto(mensagemWebklex(
        ['certidoes@oficialdata.com.br'],
        anexos: [parteHtmlCjf(), parteCertidaoPdf()],
    ));

    // Boundary, token de infra e cabeçalho da parte não são conteúdo: sujam o resumo na tela e
    // enfiam dígito aleatório no texto que `candidatos()` usa pra achar o documento.
    expect($dto->corpo)->toStartWith('Número da solicitação: 4255129/2026')
        ->and($dto->corpo)->not->toContain('=_Part_')
        ->and($dto->corpo)->not->toContain('X-ETP-DOMAIN-AUTH-TOKEN')
        ->and($dto->corpo)->not->toContain('Content-Type')
        ->and($dto->corpo)->not->toContain('font-size');   // CSS do <style> não é texto do e-mail
});

test('cópia de cortesia do CJF (síncrona) não vira fila: sub-endereço sem pedido aberto é ignorado', function () {
    $dto = (new ImapInboxReader)->montarDto(mensagemWebklex(
        ['certidoes-ffffffff@oficialdata.com.br'],
        anexos: [parteHtmlCjf(), parteCertidaoPdf()],
    ));

    expect(app(CertidaoEmailIngestor::class)->processar($dto))->toBe('ignorado')
        ->and(CertidaoEmailQuarentena::count())->toBe(0);
});

/** Pedido TRF aberto com entrega por e-mail, dono de um sub-endereço do catch-all. */
function pedidoTrfComEndereco(int $userId, string $endereco): CertidaoPedido
{
    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($userId), 'user_id' => $userId,
        'documento' => '33000167000101', 'razao_social' => 'PETROLEO BRASILEIRO S A',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return CertidaoPedido::create([
        'user_id' => $userId, 'participante_id' => $pid, 'alvo_tipo' => 'participante',
        'alvo_documento' => '33000167000101', 'tipo' => 'certidao_trf',
        'entrega' => CertidaoPedido::ENTREGA_EMAIL, 'slug_obter' => null,
        'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['tribunal' => 'trf', 'email_envio' => $endereco],
        'solicitado_em' => now(),
    ]);
}

test('certidão assíncrona do CJF finaliza o pedido dono do sub-endereço', function () {
    $user = User::factory()->create();
    $pedido = pedidoTrfComEndereco($user->id, 'certidoes-abc12345@oficialdata.com.br');

    $dto = (new ImapInboxReader)->montarDto(mensagemWebklex(
        ['certidoes-abc12345@oficialdata.com.br'],
        anexos: [parteHtmlCjf(), parteCertidaoPdf()],
    ));

    expect(app(CertidaoEmailIngestor::class)->processar($dto))->toBe('finalizado');
    expect($pedido->refresh()->estado)->toBe(CertidaoPedido::BAIXADA);
    expect(CertidaoEmailQuarentena::count())->toBe(0);
});

// ─── distribuição automática: o que antes virava fila e agora se resolve sozinho ───

/** E-mail do CJF com a certidão anexa, no formato real (parte html + PDF). */
function emailCjfComCertidao(string $destino, string $pdfTexto, string $msgId = 'cjf-auto'): App\Services\Consultas\Inbox\EmailRecebido
{
    return (new ImapInboxReader)->montarDto(mensagemWebklex(
        [$destino],
        anexos: [parteHtmlCjf(), ['nome' => 'Certidão Unificada.pdf', 'mime' => 'application/pdf', 'conteudo' => pdfComTexto($pdfTexto)]],
        msgId: $msgId,
    ));
}

test('cópia de certidão JÁ ENTREGUE é reconhecida pelo código de validação e arquivada fora da fila', function () {
    $user = User::factory()->create();
    // A consulta síncrona já entregou o documento e guardou o código no resultado.
    $loteId = DB::table('consulta_lotes')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => donoTeste($user->id), 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 1,
        'fontes_selecionadas' => json_encode(['certidao_trf']),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('consulta_resultados')->insert([
        'consulta_lote_id' => $loteId, 'alvo_documento' => '33000167000101', 'status' => 'sucesso',
        'resultado_dados' => json_encode(['certidao_trf' => [
            'status' => 'Negativa', 'codigo_validacao' => 'EIFG.KDLN.Q83K.6K91.ZSX9',
            'comprovante_arquivo' => 'comprovantes/1/2026/09/x.pdf',
        ]]),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $pedido = pedidoTrfComEndereco($user->id, 'certidoes-naoehesse@oficialdata.com.br');

    $desfecho = app(CertidaoEmailIngestor::class)->processar(
        emailCjfComCertidao('certidoes@oficialdata.com.br', textoCertidaoCjf())
    );

    expect($desfecho)->toBe('arquivado')
        ->and(CertidaoEmailQuarentena::acionaveis()->count())->toBe(0)      // não pede humano
        ->and(CertidaoEmailQuarentena::first()->motivo)->toBe(CertidaoEmailQuarentena::MOTIVO_DUPLICATA)
        ->and($pedido->refresh()->estado)->toBe(CertidaoPedido::SOLICITADA); // e não finaliza o pedido errado
});

test('cível × criminal do mesmo alvo: a classe lida no PDF desempata sem humano', function () {
    $user = User::factory()->create();
    $civel = pedidoTrfComEndereco($user->id, 'certidoes-11111111@oficialdata.com.br');
    $criminal = CertidaoPedido::create([
        'user_id' => $user->id, 'participante_id' => $civel->participante_id, 'alvo_tipo' => 'participante',
        'alvo_documento' => '33000167000101', 'tipo' => 'certidao_trf_criminal',
        'entrega' => CertidaoPedido::ENTREGA_EMAIL, 'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['tribunal' => 'trf'], 'solicitado_em' => now(),
    ]);

    // Chega na caixa FIXA (sem sub-endereço): casa por documento, e aí os dois pedidos servem.
    $desfecho = app(CertidaoEmailIngestor::class)->processar(
        emailCjfComCertidao('certidoes@oficialdata.com.br', textoCertidaoCjf(classe: 'CRIMINAIS'))
    );

    expect($desfecho)->toBe('finalizado')
        ->and($criminal->refresh()->estado)->toBe(CertidaoPedido::BAIXADA)
        ->and($civel->refresh()->estado)->toBe(CertidaoPedido::SOLICITADA)
        ->and(CertidaoEmailQuarentena::count())->toBe(0);
});

// ─── o CJF recusa emitir: fecha na hora e devolve (lote 786) ───

/** Parte html do e-mail de RECUSA do CJF, como chegou em 2026-09-28 (pedido 4405157/2026). */
function parteHtmlCjfRecusa(): array
{
    return [
        'nome' => '5649e53a',
        'mime' => 'text/html',
        'conteudo' => "------=_Part_1\r\nContent-Type: text/html;charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
            .'<html><body><p>Prezado(a), Informamos que n=C3=A3o foi poss=C3=ADvel gerar a certid=C3=A3o solicitada '
            .'para os tribunais abaixo especificados pelo site da Certid=C3=A3o Unificada.</p>'
            .'<p>Tribunal Regional Federal da 1=C2=AA Regi=C3=A3o</p><p>N=C3=BAmero da solicita=C3=A7=C3=A3o: 4405157/2026</p>'
            ."<p>CPF/CNPJ consultado: 47.960.950/0001-21</p></body></html>\r\n------=_Part_1--\r\n",
    ];
}

test('🔴 o CJF recusa emitir (sem PDF): pedido fecha na hora, o valor volta e o card diz o site de cada TRF', function () {
    $user = User::factory()->create();
    $pedido = pedidoTrfComEndereco($user->id, 'certidoes-3baa77ea@oficialdata.com.br');
    $loteId = DB::table('consulta_lotes')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => donoTeste($user->id), 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 1,
        'fontes_selecionadas' => json_encode(['certidao_trf']),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('consulta_resultados')->insert([
        'consulta_lote_id' => $loteId, 'participante_id' => $pedido->participante_id, 'status' => 'sucesso',
        'resultado_dados' => json_encode(['certidao_trf' => ['status' => 'Em andamento']]),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $pedido->update(['consulta_lote_id' => $loteId, 'alvo_contexto' => ['preco' => ['total' => 1.0]]]);
    \App\Models\SaldoTransacao::create([
        'user_id' => $user->id, 'amount' => -1.0, 'balance_after' => 10, 'type' => 'consulta_lote',
        'source_type' => \App\Models\ConsultaLote::class, 'source_id' => $loteId,
    ]);

    $dto = (new ImapInboxReader)->montarDto(mensagemWebklex(
        ['certidoes-3baa77ea@oficialdata.com.br'],
        anexos: [parteHtmlCjfRecusa()],
        msgId: 'cjf-recusa-1',
    ));

    expect(app(CertidaoEmailIngestor::class)->processar($dto))->toBe('nao_emitida')
        ->and($pedido->refresh()->estado)->toBe(CertidaoPedido::FALHOU)
        ->and(DB::table('credit_transactions')->where('source_type', CertidaoPedido::class)
            ->where('source_id', $pedido->id)->where('type', 'consulta_refund')->sum('amount'))->toEqual(1.0)
        // Registro do e-mail fica como evidência, fora da fila do operador.
        ->and(CertidaoEmailQuarentena::whereNull('resolvido_em')->count())->toBe(0);

    $bloco = json_decode(DB::table('consulta_resultados')->where('consulta_lote_id', $loteId)->value('resultado_dados'), true)['certidao_trf'];
    expect($bloco['status_consulta'])->toBe('INDISPONIVEL')
        ->and($bloco['mensagem'])->toContain('valor já voltou')
        ->and(array_unique(array_column($bloco['regioes'], 'resultado')))->toBe(['nao_emitida'])
        ->and($bloco['complemento']['pendente'])->toBeFalse();

    // Reentrega do mesmo e-mail não devolve duas vezes.
    app(CertidaoEmailIngestor::class)->processar($dto);
    expect(DB::table('credit_transactions')->where('source_id', $pedido->id)->where('type', 'consulta_refund')->count())->toBe(1);
});

test('recusa do CJF sem pedido identificado pelo ENDEREÇO não fecha nada (nunca por heurística)', function () {
    $user = User::factory()->create();
    $pedido = pedidoTrfComEndereco($user->id, 'certidoes-11112222@oficialdata.com.br');

    // Chegou na caixa fixa, não no sub-endereço do pedido — mesmo documento, mas sem correlação exata.
    $dto = (new ImapInboxReader)->montarDto(mensagemWebklex(
        ['certidoes@oficialdata.com.br'],
        anexos: [parteHtmlCjfRecusa()],
        msgId: 'cjf-recusa-2',
    ));
    app(CertidaoEmailIngestor::class)->processar($dto);

    expect($pedido->refresh()->estado)->toBe(CertidaoPedido::SOLICITADA);
});

test('lote que não cobrou nada (cortesia/admin) fecha na recusa do CJF SEM devolver — dinheiro não se inventa', function () {
    $user = User::factory()->create();
    $pedido = pedidoTrfComEndereco($user->id, 'certidoes-00aa00aa@oficialdata.com.br');
    $loteId = DB::table('consulta_lotes')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => donoTeste($user->id), 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 0,
        'fontes_selecionadas' => json_encode(['certidao_trf']), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $pedido->update(['consulta_lote_id' => $loteId]);

    $dto = (new ImapInboxReader)->montarDto(mensagemWebklex(['certidoes-00aa00aa@oficialdata.com.br'], anexos: [parteHtmlCjfRecusa()], msgId: 'cjf-recusa-3'));

    expect(app(CertidaoEmailIngestor::class)->processar($dto))->toBe('nao_emitida')
        ->and($pedido->refresh()->estado)->toBe(CertidaoPedido::FALHOU)
        ->and(DB::table('credit_transactions')->where('source_id', $pedido->id)->where('type', 'consulta_refund')->count())->toBe(0);
});
