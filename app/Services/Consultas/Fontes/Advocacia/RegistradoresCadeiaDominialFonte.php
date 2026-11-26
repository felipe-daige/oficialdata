<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Cartorio\ExpedienteCartorio;
use Carbon\CarbonInterface;

/**
 * Certidão de CADEIA DOMINIAL (tipo 18 do RI Digital), BETA. Contrato:
 * docs/provedores/onr/cadeia-dominial.md.
 *
 * O pedido nasce a R$ 0 e o cartório orça depois, então ela NUNCA entra no carrinho genérico
 * (`aplicavelPara()` = false, como a assistida do TJGO): quem pede, orça, aprova e quita é
 * {@see \App\Services\Consultas\Cartorio\OrcamentoCadeiaDominial}. Depois da quitação o pedido
 * segue a trilha EXISTENTE do inteiro teor próprio: esta classe herda a conferência por protocolo
 * (listagem + PDF com o validador do ONR) de {@see RegistradoresCertidaoDiretaFonte}.
 *
 * Não gasta cota. Taxa própria desde 26/11/2026 (`PrecoOnr::detalhar(PrecoOnr::CADEIA, …)`):
 * 59,90 no Gratuito, 14,90/9,90/7,90 nos degraus, 7,90 no Integrador; antes era a do inteiro teor.
 */
class RegistradoresCadeiaDominialFonte extends RegistradoresCertidaoDiretaFonte
{
    public const CHAVE = 'registradores_cadeia_dominial';

    /** Prazo que a tela do tipo 18 declara (medido em 18/11/2026). */
    public const PRAZO_DIAS_UTEIS = 5;

    public function chave(): string
    {
        return self::CHAVE;
    }

    public function slug(): string
    {
        return 'ri/cadeia/pedido';
    }

    public static function habilitada(): bool
    {
        return (bool) config('consultas.registradores.cadeia_dominial.habilitado', false);
    }

    public function pronta(): bool
    {
        return self::habilitada();
    }

    public function protocoloPronto(): bool
    {
        return false;
    }

    /** Pedido por orçamento: nunca pelo motor genérico, nem por reconsulta. */
    public function aplicavelPara(array $alvo): bool
    {
        return false;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A cadeia dominial é pedida por orçamento: o cartório informa o valor e você aprova antes de qualquer cobrança.';
    }

    public function custoCreditos(): float
    {
        return 0.0;
    }

    public function precoPara(array $alvo): ?float
    {
        return null;
    }

    public function prazoCotadoPara(array $alvo): ?int
    {
        return null;
    }

    public function precoReferencia(array $alvo = []): float
    {
        return 0.0;
    }

    public function prazoEntregaMinutos(): int
    {
        return self::PRAZO_DIAS_UTEIS * ExpedienteCartorio::de($this->expediente())->minutosPorDiaUtil();
    }

    public function limiteConferenciaEm(CarbonInterface $protocolado): CarbonInterface
    {
        return ExpedienteCartorio::de($this->expediente())->somarMinutosUteis($protocolado, 2 * $this->prazoEntregaMinutos());
    }

    protected function mapearSucesso(array $data): array
    {
        $bloco = parent::mapearSucesso($data);
        $bloco['mensagem'] = 'Certidão de cadeia dominial emitida pelo registro de imóveis, com fé pública.';

        return $bloco;
    }
}
