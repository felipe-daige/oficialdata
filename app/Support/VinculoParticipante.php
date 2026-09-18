<?php

namespace App\Support;

use App\Models\User;

/**
 * Fonte única do vínculo de um participante com um cliente.
 *
 * Existe porque as quatro portas de entrada de CPF/CNPJ (form de participante, form de cliente,
 * modal de consulta e modal de processos) faziam a mesma pergunta com textos escritos à mão —
 * `/app/consultas` dizia "Só consultar (guardar no meu histórico)" e `/app/processos` dizia "Parte
 * relacionada à minha empresa" para o MESMO valor `propria`, semânticas opostas.
 *
 * Participante existe no CONTEXTO de um cliente; cliente existe no contexto do usuário (é o
 * `user_id`). Por isso só participante tem dono — ver docs/plataforma/identidade/README.md.
 */
final class VinculoParticipante
{
    /** Participante da empresa do próprio usuário. */
    public const PROPRIA = 'propria';

    /** Participante de um cliente da carteira. */
    public const CLIENTE = 'cliente';

    /** O documento não é participante: vira Cliente. */
    public const NOVO_CLIENTE = 'novo_cliente';

    /**
     * @return array<int, string>
     */
    public static function valores(): array
    {
        // Mesma ordem de `opcoes()` — a das telas, com `padrao()` à frente.
        return [self::NOVO_CLIENTE, self::PROPRIA, self::CLIENTE];
    }

    public static function tituloCampo(): string
    {
        return 'Como guardar este documento';
    }

    /**
     * Opção que já nasce marcada em TODA superfície que faz esta pergunta.
     *
     * 🔴 A ordem de `opcoes()` e esta escolha andam juntas: quem chega a este campo veio digitar um
     * documento para consultar, e o desfecho normal é passar a acompanhar esse documento — não
     * arquivá-lo como contraparte de outra pessoa. Deixar a pergunta em branco empurrava a decisão
     * para quem ainda não tem vocabulário para ela, e travava o botão de confirmar sem dizer por quê.
     *
     * Não confundir com o select de QUAL cliente é o dono (`monitoramento/novo-participante`), que
     * segue deliberadamente sem pré-seleção: ali errar arquiva dado pago no lugar errado, e a lista
     * é do usuário, não um vocabulário fechado de três itens.
     */
    public static function padrao(): string
    {
        return self::NOVO_CLIENTE;
    }

    /**
     * As três opções, na ORDEM em que toda tela deve mostrá-las — `padrao()` primeiro.
     *
     * Os títulos começam com o verbo ("Salvar como…") de propósito: a pergunta é o que FAZER com o
     * documento, e o rótulo antigo ("Parte relacionada à minha empresa") descrevia um conceito do
     * nosso modelo de dados, que o usuário não tem obrigação de conhecer.
     *
     * @return array<int, array{valor: string, titulo: string, ajuda: string}>
     */
    public static function opcoes(): array
    {
        return [
            [
                'valor' => self::NOVO_CLIENTE,
                'titulo' => 'Salvar como Cliente',
                'ajuda' => 'Você passa a gerenciar essa empresa ou pessoa: ela entra na sua carteira e ganha ficha, dashboard e monitoramento próprios.',
            ],
            [
                'valor' => self::PROPRIA,
                'titulo' => 'Salvar como parte relacionada à minha empresa',
                'ajuda' => 'Fornecedor, cliente ou contraparte da sua própria empresa. Fica guardado sob ela, sem virar cliente da carteira.',
            ],
            [
                'valor' => self::CLIENTE,
                'titulo' => 'Salvar como parte relacionada a um cliente meu',
                'ajuda' => 'Fica guardado sob um cliente que você já gerencia — escolha qual logo abaixo.',
            ],
        ];
    }

    public static function regraValidacao(): string
    {
        return 'in:'.implode(',', self::valores());
    }

    /**
     * Dono padrão de um participante criado por decisão de CÓDIGO (importação, lote, automação),
     * onde não há usuário escolhendo. Nunca chuta um cliente qualquer: sem empresa própria,
     * devolve null e quem chamou decide se recusa.
     */
    public static function donoPadrao(User $user): ?int
    {
        return $user->empresaPropria()?->id;
    }
}
