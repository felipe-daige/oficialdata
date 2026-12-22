<?php

namespace App\Services\Consultas;

use App\Services\Consultas\Contracts\Fonte;

class FonteRegistry
{
    /** @var array<string, Fonte> chave da fonte => Fonte */
    private array $fontes = [];

    /** @var array<string, Fonte> sub-atributo de consultas_incluidas => Fonte que o fornece */
    private array $porAtributo = [];

    /** @var list<class-string> classes de fonte que sumiram do disco com o processo de pé */
    private array $ausentes = [];

    /** @return list<class-string> */
    public function ausentes(): array
    {
        return $this->ausentes;
    }

    /**
     * Memo de {@see self::insumoGratuito()} — `indisponivel()` roda em laço por atributo, e a
     * resposta depende de `custoCreditos()`, que em fonte de repasse consulta tabela de preço.
     *
     * ⚠️ Vale pelo PROCESSO. Preço que saia de R$ 0 (ou chegue nele) só é relido depois do
     * `queue:restart` do worker — o que muda é a sujeição ao breaker, nunca a cobrança.
     *
     * @var array<string, bool>
     */
    private array $insumoGratuito = [];

    /**
     * O catálogo que responde o preço de venda em {@see self::insumoGratuito()}. Uma instância só:
     * cada `app()` novo relia `fonte_precos`, uma vez por fonte de provedor grátis (+28 queries por
     * render do catálogo, medido em 06/12/2026).
     */
    private ?\App\Services\Advocacia\CatalogoFontesAvulsas $catalogo = null;

    /** @param Fonte[] $fontes */
    public function __construct(array $fontes = [], private array $observacoesTecnicas = [])
    {
        foreach ($fontes as $f) {
            // Classe apagada com o processo de pé: fica fora do mapa, e a chave dela cai no caminho
            // "sem fonte" do job (falha interna, valor devolvido). Ver `Fontes\FonteAusente`.
            if ($f instanceof Fontes\FonteAusente) {
                $this->ausentes[] = $f::class;

                continue;
            }
            $this->fontes[$f->chave()] = $f;
            foreach ($f->fornece() as $atributo) {
                $this->porAtributo[$atributo] = $f;
            }
        }
    }

    public function get(string $chave): ?Fonte
    {
        return $this->fontes[$chave] ?? null;
    }

    /**
     * Todas as fontes registradas, chave => Fonte. Existe para o teste-guarda varrer o catálogo
     * inteiro (ex.: shape do `FonteComDiagnostico`) — a alternativa era duplicar a lista do
     * AppServiceProvider num teste, que envelhece calada a cada fonte nova.
     *
     * @return array<string, Fonte>
     */
    public function todas(): array
    {
        return $this->fontes;
    }

    /**
     * Chave da fonte a partir do SLUG efetivamente enviado ao provedor.
     *
     * Existe para a observação de saúde convergir no `ProviderResolver`: lá só se conhece o slug,
     * e sem esta tradução apenas a Consulta CNPJ (que sabe a fonte) teria detecção — as outras 11
     * entradas do provedor (monitoramento, vigilância, clearance, certidões de 2 etapas, expansão
     * de páginas, JUCESP, smokes) ficariam cegas.
     *
     * 3 fontes não têm slug fixo: `cadastro` (minhareceita monta a URL pelo CNPJ), `analise_fiscal`
     * (derivada, nunca chama provedor) e `cnd_municipal` (slug por UF+cidade).
     */
    public function chavePorSlug(string $slug, ?string $provider = null): ?string
    {
        if ($provider !== null && isset($this->observacoesTecnicas[$provider][$slug]['chave'])) {
            return $this->observacoesTecnicas[$provider][$slug]['chave'];
        }

        // minhareceita só serve o cadastro — o slug chega vazio.
        if ($provider === 'minhareceita') {
            return 'cadastro';
        }

        $mapa = $this->mapaSlug ??= $this->montarMapaSlug();

        if (isset($mapa[$slug])) {
            return $mapa[$slug];
        }

        // Slug com placeholder: o endereço real só existe em runtime (`tribunal/trt{n}/ceat` vira
        // `tribunal/trt12/ceat`), então casa por PADRÃO. Ver `montarMapaPadrao()`.
        foreach ($this->mapaPadrao ??= $this->montarMapaPadrao() as $regex => $chave) {
            if (preg_match($regex, $slug) === 1) {
                return $chave;
            }
        }

        // CND Municipal: `pref/{uf}/{cidade}/cnd` — a cobertura é por município, mas a SAÚDE é da
        // fonte (uma prefeitura fora do ar não é um endpoint novo por cidade). Continua à mão
        // porque `CndMunicipalFonte::slug()` não declara os placeholders.
        if (str_starts_with($slug, 'pref/') && str_ends_with($slug, '/cnd')) {
            return 'cnd_municipal';
        }

        return null;
    }

