<?php

namespace App\Support\Api;

use App\Services\Consultas\Contracts\FonteDocumentoOficialDaOrigem;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\VolumeMensal;
use App\Support\Consultas\EixoFranquia;
use App\Support\Consultas\FontesRetiradas;
use LogicException;

/**
 * Preço de uma consulta pelo canal API, por FAIXA.
 *
 * Até 2026-11-08 havia um número só (`api.preco_consulta`, R$ 0,30) servindo de preço, de piso e de
 * piso da taxa de cartório. Isso cobrava igual uma fonte que nos custa R$ 0,015 (eproc) e uma que
 * nos custa R$ 0,26 (InfoSimples): no primeiro caso deixava dinheiro na mesa, no segundo a margem
 * era de centavos. Agora são duas faixas, e quem decide é o PROVIDER da fonte.
 *
 * 🔴 **A faixa sai do `provider()` DECLARADO pela fonte, nunca de `CustoFonte::de()`.** Aquele
 * aplica um atalho de caminho direto: `CustoFonte::de('cnd_estadual')` devolve R$ 0,00 porque a
 * chave tem direta liberada — mas a direta cobre **só MG**, e as outras UFs seguem saindo pela
 * InfoSimples, que custou R$ 0,2232 em 65 chamadas nos 60 dias até 08/11/2026. Amarrar a faixa
 * àquele número venderia a CND estadual abaixo do custo em quase todo o Brasil. Fonte cujo custo
 * depende de UF/município precifica pelo PIOR caminho, que é o provider que ela declara.
 *
 * 🔴 **Provider desconhecido ESTOURA.** As duas listas de `config/api.php` existem para que fonte
 * nova não herde a faixa barata em silêncio — é a mesma razão de `FonteDocumentoEntrega` e
 * `FonteSemComprovanteDaOrigem` serem contratos e não arrays espalhados: classificar é uma linha,
 * descobrir meses depois que uma fonte de revenda foi vendida a R$ 0,19 é outra coisa.
 *
 * ⚠️ **A faixa é classificação interna de custo.** Não vira campo de resposta, nota de documentação
 * nem mensagem de erro: o cliente compra a operação, não o nosso contrato com terceiro.
 *
 * Contrato e racional de preço: `docs/plataforma/api/precos-por-faixa-e-protestos.md` §3.3 e §3.6.
 */
final class FaixaPrecoApi
{
    /**
     * Preço da faixa da fonte, sem o documento oficial, no degrau de quem chama.
     *
     * 🔴 **Sem `userId` vale o AVULSO.** A vitrine sem comprador conhecido mostra o preço cheio, e
     * errar para o lado caro é recuperável (o cliente paga menos do que viu); errar para o barato
     * é desconto que ninguém autorizou.
     */
    public static function de(string $chaveFonte, ?int $userId = null, array $alvo = []): float
    {
        // Desconto por VOLUME no mês (Felipe, 07/12/2026): a posição da chamada na conta decide a
        // faixa (Padrão, Volume, Atacado) dentro da escada da fonte.
        $preco = self::escada($chaveFonte, $alvo)[VolumeMensal::faixa(EixoFranquia::VOLUME_API, self::posicaoDe($chaveFonte, $userId, $alvo))];

        // Assinatura Integrador existente (fase 1, até a decisão sobre ela): paga a menor.
        if (self::ehAssinanteIntegrador($userId)) {
            $preco = min($preco, self::faixa($chaveFonte, true, $alvo));
        }

        return (float) $preco;
    }

    /**
     * Escada de volume da fonte (Padrão, Volume, Atacado), sem comprador: a vitrine publica as três.
     * Qual escada vale é a classificação interna de custo desta classe; o cliente lê "consultas de
     * R$ 0,33" ou "de R$ 0,66", nunca o nome da escada.
     *
     * @param  array<string, mixed>  $alvo
     * @return array{padrao: float, volume: float, atacado: float}
     */
    public static function escada(string $chaveFonte, array $alvo = []): array
    {
        return self::escadaDaBase(self::baseDe($chaveFonte, $alvo));
    }

