<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteComDiagnostico;
use App\Services\Consultas\Fontes\Concerns\PreflightNascimento;
use App\Services\Consultas\Fontes\FonteCertidaoInfoSimples;
use App\Support\Cpf;

/**
 * Dado pessoal sensível. Código fica pronto, mas a fonte só aparece/roda mediante flag explícita
 * após definição de base legal, finalidade e retenção.
 */
class AntecedentesPfFonte extends FonteCertidaoInfoSimples implements FonteComDiagnostico
{
    use PreflightNascimento;

    /**
     * O `608` da Polícia Federal ("os parâmetros foram recusados pela origem") tem causa conhecida
     * e ação do usuário: nome, nome da mãe e nascimento precisam bater com o cadastro do CPF.
     *
     * Este texto era um `if ($codigo === 608)` cravado no `ResultadoDetalhePresenter` — uma exceção
     * de UMA origem aplicada a TODAS. Mudou de lugar, não de conteúdo: a fonte que conhece a origem
     * passa a declarar o que o código significa nela. A entrada global permanece idêntica (o mesmo
     * texto) até que se leia o contrato de cada outra origem que devolve `608` — trocá-la agora
     * mudaria a orientação de fontes que ninguém auditou.
     *
     * `reconsulta_util` NÃO é declarado de propósito: o eixo global (`dados_participante`) já
     * responde por ele, e afirmar aqui tiraria o botão de reconsulta que a tela oferece hoje —
     * mudança de comportamento que esta migração não pediu. Corrigida a ficha, repetir FUNCIONA.
     *
     * @return array{rotulo:string,texto:string,responsavel:string}|null
     */
    public function diagnosticoDe(int $codigo, array $raw = []): ?array
    {
        if ($codigo !== 608) {
            return null;
        }

        return [
            'rotulo' => 'Dados recusados pela origem',
            'texto' => 'O órgão recusou os dados informados — nome, nome da mãe e data de '
                .'nascimento precisam bater exatamente com o cadastro oficial do CPF. Corrija '
                .'a ficha do alvo antes de repetir: sem correção a consulta falha de novo e é '
                .'cobrada mesmo assim.',
            'responsavel' => 'usuario',
        ];
    }

    public function chave(): string
    {
        return 'antecedentes_pf';
    }

    public function slug(): string
    {
        return 'antecedentes-criminais/pf/emit';
    }

    public function aceitaPessoa(): array
    {
        return ['PF'];
    }

    public function pronta(): bool
    {
        return parent::pronta() && (bool) config('advocacia.fontes_sensiveis.antecedentes_pf', false);
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.antecedentes_pf', 1.00);
    }

    public function params(array $alvo): array
    {
        return [
            'cpf' => Cpf::digitos($alvo['cpf'] ?? $alvo['documento'] ?? ''),
            'birthdate' => trim((string) ($alvo['birthdate'] ?? '')),
            'nome' => trim((string) ($alvo['nome'] ?? $alvo['razao_social'] ?? '')),
            'nome_mae' => trim((string) ($alvo['nome_mae'] ?? '')),
            'nome_pai' => trim((string) ($alvo['nome_pai'] ?? '')),
            'uf_nascimento' => strtoupper(trim((string) ($alvo['uf_nascimento'] ?? ''))),
        ];
    }

    /**
     * O `608` da Polícia Federal ("nome, nome da mãe ou data de nascimento não conferem") é
     * FATURADO — R$ 0,24 por tentativa errada. Das três causas, duas são checáveis de graça antes
     * da chamada: o NOME já vem corrigido pelo preflight do `cadastro_pf`, e o NASCIMENTO pode ser
     * confrontado com o oficial da Receita. Só o nome da mãe é irredutível (nenhuma fonte pública
     * devolve filiação a partir do CPF — é justamente o segredo compartilhado que autentica).
     *
     * Bloquear aqui converte uma cobrança por erro de digitação em um aviso gratuito e específico.
     */
    public function aplicavelPara(array $alvo): bool
    {
        $params = $this->params($alvo);

        return Cpf::valido($params['cpf'])
            && ! in_array('', [
                $params['birthdate'],
                $params['nome'],
                $params['nome_mae'],
                $params['nome_pai'],
                $params['uf_nascimento'],
            ], true)
            && ! $this->nascimentoDivergeDaReceita($alvo);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return $this->avisoDivergenciaNascimento($alvo)
            ?? 'Antecedentes PF exigem CPF, nome, nascimento, filiação e UF de nascimento.';
    }

    protected function mapearSucesso(array $data): array
    {
        return [
            'status' => ! empty($data['conseguiu_emitir_certidao_negativa']) ? 'Negativa' : 'INDETERMINADO',
            'conseguiu_emitir' => (bool) ($data['conseguiu_emitir_certidao_negativa'] ?? false),
            'certidao_codigo' => $data['certidao_codigo'] ?? $data['numero'] ?? null,
            'emissao_data' => $data['emissao_data'] ?? $data['emissao_datahora'] ?? null,
            'data_validade' => $data['validade_data'] ?? null,
            'mensagem' => $data['mensagem'] ?? null,
        ];
    }
}
