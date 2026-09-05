<?php

namespace App\Services\Consultas\Fontes;

/**
 * Base para fontes de LISTA de apontamentos (protestos, falências, improbidade, CEIS/CNEP...):
 * a resposta não é uma certidão, mas uma relação de registros. Normaliza para o MESMO shape
 * textual das certidões — status 'Negativa' (nada consta) / 'Positiva' (constam N registros) —
 * para reusar CertidaoBadge/presenter sem UI nova. Guarda o total e um resumo enxuto dos
 * registros (nunca o raw inteiro).
 */
abstract class FonteListaInfoSimples extends FonteCertidaoInfoSimples
{
    /** Chaves candidatas do array de registros dentro do data[0] (varia por endpoint). */
    abstract protected function chavesLista(): array;

    /** Sentinela de campo ausente: distingue "a origem não trouxe" de "trouxe null/vazio". */
    private const CAMPO_AUSENTE = "\0campo-ausente";

    /**
     * A relação de registros é o PRÓPRIO `data[]` da resposta — um item por registro —, e não uma
     * chave dentro do `data[0]`.
     *
     * 🔴 Medido no smoke pago de 2026-09-02 (`portal-transparencia/ceis`, CNPJ 26.427.482/0001-54,
     * 15 sanções vigentes): `data[0]` É a primeira sanção, com `sancao{}` e `orgao_sancionador{}`
     * dentro dela. Como `chavesLista()` procurava `sancoes`/`registros`/`ocorrencias` — que não
     * existem nesse shape —, `relacaoAusente()` disparava e o card saía INDETERMINADO sobre uma
     * origem que tinha respondido 15 impedimentos de licitar. Falhou SEGURO (nunca absolveu
     * sancionado), mas o cliente pagou R$ 1,00 e não viu a sanção. O defeito passou 17 consultas
     * despercebido porque todas deram `612`: o ramo de sucesso nunca tinha rodado em produção.
     */
    protected function relacaoNoTopo(): bool
    {
        return false;
    }

    /**
     * Teto de registros que a ORIGEM devolve por chamada quando ela trunca SEM paginar.
     * `null` = a origem entrega a relação inteira.
     *
     * Não confundir com `maxRegistros()`: aquele é o nosso teto de PERSISTÊNCIA (o que cabe no
     * jsonb do resultado); este é o da origem, e é o que decide se `total_registros` pode ser
     * afirmado como total ou só como piso.
     */
    protected function tetoRegistrosOrigem(): ?int
    {
        return null;
    }

    /**
     * 🔴 Relação de apontamentos NÃO é documento vigente, e por isso não entra em `certidoes`.
     *
     * A herança de `FonteCertidaoInfoSimples` aqui é reuso do shape textual (Negativa/Positiva
     * para o badge e o presenter), não parentesco de domínio — protesto, sanção e pesquisa
     * processual não têm prazo de validade e ninguém os "renova". Sem este override as 33 fontes
     * de lista caíam no registro canônico: em produção `tjsp_primeiro_grau` (pesquisa processual,
     * status "Positiva") estava lá, e só não gerou alerta de vencimento porque `valida_ate` ficou
     * nulo. Ver [[project-pesquisa-processual-nao-e-certidao]].
     */
    public function documentoComVigencia(): bool
    {
        return false;
    }

    /** Campos de cada registro a preservar no resumo (subset enxuto). */
    protected function camposResumo(): array
    {
        return [];
    }

    /** Teto de registros resumidos persistidos por fonte. */
    protected function maxRegistros(): int
    {
        return 20;
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        // 612 ("não retornou dados na origem") em fonte de LISTA = nenhum registro encontrado =
        // nada consta = Negativa/regular. Difere da certidão, onde 612 é neutro (documento não
        // localizado): aqui a ausência É a resposta. Visto no smoke: CEIS/CNEP devolvem 612
        // para CNPJ sem sanção.
        if ($status === 'nao_encontrado') {
            return $this->blocoFiltrado([
                'status' => 'Negativa',
                'nada_consta' => true,
                'total_registros' => 0,
                'registros' => [],
                'mensagem' => 'Nada consta para este documento.',
                // O 612 é pago igual: se a origem renderizou a página do "nenhum registro", esse
                // print é a evidência do nada consta. Sem ele, o usuário paga e fica sem doc.
                'comprovante' => $this->comprovanteDe($raw),
            ]);
        }

        // Relação no topo: o `data[]` inteiro é a lista, então o `data[0]` que o pai entrega a
        // `mapearSucesso()` seria só o PRIMEIRO registro — e a fonte concluiria sobre um item
        // achando que olhou a relação.
        if ($status === 'sucesso' && $this->relacaoNoTopo()) {
            $dados = $this->mapearRelacaoTopo($raw);
            $dados['comprovante'] ??= $this->comprovanteDe($raw);

            return $this->bloco($dados);
        }

        return parent::normalizar($raw, $status);
    }

