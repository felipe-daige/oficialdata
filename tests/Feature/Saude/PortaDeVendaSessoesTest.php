<?php

use App\Models\IntegracaoStatus;
use App\Services\Consultas\Saude\FonteSaudeService;
use App\Services\Consultas\Saude\PortaDeVenda;
use App\Services\Consultas\Saude\PortaDeVendaSessoes;
use App\Services\Rpa\JuntasSessaoVigia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

/**
 * Fonte à venda com a sessão morta é dano ao CLIENTE: ele compra, é cobrado, e a falha só aparece
 * depois. Em 03/11/2026 três fontes estavam assim porque o vigia avisava o admin mas nunca
 * chamava a porta de venda. Estes testes prendem o caminho que fechou esse buraco.
 */
function vigiaFingido(array $estados, array $mapa): JuntasSessaoVigia
{
    $v = Mockery::mock(JuntasSessaoVigia::class);
    $v->shouldReceive('estados')->andReturn($estados);
    $v->shouldReceive('mapaVenda')->andReturn($mapa);

    return $v;
}

function sessoesComPorta(array $estados, array $mapa): PortaDeVendaSessoes
{
    return new PortaDeVendaSessoes(vigiaFingido($estados, $mapa), app(PortaDeVenda::class));
}

/**
 * 🔴 `FonteSaudeService::publicar()` só escreve em fonte que JÁ TEM linha em `integracao_statuses`
 * — sem a linha ele volta em silêncio. É precondição real, não detalhe de teste: fonte que não
 * está no quadro de saúde não pode ser derrubada nem reaberta por ninguém.
 */
function fonteNoQuadro(string $chave): IntegracaoStatus
{
    return IntegracaoStatus::create([
        'chave' => $chave,
        'nome' => $chave,
        'grupo' => IntegracaoStatus::GRUPO_CONSULTAS,
        'status' => IntegracaoStatus::STATUS_OPERACIONAL,
        'origem' => IntegracaoStatus::ORIGEM_AUTO,
    ]);
}

/** Duas falhas separadas por mais de 10 min é o que a PortaDeVenda exige para derrubar. */
function duasRodadas(array $estados, array $mapa): array
{
    $s = sessoesComPorta($estados, $mapa);
    $s->avaliar(avisar: false);
    Cache::put(PortaDeVenda::PREFIXO.'sessao:'.array_key_first($mapa), now()->subMinutes(30)->utc()->toIso8601String());

    return $s->avaliar(avisar: false);
}

it('tira da venda a fonte cuja sessão caiu', function () {
    fonteNoQuadro('mte_certidao_debitos');

    duasRodadas(
        ['mte' => 'CAIU', 'mte_atendente' => 'VIVO'],
        ['mte_certidao_debitos' => ['mte', 'mte_atendente']],
    );

    $linha = IntegracaoStatus::where('chave', 'mte_certidao_debitos')->first();

    expect($linha?->status)->toBe(IntegracaoStatus::STATUS_FORA)
        ->and($linha?->motivo_auto)->toStartWith(FonteSaudeService::MOTIVO_CANARIO);
});

it('conta SEM_CHROME como queda, porque é a definição que o projeto já tinha', function () {
    // `JuntasSessaoVigia::QUEDA` é a fonte da verdade; duplicar a lista aqui seria criar uma
    // segunda definição de "caiu" que diverge na primeira mudança.
    expect(JuntasSessaoVigia::QUEDA)->toContain('SEM_CHROME');

    fonteNoQuadro('ccc_ie');
    duasRodadas(['ccc' => 'SEM_CHROME', 'ccc_atendente' => 'VIVO'], ['ccc_ie' => ['ccc', 'ccc_atendente']]);

    expect(IntegracaoStatus::where('chave', 'ccc_ie')->value('status'))->toBe(IntegracaoStatus::STATUS_FORA);
});

it('NÃO derruba por INDEFINIDO — falta de prova não é prova de queda', function () {
    fonteNoQuadro('ccc_ie');

    $d = duasRodadas(['ccc' => 'INDEFINIDO', 'ccc_atendente' => 'VIVO'], ['ccc_ie' => ['ccc', 'ccc_atendente']]);

    expect($d['ccc_ie']['estado'])->toBe('SEM_PROVA')
        ->and(IntegracaoStatus::where('chave', 'ccc_ie')->value('status'))->not->toBe(IntegracaoStatus::STATUS_FORA);
});

it('uma falha sozinha não derruba nada — é o que separa piscada de quebra', function () {
    fonteNoQuadro('mte_certidao_debitos');

    sessoesComPorta(['mte' => 'CAIU'], ['mte_certidao_debitos' => ['mte']])->avaliar(avisar: false);

    expect(IntegracaoStatus::where('chave', 'mte_certidao_debitos')->value('status'))
        ->not->toBe(IntegracaoStatus::STATUS_FORA);
});

it('devolve a fonte à venda no primeiro VIVO', function () {
    fonteNoQuadro('mte_certidao_debitos');
    duasRodadas(['mte' => 'CAIU'], ['mte_certidao_debitos' => ['mte']]);
    expect(IntegracaoStatus::where('chave', 'mte_certidao_debitos')->value('status'))->toBe(IntegracaoStatus::STATUS_FORA);

    sessoesComPorta(['mte' => 'VIVO'], ['mte_certidao_debitos' => ['mte']])->avaliar(avisar: false);

    expect(IntegracaoStatus::where('chave', 'mte_certidao_debitos')->value('status'))
        ->not->toBe(IntegracaoStatus::STATUS_FORA);
});

it('derruba já no primeiro episódio, sem esperar um VIVO anterior', function () {
    // 🔴 Diferente do canário HTTP, que segura a mão em alvo novo porque "nunca passou" costuma
    // ser erro de configuração NOSSO. Aqui o universo é outro: `mapaVenda()` só lista fonte já
    // liberada à venda, e liberar é ato deliberado depois de a fonte ter entregue. Exigir um VIVO
    // prévio deixaria a porta inerte justamente nas fontes que já estão mortas — que é o problema
    // que esta classe nasceu para resolver.
    fonteNoQuadro('mte_certidao_debitos');

    duasRodadas(['mte' => 'CAIU'], ['mte_certidao_debitos' => ['mte']]);

    expect(IntegracaoStatus::where('chave', 'mte_certidao_debitos')->value('status'))
        ->toBe(IntegracaoStatus::STATUS_FORA);
});

it('o sinal culpado vai no relato, para o aviso dizer o que consertar', function () {
    $d = sessoesComPorta(
        ['eproc_tjsp' => 'CAIU', 'outro' => 'VIVO'],
        ['certidao_tjsp_criminal_eproc' => ['outro', 'eproc_tjsp']],
    )->avaliar(avisar: false);

    expect($d['certidao_tjsp_criminal_eproc']['culpado'])->toBe('eproc_tjsp')
        ->and($d['certidao_tjsp_criminal_eproc']['estado'])->toBe('CAIU');
});
