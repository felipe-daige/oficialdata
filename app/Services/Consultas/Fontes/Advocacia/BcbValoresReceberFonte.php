<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteComprovanteFicha;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteInfoSimplesBase;
use DateTimeInterface;

/**
 * Banco Central — existência de valores a receber, por CPF ou CNPJ.
 *
 * 🔴 **A origem só devolve documento no "sem valores".** O `612` chega com `site_receipts`, e o `200`
 * com valores chega com `site_receipt: null` e `site_receipts: []` — medido em smoke pago em
 * 2026-09-13 sobre o CPF do lote 628, o primeiro positivo da base. Por isso a fonte declara
 * `FonteSemComprovanteDaOrigem`: o job só gera o comprovante nosso quando não há recibo da origem,
 * então o `612` continua saindo com o documento da InfoSimples e o achado ganha o nosso.
 *
 * **Dois caminhos, trocados por env sem deploy** (`CONSULTAS_BCB_VALORES_RECEBER_PROVIDER`):
 * - `infosimples` (default): a revenda, R$ 0,15 por chamada.
 * - `bcb_svr`: a consulta pública do SVR, com o captcha resolvido pelo 2Captcha (custo nosso de
 *   centavos), mesmo envelope (`BcbSvrProvider`). Sem documento da origem nos DOIS desfechos — o
 *   comprovante passa a ser sempre o nosso. Recon: docs/provedores/banco-central/bcb-valores-receber.md.
 */
class BcbValoresReceberFonte extends FonteInfoSimplesBase implements FonteComprovanteFicha, FonteSemComprovanteDaOrigem
{
    public function chave(): string
    {
        return 'bcb_valores_receber';
    }

    public function slug(): string
    {
        return 'bcb/valores-receber';
    }

    public function provider(): string
    {
        return (string) config('consultas.bcb_valores_receber_provider', 'infosimples');
    }

    /** No caminho próprio o que se exige é a chave do 2Captcha, não o token da revenda. */
    public function pronta(): bool
    {
        if ($this->provider() === 'bcb_svr') {
            return $this->validadaParaPublico()
                && trim((string) config('services.twocaptcha.key', '')) !== '';
        }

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

    /** A origem responde um fato, não uma relação: não há tabela para imprimir. */
    public function colunasComprovante(): array
    {
        return [];
    }

    public function fichasComprovante(array $bloco): array
    {
        $possui = $bloco['possui_valores_receber'] ?? null;

        return [[
            'titulo' => 'Sistema de Valores a Receber (SVR)',
            'itens' => [
                [
                    'rotulo' => 'Possui valores a receber',
                    'valor' => $possui === null ? '' : ($possui ? 'Sim' : 'Não'),
                    // O limite da resposta vai colado no "Sim": sem ele o leitor presume que o
                    // documento traz quanto é e de qual banco, e ele não traz.
                    'nota' => 'O Banco Central informa apenas se existem valores. Saldo, instituição '
                        .'e resgate só aparecem no SVR, acessado pelo próprio titular com conta gov.br.',
                ],
            ],
        ]];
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
