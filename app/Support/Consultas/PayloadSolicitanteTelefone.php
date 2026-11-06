<?php

namespace App\Support\Consultas;

/**
 * Na busca direta por telefone a LINHA troca de dono no fim: o alvo que pediu a consulta é o
 * SOLICITANTE, e o titular que o telefone revelou é quem passa a ocupar o resultado
 * (`ConcluirTelefoneDireto`). O cadastro grátis, porém, rodou no solicitante, porque
 * `CatalogoFontesAvulsas::fontesExecutaveisPara()` o injeta em TODO alvo PJ.
 *
 * ⚠️ E ele não alimenta nada aqui: `TitularTelefoneFonte::params()` manda à origem apenas
 * `argumento` (o telefone). A UF, o município e o logradouro do solicitante só ficavam no
 * `_alvo_contexto` porque o allowlist do `PersistenciaCnpj` os guarda para o "consultar
 * novamente" — nunca foram insumo do pedido. Medido em 2026-11-06: nesta seleção o cadastral é
 * chamada à toa, e o certo é o motor DISPENSÁ-LO (ver `dispensaCadastral()`). Enquanto ele roda,
 * esta quarentena é que impede o resultado de descrever a empresa errada.
 *
 * 🔴 Esse payload tem de sair do nível de cima junto com a identidade antiga.
 * `ResultadoDetalhePresenter::blocoCadastro()` abre o card só de ver `razao_social`,
 * `situacao_cadastral`, `cnaes` ou `qsa`, e `HistoricoConsultaPresenter` rotula a linha com
 * `razao_social` do payload: no lote #1081 (2026-11-06) a situação cadastral ATIVA, o QSA de 212
 * sócios, o regime Lucro Real e o endereço em Ribeirão Preto do CNPJ do próprio escritório
 * apareceram como se fossem do CPF da pessoa que atendeu o telefone — quatro de quatro lotes
 * `telefone_direto` da base estavam assim.
 *
 * O dado não é apagado: vira `_solicitacao_telefone.cadastro`, que é o que ele sempre foi — a
 * identificação de quem pediu. Não há nova chamada à origem nem cobrança envolvida.
 */
final class PayloadSolicitanteTelefone
{
    /** A única fonte que o usuário comprou neste lote; o resto do nível de cima é do solicitante. */
    public const FONTE_DO_TITULAR = 'titular_telefone';

    /**
     * @param  array<string, mixed>  $dados  `resultado_dados` já com `_solicitacao_telefone` posto
     * @return array<string, mixed>
     */
    public static function quarentenar(array $dados): array
    {
        $solicitacao = is_array($dados['_solicitacao_telefone'] ?? null) ? $dados['_solicitacao_telefone'] : [];

        // Metadado começa com `_` e fica (`chavesPersistidas()` já conta com isso); `titular_telefone`
        // é a entrega da linha. Todo outro bloco de nível de cima veio de fonte executada no
        // solicitante — hoje o `cadastro`, amanhã qualquer outra que a rede anexe antes dele.
        $cadastro = [];
        foreach ($dados as $chave => $valor) {
            $chave = (string) $chave;
            if ($chave === self::FONTE_DO_TITULAR || $chave === 'consultas_realizadas' || str_starts_with($chave, '_')) {
                continue;
            }
            $cadastro[$chave] = $valor;
            unset($dados[$chave]);
        }
        if ($cadastro !== []) {
            $solicitacao['cadastro'] = array_replace((array) ($solicitacao['cadastro'] ?? []), $cadastro);
        }

        // A trilha de execução acompanha o payload: sem isto a tela segue anunciando a fonte
        // "Situação Cadastral e Análise Fiscal" entregue para este CPF, e o histórico a conta como
        // fonte analisada (`estadosPorLotes` lê `_fontes_meta` e `consultas_realizadas`).
        $meta = is_array($dados['_fontes_meta'] ?? null) ? $dados['_fontes_meta'] : [];
        $metaDoSolicitante = array_diff_key($meta, array_flip([self::FONTE_DO_TITULAR]));
        if ($metaDoSolicitante !== []) {
            $solicitacao['fontes_meta'] = array_replace((array) ($solicitacao['fontes_meta'] ?? []), $metaDoSolicitante);
            $dados['_fontes_meta'] = array_intersect_key($meta, array_flip([self::FONTE_DO_TITULAR]));
        }

        $rede = is_array($dados['_rede_execucao'] ?? null) ? $dados['_rede_execucao'] : [];
        if (is_array($rede['fontes'] ?? null)) {
            $rede['fontes'] = array_values(array_filter(
                $rede['fontes'],
                fn ($fonte) => is_array($fonte) && ($fonte['chave'] ?? null) === self::FONTE_DO_TITULAR,
            ));
            $dados['_rede_execucao'] = $rede;
        }

        $realizadas = array_values(array_intersect(
            array_filter((array) ($dados['consultas_realizadas'] ?? []), 'is_string'),
            [self::FONTE_DO_TITULAR],
        ));
        $dados['consultas_realizadas'] = $realizadas !== [] ? $realizadas : [self::FONTE_DO_TITULAR];

        $dados['_solicitacao_telefone'] = $solicitacao;

        return $dados;
    }
}
