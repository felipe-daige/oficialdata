<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteInfoSimplesBase;
use DateTimeInterface;

/** Banco Central — existência de valores a receber, por CPF ou CNPJ. */
class BcbValoresReceberFonte extends FonteInfoSimplesBase
{
    public function chave(): string
    {
        return 'bcb_valores_receber';
    }

    public function slug(): string
    {
        return 'bcb/valores-receber';
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.bcb_valores_receber', 1.00);
    }

    public function aplicavelPara(array $alvo): bool
    {
        $tipo = strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PJ'));
        $data = $tipo === 'PF'
            ? $this->dataIso($alvo['birthdate'] ?? $alvo['data_nascimento'] ?? null)
            : $this->dataIso($alvo['data_abertura_empresa'] ?? $alvo['data_inicio_atividade'] ?? null);

        return $data !== null;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PJ')) === 'PF'
            ? 'A consulta de Valores a Receber exige a data de nascimento do titular do CPF.'
            : 'A consulta de Valores a Receber exige a data de abertura da empresa.';
    }

    public function params(array $alvo): array
    {
        $params = parent::params($alvo);
        if (strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PJ')) === 'PF') {
            $params['data_nascimento'] = $this->dataIso(
                $alvo['birthdate'] ?? $alvo['data_nascimento'] ?? null,
            );

            return $params;
        }

        $params['data_abertura_empresa'] = $this->dataIso(
            $alvo['data_abertura_empresa'] ?? $alvo['data_inicio_atividade'] ?? null,
        );

        return $params;
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            $data = (array) ($raw['data'][0] ?? []);
            $possui = (bool) ($data['possui_valores_receber'] ?? false);

            return $this->blocoFiltrado([
                'status' => $possui ? 'Positiva' : 'Negativa',
                'possui_valores_receber' => $possui,
                'nada_consta' => ! $possui,
                'mensagem' => $data['mensagem'] ?? null,
                'comprovante' => $this->comprovanteDe($raw),
            ]);
        }

        if ($status === 'indeterminado') {
            return $this->bloco(['status' => 'INDETERMINADO', 'mensagem' => $this->mensagem($raw)]);
        }

        // 612 do BCB = "Não foram encontrados valores a receber para os dados informados" = a
        // resposta boa da fonte, não uma falha de localização (confirmado em prod 2026-07-24,
        // lote 263, billable; doc canônica `docs/provedores/infosimples/README.md` §bcb_valores_receber).
        // Antes caía em NAO_ENCONTRADO e a UI lia como se a consulta tivesse falhado.
        if ($status === 'nao_encontrado') {
            return $this->blocoFiltrado([
                'status' => 'Negativa',
                'possui_valores_receber' => false,
                'nada_consta' => true,
                'mensagem' => $this->mensagem($raw) ?? 'Nenhum valor a receber localizado no Banco Central.',
                'comprovante' => $this->comprovanteDe($raw),
            ]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->blocoIndisponivel($raw);
        }

        return [];
    }

    private function dataIso(mixed $valor): ?string
    {
        if ($valor instanceof DateTimeInterface) {
            return $valor->format('Y-m-d');
        }

        $data = trim((string) $valor);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
            return null;
        }

        [$ano, $mes, $dia] = array_map('intval', explode('-', $data));

        return checkdate($mes, $dia, $ano) ? $data : null;
    }
}