    /**
     * Bloco a partir da relação que vem no `data[]` do topo (ver `relacaoNoTopo()`).
     *
     * @param  array<string,mixed>  $raw  resposta CRUA do provedor, não o `data[0]`
     * @return array<string,mixed>
     */
    protected function mapearRelacaoTopo(array $raw): array
    {
        // Mesma guarda do `relacaoAusente()`, aplicada ao topo: `200` sem `data` array é origem
        // que respondeu SEM a relação, e isso nunca pode virar "nada consta".
        if (! is_array($raw['data'] ?? null)) {
            return [
                'status' => 'INDETERMINADO',
                'mensagem' => 'A origem respondeu sem a relação de registros: não é possível afirmar '
                    .'que nada consta. Refaça a consulta mais tarde.',
            ];
        }

        $registros = array_values($raw['data']);
        $total = is_numeric($raw['data_count'] ?? null) ? (int) $raw['data_count'] : count($registros);

        $teto = $this->tetoRegistrosOrigem();
        $truncada = $teto !== null && $total >= $teto;

        return [
            'status' => $total === 0 ? 'Negativa' : 'Positiva',
            'nada_consta' => $total === 0,
            'total_registros' => $total,
            // Lido pelo card como "Relação completa da origem": quando a origem trunca, dizer o
            // total sem esta ressalva venderia 15 sanções como se fossem todas.
            'relacao_completa' => ! $truncada,
            'registros' => array_map(
                fn ($registro) => $this->resumirRegistro($registro),
                array_slice($registros, 0, $this->maxRegistros()),
            ),
            'mensagem' => $this->mensagemRelacao($total, $truncada),
        ];
    }

    /**
     * Frase que NÃO afirma um total que não temos quando a origem truncou — mesma regra do
     * `EsajProcessosFonteBase::mensagem()`.
     */
    protected function mensagemRelacao(int $total, bool $truncada): string
    {
        if ($total === 0) {
            return 'Nada consta para este documento.';
        }

        $substantivo = $total === 1 ? 'registro' : 'registros';

        return $truncada
            ? "Constam pelo menos {$total} {$substantivo} para este documento; a origem não devolve "
                .'o restante nesta consulta.'
            : "Constam {$total} {$substantivo} para este documento.";
    }

    /**
     * UM registro reduzido a `camposResumo()`.
     *
     * Aceita as duas formas na mesma assinatura: lista simples (`['tipo_sancao', 'uf']`), que é o
     * que as fontes de relação plana usam, e mapa `alias => caminho` com ponto
     * (`['tipo' => 'sancao.tipo']`), necessário no Portal da Transparência, que aninha a sanção em
     * `sancao{}` e `orgao_sancionador{}`. O alias é o que vai para o jsonb — e ele precisa ter
     * rótulo em `ResultadoDetalhePresenter::blocoConsultaPublica()`, senão o campo pago some da tela.
     *
     * @return array<string,mixed>
     */
    protected function resumirRegistro(mixed $registro): array
    {
        if (! is_array($registro)) {
            return ['descricao' => (string) $registro];
        }

        $campos = $this->camposResumo();
        if ($campos === []) {
            return $registro;
        }

        $resumo = [];
        foreach ($campos as $alias => $caminho) {
            $alias = is_int($alias) ? $caminho : $alias;
            $valor = data_get($registro, $caminho, self::CAMPO_AUSENTE);
            // Campo ausente SOME da linha, como fazia o `array_intersect_key` — gravar null viraria
            // coluna vazia no card.
            if ($valor === self::CAMPO_AUSENTE) {
                continue;
            }

            $resumo[$alias] = $valor;
        }

        return $resumo;
    }

    /**
     * Guarda contra o FALSO "nada consta": a origem devolveu `200` sem a relação de registros.
     *
     * Lista **presente e vazia** é resposta ("nada consta" = Negativa). Lista **ausente** é
     * ausência de resposta — e tratar as duas como iguais certifica como limpo quem tem
     * apontamento. É o bug do `certidao_tcu` (2026-07-29) espelhado: lá a base contava base
     * verificada como ocorrência e acusava todo mundo; aqui a chave errada zera a contagem e
     * absolve todo mundo. Numa fonte paga, o segundo é pior — o cliente leva certidão verde.
     *
     * Vale a assimetria de `Concerns\BasesConsultadas`: só o reconhecidamente limpo conta como
     * limpo, e o desconhecido **não conclui**. Nunca "acusa quem está limpo", nunca "certifica
     * sancionado como limpo".
     *
     * `$chavesSinal` são campos cuja simples PRESENÇA (não-null) prova que a origem respondeu o
     * bloco — contadores, totais, flags. Presença, não valor: `total_divida: "0,00"` e
     * `possui_inqueritos: false` são respostas legítimas de alvo limpo, e `is_numeric` reprovaria
     * a primeira por ser string pt-BR.
     *
     * @param  array<int,string>|string  $chavesRelacao  chave(s) candidatas do array de registros
     * @param  array<int,string>|string  $chavesSinal  campos que provam que a origem respondeu
     * @return array<string,mixed>|null bloco INDETERMINADO, ou null quando pode seguir
     */
    protected function relacaoAusente(array $data, array|string $chavesRelacao, array|string $chavesSinal = ['total']): ?array
    {
        foreach ((array) $chavesRelacao as $chave) {
            if (is_array($data[$chave] ?? null)) {
                return null;
            }
        }

        foreach ((array) $chavesSinal as $chave) {
            if (($data[$chave] ?? null) !== null) {
                return null;
            }
        }

        return [
            'status' => 'INDETERMINADO',
            'mensagem' => 'A origem respondeu sem a relação de registros: não é possível afirmar '
                .'que nada consta. Refaça a consulta mais tarde.',
        ];
    }

