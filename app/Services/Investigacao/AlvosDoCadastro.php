<?php

namespace App\Services\Investigacao;

use App\Models\BemEncontrado;
use App\Models\Cliente;
use App\Models\Participante;
use App\Support\Documento;

/**
 * "Este documento é gente MINHA?" — a única resposta do sistema para essa pergunta.
 *
 * 🔴 **Existe para ser peça ÚNICA.** A pergunta é feita hoje em três telas — o canvas, o dossiê de
 * bens e o detalhe da consulta — e cada uma que reimplementasse o `where` teria a chance de
 * discordar das outras sobre a mesma pessoa. As duas regras que não podem divergir são:
 *
 * 1. **escopo de CONTA**, sempre no `WHERE`. Filtrar depois faz o cadastro de um usuário acender
 *    no quadro de outro, que é vazamento, não bug de tela;
 * 2. **cliente vence participante** quando o mesmo documento está nos dois. É o cadastro que o
 *    usuário mantém, e a invariante do sistema é que um documento seja um OU outro.
 *
 * Devolve o mínimo que identifica — tipo, id, nome, empresa própria. Quem precisa de mais
 * (contato local, endereço) decora por cima: {@see GrafoService::alvosPorDocumento()} faz isso
 * para o canvas, e é a única que precisa.
 */
final class AlvosDoCadastro
{
    /**
     * @param  list<string>  $docs
     * @return array<string, array{tipo: string, id: int, nome: string, empresa_propria: bool, modelo: Cliente|Participante}>
     */
    public function porDocumento(int $userId, array $docs): array
    {
        $docs = array_values(array_unique(array_filter(array_map(
            fn ($d) => Documento::normalizar((string) $d) ?: null,
            $docs,
        ))));

        if ($docs === [] || $userId <= 0) {
            return [];
        }

        $mapa = [];

        foreach (Participante::where('user_id', $userId)
            ->whereRaw($this->inDocumentos('participantes.documento', $docs), $docs)
            ->get() as $p) {
            $doc = $this->digitos((string) $p->documento);
            $mapa[$doc] ??= [
                'tipo' => BemEncontrado::ALVO_PARTICIPANTE,
                'id' => (int) $p->id,
                'nome' => (string) ($p->razao_social ?: $doc),
                // Participante nunca é a empresa do próprio usuário — a flag mora em `clientes`.
                'empresa_propria' => false,
                'modelo' => $p,
            ];
        }

        // Cliente vence participante quando o mesmo documento aparece nos dois (ver o docblock).
        foreach (Cliente::where('user_id', $userId)
            ->whereRaw($this->inDocumentos('clientes.documento', $docs), $docs)
            ->get() as $c) {
            $doc = $this->digitos((string) $c->documento);
            $mapa[$doc] = [
                'tipo' => BemEncontrado::ALVO_CLIENTE,
                'id' => (int) $c->id,
                // Cliente PF guarda o nome civil em `nome`; `razao_social` é de PJ. A precedência
                // genérica mantinha no card uma razão legada mesmo depois de o usuário confirmar o
                // nome completo na ficha PF.
                'nome' => $c->nomeExibicao() ?: $doc,
                // 🔴 O cruzamento mais forte que existe: o documento é a EMPRESA DO PRÓPRIO
                // USUÁRIO. Sem a flag, a tela escreveria "seu cliente" sobre a única linha do
                // cadastro que não é cliente coisa nenhuma.
                'empresa_propria' => (bool) $c->is_empresa_propria,
                'modelo' => $c,
            ];
        }

        return $mapa;
    }

    /**
     * Comparação por DÍGITOS, feita no banco.
     *
     * O cadastro guarda documento formatado, com ponto e traço, e a origem devolve cru. Comparar
     * as strings como estão perde o cliente que o usuário digitou com máscara — que é a maioria.
     *
     * @param  list<string>  $docs
     */
    private function inDocumentos(string $coluna, array $docs): string
    {
        $placeholders = implode(',', array_fill(0, count($docs), '?'));

        return "regexp_replace(coalesce({$coluna}, ''), '\\D', '', 'g') in ({$placeholders})";
    }

    private function digitos(string $valor): string
    {
        return Documento::normalizar($valor) ?? '';
    }
}
