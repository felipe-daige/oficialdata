<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Incra\CcirFila;

/**
 * CCIR do Incra emitido direto na tela pública do SNCR, por robô próprio, R$ 0 de provedor (25/12/2026).
 * É o caminho direto da {@see SncrCcirFonte}, que saía pela revenda.
 *
 * 🔴 **Um produto, dois caminhos**, como a `nirf_imovel`: o lote vende `sncr_ccir` e o
 * `CaminhoDiretoResolver` troca a instância por esta quando ela está liberada e o atendente está vivo.
 * Herda a ENTRADA da vendida (código do imóvel no SNCR, UF e município da sede, e o titular com a
 * natureza jurídica da Receita quando é PJ), o mapeamento e o preço do produto.
 *
 * O que o caminho próprio entrega a mais: as matrículas já separadas (a revenda juntava as colunas por
 * espaço e perdia o alinhamento em cartório de nome composto), o CIB e o CAR vinculados, as observações do
 * certificado e o PDF oficial do Incra como comprovante.
 * Doc: docs/provedores/incra/ccir.md.
 */
class SncrCcirDiretaFonte extends SncrCcirFonte
{
    public function __construct(private ?CcirFila $fila = null) {}

    private function fila(): CcirFila
    {
        return $this->fila ??= app(CcirFila::class);
    }

    public function chave(): string
    {
        return 'sncr_ccir_direta';
    }

    public function provider(): string
    {
        return 'incra_ccir';
    }

    public function slug(): string
    {
        return 'incra/ccir-emissao';
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /** Preço do PRODUTO vendido (`sncr_ccir`, mesma env): o cliente compra o CCIR, não o caminho. */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.sncr_ccir_direta', 1.00);
    }

    /**
     * Liberação de produto e o atendente VIVO. Sem a chave em `advocacia.fontes_publicas_liberadas` a troca
     * não acontece; tirar de lá é a saída de emergência sem deploy.
     */
    public function pronta(): bool
    {
        return in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true)
            && $this->fila()->atendenteVivo();
    }

    protected function mapearSucesso(array $data): array
    {
        $saida = parent::mapearSucesso($data);
        $imovel = (array) ($data['dados_imovel_rural'] ?? []);
        $vinculo = (array) ($data['vinculacoes'] ?? []);

        $saida['dados'] = array_filter([
            ...$saida['dados'],
            'exercicio' => $data['exercicio'] ?? null,
            'area_registrada_ha' => $imovel['area_registrada'] ?? null,
            'area_posse_justo_titulo_ha' => $imovel['area_posse_justo_titulo'] ?? null,
            'area_posse_simples_ocupacao_ha' => $imovel['area_posse_simples_ocupacao'] ?? null,
            'area_medida_ha' => $imovel['area_medida'] ?? null,
            'cib_vinculado' => $vinculo['cib'] ?? null,
            'car_vinculado' => $vinculo['car'] ?? null,
            'registros' => ($data['_registros'] ?? []) !== [] ? $data['_registros'] : ($saida['dados']['registros'] ?? null),
            'observacoes' => ($data['observacoes'] ?? []) !== [] ? $data['observacoes'] : null,
        ], fn ($valor) => $valor !== null && $valor !== '');
        if (filled($data['arquivo_rpa'] ?? null)) {
            $saida['arquivo_rpa'] = trim((string) $data['arquivo_rpa']);
        }
        $saida['documentos'] = [];

        return $saida;
    }

    /** Onde o atendente deixou o PDF, relativo a `storage/app` (começa em `rpa/`). O job adota como comprovante. */
    public function arquivoDoRpa(array $bloco): ?string
    {
        return $bloco['arquivo_rpa'] ?? null;
    }
}
