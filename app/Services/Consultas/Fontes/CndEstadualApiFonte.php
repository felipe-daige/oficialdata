<?php

namespace App\Services\Consultas\Fontes;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\Contracts\FonteNaoIdempotente;

/** Política do canal API; não altera emissão/retentativa dos caminhos web já ativos. */
final class CndEstadualApiFonte implements Fonte, FonteDocumentoVigente, FonteNaoIdempotente
{
    public function __construct(
        private Fonte&FonteDocumentoVigente $origem,
        private ?string $chavePropria = null,
    ) {}

    public function chave(): string
    {
        return $this->chavePropria ?? $this->origem->chave();
    }

    public function fornece(): array
    {
        return $this->chavePropria !== null ? [$this->chave()] : $this->origem->fornece();
    }

    public function provider(): string
    {
        return $this->origem->provider();
    }

    public function slug(): string
    {
        return $this->origem->slug();
    }

    public function slugPara(array $alvo): string
    {
        return $this->origem->slugPara($alvo);
    }

    public function params(array $alvo): array
    {
        return $this->origem->params($alvo) + ['somente_um_ato' => true];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $blocos = $this->origem->normalizar($raw, $status);
        if ($this->chavePropria !== null) {
            $original = $this->origem->chave();
            if (isset($blocos[$original])) {
                $blocos[$this->chave()] = $blocos[$original];
                unset($blocos[$original]);
            }
            if (isset($blocos['consultas_realizadas'])) {
                $blocos['consultas_realizadas'] = array_map(
                    fn ($chave) => $chave === $original ? $this->chave() : $chave,
                    $blocos['consultas_realizadas'],
                );
            }
        }
        if ($status === 'sucesso' && ($raw['identidade_pdf_conferida'] ?? false) === true && isset($blocos[$this->chave()])) {
            foreach (['validade_calculada', 'escopo', 'reemissao_vigente', 'numero_solicitacao'] as $campo) {
                $blocos[$this->chave()][$campo] = $raw[$campo] ?? null;
            }
            $blocos[$this->chave()]['situacao_origem'] = $raw['situacao'] ?? null;
        }

        return $blocos;
    }

    public function custoCreditos(): float
    {
        return $this->origem->custoCreditos();
    }

    public function aceitaPessoa(): array
    {
        return $this->origem->aceitaPessoa();
    }

    public function pronta(): bool
    {
        return $this->chavePropria !== null
            ? \App\Support\Consultas\CndEstadualAdministrativa::origemConfigurada($this->origem)
            : $this->origem->pronta();
    }

    public function aplicavelPara(array $alvo): bool
    {
        return ($this->chavePropria === null || $this->pronta()) && $this->origem->aplicavelPara($alvo);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return $this->origem->motivoIndisponivel($alvo);
    }

    public function documentoComVigencia(): bool
    {
        return $this->origem->documentoComVigencia();
    }

    public function blocoCertidao(array $bloco): array
    {
        return $this->origem->blocoCertidao($bloco);
    }

    public function motivoSemReteste(): string
    {
        return 'A emissão estadual não foi concluída de forma conferível. Confira o pedido anterior; não repetimos automaticamente nem usamos revenda. O valor não entregue será devolvido.';
    }
}
