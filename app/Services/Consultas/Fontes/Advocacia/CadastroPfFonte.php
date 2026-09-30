<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteInfoSimplesBase;
use App\Support\Cpf;

/**
 * Receita Federal / CPF. A própria resposta já contém a situação cadastral da PF; não duplicar
 * cobrança com `receita-federal/situacao`, que exige autenticação GOV.BR/certificado A1.
 */
class CadastroPfFonte extends FonteInfoSimplesBase
{
    public function chave(): string
    {
        return 'cadastro_pf';
    }

    public function slug(): string
    {
        return 'receita-federal/cpf';
    }

    /**
     * De quem o dado vem: `infosimples` (default) ou `rpa_cadastro_pf` (robô próprio). Molde do
     * `CrfFgtsFonte` — mesma chave `cadastro_pf`, mesmo veredito, reversível por env.
     */
    public function provider(): string
    {
        return (string) config('consultas.cadastro_pf_provider', 'infosimples');
    }

    /**
     * O gate segue o provider ativo. No ramo do robô, depender do token da InfoSimples seria tirar a
     * fonte da venda por um fornecedor que ela não usa (lição da CNDT/CRF) — aqui basta o RPA
     * configurado; nó sem rota/proxy devolve falha na primeira consulta e o breaker cuida do resto.
     *
     * A grafia dos params InfoSimples (`cpf`, `birthdate`) foi INFERIDA — fica atrás de
     * `validadaParaPublico()` (gate de smoke) nos dois caminhos.
     */
    public function pronta(): bool
    {
        if ($this->provider() === 'rpa_cadastro_pf') {
            return app(\App\Services\Rpa\RpaClient::class)->configurado() && $this->validadaParaPublico();
        }

        return parent::pronta() && $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        return ['PF'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cadastro_pf', 0.20);
    }

    public function params(array $alvo): array
    {
        return [
            'cpf' => Cpf::digitos($alvo['cpf'] ?? $alvo['documento'] ?? ''),
            'birthdate' => trim((string) ($alvo['birthdate'] ?? '')),
        ];
    }

    public function aplicavelPara(array $alvo): bool
    {
        return Cpf::valido($alvo['cpf'] ?? $alvo['documento'] ?? null)
            && $this->dataIsoValida((string) ($alvo['birthdate'] ?? ''));
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'CPF válido e data de nascimento são obrigatórios para consultar a Receita Federal.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            $data = (array) ($raw['data'][0] ?? []);
            // A Receita devolve ano_obito=0 para vivo (não null). `filled(0)` é true, então o
            // óbito precisa ser aferido por > 0 — smoke real (CPF vivo) marcava "falecido: true".
            $anoObito = (int) ($data['normalizado_ano_obito'] ?? $data['ano_obito'] ?? 0);
            $falecido = $anoObito > 0;

            return $this->bloco([
                'status' => $data['situacao_cadastral'] ?? null,
                'situacao_cadastral' => $data['situacao_cadastral'] ?? null,
                'cpf' => $data['normalizado_cpf'] ?? $data['cpf'] ?? null,
                'nome' => $data['nome'] ?? null,
                'nome_civil' => $data['nome_civil'] ?? null,
                'nome_social' => $data['nome_social'] ?? null,
                'data_nascimento' => $data['normalizado_data_nascimento'] ?? $data['data_nascimento'] ?? null,
                'data_inscricao' => $data['normalizado_data_inscricao'] ?? $data['data_inscricao'] ?? null,
                'ano_obito' => $anoObito > 0 ? $anoObito : null,
                'falecido' => $falecido,
                'consulta_em' => $data['normalizado_consulta_datahora'] ?? $data['consulta_datahora'] ?? null,
                // `consulta_comprovante` é o CÓDIGO DE CONTROLE da RFB (ex. "E585.4854.06FF.7A8F"),
                // não uma URL. Quando ele vencia o `site_receipt` em `comprovante`, o link do PDF
                // era descartado: o arquivador tentava baixar a string e falhava, o presenter
                // rejeitava no `urlValida()` e a consulta paga ficava SEM documento (lote 276).
                'certidao_codigo' => $data['consulta_comprovante'] ?? null,
                'comprovante' => $this->comprovanteDe($raw),
            ]);
        }

        if ($status === 'indeterminado') {
            return $this->bloco(['status' => 'INDETERMINADO', 'mensagem' => $this->mensagem($raw)]);
        }

        if ($status === 'nao_encontrado') {
            return $this->bloco(['status' => 'NAO_ENCONTRADO', 'mensagem' => $this->mensagem($raw)]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([]),
            ]);
        }

        return [];
    }

    private function dataIsoValida(string $data): bool
    {
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $data);

        return $dt !== false && $dt->format('Y-m-d') === $data && $dt <= new \DateTimeImmutable('today');
    }
}
