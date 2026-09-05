<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/**
 * CENPROT-SP — protestos nos cartórios de São Paulo (`protestosp.com.br`).
 *
 * Irmã da `protestos` (IEPTB nacional), que está **pausada na origem**. São origens distintas: esta
 * cobre só SP, mas está de pé (90,8% de sucesso no snapshot do painel de 2026-07-29). Não substituir
 * uma pela outra — o IEPTB volta e cobre o país.
 *
 * Contrato do painel InfoSimples, colado em 2026-07-30 — nenhuma chamada externa:
 * - params: `cnpj` **ou** `cpf`;
 * - `200` em `data[0]`: `cartorios` (**MAPA por UF**, cada UF com a lista de cartórios, e cada
 *   cartório com a lista `protestos`), `quantidade_titulos`, `protocolo_consulta`,
 *   `documento_pesquisado`, `retornou_todos_os_protestos_do_site`;
 * - `611` e `612` são **billable**. Preço do exemplo: R$ 0,24.
 *
 * ⚠️ **`cartorios` não é lista, é mapa por UF.** `FonteListaInfoSimples` contaria uma entrada por UF
 * — "1 registro" para quem tem 12 protestos em 3 cartórios paulistas. Por isso o achatamento próprio
 * abaixo: uma linha por CARTÓRIO, e o veredito vem de `quantidade_titulos` (contagem da origem).
 *
 * ⚠️ **`retornou_todos_os_protestos_do_site: false` significa relação INCOMPLETA.** Dizer "constam 2
 * títulos" quando o site tinha mais é subcontar dívida — o mesmo erro de afirmar "25 processos" para
 * quem tem mil (ver `RelacaoProcessualCompleta`). Quando a origem nega completude, a mensagem diz
 * "pelo menos N" e o card recebe `relacao_completa = false`.
 */
class CenprotSpProtestosFonte extends FonteListaInfoSimples
{
    /** Teto de títulos resumidos por cartório — o teto de cartórios é o `maxRegistros()` da base. */
    private const MAX_TITULOS_POR_CARTORIO = 20;

    public function chave(): string
    {
        return 'cenprot_sp_protestos';
    }

