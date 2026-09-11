<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteDirectDataBase;

/**
 * Protestos em cartório, base NACIONAL do IEPTB — Direct Data `GET /api/ProtestosOnline`.
 *
 * Contrato: docs/provedores/directdata/README.md §6. Custo de tabela: R$ 3,50.
 *
 * 🔴 **Trocou de provedor em 2026-08-27, mantendo a chave `protestos`.** Antes era a
 * `ieptb/protestos` da InfoSimples (`FonteListaInfoSimples`), que estava PARADA por três motivos
 * somados, e nenhum deles se resolvia do nosso lado:
 *
 * 1. exigia **login GOV.BR do solicitante** (`login_cpf`/`login_senha`) em cada chamada — sem a
 *    credencial a resposta é `608`, que é BILLABLE;
 * 2. tinha **limite diário por login** e custo real de R$ 0,32 (R$ 0,24 + R$ 0,08 de adicional);
 * 3. estava em `CONSULTAS_FONTES_PAUSADAS` desde 2026-07-22 (pausada na origem InfoSimples).
 *
 * A Direct Data lê a MESMA origem (IEPTB) sem login nenhum. A troca é de fornecedor, não de
 * produto: rótulo, esfera (`cartorio`), sigla (`PROT`) e posição no catálogo continuam os mesmos.
 * A implementação InfoSimples fica no histórico do git — não há segunda fonte com esta chave.
 *
 * ⚠️ **Fonte de DESCOBERTA, não de prova.** `ProtestosOnline` é marcada `🌐 Fornecedor Externo` no
 * catálogo e **não aceita `GERARCOMPROVANTE`** — não sai documento anexável em petição. A certidão
 * de protesto continua sendo pedida no cartório indicado pela relação.
 *
 * 📌 **Medido em smoke pago (2026-08-27, 2 chamadas):** o contrato bate campo a campo com o OpenAPI.
 * Nada consta volta **`200` com `constamProtestos: false`, nunca `404`** — o ramo `404` do provider
 * existe para outras APIs, não para esta. `metaDados.urlComprovante` vem `null` (confirmado: sem
 * comprovante). A origem **não devolve o NOME do cartório**, só `cidade` + código IBGE: "onde
 * protestar" é o município, e é isso que a linha diz.
 *
 * ⚠️ **SP tem irmã dedicada.** `cenprot_sp_protestos` (InfoSimples) devolve o DETALHE por cartório
 * paulista — endereço, telefone, comarca — que esta não traz. As duas coexistem de propósito: esta
 * cobre o país, aquela aprofunda São Paulo.
 */
class ProtestosFonte extends FonteDirectDataBase implements FonteSemComprovanteDaOrigem
{
    /**
     * Colunas do comprovante NOSSO. A origem não emite documento nenhum (`urlComprovante: null`,
     * medido), então sem isto o cliente paga, vê 4 protestos na tela e não tem o que anexar ao
     * parecer — enquanto o "nada consta" sairia com PDF pela evidência sintética. Era o sinal
     * invertido do lote 372: quanto mais a consulta entrega, menos papel sobra.
     *
     * Sem `codigo_ibge`: ele existe para casar município sem depender de grafia, não para ser lido.
     */
    public function colunasComprovante(): array
    {
        return [
            'uf' => 'UF',
            'cidade' => 'Município do cartório',
            'data_protesto' => 'Data do protesto',
            'valor_protestado' => 'Valor protestado',
            'quantidade' => 'Títulos',
            'valor' => 'Valor no cartório',
        ];
    }

    /**
     * Teto de títulos aplanados. Devedor contumaz devolve relação de centenas de títulos, e o
     * bloco vai inteiro para o `resultado_dados` jsonb — sem teto, um alvo vira megabytes de
     * linha. O total real fica preservado em `total_titulos`, que vem da própria origem.
     */
    private const MAX_TITULOS = 200;

    public function chave(): string
    {
        return 'protestos';
    }

    public const MOTIVO_TRIAL = 'Cenprot Nacional indisponível no seu período de avaliação ou acordo.';

    public static function bloqueadaNoTrial(?int $userId): bool
    {
        $acordo = \App\Support\Consultas\AcordoComercial::para($userId);
        if ($acordo !== null && array_key_exists('cenprot_liberado', $acordo)) {
            return ! $acordo['cenprot_liberado'];
        }

        return $userId !== null
            && (\App\Models\User::find($userId)?->accountOwner()->hasActiveTrial() ?? false);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return ! self::bloqueadaNoTrial(isset($alvo['user_id']) ? (int) $alvo['user_id'] : null);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return self::MOTIVO_TRIAL;
    }

    public function slug(): string
    {
        return 'ProtestosOnline';
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.protestos', 3.50);
    }

