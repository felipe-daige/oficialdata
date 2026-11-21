<?php

namespace App\Services\Advocacia;

use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\Contracts\EspecificacaoApi;
use App\Services\Consultas\FonteRegistry;
use App\Support\EsferaFonte;
use App\Support\SiglaFonte;
use Illuminate\Support\Carbon;

/**
 * O catálogo de consultas como PEÇA IMPRESSA — o PDF que o comercial manda para o cliente.
 *
 * Não é um segundo catálogo: é um recorte de `CatalogoFontesAvulsas::grupos()`, e é de propósito
 * que ele passe por lá em vez de ler `config('advocacia.grupos')` direto. A vitrine já resolve as
 * cinco coisas que a peça erraria sozinha — fonte desativada no admin, janela fechada, breaker
 * derrubado, manutenção comercial e preço de tabela. Anunciar no papel uma fonte que a vitrine
 * não vende é o único defeito que este arquivo existe para impedir.
 *
 * 🔴 **A peça não conhece comprador.** `grupos()` é chamado SEM `userId`, então todo preço aqui é
 * o de TABELA: sem desconto de plano, sem piso de tier, sem acordo personalizado. Um PDF que
 * circula por e-mail não tem sessão, e imprimir o preço de uma conta específica transformaria
 * material de prospecção em proposta — que é outra peça, com outra assinatura.
 *
 * Impressão: `catalogo:pdf`. Desenho: `resources/views/reports/catalogo-comercial.blade.php`.
 */
class CatalogoPecaComercial
{
    /**
     * Estado da vitrine em que a fonte é COMPRÁVEL agora.
     *
     * A peça lista os outros dois estados também (decisão do Felipe, 2026-09-14: "põe as que estão
     * em manutenção na lista, inclusas elas"), mas separados e sem preço em destaque — quem lê o
     * catálogo precisa distinguir o que roda hoje do que está a caminho.
     *
     * 🔴 Toda CONTAGEM da peça — manchete, esferas, faixas de preço, o total da capa — conta
     * apenas este estado. Somar as em breve faria a capa anunciar "97 das 148", número que inclui
     * o que ainda não entrega: seria a peça mentindo com dado verdadeiro.
     */
    private const ESTADO_VENDAVEL = 'disponivel';

    /**
     * Provedores cujas fontes NÃO entram em material de divulgação.
     *
     * 🔴 Decisão do Felipe, 2026-09-14: as fontes do bot do Telegram (`skynet`) não vão para peça
     * que circula fora da plataforma. São revenda de dado pessoal de TERCEIRO — CPF por nome,
     * titular de telefone e de e-mail, ficha investigativa de CPF, veicular — vinda de uma base
     * privada, e ele não considera legítimo anunciá-las.
     *
     * ⚠️ **Isto barra a DIVULGAÇÃO, não a venda.** As cinco continuam vendáveis em
     * `/app/consultas`, em `/app/investigacao` e como card em `/app/apis`. São perguntas
     * diferentes, e esta classe só responde a primeira.
     *
     * O corte é por PROVEDOR, e não por lista de chaves, para fonte nova do mesmo bot já nascer de
     * fora. E não é `advocacia.fontes_sensiveis`, que é um eixo mais largo: lá estão também
     * `antecedentes_pf`, `mandado_prisao` e `certidao_tjmg_criminal`, que são emitidas por órgão
     * OFICIAL e continuam na peça — sensível diz quem responde pelo acesso, não quem pode ser
     * anunciado.
     *
     * @var list<string>
     */
    private const PROVEDORES_NAO_DIVULGAVEIS = ['skynet'];

    /** @var array<string, string|null> Memo do data URI por arquivo de logo — 121 fontes para 43 marcas. */
    private array $logosMemo = [];

    public function __construct(
        private CatalogoFontesAvulsas $catalogo,
        private FonteRegistry $registry,
        private CatalogoApisProprias $apis,
    ) {}

