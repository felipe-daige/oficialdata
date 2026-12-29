<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\Concerns\UsaListaPublicaLocal;
use App\Services\Consultas\Fontes\FonteListaInfoSimples;
use App\Services\ListasPublicas\NomeTokens;

/**
 * Pessoas expostas politicamente (cadastro mensal da CGU), só pela base própria (`listas_publicas`).
 *
 * A CGU publica o CPF mascarado: o achado exige os 6 dígitos visíveis E o nome parecido, e continua
 * sendo indício a confirmar. Ter cargo público é informação sobre a pessoa, nunca uma acusação.
 */
class PepCguFonte extends FonteListaInfoSimples
{
    use UsaListaPublicaLocal;

    /** Colunas do registro, na ordem em que o card as mostra. */
    public const COLUNAS = [
        'nome' => 'Nome',
        'cpf_mascarado' => 'CPF parcial',
        'funcao' => 'Função',
        'orgao' => 'Órgão',
        'inicio' => 'Início',
        'fim' => 'Fim',
        'fim_carencia' => 'Fim da carência',
        'search_score' => 'Score',
    ];

    public function chave(): string
    {
        return 'pep_cgu';
    }

    public function slug(): string
    {
        return 'cgu/pep';
    }

    /** O cadastro só tem pessoas: empresa não é PEP. */
    public function aceitaPessoa(): array
    {
        return ['PF'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.pep_cgu', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['resultados'];
    }

    /** CPF e nome juntos, ou nada: um sem o outro não identifica ninguém nesta lista. */
    public function params(array $alvo): array
    {
        if (strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PF')) !== 'PF') {
            return [];
        }

        $cpf = (string) preg_replace('/\D/', '', (string) ($alvo['cpf'] ?? $alvo['documento'] ?? ''));
        $nome = trim((string) ($alvo['nome'] ?? '')) ?: trim((string) ($alvo['razao_social'] ?? ''));

        // Nome sem palavra pesquisável nunca casa: consultar daria um "nada consta" falso.
        return strlen($cpf) === 11 && NomeTokens::de($nome) !== [] ? ['cpf' => $cpf, 'nome' => $nome] : [];
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->params($alvo) !== [];
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'CPF e nome completo são obrigatórios para pesquisar cargos públicos.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'nao_encontrado') {
            $competencia = $raw['competencia'] ?? null;

            return $this->blocoFiltrado([
                'status' => 'Negativa',
                'status_consulta' => 'NAO_ENCONTRADO',
                'nada_consta' => true,
                'total_registros' => 0,
                'registros' => [],
                'competencia' => $competencia,
                'site_origem' => $raw['site_origem'] ?? null,
                'requer_revisao_manual' => false,
                'mensagem' => 'Nenhum cargo encontrado na lista da CGU'.$this->deCompetencia($competencia)
                    .'. A lista não traz parentes nem colaboradores.',
            ]);
        }

        return parent::normalizar($raw, $status);
    }

    protected function camposResumo(): array
    {
        return array_keys(self::COLUNAS);
    }

    protected function mapearSucesso(array $data): array
    {
        $resultados = array_values(array_filter((array) ($data['resultados'] ?? []), 'is_array'));

        // Sem achado a resposta é `nao_encontrado`: sucesso sem registro é resposta incompleta.
        if ($resultados === []) {
            return [
                'status' => 'INDETERMINADO',
                'mensagem' => 'A lista da CGU respondeu sem os registros. Refaça a consulta mais tarde.',
            ];
        }

        return [
            'status' => 'Positiva',
            'status_consulta' => 'SUCESSO',
            'nada_consta' => false,
            'total_registros' => count($resultados),
            'registros' => array_map($this->resumirRegistro(...), array_slice($resultados, 0, $this->maxRegistros())),
            'competencia' => $data['competencia'] ?? null,
            'site_origem' => $data['site_origem'] ?? null,
            'requer_revisao_manual' => true,
            'mensagem' => 'Possível cargo público politicamente exposto: CPF parcial e nome coincidem. Confirme com a pessoa.',
        ];
    }

    /** " de 10/2026" a partir de "2026-10"; vazio quando a carga não informa o mês. */
    private function deCompetencia(?string $competencia): string
    {
        return preg_match('/^(\d{4})-(\d{2})$/', (string) $competencia, $m) ? " de {$m[2]}/{$m[1]}" : '';
    }
}
