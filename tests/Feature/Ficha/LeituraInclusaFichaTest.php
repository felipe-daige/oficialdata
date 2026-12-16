<?php

use App\Models\FichaPedido;
use App\Models\FichaPessoa;
use App\Models\FichaPessoaPedido;
use App\Models\User;
use App\Services\Ficha\Motor\MotorRelatorios;
use App\Services\Ficha\PedidoFichaService;
use App\Services\Ficha\PessoasFicha;
use App\Support\Ficha\DocumentosFichaPagina;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/* Matrícula e inteiro teor avulsos com a leitura inclusa (15/12/2026): o PDF sai na hora, a leitura chega depois. */

function liLeitura(array $s = []): array
{
    return array_replace(['estado' => 'concluida', 'imovel' => ['matricula' => '48213', 'endereco' => null],
        'donos' => [
            ['nome' => 'MARIA SOUZA PRADO', 'documento' => '11144477735', 'fracao' => '50%', 'estado_civil' => 'casada', 'regime_bens' => 'comunhão parcial', 'ato' => 'R.4', 'falecido' => false,
                'conjuge' => ['nome' => 'JOAO PRADO', 'documento' => '39053344705']],
            ['nome' => 'PEDRO LIMA', 'documento' => null, 'fracao' => '50%', 'estado_civil' => 'solteiro', 'regime_bens' => null, 'ato' => 'R.4', 'falecido' => false, 'conjuge' => null],
        ],
        'onus_vigentes' => [['tipo' => 'Penhora', 'credor' => 'BANCO EXEMPLO', 'valor' => 'R$ 86.400,00', 'data' => '02/03/2024', 'ato' => 'Av.5']],
        'onus_cancelados' => [['tipo' => 'Hipoteca', 'credor' => 'BANCO MODELO', 'ato' => 'R.3', 'ato_cancelamento' => 'Av.4']],
        'transmissoes' => 3, 'alertas' => [['codigo' => 'onus_sem_cancelamento', 'nivel' => 'amarelo', 'texto' => 'Há 1 ônus sem cancelamento registrado.', 'atos' => ['Av.5']],
            ['codigo' => 'transmissoes_proximas', 'nivel' => 'amarelo', 'texto' => 'Mais de uma transmissão em 12 meses (R.2 e R.4).', 'atos' => []]],
        'ressalva' => 'Leitura automática do documento do cartório. Só a certidão do cartório tem fé pública.'], $s);
}

function liPedido(?array $leitura, string $status = FichaPedido::PRONTO, string $doc = 'matricula'): FichaPedido
{
    Storage::disk('local')->put('ficha/pdfs/li.pdf', '%PDF-1.4');

    return FichaPedido::create(['token' => Str::random(40), 'produto' => 'documento-'.$doc, 'user_id' => User::factory()->create(['origem_cadastro' => 'ficha'])->id, 'status' => $status,
        'valor' => 53.05, 'emolumento' => 23.15, 'arquivo_path' => $status === FichaPedido::PRONTO ? 'ficha/pdfs/li.pdf' : null, 'protocolo_oficialdata' => 900, 'pago_em' => now(), 'avisado_pronto_em' => $status === FichaPedido::PRONTO ? now() : null,
        'dados' => ['tipo' => 'documento', 'documento' => $doc, 'imovel' => ['matricula' => '48213', 'cartorio' => '2', 'municipio' => 'Campinas', 'uf' => 'SP'],
            'solicitante' => ['documento' => '52998224725', 'nome' => 'Ana']] + ($leitura === null ? [] : ['motor' => ['leitura' => $leitura]])]);
}

beforeEach(function () {
    Notification::fake();
    Storage::fake('local');
    config(['app.ficha_compra' => true]);
    $this->h = 'https://fichadoimovel.com.br';
});

it('tela: ônus em vigor primeiro, donos com o cônjuge, o que foi cancelado e a ressalva; CPF não aparece', function () {
    $r = $this->get($this->h.'/pedidos/'.liPedido(liLeitura())->token)->assertOk()
        ->assertSeeInOrder(['Baixar o PDF', 'Penhora em vigor', 'BANCO EXEMPLO', 'R$ 86.400,00', 'Quem é dono hoje', 'MARIA SOUZA PRADO', 'Já cancelado', 'Hipoteca'])
        ->assertSee('Casada com JOAO PRADO, comunhão parcial')->assertSee('Solteiro')->assertSee('Av.5')
        ->assertSee('Mais de uma transmissão em 12 meses')->assertDontSee('Há 1 ônus sem cancelamento registrado.')
        ->assertSee('Só a certidão do cartório tem fé pública')->assertSee($this->h.'/app/relatorios/posso-comprar/pedir', false);

    expect($r->getContent())->not->toContain('11144477735')->not->toContain('39053344705');
});

it('tela: sem ônus em vigor a frase é a do leitor, nunca "livre"', function () {
    $this->get($this->h.'/pedidos/'.liPedido(liLeitura(['onus_vigentes' => [], 'alertas' => []]))->token)->assertOk()
        ->assertSee('Não identificamos ônus em vigor neste documento. Confira os atos no PDF.')->assertDontSee('imóvel livre')->assertDontSee('livre de ônus');
});

