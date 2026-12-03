<?php

namespace App\Services\Asaas;

use App\Models\User;
use App\Services\Ficha\CompradorFicha;
use App\Support\Documento;
use RuntimeException;

/**
 * O cliente do Asaas de quem paga: achado pelo CPF/CNPJ ou criado. O Asaas exige o documento para
 * cobrar; vale o do cadastro e, sem ele, o informado no checkout — que fica gravado no usuário.
 */
class ClienteAsaas
{
    /** Marca, no Asaas, o cliente criado pela Ficha do Imóvel (documento não conferido). */
    public const REFERENCIA_FICHA = 'ficha:';

    public function __construct(private ?AsaasClient $client = null)
    {
        $this->client ??= AsaasClient::recebimento();
    }

    /** @return string id do cliente no Asaas (`cus_…`) */
    public function garantir(User $user, ?string $documentoInformado): string
    {
        $doc = $this->documento($user, $documentoInformado);
        // Conta da Ficha nasce sem login nem conferência do documento: achar pelo CPF poria a cobrança
        // no cadastro de quem já é cliente com aquele CPF. Ela tem cliente próprio, achado pela
        // referência (o Asaas aceita CPF repetido; medido no sandbox em 03/12/2026).
        $ficha = $user->origem_cadastro === CompradorFicha::ORIGEM;
        $referencia = ($ficha ? self::REFERENCIA_FICHA : '').'user:'.$user->id;
        $existente = $ficha
            ? $this->client->clientePorReferencia($referencia)
            : $this->client->clientePorDocumento($doc);

        $cliente = $existente
            ?? $this->client->criarCliente([
                // Pagador PJ aparece no boleto pelo nome da empresa, não pelo de quem clicou.
                'name' => Documento::ehCnpj($doc) && $user->empresa ? $user->empresa : $user->name,
                'cpfCnpj' => $doc,
                'email' => $user->email,
                'externalReference' => $referencia,
            ]);

        return (string) $cliente['id'];
    }

    private function documento(User $user, ?string $informado): string
    {
        $doc = Documento::normalizar($informado);

        if ($doc === '') {
            $doc = Documento::normalizar($user->cnpj ?: $user->cpf);
        }

        if ($doc === '' || ! Documento::valido($doc)) {
            throw new RuntimeException('Informe um CPF ou CNPJ válido para emitir a cobrança.');
        }

        if (! $user->cpf && ! $user->cnpj) {
            $user->forceFill(Documento::ehCnpj($doc) ? ['cnpj' => $doc] : ['cpf' => $doc])->save();
        }

        return $doc;
    }
}
