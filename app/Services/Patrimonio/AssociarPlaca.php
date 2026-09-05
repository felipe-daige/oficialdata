<?php

namespace App\Services\Patrimonio;

use App\Models\BemEncontrado;
use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Support\Bem;
use App\Support\Documento;
use App\Support\Telegram\ComandoSkynet;
use RuntimeException;

/**
 * Liga uma PLACA a um alvo por decisão do usuário — inclusive quando ele não é o proprietário.
 *
 * 🔴 **Existe porque a base de veículos responde uma pergunta só: de quem é o registro hoje.**
 * O carro que o alvo dirige está no nome da mãe; o que ele vendeu no papel continua no nome dele;
 * o do laranja nunca esteve. Nada disso cabe em `proprietario`/`ex_proprietario`, e até 2026-09-04
 * não havia onde guardar — o achado morria no caderno do advogado e a tela seguia mostrando um
 * acervo que ele sabia estar incompleto.
 *
 * 🔴 **Declaração entra pelo degrau MAIS FRACO da escada:** `CONFIANCA_DECLARADO` (peso 1). Duas
 * consequências que não são detalhe:
 *
 * 1. o `rebaixaria` de {@see PatrimonioService::persistir()} deixa qualquer consulta paga futura
 *    PROMOVER a linha. O veredito da origem vence a opinião, sempre — e sem apagar a nota, porque
 *    o `array_merge` de `detalhes` preserva a chave `associacao_usuario`;
 * 2. a tela precisa dizer "Autodeclarado" ao lado. Bem `DECLARADO` numa lista de penhora sem selo
 *    é pedido de penhora de carro de terceiro, e quem paga o vexame é o advogado.
 *
 * 🔴 **Motivo obrigatório.** Associar é afirmar algo novo sobre uma pessoa que pode não ser o
 * alvo. Sem o motivo escrito o dossiê não se defende quando questionado, e a trilha (ator + data)
 * é o que separa diligência de invenção. A validação mora no controller; aqui o parâmetro é
 * `string`, não `?string`, para que nenhum outro chamador o torne opcional por descuido.
 *
 * Não cobra e não consulta origem. Comprar placa continua sendo tarefa do executor canônico.
 *
 * Spec: docs/superpowers/specs/2026-09-04-placa-cruzamento-e-associacao-design.md §2.2
 */
final class AssociarPlaca
{
    /**
     * O que o usuário pode declarar sobre um veículo.
     *
     * `proprietario` está aqui de propósito: ele pode ter lido o CRV, que é documento e a base
     * privada não é. `socio`/`administrador` não entram — não são vínculos de veículo, e
     * oferecê-los faria a tela aceitar uma frase que nenhuma leitura do dossiê saberia interpretar.
     */
    public const VINCULOS = [
        Bem::VINCULO_PROPRIETARIO,
        Bem::VINCULO_EX_PROPRIETARIO,
        Bem::VINCULO_USUFRUTUARIO,
        Bem::VINCULO_LOCADOR,
        Bem::VINCULO_DETENTOR,
        Bem::VINCULO_CREDOR,
        Bem::VINCULO_INDETERMINADO,
    ];

