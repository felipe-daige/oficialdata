<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaPendencia;
use App\Models\ConsultaResultado;
use App\Models\IntegracaoStatus;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Saude\PendenciaService;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

/**
 * Reteste PONTA A PONTA da pendência: comando do scheduler → handler → job → provider.
 *
 * Existe porque a primeira versão do handler montava o job por conta própria com
 * `consultasIncluidas: []`, e `FonteRegistry::fontesDe([])` devolve vazio — o job rodava ZERO
 * fontes, nenhuma pendência era entregue e todas viravam estorno 63 h depois. Os testes de
 * unidade de cada peça passavam; só um teste que conta CHAMADAS AO PROVIDER pega isso.
 *
 * 🔴 A fonte ancorada aqui é a `cnd_federal`, que TEM caminho direto por robô
 * (`CndFederalDiretaFonte`). Com o RPA configurado, o `CaminhoDiretoResolver` troca a instância
 * ANTES de o provider ser chamado: o fake abaixo nunca roda, `$fake->chamadas` fica vazio, e cada
 * caso passa ~236 s EMITINDO CERTIDÃO DE VERDADE no portal da Receita — a suíte gastando a cadência
 * de uma origem pública. Foi o estado entre `9487ceea` e este commit.
 *
 * Por isso o `beforeEach` zera `rpa.token`: o assunto aqui é a máquina de reteste da pendência sobre
 * o provider PAGO, e o caminho direto é história de `CndFederalDiretaTest`. A trava é LOCAL de
 * propósito — `RPA_TOKEN=""` no `phpunit.xml` parece a solução óbvia e é pior: medido, derruba 33
 * testes de catálogo que afirmam que fonte de RPA é vendável, para consertar 15.
 *
 * O caso `a pendência não sai pelo robô…` no fim do arquivo é o alarme: se a trava cair, ele falha
 * antes de alguém descobrir pelo relógio.
 */
beforeEach(function () {
    Cache::flush();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'teste');
    // 🔴 Sem isto o reteste sai pelo ROBÔ e emite certidão de verdade — ver o cabeçalho.
    // `RpaClient::configurado()` só olha o token, e é ele que `CndFederalDiretaFonte::pronta()` exige.
    config()->set('rpa.token', null);

    $this->user = User::factory()->create();

    // `participantes.cliente_id` é NOT NULL (docs/plataforma/identidade/README.md §F1): todo participante
    // existe no contexto de um cliente.
    $this->cliente = Cliente::create([
        'user_id' => $this->user->id,
        'documento' => '99888777000166',
        'razao_social' => 'CLIENTE TESTE LTDA',
    ]);

    $this->participante = Participante::create([
        'user_id' => $this->user->id,
        'cliente_id' => $this->cliente->id,
        'documento' => '11222333000181',
        'razao_social' => 'ALVO TESTE LTDA',
        'uf' => 'SP',
        'municipio' => 'São Paulo',
    ]);

    $this->lote = ConsultaLote::create([
        'user_id' => $this->user->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'fontes_selecionadas' => ['cnd_federal'],
        'processado_em' => now(),
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $this->lote->id,
        'participante_id' => $this->participante->id,
        'status' => 'erro',
        'resultado_dados' => [
            '_alvo_contexto' => ['documento' => '11222333000181', 'uf' => 'SP'],
            '_fontes_erro' => ['cnd_federal' => ['codigo' => 615, 'tentativas' => 1]],
            'matriz_filial' => 'Matriz',
        ],
    ]);

    IntegracaoStatus::create([
        'chave' => 'cnd_federal', 'nome' => 'CND Federal', 'grupo' => 'consultas',
        'familia' => 'fiscal', 'ordem' => 1, 'status' => IntegracaoStatus::STATUS_OPERACIONAL,
        'origem' => IntegracaoStatus::ORIGEM_AUTO,
    ]);
});

/** Provider fake que conta chamadas e devolve o que o teste mandar. */
function providerFake(RespostaProvider $resposta): object
{
    $fake = new class($resposta) implements ConsultaProvider
    {
        public array $chamadas = [];

        public function __construct(private RespostaProvider $resposta) {}

        public function nome(): string
        {
            return 'infosimples';
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            $this->chamadas[] = ['slug' => $slug, 'params' => $params];

            return $this->resposta;
        }
    };

    app()->instance(\App\Services\Consultas\Providers\InfoSimplesProvider::class, $fake);
    app()->bind(ConsultaProvider::class, fn () => $fake);

    return $fake;
}

