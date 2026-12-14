<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Cartorio\ExpedienteCartorio;
use App\Support\Onr\CertidoesRiTipo;
use Carbon\CarbonInterface;

/**
 * Certidões por TIPO do RI Digital (ônus, vintenária, transcrição, documento arquivado, propriedade, pacto,
 * condomínio, Livro 3, situação jurídica, agronegócio). Contrato: docs/provedores/onr/produtos-novos.md.
 *
 * Uma instância por produto. Quem cota, cobra e pede é {@see \App\Services\Consultas\Cartorio\CertidaoRiTipoPedido}
 * (nunca o carrinho genérico: `aplicavelPara()` = false). Depois do protocolo o pedido segue a trilha EXISTENTE
 * do inteiro teor próprio: esta classe herda a conferência por protocolo (listagem + PDF) de
 * {@see RegistradoresCertidaoDiretaFonte}, como a cadeia dominial.
 */
class RegistradoresCertidaoTipoFonte extends RegistradoresCertidaoDiretaFonte implements \App\Services\Consultas\Contracts\FonteDaTelaPropria
{
    public function habilitadaPara(?\App\Models\User $usuario): bool
    {
        if (! $this->pronta()) {
            return false;
        }

        return $usuario === null ? ! config('consultas.registradores.certidoes_tipo.somente_admin', true)
            : \App\Services\Consultas\Cartorio\CertidaoRiTipoPedido::habilitadaPara($usuario);
    }

    public function rotaDaTela(): string
    {
        return 'app.consulta.certidoes-imovel';
    }

    /** Prazo que a tela da confirmação declara para quase todos os tipos (medido em 01/12/2026). */
    public const PRAZO_DIAS_UTEIS = 5;

    public function __construct(private readonly string $chaveProduto)
    {
        if (CertidoesRiTipo::produto($chaveProduto) === null) {
            throw new \InvalidArgumentException("Certidão por tipo desconhecida: {$chaveProduto}");
        }
    }

    public static function habilitada(): bool
    {
        return (bool) config('consultas.registradores.certidoes_tipo.habilitado', false);
    }

    public function chave(): string
    {
        return $this->chaveProduto;
    }

    public function slug(): string
    {
        return 'ri/certidao-tipo/pedido';
    }

    public function pronta(): bool
    {
        return self::habilitada() && CertidoesRiTipo::aberta($this->chaveProduto);
    }

    public function protocoloPronto(): bool
    {
        return false;
    }

    /** Pedido pela tela própria, com cotação ao vivo: nunca pelo motor genérico nem por reconsulta. */
    public function aplicavelPara(array $alvo): bool
    {
        return false;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'Esta certidão é pedida pela tela de certidões do imóvel, com o preço do cartório antes da cobrança.';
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

    /** Prazo que o cartório cotou PARA ESTE pedido (`alvo_contexto.prazo_minutos`), posto pelo sweep antes de conferir. */
    private ?int $prazoDoPedido = null;

    public function usarPrazoEntregaMinutos(?int $minutos): void
    {
        parent::usarPrazoEntregaMinutos($minutos);
        $this->prazoDoPedido = $minutos !== null && $minutos > 0 ? $minutos : null;
    }

    public function prazoEntregaMinutos(): int
    {
        return $this->prazoDoPedido ?? self::PRAZO_DIAS_UTEIS * ExpedienteCartorio::de($this->expediente())->minutosPorDiaUtil();
    }

    /**
     * Pelo menos 10 dias úteis, ou três vezes o prazo cotado (revisão de 01/12/2026): com o prazo fixo, um cartório
     * que cota 15 dias teria o pedido encerrado e estornado no 10º, com o emolumento já pago e o PDF nunca buscado.
     */
    public function limiteConferenciaEm(CarbonInterface $protocolado): CarbonInterface
    {
        $expediente = ExpedienteCartorio::de($this->expediente());

        $padrao = 2 * self::PRAZO_DIAS_UTEIS * $expediente->minutosPorDiaUtil();

        return $expediente->somarMinutosUteis($protocolado, $this->prazoDoPedido === null ? $padrao : max($padrao, 3 * $this->prazoDoPedido));
    }

    /** Certidão de dias: ler o portal a cada 15 min basta (a do inteiro teor, de 4 h, lê a cada 30 s). */
    public function intervaloVerificacaoSegundos(): int
    {
        return 900;
    }

    protected function mapearSucesso(array $data): array
    {
        $bloco = parent::mapearSucesso($data);
        $bloco['mensagem'] = CertidoesRiTipo::produto($this->chaveProduto)['nome'].' emitida pelo registro de imóveis, com fé pública.';

        return $bloco;
    }
}
