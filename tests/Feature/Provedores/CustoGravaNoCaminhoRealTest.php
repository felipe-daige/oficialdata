<?php

use App\Models\ProvedorCusto;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\ProviderResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * 🔴 O teste que importa. Exercitar o `RegistroCustoProvedor` direto prova a classe, não o
 * sistema — é o mesmo buraco do lote 339, onde a fonte existia no catálogo e era invisível para o
 * job. Aqui a chamada entra pelo `ProviderResolver`, como toda feature faz, e o ledger tem de
 * registrar SEM ninguém lembrar de chamá-lo.
 */
class ProviderFalso implements ConsultaProvider
{
    public function __construct(private RespostaProvider $resposta) {}

    public function nome(): string
    {
        return 'infosimples';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        return $this->resposta;
    }
}

it('grava o custo sozinho quando a chamada passa pelo resolver', function () {
    $resposta = new RespostaProvider(
        status: 'sucesso', httpCode: 200, raw: [], mensagem: null, billable: true, price: 0.24,
    );

    app()->bind(App\Services\Consultas\Providers\InfoSimplesProvider::class, fn () => new ProviderFalso($resposta));

    app(ProviderResolver::class)->resolver('infosimples')->consultar('receita-federal/cnpj', ['cnpj' => '11222333000181']);

    $linha = ProvedorCusto::firstOrFail();

    expect((float) $linha->custo_reais)->toBe(0.24)
        ->and($linha->provedor)->toBe('infosimples')
        ->and($linha->slug)->toBe('receita-federal/cnpj');
});

it('registra chamada fora do catálogo — probe também é dinheiro que sai', function () {
    $resposta = new RespostaProvider(
        status: 'sucesso', httpCode: 200, raw: [], mensagem: null, billable: true, price: 0.28,
    );

    app()->bind(App\Services\Consultas\Providers\InfoSimplesProvider::class, fn () => new ProviderFalso($resposta));

    // Slug que não pertence a fonte nenhuma: a camada de SAÚDE ignora (não há status a publicar),
    // mas o ledger não pode ignorar.
    app(ProviderResolver::class)->resolver('infosimples')->consultar('slug/inexistente-de-probe', []);

    $linha = ProvedorCusto::firstOrFail();

    expect($linha->fonte_chave)->toBeNull()
        ->and((float) $linha->custo_reais)->toBe(0.28);
});
