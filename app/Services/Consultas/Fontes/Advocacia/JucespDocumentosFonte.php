<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * JUCESP — RELAÇÃO DE DOCUMENTOS ARQUIVADOS (`junta-comercial/sp/lista-dcs`).
 *
 * Primeira metade do par que entrega o CONTRATO SOCIAL consolidado: esta lista os atos digitalizados
 * na Junta (constituição, alterações, consolidações), e a `jucesp_documento` baixa UM deles.
 *
 * 🔴 **Duas fontes, não um fan-out.** Cada download é uma chamada paga, e uma empresa antiga tem
 * dezenas de atos arquivados — buscar todos automaticamente cobraria uma dezena de vezes por um
 * pedido que era de um documento só. Mesmo desenho do par `sigef_parcelas`/`sigef_detalhes_parcela`
 * e da paginação sob demanda: a relação é barata, o documento é ação explícita do usuário.
 *
 * ⚠️ Fonte de DADO: relação de atos não tem veredito.
 */
class JucespDocumentosFonte extends JucespFonteBase
{
    /**
     * Campos de cada documento arquivado, medidos no smoke de 2026-09-08. `protocolo` é a chave
     * que endereça o download na fonte irmã — sem ele a relação não serve para nada.
     */
    private const CAMPOS_DOCUMENTO = ['sessao', 'registro', 'protocolo', 'descricao', 'digitalizacao'];

    /**
     * Teto de documentos guardados no resultado. O smoke devolveu **1.826 atos** para o Itaú — uma
     * relação inteira não cabe num card nem em `consulta_resultados` sem inchar a linha.
     * `total_documentos` continua dizendo a verdade sobre o tamanho real. Mesmo teto e mesmo
     * motivo do `MAX_ARQUIVAMENTOS` da ficha completa.
     */
    private const MAX_DOCUMENTOS = 60;

    public function chave(): string
    {
        return 'jucesp_documentos';
    }

    public function slug(): string
    {
        return 'junta-comercial/sp/lista-dcs';
    }

    /**
     * 🔴 **O NIRE é OBRIGATÓRIO na origem, e sem ele a chamada é `606` BILLABLE.** Medido no smoke
     * de 2026-09-08 (`60872504000123` só com CNPJ): R$ 0,28 cobrados para receber
     * `errors: ["NIRE deve ser informado"]`. Ao contrário da ficha e da certidão simplificada, que
     * aceitam CNPJ, esta origem endereça o ARQUIVO da empresa e só o faz pelo número de registro.
     *
     * Por isso o gate: alvo sem NIRE fica INDISPONÍVEL em vez de queimar chamada fadada — mesma
     * regra do município que exige inscrição municipal na CND. O NIRE vem da
     * `jucesp_simplificada` ou da `jucesp_completa`, que é o encadeamento natural do produto.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return strtoupper(trim((string) ($alvo['uf'] ?? ''))) === 'SP'
            && $this->nireDe($alvo) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        $uf = strtoupper(trim((string) ($alvo['uf'] ?? '')));

        if ($uf === '') {
            return 'Os documentos arquivados na JUCESP só existem para empresa registrada em São Paulo, e a '
                .'UF da sede não veio no cadastro deste CNPJ. Nada foi cobrado.';
        }

        if ($uf !== 'SP') {
            return 'A JUCESP guarda os atos de empresa registrada em SP — esta é de '.$uf.'. Nada foi cobrado.';
        }

        return 'A relação de documentos da JUCESP só é endereçável pelo NIRE, e este alvo ainda não tem o '
            .'número no cadastro. Consulte antes a Certidão Simplificada da JUCESP (ou a Ficha completa): '
            .'ela devolve o NIRE. Nada foi cobrado.';
    }

    private function nireDe(array $alvo): string
    {
        return (string) preg_replace('/\D/', '', (string) ($alvo['nire'] ?? ''));
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.jucesp_documentos', 1.00);
    }

    /**
     * 🔴 `resultados` — e NÃO `documentos`/`lista`/`dcs`, que foi o palpite da primeira versão. Com
     * as chaves erradas aqui, `temFicha()` dava falso e uma resposta `200` com 1.826 atos caía em
     * `semFicha()`: INDETERMINADO, com a mensagem de "empresa em fase de cadastramento", numa
     * consulta que tinha entregue tudo. Falha muda, e paga.
     */
    protected function camposDeFicha(): array
    {
        return ['resultados', 'total'];
    }

    protected function mapearSucesso(array $data): array
    {
        $documentos = $this->documentos($data);

        $identificadores = array_filter([
            'nome' => $data['razao_social'] ?? ($data['nome'] ?? null),
            'nire' => $data['nire'] ?? null,
            'cnpj' => $data['normalizado_cnpj'] ?? ($data['cnpj'] ?? null),
        ], fn ($v) => $v !== null && $v !== '');

        return array_filter([
            // `lista-dcs` responde só `resultados` + `total`: não repete quem é a empresa. Bloco
            // vazio vira caixa vazia no card, então ele só entra quando a origem o manda.
            'identificadores' => $identificadores,
            'dados' => array_filter([
                // O total é o da ORIGEM, não o do array truncado — dizer 60 onde há 1.826 faria o
                // parecerista concluir que a empresa mal tem histórico.
                'total_documentos' => $data['total'] ?? ($documentos === [] ? null : count($documentos)),
                'documentos_exibidos' => $documentos === [] ? null : count($documentos),
            ], fn ($v) => $v !== null),
            'documentos_arquivados' => $documentos,
        ], fn ($v) => $v !== []);
    }

    /**
     * Os atos mais RECENTES primeiro, que é o que a pergunta do produto pede: "última alteração e
     * consolidação do contrato social".
     *
     * 🔴 **A origem devolve em ordem cronológica CRESCENTE** — medido no smoke de 2026-09-08: os 4
     * primeiros dos 1.826 são a CONSTITUIÇÃO de 28/05/1948. A primeira versão desta classe cortava
     * os 60 do COMEÇO e entregava, num card pago, exatamente o oposto do que o cliente pediu — sem
     * erro nenhum aparecendo, porque 60 atos reais estavam lá.
     *
     * ⚠️ Ordem não é contrato, e por isso ela não é a única defesa: `sessao` viaja em cada item que
     * a tem, e `total_documentos` diz o tamanho real. Se a origem inverter, o card mostra datas
     * antigas em vez de mentir sobre a quantidade.
     *
     * @return list<array<string,mixed>>
     */
    private function documentos(array $data): array
    {
        $brutos = is_array($data['resultados'] ?? null) ? $data['resultados'] : [];

        $itens = [];
        foreach (array_reverse($brutos) as $bruto) {
            if (! is_array($bruto)) {
                continue;
            }

            $item = array_filter(
                array_intersect_key($bruto, array_flip(self::CAMPOS_DOCUMENTO)),
                fn ($v) => $v !== null && $v !== '',
            );

            if ($item !== []) {
                $itens[] = $item;
            }

            if (count($itens) >= self::MAX_DOCUMENTOS) {
                break;
            }
        }

        return $itens;
    }
}
