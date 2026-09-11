<?php

namespace App\Services\Consultas\Fontes\Concerns;

/**
 * A ponte do comprovante OFICIAL da família CGU (CEIS, CNEP, CEPIM, leniência, CEAF): o
 * `PortalTransparenciaProvider` imprime a página de detalhe da sanção no Portal da Transparência
 * pelo contêiner de RPA (`ComprovanteOficialCgu`) e a devolve no envelope sob `arquivo_rpa`; este
 * trait carrega essa chave até o bloco normalizado e a expõe ao `ProcessarConsultaJob`.
 *
 * 🔴 **Por que existe.** Enquanto estas fontes rodavam pela revenda, o cliente recebia o
 * `site_receipt` da InfoSimples — a página do portal, com data da consulta e origem dos dados. Ao
 * migrar para a API oficial da CGU o DADO melhorou e o PAPEL piorou: o comprovante virou um PDF
 * autorado por nós, sem validade. Com o `arquivo_rpa` no bloco, o job
 * (`method_exists($fonte, 'arquivoDoRpa')`) adota o arquivo do volume e ele VENCE o comprovante
 * sintético — é a peça da origem, não a nossa.
 *
 * `null` no ramo `infosimples` (lá o documento vem no `site_receipt`) e sempre que o print
 * best-effort não sai — aí a fonte fica com o comprovante sintético, que é a rede de segurança.
 *
 * 🔴 **Espelha a cópia manual que o `CeafFonte` carregava sozinho** (`docs/plataforma/camada-consultas/fontes-sancao-caminho-proprio.md`
 * §7.1, "as outras quatro herdam de graça"). A classe que usa este trait deve estender algo com
 * `normalizar()` — as cinco fontes da família estendem `FonteListaInfoSimples`.
 */
trait AdotaComprovanteOficialCgu
{
    /**
     * @param  array<string,mixed>  $raw  resposta CRUA do provider (o `arquivo_rpa` vem no topo do envelope)
     * @return array<string,mixed>
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $out = parent::normalizar($raw, $status);

        $arquivo = $raw['arquivo_rpa'] ?? null;

        if (is_string($arquivo) && trim($arquivo) !== '' && isset($out[$this->chave()])) {
            $out[$this->chave()]['arquivo_rpa'] = trim($arquivo);
        }

        return $out;
    }

    /**
     * Onde o contêiner de RPA deixou a página do Portal da Transparência impressa, relativo a
     * `storage/app` (começa em `rpa/`). O `ProcessarConsultaJob` adota o arquivo e o promove a
     * comprovante da consulta, no lugar do sintético.
     *
     * @param  array<string,mixed>  $bloco
     */
    public function arquivoDoRpa(array $bloco): ?string
    {
        return $bloco['arquivo_rpa'] ?? null;
    }
}
