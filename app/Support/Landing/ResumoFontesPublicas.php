<?php

namespace App\Support\Landing;

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Support\EsferaFonte;
use Illuminate\Support\Facades\Cache;

/**
 * Contagem VIVA das fontes de consulta para a landing pública.
 *
 * A `/solucoes` anunciava `$activeCnpjSources = 7` hardcodado enquanto o catálogo passava de 80
 * fontes — número de landing envelhece sozinho e ninguém percebe. Aqui os números vêm do mesmo
 * `CatalogoFontesAvulsas` que monta a vitrine autenticada. A dimensão institucional usa o catálogo
 * inteiro; a vitrine detalhada e a precificação continuam separando o que está vendável agora.
 *
 * O catálogo lê `fonte_precos` e o registry a cada chamada; a landing é anônima e alto volume,
 * por isso o resultado fica em cache curto. TTL pequeno de propósito: o objetivo é absorver a
 * rajada, não congelar o número por horas depois de uma fonte cair.
 */
final class ResumoFontesPublicas
{
    private const CACHE_KEY = 'landing_resumo_fontes_v4';

    private const CACHE_TTL = 900;

    /**
     * Grupos com o total catalogado, a contagem vendável agora, nomes publicados e a marca de
     * fonte sensível.
     *
     * `sensivel` vem do próprio catálogo (`chavesSensiveis()`): são as fontes que exigem
     * finalidade declarada por LGPD. Aparecer marcada na vitrine pública é deliberado — é o
     * oposto de esconder, e evita que a seção do catálogo pareça convidar ao uso indevido de
     * dado pessoal (o caso de triagem de inquilino, vetado em docs/verticais/imobiliaria/README.md).
     *
     * @return array<string, array{label: string, disponiveis: int, total: int, nomes: list<string>, fontes: list<array{nome: string, sensivel: bool}>}>
     */
    public static function porGrupo(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function (): array {
            $catalogo = app(CatalogoFontesAvulsas::class);
            $out = [];

            foreach ($catalogo->grupos() as $chave => $grupo) {
                $grupo['fontes'] = array_values(array_filter(
                    $grupo['fontes'], fn (array $fonte) => EsferaFonte::publicavel($fonte['chave']),
                ));
                if ($grupo['fontes'] === []) {
                    continue;
                }
                $disponiveis = array_values(array_filter(
                    $grupo['fontes'],
                    fn (array $fonte) => ($fonte['estado'] ?? null) === 'disponivel',
                ));

                $out[$chave] = [
                    'label' => (string) $grupo['label'],
                    'disponiveis' => count($disponiveis),
                    'total' => count($grupo['fontes']),
                    'nomes' => array_map(fn (array $fonte) => (string) $fonte['nome'], $disponiveis),
                    'fontes' => array_map(fn (array $fonte) => [
                        'nome' => (string) $fonte['nome'],
                        'sensivel' => (bool) ($fonte['sensivel'] ?? false),
                    ], $disponiveis),
                ];
            }

            return $out;
        });
    }

    /**
     * Grupos reordenados para uma vertical: os de `$destaque` primeiro, na ordem pedida, e o
     * resto do catálogo depois na ordem de `config/advocacia.grupos`.
     *
     * Existe porque a seção de fontes é a MESMA nas quatro páginas — o que muda é o que aparece
     * primeiro. Filtrar por vertical seria pior: quem entra pela página de imobiliária também
     * compra fonte trabalhista, e esconder o catálogo esconde o tamanho do produto.
     *
     * @param  list<string>  $destaque
     * @return array<string, array<string, mixed>>
     */
    public static function ordenadoPara(array $destaque = []): array
    {
        $grupos = self::porGrupo();
        $out = [];

        foreach ($destaque as $chave) {
            if (isset($grupos[$chave])) {
                $out[$chave] = $grupos[$chave];
            }
        }

        return $out + $grupos;
    }

    /** Quantos grupos temáticos o catálogo publica com pelo menos uma fonte vendável. */
    public static function totalGrupos(): int
    {
        return count(array_filter(self::porGrupo(), fn (array $g) => $g['disponiveis'] > 0));
    }

    /** Quantas fontes o usuário consegue contratar agora, somando todos os grupos. */
    public static function totalDisponivel(): int
    {
        return array_sum(array_column(self::porGrupo(), 'disponiveis'));
    }

    /**
     * Quantas fontes já pertencem ao catálogo da plataforma, inclusive as temporariamente em
     * manutenção, indisponíveis ou ainda não liberadas para venda. Este é o número institucional
     * da landing; disponibilidade comercial continua sendo `totalDisponivel()`.
     */
    public static function totalCatalogo(): int
    {
        return array_sum(array_column(self::porGrupo(), 'total'));
    }

    /**
     * As fontes que a home mostra ANTES de qualquer rolagem — a vitrine inteira continua na
     * página, isto é só a ordem de chegada.
     *
     * O catálogo tem 87 fontes e a home não pode abrir por ordem de config: a primeira página
     * decide se o visitante entende que o produto serve para ele. O critério de cada escolha:
     *
     * 1. **`cadastro` primeiro, e sozinho no posto**: é a única de R$ 0,00. Convite que não pede
     *    cartão vale mais que qualquer descrição.
     * 2. **Órgão que o leigo reconhece.** "Receita Federal", "Caixa", "TJSP", "Banco Central"
     *    fazem o cartão ser lido; "CEAF", "COMPROT" e "ICIJ" só dizem algo a quem já é do ramo —
     *    esses continuam no catálogo, mas não na porta de entrada.
     * 3. **Uma dor que o visitante já teve**, não uma capacidade abstrata: CND Federal e FGTS
     *    ajudam na regularidade; a lista da PGFN mostra dívida ativa antes de fechar negócio.
     *    CNDT continua no catálogo expandido para não concentrar a primeira grade no fiscal.
     * 4. **As três verticais representadas**, na proporção do produto: contador (regularidade e
     *    situação fiscal), advogado (TJSP 1º grau e processos), imobiliária (busca prévia e matrícula).
     *    Uma home que abre só com certidão fiscal diz "isto é para contador".
     * 5. **Duas de alto apelo de descoberta** — participação societária e Valores a Receber do
     *    BCB — porque respondem "o que eu ainda não sei sobre esta pessoa/empresa", que é a
     *    pergunta que faz alguém criar conta.
     *
     * 🔴 **Fora da porta de entrada, de propósito:** antecedentes criminais, mandados de prisão e
     * as demais fontes marcadas `sensivel` (exigem finalidade declarada por LGPD). Elas seguem no
     * catálogo, buscáveis e marcadas — o que não se faz é usá-las de isca, porque isca atrai o
     * público que ela promete, e triagem de pessoa por antecedente é justamente o uso vetado em
     * `docs/verticais/imobiliaria/README.md`.
     * Os nove primeiros precisam ser selecionáveis na venda: `protestos` está indisponível,
     * `onr_mapa_registro` segue gated após erro 600 na origem, e a pesquisa vendida do TJSP é
     * `tjsp_esaj_primeiro_grau` (a chave paga antiga saiu da prateleira).
     *
     * Chave que sair do catálogo simplesmente não aparece — nada quebra, e o resto sobe uma casa.
     *
     * @var list<string>
     */
    private const DESTAQUES_LANDING = [
        'cadastro',                  // R$ 0,00 — a porta
        'pgfn_devedores',            // dívida ativa antes de fechar negócio
        'tjsp_esaj_primeiro_grau',   // advogado: pesquisa vendida do TJSP
        'participacao_societaria',   // due diligence: todas as empresas de um CPF
        'cnd_federal',               // contador: a certidão mais pedida do país
        'pesquisa_previa_bens',      // imobiliária: matrículas ligadas ao CPF/CNPJ
        'registradores_certidao',    // imobiliária: matrícula em inteiro teor
        'crf_fgts',                  // contador: regularidade trabalhista
        'bcb_valores_receber',       // apelo de descoberta, alto reconhecimento
        'cndt',                      // contador: trava contrato e licitação
        'certidao_tjsp',             // advogado: certidão cível do TJSP
    ];

    /**
     * O catálogo público inteiro, com as fontes de `DESTAQUES_LANDING` à frente.
     *
     * A home renderiza TUDO — os 87 cartões já estavam no HTML por causa do modal, então listar
     * não custa byte novo — e corta a exibição no CSS/JS. Por isso a ordem é o que decide o que
     * aparece antes do "ver todas": ordenar aqui é mais barato e mais honesto que manter uma
     * segunda lista curada e uma lista completa que podem divergir.
     *
     * @return list<array<string, mixed>>
     */
    public static function catalogoComDestaques(): array
    {
        $catalogo = self::catalogoPublico();
        $porChave = array_column($catalogo, null, 'chave');

        $destaques = [];
        foreach (self::DESTAQUES_LANDING as $chave) {
            if (isset($porChave[$chave])) {
                $destaques[] = $porChave[$chave];
                unset($porChave[$chave]);
            }
        }

        return array_merge($destaques, array_values($porChave));
    }

    /** Quantas fontes a home mostra antes do botão "ver todas". */
    public static function totalDestaques(): int
    {
        return count(array_intersect(
            self::DESTAQUES_LANDING,
            array_column(self::catalogoPublico(), 'chave'),
        ));
    }

    /**
     * Catálogo detalhado para a vitrine PÚBLICA (modal da `/consulta`): cartão com logo do órgão,
     * descrição, preço e para que documento a fonte serve.
     *
     * Entra o catálogo INTEIRO, inclusive fonte em manutenção ou indisponível, e **sem marcar o
     * estado** — decisão do Felipe em 2026-08-16. A vitrine pública responde "o que a plataforma
     * cobre", não "o que está de pé neste minuto": quem ainda está decidindo se cria conta não tem
     * o que fazer com uma indisponibilidade que muda sozinha. A disponibilidade real continua dita
     * onde ela importa — dentro do app, antes de cobrar; `porGrupo()` e a vitrine autenticada
     * seguem separando `disponivel` do resto.
     *
     * ⚠️ Custo aceito: alguém pode criar conta por uma fonte que hoje não emite. Se virar
     * reclamação, o conserto é marcar o estado no cartão, não voltar a esconder a fonte.
     *
     * O filtro de documento lê `tipos_pessoa_planejados` (a intenção completa da fonte), não
     * `tipos_pessoa` (o que ela aceita agora) — senão a manutenção que paramos de exibir voltaria
     * pela porta dos fundos, sumindo a fonte do filtro de CPF. Duas fontes do catálogo não
     * declaram nenhum dos dois; essas aparecem só em "Todas".
     *
     * Fonte sensível (finalidade declarada por LGPD) vai marcada, não escondida: mesmo critério
     * de `porGrupo()`.
     *
     * @param  string|null  $tipoPessoa  'PF' ou 'PJ' filtra o catálogo; `null` traz tudo.
     * @return list<array{chave:string, nome:string, descricao:string, orgao_nome:string, orgao_logo:?string, orgao_logo_fundo:?string, preco:float, preco_a_partir_de:bool, documentos:string, grupo:string, sensivel:bool}>
     */
    public static function catalogoPublico(?string $tipoPessoa = null): array
    {
        $catalogo = Cache::remember(self::CACHE_KEY.'_cards', self::CACHE_TTL, function (): array {
            $out = [];

            foreach (app(CatalogoFontesAvulsas::class)->grupos() as $grupo) {
                foreach ($grupo['fontes'] as $fonte) {
                    if (! EsferaFonte::publicavel($fonte['chave'])) {
                        continue;
                    }
                    $out[] = [
                        'chave' => (string) $fonte['chave'],
                        'nome' => (string) $fonte['nome'],
                        'descricao' => (string) ($fonte['descricao'] ?? ''),
                        'orgao_nome' => (string) ($fonte['orgao_nome'] ?? ''),
                        'orgao_logo' => $fonte['orgao_logo'] ?? null,
                        'orgao_logo_fundo' => $fonte['orgao_logo_fundo'] ?? null,
                        'preco' => (float) ($fonte['preco'] ?? 0),
                        'preco_a_partir_de' => (bool) ($fonte['preco_a_partir_de'] ?? false),
                        'documentos' => (string) ($fonte['documentos_aceitos_label'] ?? ''),
                        'tipos_pessoa' => array_values((array) (
                            ($fonte['tipos_pessoa_planejados'] ?? []) ?: ($fonte['tipos_pessoa'] ?? [])
                        )),
                        'grupo' => (string) $grupo['label'],
                        'sensivel' => (bool) ($fonte['sensivel'] ?? false),
                        // Ainda não se compra (sem integração, ou produto da tela própria fechado ao público):
                        // o card mostra "Em breve" em vez de prometer o que a conta nova não encontra (04/12/2026).
                        'em_breve' => ($fonte['estado'] ?? null) === 'em_breve',
                    ];
                }
            }

            return $out;
        });

        if ($tipoPessoa === null) {
            return $catalogo;
        }

        return array_values(array_filter(
            $catalogo,
            fn (array $fonte) => in_array($tipoPessoa, $fonte['tipos_pessoa'], true),
        ));
    }

    /**
     * Kits prontos da vitrine PÚBLICA: os presets globais do admin (`consulta_kits`), com o preço
     * que a plataforma cobra por alvo e as fontes que os compõem.
     *
     * A escada por CNPJ (Gratuito · Validação · Licitação · Compliance) É kit desde a migração
     * à la carte — `sistema = true` em `consulta_kits`. Por isso a `/precos` deixou de ter uma
     * seção de "planos de consulta" em 2026-08-19: era uma segunda gramática para o mesmo dado,
     * com preço vindo de `monitoramento_planos` em vez do catálogo que cobra.
     *
     * Preço: `resumoKit()` — o MESMO do painel admin e da vitrine autenticada (fixo quando
     * definido, senão soma das fontes com o desconto% do kit). `preco_bruto` só é exibido quando
     * há desconto real; sem isso, a página inventaria uma âncora que a cobrança não pratica.
     *
     * Segmentação: só entram `publico = 'todos'`. Kit `selecionados` é oferta dirigida a contas
     * específicas — publicar na landing é vazar acordo comercial de terceiro.
     *
     * @return list<array{slug: string, nome: string, descricao: ?string, sistema: bool, fontes: list<string>, total_fontes: int, preco_total: float, preco_bruto: float, tem_desconto: bool}>
     */
    public static function kitsPublicos(): array
    {
        return Cache::remember(self::CACHE_KEY.'_kits', self::CACHE_TTL, function (): array {
            $catalogo = app(CatalogoFontesAvulsas::class);

            // chave → nome publicado, para o cartão listar as fontes com o mesmo rótulo do modal.
            $nomes = [];
            foreach ($catalogo->grupos() as $grupo) {
                foreach ($grupo['fontes'] as $fonte) {
                    $nomes[(string) $fonte['chave']] = (string) $fonte['nome'];
                }
            }

            $out = [];

            foreach (\App\Models\ConsultaKit::globais()->ativos()->where('publico', 'todos')->get() as $kit) {
                $resumo = $catalogo->resumoKit($kit);

                if ($resumo['fontes'] === []) {
                    continue;
                }

                // O kit é uma oferta indivisível: não expor fonte interna nem anunciar preço de
                // um conjunto mutilado. Kits com base privada ficam só na plataforma autenticada.
                if (collect($resumo['fontes'])->contains(fn (string $chave) => ! EsferaFonte::publicavel($chave))) {
                    continue;
                }

                $out[] = [
                    'slug' => (string) $kit->slug,
                    'nome' => (string) $kit->nome,
                    'descricao' => $kit->descricao,
                    'sistema' => (bool) $kit->sistema,
                    'fontes' => array_values(array_map(
                        fn (string $chave) => $nomes[$chave] ?? $chave,
                        $resumo['fontes'],
                    )),
                    'total_fontes' => count($resumo['fontes']),
                    'preco_total' => (float) $resumo['total'],
                    'preco_bruto' => (float) $resumo['bruto'],
                    'tem_desconto' => round($resumo['total'], 2) < round($resumo['bruto'], 2),
                ];
            }

            // Mesma escada da vitrine autenticada: os kits de sistema (a porta de entrada do
            // contador) primeiro, e dentro de cada bloco o preço crescente.
            usort($out, fn (array $a, array $b) => [! $a['sistema'], $a['preco_total']]
                <=> [! $b['sistema'], $b['preco_total']]);

            return $out;
        });
    }

    /** Disponíveis em um grupo específico da vitrine (`fiscal`, `processual`, `imoveis`, …). */
    public static function disponiveisNoGrupo(string $grupo): int
    {
        return (int) (self::porGrupo()[$grupo]['disponiveis'] ?? 0);
    }

    /**
     * Nomes das fontes vendáveis de um grupo, para as nuvens de chips da landing.
     *
     * @return list<string>
     */
    public static function nomesDoGrupo(string $grupo, ?int $limite = null): array
    {
        $nomes = self::porGrupo()[$grupo]['nomes'] ?? [];

        return $limite === null ? $nomes : array_slice($nomes, 0, $limite);
    }
}
