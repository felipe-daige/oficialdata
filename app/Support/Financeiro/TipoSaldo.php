<?php

namespace App\Support\Financeiro;

/**
 * Vocabulário do ledger de saldo (`credit_transactions.type`).
 *
 * Fonte ÚNICA do rótulo, da cor e do produto de cada linha do extrato. Antes cada tela mantinha
 * o próprio mapa: `/app/saldo` conhecia 5 tipos (e imprimia `Consulta_lote` no resto) e
 * `/app/faixa-comercial` nem lia o ledger. Tipo novo entra AQUI e as duas telas passam a
 * entendê-lo.
 *
 * `natureza` separa o que é consumo do que é entrada — a pergunta "para onde foi meu saldo" só
 * fecha se estorno não contar como gasto e recarga não contar como consumo.
 *
 * - `entrada`   — dinheiro que entrou (compra, bônus, saldo do plano)
 * - `consumo`   — uso de produto (o que a página soma)
 * - `estorno`   — devolução de um consumo (abate o consumo do MESMO grupo)
 * - `expiracao` — saldo que venceu (saiu, mas não foi consumido: não vira "gasto com produto")
 * - `ajuste`    — lançamento manual do admin, para os dois lados
 */
final class TipoSaldo
{
    public const NATUREZA_ENTRADA = 'entrada';

    public const NATUREZA_CONSUMO = 'consumo';

    public const NATUREZA_ESTORNO = 'estorno';

    public const NATUREZA_EXPIRACAO = 'expiracao';

    public const NATUREZA_AJUSTE = 'ajuste';

    /**
     * Produtos que consomem saldo, na ordem em que aparecem no rateio.
     *
     * @var array<string, array{label: string, hex: string}>
     */
    private const GRUPOS = [
        'consultas' => ['label' => 'Consultas de CNPJ/CPF', 'hex' => '#1e4679'],
        'clearance' => ['label' => 'Clearance de documentos', 'hex' => '#0f766e'],
        'processos' => ['label' => 'Monitoramento processual', 'hex' => '#6d28d9'],
        'vigilancia' => ['label' => 'Vigilância de partes', 'hex' => '#9d174d'],
        'monitoramento_cnpj' => ['label' => 'Monitoramento de CNPJ', 'hex' => '#b45309'],
        'assinatura' => ['label' => 'Assentos e espaço', 'hex' => '#374151'],
        'outros' => ['label' => 'Outros lançamentos', 'hex' => '#6b7280'],
    ];

