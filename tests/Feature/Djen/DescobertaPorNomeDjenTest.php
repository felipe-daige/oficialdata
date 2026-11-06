<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Services\Djen\DescobertaPorNomeDjen;
use App\Services\Djen\DjenClient;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function djenDubleDescoberta(array ...$paginas): DjenClient
{
    return new class(...$paginas) extends DjenClient
    {
        public array $pedidos = [];

        private array $paginas;

        public function __construct(array ...$paginas)
        {
            $this->paginas = $paginas;
        }

        public function porNomeParte(string $nome, ?string $tribunal = null, int $pagina = 1, ?string $inicio = null, ?string $fim = null): ?array
        {
            $this->pedidos[] = compact('nome', 'tribunal', 'pagina', 'inicio', 'fim');

            return $this->paginas[$pagina - 1] ?? null;
        }
    };
}

function itemDescoberta(string $numero, string $data, array $destinatarios, string $status = 'P'): array
{
    return ['numero_processo' => $numero, 'data_disponibilizacao' => $data, 'status' => $status,
        'siglaTribunal' => 'TJES', 'nomeClasse' => 'PROCEDIMENTO COMUM CÍVEL', 'nomeOrgao' => '1ª Vara',
        'destinatarios' => array_map(fn ($n) => ['nome' => $n], $destinatarios)];
}

test('agrupa publicações por processo, conta e guarda a última data', function () {
    $cliente = djenDubleDescoberta(['count' => 3, 'items' => [
        itemDescoberta('50004767420268080023', '2026-11-05', ['TRANSPORTADORA JOLIVAN LTDA']),
        itemDescoberta('50004767420268080023', '2026-09-10', ['TRANSPORTADORA JOLIVAN LTDA']),
        itemDescoberta('00004589020168080023', '2026-06-01', ['TRANSPORTADORA JOLIVAN LTDA']),
    ]]);

    $r = (new DescobertaPorNomeDjen($cliente))->buscar('TRANSPORTADORA JOLIVAN LTDA', 'TJES');

    expect($r['total'])->toBe(3)
        ->and($r['processos'])->toHaveCount(2)
        // Mais recente primeiro: é o que interessa a quem procura processo ativo.
        ->and($r['processos'][0]['numero_cnj'])->toBe('50004767420268080023')
        ->and($r['processos'][0]['publicacoes'])->toBe(2)
        ->and($r['processos'][0]['ultima_publicacao'])->toBe('2026-11-05')
        ->and($r['processos'][0]['primeira_publicacao'])->toBe('2026-09-10')
        ->and($r['processos'][0]['tribunal'])->toBe('TJES');
});

test('nome exato sem documento conhecido é nome_exato', function () {
    $cliente = djenDubleDescoberta(['count' => 1, 'items' => [
        itemDescoberta('50004767420268080023', '2026-11-05', ['TRANSPORTADORA JOLIVAN LTDA']),
    ]]);

    $r = (new DescobertaPorNomeDjen($cliente))->buscar('Transportadora Jolivan Ltda', 'TJES');

    expect($r['processos'][0]['confianca'])->toBe('nome_exato');
});

test('documento do nosso cadastro bate com o nome: confiança reforçada', function () {
    $user = User::factory()->create();
    $cli = Cliente::create(['user_id' => $user->id, 'documento' => '99888777000166', 'razao_social' => 'CARTEIRA']);
    Participante::create(['user_id' => $user->id, 'cliente_id' => $cli->id, 'documento' => '32438772000104',
        'razao_social' => 'TRANSPORTADORA JOLIVAN LTDA']);

    $cliente = djenDubleDescoberta(['count' => 1, 'items' => [
        itemDescoberta('50004767420268080023', '2026-11-05', ['TRANSPORTADORA JOLIVAN LTDA']),
    ]]);

    $r = (new DescobertaPorNomeDjen($cliente))->buscar('TRANSPORTADORA JOLIVAN LTDA', 'TJES', '32.438.772/0001-04');

    expect($r['processos'][0]['confianca'])->toBe('documento_confere');
});

