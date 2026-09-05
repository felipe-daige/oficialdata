<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteDirectDataBase;
use App\Support\Documento;

/**
 * Direct Data — vínculos societários do CPF/CNPJ: em que empresas o alvo está (ou esteve), com
 * cargo e **data de entrada e saída**, em grafo de profundidade.
 *
 * Contrato: docs/provedores/directdata/README.md §6. Custo de tabela: R$ 1,84.
 *
 * **Por que esta é a fonte que muda o produto.** A busca de bens hoje acha terreno da União,
 * fazenda certificada, marca e dinheiro esquecido no BCB. Para devedor urbano — a maioria — volta
 * vazia. Participação societária é penhorável (quota responde por dívida do sócio, art. 1.026 CC e
 * art. 861 CPC), quase todo mundo tem ou teve, e em execução costuma valer mais que imóvel.
 *
 * 🔴 **`historicos[].dataInicio`/`dataFim` é o achado.** Entrada e saída datadas são a linha do
 * tempo de fraude à execução (art. 792 CPC): sócio que sai da empresa depois da dívida é o padrão
 * clássico. Nenhuma fonte do catálogo InfoSimples tem isso — o QSA da Receita mostra só o quadro
 * ATUAL, e quem saiu simplesmente some.
 *
 * ⚠️ **Fonte de DESCOBERTA, não de prova.** Não aceita `GERARCOMPROVANTE` (nenhuma das candidatas
 * aceita) e é marcada `Fornecedor Externo` no catálogo — base revendida, sem documento oficial.
 * Serve para achar e para montar a rede; a prova da participação é a ficha da junta comercial.
 * Por isso o bem sai como `INDICIO`, nunca `REGISTRO_OFICIAL`.
 */
class VinculosSocietariosFonte extends FonteDirectDataBase
{
    /** Teto de relacionamentos aplanados. Grafo recursivo sem teto vira jsonb de megabytes. */
    private const MAX_RELACIONAMENTOS = 50;

    /** Profundidade máxima do grafo. Nível 1 = sócio direto; 2 = coligada; além disso é ruído. */
    private const MAX_NIVEL = 2;

    public function chave(): string
    {
        return 'vinculos_societarios';
    }

    public function slug(): string
    {
        return 'VinculosSocietarios';
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.vinculos_societarios', 2.00);
    }

    protected function mapearSucesso(array $retorno): array
    {
        $relacionamentos = $this->aplanar(
            is_array($retorno['relacionamentos'] ?? null) ? $retorno['relacionamentos'] : [],
        );

        $pf = is_array($retorno['detalhesPessoaFisica'] ?? null) ? $retorno['detalhesPessoaFisica'] : [];
        $pj = is_array($retorno['detalhesPessoaJuridica'] ?? null) ? $retorno['detalhesPessoaJuridica'] : [];

        return [
            'status' => $relacionamentos === [] ? 'Negativa' : 'Positiva',
            'nada_consta' => $relacionamentos === [],
            'total_registros' => count($relacionamentos),

            'nome' => $this->texto($retorno['nomeEntidade'] ?? null),
            // O alvo em si: óbito e PEP vêm de graça no mesmo payload.
            'obito' => $this->booleano($pf['obito'] ?? null),
            'pep' => $this->booleano($pf['pep'] ?? null),
            'recuperacao_judicial' => $this->booleano($pj['recuperacaoJudicial'] ?? null),
            'baixada' => $this->booleano($pj['baixada'] ?? null),
            // Endereço do alvo: é o que permite detectar endereço compartilhado com as coligadas,
            // que é prova de confusão patrimonial no IDPJ (art. 133 CPC + art. 50 CC).
            'endereco' => $this->endereco($pf['endereco'] ?? $pj['endereco'] ?? null),

            'relacionamentos' => $relacionamentos,
            'mensagem' => $relacionamentos === []
                ? 'Nenhum vínculo societário encontrado para este documento.'
                : 'Foram encontrados '.count($relacionamentos).' vínculo(s) societário(s).',
        ];
    }