    /** @var array<string, string>|null slug fixo => chave da fonte */
    private ?array $mapaSlug = null;

    /** @var array<string, string>|null regex do slug com placeholder => chave da fonte */
    private ?array $mapaPadrao = null;

    /** @return array<string, string> */
    private function montarMapaSlug(): array
    {
        $mapa = [];
        foreach ($this->fontes as $chave => $fonte) {
            $slug = $fonte->slug();
            // Primeiro a registrar vence. Há 1 colisão real (`tcu/cni` serve `tcu_cni_inidoneo` e
            // `tcu_cni_inabilitado`): é a MESMA origem, então a saúde de qualquer uma das duas
            // descreve corretamente o TCU estar no ar ou não.
            if ($slug !== '' && ! isset($mapa[$slug])) {
                $mapa[$slug] = $chave;
            }
        }

        return $mapa;
    }

    /**
     * Fontes cujo `slug()` traz placeholder, como regex ancorada.
     *
     * 🔴 Existe porque o mapa de slug EXATO deixava essas fontes fora de tudo que pende do
     * `ProviderObservado`, e o buraco era mudo. Medido em 2026-09-10 nas duas CEATs
     * (`tribunal/trt{n}/ceat` e `…/ceat-digital`): as 8 chamadas pagas da base gravaram
     * `provedor_custos.fonte_chave = NULL` — a trilha mostrava "—" no custo da linha, sobre R$ 1,92
     * realmente faturados — e `fonte_saude_eventos` não tinha UMA linha de CEAT, então o breaker
     * nunca soube que a fonte existe: TRT fora do ar seguiria vendendo.
     *
     * `{n}` casa só dígitos (é número de região) e os demais placeholders casam um segmento sem
     * barra. A âncora de fim é obrigatória: sem ela o padrão do CEAT físico engoliria o slug do
     * CEAT DIGITAL, que é outra fonte, outro acervo e outra cobrança.
     *
     * @return array<string, string>
     */
    private function montarMapaPadrao(): array
    {
        $mapa = [];

        foreach ($this->fontes as $chave => $fonte) {
            $slug = $fonte->slug();

            if ($slug === '' || ! str_contains($slug, '{')) {
                continue;
            }

            // `preg_quote` escapa as chaves do placeholder (`{n}` vira `\{n\}`) — é sobre ESSA
            // grafia que o callback casa. Escapar primeiro é de propósito: garante que o resto do
            // slug entre literal, e o único trecho que vira metacaractere é o placeholder.
            $regex = preg_replace_callback(
                '/\\\{(\w+)\\\}/',
                fn (array $m) => $m[1] === 'n' ? '\d+' : '[^/]+',
                preg_quote($slug, '#'),
            );

            $mapa['#^'.$regex.'$#'] = $chave;
        }

        return $mapa;
    }

    public function aceitaTipo(string $chave, string $tipoPessoa): bool
    {
        $fonte = $this->get($chave);

        return $fonte !== null
            && in_array(strtoupper($tipoPessoa), array_map('strtoupper', $fonte->aceitaPessoa()), true);
    }

