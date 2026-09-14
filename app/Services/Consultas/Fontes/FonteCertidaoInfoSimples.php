<?php

namespace App\Services\Consultas\Fontes;

/**
 * Base para certidões via InfoSimples (CND Federal, CNDT, CRF FGTS, CND Estadual...).
 * Trata o fluxo comum de não-sucesso (611→INDETERMINADO, 612→NAO_ENCONTRADA,
 * técnico→nada). Cada certidão só implementa `mapearSucesso()` (data[0]→bloco).
 */
abstract class FonteCertidaoInfoSimples extends FonteInfoSimplesBase implements \App\Services\Consultas\Contracts\FonteBloqueioReembolsavel, \App\Services\Consultas\Contracts\FonteEtapa2Processando
{
    /** Mapeia o data[0] da resposta de sucesso no bloco interno da certidão. */
    abstract protected function mapearSucesso(array $data): array;

    /**
     * Pronta pelo provedor OU porque o caminho DIRETO já entrega sozinho (2026-09-14).
     *
     * 🔴 **O fio solto que isto fecha.** Seis certidões já saíram da revenda em 2026-09-11/12 — o
     * protocolo e a conferência do SAJ são nossos, ~R$ 0,01 de captcha contra R$ 0,44 da
     * InfoSimples. Só que o CARD continuava dependendo dela: `pronta()` vinha de
     * `FonteInfoSimplesBase` e exigia `consultas.infosimples_ativo` + token. Medido em 2026-09-14,
     * tirando o token: as SEIS somem da vitrine com a nossa máquina intacta atrás. Caminho próprio
     * não era independência — era motor próprio com a tomada na parede do fornecedor.
     *
     * 🔴 **A condição é `protocoloPronto()`, nunca `pronta()` da direta**, e a diferença é o produto
     * inteiro: `pronta()` libera só a CONFERÊNCIA, que lê pedido já existente. Uma vendida de pé
     * sobre uma direta que só confere seria um card à venda incapaz de PEDIR a certidão ao tribunal.
     *
     * ⚠️ **E o gate é por PAR declarado, não por "tem caminho direto".** Quem responde é
     * `CaminhoDiretoResolver::diretaBastaSozinha()`, que só enxerga direta do tipo
     * `SajDistribuicaoDiretaFonteBase`. As outras do mapa cobrem PARTE da cobertura da vendida —
     * `cnd_municipal_direta` atende alguns municípios, `cnd_estadual_direta_mg` só MG — e para elas
     * a paga é o fallback de verdade, não um resto. Ligar esta porta para o mapa inteiro
     * prometeria, sem token, uma cobertura nacional que a direta não tem.
     *
     * A revenda segue registrada como saída de emergência: desligar a chave direta em
     * `advocacia.fontes_publicas_liberadas` faz `protocoloPronto()` cair, e a vendida volta a
     * depender do provedor — sem deploy.
     */
    public function pronta(): bool
    {
        return parent::pronta()
            || \App\Services\Consultas\CaminhoDiretoResolver::diretaBastaSozinha($this->chave());
    }

    /** Certidão emitida é documento vigente — vai para `certidoes` e para os alertas de prazo. */
    public function documentoComVigencia(): bool
    {
        return true;
    }

    /**
     * Status da certidão a partir do data[0]. Nem toda certidão traz `tipo` (ex: CNDT, CND
     * Estadual não trazem) — nesse caso deriva de `conseguiu_emitir_certidao_negativa`:
     * true → Negativa (regular), false → Positiva (com débitos).
     */
    protected function statusCertidao(array $data): ?string
    {
        $tipo = $data['tipo'] ?? $data['situacao'] ?? null;
        if ($tipo !== null && $tipo !== '') {
            return $tipo;
        }

        if (array_key_exists('conseguiu_emitir_certidao_negativa', $data)) {
            return $data['conseguiu_emitir_certidao_negativa'] ? 'Negativa' : 'Positiva';
        }

        return null;
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            $d0 = $raw['data'][0] ?? [];
            $dados = $this->mapearSucesso($d0);
            // Link do comprovante (PDF) da certidão emitida: InfoSimples devolve em site_receipt
            // (data[0]) ou site_receipts[] (top-level). mapearSucesso não o conhece — injeta aqui.
            $dados['comprovante'] ??= $this->comprovanteDe($raw);

            return $this->bloco($dados);
        }

        // 611: a fonte não emitiu por dados insuficientes — INDETERMINADO, nunca irregular.
        if ($status === 'indeterminado') {
            return $this->blocoFiltrado([
                'status' => 'INDETERMINADO',
                'mensagem' => $this->mensagem($raw),
                'comprovante' => $this->comprovanteDe($raw),
            ]);
        }

        if ($status === 'nao_encontrado') {
            return $this->blocoFiltrado([
                'status' => 'NAO_ENCONTRADA',
                'mensagem' => $this->mensagem($raw),
                'comprovante' => $this->comprovanteDe($raw),
            ]);
        }

        // Não consultado: ou a fonte não se aplica ao alvo (path aplicavelPara=false, que injeta
        // o _motivo específico — ex.: UF/cidade sem cobertura), ou o provider devolveu nao_aplicavel
        // sem motivo (ex.: bloqueio de allowlist). O fallback NÃO presume causa geográfica, pois
        // certidões nacionais (Federal/CNDT/FGTS) não têm recorte de UF/cidade.
        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? 'Certidão não consultada no provedor.',
            ]);
        }

        // retry/fatal/erro_participante: falha técnica/parâmetro — nada a persistir aqui
        // (a mensagem do erro vai p/ consulta_resultados.error_message pelo job).
        return [];
    }

    /**
     * A origem RECUSOU o pedido de forma reembolsável e definitiva no período: o TJRJ não emite
     * nova certidão do mesmo requerido/finalidade/comarca dentro de 30 dias (código 620 billable,
     * mas NADA é emitido e não há protocolo pra pollar). É diferente do 620 GOV.BR (autorização
     * pendente, retomável) — por isso não segue a política "620 não estorna": aqui não há o que
     * retomar, então o valor deve voltar. Detecta pela assinatura do errors[] e devolve um bloco
     * pronto (com o número da certidão anterior, que a própria mensagem informa), ou null.
     *
     * @return array<string,mixed>|null
     */
    public function blocoDedupReembolsavel(array $raw): ?array
    {
        $erros = implode(' ', array_map('strval', (array) ($raw['errors'] ?? [])));
        if (! preg_match('/n[ãa]o é poss[íi]vel solicitar novas certid[õo]es/iu', $erros)) {
            return null;
        }

        $numero = preg_match('/Número da Certid[ãa]o[^:]*:\s*([0-9.\-]+)/iu', $erros, $m) ? rtrim($m[1], '.') : null;
        $mensagem = 'Você já solicitou esta certidão há menos de 30 dias'
            .($numero ? " (nº {$numero})" : '')
            .'. O tribunal não emite outra no período — utilize a certidão anterior. O valor desta consulta foi estornado.';

        return $this->bloco([
            'status' => 'INDISPONIVEL',
            'mensagem' => $mensagem,
        ]);
    }

    /**
     * A etapa 2 (obter) devolveu um erro que na verdade significa "certidão AINDA em processamento
     * no tribunal" — reconferir mais tarde emite. É transitório, não determinístico: NÃO deve virar
     * falha terminal (senão o usuário paga e nunca recebe a certidão que vai emitir). Default false;
     * cada fonte reconhece a própria assinatura (ex.: TJRJ "Pré Análise"). Ver CertidaoPedidoService.
     */
    public function etapa2AindaProcessando(array $raw): bool
    {
        return false;
    }
}