    /**
     * A escada de uma base de custo (`base_033` ou `base_066`), direto da config.
     *
     * @return array{padrao: float, volume: float, atacado: float}
     */
    public static function escadaDaBase(string $base): array
    {
        $escada = (array) config('api.faixas_volume.'.$base, []);

        // A Padrão é o avulso canônico do canal (`api.faixa_propria_avulsa` / `api.preco_revenda_avulsa`),
        // que a config já deriva desta tabela: uma fonte só em runtime.
        return [
            'padrao' => (float) config($base === 'base_066' ? 'api.preco_revenda_avulsa' : 'api.faixa_propria_avulsa', $escada['padrao'] ?? 0),
            'volume' => (float) ($escada['volume'] ?? 0),
            'atacado' => (float) ($escada['atacado'] ?? 0),
        ];
    }

    /**
     * A chamada desta fonte ocupa posição no volume do mês da API? Não: fonte com preço próprio
     * (`api.precos_por_fonte`), cartório (faixa própria, em {@see \App\Support\Consultas\PrecoOnr}) e
     * repasse com emolumento.
     */
    public static function contaNoVolume(string $chaveFonte): bool
    {
        if (FontesRetiradas::contem($chaveFonte)) {
            return false;
        }
        // Fonte sensível tem piso próprio acima da faixa (`advocacia.fontes_sensiveis`): não é
        // precificada pela escada, então não ocupa posição nela.
        if (config("api.precos_por_fonte.{$chaveFonte}") !== null
            || in_array($chaveFonte, \App\Support\Consultas\PrecoOnr::FONTES_COM_TAXA, true)
            || in_array($chaveFonte, (array) config('advocacia.fontes_sensiveis', []), true)) {
            return false;
        }

        return ! (app(FonteRegistry::class)->get($chaveFonte) instanceof \App\Services\Consultas\Contracts\FontePrecoDinamico);
    }

    /** Posição congelada no alvo, senão a próxima chamada da conta, senão 1 (vitrine). */
    private static function posicaoDe(string $chaveFonte, ?int $userId, array $alvo): int
    {
        $posicao = $alvo['_posicao_volume'][$chaveFonte] ?? null;
        if (is_numeric($posicao)) {
            return max(1, (int) $posicao);
        }
        $user = $userId !== null && $userId > 0 ? \App\Models\User::find($userId) : null;

        return $user === null ? 1 : app(VolumeMensal::class)->proximaPosicao($user, EixoFranquia::VOLUME_API);
    }

    /**
     * Preço de VITRINE num degrau nomeado, sem comprador: o avulso ou o do assinante Integrador.
     *
     * Existe para a documentação pública publicar os dois números lado a lado (Felipe, 11/11/2026).
     * É a mesma conta de {@see precoDe()} — faixa elevada pelo preço próprio da fonte —, só que o
     * degrau vem declarado em vez de lido do plano de um usuário. Nunca usar para cobrar.
     *
     * @param  array<string, mixed>  $alvo
     */
    public static function precoDoDegrau(string $chaveFonte, bool $assinante, array $alvo = []): float
    {
        return round(max(
            self::faixa($chaveFonte, $assinante, $alvo),
            (float) config("api.precos_por_fonte.{$chaveFonte}", 0.0),
        ), 2);
    }

    /** @param  array<string, mixed>  $alvo */
    private static function faixa(string $chaveFonte, bool $assinante, array $alvo = []): float
    {
        $revenda = self::baseDe($chaveFonte, $alvo) === 'base_066';

        return (float) match (true) {
            $assinante && $revenda => config('api.preco_revenda', 0.39),
            $assinante => config('api.faixa_propria', 0.19),
            $revenda => config('api.preco_revenda_avulsa', 0.66),
            default => config('api.faixa_propria_avulsa', 0.33),
        };
    }

    /**
     * Escada de custo da fonte: `base_033` (caminho nosso) ou `base_066` (provedor que fatura).
     *
     * @param  array<string, mixed>  $alvo
     */
    private static function baseDe(string $chaveFonte, array $alvo = []): string
    {
        FontesRetiradas::validar([$chaveFonte]);
        // 🔴 Chave que este canal nunca revende entra na faixa própria ANTES de olhar o provider:
        // ela declara `infosimples` e, ainda assim, pela API só roda caminho nosso (a recusa
        // defensiva de `CndEstadualApiIndisponivelFonte`). Ver `api.faixa_propria_chaves`.
        if (in_array($chaveFonte, (array) config('api.faixa_propria_chaves', []), true)) {
            return 'base_033';
        }

        $provider = self::providerDe($chaveFonte, $alvo);

        if (in_array($provider, (array) config('api.provedores_pagos', []), true)) {
            return 'base_066';
        }

        if (in_array($provider, (array) config('api.provedores_proprios', []), true)) {
            return 'base_033';
        }

        throw new LogicException(
            "Provider '{$provider}' (fonte '{$chaveFonte}') não está classificado em "
            .'api.provedores_proprios nem em api.provedores_pagos, sem isso a faixa de preço da API '
            .'seria um chute. Classifique o provider antes de publicar a fonte.'
        );
    }

