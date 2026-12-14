<?php

use App\Models\CertidaoPedido;
use App\Models\ConsultaResultado;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Cartorio\CertidaoRiTipoPedido as T;
use App\Services\Consultas\Cartorio\CertidaoRiTipoRobo;
use App\Services\Consultas\Cartorio\ExpedienteCartorio;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\FonteRegistry;
use App\Services\Rpa\RpaClient;
use App\Support\Onr\CertidoesRiTipo as C;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

// Correções da revisão independente de 01/12/2026 (certidões por tipo, F2a).

beforeEach(function () {
    Queue::fake();
    Notification::fake();
    config([
        'consultas.registradores.certidoes_tipo.habilitado' => true,
        'consultas.registradores.certidoes_tipo.somente_admin' => false,
        'consultas.registradores.certidoes_tipo.limite_pedidos' => -1,
        'rpa.token' => 'teste', 'rpa.onr.base_url' => 'http://rpa-onr:3000',
    ]);
});

function crvDono(bool $admin = false): User
{
    $u = User::factory()->create(['credits' => 500, 'cnpj' => '19131243000197', 'cpf' => null, 'is_admin' => $admin]);
    SaldoTransacao::create(['user_id' => $u->id, 'type' => 'purchase', 'amount' => 500, 'balance_after' => 500]);

    return $u;
}

function crvDados(array $mais = []): array
{
    return $mais + ['produto' => 'registradores_certidao_onus', 'uf' => 'SP', 'municipio' => 'São Paulo', 'cartorio' => 1,
        'pedido_por' => '4', 'campos' => ['matricula' => '19097']];
}

function crvProtocolado(User $u, string $prazo = '5 Dia(s) útel(eis)', string $protocolo = 'P26120100001D', array $dados = []): CertidaoPedido
{
    $s = app(T::class);
    $p = $s->pedirCotacao($u, crvDados($dados));
    $s->registrarCotacao($p, ['estado' => 'SUCESSO', 'modo' => 'tabelado', 'emolumento' => 57.57, 'prazo' => $prazo]);
    $p = $p->fresh();
    $s->confirmar($p, $u, $p->correlacao['versao']);
    $s->registrarProtocolo($p->fresh(), $protocolo);

    return $p->fresh();
}

function crvCard(?int $userId): array
{
    return collect(app(CatalogoFontesAvulsas::class)->grupos(null, $userId))->pluck('fontes')->flatten(1)
        ->keyBy('chave')['registradores_certidao_onus'];
}

it('portão aberto: o card nunca entra no carrinho genérico e leva à tela própria só para quem pode pedir', function () {
    Http::preventStrayRequests();
    $u = crvDono();
    $card = crvCard($u->id);
    expect($card['selecionavel'])->toBeFalse()->and($card['estado'])->toBe('orcamento')
        ->and($card['orcamento_url'])->toBe(route('app.consulta.certidoes-imovel'));

    config(['consultas.registradores.certidoes_tipo.somente_admin' => true]);
    expect(crvCard($u->id)['estado'])->toBe('em_breve')->and(crvCard($u->id)['selecionavel'])->toBeFalse()
        ->and(crvCard(crvDono(admin: true)->id)['orcamento_url'])->toBe(route('app.consulta.certidoes-imovel'))
        ->and(crvCard(null)['estado'])->toBe('em_breve');
});

it('a conferência respeita o prazo que o cartório cotou e não lê o portal a cada 30 s', function () {
    $f = app(FonteRegistry::class)->get('registradores_certidao_onus');
    $dia = ExpedienteCartorio::de($f->expediente())->minutosPorDiaUtil();
    $t = now()->setTimezone('America/Sao_Paulo')->next('Monday')->setTime(10, 0);
    $f->usarPrazoEntregaMinutos(null);
    expect($f->limiteConferenciaEm($t)->equalTo(ExpedienteCartorio::de($f->expediente())->somarMinutosUteis($t, 10 * $dia)))->toBeTrue();
    $f->usarPrazoEntregaMinutos(15 * $dia);
    expect($f->limiteConferenciaEm($t)->equalTo(ExpedienteCartorio::de($f->expediente())->somarMinutosUteis($t, 45 * $dia)))->toBeTrue()
        ->and($f->intervaloVerificacaoSegundos())->toBeGreaterThanOrEqual(600);
    $f->usarPrazoEntregaMinutos(null);
});

it('o prazo do pedido não herda o prazo de outro pedido guardado na fonte compartilhada', function () {
    Http::preventStrayRequests();
    $f = app(FonteRegistry::class)->get('registradores_certidao_onus');
    $dia = ExpedienteCartorio::de($f->expediente())->minutosPorDiaUtil();
    $f->usarPrazoEntregaMinutos(240); // como deixaria a conferência de um pedido de 4 h
    $p = app(T::class)->pedirCotacao(crvDono(), crvDados());
    app(T::class)->registrarCotacao($p, ['estado' => 'SUCESSO', 'modo' => 'tabelado', 'emolumento' => 57.57, 'prazo' => '5 Dia(s) útel(eis)']);
    expect($p->fresh()->alvo_contexto['prazo_minutos'])->toBe(5 * $dia);
    $f->usarPrazoEntregaMinutos(null);
});

