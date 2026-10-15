<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteAtendimentoAssistido;
use App\Services\Consultas\Contracts\FonteEntregaEmail;
use App\Services\Consultas\Contracts\FontePrecoDinamico;
use App\Services\Consultas\Fontes\FonteCertidaoInfoSimples;
use App\Services\Consultas\Tjgo\CertidoesAssistidas;

/** Pedido comercial começa por orçamento; nunca entra no checkout automático de consultas. */
class TjgoCertidaoAssistidaFonte extends FonteCertidaoInfoSimples implements FonteAtendimentoAssistido, FonteEntregaEmail, FontePrecoDinamico
{
    public function __construct(private string $modalidade)
    {
        CertidoesAssistidas::de($modalidade);
    }

    public function chave(): string
    {
        return $this->modalidade;
    }

    public function slug(): string
    {
        return 'tjgo/assistido/'.$this->modalidade;
    }

    public function provider(): string
    {
        return 'assistido';
    }

    public function aceitaPessoa(): array
    {
        return CertidoesAssistidas::de($this->modalidade)['pessoas'];
    }

    public function pronta(): bool
    {
        return false;
    }

    public function aplicavelPara(array $alvo): bool
    {
        return false;
    }

    public function custoCreditos(): float
    {
        return 0.0;
    }

    /** Sem cotação não há preço vendável. A vitrine usa explicitamente "Sob consulta". */
    public function precoPara(array $alvo): ?float
    {
        return null;
    }

    public function precoReferencia(): float
    {
        return 0.0;
    }

    protected function mapearSucesso(array $data): array
    {
        return ['status' => 'Em andamento', 'status_consulta' => 'EM_EMISSAO'];
    }

    public function correlacaoEmail(array $alvo, array $bloco): array
    {
        return [];
    }

    public function prazoEmailDias(): int
    {
        return 15;
    }

    public function portalOperador(): string
    {
        return CertidoesAssistidas::portal($this->modalidade);
    }

    public function balcaoOperador(): string
    {
        return 'TJGO — distribuidor competente indicado no orçamento aprovado';
    }

    public function camposOperador(): array
    {
        return ['nome' => 'Nome/Razão social', 'comarca' => 'Comarca', 'finalidade' => 'Finalidade'];
    }

    public function passosOperador(): array
    {
        return [
            'Conferir o alvo, a modalidade, a comarca, o distribuidor e os dados declarados no pedido. Solicitar correção se faltar informação; não supor identidade, finalidade ou isenção.',
            'Conferir o orçamento aprovado pelo cliente e reconciliar eventual guia existente. Não emitir ou pagar acima das custas aprovadas; alteração exige novo orçamento.',
            'Emitir a guia com os dados reais e pagar pelo procedimento operacional autorizado. Registrar a guia, o comprovante e o protocolo na fila. O sistema não efetua pagamento bancário.',
            'Acompanhar a compensação e o distribuidor. Conferir identidade, natureza, grau, conteúdo e autenticidade do PDF oficial antes de anexá-lo. Guia e boleto não são certidão.',
        ];
    }
}
