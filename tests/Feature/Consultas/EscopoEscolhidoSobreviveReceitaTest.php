<?php

use App\Jobs\ProcessarConsultaJob;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\TjrjCertidoesProvider;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * ONDE a consulta é feita, escolhido na tela, tem de sobreviver à consulta cadastral da Receita
 * DENTRO do job.
 *
 * `EscopoConsultaEscolhidoTest` prova a precedência no CONTROLLER (escolha vence cadastro) e captura
 * o alvo no despacho — antes de o job rodar. Mas o job roda o cadastro grátis como primeira fonte, e
 * aquele passo reescrevia `uf` e `municipio` com o endereço da Receita sem perguntar de onde eles
 * tinham vindo: a escolha do usuário morria no meio do caminho, em silêncio.
 *
 * Numa certidão POR COMARCA isso não é incômodo, é entrega errada: o cliente escolhe Niterói e
 * recebe — e paga — a certidão da comarca da sede.
 */
beforeEach(function () {
    config()->set('consultas.providers.tjrj_certidoes.url', 'https://www3.tjrj.jus.br/CJE');
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjrj_civel']);
    config()->set('advocacia.fontes_janela_admin', []);
    config()->set('services.twocaptcha.key', 'chave-de-teste');

    // A Receita diz: a empresa é de SÃO PAULO.
    Http::fake(['minhareceita.org/*' => Http::response([
        'razao_social' => 'EMPRESA PAULISTA LTDA', 'descricao_situacao_cadastral' => 'ATIVA', 'situacao_cadastral' => 2,
        'uf' => 'SP', 'municipio' => 'SAO PAULO', 'qsa' => [], 'cnaes_secundarios' => [],
    ], 200)]);
});

/** Um provider do TJRJ que só registra o pedido — o que está sob prova é o ALVO que chega a ele. */
function capturarPedidoTjrj(): object
{
    $espiao = new class extends TjrjCertidoesProvider
    {
        public array $pedidos = [];

        public function consultar(string $slug, array $params): RespostaProvider
        {
            $this->pedidos[] = $params;

            return new RespostaProvider('sucesso', 200, ['data' => [[
                'numero_requerimento' => '2026.0000001.001-1', 'email_envio' => $params['email'] ?? null,
            ]]], null, billable: false, price: 0.0);
        }
    };

    app()->instance(TjrjCertidoesProvider::class, $espiao);

    return $espiao;
}

function rodarTjrj(array $escopo): void
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-escopo-tjrj',
        // Como o lote REAL de CNPJ: `CatalogoFontesAvulsas::atributosDe()` soma sempre os atributos
        // do cadastro grátis, e é ele que reescreve o endereço. Sem isto o teste passaria à toa.
        consultasIncluidas: array_merge(
            app(App\Services\Consultas\FonteRegistry::class)->get('cadastro')->fornece(),
            ['certidao_tjrj_civel'],
        ),
        alvo: $escopo + ['cnpj' => '19131243000197', 'documento' => '19131243000197', 'tipo_pessoa' => 'PJ',
            'razao_social' => 'EMPRESA PAULISTA LTDA'],
        etapas: ['Preparando consulta', 'Certidões'],
    );
}

it('🔴 a comarca ESCOLHIDA chega à certidão, mesmo com a Receita dizendo outra cidade', function () {
    $espiao = capturarPedidoTjrj();

    rodarTjrj(['uf' => 'RJ', 'municipio' => 'NITEROI', '_escopo_escolhido' => ['uf', 'municipio']]);

    expect($espiao->pedidos)->toHaveCount(1)
        ->and($espiao->pedidos[0]['comarca'])->toBe('Niteroi');
});

it('sem escolha, o endereço da Receita continua valendo — o comportamento de antes', function () {
    $espiao = capturarPedidoTjrj();

    // O cadastro local dizia RJ, mas a Receita é autoritativa quando ninguém escolheu nada: a
    // empresa é de SP, e a certidão do TJRJ não se aplica.
    rodarTjrj(['uf' => 'RJ', 'municipio' => 'NITEROI']);

    expect($espiao->pedidos)->toBe([]);
});

it('com só a UF escolhida, o município da Receita (de OUTRO estado) não é colado nela', function () {
    // "São Paulo" dentro de um escopo do RJ não é lugar nenhum. Fica o município que o alvo já
    // tinha — aqui, o do cadastro local.
    $espiao = capturarPedidoTjrj();

    rodarTjrj(['uf' => 'RJ', 'municipio' => 'NITEROI', '_escopo_escolhido' => ['uf']]);

    expect($espiao->pedidos)->toHaveCount(1)
        ->and($espiao->pedidos[0]['comarca'])->toBe('Niteroi');
});

it('marca como escolhido só o que veio preenchido — na tela e na API', function () {
    expect(App\Support\EscopoConsulta::escolhidos(['uf' => 'RJ', 'municipio' => '  ', 'comarca' => null]))->toBe(['uf'])
        ->and(App\Support\EscopoConsulta::escolhidos([]))->toBe([])
        ->and(App\Support\EscopoConsulta::foiEscolhido(['_escopo_escolhido' => ['municipio']], 'municipio'))->toBeTrue()
        ->and(App\Support\EscopoConsulta::foiEscolhido([], 'uf'))->toBeFalse();

    $request = Illuminate\Http\Request::create('/v1/consultas/x', 'POST', ['uf' => 'rj', 'municipio' => 'Niterói']);

    expect(App\Support\Api\CamposDeAlvo::daRequisicao($request)['_escopo_escolhido'])->toBe(['uf', 'municipio']);
});

it('🔴 valor IGUAL ao cadastro é a sugestão da tela, não escolha — senão a Receita nunca corrige cadastro velho', function () {
    // A tela pré-preenche "Onde consultar" com o cadastro do alvo. Contar isso como escolha
    // tirava da Receita o poder de corrigir a sede no job: empresa que mudou de estado seguia
    // consultando a CND Estadual e o SINTEGRA da UF antiga (lote 930, 2026-10-14).
    $cadastro = ['uf' => 'MS', 'municipio' => 'DOURADOS'];

    expect(App\Support\EscopoConsulta::escolhidos(['uf' => 'ms', 'municipio' => 'Dourados'], $cadastro))->toBe([])
        ->and(App\Support\EscopoConsulta::escolhidos(['uf' => 'SC', 'municipio' => 'Itajaí'], $cadastro))->toBe(['uf', 'municipio'])
        ->and(App\Support\EscopoConsulta::escolhidos(['uf' => 'MS', 'municipio' => 'Campo Grande'], $cadastro))->toBe(['municipio'])
        // Sem cadastro, tudo o que veio preenchido é escolha — o comportamento de antes.
        ->and(App\Support\EscopoConsulta::escolhidos(['uf' => 'MS'], []))->toBe(['uf']);
});