    /**
     * `$comPreco = false` monta a versão de prospecção (2026-10-13): mesma lista, sem nenhum valor
     * no papel — para a conversa em que o assunto é O QUE consultamos, não quanto custa. Os números
     * de preço continuam calculados (o contrato do array não muda); quem os esconde é o desenho.
     *
     * @return array{
     *     com_preco: bool,
     *     orgaos: int,
     *     gerado_em: Carbon,
     *     total: int,
     *     total_em_breve: int,
     *     grupos: list<array{chave: string, label: string, fontes: list<array<string, mixed>>, em_breve: list<array<string, mixed>>}>,
     *     esferas: list<array{label: string, total: int, pct: float}>,
     *     manchete: array{preco: float, total: int, pct: int},
     *     oferta: array{dias: int, plano: string, aprovacao_manual: bool},
     *     faixas: list<array{label: string, total: int, nota: string|null}>,
     *     marcas: list<string>,
     *     total_api: int
     * }
     */
    public function montar(bool $comPreco = true): array
    {
        $grupos = [];
        $todas = [];
        $apiPorChave = $this->apisAbertas();

        foreach ($this->catalogo->grupos() as $chaveGrupo => $grupo) {
            $fontes = [];
            $emBreve = [];
            foreach ($grupo['fontes'] as $fonte) {
                // O corte por provedor vale para os DOIS estados: fonte que não se divulga não se
                // divulga nem como promessa.
                if ($this->naoDivulgavel((string) $fonte['chave'])) {
                    continue;
                }

                $linha = $this->linha($fonte, $apiPorChave);

                if (($fonte['estado'] ?? null) === self::ESTADO_VENDAVEL) {
                    $fontes[] = $linha;
                    $todas[] = $linha;

                    continue;
                }

                $emBreve[] = $linha;
            }

            if ($fontes === [] && $emBreve === []) {
                continue;
            }

            $grupos[] = [
                'chave' => $chaveGrupo,
                'label' => (string) $grupo['label'],
                'fontes' => $fontes,
                // Vão DEPOIS das compráveis, sempre: o leitor encontra primeiro o que pode usar
                // hoje, e o que está a caminho é o complemento da leitura, não a abertura dela.
                'em_breve' => $emBreve,
            ];
        }

        return [
            'com_preco' => $comPreco,
            // Órgãos emissores distintos entre as fontes PUBLICADAS — o número que a capa sem
            // preço destaca no lugar da manchete de preço.
            'orgaos' => count(array_unique(array_filter(array_column($todas, 'orgao_nome')))),
            'gerado_em' => Carbon::now(),
            'total' => count($todas),
            'total_em_breve' => array_sum(array_map(
                fn (array $g) => count($g['em_breve']),
                $grupos,
            )),
            'grupos' => $grupos,
            'esferas' => $this->esferas($todas),
            'manchete' => $this->manchete($todas),
            'oferta' => $this->oferta(),
            'faixas' => $this->faixas($todas),
            // Quantas fontes PUBLICADAS respondem por API hoje — o número que a peça anuncia.
            'total_api' => count(array_filter(array_column($todas, 'api_slug'))),
            // A capa desenha os brasões de quem emite. São os das fontes PUBLICADAS, não os 51 do
            // `config('orgaos.marcas')`: a capa não pode exibir marca de órgão que a peça não
            // oferece — seria vitrine de coisa que não está à venda.
            'marcas' => array_values(array_unique(array_filter(
                array_column($todas, 'orgao_logo')
            ))),
        ];
    }

