<?php

use App\Mail\RequerimentoCertidao;
use App\Services\Consultas\Fontes\Advocacia\TjspCriminalSegundoGrauFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Requerimento\RequerimentoEmailProvider;
use App\Services\Consultas\Requerimento\RequerimentoTjspCriminal2g;
use Illuminate\Support\Facades\Mail;

// Este arquivo grava no banco (usuário, processo, pedido de certidão) e não tinha transação: a
// linha sobrevivia ao teste e aparecia nos testes seguintes da mesma rodada.
uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);

beforeEach(function () {
    // Quem assina o requerimento. Em produção vem do `.env` — ver o 🔴 de `advocacia.requerimento`.
    config()->set('advocacia.requerimento.signatario_nome', 'FELIPE DEVECCHI DAIGE');
    config()->set('advocacia.requerimento.signatario_cpf', '000.036.521-00');
    config()->set('advocacia.requerimento.telefone', '(11) 4000-0000');
});

/** Os params que a fonte monta para um pedido de PJ. */
function paramsRequerimento(array $sobrepor = []): array
{
    return array_merge([
        'cnpj' => '63112970000107',
        'razao_social' => 'ACME COMERCIO DE PECAS LTDA',
        'nome' => 'ACME COMERCIO DE PECAS LTDA',
        'email_envio' => 'certidoes-a1b2c3d4@oficialdata.com.br',
        'finalidade' => 'Due diligence imobiliária.',
    ], $sobrepor);
}

test('o requerimento vai para a caixa do DEPRO do TJSP', function () {
    Mail::fake();

    (new RequerimentoEmailProvider)->consultar(
        'tribunal/tjsp/certidao-criminal-2grau-requerimento',
        paramsRequerimento(),
    );

    Mail::assertSent(RequerimentoCertidao::class, fn ($mail) => $mail->hasTo('certidao2instancia@tjsp.jus.br'));
});

test('o Reply-To é o endereço ÚNICO do pedido, não a caixa fixa', function () {
    // 🔴 `MAIL_USERNAME` é `contato@`, e a hospedagem não deixa enviar DE um sub-endereço do
    // catch-all. Se o DEPRO responder ao remetente em vez do campo "E-mail para entrega", é o
    // Reply-To que salva a correlação — sem ele a certidão cairia em `contato@`, fora da trilha.
    Mail::fake();

    (new RequerimentoEmailProvider)->consultar(
        'tribunal/tjsp/certidao-criminal-2grau-requerimento',
        paramsRequerimento(),
    );

    Mail::assertSent(RequerimentoCertidao::class, fn ($mail) => $mail->hasReplyTo('certidoes-a1b2c3d4@oficialdata.com.br'));
});

test('o requerimento viaja como PDF anexo, que é o que o tribunal pede', function () {
    // "Enviar este requerimento, EM ANEXO, para certidao2instancia@tjsp.jus.br".
    Mail::fake();

    (new RequerimentoEmailProvider)->consultar(
        'tribunal/tjsp/certidao-criminal-2grau-requerimento',
        paramsRequerimento(),
    );

    Mail::assertSent(RequerimentoCertidao::class, function ($mail) {
        $mail->assertHasAttachedData($mail->pdf, 'requerimento-certidao-criminal-2g-tjsp.pdf', ['mime' => 'application/pdf']);

        return str_starts_with($mail->pdf, '%PDF');
    });
});

test('a etapa 1 não é faturável: não houve chamada a provedor nenhum', function () {
    Mail::fake();

    $resp = (new RequerimentoEmailProvider)->consultar(
        'tribunal/tjsp/certidao-criminal-2grau-requerimento',
        paramsRequerimento(),
    );

    expect($resp->status)->toBe('sucesso')
        ->and($resp->httpCode)->toBe(200)
        ->and($resp->billable)->toBeFalse()
        ->and($resp->price)->toBe(0.0);
});

