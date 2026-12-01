<?php

namespace App\Support;

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\FonteRegistry;
use Throwable;

/**
 * Quem EXECUTA a consulta: caminho nosso ou fornecedor externo.
 *
 * Eixo da PROCEDÊNCIA, e é o que o integrador tem direito de saber antes de escrever a primeira
 * linha: de quem é o SLA, de quem é o formato que pode mudar sem aviso, e de quem é a conta que
 * fatura a chamada. A Direct Data publica isto em cada consulta do catálogo dela ("Consulta
 * realizada de um fornecedor externo a DirectData"); é a mesma informação, pelo mesmo motivo.
 *
 * 🔴 **Isto NÃO é a faixa de preço.** {@see \App\Support\Api\FaixaPrecoApi} classifica o mesmo
 * `provider()` em duas faixas de CUSTO, e o docblock dela é explícito: faixa é classificação
 * interna, não vira campo de resposta nem nota de documentação. Procedência é o oposto — nasceu
 * para ser publicada. Por isso são duas listas e não uma: `rpa_onr` é provedor PAGO (emolumento
 * de cartório) e, ao mesmo tempo, caminho NOSSO; ler a faixa para decidir o selo marcaria o RPA
 * próprio do ONR como fornecedor externo, que é o contrário da verdade.
 *
 * 🔴 **Provider desconhecido cai em "integração própria" de propósito, e o teste é quem fecha o
 * buraco.** Uma página pública não pode estourar porque alguém plugou fonte com provider novo —
 * mas revenda nova marcada como caminho nosso é afirmação falsa numa página indexada. Então
 * `ProcedenciaFonteTest` cruza esta classificação com `api.provedores_pagos`: provider que fatura
 * por chamada e não está em nenhuma das duas listas falha a suíte.
 *
 * Consumidores: `CatalogoApiService` (`/apis` e `/apis/{fonte}`) e `api_docs.index` (o catálogo do
 * portal). Spec: `docs/plataforma/api/catalogo-publico.md`.
 */
final class ProcedenciaFonte
{
    public const LABEL_PARCEIRO = 'Parceiro de integração';

    public const LABEL_BASE_PUBLICA = 'Base pública aberta';

    public const LABEL_PROPRIA = 'Integração própria';

    /** Texto do selo. Curto porque mora dentro de um cartão, ao lado dos chips de comportamento. */
    public const SELO = 'Fornecedor externo';

    /**
     * Providers em que a consulta é executada por TERCEIRO, com o rótulo de cada procedência.
     *
     * `minhareceita` entra: a base é aberta e a chamada não nos custa nada, mas quem responde é
     * um serviço de terceiro — o integrador que lê "integração própria" ali concluiria que o SLA
     * é nosso. O rótulo é outro (não é parceiro comercial), o selo é o mesmo.
     */
    private const EXTERNOS = [
        'infosimples' => self::LABEL_PARCEIRO,
        'directdata' => self::LABEL_PARCEIRO,
        'sollos' => self::LABEL_PARCEIRO,
        'appconsultaai' => self::LABEL_PARCEIRO,
        'ridigital' => self::LABEL_PARCEIRO,
        'skynet' => self::LABEL_PARCEIRO,
        'minhareceita' => self::LABEL_BASE_PUBLICA,
    ];

    /**
     * Providers que FATURAM por chamada/ato e ainda assim são execução NOSSA.
     *
     * `rpa_onr`: robô nosso no ONR, pagando emolumento da nossa conta PJ. `openai`: modelo que
     * lê documento nosso dentro do nosso motor — não é origem de dado consultada por terceiro.
     * `rpa_ridigital_*`: robôs nossos no RI Digital, pagando emolumento da nossa conta PJ (o mesmo
     * caso do ONR).
     *
     * @var list<string>
     */
    public const PROPRIOS_PAGOS = ['rpa_onr', 'openai', 'rpa_ridigital_certidao', 'rpa_ridigital_vm'];

    /**
     * Procedência de um provider.
     *
     * @return array{chave: string, label: string, externo: bool, selo: ?string, aviso: ?string}
     */
    public static function deProvider(?string $provider): array
    {
        $chave = (string) $provider;
        $externo = array_key_exists($chave, self::EXTERNOS);

        return [
            'chave' => $chave,
            'label' => self::EXTERNOS[$chave] ?? self::LABEL_PROPRIA,
            'externo' => $externo,
            'selo' => $externo ? self::SELO : null,
            'aviso' => $externo ? self::aviso() : null,
        ];
    }

    /**
     * Procedência pela CHAVE da fonte. Fonte fora do registro devolve null — a página omite em vez
     * de chutar, do mesmo jeito que `CatalogoApiService` já fazia com fonte sem classe.
     *
     * @param  array<string, mixed>  $alvo  o que decide o caminho: `uf` e `canal` — ver {@see deInstancia()}
     * @return array{chave: string, label: string, externo: bool, selo: ?string, aviso: ?string}|null
     */
    public static function deFonte(?string $chaveFonte, array $alvo = []): ?array
    {
        $chaveFonte = (string) $chaveFonte;
        if ($chaveFonte === '') {
            return null;
        }

        return self::deInstancia(app(FonteRegistry::class)->get($chaveFonte), $alvo);
    }

    /**
     * Procedência de uma instância de fonte, pelo caminho que ELA de fato vai rodar.
     *
     * 🔴 **Pergunta ao `CaminhoDiretoResolver`, nunca ao `provider()` registrado — e isto foi
     * medido em 10/11/2026, com o selo errado em três cartões.** A fonte registrada declara o
     * PIOR caminho, e em três casos ele não é o que roda:
     *
     * - `registradores_certidao` e `registradores_matricula` declaram `infosimples` e rodam no
     *   robô nosso do RI Digital (`rpa_ridigital_*`) desde 19/10/2026 — o cartão dizia
     *   "fornecedor externo" sobre as duas consultas que a memória do ONR manda justamente NÃO
     *   atribuir à InfoSimples;
     * - `cnd_estadual` é uma chave só com dois caminhos: pelo canal API, MG/RS/MT saem por portal
     *   de SEFAZ nosso e as outras por revenda. É o mesmo motivo pelo qual
     *   {@see \App\Support\Api\FaixaPrecoApi::de()} precifica por UF.
     *
     * Por isso o `$alvo` importa: `uf` escolhe o portal, `canal` escolhe o produto (a tela e a API
     * não têm o mesmo caminho liberado para a mesma UF).
     *
     * ⚠️ **Resolver que estoura cai no provider registrado**, que é o lado seguro do erro: marcar
     * de revenda o que talvez seja nosso é modéstia; o contrário é afirmação falsa em página
     * pública. E página de catálogo não pode dar 500 por causa de um rótulo.
     *
     * @param  array<string, mixed>  $alvo
     * @return array{chave: string, label: string, externo: bool, selo: ?string, aviso: ?string}|null
     */
    public static function deInstancia(?Fonte $fonte, array $alvo = []): ?array
    {
        if ($fonte === null) {
            return null;
        }

        try {
            $provider = app(CaminhoDiretoResolver::class)->efetiva($fonte, $alvo)->provider();
        } catch (Throwable) {
            $provider = $fonte->provider();
        }

        return self::deProvider($provider);
    }

    /** A frase do tooltip. Deriva da marca para não ficar escrita "OficialData" em dois lugares. */
    public static function aviso(): string
    {
        return 'Consulta realizada por um fornecedor externo à '.Marca::nome().'.';
    }
}
