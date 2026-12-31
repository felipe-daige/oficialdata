<?php

use App\Services\Consultas\Cib\CibConsultaService;
use App\Services\Consultas\Providers\CibImovelProvider;

/**
 * Desfechos do provider do CIB. Nada chama a Receita: o serviço do atendente é falso.
 * 🔴 "Fora do ar" nunca pode virar "o imóvel não tem CIB".
 */
$provider = function (array $resposta): CibImovelProvider {
    $servico = new class($resposta) extends CibConsultaService
    {
        public array $pedido = [];

        public function __construct(private array $resposta) {}

        public function consultar(array $alvo, int $esperaSegundos = 150): array
        {
            $this->pedido = $alvo;

            return $this->resposta;
        }
    };

    return new CibImovelProvider($servico);
};

it('sucesso devolve o cadastro sem cobrança do provedor e com a origem respondendo', function () use ($provider) {
    $r = $provider(['status' => 'sucesso', 'imovel' => ['cib' => 'VQ9GCFQ1', 'situacaoCadastral' => 'Ativa'], 'municipio_ibge' => '3304557'])
        ->consultar('receita-federal/cib', ['cib' => 'VQ9GCFQ1']);

    expect($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.0)
        ->and($r->origemRespondeu)->toBeTrue()
        ->and($r->raw['data'][0]['cib'])->toBe('VQ9GCFQ1')
        ->and($r->raw['data'][0]['municipio_ibge'])->toBe('3304557');
});

it('sem CIB e cidade fora do cadastro são resposta da origem', function (string $status) use ($provider) {
    $r = $provider(['status' => $status, 'mensagem' => 'A prefeitura ainda não enviou este imóvel ao CIB.'])
        ->consultar('receita-federal/cib', ['municipio' => 'Dourados', 'uf' => 'MS', 'inscricao' => '1000']);

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->origemRespondeu)->toBeTrue()
        ->and($r->mensagem)->toBe('A prefeitura ainda não enviou este imóvel ao CIB.')
        ->and($r->raw['errors'])->toBe(['A prefeitura ainda não enviou este imóvel ao CIB.']);
})->with(['nao_encontrado', 'cidade_sem_cib']);

it('atendente fora vira fatal sem cobrar e diz que nada se sabe do imóvel', function () use ($provider) {
    $r = $provider(['status' => 'indisponivel', 'mensagem' => 'sem batimento'])
        ->consultar('receita-federal/cib', ['cib' => 'VQ9GCFQ1']);

    expect($r->status)->toBe('fatal')
        ->and($r->billable)->toBeFalse()
        ->and($r->mensagem)->toBe('A consulta do CIB está fora do ar agora. Isso não diz nada sobre o imóvel. Nada foi cobrado.');
});

it('erro do atendente vira retry', function () use ($provider) {
    $r = $provider(['status' => 'erro', 'mensagem' => 'A Receita não respondeu a tempo.'])
        ->consultar('receita-federal/cib', ['cib' => 'VQ9GCFQ1']);

    expect($r->status)->toBe('retry')
        ->and($r->billable)->toBeFalse()
        ->and($r->mensagem)->toBe('A Receita não respondeu a tempo.');
});