    /**
     * Texto da origem em forma comparável: sem acento, minúsculo, aparado. Mesma normalização de
     * `Concerns\BasesConsultadas::estadoDaBase()` — usar para reconhecer frase da origem
     * ("nada consta"), nunca para inferir ausência de apontamento.
     */
    protected function textoCanonico(string $texto): string
    {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', $texto);

        return mb_strtolower(trim($ascii !== false ? $ascii : $texto));
    }

    /**
     * Campos cuja presença no `data[0]` prova que a origem respondeu a relação, mesmo sem o array.
     * Fonte que traz contagem própria acrescenta a chave dela aqui (ver `ProtestosFonte`).
     *
     * @return array<int,string>
     */
    protected function chavesSinalRelacao(): array
    {
        return ['total'];
    }

    /**
     * Chaves onde a origem informa o TOTAL do acervo (não o tamanho da página).
     *
     * @return array<int,string>
     */
    protected function chavesTotal(): array
    {
        return ['total'];
    }

    protected function mapearSucesso(array $data): array
    {
        $ausente = $this->relacaoAusente($data, $this->chavesLista(), $this->chavesSinalRelacao());
        if ($ausente !== null) {
            return $ausente;
        }

        // `chavesLista()` são nomes ALTERNATIVOS da mesma relação (a origem usa um ou outro), então
        // a busca para na primeira que servir. ⚠️ A primeira **não-vazia** vence, não a primeira
        // presente: quando a origem devolve TODAS as chaves e enche só uma, parar na primeira
        // presente entregava a vazia e a fonte absolvia quem tem apontamento.
        //
        // Foi o que o smoke pago de 2026-07-30 pegou no TCE-SP: `tipo_certidao=2` devolve
        // `impedimentos_licitacao_contrato_chamamento_celebracao: []` **e**
        // `impedimentos_repasse: [1 registro]`, e o impedimento vigente de licitar sumia. Mesma
        // família do falso "nada consta" de `relacaoAusente()`.
        //
        // O fallback preserva o comportamento antigo quando todas vêm vazias (relação respondida e
        // realmente sem itens ≠ relação ausente, que `relacaoAusente()` já barrou acima).
        $registros = [];
        $primeiraPresente = null;
        foreach ($this->chavesLista() as $chave) {
            if (! is_array($data[$chave] ?? null)) {
                continue;
            }

            $primeiraPresente ??= $data[$chave];

            if ($data[$chave] !== []) {
                $registros = $data[$chave];
                break;
            }
        }

        $registros = $registros !== [] ? $registros : ($primeiraPresente ?? []);

        // Contagem da PRÓPRIA origem vence a nossa: ela conta o acervo inteiro, e `registros` pode
        // vir truncado. `chavesTotal()` existe porque nem toda origem chama isso de `total` — o
        // CNJ chama de `registros` (contador) ao lado de `registros_lista` (a relação).
        $total = null;
        foreach ($this->chavesTotal() as $chaveTotal) {
            if (is_numeric($data[$chaveTotal] ?? null)) {
                $total = (int) $data[$chaveTotal];
                break;
            }
        }
        $total ??= count($registros);

        $resumo = array_map(
            fn ($registro) => $this->resumirRegistro($registro),
            array_slice($registros, 0, $this->maxRegistros()),
        );

        return [
            // 'Negativa'/'Positiva': mesmo vocabulário das certidões → CertidaoBadge classifica
            // sem código novo. Nada consta = Negativa (regular).
            'status' => $total === 0 ? 'Negativa' : 'Positiva',
            'nada_consta' => $total === 0,
            'total_registros' => $total,
            'registros' => $resumo,
            'mensagem' => $total === 0
                ? 'Nada consta para este documento.'
                : "Constam {$total} ".($total === 1 ? 'registro' : 'registros').' para este documento.',
        ];
    }
}
