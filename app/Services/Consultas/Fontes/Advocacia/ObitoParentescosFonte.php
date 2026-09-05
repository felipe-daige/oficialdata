<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteDirectDataBase;
use App\Support\Parentesco;

/**
 * Óbito + rede familiar e societária do CPF — Direct Data `GET /api/AML`.
 *
 * Contrato: docs/provedores/directdata/README.md §6. Custo de tabela: R$ 1,44.
 *
 * 🔴 **É a fonte do INVENTÁRIO.** `parentescos[]` traz **CPF + grau de parentesco**, e é isso que
 * transforma "o titular morreu" em "quem são os candidatos a herdeiro, e qual deles já morreu
 * também". Sem o CPF do parente a resposta seria uma lista de nomes inconsultável; com ele, o
 * advogado encadeia a consulta seguinte (art. 1.829 CC — a ordem da sucessão legítima se apura
 * por grau, e pré-morto abre representação).
 *
 * Cobre em UMA chamada o que a `ObitoFonte` (R$ 0,36) responde sozinha. **Não vender as duas para
 * o mesmo alvo** — a barata existe para quem só quer o sim/não, esta para quem vai instruir a
 * sucessão. Também cobre o `PEPParentescos` do mesmo fornecedor: não comprar aquele.
 *
 * ⚠️ **SENSÍVEL (LGPD).** Parentesco é dado pessoal de **terceiro que não é parte** — o parente
 * vivo não pediu nada a ninguém. Entra sob o safeguard de fonte sensível (`advocacia.sensiveis`):
 * base legal + finalidade declaradas e persistidas na trilha, como `antecedentes_pf`. Por isso o
 * `pronta()` tem gate PRÓPRIO além do gate do provedor: ligar a Direct Data não pode ligar esta
 * fonte de tabela.
 *
 * ⚠️ **Fonte de DESCOBERTA, nunca de prova.** `🌐 Fornecedor Externo` (base revendida) e **não
 * aceita `GERARCOMPROVANTE`** (§5) — sai comprovante NOSSO, não certidão. **Para abrir inventário
 * é a certidão de óbito do cartório de registro civil que instrui os autos**, e nenhum dos dois
 * provedores do catálogo tem registro civil. Esta consulta diz a quem procurar; o papel é outro
 * produto. O mesmo vale para o parentesco: quem prova filiação é a certidão de nascimento.
 *
 * ⚠️ **`sociedades[]` NÃO substitui `vinculos_societarios`.** Aqui vem a empresa (CNPJ, razão
 * social, abertura, baixa) sem `historicos[].dataInicio`/`dataFim` — sem entrada e saída datadas
 * não há linha do tempo de fraude à execução (art. 792 CPC), que é justamente o achado daquela
 * fonte. Os `socios[]` aninhados de cada sociedade ficam FORA do bloco de propósito: são o mesmo
 * grafo que a `VinculosSocietariosFonte` já achata com teto de profundidade, e duplicá-los aqui
 * inflaria o `resultado_dados` jsonb sem responder nenhuma pergunta nova.
 *
 * 📌 **NÃO MEDIDA em chamada paga.** Contrato do OpenAPI de homologação. Segue gated em
 * `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS` **e** em `ADVOCACIA_OBITO_PARENTESCOS_HABILITADO` até o
 * smoke pago dizer se "nada consta" volta `200` ou `404`, e se o `404` cobra.
 */
class ObitoParentescosFonte extends FonteDirectDataBase implements FonteSemComprovanteDaOrigem
{
    public const CHAVE = 'obito_parentescos';

    /**
     * Teto de linhas aplanadas. Família grande somada a dez sociedades vira jsonb de megabytes no
     * `resultado_dados`, que é lido inteiro em toda abertura do dossiê. Os totais reais ficam
     * preservados em `total_parentescos` / `total_sociedades`, contados ANTES do corte.
     */
    private const MAX_REGISTROS = 120;

    /**
     * Colunas do comprovante NOSSO. A origem não emite documento (`urlComprovante: null`, §5).
     * `papel` vem primeiro porque a tabela é a união achatada de dois conjuntos — sem ele o leitor
     * não sabe se a linha é um parente ou uma empresa (mesma solução do SIAM/MG).
     */
    public function colunasComprovante(): array
    {
        return [
            'papel' => 'Papel',
            'grau_parentesco' => 'Grau',
            'nome' => 'Nome / Razão social',
            'documento' => 'CPF / CNPJ',
            'data_nascimento' => 'Nascimento',
            'data_obito' => 'Óbito',
            'situacao' => 'Situação',
        ];
    }

    public function chave(): string
    {
        return self::CHAVE;
    }

    public function slug(): string
    {
        return 'AML';
    }