    /**
     * Chave da fonte → slug da API, só das APIs que um cliente chama hoje (`integravel()`).
     *
     * Admin-only e cards em prospecção ficam de fora: material que circula fora da plataforma não
     * anuncia porta que responde 404. `publicas()` já tira as investigativas.
     *
     * @return array<string, string>
     */
    private function apisAbertas(): array
    {
        $mapa = [];
        // 🔴 A spec CANÔNICA da chave, não "a última do laço": desde 10/11/2026 a `cnd_estadual`
        // tem dezessete endpoints por UF além da unificada, e `$mapa[$chave] = $slug` dentro do
        // laço mandaria a peça comercial anunciar a UF que calhasse de ficar no fim da lista.
        foreach ($this->apis->canonicas() as $chave => $spec) {
            /** @var EspecificacaoApi $spec */
            if ($spec->integravel() && isset($this->apis->publicas()[$spec->slug()])) {
                $mapa[$chave] = $spec->slug();
            }
        }

        return $mapa;
    }

    /**
     * A fonte não vai para material de divulgação: vem de provedor barrado OU é base privada.
     *
     * Base privada (score, Quod, renda presumida — decisão do Felipe, 2026-10-13) sai pela régua de
     * `EsferaFonte::publicavel()`, a mesma das páginas públicas, e NÃO pelo provedor: protestos e
     * CADIN nacional passam pelo mesmo bureau, mas a origem deles é cartório e PGFN e ficam na peça.
     */
    private function naoDivulgavel(string $chave): bool
    {
        if (! EsferaFonte::publicavel($chave)) {
            return true;
        }

        $fonte = $this->registry->get($chave);

        return $fonte !== null
            && in_array($fonte->provider(), self::PROVEDORES_NAO_DIVULGAVEIS, true);
    }

    /**
     * Uma linha do catálogo impresso.
     *
     * `preco_cheio` da vitrine já é o valor de tabela (o card o usa para riscar), então não há
     * segunda consulta de preço aqui — `precoDe()` sem `userId` devolveria o mesmo número.
     *
     * @param  array<string, mixed>  $fonte
     * @param  array<string, string>  $apiPorChave
     * @return array<string, mixed>
     */
    private function linha(array $fonte, array $apiPorChave): array
    {
        $chave = (string) $fonte['chave'];
        $nome = (string) $fonte['nome'];

        return [
            'chave' => $chave,
            'nome' => $nome,
            'descricao' => $this->frase($fonte['descricao'] ?? null),
            'orgao_nome' => $fonte['orgao_nome'] ?: null,
            'orgao_logo' => $this->logoDataUri($fonte['orgao_logo'] ?? null),
            // Sem brasão a linha desenha a sigla curada — a mesma de `<x-marca-fonte>` na tela,
            // para a fonte não ter duas identidades visuais entre o site e o papel.
            'monograma' => SiglaFonte::de($chave, $nome),
            'esfera_label' => $this->esferaLabel($chave),
            'preco' => (float) $fonte['preco_cheio'],
            // Repasse de emolumento (ONR): o valor é o PISO do cartório mais barato conhecido, e
            // anunciá-lo como preço fechado faria o cliente ver R$ 12,84 no papel e R$ 73 no Rio.
            'a_partir_de' => (bool) $fonte['preco_a_partir_de'],
            // `indisponivel` (origem fora do ar, volta sozinha) e `manutencao` (depende de
            // trabalho nosso) têm donos opostos, mas para quem lê o catálogo são a mesma notícia:
            // ainda não dá para comprar. O rótulo vem da vitrine, não de um segundo vocabulário.
            'estado' => (string) $fonte['estado'],
            'estado_label' => (string) $fonte['estado_label'],
            'tipos_pessoa' => array_values((array) $fonte['tipos_pessoa']),
            // Slug da chamada `/v1/consultas/{slug}`, só quando a API está aberta a cliente. A chave
            // interna NÃO é o identificador da API (`registradores_matricula` ≠
            // `visualizacao-matricula`), e imprimi-la como tal prometia API para o catálogo inteiro.
            'api_slug' => $apiPorChave[$chave] ?? null,
        ];
    }