    protected function mapearSucesso(array $retorno): array
    {
        $ufs = is_array($retorno['protestos'] ?? null) ? $retorno['protestos'] : null;
        [$titulos, $porUf] = $this->achatar($ufs ?? []);

        $consta = $this->consta($retorno, $ufs, $titulos);

        // 🔴 Relação AUSENTE no `200` não é relação vazia ([[project-falso-nada-consta-lista]]).
        // Sem nenhum dos três sinais (`constamProtestos`, `numeroTotalProtestos`, `protestos`) a
        // origem não disse que o alvo está limpo — disse que não respondeu. Acusar "Negativa" aqui
        // seria vender nada consta sobre silêncio.
        if ($consta === null) {
            return [
                'status' => 'INDETERMINADO',
                'mensagem' => $this->texto($retorno['observacoes'] ?? null)
                    ?? 'A origem respondeu sem informar a relação de protestos.',
            ];
        }

        $total = is_numeric($retorno['numeroTotalProtestos'] ?? null)
            ? (int) $retorno['numeroTotalProtestos']
            : count($titulos);

        return [
            'status' => $consta ? 'Positiva' : 'Negativa',
            'nada_consta' => ! $consta,
            'total_registros' => $total,
            'total_titulos' => $total,
            'valor_total' => $this->texto($retorno['valorTotalProtestos'] ?? null),
            'documento_consultado' => $this->texto($retorno['documentoConsultado'] ?? null),
            'observacoes' => $this->texto($retorno['observacoes'] ?? null),

            // Uma linha por TÍTULO: é o que o advogado usa para medir passivo e datar a inadimplência.
            'registros' => $titulos,
            // Onde protestar a penhora / onde pedir a certidão. Some do card genérico, fica no jsonb.
            'resumo_por_uf' => $porUf,

            'mensagem' => $consta
                ? "Constam {$total} título(s) protestado(s) para este documento."
                : 'Nada consta para este documento.',
        ];
    }

    /**
     * Veredito por precedência de sinal: o booleano explícito da origem vence a contagem, e a
     * contagem vence o tamanho da relação. `null` = a origem não disse nada (ver `mapearSucesso`).
     */
    private function consta(array $retorno, ?array $ufs, array $titulos): ?bool
    {
        if (array_key_exists('constamProtestos', $retorno) && $retorno['constamProtestos'] !== null) {
            // 🔴 `filter_var`, não `(bool)`: o envelope da Direct Data é frouxamente tipado (os
            // campos numéricos vizinhos chegam como string, por isso o `is_numeric` abaixo), e
            // `(bool) "false" === true` — um alvo LIMPO sairia `Positiva`, com badge vermelho e
            // "Constam 0 título(s) protestado(s)". Acusar protesto em quem a origem disse não ter
            // é o pior desfecho possível desta fonte. As irmãs do mesmo provedor (`ObitoFonte`,
            // `ObitoParentescosFonte`) já leem assim.
            return filter_var($retorno['constamProtestos'], FILTER_VALIDATE_BOOL);
        }

        if (is_numeric($retorno['numeroTotalProtestos'] ?? null)) {
            return (int) $retorno['numeroTotalProtestos'] > 0;
        }

        if ($ufs !== null) {
            return $titulos !== [];
        }

        return null;
    }

    /**
     * A Direct Data devolve três níveis (UF → cartório → título). O card do detalhe renderiza uma
     * relação PLANA, então o título sobe carregando de onde veio — sem isso o cliente veria data e
     * valor sem saber em que cartório protestar.
     *
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private function achatar(array $ufs): array
    {
        $titulos = [];
        $porUf = [];

        foreach ($ufs as $uf) {
            if (! is_array($uf)) {
                continue;
            }

            $sigla = $this->texto($uf['estado'] ?? null);

            $porUf[] = array_filter([
                'uf' => $sigla,
                'quantidade' => is_numeric($uf['numeroTotalProtestosUF'] ?? null)
                    ? (int) $uf['numeroTotalProtestosUF']
                    : null,
                'valor' => $this->texto($uf['valorTotalProtestosEstado'] ?? null),
            ], fn ($v) => $v !== null);

            foreach ((array) ($uf['cartorios'] ?? []) as $cartorio) {
                if (! is_array($cartorio)) {
                    continue;
                }

                $cidade = $this->texto($cartorio['cidade'] ?? null);
                // `codigoCidade` é o código IBGE do município (medido no smoke de 2026-08-27:
                // `3541505` = Presidente Venceslau). Fica gravado no jsonb SEM rótulo no presenter
                // de propósito: serve para casar município sem depender da grafia, mas na linha do
                // card seria um número que não diz nada a quem lê.
                $codigo = $this->texto($cartorio['codigoCidade'] ?? null);

                foreach ((array) ($cartorio['titulos'] ?? []) as $titulo) {
                    if (! is_array($titulo) || count($titulos) >= self::MAX_TITULOS) {
                        continue;
                    }

                    $titulos[] = array_filter([
                        'uf' => $sigla,
                        'cidade' => $cidade,
                        'codigo_ibge' => $codigo,
                        'data_protesto' => $this->texto($titulo['dataProtesto'] ?? null),
                        'valor_protestado' => $this->texto($titulo['valorProtestado'] ?? null),
                    ], fn ($v) => $v !== null);
                }

                // Cartório sem `titulos[]` ainda é achado: diz ONDE existe protesto. Sem esta
                // linha o card sairia vazio num alvo que a origem acusou.
                if (($cartorio['titulos'] ?? []) === [] && count($titulos) < self::MAX_TITULOS) {
                    $titulos[] = array_filter([
                        'uf' => $sigla,
                        'cidade' => $cidade,
                        'codigo_ibge' => $codigo,
                        'quantidade' => is_numeric($cartorio['numeroProtestos'] ?? null)
                            ? (int) $cartorio['numeroProtestos']
                            : null,
                        'valor' => $this->texto($cartorio['valorTotalProtestosCartorio'] ?? null),
                    ], fn ($v) => $v !== null);
                }
            }
        }

        return [$titulos, $porUf];
    }
}