function pendenciaDe(User $user, ConsultaLote $lote, Participante $p): ConsultaPendencia
{
    return app(PendenciaService::class)->pendurar(
        userId: $user->id, loteId: $lote->id, fonte: 'cnd_federal',
        alvoTipo: 'participante', alvoId: $p->id, alvoDocumento: '11222333000181',
        valorRetido: 3.00, codigo: 615, mensagem: 'origem fora',
    );
}

it('o reteste CHAMA o provider de verdade (regressão: job rodava zero fontes)', function () {
    $fake = providerFake(new RespostaProvider('retry', 615, [], 'ainda fora', billable: false));

    $p = pendenciaDe($this->user, $this->lote, $this->participante);
    $p->update(['proximo_reteste_em' => now()->subMinute()]);

    $this->artisan('consultas:reprocessar-pendencias')->assertSuccessful();

    expect($fake->chamadas)->not->toBeEmpty();
});

it('o alvo do reteste leva matriz_filial e município (senão consulta o CNPJ errado)', function () {
    $fake = providerFake(new RespostaProvider('retry', 615, [], null, billable: false));

    $p = pendenciaDe($this->user, $this->lote, $this->participante);
    $p->update(['proximo_reteste_em' => now()->subMinute()]);

    $this->artisan('consultas:reprocessar-pendencias')->assertSuccessful();

    // CND Federal consulta a raiz da MATRIZ; sem o indicador oficial persistido, a fonte cairia
    // na heurística da ordem do CNPJ (incidente real do lote #220).
    expect($fake->chamadas[0]['params'])->toHaveKey('cnpj');
});

it('reteste bem-sucedido entrega, mantém a cobrança e respeita o canal do aviso', function (?string $origem) {
    Illuminate\Support\Facades\Notification::fake();
    $this->lote->update(['origem' => $origem]);

    providerFake(new RespostaProvider('sucesso', 200, [
        'code' => 200,
        'data' => [['certidao_codigo' => 'ABC123', 'situacao' => 'Regular', 'normalizado_situacao' => 'Regular']],
    ], null, billable: true));

    $saldoAntes = app(SaldoService::class)->getBalance($this->user);

    $p = pendenciaDe($this->user, $this->lote, $this->participante);
    $p->update(['proximo_reteste_em' => now()->subMinute()]);

    $this->artisan('consultas:reprocessar-pendencias')->assertSuccessful();

    expect($p->fresh()->status)->toBe(ConsultaPendencia::STATUS_ENTREGUE);
    // Entregou: o valor retido NÃO volta (a cobrança original vira definitiva).
    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldoAntes);

    if ($origem === ConsultaLote::ORIGEM_API) {
        Illuminate\Support\Facades\Notification::assertNothingSent();
        expect($p->fresh()->notificada_em)->toBeNull();
    } else {
        Illuminate\Support\Facades\Notification::assertSentTo(
            $this->user,
            \App\Notifications\ConsultaPendenteResolvida::class,
        );
        expect($p->fresh()->notificada_em)->not->toBeNull();
    }
})->with(['plataforma' => null, 'API' => ConsultaLote::ORIGEM_API]);

it('re-falha só reagenda, sem estornar nem entregar', function () {
    providerFake(new RespostaProvider('retry', 615, [], 'ainda fora', billable: false));

    $saldoAntes = app(SaldoService::class)->getBalance($this->user);

    $p = pendenciaDe($this->user, $this->lote, $this->participante);
    $p->update(['proximo_reteste_em' => now()->subMinute()]);

    $this->artisan('consultas:reprocessar-pendencias')->assertSuccessful();

    $p = $p->fresh();
    expect($p->status)->toBe(ConsultaPendencia::STATUS_AGUARDANDO)
        ->and($p->tentativas)->toBe(1)
        ->and($p->proximo_reteste_em->isFuture())->toBeTrue();
    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldoAntes);
});