    /**
     * @var array<string, array{label: string, hex: string, natureza: string, grupo: ?string}>
     */
    private const TIPOS = [
        // Entradas
        'purchase' => ['label' => 'Compra', 'hex' => '#047857', 'natureza' => self::NATUREZA_ENTRADA, 'grupo' => null],
        'purchase_refund' => ['label' => 'Estorno de compra', 'hex' => '#b91c1c', 'natureza' => self::NATUREZA_AJUSTE, 'grupo' => null],
        'trial_bonus' => ['label' => 'Trial', 'hex' => '#1d4ed8', 'natureza' => self::NATUREZA_ENTRADA, 'grupo' => null],
        'trial_expiration' => ['label' => 'Trial expirado', 'hex' => '#b45309', 'natureza' => self::NATUREZA_EXPIRACAO, 'grupo' => null],
        'bonus_qualificacao' => ['label' => 'Bônus', 'hex' => '#1d4ed8', 'natureza' => self::NATUREZA_ENTRADA, 'grupo' => null],
        'bonus_expiracao' => ['label' => 'Bônus expirado', 'hex' => '#b45309', 'natureza' => self::NATUREZA_EXPIRACAO, 'grupo' => null],
        'credito_campanha' => ['label' => 'Crédito de campanha', 'hex' => '#1d4ed8', 'natureza' => self::NATUREZA_ENTRADA, 'grupo' => null],
        'credito_campanha_expiracao' => ['label' => 'Crédito de campanha expirado', 'hex' => '#b45309', 'natureza' => self::NATUREZA_EXPIRACAO, 'grupo' => null],
        'manual_add' => ['label' => 'Ajuste', 'hex' => '#4338ca', 'natureza' => self::NATUREZA_AJUSTE, 'grupo' => null],
        'manual_ajuste' => ['label' => 'Ajuste', 'hex' => '#4338ca', 'natureza' => self::NATUREZA_AJUSTE, 'grupo' => null],
        'subscription_credit' => ['label' => 'Saldo do plano', 'hex' => '#047857', 'natureza' => self::NATUREZA_ENTRADA, 'grupo' => null],
        'subscription_proration' => ['label' => 'Proporcional do plano', 'hex' => '#4338ca', 'natureza' => self::NATUREZA_AJUSTE, 'grupo' => null],
        'subscription_expiration' => ['label' => 'Saldo do plano expirado', 'hex' => '#b45309', 'natureza' => self::NATUREZA_EXPIRACAO, 'grupo' => null],
        'refund' => ['label' => 'Reembolso', 'hex' => '#b45309', 'natureza' => self::NATUREZA_ESTORNO, 'grupo' => 'outros'],

        // Consultas
        'consulta_lote' => ['label' => 'Consulta', 'hex' => '#1e4679', 'natureza' => self::NATUREZA_CONSUMO, 'grupo' => 'consultas'],
        'consulta_retry' => ['label' => 'Reconsulta', 'hex' => '#1e4679', 'natureza' => self::NATUREZA_CONSUMO, 'grupo' => 'consultas'],
        'consulta_refund' => ['label' => 'Estorno de consulta', 'hex' => '#047857', 'natureza' => self::NATUREZA_ESTORNO, 'grupo' => 'consultas'],
        'consulta_retry_refund' => ['label' => 'Estorno de reconsulta', 'hex' => '#047857', 'natureza' => self::NATUREZA_ESTORNO, 'grupo' => 'consultas'],
        'relatorio' => ['label' => 'Relatório', 'hex' => '#1e4679', 'natureza' => self::NATUREZA_CONSUMO, 'grupo' => 'consultas'],
        'relatorio_refund' => ['label' => 'Estorno de relatório', 'hex' => '#047857', 'natureza' => self::NATUREZA_ESTORNO, 'grupo' => 'consultas'],
        'leitura_matricula' => ['label' => 'Leitura da matrícula', 'hex' => '#1e4679', 'natureza' => self::NATUREZA_CONSUMO, 'grupo' => 'consultas'],
        'leitura_matricula_refund' => ['label' => 'Estorno de leitura da matrícula', 'hex' => '#047857', 'natureza' => self::NATUREZA_ESTORNO, 'grupo' => 'consultas'],

        // Clearance
        'clearance_lote' => ['label' => 'Clearance', 'hex' => '#0f766e', 'natureza' => self::NATUREZA_CONSUMO, 'grupo' => 'clearance'],
        'clearance_refund' => ['label' => 'Estorno de clearance', 'hex' => '#047857', 'natureza' => self::NATUREZA_ESTORNO, 'grupo' => 'clearance'],

        // Processos
        'monitoramento_processo' => ['label' => 'Verificação de processo', 'hex' => '#6d28d9', 'natureza' => self::NATUREZA_CONSUMO, 'grupo' => 'processos'],
        'monitoramento_processo_refund' => ['label' => 'Estorno de verificação', 'hex' => '#047857', 'natureza' => self::NATUREZA_ESTORNO, 'grupo' => 'processos'],
        'busca_processual_abatida' => ['label' => 'Busca abatida', 'hex' => '#047857', 'natureza' => self::NATUREZA_ESTORNO, 'grupo' => 'processos'],
        'vigilancia_parte' => ['label' => 'Vigilância de parte', 'hex' => '#9d174d', 'natureza' => self::NATUREZA_CONSUMO, 'grupo' => 'vigilancia'],

        // Monitoramento de CNPJ e add-ons da assinatura
        'monitoramento_assinatura' => ['label' => 'Monitoramento de CNPJ', 'hex' => '#b45309', 'natureza' => self::NATUREZA_CONSUMO, 'grupo' => 'monitoramento_cnpj'],
        'addon_purchase' => ['label' => 'Add-on contratado', 'hex' => '#374151', 'natureza' => self::NATUREZA_CONSUMO, 'grupo' => 'assinatura'],
        'addon_renewal' => ['label' => 'Add-on renovado', 'hex' => '#374151', 'natureza' => self::NATUREZA_CONSUMO, 'grupo' => 'assinatura'],
    ];

    /**
     * Tipo desconhecido não pode sumir do extrato: vira "Outros" com o próprio nome legível.
     * Preferir tipo novo declarado em `TIPOS` — este é o piso, não o caminho.
     *
     * @return array{label: string, hex: string, natureza: string, grupo: ?string}
     */
    public static function meta(?string $tipo): array
    {
        $tipo = (string) $tipo;

        if (isset(self::TIPOS[$tipo])) {
            return self::TIPOS[$tipo];
        }

        return [
            'label' => $tipo === '' ? 'Lançamento' : ucfirst(str_replace('_', ' ', $tipo)),
            'hex' => '#6b7280',
            'natureza' => self::NATUREZA_AJUSTE,
            'grupo' => 'outros',
        ];
    }

    public static function label(?string $tipo): string
    {
        return self::meta($tipo)['label'];
    }

    public static function hex(?string $tipo): string
    {
        return self::meta($tipo)['hex'];
    }

    public static function natureza(?string $tipo): string
    {
        return self::meta($tipo)['natureza'];
    }

    public static function grupo(?string $tipo): ?string
    {
        return self::meta($tipo)['grupo'];
    }

    public static function grupoLabel(string $grupo): string
    {
        return self::GRUPOS[$grupo]['label'] ?? self::GRUPOS['outros']['label'];
    }

    public static function grupoHex(string $grupo): string
    {
        return self::GRUPOS[$grupo]['hex'] ?? self::GRUPOS['outros']['hex'];
    }

    /** @return list<string> Grupos na ordem de exibição do rateio. */
    public static function gruposOrdenados(): array
    {
        return array_keys(self::GRUPOS);
    }

    /** @return list<string> Tipos que representam uso de produto (débito por consumo). */
    public static function tiposDeConsumo(): array
    {
        return self::tiposComNatureza(self::NATUREZA_CONSUMO);
    }

    /** @return list<string> Tipos que devolvem saldo de um consumo. */
    public static function tiposDeEstorno(): array
    {
        return self::tiposComNatureza(self::NATUREZA_ESTORNO);
    }

    /** @return list<string> */
    private static function tiposComNatureza(string $natureza): array
    {
        return array_values(array_keys(array_filter(
            self::TIPOS,
            fn (array $meta) => $meta['natureza'] === $natureza,
        )));
    }
}