    /**
     * Preço cobrado pela consulta: a faixa, elevada pelo preço próprio da fonte quando houver.
     *
     * O preço próprio (`api.precos_por_fonte`) só SOBE: um valor abaixo da faixa seria vender a
     * operação por menos do que ela custa, e é justamente o que a faixa existe para impedir.
     */
    public static function precoDe(string $chaveFonte, bool $comDocumento = false, ?int $userId = null, array $alvo = []): float
    {
        // 🔴 O preço PRÓPRIO da fonte não tem degrau de assinatura: `max()` com a faixa do avulso
        // faria protestos subir junto, e o argumento de preço contra o concorrente mora ali.
        $preco = max(
            self::de($chaveFonte, $userId, $alvo),
            (float) config("api.precos_por_fonte.{$chaveFonte}", 0.0),
        );

        return round($preco + ($comDocumento ? self::taxaDoDocumento($chaveFonte) : 0.0), 2);
    }

    /**
     * Taxa do documento oficial — só na fonte cujo PDF é emitido pela ORIGEM.
     *
     * Fonte sem documento da origem sai com comprovante NOSSO, incluso; fonte de emolumento tem o
     * documento como a própria compra. Os três grupos estão em
     * {@see \App\Services\Consultas\Contracts\FonteDocumentoOficialDaOrigem}.
     */
    public static function taxaDoDocumento(string $chaveFonte): float
    {
        return app(FonteRegistry::class)->get($chaveFonte) instanceof FonteDocumentoOficialDaOrigem
            ? max(0.0, (float) config('api.preco_documento_oficial', 0.10))
            : 0.0;
    }

    /**
     * Arquivar o documento desta consulta?
     *
     * 🔴 Só o canal API condiciona, e só no grupo do documento oficial: ali o arquivo é um produto
     * à parte, e guardar o que ninguém comprou gasta armazenamento da conta e deixa documento de
     * terceiro parado sem venda. Na tela arquiva sempre; em emolumento arquiva sempre (o arquivo É
     * a compra); em fonte sem documento da origem arquiva sempre (o comprovante é nosso e vai
     * incluso). A Direct Data faz igual: `/api/Historico?Extensao=pdf` devolve `404` para quem
     * consultou sem `GERARCOMPROVANTE` — medido em 08/11/2026.
     *
     * Consequência que a doc pública diz: quem errou o parâmetro paga consulta nova, e a certidão
     * nova sai com data nova.
     */
    public static function arquivaDocumento(array $alvo, ?object $fonte): bool
    {
        if (($alvo['canal'] ?? null) !== \App\Support\Consultas\MargemOnrResolver::CANAL_API) {
            return true;
        }

        return ! self::documentoDaOrigem($fonte)
            || ! empty($alvo['documento_oficial']);
    }

