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
        return [self::PROPRIA, self::CLIENTE, self::NOVO_CLIENTE];
    }

    public static function tituloCampo(): string
    {
        return 'Como guardar este documento';
    }

    /**
     * @return array<int, array{valor: string, titulo: string, ajuda: string}>
     */
    public static function opcoes(): array
    {
        return [
            [
                'valor' => self::PROPRIA,
                'titulo' => 'Parte relacionada à minha empresa',
                'ajuda' => 'Fornecedor, cliente ou contraparte da sua própria empresa.',
            ],
            [
                'valor' => self::CLIENTE,
                'titulo' => 'Parte relacionada a um cliente meu',
                'ajuda' => 'Arquiva sob um cliente que você gerencia.',
            ],
            [
                'valor' => self::NOVO_CLIENTE,
                'titulo' => 'Cadastrar como Cliente',
                'ajuda' => 'Empresa ou pessoa que você passa a gerenciar na carteira.',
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