it('o reteste NÃO destrói o contexto rico do alvo', function () {
    providerFake(new RespostaProvider('retry', 615, [], null, billable: false));

    $p = pendenciaDe($this->user, $this->lote, $this->participante);
    $p->update(['proximo_reteste_em' => now()->subMinute()]);

    $this->artisan('consultas:reprocessar-pendencias')->assertSuccessful();

    // `gravarContextoAlvo` SOBRESCREVE `_alvo_contexto` com o alvo do job: montar um alvo pobre
    // apagaria uf/município/data de abertura para todas as reconsultas seguintes.
    $contexto = (array) (ConsultaResultado::where('consulta_lote_id', $this->lote->id)
        ->value('resultado_dados')['_alvo_contexto'] ?? []);

    expect($contexto)->toHaveKey('uf')
        ->and($contexto['uf'])->toBe('SP');
});

/**
 * 🔴 A trava do robô, dita em voz alta.
 *
 * O reteste desta pendência tem de sair pelo provider PAGO, e não pelo `CndFederalDiretaFonte`. Não
 * é preferência de caminho: teste que aciona o RPA emite certidão de verdade no portal do órgão,
 * gasta a cadência da origem e leva minutos por caso.
 *
 * Se este caso falhar, a causa é o `config()->set('rpa.token', null)` do `beforeEach` ter sumido ou
 * deixado de bastar (por exemplo: `pronta()` da fonte direta parar de olhar `configurado()`). Não
 * "conserte" ajustando a expectativa — o vermelho aqui é o alarme de que a suíte voltou a falar com
 * a Receita.
 */
it('a pendência não sai pelo robô — a suíte nunca fala com o portal da Receita', function () {
    $resolver = app(App\Services\Consultas\CaminhoDiretoResolver::class);
    $federal = app(App\Services\Consultas\Fontes\CndFederalFonte::class);

    expect(app(App\Services\Rpa\RpaClient::class)->configurado())->toBeFalse()
        ->and($resolver->efetiva($federal, ['documento' => '11222333000181', 'tipo_pessoa' => 'PJ', 'uf' => 'SP']))
        ->toBeInstanceOf(App\Services\Consultas\Fontes\CndFederalFonte::class);
});

/**
 * 🔴 Regressão do lote 571 (2026-09-04): o e-mail "Resultado disponível" sobre uma CND que a
 * Receita nunca emitiu.
 *
 * `CndFederalDiretaFonte::normalizar()` passou a produzir BLOCO também no `retry`, para a fonte não
 * sumir da tela (lote 564). O bloco é de TELA; quem diz se houve resposta é o status. Como o
 * gravador testava "bloco não-vazio", a fonte deixou de entrar em `_fontes_erro` — e este comando,
 * que lê exatamente esse mapa, deu a pendência por entregue no PRIMEIRO ciclo, encerrou-a e mandou
 * o e-mail. Quatro clientes-lote receberam a mensagem sobre um resultado INDETERMINADO.
 */
it('bloco de tela no retry não vira entrega: nada de e-mail sobre resultado que não veio', function () {
    Illuminate\Support\Facades\Notification::fake();

    // A forma exata do lote 571: bloco visível, `_fontes_meta` dizendo `retry`, e `_fontes_erro`
    // ausente (o buraco de escrita já fechado no job — aqui vale a segunda tranca do comando).
    ConsultaResultado::where('consulta_lote_id', $this->lote->id)->update([
        'resultado_dados' => [
            '_alvo_contexto' => ['documento' => '11222333000181', 'uf' => 'SP'],
            'cnd_federal' => ['status' => 'INDETERMINADO', 'mensagem' => 'não concluiu desta vez'],
            '_fontes_meta' => ['cnd_federal' => ['status' => 'retry', 'codigo' => 0, 'billable' => false]],
        ],
    ]);

    providerFake(new RespostaProvider('retry', 615, [], 'ainda fora', billable: false));

    $p = pendenciaDe($this->user, $this->lote, $this->participante);
    $p->update(['proximo_reteste_em' => now()->subMinute()]);

    $this->artisan('consultas:reprocessar-pendencias')->assertSuccessful();

    expect($p->fresh()->status)->toBe(ConsultaPendencia::STATUS_AGUARDANDO);
    Illuminate\Support\Facades\Notification::assertNothingSent();
});