    /**
     * Fonte PAUSADA na origem (`consultas.fontes_pausadas`, env CONSULTAS_FONTES_PAUSADAS): a
     * InfoSimples despausa/pausa endpoints globalmente quando o site oficial está instável.
     *
     * O gate vive AQUI, no registry, e não numa classe base de provedor: pausa é decisão
     * OPERACIONAL sobre a chave da fonte, não característica do provedor. Enquanto morou em
     * `FonteInfoSimplesBase::pronta()`, toda fonte fora daquela hierarquia (ex.: AnaliseFiscalFonte,
     * derivada) ignorava o kill-switch em silêncio — o operador achava que tinha desligado a fonte
     * e ela seguia sendo vendida e executada.
     */
    public function pausada(string $chave): bool
    {
        if (in_array($chave, (array) config('consultas.fontes_pausadas', []), true)) {
            return true;
        }

        $fonte = $this->get($chave);
        if (! PausaProvedor::alguma() || ! $fonte || ! PausaProvedor::ativa($fonte->provider())) {
            return false;
        }

        // Sem alvo, preservar alternativas próprias. A matriz confere a rota de cada alvo.
        $direta = $this->get(CaminhoDiretoResolver::CAMINHOS_DIRETOS[$chave] ?? '');
        if (! $direta || PausaProvedor::ativa($direta->provider())
            || in_array($direta->chave(), (array) config('consultas.fontes_pausadas', []), true)) {
            return true;
        }

        // A consulta unificada usa a cobertura das prefeituras mesmo sem publicar a direta avulsa.
        if ($direta instanceof Fontes\Advocacia\CndMunicipalDiretaFonte) {
            return $direta::cobertura() === [];
        }

        return $direta instanceof Contracts\FonteCertidaoDireta
            ? ! $direta->protocoloPronto()
            : ! $direta->pronta();
    }

    /**
     * Um humano mandou não chamar: pausa por env OU linha fechada à mão no console. Nem o insumo
     * gratuito nem a sonda do retry atravessam isto — o breaker é suspeita automática, isto não.
     */
    public function bloqueioHumano(string $chave): bool
    {
        return $this->pausada($chave) || app(Saude\FonteSaudeService::class)->fechadaAMao($chave);
    }

    /**
     * Fonte fora de operação AGORA: pausada por env OU derrubada pelo breaker automático
     * (docs/plataforma/camada-consultas/saude-fontes.md). Mesmo efeito nos dois casos — não entra no plano, não roda,
     * não cobra; o alvo recebe INDISPONÍVEL.
     *
     * Mora aqui pelo mesmo motivo que `pausada()`: indisponibilidade é decisão OPERACIONAL sobre a
     * chave da fonte, não característica do provedor. Deixar o gate numa classe base faria toda
     * fonte fora daquela hierarquia (ex.: `AnaliseFiscalFonte`) escapar do kill-switch em silêncio.
     *
     * `degradado` (instável) NÃO bloqueia: a fonte continua vendendo, só com aviso.
     *
     * 🔴 E o INSUMO GRATUITO atravessa o breaker — ver {@see self::insumoGratuito()}.
     */
    public function indisponivel(string $chave): bool
    {
        if ($this->bloqueioHumano($chave)) {
            return true;
        }

        if ($this->insumoGratuito($chave)) {
            return false;
        }

        $saude = app(Saude\FonteSaudeService::class);
        if ($saude->disponivel($chave)) {
            return false;
        }

        // 🔴 Breaker da REVENDA aberto, caminho próprio que cobre a vendida inteira de pé: a venda
        // continua pelo nosso caminho. Caso real: a InfoSimples devolveu `603` para a CND Federal em
        // 02/12/2026 e o breaker tirou a `cnd_federal` de tudo (tela, relatórios, Ficha), com o robô
        // próprio pronto atrás. A direta tem breaker e linha próprios: se ELA cair, a vendida cai junto.
        $direta = CaminhoDiretoResolver::CAMINHOS_DIRETOS[$chave] ?? null;

        return ! ($direta !== null && CaminhoDiretoResolver::diretaBastaSozinha($chave) && $saude->disponivel($direta));
    }

