<?php

namespace App\Services\Consultas\Fontes;

use App\Services\Consultas\Fontes\Concerns\CredencialGovBr;
use App\Support\Uf;

class SintegraFonte extends FonteInfoSimplesBase
{
    use CredencialGovBr;

    public function chave(): string
    {
        return 'sintegra';
    }

    public function slug(): string
    {
        return 'sintegra/unificada';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.sintegra', 1.00);
    }

    /**
     * O endpoint unificado consegue descobrir o domicílio sem `uf`, mas isso deixaria uma chamada
     * paga decidir silenciosamente qual cadastro estadual consultar. O produto exige a UF oficial
     * da sede antes de habilitar a fonte e recusa entidade domiciliada no exterior, que não é
     * contribuinte de um cadastro estadual brasileiro de ICMS.
     */
    public function aplicavelPara(array $alvo): bool
    {
        if (($alvo['domiciliada_exterior'] ?? false)
            || ! Uf::valida(is_string($alvo['uf'] ?? null) ? $alvo['uf'] : null)) {
            return false;
        }

        // 🔴 UF que exige LOGIN GOV.BR só é consultável com a credencial em mãos. Medido em
        // 2026-09-23 (lotes 734/735, Betim/MG): sem ela a unificada devolve `606` FATURADO em
        // R$ 0,23. Sem credencial a fonte fica INDISPONÍVEL, que custa R$ 0.
        return ! ($this->exigeGovBr($alvo) && ! $this->temCredencialGovBr());
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if ($alvo['domiciliada_exterior'] ?? false) {
            return 'O SINTEGRA consulta cadastros estaduais brasileiros de ICMS. Esta entidade é '
                .'domiciliada no exterior, portanto não possui IE aplicável neste card. Nada foi cobrado.';
        }

        if ($this->exigeGovBr($alvo) && ! $this->temCredencialGovBr()) {
            $uf = strtoupper((string) $alvo['uf']);

            return "O SINTEGRA de {$uf} só responde com login GOV.BR do solicitante, e a credencial "
                .'de sistema não está configurada. Nada foi cobrado.';
        }

        return 'A consulta SINTEGRA precisa da UF oficial da sede, mas ela não foi identificada no '
            .'cadastro deste CNPJ. O card permanece bloqueado e nada foi cobrado.';
    }

    public function params(array $alvo): array
    {
        // O provedor aceita UF opcional, mas `aplicavelPara()` garante que a execução do produto
        // só chega aqui com uma UF brasileira previamente identificada.
        $params = parent::params($alvo);
        if (! empty($alvo['uf'])) {
            $params['uf'] = strtoupper((string) $alvo['uf']);
        }

        // Credencial só nas UFs MEDIDAS (`ufs_govbr`): param que a origem não espera nas outras
        // é arriscar quem já funciona para consertar uma.
        return $this->exigeGovBr($alvo) ? $params + $this->credencialGovBr() : $params;
    }

    /**
     * UF cujo SINTEGRA exige login GOV.BR — lista MEDIDA em `consultas.sintegra.ufs_govbr`, hoje
     * só MG. Mesmo desenho de `CndEstadualFonte::exigeGovBr()`.
     */
    private function exigeGovBr(array $alvo): bool
    {
        $uf = strtoupper((string) ($alvo['uf'] ?? ''));

        return $uf !== '' && in_array($uf, (array) config('consultas.sintegra.ufs_govbr', []), true);
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            $d = $raw['data'][0] ?? [];

            return $this->bloco([
                'uf' => $d['uf'] ?? null,
                'inscricao_estadual' => $d['inscricao_estadual'] ?? null,
                'situacao' => $d['situacao'] ?? ($d['situacao_cadastral'] ?? null),
                'data_situacao' => $d['data_situacao'] ?? null,
                'regime_apuracao' => $d['regime_apuracao'] ?? null,
                'atividade_economica' => $d['atividade_economica'] ?? null,
                'consulta_datahora' => $d['consulta_datahora'] ?? null,
                'comprovante' => $d['site_receipt'] ?? ($raw['site_receipts'][0] ?? null),
            ]);
        }

        if ($status === 'indeterminado') {
            return $this->bloco(['situacao' => 'INDETERMINADO', 'mensagem' => $this->mensagem($raw)]);
        }

        if ($status === 'nao_encontrado') {
            return $this->bloco(['situacao' => 'NAO_ENCONTRADA', 'mensagem' => $this->mensagem($raw)]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco(['situacao' => 'INDISPONIVEL', 'mensagem' => $raw['_motivo'] ?? $this->mensagem($raw) ?? 'Não consultado.']);
        }

        return [];
    }
}