    public function associar(
        ?User $ator,
        Cliente|Participante $alvo,
        string $alvoTipo,
        string $placa,
        string $vinculo,
        string $nota,
    ): BemEncontrado {
        $placa = (string) ComandoSkynet::Placa->normalizar($placa);
        $documento = Documento::normalizar((string) ($alvo->documento ?? '')) ?? '';
        $userId = (int) ($alvo->user_id ?? 0);

        if ($placa === '' || $documento === '' || $userId === 0) {
            throw new RuntimeException('Placa ou alvo inválido para associação.');
        }

        if (! in_array($vinculo, self::VINCULOS, true)) {
            throw new RuntimeException('Vínculo fora do vocabulário de veículo: '.$vinculo);
        }

        $chave = [
            'user_id' => $userId,
            'alvo_tipo' => $alvoTipo,
            'alvo_documento' => $documento,
            'tipo' => Bem::TIPO_VEICULO,
            'identificador' => $placa,
        ];

        $existente = BemEncontrado::where($chave)->first();
        $detalhes = (array) ($existente->detalhes ?? []);

        // 🔴 O que a MESMA placa já rendeu em qualquer outra ficha desta conta: marca, ano, UF,
        // chassi. Sem isto o card associado nasce "Veículo · ABC1D23" e nada mais, mesmo com a
        // consulta já paga na ficha vizinha — dado comprado que a tela nova fingiria não ter.
        // A declaração e a classificação do vizinho NÃO vêm junto: são fatos daquela outra ficha.
        $vizinho = BemEncontrado::doUsuario($userId)
            ->where('tipo', Bem::TIPO_VEICULO)
            ->where('identificador', $placa)
            ->when($existente !== null, fn ($q) => $q->whereKeyNot($existente->getKey()))
            ->orderByDesc('consultado_em')
            ->first();

        if ($vizinho) {
            $detalhes = array_merge(
                array_diff_key((array) ($vizinho->detalhes ?? []), array_flip([
                    BemEncontrado::ASSOCIACAO_USUARIO,
                    BemEncontrado::CLASSIFICACAO_USUARIO,
                ])),
                $detalhes,
            );
        }

        $detalhes[BemEncontrado::ASSOCIACAO_USUARIO] = array_filter([
            'nota' => $nota,
            // O ATOR, nunca o dono da conta: em conta com equipe a trilha diria que foi o dono.
            'por_nome' => trim((string) ($ator->name ?? '')) ?: null,
            'por_id' => $ator->id ?? null,
            'em' => now()->toDateString(),
        ], fn ($v) => $v !== null);

        $valores = [
            'participante_id' => $alvo instanceof Participante ? $alvo->id : null,
            'cliente_id' => $alvo instanceof Cliente ? $alvo->id : null,
            'descricao' => $existente?->descricao ?? $vizinho?->descricao,
            'uf' => $existente?->uf ?? $vizinho?->uf,
            'municipio' => $existente?->municipio ?? $vizinho?->municipio,
            'detalhes' => $detalhes,
        ];

        // 🔴 Só a linha que NASCEU declarada muda de vínculo por clique. Depois que uma origem
        // respondeu, a opinião não rebaixa o veredito — mesma regra do `persistir()`, e é o que
        // impede um clique de transformar "ex-proprietário segundo o Detran" em "proprietário".
        if ($existente === null || $existente->ehAssociacaoManual()) {
            $valores['vinculo'] = $vinculo;
            $valores['confianca'] = Bem::CONFIANCA_DECLARADO;
            $valores['fonte'] = BemEncontrado::FONTE_ASSOCIACAO_USUARIO;
            $valores['consultado_em'] = now();
        }

        return BemEncontrado::updateOrCreate($chave, $valores);
    }

    /**
     * Desfaz a associação. Devolve `true` quando a LINHA foi apagada.
     *
     * 🔴 Linha que uma consulta paga já promoveu não some por clique: seria jogar fora dado
     * comprado, e o botão "desassociar" viraria uma armadilha de estorno impossível. Ali a
     * declaração é retirada de `detalhes` e o bem continua, com o veredito da origem.
     */
    public function desassociar(BemEncontrado $bem): bool
    {
        if ($bem->ehAssociacaoManual()) {
            $bem->delete();

            return true;
        }

        $detalhes = (array) ($bem->detalhes ?? []);

        if (! array_key_exists(BemEncontrado::ASSOCIACAO_USUARIO, $detalhes)) {
            return false;
        }

        unset($detalhes[BemEncontrado::ASSOCIACAO_USUARIO]);
        $bem->detalhes = $detalhes;
        $bem->save();

        return false;
    }
}