    /**
     * A descrição do catálogo é escrita para o card, onde sobra largura. No papel ela divide a
     * linha com o preço, então a peça corta na primeira frase — o resto é argumento de venda que
     * o comercial faz melhor falando.
     */
    private function frase(?string $descricao): ?string
    {
        $descricao = trim((string) $descricao);
        if ($descricao === '') {
            return null;
        }

        // Corta no primeiro ponto final seguido de espaço; abreviação colada ("S.A.") não casa.
        if (preg_match('/^(.{20,}?[.!?])\s/u', $descricao, $m) === 1) {
            return $m[1];
        }

        return $descricao;
    }

    /** Rótulo da esfera, com balde explícito para a chave que o mapa ainda não cobre. */
    private function esferaLabel(string $chave): string
    {
        $esfera = EsferaFonte::de($chave);

        return $esfera !== null
            ? (EsferaFonte::LABELS[$esfera] ?? $esfera)
            : 'Outras bases';
    }

    /**
     * A escada de preço em três degraus — o que o comprador pergunta logo depois de "o que tem?".
     *
     * Os dois primeiros degraus são os dois MENORES preços distintos do catálogo, lidos do próprio
     * dado, e o terceiro junta tudo acima deles. Não são faixas escritas à mão: a escada por fonte
     * hoje é R$ 1,00 e R$ 2,00, mas quem garante isso é a tabela, não este arquivo.
     *
     * Fonte de repasse entra sempre no último degrau, qualquer que seja o piso dela — o emolumento
     * do cartório varia por UF e anunciá-lo como degrau fechado seria promessa que o Rio desmente.
     *
     * @param  list<array<string, mixed>>  $todas
     * @return list<array{label: string, total: int, nota: string|null}>
     */
    private function faixas(array $todas): array
    {
        $fixas = array_filter($todas, fn (array $f) => ! $f['a_partir_de']);

        $distintos = array_values(array_unique(array_map(
            fn (array $f) => (float) $f['preco'],
            $fixas,
        )));
        sort($distintos);

        $degraus = array_slice($distintos, 0, 2);
        $teto = $degraus === [] ? 0.0 : end($degraus);

        $out = [];
        foreach ($degraus as $preco) {
            $total = count(array_filter($fixas, fn (array $f) => (float) $f['preco'] === $preco));
            $out[] = ['label' => $this->reais($preco), 'total' => $total, 'nota' => null];
        }

        $acima = count($todas) - array_sum(array_column($out, 'total'));
        if ($acima > 0) {
            $out[] = [
                'label' => 'acima de '.$this->reais($teto),
                'total' => $acima,
                'nota' => 'certidão com fé pública e repasse de emolumento de cartório',
            ];
        }

        return $out;
    }

    private function reais(float $valor): string
    {
        return 'R$ '.number_format($valor, 2, ',', '.');
    }

    /**
     * A oferta que fecha a peça, lida de `config/trial.php`.
     *
     * Escrita no desenho, ela viraria promessa vencida no dia em que o trial mudar — e é promessa
     * impressa, que circula por e-mail muito depois de a peça ser gerada. Mesmo princípio da
     * manchete: número que o sistema sustenta, não número que alguém digitou.
     *
     * 🔴 Desde 2026-09-30 o trial NÃO concede saldo (`TrialOferta::maximo()` é zero): são dias do
     * plano Comercial (R$ 899, desde 2026-10-13), liberados por aprovação manual. Por isso a oferta
     * não tem campo de saldo — o que não existe no array o desenho não tem como prometer. O nome
     * vem de `TrialOferta::plano()`, a mesma fonte do resto do site.
     *
     * @return array{dias: int, plano: string, aprovacao_manual: bool}
     */
    private function oferta(): array
    {
        return [
            'dias' => (int) config('trial.validade_dias', 7),
            'plano' => \App\Support\TrialOferta::plano(),
            'aprovacao_manual' => (bool) config('trial.aprovacao_manual', true),
        ];
    }

