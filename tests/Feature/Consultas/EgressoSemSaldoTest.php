<?php

use App\Models\IntegracaoStatus;
use App\Services\Consultas\Saude\FonteSaudeService;
use App\Support\ProxyResidencial;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * A saída residencial sem saldo tira da venda TODAS as fontes que dependem dela, na primeira
 * ocorrência.
 *
 * 🔴 Por que na primeira, e não por voto de 3 alvos distintos como a falha comum: não há o que
 * medir. O `402` não é nó ruim nem azar de volta — é a nossa conta de tráfego no zero, e todo nó
 * devolve o mesmo. Esperar mais dois alvos seria deixar duas pessoas baterem numa saída que já
 * respondeu, por extenso, que não vai atender ninguém. É o mesmo raciocínio que
 * {@see FonteSaudeService::marcarMensalidadeVencida()} já aplicava à mensalidade vencida.
 */
beforeEach(function () {
    config([
        'rpa.cndt.via_proxy_residencial' => true,
        'consultas.providers.pje_consulta_api.portais' => [
            'trt15' => ['url' => 'https://pje.trt15.jus.br', 'via_proxy_residencial' => true],
        ],
        'consultas.providers.eproc.portais' => [],
    ]);

    // 🔴 `RefreshDatabase` acima é obrigatório: sem ele o corte ficava GRAVADO no banco de teste e a CNDT
    // seguia fora do ar para os arquivos seguintes (estorno, saúde da fonte, RPA; 24/11/2026).
    foreach (ProxyResidencial::fontesDependentes() as $i => $chave) {
        IntegracaoStatus::updateOrCreate(['chave' => $chave], [
            'nome' => 'Fonte '.$chave,
            'grupo' => 'consultas',
            'ordem' => 900 + $i,
            'status' => IntegracaoStatus::STATUS_OPERACIONAL,
            'origem' => IntegracaoStatus::ORIGEM_AUTO,
            'motivo_auto' => null,
        ]);
    }
});

it('tira da venda todas as fontes da saida, na primeira ocorrencia', function () {
    app(FonteSaudeService::class)->marcarEgressoSemSaldo('402 do IPRoyal');

    foreach (ProxyResidencial::fontesDependentes() as $chave) {
        $linha = IntegracaoStatus::where('chave', $chave)->first();

        expect($linha->status)->toBe(IntegracaoStatus::STATUS_FORA)
            ->and($linha->motivo_auto)->toStartWith(FonteSaudeService::MOTIVO_EGRESSO);
    }
});

it('a recarga reabre so o que a saida derrubou', function () {
    $servico = app(FonteSaudeService::class);

    // Uma delas já estava fora por motivo REAL da origem — a recarga não pode devolvê-la à venda.
    $servico->marcarFormaQuebrada('cndt', 'FORMA_INESPERADA');
    $servico->marcarEgressoSemSaldo('402 do IPRoyal');

    $servico->reabrirSeDerrubadaPeloEgresso();

    expect(IntegracaoStatus::where('chave', 'cndt')->value('status'))
        ->toBe(IntegracaoStatus::STATUS_FORA)
        ->and(IntegracaoStatus::where('chave', 'trt15_pje_consulta_api_segundo_grau')->value('status'))
        ->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
});

/**
 * 🔴 Fonte sem linha em `integracao_statuses` é INVISÍVEL ao breaker — `publicar()` sai cedo e o
 * corte não acontece, sem dizer nada. Em 2026-09-19 eram 29 de 240, e uma delas
 * (`tjrj_eproc_segundo_grau`) é justamente uma das que dependem desta saída: o corte conjunto
 * prometia quatro e entregava três, calado. O corte não pode consertar o cadastro, mas não pode
 * fingir que cortou.
 */
it('denuncia a fonte dependente que nao tem linha para ser cortada', function () {
    Illuminate\Support\Facades\Log::spy();

    IntegracaoStatus::where('chave', 'trt15_pje_consulta_api_segundo_grau')->delete();

    app(FonteSaudeService::class)->marcarEgressoSemSaldo('402 do IPRoyal');

    Illuminate\Support\Facades\Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $msg, array $ctx = []) => str_contains($msg, 'sem linha')
            && in_array('trt15_pje_consulta_api_segundo_grau', (array) ($ctx['fontes'] ?? []), true))
        ->once();
});
