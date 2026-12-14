<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\Concerns\UsaListaPublicaLocal;
use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/** Cadastro de empregadores submetendo trabalhadores a condições análogas à escravidão. */
class SitTrabalhoEscravoFonte extends FonteListaInfoSimples
{
    use UsaListaPublicaLocal;

    public function chave(): string
    {
        return 'sit_trabalho_escravo';
    }

    public function slug(): string
    {
        return 'sit/trabalho-escravo';
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.sit_trabalho_escravo', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['registros'];
    }

    /**
     * Contrato do painel InfoSimples, recebido em 2026-07-26 (sem chamada externa):
     * - alvo: `cnpj` ou `cpf`;
     * - cada item de `data[]` é um registro da lista, sem wrapper intermediário;
     * - 611: origem incompleta; 612: nenhum registro; ambos billable no exemplo;
     * - comprovante pode aparecer em data[].site_receipt ou site_receipts[].
     *
     * O preço "0.2" é exemplo histórico do painel, não custo vigente confirmado; a cobrança
     * interna continua no stub configurável de R$ 1,00 até smoke autorizado.
     * Smoke positivo de 2026-07-27: CNPJ publicado no cadastro oficial do MTE retornou 200,
     * billable=true, price=0.2, data_count=1 e comprovante PDF; mapping resultou em Positiva.
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status !== 'sucesso') {
            return parent::normalizar($raw, $status);
        }

        $registros = array_values(array_filter(
            (array) ($raw['data'] ?? []),
            fn ($registro) => is_array($registro),
        ));

        $adaptado = $raw;
        $adaptado['data'] = [[
            'registros' => $registros,
            'total' => is_numeric($raw['data_count'] ?? null)
                ? (int) $raw['data_count']
                : count($registros),
            'site_receipt' => $this->primeiroComprovanteDosRegistros($registros),
        ]];

        return parent::normalizar($adaptado, $status);
    }

    protected function camposResumo(): array
    {
        return [
            'ano_acao',
            'cnae',
            'cnpj',
            'cpf',
            'decisao_data',
            'estabelecimento',
            'inclusao_data',
            'lista_data',
            'nome',
            // Só na base local: o texto da nota de rodapé de quem entrou por ordem judicial.
            'observacao',
            'site_origem',
            'trabalhadores_envolvidos',
            'uf',
        ];
    }

    private function primeiroComprovanteDosRegistros(array $registros): ?string
    {
        foreach ($registros as $registro) {
            $url = $registro['site_receipt'] ?? null;
            if (is_string($url) && trim($url) !== '') {
                return trim($url);
            }
        }

        return null;
    }
}