    public function slug(): string
    {
        return 'cenprot-sp/protestos';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cenprot_sp_protestos', 1.00);
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    /**
     * PF e PJ nativos: a origem publica os dois params, e protesto de pessoa física é o caso de uso
     * central (inquilino, comprador, sócio). Ambos os ramos nascem juntos e gated — o smoke deve
     * cobrir os dois antes da liberação.
     */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    protected function chavesLista(): array
    {
        return ['cartorios'];
    }

    /**
     * `quantidade_titulos` é a contagem da própria origem: presente, ela É a resposta — inclusive
     * `0`. Sem declará-la como sinal, um `200` que traga só a contagem cairia no INDETERMINADO da
     * base (relação ausente ≠ relação vazia).
     */
    protected function chavesSinalRelacao(): array
    {
        return ['total', 'quantidade_titulos'];
    }

    protected function mapearSucesso(array $data): array
    {
        // Guard da base chamado à mão: o `mapearSucesso` do pai não serve aqui (contaria UFs).
        if (($ausente = $this->relacaoAusente($data, $this->chavesLista(), $this->chavesSinalRelacao())) !== null) {
            return $ausente;
        }

        $cartorios = $this->cartorios($data);
        $titulos = $this->totalTitulos($data, $cartorios);
        $completa = array_key_exists('retornou_todos_os_protestos_do_site', $data)
            ? (bool) $data['retornou_todos_os_protestos_do_site']
            : null;

        return array_filter([
            'status' => $titulos === 0 ? 'Negativa' : 'Positiva',
            'nada_consta' => $titulos === 0,
            'total_registros' => $titulos,
            'total_titulos' => $titulos,
            'total_cartorios' => $cartorios === [] ? null : count($cartorios),
            'valor_total' => $this->valorTotal($cartorios),
            'registros' => $cartorios,
            // `false` aqui é informação relevante, então não pode ser filtrado como vazio — daí o
            // array_filter tratar só null.
            'relacao_completa' => $completa,
            'protocolo_consulta' => $data['protocolo_consulta'] ?? null,
            'mensagem' => $this->mensagemVeredito($titulos, $completa),
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Achata o mapa `cartorios[UF][]` numa lista de cartórios, cada um com a UF de onde veio e os
     * títulos resumidos. A UF fica no registro porque, achatado, é a única forma de saber de onde a
     * linha veio — e o endpoint é de SP mas o mapa é chaveado por UF, então não presumimos "SP".
     *
     * @return list<array<string,mixed>>
     */
    private function cartorios(array $data): array
    {
        $mapa = is_array($data['cartorios'] ?? null) ? $data['cartorios'] : [];

        $linhas = [];
        foreach ($mapa as $uf => $lista) {
            foreach ((array) $lista as $cartorio) {
                if (! is_array($cartorio)) {
                    continue;
                }

                $linha = array_filter([
                    'uf' => is_string($uf) ? strtoupper($uf) : null,
                    'codigo' => $cartorio['codigo'] ?? null,
                    'nome' => $cartorio['nome'] ?? null,
                    'comarca' => $cartorio['comarca'] ?? null,
                    'cidade' => $cartorio['cidade'] ?? ($cartorio['municipio'] ?? null),
                    'bairro' => $cartorio['bairro'] ?? null,
                    'endereco' => $cartorio['endereco'] ?? null,
                    'telefone' => $cartorio['telefone'] ?? null,
                    'quantidade' => is_numeric($cartorio['quantidade'] ?? null)
                        ? (int) $cartorio['quantidade']
                        : null,
                    // Só o float: `valor_string` chega como "R$ 15.057,99" e, no caso da quitação,
                    // como "-------". Valor formatado da origem nunca vaza pro front.
                    'valor' => $this->numero($cartorio['valor'] ?? null),
                    'titulos' => $this->titulos($cartorio),
                ], fn ($v) => $v !== null && $v !== '' && $v !== []);

                if ($linha !== []) {
                    $linhas[] = $linha;
                }
            }
        }

        return array_slice($linhas, 0, $this->maxRegistros());
    }

    /**
     * Títulos de um cartório. Guarda os valores que descrevem a dívida — inclusive
     * `valor_cancelamento`/`valor_quitacao`, que são o custo de limpar o protesto e é o que o
     * advogado usa para negociar.
     *
     * @return list<array<string,mixed>>
     */
    private function titulos(array $cartorio): array
    {
        $brutos = is_array($cartorio['protestos'] ?? null) ? $cartorio['protestos'] : [];

        $titulos = [];
        foreach (array_slice($brutos, 0, self::MAX_TITULOS_POR_CARTORIO) as $bruto) {
            if (! is_array($bruto)) {
                continue;
            }

            $titulo = array_filter([
                'valor' => $this->numero($bruto['valor'] ?? null),
                'valor_cancelamento' => $this->numero($bruto['valor_cancelamento'] ?? null),
                'valor_quitacao' => $this->numero($bruto['valor_quitacao'] ?? null),
                'observacoes' => $bruto['observacoes'] ?? null,
            ], fn ($v) => $v !== null && $v !== '');

            if ($titulo !== []) {
                $titulos[] = $titulo;
            }
        }

        return $titulos;
    }

    /**
     * Total de títulos. A contagem da ORIGEM vence a nossa: ela conhece o acervo inteiro, e a nossa
     * soma vê apenas os cartórios que couberam no teto.
     *
     * @param  list<array<string,mixed>>  $cartorios
     */
    private function totalTitulos(array $data, array $cartorios): int
    {
        if (is_numeric($data['quantidade_titulos'] ?? null)) {
            return (int) $data['quantidade_titulos'];
        }

        $soma = 0;
        foreach ($cartorios as $cartorio) {
            $soma += (int) ($cartorio['quantidade'] ?? count((array) ($cartorio['titulos'] ?? [])));
        }

        return $soma;
    }

    /** @param  list<array<string,mixed>>  $cartorios */
    private function valorTotal(array $cartorios): ?float
    {
        $soma = 0.0;
        $achou = false;
        foreach ($cartorios as $cartorio) {
            if (isset($cartorio['valor'])) {
                $soma += (float) $cartorio['valor'];
                $achou = true;
            }
        }

        return $achou ? round($soma, 2) : null;
    }

    private function numero(mixed $valor): ?float
    {
        return is_numeric($valor) ? (float) $valor : null;
    }

    /**
     * Não confundir com `FonteInfoSimplesBase::mensagem()`, que extrai a mensagem do RAW: esta monta
     * a frase do veredito.
     */
    private function mensagemVeredito(int $titulos, ?bool $completa): string
    {
        if ($titulos === 0) {
            return 'Nada consta nos cartórios de protesto de São Paulo.';
        }

        // Relação incompleta: afirmar o número exato subcontaria a dívida.
        return $completa === false
            ? "Constam pelo menos {$titulos} título(s) protestado(s) — a origem não devolveu a "
                .'relação completa.'
            : "Constam {$titulos} título(s) protestado(s) em cartório de São Paulo.";
    }
}