    /**
     * Esta fonte entrega documento DA ORIGEM? Pela instância **ou** pelo registro da sua chave.
     *
     * 🔴 **O `instanceof` sozinho não serve, e isso foi medido em produção (09/11/2026).** A CND
     * estadual pelo canal API não roda a fonte do registro: roda o DECORATOR
     * {@see \App\Services\Consultas\Fontes\CndEstadualApiFonte}, que o `CaminhoDiretoResolver`
     * monta por cima dela. Decorator não herda interface do objeto embrulhado, então
     * `CndEstadualFonte` dava `true` e `CndEstadualApiFonte` dava `false` — e o gate do §3.4
     * virava letra morta justamente na fonte mais vendida do grupo.
     *
     * O efeito era dinheiro nos dois sentidos: o PDF da SEFAZ era arquivado e o `documento_url`
     * entregue **sem o cliente ter comprado** (armazenamento da conta dele gasto, documento de
     * terceiro guardado sem venda), enquanto a taxa de R$ 0,10 só sairia se ele pedisse — e, tendo
     * o documento de graça, ninguém pediria. Medido no protocolo 1098: `200` com `documento_url`
     * numa chamada sem `documento_oficial`.
     *
     * Resolver pela CHAVE no registro imuniza contra todo decorator, o deste caso e os futuros —
     * é o mesmo caminho que `taxaDoDocumento()` já usava, e é por isso que a taxa estava certa e o
     * arquivamento não.
     *
     * 🔴 **Decisão do Felipe em 09/11/2026: vale a REGRA**, não a exceção — *"a ideia dos 10
     * centavos é ganharmos dinheiro mesmo"*. As 22 asserções de `CndEstadualApiTest` que afirmavam
     * o documento entregue sem o parâmetro foram ajustadas para pedi-lo; elas codificavam o
     * defeito, não um contrato.
     */
    private static function documentoDaOrigem(?object $fonte): bool
    {
        if ($fonte instanceof FonteDocumentoOficialDaOrigem) {
            return true;
        }

        $chave = is_object($fonte) && method_exists($fonte, 'chave') ? (string) $fonte->chave() : '';

        return $chave !== ''
            && app(FonteRegistry::class)->get($chave) instanceof FonteDocumentoOficialDaOrigem;
    }

    /**
     * O preço cobre o que a chamada nos custa?
     *
     * Só compara quando o provider FATURA por chamada: em caminho nosso não há conta de terceiro a
     * cobrir, e a tabela de custo guarda ali números de quando a fonte era revendida (`car_imovel`
     * tem R$ 0,20 de quando saía pela InfoSimples, hoje sai pelo SICAR por R$ 0).
     *
     * 🔴 O custo vem da tabela CRUA (`advocacia.custo_provedor`), não de `CustoFonte::de()` — ver o
     * docblock da classe. Sem linha na tabela, o custo declarado é o `custoCreditos()` da fonte.
     *
     * ⚠️ Isto NÃO substitui o histórico real: o banco de teste nasce vazio, então o cruzamento com
     * `provedor_custos` é o comando `api:conferir-faixa-preco`, que roda onde o histórico existe.
     * Captcha de robô nosso também fica fora: `advocacia.custo_medido_captcha` existe e o próprio
     * comentário dele diz que não entra em preço — promovê-lo aqui seria decidir isso de lado.
     */
    public static function precoCobreCusto(string $chaveFonte): bool
    {
        $provider = self::providerDe($chaveFonte);

        if (! in_array($provider, (array) config('api.provedores_pagos', []), true)) {
            return true;
        }

        $declarado = config("advocacia.custo_provedor.{$chaveFonte}");
        $custo = $declarado !== null
            ? (float) $declarado
            : (float) app(FonteRegistry::class)->get($chaveFonte)->custoCreditos();

        // Desde as faixas de volume (07/12/2026) o pior caso é o preço MAIS BAIXO que a fonte pode
        // sair: o Atacado da escada ou o degrau do assinante Integrador existente, elevado pelo preço
        // próprio. É ele que tem de cobrir o custo, não o Padrão.
        $menor = max(
            min(self::escada($chaveFonte)['atacado'], self::faixa($chaveFonte, true)),
            (float) config("api.precos_por_fonte.{$chaveFonte}", 0.0),
        );

        return round($menor, 2) >= round($custo, 2);
    }