    /**
     * Fonte que não custa nada a ninguém: provedor gratuito E R$ 0 para o cliente.
     *
     * 🔴 Só ela atravessa o BREAKER, e o motivo é o que o breaker existe para proteger. Ele é um
     * disjuntor de DINHEIRO — não queimar chamada paga numa origem morta. Onde não há chamada paga,
     * o custo de tentar é o tempo de uma requisição (~600 ms medidos na minhareceita) e o custo de
     * NÃO tentar é uma entrega perdida.
     *
     * Perdida por tabela, ainda por cima: o `cadastro` não é produto, é o que traz UF, município e
     * data de início para as ~41 fontes PJ que decidem `aplicavelPara()` por esses campos. Derrubá-lo
     * derruba com ele a CND Municipal, a CEAT e o Valores a Receber, que caem em `nao_aplicavel` por
     * falta de um dado que estava de graça a uma requisição de distância. Medido nos lotes #653 e
     * #658 (2026-09-15), com o breaker do `cadastro` aberto desde 09-14 04:00 por três respostas
     * `400` e só reaberto em 09-15 19:30 — a origem respondia normalmente no dia seguinte.
     *
     * ⚠️ **A PAUSA por env continua valendo** (ver `indisponivel()`): breaker é suspeita automática,
     * feita para ser desmentida por uma chamada; pausa é um humano mandando não chamar. Isentar as
     * duas faria o kill-switch deixar de desligar.
     *
     * ⚠️ E o critério é o PREÇO, não o provedor. O e-SAJ é provedor gratuito e a busca é vendida
     * (R$ 3,90 no Gratuito): com dinheiro em jogo, o breaker volta a mandar. Vale o custo da fonte
     * E o preço de venda do catálogo (`CatalogoFontesAvulsas::precoDe`, tabela sem comprador). O
     * provedor é conferido primeiro só por ser o teste barato: os outros dois consultam tabela de
     * preço, e `indisponivel()` roda em laço.
     */
    private function insumoGratuito(string $chave): bool
    {
        if (array_key_exists($chave, $this->insumoGratuito)) {
            return $this->insumoGratuito[$chave];
        }

        $fonte = $this->fontes[$chave] ?? null;

        // 🔴 O preço de VENDA também (decisão do Felipe, 06/12/2026): desde que o preço saiu da
        // fonte para o catálogo, `custoCreditos()` dá 0 em fonte vendida (o e-SAJ custa R$ 3,90 no
        // Gratuito), e ela atravessava o breaker com dinheiro do cliente em jogo. O catálogo é
        // resolvido aqui, e não no construtor, porque ele mesmo depende deste registro.
        $gratuito = $fonte !== null
            && in_array($fonte->provider(), (array) config('consultas.providers_gratuitos', []), true)
            && $fonte->custoCreditos() <= 0.0
            && ($this->catalogo ??= app(\App\Services\Advocacia\CatalogoFontesAvulsas::class))->precoDe($chave) <= 0.0;

        return $this->insumoGratuito[$chave] = $gratuito;
    }

    /**
     * True se TODOS os sub-atributos do plano (consultas_incluidas) são fornecidos
     * por uma fonte registrada E PRONTA (gate de liga/desliga do provider).
     */
    public function cobre(array $atributos): bool
    {
        if (empty($atributos)) {
            return false;
        }

        $inline = (array) config('consultas.atributos_inline', []);

        foreach ($atributos as $atributo) {
            // Atributos inline (ex: parecer_fiscal) são renderizados dos dados — não exigem fonte.
            if (in_array($atributo, $inline, true)) {
                continue;
            }
            $fonte = $this->porAtributo[$atributo] ?? null;
            if (! $fonte || ! $fonte->pronta() || $this->indisponivel($fonte->chave())) {
                return false;
            }
        }

        return true;
    }

    /**
     * Fontes (deduplicadas) necessárias para atender os sub-atributos do plano.
     *
     * @return Fonte[]
     */
    public function fontesDe(array $atributos, ?string $tipoPessoa = null): array
    {
        $out = [];
        foreach ($atributos as $atributo) {
            $fonte = $this->porAtributo[$atributo] ?? null;
            // Pausada na origem ou derrubada pelo breaker não roda nem cobra, mesmo que o atributo
            // venha de um lote/plano criado antes da pausa (`get()` segue devolvendo a fonte: o
            // follow-up de 2 etapas precisa resolver pedidos já pagos e em voo).
            if ($fonte
                && ! $this->indisponivel($fonte->chave())
                && ($tipoPessoa === null || $this->aceitaTipo($fonte->chave(), $tipoPessoa))) {
                $out[$fonte->chave()] = $fonte;
            }
        }

        return array_values($out);
    }