test('🔴 nome igual em dois documentos do cadastro = homônimo, nunca confirmação', function () {
    $user = User::factory()->create();
    $cli = Cliente::create(['user_id' => $user->id, 'documento' => '99888777000166', 'razao_social' => 'CARTEIRA']);
    foreach (['11222333000181', '44555666000177'] as $doc) {
        Participante::create(['user_id' => $user->id, 'cliente_id' => $cli->id, 'documento' => $doc,
            'razao_social' => 'COMERCIAL SILVA LTDA']);
    }

    $cliente = djenDubleDescoberta(['count' => 1, 'items' => [
        itemDescoberta('50004767420268080023', '2026-11-05', ['COMERCIAL SILVA LTDA']),
    ]]);

    $r = (new DescobertaPorNomeDjen($cliente))->buscar('COMERCIAL SILVA LTDA', 'TJES', '11222333000181');

    expect($r['processos'][0]['confianca'])->toBe('homonimo_possivel');
});

test('destinatário que só CONTÉM o nome pedido é homônimo possível', function () {
    $cliente = djenDubleDescoberta(['count' => 1, 'items' => [
        itemDescoberta('50004767420268080023', '2026-11-05', ['JOAO DA SILVA SAURO E OUTROS']),
    ]]);

    $r = (new DescobertaPorNomeDjen($cliente))->buscar('JOAO DA SILVA', 'TJES');

    expect($r['processos'][0]['confianca'])->toBe('homonimo_possivel');
});

test('publicação cancelada não cria processo na descoberta', function () {
    $cliente = djenDubleDescoberta(['count' => 1, 'items' => [
        itemDescoberta('50004767420268080023', '2026-11-05', ['TRANSPORTADORA JOLIVAN LTDA'], 'C'),
    ]]);

    $r = (new DescobertaPorNomeDjen($cliente))->buscar('TRANSPORTADORA JOLIVAN LTDA', 'TJES');

    expect($r['processos'])->toBe([]);
});

test('DJEN sem resposta na primeira página avisa indisponível, sem inventar lista', function () {
    $r = (new DescobertaPorNomeDjen(djenDubleDescoberta()))->buscar('TRANSPORTADORA JOLIVAN LTDA', 'TJES');

    expect($r['indisponivel'])->toBeTrue()->and($r['processos'])->toBe([]);
});

test('nome curto não vai à origem (a API exige nome de verdade)', function () {
    $cliente = djenDubleDescoberta(['count' => 0, 'items' => []]);
    $real = new class extends DjenClient
    {
        public int $chamadas = 0;

        public function porNomeParte(string $nome, ?string $tribunal = null, int $pagina = 1, ?string $inicio = null, ?string $fim = null): ?array
        {
            $this->chamadas++;

            return parent::porNomeParte($nome, $tribunal, $pagina, $inicio, $fim);
        }
    };

    $r = (new DescobertaPorNomeDjen($real))->buscar('ABC', 'TJES');

    expect($r['indisponivel'])->toBeTrue()->and($r['processos'])->toBe([]);
});

test('cliente também conta como cadastro para reforçar identidade', function () {
    $user = User::factory()->create();
    Cliente::create(['user_id' => $user->id, 'documento' => '32438772000104',
        'razao_social' => 'TRANSPORTADORA JOLIVAN LTDA']);

    $cliente = djenDubleDescoberta(['count' => 1, 'items' => [
        itemDescoberta('50004767420268080023', '2026-11-05', ['TRANSPORTADORA JOLIVAN LTDA']),
    ]]);

    $r = (new DescobertaPorNomeDjen($cliente))->buscar('TRANSPORTADORA JOLIVAN LTDA', null, '32438772000104');

    expect($r['processos'][0]['confianca'])->toBe('documento_confere')
        ->and($cliente->pedidos[0]['tribunal'])->toBeNull();
});
