<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/** Inquéritos civis do Ministério Público do Estado de São Paulo. */
class MpSpInqueritoCivilFonte extends FonteListaInfoSimples
{
    public function chave(): string
    {
        return 'mp_sp_inquerito_civil';
    }

    public function slug(): string
    {
        return 'mp/sp/inquerito-civil';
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
        return (float) config('consultas.fontes.mp_sp_inquerito_civil', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['procedimentos'];
    }

    /**
     * Contrato do painel InfoSimples, recebido em 2026-07-26 (sem chamada externa):
     * - origem: https://sis.mpsp.mp.br/consultaprocessual/inqueritos-civis/;
     * - busca: cpf, cnpj ou nome; nome_exato, pagina e numero_mp também são documentados;
     * - fluxo atual: somente cpf/cnpj do alvo e página padrão 1;
     * - 200: metadados e procedimentos[] em data[0];
     * - 611: origem incompleta; 612: nenhum registro; ambos billable no exemplo;
     * - comprovante: data[0].site_receipt e/ou site_receipts[].
     *
     * Não há paginação automática: cada página pode representar nova chamada paga e a política
     * ainda não foi definida. O preço "0.24" é exemplo do painel, não custo vigente confirmado;
     * a cobrança interna continua no stub configurável de R$ 1,00 até smoke autorizado.
     * Em 2026-07-27, dois números MP publicados pelo órgão e uma busca nominal documentada
     * retornaram 612 billable, price=0.24. Não variar grafia nem repetir sem alvo indexado conhecido.
     */
    protected function camposResumo(): array
    {
        return ['numero_mp', 'classe', 'unidade_administrativa', 'area', 'assuntos'];
    }

    protected function mapearSucesso(array $data): array
    {
        // Relação AUSENTE não é relação vazia — ver FonteListaInfoSimples::relacaoAusente().
        if (($ausente = $this->relacaoAusente($data, 'procedimentos', ['possui_inqueritos', 'quantidade', 'data_informacoes'])) !== null) {
            return $ausente;
        }

        $procedimentos = array_values(array_filter(
            (array) ($data['procedimentos'] ?? []),
            fn ($procedimento) => is_array($procedimento),
        ));
        $quantidade = is_numeric($data['quantidade'] ?? null)
            ? (int) $data['quantidade']
            : count($procedimentos);
        $possuiInqueritos = (bool) ($data['possui_inqueritos'] ?? false)
            || $quantidade > 0
            || $procedimentos !== [];

        return [
            'status' => $possuiInqueritos ? 'Positiva' : 'Negativa',
            'nada_consta' => ! $possuiInqueritos,
            'total_registros' => $quantidade,
            'registros' => array_map(
                fn (array $procedimento) => array_intersect_key($procedimento, array_flip($this->camposResumo())),
                array_slice($procedimentos, 0, $this->maxRegistros()),
            ),
            'data_informacoes' => $data['data_informacoes'] ?? null,
            'inquerito_civil' => $data['inquerito_civil'] ?? null,
            'possui_inqueritos' => $possuiInqueritos,
            'mensagem' => $possuiInqueritos
                ? "Constam {$quantidade} inquérito(s) civil(is) no MP-SP."
                : 'Nada consta na consulta de inquéritos civis do MP-SP.',
        ];
    }
}