    /**
     * O COMPLEMENTO de `fontesDe()`: as fontes que serviriam a estes atributos e ficaram de fora
     * **só** por indisponibilidade (pausa por env ou breaker aberto).
     *
     * 🔴 Existe porque `fontesDe()` filtra em SILÊNCIO, e quem chama recebe uma lista já sem elas —
     * sem saber que faltou alguma. No lote 516 (2026-09-02) o breaker do `cnd_federal` abriu
     * 11 min DEPOIS da compra: os alvos processados a seguir não receberam bloco, nem
     * `_fontes_erro`, nem `_fontes_meta`, nem pendência. A fonte foi cobrada adiantado e sumiu do
     * resultado sem deixar rastro — indistinguível de "nunca foi pedida". Aconteceu com dois
     * clientes no mesmo dia.
     *
     * A exclusão por COBERTURA/tipo de pessoa não entra aqui de propósito: aquela é decisão da
     * compra e já é gravada por `ExecutarLoteAvulsoService` em `_fontes_excluidas`. Esta é decisão
     * da EXECUÇÃO — só dá para saber na hora de rodar — e por isso precisa de trilha própria.
     *
     * @return Fonte[]
     */
    public function fontesForaDoArDe(array $atributos, ?string $tipoPessoa = null): array
    {
        $out = [];
        foreach ($atributos as $atributo) {
            $fonte = $this->porAtributo[$atributo] ?? null;
            if ($fonte
                && $this->indisponivel($fonte->chave())
                && ($tipoPessoa === null || $this->aceitaTipo($fonte->chave(), $tipoPessoa))) {
                $out[$fonte->chave()] = $fonte;
            }
        }

        return array_values($out);
    }

    /**
     * O OUTRO complemento de `fontesDe()`: os atributos que este registro NÃO SABE RESOLVER.
     *
     * 🔴 `fontesDe()` e `fontesForaDoArDe()` abrem as duas com `if ($fonte && …)`. Atributo que não
     * está em `porAtributo` cai fora das DUAS em silêncio: o loop do job nunca vê a chave, o alvo
     * sai sem bloco, sem `_fontes_erro`, sem `_fontes_meta` e sem estorno — indistinguível de nunca
     * ter sido pedido. O `fontesForaDoArDe()` fechou o buraco de "conheço mas está fora do ar" e
     * deixou este aberto.
     *
     * Não é hipótese. No lote 518 (2026-09-03 01:09 UTC) a Victoria comprou
     * `tjal_esaj_primeiro_grau` + `tjal_esaj_segundo_grau` por R$ 2,00 e recebeu uma. O worker
     * roda com `opcache.validate_timestamps => Off` e estava de pé desde 2026-09-01: o
     * `AppServiceProvider` congelado nele registrava o 1º grau (adicionado 09-02 06:33 UTC) e não
     * o 2º (adicionado 09-02 23:09 UTC). O container web valida timestamps, então a VITRINE
     * conhecia a fonte, vendeu e cobrou — e o worker pulou sem uma linha de log.
     *
     * Ou seja: a causa raiz é de DEPLOY (ver `queue:restart` em docs/plataforma/camada-consultas),
     * e por isso o job trata este caso com `Log::error` e não com o `warning` da fonte fora do ar.
     * Fonte fora do ar é fato da origem; chave vendida que o worker não resolve é defeito nosso.
     *
     * Atributo INLINE (`consultas.atributos_inline`, ex.: `parecer_fiscal`) não entra: ele é
     * renderizado do dado e nunca teve fonte — é a mesma dispensa que `cobre()` já faz.
     *
     * @return list<string> os atributos pedidos, na ordem em que vieram, sem fonte que os forneça
     */
    public function atributosSemFonteDe(array $atributos): array
    {
        $inline = (array) config('consultas.atributos_inline', []);

        $out = [];
        foreach ($atributos as $atributo) {
            $atributo = (string) $atributo;

            if (in_array($atributo, $inline, true) || isset($this->porAtributo[$atributo])) {
                continue;
            }

            $out[$atributo] = true;
        }

        return array_keys($out);
    }
}