/**
 * O outro lado do mesmo defeito: o GRAVADOR. Uma fonte em `retry` que produz bloco não pode limpar
 * a própria marca de erro — sem a marca, `RetryConsultaService::pendentesRetry` nunca oferece o
 * botão "Reconsultar" e `FecharRetryService` trata a re-falha como entrega (não estorna).
 */
it('gravar() não apaga _fontes_erro de fonte que só produziu bloco de tela', function () {
    $persistencia = app(App\Services\Consultas\Persistencia\PersistenciaCnpj::class);

    $persistencia->marcarErroFonte(
        $this->lote->id, 'participante', $this->participante->id, 'cnd_federal',
        'integracao', 'retry', 615,
    );

    $persistencia->gravar($this->lote->id, 'participante', $this->participante->id, new App\Services\Consultas\Dto\ResultadoFonte(
        'cnd_federal',
        ['cnd_federal' => ['status' => 'INDETERMINADO', 'mensagem' => 'não concluiu desta vez']],
        'retry', 0.40, 'não concluiu desta vez', billable: false, codigo: 615,
    ));

    $dados = (array) ConsultaResultado::where('consulta_lote_id', $this->lote->id)
        ->where('participante_id', $this->participante->id)
        ->value('resultado_dados');

    expect($dados['_fontes_erro'] ?? [])->toHaveKey('cnd_federal')
        // O bloco continua na tela: o conserto separa visibilidade de contabilidade, não some com o card.
        ->and($dados['cnd_federal']['status'])->toBe('INDETERMINADO');
});

it('reteste que volta FATAL encerra a pendência na hora — não reagenda até expirar', function () {
    // A pendência nasce de `615` (origem fora, transitório). Depois a origem volta e passa a
    // responder `fatal`: parâmetro nosso errado, credencial vencida, documento recusado. Nenhum
    // desses vira `200` por insistência — o `entregou()` diz "não entregou" e o comando reagendava,
    // então o dinheiro do cliente ficava preso 63 h e a sonda batia naquela porta a cada ciclo.
    // Foi assim que 5 CNPJs de DV inválido mantiveram a CNDT fora da venda o dia 2026-09-14 inteiro.
    providerFake(new RespostaProvider('fatal', 604, [], 'consulta não validada', billable: false));

    $saldoAntes = app(SaldoService::class)->getBalance($this->user);

    $p = pendenciaDe($this->user, $this->lote, $this->participante);
    $p->update(['proximo_reteste_em' => now()->subMinute()]);

    $this->artisan('consultas:reprocessar-pendencias')->assertSuccessful();

    $p = $p->fresh();

    expect($p->status)->toBe(ConsultaPendencia::STATUS_ESTORNADA)
        ->and($p->encerrada_em)->not->toBeNull();

    expect(app(SaldoService::class)->getBalance($this->user->fresh()))
        ->toBe($saldoAntes + 3.00);
});

it('reteste que volta RETRY segue reagendando — instabilidade merece a escada inteira', function () {
    providerFake(new RespostaProvider('retry', 615, [], 'ainda fora', billable: false));

    $p = pendenciaDe($this->user, $this->lote, $this->participante);
    $p->update(['proximo_reteste_em' => now()->subMinute()]);

    $this->artisan('consultas:reprocessar-pendencias')->assertSuccessful();

    expect($p->fresh()->status)->toBe(ConsultaPendencia::STATUS_AGUARDANDO);
});

/**
 * 🔴 Pendência ÓRFÃ: o lote foi apagado depois da pendura. `consulta_pendencias.referencia_id` não
 * tem FK, então a linha sobrevive; o handler não acha o lote e volta sem rodar nada, e o comando,
 * sem resultado para ler, reagendava — a órfã queimava a escada inteira (~63 h) e ficava na tela do
 * cliente como consulta "pendurada" de um lote que nem existe mais (#60 e #62, 2026-09-24).
 */
