<?php

namespace App\Services\Consultas\Fontes;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Support\Documento;
use App\Support\Telegram\ComandoSkynet;

/**
 * Base das fontes servidas pela **AppConsultaAi** (veicular, Serasa e afins) — gêmea da
 * `FonteSollosBase`. Contrato: docs/provedores/appconsultaai/README.md.
 *
 * A fonte só DECLARA (`provider()`, `slug()`, `params()`, `normalizar()`); quem chama o provedor é
 * o job, pelo nome devolvido em `provider()`. Polling do 202 é do `AppConsultaAiProvider`.
 *
 * Entrada: por padrão o `documento` do corpo é o CPF/CNPJ do alvo. Subclasse por PLACA sobrescreve
 * `entrada()` com `ENTRADA_PLACA` (então `aplicavelPara()` exige placa válida e `documento` leva a
 * placa canônica). Quem precisar de outra coisa sobrescreve `params()`.
 *
 * Envelope de sucesso `{query_id, cost_cents, pdf_base64, data}`: `mapearSucesso()` recebe `data`
 * — ou `data.organizado` se a subclasse devolver `true` em `lerOrganizado()` (BUSKAR/Serasa).
 */
abstract class FonteAppConsultaAiBase implements Fonte, FonteSemComprovanteDaOrigem
{
    public const ENTRADA_DOCUMENTO = 'documento';

    public const ENTRADA_PLACA = 'placa';

    abstract public function chave(): string;

    abstract public function custoCreditos(): float;

    /** Fim do caminho na AppConsultaAi, ex.: `veicular/auto-recall`. */
    abstract public function slug(): string;

    /** Recebe `data` (ou `data.organizado`) já desembrulhado. */
    abstract protected function mapearSucesso(array $data): array;

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'appconsultaai';
    }

    public function pronta(): bool
    {
        return filled(config('consultas.providers.appconsultaai.token'))
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /** Subclasse por placa devolve `ENTRADA_PLACA`. */
    protected function entrada(): string
    {
        return self::ENTRADA_DOCUMENTO;
    }

    /** Subclasse que lê `data.organizado` devolve `true`. */
    protected function lerOrganizado(): bool
    {
        return false;
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->entrada() === self::ENTRADA_PLACA
            ? $this->placa($alvo) !== null
            : in_array(strlen($this->documento($alvo)), [11, 14], true);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return $this->entrada() === self::ENTRADA_PLACA
            ? 'Informe uma placa válida. '.ComandoSkynet::Placa->exigencia()
            : 'Informe um CPF ou CNPJ válido.';
    }

    /** Corpo do POST (o `include_pdf` fica falso: o comprovante é NOSSO). */
    public function params(array $alvo): array
    {
        return [
            'documento' => $this->entrada() === self::ENTRADA_PLACA
                ? (string) $this->placa($alvo)
                : $this->documento($alvo),
            'include_pdf' => false,
        ];
    }

    /** Fonte sem tabela de registros por padrão; a subclasse que listar sobrescreve. */
    public function colunasComprovante(): array
    {
        return [];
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

        $data = is_array($raw['data'] ?? null) ? $raw['data'] : [];
        if ($this->lerOrganizado()) {
            if (! is_array($data['organizado'] ?? null)) {
                return $this->bloco([
                    'status' => 'INDETERMINADO',
                    'status_consulta' => 'INDETERMINADO',
                    'mensagem' => 'A origem respondeu sem o bloco organizado.',
                ]);
            }
            $data = $data['organizado'];
        }

        $bloco = $this->mapearSucesso($data);

        return $this->bloco($bloco + [
            'status_consulta' => match ($bloco['status'] ?? null) {
                'INDETERMINADO' => 'INDETERMINADO',
                'Negativa' => 'NAO_ENCONTRADO',
                default => 'SUCESSO',
            },
        ]);
    }

    /** Placa canônica (caixa alta, sem hífen) de `placa`/`identificador`, ou `null` se inválida. */
    protected function placa(array $alvo): ?string
    {
        $bruto = trim((string) ($alvo['placa'] ?? $alvo['identificador'] ?? ''));

        return $bruto === '' ? null : ComandoSkynet::Placa->normalizar($bruto);
    }

    /** CPF/CNPJ só com dígitos (CNPJ alfanumérico preservado por `Documento::normalizar`). */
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
        $texto = trim((string) ($raw['message'] ?? $raw['error'] ?? $raw['data']['error'] ?? ''));

        return $texto === '' ? null : $texto;
    }

    protected function texto(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' ? null : $texto;
    }
}