/** Robô de conferência: listagem e documento do pedido, como o nó responde. */
function crvConferencia(string $protocolo, ?string $pdf): void
{
    Http::fake(function ($r) use ($protocolo, $pdf) {
        if (str_ends_with($r->url(), '/onr/certidao/listagem')) {
            return Http::response(['estado' => 'SUCESSO', 'pedidos' => $pdf === null ? []
                : [['numero_pedido' => $protocolo, 'itens' => [['anexo_id' => 'Certidao01']]]]]);
        }
        if (str_ends_with($r->url(), '/onr/certidao/documento') && $pdf !== null) {
            $arquivo = "rpa/ridigital/certidao/{$protocolo}/Certidao01.pdf";
            Storage::disk('local')->put($arquivo, $pdf);

            return Http::response(['estado' => 'SUCESSO', 'arquivo' => $arquivo, 'sha256' => hash('sha256', $pdf),
                'prova' => ['achado' => true, 'tipo' => 'validador_onr', 'codigo' => 'GP4MD-3MDPV-HEDY6-L6XHN']]);
        }

        return Http::response([], 404);
    });
}

it('entrega: a conferência do inteiro teor baixa o PDF e o card fecha em sucesso, sem estorno', function () {
    Storage::fake('local');
    $u = crvDono();
    $p = crvProtocolado($u);
    crvConferencia('P26120100001D', pdfComValidador('GP4MD-3MDPV-HEDY6-L6XHN'));
    $this->travel(2)->minutes();
    app(CertidaoPedidoService::class)->verificar($p->fresh());

    $p = $p->fresh();
    expect($p->estado)->toBe(CertidaoPedido::BAIXADA)->and($p->arquivo_path)->not->toBeNull()
        ->and(ConsultaResultado::where('consulta_lote_id', $p->consulta_lote_id)->sole()->resultado_dados['registradores_certidao_onus']['status_consulta'])
        ->toBe('SUCESSO')
        ->and(SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_refund')->count())->toBe(0);
});

it('expiração: sem documento até o limite, o valor volta uma vez só', function () {
    Storage::fake('local');
    $u = crvDono();
    $p = crvProtocolado($u);
    crvConferencia('P26120100001D', null);
    $this->travel(3)->days();
    app(CertidaoPedidoService::class)->verificar($p->fresh());
    expect($p->fresh()->estado)->toBeIn(CertidaoPedido::ABERTOS);

    $this->travel(30)->days();
    app(CertidaoPedidoService::class)->verificar($p->fresh());
    app(T::class)->estornarSemAto($p->fresh(), 'tarde', comProva: true);
    app(CertidaoPedidoService::class)->verificar($p->fresh());

    expect($p->fresh()->estado)->toBe(CertidaoPedido::FALHOU)
        ->and(SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_refund')->count())->toBe(1)
        ->and(T::rotulo($p->fresh()))->toBe('Encerrado sem entrega, valor devolvido');
});

it('a mesma certidão ainda em emissão não é pedida de novo; a que foi devolvida pode', function () {
    Http::preventStrayRequests();
    $u = crvDono();
    $p = crvProtocolado($u);
    $this->travel(11)->days();
    expect(fn () => app(T::class)->pedirCotacao($u, crvDados()))->toThrow(Illuminate\Validation\ValidationException::class, 'já pediu');

    $p->update(['estado' => CertidaoPedido::FALHOU]);
    expect(app(T::class)->pedirCotacao($u, crvDados())->estado)->toBe(T::COTANDO);
});

it('os campos valem em qualquer ordem', function () {
    expect(C::validar('registradores_documento_arquivado', '4', ['ato' => '3', 'matricula' => '19097']))
        ->toBe(['matricula' => '19097', 'ato' => '3']);
});

/** Robô só de cotação, para os textos ao cliente. */
function crvCotar(array $resposta, array $dados = []): CertidaoPedido
{
    Http::preventStrayRequests();
    app()->instance(RpaClient::class, new class($resposta) extends RpaClient
    {
        public function __construct(private array $r) {}

        public function riCertidaoTipoPreparar(array $pedido): array
        {
            return $this->r;
        }
    });
    $p = app(T::class)->pedirCotacao(crvDono(), crvDados($dados));
    app(CertidaoRiTipoRobo::class)->cotar($p);

    return $p->fresh();
}

it('a cotação confere o portão do robô e a finalidade antes de qualquer débito', function () {
    $base = ['estado' => 'SUCESSO', 'modo' => 'tabelado', 'emolumento' => 57.57, 'prazo' => '5 Dia(s) útel(eis)', 'finalidades' => ['1', '2']];
    expect(crvCotar($base + ['pedido_permitido' => false])->erro)->toContain('temporariamente indisponíveis')
        ->and(crvCotar($base + ['pedido_permitido' => true], ['finalidade' => '5', 'cartorio' => 2])->erro)->toContain('finalidade')
        ->and(crvCotar($base + ['pedido_permitido' => true], ['cartorio' => 3])->estado)->toBe(T::COTADA);
});

it('textos ao cliente: forma de pedir que o cartório não tem, e dado de lista', function () {
    expect(crvCotar(['estado' => 'TIPO_INDISPONIVEL'])->erro)->toContain('por esta forma de pedir')
        ->and(crvCotar(['estado' => 'DADOS_RECUSADOS', 'mensagem' => 'opção inexistente em ddlProduto'], ['cartorio' => 2])->erro)
        ->toContain('não existe na lista do cartório')->not->toContain('ddl');
});