    /**
     * Achata o grafo recursivo em lista, guardando o `nivel`.
     *
     * 🔴 O `relacionamentos[]` da Direct Data se aninha em si mesmo sem limite declarado. Percorrer
     * sem teto de profundidade E sem teto de itens é como um jsonb de megabytes entra no
     * `resultado_dados` — que é lido inteiro em toda abertura do dossiê.
     *
     * ⚠️ Dedup por `documento`: a mesma empresa aparece em ramos diferentes do grafo (sócio A e
     * sócio B da mesma empresa). Sem dedup, a tela contaria a empresa várias vezes e o dossiê
     * inflaria o patrimônio.
     */
    private function aplanar(array $nos, int $nivel = 1, array &$vistos = []): array
    {
        if ($nivel > self::MAX_NIVEL) {
            return [];
        }

        $saida = [];

        foreach ($nos as $no) {
            if (! is_array($no) || count($vistos) >= self::MAX_RELACIONAMENTOS) {
                continue;
            }

            $documento = Documento::normalizar((string) ($no['documento'] ?? '')) ?? '';
            if ($documento === '' || isset($vistos[$documento])) {
                continue;
            }
            $vistos[$documento] = true;

            $pj = is_array($no['detalhesPessoaJuridica'] ?? null) ? $no['detalhesPessoaJuridica'] : [];
            $pf = is_array($no['detalhesPessoaFisica'] ?? null) ? $no['detalhesPessoaFisica'] : [];

            $saida[] = array_filter([
                'documento' => $documento,
                'nome' => $this->texto($no['nomeEntidade'] ?? null),
                'nivel' => (int) ($no['nivel'] ?? $nivel),
                'tipo' => $this->texto($no['tipo'] ?? null),
                'grau' => $this->texto($no['grau'] ?? null),
                // `status` do vínculo: ativo hoje ou encerrado.
                'ativo' => $this->booleano($no['status'] ?? null),
                'data_abertura' => $this->texto($pj['dataAbertura'] ?? null),
                'baixada' => $this->booleano($pj['baixada'] ?? null),
                'recuperacao_judicial' => $this->booleano($pj['recuperacaoJudicial'] ?? null),
                'obito' => $this->booleano($pf['obito'] ?? null),
                'endereco' => $this->endereco($pj['endereco'] ?? $pf['endereco'] ?? null),
                // 🔴 A linha do tempo. Cargo com entrada e saída é o que prova (ou afasta) fraude
                // à execução — sem `dataFim` não dá para dizer que a saída foi depois da dívida.
                'historicos' => $this->historicos($no['historicos'] ?? null),
            ], fn ($v) => $v !== null && $v !== []);

            $saida = array_merge($saida, $this->aplanar(
                is_array($no['relacionamentos'] ?? null) ? $no['relacionamentos'] : [],
                $nivel + 1,
                $vistos,
            ));
        }

        return $saida;
    }

    private function historicos(mixed $historicos): array
    {
        if (! is_array($historicos)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn ($h) => is_array($h) ? array_filter([
                'cargo' => $this->texto($h['cargo'] ?? null),
                'ativo' => $this->booleano($h['status'] ?? null),
                'data_inicio' => $this->texto($h['dataInicio'] ?? null),
                'data_fim' => $this->texto($h['dataFim'] ?? null),
            ], fn ($v) => $v !== null) : [],
            $historicos,
        )));
    }

    private function endereco(mixed $endereco): ?string
    {
        if (! is_array($endereco)) {
            return null;
        }

        $partes = array_filter([
            $this->texto($endereco['logradouro'] ?? null),
            $this->texto($endereco['numero'] ?? null),
            $this->texto($endereco['bairro'] ?? null),
            $this->texto($endereco['cidade'] ?? null),
            $this->texto($endereco['uf'] ?? null),
        ]);

        return $partes === [] ? null : implode(', ', $partes);
    }

    /** Três estados: a ausência do campo é "não sei", nunca `false`. */
    private function booleano(mixed $valor): ?bool
    {
        return $valor === null ? null : filter_var($valor, FILTER_VALIDATE_BOOL);
    }
}
