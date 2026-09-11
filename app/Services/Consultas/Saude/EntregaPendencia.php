<?php

namespace App\Services\Consultas\Saude;

use App\Services\Consultas\CaminhoDiretoResolver;

/**
 * "A pendência já foi entregue?" — lida sobre o `resultado_dados` do alvo.
 *
 * 🔴 Classe à parte, e não um método privado do `ReprocessarPendenciasCommand`, porque a resposta
 * decide DUAS coisas irreversíveis: o e-mail "Resultado disponível" e o encerramento definitivo da
 * pendência (que consome o valor retido como entregue, sem estorno). Regra dessa gravidade merece
 * teste direto, e não só por dentro de um comando que reexecuta o job inteiro.
 *
 * 🔴 A leitura é pelo PAR de caminhos, nunca por uma chave só. Um produto tem duas portas — a
 * vendida (`cnd_federal`, provedor) e a direta (`cnd_federal_direta`, robô) —, e o
 * {@see CaminhoDiretoResolver} pode escolher outra a cada tentativa. No lote 573 (2026-09-04) o
 * robô ficou em `retry` e a fonte paga entregou: quem lesse só a chave da direta seguraria uma
 * certidão já emitida, e quem lesse só a vendida numa falha do robô declararia entregue uma
 * certidão que a Receita nunca emitiu.
 */
class EntregaPendencia
{
    /** Status de `_fontes_meta` que são NÃO-ENTREGA, doa a quem doer o mapa de erros. */
    private const NAO_ENTREGA = ['retry', 'fatal'];

    /**
     * As duas chaves do mesmo produto: a vendida e a do caminho direto que a cobre. Fonte sem
     * caminho direto devolve só a si mesma.
     *
     * @return list<string>
     */
    public static function chavesDoPar(string $fonte): array
    {
        if (isset(CaminhoDiretoResolver::CAMINHOS_DIRETOS[$fonte])) {
            return [$fonte, CaminhoDiretoResolver::CAMINHOS_DIRETOS[$fonte]];
        }

        $vendida = array_search($fonte, CaminhoDiretoResolver::CAMINHOS_DIRETOS, true);

        return $vendida === false ? [$fonte] : [$vendida, $fonte];
    }

    /**
     * A chave sob a qual a pendência do produto vive — sempre a VENDIDA.
     *
     * Sem isto, o reteste que troca de caminho abre uma SEGUNDA pendência (a #23 do lote 573), que
     * a entrega da irmã nunca encerra: cada uma olha a própria chave, e a órfã segue retestando no
     * nó de RPA uma certidão que o cliente já recebeu.
     */
    public static function chaveDoProduto(string $fonte): string
    {
        $vendida = array_search($fonte, CaminhoDiretoResolver::CAMINHOS_DIRETOS, true);

        return $vendida === false ? $fonte : $vendida;
    }

    /**
     * @param  array<string, mixed>  $dados  o `resultado_dados` do alvo
     */
    public static function entregou(array $dados, string $fonte): bool
    {
        $erros = (array) ($dados['_fontes_erro'] ?? []);
        $meta = (array) ($dados['_fontes_meta'] ?? []);
        $chaves = self::chavesDoPar($fonte);

        // 1. Entrega positiva por QUALQUER porta manda — e vem ANTES do mapa de erros. No lote 573
        //    a `cnd_federal_direta` seguia em `_fontes_erro` (o robô nunca emitiu) enquanto a
        //    `cnd_federal` já tinha o PDF: olhar o erro primeiro seguraria uma certidão entregue.
        foreach ($chaves as $chave) {
            $status = ((array) ($meta[$chave] ?? []))['status'] ?? null;

            if ($status !== null && ! in_array($status, self::NAO_ENTREGA, true)) {
                return true;
            }
        }

        // 2. Nenhuma entregou, e alguma porta diz `retry`/`fatal`: é não-entrega, doa a quem doer o
        //    mapa de erros. É a tranca do lote 571 (2026-09-04), onde a `cnd_federal_direta` voltou
        //    `retry` sem gravar `_fontes_erro` — o bloco de tela não-vazio enganava a marcação — e o
        //    primeiro ciclo declarou entregue uma certidão que a Receita nunca emitiu.
        foreach ($chaves as $chave) {
            $status = ((array) ($meta[$chave] ?? []))['status'] ?? null;

            if (in_array($status, self::NAO_ENTREGA, true)) {
                return false;
            }
        }

        // 3. Erro registrado em qualquer porta, mesmo sem meta (linha antiga).
        foreach ($chaves as $chave) {
            if (array_key_exists($chave, $erros)) {
                return false;
            }
        }

        // 4. Sem meta e sem erro em porta nenhuma: linha antiga, ou fonte que o job nem chegou a
        //    executar neste ciclo. Mantém a leitura histórica do mapa de erros — ausência = entregue.
        return true;
    }
}