    /**
     * Distribuição por esfera, que na capa vira barra proporcional.
     *
     * Ordem decrescente porque a barra maior tem de abrir o bloco: é a leitura de uma só olhada
     * que o gráfico existe para dar.
     *
     * @param  list<array<string, mixed>>  $todas
     * @return list<array{label: string, total: int, pct: float}>
     */
    private function esferas(array $todas): array
    {
        $contagem = [];
        foreach ($todas as $fonte) {
            $label = $fonte['esfera_label'];
            $contagem[$label] = ($contagem[$label] ?? 0) + 1;
        }

        arsort($contagem);
        $maior = max($contagem ?: [1]);

        $out = [];
        foreach ($contagem as $label => $total) {
            $out[] = [
                'label' => $label,
                'total' => $total,
                // Percentual da MAIOR barra, não do total: é largura de desenho, não estatística.
                'pct' => round($total / $maior * 100, 1),
            ];
        }

        return $out;
    }

    /**
     * O número que abre a peça: quantas fontes praticam o preço mais comum do catálogo.
     *
     * A manchete é derivada, nunca escrita à mão, porque o argumento comercial ("quase tudo custa
     * R$ 1,00") vale enquanto o catálogo o sustentar. No dia em que o preço modal mudar, a capa
     * muda junto em vez de mentir.
     *
     * Fonte de repasse fica fora da conta: o emolumento do cartório não é preço nosso, e incluí-lo
     * poluiria a moda com valores que variam por UF.
     *
     * @param  list<array<string, mixed>>  $todas
     * @return array{preco: float, total: int, pct: int}
     */
    private function manchete(array $todas): array
    {
        $contagem = [];
        foreach ($todas as $fonte) {
            if ($fonte['a_partir_de']) {
                continue;
            }
            $chave = number_format($fonte['preco'], 2, '.', '');
            $contagem[$chave] = ($contagem[$chave] ?? 0) + 1;
        }

        if ($contagem === []) {
            return ['preco' => 0.0, 'total' => 0, 'pct' => 0];
        }

        arsort($contagem);
        $preco = (string) array_key_first($contagem);
        $total = $contagem[$preco];

        return [
            'preco' => (float) $preco,
            'total' => $total,
            'pct' => (int) round($total / max(count($todas), 1) * 100),
        ];
    }

    /**
     * Brasão do órgão como data URI.
     *
     * O HTML da peça é impresso pelo Chrome a partir de `file://` e publicado como página avulsa:
     * nos dois casos não há servidor para resolver `/images/orgaos/...`. Embutir é o que faz o
     * arquivo viajar inteiro — 43 arquivos, ~1,2 MB, memoizados porque 121 fontes os compartilham.
     */
    private function logoDataUri(?string $caminho): ?string
    {
        $caminho = trim((string) $caminho);
        if ($caminho === '') {
            return null;
        }

        if (! array_key_exists($caminho, $this->logosMemo)) {
            $this->logosMemo[$caminho] = $this->lerLogo($caminho);
        }

        return $this->logosMemo[$caminho];
    }

    private function lerLogo(string $caminho): ?string
    {
        $absoluto = public_path(ltrim($caminho, '/'));

        // `realpath` + prefixo: o caminho vem de config, mas um `../` ali leria arquivo de fora
        // de `public/` e o embutiria num PDF que circula por e-mail.
        $real = realpath($absoluto);
        if ($real === false || ! str_starts_with($real, realpath(public_path()).DIRECTORY_SEPARATOR)) {
            return null;
        }

        $bytes = @file_get_contents($real);
        if ($bytes === false || $bytes === '') {
            return null;
        }

        $tipo = match (strtolower(pathinfo($real, PATHINFO_EXTENSION))) {
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => null,
        };

        return $tipo === null ? null : 'data:'.$tipo.';base64,'.base64_encode($bytes);
    }
}