    /** `CPF` é a única entrada do endpoint (contrato §6). CNPJ volta `400`. */
    public function aceitaPessoa(): array
    {
        return ['PF'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.obito_parentescos', 1.44);
    }

    /**
     * Gate PRÓPRIO de fonte sensível, somado ao gate do provedor e ao de fonte pública. Mesmo
     * desenho de `AntecedentesPfFonte::pronta()`: sem ele, `CONSULTAS_DIRECTDATA_ATIVO=true`
     * publicaria dado de parente de terceiro junto com as fontes patrimoniais.
     */
    public function pronta(): bool
    {
        return parent::pronta()
            && (bool) config('advocacia.fontes_sensiveis.obito_parentescos', false);
    }

    protected function mapearSucesso(array $retorno): array
    {
        $parentescos = $this->parentescos($retorno['parentescos'] ?? null);
        $sociedades = $this->sociedades($retorno['sociedades'] ?? null);

        // Totais contados ANTES do teto: o corte é de exibição, não de apuração. Sem isto, uma
        // família de 200 pessoas apareceria no dossiê como se tivesse o tamanho do teto.
        $totalParentescos = count($parentescos);
        $totalSociedades = count($sociedades);

        $registros = array_slice(array_merge($parentescos, $sociedades), 0, self::MAX_REGISTROS);

        $constaObito = $this->booleano($retorno['obito'] ?? null);
        $dataObito = $this->texto($retorno['dataObito'] ?? null);
        // A data sozinha já afirma o óbito, mesmo com o booleano ausente.
        $constaObito ??= $dataObito !== null ? true : null;

        return [
            // 🔴 O veredito é a RELAÇÃO encontrada, não o óbito: a fonte está em `SEM_VEREDITO` e o
            // chip da fita conta vínculos. O óbito do titular vive nos `itens`, onde é lido como
            // fato, e não como carimbo de regularidade — pessoa morta não é "irregular".
            'status' => $registros === [] ? 'Negativa' : 'Positiva',
            'nada_consta' => $registros === [],
            'total_registros' => $totalParentescos + $totalSociedades,
            'total_parentescos' => $totalParentescos,
            'total_sociedades' => $totalSociedades,

            'nome' => $this->texto($retorno['nome'] ?? null),
            'documento' => $this->texto($retorno['cpf'] ?? null),
            'data_nascimento' => $this->texto($retorno['dataNascimento'] ?? null),
            'genero' => $this->texto($retorno['genero'] ?? null),
            'consta_obito' => $constaObito,
            'data_obito' => $dataObito,
            'pep' => $this->booleano($retorno['pep'] ?? null),

            'registros' => $registros,

            'mensagem' => $this->mensagemDe($constaObito, $dataObito, $totalParentescos, $totalSociedades),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function parentescos(mixed $parentescos): array
    {
        if (! is_array($parentescos)) {
            return [];
        }

        $saida = [];

        foreach ($parentescos as $p) {
            if (! is_array($p)) {
                continue;
            }

            $obito = $this->booleano($p['obito'] ?? null);
            $dataObito = $this->texto($p['dataObito'] ?? null);

            $saida[] = array_filter([
                'papel' => 'Parente',
                // Mesma peça do canvas e do relatório: aqui a origem manda `Irmão(A)`, na ficha
                // investigativa manda `IRMA(O)`, e as duas apareciam lado a lado na mesma conta.
                'grau_parentesco' => Parentesco::rotulo($this->texto($p['grauParentesco'] ?? null)),
                'nome' => $this->texto($p['nome'] ?? null),
                'documento' => $this->texto($p['cpf'] ?? null),
                'data_nascimento' => $this->texto($p['dataNascimento'] ?? null),
                'data_obito' => $dataObito,
                // 🔴 Só afirma "Falecido". A AUSÊNCIA de registro de óbito não prova que a pessoa
                // está viva, e escrever "Vivo" aqui faria a base revendida atestar sobrevivência —
                // exatamente o que ela não pode fazer. Parente pré-morto abre representação
                // (art. 1.851 CC), então errar para o lado da afirmação sai caro.
                'situacao' => ($obito === true || $dataObito !== null) ? 'Falecido' : null,
            ], fn ($v) => $v !== null);
        }

        return $saida;
    }

    /** @return list<array<string, mixed>> */
    private function sociedades(mixed $sociedades): array
    {
        if (! is_array($sociedades)) {
            return [];
        }

        $saida = [];

        foreach ($sociedades as $s) {
            if (! is_array($s)) {
                continue;
            }

            $baixada = $this->booleano($s['baixada'] ?? null);

            $saida[] = array_filter([
                'papel' => 'Sociedade',
                'nome' => $this->texto($s['razaoSocial'] ?? null)
                    ?? $this->texto($s['nomeFantasia'] ?? null),
                'documento' => $this->texto($s['cnpj'] ?? null),
                'data_nascimento' => $this->texto($s['dataAbertura'] ?? null),
                // `baixada` é fato positivo da Receita nos DOIS sentidos — aqui "Ativa" pode ser
                // afirmado, ao contrário de "Vivo" no parentesco logo acima.
                'situacao' => match ($baixada) {
                    true => 'Baixada',
                    false => 'Ativa',
                    default => null,
                },
            ], fn ($v) => $v !== null);
        }

        return $saida;
    }

    private function mensagemDe(?bool $constaObito, ?string $dataObito, int $parentes, int $sociedades): string
    {
        $partes = [];

        $partes[] = match ($constaObito) {
            true => 'Consta óbito para este CPF'.($dataObito !== null ? " em {$dataObito}." : '.'),
            false => 'Não consta óbito para este CPF na base consultada.',
            default => 'A origem não informou se consta óbito para este CPF.',
        };

        $partes[] = $parentes === 0
            ? 'Nenhum parentesco localizado.'
            : $parentes.' parentesco(s) localizado(s), com CPF e grau.';

        if ($sociedades > 0) {
            $partes[] = $sociedades.' sociedade(s) vinculada(s).';
        }

        if ($constaObito === true) {
            $partes[] = 'A certidão de óbito é emitida pelo cartório de registro civil.';
        }

        return implode(' ', $partes);
    }

    /** Três estados: a ausência do campo é "não sei", nunca `false`. */
    private function booleano(mixed $valor): ?bool
    {
        return $valor === null ? null : filter_var($valor, FILTER_VALIDATE_BOOL);
    }
}