it('pendência cujo lote sumiu é encerrada com estorno na hora — não reagenda', function () {
    $fake = providerFake(new RespostaProvider('retry', 615, [], 'ainda fora', billable: false));
    $saldoAntes = app(SaldoService::class)->getBalance($this->user);

    $p = pendenciaDe($this->user, $this->lote, $this->participante);
    $p->update(['proximo_reteste_em' => now()->subMinute()]);

    ConsultaResultado::where('consulta_lote_id', $this->lote->id)->delete();
    $this->lote->delete();

    $this->artisan('consultas:reprocessar-pendencias')->assertSuccessful();

    $p = $p->fresh();
    expect($p->status)->toBe(ConsultaPendencia::STATUS_ESTORNADA)
        ->and($p->tentativas)->toBe(0)
        ->and($fake->chamadas)->toBeEmpty();
    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldoAntes + 3.00);
});

/**
 * A mensagem da pendência é a da TENTATIVA MAIS RECENTE. O comando reagendava repassando
 * `$pendencia->ultima_mensagem` — o texto da pendura original ficava congelado pela escada inteira
 * (o "TJGO ainda não está habilitada" de 22/09 seguia na tela dois dias depois de a flag ligar).
 */
it('reagendar grava a mensagem e o código da tentativa nova, não os da pendura', function () {
    providerFake(new RespostaProvider('retry', 616, [], 'a origem respondeu outra coisa agora', billable: false));

    $p = pendenciaDe($this->user, $this->lote, $this->participante);
    $p->update(['proximo_reteste_em' => now()->subMinute()]);

    $this->artisan('consultas:reprocessar-pendencias')->assertSuccessful();

    $p = $p->fresh();
    expect($p->status)->toBe(ConsultaPendencia::STATUS_AGUARDANDO)
        ->and($p->tentativas)->toBe(1)
        ->and($p->ultima_mensagem)->toBe('a origem respondeu outra coisa agora')
        ->and($p->ultimo_codigo)->toBe(616);
});

/**
 * 🔴 O reteste que volta a falhar passa de novo pelo `pendurar()` do job. Enquanto ele era um
 * `updateOrCreate` cego, cada re-falha zerava `tentativas` e empurrava `expira_em` para agora +
 * 63 h: o prazo de retenção nunca vencia, e a escada só acabava porque o `reagendar()` em memória
 * sobrescrevia `tentativas` por acaso de dirty-tracking. Re-pendura de pendência viva só atualiza
 * o diagnóstico (código e mensagem).
 */
it('re-falha no reteste não reinicia a escada nem estica o prazo', function () {
    providerFake(new RespostaProvider('retry', 616, [], 'nova', billable: false));

    $p = pendenciaDe($this->user, $this->lote, $this->participante);
    $expira = now()->addMinutes(100)->startOfSecond();
    $p->update(['proximo_reteste_em' => now()->subMinute(), 'tentativas' => 3, 'expira_em' => $expira]);

    $this->artisan('consultas:reprocessar-pendencias')->assertSuccessful();

    $p = $p->fresh();
    expect($p->tentativas)->toBe(4)
        ->and($p->expira_em->equalTo($expira))->toBeTrue()
        ->and($p->ultima_mensagem)->toBe('nova');
});

it('manda o reteste inteiro do parceiro à fila e ignora uma entrega duplicada', function () {
    Illuminate\Support\Facades\Queue::fake([App\Jobs\ReprocessarPendenciasParceiroJob::class]);
    $this->lote->update(['origem' => ConsultaLote::ORIGEM_PARCEIRO]);
    $fake = providerFake(new RespostaProvider('retry', 615, [], 'ainda fora', billable: false));
    $p = pendenciaDe($this->user, $this->lote, $this->participante);
    $p->update(['proximo_reteste_em' => now()->subMinute()]);
    $this->artisan('consultas:reprocessar-pendencias')->assertSuccessful();
    expect($fake->chamadas)->toBeEmpty()->and($p->fresh()->tentativas)->toBe(0);

    Illuminate\Support\Facades\Queue::assertPushedOn('parceiro', App\Jobs\ReprocessarPendenciasParceiroJob::class);
    $job = Illuminate\Support\Facades\Queue::pushed(App\Jobs\ReprocessarPendenciasParceiroJob::class)->sole();
    app()->call([$job, 'handle']);
    expect($fake->chamadas)->not->toBeEmpty()->and($p->fresh()->tentativas)->toBe(1);
    $n = count($fake->chamadas);
    app()->call([$job, 'handle']);
    expect($fake->chamadas)->toHaveCount($n);
});