test('a resposta ECOA o endereço do pedido, para a correlação não depender do memo', function () {
    Mail::fake();

    $resp = (new RequerimentoEmailProvider)->consultar(
        'tribunal/tjsp/certidao-criminal-2grau-requerimento',
        paramsRequerimento(),
    );

    expect($resp->raw['data'][0]['email_envio'])->toBe('certidoes-a1b2c3d4@oficialdata.com.br')
        ->and($resp->raw['data'][0]['protocolo_interno'])->toStartWith('RQ-');
});

test('SMTP fora do ar vira RETRY — nunca um pedido fantasma cobrado', function () {
    // 🔴 Se o envio falhar e devolvermos "sucesso", o motor abre um `CertidaoPedido` de uma
    // certidão que ninguém requereu: o cliente paga, espera 12 dias e é estornado. Falhar aqui é
    // de graça e o job tenta de novo.
    Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('Connection could not be established'));

    $resp = (new RequerimentoEmailProvider)->consultar(
        'tribunal/tjsp/certidao-criminal-2grau-requerimento',
        paramsRequerimento(),
    );

    expect($resp->status)->toBe('retry')
        ->and($resp->billable)->toBeFalse()
        ->and($resp->price)->toBe(0.0);
});

test('slug desconhecido é FATAL, não um e-mail para o lugar errado', function () {
    Mail::fake();

    $resp = (new RequerimentoEmailProvider)->consultar('tribunal/inexistente/certidao', paramsRequerimento());

    expect($resp->status)->toBe('fatal');
    Mail::assertNothingSent();
});

test('o provider está plugado no resolver — sem isso a fonte não roda', function () {
    expect(app(ProviderResolver::class)->resolver('requerimento_email'))->not->toBeNull();
});

test('o requerimento impresso traz o que o TJSP exige para deferir', function () {
    $html = (new RequerimentoTjspCriminal2g)->html(paramsRequerimento());

    expect($html)
        ->toContain('ACME COMERCIO DE PECAS LTDA')
        // 🔴 O endereço do pedido tem de estar IMPRESSO: é o campo "E-mail para entrega da
        // certidão", e é por ele que o ingestor reconhece a resposta do DEPRO.
        ->toContain('certidoes-a1b2c3d4@oficialdata.com.br')
        ->toContain('Due diligence imobiliária.')
        // A base normativa que o próprio modelo do tribunal cita — é o que torna a certidão gratuita.
        ->toContain('935')
        ->toContain('2356/2016')
        // O requerente é uma PESSOA que assina e se responsabiliza; sem nome não há requerimento.
        ->toContain(config('advocacia.requerimento.signatario_nome'));
});

test('o rótulo do alvo segue o modelo do tribunal: empresa e pessoa não usam o mesmo', function () {
    // O TJSP publica DOIS modelos, e o de PJ rotula o alvo como "Nome da Empresa".
    $r = new RequerimentoTjspCriminal2g;

    $pj = $r->html(paramsRequerimento());
    $pf = $r->html(['cpf' => '11144477735', 'nome' => 'FULANO DE TAL'] + paramsRequerimento(['cnpj' => null]));

    expect($pj)->toContain('Nome da Empresa')->toContain('CNPJ:')
        ->and($pf)->not->toContain('Nome da Empresa')
        ->and($pf)->toContain('CPF:');
});

test('o documento sai formatado, como numa petição — não em dígitos crus', function () {
    expect((new RequerimentoTjspCriminal2g)->html(paramsRequerimento()))->toContain('63.112.970/0001-07');
});

test('sem signatário configurado o requerimento NÃO sai — e o pedido vira retry', function () {
    // 🔴 O modelo do TJSP fecha com "O solicitante se responsabiliza pela veracidade das informações
    // prestadas": peça sem requerente identificado não é requerimento. Falhar aqui é de graça;
    // mandar em branco custa os 5 dias úteis do tribunal e volta indeferido.
    config()->set('advocacia.requerimento.signatario_nome', '');
    Mail::fake();

    $resp = (new RequerimentoEmailProvider)->consultar(
        'tribunal/tjsp/certidao-criminal-2grau-requerimento',
        paramsRequerimento(),
    );

    expect($resp->status)->toBe('retry');
    Mail::assertNothingSent();
});