it('tela: lendo avisa que o PDF já está pronto; indisponível ou parada há mais de 30 minutos, diz que o PDF está completo', function () {
    $lendo = liPedido(['estado' => 'lendo']);
    $this->get($this->h.'/pedidos/'.$lendo->token)->assertOk()->assertSee('Baixar o PDF')->assertSee('Estamos lendo a matrícula')->assertSee('data-lendo', false)
        ->assertSee('class="arquivo-andamento" data-modo="ler"', false)->assertSee('css/arquivo-andamento.css', false);

    $lendo->update(['avisado_pronto_em' => now()->subMinutes(31)]);
    foreach ([$lendo, liPedido(['estado' => 'indisponivel'])] as $p) {
        $this->get($this->h.'/pedidos/'.$p->token)->assertOk()->assertSee('Não conseguimos explicar esta matrícula com segurança. O PDF está completo.')->assertDontSee('data-lendo', false);
    }
});

it('tela: pedido de antes da leitura continua como era', function () {
    $this->get($this->h.'/pedidos/'.liPedido(null)->token)->assertOk()->assertSee('O documento do cartório está pronto.')->assertDontSee('Quem é dono hoje')->assertDontSee('Estamos lendo');
});

it('pronto com a leitura ainda em andamento: o cliente recebe o PDF e o acompanhamento busca a leitura depois', function () {
    $p = liPedido(null, FichaPedido::EM_PRODUCAO);
    $leitura = ['estado' => 'lendo'];
    $motor = Mockery::mock(MotorRelatorios::class);
    $vezes = 0;
    $motor->shouldReceive('situacao')->andReturnUsing(function () use (&$leitura, &$vezes) {
        $vezes++;

        return ['status' => 'pronto', 'motivo' => null, 'em_conferencia' => false, 'fiador_conferencia' => false, 'fiador_tardio' => false, 'devolvido' => 0.0, 'preco' => 53.05,
            'devolvido_cartorio' => null, 'etapa' => null, 'resultado' => null, 'orcamento' => null, 'vigia' => null, 'leitura' => $leitura];
    });
    $motor->shouldReceive('receber')->andReturnNull();
    app()->instance(MotorRelatorios::class, $motor);
    Illuminate\Support\Facades\Cache::put('ficha-devolucao-tardia', 1, now()->addDay());

    app(PedidoFichaService::class)->conferir();
    expect($p->fresh()->status)->toBe(FichaPedido::PRONTO)->and(data_get($p->fresh()->dados, 'motor.leitura.estado'))->toBe('lendo');

    $leitura = liLeitura();
    app(PedidoFichaService::class)->conferir();
    expect(data_get($p->fresh()->dados, 'motor.leitura.estado'))->toBe('concluida')->and(FichaPessoa::count())->toBe(2);

    app(PedidoFichaService::class)->conferir();
    expect($vezes)->toBe(2);
    Notification::assertSentToTimes($p->user, App\Notifications\Ficha\RelatorioFichaProntoNotification::class, 1);
});

it('Pessoas: o dono e o cônjuge com CPF entram como achados na matrícula, sem consulta; sem documento não entra', function () {
    app(PessoasFicha::class)->recolher($p = liPedido(liLeitura()));

    expect(FichaPessoaPedido::with('pessoa')->orderBy('id')->get()->map(fn ($a) => [$a->pessoa->nome, $a->papel, $a->origem, $a->vinculo, $a->consultas])->all())
        ->toBe([['MARIA SOUZA PRADO', 'dono', 'matricula', '50% do imóvel', null], ['JOAO PRADO', 'conjuge', 'matricula', 'cônjuge de MARIA SOUZA PRADO', null]]);
    $this->actingAs($p->user)->get($this->h.'/app/pessoas')->assertOk()->assertSee('Dono, 50% do imóvel')->assertSee('Donos');
});

it('a retenção de 6 meses apaga a leitura, que tem nome e CPF de terceiros', function () {
    $p = liPedido(liLeitura());
    FichaPedido::whereKey($p->id)->update(['created_at' => now()->subMonths(7)]);
    $this->artisan('ficha:apagar-dados-vencidos')->assertSuccessful();

    expect((string) json_encode($p->fresh()->dados))->not->toContain('MARIA')->not->toContain('11144477735')->not->toContain('BANCO');
});

it('o site promete a leitura na matrícula e no inteiro teor, com o limite dela, e só neles', function () {
    foreach (['matricula', 'inteiro-teor'] as $slug) {
        $texto = json_encode(DocumentosFichaPagina::de($slug), JSON_UNESCAPED_UNICODE);
        expect($texto)->toContain('explicad')->toContain('ilegível')->not->toContain('—');
    }
    expect(json_encode(DocumentosFichaPagina::de('certidao-onus')['recebe'], JSON_UNESCAPED_UNICODE))->not->toContain('explicad');
});