    /**
     * O bloco sem o documento que ninguém comprou, e a lista de arquivos a apagar do disco.
     *
     * 🔴 **Isto roda DEPOIS de arquivar, nunca antes** — e a razão é um bug que a primeira versão
     * tinha: descartar a chave `comprovante` antes do arquivamento impedia o
     * `FonteLeComprovante::completarComComprovante()` de rodar, e a `cnd_estadual` deixava de
     * reportar `Positiva` + `pendencias` (ela extrai a tabela de débitos do papel arquivado). O
     * cliente que NÃO comprou o documento perderia DADO que pagou. Arquiva-se, completa-se o bloco,
     * e só então o arquivo é descartado.
     *
     * Por isso também se apaga o arquivo do disco: ele já foi gravado, e deixá-lo lá cobraria
     * armazenamento da conta por documento que não foi vendido.
     *
     * @return array{0: array<string, mixed>, 1: list<string>} bloco limpo, arquivos a apagar
     */
    public static function semDocumento(array $bloco, bool $descartar = true): array
    {
        if (! $descartar) {
            return [$bloco, []];
        }

        $arquivos = array_values(array_unique(array_filter([
            (string) ($bloco['comprovante_arquivo'] ?? ''),
            (string) ($bloco['comprovante_consulta_arquivo'] ?? ''),
            (string) ($bloco['arquivo_path'] ?? ''),
        ], fn (string $path) => $path !== '')));

        // 🔴 `arquivo_rpa` FICA. Ele aponta para o arquivo no nó de RPA, que não é nosso para
        // apagar, e é por ele que a reconciliação sabe que o pedido JÁ foi feito. Apagá-lo fazia a
        // reexecução do job pedir de novo na origem — segunda chamada paga pelo mesmo documento, que
        // é exatamente o que `CndEstadualApiTest > CE falha identidade e hash não repetem o pedido`
        // existe para impedir. O cliente nunca o vê: `ConsultaProtocoloController` já o remove da
        // resposta, junto de `arquivo_path`.
        unset(
            $bloco['comprovante'],
            $bloco['comprovante_bytes_base64'],
            $bloco['comprovante_sha256'],
            $bloco['comprovante_arquivo'],
            $bloco['comprovante_consulta_arquivo'],
            $bloco['comprovante_arquivado_em'],
            $bloco['comprovante_sintetico'],
            $bloco['arquivo_path'],
        );

        return [$bloco, $arquivos];
    }

    /**
     * Quem chama assina o plano Integrador? Sem usuário, não — ver `de()`.
     *
     * Lê o plano CONTRATADO (`EscadaPlanos::caps`), igual ao gate de acesso em
     * {@see \App\Support\AcessoApi}: trial de outro plano não compra o preço de integrador.
     */
    private static function ehAssinanteIntegrador(?int $userId): bool
    {
        if ($userId === null || $userId <= 0) {
            return false;
        }

        $user = \App\Models\User::find($userId);

        return $user !== null
            && (\App\Support\Planos\EscadaPlanos::caps($user)['categoria'] ?? null)
                === \App\Models\SubscriptionPlan::CATEGORIA_INTEGRADOR;
    }

    /**
     * O `provider()` que decide a faixa — da fonte que de fato vai rodar, quando isso depende do alvo.
     *
     * 🔴 **Para as chaves de `api.faixa_por_uf_chaves`, pergunta ao `CaminhoDiretoResolver`**
     * (2026-11-10). A `cnd_estadual` é uma chave só com dois custos: em MG, RS e MT roda caminho
     * nosso (R$ 0 de origem) e nas dez UFs autorizadas sai pela revenda (R$ 0,28). Ler o provider da
     * fonte REGISTRADA devolveria `infosimples` para todas, cobrando de MG o risco que só as dez
     * correm — e era por isso que existia o atalho `faixa_propria_chaves`, que fazia o oposto:
     * cobrava das dez o preço de quem não paga revenda. Com o alvo em mão não é preciso aproximar.
     *
     * Sem `uf` no alvo, ou fora da lista de chaves, vale o provider da fonte registrada — o pior
     * caminho, que é o lado certo do erro.
     *
     * @param  array<string, mixed>  $alvo
     */
    private static function providerDe(string $chaveFonte, array $alvo = []): string
    {
        $fonte = app(FonteRegistry::class)->get($chaveFonte);

        if ($fonte === null) {
            throw new LogicException("Fonte '{$chaveFonte}' não está no FonteRegistry.");
        }

        $uf = strtoupper(trim((string) ($alvo['uf'] ?? '')));

        if ($uf === '' || ! in_array($chaveFonte, (array) config('api.faixa_por_uf_chaves', []), true)) {
            return $fonte->provider();
        }

        // `canal = api` é obrigatório: é o ramo do resolver que recusa a revenda herdada nas UFs
        // não autorizadas. Resolver sem ele devolveria o caminho da TELA, que é outro produto.
        $efetiva = app(\App\Services\Consultas\CaminhoDiretoResolver::class)->efetiva($fonte, [
            'uf' => $uf,
            'canal' => \App\Support\Consultas\MargemOnrResolver::CANAL_API,
        ] + $alvo);

        return $efetiva->provider();
    }
}