test('sem o endereço do pedido o requerimento NÃO sai — certidão sem volta é pior que sem ida', function () {
    // O campo "E-mail para entrega da certidão" é a única forma de a certidão voltar para a trilha.
    // Em branco, o TJSP emitiria o documento e ele se perderia — pago e invisível.
    Mail::fake();

    $resp = (new RequerimentoEmailProvider)->consultar(
        'tribunal/tjsp/certidao-criminal-2grau-requerimento',
        paramsRequerimento(['email_envio' => '']),
    );

    expect($resp->status)->toBe('retry');
    Mail::assertNothingSent();
});

test('a fonte pede o provider que existe', function () {
    expect((new TjspCriminalSegundoGrauFonte)->provider())->toBe((new RequerimentoEmailProvider)->nome());
});

test('o smoke não anuncia gasto de provedor que não existe', function () {
    // 🔴 `consulta:smoke-fonte` decide a frase de aviso por esta lista: fora dela, o comando diz
    // "Isto faz 1 consulta PAGA à InfoSimples (~R$0,20-0,26)" — mentira em uma fonte que não fala
    // com provedor nenhum. Treinar o operador a confirmar avisos falsos é como se perde o respeito
    // pelo aviso verdadeiro, que aqui é o de PROTOCOLAR UM PEDIDO REAL no tribunal.
    expect(config('consultas.providers_gratuitos'))->toContain('requerimento_email');
});

test('a fonte NÃO chama a equipe: o requerimento já saiu sozinho', function () {
    // 🔴 Regressão real de 2026-09-10, encontrada em produção pelo dono da conta minutos depois do
    // primeiro e2e: a fonte declarava `FonteAtendimentoAssistido` como "rede de segurança" e o
    // `CertidaoPedidoService::avisarEquipeAssistida` leu isso como *"há trabalho manual PARADO"* —
    // disparando o alerta da fila de operador para um pedido que o robô **já havia protocolado**.
    // Se alguém agisse no alerta, mandaria um SEGUNDO requerimento do mesmo pedido ao tribunal.
    //
    // ⚠️ A fila e o alerta discordavam sobre o que é "assistido": a fila filtra por
    // `provider() === 'assistido'` (`AdminAtendimentoAssistidoController::chavesAssistidas`) e o
    // alerta por `instanceof FonteAtendimentoAssistido`. Esta fonte satisfazia só o segundo, então
    // avisava sobre trabalho que nunca aparecia na tela — o pior formato de alarme falso.
    //
    // A interface significa **"a etapa 1 é HUMANA"**. Aqui ela não é: o `RequerimentoEmailProvider`
    // manda o e-mail. Declarar o contrário é mentir para a máquina.
    expect(new TjspCriminalSegundoGrauFonte)
        ->not->toBeInstanceOf(\App\Services\Consultas\Contracts\FonteAtendimentoAssistido::class);
});

test('criar o pedido não notifica a fila de operador', function () {
    \Illuminate\Support\Facades\Notification::fake();
    Mail::fake();

    $user = \App\Models\User::factory()->create();
    $clienteId = \DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'documento' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA',
        'razao_social' => 'F. D. D. SERVICOS LTDA', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $fonte = new TjspCriminalSegundoGrauFonte;

    app(\App\Services\Consultas\CertidaoPedidoService::class)->criarEmail(
        $fonte,
        ['documento' => '63112970000107', 'tipo_pessoa' => 'PJ'],
        ['status' => \App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO, 'email_envio' => 'certidoes-abc@oficialdata.com.br'],
        $user->id, 'cliente', $clienteId, '63112970000107', null,
    );

    \Illuminate\Support\Facades\Notification::assertNothingSent();
});
