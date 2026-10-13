<?php

namespace App\Services\Consultas\Fontes;

use App\Services\Consultas\Contracts\Fonte;
use App\Support\Documento;

/**
 * Base das fontes servidas pela **Sollos Consultas** — gêmea da `FonteDirectDataBase`.
 *
 * Contrato: docs/provedores/sollos/README.md. Três coisas que a subclasse herda:
 *
 * 1. **Envelope** `{ status, success, id, name, data_execucao, query_execution, resultados }`. O
 *    payload útil é `resultados`.
 * 2. **Sem comprovante da origem.** Nenhuma consulta medida devolve documento: são fontes de base
 *    agregada (descoberta), não de prova. A subclasse implementa `FonteSemComprovanteDaOrigem`
 *    para o job emitir o comprovante NOSSO — e por isso `status_consulta` é obrigatório aqui.
 * 3. **Gate próprio:** `consultas.sollos_ativo` + token + `advocacia.fontes_publicas_liberadas`.
 *
 * O `slug` é o id numérico da consulta na Sollos, que muda conforme PF/PJ — por isso
 * `slugPara()` decide pelo alvo.
 */
abstract class FonteSollosBase implements Fonte
{
    abstract public function chave(): string;

    abstract public function custoCreditos(): float;

    /** Id da consulta na Sollos para este tipo de pessoa (`PF`/`PJ`). */
    abstract protected function idConsulta(string $tipoPessoa): string;

    /** Recebe `resultados` já desembrulhado. */
    abstract protected function mapearSucesso(array $resultados): array;

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'sollos';
    }

    public function pronta(): bool
    {
        return (bool) config('consultas.sollos_ativo', false)
            && filled(config('consultas.providers.sollos.token'))
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function slug(): string
    {
        return $this->idConsulta('PJ');
    }

    public function slugPara(array $alvo): string
    {
        return $this->idConsulta($this->tipoPessoa($alvo));
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function aplicavelPara(array $alvo): bool
    {
        return strlen($this->documento($alvo)) >= 11;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'Informe um CPF ou CNPJ válido.';
    }

    /** Grafia do parâmetro publicada em `GET /consultas` (`parametros`). Padrão: `cpf` / `cnpj`. */
    public function params(array $alvo): array
    {
        return $this->tipoPessoa($alvo) === 'PF'
            ? ['cpf' => $this->documento($alvo)]
            : ['cnpj' => $this->documento($alvo)];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status !== 'sucesso') {
            return $this->bloco([
                'status' => 'NAO_CONSULTADA',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $this->mensagem($raw) ?? 'A consulta não pôde ser concluída.',
            ]);
        }

        $resultados = is_array($raw['resultados'] ?? null) ? $raw['resultados'] : [];
        $bloco = $this->mapearSucesso($resultados);

        return $this->bloco($bloco + [
            'status_consulta' => match ($bloco['status'] ?? null) {
                'INDETERMINADO' => 'INDETERMINADO',
                'Negativa' => 'NAO_ENCONTRADO',
                default => 'SUCESSO',
            },
            'origem_base' => $this->origemBase(),
        ]);
    }

    /** Aviso de procedência gravado no bloco. A base nasceu com protestos; outra consulta sobrescreve. */
    protected function origemBase(): string
    {
        return 'Base agregada de protestos (fornecedor privado) — não é certidão de cartório.';
    }

    protected function tipoPessoa(array $alvo): string
    {
        $informado = strtoupper((string) ($alvo['tipo_pessoa'] ?? ''));
        if (in_array($informado, ['PF', 'PJ'], true)) {
            return $informado;
        }

        return strlen($this->documento($alvo)) === 11 ? 'PF' : 'PJ';
    }

    protected function documento(array $alvo): string
    {
        return (string) Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? ''));
    }

    protected function bloco(array $dados): array
    {
        return [
            $this->chave() => $dados,
            'consultas_realizadas' => [$this->chave()],
        ];
    }

    protected function mensagem(array $raw): ?string
    {
        $texto = trim((string) ($raw['resultados']['error'] ?? $raw['message'] ?? ''));

        return $texto === '' ? null : $texto;
    }

    protected function texto(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' || strtoupper($texto) === 'NAO DIVULGADO' ? null : $texto;
    }

    /** "72273,71" / "72.273,71" → "R$ 72.273,71". */
    protected function reais(mixed $valor): ?string
    {
        // Número de verdade (o CADIN devolve `1108735.45`): o ponto é decimal, não milhar. Tratado
        // como texto pt-BR, viraria 110 milhões.
        if (is_int($valor) || is_float($valor)) {
            return 'R$ '.number_format((float) $valor, 2, ',', '.');
        }

        $texto = $this->texto($valor);
        if ($texto === null) {
            return null;
        }
        $numero = (float) str_replace(',', '.', str_replace('.', '', $texto));

        return 'R$ '.number_format($numero, 2, ',', '.');
    }
}
