<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteInfoSimplesBase;
use App\Services\Consultas\PortalTransparencia\EndpointCgu;

/** Pagamentos do Garantia-Safra por CPF ou NIS, com mês de referência, município, UF e valor. */
class GarantiaSafraFonte extends FonteInfoSimplesBase implements FonteSemComprovanteDaOrigem
{
    public const COLUNAS = [
        'mes_referencia' => 'Mês de referência',
        'municipio' => 'Município',
        'uf' => 'UF',
        'valor' => 'Valor',
        'situacao' => 'Situação',
    ];

    public function chave(): string
    {
        return 'garantia_safra';
    }

    public function slug(): string
    {
        return EndpointCgu::GARANTIA_SAFRA->value;
    }

    public function provider(): string
    {
        return 'portal_transparencia';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.garantia_safra', 1.00);
    }

    public function pronta(): bool
    {
        return $this->validadaParaPublico()
            && filled(config('consultas.providers.portal_transparencia.api_key'));
    }

    public function aceitaPessoa(): array
    {
        return ['PF'];
    }

    public function params(array $alvo): array
    {
        $porNis = filled($alvo['nis'] ?? null);
        $codigo = $porNis ? $alvo['nis'] : ($alvo['cpf'] ?? $alvo['documento'] ?? '');

        return [
            'codigo' => preg_replace('/\D/', '', (string) $codigo),
            '_tipo_documento' => $porNis ? 'NIS' : 'CPF',
        ];
    }

    public function colunasComprovante(): array
    {
        return self::COLUNAS;
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'nao_aplicavel') {
            return $this->blocoIndisponivel($raw);
        }

        if ($status === 'nao_encontrado' && ($raw['data'] ?? null) === []) {
            $tipo = ($raw['_tipo_documento'] ?? null) === 'NIS' ? 'NIS' : 'CPF';

            return $this->bloco([
                'status' => 'NAO_ENCONTRADO',
                'recebeu' => false,
                'total_registros' => 0,
                'valor_total' => 0.0,
                'registros' => [],
                'mensagem' => "Nenhum pagamento do Garantia-Safra encontrado para este {$tipo} no Portal da Transparência",
            ]);
        }

        $pagamentos = $raw['data'] ?? [];
        $completa = $raw['_relacao_completa'] ?? null;
        if ($status !== 'sucesso' || ! is_array($pagamentos) || $pagamentos === [] || ! is_bool($completa)) {
            return $this->indeterminado();
        }

        $centavos = 0;
        foreach ($pagamentos as $pagamento) {
            if (! is_numeric($pagamento['valor'] ?? null)) {
                return $this->indeterminado();
            }

            $centavos += (int) round($pagamento['valor'] * 100);
        }

        $quantidade = count($pagamentos);
        $mensagem = 'O Portal da Transparência registrou pagamentos do Garantia-Safra para esta pessoa.';
        if (! $completa) {
            $mensagem .= " A lista mostra os {$quantidade} primeiros.";
        }

        return $this->bloco([
            'status' => 'SUCESSO',
            'relacao_parcial' => ! $completa,
            'recebeu' => true,
            'total_registros' => $quantidade,
            'valor_total' => $centavos / 100.0,
            'registros' => $pagamentos,
            'mensagem' => $mensagem,
        ]);
    }

    private function indeterminado(): array
    {
        return $this->bloco([
            'status' => 'INDETERMINADO',
            'mensagem' => 'Não foi possível confirmar os pagamentos do Garantia-Safra no Portal da Transparência.',
        ]);
    }
}
